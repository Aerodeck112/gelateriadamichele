# STATUS — Gelateria da Michele 2027

Ultima actualizare: 2026-12-26 (sesiunea 1)

## ⛔ Blocaje de lansare
1. **Backup complet neverificat — resetare blocată.** Există doar acces public. Sunt necesare, prin canal securizat: arhiva fișierelor site-ului (inclusiv fișiere ascunse) și exportul SQL complet, sau acces autorizat cPanel.
2. **Arhiva publică neexecutată.** Din mediul de dezvoltare (IP de centru de date), `https://gelateriadamichele.ro/` răspunde la orice URL (inclusiv `robots.txt`, `/wp-json/`) cu pagina de verificare anti-bot a hostingului („One moment, please...”, HTTP 200, ~12 KB). Un browser real (Playwright/Chromium) rămâne și el pe verificare. Protecția nu a fost ocolită. **Nicio pagină, imagine sau text de pe site-ul live nu a fost capturat.** Platforma (WordPress sau alta) este neconfirmată.
   - Rezolvare: rularea `tools/capture` de pe un calculator al operatorului, sau trecerea IP-ului pe lista albă la hosting, sau exportul de la punctul 1.
3. Conținutul real (texte, fotografii, logo, culori, adrese, program) lipsește până la rezolvarea 1 sau 2. Site-ul nou se dezvoltă cu date sintetice marcate ca atare.

## Verificat în teren (2026-12-26)
- `https://www.gelateriadamichele.ro/` → 301 → `https://gelateriadamichele.ro/` (confirmat).
- Restul inventarului din §2 al specificației: **neverificat** (vezi blocajul 2).

## Implementat și testat
| Zonă | Stare | Dovadă |
|---|---|---|
| Schelet Laravel 13.49, PHP 8.3.6, MariaDB 10.11 | făcut | `php artisan migrate` |
| Schemă: acces, locații, gestiune, producție, vânzări | făcut | migrații `2026_12_26_*` |
| ERP: recepție, consum, pierdere, retur, transfer (expediere/recepție), inventar, stornare | făcut | `tests/Feature/ErpAcceptanceTest.php` |
| ERP: fișă de producție, cost pe lot, trasabilitate, FEFO, conversii explicite | făcut | idem |
| ERP: import CSV vânzări (PLU), rapoarte Z, reconciliere, fără dubluri | făcut | idem |
| ERP: concurență (16 procese) | făcut | `tests/Feature/ErpConcurrencyTest.php` |

Scenariul §7 măsurat: 6 kg materie rămasă; cost 80,00 lei; 21,052632 lei/kg; după transfer și vânzare 1,8 kg laborator / 1,5 kg locație; reimport fără dubluri.

| Acces: autentificare, limitare încercări, resetare parolă, 2FA TOTP, roluri pe resursă-acțiune-locație, audit | făcut | `tests/Feature/AdminAccessTest.php` |
| Panou /admin: panou de bord, nomenclatoare, documente de stoc, stoc, fișă de magazie, rapoarte CSV/PDF, rețetar, producție, rapoarte Z, import vânzări, cereri CRM + ofertă PDF, utilizatori, roluri, istoric, program locații, „Ce găsești azi” | făcut (interfață neverificată vizual în browser) | idem — toate ecranele răspund 200 pentru manager |

## Cerințe noi primite în timpul lucrului (26.12.2026)
Tablete Android în locații, activate prin QR în mod chioșc, cu bon fiscal pe imprimantă Datecs prin Bluetooth. **Neînceput.** Vezi `PLAN.md`, etapa 9, inclusiv informațiile necesare de la operator (model Datecs, model tablete).

## În lucru / urmează
Vezi `PLAN.md`. Formulare publice CRM, CMS (pagini, media, import), site public cu scenă 3D, instalator cPanel, Lighthouse, aplicația Android: **neîncepute sau în lucru**.

## Comenzi
```bash
php artisan migrate          # schema (niciodată migrate:fresh în afara dezvoltării)
php artisan test             # toate testele (MariaDB gdm_test)
```
Mediu local: MariaDB pornit cu `mariadbd-safe --user=mysql &`; baze `gdm_dev`, `gdm_test`.

## Actualizare 2026-12-26 (seara)

- Site public (pagini, locații, arome, galerie, formulare Contact/Evenimente, sitemap, robots, 404, redirecționări 301 pentru „/” final): implementat, 15 teste automate trec (234 de verificări).
- **Observația operatorului: aspectul actual al site-ului nou nu este acceptat — site-ul existent arată mai bine.** Direcția vizuală se reface după materialele reale (capturi de ecran / fotografii / export), nu din presupuneri.
- Site-ul existent rămâne inaccesibil din mediul de dezvoltare (pagină de verificare anti-bot, reverificat 2026-12-26). Nu a fost ocolită. Arhiva publică nu a fost executată.
- Rămase: ecrane CMS în admin, instalator cPanel + ZIP, Lighthouse, manuale, etapa Android/Datecs.
