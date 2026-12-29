#!/usr/bin/env bash
# Ouvre (oui) ou ferme (non) le logiciel au reseau local, en connexion chiffree.
set -euo pipefail
cd "$(dirname "$(readlink -f "$0")")"
case "${1:-}" in
  oui) R=1; IP=0.0.0.0 ;;
  non) R=0; IP=127.0.0.1 ;;
  *) echo "Utilisation : bash reseau.sh oui   ou   bash reseau.sh non"; exit 1 ;;
esac
T="$(mktemp .env.XXXXXX)"; grep -vE '^RESEAU(_IP)?=' .env > "$T"; printf 'RESEAU=%s\nRESEAU_IP=%s\n' "$R" "$IP" >> "$T"; mv "$T" .env
D=(docker); docker info >/dev/null 2>&1 || D=(sudo docker)
"${D[@]}" compose up -d
if [ "$R" = 1 ]; then
  P="$(sed -n 's/^PORT_RESEAU=//p' .env)"
  echo "Ouvert au reseau local. Adresse(s) :"
  for a in $(hostname -I); do case "$a" in 10.*|192.168.*) echo "  https://$a:${P:-8443}" ;; esac; done
else echo "Ferme : le logiciel s'ouvre seulement sur cet ordinateur."; fi
