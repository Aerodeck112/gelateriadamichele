#!/bin/bash
# Lighthouse: 3 rulări pe șablon, mobil + desktop, pe build-ul real servit în mod producție. Rezultatele brute rămân în docs/qa/lighthouse/brut.
set -u
APP=/home/user/gelateriadamichele
OUT=$APP/docs/qa/lighthouse/brut
mkdir -p "$OUT"
cd "$APP"
APP_ENV=production APP_DEBUG=false APP_URL=http://127.0.0.1:8123 PHP_CLI_SERVER_WORKERS=6 php artisan serve --port=8123 >/dev/null 2>&1 &
SRV=$!
sleep 3
cd "$(dirname "$0")"
for path in / /locatii /locatii/piata-teatrului /arome /galerie /cum-producem /contact; do
  name=$(echo "$path" | sed 's#^/$#acasa#; s#^/##; s#/#_#g')
  curl -s -o /dev/null "http://127.0.0.1:8123$path"
  for mode in mobil desktop; do
    for i in 1 2 3; do
      extra=""; [ "$mode" = desktop ] && extra="--preset=desktop"
      CHROME_PATH=/opt/pw-browsers/chromium npx --no-install lighthouse "http://127.0.0.1:8123$path" $extra --quiet --output=json --output-path="$OUT/$name-$mode-$i.json" \
        --chrome-flags="--headless=new --no-sandbox --disable-dev-shm-usage" --only-categories=performance,accessibility,best-practices,seo >/dev/null 2>&1
      echo "$name $mode $i $(node -e 'const r=require(process.argv[1]);console.log(["performance","accessibility","best-practices","seo"].map(k=>Math.round(r.categories[k].score*100)).join(" "))' "$OUT/$name-$mode-$i.json" 2>&1 | tail -1)"
    done
  done
done
kill $SRV
