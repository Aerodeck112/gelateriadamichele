# Unealtă de arhivare — gelateriadamichele.ro

Arhivează site-ul public existent (pagini, texte, imagini, redirecționări) înainte de reconstrucție și produce
un raport comparativ plus un pachet de conținut curat pentru importul în noua aplicație Laravel.

> **Important**
> - Unealta se rulează **de către operator, pe calculatorul propriu**. Din centre de date / containere cloud găzduirea
>   răspunde cu o pagină de verificare anti-bot („One moment, please...”). Unealta **nu ocolește** această verificare:
>   o detectează, o marchează `blocked_challenge`, nu o salvează drept conținut și se oprește cu un mesaj clar.
> - **Directorul de ieșire (`--out`) și pachetul (`--package`) se țin în afara depozitului Git și în afara rădăcinii web
>   publice** (nu în `public/`, nu în `storage/app/public`). Conțin HTML brut, capturi de ecran și fișiere originale
>   nerevizuite, inclusiv resturi de șablon care nu trebuie publicate.

## Instalare

Cerințe: Node.js 22+.

```bash
cd tools/capture
npm install                      # instalează Playwright (singura dependență)
npx playwright install chromium  # descarcă browserul Chromium
```

## Rulare

```bash
node capture.mjs \
  --start https://gelateriadamichele.ro/ \
  --start https://www.gelateriadamichele.ro/ \
  --out ~/arhiva-gelateria-2027
```

| Opțiune | Implicit | Rol |
|---|---|---|
| `--start <url>` | — | URL de pornire; se repetă pentru ambele variante de domeniu |
| `--out <dir>` | — | directorul de ieșire (în afara Git / web root) |
| `--resume` | | continuă o captură întreruptă, din `state.json` |
| `--rate-ms <ms>` | 1500 | pauză minimă între cererile uneltei către aceeași gazdă |
| `--retries <n>` | 3 | reîncercări la erori de rețea / 429 / 5xx, cu backoff exponențial (respectă `Retry-After`) |
| `--backoff-ms <ms>` | 2000 | baza backoff-ului |
| `--max-pages <n>` | nelimitat | procesează cel mult *n* pagini în rularea curentă, apoi se oprește |
| `--allow-host <gazdă>` | | gazdă suplimentară permisă pentru pagini și media (ex. un CDN propriu); se poate repeta |
| `--finalize` | | descarcă media și generează rapoartele chiar dacă au rămas pagini în coadă |
| `--quiet` | | fără mesaje de progres (erorile se afișează oricum) |

Coduri de ieșire: `0` complet · `1` eroare · `2` blocat de verificarea anti-bot · `3` incomplet (continuați cu `--resume`).

### Reluare

Starea se scrie atomic în `<out>/state.json` după fiecare pagină și la fiecare 10 fișiere media. După o întrerupere
(Ctrl+C, pană de rețea, `--max-pages`, blocare):

```bash
node capture.mjs --out ~/arhiva-gelateria-2027 --resume
```

Paginile deja capturate nu se mai cer; cele cu `blocked_challenge`, `error` sau `render_error` se reîncearcă.
Fără `--resume`, unealta refuză să scrie peste o captură existentă.

### Dacă apare „blocat de verificarea anti-bot”

1. rulați din altă rețea (conexiune obișnuită de acasă/birou, nu VPN de centru de date);
2. cereți furnizorului de găzduire să treacă IP-ul calculatorului pe lista albă;
3. reluați cu `--resume`.

După 3 pagini blocate consecutiv unealta se oprește singură, ca să nu insiste.

### Verificare și export

```bash
node verify.mjs --out ~/arhiva-gelateria-2027            # recalculează SHA-256 și compară cu media.json
node export-content.mjs --out ~/arhiva-gelateria-2027 --package ~/pachet-continut-gelateria
```

`verify.mjs` raportează: fișiere lipsă, SHA-256 / dimensiune diferite, fișiere care nu mai sunt doar-citire, fișiere
străine în `originals/`. Iese cu cod `1` dacă există probleme (`--json` pentru ieșire structurată).

## Ce face

1. **Descoperire** — ambele variante de domeniu, `robots.txt`, sitemap-uri (`Sitemap:` din robots, `/sitemap.xml`,
   `/sitemap_index.xml`, `/wp-sitemap.xml`, inclusiv index de sitemap și `.gz`), linkuri interne (meniu, subsol,
   conținut, `canonical`), pe desktop și pe mobil.
2. **Platformă** — `meta generator`, căi `wp-content`/`wp-includes`, `/wp-json/`. Dacă este WordPress, paginează
   API-ul REST public (`pages`, `posts`, `categories`, `tags`, `types`, `media`) și salvează JSON-ul brut în `wp-api/`.
3. **Pentru fiecare pagină** — lanțul de redirecționări cu coduri HTTP; HTML-ul inițial (octeții primiți); HTML randat
   și captură de ecran pe toată pagina la mobil (390×844) și desktop (1440×900); derulare până jos (lazy-loading);
   clicuri „best-effort” pe tab-uri, acordeoane, săgeți de slider și declanșatoare de lightbox; extragerea textului în
   ordinea secțiunilor (titluri, paragrafe, liste, butoane, imagini), linkuri, butoane, formulare (doar câmpuri, fără
   valori), titlu / meta description / canonical / Open Graph / JSON-LD; inventar separat al embed-urilor de la terți.
4. **Media** — `img src/srcset`, `picture/source`, atribute `data-*` (lazy), `background-image` din stilurile calculate
   (inclusiv `::before/::after`), `video/audio/source/poster`, pictograme, `og:image`, SVG inline și legat, linkuri PDF
   și alte documente. Pentru miniaturile WordPress (`-300x200.jpg`, `-scaled.jpg`) se încearcă și originalul. Per
   imagine se alege fișierul cu cele mai multe pixeli. Fișierele se salvează o singură dată, după SHA-256, doar-citire.
5. **Rapoarte** — vezi mai jos.

Garanții de comportament: nu trimite niciodată formulare (cererile care nu sunt GET/HEAD/OPTIONS sunt anulate în
browser, evenimentul `submit` este blocat, nu se dă clic în formulare sau pe butoane de trimitere); respectă
`robots.txt` pentru agentul său; se identifică cinstit: `GelateriaArchiver/1.0 (arhivare autorizata de operator)`.

## Fișiere de ieșire (`<out>/`)

| Fișier | Conținut |
|---|---|
| `state.json` | starea reluabilă (coadă, stări per URL, media descărcate) |
| `capture.log.jsonl` | jurnal, un eveniment JSON pe linie (`page_done`, `retry`, `media`, `robots`, `sitemap`, `wp_api`...) |
| `pages/<slug>/` | `initial.html`, `rendered-mobile.html`, `rendered-desktop.html`, `screenshot-*.png`, `page.json` |
| `originals/<primele 2 caractere SHA>/<sha256>.<ext>` | fișierele media originale, deduplicate, doar-citire |
| `wp-api/<gazdă>/<tip>-page-<n>.json` | răspunsurile brute ale API-ului REST WordPress |
| `pages.json` | toate URL-urile: stare, cod HTTP, lanț de redirecționări, metadate, blocuri de text (cu semnalări), linkuri, butoane, formulare, embed-uri, sloturi media |
| `media.json` | manifest: per fișier URL-uri sursă, cale locală, tip real (magic bytes), lățime/înălțime, octeți, SHA-256, paginile care îl folosesc (ordine, alt, legendă, credit), rezultat `ok` / `missing` / `refused` / `corrupt` |
| `redirects.csv` | URL vechi → cale nouă propusă (aceeași cale), acțiune, cod HTTP, stare |
| `missing.csv` | pagini și fișiere lipsă, refuzate, corupte sau interzise de robots.txt |
| `third-party.json` | terți (iframe-uri, scripturi, stiluri, imagini externe), grupați pe gazdă |
| `report.html` | raport comparativ per pagină: capturi, fiecare bloc de text și fiecare fotografie, cu coloanele „destinație nouă” și „stare” (inițial „nemapat”) |
| `export-excluded.json` | (după export) ce a fost exclus din pachet și de ce |

Stări de pagină: `ok`, `redirected`, `http_error`, `robots_disallowed`, `blocked_challenge`, `redirect_external`,
`asset` (fișier, nu HTML), `error`, `render_error`.

Rezultate media: `ok`; `missing` (404/410, eroare de rețea); `refused` (401/403, robots.txt, gazdă în afara listei
permise, pagină de verificare); `corrupt` (0 octeți, conținut care nu este media, structură stricată / trunchiată
sau imagine care nu se decodează în Chromium).

### Semnalări — „de revizuit — nu se publică automat”

Sunt marcate automat și **excluse din pachetul de conținut**: adrese de e-mail de șablon (`info@website.com`,
`@example.com`...), „Lorem ipsum”, fraze demo în engleză („Your content goes here”, „Sample Page”...), text în
engleză pe un site românesc (euristică pe cuvinte de legătură), date de contact demo (`123 Main Street`, `555-...`),
imagini cu nume tipice de demo / stock (`placeholder`, `demo-`, `unsplash`...). Euristicile pot greși în ambele
sensuri: lista completă se află în `report.html` și `export-excluded.json` și se revizuiește manual.

## Pachetul de conținut (`export-content.mjs`)

```
<package>/
  content.json      # pagini, blocuri, referințe media
  checksums.json    # { "algorithm": "sha256", "files": { "content.json": "…", "media/<sha>.<ext>": "…" } }
  media/<sha256>.<ext>
```

Nu conține: HTML brut, capturi de ecran, valori de câmpuri ascunse, elemente semnalate, fișiere corupte / lipsă,
variantele mai mici ale aceleiași imagini (doar cea mai bună per imagine).

### Schema `content.json` (schemaVersion 1)

```jsonc
{
  "schemaVersion": 1,
  "generatedAt": "2027-01-10T09:00:00.000Z",
  "source": { "starts": ["https://…/"], "capturedAt": "…", "platform": "WordPress" },
  "counts": { "pages": 6, "blocks": 53, "media": 15, "excluded": 5 },
  "pages": [
    {
      "id": "gelateriadamichele.ro_locatii__1a2b3c4d",  // stabil pentru același URL
      "sourceUrl": "https://gelateriadamichele.ro/locatii/",
      "path": "/locatii/",                              // cale + query; propusă neschimbată pe noul site
      "lang": "ro",
      "title": "…",            // null dacă a fost semnalat
      "metaDescription": "…",  // null dacă lipsește sau a fost semnalat
      "canonical": "https://…/locatii/",
      "openGraph": { "og:title": "…" },
      "jsonLd": [ { "@type": "…" } ],
      "blocks": [              // în ordinea din pagină; "order" este 0..n-1 după excluderi
        { "id": "<page.id>-b3", "order": 0, "type": "heading", "level": 1, "text": "…",
          "region": "main", "section": "section#poveste", "hidden": false, "mobileOnly": false },
        { "id": "…", "order": 1, "type": "paragraph", "text": "…", "region": "main", "section": null, "hidden": false, "mobileOnly": false },
        { "id": "…", "order": 2, "type": "list", "ordered": false, "items": ["…", "…"], "…": "…" },
        { "id": "…", "order": 3, "type": "button", "text": "…", "href": "https://…" },
        { "id": "…", "order": 4, "type": "image", "mediaId": "<sha256>", "alt": "…", "caption": "…", "credit": "…" }
      ],
      "media": [               // toate fișierele folosite de pagină, inclusiv fundaluri CSS, pictograme, PDF-uri
        { "mediaId": "<sha256>", "order": 0, "usage": "img", "alt": "…", "caption": null, "credit": null }
      ],
      "forms": [               // doar structura; fără câmpuri ascunse, fără valori
        { "id": "…", "method": "post", "fields": [ { "tag": "input", "type": "email", "name": "email", "label": "E-mail", "required": true } ] }
      ]
    }
  ],
  "media": [
    { "id": "<sha256>", "file": "media/<sha256>.jpg", "mime": "image/jpeg", "type": "jpeg",
      "width": 1200, "height": 800, "bytes": 17448, "sha256": "<sha256>",
      "originalUrls": ["https://…/wp-content/uploads/2024/05/gelato.jpg"],
      "alt": "…", "caption": "…", "credit": null,
      "usedOnPages": ["https://…/"], "libraryOnly": false }   // libraryOnly: apare doar în biblioteca WordPress
  ]
}
```

- `blocks[].type`: `heading` (`level` 1–6) · `paragraph` · `list` (`ordered`, `items`) · `button` (`text`, `href`) · `image` (`mediaId`).
- `region`: `header` / `nav` / `main` / `footer` / `aside` / `body`; `section`: cel mai apropiat `section`/`article`/tab.
- `hidden: true` = textul exista în pagină, dar nu era vizibil (tab închis, acordeon); `mobileOnly: true` = apare doar la 390 px.
- `media[].usage`: `img`, `css-background`, `icon`, `meta-image`, `video`, `video-poster`, `inline-svg`, `pdf-link`,
  `image-link`, `file-link`, `interaction` (apărută doar după clic).
- `mediaId` este SHA-256 al fișierului și cheia din `media[]`. La import verificați `checksums.json`.

## Limite cunoscute

- **Verificarea anti-bot nu se ocolește.** Dacă rețeaua operatorului este și ea blocată, este nevoie de whitelist la găzduire.
- Limita de ritm se aplică cererilor uneltei (pagini, robots, sitemap, API, media) și navigărilor din browser; resursele
  pe care browserul le încarcă singur pentru o pagină (CSS, JS, imagini) vin în rafală, ca la un vizitator obișnuit.
- Cererile POST din pagină sunt anulate, deci conținutul încărcat prin POST (ex. unele module „load more” prin
  `admin-ajax.php`) nu apare. Conținutul din spatele autentificării, al căutării sau al formularelor nu se arhivează.
- Clicurile pe tab-uri / slidere / lightbox folosesc selectori uzuali (Elementor, Swiper, Slick, Fancybox, Bootstrap…);
  componentele neobișnuite pot fi ratate — verificați capturile de ecran din `report.html`.
- Media se descarcă doar de pe gazdele de pornire și cele date cu `--allow-host`; restul apar ca `refused` în
  `missing.csv` și în `third-party.json`. Embed-urile terților (hărți, video) se inventariază, nu se descarcă.
- Din `srcset` se descarcă varianta cea mai lată (plus originalul WordPress dedus); variantele mai mici sunt listate
  ca `skippedVariants`. Imaginile `data:` și `blob:` nu se salvează. Fonturile nu se arhivează.
- Dimensiunile se citesc din antetele PNG/JPEG/GIF/WebP/SVG/ICO/BMP și se confirmă prin decodare în Chromium;
  pentru AVIF provin doar din decodare; pentru HEIC, video și PDF nu se determină. Video-urile nu se verifică prin redare.
- Textul este extras din DOM-ul randat pe desktop; blocurile care există doar pe mobil sunt adăugate cu `viewport: "mobile"`.
  Textul din imagini, canvas sau iframe-uri nu se extrage.
- Paginile `http_error` (ex. 404) nu se randează; apar în `redirects.csv` cu acțiunea „de decis”.
- Dacă `robots.txt` răspunde cu 5xx, gazda este tratată ca interzisă (comportament standard).
- Identificatorul browserului este cel al uneltei, nu al unui telefon; site-urile care servesc alt HTML după User-Agent
  vor livra varianta implicită (layoutul responsive după lățime este însă capturat corect).
- Pe mobil, o pagină fără `meta viewport` sau cu elemente mai late decât ecranul produce o captură mai lată de 390 px.
- Semnalările sunt euristice (vezi mai sus).

## Teste

```bash
node --test test/run.mjs
```

Testele pornesc un site static local (`test/fixture/`, cu `robots.txt`, sitemap index, redirecționare 301, link 404,
`srcset`, lazy `data-src`, fundal CSS, lightbox, slider, formular, imagine coruptă, API WordPress paginat fals și un
mod care servește pagina de verificare) și rulează: captură completă, captură întreruptă + reluată, `verify`,
`export` și ieșirea „blocat”. Nu fac nicio cerere în afara calculatorului. Rezultatele ajung în `test/output/` (ignorat de Git).
Site-ul de test poate fi pornit și manual: `node test/fixture/server.mjs 8099 [challenge]`.
