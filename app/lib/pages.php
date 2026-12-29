<?php
// Les écrans.
function entete(string $t, string $bouton = ''): string { return "<header><h1>" . e($t) . "</h1>$bouton</header>"; }
function bouton_dialogue(string $id, string $t, string $c = 'plein'): string { return '<button type="button" class="' . $c . '" data-ouvre="' . $id . '">' . e($t) . '</button>'; }
function dialogue(string $id, string $titre, string $form, string $ok): string {
    return '<dialog id="' . $id . '" aria-label="' . e($titre) . '">' . $form . '<h2>' . e($titre) . '</h2><div class="corps">%%</div><div class="pied"><button type="button" class="texte" data-ferme>Annuler</button><button class="plein">' . e($ok) . '</button></div></form></dialog>';
}
function dlg(string $id, string $titre, string $action, string $corps, string $ok): string { return str_replace('%%', $corps, dialogue($id, $titre, ouvrir_form($action), $ok)); }
function cache(string $n, $v): string { return '<input type="hidden" name="' . $n . '" value="' . e($v) . '">'; }

function champs_personne(array $p = []): string {
    return '<div class="deux">' . saisie('nom', 'Nom *', $p['nom'] ?? '', 'required maxlength="120"') . saisie('prenom', 'Prénom *', $p['prenom'] ?? '', 'required maxlength="120"')
        . saisie('naissance', 'Date de naissance', $p['naissance'] ?? '', 'type="date" max="' . date('Y-m-d') . '"') . saisie('telephone', 'Téléphone', $p['telephone'] ?? '', 'type="tel" maxlength="40"')
        . saisie('provenance', 'Vient de', $p['provenance'] ?? '', 'maxlength="190"') . saisie('famille', 'Famille ou groupe', $p['famille'] ?? '', 'maxlength="120"')
        . saisie('emplacement', 'Lit ou emplacement', $p['emplacement'] ?? '', 'maxlength="80"') . '</div><label class="champ"><span>Remarque (rien de médical ici)</span><textarea name="remarque" maxlength="2000" rows="3">' . e($p['remarque'] ?? '') . '</textarea></label>';
}
function ecran_tableau(array $moi): string {
    $r = $moi['role']; $h = entete('Bonjour ' . $moi['nom']);
    if ($r === 'admin' && ($m = maj_etat())['nouvelle']) $h .= '<div class="message ligne"><span>La version ' . e($m['version']) . ' est disponible.</span><a class="bouton plein" href="?p=reglages#maj">Voir la mise à jour</a></div>';
    $h .= '<div class="cartes">';
    $carte = fn($n, $t, $p, $c = '') => "<a class=\"carte $c\" href=\"?p=$p\"><strong>$n</strong><span>$t</span></a>";
    if ($r !== 'stock') {
        $n = (int)db()->query('SELECT COUNT(*) FROM people WHERE sortie IS NULL')->fetchColumn(); $pl = (int)reglage('places', '0');
        $h .= $carte($n, $n > 1 ? 'personnes présentes' : 'personne présente', 'personnes');
        if ($pl) $h .= $carte(max(0, $pl - $n), 'places libres sur ' . $pl, 'personnes', $n >= $pl ? 'alerte' : '');
        $h .= $carte((int)db()->query('SELECT COUNT(*) FROM people WHERE arrivee >= CURDATE()')->fetchColumn(), "arrivées aujourd'hui", 'personnes');
    }
    if (in_array($r, ['admin', 'stock'])) {
        $b = db()->query('SELECT * FROM stock_items WHERE quantite<=seuil ORDER BY quantite, nom')->fetchAll();
        $h .= $carte((int)db()->query('SELECT COUNT(*) FROM stock_items')->fetchColumn(), 'articles en stock', 'stock') . $carte(count($b), 'articles à racheter', 'stock', $b ? 'alerte' : '');
        if ($b) { $h .= '</div><section><h2>À racheter</h2><ul class="liste">'; foreach ($b as $i) $h .= '<li><b>' . e($i['nom']) . '</b><span class="puce rouge">reste ' . $i['quantite'] . ' ' . e($i['unite']) . '</span></li>'; return $h . '</ul></section>'; }
    }
    return $h . '</div>';
}
function ecran_personnes(array $moi): string {
    $r = trim((string)(is_string($_GET['q'] ?? '') ? $_GET['q'] ?? '' : '')); $f = ($_GET['f'] ?? '') === 'sortis' ? 'sortis' : 'presents';
    $sql = 'SELECT * FROM people WHERE sortie IS ' . ($f === 'sortis' ? 'NOT NULL' : 'NULL'); $p = [];
    if ($r !== '') { $sql .= " AND (CONCAT(prenom,' ',nom,' ',prenom) LIKE ? OR famille LIKE ? OR emplacement LIKE ? OR id=?)"; $l = '%' . addcslashes($r, '%_\\') . '%'; $p = [$l, $l, $l, ctype_digit($r) ? $r : 0]; }
    $lignes = q($sql . ' ORDER BY arrivee DESC, id DESC LIMIT 300', $p)->fetchAll();
    $peut = in_array($moi['role'], ['admin', 'accueil']);
    $h = entete('Personnes', $peut ? bouton_dialogue('ajout', 'Enregistrer une personne') : '');
    $h .= '<form class="recherche" method="get">' . cache('p', 'personnes') . cache('f', $f) . '<input type="search" name="q" value="' . e($r) . '" placeholder="Nom, famille, lit ou numéro" aria-label="Rechercher"><button class="ton">Rechercher</button></form>';
    $h .= '<div class="onglets">'; foreach (['presents' => 'Présents', 'sortis' => 'Sortis'] as $k => $t) $h .= '<a href="?p=personnes&amp;f=' . $k . '&amp;q=' . e(rawurlencode($r)) . '"' . ($k === $f ? ' class="actif"' : '') . ">$t</a>"; $h .= '</div>';
    if (!$lignes) $h .= '<p class="vide">' . ($r !== '' ? 'Personne ne correspond à cette recherche.' : ($f === 'sortis' ? 'Aucune sortie pour le moment.' : 'Personne n\'est enregistré pour le moment.')) . '</p>';
    else {
        $h .= '<table><thead><tr><th>N°</th><th>Nom</th><th>Famille</th><th>Lit</th><th>' . ($f === 'sortis' ? 'Sortie' : 'Arrivée') . '</th></tr></thead><tbody>';
        foreach ($lignes as $x) $h .= '<tr><td data-t="N°">' . $x['id'] . '</td><td data-t="Nom"><a href="?p=personne&amp;id=' . $x['id'] . '">' . e($x['nom'] . ' ' . $x['prenom']) . '</a></td><td data-t="Famille">' . e($x['famille'] ?: '—') . '</td><td data-t="Lit">' . e($x['emplacement'] ?: '—') . '</td><td data-t="Date">' . dt($x['sortie'] ?: $x['arrivee']) . '</td></tr>';
        $h .= '</tbody></table>'; if (count($lignes) === 300) $h .= '<p class="aide">Seules les 300 plus récentes sont affichées. Utilise la recherche.</p>';
    }
    return $h . ($peut ? dlg('ajout', 'Enregistrer une personne', 'personne_ajout', champs_personne(), 'Enregistrer') : '');
}
function ecran_personne(array $moi): string {
    $p = personne((int)($_GET['id'] ?? 0)); $id = $p['id']; $peut = in_array($moi['role'], ['admin', 'accueil']);
    $b = $peut ? '<div class="boutons">' . bouton_dialogue('modif', 'Modifier', 'ton') . ($p['sortie'] ? ouvrir_form('personne_retour') . cache('id', $id) . '<button class="plein">Noter le retour</button></form>' : bouton_dialogue('sortie', 'Noter la sortie')) . '</div>' : '';
    $age = $p['naissance'] ? ' (' . (new DateTime($p['naissance']))->diff(new DateTime())->y . ' ans)' : '';
    $h = '<a class="retour" href="?p=personnes">← Personnes</a>' . entete($p['prenom'] . ' ' . $p['nom'], $b) . '<section><dl>';
    foreach (['Dossier' => "n° $id", 'État' => $p['sortie'] ? 'Sorti le ' . dt($p['sortie']) . ($p['destination'] ? ' vers ' . $p['destination'] : '') : 'Présent', 'Arrivée' => dt($p['arrivee']), 'Naissance' => $p['naissance'] ? date('d/m/Y', strtotime($p['naissance'])) . $age : '—', 'Téléphone' => $p['telephone'] ?: '—', 'Vient de' => $p['provenance'] ?: '—', 'Famille ou groupe' => $p['famille'] ?: '—', 'Lit ou emplacement' => $p['emplacement'] ?: '—', 'Remarque' => $p['remarque'] ?: '—'] as $k => $v) $h .= '<div><dt>' . $k . '</dt><dd>' . nl2br(e($v)) . '</dd></div>';
    $h .= '</dl></section>';
    if ($moi['role'] === 'medecin') {
        journal("A consulté le dossier médical n° $id");
        $h .= '<section><div class="ligne"><h2>Dossier médical</h2>' . bouton_dialogue('note', 'Ajouter une note') . '</div>';
        $notes = q('SELECT n.*, u.nom medecin FROM medical_notes n JOIN users u ON u.id=n.user_id WHERE person_id=? ORDER BY n.id DESC', [$id])->fetchAll();
        if (!$notes) $h .= '<p class="vide">Aucune note médicale.</p>';
        foreach ($notes as $n) $h .= '<article><div class="ligne"><span class="puce' . ($n['type'] === 'Allergie' ? ' rouge' : '') . '">' . e($n['type']) . '</span><small>' . dt($n['le']) . ' · ' . e($n['medecin']) . '</small></div><p>' . nl2br(e(dechiffrer($n['contenu_chiffre']))) . '</p></article>';
        $h .= '</section>' . dlg('note', 'Ajouter une note médicale', 'note_ajout', cache('id', $id) . choix('type', 'Type', array_combine(TYPES_NOTE, TYPES_NOTE)) . '<label class="champ"><span>Note</span><textarea name="contenu" rows="6" maxlength="8000" required></textarea></label>', 'Ajouter');
    }
    if ($peut) $h .= dlg('modif', 'Modifier la fiche', 'personne_modif', cache('id', $id) . champs_personne($p), 'Enregistrer') . dlg('sortie', 'Noter la sortie', 'personne_sortie', cache('id', $id) . saisie('destination', 'Va où ?', '', 'maxlength="190"'), 'Valider la sortie');
    return $h;
}
function ecran_stock(array $moi): string {
    $items = db()->query('SELECT * FROM stock_items ORDER BY categorie, nom')->fetchAll(); $d = '';
    $champs = fn($i = []) => saisie('nom', 'Article *', $i['nom'] ?? '', 'required maxlength="120"') . '<div class="deux">' . saisie('categorie', 'Catégorie', $i['categorie'] ?? '', 'maxlength="60" placeholder="Couchage, repas…"') . saisie('unite', 'Unité', $i['unite'] ?? '', 'maxlength="30" placeholder="pièces, litres…"') . saisie('seuil', "Seuil d'alerte", (string)($i['seuil'] ?? 0), 'type="number" min="0" max="1000000" required') . ($i ? '' : saisie('quantite', 'Quantité de départ', '0', 'type="number" min="0" max="1000000" required')) . '</div>';
    $h = entete('Stock', bouton_dialogue('ajout', 'Ajouter un article'));
    if (!$items) $h .= '<p class="vide">Le stock est vide. Ajoute ton premier article.</p>';
    else {
        $h .= '<table><thead><tr><th>Article</th><th>Catégorie</th><th>Quantité</th><th>Alerte à</th><th></th></tr></thead><tbody>';
        foreach ($items as $i) {
            $n = $i['id']; $bas = $i['quantite'] <= $i['seuil'];
            $h .= '<tr><td data-t="Article"><b>' . e($i['nom']) . '</b></td><td data-t="Catégorie">' . e($i['categorie'] ?: '—') . '</td><td data-t="Quantité"><span class="puce' . ($bas ? ' rouge' : '') . '">' . e($i['quantite'] . ' ' . $i['unite']) . '</span></td><td data-t="Alerte à">' . $i['seuil'] . '</td><td class="actions">' . bouton_dialogue("mvt$n", 'Entrée / sortie', 'ton') . bouton_dialogue("mod$n", 'Modifier', 'texte') . '</td></tr>';
            $d .= dlg("mvt$n", $i['nom'], 'stock_mouvement', cache('id', $n) . '<p class="aide">En stock : ' . e($i['quantite'] . ' ' . $i['unite']) . '</p><div class="deux">' . choix('sens', 'Mouvement', ['sortie' => 'Sortie (−)', 'entree' => 'Entrée (+)']) . saisie('nombre', 'Quantité', '1', 'type="number" min="1" max="1000000" required') . '</div>' . saisie('motif', 'Motif', '', 'maxlength="190"'), 'Valider') . dlg("mod$n", "Modifier l'article", 'stock_modif', cache('id', $n) . $champs($i), 'Enregistrer');
        }
        $h .= '</tbody></table>';
        $m = db()->query('SELECT m.*, i.nom article, u.nom qui FROM stock_moves m JOIN stock_items i ON i.id=m.item_id JOIN users u ON u.id=m.user_id ORDER BY m.id DESC LIMIT 20')->fetchAll();
        if ($m) { $h .= '<section><h2>Derniers mouvements</h2><ul class="liste">'; foreach ($m as $x) $h .= '<li><span><b>' . ($x['delta'] > 0 ? '+' : '−') . abs($x['delta']) . ' ' . e($x['article']) . '</b>' . ($x['motif'] ? ' · ' . e($x['motif']) : '') . '</span><small>' . dt($x['le']) . ' · ' . e($x['qui']) . '</small></li>'; $h .= '</ul></section>'; }
    }
    return $h . $d . dlg('ajout', 'Ajouter un article', 'stock_ajout', $champs(), 'Ajouter');
}
function ecran_comptes(array $moi): string {
    $d = ''; $h = entete('Comptes', bouton_dialogue('ajout', 'Créer un compte')) . '<table><thead><tr><th>Nom</th><th>Identifiant</th><th>Accès</th><th>État</th><th></th></tr></thead><tbody>';
    foreach (db()->query('SELECT * FROM users ORDER BY actif DESC, nom') as $u) {
        $n = $u['id']; $soi = $n == $moi['id'];
        $h .= '<tr><td data-t="Nom"><b>' . e($u['nom']) . '</b></td><td data-t="Identifiant">' . e($u['login']) . '</td><td data-t="Accès"><span class="puce">' . ROLES[$u['role']] . '</span></td><td data-t="État">' . ($u['actif'] ? 'Actif' : 'Désactivé') . '</td><td class="actions">' . bouton_dialogue("c$n", 'Modifier', 'ton') . '</td></tr>';
        $d .= dlg("c$n", 'Modifier le compte ' . $u['login'], 'compte_modif', cache('id', $n) . saisie('nom', 'Nom *', $u['nom'], 'required maxlength="120"') . ($soi ? cache('role', 'admin') . cache('actif', 1) . '<p class="aide">C\'est ton compte : ton accès administrateur reste actif.</p>' : choix('role', 'Accès', ROLES, $u['role']) . saisie('mdp', 'Nouveau mot de passe', '', 'type="password" autocomplete="new-password" minlength="10"', 'Laisse vide pour ne pas le changer.') . '<label class="case"><input type="checkbox" name="actif" ' . ($u['actif'] ? 'checked' : '') . '> Compte actif</label>'), 'Enregistrer');
    }
    return $h . '</tbody></table>' . $d . dlg('ajout', 'Créer un compte', 'compte_ajout', saisie('nom', 'Nom *', '', 'required maxlength="120"') . saisie('login', 'Identifiant *', '', 'required maxlength="60" autocapitalize="none" autocomplete="off"', 'Exemple : marie.accueil') . choix('role', 'Accès', array_reverse(ROLES, true), 'accueil') . saisie('mdp', 'Mot de passe *', '', 'type="password" required minlength="10" autocomplete="new-password"', '10 caractères minimum.'), 'Créer');
}
function ecran_journal(array $moi): string {
    $h = entete('Journal') . '<p class="aide">Les 200 dernières actions, avec chaque ouverture d\'un dossier médical.</p><table><thead><tr><th>Date</th><th>Qui</th><th>Action</th></tr></thead><tbody>';
    foreach (db()->query('SELECT * FROM journal ORDER BY id DESC LIMIT 200') as $j) $h .= '<tr><td data-t="Date">' . dt($j['le']) . '</td><td data-t="Qui">' . e($j['qui']) . '</td><td data-t="Action">' . e($j['action']) . '</td></tr>';
    return $h . '</tbody></table>';
}
function ecran_reglages(array $moi): string {
    return entete('Réglages') . '<section>' . ouvrir_form('reglages') . saisie('centre', 'Nom du centre', reglage('centre'), 'required maxlength="80"') . saisie('places', 'Nombre de places', reglage('places', '0'), 'type="number" min="0" max="1000000" required', 'Mets 0 pour ne pas afficher les places libres.') . '<button class="plein">Enregistrer</button></form></section>' . maj_section() . '';
}
function ecran_profil(array $moi): string {
    return entete('Mon compte', ouvrir_form('deconnexion') . '<button class="ton">Se déconnecter</button></form>') . '<section><dl><div><dt>Nom</dt><dd>' . e($moi['nom']) . '</dd></div><div><dt>Identifiant</dt><dd>' . e($moi['login']) . '</dd></div><div><dt>Accès</dt><dd>' . ROLES[$moi['role']] . '</dd></div></dl></section><section><h2>Changer mon mot de passe</h2>' . ouvrir_form('mon_mdp') . saisie('ancien', 'Mot de passe actuel', '', 'type="password" required autocomplete="current-password"') . saisie('mdp', 'Nouveau mot de passe', '', 'type="password" required minlength="10" autocomplete="new-password"', '10 caractères minimum.') . '<button class="plein">Changer</button></form></section>';
}
