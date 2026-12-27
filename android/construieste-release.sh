#!/usr/bin/env bash
# Construiește APK-ul de producție, semnat, și afișează versiunea, mărimea și suma SHA-256.
#
# Keystore-ul și parolele vin DOAR din variabile de mediu sau din android/keystore.properties
# (fișier care nu se urcă în Git). Scriptul refuză să ruleze dacă keystore-ul lipsește.
#
#   GDM_KEYSTORE=/cale/gdm-casa.jks GDM_KEYSTORE_PAROLA=... GDM_CHEIE_ALIAS=gdm-casa \
#   GDM_CHEIE_PAROLA=... ./construieste-release.sh [versiuneCod] [versiuneNume]
#
# Exemplu: ./construieste-release.sh 2 1.0.1
set -euo pipefail
cd "$(dirname "$0")"

eroare() { echo "EROARE: $*" >&2; exit 1; }

# Citește o cheie din keystore.properties (dacă există), fără a o afișa.
din_fisier() {
    [ -f keystore.properties ] || return 0
    sed -n "s/^[[:space:]]*$1[[:space:]]*=[[:space:]]*//p" keystore.properties | tail -n 1 | tr -d '\r'
}

KEYSTORE="${GDM_KEYSTORE:-$(din_fisier storeFile)}"
PAROLA="${GDM_KEYSTORE_PAROLA:-$(din_fisier storePassword)}"
ALIAS="${GDM_CHEIE_ALIAS:-$(din_fisier keyAlias)}"

[ -n "$KEYSTORE" ] || eroare "nu este indicat niciun keystore. Setați GDM_KEYSTORE (și GDM_KEYSTORE_PAROLA, GDM_CHEIE_ALIAS, GDM_CHEIE_PAROLA) sau creați android/keystore.properties. Vezi semnare.md."
[ -f "$KEYSTORE" ] || eroare "keystore-ul nu există: $KEYSTORE"
[ -n "$PAROLA" ] || eroare "lipsește parola keystore-ului (GDM_KEYSTORE_PAROLA sau storePassword)."
[ -n "$ALIAS" ] || eroare "lipsește aliasul cheii (GDM_CHEIE_ALIAS sau keyAlias)."
case "$(cd "$(dirname "$KEYSTORE")" && pwd -P)/" in
    "$(git rev-parse --show-toplevel 2>/dev/null || pwd -P)/"*)
        git check-ignore -q "$KEYSTORE" 2>/dev/null || eroare "keystore-ul se află în depozitul Git și nu este ignorat. Mutați-l în afara depozitului." ;;
esac

ARGUMENTE=()
if [ $# -ge 1 ]; then
    [[ "$1" =~ ^[0-9]+$ ]] || eroare "versiuneCod trebuie să fie un număr întreg (ex. 2)."
    ARGUMENTE+=("-PversiuneCod=$1")
fi
[ $# -ge 2 ] && ARGUMENTE+=("-PversiuneNume=$2")

# Calea se dă absolută, ca Gradle să nu o caute relativ la alt director.
export GDM_KEYSTORE="$(cd "$(dirname "$KEYSTORE")" && pwd -P)/$(basename "$KEYSTORE")"

./gradlew --console=plain testReleaseUnitTest assembleRelease "${ARGUMENTE[@]}"

APK="app/build/outputs/apk/release/app-release.apk"
[ -f "$APK" ] || eroare "APK-ul semnat nu a fost produs ($APK). Dacă există doar app-release-unsigned.apk, datele de semnare sunt incomplete."

SDK="${ANDROID_HOME:-${ANDROID_SDK_ROOT:-$(sed -n 's/^sdk.dir=//p' local.properties 2>/dev/null)}}"
UNELTE="$(ls -d "$SDK"/build-tools/* 2>/dev/null | sort -V | tail -n 1)"
[ -x "$UNELTE/apksigner" ] || eroare "nu găsesc apksigner în $SDK/build-tools — semnătura nu poate fi verificată."

# Verificarea semnăturii este obligatorie: un APK nesemnat corect nu se predă.
"$UNELTE/apksigner" verify --min-sdk-version 28 "$APK" || eroare "semnătura APK-ului nu este validă."

echo
echo "================ APK de producție ================"
echo "Fișier:      $(pwd)/$APK"
"$UNELTE/aapt2" dump badging "$APK" | sed -n "s/^package: name='\([^']*\)' versionCode='\([^']*\)' versionName='\([^']*\)'.*/Pachet:      \1\nVersiune:    \3 (cod \2)/p"
echo "Mărime:      $(stat -c %s "$APK") octeți"
echo "SHA-256:     $(sha256sum "$APK" | cut -d' ' -f1)"
echo "Certificat:  $("$UNELTE/apksigner" verify --print-certs "$APK" | sed -n 's/^Signer #1 certificate SHA-256 digest: //p')"
echo "=================================================="
echo "Urcați acest fișier în panoul de administrare. NU schimbați keystore-ul între versiuni:"
echo "tabletele refuză o actualizare semnată cu altă cheie."
