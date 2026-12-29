#!/usr/bin/env bash
# Ajoute VERSION et SHA256SUMS a cote des installateurs. Arguments : dossier, version.
set -euo pipefail; cd "$1"; echo "$2" > VERSION
sha256sum CentreAccueil-Installation.exe centre-accueil-installer.sh > SHA256SUMS
