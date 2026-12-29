<?php
// Lancé par l'installateur : attend la base puis met les tables à jour.
require __DIR__ . '/../lib/base.php';
for ($i = 0; ; $i++) {
    try { db(); break; } catch (PDOException $x) { if ($i >= 60) { fwrite(STDERR, $x->getMessage() . "\n"); exit(1); } sleep(1); }
}
$n = migrer();
echo $n ? 'Tables mises a jour : ' . implode(', ', $n) . "\n" : "Tables deja a jour.\n";
