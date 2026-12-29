#!/usr/bin/env bash
# Fabrique deux fausses versions pour essayer les mises a jour : 99.0.0 (bonne) et 99.1.0 (ratee expres).
set -euo pipefail; cd "$(dirname "$0")/.."
for v in 99.0.0 99.1.0; do
  T="$(mktemp -d)"; cp -r app docker linux windows LICENSE "$T/"; echo $v > "$T/app/VERSION"
  echo "ALTER TABLE stock_items ADD COLUMN essai VARCHAR(10) NOT NULL DEFAULT '';" > "$T/app/migrations/990_essai.sql"
  [ $v = 99.0.0 ] || echo "ALTER TABLE table_qui_nexiste_pas ADD COLUMN x INT;" > "$T/app/migrations/991_rate.sql"
  RAPIDE=1 python3 "$T/windows/construire.py" "$1"; bash "$T/linux/construire.sh"; bash linux/empreintes.sh "$T/dist" $v
  rm -rf "dist-essai/$v"; mkdir -p dist-essai; mv "$T/dist" "dist-essai/$v"; rm -rf "$T"
done
