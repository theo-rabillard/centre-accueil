<?php
// Rouvre la zone admin sur cet ordinateur (utilisé par linux/rouvrir-admin.sh).
require __DIR__ . '/../lib/base.php';
regler('admin_acces', 'local'); journal("Zone admin rouverte depuis l'ordinateur");
echo "Zone admin rouverte.\n";
