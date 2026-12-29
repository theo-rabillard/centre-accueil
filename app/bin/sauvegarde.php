<?php
// Sauvegarde automatique, une fois par jour. Appelé chaque heure par le lanceur (Windows) ou le service « taches » (Linux).
foreach (['base', 'droits', 'vue', 'maj', 'sauvegarde'] as $f) require __DIR__ . "/../lib/$f.php";
try {
    if (!installe() || sauve_mdp() === '' || time() - (int)reglage('sauve_derniere', '0') < 23 * 3600) exit(0);
    echo date('d/m/Y H:i ') . 'Sauvegarde : ' . sauver_partout('auto') . "\n";
} catch (Throwable $x) { echo date('d/m/Y H:i ') . $x->getMessage() . "\n"; try { regler('sauve_erreur', 'La sauvegarde automatique a échoué : ' . ($x instanceof Refus ? $x->getMessage() : 'erreur technique')); } catch (Throwable $y) {} exit(1); }
