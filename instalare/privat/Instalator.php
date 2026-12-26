<?php

/*
 * Instalatorul Gelateria da Michele pentru găzduire cPanel (fără SSH, Composer sau Node).
 *
 * Acest fișier stă în zona PRIVATĂ (<privat>/instalare/) și este încărcat de public_html/install.php.
 * În același director se află:
 *   token.hash      amprenta SHA-256 a tokenului de instalare (tokenul propriu-zis NU este în pachet)
 *   stare.json      starea instalării în curs (loturi finalizate) — permite reluarea după întrerupere
 *   incercari.json  contorul de tokenuri greșite
 *   sesiuni/        sesiunile PHP ale instalatorului
 *   instalat.lock   blocarea persistentă de după instalare (există și o copie în storage/app/private)
 *   instalare.log   jurnal fără secrete
 *
 * Reguli: tokenul se primește numai prin POST și nu se scrie nicăieri; nu există parolă implicită;
 * o bază de date care conține deja tabele este refuzată fără nicio modificare; nu se folosește migrate:fresh.
 */

declare(strict_types=1);

namespace Gdm\Instalare;

use PDO;
use Throwable;

final class Instalator
{
    private const PHP_MINIM = '8.3.0';
    private const EXTENSII = ['ctype', 'dom', 'fileinfo', 'filter', 'gd', 'hash', 'json', 'mbstring', 'openssl', 'pcre', 'pdo', 'pdo_mysql', 'session', 'tokenizer', 'xml'];
    private const EXTENSII_RECOMANDATE = ['zip' => 'necesară pentru aplicarea pachetelor de actualizare', 'intl' => 'formatare de date și numere', 'curl' => 'trimiteri către servicii externe'];
    private const PASI = ['verificari' => 'Verificări', 'site' => 'Adresa site-ului', 'baza' => 'Baza de date', 'smtp' => 'E-mail (SMTP)',
        'admin' => 'Administrator', 'import' => 'Import de conținut', 'rezumat' => 'Rezumat', 'executie' => 'Instalare'];
    private const MAX_INCERCARI = 5;
    private const BLOCARE_SECUNDE = 900;

    private string $dir;
    private string $nonce;
    /** @var \Closure(): never */
    private \Closure $refuz;

    public function __construct(private string $privat, private string $public, \Closure $refuz)
    {
        $this->privat = rtrim((string) (realpath($privat) ?: $privat), '/');
        $this->public = rtrim((string) (realpath($public) ?: $public), '/');
        $this->dir = $this->privat.'/instalare';
        $this->refuz = $refuz;
        $this->nonce = bin2hex(random_bytes(12));
    }

    public function ruleaza(): void
    {
        // 1. După instalare (sau fără amprenta tokenului) instalatorul nu dezvăluie nimic.
        if ($this->esteBlocat() || ! is_file($this->dir.'/token.hash')) {
            ($this->refuz)();
        }

        header('Content-Type: text/html; charset=utf-8');
        header('Cache-Control: no-store, max-age=0');
        header('X-Robots-Tag: noindex, nofollow');
        header('X-Frame-Options: DENY');
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: no-referrer');
        header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; script-src 'nonce-{$this->nonce}'; connect-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");

        // Niciun parametru în adresă: tokenul și datele circulă numai prin POST.
        if (($_SERVER['QUERY_STRING'] ?? '') !== '') {
            $this->redirect();
        }

        $this->pornesteSesiunea();
        $post = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';

        if (empty($_SESSION['gdm']['auth'])) {
            $post ? $this->verificaToken() : $this->paginaToken();

            return;
        }

        if ($post) {
            if (! hash_equals((string) ($_SESSION['gdm']['csrf'] ?? ''), (string) ($_POST['_csrf'] ?? ''))) {
                $this->mesaj('eroare', 'Formularul a expirat. Reîncercați.');
                $this->redirect();
            }
            $this->trateazaPost((string) ($_POST['actiune'] ?? ''));

            return;
        }
        $this->afiseazaPas();
    }

    // ------------------------------------------------------------------ blocare, sesiune, token

    private function esteBlocat(): bool
    {
        return is_file($this->dir.'/instalat.lock') || is_file($this->privat.'/storage/app/private/instalat.lock');
    }

    private function esteHttps(): bool
    {
        return (! empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off')
            || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https'
            || (int) ($_SERVER['SERVER_PORT'] ?? 0) === 443;
    }

    private function esteLocal(): bool
    {
        $gazda = strtolower((string) preg_replace('/:\d+$/', '', (string) ($_SERVER['HTTP_HOST'] ?? '')));

        return in_array($gazda, ['localhost', '127.0.0.1', '[::1]'], true) && in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true);
    }

    private function pornesteSesiunea(): void
    {
        $cale = $this->dir.'/sesiuni';
        if (! is_dir($cale) && ! @mkdir($cale, 0700, true) && ! is_dir($cale)) {
            $this->pagina('Instalare imposibilă', '<p class="eroare">Directorul privat <code>instalare/</code> nu poate fi scris. Setați permisiunea 755 pe directorul <code>'
                .$this->e(basename($this->privat)).'/instalare</code> din File Manager și reîncărcați pagina.</p>', false);
            exit;
        }
        ini_set('session.save_path', $cale);
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.use_trans_sid', '0');
        ini_set('session.gc_maxlifetime', '7200');
        session_name('gdm_instalare');
        session_set_cookie_params(['lifetime' => 0, 'path' => rtrim(dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/')), '/').'/',
            'secure' => $this->esteHttps(), 'httponly' => true, 'samesite' => 'Strict']);
        session_start();
    }

    private function paginaToken(): void
    {
        $avertizare = '';
        if (! $this->esteHttps()) {
            $avertizare = $this->esteLocal()
                ? '<p class="atentie">Conexiune locală fără HTTPS (mediu de test). Pe hosting instalarea se face numai prin HTTPS.</p>'
                : '<p class="eroare">Conexiunea nu este securizată (HTTPS). Activați certificatul SSL al domeniului din cPanel (SSL/TLS Status → Run AutoSSL) și deschideți această pagină cu <code>https://</code>. Tokenul nu se trimite prin conexiuni nesecurizate.</p>';
        }
        if (! $this->esteHttps() && ! $this->esteLocal()) {
            $this->pagina('Instalare — conexiune nesecurizată', $avertizare.$this->mesaje(), false);

            return;
        }
        $this->pagina('Instalare — token', $avertizare.$this->mesaje()
            .'<p>Introduceți tokenul de instalare primit separat (fișierul <code>…-TOKEN-INSTALARE.txt</code> generat odată cu pachetul). Tokenul nu se află pe server.</p>'
            .'<form method="post" autocomplete="off"><label>Token de instalare<input type="password" name="token" required autofocus maxlength="200" autocomplete="off"></label>'
            .'<button type="submit">Continuă</button></form>', false);
    }

    private function verificaToken(): void
    {
        if (! $this->esteHttps() && ! $this->esteLocal()) {
            $this->mesaj('eroare', 'Tokenul nu este acceptat prin conexiuni nesecurizate. Folosiți https://.');
            $this->redirect();
        }
        $fisier = $this->dir.'/incercari.json';
        $inc = is_file($fisier) ? (json_decode((string) file_get_contents($fisier), true) ?: []) : [];
        $inc += ['numar' => 0, 'blocat_pana' => 0];
        if ($inc['blocat_pana'] > time()) {
            $this->jurnal('token refuzat: instalator blocat temporar');
            $this->mesaj('eroare', 'Prea multe încercări greșite. Reîncercați peste '.(int) ceil(($inc['blocat_pana'] - time()) / 60).' minute.');
            $this->redirect();
        }
        $token = trim((string) ($_POST['token'] ?? ''));
        $asteptat = trim((string) file_get_contents($this->dir.'/token.hash'));
        $corect = $token !== '' && str_starts_with($asteptat, 'sha256:') && hash_equals(substr($asteptat, 7), hash('sha256', $token));
        if (! $corect) {
            $inc['numar']++;
            if ($inc['numar'] >= self::MAX_INCERCARI) {
                $inc = ['numar' => 0, 'blocat_pana' => time() + self::BLOCARE_SECUNDE];
            }
            $this->scrieAtomic($fisier, (string) json_encode($inc));
            $this->jurnal('token greșit');
            usleep(400000);
            $this->mesaj('eroare', 'Token incorect.');
            $this->redirect();
        }
        @unlink($fisier);
        session_regenerate_id(true);
        $_SESSION['gdm'] = ['auth' => true, 'csrf' => bin2hex(random_bytes(24)), 'pas' => 'verificari', 'date' => []];
        $this->jurnal('token acceptat');
        $this->redirect();
    }

    // ------------------------------------------------------------------ navigare

    private function stare(): ?array
    {
        $f = $this->dir.'/stare.json';
        $s = is_file($f) ? json_decode((string) file_get_contents($f), true) : null;

        return is_array($s) ? $s : null;
    }

    private function scrieStare(array $s): void
    {
        $this->scrieAtomic($this->dir.'/stare.json', (string) json_encode($s, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /** Instalarea a început efectiv (configurația privată este scrisă): de aici se poate doar relua. */
    private function inExecutie(): bool
    {
        $s = $this->stare();

        return $s !== null && in_array('config', $s['finalizate'] ?? [], true) && is_file($this->privat.'/.env');
    }

    private function afiseazaPas(): void
    {
        if ($this->inExecutie()) {
            $this->paginaExecutie();

            return;
        }
        $pas = $_SESSION['gdm']['pas'] ?? 'verificari';
        $d = $_SESSION['gdm']['date'] ?? [];
        match ($pas) {
            'site' => $this->paginaSite($d),
            'baza' => $this->paginaBaza($d),
            'smtp' => $this->paginaSmtp($d),
            'admin' => $this->paginaAdmin($d),
            'import' => $this->paginaImport($d),
            'rezumat' => $this->paginaRezumat($d),
            default => $this->paginaVerificari(),
        };
    }

    private function trateazaPost(string $actiune): void
    {
        if ($this->inExecutie()) {
            if (in_array($actiune, ['lot', 'curata'], true)) {
                $this->ruleazaLot($actiune === 'curata');
            }
            $this->redirect();
        }
        if ($actiune === 'inapoi') {
            $chei = array_keys(self::PASI);
            $i = array_search($_SESSION['gdm']['pas'] ?? 'verificari', $chei, true);
            $_SESSION['gdm']['pas'] = $chei[max(0, (int) $i - 1)];
            $this->redirect();
        }
        // Niciun pas nu este acceptat înaintea verificărilor reușite ale serverului (nici prin cereri construite manual).
        if ($actiune !== 'verificari' && empty($_SESSION['gdm']['verificat'])) {
            $this->mergiLa('verificari');
        }
        match ($actiune) {
            'verificari' => $this->postVerificari(),
            'site' => $this->postSite(),
            'baza' => $this->postBaza(),
            'smtp' => $this->postSmtp(),
            'admin' => $this->postAdmin(),
            'import' => $this->postImport(),
            'porneste' => $this->postPorneste(),
            default => null,
        };
        $this->redirect();
    }

    private function mergiLa(string $pas): never
    {
        $_SESSION['gdm']['pas'] = $pas;
        $this->redirect();
    }

    // ------------------------------------------------------------------ pasul 1: verificări

    /** @return array<int, array{0: string, 1: string, 2: string}> [denumire, stare ok|atentie|eroare, detalii] */
    private function verificari(): array
    {
        $r = [];
        $r[] = ['Versiunea PHP (minimum '.self::PHP_MINIM.')', version_compare(PHP_VERSION, self::PHP_MINIM, '>=') ? 'ok' : 'eroare',
            PHP_VERSION.(version_compare(PHP_VERSION, self::PHP_MINIM, '>=') ? '' : ' — alegeți PHP 8.3 sau mai nou din cPanel → MultiPHP Manager / Select PHP Version')];
        $lipsa = array_values(array_filter(self::EXTENSII, fn ($x) => ! extension_loaded($x)));
        $r[] = ['Extensii PHP obligatorii', $lipsa ? 'eroare' : 'ok', $lipsa ? 'Lipsesc: '.implode(', ', $lipsa).' — activați-le din cPanel → Select PHP Version → Extensions' : implode(', ', self::EXTENSII)];
        foreach (self::EXTENSII_RECOMANDATE as $x => $rol) {
            if (! extension_loaded($x)) {
                $r[] = ["Extensia recomandată „{$x}”", 'atentie', 'Lipsește ('.$rol.').'];
            }
        }

        // Zona privată nu are voie să fie accesibilă din web.
        $privat = (string) realpath($this->privat);
        $expus = [];
        foreach (array_unique(array_filter([(string) realpath($this->public), (string) realpath((string) ($_SERVER['DOCUMENT_ROOT'] ?? ''))])) as $radacina) {
            if ($privat === $radacina || str_starts_with($privat.'/', rtrim($radacina, '/').'/')) {
                $expus[] = $radacina;
            }
        }
        if (preg_match('#/(public_html|www|htdocs)(/|$)#', $privat)) {
            $expus[] = 'calea conține un director public (public_html / www / htdocs)';
        }
        $r[] = ['Zona privată este în afara directorului public', $expus ? 'eroare' : 'ok',
            $expus ? 'Directorul privat ('.$privat.') se află într-o zonă servită public: '.implode('; ', $expus).'. Mutați-l în afara public_html și corectați cale-aplicatie.php. Instalarea este oprită.' : $privat];

        $pachet = $this->verificaPachet();
        $r[] = ['Pachet extras complet (sume de control)', $pachet[0], $pachet[1]];

        $nescris = [];
        foreach (['', 'instalare', 'bootstrap/cache', 'storage/app/private', 'storage/app/public', 'storage/app/import', 'storage/framework/cache/data',
            'storage/framework/sessions', 'storage/framework/views', 'storage/logs'] as $rel) {
            $cale = rtrim($this->privat.'/'.$rel, '/');
            if (! is_dir($cale)) {
                @mkdir($cale, 0755, true);
            }
            if (! $this->seScrie($cale)) {
                $nescris[] = basename($this->privat).($rel ? '/'.$rel : '');
            }
        }
        $media = $this->public.'/media';
        if (! is_dir($media)) {
            @mkdir($media, 0755, true);
        }
        if (! $this->seScrie($media)) {
            $nescris[] = 'public: media';
        }
        $r[] = ['Directoare cu drept de scriere', $nescris ? 'eroare' : 'ok', $nescris ? 'Nu se pot scrie: '.implode(', ', $nescris).' — setați permisiunea 755 din File Manager' : 'storage, bootstrap/cache, instalare, media'];
        $r[] = ['Protecția directorului media (.htaccess)', is_file($media.'/.htaccess') ? 'ok' : 'eroare',
            is_file($media.'/.htaccess') ? 'media/.htaccess prezent: scripturile încărcate nu se execută' : 'Lipsește media/.htaccess — reîncărcați conținutul public_html din pachet (activați „Show Hidden Files” în File Manager).'];
        $r[] = ['Fișierul .htaccess din rădăcina publică', is_file($this->public.'/.htaccess') ? 'ok' : 'eroare',
            is_file($this->public.'/.htaccess') ? 'prezent' : 'Lipsește .htaccess — fără el adresele site-ului nu funcționează. Reîncărcați fișierele (cu „Show Hidden Files”).'];

        $liber = @disk_free_space($this->privat);
        $r[] = ['Spațiu liber pe disc', $liber === false ? 'atentie' : ($liber < 300 * 1048576 ? 'atentie' : 'ok'),
            $liber === false ? 'Nu poate fi determinat de PHP; verificați în cPanel (Disk Usage).' : number_format($liber / 1048576, 0, ',', '.').' MB liberi (recomandat cel puțin 300 MB)'];
        $timp = (int) ini_get('max_execution_time');
        $r[] = ['Limita de execuție PHP', $timp !== 0 && $timp < 30 ? 'atentie' : 'ok', ($timp === 0 ? 'nelimitată' : $timp.' secunde').' — instalarea rulează în loturi scurte și poate fi reluată'];
        $mem = $this->octeti((string) ini_get('memory_limit'));
        $r[] = ['Memoria PHP', $mem !== -1 && $mem < 128 * 1048576 ? 'atentie' : 'ok', ini_get('memory_limit').' (recomandat cel puțin 128M)'];
        $r[] = ['Limita de încărcare fișiere', 'ok', 'upload_max_filesize='.ini_get('upload_max_filesize').', post_max_size='.ini_get('post_max_size')];
        $r[] = ['Conexiune HTTPS', $this->esteHttps() ? 'ok' : 'atentie', $this->esteHttps() ? 'activă' : 'Inactivă (acceptată doar pe mediul local de test).'];

        return $r;
    }

    /** Compară fișierele extrase cu MANIFEST.sha256 din pachet (detectează încărcări sau extrageri incomplete). */
    private function verificaPachet(): array
    {
        $manifest = $this->dir.'/MANIFEST.sha256';
        if (! is_file($manifest)) {
            return ['eroare', 'Lipsește instalare/MANIFEST.sha256 — pachetul nu a fost extras complet.'];
        }
        [$total, $rele] = [0, []];
        foreach (file($manifest, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $linie) {
            if (! preg_match('/^([0-9a-f]{64})  (app-private|public_html)\/(.+)$/', $linie, $m)) {
                continue;
            }
            $total++;
            $cale = ($m[2] === 'app-private' ? $this->privat : $this->public).'/'.$m[3];
            if (! is_file($cale) || ! hash_equals($m[1], (string) hash_file('sha256', $cale))) {
                $rele[] = $m[2].'/'.$m[3];
            }
        }
        if ($total === 0) {
            return ['eroare', 'MANIFEST.sha256 este gol sau deteriorat.'];
        }
        if ($rele) {
            return ['eroare', count($rele).' din '.$total.' fișiere lipsesc sau diferă de pachet, de exemplu: '.implode(', ', array_slice($rele, 0, 5)).'. Extrageți din nou arhiva.'];
        }

        return ['ok', $total.' fișiere verificate, toate identice cu pachetul (versiunea '.$this->versiune().')'];
    }

    private function paginaVerificari(): void
    {
        $v = $this->verificari();
        $blocat = (bool) array_filter($v, fn ($x) => $x[1] === 'eroare');
        $html = '<table><tbody>';
        foreach ($v as [$nume, $stare, $detalii]) {
            $html .= '<tr class="'.$stare.'"><th>'.$this->e($nume).'</th><td><strong>'.['ok' => 'în regulă', 'atentie' => 'atenție', 'eroare' => 'EROARE'][$stare].'</strong> — '.$this->e($detalii).'</td></tr>';
        }
        $html .= '<tr id="rescriere" class="atentie"><th>Rescrierea adreselor (mod_rewrite / .htaccess)</th><td><strong>se verifică…</strong> — dacă mesajul nu se schimbă, verificarea nu a putut rula (JavaScript dezactivat).</td></tr>';
        $html .= '</tbody></table>';
        $html .= $blocat
            ? '<p class="eroare">Instalarea nu poate continua până la rezolvarea punctelor marcate „EROARE”. Corectați și reîncărcați pagina.</p>'
            : '<form method="post">'.$this->csrf('verificari').'<input type="hidden" name="rescriere" id="rescriere-camp" value="neverificat"><button type="submit">Continuă</button></form>';
        $html .= '<script nonce="'.$this->nonce.'">fetch("gdm-verificare-rescriere",{cache:"no-store"}).then(r=>r.text()).then(t=>{var ok=t.trim()==="rescriere-ok",'
            .'r=document.getElementById("rescriere");r.className=ok?"ok":"atentie";r.lastChild.innerHTML=ok?"<strong>în regulă</strong> — adresele sunt rescrise către aplicație":'
            .'"<strong>atenție</strong> — rescrierea nu a putut fi confirmată; verificați că .htaccess a fost încărcat și că mod_rewrite este activ";'
            .'var c=document.getElementById("rescriere-camp");if(c)c.value=ok?"ok":"esuat";}).catch(function(){});</script>';
        $this->pagina('Verificarea serverului', $this->mesaje().$html);
    }

    private function postVerificari(): void
    {
        if (array_filter($this->verificari(), fn ($x) => $x[1] === 'eroare')) {
            $_SESSION['gdm']['verificat'] = false;
            $this->redirect();
        }
        $_SESSION['gdm']['verificat'] = true;
        $_SESSION['gdm']['date']['rescriere'] = in_array($_POST['rescriere'] ?? '', ['ok', 'esuat'], true) ? $_POST['rescriere'] : 'neverificat';
        $this->mergiLa('site');
    }

    // ------------------------------------------------------------------ pasul 2: adresa și fusul orar

    private function paginaSite(array $d): void
    {
        $implicit = ($this->esteHttps() ? 'https' : 'http').'://'.($_SERVER['HTTP_HOST'] ?? 'exemplu.ro').rtrim(dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
        $fus = $d['fus'] ?? 'Europe/Bucharest';
        $optiuni = '';
        foreach (timezone_identifiers_list() as $z) {
            $optiuni .= '<option'.($z === $fus ? ' selected' : '').'>'.$this->e($z).'</option>';
        }
        $this->pagina('Adresa site-ului', $this->mesaje().'<form method="post">'.$this->csrf('site')
            .'<label>Adresa publică a site-ului (fără „/” la final)<input type="url" name="url" required value="'.$this->e($d['url'] ?? $implicit).'"></label>'
            .'<label>Fus orar<select name="fus">'.$optiuni.'</select></label>'
            .$this->butoane().'</form>');
    }

    private function postSite(): void
    {
        $url = rtrim(trim((string) ($_POST['url'] ?? '')), '/');
        $fus = (string) ($_POST['fus'] ?? '');
        $p = parse_url($url);
        if (! $p || ! in_array($p['scheme'] ?? '', ['http', 'https'], true) || empty($p['host']) || isset($p['query']) || isset($p['fragment']) || preg_match('/[\s"\'<>]/', $url)) {
            $this->mesaj('eroare', 'Adresa nu este validă. Exemplu: https://gelateriadamichele.ro');
            $this->redirect();
        }
        if (! in_array($fus, timezone_identifiers_list(), true)) {
            $this->mesaj('eroare', 'Fus orar necunoscut.');
            $this->redirect();
        }
        if ($p['scheme'] === 'http' && ! $this->esteLocal()) {
            $this->mesaj('eroare', 'Adresa trebuie să înceapă cu https://.');
            $this->redirect();
        }
        $_SESSION['gdm']['date']['url'] = $url;
        $_SESSION['gdm']['date']['fus'] = $fus;
        $this->mergiLa('baza');
    }

    // ------------------------------------------------------------------ pasul 3: baza de date

    private function paginaBaza(array $d): void
    {
        $b = $d['baza'] ?? [];
        $this->pagina('Baza de date', $this->mesaje()
            .'<p>Creați în cPanel (MySQL® Databases) o bază de date <strong>goală</strong> și un utilizator cu <em>ALL PRIVILEGES</em> pe ea, apoi completați datele de mai jos. '
            .'Instalatorul nu șterge și nu suprascrie nimic: dacă baza conține deja tabele, instalarea se oprește.</p>'
            .'<form method="post" autocomplete="off">'.$this->csrf('baza')
            .'<label>Server (de regulă „localhost”)<input name="gazda" required value="'.$this->e($b['gazda'] ?? 'localhost').'"></label>'
            .'<label>Port<input name="port" required inputmode="numeric" value="'.$this->e((string) ($b['port'] ?? '3306')).'"></label>'
            .'<label>Numele bazei de date<input name="nume" required value="'.$this->e($b['nume'] ?? '').'"></label>'
            .'<label>Utilizatorul bazei de date<input name="utilizator" required value="'.$this->e($b['utilizator'] ?? '').'"></label>'
            .'<label>Parola utilizatorului'.(isset($b['parola']) ? ' (lăsați gol pentru a păstra parola deja introdusă)' : '').'<input type="password" name="parola" autocomplete="new-password"></label>'
            .$this->butoane('Testează conexiunea și continuă').'</form>');
    }

    private function conecteaza(array $b): PDO
    {
        return new PDO(sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $b['gazda'], $b['port'], $b['nume']), $b['utilizator'], $b['parola'],
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 8, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_NUM]);
    }

    /** @return array{0: bool, 1: string} [în regulă, mesaj] — nu modifică nimic într-o bază care conține tabele. */
    private function testeazaBaza(array $b, bool $probaScriere): array
    {
        try {
            $pdo = $this->conecteaza($b);
        } catch (Throwable $e) {
            $cod = $e instanceof \PDOException ? (int) ($e->errorInfo[1] ?? 0) : 0;

            return [false, 'Conexiunea a eșuat'.match ($cod) {
                1045 => ': utilizator sau parolă greșite.',
                1044, 1049 => ': baza de date nu există sau utilizatorul nu are acces la ea.',
                2002, 2003, 2005 => ': serverul nu răspunde (verificați numele serverului și portul).',
                default => ' (cod '.$cod.').',
            }];
        }
        $tabele = $pdo->query('SHOW FULL TABLES')->fetchAll();
        if ($tabele) {
            return [false, 'Baza de date „'.$b['nume'].'” NU este goală: conține deja tabele (număr: '.count($tabele).'; de exemplu „'.$tabele[0][0].'”). '
                .'Instalarea a fost oprită și nu s-a modificat nimic. Creați o bază de date nouă, goală, sau restaurați aplicația din backup conform procedurii de restaurare.'];
        }
        $motor = (string) $pdo->query('SELECT @@default_storage_engine')->fetchColumn();
        if (strcasecmp($motor, 'InnoDB') !== 0) {
            return [false, 'Motorul implicit al serverului este „'.$motor.'”, nu InnoDB. Cereți furnizorului de găzduire activarea InnoDB ca motor implicit.'];
        }
        $charset = $pdo->query("SHOW CHARACTER SET LIKE 'utf8mb4'")->fetchAll();
        if (! $charset) {
            return [false, 'Serverul nu oferă setul de caractere utf8mb4.'];
        }
        if ($probaScriere) {
            try {
                $pdo->exec('CREATE TABLE `gdm_proba_instalare` (`id` INT PRIMARY KEY) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
                $pdo->exec('ALTER TABLE `gdm_proba_instalare` ADD INDEX `proba` (`id`)');
                $pdo->exec('DROP TABLE `gdm_proba_instalare`');
            } catch (Throwable) {
                try {
                    $pdo->exec('DROP TABLE IF EXISTS `gdm_proba_instalare`');
                } catch (Throwable) {
                }

                return [false, 'Utilizatorul nu are drepturi suficiente (CREATE / ALTER / INDEX / DROP). Acordați ALL PRIVILEGES pe această bază din cPanel → MySQL® Databases.'];
            }
        }

        return [true, 'Conexiune reușită: '.$pdo->query('SELECT VERSION()')->fetchColumn().', bază goală, InnoDB, utf8mb4.'];
    }

    private function postBaza(): void
    {
        $vechi = $_SESSION['gdm']['date']['baza'] ?? [];
        $b = ['gazda' => trim((string) ($_POST['gazda'] ?? '')), 'port' => (int) ($_POST['port'] ?? 0), 'nume' => trim((string) ($_POST['nume'] ?? '')),
            'utilizator' => trim((string) ($_POST['utilizator'] ?? '')), 'parola' => (string) ($_POST['parola'] ?? '')];
        if ($b['parola'] === '' && isset($vechi['parola'])) {
            $b['parola'] = $vechi['parola'];
        }
        $_SESSION['gdm']['date']['baza'] = array_diff_key($b, ['parola' => 1]) + array_intersect_key($vechi, ['parola' => 1]);
        if (! preg_match('/^[A-Za-z0-9._:\-\[\]]{1,190}$/', $b['gazda']) || $b['port'] < 1 || $b['port'] > 65535
            || ! preg_match('/^[A-Za-z0-9_\-$]{1,64}$/', $b['nume']) || ! preg_match('/^[^\s\x00-\x1f]{1,80}$/', $b['utilizator']) || preg_match('/[\x00-\x1f]/', $b['parola'])) {
            $this->mesaj('eroare', 'Date invalide. Verificați serverul, portul, numele bazei și utilizatorul.');
            $this->redirect();
        }
        [$ok, $mesaj] = $this->testeazaBaza($b, true);
        $this->jurnal('test bază de date: '.($ok ? 'reușit' : 'refuzat'));
        if (! $ok) {
            $this->mesaj('eroare', $mesaj);
            $this->redirect();
        }
        $_SESSION['gdm']['date']['baza'] = $b;
        $this->mesaj('ok', $mesaj);
        $this->mergiLa('smtp');
    }

    // ------------------------------------------------------------------ pasul 4: SMTP (opțional)

    private function paginaSmtp(array $d): void
    {
        $s = $d['smtp'] ?? [];
        $sec = $s['securitate'] ?? 'tls';
        $this->pagina('E-mail (SMTP) — opțional', $this->mesaje()
            .'<p>SMTP este folosit pentru notificările de cereri și pentru resetarea parolei. Puteți sări peste acest pas: mesajele vor fi scrise doar în jurnalul privat până la configurare.</p>'
            .'<form method="post" autocomplete="off">'.$this->csrf('smtp')
            .'<label class="bifa"><input type="checkbox" name="activ" value="1"'.(! empty($s['activ']) ? ' checked' : '').'> Configurez SMTP acum</label>'
            .'<label>Server SMTP<input name="gazda" value="'.$this->e($s['gazda'] ?? '').'" placeholder="mail.domeniul-dvs.ro"></label>'
            .'<label>Port<input name="port" inputmode="numeric" value="'.$this->e((string) ($s['port'] ?? '465')).'"></label>'
            .'<label>Securitate<select name="securitate"><option value="ssl"'.($sec === 'ssl' ? ' selected' : '').'>SSL/TLS (port 465)</option><option value="tls"'.($sec === 'tls' ? ' selected' : '').'>STARTTLS (port 587)</option></select></label>'
            .'<label>Utilizator (adresa de e-mail creată în cPanel)<input name="utilizator" value="'.$this->e($s['utilizator'] ?? '').'"></label>'
            .'<label>Parolă'.(isset($s['parola']) ? ' (lăsați gol pentru a o păstra)' : '').'<input type="password" name="parola" autocomplete="new-password"></label>'
            .'<label>Adresa expeditorului<input type="email" name="expeditor" value="'.$this->e($s['expeditor'] ?? '').'"></label>'
            .'<label>Adresa care primește notificările de cereri (opțional; implicit adresa administratorului)<input type="email" name="notificari" value="'.$this->e($s['notificari'] ?? '').'"></label>'
            .$this->butoane().'</form>');
    }

    private function postSmtp(): void
    {
        if (empty($_POST['activ'])) {
            $_SESSION['gdm']['date']['smtp'] = ['activ' => false];
            $this->mergiLa('admin');
        }
        $vechi = $_SESSION['gdm']['date']['smtp'] ?? [];
        $s = ['activ' => true, 'gazda' => trim((string) ($_POST['gazda'] ?? '')), 'port' => (int) ($_POST['port'] ?? 0),
            'securitate' => ($_POST['securitate'] ?? '') === 'ssl' ? 'ssl' : 'tls', 'utilizator' => trim((string) ($_POST['utilizator'] ?? '')),
            'parola' => (string) ($_POST['parola'] ?? '') !== '' ? (string) $_POST['parola'] : (string) ($vechi['parola'] ?? ''),
            'expeditor' => trim((string) ($_POST['expeditor'] ?? '')), 'notificari' => trim((string) ($_POST['notificari'] ?? ''))];
        $_SESSION['gdm']['date']['smtp'] = $s;
        if (! preg_match('/^[A-Za-z0-9.\-]{1,190}$/', $s['gazda']) || $s['port'] < 1 || $s['port'] > 65535 || ! filter_var($s['expeditor'], FILTER_VALIDATE_EMAIL)
            || ($s['notificari'] !== '' && ! filter_var($s['notificari'], FILTER_VALIDATE_EMAIL)) || preg_match('/[\x00-\x1f]/', $s['utilizator'].$s['parola'])) {
            $this->mesaj('eroare', 'Date SMTP invalide. Verificați serverul, portul și adresele de e-mail.');
            $this->redirect();
        }
        // Probă simplă de conectare; nu se trimite niciun mesaj. Un eșec nu blochează instalarea.
        $fir = @fsockopen(($s['securitate'] === 'ssl' ? 'ssl://' : '').$s['gazda'], $s['port'], $cod, $text, 6);
        if ($fir) {
            fclose($fir);
            $this->mesaj('ok', 'Serverul SMTP răspunde pe portul '.$s['port'].'. Trimiterea efectivă se verifică după instalare, din formularul de contact.');
        } else {
            $this->mesaj('atentie', 'Serverul SMTP nu a răspuns la proba de conectare. Datele au fost păstrate; le puteți corecta acum (Înapoi) sau ulterior, în fișierul privat .env.');
        }
        $this->mergiLa('admin');
    }

    // ------------------------------------------------------------------ pasul 5: administrator

    private function paginaAdmin(array $d): void
    {
        $a = $d['admin'] ?? [];
        $this->pagina('Administratorul inițial', $this->mesaje()
            .'<p>Nu există cont sau parolă implicită. Alegeți o parolă puternică: cel puțin 12 caractere, cu literă mică, literă mare, cifră și simbol. '
            .'La prima autentificare, contul de administrator este obligat să activeze verificarea în doi pași (aplicație de tip Authenticator).</p>'
            .'<form method="post" autocomplete="off">'.$this->csrf('admin')
            .'<label>Nume<input name="nume" required maxlength="120" value="'.$this->e($a['nume'] ?? '').'"></label>'
            .'<label>E-mail<input type="email" name="email" required maxlength="190" value="'.$this->e($a['email'] ?? '').'"></label>'
            .'<label>Parolă<input type="password" name="parola" required minlength="12" autocomplete="new-password"></label>'
            .'<label>Confirmarea parolei<input type="password" name="parola2" required minlength="12" autocomplete="new-password"></label>'
            .$this->butoane().'</form>');
    }

    private function postAdmin(): void
    {
        $nume = trim((string) ($_POST['nume'] ?? ''));
        $email = strtolower(trim((string) ($_POST['email'] ?? '')));
        $parola = (string) ($_POST['parola'] ?? '');
        $_SESSION['gdm']['date']['admin'] = ['nume' => $nume, 'email' => $email] + array_intersect_key($_SESSION['gdm']['date']['admin'] ?? [], ['hash' => 1]);
        $erori = [];
        if ($nume === '' || mb_strlen($nume) > 120 || preg_match('/[\x00-\x1f<>]/', $nume)) {
            $erori[] = 'Numele este obligatoriu.';
        }
        if (! filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) {
            $erori[] = 'Adresa de e-mail nu este validă.';
        }
        if ($parola !== (string) ($_POST['parola2'] ?? '')) {
            $erori[] = 'Parolele nu coincid.';
        }
        if (strlen($parola) > 72) {
            $erori[] = 'Parola poate avea cel mult 72 de caractere.';
        }
        if (mb_strlen($parola) < 12 || ! preg_match('/\p{Ll}/u', $parola) || ! preg_match('/\p{Lu}/u', $parola) || ! preg_match('/\d/', $parola) || ! preg_match('/[^\p{L}\d\s]/u', $parola)) {
            $erori[] = 'Parola trebuie să aibă cel puțin 12 caractere și să conțină literă mică, literă mare, cifră și simbol.';
        }
        $mic = mb_strtolower($parola);
        foreach (array_filter([strstr($email, '@', true) ?: '', 'parola', 'password', 'gelateria', 'michele', '123456', 'qwerty']) as $slab) {
            if (mb_strlen($slab) >= 4 && str_contains($mic, mb_strtolower($slab))) {
                $erori[] = 'Parola nu poate conține cuvinte ușor de ghicit („'.$slab.'”).';
                break;
            }
        }
        if ($erori) {
            $this->mesaj('eroare', implode(' ', $erori));
            $this->redirect();
        }
        // Parola în clar nu se păstrează: din acest moment există numai amprenta bcrypt (cost 12, ca în aplicație).
        $_SESSION['gdm']['date']['admin']['hash'] = password_hash($parola, PASSWORD_BCRYPT, ['cost' => 12]);
        $this->mergiLa('import');
    }

    // ------------------------------------------------------------------ pasul 6: import de conținut (opțional)

    /** @return array<string, string> nume director => rezumat */
    private function pacheteImport(): array
    {
        $r = [];
        foreach (glob($this->privat.'/storage/app/import/*/content.json') ?: [] as $f) {
            $j = json_decode((string) file_get_contents($f), true);
            if (is_array($j) && is_file(dirname($f).'/checksums.json') && ! is_link(dirname($f)) && preg_match('/^[A-Za-z0-9][A-Za-z0-9._\-]{0,99}$/', basename(dirname($f)))) {
                $r[basename(dirname($f))] = count($j['pages'] ?? []).' pagini, '.count($j['media'] ?? []).' fișiere media';
            }
        }

        return $r;
    }

    private function paginaImport(array $d): void
    {
        $pachete = $this->pacheteImport();
        $ales = $d['import'] ?? '';
        $html = '<p>Opțional: importul pachetului de conținut public (produs de unealta de arhivare a vechiului site). Pachetul se încarcă din File Manager, dezarhivat, în directorul privat '
            .'<code>'.$this->e(basename($this->privat)).'/storage/app/import/NUME-PACHET/</code> (trebuie să conțină <code>content.json</code> și <code>checksums.json</code>). '
            .'Paginile importate rămân ciorne până la publicarea lor din panou. Importul poate fi făcut și ulterior.</p>';
        $html .= '<form method="post">'.$this->csrf('import').'<label class="bifa"><input type="radio" name="pachet" value=""'.($ales === '' ? ' checked' : '').'> Fără import acum</label>';
        foreach ($pachete as $nume => $rezumat) {
            $html .= '<label class="bifa"><input type="radio" name="pachet" value="'.$this->e($nume).'"'.($ales === $nume ? ' checked' : '').'> '.$this->e($nume).' — '.$this->e($rezumat).'</label>';
        }
        if (! $pachete) {
            $html .= '<p class="atentie">Nu a fost găsit niciun pachet valid în directorul privat „storage/app/import”.</p>';
        }
        $this->pagina('Import de conținut — opțional', $this->mesaje().$html.$this->butoane().'</form>');
    }

    private function postImport(): void
    {
        $pachet = (string) ($_POST['pachet'] ?? '');
        if ($pachet !== '' && ! isset($this->pacheteImport()[$pachet])) {
            $this->mesaj('eroare', 'Pachet necunoscut.');
            $this->redirect();
        }
        if ($pachet !== '' && ! $this->seScrie($this->privat.'/storage/app/import/'.$pachet)) {
            $this->mesaj('eroare', 'Directorul pachetului nu poate fi scris (este necesar pentru starea importului reluabil). Setați permisiunea 755.');
            $this->redirect();
        }
        $_SESSION['gdm']['date']['import'] = $pachet;
        $this->mergiLa('rezumat');
    }

    // ------------------------------------------------------------------ pasul 7: rezumat și pornire

    private function dateComplete(array $d): bool
    {
        return isset($d['url'], $d['fus'], $d['baza']['parola'], $d['smtp'], $d['admin']['hash'], $d['import']);
    }

    private function paginaRezumat(array $d): void
    {
        if (! $this->dateComplete($d)) {
            $this->mergiLa('verificari');
        }
        $smtp = ! empty($d['smtp']['activ']) ? $d['smtp']['gazda'].':'.$d['smtp']['port'].' ('.$d['smtp']['expeditor'].')' : 'neconfigurat (mesajele se scriu în jurnalul privat)';
        $randuri = ['Adresa site-ului' => $d['url'], 'Fus orar' => $d['fus'], 'Baza de date' => $d['baza']['nume'].' pe '.$d['baza']['gazda'].':'.$d['baza']['port'].' (utilizator '.$d['baza']['utilizator'].')',
            'SMTP' => $smtp, 'Administrator' => $d['admin']['nume'].' <'.$d['admin']['email'].'>', 'Import de conținut' => $d['import'] !== '' ? $d['import'] : 'fără',
            'Versiunea aplicației' => $this->versiune()];
        $html = '<table><tbody>';
        foreach ($randuri as $k => $v) {
            $html .= '<tr><th>'.$this->e($k).'</th><td>'.$this->e($v).'</td></tr>';
        }
        $html .= '</tbody></table><p>La pornire se scrie configurația privată (cu o cheie nouă a aplicației), apoi se creează tabelele în loturi. Dacă instalarea este întreruptă, redeschideți această pagină: se reia de unde a rămas.</p>';
        $this->pagina('Rezumat', $this->mesaje().$html.'<form method="post">'.$this->csrf('porneste').$this->butoane('Pornește instalarea').'</form>');
    }

    private function postPorneste(): void
    {
        $d = $_SESSION['gdm']['date'] ?? [];
        if (! $this->dateComplete($d)) {
            $this->mergiLa('verificari');
        }
        if (array_filter($this->verificari(), fn ($x) => $x[1] === 'eroare')) {
            $_SESSION['gdm']['verificat'] = false;
            $this->mergiLa('verificari');
        }
        // Ultima verificare înainte de orice scriere: baza trebuie să fie în continuare goală.
        [$ok, $mesaj] = $this->testeazaBaza($d['baza'], false);
        if (! $ok) {
            $this->mesaj('eroare', $mesaj);
            $this->mergiLa('baza');
        }
        $migrari = array_map(fn ($f) => basename($f, '.php'), glob($this->privat.'/database/migrations/*.php') ?: []);
        sort($migrari);
        $unitati = array_merge(['config'], array_map(fn ($m) => 'migrare:'.$m, $migrari), ['date-initiale', 'administrator'], $d['import'] !== '' ? ['import'] : [], ['finalizare']);
        $stare = ['versiune' => $this->versiune(), 'inceput_la' => date('c'), 'unitati' => $unitati, 'finalizate' => [], 'in_curs' => null, 'tabele_inainte' => [],
            'url' => $d['url'], 'admin' => $d['admin'], 'import' => $d['import'], 'raport_import' => null, 'eroare' => null];
        $this->scrieStare($stare);
        try {
            $this->scrieConfiguratia($d);
        } catch (Throwable $e) {
            @unlink($this->dir.'/stare.json');
            $this->jurnal('scrierea configurației a eșuat: '.get_class($e));
            $this->mesaj('eroare', 'Configurația privată nu a putut fi scrisă. Verificați dreptul de scriere pe directorul privat.');
            $this->redirect();
        }
        $stare['finalizate'][] = 'config';
        $this->scrieStare($stare);
        // Din acest moment datele sensibile sunt doar în .env; sesiunea păstrează numai autentificarea.
        $_SESSION['gdm']['date'] = [];
        $_SESSION['gdm']['pas'] = 'executie';
        $this->jurnal('configurația privată a fost scrisă; instalarea a pornit');
        $this->redirect();
    }

    /** Scriere atomică: fișier temporar în același director, apoi redenumire. */
    private function scrieConfiguratia(array $d): void
    {
        $https = str_starts_with($d['url'], 'https://');
        $s = $d['smtp'];
        $gazdaSite = (string) parse_url($d['url'], PHP_URL_HOST);
        $linii = [
            '# Configurația privată a aplicației, generată de instalator la '.date('Y-m-d H:i:s').'.',
            '# Conține secrete: nu se copiază în public_html și nu se trimite prin e-mail.',
            'APP_NAME' => 'Gelateria da Michele', 'APP_ENV' => 'production', 'APP_KEY' => 'base64:'.base64_encode(random_bytes(32)), 'APP_DEBUG' => 'false',
            'APP_TIMEZONE' => $d['fus'], 'APP_URL' => $d['url'], 'APP_LOCALE' => 'ro', 'APP_FALLBACK_LOCALE' => 'en', 'APP_MAINTENANCE_DRIVER' => 'file', 'BCRYPT_ROUNDS' => '12',
            '', 'LOG_CHANNEL' => 'stack', 'LOG_STACK' => 'daily', 'LOG_DEPRECATIONS_CHANNEL' => 'null', 'LOG_LEVEL' => 'warning',
            ' ', 'DB_CONNECTION' => 'mysql', 'DB_HOST' => $d['baza']['gazda'], 'DB_PORT' => (string) $d['baza']['port'], 'DB_DATABASE' => $d['baza']['nume'],
            'DB_USERNAME' => $d['baza']['utilizator'], 'DB_PASSWORD' => $d['baza']['parola'], 'DB_CHARSET' => 'utf8mb4', 'DB_COLLATION' => 'utf8mb4_unicode_ci',
            '  ', 'SESSION_DRIVER' => 'file', 'SESSION_LIFETIME' => '120', 'SESSION_ENCRYPT' => 'false', 'SESSION_PATH' => '/', 'SESSION_DOMAIN' => 'null',
            'SESSION_SECURE_COOKIE' => $https ? 'true' : 'false', 'CACHE_STORE' => 'file', 'QUEUE_CONNECTION' => 'sync', 'BROADCAST_CONNECTION' => 'log', 'FILESYSTEM_DISK' => 'local',
            '   ', '# Fișierele media publice se află în rădăcina publică a domeniului.', 'MEDIA_ROOT' => $this->public.'/media',
            '    ', 'MAIL_MAILER' => ! empty($s['activ']) ? 'smtp' : 'log',
        ];
        if (! empty($s['activ'])) {
            $linii = array_merge($linii, ['MAIL_SCHEME' => $s['securitate'] === 'ssl' ? 'smtps' : 'smtp', 'MAIL_HOST' => $s['gazda'], 'MAIL_PORT' => (string) $s['port'],
                'MAIL_USERNAME' => $s['utilizator'], 'MAIL_PASSWORD' => $s['parola']]);
        }
        $linii = array_merge($linii, ['MAIL_FROM_ADDRESS' => ! empty($s['activ']) ? $s['expeditor'] : 'no-reply@'.$gazdaSite, 'MAIL_FROM_NAME' => 'Gelateria da Michele',
            'MAIL_NOTIFY_TO' => ! empty($s['notificari']) ? $s['notificari'] : $d['admin']['email'],
            '     ', '# Retenția cererilor CRM închise, în luni. Gol = anonimizarea automată este dezactivată.', 'CRM_RETENTIE_LUNI' => '']);
        $text = '';
        foreach ($linii as $cheie => $valoare) {
            $text .= is_int($cheie) || trim((string) $cheie) === '' ? rtrim((string) $valoare)."\n" : $cheie.'='.$this->valoareEnv((string) $valoare)."\n";
        }
        $tinta = $this->privat.'/.env';
        $temp = $tinta.'.tmp-'.bin2hex(random_bytes(6));
        $fir = fopen($temp, 'x');
        if (! $fir) {
            throw new \RuntimeException('temp');
        }
        try {
            chmod($temp, 0600);
            if (fwrite($fir, $text) !== strlen($text) || ! fflush($fir)) {
                throw new \RuntimeException('scriere');
            }
            fclose($fir);
            $fir = null;
            if (! rename($temp, $tinta)) {
                throw new \RuntimeException('redenumire');
            }
        } finally {
            if ($fir) {
                fclose($fir);
            }
            if (is_file($temp)) {
                @unlink($temp);
            }
        }
    }

    /** Valoare sigură pentru .env: literal între apostrofuri; dacă valoarea conține apostrof, între ghilimele cu caracterele speciale precedate de „\”. */
    private function valoareEnv(string $v): string
    {
        if ($v === '' || preg_match('/^[A-Za-z0-9_.:\/@+\-]+$/', $v)) {
            return $v;
        }
        if (! str_contains($v, "'")) {
            return "'".$v."'";
        }

        return '"'.strtr($v, ['\\' => '\\\\', '"' => '\\"', '$' => '\\$']).'"';
    }

    // ------------------------------------------------------------------ pasul 8: execuție în loturi reluabile

    private const ETICHETE = ['config' => 'Configurația privată și cheia aplicației', 'date-initiale' => 'Date de bază (roluri, unități de măsură, locații și arome ca ciorne)',
        'administrator' => 'Contul de administrator', 'import' => 'Importul de conținut', 'finalizare' => 'Verificare finală și blocarea instalatorului'];

    private function paginaExecutie(): void
    {
        $s = $this->stare();
        $html = '<ol class="loturi">';
        foreach ($s['unitati'] as $u) {
            $gata = in_array($u, $s['finalizate'], true);
            $curent = $s['in_curs'] === $u;
            $eticheta = self::ETICHETE[$u] ?? 'Tabele: '.substr($u, 8);
            if ($u === 'import' && is_array($s['raport_import'] ?? null)) {
                $eticheta .= ' ('.$s['raport_import']['media_done'].'/'.$s['raport_import']['totals']['media'].' media, '.$s['raport_import']['pages_done'].'/'.$s['raport_import']['totals']['pages'].' pagini)';
            }
            $html .= '<li class="'.($gata ? 'ok' : ($curent ? 'eroare' : '')).'">'.$this->e($eticheta).' — <strong>'.($gata ? 'finalizat' : ($curent ? 'întrerupt' : 'în așteptare')).'</strong></li>';
        }
        $html .= '</ol>';
        if ($s['eroare']) {
            $html .= '<p class="eroare">'.$this->e($s['eroare']).'</p>';
        }
        if ($s['in_curs'] !== null && str_starts_with((string) $s['in_curs'], 'migrare:')) {
            $html .= '<p class="atentie">Lotul „'.$this->e(substr($s['in_curs'], 8)).'” a fost întrerupt în timpul execuției și poate fi aplicat doar parțial. '
                .'Pentru reluare se elimină numai tabelele create de acest lot (nicio altă tabelă nu este atinsă), apoi lotul se execută din nou.</p>'
                .'<form method="post">'.$this->csrf('curata').'<button type="submit">Curăță lotul întrerupt și reia</button></form>';
        } else {
            $ramase = count($s['unitati']) - count($s['finalizate']);
            $html .= '<p>'.($s['eroare'] ? 'Corectați problema și reluați.' : 'Loturi rămase: '.$ramase.'. Pagina continuă automat; dacă se oprește, apăsați butonul.').'</p>'
                .'<form method="post" id="lot">'.$this->csrf('lot').'<button type="submit">'.($s['eroare'] ? 'Reia instalarea' : 'Continuă').'</button></form>';
            if (! $s['eroare']) {
                $html .= '<script nonce="'.$this->nonce.'">setTimeout(function(){var f=document.getElementById("lot");f.querySelector("button").disabled=true;f.submit();},600);</script>';
            }
        }
        $this->pagina('Instalare în curs', $this->mesaje().$html);
    }

    private function ruleazaLot(bool $curata): void
    {
        $blocare = fopen($this->dir.'/executie.lock', 'c');
        if (! $blocare || ! flock($blocare, LOCK_EX | LOCK_NB)) {
            $this->mesaj('atentie', 'Un alt lot este în execuție. Așteptați câteva secunde.');

            return;
        }
        $s = $this->stare();
        $urmator = null;
        foreach ($s['unitati'] as $u) {
            if (! in_array($u, $s['finalizate'], true)) {
                $urmator = $u;
                break;
            }
        }
        if ($urmator === null) {
            return;
        }
        @set_time_limit(120);
        ignore_user_abort(true);
        try {
            $app = $this->aplicatie();
            if (str_starts_with($urmator, 'migrare:')) {
                if (! $this->lotMigrare($app, $s, substr($urmator, 8), $curata)) {
                    return; // lot întrerupt: pagina cere confirmarea explicită a curățării
                }
            } elseif ($s['in_curs'] !== null && str_starts_with((string) $s['in_curs'], 'migrare:')) {
                throw new \RuntimeException('Stare inconsistentă a instalării.');
            } elseif ($urmator === 'date-initiale') {
                // Doar datele de bază; datele demonstrative (DemoSeeder) nu fac parte din pachet și nu se rulează niciodată.
                $app->make(\Database\Seeders\BaselineSeeder::class)->setContainer($app)->__invoke();
            } elseif ($urmator === 'administrator') {
                $this->lotAdministrator($s);
            } elseif ($urmator === 'import') {
                if (! $this->lotImport($app, $s)) {
                    $s['eroare'] = null;
                    $this->scrieStare($s);

                    return; // importul mai are loturi; unitatea rămâne nefinalizată
                }
            } elseif ($urmator === 'finalizare') {
                $this->finalizeaza($app, $s);

                return;
            }
            $s['finalizate'][] = $urmator;
            $s['in_curs'] = null;
            $s['eroare'] = null;
            $this->scrieStare($s);
            $this->jurnal('lot finalizat: '.$urmator);
        } catch (Throwable $e) {
            $s = $this->stare() ?? $s;
            // Mesajul complet rămâne în jurnalul privat al aplicației; în pagină apare doar tipul erorii.
            $s['eroare'] = 'Lotul „'.(self::ETICHETE[$urmator] ?? $urmator).'” a eșuat ('.(new \ReflectionClass($e))->getShortName().'). Detalii în jurnalul privat instalare/instalare.log.';
            $this->scrieStare($s);
            $this->jurnal('lot eșuat: '.$urmator.' — '.get_class($e).': '.$this->faraSecrete($e->getMessage()));
        }
    }

    /** Pornește aplicația Laravel din zona privată (fără nicio comandă de consolă, fără exec). */
    private function aplicatie(): \Illuminate\Foundation\Application
    {
        require_once $this->privat.'/vendor/autoload.php';
        /** @var \Illuminate\Foundation\Application $app */
        $app = require $this->privat.'/bootstrap/app.php';
        $app->usePublicPath($this->public);
        $app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

        return $app;
    }

    private function tabele(): array
    {
        $t = array_map(fn ($r) => (string) array_values((array) $r)[0], \Illuminate\Support\Facades\DB::select('SHOW FULL TABLES'));
        sort($t);

        return $t;
    }

    /** Un fișier de migrare pe cerere. Starea „in_curs” se scrie înainte de execuție, ca o întrerupere să poată fi detectată. */
    private function lotMigrare(\Illuminate\Foundation\Application $app, array &$s, string $nume, bool $curata): bool
    {
        /** @var \Illuminate\Database\Migrations\Migrator $migrator */
        $migrator = $app->make('migrator');
        $repo = $migrator->getRepository();
        if (! $repo->repositoryExists()) {
            $repo->createRepository();
        }
        $fisier = $this->privat.'/database/migrations/'.$nume.'.php';
        if (in_array($nume, $repo->getRan(), true)) {
            return true; // lotul fusese înregistrat complet înainte de întrerupere
        }
        if ($s['in_curs'] === 'migrare:'.$nume) {
            if (! $curata) {
                return false;
            }
            // Curățare limitată la lotul întrerupt: metoda down() a migrării, apoi orice tabelă apărută după instantaneul luat înainte de lot.
            try {
                $migrator->requireFiles([$fisier]);
                $migrator->resolvePath($fisier)->down();
            } catch (Throwable) {
                // down() poate eșua dacă lotul nu ajunsese să creeze totul; diferența se tratează mai jos
            }
            $noi = array_diff($this->tabele(), $s['tabele_inainte']);
            if ($noi) {
                \Illuminate\Support\Facades\Schema::disableForeignKeyConstraints();
                foreach ($noi as $t) {
                    \Illuminate\Support\Facades\Schema::drop($t);
                }
                \Illuminate\Support\Facades\Schema::enableForeignKeyConstraints();
            }
            if ($this->tabele() !== $s['tabele_inainte']) {
                throw new \RuntimeException('Curățarea lotului întrerupt nu a readus baza la starea dinaintea lotului.');
            }
            $this->jurnal('lot întrerupt curățat: '.$nume);
        }
        $s['tabele_inainte'] = $this->tabele();
        $s['in_curs'] = 'migrare:'.$nume;
        $s['eroare'] = null;
        $this->scrieStare($s);
        $migrator->requireFiles([$fisier]);
        $migrator->runPending([$fisier], ['step' => true]);
        if (! in_array($nume, $repo->getRan(), true)) {
            throw new \RuntimeException('Migrarea nu a fost înregistrată.');
        }

        return true;
    }

    private function lotAdministrator(array $s): void
    {
        $rol = \App\Domain\Access\Models\Role::where('code', 'administrator')->firstOrFail();
        $u = \App\Models\User::firstOrNew(['email' => $s['admin']['email']]);
        if (! $u->exists) {
            $u->forceFill(['name' => $s['admin']['nume'], 'password' => $s['admin']['hash'], 'active' => true])->save();
        }
        $u->roles()->syncWithoutDetaching([$rol->id]);
    }

    /** @return bool true când importul s-a încheiat */
    private function lotImport(\Illuminate\Foundation\Application $app, array &$s): bool
    {
        $dir = realpath($this->privat.'/storage/app/import/'.basename((string) $s['import']));
        if (! $dir || ! str_starts_with($dir, (string) realpath($this->privat.'/storage/app/import').'/')) {
            throw new \RuntimeException('Pachetul de import nu mai există.');
        }
        $admin = \App\Models\User::where('email', $s['admin']['email'])->value('id');
        $r = $app->make(\App\Domain\Content\Services\ContentImporter::class)->runBatch($dir, false, $admin);
        $s['raport_import'] = $r['state'];
        $this->jurnal('lot de import: '.$r['state']['media_done'].' media, '.$r['state']['pages_done'].' pagini');

        return $r['done'];
    }

    private function finalizeaza(\Illuminate\Foundation\Application $app, array $s): void
    {
        $db = \Illuminate\Support\Facades\DB::class;
        $tabele = $db::select('SELECT TABLE_NAME AS n, ENGINE AS e, TABLE_COLLATION AS c FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()');
        $abateri = array_filter($tabele, fn ($t) => strcasecmp((string) $t->e, 'InnoDB') !== 0 || ! str_starts_with((string) $t->c, 'utf8mb4'));
        if ($abateri) {
            throw new \RuntimeException('Tabele care nu sunt InnoDB/utf8mb4: '.implode(', ', array_map(fn ($t) => $t->n, $abateri)));
        }
        if (! \App\Models\User::where('email', $s['admin']['email'])->exists() || \App\Domain\Access\Models\Role::count() === 0) {
            throw new \RuntimeException('Datele de bază lipsesc.');
        }
        \App\Domain\Content\Services\PageService::flushPublicCache();

        $php = $this->phpCli();
        $cron = '*/5 * * * * '.$php[0].' '.$this->privat.'/artisan gdm:cron >/dev/null 2>&1';
        $raport = ['instalat_la' => date('c'), 'versiune' => $s['versiune'], 'url' => $s['url'], 'tabele' => count($tabele), 'motor' => 'InnoDB', 'set_caractere' => 'utf8mb4',
            'cale_privata' => $this->privat, 'cale_publica' => $this->public, 'cron' => $cron, 'php_cli_verificat' => $php[1], 'import' => $s['raport_import']['report'] ?? null];
        $this->scrieAtomic($this->dir.'/cai.php', "<?php\n\n// Generat la instalare: căile reale ale acestei instalări (folosite de procedura de actualizare).\nreturn ".var_export(['privat' => $this->privat, 'public' => $this->public], true).";\n");
        $this->scrieAtomic($this->dir.'/raport-instalare.json', (string) json_encode($raport, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        // Blocarea persistentă: două copii private. Reîncărcarea pachetului ZIP nu le șterge.
        $lock = "Instalare finalizată la ".date('c')." (versiunea {$s['versiune']}). Nu ștergeți acest fișier: blochează instalatorul.\n";
        $this->scrieAtomic($this->privat.'/storage/app/private/instalat.lock', $lock);
        $this->scrieAtomic($this->dir.'/instalat.lock', $lock);
        // Tokenul este invalidat; starea și sesiunile instalatorului sunt eliminate.
        @unlink($this->dir.'/token.hash');
        @unlink($this->dir.'/stare.json');
        @unlink($this->dir.'/incercari.json');
        $this->jurnal('instalare finalizată; instalator blocat');
        $_SESSION = [];
        session_destroy();
        foreach (glob($this->dir.'/sesiuni/sess_*') ?: [] as $f) {
            @unlink($f);
        }
        @rmdir($this->dir.'/sesiuni');

        $html = '<p class="ok">Instalarea s-a încheiat. Instalatorul este acum blocat definitiv: orice nouă accesare a acestei adrese primește „404”.</p>'
            .'<h2>Ce urmează</h2><ol>'
            .'<li><strong>Ștergeți fișierul <code>install.php</code></strong> din rădăcina publică (File Manager). Este blocat, dar nu mai este necesar.</li>'
            .'<li>Autentificați-vă în panou: <code>'.$this->e($s['url']).'/admin</code> cu adresa <code>'.$this->e($s['admin']['email']).'</code> și parola aleasă. La prima intrare vi se cere activarea verificării în doi pași.</li>'
            .'<li>Adăugați sarcina periodică în cPanel → Cron Jobs (la fiecare 5 minute):<pre>'.$this->e($cron).'</pre>'
            .($php[1] ? '' : '<span class="atentie">Calea PHP pentru linia de comandă nu a putut fi verificată de pe acest server; confirmați-o în cPanel (Cron Jobs afișează exemplul corect) sau la furnizor. Trebuie să fie PHP 8.3 sau mai nou.</span>').'</li>'
            .'<li>Verificați după 10 minute fișierul privat <code>storage/app/private/cron-ultima-rulare.json</code>: trebuie să conțină data ultimei rulări.</li>'
            .'<li>Faceți primul backup conform documentului „Proceduri de backup, restaurare și actualizare”.</li></ol>'
            .'<p>Rezumat: '.count($tabele).' tabele create (InnoDB, utf8mb4), versiunea '.$this->e($s['versiune']).'. Un raport fără secrete a fost salvat în zona privată: <code>instalare/raport-instalare.json</code>.</p>';
        $this->pagina('Instalare finalizată', $html, false);
        exit;
    }

    /** @return array{0: string, 1: bool} [cale, verificată] */
    private function phpCli(): array
    {
        $v = PHP_MAJOR_VERSION.PHP_MINOR_VERSION;
        foreach (["/usr/local/bin/ea-php{$v}", "/opt/cpanel/ea-php{$v}/root/usr/bin/php", "/opt/alt/php{$v}/usr/bin/php", PHP_BINDIR.'/php', '/usr/local/bin/php', '/usr/bin/php'] as $cale) {
            if (@is_executable($cale)) {
                return [$cale, true];
            }
        }

        return ['/usr/local/bin/php', false];
    }

    // ------------------------------------------------------------------ utilitare

    private function versiune(): string
    {
        return trim((string) @file_get_contents($this->privat.'/VERSION')) ?: 'necunoscută';
    }

    private function seScrie(string $dir): bool
    {
        if (! is_dir($dir)) {
            return false;
        }
        $proba = $dir.'/.proba-scriere-'.bin2hex(random_bytes(4));
        if (@file_put_contents($proba, 'x') === false) {
            return false;
        }
        @unlink($proba);

        return true;
    }

    private function scrieAtomic(string $fisier, string $continut): void
    {
        $temp = $fisier.'.tmp-'.bin2hex(random_bytes(4));
        if (file_put_contents($temp, $continut, LOCK_EX) !== strlen($continut) || ! rename($temp, $fisier)) {
            @unlink($temp);
            throw new \RuntimeException('Nu se poate scrie '.basename($fisier));
        }
        @chmod($fisier, 0600);
    }

    private function octeti(string $v): int
    {
        $v = trim($v);
        if ($v === '-1' || $v === '') {
            return -1;
        }
        $n = (int) $v;

        return match (strtolower(substr($v, -1))) {
            'g' => $n * 1073741824, 'm' => $n * 1048576, 'k' => $n * 1024, default => $n,
        };
    }

    /** Jurnal privat fără secrete: nu se scriu niciodată tokenul, parolele sau conținutul formularelor. */
    private function jurnal(string $eveniment): void
    {
        @file_put_contents($this->dir.'/instalare.log', gmdate('Y-m-d\TH:i:s\Z').' '.($_SERVER['REMOTE_ADDR'] ?? '-').' '.$eveniment."\n", FILE_APPEND | LOCK_EX);
    }

    private function faraSecrete(string $text): string
    {
        foreach (['DB_PASSWORD', 'MAIL_PASSWORD', 'APP_KEY'] as $k) {
            $secret = (string) ($_ENV[$k] ?? $_SERVER[$k] ?? '');
            if (strlen($secret) >= 4) {
                $text = str_replace($secret, '***', $text);
            }
        }

        return mb_substr(preg_replace('/\s+/', ' ', $text) ?? '', 0, 600);
    }

    private function mesaj(string $tip, string $text): void
    {
        $_SESSION['gdm_mesaje'][] = [$tip, $text];
    }

    private function mesaje(): string
    {
        $html = '';
        foreach ($_SESSION['gdm_mesaje'] ?? [] as [$tip, $text]) {
            $html .= '<p class="'.$this->e($tip).'" role="alert">'.$this->e($text).'</p>';
        }
        unset($_SESSION['gdm_mesaje']);

        return $html;
    }

    private function csrf(string $actiune): string
    {
        return '<input type="hidden" name="_csrf" value="'.$this->e($_SESSION['gdm']['csrf'] ?? '').'"><input type="hidden" name="actiune" value="'.$this->e($actiune).'">';
    }

    private function butoane(string $text = 'Continuă'): string
    {
        return '<div class="butoane"><button type="submit">'.$this->e($text).'</button> <button type="submit" name="actiune" value="inapoi" formnovalidate class="secundar">Înapoi</button></div>';
    }

    private function redirect(): never
    {
        header('Location: '.strtok((string) ($_SERVER['REQUEST_URI'] ?? 'install.php'), '?'), true, 303);
        exit;
    }

    private function e(string $s): string
    {
        return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private function pagina(string $titlu, string $continut, bool $cuPasi = true): void
    {
        $pasi = '';
        if ($cuPasi) {
            $curent = $this->inExecutie() ? 'executie' : ($_SESSION['gdm']['pas'] ?? 'verificari');
            $pasi = '<ol class="pasi">';
            foreach (self::PASI as $cheie => $nume) {
                $pasi .= '<li'.($cheie === $curent ? ' class="curent" aria-current="step"' : '').'>'.$this->e($nume).'</li>';
            }
            $pasi .= '</ol>';
        }
        echo '<!doctype html><html lang="ro"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow">'
            .'<title>'.$this->e($titlu).' — Instalare Gelateria da Michele</title><style>'
            .'body{font:16px/1.5 system-ui,-apple-system,"Segoe UI",sans-serif;background:#f6f1ea;color:#2b2420;margin:0;padding:2rem 1rem}'
            .'main{max-width:46rem;margin:0 auto;background:#fff;border-radius:12px;padding:1.5rem 2rem 2rem;box-shadow:0 1px 4px rgba(0,0,0,.08)}'
            .'h1{font-size:1.5rem;margin:.2rem 0 1rem}h2{font-size:1.15rem}.antet{font-size:.85rem;letter-spacing:.06em;text-transform:uppercase;color:#8a6d55}'
            .'label{display:block;margin:.8rem 0;font-weight:600}input:not([type=checkbox]):not([type=radio]),select{display:block;width:100%;box-sizing:border-box;margin-top:.3rem;padding:.55rem .6rem;font:inherit;border:1px solid #b9aa9b;border-radius:6px}'
            .'label.bifa{font-weight:400}button{font:inherit;font-weight:600;padding:.6rem 1.2rem;border:0;border-radius:6px;background:#7a3b1e;color:#fff;cursor:pointer}button.secundar{background:#e8dfd4;color:#2b2420}button:disabled{opacity:.5}'
            .'.butoane{margin-top:1.2rem}table{width:100%;border-collapse:collapse;margin:1rem 0}th,td{text-align:left;vertical-align:top;padding:.45rem .5rem;border-bottom:1px solid #eee3d6;font-size:.95rem}th{width:38%}'
            .'p.ok,p.eroare,p.atentie{padding:.7rem .9rem;border-radius:6px}.ok strong,li.ok strong{color:#1c6b33}p.ok{background:#e6f4ea}tr.eroare strong,li.eroare strong{color:#a11a1a}p.eroare{background:#fbe6e6;color:#7d1212}'
            .'tr.atentie strong{color:#8a5a00}p.atentie,span.atentie{background:#fdf3d9;display:block;padding:.7rem .9rem;border-radius:6px}'
            .'pre{background:#2b2420;color:#f6f1ea;padding:.8rem;border-radius:6px;white-space:pre-wrap;word-break:break-all}code{background:#f1e9df;padding:.05rem .3rem;border-radius:4px}'
            .'ol.pasi{display:flex;flex-wrap:wrap;gap:.3rem .9rem;list-style:none;padding:0;margin:0 0 1rem;font-size:.82rem;color:#8a7a6c}ol.pasi li.curent{color:#7a3b1e;font-weight:700}ol.loturi li{margin:.25rem 0}'
            .'</style></head><body><main><div class="antet">Gelateria da Michele · instalare</div>'.$pasi.'<h1>'.$this->e($titlu).'</h1>'.$continut.'</main></body></html>';
    }
}
