<?php
// Rôles, droits et protection de la zone admin.
const DROITS = [
    'personnes.voir' => 'Voir les personnes', 'personnes.modifier' => 'Modifier les fiches des personnes', 'entrees' => 'Gérer les arrivées, sorties, départs et postes', 'medical' => 'Lire et écrire les dossiers médicaux',
    'stock.voir' => 'Voir le stock', 'stock.modifier' => 'Modifier et scanner le stock',
    'appel' => 'Faire les fiches d\'appel',
    'planning.voir' => 'Voir le planning', 'planning.modifier' => 'Modifier le planning',
    'encyclo.voir' => "Lire l'encyclopédie", 'encyclo.modifier' => "Écrire dans l'encyclopédie",
    'bord.voir' => 'Lire le journal de bord', 'bord.ecrire' => 'Écrire dans le journal de bord',
    'missions.voir' => 'Lire les missions', 'missions.modifier' => 'Créer et modifier les missions',
    'comptes' => 'Gérer les comptes', 'roles' => 'Gérer les rôles (donne tous les pouvoirs)', 'audit' => "Voir le journal d'activité", 'systeme' => 'Réglages, sécurité et mises à jour',
];
const DROITS_ADMIN = ['comptes', 'roles', 'audit', 'systeme'];
const NIVEAUX_ADMIN = ['local' => 'Uniquement sur cet ordinateur (conseillé)', 'reseau' => 'Aussi depuis le réseau local', 'ferme' => 'Fermée partout'];

function charger_droits(array $u): array {
    $r = q('SELECT nom, droits FROM roles WHERE id=?', [$u['role_id']])->fetch();
    $u['role_nom'] = $r['nom'] ?? ''; $u['droits'] = array_values(array_intersect(explode(',', $r['droits'] ?? ''), array_keys(DROITS)));
    return $u;
}
function peut(array $moi, string ...$d): bool { return (bool)array_intersect($d, $moi['droits']); }

// D'où vient la visite. Le serveur web pose CENTRE_ZONE lui-même : un visiteur ne peut pas le falsifier.
function zone(): string {
    $z = $_SERVER['CENTRE_ZONE'] ?? null;
    if ($z === null) $z = in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true) ? 'local' : 'reseau';
    return $z === 'local' ? 'local' : 'reseau';
}
function admin_niveau(): string { $n = reglage('admin_acces', 'local'); return isset(NIVEAUX_ADMIN[$n]) ? $n : 'local'; }
// Sans connexion chiffrée, la zone admin reste fermée depuis le réseau : le mot de passe passerait en clair.
function admin_ouvert(): bool { $n = admin_niveau(); return ($n === 'reseau' && (zone() === 'local' || !empty($_SERVER['HTTPS']))) || ($n === 'local' && zone() === 'local'); }
function admin_confirme(): bool { return time() - ($_SESSION['confirme'] ?? 0) < 600; }

// Raccourci « Rouvrir la zone admin » : il dépose un fichier que seul cet ordinateur peut créer.
function rouvrir_admin_si_demande(): void {
    $f = getenv('CENTRE_MAJ') ? getenv('CENTRE_MAJ') . '/ouvrir-admin' : '';
    if ($f && is_file($f) && @unlink($f)) { regler('admin_acces', 'local'); journal("Zone admin rouverte depuis l'ordinateur"); }
}

function trop_d_essais(string $login): bool {
    q('DELETE FROM login_failures WHERE le < NOW() - INTERVAL 1 DAY');
    return (int)q('SELECT COUNT(*) FROM login_failures WHERE login=? AND le > NOW() - INTERVAL 5 MINUTE', [$login])->fetchColumn() >= (int)reglage('essais', '5');
}
function ecran_confirmer(array $moi, string $retour): string {
    return '<div class="centre"><section class="etroit"><h1>Zone admin</h1><p class="aide">Pour protéger cette zone, tape ton mot de passe. Elle reste ouverte 10 minutes après ta dernière action.</p>'
        . ouvrir_form('confirmer') . cache('retour', $retour) . saisie('mdp', 'Mot de passe', '', 'type="password" required autofocus autocomplete="current-password"') . '<button class="plein large">Continuer</button></form></section></div>';
}
function confirmer(array $moi): string {
    exiger(!trop_d_essais($moi['login']), "Trop d'essais. Attends 5 minutes.");
    if (!password_verify((string)($_POST['mdp'] ?? ''), $moi['pass_hash'])) { q('INSERT INTO login_failures (login) VALUES (?)', [$moi['login']]); journal('Mot de passe faux pour la zone admin'); throw new Refus('Mot de passe incorrect.'); }
    $_SESSION['confirme'] = time(); $r = post('retour', 40);
    return '?p=' . (preg_match('/^[a-z-]+$/', $r) ? $r : 'tableau');
}
function ecran_admin_bloque(): string {
    return entete('Zone admin bloquée') . '<p class="vide">' . (admin_niveau() === 'ferme'
        ? "La zone admin est fermée. Pour la rouvrir, va sur l'ordinateur où le logiciel est installé et lance " . (maj_windows() ? 'le raccourci « Rouvrir la zone admin » du menu Démarrer.' : 'la commande <code>bash ~/centre-accueil/rouvrir-admin.sh</code>.')
        : (admin_niveau() === 'reseau' ? 'La connexion chiffrée est coupée : la zone admin ne s\'ouvre alors que' : "La zone admin s'ouvre seulement") . " sur l'ordinateur où le logiciel est installé.") . '</p>';
}
