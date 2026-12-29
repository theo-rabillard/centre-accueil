<?php
// Tout ce qui modifie les données. Chaque action indique les rôles qui y ont droit.
function agir(string $a, array $moi): string {
    // Droit demandé par chaque action ('' = toute personne connectée).
    $d = ['deconnexion' => '', 'mon_mdp' => '', 'confirmer' => '',
        'personne_ajout' => 'personnes.modifier', 'personne_modif' => 'personnes.modifier', 'personne_sortie' => 'personnes.modifier', 'personne_retour' => 'personnes.modifier', 'note_ajout' => 'medical',
        'stock_ajout' => 'stock.modifier', 'stock_modif' => 'stock.modifier', 'stock_mouvement' => 'stock.modifier', 'scan' => 'stock.modifier', 'stock_codes' => 'stock.modifier',
        'article_enregistrer' => 'encyclo.modifier', 'article_revenir' => 'encyclo.modifier', 'article_archiver' => 'encyclo.modifier', 'article_restaurer' => 'encyclo.modifier', 'image_ajout' => 'encyclo.modifier', 'image_suppr' => 'encyclo.modifier',
        'bord_ajout' => 'bord.ecrire', 'mission_enregistrer' => 'missions.modifier', 'compte_ajout' => 'comptes', 'compte_modif' => 'comptes', 'role_ajout' => 'roles', 'role_modif' => 'roles', 'role_suppr' => 'roles',
        'secu_reseau' => 'systeme', 'secu_admin' => 'systeme', 'secu_regles' => 'systeme', 'secu_deconnecter' => 'systeme', 'reglages' => 'systeme', 'maj_verifier' => 'systeme', 'maj_installer' => 'systeme'][$a] ?? null;
    exiger($d !== null && ($d === '' || peut($moi, $d)), "Ton rôle ne permet pas de faire ça.");
    if (in_array($d, DROITS_ADMIN, true)) {
        exiger(admin_ouvert(), "La zone admin est bloquée ici."); exiger(admin_confirme(), 'Pour continuer, confirme ton mot de passe puis recommence.'); $_SESSION['confirme'] = time();
    }
    $id = (int)($_POST['id'] ?? 0);
    if (in_array($d, DROITS_ADMIN, true)) return actions_admin($a, $moi, $id);
    if ($d === 'stock.modifier') return actions_stock($a, $moi, $id);
    if ($d === 'encyclo.modifier') return actions_encyclo($a, $moi, $id);
    if (in_array($d, ['bord.ecrire', 'missions.modifier'], true)) return actions_bord($a, $moi, $id);
    switch ($a) {
        case 'confirmer': return confirmer($moi);
        case 'deconnexion':
            $_SESSION = []; session_regenerate_id(true); return '?';
        case 'mon_mdp':
            exiger(password_verify((string)($_POST['ancien'] ?? ''), $moi['pass_hash']), 'Le mot de passe actuel est faux.');
            $m = (string)($_POST['mdp'] ?? ''); verifier_mdp($m);
            $h = password_hash($m, PASSWORD_DEFAULT);
            q('UPDATE users SET pass_hash=? WHERE id=?', [$h, $moi['id']]);
            session_regenerate_id(true); $_SESSION['empreinte'] = hash('sha256', $h);
            journal('A changé son mot de passe'); message('Mot de passe changé.'); return '?p=profil';

        case 'personne_ajout': case 'personne_modif':
            $n = $_POST['naissance'] ?? ''; $n = is_string($n) && $n !== '' ? $n : null;
            if ($n !== null) { $d = DateTime::createFromFormat('!Y-m-d', $n); exiger($d && $d->format('Y-m-d') === $n && $d <= new DateTime() && $d->format('Y') >= 1900, 'La date de naissance est incorrecte.'); }
            $v = [post('nom', 120), post('prenom', 120), $n, post('telephone', 40), post('provenance'), post('famille', 120), post('emplacement', 80), post('remarque', 2000), isset(TYPES_PERSONNE[$_POST['type'] ?? '']) ? $_POST['type'] : 'accueilli', post('fonction', 80)];
            exiger($v[0] !== '' && $v[1] !== '', 'Le nom et le prénom sont obligatoires. Mets « Inconnu » si besoin.');
            if ($a === 'personne_ajout') {
                q('INSERT INTO people (nom,prenom,naissance,telephone,provenance,famille,emplacement,remarque,type,fonction,cree_par) VALUES (?,?,?,?,?,?,?,?,?,?,?)', [...$v, $moi['id']]);
                $id = (int)db()->lastInsertId(); journal("A enregistré la personne n° $id"); message("Personne enregistrée, dossier n° $id.");
            } else {
                personne($id); q('UPDATE people SET nom=?,prenom=?,naissance=?,telephone=?,provenance=?,famille=?,emplacement=?,remarque=?,type=?,fonction=? WHERE id=?', [...$v, $id]);
                q('UPDATE users SET nom=? WHERE person_id=?', [mb_substr(trim($v[1] . ' ' . $v[0]), 0, 120), $id]);
                journal("A modifié la personne n° $id"); message('Fiche modifiée.');
            }
            return "?p=personne&id=$id";
        case 'personne_sortie':
            personne($id); $s = q('UPDATE people SET sortie=NOW(), destination=? WHERE id=? AND sortie IS NULL', [post('destination'), $id]);
            exiger($s->rowCount() > 0, 'Cette personne est déjà sortie.');
            journal("A noté la sortie de la personne n° $id"); message('Sortie enregistrée.'); return "?p=personne&id=$id";
        case 'personne_retour':
            personne($id); $s = q("UPDATE people SET sortie=NULL, destination='' WHERE id=? AND sortie IS NOT NULL", [$id]);
            exiger($s->rowCount() > 0, 'Cette personne est déjà présente.');
            journal("A noté le retour de la personne n° $id"); message('La personne est de nouveau présente.'); return "?p=personne&id=$id";

        case 'note_ajout':
            personne($id); $c = post('contenu', 8000); exiger($c !== '', 'La note est vide.');
            $t = in_array($_POST['type'] ?? '', TYPES_NOTE, true) ? $_POST['type'] : TYPES_NOTE[0];
            q('INSERT INTO medical_notes (person_id,type,contenu_chiffre,user_id) VALUES (?,?,?,?)', [$id, $t, chiffrer($c), $moi['id']]);
            journal("A ajouté une note médicale au dossier n° $id"); message('Note médicale ajoutée.'); return "?p=personne&id=$id";

    }
    return '?';
}
const TYPES_NOTE = ['Examen', 'Soin', 'Traitement', 'Allergie', 'Orientation'];
function entier(string $k): int {
    $v = filter_var($_POST[$k] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 1000000]]);
    exiger($v !== false, 'Un des nombres est incorrect.'); return $v;
}
function personne(int $id): array { $p = q('SELECT * FROM people WHERE id=?', [$id])->fetch(); exiger((bool)$p, 'Personne introuvable.'); return $p; }
