<?php
// Les écrans.
function entete(string $t, string $bouton = ''): string { return "<header><h1>" . e($t) . "</h1>$bouton</header>"; }
function bouton_dialogue(string $id, string $t, string $c = 'plein'): string { return '<button type="button" class="' . $c . '" data-ouvre="' . $id . '">' . e($t) . '</button>'; }
function dialogue(string $id, string $titre, string $form, string $ok): string {
    return '<dialog id="' . $id . '" aria-label="' . e($titre) . '">' . $form . '<h2>' . e($titre) . '</h2><div class="corps">%%</div><div class="pied"><button type="button" class="texte" data-ferme>Annuler</button><button class="plein">' . e($ok) . '</button></div></form></dialog>';
}
function dlg(string $id, string $titre, string $action, string $corps, string $ok): string { return str_replace('%%', $corps, dialogue($id, $titre, ouvrir_form($action), $ok)); }
function cache(string $n, $v): string { return '<input type="hidden" name="' . $n . '" value="' . e($v) . '">'; }

const TYPES_PERSONNE = ['accueilli' => 'Personne accueillie', 'equipe' => 'Équipe du camp'];
function champs_personne(array $p = []): string {
    return '<div class="deux">' . choix('type', 'Qui est-ce ?', TYPES_PERSONNE, $p['type'] ?? 'accueilli') . saisie('fonction', 'Fonction dans le camp', $p['fonction'] ?? '', 'maxlength="80" placeholder="Infirmier, cuisinier…"') . saisie('nom', 'Nom *', $p['nom'] ?? '', 'required maxlength="120"') . saisie('prenom', 'Prénom *', $p['prenom'] ?? '', 'required maxlength="120"')
        . saisie('naissance', 'Date de naissance', $p['naissance'] ?? '', 'type="date" max="' . date('Y-m-d') . '"') . saisie('telephone', 'Téléphone', $p['telephone'] ?? '', 'type="tel" maxlength="40"')
        . saisie('provenance', 'Vient de', $p['provenance'] ?? '', 'maxlength="190"') . saisie('famille', 'Famille ou groupe', $p['famille'] ?? '', 'maxlength="120"')
        . saisie('emplacement', 'Lit ou emplacement', $p['emplacement'] ?? '', 'maxlength="80"') . saisie('matricule', 'Numéro', $p['matricule'] ?? '', 'maxlength="60"') . '</div>' . champs_metier($p) . '<label class="champ"><span>Remarque (rien de médical ici)</span><textarea name="remarque" maxlength="2000" rows="3">' . e($p['remarque'] ?? '') . '</textarea></label>';
}
function ecran_tableau(array $moi): string {
    $h = entete('Bonjour ' . $moi['nom']);
    if (peut($moi, 'systeme') && admin_ouvert() && ($m = maj_etat())['nouvelle']) $h .= '<div class="message ligne"><span>La version ' . e($m['version']) . ' est disponible.</span><a class="bouton plein" href="?p=reglages#maj">Voir la mise à jour</a></div>';
    if (peut($moi, 'systeme') && admin_ouvert() && ($m = sauve_alerte())) $h .= '<div class="message erreur ligne"><span>' . e($m) . '</span><a class="bouton plein" href="?p=sauvegardes">Régler les sauvegardes</a></div>';
    $h .= '<div class="cartes">';
    $carte = fn($n, $t, $p, $c = '') => "<a class=\"carte $c\" href=\"?p=$p\"><strong>$n</strong><span>$t</span></a>";
    if (peut($moi, 'personnes.voir')) {
        $n = (int)db()->query('SELECT COUNT(*) FROM people WHERE sortie IS NULL AND statut<>\'refuse\'')->fetchColumn(); $pl = (int)reglage('places', '0');
        $h .= $carte($n, $n > 1 ? 'personnes accueillies' : 'personne accueillie', 'personnes');
        $x = db()->query("SELECT SUM(statut='attente') a, SUM(dehors IS NOT NULL) d, SUM(dehors IS NOT NULL AND retour_prevu < NOW()) r FROM people WHERE sortie IS NULL")->fetch(); $ou = peut($moi, 'entrees') ? 'entrees&amp;f=' : '';
        $h .= $carte((int)$x['a'], 'en attente du médecin', peut($moi, 'medical') ? 'visites' : ($ou ? $ou . 'attente' : 'personnes')) . $carte((int)$x['d'], "à l'extérieur" . ($x['r'] > 0 ? ", dont {$x['r']} en retard" : ''), $ou ? $ou . 'dehors' : 'personnes', $x['r'] > 0 ? 'alerte' : '');
        if ($pl) $h .= $carte(max(0, $pl - $n), 'places libres sur ' . $pl, 'personnes', $n >= $pl ? 'alerte' : '');
        $h .= $carte((int)db()->query('SELECT COUNT(*) FROM people WHERE arrivee >= CURDATE()')->fetchColumn(), "arrivées aujourd'hui", 'personnes');
    }
    if (peut($moi, 'stock.voir')) {
        $b = db()->query('SELECT * FROM stock_items WHERE quantite<=seuil ORDER BY quantite, nom')->fetchAll();
        $h .= $carte((int)db()->query('SELECT COUNT(*) FROM stock_items')->fetchColumn(), 'articles en stock', 'stock') . (($lp = count(lots_a_surveiller())) ? $carte($lp, 'lots périmés ou bientôt', 'stock', 'alerte') : '') . $carte(count($b), 'articles à racheter', 'stock', $b ? 'alerte' : '');
        if ($b) { $h .= '</div>' . tableau_camp($moi) . '<section><h2>À racheter</h2><ul class="liste">'; foreach ($b as $i) $h .= '<li><b>' . e($i['nom']) . '</b><span class="puce rouge">reste ' . $i['quantite'] . ' ' . e($i['unite']) . '</span></li>'; return $h . '</ul></section>'; }
    }
    return $h . '</div>' . tableau_camp($moi);
}
function tableau_camp(array $moi): string {
    $h = mes_creneaux($moi);
    if (peut($moi, 'systeme') && admin_ouvert() && ($n = appareils_en_attente())) $h = '<div class="message ligne"><span>' . $n . ' appareil' . ($n > 1 ? 's' : '') . ' à valider.</span><a class="bouton plein" href="?p=appareils">Voir</a></div>' . $h;
    if (!empty($moi['verrou_med'])) $h = '<div class="message ligne"><span>Les dossiers médicaux sont verrouillés.</span><a class="bouton plein" href="?p=soins">Déverrouiller</a></div>' . $h;
    if (peut($moi, 'medical')) { $n = count(prises_a_faire()); if ($n) $h = '<div class="message ligne"><span>' . $n . ' prise' . ($n > 1 ? 's' : '') . ' de traitement à noter.</span><a class="bouton plein" href="?p=soins">Voir les soins</a></div>' . $h; foreach (alertes_signes() as $s => $n) $h = '<div class="message erreur"><b>' . e($s) . '</b> notée chez ' . $n . ' personnes en 3 jours.</div>' . $h; }
    if (peut($moi, 'stock.modifier') && ($n = nb_apports())) $h = '<div class="message ligne"><span>' . $n . ' apport' . ($n > 1 ? 's' : '') . ' à contrôler.</span><a class="bouton plein" href="?p=apports">Contrôler</a></div>' . $h;
    if (peut($moi, 'missions.voir') && ($l = db()->query("SELECT id,titre,lieu FROM missions WHERE statut='encours' ORDER BY depart LIMIT 5")->fetchAll())) { $h .= '<section><h2>Missions en cours</h2><ul class="liste">'; foreach ($l as $m) $h .= '<li><a href="?p=mission&amp;id=' . $m['id'] . '">' . e($m['titre']) . '</a><small>' . e($m['lieu']) . '</small></li>'; $h .= '</ul></section>'; }
    if (peut($moi, 'bord.voir') && ($l = db()->query('SELECT titre,niveau,le FROM bord ORDER BY id DESC LIMIT 5')->fetchAll())) { $h .= '<section><h2><a href="?p=bord">Journal de bord</a></h2><ul class="liste">'; foreach ($l as $b) $h .= '<li><span>' . ($b['niveau'] === 'urgent' ? '<span class="puce rouge">Urgent</span> ' : '') . e($b['titre']) . '</span><small>' . dt($b['le']) . '</small></li>'; $h .= '</ul></section>'; }
    return $h;
}
function ecran_personnes(array $moi): string {
    $r = trim((string)(is_string($_GET['q'] ?? '') ? $_GET['q'] ?? '' : '')); $f = ($_GET['f'] ?? '') === 'sortis' ? 'sortis' : 'presents';
    $sql = 'SELECT * FROM people WHERE sortie IS ' . ($f === 'sortis' ? 'NOT NULL' : 'NULL'); $p = [];
    if ($r !== '') { $sql .= " AND (CONCAT(prenom,' ',nom,' ',prenom) LIKE ? OR famille LIKE ? OR emplacement LIKE ? OR matricule LIKE ? OR ancien_poste LIKE ? OR id=?)"; $l = '%' . addcslashes($r, '%_\\') . '%'; $p = [$l, $l, $l, $l, $l, ctype_digit($r) ? $r : 0]; }
    $lignes = q($sql . ' ORDER BY arrivee DESC, id DESC LIMIT 300', $p)->fetchAll();
    $h = entete('Personnes', '<div class="boutons"><a class="bouton ton" href="?p=badges">Badges</a>' . (peut($moi, 'entrees') ? '<a class="bouton plein" href="?p=arrivee">Nouvel arrivant</a>' : '') . '</div>');
    $h .= '<form class="recherche" method="get">' . cache('p', 'personnes') . cache('f', $f) . '<input type="search" name="q" value="' . e($r) . '" placeholder="Nom, groupe, lit, numéro ou métier" aria-label="Rechercher"><button class="ton">Rechercher</button></form>';
    $h .= '<div class="onglets">'; foreach (['presents' => 'Présents', 'sortis' => 'Partis'] as $k => $t) $h .= '<a href="?p=personnes&amp;f=' . $k . '&amp;q=' . e(rawurlencode($r)) . '"' . ($k === $f ? ' class="actif"' : '') . ">$t</a>"; $h .= '</div>';
    if (!$lignes) $h .= '<p class="vide">' . ($r !== '' ? 'Personne ne correspond à cette recherche.' : ($f === 'sortis' ? 'Aucune sortie pour le moment.' : 'Personne n\'est enregistré pour le moment.')) . '</p>';
    else {
        $h .= '<table><thead><tr><th>N°</th><th>Nom</th><th>Famille</th><th>Lit</th><th>' . ($f === 'sortis' ? 'Sortie' : 'Arrivée') . '</th></tr></thead><tbody>';
        foreach ($lignes as $x) $h .= '<tr><td data-t="N°">' . $x['id'] . '</td><td data-t="Nom"><a href="?p=personne&amp;id=' . $x['id'] . '">' . e($x['nom'] . ' ' . $x['prenom']) . '</a>' . ($x['type'] === 'equipe' ? ' <span class="puce">Équipe</span>' : '') . ($x['statut'] !== 'admis' || $x['dehors'] ? ' ' . puce_etat($x) : '') . '</td><td data-t="Famille">' . e($x['famille'] ?: '—') . '</td><td data-t="Lit">' . e($x['emplacement'] ?: '—') . '</td><td data-t="Date">' . dt($x['sortie'] ?: $x['arrivee']) . '</td></tr>';
        $h .= '</tbody></table>'; if (count($lignes) === 300) $h .= '<p class="aide">Seules les 300 plus récentes sont affichées. Utilise la recherche.</p>';
    }
    return $h;
}
function ecran_personne(array $moi): string {
    $p = personne((int)($_GET['id'] ?? 0)); $id = $p['id']; $peut = peut($moi, 'personnes.modifier');
    $entrees = peut($moi, 'entrees'); [$g, $fen] = $entrees ? gestes($p, true) : ['', ''];
    $b = '<div class="boutons">' . ($peut ? bouton_dialogue('modif', 'Modifier', 'ton') : '') . (peut($moi, 'medical') && !$p['sortie'] ? '<a class="bouton ton" href="?p=dossier&amp;id=' . $id . '">Dossier médical</a><a class="bouton plein" href="?p=visite&amp;id=' . $id . '">Visite médicale</a>' : '') . $g . '</div>';
    $age = $p['naissance'] ? ' (' . (new DateTime($p['naissance']))->diff(new DateTime())->y . ' ans)' : '';
    $h = '<a class="retour" href="?p=personnes">← Personnes</a>' . entete($p['prenom'] . ' ' . $p['nom'], $b) . '<section><dl>';
    foreach (['Dossier' => "n° $id", 'Type' => (TYPES_PERSONNE[$p['type']] ?? '') . ($p['fonction'] ? ', ' . $p['fonction'] : ''), 'État' => etat_personne($p), 'Consigne du médecin' => $p['consigne'] ?: '—', 'Poste' => $p['poste_id'] ? postes()[$p['poste_id']]['nom'] : '—', 'Arrivée' => dt($p['arrivee']), 'Naissance' => $p['naissance'] ? date('d/m/Y', strtotime($p['naissance'])) . $age : '—', 'Numéro' => $p['matricule'] ?: '—', 'Téléphone' => $p['telephone'] ?: '—', 'Vient de' => $p['provenance'] ?: '—', 'Famille ou groupe' => $p['famille'] ?: '—', 'Lit ou emplacement' => $p['emplacement'] ?: '—', 'Ancien métier' => $p['ancien_poste'] ?: '—', 'Études' => $p['etudes'] ?: '—', 'Compétences' => $p['competences'] ?: '—', 'Remarque' => $p['remarque'] ?: '—'] as $k => $v) $h .= '<div><dt>' . $k . '</dt><dd>' . nl2br(e($v)) . '</dd></div>';
    $h .= '</dl></section>';
    if ($entrees && !$p['sortie']) {
        if ($p['statut'] === 'admis') {
            $c = $p['poste_id'] ? null : poste_conseille($p); $h .= '<section><h2>Poste</h2>' . ($c ? '<p>Poste conseillé : <b>' . e($c['nom']) . '</b>, ' . e($c['raison']) . '.</p>' : '') . ouvrir_form('poste_donner', 'rang') . cache('id', $id) . choix('poste_id', 'Poste dans la base', ['0' => 'Aucun'] + array_map(fn($x) => $x['nom'], postes()), (string)($p['poste_id'] ?: ($c['id'] ?? 0))) . '<button class="plein">Donner ce poste</button></form></section>';
        }
        if ($p['statut'] !== 'attente') $h .= ouvrir_form('visite_demander', 'suite') . cache('id', $id) . '<button class="ton">Demander une visite médicale</button></form>';
        $h .= '<div class="boutons suite">' . bouton_dialogue('app', 'Ajouter un apport', 'ton') . '<a class="bouton ton" href="?p=badges&amp;id=' . $id . '">Imprimer le badge</a></div>';
    }
    if (!empty($moi['verrou_med'])) $h .= '<div class="message ligne"><span>Le dossier médical est verrouillé.</span><a class="bouton plein" href="?p=dossier&amp;id=' . $id . '">Déverrouiller</a></div>';
    if (peut($moi, 'comptes') && admin_ouvert()) { $c = q('SELECT login, actif FROM users WHERE person_id=?', [$id])->fetch(); $h .= '<div class="boutons suite">' . ($c ? '<span class="puce">Compte : ' . e($c['login']) . ($c['actif'] ? '' : ' (désactivé)') . '</span>' : ($p['statut'] === 'admis' && !$p['sortie'] ? '<a class="bouton ton" href="?p=comptes&amp;personne=' . $id . '">Créer son compte</a>' : '')) . '</div>'; }
    if (peut($moi, 'medical')) {
        journal("A consulté le dossier médical n° $id"); $al = dossier_medical($id)['allergies']; if ($al !== '') $h .= '<div class="message erreur"><b>Allergies :</b> ' . e($al) . '</div>';
        $h .= notes_medicales($id) . dlg('note', 'Ajouter une note médicale', 'note_ajout', cache('id', $id) . choix('type', 'Type', array_combine(TYPES_NOTE, TYPES_NOTE)) . '<label class="champ"><span>Note</span><textarea name="contenu" rows="6" maxlength="8000" required></textarea></label>', 'Ajouter');
    }
    if (peut($moi, 'appel', 'entrees')) $h .= assiduite($id);
    $h .= apports_personne($id); if ($entrees && !$p['sortie']) $h .= dlg('app', 'Ce que la personne apporte', 'apport_ajout', cache('id', $id) . champs_apport(), 'Transmettre au stock');
    $h .= parcours($id) . $fen;
    if ($peut) $h .= dlg('modif', 'Modifier la fiche', 'personne_modif', cache('id', $id) . champs_personne($p), 'Enregistrer');
    return $h;
}
function ecran_profil(array $moi): string {
    return entete('Mon compte', ouvrir_form('deconnexion') . '<button class="ton">Se déconnecter</button></form>') . '<section><dl><div><dt>Nom</dt><dd>' . e($moi['nom']) . '</dd></div><div><dt>Identifiant</dt><dd>' . e($moi['login']) . '</dd></div><div><dt>Accès</dt><dd>' . e($moi['role_nom']) . '</dd></div></dl></section>' . section_a2f($moi) . '<section><h2>Changer mon mot de passe</h2>' . ouvrir_form('mon_mdp') . saisie('ancien', 'Mot de passe actuel', '', 'type="password" required autocomplete="current-password"') . saisie('mdp', 'Nouveau mot de passe', '', 'type="password" required autocomplete="new-password"', reglage('mdp_min', '10') . ' caractères minimum.') . '<button class="plein">Changer</button></form></section>';
}
