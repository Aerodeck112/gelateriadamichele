# Semnarea și publicarea APK-ului de producție

Tabletele din locații primesc **numai** APK-ul de producție (`release`), semnat cu cheia Gelateriei.
APK-ul de probă (`debug`) este semnat cu o cheie de test și nu se pune pe tabletele din locații: o tabletă
provizionată cu APK-ul de probă **nu poate fi actualizată** cu cel de producție (semnături diferite) decât prin
resetare din fabrică.

## 1. Cheia de semnare (o singură dată)

```bash
keytool -genkeypair -v -keystore /cale/sigura/gdm-casa.jks -alias gdm-casa \
        -keyalg RSA -keysize 4096 -validity 10000
```

- Fișierul `.jks` și parolele se păstrează de operator/agenție **în afara depozitului Git**, cu cel puțin o copie
  de siguranță (de exemplu într-un manager de parole și pe un suport separat).
- **Dacă cheia se pierde sau se schimbă, tabletele nu mai acceptă actualizări**: fiecare tabletă trebuie resetată
  din fabrică și provizionată din nou.
- Depozitul ignoră `*.jks`, `*.keystore`, `*.p12`, `*.apk` și `keystore.properties`; scriptul de mai jos refuză un
  keystore aflat în depozit și neignorat.

## 2. De unde vin calea și parolele

Numai din **variabile de mediu** sau din fișierul local **`android/keystore.properties`** (ignorat de Git).
Variabilele de mediu au întâietate. Nimic din acestea nu se scrie în cod și nu se urcă în Git.

| Variabilă de mediu | Cheie în `keystore.properties` | Ce este |
|---|---|---|
| `GDM_KEYSTORE` | `storeFile` | calea fișierului `.jks` (absolută sau relativă la `android/`) |
| `GDM_KEYSTORE_PAROLA` | `storePassword` | parola keystore-ului |
| `GDM_CHEIE_ALIAS` | `keyAlias` | aliasul cheii |
| `GDM_CHEIE_PAROLA` | `keyPassword` | parola cheii (dacă lipsește, se folosește parola keystore-ului) |

```properties
# android/keystore.properties — fișier local, NU se urcă în Git
storeFile=/cale/sigura/gdm-casa.jks
storePassword=...
keyAlias=gdm-casa
keyPassword=...
```

## 3. Construirea

```bash
cd android
./construieste-release.sh 2 1.0.1     # versiuneCod versiuneNume
```

Scriptul:

1. se oprește cu un mesaj de eroare dacă keystore-ul nu este indicat sau nu există;
2. rulează testele și construiește `app/build/outputs/apk/release/app-release.apk`;
3. verifică semnătura cu `apksigner`;
4. afișează pachetul, versiunea, mărimea în octeți, suma **SHA-256** a fișierului și amprenta certificatului.

Fără argumente, versiunea este cea din `app/build.gradle.kts` (`1.0.0`, cod `1`).

**La fiecare versiune nouă `versiuneCod` trebuie să crească** (1, 2, 3…). Tabletele refuză să instaleze un APK
cu același cod sau cu unul mai mic. `versiuneNume` este textul afișat (ex. `1.0.1`) și este cel care se scrie în
panoul de administrare.

R8/minify este **oprit** intenționat: aplicația nu are biblioteci terțe, iar un APK neofuscat dă urme de eroare
lizibile în teren.

## 4. Publicarea

1. În panoul de administrare: **Nomenclatoare → Dispozitive → Aplicația pentru tablete (APK)** — încărcați
   `app-release.apk` și scrieți versiunea **exact** ca `versiuneNume` (ex. `1.0.1`).
2. Comparați amprenta SHA-256 afișată de panou cu cea afișată de script. Trebuie să fie identice.
3. Tabletele aflate în modul chioșc descarcă și instalează singure noua versiune (vezi „Actualizarea automată”
   în [README.md](README.md)). Codurile QR generate de acum înainte instalează direct versiunea nouă.

## 5. Ce a fost verificat

Scriptul a fost rulat cap-coadă cu un keystore de probă, generat în afara depozitului și apoi aruncat: refuzul
fără keystore, refuzul cu un keystore inexistent, construirea cu variabile de mediu și construirea cu
`keystore.properties`. **Nu** a fost verificată instalarea APK-ului rezultat pe o tabletă.
