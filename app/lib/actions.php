<?php
// Tout ce qui modifie les données. Chaque action indique les rôles qui y ont droit.
function agir(string $a, array $moi): string {
    $droits = [
        'deconnexion' => array_keys(ROLES), 'mon_mdp' => array_keys(ROLES),
        'personne_ajout' => ['admin', 'accueil'], 'personne_modif' => ['admin', 'accueil'], 'personne_sortie' => ['admin', 'accueil'], 'personne_retour' => ['admin', 'accueil'],
        'stock_ajout' => ['admin', 'stock'], 'stock_modif' => ['admin', 'stock'], 'stock_mouvement' => ['admin', 'stock'],
        'note_ajout' => ['medecin'],
        'compte_ajout' => ['admin'], 'compte_modif' => ['admin'], 'reglages' => ['admin'], 'maj_verifier' => ['admin'], 'maj_installer' => ['admin'],
    ];
    exiger(in_array($moi['role'], $droits[$a] ?? [], true), "Ton accès ne permet pas de faire ça.");
    $id = (int)($_POST['id'] ?? 0);
    switch ($a) {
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
            $v = [post('nom', 120), post('prenom', 120), $n, post('telephone', 40), post('provenance'), post('famille', 120), post('emplacement', 80), post('remarque', 2000)];
            exiger($v[0] !== '' && $v[1] !== '', 'Le nom et le prénom sont obligatoires. Mets « Inconnu » si besoin.');
            if ($a === 'personne_ajout') {
                q('INSERT INTO people (nom,prenom,naissance,telephone,provenance,famille,emplacement,remarque,cree_par) VALUES (?,?,?,?,?,?,?,?,?)', [...$v, $moi['id']]);
                $id = (int)db()->lastInsertId(); journal("A enregistré la personne n° $id"); message("Personne enregistrée, dossier n° $id.");
            } else {
                personne($id); q('UPDATE people SET nom=?,prenom=?,naissance=?,telephone=?,provenance=?,famille=?,emplacement=?,remarque=? WHERE id=?', [...$v, $id]);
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

        case 'stock_ajout': case 'stock_modif':
            $nom = post('nom', 120); $seuil = entier('seuil'); exiger($nom !== '', "Le nom de l'article est obligatoire.");
            exiger(!q('SELECT 1 FROM stock_items WHERE nom=? AND id<>?', [$nom, $id])->fetch(), 'Cet article existe déjà.');
            if ($a === 'stock_ajout') {
                $qte = entier('quantite'); db()->beginTransaction();
                q('INSERT INTO stock_items (nom,categorie,unite,quantite,seuil) VALUES (?,?,?,?,?)', [$nom, post('categorie', 60), post('unite', 30), $qte, $seuil]);
                $id = (int)db()->lastInsertId();
                if ($qte) q('INSERT INTO stock_moves (item_id,delta,motif,user_id) VALUES (?,?,?,?)', [$id, $qte, 'Stock de départ', $moi['id']]);
                journal("A ajouté l'article « $nom »"); db()->commit(); message('Article ajouté.');
            } else {
                q('UPDATE stock_items SET nom=?,categorie=?,unite=?,seuil=? WHERE id=?', [$nom, post('categorie', 60), post('unite', 30), $seuil, $id]);
                journal("A modifié l'article « $nom »"); message('Article modifié.');
            }
            return '?p=stock';
        case 'stock_mouvement':
            $n = entier('nombre'); exiger($n > 0, 'Indique une quantité supérieure à zéro.');
            $delta = ($_POST['sens'] ?? '') === 'sortie' ? -$n : $n;
            $nom = q('SELECT nom FROM stock_items WHERE id=?', [$id])->fetchColumn(); exiger($nom !== false, 'Article introuvable.');
            db()->beginTransaction();
            $s = q('UPDATE stock_items SET quantite=quantite+? WHERE id=? AND quantite+? BETWEEN 0 AND 100000000', [$delta, $id, $delta]);
            exiger($s->rowCount() > 0, "Il n'y a pas assez de stock pour cette sortie.");
            q('INSERT INTO stock_moves (item_id,delta,motif,user_id) VALUES (?,?,?,?)', [$id, $delta, post('motif'), $moi['id']]);
            journal(($delta > 0 ? 'Entrée' : 'Sortie') . " de stock : $n × $nom"); db()->commit();
            message('Stock mis à jour.'); return '?p=stock';

        case 'note_ajout':
            personne($id); $c = post('contenu', 8000); exiger($c !== '', 'La note est vide.');
            $t = in_array($_POST['type'] ?? '', TYPES_NOTE, true) ? $_POST['type'] : TYPES_NOTE[0];
            q('INSERT INTO medical_notes (person_id,type,contenu_chiffre,user_id) VALUES (?,?,?,?)', [$id, $t, chiffrer($c), $moi['id']]);
            journal("A ajouté une note médicale au dossier n° $id"); message('Note médicale ajoutée.'); return "?p=personne&id=$id";

        case 'compte_ajout':
            $nom = post('nom', 120); $l = mb_strtolower(post('login', 60)); $r = (string)($_POST['role'] ?? ''); $m = (string)($_POST['mdp'] ?? '');
            exiger($nom !== '', 'Le nom est obligatoire.'); verifier_login($l); exiger(isset(ROLES[$r]), 'Accès inconnu.'); verifier_mdp($m);
            exiger(!q('SELECT 1 FROM users WHERE login=?', [$l])->fetch(), 'Cet identifiant est déjà pris.');
            q('INSERT INTO users (nom,login,pass_hash,role) VALUES (?,?,?,?)', [$nom, $l, password_hash($m, PASSWORD_DEFAULT), $r]);
            journal("A créé le compte « $l » (" . ROLES[$r] . ')'); message('Compte créé.'); return '?p=comptes';
        case 'compte_modif':
            $u = q('SELECT * FROM users WHERE id=?', [$id])->fetch(); exiger((bool)$u, 'Compte introuvable.');
            $nom = post('nom', 120); $r = (string)($_POST['role'] ?? ''); $actif = isset($_POST['actif']) ? 1 : 0; $m = (string)($_POST['mdp'] ?? '');
            exiger($nom !== '', 'Le nom est obligatoire.'); exiger(isset(ROLES[$r]), 'Accès inconnu.');
            exiger($id !== (int)$moi['id'] || ($r === 'admin' && $actif), 'Tu ne peux pas retirer ton propre accès administrateur.');
            exiger($id !== (int)$moi['id'] || $m === '', 'Pour changer ton mot de passe, va dans « Mon compte ».');
            if ($m !== '') verifier_mdp($m);
            q('UPDATE users SET nom=?,role=?,actif=?,pass_hash=? WHERE id=?', [$nom, $r, $actif, $m !== '' ? password_hash($m, PASSWORD_DEFAULT) : $u['pass_hash'], $id]);
            journal("A modifié le compte « {$u['login']} » : " . ROLES[$r] . ($actif ? '' : ', désactivé') . ($m !== '' ? ', nouveau mot de passe' : ''));
            message('Compte modifié.'); return '?p=comptes';
        case 'maj_verifier':
            if (maj_windows()) {
                $avant = maj_etat()['quand']; maj_demander('verifier');
                for ($i = 0; $i < 40 && maj_etat()['quand'] === $avant; $i++) usleep(250000);
            } else maj_etat(true);
            $m = maj_etat(); if (!$m['erreur']) message($m['nouvelle'] ? "La version {$m['version']} est disponible." : 'Tu as la dernière version.');
            return '?p=reglages';
        case 'maj_installer':
            exiger(maj_windows() && maj_etat()['nouvelle'], 'Il n\'y a pas de mise à jour à installer.');
            maj_demander('installer'); journal('A lancé la mise à jour vers la version ' . maj_etat()['version']);
            for ($i = 0; $i < 20 && maj_etat()['phase'] === ''; $i++) usleep(250000);
            return '?p=reglages';
        case 'reglages':
            $c = post('centre', 80); exiger($c !== '', 'Le nom du centre est obligatoire.');
            regler('centre', $c); regler('places', (string)entier('places')); journal('A modifié les réglages'); message('Réglages enregistrés.'); return '?p=reglages';
    }
    return '?';
}
const TYPES_NOTE = ['Examen', 'Soin', 'Traitement', 'Allergie', 'Orientation'];
function entier(string $k): int {
    $v = filter_var($_POST[$k] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 1000000]]);
    exiger($v !== false, 'Un des nombres est incorrect.'); return $v;
}
function personne(int $id): array { $p = q('SELECT * FROM people WHERE id=?', [$id])->fetch(); exiger((bool)$p, 'Personne introuvable.'); return $p; }
