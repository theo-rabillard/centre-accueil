<?php
// Lancé sur l'ordinateur par rouvrir-admin.sh, ou par secours-admin.sh avec « secours ».
foreach (['base', 'droits', 'vue', 'maj', 'appareils'] as $f) require __DIR__ . "/../lib/$f.php";
if (($argv[1] ?? '') === 'secours') { secours_admin(); echo "Fait. Connecte-toi avec ton compte administrateur sur cet ordinateur, puis refais ta double verification.\n"; }
else { regler('admin_acces', 'local'); journal("Zone admin rouverte depuis l'ordinateur"); echo "Zone admin rouverte.\n"; }
