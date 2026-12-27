# Casa Gelateria — aplicația Android de casă

Aplicația de pe tabletele din locațiile Gelateriei da Michele (pachet `ro.gelateriadamichele.casa`).
Este ecranul de vânzare al vânzătorului: acesta atinge produsele, aplicația comandă casa de marcat
**Datecs DP-25** prin Bluetooth ca să emită bonul fiscal, apoi raportează vânzarea la serverul nostru.

> **Regula de bază:** bonul fiscal este emis numai de aparatul Datecs. Aplicația nu „simulează” bonuri.
> O vânzare este înregistrată doar după ce aparatul confirmă închiderea bonului. Simulatorul de casă de
> marcat există numai în teste (`app/src/test`) și nu ajunge în APK.

## Ce face

- **Mod chioșc.** Tableta provizionată prin cod QR rulează doar această aplicație (device owner, lock task,
  ecran „Acasă”, repornire la boot). Instalată de mână, pentru probe, merge la fel, cu banda „Mod chioșc inactiv”.
- **Activare.** Schimbă codul de 8 cifre din panoul de administrare pe un token păstrat criptat (Android Keystore).
- **Vânzare.** Categorii, plăcuțe de produse colorate, coș cu +/−, total, plată „Numerar” (cu rest) sau „Card”
  dintr-o atingere, plus „Plată mixtă” (o parte card, restul numerar, pe același bon).
- **Casa de marcat.** Protocolul Datecs este scris în aplicație (fără SDK-uri terțe): încadrare, retransmiteri,
  bon fiscal, anulare, rapoarte X și Z, intrare/ieșire de numerar, diagnostic, bon nefiscal de probă.
- **Server.** Catalog păstrat local (se poate vinde fără internet), coadă locală de vânzări care se retrimite
  până la confirmare („N vânzări de trimis”), semnal de viață, revocare.
- **Actualizare automată** (numai în modul chioșc): descarcă versiunea nouă de pe server, o verifică și o
  instalează singură când casa este în repaus.

> **Probele la locație** se fac după [`docs/protocol-testare-tablete.md`](../docs/protocol-testare-tablete.md):
> listă numerotată, de la pașii fără risc la primul bon fiscal, cu regula de oprire.

Contractul cu serverul este în [`docs/api-dispozitive.md`](../docs/api-dispozitive.md).

## Structura codului

| Loc | Conținut |
|---|---|
| `datecs/Cadru.kt`, `Legatura.kt` | încadrarea cadrelor, NAK/SYN, timeout și retransmitere — independent de firmware |
| `datecs/Dialect.kt`, `DialectX.kt` | tot ce ține de firmware: parametrii comenzilor, răspunsuri, octeți de stare, coduri de eroare |
| `datecs/CasaDeMarcat.kt`, `EmitereBon.kt` | operațiunile și fluxul bonului fiscal, cu recuperare după legătură ruptă |
| `server/` | forma JSON a mesajelor, clientul HTTP, coada de trimitere, regulile actualizării (`LogicaActualizare.kt`) |
| `Actualizare.kt` | descărcarea, verificarea și instalarea versiunii noi |
| `nucleu/` | bani (întregi, în bani), transliterare, coș |
| `Chiosc.kt`, `AdminReceiver.kt` | modul chioșc și provizionarea |
| `Imprimanta.kt`, `Sincronizare.kt`, `BazaDate.kt`, `Setari.kt`, `Seif.kt` | Bluetooth, fundal, SQLite, setări, criptare |
| `ui/` | ecranele: vânzare, activare, setări și diagnostic, dispozitiv revocat |

Aplicația nu are nicio bibliotecă terță (doar platforma Android și Kotlin); testele folosesc JUnit și `org.json`.

## Construire

Este nevoie de JDK 17+ (testat cu 21) și de Android SDK (platforma 35, build-tools 35.0.0).

```bash
# o singură dată: SDK-ul, în afara depozitului Git
sdkmanager --sdk_root=/opt/android-sdk "platform-tools" "platforms;android-35" "build-tools;35.0.0"
echo "sdk.dir=/opt/android-sdk" > android/local.properties      # fișier local, neurcat în Git

cd android
./gradlew test            # testele JVM (fără tabletă, fără emulator)
./gradlew assembleDebug   # APK de probă: app/build/outputs/apk/debug/app-debug.apk
```

APK-ul de probă (`debug`) este semnat cu o cheie de test și acceptă `http://` doar către `10.0.2.2`/`localhost`.
**Nu se pune pe tabletele din locații.**

## APK semnat pentru producție

Pe scurt (detaliile, în [`semnare.md`](semnare.md)):

```bash
cd android
GDM_KEYSTORE=/cale/sigura/gdm-casa.jks GDM_KEYSTORE_PAROLA=... GDM_CHEIE_ALIAS=gdm-casa GDM_CHEIE_PAROLA=... \
    ./construieste-release.sh 2 1.0.1        # versiuneCod versiuneNume
```

Calea și parolele keystore-ului vin numai din variabile de mediu sau din `android/keystore.properties` (fișier
local, ignorat de Git). Scriptul refuză să ruleze fără keystore, rulează testele, construiește și verifică
semnătura, apoi afișează versiunea, mărimea și suma SHA-256. APK-ul se încarcă în panoul de administrare, care îl
publică la `/aplicatie/gdm-casa.apk`; codul QR de provizionare conține adresa și suma lui de control.

## Actualizarea automată

Semnalul de viață (`/puls`, la 3 minute) aduce versiunea, suma SHA-256 și adresa pachetului aflat pe server.

- **În modul chioșc** (aplicația este proprietarul dispozitivului), dacă versiunea de pe server diferă de cea
  instalată, aplicația:
  1. descarcă fișierul prin HTTPS, numai de pe serverul la care este activată tableta, în spațiul ei privat;
  2. calculează SHA-256 și îl compară cu cel anunțat de server — **un fișier cu altă sumă nu se instalează
     niciodată**;
  3. citește pachetul și `versionCode` din fișier — se instalează doar aplicația noastră și doar dacă versiunea
     este **mai mare** decât cea instalată (niciodată o versiune mai veche sau aceeași);
  4. așteaptă ca tableta să fie în repaus: ecranul de vânzare, coșul gol, niciun bon în lucru, nicio operațiune
     pe casa de marcat, nicio fereastră deschisă și ecranul neatins de 60 de secunde;
  5. arată „Se actualizează aplicația…”, instalează fără întrebări (`PackageInstaller`), iar după repornire
     aplicația revine singură pe ecranul de vânzare, blocată în modul chioșc.
- Un pachet refuzat (sumă greșită, versiune mai veche, altă semnătură) nu se mai descarcă a doua oară; motivul
  apare în *Setări → Aplicația și tableta*. Vânzarea nu este afectată.
- **Fără modul chioșc** aplicația nu poate instala singură: arată doar „Versiune nouă disponibilă” (în banda de
  sus și în Setări); instalarea se face de mână (`adb install -r`).
- Baza de date locală (coada de vânzări netrimise) se păstrează la actualizare; tabelele nu se șterg niciodată.

## Activarea unei tablete prin cod QR

Pe tabletă nu trebuie să existe niciun cont și nicio configurare: se pornește de la resetarea din fabrică.

1. În panoul de administrare, generați codul de activare pentru casa locației; panoul afișează codul QR
   (codul este valabil 15 minute).
2. Resetați tableta la setările din fabrică (*Setări → Despre tabletă → Resetare din fabrică*).
3. La primul ecran („Bun venit” / alegerea limbii), atingeți de **6 ori** în același loc, pe o zonă liberă a
   ecranului. Se deschide cititorul de coduri QR.
4. Scanați codul QR din panou.
5. Conectați tableta la Wi-Fi când vi se cere.
6. Așteptați: tableta descarcă aplicația, verifică suma de control, o instalează ca proprietar al dispozitivului,
   apoi aplicația se activează singură cu datele din QR (`server` și `cod`) și descarcă produsele.
7. La prima deschidere aplicația cere alegerea unui **cod de service** (4–6 cifre) care protejează Setările.

Dacă activarea automată nu reușește (cod expirat), ecranul de activare rămâne deschis: generați un cod nou în
panou și introduceți-l de mână.

### Xiaomi / MIUI / HyperOS — de știut

- Provizionarea „device owner” prin QR **trebuie încercată pe modelul exact de tabletă** înainte de a pleca în
  locații. Pe unele versiuni MIUI/HyperOS atingerea de 6 ori nu deschide cititorul QR, asistentul cere un cont
  Xiaomi ori provizionarea este blocată; unele modele au nevoie de versiunea de firmware „Enterprise”.
- Cititorul QR al asistentului de configurare are nevoie, pe unele tablete, de serviciile Google ca să se descarce;
  de aceea Wi-Fi-ul poate fi cerut înainte de scanare.
- **Varianta de rezervă**, cu un calculator și cablu USB, pe o tabletă resetată, **fără niciun cont adăugat**:

  ```bash
  adb install app-release.apk
  adb shell dpm set-device-owner ro.gelateriadamichele.casa/.AdminReceiver
  ```

  Pe MIUI trebuie activate în *Opțiuni dezvoltator*: „Depanare USB”, „Instalare prin USB” și „Depanare USB
  (setări de securitate)”. Apoi se deschide aplicația și se introduc de mână adresa serverului și codul de activare.
- MIUI poate opri aplicațiile din fundal și poate cere permisiunea „Pornire automată”. În modul chioșc aplicația
  este mereu pe ecran, dar comportamentul la repornirea tabletei trebuie verificat pe model.
- Asocierea Bluetooth se face din setările sistemului, deschise din ecranul nostru de Setări. Pachetul de setări
  permis în modul chioșc este `com.android.settings`; dacă pe tabletă setările Bluetooth nu se deschid din
  aplicație, folosiți „Ieșire temporară din chioșc” din Setări.

### Ieșirea din modul chioșc

- **Revocare:** în panoul de administrare revocați dispozitivul. La următoarea legătură cu serverul, tableta arată
  „Dispozitiv revocat”, cu butonul **„Eliberează tableta”**, care scoate blocarea, restricțiile și dreptul de
  proprietar (`clearDeviceOwnerApp`). Dacă mai sunt vânzări netrimise, ecranul avertizează înainte.
- **Temporar (tehnician):** *Setări → Ieșire temporară din chioșc* (după codul de service).
- **Resetarea din fabrică din recovery nu este blocată** de aplicație.

Restricții aplicate în modul chioșc: fără pornire în modul sigur, fără utilizatori noi, fără instalări din surse
necunoscute, fără medii externe și transfer de fișiere prin USB, fără schimbarea datei și orei; ecranul rămâne
aprins la încărcător; permisiunea Bluetooth se acordă automat.

## Legarea casei de marcat DP-25

1. **Modul de lucru cu calculatorul.** Casa de marcat trebuie să accepte comenzi prin Bluetooth (mod „PC” /
   „imprimantă fiscală”). **Meniul exact și eventualele setări (interfață, viteză) trebuie confirmate în manualul
   românesc al aparatului sau cu tehnicianul de service autorizat** — nu le cunoaștem pentru firmware-ul românesc.
2. **Asociere.** În aplicație: ⚙ → cod de service → *Setări Bluetooth* → asociați aparatul (PIN-ul este cel din
   documentația aparatului).
3. **Alegere.** *Alege aparatul* → selectați casa de marcat din lista aparatelor asociate.
4. **Operator.** Completați codul operatorului, **parola operatorului** (nu este cunoscută de aplicație; o dă
   tehnicianul), numărul casei și, dacă e cazul, corespondența grupelor de TVA și a modurilor de plată:
   - implicit, după manualul seriei X: `A=1 B=2 C=3 D=4 E=5 F=6 G=7 H=8` și `numerar=0 card=1`;
   - literele grupelor din catalog trebuie să fie cele programate în aparat.

## Lista de verificare la prima pornire în locație

Protocolul complet, cu rubrică de rezultate și regula de oprire, este în
[`docs/protocol-testare-tablete.md`](../docs/protocol-testare-tablete.md). Pe scurt, în această ordine; **nu emiteți niciun bon fiscal înainte de pasul 5**.

1. *Test conexiune* — trebuie să apară numele aparatului, firmware-ul, seria și starea. Notați firmware-ul.
2. Verificați ceasul afișat al aparatului.
3. *Bon nefiscal de probă* — trebuie să iasă un bon scurt, lizibil, cu textul „Acesta NU este bon fiscal”.
4. Dacă pașii 1–3 nu merg: deschideți *Jurnal tehnic (hex)* și trimiteți-l tehnicianului/dezvoltatorului
   (nu conține parole).
5. Cu tehnicianul de service de față, emiteți **un bon fiscal de valoare mică** și verificați pe hârtie: denumirea,
   cota de TVA, modul de plată, totalul. Verificați apoi în panoul web că vânzarea a ajuns.
6. Probați un bon cu numerar și rest, apoi unul cu cardul.
7. La sfârșitul zilei: *Rapoarte → Raport Z*; verificați că a ieșit și că apare în panou.

## Plata mixtă și numerarul din sertar

- **Plată mixtă** (butonul de sub „Numerar” și „Card”): se scrie suma plătită cu cardul, se încasează pe
  terminalul bancar, apoi se introduce numerarul primit pentru rest. Pe bon, casa de marcat primește întâi plata
  cu cardul și apoi numerarul (două comenzi 53), așa că restul de dat clientului vine de la numerar. La server
  pleacă ambele plăți, cu sumele lor.
- **Intrare / ieșire de numerar** (*Rapoarte → Intrare / ieșire de numerar*, după codul de service): sumă de la
  tastatura de pe ecran, confirmare, apoi comanda 70 a casei de marcat, care tipărește bonul de serviciu. Eroarea
  aparatului este afișată pe înțeles, cu codul la „Detalii pentru tehnician”. Dacă legătura se rupe în timpul
  operațiunii, aplicația întreabă aparatul dacă totalul intrărilor/ieșirilor s-a schimbat, ca operațiunea să nu
  fie făcută de două ori.
  **Aceste operațiuni nu se trimit la server** (serverul nu are un punct de primire pentru ele): se notează
  doar local, pe tabletă, și se văd în aceeași fereastră (ultimele 12).

## Cum se comportă aplicația la probleme

- **Eroare a aparatului în timpul bonului** (hârtie, parolă greșită, TVA interzis…): aplicația anulează bonul
  început (comanda 60) și spune vânzătorului ce s-a întâmplat; coșul rămâne.
- **Totalul calculat de aparat diferă de al aplicației** (comanda 51): bonul se anulează, nu se încasează.
- **Bon deja deschis pe aparat:** se oferă „Anulează bonul deschis”.
- **Legătura se rupe la închiderea bonului:** starea este „nelămurită”. Nu se poate emite alt bon până când
  aplicația nu întreabă aparatul (comanda 76): dacă bonul nostru apare închis, vânzarea se înregistrează; dacă e
  încă deschis și achitat, se închide o singură dată; altfel vânzătorul se uită la rola de hârtie și răspunde
  „a ieșit” (cu numărul de pe hârtie) sau „nu a ieșit”.
- **Fără internet:** vânzarea merge; bonurile se adună în coadă și pleacă singure, cu pauze de la 15 s la 15 min.
  Un mesaj refuzat de server (422 sau 409) **nu se șterge**: rămâne marcat „necesită verificare”, vizibil în
  *Setări → Vânzări netrimise*.
- **Token nerecunoscut (401 fără revocare):** banda de sus anunță că e nevoie de reactivare; vânzarea continuă,
  coada se trimite după reactivare.

## Ce NU a fost verificat

Spus direct, ca să nu existe surprize:

- **Nimic nu a fost rulat pe o tabletă reală și nici pe un emulator.** Au fost rulate doar testele JVM și
  construirea APK-ului. Interfața nu a fost văzută pe un ecran: așezarea, mărimile și tastatura pot cere retușuri
  pe Xiaomi Pad.
- **Nimic nu a fost rulat pe o casă de marcat DP-25 reală.** Driverul este testat numai cu simulatorul nostru,
  scris după același manual ca driverul — testele dovedesc coerența internă, nu compatibilitatea cu aparatul.
- **Dialectul firmware-ului românesc este neconfirmat.** `DialectX` urmează manualul seriei „X” (firmware
  bulgăresc). DP-25 românesc (probabil generația „MX”, cu jurnal electronic) poate avea alți parametri la
  deschiderea bonului (operator/parolă/casă), alte coduri de TVA și de plată, câmpuri în plus (CIF client), alte
  răspunsuri sau alți octeți de stare. Dacă diferă, se scrie o a doua implementare a `DialectDatecs`; încadrarea
  cadrelor rămâne aceeași (dacă și ea diferă, lucrul se vede imediat la „Test conexiune”, în jurnalul hex).
- **Presupuneri din manual care trebuie confirmate pe aparat:** aparatul nu execută a doua oară o comandă
  retransmisă cu același SEQ; comanda 76 întoarce același număr de bon și cât e deschis, și după închidere;
  anularea (60) mai este acceptată după începerea plății; comenzile 64 și 110 există și întorc încasările pe
  moduri de plată în ordinea codurilor de la comanda 53.
- **Risc rămas la recuperare:** dacă legătura se rupe exact la închidere și cineva anulează între timp bonul de la
  tastatura aparatului, comanda 76 poate arăta același număr și aceeași sumă ca un bon închis. De aceea, după o
  stare „nelămurită”, comparați rola cu ce a înregistrat aplicația.
- **Pagina de cod a imprimantei** este necunoscută: denumirile pleacă fără diacritice, cel mult 36 de caractere.
- **Timpul de așteptare** înaintea retransmiterii este 1000 ms implicit (manualul spune 500 ms pe cablu serial);
  valoarea potrivită pe Bluetooth se stabilește la probe (*Setări*).
- **Provizionarea prin QR pe Xiaomi** (MIUI/HyperOS), descărcarea APK-ului de pe găzduirea reală, comportamentul
  la repornire și deschiderea setărilor Bluetooth din modul chioșc nu au fost încercate.
- **Emiterea fiscală se poate valida doar la fața locului**, ideal împreună cu tehnicianul de service autorizat,
  care cunoaște programarea aparatului (operatori, parole, cote de TVA, moduri de plată).
- **Actualizarea automată nu a fost încercată pe o tabletă.** Logica de decizie este testată (JVM), dar
  descărcarea, instalarea fără întrebări ca proprietar al dispozitivului și revenirea în modul chioșc după
  actualizare se verifică la locație (pasul din protocol). Permisiunea `REQUEST_INSTALL_PACKAGES` este declarată
  din prudență; nu știm dacă pe HyperOS mai este nevoie de altceva.
- **Plata mixtă și intrarea/ieșirea de numerar** sunt testate doar cu simulatorul. Pe aparatul real trebuie
  confirmate: ordinea și codurile modurilor de plată la comanda 53, forma răspunsului comenzii 70 și faptul că
  suma 0 la comanda 70 doar citește totalurile, fără să tipărească.
- **Analiza statică (`./gradlew lintDebug`)** a rulat până la capăt: 0 erori; avertismentele rămase sunt despre
  texte scrise în cod în loc de resurse, orientarea fixă a ecranului (ignorată de Android 16 pe ecrane mari —
  de urmărit la o viitoare actualizare a tabletelor) și versiuni mai noi ale uneltelor de construire.
- Stornările/retururile nu sunt implementate (nici serverul nu le acceptă).
