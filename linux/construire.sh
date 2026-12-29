#!/usr/bin/env bash
# Fabrique dist/centre-accueil-installer.sh a partir des sources.
set -euo pipefail; cd "$(dirname "$0")/.."
mkdir -p dist; T="$(mktemp -d)"; trap 'rm -rf "$T"' EXIT
cp -r app "$T/"; cp docker/Dockerfile docker/docker-compose.yml docker/apache.conf linux/reseau.sh linux/rouvrir-admin.sh linux/secours-admin.sh "$T/"
sed "s#@DEPOT@#$(cat app/DEPOT)#" linux/update.sh > "$T/update.sh"
{ sed "s/@VERSION@/$(cat app/VERSION)/" linux/installer.tpl.sh; tar -C "$T" -cz --owner=0 --group=0 app Dockerfile docker-compose.yml apache.conf update.sh reseau.sh rouvrir-admin.sh secours-admin.sh | base64; } > dist/centre-accueil-installer.sh
