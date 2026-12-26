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

**Aplicația nu emite bonuri fiscale.** Fiecare casă de marcat are afișat modul de lucru: manual, import sau conectat. Emiterea fiscală rămâne la casa de marcat / imprimanta fiscală.

## 7. Istoric

**Administrare → Istoric** arată cine a modificat ce și când (setări, pagini, documente, utilizatori).

## 8. Ce nu face încă aplicația

- Aplicația Android pentru tablete (mod chioșc activat prin cod QR) și tipărirea bonului pe imprimanta fiscală Datecs prin Bluetooth nu sunt realizate; vezi `PLAN.md`, etapa 9.
- Perioada de păstrare a cererilor din Setări → CRM nu declanșează singură anonimizarea; aceasta pornește numai dacă este activată explicit pe server (vezi procedurile).
