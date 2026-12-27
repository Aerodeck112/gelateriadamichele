# API pentru tabletele Android (`/api/dispozitiv`)

Contractul implementat de server, pentru aplicația Android de casă (`ro.gelateriadamichele.casa`). Sursa: `routes/dispozitive.php`, `app/Http/Controllers/Api/DeviceApiController.php`, teste în `tests/Feature/DeviceApiTest.php`.

**Principiu:** bonul fiscal este emis de aparatul fiscal Datecs DP-25. Serverul nu emite și nu simulează nimic fiscal; consemnează doar ce raportează tableta **după** ce aparatul a emis bonul sau raportul Z.

## 1. Reguli generale

- Bază: `https://DOMENIU/api/dispozitiv`. Numai HTTPS în producție. Fără cookie, fără sesiune.
- Cereri: `Content-Type: application/json`, `Accept: application/json`, corp JSON UTF-8. Răspunsuri: întotdeauna JSON.
- Autentificare (tot, în afară de activare): `Authorization: Bearer <token>`. Tokenul are 64 de caractere, se primește o singură dată la activare și se păstrează pe tabletă în stocare criptată (Android Keystore). Serverul păstrează doar SHA-256 al lui.
- **Toate sumele sunt numere întregi, în bani** (12,50 lei = `1250`). Cantitățile sunt **șiruri zecimale** cu punct, cel mult 6 zecimale (`"1"`, `"0.250"`).
- Orele: ISO 8601 cu fus orar (`2027-01-15T12:30:00+02:00`). O oră fără fus este interpretată în `Europe/Bucharest`.
- Mesajele de eroare sunt în română, sub cheia `mesaj`.

| Cod | Când | Corp |
|---|---|---|
| 401 | token lipsă / necunoscut | `{"mesaj": "...", "revocat": false}` |
| 401 | dispozitiv revocat din panou (pe orice rută) | `{"mesaj": "...", "revocat": true}` |
| 404 / 405 | adresă sau metodă greșită | `{"mesaj": "..."}` |
| 409 | `uuid` refolosit pentru alt bon (vezi 4) | `{"mesaj": "..."}` |
| 422 | date invalide | `{"mesaj": "Datele trimise nu sunt valide.", "erori": {"camp": ["..."]}}` |
| 429 | prea multe cereri | `{"mesaj": "..."}` + antetul `Retry-After` (secunde) |
| 500 / 503 | eroare de server / mentenanță | `{"mesaj": "..."}` |

La `revocat: true` aplicația șterge tokenul, oprește vânzarea și revine la ecranul de activare. La 401 cu `revocat: false`, la fel (tokenul nu mai este recunoscut). La 429, 5xx sau lipsă de rețea: cererea rămâne în coada locală și se retrimite **identic** (același `uuid`), cu pauze crescătoare.

Limite: activare — 6 cereri/minut pe adresă IP; restul — 300 cereri/minut pe dispozitiv; 30 de tokenuri greșite/minut pe IP.

## 2. `POST /activare` (fără token)

Schimbă codul de activare generat în panou (8 cifre, valabil 15 minute, o singură folosire) pe tokenul dispozitivului. La provizionarea prin QR, codul și adresa serverului vin în *admin extras bundle*: `{"server": "https://DOMENIU", "cod": "12345678"}`.

```json
{"cod": "12345678", "nume": "Tabletă Piața Teatrului", "model": "Xiaomi Pad", "versiune_app": "1.0.0"}
```

`cod` obligatoriu (spațiile și cratimele sunt ignorate: `"1234 5678"` este acceptat); `nume` obligatoriu, max. 80; `model` (max. 120) și `versiune_app` (max. 40) opționale.

**201**

```json
{"token": "<64 de caractere>", "dispozitiv": {"id": 3, "nume": "Tabletă Piața Teatrului"},
 "casa": {"id": 1, "nume": "DP25-0001"}, "locatie": {"id": 2, "nume": "Piața Teatrului"}}
```

`casa.nume` este seria casei de marcat din panou. **422** cu același mesaj generic pentru cod greșit, expirat sau deja folosit. Tokenul nu mai poate fi cerut a doua oară: dacă se pierde, se generează alt cod.

## 3. `GET /catalog`

Produsele care se pot vinde la casa acestui dispozitiv: PLU-urile active ale casei (plus cele comune tuturor caselor, dacă nu sunt înlocuite de unul propriu casei) care au preț și grupă de TVA.

**200**

```json
{"versiune": "9eed0bd1e3a082a2",
 "casa": {"id": 1, "nume": "DP25-0001"}, "locatie": {"id": 2, "nume": "Piața Teatrului"},
 "produse": [{"plu": "101", "nume": "Cupă fistic", "pret_bani": 1200, "grupa_tva": "B", "categorie": "Înghețată", "culoare": "#7D8F5A"}],
 "plati": [{"cod": "numerar", "nume": "Numerar"}, {"cod": "card", "nume": "Card"}]}
```

- `versiune`: amprentă a conținutului (16 caractere hex); se schimbă la orice modificare a catalogului. Se compară cu `catalog_versiune` din `/puls`.
- `plu`: șir (max. 40). `grupa_tva`: o literă `A`–`G`, cea programată în aparatul fiscal. `categorie` și `culoare` (`#RRGGBB`) pot fi `null`.
- `produse` vine deja în ordinea de afișare (ordine, apoi categorie, apoi PLU).

## 4. `POST /vanzari`

Se trimite **după** ce aparatul fiscal a emis bonul. Un bon = o cerere.

```json
{"uuid": "7b1d3c1e-58a4-4b7e-9c1d-0d6a5f3f1a11", "numar_bon": "0000123", "emis_la": "2027-01-15T12:30:00+02:00",
 "linii": [{"plu": "101", "cantitate": "2", "pret_unitar_bani": 1200}],
 "plati": [{"cod": "numerar", "suma_bani": 2400}],
 "total_bani": 2400}
```

| Câmp | Reguli |
|---|---|
| `uuid` | UUID generat de aplicație o singură dată per bon; cheia de idempotență |
| `numar_bon` | 1–40 caractere din `0-9 A-Z a-z - /`; numărul bonului dat de aparat. Trebuie să fie unic pe casă în aceeași zi |
| `emis_la` | data și ora emiterii; data fiscală se calculează în `Europe/Bucharest` |
| `linii` | 1–200 de linii; `plu` șir; `cantitate` șir zecimal > 0; `pret_unitar_bani` întreg ≥ 0. Ordinea liniilor contează (linia 1, 2, …) |
| `plati` | 0–10 plăți; `cod` = `numerar` sau `card`; `suma_bani` întreg ≥ 0 |
| `total_bani` | totalul bonului |

**201** la prima înregistrare, **200** la retrimiterea aceluiași `uuid` (același corp, cu `duplicat: true`; nimic nu se dublează, stocul nu se mai scade):

```json
{"id": 57, "uuid": "7b1d3c1e-58a4-4b7e-9c1d-0d6a5f3f1a11", "numar_bon": "0000123", "data_fiscala": "2027-01-15",
 "total_bani": 2400, "stare": "inregistrata", "avertismente": [], "duplicat": false}
```

Ambele coduri înseamnă „confirmat”: aplicația scoate bonul din coadă. `stare` este `inregistrata` sau `de_verificat`. **Un bon corect ca formă nu este refuzat niciodată din motive de conținut**, fiindcă a fost deja emis fiscal; problemele apar ca `avertismente` (`{"cod", "mesaj", "linie"?}`) și sunt rezolvate de operator în panou:

| `cod` | Înțeles |
|---|---|
| `plu_necunoscut` | PLU fără produs asociat la această casă; linia e păstrată, stocul ei nu a fost descărcat |
| `stoc_insuficient` | gestiunea casei nu are stoc pentru produs; stocul nu a fost descărcat (nu devine negativ) |
| `total_diferit` | suma liniilor (cantitate × preț, rotunjit la ban pe linie) ≠ `total_bani` |
| `plati_diferite` | suma plăților ≠ `total_bani` |
| `bon_duplicat` | același `numar_bon` în aceeași zi era deja înregistrat cu alt `uuid`; liniile existente nu au fost dublate |

Avertismentele sunt informative pentru aplicație; nu cer nicio acțiune pe tabletă.

**409**: același `uuid` a fost deja folosit cu alt conținut (alt număr de bon, alte linii, plăți sau total) sau de altă casă. Indică o eroare în aplicație; vânzarea nu se înregistrează a doua oară. **422**: formă invalidă (nimic înregistrat).

Nu există (încă) anulări / stornări prin API: cantitățile negative sunt refuzate cu 422.

## 5. `POST /rapoarte-z`

Se trimite după ce aparatul a emis raportul Z, cu valorile citite de la aparat.

```json
{"numar_z": 42, "data": "2027-01-15", "total_bani": 600000,
 "pe_grupe": [{"grupa_tva": "B", "total_bani": 600000}], "bonuri": 137,
 "numerar_bani": 360000, "card_bani": 240000}
```

`numar_z` întreg ≥ 1; `data` în formatul `AAAA-LL-ZZ`; `pe_grupe` listă (poate fi goală), cu `grupa_tva` `A`–`G` fără repetări; `bonuri` = numărul de bonuri din raport. `numerar_bani` și `card_bani` sunt **opționale, dar recomandate**: fără ele, panoul afișează o diferență la reconcilierea plăților.

**201** la prima înregistrare, **200** dacă raportul (aceeași casă + `numar_z`) există deja — nu se modifică:

```json
{"id": 9, "numar_z": 42, "data": "2027-01-15", "total_bani": 600000, "duplicat": false, "difera": false}
```

La `duplicat: true` valorile întoarse sunt cele deja înregistrate; `difera: true` arată că totalul trimis acum este altul decât cel înregistrat (de semnalat operatorului).

## 6. `POST /puls`

Semnal de viață, recomandat la 1–5 minute și după fiecare schimbare de stare a imprimantei.

```json
{"versiune_app": "1.0.0", "imprimanta": {"conectata": true, "stare": "OK"}, "baterie": 87}
```

`versiune_app` obligatoriu; `imprimanta.conectata` boolean obligatoriu; `imprimanta.stare` text liber (max. 200) sau `null`, afișat în panou; `baterie` 0–100 sau `null`.

**200**

```json
{"catalog_versiune": "9eed0bd1e3a082a2", "revocat": false, "ora_server": "2027-01-15T12:31:02+02:00",
 "aplicatie": {"versiune": "1.0.1", "sha256": "<64 hex>", "url": "https://DOMENIU/aplicatie/gdm-casa.apk"}}
```

Dacă `catalog_versiune` diferă de cea locală, aplicația cere `/catalog`. `aplicatie` este `null` când nu este încărcat niciun APK; altfel descrie pachetul curent de pe server (pentru actualizare). Un dispozitiv revocat primește 401 cu `revocat: true` (nu 200 cu `revocat: true`).

## 7. `GET /aplicatie/gdm-casa.apk` (fără token, în afara `/api`)

Pachetul APK semnat, încărcat de administrator. `Content-Type: application/vnd.android.package-archive`; **404** dacă nu este încărcat niciunul.

## 8. Codul QR de provizionare

Generat în panou, o dată cu codul de activare (Android Enterprise, *dedicated device*):

```json
{"android.app.extra.PROVISIONING_DEVICE_ADMIN_COMPONENT_NAME": "ro.gelateriadamichele.casa/.AdminReceiver",
 "android.app.extra.PROVISIONING_DEVICE_ADMIN_PACKAGE_DOWNLOAD_LOCATION": "https://DOMENIU/aplicatie/gdm-casa.apk",
 "android.app.extra.PROVISIONING_DEVICE_ADMIN_PACKAGE_CHECKSUM": "<SHA-256 al fișierului APK, base64 URL-safe, fără „=”>",
 "android.app.extra.PROVISIONING_LEAVE_ALL_SYSTEM_APPS_ENABLED": false,
 "android.app.extra.PROVISIONING_ADMIN_EXTRAS_BUNDLE": {"server": "https://DOMENIU", "cod": "12345678"}}
```

`server` este valoarea `APP_URL` a instalării, fără „/” final. Aplicația citește `server` și `cod` din extras și apelează `POST {server}/api/dispozitiv/activare`.

## 9. Neverificat

Contractul este acoperit de teste automate pe server. **Nu** a fost încercat cu o tabletă, cu un APK real sau cu un aparat Datecs DP-25: provizionarea prin QR, descărcarea APK-ului de pe găzduirea reală, literele grupelor de TVA și forma numărului de bon se confirmă la locație.
