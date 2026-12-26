# Proceduri: backup, restaurare, actualizare și revenire

Se aplică instalării pe cPanel descrise în `manual-instalare-cpanel.md`. Notații: `UTILIZATOR` = contul cPanel,
aplicația privată în `/home/UTILIZATOR/app-private`, rădăcina publică în `/home/UTILIZATOR/public_html`.

> **Stadiul verificării.** Toate procedurile de mai jos au fost executate în mediul de test asemănător cPanel
> (rezultate în `docs/qa/instalare.md`, capitolele 12 și 13), cu instrumente din linia de comandă (`mysqldump`, `tar`).
> Pașii echivalenți din interfața cPanel (phpMyAdmin, File Manager, Cron Jobs) **nu au fost încă executați pe găzduirea reală**.
> Prima restaurare de probă pe găzduire se face pe un subdomeniu, nu peste site-ul de producție.

## 1. Ce trebuie salvat

| Ce | Unde este | De ce |
|---|---|---|
| **Baza de date** | MySQL/MariaDB (numele din `.env`, `DB_DATABASE`) | toate datele: conținut, stocuri, producție, vânzări, cereri, utilizatori, jurnal |
| **Configurația privată** | `app-private/.env` | conține `APP_KEY`. **Fără cheia aceasta, secretele 2FA din bază nu mai pot fi citite** și toți utilizatorii ar trebui să-și reactiveze verificarea în doi pași |
| **Fișierele media** | `public_html/media/` | fotografiile și fișierele încărcate; baza de date conține doar referințe către ele |
| **Fișierele private** | `app-private/storage/app/` | documente private și pachete de import, inclusiv `instalat.lock` |
| **Starea instalării** | `app-private/instalare/` (`instalat.lock`, `cai.php`, `raport-instalare.json`) | blocarea instalatorului și căile |

Codul aplicației (`app`, `vendor`, `build` etc.) se poate reface oricând din pachetul ZIP al versiunii instalate, dar cel
mai simplu este să salvați directoarele `app-private` și `public_html` în întregime.

Nu este nevoie să salvați: `app-private/storage/framework/cache`, `…/sessions`, `…/views` (se refac singure).

## 2. Backup

### 2.1 Baza de date

cPanel → **phpMyAdmin** → selectați baza → **Export** → metoda *Quick*, format *SQL* → **Export**.
(Alternativ: cPanel → **Backup** → *Download a MySQL Database Backup* → click pe numele bazei; rezultă un fișier `.sql.gz`.)

### 2.2 Fișierele

cPanel → **File Manager**, cu *Show Hidden Files* activ:

1. în `/home/UTILIZATOR` selectați `app-private` și `public_html` → **Compress** → *Zip Archive* → nume de forma
   `backup-gelateria-AAAA-LL-ZZ.zip`, salvat în `/home/UTILIZATOR` (nu în `public_html`);
2. descărcați arhiva (**Download**) și exportul SQL pe calculator;
3. **ștergeți arhiva de pe server** după descărcare.

### 2.3 Reguli

- Backupul conține date personale și secrete (`.env`): se păstrează numai în locația de la capitolul 7, niciodată în `public_html`,
  pe e-mail sau în depozitul de cod.
- Un backup este complet numai dacă are **ambele** părți (SQL + fișiere) făcute în același moment.
- Notați lângă backup: data, versiunea aplicației (fișierul `app-private/VERSION`) și sumele SHA-256 ale celor două fișiere.
- Frecvență recomandată (de confirmat de operator): baza de date zilnic, fișierele săptămânal, și **obligatoriu înaintea
  oricărei actualizări**. Backupul automat al furnizorului de găzduire, dacă există, este o plasă de siguranță suplimentară, nu un înlocuitor.
- Un backup nerestaurat de probă nu este un backup verificat: faceți proba din capitolul 3 cel puțin o dată, apoi periodic.

### 2.4 Varianta din linia de comandă (dacă găzduirea oferă Terminal)

Comenzile cu care procedura a fost probată în mediul de test:

```bash
cd /home/UTILIZATOR
mysqldump --single-transaction --routines --triggers --no-tablespaces --default-character-set=utf8mb4 \
  -u UTILIZATOR_DB -p NUME_BAZA > backup-baza.sql
tar --exclude='app-private/storage/framework/cache/data/*' --exclude='app-private/storage/framework/sessions/*' \
    --exclude='app-private/storage/framework/views/*' -czf backup-fisiere.tar.gz app-private public_html
sha256sum backup-baza.sql backup-fisiere.tar.gz > SHA256SUMS
```

## 3. Restaurare

Restaurarea se face într-o **bază de date goală** și, pentru probă, pe un subdomeniu separat.

1. **Fișiere.** Încărcați arhiva de backup în `/home/UTILIZATOR` și extrageți-o (File Manager → *Extract*). Dacă restaurați în
   alt loc decât cel original, mutați `app-private` în afara rădăcinii publice și conținutul `public_html` în rădăcina publică a domeniului.
2. **Bază de date.** cPanel → *MySQL® Databases*: creați o bază nouă, goală, și acordați utilizatorului *ALL PRIVILEGES*.
   phpMyAdmin → selectați baza nouă → **Import** → alegeți fișierul `.sql` (sau `.sql.gz`) → **Import**.
3. **Ajustări, numai dacă s-a schimbat ceva față de original** (File Manager → *Edit*):
   - `app-private/.env`: `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` (dacă baza/utilizatorul au alt nume), `APP_URL` (dacă adresa
     site-ului este alta), `MEDIA_ROOT` (calea completă către `…/media` din noua rădăcină publică). **Nu modificați `APP_KEY`.**
   - `app-private/instalare/cai.php`: cele două căi (`privat`, `public`);
   - `cale-aplicatie.php` din rădăcina publică: calea către `app-private`, dacă nu este cea standard.
4. **Curățare.** Ștergeți conținutul directoarelor `app-private/storage/framework/cache/data`, `…/sessions` și `…/views`
   (dacă au fost incluse în backup). Directoarele trebuie să existe și să poată fi scrise (755).
5. **Verificare:**
   - prima pagină și o pagină interioară se deschid;
   - o imagine din `media/` se afișează;
   - autentificarea în `/admin` funcționează cu parola și cu aplicația de autentificare existente;
   - `https://DOMENIU/install.php` răspunde 404;
   - cron-ul scrie `app-private/storage/app/private/cron-ultima-rulare.json` (actualizați calea din linia de cron dacă s-a schimbat directorul);
   - numărul de rânduri din câteva tabele importante corespunde cu cel dinaintea backupului.
6. După o restaurare de probă: ștergeți instalarea de probă și baza ei, ca să nu rămână o copie a datelor accesibilă.

## 4. Actualizare

Actualizările se livrează ca pachet versionat: `gelateria-da-michele-vX.Y.Z-actualizare.zip` + `….zip.sha256`.
Pachetul conține **numai cod** (aplicație, biblioteci, fișiere compilate). Nu conține și nu atinge: `.env`, `storage/`,
`public_html/media/`, `cale-aplicatie.php`, blocarea instalatorului.

Ce face procedura (scriptul privat `app-private/instalare/actualizare.php`):

1. verifică suma SHA-256 a arhivei, tipul pachetului, căile din arhivă și faptul că versiunea este mai nouă decât cea instalată;
2. face un **backup SQL automat** în `app-private/copii-cod/VERSIUNE_DATA/baza-inainte.sql` (dacă găzduirea permite rularea `mysqldump`;
   altfel se oprește și cere confirmarea backupului manual — vezi pasul 2 de mai jos);
3. pornește **modul mentenanță** (vizitatorii văd „Revenim imediat”, HTTP 503; cron-ul nu rulează);
4. mută codul curent în `app-private/copii-cod/VERSIUNE_DATA/` și pune în loc codul nou, verificat fișier cu fișier cu manifestul pachetului;
5. rulează **numai migrările noi** ale bazei de date (niciodată `migrate:fresh` sau resetări);
6. oprește modul mentenanță și mută pachetul în `app-private/actualizari/aplicate/`.

### Pași pentru operator

1. **Backup complet** (capitolul 2). Obligatoriu, indiferent de backupul automat.
2. File Manager → în `app-private` creați, dacă nu există, directorul `actualizari` → încărcați acolo **ambele** fișiere:
   `…-actualizare.zip` și `…-actualizare.zip.sha256`. În director trebuie să fie o singură arhivă.
3. cPanel → **Cron Jobs** → adăugați o sarcină **temporară**, *Once Per Minute*:

   ```
   /usr/local/bin/php /home/UTILIZATOR/app-private/instalare/actualizare.php aplica >> /home/UTILIZATOR/app-private/storage/logs/actualizare-cron.log 2>&1
   ```

   (folosiți aceeași cale PHP ca la sarcina `gdm:cron`). Dacă găzduirea oferă **Terminal**, rulați comanda direct, o singură dată.

   Dacă jurnalul spune că backupul SQL automat nu este disponibil, adăugați la comandă opțiunea `--am-backup-sql`
   (prin care confirmați că ați făcut backupul de la pasul 1).
4. Așteptați 2–3 minute și deschideți `app-private/storage/logs/actualizari.log`. Ultima linie trebuie să fie
   „Actualizarea la versiunea X.Y.Z s-a încheiat”.
5. **Ștergeți sarcina cron temporară.** (Dacă mai rulează o dată, nu se întâmplă nimic: „Niciun pachet de actualizare…”.)
6. Verificați site-ul, autentificarea în panou și fișierul `app-private/VERSION`.

### Dacă actualizarea eșuează

- **Arhivă refuzată** (sumă de control greșită, pachet de alt tip, versiune mai veche): nu s-a modificat nimic. Reîncărcați pachetul corect.
- **Eșec la înlocuirea codului:** codul anterior este repus automat, baza nu a fost atinsă, mentenanța este oprită.
- **Eșec la migrări:** codul anterior este repus automat, pachetul este mutat în `actualizari/esuate/`, iar **modul mentenanță rămâne
  pornit**, pentru că baza de date poate fi parțial modificată. Jurnalul indică exact ce urmează:
  1. goliți baza (sau creați una nouă) și importați `copii-cod/VERSIUNE_DATA/baza-inainte.sql` (sau exportul manual) prin phpMyAdmin → *Import*;
  2. opriți mentenanța: aceeași metodă ca la pasul 3, cu comanda
     `…/instalare/actualizare.php mentenanta oprit` (o singură rulare, apoi ștergeți sarcina).

## 5. Revenire (rollback)

**Revenirea codului** la versiunea dinaintea ultimei actualizări:

```
/usr/local/bin/php /home/UTILIZATOR/app-private/instalare/actualizare.php revenire >> /home/UTILIZATOR/app-private/storage/logs/actualizare-cron.log 2>&1
```

(sarcină cron temporară, *Once Per Minute*, ștearsă după prima rulare; dacă mai rulează o dată în următoarele 30 de minute, nu face
nimic — o a doua revenire imediată cere opțiunea `--forteaza`). Scriptul pornește mentenanța, repune codul din `copii-cod/…`, păstrează codul
înlocuit în `copii-cod/…/cod-inlocuit-la-revenire/` și oprește mentenanța. **Media, `.env` și `storage/` nu sunt atinse.**

**Baza de date nu este modificată de revenire.** Consecințe:

- dacă actualizarea nu a adus migrări, revenirea codului este completă;
- dacă actualizarea a rulat migrări, tabelele și coloanele noi rămân în bază. Codul vechi le ignoră de regulă, dar acest lucru nu este
  garantat pentru orice migrare viitoare; notele fiecărei versiuni trebuie să precizeze dacă revenirea codului este suficientă;
- **revenirea bazei de date la starea dinaintea actualizării este posibilă numai prin importul backupului SQL făcut înaintea
  actualizării** (`copii-cod/VERSIUNE_DATA/baza-inainte.sql` sau backupul manual), într-o bază golită. Această operațiune
  **pierde tot ce s-a introdus după acel backup** (cereri, documente de stoc, vânzări). De aceea se decide de către responsabilul
  site-ului, nu automat, iar actualizările se fac în afara programului de lucru.

Comenzi ajutătoare (aceeași metodă de rulare):

```
…/instalare/actualizare.php stare                  # versiunea instalată, pachete în așteptare, copii disponibile
…/instalare/actualizare.php mentenanta pornit      # pornește manual modul mentenanță
…/instalare/actualizare.php mentenanta oprit
```

Directorul `app-private/copii-cod/` crește cu fiecare actualizare (codul anterior + un export SQL). După ce o versiune este
confirmată ca stabilă și există un backup complet mai nou, copiile vechi pot fi șterse manual din File Manager.

## 6. Construirea pachetelor (pentru dezvoltator)

Pe calculatorul de dezvoltare (necesită local PHP 8.3, Composer, Node/npm, rsync, zip):

```bash
echo "1.0.1" > VERSION                 # numărul noii versiuni
tools/pachet/construieste.sh           # produce în dist/ pachetele de instalare și de actualizare, .sha256, manifestele și tokenul
tools/pachet/proba-instalare.sh        # proba completă de instalare / actualizare / revenire în mediu izolat (baze gdm_inst_*)
```

Scriptul lucrează într-o copie temporară (vendor de producție, build Vite), verifică absența fișierelor interzise
(`.env`, teste, backupuri, media, jurnale, secrete din `.env` local) și se oprește cu eroare dacă găsește vreunul.

## 7. Locația securizată a backupului privat

> **De completat de operator.** Acest document nu conține și nu trebuie să conțină parole, chei sau adrese de autentificare.

| Element | Valoare |
|---|---|
| Unde se păstrează backupurile (serviciu / dispozitiv, fără date de autentificare) | *de completat* |
| Cine are acces (nume, funcție) | *de completat* |
| Unde sunt păstrate datele de acces la această locație (de exemplu managerul de parole al firmei) | *de completat* |
| Criptarea backupurilor (da/nu, metodă) | *de completat* |
| Frecvența și perioada de păstrare | *de completat* |
| Data ultimei restaurări de probă și cine a făcut-o | *de completat* |
| Locația backupului complet al site-ului vechi (arhiva de fișiere + export SQL), dinaintea reconstrucției | *de completat* |
