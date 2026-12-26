# Gelateria da Michele 2027 | Instrucțiuni de implementare pentru Claude Code

Lucrează direct în proiect ca arhitect software, dezvoltator full-stack, designer de interacțiune 3D și responsabil de migrare, SEO local și QA. Construiește și testează aplicația, inclusiv pachetul instalabil. Un plan, o machetă sau un dashboard cu date fictive nu reprezintă livrarea. Comunică în română. Operatorul este Gelateria da Michele SRL, Târgu Mureș. Domeniul existent este https://www.gelateriadamichele.ro/ și redirecționează la verificarea inițială către https://gelateriadamichele.ro/. Confirmă din nou în teren.

Rezultatul urmărit este o gelaterie digitală cu personalitate italiană, fotografii autentice, interacțiuni tridimensionale memorabile, locații ușor de găsit și un singur panou privat pentru CMS, CRM și ERP. Site-ul public trebuie să fie gata de lansare. Pentru gestiune construiește o primă versiune operațională, extensibilă.

## 1. Prima acțiune este conservarea sursei

Inspectează repository-ul, instrucțiunile locale, modificările existente, accesul disponibil și mediul țintă. Păstrează munca existentă. Creează PLAN.md și STATUS.md cu progres, comenzi, rezultate și blocaje. Începe imediat inventarul. Continuă implementarea în etape fără să aștepți confirmări de rutină. La reluare citește STATUS.md. Separă dezvoltarea, staging-ul și producția. Nu șterge, nu reseta și nu suprascrie site-ul live. Trecerea în producție necesită decizie explicită după verificări.

### A. Arhivă publică reproductibilă

- Scrie și rulează local un instrument de captură cu mod de reluare, limită de frecvență, retry și jurnal. Pornește de la ambele variante de domeniu, robots.txt, sitemap-uri, navigație, footer și linkuri interne. Identifică platforma. Dacă este WordPress, folosește și API-ul public disponibil cu paginare pentru pagini, articole, taxonomii, tipuri publice și media. Respectă limitele de acces. Nu trimite formulare.
- Verifică paginile randate cu Playwright pe mobil și desktop. Derulează, deschide galeriile, slide-urile, lightbox-urile și taburile. Capturează HTML inițial și randat, capturi de ecran, texte integrale în ordinea secțiunilor, liste, legături, butoane, formulare, metadate, canonical, Open Graph, date structurate și coduri HTTP.
- Extrage fișierele originale la rezoluția maximă disponibilă, inclusiv din srcset, picture, data-src, atribute lazy, fundaluri CSS, postere, logo, favicon, SVG, PDF, video și miniaturi. Păstrează legăturile cu pagina, ordinea, legendele, alt și creditele. Inventariază separat conținutul terț, inclusiv embed-uri și drepturi de reutilizare. Nu copia scripturi vechi în aplicația nouă.
- Salvează originalele imuabile în afara zonei publice și a Git. Generează manifest cu URL sursă, cale locală, tip real, dimensiuni, octeți, SHA-256, referințe și rezultat. Verifică decodarea imaginilor. Deduplică fizic fără pierderea asocierilor. Raportează explicit fișiere refuzate, lipsă sau corupte.
- Livrează pages.json, media.json, redirects.csv, missing.csv și un raport HTML comparativ pe pagină. Pentru fiecare bloc și fotografie indică destinația nouă și starea. Păstrează în arhivă chiar și erorile de șablon, precum info@website.com și textele demonstrative în engleză. Marchează-le pentru revizie, fără publicare automată. Conținutul editorial autentic trebuie să reapară integral. Păstrează originalul și istoricul oricărei corecturi.

### B. Backup complet și probă de restaurare

Cu acces autorizat la hosting sau din exportul furnizat, salvează separat fișierele site-ului, inclusiv fișierele ascunse, configurația, media nepublicată, baza de date completă, reguli de redirect, versiuni, cron și setări necesare restaurării. Protejează secretele și datele personale. Păstrează o copie criptată în afara serverului care va fi resetat. Verifică integritatea, restaurează într-un mediu izolat cu e-mailurile și integrările dezactivate, testează navigarea, media și accesul administrativ. Documentează rezultatele și pașii de revenire. Înainte de comutare repetă sincronizarea diferențelor.

Dacă ai doar acces public, marchează clar „Backup complet neverificat — resetare blocată”. Cere punctual exportul fișierelor și SQL prin canal securizat. Dacă domeniul este inaccesibil, livrează instrumentul executabil local și suport pentru import offline. Continuă dezvoltarea independentă. Nu declara capturi, copii sau teste pe care nu le-ai executat. Nu include backupul privat în ZIP-ul de instalare.

## 2. Inventarul editorial de pornire

Reverifică live toate rutele. Lista următoare este punctul de pornire, nu limita migrării.

| Rută | Conținut de păstrat și dezvoltat |
| --- | --- |
| / | Poveste, locații, rețete proprii, ingrediente, evenimente, fotografii, contact, recenzii și social |
| /locatii/ | Toate punctele existente, plus pagină individuală pentru fiecare punct validat |
| /galerie/ | Toate imaginile, ordinea, gruparea și vizualizarea mărită |
| /despre-noi/ | Povestea integrală, originea italiană a inspirației, fotografiile și contactul |
| /cum-producem/ | Toate materialele de producție, inclusiv video și postere dacă există |
| /contact/ | Adrese, office@gelateriadamichele.ro, legături de contact și formular |
| Footer și alte URL-uri descoperite | Politicile de confidențialitate și cookie, Facebook, Instagram, TikTok, review, credit VITIM și orice pagină suplimentară |

Pe site apar cinci repere în Târgu Mureș. Importă Piața Teatrului nr. 10, Zoo, Complexul Weekend, Cetatea Medievală și Platoul Cornești. Verifică dacă sunt distincte și active. Păstrează separat statutul public, activitatea comercială și sezonalitatea. Programul general observat 09:00–22:00 se arhivează ca informație istorică până la verificarea fiecărui punct. Nu deduce că toate sunt deschise azi.

În „Cum producem?” apar căpșuni, alune, caramel sărat, fistic, nucă, ciocolată cu alune, Midnight Cookie Gelato, Cookie Gelato, cătină și afine. Asociază fiecare cu materialele sale reale. Nu deduce din titlu compoziția, absența alergenilor sau disponibilitatea. Creează /arome/ și /evenimente/ ca extensii ale conținutului existent. Păstrează și secțiunile de pe homepage.

## 3. Direcția vizuală și coregrafia 3D

Conceptul este „De la laborator la cornet”. Vizitatorul trebuie să recunoască brandul în primul ecran, să poată schimba aroma și să ajungă imediat la traseul către gelaterie. Extrage culorile și sigla din activele originale. Construiește un sistem vizual cu fond crem, text cacao închis și accente inspirate din fistic, căpșuni și caramel, ajustate la identitatea reală. Folosește titluri editoriale expresive și un sans-serif lizibil cu diacritice românești, fonturi locale licențiate. Evită aspectul de temă generică, grilele repetitive de carduri, gradientele arbitrare și fotografiile stock.

### Scenariul paginii principale

1. Primul cadru apare imediat în HTML. Header compact cu logo original, navigație și „Găsește o gelaterie”. Titlu propus „Înghețată artizanală în Târgu Mureș”, text scurt din poveste, acțiuni „Descoperă aromele” și „Vezi locațiile”. În dreapta un cornet tridimensional mare, într-o compoziție asimetrică. Pe telefon păstrează titlul și acțiunea principală vizibile fără a acoperi produsul.
2. Construiește cu Three.js sau echivalent o scenă reală cu geometrie, volum, lumină laterală de studio și umbre de contact. Cornet cu relief de napolitană, margine imperfectă, cupă cu striații de spatulă și microtextură, topping discret doar unde este relevant. Dacă lipsesc modele licențiate, generează geometria și materialele local. Livrează sursele. Evită sferele lucioase perfecte și simularea 3D prin rotirea unei fotografii plane.
3. La intrare, cupa se așază scurt în cornet. La schimbarea aromei se schimbă materialul, textura, culoarea de accent și denumirea, sincronizat cu fotografia autentică asociată. Selector accesibil prin tastatură, atingere și swipe orizontal. Mișcare fină la pointer, fără permisiuni de senzori. Fără autoplay agresiv. Efectele nu trebuie să împiedice scroll-ul.
4. La derulare, cornetul se rotește puțin și conduce vizual spre fotografia reală din laborator. O linie curbată inspirată din urma spatulei dezvăluie etapele reale de producție. Folosește tranziții scurte între fotografii, detalii de ingrediente și clipuri pornite la cerere. Nu inventa etape sau metode.
5. „Ce găsești azi?” arată disponibilitatea publicată manual pentru punctul selectat, cu momentul actualizării. Dacă datele au expirat, afișează catalogul general fără promisiuni de stoc. Urmează locațiile, povestea, evenimentele, galeria și footer-ul. Păstrează accesul rapid la traseu pe mobil.
6. Oferă teme sezoniere activate din CMS, cu interval și revenire automată. Produsele de iarnă, promoțiile și imaginile apar numai după validare. Creează un mod de previzualizare.

Folosește un singur canvas principal, încărcat dinamic după afișarea imaginii prioritare. Oprește randarea când scena e stabilă, ascunsă sau în afara ecranului. Limitează rezoluția și complexitatea pe mobil. Gestionează pierderea contextului WebGL. Pentru conexiuni lente, preferința de mișcare redusă, lipsa WebGL sau eșecul modelului, păstrează o compoziție statică premium cu selector HTML funcțional. Nu condiționa accesul la conținut de animație. Verifică manual și prin capturi la 360, 390, 768, 1440 și 1920 px.

## 4. Panoul privat

Construiește /admin în română, responsive, cu autentificare, resetare parolă, 2FA pentru administratori, permisiuni pe resursă, acțiune și locație. Roluri inițiale configurabile pentru administrator, manager, laborator, gestionar, operator locație, marketing și contabil cu acces de citire. Verifică permisiunile pe server inclusiv la export și acces direct prin ID. Istoric de modificări, autor, dată și filtre. Dashboard cu date reale, perioadă, locație, alerte și stări goale utile.

### CMS și locații

- Editor pe secțiuni cu reordonare, versiuni, draft, previzualizare, publicare programată, media, focalizare la decupare, texte alternative, galerii, video, meniuri, SEO, redirecționări și setări pentru scena 3D. Import repetabil după identificator sursă, cu simulare și protecția editărilor locale.
- O singură evidență a locațiilor pentru site și ERP. Nume, adresă, coordonate validate, fotografii, telefon, e-mail, program săptămânal, excepții, sezon, link Maps, recenzii și gestiuni asociate. Calculează „Deschis acum” în Europe/Bucharest cu prioritate pentru excepții și închideri. Fără program confirmat afișează „Verifică programul”. Permite alegerea manuală și calculul distanței local în browser doar la cerere.
- Catalog de arome cu descrieri, imagini, etichete și alergeni verificați, legături către producție, disponibilitate pe zi și punct. Expune public numai câmpuri aprobate. Nu publica gramaje interne, costuri sau formule.

### CRM

Formularele Contact și Evenimente creează cereri persistente, cu validare, protecție spam, prevenirea trimiterilor duplicate și confirmare cu număr de referință. Pentru evenimente colectează tip, dată, localitate, număr estimativ de invitați, preferințe și contact. Salvează înaintea notificării SMTP. Gestionează reîncercările fără dubluri.

Permite căutare, asociere cu clientul, responsabil, notițe, activități, termene, istoric, ofertă PDF și export filtrat. Flux de la cerere nouă la contactat, ofertat, confirmat, finalizat sau pierdut. Consimțământul pentru marketing este separat și opțional. Nu trimite campanii automat. Definește retenție configurabilă și operațiuni autorizate de export și anonimizare.

### ERP operațional v1

- Definește laborator, depozite, gestiuni de vânzare, furnizori, materii prime, ambalaje, semifabricate și produse finite. Unități de bază, conversii explicite, loturi, expirări, praguri minime, fișă de magazie. Folosește DECIMAL și reguli documentate de rotunjire. Nu converti litri în kg fără coeficient validat.
- Implementează recepții, consum, producție, transfer cu expediere și recepție, inventar, diferențe, pierderi și retururi. Documente în ciornă, confirmare și stornare cu motiv. Stocul provine din registrul mișcărilor. Confirmarea este tranzacțională, sigură la concurență și repetare. Blochează stocul negativ implicit. Nu edita retroactiv mișcări validate.
- Rețetar versionat cu fișă tehnologică imprimabilă, ingrediente, unități, cantități, randament, pierderi, pași interni, alergeni, cost pe șarjă, kg și porție. Recalculează la cantitatea dorită. Suportă subrețete fără cicluri. Păstrează versiunea și costurile folosite la momentul producției.
- Fișa de producție înregistrează loturile consumate, operator, gestiune, cantitate planificată și reală, pierdere și lot rezultat. La validare scade ingredientele și încarcă produsul finit o singură dată. Asigură trasabilitate în ambele sensuri și avertizări de expirare. Propune consum în ordinea expirării.
- Case de marcat pe locație cu model, serie, identificator fiscal, stare, gestiune și operator. Implementează introducerea și importul CSV al rapoartelor Z, mapare coloane, previzualizare, validare, prevenirea dublurilor și reconciliere numerar/card/alte plăți. Salvează distinct data fiscală și numărul Z pe aparat. Un total zilnic nu justifică scăderea pe arome. Pentru vânzări detaliate implementează mapare PLU–produs, unități și descărcare unică la confirmare. Evită dublarea veniturilor între detalii și Z.
- Definește interfață pentru adaptoare hardware viitoare. Nu simula emiterea fiscală. Conectarea fizică va depinde de modelele, protocoalele, driverele și testele la locație. Arată clar în UI dacă se lucrează manual, prin import sau conectat.
- Rapoarte filtrabile și export CSV/PDF pentru stoc pe gestiune și lot, consum, producție, pierderi, transferuri, costuri, încasări și diferențe pe casă. Calculează marja doar cu date suficiente. Documentează metoda de cost și separă rezultatele estimate.

## 5. SEO, GEO și performanță

Ținta de optimizare este 100/100 în Lighthouse pentru Performance, SEO, Accessibility și Best Practices pe mobil și desktop. Măsoară pe build-ul real cu animațiile și instrumentele active conform preferințelor vizitatorului. Nu identifica auditorul pentru a servi o variantă simplificată. Nu promite poziții, indexare sau recomandări AI garantate.

- HTML randat pe server, navigație reală cu linkuri, limba ro, titluri și descrieri unice, H1 precis, ierarhie semantică, breadcrumbs, canonical absolut, imagini sociale, sitemap XML și sitemap de imagini, robots.txt, pagină 404 corectă. Păstrează domeniul canonic verificat și rutele existente. Redirecționează 301 direct la echivalent numai când URL-ul se schimbă. Testează toate URL-urile vechi inclusiv media. Nu trimite totul la homepage.
- Construiește pagini locale utile pentru căutări precum „gelaterie Târgu Mureș”, „înghețată artizanală Piața Teatrului” sau „gelato pentru evenimente Mureș”. Fiecare punct validat are fotografii reale, repere, program, acces, contact și traseu. Nu genera pagini artificiale pentru localități fără prezență. Include checklist pentru Google Business Profile, Search Console și Bing Webmaster Tools.
- Generează JSON-LD din aceleași date vizibile, cu Organization, WebSite, IceCreamShop pentru punctele validate, BreadcrumbList și VideoObject unde există date complete. Identificatori stabili, adresă, geo, orar și profiluri autentice. Validează sintaxa și concordanța. Nu inventa ratinguri, prețuri, telefoane, coordonate sau recenzii.
- Pentru motoare de răspuns și căutare AI, scrie răspunsuri scurte și verificabile despre cine produce, unde se găsește gelateria, program și evenimente. Păstrează informațiile importante în HTML și actualizează simultan paginile, metadatele și datele structurate. Nu publica rețete confidențiale.
- Imagini AVIF/WebP cu fallback, dimensiuni rezervate, srcset și sizes. Imaginea LCP se încarcă prioritar, fără lazy-load. Restul imaginilor și clipurilor la nevoie. Cache pagini publice cu invalidare la editare și expirare la schimbarea programului. Fără cache comun pentru admin sau date private. Fonturi WOFF2 locale, CSS critic, JS modular, compresie și fișiere cu hash.
- Buget inițial propus pentru mobil, maximum 100 KB JS comprimat înainte de scena 3D, 250 KB imagine principală și 1,5 MB suplimentar pentru scena optimizată. Verifică rețeaua și ajustează calitatea în funcție de dispozitiv. Urmărește LCP ≤ 2,5 s, INP ≤ 200 ms și CLS ≤ 0,1 la percentila 75 când există date reale. Separă testele de laborator de datele din teren.
- Integrare configurabilă GA4 și Search Console. Evenimente pentru traseu, apel, alegere locație, schimbare aromă și trimitere confirmată. Fără date personale în analytics. Încarcă resursele neesențiale conform consimțământului. Asigură navigare din tastatură, focus vizibil, contrast și texte alternative.

## 6. Arhitectură și instalare pe cPanel

Prefer Laravel într-o versiune stabilă și întreținută compatibilă cu hostingul, PHP 8.3+ dacă este disponibil, Blade, MySQL/MariaDB InnoDB utf8mb4, Vite la build și module JS izolate. Verifică versiunile înainte de alegere. Monolit modular cu domenii distincte pentru conținut, CRM, stocuri, producție și vânzări. Livrează schema relațională, migrații, indexuri și teste. Nu impune Docker, acces root, SSH, Composer, Node, Redis sau procese permanente pe hosting. Include vendor de producție și build-ul compilat. Procesează sarcinile periodice prin cron cPanel cu blocare pentru evitarea suprapunerii.

1. Furnizează ZIP gata de extras și structură explicită pentru aplicația privată în afara public_html și fișierele publice în document root. Permite configurarea căilor pentru domeniu adițional. Include .htaccess pentru Apache/LiteSpeed. Oprește instalarea dacă fișierele private ar fi expuse. Nu include parole, .env real, backupuri, date CRM sau fișiere de dezvoltare.
2. Livrează install.php funcțional în rădăcina publică, utilizabil din browser prin HTTPS. Protejează prima rulare cu un token unic generat local, comunicat separat, verificat din zona privată și introdus prin POST. Fără parolă implicită. Verifică PHP, extensii, directoare, permisiuni minime, rescriere URL, spațiu, limite de execuție și conexiune DB.
3. Wizard în română pentru URL, fus orar Europe/Bucharest, baza și utilizatorul create în cPanel, SMTP opțional, administrator inițial și import de conținut. Testează conexiunea, refuză suprascrierea tabelelor existente, generează cheia aplicației, scrie atomic configurația privată, rulează migrațiile și importul în loturi reluabile. Nu utiliza migrate:fresh sau resetări automate.
4. Separă pachetul de conținut public curățat de arhiva brută. Importă pe server fără dependență de vechiul domeniu, cu verificare de integritate, protecție la căi nesigure și raport de reconciliere. Suportă pachete mari încărcate prin File Manager într-un director privat.
5. După instalare creează un lock persistent privat, invalidează tokenul și blochează ruta inclusiv la reîncărcarea ZIP-ului. Recomandă eliminarea install.php. Testează al doilea acces. Livrează comanda cron cu calea reală dedusă la instalare și verificarea sarcinilor.
6. Protejează sesiuni, formulare, uploaduri, exporturi și accesul între locații. CSRF, validare pe server, interogări parametrizate, escaping, limitare încercări, cookie-uri sigure, debug dezactivat, loguri private fără secrete, fișiere neexecutabile și backup cu restaurare documentată. Pentru actualizări livrează pachete versionate, migrații incrementale și procedură de revenire care păstrează datele și media.

## 7. Demonstrație obligatorie și criterii de acceptare

Rulează testele în mediu izolat, cu date sintetice separate de producție.

- Dezactivează vechiul domeniu în testele de rețea și verifică fiecare pagină nouă. Raportează numerele exacte de pagini, blocuri, imagini, video, fișiere unice, redirecționări și excepții. Compară vizual galeriile și exportă lista elementelor fără destinație. Orice material autentic lipsă blochează acceptarea migrării.
- Pe telefon, intră pe pagina principală, schimbă aroma, găsește punctul din Piața Teatrului și deschide traseul. Repetă fără WebGL și cu mișcare redusă. Verifică o închidere specială și expirarea disponibilității zilnice.
- Trimite în staging o cerere de eveniment de două ori cu același identificator. Verifică o singură înregistrare CRM, recuperarea după eroare SMTP și generarea ofertei.
- Test ERP cu lot fictiv de 10 kg la 20 lei/kg. Consumă 4 kg pentru 3,8 kg produs finit și 0,2 kg pierdere. Verifică 6 kg rămase, cost total 80 lei înainte de alte costuri și aproximativ 21,05 lei/kg finit. Transferă 2 kg la o locație, recepționează și vinde 5 porții de 100 g prin import detaliat. Rezultatul trebuie să fie 1,8 kg în laborator și 1,5 kg în locație. Reimportă vânzările și raportul Z. Verifică absența dublurilor. Testează și stornarea, documentele concurente și accesul refuzat din altă locație.
- Instalează ZIP-ul într-un mediu curat similar cPanel. Testează instalarea întreruptă și reluată, baza ocupată, accesul repetat la instalator, autentificarea, cron, upload și restaurare. Marchează distinct ce rămâne de testat pe hosting real.
- Rulează cel puțin trei audituri Lighthouse pe fiecare șablon principal, pe mobil și desktop. Livrează mediana, toate rezultatele brute, versiunile instrumentelor, capturi și măsuri aplicate pentru scorurile sub țintă. Nu raporta rezultate estimate ca măsurători.

## 8. Livrarea finală

Furnizează codul sursă, ZIP-ul de instalare versionat, pachetul media public, instrumentele de arhivare și import, inventarul, harta redirecționărilor, rapoartele QA și Lighthouse, capturi desktop și mobil, manualul de instalare cPanel, manualul administratorului și procedurile de backup, restaurare, actualizare și revenire. Documentează separat locația securizată a backupului privat, fără credențiale.

În raportul final separă ce ai implementat, ce ai verificat, ce depinde de acces extern și ce împiedică lansarea. Nu declara proiectul gata pentru resetare fără restaurare demonstrată, conținut reconciliat și plan de revenire. Începe acum cu inventarul sursei și continuă până la pachetul testat.
