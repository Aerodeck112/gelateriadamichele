# STATUS — Gelateria da Michele 2027

Actualizat: 2026-12-26. La reluarea lucrului, citește întâi acest fișier, apoi `PLAN.md`.

## Blochează lansarea

1. **Backup complet neverificat — resetare blocată.** Există doar acces public la site-ul actual. Sunt necesare, prin canal securizat: arhiva fișierelor și exportul SQL. Fără restaurare demonstrată, conținut reconciliat și plan de revenire, site-ul live nu se resetează.
2. **Arhiva publică a site-ului actual nu a fost executată.** Din mediul de dezvoltare, site-ul răspunde cu o pagină de verificare anti-bot (reverificat 2026-12-26); protecția nu a fost ocolită. Unealta `tools/capture` este testată doar pe un site de probă local și trebuie rulată de pe un calculator care vede site-ul.
3. **Conținutul real lipsește**: textele paginilor, adresele, programul verificat, telefonul, rețelele sociale, politicile. În baza de probă sunt marcate „[PROBĂ]”.
4. **Fotografii**: cele 188 de fotografii primite prin Google Drive sunt folosite în datele de probă (47 descărcate, în `storage/app/referinta`, în afara Git). De confirmat: dreptul de utilizare (fișierele poartă descrierea „localmures.ro”), atribuirea fotografie → locație, acordul persoanelor care apar (fotografiile cu persoane nu sunt folosite).
5. **Logoul original** lipsește; antetul folosește un ecuson provizoriu.
6. **Nimic nu a fost testat pe găzduirea reală** (Apache/LiteSpeed, cPanel): regulile `.htaccess`, cron, HTTPS, limite PHP.

## Implementat și verificat local

| Zonă | Stare | Dovadă |
|---|---|---|
| Gestiune (stoc din registru de mișcări, loturi, FEFO, rețete, producție, transferuri, vânzări, Z) | implementat | `tests/Feature/ErpAcceptanceTest.php`, `ErpConcurrencyTest.php` (scenariul din §7 al specificației, concurență cu 16 procese) |
| Admin: autentificare, 2FA, roluri pe locație, audit | implementat | `tests/Feature/AdminAccessTest.php` |
| Admin: pagini cu versiuni, media, galerii, setări, import de conținut | implementat | `tests/Feature/CmsAdminTest.php` (11 teste) |
| Site public, formulare, CRM, ofertă PDF | implementat | `tests/Feature/PublicSiteTest.php` |
| Aspect după site-ul existent + animații, cornet 3D după produsul real | implementat | `docs/qa/capturi/`, `docs/qa/scena-3d/` |
| SEO/GEO: date structurate (Organization, WebSite, IceCreamShop doar pentru puncte validate, BreadcrumbList, FAQPage), sitemap cu imagini, `llms.txt`, 301 pentru „/” final | implementat | teste + `curl` local |
| Instalator cPanel, arhivă ZIP, `gdm:cron`, actualizare cu revenire | implementat, repetat sub `php -S` | `docs/qa/instalare.md`, `docs/qa/instalare-brut/` (21 de verdicte, 0 eșecuri, reluat pe versiunea 1.1.0, care include partea pentru tablete) |
| Scenariul de telefon (schimbă aroma → Piața Teatrului → traseu), cu WebGL, fără WebGL, cu mișcare redusă; lățimi 360/390/768/1440/1920 fără depășire orizontală | verificat în Chromium emulat | `docs/qa/scenariu-telefon.json`, `tools/scenariu-telefon.cjs` |
| Lighthouse, 3 rulări pe șablon, mobil + desktop | măsurat local | `docs/qa/lighthouse/` (vezi mai jos) |

Suita automată: **35 de teste, 698 de verificări, toate trec** (`php artisan test`).

## Lighthouse

Vezi `docs/qa/lighthouse/REZUMAT.md` pentru mediane și `docs/qa/lighthouse/rezultate-brute.tar.gz` pentru rezultatele brute. Mediane (rularea din 2026-12-27): 100 la toate cele patru categorii pe toate paginile măsurate, cu două excepții la performanță pe mobil — pagina principală și pagina unei locații, ambele 99. Măsurătorile sunt făcute pe build-ul real, servit local în mod producție cu `php artisan serve`, nu pe găzduirea finală.

## Etapa 9 — tablete Android + Datecs DP-25 (2026-12-27)

Date de la operator: casă de marcat **Datecs DP-25**, tablete **Xiaomi Pad 10,1"**.

| Parte | Stare | Dovadă |
|---|---|---|
| Server: dispozitive, cod de activare de unică folosință + QR de provizionare, revocare, încărcare APK, API `/api/dispozitiv/*` (catalog, vânzări idempotente, rapoarte Z, puls) | implementat, testat automat | `tests/Feature/DeviceApiTest.php` (9 teste), `docs/api-dispozitive.md` |
| Aplicația Android `android/` (Kotlin, pachet `ro.gelateriadamichele.casa`): chioșc ca *device owner*, activare, ecran de vânzare, driver Datecs prin Bluetooth, coadă locală de vânzări, rapoarte X/Z, diagnostic și bon nefiscal de probă | implementat; **doar teste JVM și build** | `cd android && ./gradlew test assembleDebug` → 97 de teste, 0 eșecuri; APK de probă 3,0 MB (necomis) |

**Blochează folosirea reală a tabletelor:**
1. Nimic nu a rulat pe o tabletă, pe un emulator sau pe un DP-25 real.
2. Driverul este scris după manualul Datecs pentru seria **DP-25X (firmware bulgăresc)**. Varianta românească (probabil **DP-25 MX**) poate avea alți parametri la comenzi (operator/parolă, coduri de TVA, coduri de plată). Trebuie obținut manualul românesc de programare sau confirmat cu firma de service; valorile sunt editabile în Setările aplicației.
3. Prima emitere fiscală se face la locație, după „Test conexiune” și „Bon nefiscal de probă”, ideal cu tehnicianul de service autorizat.
4. Activarea prin QR ca *device owner* trebuie probată pe modelul exact de Xiaomi (MIUI/HyperOS o poate bloca); rezervă: `adb shell dpm set-device-owner`.
5. APK-ul de producție trebuie semnat cu o cheie generată și păstrată în afara Git, apoi încărcat în Admin → Dispozitive.
6. De confirmat: grupele de TVA programate în casă (serverul acceptă A–G), dacă rolul „manager” (fără 2FA obligatoriu) are voie să genereze coduri.

Runda a doua (2026-12-27): actualizare automată a aplicației (verificare SHA-256, fără retrogradare), plată mixtă card + numerar, intrări/ieșiri de numerar (consemnate doar local), script pentru APK semnat (`android/construieste-release.sh`, `android/semnare.md`), lint rulat (0 erori, 16 avertismente rămase). Protocolul de testare la locație: `docs/protocol-testare-tablete.md` (61 de pași, cu regulă de oprire).

Limite cunoscute ale aplicației: fără stornări/retururi; o tabletă activată cu APK-ul de probă nu poate fi actualizată la cel de producție (semnături diferite) — la testare se folosește direct APK-ul semnat.

## Neimplementat

- Etapa 9 (tablete Android) este implementată, dar **neverificată pe aparate reale** — vezi secțiunea „Etapa 9” de mai jos.
- AVIF: serverul de dezvoltare nu are suport GD pentru AVIF; se generează WebP + JPEG.
- Ștergerea și redenumirea adresei unei pagini din admin.
- Perioada de păstrare din Setări → CRM nu declanșează anonimizarea; aceasta pornește doar cu `CRM_RETENTIE_LUNI` setat pe server.

## Neverificat (declarat ca atare)

- Regulile `.htaccess` (blocarea execuției de scripturi în `media/`, rescriere, protecția zonei private) — `php -S` le ignoră.
- Trimiterea reală de e-mail prin SMTP.
- Scena 3D pe telefoane reale (verificată doar în Chromium cu redare software).
- Importul de conținut cu un pachet real produs de `tools/capture` (testat doar cu un pachet sintetic).
- Încărcarea ZIP a pachetului de import din browser.

## Comenzi

```bash
mkdir -p /run/mysqld && chown mysql:mysql /run/mysqld && mariadbd-safe --user=mysql &   # baza locală
php artisan test                                                # suita automată (baza gdm_test)
php -d memory_limit=2G artisan migrate:fresh --seed --seeder=DemoSeeder   # NUMAI baza locală de probă
npm run build && php artisan serve                              # site local
tools/pachet/construieste.sh                                    # arhiva de instalare în dist/
tools/pachet/proba-instalare.sh                                 # proba completă de instalare
```

## Documente

`docs/manual-instalare-cpanel.md`, `docs/manual-administrare.md`, `docs/proceduri-backup-restaurare-actualizare.md`, `docs/qa/instalare.md`, `docs/api-dispozitive.md`, `android/README.md`, `tools/capture/README.md`, `docs/SPECIFICATIE.md`.
