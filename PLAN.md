# Gelateria da Michele 2027 — Plan de implementare

Specificația completă: `docs/SPECIFICATIE.md`. Starea curentă și blocajele: `STATUS.md` (se citește la fiecare reluare).

## Principii
- Site-ul live nu se atinge. Trecerea în producție cere decizie explicită după: backup restaurat demonstrat, conținut reconciliat, plan de revenire.
- Nu se raportează capturi, copii sau teste neexecutate. Nimic inventat: adrese, programe, coordonate, alergeni, recenzii, prețuri.
- Medii separate: dezvoltare (container, MariaDB local), staging (subdomeniu cPanel, de stabilit), producție.

## Arhitectură
- Laravel 13, PHP 8.3+, Blade, MariaDB/MySQL InnoDB utf8mb4, Vite doar la build. Fără Redis, cozi permanente, Node sau Composer pe hosting.
- Monolit modular în `app/Domain`: `Access`, `Locations`, `Content`, `Crm`, `Inventory`, `Production`, `Sales`.
- Stocul = suma registrului `stock_movements` (doar INSERT). `stock_balances` este sold derivat, blocat pe rând la confirmare.
- Zecimale exacte (`App\Support\Dec`, brick/math): cantități/costuri unitare 6 zecimale, valori 2 zecimale, HALF_UP.
- Metodă de cost: identificare specifică pe lot; costul produsului finit = cost materiale consumate / cantitate reală.

## Etape
| # | Etapă | Livrabile |
|---|---|---|
| 0 | Conservarea sursei | `tools/capture` (captură reluabilă, manifest SHA-256, raport), arhivă publică, backup complet + probă de restaurare |
| 1 | Fundație | schelet Laravel, schemă, zecimale, MariaDB de test |
| 2 | ERP v1 | recepții, consum, producție, transfer, inventar, pierderi, retururi, stornare, rețetar versionat, case, Z, import vânzări, rapoarte |
| 3 | Acces | autentificare, resetare parolă, 2FA, roluri/permisiuni pe resursă-acțiune-locație, audit |
| 4 | Locații + catalog | evidență unică, program, excepții, „Deschis acum”, arome, disponibilitate zilnică |
| 5 | CRM | formulare Contact/Evenimente idempotente, flux cereri, ofertă PDF, export, retenție |
| 6 | CMS | secțiuni, versiuni, programare, media, SEO, redirecționări, teme sezoniere, import repetabil |
| 7 | Site public + 3D | pagini SSR, scenă Three.js „De la laborator la cornet”, fallback static, JSON-LD, sitemap |
| 8 | Instalare cPanel | ZIP, `install.php` cu token, wizard, lock, cron, pachete de actualizare |
| 9 | Tablete Android în locații (cerință nouă, 26.12.2026) | aplicație Android POS în mod chioșc, activată prin cod QR; bon fiscal pe imprimantă fiscală Datecs prin Bluetooth; API de dispozitive pe server |
| 10 | QA | migrare reconciliată, scenarii §7, Lighthouse ×3 pe șablon, manuale |

## Etapa 9 — tablete Android (cerința operatorului) — implementată 2026-12-27, neverificată pe aparate (vezi STATUS.md)
Cerință: fiecare locație are un dispozitiv Android; la activare se scanează un cod QR, după care dispozitivul rulează doar aplicația noastră; aplicația tipărește bonul fiscal pe imprimanta fiscală Datecs, conectată prin Bluetooth.

Abordare propusă:
- **Mod chioșc**: provizionare Android Enterprise „dedicated device” prin QR la primul start (dispozitiv resetat din fabrică, Android 9+). Aplicația devine *device owner* și pornește în *lock task mode*. QR-ul de provizionare conține adresa APK-ului semnat, suma de control și datele de asociere cu locația.
- **Asociere cu serverul**: panoul generează pentru fiecare casă/locație un cod de activare cu durată scurtă, de unică folosință; aplicația îl schimbă pe un token de dispozitiv, revocabil din panou. Tot traficul prin HTTPS.
- **Vânzare**: aplicația trimite comenzile de bon către imprimanta fiscală Datecs prin Bluetooth (bonul este emis de aparatul fiscal, nu de aplicație), apoi raportează serverului vânzarea cu numărul bonului și o cheie de idempotență; serverul descarcă stocul o singură dată (aceeași logică PLU → produs deja testată). Fără conexiune: coadă locală cu retrimitere.
- **Raport Z**: declanșat din aplicație, citit de la aparat și trimis serverului (cheie unică casă + număr Z).

Necesar de la operator înainte de implementare: modelul exact al imprimantei fiscale Datecs și versiunea de firmware/protocol (ex. DP-25, FP-700, FMP-350 etc.), modelul și versiunea Android a tabletelor, dacă tabletele pot fi resetate din fabrică, lista de produse/PLU și cotele de TVA programate în aparat. Emiterea reală de bonuri se poate testa numai pe aparatul fizic, la locație.
