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
    $u['droits_role'] = $u['droits']; $u['sensible'] = peut($u, 'medical', ...DROITS_ADMIN); // 2FA et appareil validé obligatoires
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

// Raccourcis de l'ordinateur principal : ils déposent un fichier que seul cet ordinateur peut créer.
function rouvrir_admin_si_demande(): void {
    if (!($d = getenv('CENTRE_MAJ'))) return;
    if (is_file("$d/ouvrir-admin") && @unlink("$d/ouvrir-admin")) { regler('admin_acces', 'local'); journal("Zone admin rouverte depuis l'ordinateur"); }
    if (is_file("$d/secours-admin") && @unlink("$d/secours-admin")) { secours_admin(); message('Accès de secours : connecte-toi avec ton compte administrateur, puis refais ta double vérification.'); }
}
// Les dossiers médicaux se verrouillent après 30 minutes sans y toucher.
function medical_confirme(): bool { return time() - ($_SESSION['confirme_med'] ?? 0) < 1800; }
function trop_d_essais(string $login): bool {
    q('DELETE FROM login_failures WHERE le < NOW() - INTERVAL 1 DAY');
    return (int)q('SELECT COUNT(*) FROM login_failures WHERE login=? AND le > NOW() - INTERVAL 5 MINUTE', [$login])->fetchColumn() >= (int)reglage('essais', '5');
}
function ecran_confirmer(array $moi, string $retour, bool $med = false): string {
    return '<div class="centre"><section class="etroit"><h1>' . ($med ? 'Dossiers médicaux' : 'Zone admin') . '</h1><p class="aide">Tape le code affiché par l\'appli de ton téléphone pour déverrouiller. Ça se reverrouille ' . ($med ? '30' : '10') . ' minutes après ta dernière action.</p>'
        . ouvrir_form('confirmer') . cache('retour', $retour) . saisie('code', 'Code à 6 chiffres', '', 'required autofocus inputmode="numeric" autocomplete="one-time-code" maxlength="20"', 'Ou un code de secours.') . '<button class="plein large">Déverrouiller</button></form></section></div>';
}
function confirmer(array $moi): string {
    exiger(!trop_d_essais($moi['login']), "Trop d'essais. Attends 5 minutes."); exiger($moi['totp'] !== null, 'Active d\'abord la double vérification.');
    if (!verifier_a2f($moi, post('code', 20))) { q('INSERT INTO login_failures (login) VALUES (?)', [$moi['login']]); journal('Code faux pour déverrouiller'); throw new Refus('Code incorrect ou déjà utilisé. Attends le code suivant.'); }
    $_SESSION['confirme'] = $_SESSION['confirme_med'] = time(); $r = post('retour', 60);
    return '?p=' . (preg_match('/^[a-z-]+(&id=\d+)?$/', $r) ? $r : 'tableau');
}
function ecran_admin_bloque(): string {
    return entete('Zone admin bloquée') . '<p class="vide">' . (admin_niveau() === 'ferme'
        ? "La zone admin est fermée. Pour la rouvrir, va sur l'ordinateur où le logiciel est installé et lance " . (maj_windows() ? 'le raccourci « Rouvrir la zone admin » du menu Démarrer.' : 'la commande <code>bash ~/centre-accueil/rouvrir-admin.sh</code>.')
        : (admin_niveau() === 'reseau' ? 'La connexion chiffrée est coupée : la zone admin ne s\'ouvre alors que' : "La zone admin s'ouvre seulement") . " sur l'ordinateur où le logiciel est installé. Pour l'ouvrir ici, va sur cet ordinateur, dans Admin puis Appareils, et clique sur « Autoriser un autre PC ». Ouvre ensuite l'adresse en https affichée là-bas.") . '</p>';
}
