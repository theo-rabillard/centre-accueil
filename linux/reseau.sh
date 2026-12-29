#!/usr/bin/env bash
# Ouvre ou ferme le logiciel au reseau local.
#   oui          ouvert, connexion chiffree (conseille)
#   sans-https   ouvert SANS chiffrement : essais seulement
#   non          cet ordinateur seulement
set -euo pipefail
cd "$(dirname "$(readlink -f "$0")")"
R=1; IP=0.0.0.0; C=1; CIBLE=443; S=https
case "${1:-}" in
  oui) ;;
  sans-https) C=0; CIBLE=8081; S=http ;;
  non) R=0; IP=127.0.0.1 ;;
  *) echo "Utilisation : bash reseau.sh oui | sans-https | non"; exit 1 ;;
esac
T="$(mktemp .env.XXXXXX)"; grep -vE '^RESEAU(_IP|_CHIFFRE|_CIBLE)?=' .env > "$T"
printf 'RESEAU=%s\nRESEAU_IP=%s\nRESEAU_CHIFFRE=%s\nRESEAU_CIBLE=%s\n' "$R" "$IP" "$C" "$CIBLE" >> "$T"; mv "$T" .env
D=(docker); docker info >/dev/null 2>&1 || D=(sudo docker)
"${D[@]}" compose up -d
if [ "$R" = 1 ]; then
  P="$(sed -n 's/^PORT_RESEAU=//p' .env)"
  echo "Ouvert au reseau local. Adresse(s) :"
  for a in $(hostname -I); do case "$a" in 10.*|192.168.*) echo "  $S://$a:${P:-8443}" ;; esac; done
  [ "$C" = 1 ] || echo "ATTENTION : sans chiffrement, les mots de passe et les fiches passent en clair sur le reseau."
else echo "Ferme : le logiciel s'ouvre seulement sur cet ordinateur."; fi
