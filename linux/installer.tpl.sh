#!/usr/bin/env bash
# Centre d'accueil - installation ET mise a jour (Linux).
# Relancer une version plus recente de ce fichier met a jour sans perdre les donnees.
set -euo pipefail
CE_FICHIER="$(readlink -f "$0")"
VERSION="@VERSION@"
DOSSIER="${CENTRE_DOSSIER:-$HOME/centre-accueil}"
dire() { printf '\n\033[36m> %s\033[0m\n' "$*"; }
stop() { printf '\n\033[31mERREUR : %s\033[0m\n' "$*" >&2; exit 1; }
[ "$(uname -s)" = Linux ] || stop "ce fichier est prevu pour Linux."
[ "$(id -u)" -ne 0 ] || [ "${CENTRE_DOSSIER:-}" ] || stop "lance ce fichier sans sudo (il le demandera si besoin)."

# 1. Docker
if ! command -v docker >/dev/null; then
  command -v apt-get >/dev/null || stop "installe Docker puis relance ce fichier."
  read -rp "Docker est necessaire. L'installer maintenant ? (o/n) " r </dev/tty
  [[ "$r" =~ ^[oOyY] ]] || stop "installation annulee."
  sudo apt-get update && sudo apt-get install -y docker.io
  sudo systemctl enable --now docker 2>/dev/null || true
fi
D=(docker); docker info >/dev/null 2>&1 || D=(sudo docker)
"${D[@]}" info >/dev/null || stop "Docker ne repond pas. Demarre-le puis relance ce fichier."
if ! "${D[@]}" compose version >/dev/null 2>&1; then
  command -v apt-get >/dev/null || stop "installe le module Docker Compose puis relance ce fichier."
  dire "Installation du module Docker Compose"
  sudo apt-get update
  sudo apt-get install -y docker-compose-v2 || sudo apt-get install -y docker-compose-plugin || true
  "${D[@]}" compose version >/dev/null 2>&1 || stop "le module Docker Compose n'a pas pu etre installe."
fi

mkdir -p "$DOSSIER/sauvegardes/logiciel"; chmod 700 "$DOSSIER";
# Le site ecrit ici depuis son conteneur ; le dossier parent reste ferme aux autres comptes
chmod 1777 "$DOSSIER/sauvegardes/logiciel" 2>/dev/null || true; cd "$DOSSIER"
ANCIENNE=""; [ -f app/VERSION ] && ANCIENNE="$(cat app/VERSION)"
if [ -n "$ANCIENNE" ] && [ "$ANCIENNE" != "$VERSION" ] && [ "$(printf '%s\n%s\n' "$ANCIENNE" "$VERSION" | sort -V | tail -1)" = "$ANCIENNE" ]; then
  stop "la version $ANCIENNE est deja installee, plus recente que $VERSION."
fi

# 2. Mots de passe et cle de chiffrement : crees une seule fois, jamais remplaces
if [ ! -f .env ]; then
  if "${D[@]}" volume inspect centre-accueil_donnees >/dev/null 2>&1; then
    stop "des donnees existent deja mais le fichier $DOSSIER/.env a disparu. Remets-le avant de continuer."
  fi
  PORT="${CENTRE_PORT:-8080}"
  while (exec 3<>"/dev/tcp/127.0.0.1/$PORT") 2>/dev/null; do PORT=$((PORT+1)); done
  (umask 077; {
    echo "DB_NAME=centre"; echo "DB_USER=centre"; echo "PORT=$PORT"
    echo "DB_PASS=$(od -An -tx1 -N24 /dev/urandom | tr -d ' \n')"
    echo "APP_KEY=$(head -c 32 /dev/urandom | base64 | tr -d '\n')"
  } > .env)
fi
if ! grep -q '^PORT_RESEAU=' .env; then
  PR=8443; while (exec 3<>"/dev/tcp/127.0.0.1/$PR") 2>/dev/null; do PR=$((PR+1)); done
  echo "PORT_RESEAU=$PR" >> .env
fi
PORT="$(sed -n 's/^PORT=//p' .env)"

# 3. Sauvegarde avant mise a jour
if [ -n "$ANCIENNE" ]; then
  dire "Sauvegarde avant mise a jour ($ANCIENNE vers $VERSION)"
  F="sauvegardes/$(date +%Y%m%d-%H%M%S)-v$ANCIENNE.sql"
  "${D[@]}" compose up -d db
  for i in $(seq 60); do "${D[@]}" compose exec -T db sh -c 'mariadb -u"$MARIADB_USER" -p"$MARIADB_PASSWORD" "$MARIADB_DATABASE" -e "SELECT 1"' >/dev/null 2>&1 && break; sleep 1; done
  (umask 077; "${D[@]}" compose exec -T db sh -c 'mariadb-dump --single-transaction -u"$MARIADB_USER" -p"$MARIADB_PASSWORD" "$MARIADB_DATABASE"' > "$F") || { rm -f "$F"; stop "la sauvegarde a echoue, rien n'a ete modifie."; }
  tail -c 200 "$F" | grep -q 'Dump completed' || stop "la sauvegarde est incomplete, rien n'a ete modifie."
  echo "Sauvegarde : $DOSSIER/$F"
fi

# 4. Fichiers du logiciel
dire "Mise en place de la version $VERSION"
TMP="$(mktemp -d)"; trap 'rm -rf "$TMP"' EXIT
sed '1,/^__FICHIERS__$/d' "$CE_FICHIER" | base64 -d | tar -xz -C "$TMP" || stop "ce fichier d'installation est abime, retelecharge-le."
rm -rf app.ancien; if [ -d app ]; then mv app app.ancien; fi
cp -r "$TMP/app" app; cp "$TMP/Dockerfile" "$TMP/docker-compose.yml" "$TMP/apache.conf" "$TMP/reseau.sh" "$TMP/rouvrir-admin.sh" "$TMP/secours-admin.sh" .; cp "$TMP/update.sh" update.sh.new; mv update.sh.new update.sh

# 5. Demarrage et mise a jour des tables
dire "Demarrage (quelques minutes la premiere fois)"
"${D[@]}" compose build
"${D[@]}" compose up -d db
# Toujours recreer le site : sinon Docker peut garder l'ancienne version en marche
"${D[@]}" compose up -d --force-recreate web taches
"${D[@]}" compose exec -T web php /var/www/centre/bin/migrer.php || stop "les tables n'ont pas pu etre mises a jour."
[ "$("${D[@]}" compose exec -T web cat /var/www/centre/VERSION)" = "$VERSION" ] || stop "l'ancienne version tourne encore. Relance ce fichier."

URL="http://localhost:$PORT"
dire "C'est pret : $URL"
echo "Garde bien le fichier $DOSSIER/.env : sans lui, les notes medicales sont illisibles."
if command -v xdg-open >/dev/null && [ -n "${DISPLAY:-}${WAYLAND_DISPLAY:-}" ]; then xdg-open "$URL" >/dev/null 2>&1 || true; fi
exit 0
__FICHIERS__
