<?php
// Encyclopédie du camp : articles, recherche, liens [[Titre]], images et historique.
const CATEGORIES = ['Médical', 'Nourriture', 'Plantes', 'Animaux', 'Eau et hygiène', 'Technique', 'Lieux', 'Procédures', 'Histoire', 'Autre'];
const IMAGES = [IMAGETYPE_JPEG => 'image/jpeg', IMAGETYPE_PNG => 'image/png', IMAGETYPE_WEBP => 'image/webp', IMAGETYPE_GIF => 'image/gif'];

function article(int $id): array { $a = q('SELECT a.*, u.nom auteur FROM articles a JOIN users u ON u.id=a.user_id WHERE a.id=?', [$id])->fetch(); exiger((bool)$a, 'Article introuvable.'); return $a; }
function url(array $p): string { return '?' . e(http_build_query($p)); }
// Mise en forme simple : ## titre, - liste, **gras**, [[lien vers un article]]. Tout le reste est échappé.
function texte_riche(string $t, bool $liens = true): string {
    $h = ''; $ul = false; $p = [];
    $fin = function () use (&$h, &$p, &$ul) { if ($p) { $h .= '<p>' . implode('<br>', $p) . '</p>'; $p = []; } if ($ul) { $h .= '</ul>'; $ul = false; } };
    $ligne = function (string $l) use ($liens): string {
        $l = preg_replace('/\*\*(.+?)\*\*/u', '<b>$1</b>', e($l));
        return !$liens ? $l : preg_replace_callback('/\[\[(.+?)\]\]/u', function ($m) {
            $titre = trim(html_entity_decode($m[1], ENT_QUOTES)); $id = q('SELECT id FROM articles WHERE titre=? AND archive=0', [$titre])->fetchColumn();
            return $id ? '<a href="?p=article&amp;id=' . $id . '">' . $m[1] . '</a>' : '<a class="manque" href="' . url(['p' => 'article-ecrire', 'titre' => $titre]) . '" title="Cet article n\'existe pas encore">' . $m[1] . '</a>';
        }, $l);
    };
    foreach (preg_split('/\R/u', $t) as $l) {
        if (trim($l) === '') $fin();
        elseif (preg_match('/^(#{1,3})\s+(.+)$/u', $l, $m)) { $fin(); $n = strlen($m[1]) + 1; $h .= "<h$n>" . $ligne($m[2]) . "</h$n>"; }
        elseif (preg_match('/^\s*[-*•]\s+(.+)$/u', $l, $m)) { if (!$ul) { $fin(); $h .= '<ul>'; $ul = true; } $h .= '<li>' . $ligne($m[1]) . '</li>'; }
        else { if ($ul) $fin(); $p[] = $ligne($l); }
    }
    $fin(); return '<div class="riche">' . $h . '</div>';
}
function ecran_encyclopedie(array $moi): string {
    $r = lire('q'); $c = lire('c'); $arch = lire('archives') === '1' && peut($moi, 'encyclo.modifier'); $page = max(1, (int)lire('n'));
    $w = 'archive=' . ($arch ? 1 : 0); $p = [];
    if (in_array($c, CATEGORIES, true)) { $w .= ' AND categorie=?'; $p[] = $c; } else $c = '';
    foreach (array_slice(preg_split('/\s+/u', $r, -1, PREG_SPLIT_NO_EMPTY), 0, 8) as $m) { $w .= ' AND (titre LIKE ? OR mots LIKE ? OR contenu LIKE ?)'; $l = '%' . addcslashes($m, '%_\\') . '%'; array_push($p, $l, $l, $l); }
    $nb = (int)q("SELECT COUNT(*) FROM articles WHERE $w", $p)->fetchColumn();
    $ordre = $r !== '' ? '(titre LIKE ?) DESC, titre' : 'titre'; $l = '%' . addcslashes($r, '%_\\') . '%';
    $arts = q("SELECT id,titre,categorie,mots,LEFT(contenu,220) debut FROM articles WHERE $w ORDER BY $ordre LIMIT 40 OFFSET " . (($page - 1) * 40), $r !== '' ? [...$p, $l] : $p)->fetchAll();
    $compte = db()->query('SELECT categorie, COUNT(*) FROM articles WHERE archive=0 GROUP BY categorie')->fetchAll(PDO::FETCH_KEY_PAIR);
    $h = entete($arch ? 'Articles archivés' : 'Encyclopédie', peut($moi, 'encyclo.modifier') && !$arch ? '<a class="bouton plein" href="?p=article-ecrire">Écrire un article</a>' : '');
    $h .= '<form class="recherche" method="get">' . cache('p', 'encyclopedie') . ($c ? cache('c', $c) : '') . ($arch ? cache('archives', 1) : '') . '<input type="search" name="q" value="' . e($r) . '" placeholder="Chercher dans toute la base" aria-label="Rechercher"><button class="ton">Rechercher</button></form>';
    if (!$arch) { $h .= '<div class="onglets"><a href="' . url(['p' => 'encyclopedie', 'q' => $r]) . '"' . ($c === '' ? ' class="actif"' : '') . '>Tout (' . array_sum($compte) . ')</a>'; foreach (CATEGORIES as $k) $h .= '<a href="' . url(['p' => 'encyclopedie', 'c' => $k, 'q' => $r]) . '"' . ($k === $c ? ' class="actif"' : '') . '>' . e($k) . (isset($compte[$k]) ? " ({$compte[$k]})" : '') . '</a>'; $h .= '</div>'; }
    if (!$arts) $h .= '<p class="vide">' . ($r !== '' || $c ? 'Aucun article trouvé.' : ($arch ? 'Aucun article archivé.' : "L'encyclopédie est vide. Écris le premier article : une plante, une recette, un soin, une panne réparée…")) . '</p>';
    $h .= '<div class="grille">'; foreach ($arts as $a) $h .= '<a class="carte article" href="?p=article&amp;id=' . $a['id'] . '"><span class="puce">' . e($a['categorie']) . '</span><h2>' . e($a['titre']) . '</h2><p>' . e(mb_strimwidth(trim(preg_replace('/[#*\[\]\s]+/u', ' ', $a['debut'])), 0, 140, '…')) . '</p></a>'; $h .= '</div>';
    if ($nb > 40) { $h .= '<div class="onglets">'; for ($i = 1; $i <= ceil($nb / 40); $i++) if ($i === 1 || abs($i - $page) < 3 || $i == ceil($nb / 40)) $h .= '<a' . ($i === $page ? ' class="actif"' : '') . ' href="' . url(['p' => 'encyclopedie', 'c' => $c, 'q' => $r, 'n' => $i, 'archives' => $arch ? 1 : 0]) . "\">$i</a>"; $h .= '</div>'; }
    if (peut($moi, 'encyclo.modifier')) $h .= '<p><a href="?p=encyclopedie' . ($arch ? '">← Encyclopédie' : '&amp;archives=1">Articles archivés') . '</a></p>';
    return $h;
}
function ecran_article(array $moi): string {
    $a = article((int)lire('id')); $id = $a['id']; $w = peut($moi, 'encyclo.modifier'); exiger(!$a['archive'] || $w, 'Article introuvable.');
    $b = $w ? '<div class="boutons">' . ($a['archive'] ? ouvrir_form('article_restaurer') . cache('id', $id) . '<button class="plein">Remettre en ligne</button></form>' : bouton_dialogue('image', 'Ajouter une image', 'ton') . '<a class="bouton plein" href="?p=article-ecrire&amp;id=' . $id . '">Modifier</a>') . '</div>' : '';
    $h = '<a class="retour" href="?p=encyclopedie">← Encyclopédie</a>' . entete($a['titre'], $b) . '<p class="meta"><a class="puce" href="' . url(['p' => 'encyclopedie', 'c' => $a['categorie']]) . '">' . e($a['categorie']) . '</a> ' . ($a['archive'] ? '<span class="puce rouge">Archivé</span> ' : '') . '<small>Version ' . $a['version'] . ', ' . dt($a['le']) . ' par ' . e($a['auteur']) . '</small></p>';
    if ($a['categorie'] === 'Médical') $h .= '<div class="bandeau">Informations générales, écrites par l\'équipe du camp. Elles ne remplacent pas l\'avis d\'un professionnel de santé.</div>';
    $h .= '<section>' . texte_riche($a['contenu']) . '</section>';
    $im = q('SELECT id, legende FROM article_images WHERE article_id=? ORDER BY id', [$id])->fetchAll();
    if ($im) { $h .= '<div class="images">'; foreach ($im as $i) $h .= '<figure><a href="?p=image&amp;id=' . $i['id'] . '" target="_blank"><img loading="lazy" src="?p=image&amp;id=' . $i['id'] . '" alt="' . e($i['legende'] ?: 'Image de l\'article') . '"></a><figcaption>' . e($i['legende']) . ($w ? ouvrir_form('image_suppr') . cache('id', $i['id']) . '<button class="texte">Retirer</button></form>' : '') . '</figcaption></figure>'; $h .= '</div>'; }
    $t = '%[[' . addcslashes($a['titre'], '%_\\') . ']]%'; $liens = q('SELECT id,titre FROM articles WHERE archive=0 AND id<>? AND contenu LIKE ? ORDER BY titre LIMIT 30', [$id, $t])->fetchAll();
    if ($liens) { $h .= '<section><h2>Articles qui en parlent</h2><ul class="liste">'; foreach ($liens as $x) $h .= '<li><a href="?p=article&amp;id=' . $x['id'] . '">' . e($x['titre']) . '</a></li>'; $h .= '</ul></section>'; }
    if ($w) $h .= '<div class="boutons"><a class="bouton texte" href="?p=article-historique&amp;id=' . $id . '">Historique</a>' . (!$a['archive'] ? ouvrir_form('article_archiver') . cache('id', $id) . '<button class="texte">Archiver</button></form>' : '') . '</div>'
        . '<dialog id="image" aria-label="Ajouter une image">' . str_replace('<form ', '<form enctype="multipart/form-data" ', ouvrir_form('image_ajout')) . cache('id', $id) . '<h2>Ajouter une image</h2><label class="champ"><span>Image (JPEG, PNG, WebP ou GIF, 5 Mo maximum)</span><input type="file" name="image" accept="image/jpeg,image/png,image/webp,image/gif" required></label>' . saisie('legende', 'Légende', '', 'maxlength="190"') . '<div class="pied"><button type="button" class="texte" data-ferme>Annuler</button><button class="plein">Ajouter</button></div></form></dialog>';
    return $h;
}
function ecran_article_ecrire(array $moi): string {
    $id = (int)lire('id'); $a = $id ? article($id) : ['titre' => lire('titre'), 'categorie' => 'Autre', 'mots' => '', 'contenu' => '', 'version' => 0];
    return '<a class="retour" href="?p=' . ($id ? "article&amp;id=$id" : 'encyclopedie') . '">← Retour</a>' . entete($id ? "Modifier l'article" : 'Écrire un article') . '<section class="large">' . ouvrir_form('article_enregistrer') . cache('id', $id) . cache('version', ancien('version', (string)$a['version']))
        . saisie('titre', 'Titre *', ancien('titre', $a['titre']), 'required maxlength="160"') . '<div class="deux">' . choix('categorie', 'Catégorie', array_combine(CATEGORIES, CATEGORIES), ancien('categorie', $a['categorie'])) . saisie('mots', 'Mots-clés', ancien('mots', $a['mots']), 'maxlength="190" placeholder="fièvre, tisane, comestible…"') . '</div>'
        . '<label class="champ"><span>Texte *</span><textarea name="contenu" rows="18" maxlength="500000" required>' . e(ancien('contenu', $a['contenu'])) . '</textarea><small>## Titre · - liste · **gras** · [[Titre d\'un autre article]] pour faire un lien. N\'écris rien sur la santé d\'une personne précise ici.</small></label><button class="plein">Enregistrer</button></form></section>';
}
function ecran_article_historique(array $moi): string {
    $a = article((int)lire('id')); $v = (int)lire('v'); $h = '<a class="retour" href="?p=article&amp;id=' . $a['id'] . '">← ' . e($a['titre']) . '</a>' . entete('Historique');
    if ($v) {
        $x = q('SELECT * FROM article_versions WHERE article_id=? AND version=?', [$a['id'], $v])->fetch(); exiger((bool)$x, 'Version introuvable.');
        $h .= '<section><div class="ligne"><h2>Version ' . $v . ' : ' . e($x['titre']) . '</h2>' . ($v != $a['version'] ? ouvrir_form('article_revenir') . cache('id', $a['id']) . cache('v', $v) . '<button class="plein">Revenir à cette version</button></form>' : '') . '</div>' . texte_riche($x['contenu'], false) . '</section>';
    }
    $h .= '<section><ul class="liste">'; foreach (q('SELECT v.version, v.le, u.nom FROM article_versions v JOIN users u ON u.id=v.user_id WHERE article_id=? ORDER BY version DESC', [$a['id']]) as $x) $h .= '<li><a href="?p=article-historique&amp;id=' . $a['id'] . '&amp;v=' . $x['version'] . '">Version ' . $x['version'] . '</a><small>' . dt($x['le']) . ' · ' . e($x['nom']) . '</small></li>';
    return $h . '</ul></section>';
}
function envoyer_image(): never {
    $i = q('SELECT type, donnees FROM article_images WHERE id=?', [(int)lire('id')])->fetch(); if (!$i) { http_response_code(404); exit; }
    header('Content-Type: ' . (in_array($i['type'], IMAGES, true) ? $i['type'] : 'application/octet-stream')); header('Cache-Control: private, max-age=86400'); header("Content-Security-Policy: default-src 'none'"); echo $i['donnees']; exit;
}
function sauver_article(array $moi, int $id, array $v): int { // $v = titre, categorie, mots, contenu
    if ($id) { q('UPDATE articles SET titre=?,categorie=?,mots=?,contenu=?,version=version+1,user_id=?,le=NOW() WHERE id=?', [...$v, $moi['id'], $id]); }
    else { q('INSERT INTO articles (titre,categorie,mots,contenu,user_id) VALUES (?,?,?,?,?)', [...$v, $moi['id']]); $id = (int)db()->lastInsertId(); }
    q('INSERT INTO article_versions (article_id,version,titre,categorie,mots,contenu,user_id) SELECT id,version,titre,categorie,mots,contenu,user_id FROM articles WHERE id=?', [$id]); return $id;
}
function actions_encyclo(string $a, array $moi, int $id): string {
    switch ($a) {
        case 'article_enregistrer':
            $v = [post('titre', 160), post('categorie', 60), post('mots'), post('contenu', 500000)]; exiger($v[0] !== '' && $v[3] !== '', 'Le titre et le texte sont obligatoires.'); exiger(in_array($v[1], CATEGORIES, true), 'Catégorie inconnue.'); exiger(!preg_match('/[\[\]]/', $v[0]), 'Le titre ne peut pas contenir de crochets.');
            exiger(!q('SELECT 1 FROM articles WHERE titre=? AND id<>?', [$v[0], $id])->fetch(), 'Un article porte déjà ce titre (peut-être dans les archives).');
            db()->beginTransaction();
            if ($id) { $n = q('SELECT version FROM articles WHERE id=? FOR UPDATE', [$id])->fetchColumn(); exiger($n !== false, 'Article introuvable.'); exiger((int)$n === (int)post('version'), "Quelqu'un a modifié cet article en même temps. Ouvre-le dans un autre onglet pour comparer, puis recommence."); }
            $neuf = !$id; $id = sauver_article($moi, $id, $v); db()->commit(); journal(($neuf ? 'A écrit' : 'A modifié') . " l'article « {$v[0]} »"); message('Article enregistré.'); return "?p=article&id=$id";
        case 'article_revenir':
            $x = q('SELECT * FROM article_versions WHERE article_id=? AND version=?', [$id, (int)post('v')])->fetch(); exiger((bool)$x, 'Version introuvable.'); exiger(!q('SELECT 1 FROM articles WHERE titre=? AND id<>?', [$x['titre'], $id])->fetch(), 'Un autre article porte maintenant ce titre.');
            db()->beginTransaction(); sauver_article($moi, $id, [$x['titre'], $x['categorie'], $x['mots'], $x['contenu']]); db()->commit(); journal("Est revenu à la version {$x['version']} de l'article « {$x['titre']} »"); message('Ancienne version remise.'); return "?p=article&id=$id";
        case 'article_archiver': case 'article_restaurer':
            $x = article($id); $n = $a === 'article_archiver' ? 1 : 0; q('UPDATE articles SET archive=? WHERE id=?', [$n, $id]); journal(($n ? 'A archivé' : 'A remis en ligne') . " l'article « {$x['titre']} »"); message($n ? 'Article archivé.' : 'Article remis en ligne.'); return $n ? '?p=encyclopedie' : "?p=article&id=$id";
        case 'image_ajout':
            $x = article($id); $f = $_FILES['image'] ?? null; exiger(is_array($f) && is_string($f['tmp_name'] ?? null) && ($f['error'] ?? 1) === UPLOAD_ERR_OK && $f['size'] <= 5 << 20, "L'image est trop lourde ou n'a pas été reçue (5 Mo maximum).");
            $i = @getimagesize($f['tmp_name']); exiger($i && isset(IMAGES[$i[2]]), "Ce fichier n'est pas une image acceptée.");
            $s = db()->prepare('INSERT INTO article_images (article_id,legende,type,donnees,user_id) VALUES (?,?,?,?,?)'); $s->execute([$id, post('legende'), IMAGES[$i[2]], file_get_contents($f['tmp_name']), $moi['id']]);
            journal("A ajouté une image à l'article « {$x['titre']} »"); message('Image ajoutée.'); return "?p=article&id=$id";
        case 'image_suppr':
            $x = q('SELECT article_id FROM article_images WHERE id=?', [$id])->fetchColumn(); exiger($x !== false, 'Image introuvable.'); q('DELETE FROM article_images WHERE id=?', [$id]); journal("A retiré une image de l'article n° $x"); message('Image retirée.'); return "?p=article&id=$x";
    }
    return '?';
}
