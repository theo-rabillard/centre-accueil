<?php
// Point d'entrée unique : installation, connexion, puis écrans selon l'accès.
foreach (['base', 'droits', 'vue', 'maj', 'actions', 'pages', 'admin', 'stock', 'encyclo', 'bord', 'entrees', 'sante', 'planning', 'apports', 'a2f', 'sauvegarde', 'feuilles', 'inventaire', 'urgence'] as $f) require __DIR__ . "/../lib/$f.php";
ini_set('display_errors', '0');
header("Content-Security-Policy: default-src 'none'; style-src 'self'; script-src 'self'; img-src 'self' blob:; connect-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
header('X-Content-Type-Options: nosniff'); header('Permissions-Policy: camera=(self), microphone=(), geolocation=()'); header('Referrer-Policy: same-origin'); header('Cache-Control: no-store');
session_name('centre_accueil');
session_set_cookie_params(['httponly' => true, 'samesite' => 'Strict', 'path' => '/', 'secure' => !empty($_SERVER['HTTPS'])]);
ini_set('session.use_strict_mode', '1'); ini_set('session.gc_maxlifetime', '15000');
session_start();
$poste = $_SERVER['REQUEST_METHOD'] === 'POST';

try {
    if (!installe()) {
        if (zone() !== 'local') { http_response_code(403); page('Installation', '<div class="boite"><h1>Pas encore prêt</h1><p>Termine d\'abord l\'installation sur l\'ordinateur du logiciel.</p></div>'); exit; }
        installation($poste); exit;
    }
    rouvrir_admin_si_demande();

    $moi = null;
    if (isset($_SESSION['uid'])) {
        $u = q('SELECT * FROM users WHERE id=? AND actif=1', [$_SESSION['uid']])->fetch();
        // Déconnexion après un moment sans activité, si le mot de passe a changé ou si l'admin a déconnecté tout le monde.
        if ($u && time() - ($_SESSION['vu'] ?? 0) < 60 * (int)reglage('inactivite', '30') && ($_SESSION['epoque'] ?? '') === reglage('epoque') && hash_equals(hash('sha256', $u['pass_hash']), $_SESSION['empreinte'] ?? '')) { $moi = charger_droits($u); if (($_GET['p'] ?? '') !== 'direct') $_SESSION['vu'] = time(); }
        else { $_SESSION = []; message('Ta session est terminée. Reconnecte-toi.'); }
    }
    if (!$moi) { connexion($poste); exit; }

    if ($poste) {
        $json = str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json'); // scan en continu
        try {
            verifier_jeton(); $u = agir((string)($_POST['action'] ?? ''), $moi);
            if ($json) { $m = $_SESSION['message'][0] ?? ''; unset($_SESSION['message'], $_SESSION['scan']); header('Content-Type: application/json'); echo json_encode(['ok' => !isset($GLOBALS['reponse']['inconnu']), 'message' => $m] + ($GLOBALS['reponse'] ?? [])); exit; }
            aller($u);
        } catch (Refus $x) {
            if (db()->inTransaction()) db()->rollBack();
            if ($json) { header('Content-Type: application/json'); echo json_encode(['ok' => false, 'message' => $x->getMessage()]); exit; }
            message($x->getMessage(), true);
            $_SESSION['saisie'] = array_diff_key($_POST, array_flip(['jeton', 'mdp', 'mdp2', 'ancien', 'action']));
            aller('?' . http_build_query(array_filter(['p' => $_GET['p'] ?? 'tableau', 'id' => $_GET['id'] ?? null], 'is_string')));
        }
    }
    $p = is_string($_GET['p'] ?? null) ? $_GET['p'] : 'tableau';
    if ($p === 'direct') { $u = urgence_en_cours(); header('Content-Type: application/json'); echo json_encode(['urgence' => (int)($u['id'] ?? 0), 'vus' => (int)db()->query('SELECT COUNT(*) FROM appel_personnes x JOIN appels a ON a.id=x.appel_id WHERE a.fini IS NULL AND x.vu IS NOT NULL')->fetchColumn()]); exit; }
    if ($p === 'vivant') { http_response_code(204); exit; } // garde la session ouverte pendant qu'on écrit
    if ($p === 'maj-etat' && peut($moi, 'systeme')) { $m = maj_etat(); header('Content-Type: application/json'); echo json_encode(['version' => version(), 'phase' => $m['phase'], 'erreur' => $m['erreur']]); exit; }
    if (a2f_demandee($moi) && !in_array($p, ['profil', 'plus'], true)) aller('?p=profil#a2f');
    if ($p === 'image' && peut($moi, 'encyclo.voir')) envoyer_image();
    if ($p === 'journal') $p = 'activite'; // ancienne adresse
    [$menu, $droit] = SOUS_ECRANS[$p] ?? [$p, null];
    if (isset(SOUS_ECRANS[$p]) ? ($droit !== '' && !peut($moi, $droit)) : !isset(menu($moi)[$p])) { http_response_code(403); page('Accès refusé', entete('Accès refusé') . '<p class="vide">Ton rôle ne permet pas d\'ouvrir cette page.</p>', $moi); exit; }
    $titre = ECRANS[$menu][0] ?? 'Plus';
    if (ecran_admin($p) || ecran_admin($menu)) {
        if (!admin_ouvert()) { http_response_code(403); page($titre, ecran_admin_bloque(), $moi, $p); exit; }
        if (!admin_confirme()) { page($titre, ecran_confirmer($moi, $menu), $moi, $p); exit; }
        $_SESSION['confirme'] = time();
    }
    if ($p === 'historique-stock-csv') envoyer_historique();
    if ($p === 'sauvegarde-fichier') envoyer_sauvegarde();
    $_SESSION['saisie_page'] = $_SESSION['saisie'] ?? null; unset($_SESSION['saisie']);
    try { $c = ('ecran_' . str_replace('-', '_', $p))($moi); } catch (Refus $x) { http_response_code(404); $c = entete('Introuvable') . '<p class="vide">' . e($x->getMessage()) . '</p>'; }
    unset($_SESSION['saisie_page']);
    page($titre, $c, $moi, $menu);
} catch (Throwable $x) {
    error_log((string)$x); http_response_code(500);
    page('Problème', '<div class="boite"><h1>Un problème est survenu</h1><p>La base de données démarre peut-être encore. Attends quelques secondes puis recharge la page.</p><a class="bouton plein" href="?">Recharger</a></div>');
}

function connexion(bool $poste): void {
    $login = ''; $a = $_SESSION['a2f'] ?? null; if ($a && ($a['le'] < time() - 300 || ($_GET['p'] ?? '') === 'annuler')) { unset($_SESSION['a2f']); $a = null; }
    if ($a) { // deuxième étape : le code du téléphone
        if ($poste) try {
            verifier_jeton(); $u = q('SELECT * FROM users WHERE id=? AND actif=1', [$a['uid']])->fetch(); exiger($u && $u['totp'] !== null && hash_equals($a['empreinte'], hash('sha256', $u['pass_hash'])), 'Recommence la connexion.'); exiger(!trop_d_essais($u['login']), 'Trop d\'essais. Attends 5 minutes.');
            if (!verifier_a2f($u, post('code', 20))) { q('INSERT INTO login_failures (login) VALUES (?)', [$u['login']]); throw new Refus('Code incorrect ou déjà utilisé.'); }
            q('DELETE FROM login_failures WHERE login=?', [$u['login']]); ouvrir_session($u); journal('S\'est connecté avec la double vérification', $u); aller('?p=tableau');
        } catch (Refus $x) { message($x->getMessage(), true); }
        page('Connexion', '<div class="boite"><img src="logo.svg" alt=""><h1>Double vérification</h1><p>Tape le code affiché par l\'appli de ton téléphone, ou un code de secours.</p>' . ouvrir_form('code') . saisie('code', 'Code', '', 'required autofocus autocomplete="one-time-code" maxlength="20"') . '<button class="plein large">Continuer</button></form><p><a href="?p=annuler">Revenir à la connexion</a></p></div>'); return;
    }
    if ($poste) try {
        verifier_jeton(); $login = mb_strtolower(post('login', 60));
        exiger(!trop_d_essais($login), 'Trop d\'essais. Attends 5 minutes.');
        $u = q('SELECT * FROM users WHERE login=? AND actif=1', [$login])->fetch();
        $ok = password_verify((string)($_POST['mdp'] ?? ''), $u['pass_hash'] ?? password_hash('x', PASSWORD_DEFAULT));
        if (!$u || !$ok) { q('INSERT INTO login_failures (login) VALUES (?)', [$login]); throw new Refus('Identifiant ou mot de passe incorrect.'); }
        if ($u['totp'] !== null) { session_regenerate_id(true); $_SESSION['a2f'] = ['uid' => $u['id'], 'le' => time(), 'empreinte' => hash('sha256', $u['pass_hash'])]; aller('?'); }
        q('DELETE FROM login_failures WHERE login=?', [$login]);
        ouvrir_session($u); journal('S\'est connecté', $u); aller('?p=tableau');
    } catch (Refus $x) { message($x->getMessage(), true); }
    page('Connexion', '<div class="boite"><img src="logo.svg" alt=""><h1>' . e(reglage('centre', "Centre d'accueil")) . '</h1><p>Connecte-toi pour continuer.</p>' . ouvrir_form('connexion') . saisie('login', 'Identifiant', $login, 'required autofocus autocapitalize="none" autocomplete="username"') . saisie('mdp', 'Mot de passe', '', 'type="password" required autocomplete="current-password"') . '<button class="plein large">Se connecter</button></form></div>');
}
function ouvrir_session(array $u): void { session_regenerate_id(true); $_SESSION = ['uid' => $u['id'], 'vu' => time(), 'empreinte' => hash('sha256', $u['pass_hash']), 'epoque' => reglage('epoque'), 'confirme' => time()]; }

function installation(bool $poste): void {
    $v = ['centre' => '', 'places' => '50', 'prenom' => '', 'nom' => '', 'login' => 'admin'];
    $tests = ['Base de données' => true, 'Chiffrement' => false];
    try { $tests['Chiffrement'] = dechiffrer(chiffrer('ok')) === 'ok'; } catch (Throwable $x) {}
    if ($poste) {
        foreach ($v as $k => $_) $v[$k] = post($k, 120);
        try {
            verifier_jeton(); if (($_POST['action'] ?? '') === 'restaurer') { $m = restaurer(fichier_restaure(), (string)($_POST['mdp'] ?? '')); journal("A restauré la sauvegarde du {$m['le']} à l'installation"); $_SESSION = []; message('Restauration terminée. Connecte-toi avec un compte de la sauvegarde.'); aller('?'); }
            $l = mb_strtolower($v['login']); $m = (string)($_POST['mdp'] ?? '');
            exiger(!in_array(false, $tests, true), 'Une vérification a échoué. Relance le fichier d\'installation.');
            exiger($v['centre'] !== '' && $v['nom'] !== '' && $v['prenom'] !== '', 'Remplis le nom du centre, ton prénom et ton nom.'); verifier_login($l); $places = entier('places'); verifier_mdp($m);
            exiger($m === ($_POST['mdp2'] ?? ''), 'Les deux mots de passe sont différents.');
            migrer(); regler('centre', mb_substr($v['centre'], 0, 80)); regler('places', (string)$places);
            q("INSERT INTO people (nom,prenom,type,fonction,remarque) VALUES (?,?,'equipe','Administrateur','')", [$v['nom'], $v['prenom']]);
            $n = (int)db()->lastInsertId(); q("INSERT INTO passages (person_id,type,detail) VALUES (?,'arrivee','installation du logiciel')", [$n]);
            q('INSERT INTO users (nom,login,pass_hash,role_id,person_id) VALUES (?,?,?,1,?)', [mb_substr($v['prenom'] . ' ' . $v['nom'], 0, 120), $l, password_hash($m, PASSWORD_DEFAULT), $n]);
            $u = q('SELECT * FROM users WHERE login=?', [$l])->fetch(); ouvrir_session($u); journal('A terminé l\'installation', $u);
            message('Installation terminée. Tu es la personne n° 1 du camp. Enregistre les autres, puis crée leurs comptes.'); aller('?p=entrees');
        } catch (Refus $x) { message($x->getMessage(), true); }
    }
    $t = ''; foreach ($tests as $k => $ok) $t .= '<li><span>' . $k . '</span><span class="puce' . ($ok ? '' : ' rouge') . '">' . ($ok ? 'OK' : 'Problème') . '</span></li>';
    page('Installation', '<div class="boite grande"><img src="logo.svg" alt=""><h1>Bienvenue</h1><p>Encore quelques réglages et le logiciel est prêt.</p><ul class="liste">' . $t . '</ul>' . ouvrir_form('installer')
        . '<h2>Ton centre</h2><div class="deux">' . saisie('centre', 'Nom du centre', $v['centre'], 'required maxlength="80"') . saisie('places', 'Nombre de places', $v['places'], 'type="number" min="0" max="1000000" required') . '</div><h2>Compte administrateur</h2><div class="deux">'
        . saisie('prenom', 'Ton prénom', $v['prenom'], 'required maxlength="60"') . saisie('nom', 'Ton nom', $v['nom'], 'required maxlength="60"') . saisie('login', 'Identifiant', $v['login'], 'required maxlength="60" autocapitalize="none"') . saisie('mdp', 'Mot de passe', '', 'type="password" required minlength="10" autocomplete="new-password"', '10 caractères minimum.') . saisie('mdp2', 'Confirme le mot de passe', '', 'type="password" required minlength="10" autocomplete="new-password"') . '</div><button class="plein large">Terminer l\'installation</button></form><details><summary>J\'ai déjà une sauvegarde</summary>' . str_replace('<form ', '<form enctype="multipart/form-data" ', ouvrir_form('restaurer')) . '<label class="champ"><span>Fichier .centre</span><input type="file" name="fichier" accept=".centre" required></label>' . saisie('mdp', 'Mot de passe de la sauvegarde', '', 'type="password" required autocomplete="off"') . '<button class="plein large">Restaurer</button></form></details></div>');
}
