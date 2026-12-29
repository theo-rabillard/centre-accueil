<?php
// Affichage : icônes, champs, gabarit de page.
const ICONES = [
 'accueil'=>'M4 21V9l8-6 8 6v12h-6v-7h-4v7z',
 'personnes'=>'M9 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8zm0 2c-3 0-8 1.500-8 4.500V21h16v-2.500C17 15.500 12 14 9 14zm7-2a4 4 0 0 0 0-8c-.500 0-1 .100-1.400.300a6 6 0 0 1 0 7.400c.400.200.900.300 1.400.300zm2 2.400c1.200 1 2 2.300 2 4.100V21h4v-2.500c0-2.200-3-3.600-6-4.100z',
 'stock'=>'M3 3h18v5H3zm1 6h16v12H4zm5 3v2h6v-2z',
 'medical'=>'M19 3H5a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V5a2 2 0 0 0-2-2zm-1 11h-4v4h-4v-4H6v-4h4V6h4v4h4z',
 'comptes'=>'M12 1 3 5v6c0 5.500 3.800 10.700 9 12 5.200-1.300 9-6.500 9-12V5zm0 6a3 3 0 1 1 0 6 3 3 0 0 1 0-6zm0 14c-2.500-.800-4.500-2.500-5.700-4.700.100-1.900 3.800-2.900 5.700-2.900s5.600 1 5.700 2.900A10 10 0 0 1 12 21z',
 'journal'=>'M6 2a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8l-6-6zm2 9h8v2H8zm0 4h8v2H8zm5-11 5 5h-5z',
 'reglages'=>'M3 17v2h6v-2zM3 5v2h10V5zm10 16v-2h8v-2h-8v-2h-2v6zM7 9v2H3v2h4v2h2V9zm14 4v-2H11v2zm-6-4h2V7h4V5h-4V3h-2z',
 'role'=>'M7 14a4 4 0 1 1 3.900-5H22v4h-2v3h-4v-3h-5.100A4 4 0 0 1 7 14zm0-2.500a1.500 1.500 0 1 0 0-3 1.500 1.500 0 0 0 0 3z',
 'securite'=>'M12 1a5 5 0 0 0-5 5v3H6a2 2 0 0 0-2 2v9a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-9a2 2 0 0 0-2-2h-1V6a5 5 0 0 0-5-5zM9 6a3 3 0 0 1 6 0v3H9zm3 7a2 2 0 0 1 1 3.700V19h-2v-2.300A2 2 0 0 1 12 13z',
 'encyclo'=>'M21 4c-1.100-.350-2.300-.500-3.500-.500-1.950 0-4.050.400-5.500 1.500-1.450-1.100-3.550-1.500-5.500-1.500S2.450 3.900 1 5v14.650c0 .300.300.450.500.350 1.350-.650 3.300-1 5-1 1.950 0 4.050.400 5.500 1.500 1.350-.850 3.800-1.500 5.500-1.500 1.650 0 3.350.300 4.750 1.050.350.100.750-.050.750-.400V5c-.600-.450-1.250-.750-2-1zm0 13.500c-1.100-.350-2.300-.500-3.500-.500-1.700 0-4.150.650-5.500 1.500V7c1.350-.850 3.800-1.500 5.500-1.500 1.200 0 2.400.150 3.500.500z',
 'bord'=>'M3 17.250V21h3.750L17.800 9.940l-3.750-3.750zM20.700 7.040a1 1 0 0 0 0-1.410l-2.340-2.340a1 1 0 0 0-1.410 0l-1.830 1.830 3.750 3.750zM12 19h9v2h-9z',
 'mission'=>'M14.400 6 14 4H5v17h2v-7h5.600l.400 2h7V6z',
 'porte'=>'M11 7 9.600 8.400 12.200 11H2v2h10.200l-2.600 2.600L11 17l5-5zm9 12h-8v2h8a2 2 0 0 0 2-2V5a2 2 0 0 0-2-2h-8v2h8z',
 'poste'=>'M20 6h-4V4a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v2H4a2 2 0 0 0-2 2v11a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2V8a2 2 0 0 0-2-2zm-6 0h-4V4h4z',
 'soins'=>'M12 21.350l-1.450-1.320C5.400 15.360 2 12.280 2 8.500 2 5.420 4.420 3 7.500 3c1.740 0 3.410.810 4.500 2.090C13.090 3.810 14.760 3 16.500 3 19.580 3 22 5.420 22 8.500c0 3.780-3.400 6.860-8.550 11.540z',
 'planning'=>'M19 4h-1V2h-2v2H8V2H6v2H5a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6a2 2 0 0 0-2-2zm0 16H5V10h14z',
 'appel'=>'M9 16.200 4.800 12l-1.400 1.400L9 19 21 7l-1.400-1.400z',
 'sauvegarde'=>'M17 3H5a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V7zm-5 16a3 3 0 1 1 0-6 3 3 0 0 1 0 6zm3-10H5V5h10z',
 'alerte'=>'M1 21h22L12 2zm12-3h-2v-2h2zm0-4h-2v-4h2z',
 'appareil'=>'M4 6h18V4H4a2 2 0 0 0-2 2v11H0v3h14v-3H4zm19 2h-6a1 1 0 0 0-1 1v10a1 1 0 0 0 1 1h6a1 1 0 0 0 1-1V9a1 1 0 0 0-1-1zm-1 9h-4v-7h4z',
 'plus'=>'M6 10a2 2 0 1 0 0 4 2 2 0 0 0 0-4zm12 0a2 2 0 1 0 0 4 2 2 0 0 0 0-4zm-6 0a2 2 0 1 0 0 4 2 2 0 0 0 0-4z',
 'profil'=>'M12 12a5 5 0 1 0 0-10 5 5 0 0 0 0 10zm0 2c-4 0-9 2-9 5v3h18v-3c0-3-5-5-9-5z',
];
function icone(string $n): string { return '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="' . ICONES[$n] . '"/></svg>'; }
function saisie(string $nom, string $label, string $val = '', string $attr = '', string $aide = ''): string {
    return '<label class="champ"><span>' . e($label) . '</span><input name="' . $nom . '" value="' . e($val) . '" ' . $attr . '>' . ($aide ? '<small>' . e($aide) . '</small>' : '') . '</label>';
}
function choix(string $nom, string $label, array $opts, string $val = ''): string {
    $h = '<label class="champ"><span>' . e($label) . '</span><select name="' . $nom . '">';
    foreach ($opts as $k => $t) $h .= '<option value="' . e($k) . '"' . ((string)$k === $val ? ' selected' : '') . '>' . e($t) . '</option>';
    return $h . '</select></label>';
}
function ouvrir_form(string $action, string $classe = ''): string {
    return '<form method="post" class="' . $classe . '"><input type="hidden" name="action" value="' . $action . '">' . champ_jeton();
}
// Chaque écran : titre, icône, droits qui l'ouvrent (un seul suffit), zone admin ou non.
const ECRANS = [
    'tableau' => ['Tableau de bord', 'accueil', []], 'entrees' => ['Entrées et sorties', 'porte', ['entrees']], 'visites' => ['Visites médicales', 'medical', ['medical']], 'soins' => ['Soins', 'soins', ['medical']], 'personnes' => ['Personnes', 'personnes', ['personnes.voir']], 'stock' => ['Stock', 'stock', ['stock.voir']],
    'encyclopedie' => ['Encyclopédie', 'encyclo', ['encyclo.voir']], 'bord' => ['Journal de bord', 'bord', ['bord.voir']], 'missions' => ['Missions', 'mission', ['missions.voir']], 'postes' => ['Postes', 'poste', ['entrees']], 'planning' => ['Planning', 'planning', ['planning.voir']], 'feuilles' => ['Fiches d\'appel', 'appel', ['appel']], 'appel' => ['Appel général', 'personnes', ['entrees']], 'urgence' => ['Plan d\'urgence', 'alerte', ['entrees']],
    'comptes' => ['Comptes', 'comptes', ['comptes']], 'appareils' => ['Appareils', 'appareil', ['systeme']], 'roles' => ['Rôles', 'role', ['roles']], 'securite' => ['Sécurité', 'securite', ['systeme']], 'activite' => ["Journal d'activité", 'journal', ['audit']], 'sauvegardes' => ['Sauvegardes', 'sauvegarde', ['systeme']], 'reglages' => ['Réglages', 'reglages', ['systeme']],
    'profil' => ['Mon compte', 'profil', []],
];
// Écrans sans ligne dans le menu : écran du menu à allumer, droit demandé.
const SOUS_ECRANS = [
    'personne' => ['personnes', 'personnes.voir'], 'arrivee' => ['entrees', 'entrees'], 'visite' => ['visites', 'medical'], 'scan' => ['stock', 'stock.modifier'], 'etiquettes' => ['stock', 'stock.modifier'], 'apports' => ['stock', 'stock.modifier'], 'feuille' => ['feuilles', 'appel'], 'historique-stock' => ['stock', 'stock.voir'], 'historique-stock-csv' => ['stock', 'stock.voir'], 'flux' => ['stock', 'stock.voir'], 'inventaires' => ['stock', 'stock.modifier'], 'inventaire' => ['stock', 'stock.modifier'], 'dossier' => ['soins', 'medical'], 'badges' => ['personnes', 'personnes.voir'], 'sauvegarde-fichier' => ['sauvegardes', 'systeme'],
    'article' => ['encyclopedie', 'encyclo.voir'], 'article-ecrire' => ['encyclopedie', 'encyclo.modifier'], 'article-historique' => ['encyclopedie', 'encyclo.modifier'],
    'mission' => ['missions', 'missions.voir'], 'mission-ecrire' => ['missions', 'missions.modifier'], 'plus' => ['plus', ''],
];
// Menu du haut : groupes déroulants. Un groupe avec un seul écran visible devient un lien simple.
const GROUPES = ['Personnes' => ['entrees', 'personnes', 'feuilles', 'appel', 'urgence'], 'Santé' => ['visites', 'soins'], 'Équipes' => ['planning', 'postes', 'missions'], 'Infos' => ['bord', 'encyclopedie']];
function ecran_admin(string $p): bool { return (bool)array_intersect(ECRANS[$p][2] ?? [], DROITS_ADMIN); }
function menu(array $moi): array { return array_filter(ECRANS, fn($x) => !$x[2] || peut($moi, ...$x[2])); }
function lien_menu(string $p, string $actif, string $c = ''): string { [$t, $i] = ECRANS[$p] ?? ['Plus', 'plus']; $c = trim($c . ($p === $actif ? ' actif' : '')); return '<a href="?p=' . $p . '"' . ($c ? " class=\"$c\"" : '') . ($p === $actif ? ' aria-current="page"' : '') . '><i>' . icone($i) . '</i><span>' . e($t) . '</span></a>'; }
function groupe_menu(string $t, array $l, string $actif): string {
    if (count($l) < 2) return $l ? lien_menu($l[0], $actif) : ''; $h = '<details name="menu"' . (in_array($actif, $l, true) ? ' class="actif"' : '') . '><summary>' . e($t) . '</summary><div>'; foreach ($l as $p) $h .= lien_menu($p, $actif); return $h . '</div></details>';
}
function ecran_plus(array $moi): string {
    $h = entete('Plus') . '<div class="plus">'; foreach (menu($moi) as $p => $_) if (!ecran_admin($p) || admin_ouvert()) $h .= lien_menu($p, ''); return $h . '</div>';
}
function page(string $titre, string $contenu, ?array $moi = null, string $actif = ''): void {
    $centre = $moi ? reglage('centre', "Centre d'accueil") : "Centre d'accueil";
    $msg = $_SESSION['message'] ?? null; unset($_SESSION['message']);
    $v = e(version());
    echo '<!doctype html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="color-scheme" content="light dark"><title>' . e($titre . ' · ' . $centre) . '</title><link rel="icon" href="logo.svg"><link rel="stylesheet" href="style.css?v=' . $v . '"></head><body class="' . ($moi ? 'app' : 'seul') . '">';
    if ($moi) {
        $m = array_keys(menu($moi)); $camp = array_values(array_filter($m, fn($p) => !ecran_admin($p) && $p !== 'profil')); $admin = array_values(array_filter($m, 'ecran_admin'));
        echo '<nav class="haut" aria-label="Menu"><a class="marque" href="?p=tableau"><img src="logo.svg" alt=""><b>' . e($centre) . '</b></a>' . lien_menu('tableau', $actif);
        foreach (GROUPES as $t => $l) { if ($t === 'Équipes' && in_array('stock', $m, true)) echo lien_menu('stock', $actif); echo groupe_menu($t, array_values(array_intersect($l, $m)), $actif); }
        echo '<span class="pousse"></span>' . ($admin ? (admin_ouvert() ? groupe_menu('Admin', $admin, $actif) : '<span class="verrou" title="Zone admin bloquée ici">' . icone('securite') . '</span>') : '') . lien_menu('profil', $actif) . '</nav>';
        // Téléphone : 4 écrans en bas puis « Plus ».
        echo '<nav class="bas" aria-label="Menu">'; foreach (array_slice($camp, 0, 4) as $p) echo lien_menu($p, $actif); echo lien_menu('plus', in_array($actif, array_slice($camp, 0, 4), true) ? '' : 'plus') . '</nav>';
    }
    echo '<main>';
    if ($moi) echo bandeau_urgence($moi) . '<span data-urgence="' . (urgence_en_cours()['id'] ?? 0) . '"></span><div class="bandeau">Version de test : n\'entre que des données inventées.</div>';
    if ($msg) echo '<div class="message' . ($msg[1] ? ' erreur' : '') . '" role="status">' . e($msg[0]) . '</div>';
    echo $contenu . '</main><script src="app.js?v=' . $v . '"></script></body></html>';
}
