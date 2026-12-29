<?php
// Zone admin : comptes, rôles, sécurité et réglages.
function roles(): array { $l = []; foreach (db()->query('SELECT r.*, (SELECT COUNT(*) FROM users WHERE role_id=r.id) nb FROM roles r ORDER BY protege DESC, nom') as $r) $l[$r['id']] = $r + ['liste' => explode(',', $r['droits'])]; return $l; }
// Sans le droit « Gérer les rôles », on ne peut donner ni accès admin ni accès médical.
function roles_donnables(array $moi): array { return array_filter(roles(), fn($r) => peut($moi, 'roles') || !array_intersect($r['liste'], [...DROITS_ADMIN, 'medical'])); }
function nom_personne(array $p): string { return trim($p['prenom'] . ' ' . $p['nom']); }
function choix_personne(int $sel = 0): string {
    $g = ['equipe' => '', 'accueilli' => ''];
    foreach (db()->query('SELECT p.* FROM people p LEFT JOIN users u ON u.person_id=p.id WHERE u.id IS NULL AND p.sortie IS NULL AND p.statut=\'admis\' ORDER BY p.nom, p.prenom') as $p)
        $g[$p['type'] === 'equipe' ? 'equipe' : 'accueilli'] .= '<option value="' . $p['id'] . '"' . ($p['id'] == $sel ? ' selected' : '') . '>' . e(nom_personne($p) . ' (n° ' . $p['id'] . ($p['fonction'] ? ', ' . $p['fonction'] : '') . ')') . '</option>';
    return '<label class="champ"><span>Personne *</span><select name="person_id" required><option value="">Choisir…</option>' . ($g['equipe'] ? '<optgroup label="Équipe du camp">' . $g['equipe'] . '</optgroup>' : '') . ($g['accueilli'] ? '<optgroup label="Personnes accueillies">' . $g['accueilli'] . '</optgroup>' : '') . '</select><small>La personne doit d\'abord être enregistrée, présente, et acceptée par le médecin.</small></label>';
}
function personne_pour_compte(): array {
    $p = personne((int)($_POST['person_id'] ?? 0)); exiger($p['sortie'] === null, "Cette personne n'est plus au camp."); exiger($p['statut'] === 'admis', "Le médecin doit d'abord accepter cette personne.");
    exiger(!q('SELECT 1 FROM users WHERE person_id=?', [$p['id']])->fetch(), 'Cette personne a déjà un compte.'); return $p;
}
function ecran_comptes(array $moi): string {
    $don = roles_donnables($moi); $noms = array_map(fn($r) => $r['nom'], $don); $d = '';
    $libre = (bool)db()->query('SELECT 1 FROM people p LEFT JOIN users u ON u.person_id=p.id WHERE u.id IS NULL AND p.sortie IS NULL AND p.statut=\'admis\' LIMIT 1')->fetch();
    $pre = (int)lire('personne'); $h = entete('Comptes', $libre ? bouton_dialogue('ajout', 'Créer un compte') : '');
    if (!$libre) $h .= '<div class="message ligne"><span>Pour créer un compte, enregistre d\'abord la personne dans le camp.</span>' . (peut($moi, 'entrees') ? '<a class="bouton plein" href="?p=arrivee">Enregistrer une personne</a>' : '') . '</div>';
    $h .= '<table><thead><tr><th>Personne</th><th>Identifiant</th><th>Rôle</th><th>État</th><th></th></tr></thead><tbody>';
    foreach (db()->query('SELECT u.*, r.nom role_nom, p.sortie FROM users u JOIN roles r ON r.id=u.role_id LEFT JOIN people p ON p.id=u.person_id ORDER BY u.actif DESC, u.nom') as $u) {
        $n = $u['id']; $soi = $n == $moi['id']; $gerable = isset($don[$u['role_id']]);
        $h .= '<tr><td data-t="Personne"><b>' . e($u['nom']) . '</b></td><td data-t="Identifiant">' . e($u['login']) . '</td><td data-t="Rôle"><span class="puce">' . e($u['role_nom']) . '</span></td><td data-t="État">'
            . ($u['actif'] ? ($u['person_id'] === null ? '<span class="puce rouge">À relier à une personne</span>' : ($u['sortie'] ? '<span class="puce rouge">Sorti du camp</span>' : 'Actif')) : 'Désactivé') . '</td><td class="actions">' . ($gerable ? ($u['person_id'] === null ? bouton_dialogue("l$n", 'Relier à une personne') : '') . bouton_dialogue("c$n", 'Modifier', 'ton') : '') . '</td></tr>';
        if (!$gerable) continue;
        $lien = '<p class="aide">' . ($u['person_id'] !== null ? 'Relié à la personne n° ' . $u['person_id'] . '. ' : 'Relié à personne. ') . 'L\'identifiant est toujours prenom.nom.</p>' . bouton_dialogue("l$n", $u['person_id'] === null ? 'Relier à une personne' : 'Changer de personne', 'texte');
        $d .= dlg("l$n", 'Relier « ' . $u['login'] . ' » à une personne', 'compte_relier', cache('id', $n) . ($libre ? str_replace([' required>', 'Personne *'], ['>', 'Personne déjà enregistrée'], choix_personne()) . '<p class="ou">ou</p>' : '') . '<fieldset><legend>Créer sa fiche maintenant</legend><div class="deux">' . saisie('prenom', 'Prénom', '', 'maxlength="120"') . saisie('nom', 'Nom', '', 'maxlength="120"') . '</div></fieldset><p class="aide">Le compte prendra l\'identifiant prenom.nom. L\'ancien marchera encore pour se connecter.</p>', 'Relier');
        $d .= dlg("c$n", 'Compte ' . $u['login'], 'compte_modif', cache('id', $n) . $lien . ($soi ? '<p class="aide">C\'est ton compte : tu ne peux pas changer ton propre rôle.</p>' : choix('role_id', 'Rôle', $noms, (string)$u['role_id']) . saisie('mdp', 'Nouveau mot de passe', '', 'type="password" autocomplete="new-password"', 'Laisse vide pour ne pas le changer.') . '<label class="case"><input type="checkbox" name="actif" ' . ($u['actif'] ? 'checked' : '') . '> Compte actif</label>' . ($u['totp'] !== null ? '<label class="case"><input type="checkbox" name="sans_a2f"> Retirer sa double vérification (téléphone perdu)</label>' : '')), 'Enregistrer');
    }
    return $h . '</tbody></table>' . $d . ($libre ? str_replace('<dialog id="ajout"', '<dialog id="ajout"' . ($pre ? ' data-auto' : ''), dlg('ajout', 'Créer un compte', 'compte_ajout', choix_personne($pre) . '<p class="aide">L\'identifiant est créé tout seul : prenom.nom.</p>' . choix('role_id', 'Rôle', $noms, '3') . saisie('mdp', 'Mot de passe *', '', 'type="password" required autocomplete="new-password"', reglage('mdp_min', '10') . ' caractères minimum.') . '<p class="aide">Un administrateur ou un médecin devra activer la double vérification, puis tu valideras son appareil dans Appareils.</p>', 'Créer')) : '');
}
function ecran_roles(array $moi): string {
    $cases = function (array $l): string {
        $h = ''; foreach (['Le camp' => array_diff(array_keys(DROITS), DROITS_ADMIN), 'Zone admin' => DROITS_ADMIN] as $t => $ds) { $h .= "<fieldset><legend>$t</legend>"; foreach ($ds as $d) $h .= '<label class="case"><input type="checkbox" name="droits[]" value="' . $d . '"' . (in_array($d, $l, true) ? ' checked' : '') . '> ' . e(DROITS[$d]) . '</label>'; $h .= '</fieldset>'; }
        return $h;
    };
    $h = entete('Rôles', bouton_dialogue('ajout', 'Créer un rôle')) . '<div class="grille">'; $d = '';
    foreach (roles() as $r) {
        $h .= '<section><div class="ligne"><h2>' . e($r['nom']) . '</h2>' . ($r['protege'] ? '<span class="puce">Protégé</span>' : bouton_dialogue('r' . $r['id'], 'Modifier', 'ton')) . '</div><p class="aide">' . $r['nb'] . ' compte' . ($r['nb'] > 1 ? 's' : '') . '</p><ul class="coches">';
        foreach (DROITS as $k => $t) if (in_array($k, $r['liste'], true)) $h .= '<li>' . e($t) . '</li>';
        $h .= '</ul>' . (!$r['protege'] && !$r['nb'] ? ouvrir_form('role_suppr') . cache('id', $r['id']) . '<button class="texte">Supprimer ce rôle</button></form>' : '') . '</section>';
        if (!$r['protege']) $d .= dlg('r' . $r['id'], 'Modifier le rôle', 'role_modif', cache('id', $r['id']) . saisie('nom', 'Nom *', $r['nom'], 'required maxlength="60"') . $cases($r['liste']), 'Enregistrer');
    }
    return $h . '</div>' . $d . dlg('ajout', 'Créer un rôle', 'role_ajout', saisie('nom', 'Nom *', '', 'required maxlength="60" placeholder="Cuisinier, Éclaireur…"') . $cases([]), 'Créer');
}
function reseau_voulu(): array { $j = @json_decode((string)@file_get_contents(getenv('CENTRE_MAJ') . '/reseau.json'), true); return (is_array($j) ? $j : []) + ['actif' => false, 'chiffre' => true]; }
function reseau_etat(): array {
    if (!maj_windows()) return ['actif' => getenv('CENTRE_RESEAU') === '1', 'chiffre' => getenv('CENTRE_CHIFFRE') !== '0', 'adresses' => [], 'erreur' => '', 'attente' => false];
    $r = reseau_voulu(); $v = $r['actif'];
    $j = @json_decode((string)@file_get_contents(getenv('CENTRE_MAJ') . '/reseau-etat.json'), true);
    $j = (is_array($j) ? $j : []) + ['actif' => false, 'chiffre' => true, 'adresses' => [], 'erreur' => ''];
    return ['attente' => ($v !== $j['actif'] || ($v && $r['chiffre'] !== $j['chiffre'])) && !($v && $j['erreur'])] + $j;
}
function ecran_securite(array $moi): string {
    $n = reseau_etat(); $h = entete('Sécurité') . '<section><h2>Qui peut ouvrir le logiciel ?</h2>';
    if ($n['attente']) $h .= '<p role="status" data-recharge>Changement en cours, quelques secondes…</p><progress></progress>';
    elseif (maj_windows()) {
        $h .= ouvrir_form('secu_reseau') . '<label class="case"><input type="radio" name="reseau" value="0"' . ($n['actif'] ? '' : ' checked') . '> <span><b>Cet ordinateur seulement</b> (localhost)</span></label><label class="case"><input type="radio" name="reseau" value="1"' . ($n['actif'] ? ' checked' : '') . '> <span><b>Tout le réseau local</b> : les autres ordinateurs et téléphones du camp</span></label>'
            . '<p class="aide">À activer seulement sur un réseau de confiance, jamais sur un Wi-Fi public. Windows peut demander d\'autoriser « frankenphp » : coche uniquement « Réseaux privés ».</p><h3>Connexion chiffrée (HTTPS) sur le réseau</h3><label class="case"><input type="radio" name="chiffre" value="1"' . (reseau_voulu()['chiffre'] ? ' checked' : '') . '> <span><b>Activée</b> (conseillé) : le navigateur affiche un avertissement la première fois</span></label><label class="case"><input type="radio" name="chiffre" value="0"' . (reseau_voulu()['chiffre'] ? '' : ' checked') . '> <span><b>Désactivée</b>, pour des essais : pas d\'avertissement</span></label><p class="aide">Désactivée, quelqu\'un sur le même réseau peut lire les mots de passe et les fiches. La zone admin reste alors bloquée depuis le réseau, et sur les autres appareils il faut prendre les codes en photo au lieu de scanner en continu.</p><button class="plein">Enregistrer</button></form>';
    } else $h .= '<p>' . ($n['actif'] ? 'Tout le réseau local.' : 'Cet ordinateur seulement (localhost).') . '</p><p class="aide">Pour changer : « oui » ouvre au réseau, « sans-https » ouvre sans connexion chiffrée (essais seulement), « non » ferme.</p><pre>bash ~/centre-accueil/reseau.sh ' . ($n['actif'] ? 'non' : 'oui') . '</pre>';
    if ($n['erreur']) $h .= '<div class="message erreur">' . e($n['erreur']) . '</div>';
    if ($n['actif'] && $n['adresses']) { $h .= '<p>Adresse à ouvrir sur les autres appareils :</p><ul class="liste">'; foreach ($n['adresses'] as $a) $h .= '<li><b>' . e($a) . '</b><i class="qr petit" data-qr="' . e($a) . '"></i></li>'; $h .= '</ul><p class="aide">Scanne ce QR code avec l\'appareil photo du téléphone ou de la tablette pour ouvrir le logiciel.</p><script src="libs/qrcode.js"></script><script src="scan.js?v=' . e(version()) . '"></script>' . (!$n['chiffre'] ? '<div class="message erreur">Connexion chiffrée désactivée : ne mets aucune vraie donnée.</div>' : '<p class="aide">La connexion est chiffrée. La première fois, le navigateur affiche un avertissement, car le certificat est créé par ton ordinateur : choisis « Avancé » puis « Continuer ».</p>'); }
    $h .= '</section><section><h2>Zone admin</h2><p class="aide">Comptes, rôles, sécurité, journal d\'activité et mises à jour.</p>' . ouvrir_form('secu_admin');
    foreach (NIVEAUX_ADMIN as $k => $t) $h .= '<label class="case"><input type="radio" name="niveau" value="' . $k . '"' . ($k === admin_niveau() ? ' checked' : '') . '> ' . e($t) . '</label>';
    return $h . '<p class="aide">Si tu la fermes partout, tu pourras la rouvrir seulement depuis cet ordinateur, avec ' . (maj_windows() ? 'le raccourci « Rouvrir la zone admin » du menu Démarrer.' : '<code>rouvrir-admin.sh</code>.') . '</p><button class="plein">Enregistrer</button></form></section>'
        . '<section><h2>Connexions</h2>' . ouvrir_form('secu_regles') . '<div class="deux">' . saisie('inactivite', 'Déconnexion après (minutes)', reglage('inactivite', '30'), 'type="number" min="5" max="240" required', 'Sans activité.') . saisie('essais', 'Mots de passe faux avant blocage', reglage('essais', '5'), 'type="number" min="3" max="20" required', 'Le blocage dure 5 minutes.') . saisie('mdp_min', 'Longueur des mots de passe', reglage('mdp_min', '10'), 'type="number" min="10" max="32" required', 'Pour les nouveaux mots de passe.') . '</div><p class="aide">La double vérification est toujours obligatoire pour les administrateurs et les médecins.</p><button class="plein">Enregistrer</button></form></section>'
        . '<section><h2>Urgence</h2><p class="aide">Déconnecte tout le monde tout de suite, sauf toi.</p>' . ouvrir_form('secu_deconnecter') . '<button class="danger">Déconnecter tout le monde</button></form></section>';
}
function ecran_reglages(array $moi): string {
    return entete('Réglages') . '<section><h2>Le centre</h2>' . ouvrir_form('reglages') . saisie('centre', 'Nom du centre', reglage('centre'), 'required maxlength="80"') . saisie('places', 'Nombre de places', reglage('places', '0'), 'type="number" min="0" max="1000000" required', 'Mets 0 pour ne pas afficher les places libres.') . '<button class="plein">Enregistrer</button></form></section>' . maj_section();
}
function ecran_activite(array $moi): string {
    $h = entete("Journal d'activité") . '<p class="aide">Les 300 dernières actions, avec chaque ouverture d\'un dossier médical.</p><table><thead><tr><th>Date</th><th>Qui</th><th>Action</th></tr></thead><tbody>';
    foreach (db()->query('SELECT * FROM journal ORDER BY id DESC LIMIT 300') as $j) $h .= '<tr><td data-t="Date">' . dt($j['le']) . '</td><td data-t="Qui">' . e($j['qui']) . '</td><td data-t="Action">' . e($j['action']) . '</td></tr>';
    return $h . '</tbody></table>';
}

function actions_admin(string $a, array $moi, int $id): string {
    switch ($a) {
        case 'compte_ajout':
            $p = personne_pour_compte(); $l = identifiant_pour($p['prenom'], $p['nom']); $m = (string)($_POST['mdp'] ?? ''); verifier_mdp($m);
            $r = roles_donnables($moi)[(int)($_POST['role_id'] ?? 0)] ?? null; exiger((bool)$r, 'Tu ne peux pas donner ce rôle.');
            q('INSERT INTO users (nom,login,pass_hash,role_id,person_id) VALUES (?,?,?,?,?)', [mb_substr(nom_personne($p), 0, 120), $l, password_hash($m, PASSWORD_DEFAULT), $r['id'], $p['id']]);
            journal("A créé le compte « $l » ({$r['nom']}) pour la personne n° {$p['id']}"); message("Compte créé. Identifiant : $l"); return '?p=comptes';
        case 'compte_relier':
            $u = q('SELECT * FROM users WHERE id=?', [$id])->fetch(); exiger((bool)$u, 'Compte introuvable.'); exiger(isset(roles_donnables($moi)[$u['role_id']]), 'Tu ne peux pas modifier ce compte.'); $pr = post('prenom', 120); $no = post('nom', 120); db()->beginTransaction();
            if (!empty($_POST['person_id'])) $p = personne_pour_compte();
            else { exiger($pr !== '' && $no !== '', 'Choisis une personne, ou tape son prénom et son nom.'); q("INSERT INTO people (nom,prenom,type,remarque,cree_par) VALUES (?,?,'equipe','',?)", [$no, $pr, $moi['id']]); $p = personne((int)db()->lastInsertId()); passage((int)$p['id'], 'arrivee', 'fiche créée avec le compte', $moi); }
            q('UPDATE users SET person_id=?, nom=? WHERE id=?', [$p['id'], mb_substr(nom_personne($p), 0, 120), $id]); $l = donner_identifiant($u, $p['prenom'], $p['nom']); db()->commit(); journal("A relié le compte « {$u['login']} » à la personne n° {$p['id']}, identifiant « $l »"); message('Compte relié à ' . nom_personne($p) . ". Identifiant : $l"); return '?p=comptes';
        case 'compte_modif':
            $u = q('SELECT * FROM users WHERE id=?', [$id])->fetch(); exiger((bool)$u, 'Compte introuvable.'); $don = roles_donnables($moi); exiger(isset($don[$u['role_id']]), 'Tu ne peux pas modifier ce compte.');
            $quoi = [];
            db()->beginTransaction();
            if ($id !== (int)$moi['id']) {
                $r = $don[(int)($_POST['role_id'] ?? 0)] ?? null; exiger((bool)$r, 'Tu ne peux pas donner ce rôle.'); $actif = isset($_POST['actif']) ? 1 : 0; $m = (string)($_POST['mdp'] ?? '');
                if ($m !== '') { verifier_mdp($m); q('UPDATE users SET pass_hash=? WHERE id=?', [password_hash($m, PASSWORD_DEFAULT), $id]); $quoi[] = 'nouveau mot de passe'; }
                if (isset($_POST['sans_a2f']) && $u['totp'] !== null) { q('UPDATE users SET totp=NULL, totp_secours=NULL WHERE id=?', [$id]); $quoi[] = 'double vérification retirée'; }
                q('UPDATE users SET role_id=?, actif=? WHERE id=?', [$r['id'], $actif, $id]); $quoi[] = $r['nom'] . ($actif ? '' : ', désactivé');
            }
            db()->commit(); journal("A modifié le compte « {$u['login']} » : " . (implode(', ', $quoi) ?: 'rien')); message('Compte modifié.'); return '?p=comptes';
        case 'role_ajout': case 'role_modif':
            $nom = post('nom', 60); exiger($nom !== '', 'Le nom du rôle est obligatoire.');
            $l = array_values(array_intersect(array_keys(DROITS), (array)($_POST['droits'] ?? []))); exiger((bool)$l, 'Coche au moins un droit.');
            // Modifier ou lire un dossier suppose de pouvoir voir.
            foreach (['personnes.modifier' => 'personnes.voir', 'entrees' => 'personnes.voir', 'medical' => 'personnes.voir', 'stock.modifier' => 'stock.voir', 'encyclo.modifier' => 'encyclo.voir', 'bord.ecrire' => 'bord.voir', 'missions.modifier' => 'missions.voir'] as $x => $y) if (in_array($x, $l, true) && !in_array($y, $l, true)) $l[] = $y;
            exiger(!q('SELECT 1 FROM roles WHERE nom=? AND id<>?', [$nom, $id])->fetch(), 'Ce rôle existe déjà.');
            if ($a === 'role_ajout') q('INSERT INTO roles (nom,droits) VALUES (?,?)', [$nom, implode(',', $l)]);
            else { exiger((bool)q('SELECT 1 FROM roles WHERE id=? AND protege=0', [$id])->fetch(), 'Ce rôle est protégé.'); q('UPDATE roles SET nom=?, droits=? WHERE id=?', [$nom, implode(',', $l), $id]); }
            journal(($a === 'role_ajout' ? 'A créé' : 'A modifié') . " le rôle « $nom » : " . implode(', ', $l)); message('Rôle enregistré.'); return '?p=roles';
        case 'role_suppr':
            $r = q('SELECT * FROM roles WHERE id=? AND protege=0', [$id])->fetch(); exiger((bool)$r, 'Ce rôle est protégé.'); exiger(!q('SELECT 1 FROM users WHERE role_id=?', [$id])->fetch(), 'Des comptes utilisent encore ce rôle.');
            q('DELETE FROM roles WHERE id=?', [$id]); journal("A supprimé le rôle « {$r['nom']} »"); message('Rôle supprimé.'); return '?p=roles';
        case 'secu_reseau':
            exiger(maj_windows(), 'Sous Linux, utilise reseau.sh.'); $on = ($_POST['reseau'] ?? '') === '1'; $ch = ($_POST['chiffre'] ?? '1') !== '0';
            exiger(@file_put_contents(getenv('CENTRE_MAJ') . '/reseau.json', json_encode(['actif' => $on, 'chiffre' => $ch])) !== false, "Le réglage n'a pas pu être enregistré."); journal($on ? 'A ouvert le logiciel au réseau local' . ($ch ? '' : ', SANS connexion chiffrée') : 'A limité le logiciel à cet ordinateur');
            return '?p=securite'; // le lanceur redémarre le site juste après : ne pas faire attendre la page ici
        case 'secu_admin':
            $n = (string)($_POST['niveau'] ?? ''); exiger(isset(NIVEAUX_ADMIN[$n]), 'Choix incorrect.'); regler('admin_acces', $n); journal('Zone admin : ' . NIVEAUX_ADMIN[$n]); message('Zone admin : ' . mb_strtolower(NIVEAUX_ADMIN[$n]) . '.'); return admin_ouvert() ? '?p=securite' : '?p=tableau';
        case 'secu_regles':
            foreach (['inactivite' => [5, 240], 'essais' => [3, 20], 'mdp_min' => [10, 32]] as $k => [$min, $max]) { $v = entier($k); exiger($v >= $min && $v <= $max, 'Un des nombres est hors limites.'); $s[$k] = $v; }
            foreach ($s as $k => $v) regler($k, (string)$v); journal('A modifié les règles de connexion'); message('Règles enregistrées.'); return '?p=securite';
        case 'secu_deconnecter':
            $e = bin2hex(random_bytes(8)); regler('epoque', $e); $_SESSION['epoque'] = $e; journal('A déconnecté tout le monde'); message('Tout le monde est déconnecté.'); return '?p=securite';
        case 'reglages':
            $c = post('centre', 80); exiger($c !== '', 'Le nom du centre est obligatoire.'); $pl = entier('places');
            regler('centre', $c); regler('places', (string)$pl); journal('A modifié les réglages'); message('Réglages enregistrés.'); return '?p=reglages';
        case 'maj_verifier':
            if (maj_windows()) { $avant = maj_etat()['quand']; maj_demander('verifier'); for ($i = 0; $i < 40 && maj_etat()['quand'] === $avant; $i++) usleep(250000); } else maj_etat(true);
            $m = maj_etat(); if (!$m['erreur']) message($m['nouvelle'] ? "La version {$m['version']} est disponible." : 'Tu as la dernière version.'); return '?p=reglages';
        case 'maj_installer':
            exiger(maj_windows() && maj_etat()['nouvelle'], "Il n'y a pas de mise à jour à installer."); maj_demander('installer'); journal('A lancé la mise à jour vers la version ' . maj_etat()['version']);
            for ($i = 0; $i < 20 && maj_etat()['phase'] === ''; $i++) usleep(250000); return '?p=reglages';
    }
    return '?';
}
