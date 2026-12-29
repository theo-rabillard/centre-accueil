<?php
// Windows : premier démarrage de la base (mot de passe root, base et utilisateur du logiciel), ou arrêt propre.
$hote = 'mysql:host=127.0.0.1;port=' . getenv('DB_PORT');
$opt = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 5, Pdo\Mysql::ATTR_SSL_CA => getenv('DB_CA'), Pdo\Mysql::ATTR_SSL_VERIFY_SERVER_CERT => false];
$c = null;
for ($i = 0; !$c; $i++) {
    foreach ([getenv('DB_ROOT'), ''] as $mdp) {
        try { $c = new PDO($hote, 'root', $mdp, $opt); break; } catch (PDOException $x) {}
    }
    if (!$c) { if ($i >= 90 || ($argv[1] ?? '') === 'arret' && $i >= 2) { fwrite(STDERR, $x->getMessage() . "\n"); exit(1); } sleep(1); }
}
if (($argv[1] ?? '') === 'arret') { try { $c->exec('SHUTDOWN'); } catch (PDOException $x) {} exit(0); }
$u = $c->quote(getenv('DB_USER')); $p = $c->quote(getenv('DB_PASS')); $b = '`' . getenv('DB_NAME') . '`';
$c->exec("CREATE DATABASE IF NOT EXISTS $b CHARACTER SET utf8mb4");
$c->exec("CREATE USER IF NOT EXISTS $u@'localhost' IDENTIFIED BY $p");
$c->exec("GRANT ALL PRIVILEGES ON $b.* TO $u@'localhost'");
$c->exec("ALTER USER 'root'@'localhost' IDENTIFIED BY " . $c->quote(getenv('DB_ROOT')));
echo "Base prete.\n";
