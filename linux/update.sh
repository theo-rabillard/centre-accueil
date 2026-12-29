#!/usr/bin/env bash
# Met a jour Centre d'accueil depuis GitHub (comme le update.sh de mailcow).
#   bash update.sh           cherche et installe la derniere version
#   bash update.sh --check   dit seulement si une version plus recente existe
set -euo pipefail
cd "$(dirname "$(readlink -f "$0")")"
BASE="${CENTRE_ACCUEIL_MAJ:-https://github.com/@DEPOT@/releases/latest/download}"
stop() { printf 'ERREUR : %s\n' "$*" >&2; exit 1; }
command -v curl >/dev/null || stop "installe curl puis relance."
ICI="$(cat app/VERSION)"
TMP="$(mktemp -d)"; trap 'rm -rf "$TMP"' EXIT
curl -fsSL "$BASE/VERSION" -o "$TMP/VERSION" || stop "GitHub ne repond pas. Verifie Internet et reessaie."
DERNIERE="$(tr -d ' \r\n' < "$TMP/VERSION")"
[[ "$DERNIERE" =~ ^[0-9]+\.[0-9]+\.[0-9]+$ ]] || stop "numero de version inattendu."
if [ "$(printf '%s\n%s\n' "$ICI" "$DERNIERE" | sort -V | tail -1)" = "$ICI" ]; then echo "Tu as deja la derniere version ($ICI)."; exit 0; fi
echo "Nouvelle version : $DERNIERE (tu as la $ICI)."
[ "${1:-}" != --check ] || exit 0
F=centre-accueil-installer.sh
curl -fL --progress-bar "$BASE/$F" -o "$TMP/$F"
curl -fsSL "$BASE/SHA256SUMS" -o "$TMP/SHA256SUMS"
(cd "$TMP" && grep " $F\$" SHA256SUMS | sha256sum -c --quiet -) || stop "le fichier telecharge est abime, rien n'a ete modifie."
CENTRE_DOSSIER="$PWD" bash "$TMP/$F"
