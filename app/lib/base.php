<?php
// Fonctions communes : base de données, sécurité, chiffrement, journal.
date_default_timezone_set(getenv('TZ') ?: 'Europe/Paris');

function db(): PDO {
    static $pdo;
    if (!$pdo) {
        $pdo = new PDO('mysql:host=' . (getenv('DB_HOST') ?: 'db') . ';port=' . (getenv('DB_PORT') ?: '3306') . ';dbname=' . getenv('DB_NAME') . ';charset=utf8mb4',
            getenv('DB_USER'), getenv('DB_PASS'),
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false] + options_tls());
        $pdo->exec("SET time_zone = '" . date('P') . "'");
    }
    return $pdo;
}
// Version Windows : MySQL demande une connexion chiffrée pour accepter le mot de passe.
function options_tls(): array {
    return getenv('DB_CA') ? [Pdo\Mysql::ATTR_SSL_CA => getenv('DB_CA'), Pdo\Mysql::ATTR_SSL_VERIFY_SERVER_CERT => false] : [];
}
function q(string $sql, array $p = []): PDOStatement { $s = db()->prepare($sql); $s->execute($p); return $s; }
function e($v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function version(): string { return trim(file_get_contents(__DIR__ . '/../VERSION')); }
function dt(?string $d): string { return $d ? date('d/m/Y H:i', strtotime($d)) : '—'; }

// Applique les fichiers de migrations/ pas encore passés. C'est ce qui rend les mises à jour possibles.
// $seulement : pour une restauration, ne joue que ces fichiers-là.
function migrer(?array $seulement = null): array {
    db()->exec('CREATE TABLE IF NOT EXISTS migrations (nom VARCHAR(120) PRIMARY KEY, le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP)');
    $faites = db()->query('SELECT nom FROM migrations')->fetchAll(PDO::FETCH_COLUMN);
    $nouvelles = [];
    $fichiers = glob(__DIR__ . '/../migrations/*.sql');
    sort($fichiers);
    foreach ($fichiers as $f) {
        $nom = basename($f);
        if (in_array($nom, $faites, true) || ($seulement !== null && !in_array($nom, $seulement, true))) continue;
        foreach (preg_split('/;\s*(\n|$)/', file_get_contents($f)) as $sql) if (trim($sql) !== '') db()->exec($sql);
        q('INSERT INTO migrations (nom) VALUES (?)', [$nom]);
        $nouvelles[] = $nom;
    }
    return $nouvelles;
}
function installe(): bool {
    if (!db()->query("SHOW TABLES LIKE 'users'")->fetch()) return false;
    return (bool)db()->query("SELECT 1 FROM users LIMIT 1")->fetch();
}
function reglage(string $k, string $defaut = ''): string { $v = q('SELECT v FROM settings WHERE k=?', [$k])->fetchColumn(); return $v === false ? $defaut : $v; }
function regler(string $k, string $v): void { q('INSERT INTO settings (k,v) VALUES (?,?) ON DUPLICATE KEY UPDATE v=VALUES(v)', [$k, $v]); }

function journal(string $action, ?array $u = null): void {
    $u ??= $GLOBALS['moi'] ?? null;
    q('INSERT INTO journal (user_id,qui,action) VALUES (?,?,?)', [$u['id'] ?? null, $u['nom'] ?? 'Système', mb_substr($action, 0, 255)]);
}

// Chiffrement des notes médicales (la clé est dans le fichier .env, pas dans la base).
function cle(): string {
    $k = base64_decode((string)getenv('APP_KEY'), true);
    if ($k === false || strlen($k) !== 32) throw new RuntimeException('APP_KEY absente ou invalide');
    return $k;
}
function chiffrer(string $t): string { $iv = random_bytes(12); $c = openssl_encrypt($t, 'aes-256-gcm', cle(), OPENSSL_RAW_DATA, $iv, $tag); return base64_encode($iv . $tag . $c); }
function dechiffrer(string $b): string {
    $r = base64_decode($b);
    $t = openssl_decrypt(substr($r, 28), 'aes-256-gcm', cle(), OPENSSL_RAW_DATA, substr($r, 0, 12), substr($r, 12, 16));
    return $t === false ? '[Note illisible : la clé de chiffrement a changé]' : $t;
}

function jeton(): string { return $_SESSION['jeton'] ??= bin2hex(random_bytes(32)); }
function champ_jeton(): string { return '<input type="hidden" name="jeton" value="' . jeton() . '">'; }
function verifier_jeton(): void {
    if (!hash_equals(jeton(), (string)($_POST['jeton'] ?? ''))) throw new Refus('La page a expiré. Recharge-la et recommence.');
}
function message(string $m, bool $erreur = false): void { $_SESSION['message'] = [$m, $erreur]; }
function aller(string $url): never { header('Location: ' . $url); exit; }
function post(string $k, int $max = 190): string { $v = $_POST[$k] ?? ''; return is_string($v) ? mb_substr(trim($v), 0, $max) : ''; }
function lire(string $k, int $max = 190): string { $v = $_GET[$k] ?? ''; return is_string($v) ? mb_substr(trim($v), 0, $max) : ''; }
// Après une erreur, remet ce que la personne avait tapé.
function ancien(string $k, string $defaut = ''): string { $v = $_SESSION['saisie_page'][$k] ?? $defaut; return is_string($v) ? $v : $defaut; }
// Erreur « normale », affichée telle quelle à la personne.
class Refus extends RuntimeException {}
function exiger(bool $ok, string $m): void { if (!$ok) throw new Refus($m); }
function verifier_mdp(string $m): void { $min = max(10, (int)reglage('mdp_min', '10')); exiger(mb_strlen($m) >= $min, "Le mot de passe doit faire au moins $min caractères."); exiger(strlen($m) <= 72, 'Le mot de passe est trop long (72 caractères maximum).'); }
function verifier_login(string $l): void { exiger((bool)preg_match('/^[a-z0-9._-]{3,60}$/', $l), "L'identifiant doit faire au moins 3 caractères : lettres minuscules sans accent, chiffres, point ou tiret."); }
