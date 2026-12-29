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
function menu(string $role): array {
    $m = ['tableau' => ['Tableau de bord', 'accueil']];
    if (in_array($role, ['admin', 'accueil', 'medecin'])) $m['personnes'] = ['Personnes', $role === 'medecin' ? 'medical' : 'personnes'];
    if (in_array($role, ['admin', 'stock'])) $m['stock'] = ['Stock', 'stock'];
    if ($role === 'admin') $m += ['comptes' => ['Comptes', 'comptes'], 'journal' => ['Journal', 'journal'], 'reglages' => ['Réglages', 'reglages']];
    return $m + ['profil' => ['Mon compte', 'profil']];
}
function page(string $titre, string $contenu, ?array $moi = null, string $actif = ''): void {
    $centre = $moi ? reglage('centre', "Centre d'accueil") : "Centre d'accueil";
    $msg = $_SESSION['message'] ?? null; unset($_SESSION['message']);
    $v = e(version());
    echo '<!doctype html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="color-scheme" content="light dark"><title>' . e($titre . ' · ' . $centre) . '</title><link rel="icon" href="logo.svg"><link rel="stylesheet" href="style.css?v=' . $v . '"></head><body class="' . ($moi ? 'app' : 'seul') . '">';
    if ($moi) {
        echo '<nav><div class="marque"><img src="logo.svg" alt="">' . '<b>' . e($centre) . '</b></div>';
        foreach (menu($moi['role']) as $p => [$t, $i]) echo '<a href="?p=' . $p . '"' . ($p === $actif ? ' class="actif" aria-current="page"' : '') . '><i>' . icone($i) . '</i><span>' . e($t) . '</span></a>';
        echo '</nav>';
    }
    echo '<main>';
    if ($moi) echo '<div class="bandeau">Version de test : n\'entre que des données inventées.</div>';
    if ($msg) echo '<div class="message' . ($msg[1] ? ' erreur' : '') . '" role="status">' . e($msg[0]) . '</div>';
    echo $contenu . '</main><script src="app.js?v=' . $v . '"></script></body></html>';
}
