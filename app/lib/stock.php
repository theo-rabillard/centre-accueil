<?php
// Stock : liste, scan (code-barres, QR code) et étiquettes.
const MODES_SCAN = ['sortie' => 'Sortie', 'entree' => 'Entrée', 'voir' => 'Consulter'];
// Certaines douchettes USB réglées en anglais tapent &é"'(-è_çà à la place des chiffres sur un clavier français.
function nettoyer_code(string $c): string {
    $c = trim(preg_replace('/[\x00-\x1F\x7F]/u', '', $c)); $t = ['&' => '1', 'é' => '2', '"' => '3', "'" => '4', '(' => '5', '-' => '6', 'è' => '7', '_' => '8', 'ç' => '9', 'à' => '0'];
    return preg_match('/^[&é"\'(\-è_çà]{6,}$/u', $c) ? strtr($c, $t) : mb_substr($c, 0, 100);
}
function lire_peremption(): ?string { $v = post('peremption'); if ($v === '') return null; $d = DateTime::createFromFormat('!Y-m-d', $v); exiger($d && $d->format('Y-m-d') === $v, 'La date de péremption est incorrecte.'); return $v; }
function lire_conso(): float { $v = str_replace(',', '.', post('conso', 12)); $v = $v === '' ? '0' : $v; exiger(is_numeric($v) && $v >= 0 && $v <= 10000, 'La consommation est incorrecte.'); return (float)$v; }
function nb_a_nourrir(): int { static $n; return $n ??= (int)db()->query("SELECT COUNT(*) FROM people WHERE sortie IS NULL AND dehors IS NULL AND statut<>'refuse'")->fetchColumn(); }
function jours_restants(array $i): ?int { return $i['conso'] > 0 && nb_a_nourrir() > 0 ? (int)floor($i['quantite'] / ($i['conso'] * nb_a_nourrir())) : null; }
// Lots bientôt périmés (7 jours) ou déjà périmés.
function lots_a_surveiller(): array { return db()->query('SELECT l.*, i.nom, i.unite FROM stock_lots l JOIN stock_items i ON i.id=l.item_id WHERE l.quantite>0 AND l.peremption <= CURDATE() + INTERVAL 7 DAY ORDER BY l.peremption, i.nom')->fetchAll(); }
function champs_article(array $i = [], string $code = ''): string {
    return saisie('nom', 'Article *', $i['nom'] ?? '', 'required maxlength="120"') . '<div class="champ-scan">' . saisie('code', 'Code-barres ou QR code', $i['code'] ?? $code, 'maxlength="100" autocomplete="off"', 'Laisse vide si tu veux créer une étiquette.') . '<button type="button" class="ton" data-camera="une">Scanner</button></div>' . ($code !== '' ? cache('retour', 1) : '') . '<div class="deux">' . saisie('categorie', 'Catégorie', $i['categorie'] ?? '', 'maxlength="60" placeholder="Couchage, repas…"') . saisie('unite', 'Unité', $i['unite'] ?? '', 'maxlength="30" placeholder="pièces, litres…"') . saisie('seuil', "Seuil d'alerte", (string)($i['seuil'] ?? 0), 'type="number" min="0" max="1000000" required') . ($i ? '' : saisie('quantite', 'Quantité de départ', '0', 'type="number" min="0" max="1000000" required') . saisie('peremption', 'Péremption', '', 'type="date"')) . saisie('conso', 'Consommation par personne et par jour', rtrim(rtrim((string)($i['conso'] ?? '0'), '0'), '.') ?: '0', 'type="number" min="0" max="10000" step="0.001"', 'Sert à calculer combien de jours il reste. 0 = pas de calcul.') . '</div>';
}
function ecran_stock(array $moi): string {
    $w = peut($moi, 'stock.modifier'); $r = lire('q'); $p = []; $sql = 'SELECT * FROM stock_items'; if ($r !== '') { $l = '%' . addcslashes($r, '%_\\') . '%'; $sql .= ' WHERE nom LIKE ? OR categorie LIKE ? OR code=?'; $p = [$l, $l, nettoyer_code($r)]; }
    $items = q($sql . ' ORDER BY categorie, nom', $p)->fetchAll(); $d = ''; $code = nettoyer_code(lire('code'));
    $h = entete('Stock', $w ? '<div class="boutons"><a class="bouton ton" href="?p=historique-stock">Historique</a><a class="bouton ton" href="?p=flux">Flux</a><a class="bouton ton" href="?p=inventaires">Inventaire</a><a class="bouton ton" href="?p=etiquettes">Étiquettes</a><a class="bouton ton" href="?p=scan">Scanner</a><a class="bouton ton" href="?p=apports">Apports' . (($n = nb_apports()) ? " ($n)" : '') . '</a>' . bouton_dialogue('ajout', 'Nouveau produit') . '</div>' : '<a class="bouton ton" href="?p=historique-stock">Historique</a>');
    $h .= '<form class="recherche" method="get">' . cache('p', 'stock') . '<input type="search" name="q" value="' . e($r) . '" placeholder="Nom, catégorie ou code" aria-label="Rechercher"><button class="ton">Rechercher</button></form>';
    if ($lots = lots_a_surveiller()) { $h .= '<section><h2>Péremption</h2><ul class="liste">'; foreach ($lots as $l) { $per = $l['peremption'] < date('Y-m-d'); $h .= '<li><span><b>' . e($l['nom']) . '</b> : ' . e($l['quantite'] . ' ' . $l['unite']) . ' <span class="puce' . ($per ? ' rouge' : '') . '">' . ($per ? 'Périmé le ' : 'À utiliser avant le ') . date('d/m/Y', strtotime($l['peremption'])) . '</span></span>' . ($per && $w ? ouvrir_form('lot_jeter') . cache('id', $l['id']) . '<button class="ton">Sortir du stock</button></form>' : '') . '</li>'; } $h .= '</ul></section>'; }
    if (!$items) $h .= '<p class="vide">' . ($r !== '' ? 'Aucun article trouvé.' : 'Le stock est vide.') . '</p>';
    else {
        $h .= '<table><thead><tr><th>Article</th><th>Catégorie</th><th>Quantité</th><th>Reste</th><th>Alerte à</th><th></th></tr></thead><tbody>';
        foreach ($items as $i) {
            $n = $i['id'];
            $h .= '<tr><td data-t="Article"><span><b>' . e($i['nom']) . '</b>' . ($i['code'] ? '<br><small>' . e($i['code']) . '</small>' : '') . '</span></td><td data-t="Catégorie">' . e($i['categorie'] ?: '—') . '</td><td data-t="Quantité"><span class="puce' . ($i['quantite'] <= $i['seuil'] ? ' rouge' : '') . '">' . e($i['quantite'] . ' ' . $i['unite']) . '</span></td><td data-t="Reste">' . (($jr = jours_restants($i)) === null ? '—' : '<span class="puce' . ($jr < 4 ? ' rouge' : '') . '">' . $jr . ' jour' . ($jr > 1 ? 's' : '') . '</span>') . '</td><td data-t="Alerte à">' . $i['seuil'] . '</td><td class="actions">' . ($w ? bouton_dialogue("mvt$n", 'Entrée / sortie', 'ton') . bouton_dialogue("mod$n", 'Modifier', 'texte') : '') . '</td></tr>';
            if ($w) $d .= dlg("mvt$n", $i['nom'], 'stock_mouvement', cache('id', $n) . '<p class="aide">En stock : ' . e($i['quantite'] . ' ' . $i['unite']) . '</p><div class="deux">' . choix('sens', 'Mouvement', ['sortie' => 'Sortie (−)', 'entree' => 'Entrée (+)']) . saisie('nombre', 'Quantité', '1', 'type="number" min="1" max="1000000" required') . saisie('peremption', 'Péremption (pour une entrée)', '', 'type="date"') . '</div>' . champ_tiers() . saisie('motif', 'Motif', '', 'maxlength="190"') . '<p class="aide">À la sortie, ce qui périme en premier part en premier.</p>', 'Valider') . dlg("mod$n", "Modifier l'article", 'stock_modif', cache('id', $n) . champs_article($i), 'Enregistrer');
        }
        $h .= '</tbody></table>' . derniers_mouvements('1', []);
    }
    return $h . $d . ($w ? str_replace('<dialog id="ajout"', '<dialog id="ajout"' . ($code !== '' ? ' data-auto' : ''), dlg('ajout', 'Ajouter un article', 'stock_ajout', champs_article([], $code), 'Ajouter')) . scripts_scan() : '');
}
function derniers_mouvements(string $w, array $p): string {
    $m = q("SELECT m.*, i.nom article, u.nom qui FROM stock_moves m JOIN stock_items i ON i.id=m.item_id JOIN users u ON u.id=m.user_id WHERE $w ORDER BY m.id DESC LIMIT 20", $p)->fetchAll(); if (!$m) return '';
    $h = '<section><h2>Derniers mouvements</h2><ul class="liste">'; foreach ($m as $x) $h .= '<li><span><b>' . ($x['delta'] > 0 ? '+' : '−') . abs($x['delta']) . ' ' . e($x['article']) . '</b>' . ($x['tiers'] ? ' · ' . e($x['tiers']) : '') . ($x['motif'] ? ' · ' . e($x['motif']) : '') . '</span><small>' . dt($x['le']) . ' · ' . e($x['qui']) . '</small></li>'; return $h . '</ul></section>';
}
// Réponse pour le scan en continu : le téléphone reste sur la page. Sans effet pour une page normale.
function repondre(array $r): void { $GLOBALS['reponse'] = $r; }
function champ_scan(string $t = 'Code'): string { return '<div class="champ-scan">' . saisie('code', $t, '', 'required autofocus autocomplete="off" maxlength="100"') . '<button type="button" class="ton" data-camera>Scanner</button></div>'; }
function scripts_scan(): string { return '<script src="libs/zxing.js"></script><script src="scan.js?v=' . e(version()) . '"></script>'; }
function champ_tiers(string $v = ''): string { return saisie('tiers', 'Pour qui, ou d\'où ça vient ? *', $v, 'required maxlength="190" autocomplete="off" list="tiers" data-tiers', 'Scanne un badge, tape un numéro de dossier, un poste ou un nom.') . '<datalist id="tiers">' . implode('', array_map(fn($x) => '<option value="' . e($x['nom']) . '">', postes())) . '</datalist>'; }
// « Pour qui / d'où » est obligatoire. Un badge ou un numéro de dossier est relié à la personne.
function lire_tiers(): array {
    $t = post('tiers'); exiger(mb_strlen($t) >= 2 || ctype_digit($t), 'Indique pour qui c\'est, ou d\'où ça vient. C\'est obligatoire.');
    if ($i = code_personne($t)) { $p = q('SELECT id,nom,prenom,sortie FROM people WHERE id=?', [$i])->fetch(); exiger((bool)$p, "Il n'y a pas de dossier n° $i."); exiger(!$p['sortie'], nom_personne($p) . ' est partie de la base.'); return ['tiers' => mb_substr(nom_personne($p) . " (n° $i)", 0, 190), 'person_id' => $i]; }
    return ['tiers' => $t, 'person_id' => null];
}
function ecran_scan(array $moi): string {
    $mode = $_SESSION['scan_mode'] ?? 'sortie'; $s = $_SESSION['scan'] ?? null; unset($_SESSION['scan']); $_SESSION['apres_creation'] = '?p=scan';
    $h = '<a class="retour" href="?p=stock">← Stock</a>' . entete('Scanner') . '<section class="large">' . str_replace('<form ', '<form data-scan ', ouvrir_form('scan')) . '<div class="segments">'; foreach (MODES_SCAN as $k => $t) $h .= '<label><input type="radio" name="mode" value="' . $k . '"' . ($k === $mode ? ' checked' : '') . '><span>' . $t . '</span></label>';
    $h .= '</div>' . str_replace(' required maxlength="190"', ' maxlength="190"', champ_tiers($_SESSION['scan_tiers'] ?? '')) . saisie('nombre', 'Quantité par scan', (string)($_SESSION['scan_nombre'] ?? 1), 'type="number" min="1" max="10000" required') . champ_scan('Code du produit') . '<button class="plein">Valider</button></form><p class="aide">Sur téléphone ou tablette, appuie sur « Scanner » : la caméra reste ouverte et tu enchaînes les produits. Avec une douchette USB, vise simplement le code.</p></section>';
    if ($s && isset($s['inconnu'])) $h .= '<div class="message erreur ligne"><span>Code inconnu : <b>' . e($s['inconnu']) . '</b></span><a class="bouton plein" href="' . url(['p' => 'stock', 'code' => $s['inconnu']]) . '">Enregistrer ce produit</a></div>';
    elseif ($s && ($i = q('SELECT * FROM stock_items WHERE id=?', [$s['id']])->fetch())) $h .= '<section class="resultat"><p>' . ($s['delta'] ? '<strong>' . ($s['delta'] > 0 ? '+' : '−') . abs($s['delta']) . '</strong> ' : '') . '<b>' . e($i['nom']) . '</b></p><p>En stock : <span class="puce' . ($i['quantite'] <= $i['seuil'] ? ' rouge' : '') . '">' . e($i['quantite'] . ' ' . $i['unite']) . '</span></p></section>';
    return $h . derniers_mouvements('m.user_id=?', [$moi['id']]) . scripts_scan();
}
function ecran_etiquettes(array $moi): string {
    $sans = (int)db()->query('SELECT COUNT(*) FROM stock_items WHERE code IS NULL')->fetchColumn(); $l = db()->query('SELECT nom, code FROM stock_items WHERE code IS NOT NULL ORDER BY categorie, nom')->fetchAll();
    $h = '<a class="retour" href="?p=stock">← Stock</a>' . entete('Étiquettes', $l ? '<button type="button" class="plein" data-imprime>Imprimer</button>' : '');
    if ($sans) $h .= '<div class="message ligne"><span>' . $sans . ' article' . ($sans > 1 ? 's' : '') . ' sans code.</span>' . ouvrir_form('stock_codes') . '<button class="plein">Créer leurs QR codes</button></form></div>';
    if (!$l && !$sans) $h .= '<p class="vide">Le stock est vide.</p>';
    $h .= '<div class="etiquettes">'; foreach ($l as $i) $h .= '<div><i data-qr="' . e($i['code']) . '"></i><span><b>' . e($i['nom']) . '</b><br>' . e($i['code']) . '</span></div>';
    return $h . '</div><script src="libs/qrcode.js"></script><script src="scan.js?v=' . e(version()) . '"></script>';
}
// Entrée ou sortie de stock. Les lots suivent : une sortie prend d'abord ce qui périme en premier.
function mouvement(array $moi, int $id, int $delta, string $motif, ?string $peremption = null, ?int $lot = null, array $plus = []): void {
    $nom = q('SELECT nom FROM stock_items WHERE id=?', [$id])->fetchColumn(); exiger($nom !== false, 'Article introuvable.'); $seul = !db()->inTransaction(); if ($seul) db()->beginTransaction();
    $s = q('UPDATE stock_items SET quantite=quantite+? WHERE id=? AND quantite+? BETWEEN 0 AND 100000000', [$delta, $id, $delta]); exiger($s->rowCount() > 0, $delta < 0 ? "Il n'y a pas assez de stock pour cette sortie." : 'La quantité est trop grande.');
    if ($delta > 0) { $l = q('SELECT id FROM stock_lots WHERE item_id=? AND peremption <=> ? LIMIT 1', [$id, $peremption])->fetchColumn(); $l ? q('UPDATE stock_lots SET quantite=quantite+? WHERE id=?', [$delta, $l]) : q('INSERT INTO stock_lots (item_id,quantite,peremption) VALUES (?,?,?)', [$id, $delta, $peremption]); }
    else { $n = -$delta; foreach (q('SELECT id,quantite FROM stock_lots WHERE item_id=? AND quantite>0' . ($lot ? " AND id=$lot" : '') . ' ORDER BY peremption IS NULL, peremption, id FOR UPDATE', [$id])->fetchAll() as $l) { if (!$n) break; $x = min($n, $l['quantite']); q('UPDATE stock_lots SET quantite=quantite-? WHERE id=?', [$x, $l['id']]); $n -= $x; } q('DELETE FROM stock_lots WHERE item_id=? AND quantite<=0', [$id]); }
    $ap = q('SELECT quantite FROM stock_items WHERE id=?', [$id])->fetchColumn(); q('INSERT INTO stock_moves (item_id,delta,motif,user_id,type,tiers,person_id,apres) VALUES (?,?,?,?,?,?,?,?)', [$id, $delta, $motif, $moi['id'], $plus['type'] ?? ($delta > 0 ? 'entree' : 'sortie'), $plus['tiers'] ?? '', $plus['person_id'] ?? null, $ap]); journal(($delta > 0 ? 'Entrée' : 'Sortie') . ' de stock : ' . abs($delta) . " × $nom" . (!empty($plus['tiers']) ? ", {$plus['tiers']}" : '')); if ($seul) db()->commit();
}
function actions_stock(string $a, array $moi, int $id): string {
    switch ($a) {
        case 'stock_ajout': case 'stock_modif':
            $nom = post('nom', 120); $seuil = entier('seuil'); $code = nettoyer_code(post('code', 100)) ?: null; exiger($nom !== '', "Le nom de l'article est obligatoire.");
            exiger(!q('SELECT 1 FROM stock_items WHERE nom=? AND id<>?', [$nom, $id])->fetch(), 'Cet article existe déjà.'); if ($code !== null) { $x = q('SELECT nom FROM stock_items WHERE code=? AND id<>?', [$code, $id])->fetchColumn(); exiger($x === false, "Ce code est déjà celui de « $x »."); }
            if ($a === 'stock_ajout') {
                $qte = entier('quantite'); $per = lire_peremption(); $conso = lire_conso(); db()->beginTransaction(); q('INSERT INTO stock_items (nom,code,categorie,unite,seuil,conso) VALUES (?,?,?,?,?,?)', [$nom, $code, post('categorie', 60), post('unite', 30), $seuil, $conso]); $id = (int)db()->lastInsertId();
                if ($qte) mouvement($moi, $id, $qte, 'Stock de départ', $per, null, ['type' => 'depart', 'tiers' => 'Stock de départ']); journal("A ajouté l'article « $nom »"); db()->commit(); message('Article ajouté.'); if (post('retour') === '1' && isset($_SESSION['apres_creation'])) { $r = $_SESSION['apres_creation']; unset($_SESSION['apres_creation']); return $r; }
            } else { q('UPDATE stock_items SET nom=?,code=?,categorie=?,unite=?,seuil=?,conso=? WHERE id=?', [$nom, $code, post('categorie', 60), post('unite', 30), $seuil, lire_conso(), $id]); journal("A modifié l'article « $nom »"); message('Article modifié.'); }
            return '?p=stock';
        case 'stock_mouvement':
            $n = entier('nombre'); exiger($n > 0, 'Indique une quantité supérieure à zéro.'); mouvement($moi, $id, ($_POST['sens'] ?? '') === 'sortie' ? -$n : $n, post('motif'), lire_peremption(), null, lire_tiers()); message('Stock mis à jour.'); return '?p=stock';
        case 'scan':
            $m = post('mode'); $m = isset(MODES_SCAN[$m]) ? $m : 'voir'; $_SESSION['scan_mode'] = $m; $n = entier('nombre'); exiger($n > 0 && $n <= 10000, 'Quantité incorrecte.'); $_SESSION['scan_nombre'] = $n; $c = nettoyer_code(post('code', 100)); exiger($c !== '', 'Aucun code reçu.'); $_SESSION['scan_tiers'] = post('tiers'); if (preg_match('/^CA-?P-?\d+$/i', $c)) { $_POST['tiers'] = $c; $t = lire_tiers(); $_SESSION['scan_tiers'] = (string)$t['person_id']; message('Pour : ' . $t['tiers']); repondre(['article' => $t['tiers'], 'detail' => 'Scanne maintenant les produits', 'tiers' => (string)$t['person_id']]); return '?p=scan'; } $t = $m === 'voir' ? [] : lire_tiers();
            $i = q('SELECT id FROM stock_items WHERE code=?', [$c])->fetchColumn(); if ($i === false) { $_SESSION['scan'] = ['inconnu' => $c]; repondre(['inconnu' => $c]); return '?p=scan'; }
            $delta = ['sortie' => -$n, 'entree' => $n, 'voir' => 0][$m]; if ($delta) mouvement($moi, (int)$i, $delta, 'Scan', null, null, $t); $_SESSION['scan'] = ['id' => (int)$i, 'delta' => $delta]; $x = q('SELECT nom,quantite,unite FROM stock_items WHERE id=?', [$i])->fetch(); repondre(['article' => ($delta ? ($delta > 0 ? '+' : '−') . abs($delta) . ' ' : '') . $x['nom'], 'detail' => "En stock : {$x['quantite']} {$x['unite']}"]); return '?p=scan';
        case 'lot_jeter': $l = q('SELECT * FROM stock_lots WHERE id=? AND quantite>0 AND peremption<CURDATE()', [$id])->fetch(); exiger((bool)$l, 'Ce lot n\'est pas périmé ou n\'est plus là.'); mouvement($moi, (int)$l['item_id'], -(int)$l['quantite'], 'Périmé', null, (int)$l['id'], ['type' => 'perime', 'tiers' => 'Jeté']); message('Produits périmés sortis du stock.'); return '?p=stock';
        case 'stock_codes':
            $s = db()->query('SELECT id FROM stock_items WHERE code IS NULL')->fetchAll(PDO::FETCH_COLUMN); foreach ($s as $i) q('UPDATE stock_items SET code=? WHERE id=?', [sprintf('CA-%06d', $i), $i]);
            journal('A créé ' . count($s) . ' QR code(s) de stock'); message('QR codes créés.'); return '?p=etiquettes';
    }
    return '?';
}
