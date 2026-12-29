<?php
// Journal de bord et rapports de mission.
const NIVEAUX = ['info' => 'Information', 'important' => 'Important', 'urgent' => 'Urgent'];
const STATUTS = ['preparation' => 'En préparation', 'encours' => 'En cours', 'terminee' => 'Terminée', 'annulee' => 'Annulée'];
function ecran_bord(array $moi): string {
    $r = lire('q'); $n = lire('niveau'); $j = lire('jour'); $w = '1'; $p = [];
    if ($r !== '') { $l = '%' . addcslashes($r, '%_\\') . '%'; $w .= ' AND (titre LIKE ? OR texte LIKE ?)'; array_push($p, $l, $l); }
    if (isset(NIVEAUX[$n])) { $w .= ' AND niveau=?'; $p[] = $n; } else $n = '';
    if (preg_match('/^\d{4}-\d\d-\d\d$/', $j)) { $w .= ' AND DATE(b.le)=?'; $p[] = $j; } else $j = '';
    $h = entete('Journal de bord', peut($moi, 'bord.ecrire') ? bouton_dialogue('ajout', 'Écrire') : '') . '<p class="aide">Une entrée ne peut pas être modifiée. Pour corriger, écris-en une nouvelle.</p>';
    $h .= '<form class="recherche" method="get">' . cache('p', 'bord') . '<input type="search" name="q" value="' . e($r) . '" placeholder="Rechercher" aria-label="Rechercher"><input type="date" name="jour" value="' . e($j) . '" aria-label="Jour"><select name="niveau" aria-label="Importance"><option value="">Tout</option>'; foreach (NIVEAUX as $k => $t) $h .= "<option value=\"$k\"" . ($k === $n ? ' selected' : '') . ">$t</option>"; $h .= '</select><button class="ton">Rechercher</button></form>';
    $jour = ''; $lignes = q("SELECT b.*, u.nom FROM bord b JOIN users u ON u.id=b.user_id WHERE $w ORDER BY b.id DESC LIMIT 200", $p)->fetchAll();
    if (!$lignes) return $h . '<p class="vide">Aucune entrée.</p>' . bord_dialogue($moi);
    foreach ($lignes as $b) {
        $d = date('d/m/Y', strtotime($b['le'])); if ($d !== $jour) { $h .= ($jour ? '</section>' : '') . "<section><h2>$d</h2>"; $jour = $d; }
        $h .= '<article class="' . e($b['niveau']) . '"><div class="ligne"><b>' . e($b['titre']) . '</b><small>' . ($b['niveau'] !== 'info' ? '<span class="puce' . ($b['niveau'] === 'urgent' ? ' rouge' : '') . '">' . NIVEAUX[$b['niveau']] . '</span> ' : '') . date('H:i', strtotime($b['le'])) . ' · ' . e($b['nom']) . '</small></div>' . texte_riche($b['texte'], peut($moi, 'encyclo.voir')) . '</article>';
    }
    return $h . '</section>' . bord_dialogue($moi);
}
function bord_dialogue(array $moi): string { return peut($moi, 'bord.ecrire') ? dlg('ajout', 'Écrire dans le journal de bord', 'bord_ajout', saisie('titre', 'Titre *', ancien('titre'), 'required maxlength="160"') . choix('niveau', 'Importance', NIVEAUX, ancien('niveau', 'info')) . '<label class="champ"><span>Texte *</span><textarea name="texte" rows="7" maxlength="20000" required>' . e(ancien('texte')) . '</textarea></label>', 'Enregistrer') : ''; }
function mission(int $id): array { $m = q('SELECT m.*, u.nom auteur FROM missions m JOIN users u ON u.id=m.user_id WHERE m.id=?', [$id])->fetch(); exiger((bool)$m, 'Mission introuvable.'); $m['membres'] = q('SELECT p.id, p.nom, p.prenom, p.fonction FROM mission_membres x JOIN people p ON p.id=x.person_id WHERE x.mission_id=? ORDER BY p.nom', [$id])->fetchAll(); return $m; }
function ecran_missions(array $moi): string {
    $h = entete('Missions', peut($moi, 'missions.modifier') ? '<a class="bouton plein" href="?p=mission-ecrire">Nouvelle mission</a>' : ''); $l = db()->query("SELECT * FROM missions ORDER BY FIELD(statut,'encours','preparation','terminee','annulee'), COALESCE(depart,le) DESC LIMIT 300")->fetchAll();
    if (!$l) return $h . '<p class="vide">Aucune mission pour le moment.</p>';
    $h .= '<table><thead><tr><th>N°</th><th>Mission</th><th>Lieu</th><th>Départ</th><th>État</th></tr></thead><tbody>';
    foreach ($l as $m) $h .= '<tr><td data-t="N°">' . $m['id'] . '</td><td data-t="Mission"><a href="?p=mission&amp;id=' . $m['id'] . '">' . e($m['titre']) . '</a></td><td data-t="Lieu">' . e($m['lieu'] ?: '—') . '</td><td data-t="Départ">' . dt($m['depart']) . '</td><td data-t="État"><span class="puce' . ($m['statut'] === 'encours' ? ' vif' : '') . '">' . (STATUTS[$m['statut']] ?? '') . '</span></td></tr>';
    return $h . '</tbody></table>';
}
function ecran_mission(array $moi): string {
    $m = mission((int)lire('id')); $eq = implode(', ', array_map(fn($p) => nom_personne($p) . ($p['fonction'] ? ' (' . $p['fonction'] . ')' : ''), $m['membres']));
    $h = '<a class="retour" href="?p=missions">← Missions</a>' . entete($m['titre'], '<div class="boutons"><button type="button" class="ton" data-imprime>Imprimer le rapport</button>' . (peut($moi, 'missions.modifier') ? '<a class="bouton plein" href="?p=mission-ecrire&amp;id=' . $m['id'] . '">Modifier</a>' : '') . '</div>') . '<section><dl>';
    foreach (['Rapport' => 'Mission n° ' . $m['id'], 'État' => STATUTS[$m['statut']] ?? '', 'Lieu' => $m['lieu'] ?: '—', 'Départ' => dt($m['depart']), 'Retour' => dt($m['retour']), 'Équipe' => $eq ?: '—', 'Dernière modification' => dt($m['le']) . ' par ' . $m['auteur']] as $k => $v) $h .= "<div><dt>$k</dt><dd>" . e($v) . '</dd></div>';
    $h .= '</dl></section>'; foreach (['objectif' => 'Objectif', 'deroule' => 'Déroulé', 'bilan' => 'Bilan'] as $k => $t) if ($m[$k] !== '') $h .= "<section><h2>$t</h2>" . texte_riche($m[$k], peut($moi, 'encyclo.voir')) . '</section>';
    return $h;
}
function ecran_mission_ecrire(array $moi): string {
    $id = (int)lire('id'); $m = $id ? mission($id) : ['titre' => '', 'lieu' => '', 'statut' => 'preparation', 'depart' => null, 'retour' => null, 'objectif' => '', 'deroule' => '', 'bilan' => '', 'membres' => []];
    $dans = isset($_SESSION['saisie_page']) ? array_map('intval', (array)($_SESSION['saisie_page']['membres'] ?? [])) : array_column($m['membres'], 'id'); $quand = fn($k) => ancien($k, $m[$k] ? date('Y-m-d\TH:i', strtotime($m[$k])) : '');
    $gens = db()->query("SELECT id,nom,prenom,fonction,type FROM people WHERE type='equipe' AND sortie IS NULL AND statut='admis' ORDER BY nom")->fetchAll(); foreach ($m['membres'] as $x) if (!in_array($x['id'], array_column($gens, 'id'))) $gens[] = $x;
    $eq = ''; foreach ($gens as $g) $eq .= '<label class="case"><input type="checkbox" name="membres[]" value="' . $g['id'] . '"' . (in_array($g['id'], $dans) ? ' checked' : '') . '> ' . e(nom_personne($g) . ($g['fonction'] ? ' (' . $g['fonction'] . ')' : '')) . '</label>';
    $zone = fn($k, $t) => '<label class="champ"><span>' . $t . '</span><textarea name="' . $k . '" rows="5" maxlength="50000">' . e(ancien($k, $m[$k])) . '</textarea></label>';
    return '<a class="retour" href="?p=' . ($id ? "mission&amp;id=$id" : 'missions') . '">← Retour</a>' . entete($id ? 'Modifier la mission' : 'Nouvelle mission') . '<section class="large">' . ouvrir_form('mission_enregistrer') . cache('id', $id) . '<div class="deux">' . saisie('titre', 'Nom de la mission *', ancien('titre', $m['titre']), 'required maxlength="160"') . saisie('lieu', 'Lieu', ancien('lieu', $m['lieu']), 'maxlength="190"') . choix('statut', 'État', STATUTS, ancien('statut', $m['statut']))
        . saisie('depart', 'Départ', $quand('depart'), 'type="datetime-local"') . saisie('retour', 'Retour', $quand('retour'), 'type="datetime-local"') . '</div><fieldset><legend>Équipe</legend>' . ($eq ?: '<p class="aide">Personne n\'est enregistré comme « Équipe du camp ».</p>') . '</fieldset>' . $zone('objectif', 'Objectif') . $zone('deroule', 'Déroulé : ce qui s\'est passé') . $zone('bilan', 'Bilan : résultats, problèmes, suite à donner') . '<button class="plein">Enregistrer</button></form></section>';
}
function actions_bord(string $a, array $moi, int $id): string {
    if ($a === 'bord_ajout') {
        $t = post('titre', 160); $x = post('texte', 20000); $n = post('niveau'); exiger($t !== '' && $x !== '', 'Le titre et le texte sont obligatoires.');
        q('INSERT INTO bord (niveau,titre,texte,user_id) VALUES (?,?,?,?)', [isset(NIVEAUX[$n]) ? $n : 'info', $t, $x, $moi['id']]); journal("A écrit dans le journal de bord : « $t »"); message('Entrée enregistrée.'); return '?p=bord';
    }
    $quand = function (string $k): ?string { $v = post($k); if ($v === '') return null; $d = DateTime::createFromFormat('!Y-m-d\TH:i', substr($v, 0, 16)); exiger((bool)$d, 'Une des dates est incorrecte.'); return $d->format('Y-m-d H:i:s'); };
    $v = [post('titre', 160), post('lieu'), post('statut'), $quand('depart'), $quand('retour'), post('objectif', 50000), post('deroule', 50000), post('bilan', 50000), $moi['id']];
    exiger($v[0] !== '', 'Le nom de la mission est obligatoire.'); exiger(isset(STATUTS[$v[2]]), 'État inconnu.'); exiger(!$v[3] || !$v[4] || $v[4] >= $v[3], 'Le retour ne peut pas être avant le départ.');
    db()->beginTransaction();
    if ($id) { mission($id); q('UPDATE missions SET titre=?,lieu=?,statut=?,depart=?,retour=?,objectif=?,deroule=?,bilan=?,user_id=?,le=NOW() WHERE id=?', [...$v, $id]); q('DELETE FROM mission_membres WHERE mission_id=?', [$id]); }
    else { q('INSERT INTO missions (titre,lieu,statut,depart,retour,objectif,deroule,bilan,user_id) VALUES (?,?,?,?,?,?,?,?,?)', $v); $id = (int)db()->lastInsertId(); }
    foreach (array_unique(array_map('intval', (array)($_POST['membres'] ?? []))) as $p) { personne($p); q('INSERT INTO mission_membres VALUES (?,?)', [$id, $p]); }
    db()->commit(); journal("A enregistré la mission n° $id : « {$v[0]} »"); message('Mission enregistrée.'); return "?p=mission&id=$id";
}
