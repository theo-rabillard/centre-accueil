#!/usr/bin/env bash
# Rouvre la zone admin (sur cet ordinateur) si elle a ete fermee dans « Securite ».
set -euo pipefail
cd "$(dirname "$(readlink -f "$0")")"
D=(docker); docker info >/dev/null 2>&1 || D=(sudo docker)
"${D[@]}" compose exec -T web php /var/www/centre/bin/ouvrir-admin.php
