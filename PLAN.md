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
| 9 | QA | migrare reconciliată, scenarii §7, Lighthouse ×3 pe șablon, manuale |
