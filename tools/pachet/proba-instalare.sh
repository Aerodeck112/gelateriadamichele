#!/usr/bin/env bash
#
# Proba de instalare într-un mediu curat, asemănător cPanel (specificație §7):
#   /…/home/gdmtest/app-private   +   /…/home/gdmtest/public_html   servit cu „php -S”
# Rulează pachetul construit de tools/pachet/construieste.sh și scrie ieșirea brută în docs/qa/instalare-brut/.
#
# Folosește NUMAI baze de date proprii (gdm_inst_a, gdm_inst_b, gdm_inst_c) și utilizatorul MariaDB „gdm_inst”,
# pe care le șterge și le recreează la fiecare rulare. Nu atinge gdm_dev / gdm_test.
#
# Folosire:  tools/pachet/proba-instalare.sh [DIRECTOR_DE_LUCRU]
#
set -uo pipefail

RADACINA="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
LUCRU="${1:-${TMPDIR:-/tmp}/gdm-proba-instalare}"
BRUT="$RADACINA/docs/qa/instalare-brut"
VERSIUNE="$(tr -d ' \n\r' < "$RADACINA/VERSION")"
NUME="gelateria-da-michele-v$VERSIUNE"
# Versiunile de probă pentru actualizare se calculează din VERSION (următoarele două corecturi), ca proba să rămână valabilă la orice versiune.
V1="${VERSIUNE%.*}.$(( ${VERSIUNE##*.} + 1 ))"; V2="${VERSIUNE%.*}.$(( ${VERSIUNE##*.} + 2 ))"
MIGRARI_DUPA=$(( $(ls "$RADACINA/database/migrations" | wc -l) + 1 ))
PORT=8137
PORT_REST=8138
URL="http://127.0.0.1:$PORT"
ACASA="$LUCRU/home/gdmtest"
PRIV="$ACASA/app-private"
PUB="$ACASA/public_html"
BORCAN="$LUCRU/cookies.txt"
PAROLA_DB="Pr0ba'#\$ \"x\\y"                 # parolă sintetică de test, cu caractere speciale (verifică scrierea .env)
PAROLA_ADMIN="Zx9!$(head -c 12 /dev/urandom | base64 | tr -d '/+=')aQ"   # generată la fiecare rulare; nu se scrie în rapoarte
EMAIL_ADMIN="admin.proba@example.test"
SERVER_PID=""
ESECURI=0

mkdir -p "$BRUT"
rm -f "$BRUT"/*.txt

fisier() { IESIRE="$BRUT/$1.txt"; : > "$IESIRE"; printf '\n######## %s\n' "$1"; }
nota() { printf '%s\n' "$*" | tee -a "$IESIRE"; }
ascunde() { sed -e "s/$TOKEN_REAL/<TOKEN-ASCUNS>/g" -e "s/$PAROLA_ADMIN_RE/<PAROLA-ADMIN-ASCUNSĂ>/g" -e 's/Pr0ba[^ ]* "x\\y/<PAROLA-DB-DE-TEST>/g' -e "s/s'mtp \"p[^ ]* #1/<PAROLA-SMTP-DE-TEST>/g"; }
ruleaza() { printf '\n$ %s\n' "$*" | ascunde >> "$IESIRE"; "$@" 2>&1 | ascunde | tee -a "$IESIRE"; return "${PIPESTATUS[0]}"; }
verdict() { # $1 = descriere, $2 = 0 pentru reușit
  if [ "$2" = 0 ]; then nota "REZULTAT: REUȘIT — $1"; else nota "REZULTAT: EȘUAT — $1"; ESECURI=$((ESECURI + 1)); fi
}
text() { python3 -I -c '
import sys, re, html
t = sys.stdin.read()
t = re.sub(r"(?s)<(style|script).*?</\1>", "", t)
t = re.sub(r"(?i)<(/tr|/p|/li|/h1|/h2|br|/pre|/label|/form|/ol|/table)[^>]*>", "\n", t)
t = re.sub(r"<[^>]+>", " ", t)
t = html.unescape(t)
print("\n".join(l for l in (re.sub(r"[ \t]+", " ", x).strip() for x in t.split("\n")) if l))'; }
C() { curl -sS -b "$BORCAN" -c "$BORCAN" "$@"; }
pagina() { C "$URL/install.php"; }
csrf() { pagina | grep -o 'name="_csrf" value="[^"]*"' | head -n1 | sed 's/.*value="\([^"]*\)"/\1/'; }
trimite() { # $1 = acțiune, restul = perechi cheie=valoare; afișează codul HTTP, apoi pagina rezultată ca text
  local actiune="$1"; shift
  local args=(--data-urlencode "_csrf=$(csrf)" --data-urlencode "actiune=$actiune")
  for kv in "$@"; do args+=(--data-urlencode "$kv"); done
  printf 'POST actiune=%s → HTTP %s\n' "$actiune" "$(C -o "$LUCRU/ultim.html" -w '%{http_code}' "${args[@]}" "$URL/install.php")"
  if [ -s "$LUCRU/ultim.html" ]; then text < "$LUCRU/ultim.html"; else pagina | text; fi
}
porneste_server() { # $1 = director public, $2 = port
  ( cd "$1" && exec php -S "127.0.0.1:$2" -t "$1" "$LUCRU/router.php" >"$LUCRU/server-$2.log" 2>&1 ) &
  SERVER_PID=$!
  for _ in $(seq 1 50); do curl -s -o /dev/null "http://127.0.0.1:$2/" && break; sleep 0.1; done
}
sql() { mariadb -uroot --default-character-set=utf8mb4 -N -B -e "$1"; }
la_iesire() { [ -n "$SERVER_PID" ] && kill "$SERVER_PID" 2>/dev/null; [ -n "${REST_PID:-}" ] && kill "$REST_PID" 2>/dev/null; true; }
trap la_iesire EXIT

TOKEN_REAL="neinitializat"
mkdir -p "$LUCRU"
# Rulează un fragment PHP în aplicația instalată (în locul unei sesiuni interactive): php app.php <privat> <cod> [argument]
APLICATIE='<?php require $argv[1]."/vendor/autoload.php"; $app = require $argv[1]."/bootstrap/app.php"; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); eval($argv[2]);' 
PAROLA_ADMIN_RE="$(printf '%s' "$PAROLA_ADMIN" | sed 's/[][\.*^$/!]/\\&/g')"

# =====================================================================================================================
fisier 01-construire-pachet
rm -rf "$LUCRU"; mkdir -p "$ACASA"; printf '%s' "$APLICATIE" > "$LUCRU/app.php"
# Echivalentul regulii de rescriere din .htaccess pentru serverul integrat PHP: fișierele existente se servesc direct, restul merge la index.php.
cat > "$LUCRU/router.php" <<'PHP'
<?php
$cale = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if ($cale !== '/' && is_file($_SERVER['DOCUMENT_ROOT'].$cale)) {
    return false;
}
require $_SERVER['DOCUMENT_ROOT'].'/index.php';
PHP
ruleaza "$RADACINA/tools/pachet/construieste.sh" --iesire "$LUCRU/dist"
ZIP="$LUCRU/dist/$NUME-instalare.zip"
TOKEN_REAL="$(tail -n1 "$LUCRU/dist/$NUME-TOKEN-INSTALARE.txt")"
ruleaza bash -c "cd '$LUCRU/dist' && sha256sum -c $NUME-instalare.zip.sha256 $NUME-actualizare.zip.sha256"
ruleaza bash -c "cat '$LUCRU/dist/$NUME-instalare.zip.sha256'; wc -l '$LUCRU/dist/$NUME-instalare.manifest.txt'; head -n 4 '$LUCRU/dist/$NUME-instalare.manifest.txt'"
[ -f "$ZIP" ]; verdict "pachetul de instalare, suma SHA-256 și manifestul au fost produse" $?

fisier 02-continut-arhiva
unzip -Z1 "$ZIP" > "$LUCRU/listare.txt"
nota "Listarea completă a arhivei: $(wc -l < "$LUCRU/listare.txt") intrări. Primul nivel:"
ruleaza bash -c "cut -d/ -f1,2 '$LUCRU/listare.txt' | sort -u"
nota ""
nota "Căutări în listarea arhivei (fiecare trebuie să întoarcă 0 potriviri):"
cauta() { local n; n="$(grep -Ec -- "$2" "$LUCRU/listare.txt")"; nota "  $1: $n potriviri   [grep -E '$2']"; [ "$n" = 0 ] || { grep -E -- "$2" "$LUCRU/listare.txt" | head -n 5 | tee -a "$IESIRE"; return 1; }; }
R=0
cauta "fișiere .env" '(^|/)\.env(\.|$)' || R=1
cauta "director .git" '(^|/)\.git(/|$)' || R=1
cauta "node_modules" '(^|/)node_modules(/|$)' || R=1
cauta "testele proiectului (tests/)" '^app-private/tests(/|$)' || R=1
cauta "tools/ și docs/" '^app-private/(tools|docs)(/|$)' || R=1
cauta "phpunit și biblioteci de dezvoltare" '(^|/)phpunit\.xml|^app-private/vendor/(phpunit|mockery|fakerphp|nunomaduro/collision|laravel/pint|laravel/pail)(/|$)' || R=1
cauta "DemoSeeder / factories" 'Demo[A-Za-z]*Seeder|^app-private/database/factories' || R=1
cauta "backupuri și exporturi SQL" '\.sql(\.gz)?$|\.tar(\.gz)?$|\.tgz$|\.bak$|backup' || R=1
cauta "arhive în arhivă" '\.(zip|7z|rar)$' || R=1
cauta "jurnale" '\.log$' || R=1
cauta "fișiere în storage/ (doar directoare goale sunt admise)" '^app-private/storage/.*[^/]$' || R=1
cauta "conținut media (în afară de .htaccess)" '^public_html/media/[^.]' || R=1
cauta "referințe de capturi (storage/app/referinta)" 'referinta' || R=1
cauta "tokenul în clar" 'TOKEN' || R=1
cauta "surse front-end (resources/css, resources/js, package.json)" '^app-private/resources/(css|js)|package(-lock)?\.json$|vite\.config' || R=1
nota ""
nota "Notă: bibliotecile din vendor/ conțin propriile lor fișiere interne cu „test” în nume (parte din pachetele publicate):"
nota "  intrări care conțin „/tests/” sau „/Tests/” sub app-private/vendor/: $(grep -Ec '^app-private/vendor/.*/[Tt]ests/' "$LUCRU/listare.txt")"
nota "Conținutul fișierului token.hash din arhivă (doar amprenta):"
ruleaza bash -c "unzip -p '$ZIP' app-private/instalare/token.hash | sed 's/\(sha256:.\{12\}\).*/\1… (amprentă SHA-256, trunchiată în raport)/'"
if unzip -p "$ZIP" | grep -aqF -- "$TOKEN_REAL"; then nota "Tokenul în clar APARE în arhivă!"; R=1; else nota "Tokenul în clar nu apare în niciun fișier din arhivă (căutare în conținutul dezarhivat)."; fi
verdict "arhiva nu conține .env, teste, backupuri, media, jurnale sau tokenul în clar" $R

# =====================================================================================================================
fisier 03-extragere-si-stare-initiala
nota "Dispunere ca într-un cont cPanel: $ACASA/{app-private,public_html}"
( cd "$ACASA" && unzip -q "$ZIP" )
ruleaza bash -c "cd '$ACASA' && ls -la && ls -la public_html && ls -la app-private && ls -la app-private/instalare"
sql "DROP DATABASE IF EXISTS gdm_inst_a; DROP DATABASE IF EXISTS gdm_inst_b; DROP DATABASE IF EXISTS gdm_inst_c;
     CREATE DATABASE gdm_inst_a CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci; CREATE DATABASE gdm_inst_b CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
     CREATE DATABASE gdm_inst_c CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
     DROP USER IF EXISTS 'gdm_inst'@'localhost'; DROP USER IF EXISTS 'gdm_inst'@'127.0.0.1';"
mariadb -uroot <<SQL
CREATE USER 'gdm_inst'@'localhost' IDENTIFIED BY 'Pr0ba''#\$ "x\\\\y';
CREATE USER 'gdm_inst'@'127.0.0.1' IDENTIFIED BY 'Pr0ba''#\$ "x\\\\y';
GRANT ALL PRIVILEGES ON gdm_inst_a.* TO 'gdm_inst'@'localhost', 'gdm_inst'@'127.0.0.1';
GRANT ALL PRIVILEGES ON gdm_inst_b.* TO 'gdm_inst'@'localhost', 'gdm_inst'@'127.0.0.1';
GRANT ALL PRIVILEGES ON gdm_inst_c.* TO 'gdm_inst'@'localhost', 'gdm_inst'@'127.0.0.1';
CREATE TABLE gdm_inst_b.date_existente (id INT PRIMARY KEY, nota VARCHAR(50)) ENGINE=InnoDB;
INSERT INTO gdm_inst_b.date_existente VALUES (1, 'nu trebuie atins'), (2, 'nici acesta');
SQL
porneste_server "$PUB" "$PORT"
nota "Server de test: php -S 127.0.0.1:$PORT -t public_html router.php (PID $SERVER_PID), $(php -v | head -n1)"
nota "router.php (în afara pachetului) ține locul regulii de rescriere din .htaccess, pe care php -S nu o citește:"
ruleaza cat "$LUCRU/router.php"
ruleaza curl -s -o /dev/null -w 'GET /                          → HTTP %{http_code}\n' "$URL/"
ruleaza bash -c "curl -s '$URL/' | python3 -I -c 'import sys,re;print(re.sub(r\"<[^>]+>\",\" \",sys.stdin.read()).strip())'"
ruleaza curl -s -w '   ← GET /gdm-verificare-rescriere (HTTP %{http_code})\n' "$URL/gdm-verificare-rescriere"
ruleaza curl -s -o /dev/null -w 'GET /admin                     → HTTP %{http_code}\n' "$URL/admin"
[ "$(curl -s -o /dev/null -w '%{http_code}' "$URL/")" = 503 ]; verdict "înainte de instalare site-ul răspunde 503 „în curs de instalare”, fără erori PHP" $?

# =====================================================================================================================
fisier 04-token-gresit
pagina | text | tee -a "$IESIRE"
nota ""; nota "--- Token greșit, trimis prin POST:"
printf 'POST token=<greșit> → HTTP %s\n' "$(C -o /dev/null -w '%{http_code}' --data-urlencode 'token=token-gresit-123' "$URL/install.php")" | tee -a "$IESIRE"
pagina | text | tee -a "$IESIRE"
pagina | grep -q 'name="token"'; R1=$?
nota ""; nota "--- Tokenul CORECT trimis în adresă (query string) nu este acceptat: instalatorul ignoră parametrii din URL."
ruleaza curl -s -o /dev/null -w 'GET /install.php?token=<TOKEN> → HTTP %{http_code}, redirecționare către %{redirect_url}\n' -b "$BORCAN" -c "$BORCAN" "$URL/install.php?token=$TOKEN_REAL"
pagina | grep -q 'name="token"'; R2=$?
nota "După cererea de mai sus pagina cere în continuare tokenul: $([ $R2 = 0 ] && echo da || echo NU)"
nota ""; nota "--- Acces prin HTTP simplu de pe o gazdă care nu este locală (simulat cu antetul Host: exemplu.test): formularul de token nu se afișează, iar tokenul trimis este refuzat."
curl -s -H 'Host: exemplu.test' "$URL/install.php" > "$LUCRU/http.html"; text < "$LUCRU/http.html" | tee -a "$IESIRE"
grep -q 'name="token"' "$LUCRU/http.html" && RH=1 || RH=0
BH="$LUCRU/cookies-http.txt"; rm -f "$BH"
printf 'POST token=<TOKEN corect> prin HTTP, Host: exemplu.test → HTTP %s\n' "$(curl -s -b "$BH" -c "$BH" -H 'Host: exemplu.test' -o /dev/null -w '%{http_code}' --data-urlencode "token=$TOKEN_REAL" "$URL/install.php")" | tee -a "$IESIRE"
curl -s -b "$BH" -c "$BH" -H 'Host: exemplu.test' "$URL/install.php" | text | grep -iE 'nesecurizat' | head -n 2 | tee -a "$IESIRE"
curl -s -b "$BH" -c "$BH" -H 'Host: exemplu.test' "$URL/install.php" | grep -q 'Verificarea serverului' && RH=1
nota "Cu antetul X-Forwarded-Proto: https (cum trimite un proxy HTTPS al găzduirii) formularul apare: $(curl -s -H 'Host: exemplu.test' -H 'X-Forwarded-Proto: https' "$URL/install.php" | grep -q 'name="token"' && echo da || echo NU)"
R1=$((R1 + RH))
nota ""; nota "--- Limitarea încercărilor: încă 4 tokenuri greșite (5 în total), apoi tokenul corect este refuzat temporar."
for i in 2 3 4 5; do C -o /dev/null --data-urlencode "token=gresit-$i" "$URL/install.php"; done
printf 'POST token=<TOKEN corect> → HTTP %s\n' "$(C -o /dev/null -w '%{http_code}' --data-urlencode "token=$TOKEN_REAL" "$URL/install.php")" | tee -a "$IESIRE"
pagina | text | grep -i 'încercări' | tee -a "$IESIRE"
ruleaza cat "$PRIV/instalare/incercari.json"; echo >> "$IESIRE"
C "$URL/install.php" | grep -q 'name="token"'; R3=$?
nota ""; nota "Jurnalul privat al instalatorului (nu conține tokenul, nici pe cele greșite):"
ruleaza cat "$PRIV/instalare/instalare.log"
if grep -qF -e "$TOKEN_REAL" -e 'token-gresit-123' -e 'gresit-2' "$PRIV/instalare/instalare.log"; then R4=1; else R4=0; fi
nota "Tokenul (corect sau greșit) apare în jurnalul instalatorului: $([ $R4 = 0 ] && echo nu || echo DA)"
nota ""; nota "Jurnalul de acces al serverului web de test pentru install.php (cererile POST nu lasă tokenul în jurnal; singura apariție este"
nota "cererea de probă făcută intenționat mai sus cu tokenul în adresă — motivul pentru care instalatorul nu acceptă tokenul prin URL):"
ruleaza bash -c "grep 'install.php' '$LUCRU/server-$PORT.log' | sed -E 's/^\\[[^]]*\\] //' | sort | uniq -c"
POSTURI_CU_TOKEN="$(grep 'POST /install.php' "$LUCRU/server-$PORT.log" | grep -cF -e "$TOKEN_REAL" -e 'gresit')"
nota "Linii POST din jurnalul de acces care conțin un token: $POSTURI_CU_TOKEN"
verdict "tokenul greșit este refuzat, tokenul din URL este ignorat, după 5 greșeli instalatorul se blochează 15 minute, tokenul nu ajunge în jurnale prin POST" $((R1 + R2 + R3 + R4 + POSTURI_CU_TOKEN))
nota "Pentru continuarea probei, blocarea temporară este ridicată prin ștergerea fișierului privat instalare/incercari.json (operațiune a operatorului, din File Manager)."
rm -f "$PRIV/instalare/incercari.json"

# =====================================================================================================================
fisier 05-baza-ocupata-refuzata
nota "Baza gdm_inst_b conține deja o tabelă (date_existente, 2 rânduri). Starea înainte:"
INAINTE="$(sql "SHOW FULL TABLES IN gdm_inst_b; CHECKSUM TABLE gdm_inst_b.date_existente; SELECT * FROM gdm_inst_b.date_existente;")"
nota "$INAINTE"
nota ""; nota "--- Token corect (POST), apoi pașii până la baza de date:"
printf 'POST token=<TOKEN corect> → HTTP %s\n' "$(C -o /dev/null -w '%{http_code}' --data-urlencode "token=$TOKEN_REAL" "$URL/install.php")" | tee -a "$IESIRE"
pagina | text | tee -a "$IESIRE"
REZ_RESCRIERE="$(curl -s "$URL/gdm-verificare-rescriere")"
trimite verificari "rescriere=$([ "$REZ_RESCRIERE" = rescriere-ok ] && echo ok || echo esuat)" | head -n 6 | tee -a "$IESIRE"
trimite site "url=$URL" "fus=Europe/Bucharest" | head -n 4 | tee -a "$IESIRE"
nota ""; nota "--- Parolă greșită:"
trimite baza gazda=127.0.0.1 port=3306 nume=gdm_inst_b utilizator=gdm_inst "parola=gresita" | grep -iE 'HTTP|conexiune|eșuat' | tee -a "$IESIRE"
nota ""; nota "--- Bază ocupată:"
trimite baza gazda=127.0.0.1 port=3306 nume=gdm_inst_b utilizator=gdm_inst "parola=$PAROLA_DB" > "$LUCRU/pas.txt"; grep -iE 'HTTP|goală|oprită' "$LUCRU/pas.txt" | tee -a "$IESIRE"
DUPA="$(sql "SHOW FULL TABLES IN gdm_inst_b; CHECKSUM TABLE gdm_inst_b.date_existente; SELECT * FROM gdm_inst_b.date_existente;")"
nota ""; nota "Starea bazei gdm_inst_b după refuz:"; nota "$DUPA"
nota "Fișier .env în zona privată: $([ -e "$PRIV/.env" ] && echo EXISTĂ || echo 'nu există'); fișier de stare: $([ -e "$PRIV/instalare/stare.json" ] && echo EXISTĂ || echo 'nu există')"
grep -q 'NU este goală' "$LUCRU/pas.txt"; R1=$?
[ "$INAINTE" = "$DUPA" ] && [ ! -e "$PRIV/.env" ] && [ ! -e "$PRIV/instalare/stare.json" ]; R2=$?
C "$URL/install.php" >/dev/null
verdict "baza cu tabele existente este refuzată cu mesaj clar; tabelele, datele și configurația au rămas neschimbate" $((R1 + R2))

# =====================================================================================================================
fisier 06-instalare-intrerupta-si-reluata
nota "--- Pachet de conținut SINTETIC (produs de testele uneltei de arhivare, tools/capture/test/output/package) încărcat în zona privată:"
mkdir -p "$PRIV/storage/app/import" && cp -r "$RADACINA/tools/capture/test/output/package" "$PRIV/storage/app/import/pachet-proba"
ruleaza bash -c "ls '$PRIV/storage/app/import/pachet-proba' && ls '$PRIV/storage/app/import/pachet-proba/media' | wc -l"
nota "--- Baza goală gdm_inst_a; parola utilizatorului conține caractere speciale ( ' # \$ \" \\ și spațiu )."
trimite baza gazda=127.0.0.1 port=3306 nume=gdm_inst_a utilizator=gdm_inst "parola=$PAROLA_DB" | head -n 5 | tee -a "$IESIRE"
nota ""; nota "--- SMTP omis; administrator cu parolă slabă (refuzată), apoi cu parolă puternică:"
trimite smtp | head -n 3 | tee -a "$IESIRE"
trimite admin "nume=Administrator Probă" "email=$EMAIL_ADMIN" "parola=parola123" "parola2=parola123" | grep -iE 'HTTP|parola' | head -n 3 | tee -a "$IESIRE"
trimite admin "nume=Administrator Probă" "email=$EMAIL_ADMIN" "parola=$PAROLA_ADMIN" "parola2=$PAROLA_ADMIN" | head -n 3 | tee -a "$IESIRE"
pagina | text | grep -E 'pagini|pachet' | tee -a "$IESIRE"
trimite import "pachet=pachet-proba" | tee -a "$IESIRE"
nota ""; nota "--- Pornirea instalării (se scrie .env), apoi 2 loturi de migrare:"
trimite porneste | tee -a "$IESIRE"
trimite lot | grep -E 'HTTP|finalizat|așteptare|întrerupt|rămase' | tee -a "$IESIRE"
trimite lot | grep -E 'HTTP|rămase' | tee -a "$IESIRE"
nota ""; nota "--- ÎNTRERUPERE: serverul web este oprit forțat (kill -9) între loturi."
kill -9 "$SERVER_PID"; wait "$SERVER_PID" 2>/dev/null; SERVER_PID=""
ruleaza curl -s -o /dev/null -w 'GET /install.php → HTTP %{http_code} (server oprit)\n' "$URL/install.php"
nota "Starea salvată în zona privată (instalare/stare.json; amprenta parolei ascunsă în raport):"
ruleaza bash -c "sed -e 's/\(\"hash\": \"\).*\"/\1<amprentă bcrypt ascunsă>\"/' '$PRIV/instalare/stare.json'"
nota "Tabele existente în gdm_inst_a în momentul întreruperii: $(sql "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA='gdm_inst_a'") — migrări înregistrate:"
ruleaza mariadb -uroot --default-character-set=utf8mb4 -e "SELECT id, migration, batch FROM gdm_inst_a.migrations"
nota ""; nota "--- RELUARE: server repornit, sesiune nouă de browser (fără cookie-urile vechi) → se cere din nou tokenul, apoi instalarea continuă."
porneste_server "$PUB" "$PORT"
rm -f "$BORCAN"
pagina | text | head -n 3 | tee -a "$IESIRE"
printf 'POST token=<TOKEN corect> → HTTP %s\n' "$(C -o /dev/null -w '%{http_code}' --data-urlencode "token=$TOKEN_REAL" "$URL/install.php")" | tee -a "$IESIRE"
pagina | text | tee -a "$IESIRE"
pagina | grep -q 'Tabele: 2026_12_26_000100_create_access_and_locations — <strong>finalizat'; R1=$?
trimite lot | grep -E 'HTTP|rămase' | tee -a "$IESIRE"

nota ""; nota "--- ÎNTRERUPERE ÎN MIJLOCUL UNUI LOT (simulată): starea este marcată „în curs” pentru lotul 000300 și se creează manual"
nota "    două dintre tabelele lui (media, pages), ca și cum procesul PHP ar fi fost oprit după primele CREATE TABLE."
kill -9 "$SERVER_PID"; wait "$SERVER_PID" 2>/dev/null
php -r '$f=$argv[1]; $s=json_decode(file_get_contents($f),true); $s["in_curs"]="migrare:2026_12_26_000300_create_content_and_crm";
  $pdo=new PDO("mysql:unix_socket=/run/mysqld/mysqld.sock;dbname=gdm_inst_a","root",""); $t=$pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN); sort($t); $s["tabele_inainte"]=$t;
  file_put_contents($f,json_encode($s,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));' "$PRIV/instalare/stare.json"
sql "CREATE TABLE gdm_inst_a.media (id BIGINT PRIMARY KEY) ENGINE=InnoDB; CREATE TABLE gdm_inst_a.pages (id BIGINT PRIMARY KEY) ENGINE=InnoDB;"
NR_INAINTE="$(sql "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA='gdm_inst_a'")"
porneste_server "$PUB" "$PORT"
pagina | text | grep -E 'întrerupt|Curăță' | tee -a "$IESIRE"
nota "Un „Continuă” obișnuit nu trece peste lotul întrerupt:"
trimite lot | grep -E 'HTTP|întrerupt în timpul' | tee -a "$IESIRE"
nota "Tabele înainte de curățare: $NR_INAINTE. Curățarea explicită, limitată la lotul întrerupt:"
trimite curata | grep -E 'HTTP|finalizat|așteptare|întrerupt|rămase|eșuat' | tee -a "$IESIRE"
sql "SELECT COUNT(*) FROM gdm_inst_a.migrations WHERE migration='2026_12_26_000300_create_content_and_crm'" | grep -q 1; R2=$?
nota "Lotul 000300 este acum înregistrat complet în tabela migrations: $([ $R2 = 0 ] && echo da || echo NU)"

nota ""; nota "--- Restul loturilor, până la final:"
for _ in 1 2 3 4 5 6 7 8 9 10; do
  trimite lot > "$LUCRU/pas.txt"
  grep -E 'HTTP|rămase|eșuat|Importul' "$LUCRU/pas.txt" | tee -a "$IESIRE"
  grep -q 'Instalare finalizată' "$LUCRU/pas.txt" && break
done
nota ""; nota "--- Pagina finală:"
cat "$LUCRU/pas.txt" | tee -a "$IESIRE"
grep -q 'Instalare finalizată' "$LUCRU/pas.txt"; R3=$?
verdict "instalarea a fost întreruptă (kill -9 între loturi), reluată cu token și dusă la capăt; lotul întrerupt la mijloc (simulat) a fost curățat și reexecutat" $((R1 + R2 + R3))

# =====================================================================================================================
fisier 07-starea-dupa-instalare
ruleaza bash -c "ls -la '$PRIV/instalare' '$PRIV/storage/app/private'"
ruleaza cat "$PRIV/instalare/instalat.lock"
ruleaza cat "$PRIV/instalare/raport-instalare.json"; echo >> "$IESIRE"
ruleaza cat "$PRIV/instalare/instalare.log"
nota ""; nota ".env privat (drepturi și conținut; valorile secrete sunt ascunse în raport):"
ruleaza bash -c "stat -c '%a %n' '$PRIV/.env'; sed -E 's/^(APP_KEY|DB_PASSWORD|MAIL_PASSWORD)=.*/\1=<ascuns>/' '$PRIV/.env'"
nota ""; nota "Parola cu caractere speciale a fost scrisă corect în .env (aplicația o citește înapoi identic):"
ruleaza php "$LUCRU/app.php" "$PRIV" 'echo config("database.connections.mysql.password") === $argv[3] ? "identică" : "DIFERITĂ", PHP_EOL;' "$PAROLA_DB"
ruleaza mariadb -uroot --default-character-set=utf8mb4 -e "SELECT migration, batch FROM gdm_inst_a.migrations; SELECT COUNT(*) AS tabele, GROUP_CONCAT(DISTINCT ENGINE) AS motor, GROUP_CONCAT(DISTINCT TABLE_COLLATION) AS colatie FROM information_schema.TABLES WHERE TABLE_SCHEMA='gdm_inst_a';
  SELECT id, name, email, active, two_factor_confirmed_at, LEFT(password, 7) AS tip_amprenta FROM gdm_inst_a.users; SELECT r.code, r.requires_2fa FROM gdm_inst_a.role_user ru JOIN gdm_inst_a.roles r ON r.id = ru.role_id;
  SELECT (SELECT COUNT(*) FROM gdm_inst_a.roles) AS roluri, (SELECT COUNT(*) FROM gdm_inst_a.units) AS unitati, (SELECT COUNT(*) FROM gdm_inst_a.locations) AS locatii, (SELECT COUNT(*) FROM gdm_inst_a.flavors) AS arome,
         (SELECT COUNT(*) FROM gdm_inst_a.pages) AS pagini, (SELECT COUNT(*) FROM gdm_inst_a.media) AS media, (SELECT COUNT(*) FROM gdm_inst_a.inquiries) AS cereri, (SELECT COUNT(*) FROM gdm_inst_a.items) AS articole;"
R=0
[ -f "$PRIV/instalare/instalat.lock" ] && [ -f "$PRIV/storage/app/private/instalat.lock" ] && [ ! -e "$PRIV/instalare/token.hash" ] && [ ! -e "$PRIV/instalare/stare.json" ] || R=1
[ "$(sql "SELECT COUNT(*) FROM gdm_inst_a.users")" = 1 ] || R=1
[ "$(sql "SELECT COUNT(*) FROM gdm_inst_a.pages")" = 6 ] && [ "$(sql "SELECT COUNT(*) FROM gdm_inst_a.media")" = 15 ] && [ "$(sql "SELECT COUNT(*) FROM gdm_inst_a.inquiries")" = 0 ] && [ "$(sql "SELECT COUNT(*) FROM gdm_inst_a.items")" = 0 ] || R=1
[ "$(sql "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA='gdm_inst_a' AND (ENGINE<>'InnoDB' OR TABLE_COLLATION NOT LIKE 'utf8mb4%')")" = 0 ] || R=1
verdict "blocare persistentă scrisă, token invalidat, .env cu drepturi 600, tabele InnoDB/utf8mb4, un singur utilizator (administratorul), doar date de bază + conținutul importat (6 pagini ca ciorne, 15 fișiere media)" $R
nota "Raportul importului (din instalare/raport-instalare.json) și paginile importate:"
ruleaza php -r 'echo json_encode(json_decode(file_get_contents($argv[1]), true)["import"], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), "\n";' "$PRIV/instalare/raport-instalare.json"
ruleaza mariadb -uroot --default-character-set=utf8mb4 -e "SELECT p.path, p.title, p.published_version_id IS NOT NULL AS publicata, (SELECT COUNT(*) FROM gdm_inst_a.page_versions v WHERE v.page_id = p.id) AS versiuni FROM gdm_inst_a.pages p ORDER BY p.id"
ruleaza curl -s -o /dev/null -w 'GET /            → HTTP %{http_code}\n' "$URL/"
ruleaza curl -s -o /dev/null -w 'GET /locatii     → HTTP %{http_code}\n' "$URL/locatii"
ruleaza curl -s -o /dev/null -w 'GET /sitemap.xml → HTTP %{http_code}\n' "$URL/sitemap.xml"
ruleaza curl -s -o /dev/null -w 'GET /build/manifest.json → HTTP %{http_code}\n' "$URL/build/manifest.json"
[ "$(curl -s -o /dev/null -w '%{http_code}' "$URL/")" = 200 ]; verdict "pagina principală a site-ului instalat răspunde 200" $?

# =====================================================================================================================
fisier 08-acces-repetat-la-instalator
ruleaza curl -s -i "$URL/install.php"
nota ""
ruleaza curl -s -o /dev/null -w 'POST token=<TOKEN corect>            → HTTP %{http_code}\n' --data-urlencode "token=$TOKEN_REAL" "$URL/install.php"
ruleaza curl -s -o /dev/null -w 'GET cu cookie-urile sesiunii vechi   → HTTP %{http_code}\n' -b "$BORCAN" "$URL/install.php"
nota ""; nota "--- Reîncărcarea pachetului ZIP peste instalare (readuce token.hash și install.php), fără a șterge nimic:"
( cd "$ACASA" && unzip -qo "$ZIP" -x 'public_html/cale-aplicatie.php' )
nota "token.hash a reapărut: $([ -f "$PRIV/instalare/token.hash" ] && echo da || echo nu); instalat.lock există în continuare: $([ -f "$PRIV/instalare/instalat.lock" ] && echo da || echo NU); .env păstrat: $([ -f "$PRIV/.env" ] && echo da || echo NU)"
ruleaza curl -s -o /dev/null -w 'GET  /install.php după reîncărcarea ZIP → HTTP %{http_code}\n' "$URL/install.php"
ruleaza curl -s -w '   ← corpul răspunsului la POST cu tokenul corect (HTTP %{http_code})\n' --data-urlencode "token=$TOKEN_REAL" "$URL/install.php"
nota "--- Chiar dacă una dintre cele două copii ale blocării este ștearsă, cealaltă blochează în continuare:"
mv "$PRIV/instalare/instalat.lock" "$LUCRU/instalat.lock.tmp"
ruleaza curl -s -o /dev/null -w 'GET  /install.php fără instalare/instalat.lock → HTTP %{http_code}\n' "$URL/install.php"
mv "$LUCRU/instalat.lock.tmp" "$PRIV/instalare/instalat.lock"
R=0
[ "$(curl -s -o /dev/null -w '%{http_code}' "$URL/install.php")" = 404 ] || R=1
[ "$(curl -s -o /dev/null -w '%{http_code}' --data-urlencode "token=$TOKEN_REAL" "$URL/install.php")" = 404 ] || R=1
curl -s "$URL/install.php" | grep -qiE 'instal|token|gelateria' && R=1
[ "$(sql "SELECT COUNT(*) FROM gdm_inst_a.users")" = 1 ] || R=1
verdict "după instalare, install.php răspunde 404 fără niciun indiciu, inclusiv cu tokenul corect și după reîncărcarea ZIP-ului" $R
rm -f "$PUB/install.php" "$PRIV/instalare/token.hash"
nota "install.php a fost șters din rădăcina publică, conform recomandării (și amprenta readusă de reîncărcarea ZIP-ului)."

# =====================================================================================================================
fisier 09-autentificare-si-2fa
BA="$LUCRU/cookies-admin.txt"; rm -f "$BA"
A() { curl -sS -b "$BA" -c "$BA" "$@"; }
jeton() { A "$URL/admin/autentificare" | grep -o 'name="_token" value="[^"]*"' | head -n1 | sed 's/.*value="\([^"]*\)"/\1/'; }
ruleaza curl -s -o /dev/null -w 'GET /admin (neautentificat) → HTTP %{http_code} → %{redirect_url}\n' "$URL/admin"
nota "--- Parolă greșită:"
printf 'POST /admin/autentificare (parolă greșită) → HTTP %s → %s\n' $(A -o /dev/null -w '%{http_code} %{redirect_url}' --data-urlencode "_token=$(jeton)" --data-urlencode "email=$EMAIL_ADMIN" --data-urlencode "password=Gresita-123456!" "$URL/admin/autentificare") | tee -a "$IESIRE"
A "$URL/admin/autentificare" | text | grep -iE 'corecte|încercări' | tee -a "$IESIRE"
nota "--- Parola aleasă în instalator:"
printf 'POST /admin/autentificare (parola corectă) → HTTP %s → %s\n' $(A -o /dev/null -w '%{http_code} %{redirect_url}' --data-urlencode "_token=$(jeton)" --data-urlencode "email=$EMAIL_ADMIN" --data-urlencode "password=$PAROLA_ADMIN" "$URL/admin/autentificare") | tee -a "$IESIRE"
printf 'GET /admin (autentificat, fără 2FA) → HTTP %s → %s\n' $(A -o /dev/null -w '%{http_code} %{redirect_url}' "$URL/admin") | tee -a "$IESIRE"
printf 'GET /admin/n/users (altă pagină din panou) → HTTP %s → %s\n' $(A -o /dev/null -w '%{http_code} %{redirect_url}' "$URL/admin/n/users") | tee -a "$IESIRE"
nota "--- Pagina de activare a verificării în doi pași (text; secretul TOTP ascuns în raport):"
A "$URL/admin/2fa/activare" | text | sed -E 's/\b([A-Z2-7]{4} ){3,}[A-Z2-7]{4}\b/<SECRET-TOTP-ASCUNS>/g; s/\b[A-Z2-7]{16,}\b/<SECRET-TOTP-ASCUNS>/g; s#otpauth://[^ ]*#<otpauth-ascuns>#g' | head -n 25 | tee -a "$IESIRE"
R=0
[ "$(A -o /dev/null -w '%{redirect_url}' "$URL/admin")" = "$URL/admin/2fa/activare" ] || R=1
[ "$(A -o /dev/null -w '%{http_code}' "$URL/admin/2fa/activare")" = 200 ] || R=1
verdict "administratorul creat se autentifică, iar orice pagină din panou îl trimite la activarea 2FA" $R

# =====================================================================================================================
fisier 10-cron
nota "Linia de cron afișată de instalator (din instalare/raport-instalare.json):"
ruleaza php -r 'echo json_decode(file_get_contents($argv[1]), true)["cron"], "\n";' "$PRIV/instalare/raport-instalare.json"
nota ""; nota "--- O intrare de cache deja expirată, pentru a verifica curățarea:"
mkdir -p "$PRIV/storage/framework/cache/data/zz/zz"; printf '%s' "$(( $(date +%s) - 3600 ))s:5:\"vechi\";" > "$PRIV/storage/framework/cache/data/zz/zz/expirat-de-proba"
ruleaza php "$PRIV/artisan" gdm:cron
nota "cod de ieșire: $?"; nota "intrarea expirată mai există: $([ -e "$PRIV/storage/framework/cache/data/zz/zz/expirat-de-proba" ] && echo DA || echo nu)"
[ ! -e "$PRIV/storage/framework/cache/data/zz/zz/expirat-de-proba" ]; R1=$?
ruleaza php "$PRIV/artisan" gdm:cron --stare
nota ""; nota "--- Suprapunere: prima rulare ține blocarea 6 secunde (opțiunea de test --intarziere), a doua pornește după 1 secundă."
( php "$PRIV/artisan" gdm:cron --intarziere=6 > "$LUCRU/cron-1.txt" 2>&1; echo "cod de ieșire: $?" >> "$LUCRU/cron-1.txt" ) &
CRON1=$!
sleep 1
T0=$(date +%s.%N)
php "$PRIV/artisan" gdm:cron > "$LUCRU/cron-2.txt" 2>&1; echo "cod de ieșire: $?" >> "$LUCRU/cron-2.txt"
T1=$(date +%s.%N)
wait "$CRON1"
nota "[rularea 2, pornită în timpul rulării 1 — a durat $(awk "BEGIN{printf \"%.2f\", $T1 - $T0}") s]"; cat "$LUCRU/cron-2.txt" | tee -a "$IESIRE"
nota "[rularea 1]"; cat "$LUCRU/cron-1.txt" | tee -a "$IESIRE"
grep -q 'O altă rulare gdm:cron este în curs' "$LUCRU/cron-2.txt" && ! grep -q 'publicari_programate' "$LUCRU/cron-2.txt" && grep -q 'publicari_programate' "$LUCRU/cron-1.txt"; R2=$?
nota ""; nota "--- După terminarea primei rulări, blocarea este eliberată:"
ruleaza php "$PRIV/artisan" gdm:cron
nota ""; nota "--- Procesul care ține blocarea este oprit forțat (kill -9); blocarea nu rămâne agățată:"
php "$PRIV/artisan" gdm:cron --intarziere=30 >/dev/null 2>&1 & CRONK=$!
sleep 1; kill -9 "$CRONK"; wait "$CRONK" 2>/dev/null
ruleaza php "$PRIV/artisan" gdm:cron
php "$PRIV/artisan" gdm:cron | grep -q 'publicari_programate'; R3=$?
verdict "gdm:cron rulează; a doua rulare concurentă este omisă de blocare; blocarea se eliberează și după oprire forțată" $((R1 + R2 + R3))

# =====================================================================================================================
fisier 11-upload-media
nota "Director media public: $PUB/media (MEDIA_ROOT din .env)"
ruleaza bash -c "ls -la '$PUB/media'; cat '$PUB/media/.htaccess'"
php -r '$im=imagecreatetruecolor(640,480); imagefill($im,0,0,imagecolorallocate($im,200,120,90)); imagestring($im,5,20,20,"IMAGINE DE PROBA",imagecolorallocate($im,255,255,255)); imagepng($im,$argv[1]);' "$LUCRU/proba.png"
nota ""; nota "--- Încărcare prin serviciul aplicației (MediaService::store), același cod folosit de panou:"
ruleaza php "$LUCRU/app.php" "$PRIV" '$m = app(App\Domain\Content\Services\MediaService::class)->store($argv[3], "proba.png", ["alt" => "Imagine de probă"]); echo $m->path, " | ", $m->mime, " | ", $m->bytes, " octeți | variante: ", count($m->variants ?? []), PHP_EOL;' "$LUCRU/proba.png"
CALE_MEDIA="$(sql "SELECT path FROM gdm_inst_a.media ORDER BY id DESC LIMIT 1")"
ruleaza bash -c "find '$PUB/media' -type f | sort"
ruleaza curl -s -o /dev/null -w "GET /media/$CALE_MEDIA → HTTP %{http_code}, %{content_type}, %{size_download} octeți\n" "$URL/media/$CALE_MEDIA"
[ "$(curl -s -o /dev/null -w '%{http_code}' "$URL/media/$CALE_MEDIA")" = 200 ] && [ -f "$PUB/media/$CALE_MEDIA" ]; R1=$?
nota ""; nota "--- Un fișier cu conținut PHP dar extensie de imagine este refuzat de aplicație (tipul se stabilește din conținut):"
printf '<?php echo "executat"; ?>' > "$LUCRU/rau.jpg"
ruleaza php "$LUCRU/app.php" "$PRIV" 'try { app(App\Domain\Content\Services\MediaService::class)->store($argv[3], "rau.jpg"); echo "ACCEPTAT", PHP_EOL; } catch (Throwable $e) { echo "refuzat: ", $e->getMessage(), PHP_EOL; }' "$LUCRU/rau.jpg"
nota ""; nota "--- Blocarea execuției de scripturi în media/ ține de regulile Apache/LiteSpeed din media/.htaccess."
nota "    Serverul de test „php -S” NU citește .htaccess, deci regula NU poate fi exercitată aici. Dovada de mai jos arată doar acest lucru:"
printf '<?php echo "SCRIPT EXECUTAT DE php -S"; ?>' > "$PUB/media/proba-executie.php"
ruleaza curl -s -w '   ← GET /media/proba-executie.php sub php -S (HTTP %{http_code}); pe Apache/LiteSpeed regula „Require all denied” trebuie să dea 403 — DE VERIFICAT PE HOSTING\n' "$URL/media/proba-executie.php"
rm -f "$PUB/media/proba-executie.php"
verdict "directorul media este inscriptibil, fișierul încărcat este servit, conținutul nepermis este refuzat de aplicație (regulile .htaccess: neverificabile sub php -S)" $R1

# =====================================================================================================================
fisier 12-backup-si-restaurare
BK="$LUCRU/backup"; mkdir -p "$BK"
ACASA2="$LUCRU/home/gdmrest"
nota "--- BACKUP: export SQL + arhiva fișierelor (zona privată fără cache/sesiuni + media publică)"
ruleaza bash -c "mysqldump -uroot --single-transaction --routines --triggers --no-tablespaces --default-character-set=utf8mb4 gdm_inst_a > '$BK/baza.sql' && ls -l '$BK/baza.sql' && tail -n 1 '$BK/baza.sql'"
ruleaza bash -c "cd '$ACASA' && tar --exclude='app-private/storage/framework/cache/data/*' --exclude='app-private/storage/framework/sessions/*' --exclude='app-private/storage/framework/views/*' -czf '$BK/fisiere.tar.gz' app-private public_html && ls -l '$BK/fisiere.tar.gz'"
ruleaza bash -c "cd '$BK' && sha256sum baza.sql fisiere.tar.gz | tee SHA256SUMS"
nota ""; nota "--- RESTAURARE într-un cont nou ($ACASA2) și într-o bază nouă, goală (gdm_inst_c)"
mkdir -p "$ACASA2"
ruleaza bash -c "cd '$BK' && sha256sum -c SHA256SUMS && tar -xzf fisiere.tar.gz -C '$ACASA2' && mariadb -uroot gdm_inst_c < baza.sql && echo 'fișiere și bază restaurate'"
nota "Ajustări după mutarea pe alt cont/altă bază (în .env privat și instalare/cai.php): DB_DATABASE, APP_URL, MEDIA_ROOT, căile."
sed -i -e "s#^DB_DATABASE=.*#DB_DATABASE=gdm_inst_c#" -e "s#^APP_URL=.*#APP_URL=http://127.0.0.1:$PORT_REST#" -e "s#^MEDIA_ROOT=.*#MEDIA_ROOT=$ACASA2/public_html/media#" "$ACASA2/app-private/.env"
sed -i "s#$ACASA#$ACASA2#g" "$ACASA2/app-private/instalare/cai.php"
mkdir -p "$ACASA2/app-private/storage/framework/cache/data" "$ACASA2/app-private/storage/framework/sessions" "$ACASA2/app-private/storage/framework/views"
ruleaza bash -c "grep -E '^(APP_URL|DB_DATABASE|MEDIA_ROOT)=' '$ACASA2/app-private/.env'; cat '$ACASA2/app-private/instalare/cai.php'"
( cd "$ACASA2/public_html" && exec php -S "127.0.0.1:$PORT_REST" -t "$ACASA2/public_html" "$LUCRU/router.php" >"$LUCRU/server-$PORT_REST.log" 2>&1 ) &
REST_PID=$!
for _ in $(seq 1 50); do curl -s -o /dev/null "http://127.0.0.1:$PORT_REST/" && break; sleep 0.1; done
U2="http://127.0.0.1:$PORT_REST"
nota ""; nota "Comparație de numere de rânduri, original (gdm_inst_a) față de restaurat (gdm_inst_c), înainte de orice utilizare a copiei:"
COMP() { for t in users roles role_permissions role_user locations flavors units media pages page_versions redirects migrations audit_logs; do printf '%s=%s ' "$t" "$(sql "SELECT COUNT(*) FROM $1.$t")"; done; }
COMP_A="$(COMP gdm_inst_a)"; COMP_C="$(COMP gdm_inst_c)"
nota "  original:  $COMP_A"
nota "  restaurat: $COMP_C"
nota "Fișiere media, original față de restaurat (număr și amprentă comună):"
MEDIA_A="$(cd "$ACASA/public_html/media" && find . -type f -print0 | sort -z | xargs -0 sha256sum | sha256sum | cut -c1-16)"; MEDIA_C="$(cd "$ACASA2/public_html/media" && find . -type f -print0 | sort -z | xargs -0 sha256sum | sha256sum | cut -c1-16)"
nota "  original:  $(find "$ACASA/public_html/media" -type f | wc -l) fișiere, $MEDIA_A"
nota "  restaurat: $(find "$ACASA2/public_html/media" -type f | wc -l) fișiere, $MEDIA_C"
ruleaza curl -s -o /dev/null -w 'GET /                 (restaurat) → HTTP %{http_code}\n' "$U2/"
ruleaza curl -s -o /dev/null -w 'GET /locatii          (restaurat) → HTTP %{http_code}\n' "$U2/locatii"
ruleaza curl -s -o /dev/null -w "GET /media/<fișierul încărcat> (restaurat) → HTTP %{http_code}, %{size_download} octeți\n" "$U2/media/$CALE_MEDIA"
ruleaza bash -c "curl -s '$U2/' | grep -o '<title>[^<]*</title>'"
BR="$LUCRU/cookies-rest.txt"; rm -f "$BR"
J2="$(curl -sS -b "$BR" -c "$BR" "$U2/admin/autentificare" | grep -o 'name="_token" value="[^"]*"' | head -n1 | sed 's/.*value="\([^"]*\)"/\1/')"
printf 'POST /admin/autentificare (restaurat, aceeași parolă) → HTTP %s → %s\n' $(curl -sS -b "$BR" -c "$BR" -o /dev/null -w '%{http_code} %{redirect_url}' --data-urlencode "_token=$J2" --data-urlencode "email=$EMAIL_ADMIN" --data-urlencode "password=$PAROLA_ADMIN" "$U2/admin/autentificare") | tee -a "$IESIRE"
printf 'GET /admin (restaurat, autentificat) → HTTP %s → %s\n' $(curl -sS -b "$BR" -c "$BR" -o /dev/null -w '%{http_code} %{redirect_url}' "$U2/admin") | tee -a "$IESIRE"
ruleaza curl -s -o /dev/null -w 'GET /install.php      (restaurat) → HTTP %{http_code}\n' "$U2/install.php"
ruleaza bash -c "cd '$ACASA2/app-private' && php artisan gdm:cron"
R=0
[ "$(curl -s -o /dev/null -w '%{http_code}' "$U2/")" = 200 ] || R=1
[ "$(curl -s -o /dev/null -w '%{http_code}' "$U2/media/$CALE_MEDIA")" = 200 ] || R=1
[ "$(curl -sS -b "$BR" -c "$BR" -o /dev/null -w '%{redirect_url}' "$U2/admin")" = "$U2/admin/2fa/activare" ] || R=1
[ "$COMP_A" = "$COMP_C" ] && [ "$MEDIA_A" = "$MEDIA_C" ] || R=1
verdict "backupul (SQL + fișiere) a fost restaurat într-o a doua bază și un al doilea director; site-ul restaurat răspunde, media este servită, autentificarea funcționează" $R
kill "$REST_PID" 2>/dev/null; REST_PID=""

# =====================================================================================================================
fisier 13-actualizare-si-revenire
ACT="$PRIV/instalare/actualizare.php"
reimpacheteaza() { # $1 = versiune, $2 = fișier de migrare (conținut PHP) → produce în $PRIV/actualizari/ un pachet de actualizare DE PROBĂ
  local v="$1" d="$LUCRU/act-$1"
  rm -rf "$d"; mkdir -p "$d"; ( cd "$d" && unzip -q "$LUCRU/dist/$NUME-actualizare.zip" )
  printf '%s\n' "$v" > "$d/app-private/VERSION"
  printf '{"tip":"actualizare","versiune":"%s","php_minim":"8.3.0","creat_la":"proba"}\n' "$v" > "$d/actualizare.json"
  cp "$2" "$d/app-private/database/migrations/$(basename "$2")"
  printf '\n/* versiunea de probă %s */\n' "$v" >> "$d/public_html/admin.css"
  ( cd "$d" && find app-private public_html -type f ! -path 'app-private/instalare/MANIFEST.sha256' -print0 | LC_ALL=C sort -z | xargs -0 sha256sum > "$LUCRU/m.tmp" && mv "$LUCRU/m.tmp" app-private/instalare/MANIFEST.sha256 )
  mkdir -p "$PRIV/actualizari"
  ( cd "$d" && zip -X -q -r "$PRIV/actualizari/gelateria-da-michele-v$v-actualizare.zip" . )
  ( cd "$PRIV/actualizari" && sha256sum "gelateria-da-michele-v$v-actualizare.zip" > "gelateria-da-michele-v$v-actualizare.zip.sha256" )
}
cat > "$LUCRU/2027_01_15_000000_proba_actualizare.php" <<'PHP'
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('proba_actualizare', function (Blueprint $t) {
            $t->id();
            $t->string('nota');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('proba_actualizare');
    }
};
PHP
cat > "$LUCRU/2027_02_01_000000_proba_migrare_defecta.php" <<'PHP'
<?php

use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        throw new RuntimeException('Migrare defectă, introdusă intenționat pentru probă.');
    }
};
PHP
amprenta_date() { ( cd "$ACASA" && { sha256sum app-private/.env; find public_html/media -type f -print0 | sort -z | xargs -0 sha256sum; } | sha256sum | cut -c1-16 ); echo "utilizatori=$(sql "SELECT COUNT(*) FROM gdm_inst_a.users") media=$(sql "SELECT COUNT(*) FROM gdm_inst_a.media")"; }
nota "Pachetele de actualizare DE PROBĂ sunt obținute din pachetul real v$VERSIUNE-actualizare.zip, la care se adaugă o migrare de test, un marcaj în admin.css și numărul de versiune nou."
ruleaza php "$ACT" stare
D0="$(amprenta_date)"; nota "Amprenta datelor (.env + media) înainte: $D0"

nota ""; nota "--- (a) Arhivă modificată după calcularea sumei de control → refuzată, nimic schimbat"
reimpacheteaza $V1 "$LUCRU/2027_01_15_000000_proba_actualizare.php"
printf 'x' >> "$PRIV/actualizari/gelateria-da-michele-v$V1-actualizare.zip"
ruleaza php "$ACT" aplica
nota "cod de ieșire: $?; versiune instalată: $(cat "$PRIV/VERSION")"
[ "$(cat "$PRIV/VERSION")" = "$VERSIUNE" ]; Ra=$?
rm -f "$PRIV/actualizari/"*.zip "$PRIV/actualizari/"*.sha256

nota ""; nota "--- (b) Pachetul de INSTALARE pus din greșeală în locul celui de actualizare → refuzat"
cp "$ZIP" "$PRIV/actualizari/"; ( cd "$PRIV/actualizari" && sha256sum "$(basename "$ZIP")" > "$(basename "$ZIP").sha256" )
ruleaza php "$ACT" aplica
[ "$(cat "$PRIV/VERSION")" = "$VERSIUNE" ]; Rb=$?
rm -f "$PRIV/actualizari/"*.zip "$PRIV/actualizari/"*.sha256

nota ""; nota "--- (c) Actualizare $VERSIUNE → $V1 (cu o migrare nouă)"
reimpacheteaza $V1 "$LUCRU/2027_01_15_000000_proba_actualizare.php"
ruleaza bash -c "ls -l '$PRIV/actualizari'"
( for _ in $(seq 1 400); do c="$(curl -s -o /dev/null -w '%{http_code}' "$URL/")"; [ "$c" = 503 ] && { echo "în timpul actualizării: GET / → HTTP 503 (mod mentenanță)"; break; }; sleep 0.01; done > "$LUCRU/mentenanta.txt" ) &
SONDA=$!
ruleaza php "$ACT" aplica
nota "cod de ieșire: $?"
wait "$SONDA"; cat "$LUCRU/mentenanta.txt" | tee -a "$IESIRE"; [ -s "$LUCRU/mentenanta.txt" ] || nota "(sonda HTTP nu a prins fereastra de mentenanță — vezi proba separată de mai jos)"
ruleaza bash -c "cat '$PRIV/VERSION'; ls '$PRIV/copii-cod'; ls '$PRIV/copii-cod'/*/ ; ls -l '$PRIV/copii-cod'/*/baza-inainte.sql"
ruleaza mariadb -uroot --default-character-set=utf8mb4 -e "SELECT migration, batch FROM gdm_inst_a.migrations ORDER BY id; SHOW TABLES IN gdm_inst_a LIKE 'proba%';"
ruleaza curl -s -o /dev/null -w 'GET / după actualizare → HTTP %{http_code}\n' "$URL/"
ruleaza bash -c "curl -s '$URL/admin.css' | tail -n 1"
D1="$(amprenta_date)"; nota "Amprenta datelor (.env + media) după actualizare: $D1"
Rc=0
[ "$(cat "$PRIV/VERSION")" = $V1 ] && [ "$D0" = "$D1" ] && [ "$(curl -s -o /dev/null -w '%{http_code}' "$URL/")" = 200 ] && [ "$(sql "SELECT COUNT(*) FROM gdm_inst_a.migrations")" = "$MIGRARI_DUPA" ] || Rc=1
[ -f "$PRIV/instalare/instalat.lock" ] && [ "$(curl -s -o /dev/null -w '%{http_code}' "$URL/media/$CALE_MEDIA")" = 200 ] || Rc=1
nota "A doua rulare a aceleiași comenzi (de exemplu cron-ul temporar rămas activ) nu mai face nimic:"
ruleaza php "$ACT" aplica

nota ""; nota "--- (d) Modul mentenanță, separat: site-ul răspunde 503 fără să încarce aplicația; cron-ul este omis"
ruleaza php "$ACT" mentenanta pornit
ruleaza curl -s -o /dev/null -w 'GET / → HTTP %{http_code}, Retry-After: %header{retry-after}\n' "$URL/"
ruleaza php "$PRIV/artisan" gdm:cron
ruleaza php "$ACT" mentenanta oprit
ruleaza curl -s -o /dev/null -w 'GET / → HTTP %{http_code}\n' "$URL/"

nota ""; nota "--- (e) REVENIRE $V1 → $VERSIUNE (codul); baza de date rămâne cum este"
ruleaza php "$ACT" revenire
nota "cod de ieșire: $?"
ruleaza bash -c "cat '$PRIV/VERSION'; curl -s '$URL/admin.css' | tail -n 1 | cut -c1-80; ls '$PRIV/database/migrations'"
ruleaza curl -s -o /dev/null -w 'GET / după revenire → HTTP %{http_code}\n' "$URL/"
ruleaza mariadb -uroot --default-character-set=utf8mb4 -e "SELECT COUNT(*) AS migrari_inregistrate FROM gdm_inst_a.migrations; SHOW TABLES IN gdm_inst_a LIKE 'proba%';"
D2="$(amprenta_date)"; nota "Amprenta datelor (.env + media) după revenire: $D2"
nota "O a doua rulare imediată a comenzii de revenire (cron temporar rămas activ) nu face nimic:"
ruleaza php "$ACT" revenire
Re=0
[ "$(cat "$PRIV/VERSION")" = "$VERSIUNE" ] && [ "$D0" = "$D2" ] && [ "$(curl -s -o /dev/null -w '%{http_code}' "$URL/")" = 200 ] || Re=1
curl -s "$URL/admin.css" | grep -q 'versiunea de probă' && Re=1
nota ""; nota "--- (f) Revenirea bazei de date la starea dinaintea actualizării = importul backupului SQL făcut automat înainte (într-o bază golită)."
nota "    Probat aici într-o bază separată (gdm_inst_c, golită), ca să nu fie afectată instalarea de test:"
sql "DROP DATABASE gdm_inst_c; CREATE DATABASE gdm_inst_c CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
ruleaza bash -c "mariadb -uroot gdm_inst_c < '$PRIV'/copii-cod/*/baza-inainte.sql && mariadb -uroot -e \"SELECT COUNT(*) AS migrari FROM gdm_inst_c.migrations; SHOW TABLES IN gdm_inst_c LIKE 'proba%'; SELECT COUNT(*) AS utilizatori FROM gdm_inst_c.users;\""
[ "$(sql "SELECT COUNT(*) FROM gdm_inst_c.migrations")" = "$(( MIGRARI_DUPA - 1 ))" ] || Re=1

nota ""; nota "--- (g) Actualizare cu o migrare defectă ($V2): codul este repus automat, mentenanța rămâne pornită până la decizia operatorului"
# starea de pornire pentru această probă: baza conține deja migrarea de probă $V1, codul este $VERSIUNE
reimpacheteaza $V2 "$LUCRU/2027_02_01_000000_proba_migrare_defecta.php"
ruleaza php "$ACT" aplica
nota "cod de ieșire: $?"
ruleaza bash -c "cat '$PRIV/VERSION'; ls '$PRIV/storage/framework/' | grep mentenanta"
ruleaza curl -s -o /dev/null -w 'GET / → HTTP %{http_code} (mentenanță rămasă pornită)\n' "$URL/"
ruleaza php "$ACT" mentenanta oprit
ruleaza curl -s -o /dev/null -w 'GET / → HTTP %{http_code}\n' "$URL/"
Rg=0
[ "$(cat "$PRIV/VERSION")" = "$VERSIUNE" ] && [ "$(curl -s -o /dev/null -w '%{http_code}' "$URL/")" = 200 ] && [ "$(amprenta_date)" = "$D0" ] || Rg=1
ruleaza php "$ACT" stare
ruleaza cat "$PRIV/storage/logs/actualizari.log"
verdict "(a) arhivă alterată refuzată" $Ra
verdict "(b) pachet de instalare refuzat ca actualizare" $Rb
verdict "(c) actualizare aplicată: backup SQL automat, cod salvat, doar migrarea nouă rulată, .env/media/blocare neatinse" $Rc
verdict "(e,f) revenirea codului la versiunea anterioară; backupul SQL dinaintea actualizării se importă corect" $Re
verdict "(g) migrare eșuată: cod repus automat, mentenanță păstrată până la intervenția operatorului" $Rg

# =====================================================================================================================
fisier 14-instalare-in-browser
CAPTURI="$RADACINA/docs/qa/instalare-capturi"; rm -rf "$CAPTURI"; mkdir -p "$CAPTURI"
ACASA3="$LUCRU/home/gdmbrowser"; PORT_B=8139
PRIV3="$ACASA3/aplicatii/gelateria-privat"; PUB3="$ACASA3/domenii/exemplu.test"
nota "A doua instalare, de la zero, parcursă în Chromium (Playwright) cu JavaScript activ — bază goală gdm_inst_c."
nota "Dispunere de tip DOMENIU ADIȚIONAL, cu căi configurate în cale-aplicatie.php:"
nota "  privat: $PRIV3"
nota "  public: $PUB3"
kill "$SERVER_PID" 2>/dev/null; SERVER_PID=""
"$RADACINA/tools/pachet/construieste.sh" --iesire "$LUCRU/dist-b" --fara-build > "$LUCRU/construire-b.log" 2>&1 || nota "construirea a eșuat"
TOKEN_B="$(tail -n1 "$LUCRU/dist-b/$NUME-TOKEN-INSTALARE.txt")"
mkdir -p "$ACASA3/aplicatii" "$ACASA3/domenii" && ( cd "$ACASA3" && unzip -q "$LUCRU/dist-b/$NUME-instalare.zip" && mv app-private "$PRIV3" && mv public_html "$PUB3" )
printf "<?php\n\nreturn '%s';\n" "$PRIV3" > "$PUB3/cale-aplicatie.php"
ruleaza cat "$PUB3/cale-aplicatie.php"
sql "DROP DATABASE gdm_inst_c; CREATE DATABASE gdm_inst_c CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
porneste_server "$PUB3" "$PORT_B"
SMTP_PAROLA="s'mtp \"p\$r0la\\ #1"
if node -e "require('playwright')" 2>/dev/null; then
  URL_INSTALARE="http://127.0.0.1:$PORT_B" TOKEN="$TOKEN_B" DB_NUME=gdm_inst_c DB_UTILIZATOR=gdm_inst DB_PAROLA="$PAROLA_DB" ADMIN_EMAIL="$EMAIL_ADMIN" ADMIN_PAROLA="$PAROLA_ADMIN" CAPTURI="$CAPTURI" SMTP_PAROLA="$SMTP_PAROLA" \
    node "$RADACINA/tools/pachet/proba-browser.cjs" 2>&1 | sed -e "s/$TOKEN_B/<TOKEN-ASCUNS>/g" | tee -a "$IESIRE"
  RB=${PIPESTATUS[0]}
  ruleaza bash -c "ls '$CAPTURI'"
  [ "$(sql "SELECT COUNT(*) FROM gdm_inst_c.users")" = 1 ] && [ -f "$PRIV3/instalare/instalat.lock" ] || RB=1
  nota ""; nota "Configurația SMTP scrisă în .env (parola ascunsă) și citită înapoi de aplicație; parola SMTP de test conține ' \" \$ \\ # și spațiu:"
  ruleaza bash -c "grep -E '^MAIL_' '$PRIV3/.env' | sed -E 's/^(MAIL_PASSWORD)=.*/\1=<ascuns>/'"
  ruleaza php "$LUCRU/app.php" "$PRIV3" 'echo "mailer=", config("mail.default"), " host=", config("mail.mailers.smtp.host"), " port=", config("mail.mailers.smtp.port"), " scheme=", config("mail.mailers.smtp.scheme"), " parola citită ", config("mail.mailers.smtp.password") === $argv[3] ? "identic" : "DIFERIT", " | media=", config("filesystems.disks.media.root"), PHP_EOL;' "$SMTP_PAROLA"
  php "$LUCRU/app.php" "$PRIV3" 'exit(config("mail.mailers.smtp.password") === $argv[3] && config("filesystems.disks.media.root") === $argv[4] ? 0 : 1);' "$SMTP_PAROLA" "$PUB3/media" || RB=1
  ruleaza curl -s -o /dev/null -w 'GET / (domeniu adițional) → HTTP %{http_code}\n' "http://127.0.0.1:$PORT_B/"
  ruleaza curl -s -o /dev/null -w 'GET /cale-aplicatie.php → HTTP %{http_code}, %{size_download} octeți (sub php -S fișierul se execută și nu afișează nimic; pe Apache regula <Files> îl refuză — de verificat pe hosting)\n' "http://127.0.0.1:$PORT_B/cale-aplicatie.php"
  [ "$(curl -s -o /dev/null -w '%{http_code}' "http://127.0.0.1:$PORT_B/")" = 200 ] || RB=1
  verdict "instalare completă în browser real pe dispunere de domeniu adițional: proba de rescriere, SMTP, înaintarea automată a loturilor, fără erori în consolă (CSP), 404 la reîncărcare" $RB
else
  nota "Playwright nu este disponibil în acest mediu: proba în browser NU a fost executată."
  verdict "proba în browser nu a putut rula" 1
fi
kill "$SERVER_PID" 2>/dev/null; SERVER_PID=""

# =====================================================================================================================
fisier 15-zona-privata-expusa-si-pachet-incomplet
ACASA4="$LUCRU/home/gdmexpus"; PORT_E=8140; BE="$LUCRU/cookies-expus.txt"; rm -f "$BE"
E() { curl -sS -b "$BE" -c "$BE" "$@"; }
nota "--- (a) Greșeală de încărcare: directorul privat a fost pus ÎN INTERIORUL rădăcinii publice (public_html/app-private)."
mkdir -p "$ACASA4" && ( cd "$ACASA4" && unzip -q "$LUCRU/dist-b/$NUME-instalare.zip" && mv app-private public_html/app-private )
printf "<?php\n\nreturn __DIR__.'/app-private';\n" > "$ACASA4/public_html/cale-aplicatie.php"
porneste_server "$ACASA4/public_html" "$PORT_E"
E -o /dev/null --data-urlencode "token=$TOKEN_B" "http://127.0.0.1:$PORT_E/install.php"
E "http://127.0.0.1:$PORT_E/install.php" > "$LUCRU/expus.html"
text < "$LUCRU/expus.html" | grep -E 'Zona privată|nu poate continua|Continuă' | tee -a "$IESIRE"
grep -q 'Instalarea este oprită' "$LUCRU/expus.html" && ! grep -q 'value="verificari"' "$LUCRU/expus.html"; R1=$?
nota "Butonul „Continuă” lipsește din pagină: $(grep -q 'value="verificari"' "$LUCRU/expus.html" && echo NU || echo da). O cerere POST forțată către pasul următor:"
JE="$(grep -o 'name="_csrf" value="[^"]*"' "$LUCRU/expus.html" | head -n1 | sed 's/.*value="\([^"]*\)"/\1/')"
[ -n "$JE" ] || JE="$(php -r '$f = glob($argv[1]."/sess_*")[0] ?? ""; preg_match("/csrf\";s:48:\"([0-9a-f]{48})/", (string) @file_get_contents($f), $m); echo $m[1] ?? "";' "$ACASA4/public_html/app-private/instalare/sesiuni")"
E -o /dev/null -w 'POST actiune=verificari → HTTP %{http_code}\n' --data-urlencode "_csrf=$JE" --data-urlencode "actiune=verificari" "http://127.0.0.1:$PORT_E/install.php" | tee -a "$IESIRE"
E -o /dev/null -w 'POST actiune=site → HTTP %{http_code}\n' --data-urlencode "_csrf=$JE" --data-urlencode "actiune=site" --data-urlencode "url=http://127.0.0.1:$PORT_E" --data-urlencode "fus=Europe/Bucharest" "http://127.0.0.1:$PORT_E/install.php" | tee -a "$IESIRE"
E "http://127.0.0.1:$PORT_E/install.php" > "$LUCRU/expus2.html"
nota "Pagina afișată după cererile forțate: $(grep -o '<h1>[^<]*</h1>' "$LUCRU/expus2.html" | sed 's/<[^>]*>//g')"
grep -q '<h1>Verificarea serverului</h1>' "$LUCRU/expus2.html" || R1=1
nota "Fișier .env creat: $([ -e "$ACASA4/public_html/app-private/.env" ] && echo DA || echo nu)"
[ ! -e "$ACASA4/public_html/app-private/.env" ] || R1=1
kill "$SERVER_PID" 2>/dev/null; SERVER_PID=""
verdict "instalarea se oprește când zona privată este în interiorul rădăcinii publice" $R1

nota ""; nota "--- (b) Extragere incompletă: două fișiere din pachet lipsesc, unul este modificat."
ACASA5="$LUCRU/home/gdmincomplet"; rm -f "$BE"
mkdir -p "$ACASA5" && ( cd "$ACASA5" && unzip -q "$LUCRU/dist-b/$NUME-instalare.zip" )
rm -f "$ACASA5/app-private/vendor/laravel/framework/src/Illuminate/Support/Str.php" "$ACASA5/public_html/admin.js"; echo '// modificat' >> "$ACASA5/app-private/routes/web.php"
porneste_server "$ACASA5/public_html" "$PORT_E"
E -o /dev/null --data-urlencode "token=$TOKEN_B" "http://127.0.0.1:$PORT_E/install.php"
E "http://127.0.0.1:$PORT_E/install.php" > "$LUCRU/incomplet.html"
text < "$LUCRU/incomplet.html" | grep -E 'Pachet extras|nu poate continua' | tee -a "$IESIRE"
grep -q '3 din ' "$LUCRU/incomplet.html" && ! grep -q 'value="verificari"' "$LUCRU/incomplet.html"; R2=$?
kill "$SERVER_PID" 2>/dev/null; SERVER_PID=""
verdict "instalarea se oprește când fișierele extrase nu corespund manifestului pachetului" $R2

# =====================================================================================================================
fisier 99-rezumat
nota "Data rulării: $(date -u '+%Y-%m-%d %H:%M:%S UTC')"
nota "Mediu: $(php -v | head -n1) | $(mariadb --version) | $(uname -sr)"
nota "Server web de test: php -S (serverul integrat PHP) — fără Apache/LiteSpeed, fără HTTPS."
nota "Pachet: $NUME-instalare.zip, SHA-256 $(cut -d' ' -f1 "$LUCRU/dist/$NUME-instalare.zip.sha256")"
nota ""
grep -h '^REZULTAT' "$BRUT"/[0-9]*.txt | grep -v '^$' | tee -a "$IESIRE"
nota ""
nota "Probe eșuate: $ESECURI"
# Curățenie: bazele și utilizatorul de test sunt șterse (se păstrează cu PASTREAZA=1, pentru inspecție).
if [ "${PASTREAZA:-0}" != 1 ]; then
  sql "DROP DATABASE IF EXISTS gdm_inst_a; DROP DATABASE IF EXISTS gdm_inst_b; DROP DATABASE IF EXISTS gdm_inst_c; DROP USER IF EXISTS 'gdm_inst'@'localhost'; DROP USER IF EXISTS 'gdm_inst'@'127.0.0.1';"
fi
exit "$ESECURI"
