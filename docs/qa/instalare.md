# QA — instalarea pachetului ZIP într-un mediu curat, asemănător cPanel

Specificație: §6 (arhitectură și instalare pe cPanel) și §7 („Instalează ZIP-ul într-un mediu curat similar cPanel. Testează
instalarea întreruptă și reluată, baza ocupată, accesul repetat la instalator, autentificarea, cron, upload și restaurare.
Marchează distinct ce rămâne de testat pe hosting real.”).

- **Ieșirea brută, neprelucrată, a fiecărei probe:** `docs/qa/instalare-brut/NN-*.txt` (un fișier pe probă; `99-rezumat.txt`
  conține data rulării, versiunile, suma SHA-256 a pachetului probat și verdictul fiecărei probe).
- **Capturi de ecran ale instalatorului în browser:** `docs/qa/instalare-capturi/01…11-*.png`.
- **Reproducere:** `tools/pachet/proba-instalare.sh [director-de-lucru]` — construiește pachetul, îl instalează și rulează toate
  probele de mai jos (aprox. 3 minute). Codul de ieșire este numărul de probe eșuate.

Fragmentele citate în acest document sunt copiate din fișierele brute; valorile care se schimbă la fiecare rulare (ore, sume de
control, porturi efemere) se citesc din fișierele brute, nu de aici.

## 1. Mediul de test — ce este și ce nu este

| | |
|---|---|
| Sistem | Linux (container de dezvoltare), PHP 8.3.6 CLI, MariaDB 10.11.14 |
| Server web | **serverul integrat PHP** (`php -S 127.0.0.1:PORT -t public_html router.php`) |
| Dispunere | `…/home/gdmtest/app-private` + `…/home/gdmtest/public_html`, ca într-un cont cPanel; arhiva a fost extrasă cu `unzip` |
| Baze de date | proprii, create și șterse de script: `gdm_inst_a` (goală), `gdm_inst_b` (ocupată), `gdm_inst_c` (restaurare / a doua instalare); utilizator `gdm_inst`. Bazele `gdm_dev` și `gdm_test` nu au fost atinse |
| Date | exclusiv sintetice (cont `admin.proba@example.test`, pachet de conținut produs de testele uneltei de arhivare) |
| Client | `curl` (probele 3–13, 15) și Chromium prin Playwright, cu JavaScript activ (proba 14) |

**Diferențe față de o găzduire cPanel reală, care limitează ce dovedesc aceste probe:**

1. `php -S` **nu citește `.htaccess`**. Regulile Apache/LiteSpeed (rescrierea adreselor, refuzul fișierelor ascunse, blocarea
   execuției în `media/`, `Require all denied` din zona privată) **nu au fost exercitate**. Rescrierea este ținută în test de
   `router.php` (un fișier de 5 rânduri din afara pachetului, afișat în `03-…txt`).
2. Nu există HTTPS în test. Instalatorul acceptă HTTP numai de pe `127.0.0.1`/`localhost`; refuzul pe HTTP de pe altă gazdă a
   fost probat prin simulare (antetul `Host`).
3. Nu există cPanel: File Manager, MultiPHP Manager, phpMyAdmin și Cron Jobs nu au fost folosite. Comenzile au fost rulate direct din linia de comandă.
4. Comenzile CLI au rulat cu același binar PHP ca serverul web și cu drepturi de `root`; pe găzduire, utilizatorul, calea PHP CLI
   și limitele (timp de execuție, memorie, `proc_open`, `mysqldump`) pot fi diferite.

## 2. Rezultate

| # | Probă | Rezultat | Ieșire brută |
|---|---|---|---|
| 1 | Construirea pachetului: ZIP versionat, `.sha256`, manifest, token local | reușit | `01-construire-pachet.txt` |
| 2 | Conținutul arhivei: fără `.env`, teste, backupuri, media, jurnale, token în clar | reușit | `02-continut-arhiva.txt` |
| 3 | Extragere în dispunere cPanel; site neinstalat → 503 curat | reușit | `03-extragere-si-stare-initiala.txt` |
| 4 | Token greșit refuzat; token în URL ignorat; HTTP ne-local refuzat; blocare după 5 greșeli; tokenul nu ajunge în jurnale | reușit | `04-token-gresit.txt` |
| 5 | Bază de date cu tabele existente → refuz, nimic modificat | reușit | `05-baza-ocupata-refuzata.txt` |
| 6 | Instalare pe bază goală, **întreruptă (kill -9 între loturi) și reluată**; lot întrerupt la mijloc (simulat) curățat și reluat; import de conținut în loturi | reușit | `06-instalare-intrerupta-si-reluata.txt` |
| 7 | Starea după instalare: blocare, token invalidat, `.env` 600, InnoDB/utf8mb4, doar date de bază | reușit | `07-starea-dupa-instalare.txt` |
| 8 | **Acces repetat la `install.php`** după instalare → 404, inclusiv cu tokenul corect și după reîncărcarea ZIP-ului | reușit | `08-acces-repetat-la-instalator.txt` |
| 9 | **Autentificarea** administratorului creat și obligarea la activarea 2FA | reușit | `09-autentificare-si-2fa.txt` |
| 10 | **Cron** `gdm:cron`; a doua rulare concurentă omisă; blocare eliberată după kill -9 | reușit | `10-cron.txt` |
| 11 | **Upload** media: director inscriptibil, fișier servit, conținut PHP refuzat de aplicație | reușit — **regula `.htaccess` neverificată** (vezi mai jos) | `11-upload-media.txt` |
| 12 | **Backup + restaurare** în a doua bază și al doilea director; site-ul restaurat răspunde | reușit | `12-backup-si-restaurare.txt` |
| 13 | **Actualizare** versionată (mentenanță, copie de cod, backup SQL, doar migrarea nouă), **revenire**, migrare defectă | reușit (5 verdicte) | `13-actualizare-si-revenire.txt` |
| 14 | Instalare completă **în browser** (Chromium), pe dispunere de domeniu adițional, cu SMTP completat | reușit | `14-instalare-in-browser.txt`, capturi |
| 15 | Zona privată pusă în `public_html` → instalare oprită; extragere incompletă → instalare oprită | reușit | `15-zona-privata-expusa-si-pachet-incomplet.txt` |

Ultima rulare: 21 de verdicte, toate „REUȘIT”, „Probe eșuate: 0” (`99-rezumat.txt`).

## 3. Detalii pe probe

### 3.1 Pachetul (probele 1–2)

`tools/pachet/construieste.sh` lucrează într-o copie temporară: listă albă de directoare, `composer install --no-dev
--optimize-autoloader`, build Vite, apoi asamblează `app-private/` + `public_html/`. Rezultă (în `dist/`):
`gelateria-da-michele-v1.1.0-instalare.zip`, `….zip.sha256`, `….manifest.txt` (SHA-256 pentru fiecare fișier),
`…-TOKEN-INSTALARE.txt` (local, drepturi 600) și perechea pentru actualizare. Arhiva de instalare: 13,6 MB, 7 081 de fișiere
verificabile prin manifest.

Scriptul se oprește cu eroare dacă în pachet apare un fișier interzis sau dacă valoarea `APP_KEY`/`DB_PASSWORD`/`MAIL_PASSWORD`
din `.env`-ul local se regăsește în vreun fișier. Proba 2 caută apoi direct în **listarea arhivei rezultate** (`unzip -Z1`):

```
  fișiere .env: 0 potriviri   [grep -E '(^|/)\.env(\.|$)']
  director .git: 0 potriviri   [grep -E '(^|/)\.git(/|$)']
  node_modules: 0 potriviri   [grep -E '(^|/)node_modules(/|$)']
  testele proiectului (tests/): 0 potriviri   [grep -E '^app-private/tests(/|$)']
  tools/ și docs/: 0 potriviri   [grep -E '^app-private/(tools|docs)(/|$)']
  phpunit și biblioteci de dezvoltare: 0 potriviri   [grep -E '(^|/)phpunit\.xml|^app-private/vendor/(phpunit|mockery|fakerphp|nunomaduro/collision|laravel/pint|laravel/pail)(/|$)']
  DemoSeeder / factories: 0 potriviri   [grep -E 'DemoSeeder|^app-private/database/factories']
  backupuri și exporturi SQL: 0 potriviri   [grep -E '\.sql(\.gz)?$|\.tar(\.gz)?$|\.tgz$|\.bak$|backup']
  arhive în arhivă: 0 potriviri   [grep -E '\.(zip|7z|rar)$']
  jurnale: 0 potriviri   [grep -E '\.log$']
  fișiere în storage/ (doar directoare goale sunt admise): 0 potriviri   [grep -E '^app-private/storage/.*[^/]$']
  conținut media (în afară de .htaccess): 0 potriviri   [grep -E '^public_html/media/[^.]']
  tokenul în clar: 0 potriviri   [grep -E 'TOKEN']
```

Tokenul în clar a fost căutat și în **conținutul** dezarhivat: nu apare; `token.hash` conține doar `sha256:…`.

Observații:
- pachetul a fost construit din **arborele de lucru curent**, care conține și modificări necomise ale altor zone aflate în lucru
  (panoul CMS). Pachetul de livrare se reconstruiește după integrarea și testarea acelor modificări;
- conținutul pachetului public (texte, imagini reale) nu există încă (vezi `STATUS.md`, blocajele 1–3): arhiva conține doar codul.

### 3.2 Token (proba 4)

- token greșit prin POST → pagina afișează „Token incorect.”;
- tokenul corect pus în adresă (`install.php?token=…`) → redirecționare 303 către `install.php`, fără autentificare: instalatorul nu citește nimic din URL;
- HTTP simplu de pe o gazdă ne-locală (simulat cu `Host: exemplu.test`) → pagina „conexiune nesecurizată”, **fără formular**; un POST cu tokenul corect este refuzat;
- după 5 tokenuri greșite: „Prea multe încercări greșite. Reîncercați peste 15 minute.” — refuzat și tokenul corect;
- jurnalul privat `instalare/instalare.log` conține doar „token greșit” / „token acceptat”, cu ora și IP-ul; niciun token;
- în jurnalul de acces al serverului de test, liniile `POST /install.php` nu conțin tokenul (0 potriviri).

Limită cunoscută: detectarea HTTPS acceptă și antetul `X-Forwarded-Proto: https` (necesar în spatele proxy-urilor de găzduire);
un client care îl falsifică își expune doar propriul token pe conexiunea lui.

### 3.3 Baza ocupată (proba 5)

`gdm_inst_b` conținea tabela `date_existente` cu 2 rânduri. Răspunsul instalatorului:

```
Baza de date „gdm_inst_b” NU este goală: conține deja tabele (număr: 1; de exemplu „date_existente”). Instalarea a fost oprită și nu s-a modificat nimic. …
```

Înainte și după: aceeași listă de tabele, același `CHECKSUM TABLE` (1876575195), aceleași rânduri; `.env` și fișierul de stare
nu au fost create. Tot aici: parolă greșită → „Conexiunea a eșuat: utilizator sau parolă greșite.”

### 3.4 Instalare întreruptă și reluată (proba 6)

Parcurs: bază goală `gdm_inst_a` (parola utilizatorului conține `' # $ " \` și spațiu) → SMTP omis → parolă slabă de administrator
refuzată → parolă puternică → pachet de import ales → „Pornește instalarea” (se scrie `.env`) → 2 loturi de migrare.

**Întrerupere între loturi:** procesul serverului web a fost oprit cu `kill -9`. Starea din `instalare/stare.json` arăta 3 unități
finalizate (`config` + 2 migrări), 11 tabele în bază, 2 migrări înregistrate. După repornirea serverului, cu o sesiune nouă de
browser, instalatorul a cerut din nou tokenul, apoi a afișat direct pagina „Instalare în curs” cu loturile deja finalizate și a
continuat de la lotul următor.

**Întrerupere în mijlocul unui lot — SIMULATĂ, nu reală:** nu am oprit efectiv PHP în timpul unui `CREATE TABLE`. Am reprodus
urmarea: starea marcată „în curs” pentru lotul `000300` și două dintre tabelele lui (`media`, `pages`) create manual. Rezultat:
pagina arată lotul ca „întrerupt”; un „Continuă” obișnuit nu trece peste el; „Curăță lotul întrerupt și reia” a eliminat doar
tabelele acelui lot, l-a executat din nou și l-a înregistrat. Jurnal: `lot întrerupt curățat: 2026_12_26_000300_create_content_and_crm`.

**Import în loturi:** pachetul sintetic (6 pagini, 15 fișiere media) a fost importat în 2 loturi („15/15 media, 0/6 pagini”, apoi
„15/15 media, 6/6 pagini”). Raport: 15 media importate, 0 refuzate, 6 pagini create ca ciorne, 5 redirecționări.

Pagina finală afișează linia de cron cu calea reală a instalării, de forma
`*/5 * * * * /usr/bin/php …/home/gdmtest/app-private/artisan gdm:cron >/dev/null 2>&1`.

### 3.5 Starea după instalare (proba 7)

- `instalare/instalat.lock` și `storage/app/private/instalat.lock` există; `token.hash`, `stare.json`, sesiunile instalatorului au fost șterse;
- `.env`: drepturi `600`, `APP_ENV=production`, `APP_DEBUG=false`, `APP_KEY` nou generat, `SESSION_DRIVER=file`, `CACHE_STORE=file`,
  `QUEUE_CONNECTION=sync`, `MEDIA_ROOT` = directorul public real; parola bazei cu caractere speciale este citită înapoi de aplicație **identic**;
- 47 de tabele, toate `InnoDB`, colație `utf8mb4_unicode_ci`; 4 migrări în 4 loturi;
- un singur utilizator (administratorul, parolă bcrypt cost 12, 2FA neconfirmat), rolul `administrator` cu `requires_2fa = 1`;
- 7 roluri, 5 unități de măsură, 5 locații și 10 arome (ciorne), 0 articole, 0 cereri — `DemoSeeder` nu există în pachet și nu a rulat;
- `GET /`, `/locatii`, `/sitemap.xml`, `/build/manifest.json` → 200.

### 3.6 Acces repetat la instalator (proba 8)

```
HTTP/1.1 404 Not Found
Content-Type: text/plain; charset=utf-8
Cache-Control: no-store
X-Robots-Tag: noindex

404 — Pagina nu există.
```

Același răspuns pentru: GET, POST cu tokenul corect, GET cu cookie-urile sesiunii vechi, după **reîncărcarea ZIP-ului peste
instalare** (care readuce `token.hash` și `install.php`) și după ștergerea uneia dintre cele două copii ale blocării. Corpul
răspunsului nu conține cuvintele „instalare”, „token” sau numele aplicației.

### 3.7 Autentificare și 2FA (proba 9)

```
GET /admin (neautentificat) → HTTP 302 → http://127.0.0.1:8137/admin/autentificare
POST /admin/autentificare (parolă greșită) → HTTP 302 → http://127.0.0.1:8137/admin/autentificare
Adresa sau parola nu sunt corecte.
POST /admin/autentificare (parola corectă) → HTTP 302 → http://127.0.0.1:8137/admin
GET /admin (autentificat, fără 2FA) → HTTP 302 → http://127.0.0.1:8137/admin/2fa/activare
GET /admin/n/users (altă pagină din panou) → HTTP 302 → http://127.0.0.1:8137/admin/2fa/activare
```

Pagina `/admin/2fa/activare` răspunde 200 („Activare verificare în doi pași”). **Neprobat aici:** introducerea efectivă a unui cod
TOTP și intrarea în panou după activare (acoperite de testele automate ale zonei de acces, nu de această probă).

### 3.8 Cron (proba 10)

```
publicari_programate:  0
notificari_retrimise:  0
cereri_anonimizate:    dezactivat (CRM_RETENTIE_LUNI nesetat)
cache_expirat_sters:   1
```

(o intrare de cache expirată, creată pentru probă, a fost ștearsă). Suprapunere — prima rulare ținea blocarea 6 secunde:

```
[rularea 2, pornită în timpul rulării 1 …]
O altă rulare gdm:cron este în curs: rularea este omisă.
cod de ieșire: 0
```

După terminarea primei rulări și, separat, după oprirea forțată (`kill -9`) a unui proces care ținea blocarea, următoarea rulare
a executat normal sarcinile (blocarea `flock` nu rămâne agățată). În modul mentenanță cron-ul răspunde „Actualizare în curs… rularea este omisă”.

**Neprobat:** sarcinile au rulat pe o bază fără pagini programate și fără notificări în așteptare (rezultat 0); efectul lor asupra
datelor este acoperit de testele serviciilor respective, nu de această probă. Anonimizarea prin retenție nu a rulat (dezactivată
implicit până la stabilirea perioadei). Rularea la 5 minute din **Cron Jobs cPanel** nu a fost probată.

### 3.9 Upload (proba 11)

O imagine PNG a fost încărcată prin `MediaService::store` (codul folosit de panou): fișierul și 2 variante WebP au apărut în
`public_html/media/47/…`, iar `GET /media/47/….png` → 200, `image/png`. Un fișier cu extensia `.jpg` și conținut PHP a fost
refuzat de aplicație: „Tip de fișier nepermis: text/x-php.”

**Ce NU a fost verificat:** blocarea execuției de scripturi prin `media/.htaccess`. Sub `php -S` un fișier `proba-executie.php`
pus direct în `media/` **a fost executat** (`SCRIPT EXECUTAT DE php -S`, HTTP 200), pentru că serverul de test ignoră `.htaccess`.
Pe Apache/LiteSpeed regula `Require all denied` pentru `.php` trebuie să dea 403 — **de verificat pe găzduirea reală**
(pasul este descris în manualul de instalare, capitolul 9). Încărcarea prin formularul din panou (browser) nu face parte din această probă.

### 3.10 Backup și restaurare (proba 12)

Backup: `mysqldump` (bază) + `tar` (`app-private` fără cache/sesiuni + `public_html`), cu `SHA256SUMS`. Restaurare în
`…/home/gdmrest` și în baza goală `gdm_inst_c`; ajustate `DB_DATABASE`, `APP_URL`, `MEDIA_ROOT` și `instalare/cai.php`.

```
  original:  users=1 roles=7 role_permissions=52 role_user=1 locations=5 flavors=10 units=5 media=16 pages=6 page_versions=6 redirects=5 migrations=4 audit_logs=1
  restaurat: users=1 roles=7 role_permissions=52 role_user=1 locations=5 flavors=10 units=5 media=16 pages=6 page_versions=6 redirects=5 migrations=4 audit_logs=1
  original:  62 fișiere, f57621d0dd28df56
  restaurat: 62 fișiere, f57621d0dd28df56
GET /                 (restaurat) → HTTP 200
GET /media/<fișierul încărcat> (restaurat) → HTTP 200, 2291 octeți
POST /admin/autentificare (restaurat, aceeași parolă) → HTTP 302 → http://127.0.0.1:8138/admin
GET /admin (restaurat, autentificat) → HTTP 302 → http://127.0.0.1:8138/admin/2fa/activare
GET /install.php      (restaurat) → HTTP 404
```

Comparația este pe număr de rânduri (13 tabele) și pe amprenta fișierelor media, nu rând cu rând.
**Neprobat:** aceeași procedură prin phpMyAdmin și File Manager; restaurarea unui cont cu 2FA deja activat (depinde de păstrarea `APP_KEY`, explicată în proceduri).

Aceasta este restaurarea **instalării noi de test**. Nu are legătură cu backupul complet al site-ului existent, care rămâne
neefectuat (blocaj de lansare în `STATUS.md`).

### 3.11 Actualizare și revenire (proba 13)

Pachetele de actualizare folosite sunt **de probă**: pachetul real `v1.1.0-actualizare.zip`, la care scriptul adaugă o migrare de
test, un marcaj în `admin.css` și un număr de versiune nou (1.0.1, respectiv 1.0.2 cu o migrare defectă).

| | Rezultat |
|---|---|
| (a) arhivă alterată după calculul sumei | „Suma de control SHA-256 nu corespunde…”; nimic schimbat |
| (b) pachetul de instalare pus ca actualizare | „Arhiva nu este un pachet de actualizare…”; nimic schimbat |
| (c) 1.1.0 → 1.0.1 | backup SQL automat în `copii-cod/…/baza-inainte.sql`; mentenanță pornită (o sondă HTTP a primit 503 în timpul actualizării); 7 080 de fișiere verificate cu manifestul; cod înlocuit; **doar** `2027_01_15_000000_proba_actualizare` rulată (lotul 5); mentenanță oprită; `GET /` → 200; amprenta `.env` + media identică înainte/după; a doua rulare: „Niciun pachet de actualizare… Nu s-a făcut nimic.” |
| (d) mentenanță manuală | `GET /` → 503 cu `Retry-After: 300`; cron omis; după oprire → 200 |
| (e) revenire 1.0.1 → 1.1.0 | codul 1.1.0 repus (`VERSION`, `admin.css`, 4 fișiere de migrare); `GET /` → 200; `.env` + media neschimbate; **baza neschimbată** (5 migrări înregistrate, tabela `proba_actualizare` încă există); a doua revenire imediată: „Nu s-a făcut nimic” |
| (f) revenirea bazei | `baza-inainte.sql` importat într-o bază golită **separată** (`gdm_inst_c`): 4 migrări, fără tabela de probă, 1 utilizator |
| (g) 1.1.0 → 1.0.2 cu migrare defectă | „Migrările au eșuat…”; codul 1.1.0 repus automat; pachet mutat în `actualizari/esuate/`; **mentenanța rămâne pornită** (503) până la `mentenanta oprit` |

**Enunț clar despre baza de date:** revenirea repune numai codul. Starea bazei dinaintea unei actualizări se obține exclusiv prin
importul backupului SQL făcut înaintea actualizării, iar tot ce s-a introdus după acel backup se pierde. La (f) importul a fost
probat într-o bază separată; **nu** a fost probată înlocuirea bazei unei instalări aflate în funcțiune.

**Neprobat:** rularea `actualizare.php` dintr-o sarcină Cron cPanel (aici: direct din linia de comandă); disponibilitatea
`mysqldump`/`proc_open` pe găzduire (dacă lipsesc, scriptul se oprește și cere `--am-backup-sql` — ramură de cod neexecutată în această probă);
ramura „eșec la înlocuirea codului” (neexecutată); comportamentul OPcache al serverului web după înlocuirea fișierelor.

### 3.12 Instalare în browser, domeniu adițional (proba 14)

A doua instalare de la zero, în Chromium, cu privatul în `…/aplicatii/gelateria-privat` și publicul în `…/domenii/exemplu.test`
(cale scrisă în `cale-aplicatie.php`): proba de rescriere din pagină a răspuns „în regulă”; SMTP completat cu un server care nu
răspunde → avertisment, fără blocare; loturile au înaintat singure până la „Instalare finalizată”; nicio eroare în consola
browserului (politica CSP cu nonce permite scripturile instalatorului); reîncărcarea `install.php` → 404. Configurația SMTP și
parola ei cu caractere speciale au fost citite înapoi identic de aplicație. Capturi: `docs/qa/instalare-capturi/`.

**Neprobat:** trimiterea reală a unui e-mail prin SMTP.

### 3.13 Zonă privată expusă și pachet incomplet (proba 15)

- `app-private` mutat în `public_html/app-private` → rândul „Zona privată este în afara directorului public” devine **EROARE**
  („…se află într-o zonă servită public… Instalarea este oprită.”), butonul „Continuă” lipsește, cererile POST construite manual
  către pașii următori sunt readuse la „Verificarea serverului”, `.env` nu se creează.
- două fișiere șterse și unul modificat după extragere → „3 din 7081 fișiere lipsesc sau diferă de pachet…”; instalarea nu continuă.

## 4. De testat pe găzduirea reală (nu este acoperit de probele de mai sus)

1. Încărcarea și extragerea arhivei cu **File Manager** (≈7 100 de fișiere), inclusiv mutarea fișierelor ascunse; limitele de inode/spațiu ale contului.
2. Selectarea **PHP 8.3** și a extensiilor din MultiPHP Manager / Select PHP Version; pagina de verificări a instalatorului pe acel server.
3. **HTTPS** real (AutoSSL): fluxul tokenului pe `https://`, cookie-uri `Secure`.
4. **Regulile `.htaccess`** pe Apache/LiteSpeed: rescriere, `https://DOMENIU/.env` și `cale-aplicatie.php` refuzate, **403 pentru un `.php` pus în `media/`**, zona privată inaccesibilă.
5. Durata loturilor de migrare față de `max_execution_time` al găzduirii (în test fiecare lot a durat sub o secundă).
6. **Cron Jobs**: calea PHP CLI propusă de instalator, rularea la 5 minute, fișierul `cron-ultima-rulare.json`.
7. **SMTP**: trimiterea unei notificări reale și a unui e-mail de resetare a parolei.
8. Activarea 2FA cu un telefon real și intrarea în panou.
9. Backup și restaurare prin **phpMyAdmin + File Manager**, pe un subdomeniu de probă.
10. Actualizare și revenire prin sarcină **Cron temporară**; disponibilitatea `mysqldump` pentru backupul automat; OPcache după actualizare.
11. Întreruperea reală a unui lot în timpul execuției (în test a fost doar simulată).
12. Încărcarea unui pachet de conținut mare prin File Manager și importul lui (în test: pachet sintetic de 664 KB).
