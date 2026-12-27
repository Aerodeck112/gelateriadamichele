#!/usr/bin/env bash
#
# Construiește pachetele de livrare pentru cPanel:
#   dist/gelateria-da-michele-vX.Y.Z-instalare.zip      instalare nouă (cu install.php și amprenta tokenului)
#   dist/gelateria-da-michele-vX.Y.Z-actualizare.zip    actualizare (numai cod + vendor + build)
# plus, pentru fiecare arhivă: fișierul .sha256 și manifestul fișierelor; pentru instalare și fișierul local cu tokenul.
#
# Folosire:   tools/pachet/construieste.sh [--iesire DIR] [--versiune X.Y.Z] [--fara-build]
#
# Totul se face într-o copie temporară: directorul de lucru nu este modificat (vendor-ul de dezvoltare rămâne intact).
# Are nevoie local de: php, composer, node/npm, rsync, zip, unzip, sha256sum. Pe hosting nu este nevoie de niciuna.
#
set -euo pipefail

RADACINA="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
IESIRE="$RADACINA/dist"
VERSIUNE="$(tr -d ' \n\r' < "$RADACINA/VERSION")"
CU_BUILD=1
while [ $# -gt 0 ]; do
  case "$1" in
    --iesire) IESIRE="$2"; shift 2 ;;
    --versiune) VERSIUNE="$2"; shift 2 ;;
    --fara-build) CU_BUILD=0; shift ;;   # refolosește public/build existent (doar pentru probe rapide)
    *) echo "Opțiune necunoscută: $1" >&2; exit 2 ;;
  esac
done
[[ "$VERSIUNE" =~ ^[0-9]+\.[0-9]+\.[0-9]+([.-][0-9A-Za-z.]+)?$ ]] || { echo "Versiune invalidă: '$VERSIUNE' (se așteaptă X.Y.Z)" >&2; exit 2; }
for unealta in php composer rsync zip unzip sha256sum; do
  command -v "$unealta" >/dev/null || { echo "Lipsește unealta: $unealta" >&2; exit 2; }
done

NUME="gelateria-da-michele-v$VERSIUNE"
LUCRU="$(mktemp -d)"
trap 'rm -rf "$LUCRU"' EXIT
spune() { printf '\n== %s\n' "$*"; }
esec() { printf '\nEȘEC: %s\n' "$*" >&2; exit 1; }

# ---------------------------------------------------------------------------------------------------- 1. codul aplicației
spune "Copiere cod (listă albă) în zona temporară"
PRIV="$LUCRU/cod/app-private"
PUB="$LUCRU/cod/public_html"
mkdir -p "$PRIV" "$PUB"
for intrare in app bootstrap config database routes artisan composer.json composer.lock; do
  rsync -a --exclude '.DS_Store' "$RADACINA/$intrare" "$PRIV/"
done
mkdir -p "$PRIV/resources"
rsync -a "$RADACINA/resources/views" "$PRIV/resources/"
[ -d "$RADACINA/resources/lang" ] && rsync -a "$RADACINA/resources/lang" "$PRIV/resources/"
[ -d "$RADACINA/lang" ] && rsync -a "$RADACINA/lang" "$PRIV/"
printf '%s\n' "$VERSIUNE" > "$PRIV/VERSION"

# Fișiere de dezvoltare care nu ajung în producție.
rm -rf "$PRIV/database/factories" "$PRIV/database/seeders/DemoSeeder.php" "$PRIV/database/seeders/DemoCasaSeeder.php" "$PRIV/database/seeders/DatabaseSeeder.php"
find "$PRIV/database" -maxdepth 1 -type f \( -name '*.sqlite*' -o -name '.gitignore' \) -delete
find "$PRIV/bootstrap/cache" -type f ! -name '.gitignore' -delete

# ---------------------------------------------------------------------------------------------------- 2. vendor de producție
spune "composer install --no-dev --optimize-autoloader (în copia temporară)"
( cd "$PRIV" && composer install --no-dev --optimize-autoloader --no-interaction --no-progress --no-scripts --prefer-dist 2>&1 | tail -n 5 )
[ -f "$PRIV/vendor/autoload.php" ] || esec "composer install nu a produs vendor/autoload.php"
# Descoperirea pachetelor, fără .env și fără bază de date.
( cd "$PRIV" && php artisan package:discover --ansi >/dev/null )
rm -rf "$PRIV/storage"
# Fișiere de dezvoltare livrate în interiorul unor biblioteci (nefolosite la rulare).
find "$PRIV/vendor" -type f \( -name 'phpunit.xml*' -o -name 'package.json' -o -name 'package-lock.json' -o -name 'vite.config.js' -o -name '.gitignore' -o -name '.gitattributes' \) -delete
find "$PRIV/bootstrap/cache" -type f ! -name 'packages.php' ! -name 'services.php' -delete

# ---------------------------------------------------------------------------------------------------- 3. build Vite
if [ "$CU_BUILD" = 1 ]; then
  spune "Build Vite (în copia temporară)"
  command -v npm >/dev/null || esec "Lipsește npm (sau folosiți --fara-build)"
  B="$LUCRU/build"
  mkdir -p "$B/public"
  rsync -a "$RADACINA/package.json" "$RADACINA/package-lock.json" "$RADACINA/vite.config.js" "$B/"
  [ -f "$RADACINA/.npmrc" ] && cp "$RADACINA/.npmrc" "$B/"
  rsync -a "$RADACINA/resources" "$B/"
  if [ -d "$RADACINA/node_modules" ]; then
    ln -s "$RADACINA/node_modules" "$B/node_modules"
  else
    ( cd "$B" && npm ci --no-audit --no-fund >/dev/null )
  fi
  ( cd "$B" && npm run build 2>&1 | tail -n 12 )
  [ -f "$B/public/build/manifest.json" ] || esec "build-ul Vite nu a produs manifest.json"
  rsync -a "$B/public/build" "$PUB/"
else
  spune "ATENȚIE: --fara-build — se copiază public/build existent"
  [ -f "$RADACINA/public/build/manifest.json" ] || esec "Lipsește public/build/manifest.json"
  rsync -a "$RADACINA/public/build" "$PUB/"
fi

# ---------------------------------------------------------------------------------------------------- 4. zona publică
spune "Asamblare public_html"
# Fișierele statice din public/, fără front controllerul de dezvoltare, fără media încărcată și fără build-ul local.
rsync -a --exclude 'index.php' --exclude '.htaccess' --exclude 'build' --exclude 'media' --exclude 'hot' --exclude 'storage' \
      --exclude 'install.php' --exclude '*.dev.json' --exclude '.DS_Store' "$RADACINA/public/" "$PUB/"
cp "$RADACINA/instalare/public/index.php" "$PUB/index.php"
cat "$RADACINA/public/.htaccess" "$RADACINA/instalare/public/htaccess-suplimentar.txt" > "$PUB/.htaccess"
mkdir -p "$PUB/media"
cp "$RADACINA/public/media/.htaccess" "$PUB/media/.htaccess"
cat > "$PUB/build/.htaccess" <<'HT'
# Fișiere compilate cu amprentă în nume: cache pe termen lung, fără execuție de scripturi.
Options -Indexes -ExecCGI
<IfModule mod_headers.c>
  Header set Cache-Control "public, max-age=31536000, immutable"
</IfModule>
<FilesMatch "\.(php|phtml|phar|pl|py|cgi|sh)$">
  Require all denied
</FilesMatch>
HT

# Zona privată: instalator/actualizator, protecție .htaccess, schelet storage gol.
mkdir -p "$PRIV/instalare"
cp "$RADACINA/instalare/privat/actualizare.php" "$PRIV/instalare/"
cp "$RADACINA/instalare/privat/htaccess-privat.txt" "$PRIV/.htaccess"

# ---------------------------------------------------------------------------------------------------- 5. verificări
verifica() { # $1 = directorul rădăcină al pachetului
  local radacina="$1" interzise
  interzise="$(cd "$radacina" && find . \( \
        -name '.env' -o -name '.env.*' -o -name '.git' -o -name '.gitattributes' -o -name '.github' -o -name 'node_modules' \
        -o -name '*.sql' -o -name '*.sql.gz' -o -name '*.sqlite' -o -name '*.sqlite3' -o -name '*.log' -o -name '*.bak' -o -name '*.orig' \
        -o -name '*.tar' -o -name '*.tar.gz' -o -name '*.tgz' -o -name '*.zip' -o -name '*.7z' -o -name '*.rar' -o -name '*backup*' -o -name '*TOKEN*' \
        -o -name 'phpunit.xml*' -o -name '.phpunit*' -o -name 'DemoSeeder.php' -o -name 'DemoCasaSeeder.php' -o -name 'package.json' -o -name 'package-lock.json' -o -name 'vite.config.js' \
        -o -path './app-private/tests' -o -path './app-private/tools' -o -path './app-private/docs' -o -path './app-private/database/factories' \
        -o -path './app-private/public' -o -path './app-private/resources/css' -o -path './app-private/resources/js' \
        -o -path './app-private/copii-cod' -o -path './app-private/actualizari' -o -path './app-private/import' \
        -o -path './app-private/vendor/phpunit' -o -path './app-private/vendor/mockery' -o -path './app-private/vendor/fakerphp' -o -path './app-private/vendor/laravel/pint' \
        -o -path './app-private/vendor/laravel/pail' -o -path './app-private/vendor/nunomaduro/collision' \
        -o -path './public_html/hot' -o -path './public_html/storage' \
      \) ! -path './app-private/vendor/*/*/*' -print; \
      find ./public_html/media -mindepth 1 ! -name '.htaccess' -print 2>/dev/null; \
      find ./app-private/storage -type f -print 2>/dev/null || true)"
  # Excepție controlată: singurele potriviri admise în vendor sunt excluse mai sus prin adâncime (fișiere interne ale bibliotecilor).
  [ -z "$interzise" ] || { printf '%s\n' "$interzise" >&2; esec "pachetul conține fișiere interzise (lista de mai sus)"; }

  # Niciun secret din mediul de dezvoltare nu are voie să apară în vreun fișier din pachet.
  if [ -f "$RADACINA/.env" ]; then
    local cheie valoare
    for cheie in APP_KEY DB_PASSWORD MAIL_PASSWORD; do
      valoare="$(grep -E "^$cheie=" "$RADACINA/.env" | head -n1 | cut -d= -f2- | sed -e 's/^"//' -e 's/"$//' -e "s/^'//" -e "s/'\$//")"
      if [ "${#valoare}" -ge 6 ] && [ "$valoare" != "null" ]; then
        if grep -rlF -- "$valoare" "$radacina" >/dev/null 2>&1; then
          grep -rlF -- "$valoare" "$radacina" | head -n 5 >&2
          esec "valoarea $cheie din .env local apare în pachet"
        fi
      fi
    done
  fi
  [ -f "$radacina/app-private/vendor/autoload.php" ] || esec "lipsește vendor/autoload.php"
  [ -f "$radacina/public_html/build/manifest.json" ] || esec "lipsește build/manifest.json"
  [ -f "$radacina/public_html/index.php" ] && [ -f "$radacina/public_html/.htaccess" ] && [ -f "$radacina/app-private/.htaccess" ] || esec "lipsesc fișiere de bază"
}

manifest() { # $1 = rădăcina pachetului; scrie app-private/instalare/MANIFEST.sha256
  ( cd "$1" && find app-private public_html -type f \
      ! -path 'app-private/instalare/MANIFEST.sha256' ! -path 'app-private/instalare/token.hash' ! -path 'public_html/cale-aplicatie.php' \
      -print0 | LC_ALL=C sort -z | xargs -0 sha256sum > "$LUCRU/manifest.tmp" )
  mv "$LUCRU/manifest.tmp" "$1/app-private/instalare/MANIFEST.sha256"
}

arhiveaza() { # $1 = rădăcina pachetului, $2 = numele arhivei (fără .zip)
  local radacina="$1" nume="$2" zip="$IESIRE/$2.zip"
  rm -f "$zip"
  ( cd "$radacina" && find . -mindepth 1 | LC_ALL=C sort | TZ=UTC zip -X -q -9 "$zip" -@ )
  ( cd "$IESIRE" && sha256sum "$nume.zip" > "$nume.zip.sha256" )
  # Manifestul livrat lângă arhivă: sume de control + listarea reală a arhivei rezultate.
  { echo "# $nume.zip — manifest de fișiere (SHA-256, cale)"; cat "$radacina/app-private/instalare/MANIFEST.sha256";
    for extra in app-private/instalare/MANIFEST.sha256 app-private/instalare/token.hash public_html/cale-aplicatie.php actualizare.json CITESTE-MA.txt; do
      [ -f "$radacina/$extra" ] && ( cd "$radacina" && sha256sum "$extra" ); done; } > "$IESIRE/$nume.manifest.txt"
  # Verificarea finală se face pe arhiva însăși, nu pe directorul sursă.
  unzip -tq "$zip" >/dev/null || esec "arhiva $nume.zip nu trece testul de integritate"
  local listare; listare="$(unzip -Z1 "$zip")"
  if printf '%s\n' "$listare" | grep -E '(^|/)\.env(\.|$)|(^|/)\.git(/|$)|(^|/)node_modules(/|$)|^app-private/(tests|tools|docs|copii-cod|actualizari|import)(/|$)|^app-private/storage/.*[^/]$|^public_html/media/[^.]|\.sql(\.gz)?$|TOKEN' >&2; then
    esec "arhiva $nume.zip conține intrări interzise (lista de mai sus)"
  fi
  printf '%s  (%s fișiere, %s)\n' "$zip" "$(printf '%s\n' "$listare" | grep -vc '/$')" "$(du -h "$zip" | cut -f1)"
}

mkdir -p "$IESIRE"

# ---------------------------------------------------------------------------------------------------- 6. pachetul de actualizare
spune "Pachet de actualizare"
ACT="$LUCRU/actualizare"
mkdir -p "$ACT"
cp -a "$LUCRU/cod/app-private" "$LUCRU/cod/public_html" "$ACT/"
rm -rf "$ACT/public_html/media"
cp "$RADACINA/instalare/privat/Instalator.php" "$ACT/app-private/instalare/"   # ține instalatorul la zi; rămâne blocat de instalat.lock
printf '{"tip":"actualizare","versiune":"%s","php_minim":"8.3.0","creat_la":"%s"}\n' "$VERSIUNE" "$(date -u +%Y-%m-%dT%H:%M:%SZ)" > "$ACT/actualizare.json"
verifica "$ACT"
[ ! -e "$ACT/app-private/storage" ] && [ ! -e "$ACT/public_html/install.php" ] && [ ! -e "$ACT/public_html/cale-aplicatie.php" ] && [ ! -e "$ACT/app-private/instalare/token.hash" ] || esec "pachetul de actualizare conține fișiere de instalare"
manifest "$ACT"
arhiveaza "$ACT" "$NUME-actualizare"

# ---------------------------------------------------------------------------------------------------- 7. pachetul de instalare
spune "Pachet de instalare"
INS="$LUCRU/instalare"
mkdir -p "$INS"
cp -a "$LUCRU/cod/app-private" "$LUCRU/cod/public_html" "$INS/"
cp "$RADACINA/instalare/privat/Instalator.php" "$INS/app-private/instalare/"
cp "$RADACINA/instalare/public/install.php" "$RADACINA/instalare/public/cale-aplicatie.php" "$INS/public_html/"
# Scheletul gol al directoarelor de lucru (fără niciun conținut din mediul de dezvoltare).
mkdir -p "$INS/app-private/storage/app/private" "$INS/app-private/storage/app/public" "$INS/app-private/storage/app/import" "$INS/app-private/storage/framework/cache/data" \
         "$INS/app-private/storage/framework/sessions" "$INS/app-private/storage/framework/views" "$INS/app-private/storage/logs"
[ -f "$RADACINA/docs/manual-instalare-cpanel.md" ] && cp "$RADACINA/docs/manual-instalare-cpanel.md" "$INS/MANUAL-INSTALARE.md"
cat > "$INS/CITESTE-MA.txt" <<TXT
Gelateria da Michele — pachet de instalare, versiunea $VERSIUNE

Conținut:
  app-private/   aplicația privată. Se încarcă ÎN AFARA public_html, de regulă /home/UTILIZATOR/app-private
  public_html/   fișierele publice. Conținutul lui se pune în rădăcina publică a domeniului (/home/UTILIZATOR/public_html)

Pași, pe scurt (detalii în MANUAL-INSTALARE.md):
  1. cPanel → File Manager → încărcați arhiva în /home/UTILIZATOR și extrageți-o acolo (Extract).
  2. Mutați directorul app-private în /home/UTILIZATOR, iar CONȚINUTUL directorului public_html în /home/UTILIZATOR/public_html
     (activați Settings → Show Hidden Files, altfel .htaccess nu se vede și nu se mută).
  3. Deschideți https://DOMENIU/install.php și introduceți tokenul de instalare primit separat.

Pachetul nu conține parole, fișier .env, backupuri, date ale clienților sau conținut media.
Tokenul de instalare NU este în această arhivă.
TXT
[ ! -e "$INS/app-private/storage/logs/laravel.log" ] || esec "storage nu este gol"
JETON="$(php "$RADACINA/tools/pachet/genereaza-token.php" --json)"
php -r '$j=json_decode($argv[1],true); file_put_contents($argv[2], $j["amprenta"]."\n");' "$JETON" "$INS/app-private/instalare/token.hash"
# storage/ conține doar directoare goale; verificarea refuză orice fișier în el.
verifica "$INS"
manifest "$INS"
arhiveaza "$INS" "$NUME-instalare"

FISIER_TOKEN="$IESIRE/$NUME-TOKEN-INSTALARE.txt"
( umask 077; php -r '$j=json_decode($argv[1],true); echo "Token de instalare pentru '"$NUME"'-instalare.zip\nSe introduce în pagina install.php. Se comunică separat de arhivă. Nu se încarcă pe server.\n\n".$j["token"]."\n";' "$JETON" > "$FISIER_TOKEN" )

spune "Gata"
ls -l "$IESIRE" | sed 1d
echo
echo "Tokenul de instalare este în fișierul local: $FISIER_TOKEN"
echo "(nu face parte din arhivă; în arhivă se află doar amprenta lui, în app-private/instalare/token.hash)"
