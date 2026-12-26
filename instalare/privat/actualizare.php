<?php

/*
 * Actualizarea și revenirea aplicației Gelateria da Michele pe cPanel (fără SSH).
 * Se rulează numai din linia de comandă — pe cPanel printr-o sarcină Cron temporară sau din „Terminal”, dacă există:
 *
 *   php /home/UTILIZATOR/app-private/instalare/actualizare.php aplica [--am-backup-sql] [--forteaza]
 *   php /home/UTILIZATOR/app-private/instalare/actualizare.php revenire [NUME-COPIE]
 *   php /home/UTILIZATOR/app-private/instalare/actualizare.php stare
 *   php /home/UTILIZATOR/app-private/instalare/actualizare.php mentenanta pornit|oprit
 *
 * „aplica”: verifică pachetul din <privat>/actualizari/ (un singur .zip + fișierul lui .sha256), pornește modul mentenanță,
 * salvează codul curent în <privat>/copii-cod/, extrage codul nou, rulează DOAR migrările în așteptare, oprește mentenanța.
 * Nu atinge: .env, storage/ (jurnale, sesiuni, fișiere private), media publică, cale-aplicatie.php, blocarea instalatorului.
 *
 * „revenire”: repune codul salvat înaintea ultimei actualizări. Baza de date NU este modificată de revenire:
 * dacă actualizarea a rulat migrări, starea anterioară a datelor se obține numai din backupul SQL făcut înaintea actualizării.
 *
 * Scriptul nu încarcă nimic din aplicația veche; codul nou este încărcat abia după înlocuire, pentru migrări.
 */

declare(strict_types=1);

if (isset($_SERVER['REQUEST_METHOD']) || isset($_SERVER['HTTP_HOST'])) {
    http_response_code(404);
    exit;
}

const PROTEJATE_PRIVAT = ['.env', 'storage', 'actualizari', 'copii-cod'];
const PROTEJATE_PUBLIC = ['media', 'cale-aplicatie.php', 'install.php'];
const PROTEJATE_INSTALARE = ['token.hash', 'instalat.lock', 'cai.php', 'stare.json', 'raport-instalare.json', 'instalare.log', 'sesiuni', 'incercari.json'];

$privat = dirname(__DIR__);
$argv = $_SERVER['argv'] ?? [];
$comanda = $argv[1] ?? 'stare';
$optiuni = array_values(array_filter(array_slice($argv, 2), fn ($a) => str_starts_with($a, '--')));
$argumente = array_values(array_filter(array_slice($argv, 2), fn ($a) => ! str_starts_with($a, '--')));

function spune(string $mesaj): void
{
    global $privat;
    $linie = '['.gmdate('Y-m-d H:i:s').' UTC] '.$mesaj;
    echo $linie."\n";
    @file_put_contents($privat.'/storage/logs/actualizari.log', $linie."\n", FILE_APPEND | LOCK_EX);
}

function opreste(string $mesaj, int $cod = 1): never
{
    spune('EROARE: '.$mesaj);
    exit($cod);
}

function versiuneCurenta(): string
{
    global $privat;

    return trim((string) @file_get_contents($privat.'/VERSION')) ?: '0';
}

function mentenanta(bool $pornita): void
{
    global $privat;
    $f = $privat.'/storage/framework/gdm-mentenanta';
    if ($pornita) {
        file_put_contents($f, date('c')."\n") !== false || opreste('Modul mentenanță nu poate fi pornit (storage/framework nu se poate scrie).');
    } elseif (is_file($f)) {
        unlink($f);
    }
}

/** Mută un fișier sau director; dacă redenumirea nu este posibilă (alt sistem de fișiere), copiază și șterge. */
function muta(string $din, string $in): void
{
    if (! is_dir(dirname($in))) {
        mkdir(dirname($in), 0755, true);
    }
    if (@rename($din, $in)) {
        return;
    }
    copiaza($din, $in);
    sterge($din);
}

function copiaza(string $din, string $in): void
{
    if (is_dir($din) && ! is_link($din)) {
        if (! is_dir($in)) {
            mkdir($in, 0755, true);
        }
        foreach (scandir($din) as $e) {
            if ($e !== '.' && $e !== '..') {
                copiaza($din.'/'.$e, $in.'/'.$e);
            }
        }

        return;
    }
    if (! is_dir(dirname($in))) {
        mkdir(dirname($in), 0755, true);
    }
    copy($din, $in) || throw new RuntimeException('Nu se poate copia '.$din);
}

function sterge(string $cale): void
{
    if (is_dir($cale) && ! is_link($cale)) {
        foreach (scandir($cale) as $e) {
            if ($e !== '.' && $e !== '..') {
                sterge($cale.'/'.$e);
            }
        }
        rmdir($cale);

        return;
    }
    if (file_exists($cale) || is_link($cale)) {
        unlink($cale);
    }
}

/** Citește valorile din .env scrise de instalator (literal, între apostrofuri sau între ghilimele cu „\”). */
function citesteEnv(string $fisier): array
{
    $r = [];
    foreach (file($fisier, FILE_IGNORE_NEW_LINES) ?: [] as $linie) {
        if (! preg_match('/^([A-Z0-9_]+)=(.*)$/', $linie, $m)) {
            continue;
        }
        $v = $m[2];
        if (strlen($v) >= 2 && $v[0] === "'" && str_ends_with($v, "'")) {
            $v = substr($v, 1, -1);
        } elseif (strlen($v) >= 2 && $v[0] === '"' && str_ends_with($v, '"')) {
            $v = preg_replace('/\\\\(["\\\\$])/', '$1', substr($v, 1, -1));
        }
        $r[$m[1]] = $v;
    }

    return $r;
}

/** Backup SQL automat cu mysqldump, dacă hostingul permite rularea lui. Parola nu apare în linia de comandă. */
function backupSql(string $tinta): bool
{
    global $privat;
    if (! function_exists('proc_open')) {
        return false;
    }
    $binar = null;
    foreach (['/usr/bin/mysqldump', '/usr/local/bin/mysqldump', '/usr/bin/mariadb-dump', '/usr/local/bin/mariadb-dump'] as $b) {
        if (@is_executable($b)) {
            $binar = $b;
            break;
        }
    }
    if (! $binar) {
        return false;
    }
    $env = citesteEnv($privat.'/.env');
    $cnf = $privat.'/storage/framework/.dump-'.bin2hex(random_bytes(6)).'.cnf';
    $q = fn (string $v) => '"'.addcslashes($v, "\\\"").'"';
    file_put_contents($cnf, "[client]\nuser=".$q($env['DB_USERNAME'] ?? '')."\npassword=".$q($env['DB_PASSWORD'] ?? '')."\nhost=".$q($env['DB_HOST'] ?? 'localhost')."\nport=".(int) ($env['DB_PORT'] ?? 3306)."\n");
    chmod($cnf, 0600);
    try {
        $cmd = [$binar, '--defaults-extra-file='.$cnf, '--single-transaction', '--routines', '--triggers', '--no-tablespaces', '--default-character-set=utf8mb4', $env['DB_DATABASE'] ?? ''];
        $p = proc_open($cmd, [1 => ['file', $tinta, 'w'], 2 => ['pipe', 'w']], $tevi);
        if (! is_resource($p)) {
            return false;
        }
        stream_get_contents($tevi[2]);
        $cod = proc_close($p);
        if ($cod !== 0 || filesize($tinta) < 200) {
            @unlink($tinta);

            return false;
        }
        chmod($tinta, 0600);

        return true;
    } finally {
        @unlink($cnf);
    }
}

/** Un pachet care a eșuat nu rămâne „în așteptare”: altfel o sarcină cron repetată l-ar aplica din nou la nesfârșit. */
function retragePachet(string $zip, string $unde): void
{
    global $privat;
    is_dir($privat.'/actualizari/'.$unde) || mkdir($privat.'/actualizari/'.$unde, 0700, true);
    foreach ([$zip, $zip.'.sha256'] as $f) {
        is_file($f) && rename($f, $privat.'/actualizari/'.$unde.'/'.basename($f));
    }
}

function caiInstalare(): array
{
    $f = __DIR__.'/cai.php';
    is_file($f) || opreste('Lipsește instalare/cai.php (se creează la instalare). Aplicația nu pare instalată.');
    $c = require $f;
    is_dir($c['public'] ?? '') || opreste('Directorul public înregistrat la instalare nu mai există: '.($c['public'] ?? '?'));

    return $c;
}

/** Înlocuiește intrările din $nou (director cu app-private/ și public_html/) și păstrează ce exista în $copie. Întoarce jurnalul mutărilor. */
function inlocuieste(string $nou, string $copie, string $public): array
{
    global $privat;
    $jurnal = [];
    $o = function (string $sursa, string $tinta, string $rel) use (&$jurnal, $copie) {
        $exista = file_exists($tinta);
        if ($exista) {
            muta($tinta, $copie.'/'.$rel);
        }
        muta($sursa, $tinta);
        $jurnal[] = ['rel' => $rel, 'exista_inainte' => $exista];
    };
    foreach (scandir($nou.'/app-private') ?: [] as $e) {
        if ($e === '.' || $e === '..') {
            continue;
        }
        if ($e === 'instalare') { // fișier cu fișier: directorul conține și starea privată a instalării
            foreach (scandir($nou.'/app-private/instalare') as $f) {
                if ($f !== '.' && $f !== '..') {
                    $o($nou.'/app-private/instalare/'.$f, $privat.'/instalare/'.$f, 'app-private/instalare/'.$f);
                }
            }

            continue;
        }
        $o($nou.'/app-private/'.$e, $privat.'/'.$e, 'app-private/'.$e);
    }
    foreach (is_dir($nou.'/public_html') ? scandir($nou.'/public_html') : [] as $e) {
        if ($e !== '.' && $e !== '..') {
            $o($nou.'/public_html/'.$e, $public.'/'.$e, 'public_html/'.$e);
        }
    }

    return $jurnal;
}

/** Repune intrările din copie; ce este acum pe loc ajunge în $inlocuit (nu se șterge nimic). */
function restaureaza(array $jurnal, string $copie, string $public, string $inlocuit): void
{
    global $privat;
    foreach (array_reverse($jurnal) as $j) {
        $tinta = str_starts_with($j['rel'], 'public_html/') ? $public.'/'.substr($j['rel'], 12) : $privat.'/'.substr($j['rel'], 12);
        if (file_exists($tinta)) {
            muta($tinta, $inlocuit.'/'.$j['rel']);
        }
        if ($j['exista_inainte'] && file_exists($copie.'/'.$j['rel'])) {
            muta($copie.'/'.$j['rel'], $tinta);
        }
    }
}

function curataCache(): void
{
    global $privat;
    foreach (array_merge(glob($privat.'/storage/framework/views/*.php') ?: [], glob($privat.'/bootstrap/cache/{config,routes-v7,events}.php', GLOB_BRACE) ?: []) as $f) {
        @unlink($f);
    }
    if (function_exists('opcache_reset')) {
        @opcache_reset();
    }
}

// ---------------------------------------------------------------------------------------------------------------------

is_file($privat.'/.env') || opreste('Aplicația nu este instalată (lipsește .env).');
foreach (['actualizari', 'copii-cod'] as $d) {
    is_dir($privat.'/'.$d) || mkdir($privat.'/'.$d, 0755, true);
}
$blocare = fopen($privat.'/actualizari/.blocare', 'c');
if (! $blocare || ! flock($blocare, LOCK_EX | LOCK_NB)) {
    echo "O altă operațiune de actualizare este în curs. Nu s-a făcut nimic.\n";
    exit(0);
}

if ($comanda === 'stare') {
    echo 'Versiunea instalată: '.versiuneCurenta()."\n";
    echo 'Mod mentenanță: '.(is_file($privat.'/storage/framework/gdm-mentenanta') ? 'PORNIT' : 'oprit')."\n";
    echo 'Pachete în așteptare: '.(implode(', ', array_map('basename', glob($privat.'/actualizari/*.zip') ?: [])) ?: 'niciunul')."\n";
    echo "Copii de cod disponibile pentru revenire:\n";
    foreach (glob($privat.'/copii-cod/*/copie.json') ?: [] as $f) {
        $c = json_decode((string) file_get_contents($f), true);
        echo '  '.basename(dirname($f)).'  (de la '.$c['versiune_veche'].' la '.$c['versiune_noua'].', '.$c['creat_la'].($c['revenit_la'] ?? null ? ', REVENIT la '.$c['revenit_la'] : '').")\n";
    }
    exit(0);
}

if ($comanda === 'mentenanta') {
    in_array($argumente[0] ?? '', ['pornit', 'oprit'], true) || opreste('Folosire: actualizare.php mentenanta pornit|oprit');
    mentenanta($argumente[0] === 'pornit');
    spune('Mod mentenanță: '.$argumente[0].'.');
    exit(0);
}

if ($comanda === 'aplica') {
    $cai = caiInstalare();
    $zipuri = glob($privat.'/actualizari/*.zip') ?: [];
    if (! $zipuri) {
        echo "Niciun pachet de actualizare în directorul „actualizari”. Nu s-a făcut nimic.\n";
        exit(0);
    }
    count($zipuri) === 1 || opreste('În directorul „actualizari” trebuie să fie un singur fișier .zip. Găsite: '.implode(', ', array_map('basename', $zipuri)));
    $zip = $zipuri[0];
    class_exists(ZipArchive::class) || opreste('Extensia PHP „zip” lipsește. Activați-o din cPanel → Select PHP Version → Extensions.');

    // 1. Integritatea pachetului.
    is_file($zip.'.sha256') || opreste('Lipsește fișierul '.basename($zip).'.sha256 — încărcați-l lângă arhivă.');
    $asteptat = strtolower(substr(trim((string) file_get_contents($zip.'.sha256')), 0, 64));
    hash_equals($asteptat, (string) hash_file('sha256', $zip)) || opreste('Suma de control SHA-256 nu corespunde: arhiva este incompletă sau modificată. Încărcați-o din nou.');

    $a = new ZipArchive();
    $a->open($zip) === true || opreste('Arhiva nu poate fi deschisă.');
    $meta = json_decode((string) $a->getFromName('actualizare.json'), true);
    (is_array($meta) && ($meta['tip'] ?? '') === 'actualizare' && ! empty($meta['versiune'])) || opreste('Arhiva nu este un pachet de actualizare (lipsește actualizare.json). Pachetul de instalare nu se folosește pentru actualizări.');
    for ($i = 0; $i < $a->numFiles; $i++) {
        $n = $a->getNameIndex($i);
        $parti = explode('/', rtrim($n, '/'));
        $sigur = ! str_contains($n, '\\') && ! str_starts_with($n, '/') && ! in_array('..', $parti, true) && ! in_array('', $parti, true)
            && ($n === 'actualizare.json' || in_array($parti[0], ['app-private', 'public_html'], true));
        $sigur || opreste('Arhiva conține o cale nesigură: '.$n);
        $protejat = ($parti[0] === 'app-private' && in_array($parti[1] ?? '', PROTEJATE_PRIVAT, true))
            || ($parti[0] === 'app-private' && ($parti[1] ?? '') === 'instalare' && in_array($parti[2] ?? '', PROTEJATE_INSTALARE, true))
            || ($parti[0] === 'public_html' && in_array($parti[1] ?? '', PROTEJATE_PUBLIC, true));
        $protejat && opreste('Arhiva conține fișiere de configurare, date sau media ('.$n.'). Un pachet de actualizare valid conține numai cod.');
    }
    $veche = versiuneCurenta();
    $noua = (string) $meta['versiune'];
    if (version_compare($noua, $veche, '<=') && ! in_array('--forteaza', $optiuni, true)) {
        opreste("Pachetul are versiunea {$noua}, iar versiunea instalată este {$veche}. Nu se aplică o versiune mai veche sau identică (există opțiunea --forteaza).");
    }
    if (! empty($meta['php_minim']) && version_compare(PHP_VERSION, (string) $meta['php_minim'], '<')) {
        opreste('Pachetul cere PHP '.$meta['php_minim'].' sau mai nou; această comandă rulează cu PHP '.PHP_VERSION.'.');
    }
    spune("Actualizare {$veche} → {$noua} din ".basename($zip).' (sumă de control verificată).');

    $nume = $veche.'_'.date('Ymd-His');
    $copie = $privat.'/copii-cod/'.$nume;
    mkdir($copie, 0700, true);

    // 2. Backupul bazei de date dinaintea actualizării.
    if (backupSql($copie.'/baza-inainte.sql')) {
        spune('Backup SQL creat: copii-cod/'.$nume.'/baza-inainte.sql ('.filesize($copie.'/baza-inainte.sql').' octeți).');
    } elseif (in_array('--am-backup-sql', $optiuni, true)) {
        spune('Backupul SQL automat nu este disponibil pe acest server; operatorul a confirmat (--am-backup-sql) că a făcut backupul manual.');
    } else {
        rmdir($copie);
        opreste('Backupul SQL automat nu este disponibil pe acest server (mysqldump nu poate fi rulat). Exportați baza din cPanel → phpMyAdmin → Export, '
            .'apoi rulați din nou comanda cu opțiunea --am-backup-sql. Nu s-a modificat nimic.');
    }

    // 3. Mentenanță, extragere, înlocuire.
    mentenanta(true);
    spune('Mod mentenanță pornit.');
    $temp = $privat.'/actualizari/.extras-'.bin2hex(random_bytes(4));
    $jurnal = [];
    try {
        mkdir($temp, 0700, true);
        $a->extractTo($temp) || throw new RuntimeException('Extragerea a eșuat (spațiu pe disc?).');
        $a->close();
        $verificate = 0;
        foreach (file($temp.'/app-private/instalare/MANIFEST.sha256', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $linie) {
            [$suma, $rel] = explode('  ', $linie, 2);
            (is_file($temp.'/'.$rel) && hash_equals($suma, (string) hash_file('sha256', $temp.'/'.$rel))) || throw new RuntimeException('Fișier extras diferit de manifest: '.$rel);
            $verificate++;
        }
        $verificate > 0 || throw new RuntimeException('Manifestul pachetului lipsește sau este gol.');
        spune($verificate.' fișiere extrase și verificate cu manifestul.');
        $jurnal = inlocuieste($temp, $copie, $cai['public']);
        file_put_contents($copie.'/copie.json', json_encode(['versiune_veche' => $veche, 'versiune_noua' => $noua, 'creat_la' => date('c'), 'intrari' => $jurnal], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        sterge($temp);
        curataCache();
        spune('Cod înlocuit ('.count($jurnal).' intrări). Codul anterior: copii-cod/'.$nume.'/');
    } catch (Throwable $e) {
        spune('Înlocuirea codului a eșuat: '.$e->getMessage());
        restaureaza($jurnal, $copie, $cai['public'], $copie.'/esuat');
        is_dir($temp) && sterge($temp);
        curataCache();
        retragePachet($zip, 'esuate');
        mentenanta(false);
        opreste('Codul anterior a fost repus, baza de date nu a fost atinsă, mentenanța a fost oprită. Site-ul rulează versiunea '.$veche.'.');
    }

    // 4. Numai migrările în așteptare (niciodată migrate:fresh / reset).
    try {
        require $privat.'/vendor/autoload.php';
        $app = require $privat.'/bootstrap/app.php';
        $app->usePublicPath($cai['public']);
        $kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
        $iesire = new Symfony\Component\Console\Output\BufferedOutput();
        $cod = $kernel->call('migrate', ['--force' => true, '--no-interaction' => true], $iesire);
        foreach (array_filter(array_map('trim', explode("\n", $iesire->fetch()))) as $linie) {
            spune('  migrate: '.$linie);
        }
        $cod === 0 || throw new RuntimeException('Comanda migrate a întors codul '.$cod);
        App\Domain\Content\Services\PageService::flushPublicCache();
    } catch (Throwable $e) {
        spune('Migrările au eșuat: '.get_class($e).': '.mb_substr($e->getMessage(), 0, 400));
        restaureaza($jurnal, $copie, $cai['public'], $copie.'/esuat');
        curataCache();
        retragePachet($zip, 'esuate');
        spune('Codul versiunii '.$veche.' a fost repus, iar pachetul a fost mutat în actualizari/esuate/. MODUL MENTENANȚĂ RĂMÂNE PORNIT, deoarece baza de date poate fi parțial modificată.');
        opreste('Restaurați baza din backupul dinaintea actualizării ('.(is_file($copie.'/baza-inainte.sql') ? 'copii-cod/'.$nume.'/baza-inainte.sql' : 'exportul făcut manual')
            .', prin phpMyAdmin → Import, într-o bază golită), apoi rulați: actualizare.php mentenanta oprit');
    }

    // 5. Gata.
    retragePachet($zip, 'aplicate');
    mentenanta(false);
    spune("Mod mentenanță oprit. Actualizarea la versiunea {$noua} s-a încheiat. Pentru revenire: actualizare.php revenire {$nume}");
    exit(0);
}

if ($comanda === 'revenire') {
    $cai = caiInstalare();
    // O sarcină cron temporară lăsată activă nu are voie să coboare versiune după versiune: o singură revenire la 30 de minute.
    $marcaj = $privat.'/copii-cod/.ultima-revenire';
    if (is_file($marcaj) && time() - filemtime($marcaj) < 1800 && ! in_array('--forteaza', $optiuni, true)) {
        echo 'O revenire a fost făcută acum '.(int) ceil((time() - filemtime($marcaj)) / 60)." minute. Nu s-a făcut nimic (o nouă revenire imediată cere opțiunea --forteaza).\n";
        exit(0);
    }
    $copii = glob($privat.'/copii-cod/*/copie.json') ?: [];
    $copii = array_values(array_filter($copii, fn ($f) => empty(json_decode((string) file_get_contents($f), true)['revenit_la'])));
    sort($copii);
    if (isset($argumente[0])) {
        $f = $privat.'/copii-cod/'.basename($argumente[0]).'/copie.json';
        in_array($f, $copii, true) || opreste('Copia „'.$argumente[0].'” nu există sau a fost deja folosită pentru revenire. Vedeți: actualizare.php stare');
    } else {
        $f = end($copii) ?: opreste('Nu există nicio copie de cod pentru revenire.');
    }
    $copie = dirname($f);
    $c = json_decode((string) file_get_contents($f), true);
    if (versiuneCurenta() !== $c['versiune_noua']) {
        opreste('Versiunea instalată ('.versiuneCurenta().') nu este cea produsă de această actualizare ('.$c['versiune_noua'].'). Reveniți întâi din actualizările mai noi, în ordine inversă.');
    }
    spune('Revenire '.$c['versiune_noua'].' → '.$c['versiune_veche'].' din copii-cod/'.basename($copie).'/');
    mentenanta(true);
    restaureaza($c['intrari'], $copie, $cai['public'], $copie.'/cod-inlocuit-la-revenire');
    curataCache();
    touch($marcaj);
    $c['revenit_la'] = date('c');
    file_put_contents($f, json_encode($c, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    mentenanta(false);
    spune('Codul versiunii '.$c['versiune_veche'].' a fost repus; mentenanța este oprită. Fișierele media, .env și storage nu au fost atinse.');
    spune('ATENȚIE: baza de date NU a fost modificată de revenire. Dacă actualizarea a rulat migrări sau au fost introduse date între timp, '
        .'revenirea completă a datelor se face numai prin importul backupului SQL dinaintea actualizării'
        .(is_file($copie.'/baza-inainte.sql') ? ' (copii-cod/'.basename($copie).'/baza-inainte.sql)' : '').' — operațiune care pierde datele introduse după acel moment.');
    exit(0);
}

opreste('Comandă necunoscută. Folosire: actualizare.php aplica | revenire [NUME-COPIE] | stare | mentenanta pornit|oprit');
