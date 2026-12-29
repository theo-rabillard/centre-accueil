#!/usr/bin/env bash
# Telephone ou appareil perdu : remet a zero la double verification et l'appareil des administrateurs systeme.
# Les mots de passe ne changent pas.
set -euo pipefail
cd "$(dirname "$(readlink -f "$0")")"
D=(docker); docker info >/dev/null 2>&1 || D=(sudo docker)
"${D[@]}" compose exec -T web php /var/www/centre/bin/ouvrir-admin.php secours
