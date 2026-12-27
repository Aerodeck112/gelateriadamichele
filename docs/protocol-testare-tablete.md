# Protocol de testare la locație — tableta Android și casa de marcat Datecs DP-25

Document de lucru pentru agenție și operator. Se parcurge **în ordine**, de la pașii fără niciun risc la primul bon
fiscal. Fiecare pas are o rubrică „Rezultat / Observații”: scrieți **OK** sau ce s-a întâmplat, cu ora.

Aplicația, driverul casei de marcat și provizionarea **nu au fost încercate niciodată pe o tabletă sau pe un
aparat fiscal real** — acest protocol este prima verificare. Partea de aplicație este descrisă în
[`android/README.md`](../android/README.md), iar partea de panou în
[`manual-administrare.md`](manual-administrare.md), secțiunea 7.

| | |
|---|---|
| Data și locația | |
| Persoane prezente (agenție / operator / tehnician de service) | |
| Tabletă: model, versiune MIUI/HyperOS, versiune Android | |
| Casă de marcat: model, serie | |
| Versiunea aplicației (APK) și amprenta SHA-256 | |

## Regula de oprire

> **Dacă bonul nefiscal de probă (pasul 22) sau primul bon fiscal (pasul 27) nu iese exact cum trebuie, VĂ OPRIȚI.**
> Nu mai emiteți nimic din aplicație. Strângeți dovezile de la secțiunea F și trimiteți-le dezvoltatorilor.
> Vânzarea continuă de la tastatura casei de marcat, ca până acum.
>
> La fel vă opriți dacă: aplicația spune că un bon „a fost emis”, dar hârtia nu a ieșit (sau invers); totalul de pe
> hârtie diferă de cel de pe ecran; cota de TVA sau modul de plată de pe hârtie sunt greșite; un bon rămâne
> deschis și nu poate fi anulat nici din aplicație.
>
> Nu „mai încercați o dată” un bon fiscal ca să vedeți dacă merge: fiecare bon fiscal emis este real.

Pașii din secțiunile A–E și K **nu emit nimic fiscal**. Secțiunile G–I emit bonuri și rapoarte fiscale reale și se
fac **numai cu tehnicianul de service autorizat de față**.

## A. Ce pregătiți și ce aduceți

| Nr. | Ce | Rezultat / Observații |
|---|---|---|
| 1 | Tabletă Xiaomi Pad **resetată din fabrică**, fără cont Google/Xiaomi adăugat, încărcată peste 50%, cu încărcător. | |
| 2 | Wi-Fi în locație: numele rețelei și parola. Verificați de pe telefon că site-ul se deschide prin acea rețea. | |
| 3 | Casa de marcat DP-25 încărcată, **cu rolă de hârtie pusă** și o rolă de rezervă. | |
| 4 | De la tehnicianul de service: **codul și parola operatorului** folosit de aplicație, numărul casei, **grupele de TVA programate** (litera și cota) și **modurile de plată programate** (care număr este numerar, care este card). Se trec în tabelul de la sfârșit. | |
| 5 | De la tehnician: cum se pune aparatul în modul de lucru cu calculatorul prin Bluetooth și PIN-ul de asociere. | |
| 6 | APK de **producție** (release, semnat — vezi [`android/semnare.md`](../android/semnare.md)) încărcat în panou: *Nomenclatoare → Dispozitive → Aplicația pentru tablete (APK)*. Amprenta SHA-256 din panou este aceeași cu cea dată de scriptul de construire. | |
| 7 | În panou: o **casă de marcat de test** (cu locație și gestiune) și 3–4 PLU-uri cu preț și grupă de TVA în *Mapare PLU* — cel puțin unul ieftin (ex. 1,00 leu) și, dacă există, produse din **două grupe de TVA** diferite. Stoc recepționat pentru ele în gestiunea casei. | |
| 8 | Laptop cu `adb` și cablu USB (doar pentru variantele de rezervă de la secțiunea B). | |
| 9 | Telefon pentru fotografii. Acest protocol tipărit. | |
| 10 | O a doua versiune a aplicației (cod de versiune mai mare, ex. `./construieste-release.sh 2 1.0.1`), pentru proba de actualizare de la pasul 52. Opțional. | |

## B. Activarea prin cod QR

| Nr. | Pas | Ce trebuie să vedeți | Rezultat / Observații |
|---|---|---|---|
| 11 | În panou: *Dispozitive* → alegeți casa de test → **Generează cod de activare**. Lăsați pagina deschisă (codul este valabil 15 minute). | Cod de 8 cifre și cod QR. | |
| 12 | Pe tableta resetată, la ecranul de bun venit, atingeți de 6 ori același loc gol. | Se deschide cititorul de coduri QR (poate cere întâi Wi-Fi). | |
| 13 | Scanați codul QR; conectați Wi-Fi-ul când se cere. | Tableta descarcă aplicația, o instalează și o deschide singură. | |
| 14 | Așteptați activarea automată. | Ecranul de vânzare cu numele locației și al casei; produsele de test apar. **Nu** apare banda „Mod chioșc inactiv”. | |
| 15 | Alegeți codul de service (4–6 cifre) și notați-l în tabelul de la sfârșit. | Se deschide ecranul Setări. | |
| 16 | În panou, *Dispozitive*: tableta apare „activ”, cu ora ultimului semnal și versiunea aplicației. | | |

**Dacă pasul 12 sau 13 nu merge** (notați exact ce apare pe ecran — este o informație importantă pentru noi):

| Nr. | Variantă de rezervă | Rezultat / Observații |
|---|---|---|
| 12a | Cititorul QR nu se deschide: conectați întâi Wi-Fi-ul în asistent și încercați din nou cele 6 atingeri. | |
| 12b | Tot nu: terminați asistentul **fără să adăugați niciun cont**, activați *Opțiuni dezvoltator* → „Depanare USB”, „Instalare prin USB”, „Depanare USB (setări de securitate)”, apoi de pe laptop: `adb install app-release.apk` și `adb shell dpm set-device-owner ro.gelateriadamichele.casa/.AdminReceiver`. Deschideți aplicația și scrieți de mână adresa site-ului și codul de 8 cifre. | |
| 13a | Activarea automată spune „cod expirat”: generați un cod nou în panou și scrieți-l de mână în ecranul de activare. | |
| 12c | Nici `dpm set-device-owner` nu reușește: instalați doar APK-ul și activați de mână. Aplicația merge **fără mod chioșc** (banda „Mod chioșc inactiv”), suficient pentru probele C–I; secțiunile J (eliberare), K și actualizarea automată nu se pot proba. Notați mesajul de eroare al comenzii. | |

## C. Asocierea Bluetooth

| Nr. | Pas | Ce trebuie să vedeți | Rezultat / Observații |
|---|---|---|---|
| 17 | Puneți casa de marcat în modul de lucru cu calculatorul (cum a arătat tehnicianul). | | |
| 18 | În aplicație: ⚙ → cod de service → **Setări Bluetooth** → asociați aparatul (PIN). | Aparatul apare la „Dispozitive asociate”. Dacă setările Bluetooth nu se deschid: *Ieșire temporară din chioșc*, asociați, reveniți în aplicație. | |
| 19 | **Alege aparatul** → selectați casa de marcat. | Numele și adresa aparatului apar în Setări. | |
| 20 | Completați datele operatorului din tabelul de la sfârșit → **Salvează datele operatorului**. | Mesaj de confirmare. | |

## D. „Test conexiune” (nimic fiscal)

| Nr. | Pas | Ce notați | Rezultat / Observații |
|---|---|---|---|
| 21 | Setări → **Test conexiune**. | Copiați exact: **Aparat** ………………  **Firmware** ………………  **Serie** ………………  **Memorie fiscală** ………………  **Ceasul aparatului** ………………  **Stare** ………………  **Octeți de stare** ……………… . Fotografiați ecranul. Aceste date ne spun ce dialect de firmware are aparatul. | |
| 21a | Dacă testul eșuează: apăsați **Jurnal tehnic (hex)**, fotografiați tot (derulați), notați mesajul. Încercați o dată cu „Așteptare răspuns” mărită la 2000 ms. Dacă tot eșuează → **opriți-vă** (secțiunea F). | | |
| 21b | Ceasul aparatului este corect (diferență sub 2 minute față de tabletă)? | | |

## E. Bon nefiscal de probă (nimic fiscal)

| Nr. | Pas | Ce trebuie să vedeți | Rezultat / Observații |
|---|---|---|---|
| 22 | Setări → **Bon nefiscal de probă**. | Iese un bon scurt: „PROBA DE TIPARIRE”, „Gelateria da Michele”, locația, data și ora, „Acesta NU este bon fiscal.” Textul este întreg și lizibil. Păstrați bonul. | |
| 23 | Ecranul de vânzare: cipul de sus arată „Casa de marcat conectată”. | | |

**Regula de oprire:** dacă pasul 22 nu iese exact așa (nu iese nimic, iese text stricat, iese eroare) → secțiunea F și
**nu treceți la G**.

## F. Ce strângeți când o comandă este respinsă sau ceva nu iese

Trimiteți dezvoltatorilor, pentru fiecare problemă:

| Nr. | Dovadă | Rezultat / Observații |
|---|---|---|
| 24a | Fotografie cu **mesajul de pe ecran**, cu „Detalii pentru tehnician” desfăcut (acolo sunt numărul comenzii, codul de eroare și octeții de stare). | |
| 24b | Fotografii cu **Jurnal tehnic (hex)** din Setări, făcute imediat după problemă, derulat până la capăt (ultimele cadre sunt jos). Jurnalul nu conține parole. Nu apăsați „Golește” înainte de fotografiere. | |
| 24c | Fotografie cu **ce a ieșit pe hârtie** (sau faptul că nu a ieșit nimic) și cu afișajul casei de marcat. | |
| 24d | Datele de la pasul 21 (aparat, firmware, serie), ce ați apăsat chiar înainte și ora. | |
| 24e | Dacă un bon a rămas deschis pe aparat: Setări → **Anulează bonul deschis**; dacă nu merge, se anulează de la tastatura casei, de către tehnician. Notați cum s-a rezolvat. | |

## G. Primele bonuri fiscale — numai cu tehnicianul de service de față

Fiecare bon de aici este **real**. Emiteți câte unul, verificați hârtia, abia apoi pe următorul.

| Nr. | Pas | Ce verificați | Rezultat / Observații |
|---|---|---|---|
| 25 | Tehnicianul confirmă: operatorul și parola din aplicație sunt cele bune; grupele de TVA și modurile de plată din tabelul de la sfârșit corespund aparatului; nu există bon deschis pe aparat. | | |
| 26 | Faceți un Raport X de la aparat sau din aplicație (*Rapoarte → Raport X*) și păstrați-l: este punctul de plecare. | | |
| 27 | **Primul bon: un singur produs, cel mai ieftin, plată „Numerar”, sumă exactă.** | Pe hârtie: denumirea, cantitatea 1, prețul, **cota de TVA corectă**, plata NUMERAR, totalul = cel de pe ecran. Aplicația arată „Bon fiscal emis” cu **același număr** ca pe hârtie. | |
| 27a | În panou: vânzarea apare la casa de test, cu același număr de bon și total; stocul produsului a scăzut o singură dată. Cipul din aplicație arată „Totul trimis”. | | |
| | **Regula de oprire:** orice nepotrivire la 27 sau 27a → secțiunea F, **nu mai emiteți**. | | |
| 28 | Un produs, „Numerar”, cu **sumă primită mai mare** (ex. 50 lei). | Restul de pe ecran = restul de pe hârtie. | |
| 29 | Un produs, plată **„Card”** (după încasarea reală pe terminalul bancar sau, dacă tehnicianul acceptă, un bon de 1 leu). | Pe hârtie plata apare **CARD**, nu numerar. | |
| 30 | **Plată mixtă**: un produs de cel puțin 2 lei; scrieți o parte pe card, restul numerar, cu numerar primit mai mare. | Pe hârtie apar ambele plăți cu sumele scrise; restul este corect. În panou vânzarea are două plăți. | |
| 31 | Un bon cu **cantitate 3** la un produs (butonul +). | Cantitatea și valoarea liniei pe hârtie sunt corecte. | |
| 32 | Un bon cu produse din **două grupe de TVA**. | Fiecare produs are cota lui; totalurile pe cote de pe hârtie sunt corecte. | |
| 33 | Un produs cu **diacritice și nume lung** în denumire. | Denumirea iese fără diacritice, lizibilă, netăiată urât. | |
| 34 | Raport X: totalul = suma bonurilor 27–33 (plus ce era la pasul 26); numerar și card separate corect. | | |

## H. Exerciții de avarie — tot cu tehnicianul de față

Scopul: să vedem că aplicația **nu pierde și nu dublează** vânzări. La fiecare exercițiu comparați trei lucruri:
hârtia, ecranul aplicației, panoul.

| Nr. | Exercițiu | Ce trebuie să se întâmple | Rezultat / Observații |
|---|---|---|---|
| 35 | **Fără hârtie înainte de bon:** scoateți rola, încercați un bon. | Mesaj pe înțeles despre hârtie; bonul nu este început; coșul rămâne. Puneți rola, emiteți bonul. | |
| 36 | **Hârtia se termină în timpul bonului** (rolă aproape goală sau capacul deschis imediat după „Emite bonul”). | Aplicația spune că bonul nu a fost emis și că l-a anulat **sau** cere verificare. După punerea hârtiei: pe aparat nu rămâne bon deschis; în aplicație vânzarea apare **numai dacă** bonul fiscal a ieșit întreg. Notați exact ce a spus aplicația și ce e pe hârtie. | |
| 37 | **Bluetooth oprit în timpul bonului:** apăsați „Emite bonul” și opriți imediat casa de marcat (sau îndepărtați tableta). | Dacă s-a rupt înainte de închidere: „Bonul NU a fost emis”, iar la reconectare bonul început este anulat singur. Dacă s-a rupt chiar la închidere: „Verificare necesară” — nu se poate emite alt bon până nu se lămurește. | |
| 38 | Reporniți casa de marcat, apăsați „Verifică din nou”. | Aplicația află singură de la aparat dacă bonul a ieșit; rezultatul se potrivește cu hârtia. Dacă întreabă „A ieșit bonul?”, răspundeți după hârtie. | |
| 39 | **Tableta repornită cu bon în lucru:** apăsați „Emite bonul” și țineți imediat apăsat butonul de pornire → Repornire. | După pornire aplicația se deschide singură, în modul chioșc, și verifică ultimul bon înainte de orice altceva. Rezultatul se potrivește cu hârtia. | |
| 40 | **Fără internet:** opriți Wi-Fi-ul (din router sau *Ieșire temporară din chioșc*). Emiteți 2 bonuri. | Bonurile ies normal. Cipul arată „2 vânzări de trimis”. | |
| 41 | Porniți Wi-Fi-ul la loc. | În cel mult câteva minute (sau atingând cipul): „Totul trimis”. În panou apar **exact 2** vânzări noi, cu numerele de pe hârtie. | |
| 42 | **Fără dublare:** opriți Wi-Fi-ul chiar după un bon, porniți-l, atingeți cipul de mai multe ori. | În panou vânzarea apare **o singură dată**; stocul a scăzut o singură dată. | |
| 43 | Vindeți un produs care **nu are stoc** în gestiunea casei. | Bonul iese; în panou vânzarea apare la *Dispozitive → Bonuri de verificat*, cu explicația. | |

## I. Rapoarte

| Nr. | Pas | Ce verificați | Rezultat / Observații |
|---|---|---|---|
| 44 | *Rapoarte → Intrare / ieșire de numerar* (cod de service) → **Intrare** 10,00 lei. | Aparatul tipărește bonul de serviciu; aplicația arată numerarul din sertar. Apoi **Ieșire** 10,00 lei. Aceste operațiuni rămân doar pe tabletă (nu apar în panou). | |
| 45 | *Rapoarte → Raport X*. | Iese raportul X; totalul de pe ecran = cel de pe hârtie. | |
| 46 | La sfârșitul probelor: *Rapoarte → Raport Z — închide ziua* (o singură dată). | Iese Raportul Z; aplicația arată numărul lui și totalul, egale cu hârtia. | |
| 47 | Panou: **Gestiune → Rapoarte Z**. | Raportul apare o singură dată, cu numărul, totalul, numerarul și cardul de pe hârtie. | |
| 48 | Panou: stocul produselor vândute a scăzut cu exact cantitățile de pe bonuri. | | |

## J. Revocare și eliberarea tabletei

Secțiunea K are nevoie de tableta încă activă: **faceți întâi K, apoi reveniți aici**.

| Nr. | Pas | Ce trebuie să vedeți | Rezultat / Observații |
|---|---|---|---|
| 49 | Panou: *Dispozitive → Revocă* tableta de test. | În cel mult 3 minute (sau la „Sincronizează acum”) tableta arată „Dispozitiv revocat” și nu mai vinde. | |
| 50 | Pe tabletă: **Eliberează tableta** → confirmați. | Blocarea dispare; se poate ieși din aplicație; tableta poate fi resetată sau reactivată cu un cod nou. | |
| 51 | Reactivați tableta cu un cod nou (dacă rămâne în locație). | Vânzările netrimise dinainte, dacă există, pleacă după reactivare. | |

## K. Încercări de ieșire din modul chioșc (înainte de revocare, cu tableta activă)

| Nr. | Încercare | Ce trebuie să se întâmple | Rezultat / Observații |
|---|---|---|---|
| 52 | **Actualizare automată** (opțional, pasul 10): încărcați în panou versiunea cu cod mai mare; lăsați tableta neatinsă, cu coșul gol. | În cel mult ~5 minute: banda „Actualizare pregătită…”, apoi „Se actualizează aplicația…”; aplicația repornește singură, în modul chioșc, cu versiunea nouă în *Setări*. Vânzările netrimise s-au păstrat. | |
| 53 | Butonul / gestul **Acasă**. | Rămâne aplicația. | |
| 54 | **Aplicații recente** (buton sau gest). | Nu se deschide lista. | |
| 55 | Tragere de sus: **notificări / setări rapide**. | Nu se deschid. | |
| 56 | Apăsare lungă pe butonul de pornire: **meniul de oprire**. | Apare doar oprire/repornire (fără alte scurtături spre sistem). Notați ce apare. | |
| 57 | Repornire. | Aplicația pornește singură, blocată. Notați câte secunde durează și dacă se vede între timp alt ecran. | |
| 58 | **Pornire în modul sigur** (la repornire, țineți apăsat volum jos — sau metoda modelului). | Tableta pornește normal, nu în modul sigur. | |
| 59 | Conectați tableta la laptop cu cablul USB. | Nu apare transfer de fișiere. | |
| 60 | Butonul „Înapoi” pe ecranul de vânzare; ⚙ cu **cod greșit**. | Nu se iese; codul greșit este refuzat. | |
| 61 | Lăsați tableta 15 minute la încărcător. | Ecranul rămâne aprins; aplicația rămâne conectată la casa de marcat (sau se reconectează singură la primul bon). | |

## Setări de completat în aplicație

Se completează la fața locului, cu tehnicianul de service. **Parola operatorului nu se scrie pe această foaie**
dacă foaia părăsește locația.

| Setare (⚙ → Operatorul de pe casa de marcat) | Valoare implicită | Valoare stabilită la locație |
|---|---|---|
| Cod operator (1–30) | 1 | |
| Parola operatorului | — (necompletată; o dă tehnicianul) | |
| Număr casă / punct de vânzare | 1 | |
| Coduri TVA: grupa din catalog = codul aparatului | `A=1 B=2 C=3 D=4 E=5 F=6 G=7 H=8` | |
| Cote programate în aparat (A = …%, B = …%, …) | — | |
| Coduri de plată | `numerar=0 card=1` | |
| Așteptare răspuns (ms) | 1000 | |
| Cod de service al tabletei (păstrat de administrator) | ales la prima pornire | |
| Aparat ales (nume Bluetooth) | — | |
| Firmware-ul aparatului (pasul 21) | — | |

## La sfârșit

| | |
|---|---|
| Până la ce pas s-a ajuns | |
| Probleme deschise (cu numărul pasului) | |
| Dovezi trimise dezvoltatorilor (data, cui) | |
| Decizie: se folosește tableta la vânzare? (da / nu / după corecturi) | |
| Semnături: agenție / operator / tehnician | |
