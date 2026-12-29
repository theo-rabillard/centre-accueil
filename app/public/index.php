<?php
// Point d'entrée unique : installation, connexion, puis écrans selon l'accès.
foreach (['base', 'vue', 'maj', 'actions', 'pages'] as $f) require __DIR__ . "/../lib/$f.php";
ini_set('display_errors', '0');
header("Content-Security-Policy: default-src 'none'; style-src 'self'; script-src 'self'; img-src 'self'; connect-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
header('X-Content-Type-Options: nosniff'); header('Referrer-Policy: same-origin'); header('Cache-Control: no-store');
session_name('centre_accueil');
session_set_cookie_params(['httponly' => true, 'samesite' => 'Strict', 'path' => '/', 'secure' => !empty($_SERVER['HTTPS'])]);
ini_set('session.use_strict_mode', '1'); ini_set('session.gc_maxlifetime', '3600');
session_start();
$poste = $_SERVER['REQUEST_METHOD'] === 'POST';

try {
    if (!installe()) { installation($poste); exit; }

    $moi = null;
    if (isset($_SESSION['uid'])) {
        $u = q('SELECT * FROM users WHERE id=? AND actif=1', [$_SESSION['uid']])->fetch();
        // Déconnexion après 30 min sans activité, ou si le mot de passe a changé.
        if ($u && time() - ($_SESSION['vu'] ?? 0) < 1800 && hash_equals(hash('sha256', $u['pass_hash']), $_SESSION['empreinte'] ?? '')) { $moi = $u; $_SESSION['vu'] = time(); }
        else { $_SESSION = []; message('Ta session est terminée. Reconnecte-toi.'); }
    }
    if (!$moi) { connexion($poste); exit; }

    if ($poste) {
        try { verifier_jeton(); aller(agir((string)($_POST['action'] ?? ''), $moi)); }
        catch (Refus $x) {
            if (db()->inTransaction()) db()->rollBack();
            message($x->getMessage(), true);
            aller('?' . http_build_query(array_filter(['p' => $_GET['p'] ?? 'tableau', 'id' => $_GET['id'] ?? null], 'is_string')));
        }
    }
    $p = is_string($_GET['p'] ?? null) ? $_GET['p'] : 'tableau';
    if ($p === 'maj-etat' && $moi['role'] === 'admin') { header('Content-Type: application/json'); echo json_encode(['version' => version(), 'phase' => maj_etat()['phase'], 'erreur' => maj_etat()['erreur']]); exit; }
    $menu = $p === 'personne' ? 'personnes' : $p;
    if (!isset(menu($moi['role'])[$menu])) { http_response_code(403); page('Accès refusé', entete('Accès refusé') . '<p class="vide">Ton accès ne permet pas d\'ouvrir cette page.</p>', $moi); exit; }
    try { $c = ('ecran_' . $p)($moi); } catch (Refus $x) { http_response_code(404); $c = entete('Introuvable') . '<p class="vide">' . e($x->getMessage()) . '</p>'; }
    page(menu($moi['role'])[$menu][0], $c, $moi, $menu);
} catch (Throwable $x) {
    error_log((string)$x); http_response_code(500);
    page('Problème', '<div class="boite"><h1>Un problème est survenu</h1><p>La base de données démarre peut-être encore. Attends quelques secondes puis recharge la page.</p><a class="bouton plein" href="?">Recharger</a></div>');
}

function connexion(bool $poste): void {
    $login = '';
    if ($poste) try {
        verifier_jeton(); $login = mb_strtolower(post('login', 60));
        q('DELETE FROM login_failures WHERE le < NOW() - INTERVAL 1 DAY');
        exiger((int)q('SELECT COUNT(*) FROM login_failures WHERE login=? AND le > NOW() - INTERVAL 5 MINUTE', [$login])->fetchColumn() < 5, 'Trop d\'essais. Attends 5 minutes.');
        $u = q('SELECT * FROM users WHERE login=? AND actif=1', [$login])->fetch();
        $ok = password_verify((string)($_POST['mdp'] ?? ''), $u['pass_hash'] ?? password_hash('x', PASSWORD_DEFAULT));
        if (!$u || !$ok) { q('INSERT INTO login_failures (login) VALUES (?)', [$login]); throw new Refus('Identifiant ou mot de passe incorrect.'); }
        q('DELETE FROM login_failures WHERE login=?', [$login]);
        ouvrir_session($u); journal('S\'est connecté', $u); aller('?p=tableau');
    } catch (Refus $x) { message($x->getMessage(), true); }
    page('Connexion', '<div class="boite"><img src="logo.svg" alt=""><h1>' . e(reglage('centre', "Centre d'accueil")) . '</h1><p>Connecte-toi pour continuer.</p>' . ouvrir_form('connexion') . saisie('login', 'Identifiant', $login, 'required autofocus autocapitalize="none" autocomplete="username"') . saisie('mdp', 'Mot de passe', '', 'type="password" required autocomplete="current-password"') . '<button class="plein large">Se connecter</button></form></div>');
}
function ouvrir_session(array $u): void { session_regenerate_id(true); $_SESSION = ['uid' => $u['id'], 'vu' => time(), 'empreinte' => hash('sha256', $u['pass_hash'])]; }

function installation(bool $poste): void {
    $v = ['centre' => '', 'places' => '50', 'nom' => '', 'login' => 'admin'];
    $tests = ['Base de données' => true, 'Chiffrement' => false];
    try { $tests['Chiffrement'] = dechiffrer(chiffrer('ok')) === 'ok'; } catch (Throwable $x) {}
    if ($poste) {
        foreach ($v as $k => $_) $v[$k] = post($k, 120);
        try {
            verifier_jeton(); $l = mb_strtolower($v['login']); $m = (string)($_POST['mdp'] ?? '');
            exiger(!in_array(false, $tests, true), 'Une vérification a échoué. Relance le fichier d\'installation.');
            exiger($v['centre'] !== '' && $v['nom'] !== '', 'Remplis le nom du centre et ton nom.'); verifier_login($l); $places = entier('places'); verifier_mdp($m);
            exiger($m === ($_POST['mdp2'] ?? ''), 'Les deux mots de passe sont différents.');
            migrer(); regler('centre', mb_substr($v['centre'], 0, 80)); regler('places', (string)$places);
            q("INSERT INTO users (nom,login,pass_hash,role) VALUES (?,?,?,'admin')", [$v['nom'], $l, password_hash($m, PASSWORD_DEFAULT)]);
            $u = q('SELECT * FROM users WHERE login=?', [$l])->fetch(); ouvrir_session($u); journal('A terminé l\'installation', $u);
            message('Installation terminée. Crée maintenant un compte pour chaque personne.'); aller('?p=comptes');
        } catch (Refus $x) { message($x->getMessage(), true); }
    }
    $t = ''; foreach ($tests as $k => $ok) $t .= '<li><span>' . $k . '</span><span class="puce' . ($ok ? '' : ' rouge') . '">' . ($ok ? 'OK' : 'Problème') . '</span></li>';
    page('Installation', '<div class="boite grande"><img src="logo.svg" alt=""><h1>Bienvenue</h1><p>Encore quelques réglages et le logiciel est prêt.</p><ul class="liste">' . $t . '</ul>' . ouvrir_form('installer')
        . '<h2>Ton centre</h2><div class="deux">' . saisie('centre', 'Nom du centre', $v['centre'], 'required maxlength="80"') . saisie('places', 'Nombre de places', $v['places'], 'type="number" min="0" max="1000000" required') . '</div><h2>Compte administrateur</h2><div class="deux">'
        . saisie('nom', 'Ton nom', $v['nom'], 'required maxlength="120"') . saisie('login', 'Identifiant', $v['login'], 'required maxlength="60" autocapitalize="none"') . saisie('mdp', 'Mot de passe', '', 'type="password" required minlength="10" autocomplete="new-password"', '10 caractères minimum.') . saisie('mdp2', 'Confirme le mot de passe', '', 'type="password" required minlength="10" autocomplete="new-password"') . '</div><button class="plein large">Terminer l\'installation</button></form></div>');
}
