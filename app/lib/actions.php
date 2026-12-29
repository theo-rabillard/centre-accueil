<?php
// Tout ce qui modifie les données. Chaque action indique les rôles qui y ont droit.
function agir(string $a, array $moi): string {
    // Droit demandé par chaque action ('' = toute personne connectée).
    $d = ['deconnexion' => '', 'mon_mdp' => '', 'confirmer' => '', 'a2f_preparer' => '', 'a2f_activer' => '', 'a2f_retirer' => '',
        'personne_modif' => 'personnes.modifier', 'note_ajout' => 'medical', 'visite_enregistrer' => 'medical', 'dossier_enregistrer' => 'medical', 'constantes_ajout' => 'medical', 'traitement_ajout' => 'medical', 'traitement_arreter' => 'medical', 'prise' => 'medical', 'rdv_ajout' => 'medical', 'rdv_fait' => 'medical',
        'apport_ajout' => 'entrees', 'appel_lancer' => 'entrees', 'appel_vu' => 'entrees', 'appel_badge' => 'entrees', 'appel_finir' => 'entrees', 'creneau_ajout' => 'planning.modifier', 'creneau_suppr' => 'planning.modifier', 'apport_accepter' => 'stock.modifier', 'apport_refuser' => 'stock.modifier', 'lot_jeter' => 'stock.modifier', 'inv_creer' => 'stock.modifier', 'inv_scan' => 'stock.modifier', 'inv_compter' => 'stock.modifier', 'inv_annuler' => 'stock.modifier', 'inv_finir' => 'stock.modifier',
        'appel2_creer' => 'appel', 'appel2_valider' => 'appel', 'appel2_justifier' => 'appel', 'urgence_lancer' => 'entrees', 'plan_ajout' => 'systeme', 'plan_modif' => 'systeme',
        'sauve_faire' => 'systeme', 'sauve_regler' => 'systeme', 'sauve_restaurer' => 'systeme',
        'personne_ajout' => 'entrees', 'personne_sortie' => 'entrees', 'personne_retour' => 'entrees', 'dehors_sortie' => 'entrees', 'dehors_retour' => 'entrees', 'visite_demander' => 'entrees', 'poste_donner' => 'entrees', 'poste_ajout' => 'entrees', 'poste_modif' => 'entrees',
        'stock_ajout' => 'stock.modifier', 'stock_modif' => 'stock.modifier', 'stock_mouvement' => 'stock.modifier', 'scan' => 'stock.modifier', 'stock_codes' => 'stock.modifier',
        'article_enregistrer' => 'encyclo.modifier', 'article_revenir' => 'encyclo.modifier', 'article_archiver' => 'encyclo.modifier', 'article_restaurer' => 'encyclo.modifier', 'image_ajout' => 'encyclo.modifier', 'image_suppr' => 'encyclo.modifier',
        'bord_ajout' => 'bord.ecrire', 'mission_enregistrer' => 'missions.modifier', 'compte_ajout' => 'comptes', 'compte_modif' => 'comptes', 'compte_relier' => 'comptes', 'appareil_valider' => 'systeme', 'appareil_refuser' => 'systeme', 'appareil_retirer' => 'systeme', 'appareil_regle' => 'systeme', 'appareil_ouvrir' => 'systeme', 'role_ajout' => 'roles', 'role_modif' => 'roles', 'role_suppr' => 'roles',
        'secu_reseau' => 'systeme', 'secu_admin' => 'systeme', 'secu_regles' => 'systeme', 'secu_deconnecter' => 'systeme', 'reglages' => 'systeme', 'maj_verifier' => 'systeme', 'maj_installer' => 'systeme'][$a] ?? null;
    exiger($d !== null && ($d === '' || peut($moi, $d)), "Ton rôle ne permet pas de faire ça.");
    if (in_array($d, DROITS_ADMIN, true)) {
        exiger(admin_ouvert(), "La zone admin est bloquée ici."); exiger(admin_confirme(), 'Pour continuer, tape ton code puis recommence.'); $_SESSION['confirme'] = time();
    }
    if ($d === 'medical') { exiger(medical_confirme(), 'Les dossiers médicaux se sont verrouillés. Tape ton code, ton texte est gardé.'); $_SESSION['confirme_med'] = time(); }
    $id = (int)($_POST['id'] ?? 0);
    if (str_starts_with($a, 'a2f_')) return actions_a2f($a, $moi);
    if (str_starts_with($a, 'appareil_')) return actions_appareils($a, $moi, $id);
    if (str_starts_with($a, 'sauve_')) return actions_sauvegarde($a, $moi);
    if (str_starts_with($a, 'inv_')) return actions_inventaire($a, $moi, $id);
    if (str_starts_with($a, 'appel2_')) return actions_feuilles($a, $moi, $id);
    if (str_starts_with($a, 'urgence_') || str_starts_with($a, 'plan_')) return actions_urgence($a, $moi, $id);
    if (str_starts_with($a, 'apport_')) return actions_apports($a, $moi, $id);
    if (str_starts_with($a, 'appel_') || $d === 'planning.modifier') return actions_planning($a, $moi, $id);
    if ($d === 'medical' && !in_array($a, ['note_ajout', 'visite_enregistrer'], true)) return actions_sante($a, $moi, $id);
    if (in_array($d, DROITS_ADMIN, true)) return actions_admin($a, $moi, $id);
    if ($d === 'entrees') return actions_entrees($a, $moi, $id);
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

        case 'personne_modif':
            $p = personne($id); $v = lire_personne(); db()->beginTransaction();
            q('UPDATE people SET nom=?,prenom=?,naissance=?,telephone=?,provenance=?,famille=?,emplacement=?,remarque=?,type=?,fonction=?,matricule=?,ancien_poste=?,etudes=?,competences=? WHERE id=?', [...$v, $id]);
            q('UPDATE users SET nom=? WHERE person_id=?', [mb_substr(trim($v[1] . ' ' . $v[0]), 0, 120), $id]); if ($p['emplacement'] !== $v[6]) passage($id, 'emplacement', $v[6] ?: 'aucun', $moi);
            db()->commit(); journal("A modifié la personne n° $id"); message('Fiche modifiée.'); return "?p=personne&id=$id";
        case 'visite_enregistrer': return enregistrer_visite($moi, $id);
        case 'note_ajout':
            personne($id); $c = post('contenu', 8000); exiger($c !== '', 'La note est vide.');
            $t = in_array($_POST['type'] ?? '', TYPES_NOTE, true) ? $_POST['type'] : TYPES_NOTE[0];
            q('INSERT INTO medical_notes (person_id,type,contenu_chiffre,user_id) VALUES (?,?,?,?)', [$id, $t, chiffrer($c), $moi['id']]);
            journal("A ajouté une note médicale au dossier n° $id"); message('Note médicale ajoutée.'); return "?p=personne&id=$id";

    }
    return '?';
}
// Lit et vérifie les champs d'une fiche, dans l'ordre des colonnes utilisées par personne_ajout et personne_modif.
function lire_personne(): array {
    $n = post('naissance') ?: null;
    if ($n !== null) { $d = DateTime::createFromFormat('!Y-m-d', $n); exiger($d && $d->format('Y-m-d') === $n && $d <= new DateTime() && $d->format('Y') >= 1900, 'La date de naissance est incorrecte.'); }
    $nom = post('nom', 120); $prenom = post('prenom', 120); exiger($nom !== '' && $prenom !== '', 'Le nom et le prénom sont obligatoires. Mets « Inconnu » si besoin.');
    return [$nom, $prenom, $n, post('telephone', 40), post('provenance'), post('famille', 120), post('emplacement', 80), post('remarque', 2000), isset(TYPES_PERSONNE[post('type')]) ? post('type') : 'accueilli', post('fonction', 80), post('matricule', 60), post('ancien_poste'), post('etudes'), post('competences', 300)];
}
const TYPES_NOTE = ['Examen', 'Soin', 'Traitement', 'Allergie', 'Orientation'];
function entier(string $k): int {
    $v = filter_var($_POST[$k] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 1000000]]);
    exiger($v !== false, 'Un des nombres est incorrect.'); return $v;
}
function personne(int $id): array { $p = q('SELECT * FROM people WHERE id=?', [$id])->fetch(); exiger((bool)$p, 'Personne introuvable.'); return $p; }
