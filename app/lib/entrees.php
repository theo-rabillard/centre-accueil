<?php
// Contrôle des entrées : arrivées, visite du médecin, sorties à l'extérieur, départs, postes.
// L'accueil voit la décision du médecin, jamais le contenu de la visite.
const STATUTS_PERSONNE = ['attente' => 'En attente du médecin', 'admis' => 'Dans la base', 'isolement' => 'En isolement', 'refuse' => 'Ne reste pas'];
const DECISIONS = ['admis' => 'Peut rester dans la base', 'isolement' => 'Isolement', 'refuse' => 'Ne reste pas dans la base'];
const PASSAGES = ['arrivee' => 'Arrivée', 'visite' => 'Visite médicale demandée', 'decision' => 'Décision du médecin', 'dehors' => "Sortie à l'extérieur", 'retour' => 'Retour', 'depart' => 'Départ', 'poste' => 'Poste', 'emplacement' => 'Emplacement'];

function passage(int $id, string $type, string $detail, array $moi): void { q('INSERT INTO passages (person_id,type,detail,user_id) VALUES (?,?,?,?)', [$id, $type, mb_substr($detail, 0, 300), $moi['id']]); }
function en_retard(array $p): bool { return $p['dehors'] && $p['retour_prevu'] && strtotime($p['retour_prevu']) < time(); }
function etat_personne(array $p): string {
    if ($p['sortie']) return 'Parti le ' . dt($p['sortie']) . ($p['destination'] ? ' vers ' . $p['destination'] : '');
    if ($p['dehors']) return "À l'extérieur depuis le " . dt($p['dehors']) . ($p['dehors_ou'] ? ' : ' . $p['dehors_ou'] : '') . ($p['retour_prevu'] ? ', retour prévu le ' . dt($p['retour_prevu']) : '');
    return STATUTS_PERSONNE[$p['statut']] ?? '';
}
function puce_etat(array $p): string {
    [$t, $c] = $p['sortie'] ? ['Parti', ''] : ($p['dehors'] ? (en_retard($p) ? ['En retard', ' rouge'] : ['Dehors', '']) : [STATUTS_PERSONNE[$p['statut']] ?? '', ['attente' => ' vif', 'isolement' => ' rouge', 'refuse' => ' rouge'][$p['statut']] ?? '']);
    return '<span class="puce' . $c . '">' . e($t) . '</span>';
}
function postes(): array { static $l; return $l ??= db()->query('SELECT id,nom,mots,besoin FROM postes ORDER BY nom')->fetchAll(PDO::FETCH_UNIQUE); }
// Cherche les mots de chaque poste dans l'ancien métier, les études et les compétences. C'est un conseil : une personne décide.
function poste_conseille(array $p): ?array {
    if ($p['naissance'] && (new DateTime($p['naissance']))->diff(new DateTime())->y < 18) return null; // pas de poste conseillé pour un enfant
    foreach (['ancien_poste' => 'son ancien métier', 'etudes' => 'ses études', 'competences' => 'ses compétences'] as $k => $d) {
        $t = mb_strtolower($p[$k]); if ($t === '') continue;
        foreach (postes() as $id => $x) foreach (explode(',', mb_strtolower($x['mots'])) as $m) if (($m = trim($m)) !== '' && preg_match('/(^|[^\p{L}])' . preg_quote($m, '/') . '/u', $t)) return ['id' => $id, 'nom' => $x['nom'], 'raison' => "d'après $d : « {$p[$k]} »"];
    }
    return null;
}
function ecran_entrees(array $moi): string {
    $f = ['attente' => ['En attente du médecin', "sortie IS NULL AND statut='attente'", 'arrivee'], 'refus' => ['À faire partir', "sortie IS NULL AND statut='refuse'", 'arrivee'], 'base' => ['Dans la base', "sortie IS NULL AND dehors IS NULL AND statut IN ('admis','isolement')", 'nom, prenom'], 'dehors' => ["À l'extérieur", 'sortie IS NULL AND dehors IS NOT NULL', 'retour_prevu IS NULL, retour_prevu'], 'partis' => ['Partis', 'sortie IS NOT NULL', 'sortie DESC']];
    if (lire('q') !== '' && preg_match('/^CA-?P-?\d+$/i', $c = nettoyer_code(lire('q'))) && q('SELECT 1 FROM people WHERE id=?', [code_personne($c)])->fetch()) aller('?p=personne&id=' . code_personne($c)); // badge scanné
    $k = isset($f[lire('f')]) ? lire('f') : 'base'; $r = lire('q'); $p = []; $w = $f[$k][1];
    if ($r !== '') { $l = '%' . addcslashes($r, '%_\\') . '%'; $w .= " AND (CONCAT(prenom,' ',nom,' ',prenom) LIKE ? OR matricule LIKE ? OR famille LIKE ? OR id=?)"; $p = [$l, $l, $l, ctype_digit($r) ? $r : 0]; }
    $h = entete('Entrées et sorties', '<div class="boutons"><a class="bouton danger" href="?p=urgence">Plan d\'urgence</a><a class="bouton ton" href="?p=appel">Appel général</a><a class="bouton plein" href="?p=arrivee">Nouvel arrivant</a></div>') . '<div class="onglets">';
    foreach ($f as $x => [$t, $c]) $h .= '<a href="' . url(['p' => 'entrees', 'f' => $x]) . '"' . ($x === $k ? ' class="actif"' : '') . '>' . e($t) . ' (' . db()->query("SELECT COUNT(*) FROM people WHERE $c")->fetchColumn() . ')</a>';
    $h .= '</div><form class="recherche" method="get">' . cache('p', 'entrees') . cache('f', $k) . '<input type="search" name="q" value="' . e($r) . '" placeholder="Nom, numéro, groupe, ou scanne un badge" autofocus aria-label="Rechercher"><button class="ton">Rechercher</button></form>';
    $l = q("SELECT * FROM people WHERE $w ORDER BY {$f[$k][2]} LIMIT 300", $p)->fetchAll(); $d = '';
    if (!$l) return $h . '<p class="vide">Personne ici.</p>' . derniers_passages();
    $h .= '<table><thead><tr><th>N°</th><th>Nom</th><th>Groupe</th><th>Emplacement</th><th>État</th><th></th></tr></thead><tbody>';
    foreach ($l as $x) {
        [$b, $c] = gestes($x); $d .= $c; $plus = $x['dehors'] && !$x['sortie'] ? '<br><small>' . e($x['dehors_ou']) . ($x['retour_prevu'] ? ', retour prévu ' . dt($x['retour_prevu']) : '') . '</small>' : ($x['consigne'] ? '<br><small>' . e($x['consigne']) . '</small>' : '');
        $h .= '<tr><td data-t="N°">' . $x['id'] . '</td><td data-t="Nom"><a href="?p=personne&amp;id=' . $x['id'] . '">' . e($x['nom'] . ' ' . $x['prenom']) . '</a></td><td data-t="Groupe">' . e($x['famille'] ?: '—') . '</td><td data-t="Emplacement">' . e($x['emplacement'] ?: '—') . '</td><td data-t="État"><span>' . puce_etat($x) . $plus . '</span></td><td class="actions">' . $b . '</td></tr>';
    }
    return $h . '</tbody></table>' . derniers_passages() . $d;
}
// Boutons possibles pour une personne selon son état, avec leurs fenêtres.
function gestes(array $x, bool $tout = false): array {
    $n = $x['id']; $nom = nom_personne($x); $b = $d = '';
    if ($x['sortie']) return [ouvrir_form('personne_retour') . cache('id', $n) . '<button class="ton">Revient dans la base</button></form>', ''];
    if ($x['dehors']) { $b .= bouton_dialogue("ret$n", 'Noter le retour', 'plein'); $d .= dlg("ret$n", "Retour de $nom", 'dehors_retour', cache('id', $n) . saisie('detail', 'Remarque', '', 'maxlength="190"') . '<label class="case"><input type="checkbox" name="visite"> Doit voir le médecin avant de rentrer</label>', 'Noter le retour'); }
    elseif ($x['statut'] === 'admis') { $b .= bouton_dialogue("deh$n", "Sortie à l'extérieur", 'ton'); $d .= dlg("deh$n", "Sortie de $nom", 'dehors_sortie', cache('id', $n) . saisie('ou', 'Où et pourquoi ? *', '', 'required maxlength="190"') . saisie('retour_prevu', 'Retour prévu', '', 'type="datetime-local"', "Passé cette heure, la personne est signalée « En retard »."), 'Noter la sortie'); }
    if ($tout || $x['statut'] === 'refuse') { $b .= bouton_dialogue("dep$n", 'Départ définitif', $x['statut'] === 'refuse' ? 'plein' : 'texte'); $d .= dlg("dep$n", "Départ de $nom", 'personne_sortie', cache('id', $n) . '<p class="aide">La personne quitte la base pour de bon. Sa fiche et son historique sont gardés.</p>' . saisie('destination', 'Va où ?', '', 'maxlength="190"'), 'Valider le départ'); }
    return [$b, $d];
}
function derniers_passages(): string {
    $l = db()->query('SELECT x.*, p.nom, p.prenom, u.nom qui FROM passages x JOIN people p ON p.id=x.person_id LEFT JOIN users u ON u.id=x.user_id ORDER BY x.id DESC LIMIT 15')->fetchAll(); if (!$l) return '';
    $h = '<section><h2>Derniers passages</h2><ul class="liste">'; foreach ($l as $x) $h .= '<li><span><b>' . e(PASSAGES[$x['type']] ?? '') . '</b> · <a href="?p=personne&amp;id=' . $x['person_id'] . '">' . e(nom_personne($x)) . '</a>' . ($x['detail'] ? ' · ' . e($x['detail']) : '') . '</span><small>' . dt($x['le']) . ($x['qui'] ? ' · ' . e($x['qui']) : '') . '</small></li>';
    return $h . '</ul></section>';
}
function parcours(int $id): string {
    $h = '<section><h2>Parcours</h2><ol class="parcours">'; foreach (q('SELECT x.*, u.nom qui FROM passages x LEFT JOIN users u ON u.id=x.user_id WHERE x.person_id=? ORDER BY x.le DESC, x.id DESC', [$id]) as $x) $h .= '<li class="' . e($x['type']) . '"><b>' . e(PASSAGES[$x['type']] ?? '') . '</b>' . ($x['detail'] ? ' : ' . e($x['detail']) : '') . '<br><small>' . dt($x['le']) . ($x['qui'] ? ' · ' . e($x['qui']) : '') . '</small></li>';
    return $h . '</ol></section>';
}
function champs_metier(array $p = []): string {
    return '<div class="deux">' . saisie('ancien_poste', 'Ancien métier ou poste', ancien('ancien_poste', $p['ancien_poste'] ?? ''), 'maxlength="190" placeholder="Militaire, biologiste, cuisinier…"') . saisie('etudes', 'Études et diplômes', ancien('etudes', $p['etudes'] ?? ''), 'maxlength="190"') . '</div>' . saisie('competences', 'Autres compétences', ancien('competences', $p['competences'] ?? ''), 'maxlength="300" placeholder="Permis, langues, premiers secours…"');
}
function ecran_arrivee(array $moi): string {
    $x = fn($k, $d = '') => ancien($k, $d);
    return '<a class="retour" href="?p=entrees">← Entrées et sorties</a>' . entete('Nouvel arrivant') . '<section class="large">' . ouvrir_form('personne_ajout') . '<h2>Identité</h2><div class="deux">' . saisie('nom', 'Nom *', $x('nom'), 'required maxlength="120" autofocus', 'Mets « Inconnu » si besoin.') . saisie('prenom', 'Prénom *', $x('prenom'), 'required maxlength="120"') . saisie('naissance', 'Date de naissance', $x('naissance'), 'type="date" max="' . date('Y-m-d') . '"') . saisie('telephone', 'Téléphone', $x('telephone'), 'type="tel" maxlength="40"')
        . saisie('matricule', 'Numéro qu\'il a déjà', $x('matricule'), 'maxlength="60"') . saisie('famille', 'Groupe ou famille', $x('famille'), 'maxlength="120"') . saisie('provenance', 'Vient de', $x('provenance'), 'maxlength="190"') . saisie('emplacement', 'Emplacement donné', $x('emplacement'), 'maxlength="80" placeholder="Tente 4, lit 12…"') . '</div><h2>Métier et études</h2><p class="aide">Le logiciel s\'en sert pour conseiller un poste.</p>' . champs_metier()
        . '<h2>Entrée</h2><div class="deux">' . choix('type', 'Qui est-ce ?', TYPES_PERSONNE, $x('type', 'accueilli')) . saisie('fonction', 'Fonction dans le camp', $x('fonction'), 'maxlength="80"') . '</div><label class="champ"><span>Remarque (rien de médical ici)</span><textarea name="remarque" maxlength="2000" rows="3">' . e($x('remarque')) . '</textarea></label><label class="case"><input type="checkbox" name="visite" checked> Doit voir le médecin avant d\'entrer dans la base</label><h2>Ce qu\'il apporte</h2><p class="aide">Eau, nourriture, matériel… L\'équipe du stock contrôlera avant de le faire entrer.</p>' . champs_apport() . '<button class="plein">Valider l\'arrivée</button></form></section>';
}
function ecran_visites(array $moi): string {
    $h = entete('Visites médicales'); $l = db()->query("SELECT p.*, (SELECT MAX(le) FROM passages x WHERE x.person_id=p.id AND x.type='visite') depuis FROM people p WHERE sortie IS NULL AND statut IN ('attente','isolement') ORDER BY statut, depuis")->fetchAll();
    foreach (['attente' => ['En attente', 'Personne n\'attend le médecin.'], 'isolement' => ['En isolement', 'Personne n\'est en isolement.']] as $k => [$t, $vide]) {
        $h .= "<section><h2>$t</h2>"; $n = 0; $ul = ''; foreach ($l as $p) if ($p['statut'] === $k) { $n++; $ul .= '<li><span><a href="?p=personne&amp;id=' . $p['id'] . '">' . e(nom_personne($p)) . '</a> · n° ' . $p['id'] . ($p['emplacement'] ? ' · ' . e($p['emplacement']) : '') . ($k === 'attente' && $p['depuis'] ? '<br><small>Attend depuis le ' . dt($p['depuis']) . '</small>' : '') . '</span><a class="bouton ' . ($k === 'attente' ? 'plein' : 'ton') . '" href="?p=visite&amp;id=' . $p['id'] . '">' . ($k === 'attente' ? 'Faire la visite' : 'Revoir') . '</a></li>'; }
        $h .= $n ? "<ul class=\"liste\">$ul</ul></section>" : "<p class=\"aide\">$vide</p></section>";
    }
    return $h;
}
function ecran_visite(array $moi): string {
    $p = personne((int)lire('id')); $id = $p['id']; journal("A ouvert la visite médicale du dossier n° $id"); $x = fn($k) => ancien($k);
    $zone = fn($k, $t, $a = '', $r = 3) => '<label class="champ"><span>' . $t . '</span><textarea name="' . $k . '" rows="' . $r . '" maxlength="3000" ' . $a . '>' . e($x($k)) . '</textarea></label>';
    $h = '<a class="retour" href="?p=personne&amp;id=' . $id . '">← ' . e(nom_personne($p)) . '</a>' . entete('Visite médicale') . '<p class="aide">' . e(nom_personne($p)) . ' · dossier n° ' . $id . ($p['naissance'] ? ' · ' . (new DateTime($p['naissance']))->diff(new DateTime())->y . ' ans' : '') . '</p><section class="large">' . ouvrir_form('visite_enregistrer') . cache('id', $id)
        . '<fieldset><legend>Signes</legend><div class="cases">' . implode('', array_map(fn($z) => '<label class="case"><input type="checkbox" name="signes[]" value="' . e($z) . '"' . (in_array($z, (array)($_SESSION['saisie_page']['signes'] ?? []), true) ? ' checked' : '') . '> ' . e($z) . '</label>', SIGNES)) . '</div></fieldset>' . $zone('symptomes', 'Détails, depuis quand') . '<div class="deux">' . saisie('douleur_ou', 'Douleurs : où ?', $x('douleur_ou'), 'maxlength="190"') . saisie('douleur', 'Douleur de 0 à 10', $x('douleur'), 'type="number" min="0" max="10"') . saisie('temperature', 'Température (°C)', $x('temperature'), 'type="number" step="0.1" min="20" max="45"') . saisie('pouls', 'Pouls (par minute)', $x('pouls'), 'type="number" min="0" max="300"') . saisie('tension', 'Tension', $x('tension'), 'maxlength="20" placeholder="12/8"') . saisie('saturation', 'Oxygène (%)', $x('saturation'), 'type="number" min="0" max="100"') . '</div>'
        . $zone('blessures', 'Blessures') . $zone('allergies', 'Allergies', '', 2) . $zone('traitements', 'Traitements en cours', '', 2) . $zone('antecedents', 'Antécédents et vaccins', '', 2) . $zone('observations', 'Examen et observations', '', 5) . '<fieldset><legend>Décision</legend><p class="aide">L\'accueil voit seulement la décision et la consigne, pas le reste.</p>';
    foreach (DECISIONS as $k => $t) $h .= '<label class="case"><input type="radio" name="decision" value="' . $k . '" required' . ($x('decision') === $k ? ' checked' : '') . '> ' . e($t) . '</label>';
    return $h . '</fieldset>' . saisie('consigne', 'Consigne pour l\'accueil', $x('consigne'), 'maxlength="190" placeholder="Tente à part, à revoir demain…"', 'Visible par l\'accueil : n\'écris pas la maladie ici.') . '<button class="plein">Terminer la visite</button></form></section>';
}
function ecran_postes(array $moi): string {
    $h = entete('Postes', bouton_dialogue('ajout', 'Ajouter un poste')) . '<p class="aide">Qui fait quoi dans la base. Les mots-clés servent à conseiller un poste à partir de l\'ancien métier ou des études.</p>'; $d = ''; $gens = [];
    foreach (db()->query("SELECT id,nom,prenom,poste_id,dehors,sortie,statut,retour_prevu FROM people WHERE poste_id IS NOT NULL AND sortie IS NULL ORDER BY nom") as $p) $gens[$p['poste_id']][] = $p;
    $sans = array_filter(db()->query("SELECT * FROM people WHERE poste_id IS NULL AND sortie IS NULL AND statut='admis' ORDER BY nom LIMIT 300")->fetchAll(), 'poste_conseille');
    if ($sans) { $h .= '<section><h2>Postes conseillés</h2><ul class="liste">'; foreach ($sans as $p) { $c = poste_conseille($p); $h .= '<li><span><a href="?p=personne&amp;id=' . $p['id'] . '">' . e(nom_personne($p)) . '</a> : <b>' . e($c['nom']) . '</b><br><small>' . e($c['raison']) . '</small></span>' . ouvrir_form('poste_donner') . cache('id', $p['id']) . cache('poste_id', $c['id']) . '<button class="ton">Donner ce poste</button></form></li>'; } $h .= '</ul></section>'; }
    $h .= '<div class="grille">'; $champs = fn($x = []) => saisie('nom', 'Nom *', $x['nom'] ?? '', 'required maxlength="80"') . saisie('besoin', 'Personnes nécessaires', (string)($x['besoin'] ?? 0), 'type="number" min="0" max="10000" required', '0 = pas d\'objectif.') . '<label class="champ"><span>Mots-clés, séparés par des virgules</span><textarea name="mots" rows="4" maxlength="500">' . e($x['mots'] ?? '') . '</textarea><small>Le début du mot suffit : « électric » trouve électricien et électricité.</small></label>';
    foreach (postes() as $id => $x) { $n = count($gens[$id] ?? []); $h .= '<section><div class="ligne"><h2>' . e($x['nom']) . '</h2>' . bouton_dialogue("p$id", 'Modifier', 'texte') . '</div><p><span class="puce' . ($n < $x['besoin'] ? ' rouge' : '') . '">' . $n . ($x['besoin'] ? ' sur ' . $x['besoin'] : '') . ' personne' . ($n > 1 ? 's' : '') . '</span></p><ul class="coches">'; foreach ($gens[$id] ?? [] as $p) $h .= '<li><a href="?p=personne&amp;id=' . $p['id'] . '">' . e(nom_personne($p)) . '</a>' . ($p['dehors'] ? ' (dehors)' : '') . '</li>'; $h .= '</ul></section>'; $d .= dlg("p$id", 'Modifier le poste', 'poste_modif', cache('id', $id) . $champs($x), 'Enregistrer'); }
    return $h . '</div>' . $d . dlg('ajout', 'Ajouter un poste', 'poste_ajout', $champs(), 'Ajouter');
}

function actions_entrees(string $a, array $moi, int $id): string {
    switch ($a) {
        case 'personne_ajout':
            $v = lire_personne(); $visite = isset($_POST['visite']); db()->beginTransaction();
            q('INSERT INTO people (nom,prenom,naissance,telephone,provenance,famille,emplacement,remarque,type,fonction,matricule,ancien_poste,etudes,competences,statut,cree_par) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)', [...$v, $visite ? 'attente' : 'admis', $moi['id']]);
            $id = (int)db()->lastInsertId(); passage($id, 'arrivee', trim(($v[4] ? "vient de {$v[4]}" : '') . ($v[6] ? ($v[4] ? ', ' : '') . "emplacement {$v[6]}" : '')), $moi); if ($visite) passage($id, 'visite', '', $moi); $na = enregistrer_apport($id, $moi); db()->commit();
            journal("A enregistré la personne n° $id"); message("Personne enregistrée, dossier n° $id." . ($visite ? ' Elle est en attente du médecin.' : '') . ($na ? ' Ses apports sont transmis au stock.' : '')); return "?p=personne&id=$id";
        case 'personne_sortie':
            personne($id); $s = q('UPDATE people SET sortie=NOW(), destination=?, dehors=NULL, retour_prevu=NULL, poste_id=NULL WHERE id=? AND sortie IS NULL', [post('destination'), $id]); exiger($s->rowCount() > 0, 'Cette personne est déjà partie.');
            passage($id, 'depart', post('destination'), $moi); journal("A noté le départ de la personne n° $id");
            // Son compte est fermé avec elle, sauf le sien et ceux des administrateurs système.
            $u = q('SELECT u.id, u.login FROM users u JOIN roles r ON r.id=u.role_id WHERE u.person_id=? AND u.actif=1 AND u.id<>? AND r.protege=0', [$id, $moi['id']])->fetch(); if ($u) { q('UPDATE users SET actif=0 WHERE id=?', [$u['id']]); journal("Compte « {$u['login']} » désactivé : départ de la personne"); }
            message('Départ enregistré.' . ($u ? ' Son compte est désactivé.' : '')); return "?p=personne&id=$id";
        case 'personne_retour': // revient après un départ : le médecin la revoit
            personne($id); $s = q("UPDATE people SET sortie=NULL, destination='', consigne='', statut='attente' WHERE id=? AND sortie IS NOT NULL", [$id]); exiger($s->rowCount() > 0, 'Cette personne est déjà présente.');
            passage($id, 'arrivee', 'de retour dans la base', $moi); passage($id, 'visite', '', $moi); journal("A noté le retour de la personne n° $id"); message('La personne est de nouveau là. Elle est en attente du médecin.'); return "?p=personne&id=$id";
        case 'dehors_sortie':
            $ou = post('ou'); exiger($ou !== '', 'Indique où va la personne.'); $r = post('retour_prevu'); $r = $r === '' ? null : DateTime::createFromFormat('!Y-m-d\TH:i', substr($r, 0, 16)); exiger($r !== false, "L'heure de retour est incorrecte."); exiger(!$r || $r > new DateTime(), "L'heure de retour est déjà passée.");
            $p = personne($id); exiger(!$p['sortie'], 'Cette personne est partie.'); exiger($p['statut'] === 'admis', 'Cette personne ne peut pas sortir : ' . mb_strtolower(STATUTS_PERSONNE[$p['statut']]) . '.');
            $s = q('UPDATE people SET dehors=NOW(), dehors_ou=?, retour_prevu=? WHERE id=? AND dehors IS NULL', [$ou, $r ? $r->format('Y-m-d H:i:s') : null, $id]); exiger($s->rowCount() > 0, 'Cette personne est déjà dehors.');
            passage($id, 'dehors', $ou . ($r ? ', retour prévu ' . $r->format('d/m/Y H:i') : ''), $moi); journal("A noté la sortie à l'extérieur de la personne n° $id"); message("Sortie à l'extérieur enregistrée."); return '?p=entrees&f=dehors';
        case 'dehors_retour':
            $p = personne($id); $v = isset($_POST['visite']); $s = q('UPDATE people SET dehors=NULL, dehors_ou=\'\', retour_prevu=NULL' . ($v ? ", statut='attente', consigne=''" : '') . ' WHERE id=? AND dehors IS NOT NULL', [$id]); exiger($s->rowCount() > 0, 'Cette personne n\'est pas dehors.');
            passage($id, 'retour', trim(post('detail') . (en_retard($p) ? ' (en retard)' : '')), $moi); if ($v) passage($id, 'visite', '', $moi); journal("A noté le retour de la personne n° $id"); message('Retour enregistré.' . ($v ? ' La personne est en attente du médecin.' : '')); return '?p=entrees&f=' . ($v ? 'attente' : 'base');
        case 'visite_demander':
            $p = personne($id); exiger(!$p['sortie'], 'Cette personne est partie.'); $s = q("UPDATE people SET statut='attente', consigne='' WHERE id=? AND statut<>'attente'", [$id]); exiger($s->rowCount() > 0, 'Cette personne attend déjà le médecin.'); passage($id, 'visite', '', $moi); journal("A demandé une visite médicale pour la personne n° $id"); message('Visite demandée au médecin.'); return "?p=personne&id=$id";
        case 'poste_donner':
            $p = personne($id); $n = (int)post('poste_id'); $x = $n ? (postes()[$n] ?? null) : ['nom' => 'aucun poste']; exiger((bool)$x, 'Poste inconnu.'); exiger(!$p['sortie'] && (!$n || $p['statut'] === 'admis'), "Le médecin doit d'abord laisser entrer cette personne.");
            q('UPDATE people SET poste_id=?' . ($n ? ", type='equipe', fonction=IF(fonction='',?,fonction)" : '') . ' WHERE id=?', $n ? [$n, $x['nom'], $id] : [null, $id]); passage($id, 'poste', $x['nom'], $moi); journal("A donné le poste « {$x['nom']} » à la personne n° $id"); message('Poste enregistré.'); return "?p=personne&id=$id";
        case 'poste_ajout': case 'poste_modif':
            $v = [post('nom', 80), post('mots', 500), entier('besoin')]; exiger($v[0] !== '', 'Le nom du poste est obligatoire.'); exiger(!q('SELECT 1 FROM postes WHERE nom=? AND id<>?', [$v[0], $id])->fetch(), 'Ce poste existe déjà.');
            if ($a === 'poste_ajout') q('INSERT INTO postes (nom,mots,besoin) VALUES (?,?,?)', $v); else q('UPDATE postes SET nom=?,mots=?,besoin=? WHERE id=?', [...$v, $id]); journal("A enregistré le poste « {$v[0]} »"); message('Poste enregistré.'); return '?p=postes';
    }
    return '?';
}
function enregistrer_visite(array $moi, int $id): string {
    $p = personne($id); $d = post('decision'); exiger(isset(DECISIONS[$d]), 'Choisis une décision.'); exiger(!$p['sortie'], 'Cette personne est partie.'); $t = [];
    foreach (['symptomes' => 'Symptômes', 'douleur_ou' => 'Douleurs', 'douleur' => 'Douleur sur 10', 'temperature' => 'Température (°C)', 'pouls' => 'Pouls', 'tension' => 'Tension', 'saturation' => 'Oxygène (%)', 'blessures' => 'Blessures', 'allergies' => 'Allergies', 'traitements' => 'Traitements en cours', 'antecedents' => 'Antécédents et vaccins', 'observations' => 'Examen et observations'] as $k => $n) if (($v = post($k, 3000)) !== '') $t[] = "$n : $v";
    $sg = array_values(array_intersect(SIGNES, (array)($_POST['signes'] ?? []))); if ($sg) array_unshift($t, 'Signes : ' . implode(', ', $sg)); $c = post('consigne'); $t[] = 'Décision : ' . DECISIONS[$d] . ($c !== '' ? " ($c)" : ''); db()->beginTransaction();
    q('INSERT INTO medical_notes (person_id,type,contenu_chiffre,user_id) VALUES (?,?,?,?)', [$id, 'Visite', chiffrer(implode("\n", $t)), $moi['id']]); ajouter_constantes($id, $moi); q('UPDATE people SET statut=?, consigne=? WHERE id=?', [$d, $c, $id]); if ($d !== 'admis') q('UPDATE people SET poste_id=NULL WHERE id=?', [$id]);
    passage($id, 'decision', DECISIONS[$d] . ($c !== '' ? ", $c" : ''), $moi); db()->commit(); journal("A terminé la visite médicale du dossier n° $id"); message('Visite terminée. L\'accueil voit la décision.'); return '?p=visites';
}
