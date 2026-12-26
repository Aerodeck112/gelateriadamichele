# Manual de instalare pe cPanel — Gelateria da Michele

Acest manual descrie instalarea site-ului și a panoului `/admin` pe o găzduire cPanel obișnuită, **numai din browser**:
fără SSH, fără Composer, fără Node. Durează aproximativ 20–30 de minute.

> **Ce a fost verificat și ce nu.** Instalatorul a fost probat într-un mediu de test asemănător cPanel (vezi
> `docs/qa/instalare.md`). **Nu a fost încă rulat pe găzduirea reală.** Pașii din cPanel (denumiri de meniuri,
> calea PHP pentru cron) sunt cei obișnuiți și pot diferi ușor de la un furnizor la altul; capitolul 9 listează
> ce trebuie confirmat la prima instalare reală. Recomandare: prima instalare se face pe un **subdomeniu de probă**
> (staging), nu peste site-ul existent.

## 1. Ce primiți

| Fișier | Rol | Unde ajunge |
|---|---|---|
| `gelateria-da-michele-vX.Y.Z-instalare.zip` | pachetul de instalare | se încarcă pe server |
| `gelateria-da-michele-vX.Y.Z-instalare.zip.sha256` | suma de control a arhivei | rămâne la dumneavoastră (verificare) |
| `gelateria-da-michele-vX.Y.Z-instalare.manifest.txt` | lista tuturor fișierelor din arhivă | rămâne la dumneavoastră |
| `gelateria-da-michele-vX.Y.Z-TOKEN-INSTALARE.txt` | **tokenul de instalare** | **NU se încarcă pe server**; îl primiți separat de arhivă |

Arhiva nu conține parole, fișier `.env`, backupuri, date ale clienților sau fotografii. Tokenul nu se află în arhivă:
acolo există doar amprenta lui (în `app-private/instalare/token.hash`), cu care instalatorul îl verifică.

Conținutul arhivei:

```
CITESTE-MA.txt
MANUAL-INSTALARE.md      acest manual
app-private/             aplicația PRIVATĂ (cod, biblioteci, configurare) — NU are voie să fie accesibilă din internet
public_html/             fișierele PUBLICE (index.php, .htaccess, install.php, build/, media/)
```

## 2. Înainte de a începe (în cPanel)

1. **Versiunea PHP: 8.3 sau mai nouă.**
   cPanel → **MultiPHP Manager** → bifați domeniul → alegeți *PHP 8.3* → **Apply**.
   La unii furnizori meniul se numește **Select PHP Version**: alegeți 8.3 și apăsați *Set as current*.
2. **Extensii PHP** (în *Select PHP Version → Extensions*, dacă există acest ecran): `pdo_mysql`, `mbstring`, `openssl`,
   `fileinfo`, `gd`, `dom`, `xml`, `tokenizer`, `ctype`, `json`, `zip`, `intl`, `curl`. De regulă sunt deja active.
   Instalatorul le verifică și vă spune exact ce lipsește.
3. **Certificat SSL (HTTPS).** cPanel → **SSL/TLS Status** → *Run AutoSSL*. Instalatorul acceptă tokenul numai prin `https://`.
4. **Bază de date goală.** cPanel → **MySQL® Databases**:
   - *Create New Database* — de exemplu `utilizator_gelateria`;
   - *Add New User* — de exemplu `utilizator_gdm`, cu o parolă generată (*Password Generator*); notați-o;
   - *Add User To Database* → bifați **ALL PRIVILEGES**.

   Baza trebuie să fie **goală**. Instalatorul refuză o bază care conține deja tabele și nu modifică nimic în ea.
5. (Opțional) **Adresă de e-mail** pentru notificări (cPanel → *Email Accounts*), dacă doriți să configurați SMTP acum.

## 3. Încărcarea și extragerea fișierelor

Notații: `UTILIZATOR` este numele contului cPanel; directorul lui este `/home/UTILIZATOR`.

1. cPanel → **File Manager**. Sus-dreapta: **Settings** → bifați **Show Hidden Files (dotfiles)** → *Save*.
   Fără această setare fișierele `.htaccess` nu se văd și nu se mută.
2. Intrați în `/home/UTILIZATOR` (directorul de deasupra lui `public_html`).
3. **Upload** → încărcați arhiva `…-instalare.zip`. Nu încărcați fișierul cu tokenul.
4. Click dreapta pe arhivă → **Extract** → destinația `/home/UTILIZATOR`. Apar: `app-private/`, `public_html/`
   (conținutul se adaugă peste directorul `public_html` existent), `CITESTE-MA.txt`, `MANUAL-INSTALARE.md`.
5. Verificați rezultatul:

   ```
   /home/UTILIZATOR/app-private/artisan
   /home/UTILIZATOR/app-private/vendor/…
   /home/UTILIZATOR/app-private/instalare/token.hash
   /home/UTILIZATOR/public_html/index.php
   /home/UTILIZATOR/public_html/install.php
   /home/UTILIZATOR/public_html/.htaccess
   /home/UTILIZATOR/public_html/cale-aplicatie.php
   /home/UTILIZATOR/public_html/build/…
   /home/UTILIZATOR/public_html/media/.htaccess
   ```
6. Ștergeți arhiva ZIP de pe server după extragere.

**Atenție:** directorul `app-private` **nu** se pune în `public_html`. Dacă ajunge acolo din greșeală, instalatorul
se oprește la pasul „Verificări” cu mesajul „Zona privată… se află într-o zonă servită public”.

Dacă `public_html` conținea deja un site (de exemplu vechiul WordPress), **nu instalați peste el**: folosiți un
subdomeniu de probă (vezi 3.1) și treceți pe domeniul principal abia după backupul și verificările din procedura de lansare.

### 3.1 Domeniu adițional sau subdomeniu

Dacă site-ul se instalează pe un domeniu adițional/subdomeniu, rădăcina lui publică este alta (o vedeți în cPanel →
*Domains*, coloana *Document Root*), de exemplu `/home/UTILIZATOR/proba.exemplu.ro`.

1. Extrageți arhiva tot în `/home/UTILIZATOR`.
2. Mutați **conținutul** directorului extras `public_html/` (inclusiv fișierele ascunse) în rădăcina publică a domeniului.
3. Lăsați `app-private` în `/home/UTILIZATOR/app-private` (sau redenumiți-l, de exemplu `gelateria-privat`), **în afara**
   oricărei rădăcini publice.
4. Editați fișierul `cale-aplicatie.php` din rădăcina publică a domeniului (File Manager → *Edit*) și scrieți calea completă:

   ```php
   <?php

   return '/home/UTILIZATOR/app-private';
   ```

## 4. Instalarea din browser

Deschideți `https://DOMENIUL-DVS/install.php`.

| Pas | Ce faceți |
|---|---|
| **Token** | Lipiți tokenul din fișierul `…-TOKEN-INSTALARE.txt` (ultima linie). După 5 tokenuri greșite instalatorul se blochează 15 minute. |
| **1. Verificări** | Pagina arată versiunea PHP, extensiile, drepturile de scriere, integritatea fișierelor extrase, spațiul pe disc și rescrierea adreselor. Orice rând marcat **EROARE** trebuie rezolvat (mesajul spune cum), apoi reîncărcați pagina. |
| **2. Adresa site-ului** | Adresa publică, de exemplu `https://gelateriadamichele.ro` (fără „/” la final). Fus orar: `Europe/Bucharest`. |
| **3. Baza de date** | Server: `localhost`; port `3306`; numele bazei, utilizatorul și parola create la capitolul 2. Butonul testează conexiunea și verifică faptul că baza este goală. |
| **4. E-mail (SMTP)** | Opțional. Dacă îl săriți, mesajele se scriu doar în jurnalul privat și îl puteți configura ulterior în `.env`. Date uzuale cPanel: server `mail.domeniul-dvs.ro`, port 465 (SSL/TLS), utilizator = adresa de e-mail completă. |
| **5. Administrator** | Numele, e-mailul și parola primului administrator. **Nu există parolă implicită.** Parola: cel puțin 12 caractere, cu literă mică, literă mare, cifră și simbol. |
| **6. Import de conținut** | Opțional. Apare lista pachetelor de conținut aflate în `app-private/storage/app/import/`. Se poate face și mai târziu, din panou. |
| **7. Rezumat** | Verificați datele și apăsați **Pornește instalarea**. |
| **8. Instalare** | Pagina creează tabelele în loturi scurte și înaintează singură. La final apare „Instalare finalizată”, cu linia de cron pentru acest server. **Copiați linia de cron** înainte de a închide pagina (se găsește și în `app-private/instalare/raport-instalare.json`). |

### Dacă instalarea se întrerupe

Redeschideți `https://DOMENIUL-DVS/install.php`, introduceți din nou tokenul (dacă vi se cere) și apăsați **Continuă**:
instalarea se reia de la lotul următor. Nu ștergeți nimic din baza de date.

Dacă întreruperea s-a produs chiar în timpul unui lot, pagina arată lotul ca „întrerupt” și butonul
**Curăță lotul întrerupt și reia**: sunt eliminate doar tabelele acelui lot, apoi lotul se execută din nou.

### Dacă vedeți „404 — Pagina nu există” la install.php

Este răspunsul normal **după** o instalare încheiată (instalatorul este blocat definitiv) sau dacă lipsește fișierul
privat `app-private/instalare/token.hash`. Pentru o reinstalare intenționată vedeți capitolul 8.

## 5. Imediat după instalare

1. **Ștergeți `install.php`** din rădăcina publică (File Manager). Este deja blocat, dar nu mai este necesar.
2. **Prima autentificare:** `https://DOMENIUL-DVS/admin`, cu e-mailul și parola alese. Contul de administrator este obligat
   să activeze **verificarea în doi pași**: instalați pe telefon o aplicație de autentificare (Google Authenticator,
   Authy, 1Password), adăugați cheia afișată și introduceți codul din 6 cifre. Dacă panoul afișează coduri de recuperare, păstrați-le într-un loc sigur.
3. **Cron** (capitolul 6).
4. **Primul backup** (documentul `proceduri-backup-restaurare-actualizare.md`).

## 6. Sarcina periodică (cron)

cPanel → **Cron Jobs**:

- *Common Settings*: **Once Per Five Minutes (\*/5 \* \* \* \*)**;
- *Command*: partea de comandă din linia afișată de instalator, de forma:

  ```
  /usr/local/bin/php /home/UTILIZATOR/app-private/artisan gdm:cron >/dev/null 2>&1
  ```

Linia completă (cu programarea) arată așa:

```
*/5 * * * * /usr/local/bin/php /home/UTILIZATOR/app-private/artisan gdm:cron >/dev/null 2>&1
```

Ce face: publică paginile programate, retrimite notificările de cereri care nu au putut fi trimise, aplică retenția
cererilor închise (numai dacă `CRM_RETENTIE_LUNI` este setat în `.env`) și șterge intrările expirate din cache.
Dacă o rulare nu s-a terminat când pornește următoarea, cea nouă iese imediat (blocare pe fișier).

**Verificare:** după 10 minute, deschideți în File Manager fișierul privat
`app-private/storage/app/private/cron-ultima-rulare.json`. Trebuie să conțină data ultimei rulări și `"reusit": true`.

Dacă fișierul nu apare: calea către PHP pentru linia de comandă diferă pe serverul dumneavoastră. Variante uzuale:
`/opt/cpanel/ea-php83/root/usr/bin/php`, `/usr/local/bin/ea-php83`, `/opt/alt/php83/usr/bin/php`. Pagina *Cron Jobs*
din cPanel afișează de obicei un exemplu cu calea corectă; altfel întrebați furnizorul „care este calea PHP 8.3 CLI pentru cron”.

## 7. Unde se află fiecare lucru

| Loc | Conținut | Observații |
|---|---|---|
| `/home/UTILIZATOR/app-private/.env` | configurația privată: cheia aplicației, parola bazei, SMTP | drepturi 600; nu se trimite prin e-mail; intră în backup |
| `/home/UTILIZATOR/app-private/storage/logs/` | jurnalele aplicației | private |
| `/home/UTILIZATOR/app-private/storage/app/` | fișiere private ale aplicației, pachete de import | private; intră în backup |
| `/home/UTILIZATOR/app-private/instalare/instalat.lock` | blocarea instalatorului | **nu se șterge** |
| `/home/UTILIZATOR/app-private/instalare/raport-instalare.json` | data instalării, versiunea, linia de cron | fără secrete |
| `/home/UTILIZATOR/public_html/media/` | fotografiile și fișierele încărcate din panou | publice; intră în backup |
| `/home/UTILIZATOR/public_html/build/` | CSS/JS compilate | se înlocuiesc la actualizare |

**Tokenul de instalare** nu este pe server. Se află numai în fișierul `…-TOKEN-INSTALARE.txt` primit separat și devine
inutil după instalare (amprenta lui este ștearsă de pe server la final).

## 8. Situații speciale

- **Token pierdut sau compromis înainte de instalare.** Pe calculatorul de dezvoltare: `php tools/pachet/genereaza-token.php`.
  Comanda afișează un token nou și linia `sha256:…`. Înlocuiți conținutul fișierului privat
  `app-private/instalare/token.hash` cu acea linie (File Manager → *Edit*).
- **Instalator blocat 15 minute** după tokenuri greșite: așteptați sau ștergeți fișierul privat `app-private/instalare/incercari.json`.
- **Eroare 500 la orice pagină** imediat după extragere: de regulă versiunea PHP este mai veche de 8.3 (capitolul 2, punctul 1)
  sau fișierul `.htaccess` nu a fost mutat (File Manager → *Show Hidden Files*).
- **Paginile interne dau 404, dar prima pagină merge:** lipsește `.htaccess` din rădăcina publică sau rescrierea adreselor nu este activă.
- **Reinstalare intenționată de la zero** (doar pe un mediu de probă): goliți baza de date din cPanel, ștergeți
  `app-private/.env`, cele două fișiere `instalat.lock` (`app-private/instalare/` și `app-private/storage/app/private/`),
  reîncărcați pachetul și folosiți un token nou. Pe site-ul de producție nu se reinstalează: se restaurează din backup.

## 9. De confirmat la prima instalare pe găzduirea reală

Aceste puncte **nu au putut fi verificate** în mediul de test (serverul de test nu este Apache/LiteSpeed și nu are cPanel):

1. regulile `.htaccess`: rescrierea adreselor, refuzul fișierelor ascunse, refuzul `cale-aplicatie.php`;
2. **blocarea execuției de scripturi în `media/`**: după instalare, încărcați prin File Manager un fișier `proba.php` în
   `public_html/media/`, deschideți `https://DOMENIU/media/proba.php` — trebuie să primiți **403**, nu conținutul executat; ștergeți fișierul;
3. `https://DOMENIU/.env` și `https://DOMENIU/cale-aplicatie.php` răspund 403/404, iar directorul `app-private` nu este accesibil
   sub niciun domeniu al contului;
4. extragerea arhivei din File Manager (aprox. 7 100 de fișiere, 14 MB arhivat) și limitele contului (număr de fișiere/inode, spațiu);
5. calea PHP CLI pentru cron și rularea efectivă la 5 minute;
6. trimiterea reală de e-mail prin SMTP-ul găzduirii;
7. durata loturilor de instalare față de limita de execuție a găzduirii;
8. comportamentul pe LiteSpeed, dacă găzduirea îl folosește în loc de Apache.
