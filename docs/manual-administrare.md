# Manual de administrare — Gelateria da Michele

Panoul de administrare se deschide la adresa `https://domeniul-vostru/admin`. Tot ce vedeți depinde de rolul primit; ce nu aveți voie să folosiți nu apare în meniu și este refuzat și la accesare directă.

## 1. Autentificare

1. Introduceți e-mailul și parola. După mai multe încercări greșite, autentificarea se blochează temporar.
2. **Administratorii** sunt obligați să activeze verificarea în doi pași la prima intrare: scanați codul cu o aplicație de tip Authenticator și păstrați codurile de rezervă într-un loc sigur.
3. „Am uitat parola” trimite un link de resetare pe e-mail (necesită SMTP configurat).

## 2. Roluri

Rolurile inițiale sunt: administrator, manager, laborator, gestionar, operator locație, marketing, contabil (numai citire). Se modifică din **Administrare → Roluri**. Un rol se poate acorda **doar pentru o locație**: operatorul unei gelaterii vede numai documentele, stocul și disponibilitatea locației sale.

Numai administratorul poate modifica **Setările**.

## 3. Site

| Ecran | La ce folosește |
|---|---|
| **Pagini** | Textele paginilor (Despre noi, Cum producem, politici). O pagină este o listă de secțiuni: titlu, text, listă, buton, imagine, întrebări frecvente, pași, video. |
| **Media** | Fotografiile. La fiecare completați textul alternativ și, dacă e cazul, creditul; „punctul focal” stabilește ce rămâne vizibil când fotografia este decupată. |
| **Galerii** | Ordinea fotografiilor din pagina Galerie și din banda de pe pagina principală. |
| **Locații** | Registrul unic al gelateriilor: adresă, traseu, program, închideri speciale, sezon, fotografii. |
| **Arome** | Catalogul public de arome: nume, descriere, culoare, alergeni. |
| **Ce găsești azi** | Lista aromelor disponibile azi la o gelaterie. |
| **Teme sezoniere** | O culoare de accent și un mesaj afișate într-un interval de date. |
| **Redirecționări** | Adrese vechi care trebuie să ducă la pagina nouă echivalentă. |
| **Import conținut** | Preluarea conținutului arhivat din site-ul vechi. |

### Publicarea unei pagini

1. **Salvați ciorna** — nu apare pe site.
2. **Previzualizare** — deschide un link valabil 24 de ore, pe care îl puteți trimite cuiva pentru aprobare.
3. **Publică** acum sau **Programează** o dată și o oră (programarea are nevoie de cron, vezi manualul de instalare).
4. Orice versiune mai veche poate fi readusă ca ciornă din **Istoricul versiunilor**. **Retrage** scoate pagina de pe site fără să o șteargă.

O pagină modificată de mână nu mai este suprascrisă de un import ulterior.

### Locații: ce apare pe site

- O locație apare pe site numai cu starea publică „publicat”.
- „Deschis acum” se afișează **doar** dacă programul este marcat ca **confirmat**; altfel site-ul scrie „Verifică programul”.
- O **închidere specială** (o zi anume) are prioritate față de programul săptămânal. În afara sezonului setat, locația apare ca închisă.
- Coordonatele se folosesc (pentru „cea mai apropiată gelaterie” și pentru Google) numai dacă sunt marcate ca verificate.

### Ce găsești azi

Alegeți gelateria, bifați aromele și salvați. Pe site apare ora actualizării. **Lista expiră la miezul nopții**: a doua zi, până la o nouă actualizare, site-ul arată catalogul general cu mențiunea că disponibilitatea se confirmă la gelaterie.

### Arome și alergeni

Alergenii apar pe site numai dacă sunt marcați ca **verificați**. Nu publicați gramaje, costuri sau rețete: acestea țin de Rețetar și rămân interne.

## 4. Setări (administrator)

- **Organizație**: nume, e-mail, telefon, rețele sociale, logo, textul „Ore de funcționare” din subsol. Dacă textul lipsește, subsolul trimite la programul fiecărei locații.
- **Meniu**: ordinea și denumirile din meniu. Primele cinci apar în bara de sus, restul sub „⋮”.
- **Prima secțiune**: titlul, textul și fotografia mare de pe pagina principală.
- **Pagina principală**: fotografiile și textele secțiunilor „Povestea noastră” și „Evenimente”, declarația pe fond bleumarin și anul înființării.
- **Scena 3D**: forma și culorile cornetului (inclusiv manșonul de hârtie) sau dezactivarea scenei; dezactivată, rămâne desenul static.
- **Analiză și verificări**: ID Google Analytics 4 și codurile Search Console / Bing. Cu un ID GA4, site-ul afișează bannerul de acord și măsoară numai după accept.

## 5. Clienți (cereri de contact și de evenimente)

- Fiecare cerere primește un **număr de referință** și este salvată înainte de trimiterea e-mailului de notificare. Dacă e-mailul nu pleacă, cererea rămâne în listă, iar trimiterea se reia automat.
- Starea unei cereri: **nou → contactat → ofertat → confirmat → finalizat / pierdut**.
- La o cerere puteți adăuga note, un responsabil, un termen și puteți genera o **ofertă PDF**.
- Acordul de marketing este separat și opțional; aplicația **nu trimite campanii**.
- **Anonimizarea** unei cereri șterge datele personale și nu se poate anula.

## 6. Gestiune

Stocul rezultă exclusiv din documente **confirmate**; un document confirmat nu se mai modifică, ci se **stornează** cu motiv.

| Operațiune | Unde |
|---|---|
| Recepție, consum, transfer (expediere + primire), inventar, pierderi, retur | **Documente** |
| Rețete cu versiuni, fișă tipăribilă, cost | **Rețetar** |
| Fișă de producție: loturi consumate, cantitate planificată / realizată, pierdere, lot rezultat | **Producție** |
| Stocul pe gestiuni și loturi, cu termene de valabilitate | **Stoc curent** |
| Rapoarte Z introduse manual sau importate din CSV | **Rapoarte Z** |
| Import de vânzări detaliate din CSV, cu asocierea coloanelor și previzualizare | **Import vânzări** |
| Rapoarte filtrabile, export CSV / PDF | **Rapoarte** |

Reguli importante:

- Stocul negativ este blocat: un consum mai mare decât stocul lotului este refuzat.
- Unitățile se convertesc numai prin conversii definite explicit în **Nomenclatoare → Conversii**.
- Sugestia de loturi la consum urmează regula „expiră primul, iese primul”.
- Reimportul aceluiași fișier de vânzări sau al aceluiași raport Z **nu** dublează datele.
- Un cod PLU de la casă se leagă de un produs din **Mapare PLU**; vânzarea descarcă stocul o singură dată.
- Marja apare în rapoarte numai când există date suficiente de cost.

**Aplicația nu emite bonuri fiscale.** Fiecare casă de marcat are afișat modul de lucru: manual, import sau conectat. Emiterea fiscală rămâne la casa de marcat / imprimanta fiscală, inclusiv când vânzarea pornește de pe tabletă (secțiunea 7).

## 7. Tablete Android

Fiecare casă de marcat poate avea o tabletă Android (Xiaomi Pad) care rulează numai aplicația casei și comandă aparatul fiscal Datecs DP-25 prin Bluetooth. **Bonul fiscal este emis de aparatul fiscal.** Panoul nu emite și nu simulează bonuri: doar consemnează vânzările și rapoartele Z pe care le raportează tableta și descarcă stocul o singură dată.

Totul se face din **Nomenclatoare → Dispozitive**. Drepturi: „Tablete (dispozitive) → Vede” pentru listă, „→ Administrează” pentru coduri și revocare (pe locațiile rolului). Pachetul aplicației îl poate încărca doar administratorul.

Prima punere în funcțiune la locație se face după [protocolul de testare a tabletelor](protocol-testare-tablete.md) (listă de pași cu rubrică de rezultate și regula de oprire).

### 7.1 Pregătire (o singură dată)

1. **Nomenclatoare → Case de marcat**: casa există, cu locația și gestiunea din care se descarcă stocul.
2. **Nomenclatoare → Mapare PLU**: pentru fiecare produs vândut de pe tabletă completați, pe lângă PLU și produs, **prețul de vânzare**, **grupa de TVA** (litera programată în aparatul fiscal — o confirmă tehnicianul de service), opțional numele scurt, categoria, culoarea butonului și ordinea. Un PLU fără preț sau fără grupă de TVA nu apare pe tabletă. Debifați „Se vinde de pe tabletă” ca să ascundeți temporar un produs.
3. **Dispozitive → Aplicația pentru tablete (APK)** (administrator): încărcați pachetul APK **semnat** primit de la dezvoltator și scrieți versiunea lui. Pagina arată versiunea, mărimea și amprenta SHA-256; comparați amprenta cu cea comunicată de dezvoltator. Fișierul se păstrează pe server, în afara codului, și este descărcat de tablete de la `https://DOMENIU/aplicatie/gdm-casa.apk`.

### 7.2 Activarea unei tablete

1. În **Dispozitive** alegeți casa și apăsați **Generează cod de activare**.
2. Pagina care apare se afișează **o singură dată** și conține codul de 8 cifre (valabil 15 minute, o singură folosire) și codul QR de provizionare. Dacă o închideți, generați alt cod; cel vechi, nefolosit, se anulează.
3. **Tabletă nouă sau resetată (recomandat):** readuceți tableta la setările din fabrică, la ecranul de bun venit atingeți de 6 ori același loc gol până pornește cititorul QR, scanați codul, conectați tableta la Wi-Fi. Tableta descarcă aplicația, o instalează, se asociază singură cu casa și rămâne blocată pe aplicație (mod chioșc).
4. **Aplicația este deja instalată:** deschideți-o, introduceți adresa site-ului și tastați cele 8 cifre.
5. În aplicație împerecheați aparatul fiscal prin Bluetooth. În lista **Dispozitive** tableta apare „activ”, cu ora ultimului semnal, versiunea aplicației și starea imprimantei.

Fără pachetul APK încărcat, pagina arată doar codul de tastat și un mesaj care explică de ce lipsește codul QR.

### 7.3 Revocare

**Dispozitive → Revocă** (cu confirmare) oprește imediat tableta: nu mai primește catalogul și nu mai poate trimite vânzări. Folosiți-o la pierdere, furt, înlocuire sau mutarea tabletei la altă casă. Pentru a o folosi din nou, generați un cod nou și activați-o iar.

### 7.4 Bonuri de verificat

O vânzare deja emisă de aparatul fiscal nu este refuzată niciodată. Dacă ceva nu se leagă — PLU fără produs asociat, stoc insuficient în gestiunea casei, total diferit de suma liniilor sau a plăților — bonul apare în **Dispozitive → Bonuri de verificat**, cu explicația. Corectați cauza (completați maparea PLU, recepționați / transferați stocul) și apăsați **Reia**: stocul rămas nedescărcat se descarcă atunci, o singură dată.

Rapoartele Z trimise de tabletă apar în **Gestiune → Rapoarte Z**; același număr Z pe aceeași casă nu se înregistrează de două ori. Dacă aceleași bonuri sunt importate ulterior și din CSV, liniile existente sunt sărite.

Generarea codurilor, activările, revocările și încărcarea APK-ului apar în **Administrare → Istoric**. Codurile și tokenurile nu sunt păstrate în clar nicăieri.

## 8. Istoric

**Administrare → Istoric** arată cine a modificat ce și când (setări, pagini, documente, utilizatori).

## 9. Ce nu face încă aplicația

- Partea de server pentru tabletele Android este realizată (secțiunea 7), dar **nu a fost încercată cu o tabletă și un aparat fiscal reale**: provizionarea prin QR, descărcarea APK-ului de pe găzduire și tipărirea pe Datecs DP-25 se verifică la locație, împreună cu aplicația Android.
- Perioada de păstrare a cererilor din Setări → CRM nu declanșează singură anonimizarea; aceasta pornește numai dacă este activată explicit pe server (vezi procedurile).
