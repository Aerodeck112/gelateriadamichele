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
| Instalator cPanel, arhivă ZIP, `gdm:cron`, actualizare cu revenire | implementat, repetat sub `php -S` | `docs/qa/instalare.md`, `docs/qa/instalare-brut/` (21 de verdicte, 0 eșecuri, reluat pe codul integrat) |
| Scenariul de telefon (schimbă aroma → Piața Teatrului → traseu), cu WebGL, fără WebGL, cu mișcare redusă; lățimi 360/390/768/1440/1920 fără depășire orizontală | verificat în Chromium emulat | `docs/qa/scenariu-telefon.json`, `tools/scenariu-telefon.cjs` |
| Lighthouse, 3 rulări pe șablon, mobil + desktop | măsurat local | `docs/qa/lighthouse/` (vezi mai jos) |

Suita automată: **26 de teste, 527 de verificări, toate trec** (`php artisan test`).

## Lighthouse

Vezi `docs/qa/lighthouse/REZUMAT.md` pentru mediane și `docs/qa/lighthouse/rezultate-brute.tar.gz` pentru rezultatele brute. Mediane: 100 la toate cele patru categorii pe toate paginile măsurate, cu două excepții la performanță pe mobil — pagina principală 95 și Locații 96 (afișarea fotografiei mari: 2,9 s în profilul de rețea lentă). Măsurătorile sunt făcute pe build-ul real, servit local în mod producție cu `php artisan serve`, nu pe găzduirea finală.

## Neimplementat

- **Etapa 9 — tablete Android**: aplicație în mod chioșc activată prin cod QR și tipărirea bonului fiscal pe imprimantă Datecs prin Bluetooth. Necesită de la operator: modelul exact și protocolul imprimantei Datecs, modelul tabletelor și versiunea de Android, dacă tabletele pot fi readuse la setările din fabrică (condiție pentru activarea prin QR), lista PLU și cotele de TVA. Tipărirea fiscală se poate testa doar pe aparatul fizic; aplicația web **nu simulează emiterea fiscală**.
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

`docs/manual-instalare-cpanel.md`, `docs/manual-administrare.md`, `docs/proceduri-backup-restaurare-actualizare.md`, `docs/qa/instalare.md`, `tools/capture/README.md`, `docs/SPECIFICATIE.md`.
