<?php
// Mises à jour depuis GitHub.
// Windows : le lanceur cherche et installe ; on lui parle par des fichiers dans le dossier CENTRE_MAJ.
// Linux : le site vérifie seulement ; l'installation se fait avec update.sh.
function depot(): string { return trim(file_get_contents(__DIR__ . '/../DEPOT')); }
function maj_windows(): bool { return (bool)getenv('CENTRE_MAJ'); }
function maj_etat(bool $forcer = false): array {
    if (maj_windows()) {
        $j = @json_decode((string)@file_get_contents(getenv('CENTRE_MAJ') . '/etat.json'), true);
        $e = is_array($j) ? $j : [];
    } else {
        $e = json_decode(reglage('maj_etat', '{}'), true) ?: [];
        if ($forcer || time() - ($e['quand'] ?? 0) > 6 * 3600) {
            $v = @file_get_contents('https://github.com/' . depot() . '/releases/latest/download/VERSION', false, stream_context_create(['http' => ['timeout' => 4]]));
            $v = trim((string)$v); $ok = (bool)preg_match('/^\d+\.\d+\.\d+$/', $v);
            $e = ['quand' => time(), 'version' => $ok ? $v : ($e['version'] ?? ''), 'erreur' => $ok ? '' : 'GitHub ne répond pas. Vérifie ta connexion Internet.'];
            regler('maj_etat', json_encode($e, JSON_UNESCAPED_UNICODE));
        }
    }
    $e += ['version' => '', 'erreur' => '', 'phase' => '', 'quand' => 0];
    $e['nouvelle'] = $e['version'] !== '' && version_compare($e['version'], version(), '>');
    return $e;
}
function maj_demander(string $quoi): void {
    exiger(@file_put_contents(getenv('CENTRE_MAJ') . '/' . $quoi, '1') !== false, 'La demande n\'a pas pu être envoyée. Relance le logiciel.');
}
function maj_section(): string {
    $m = maj_etat(); $en_cours = in_array($m['phase'], ['telechargement', 'installation'], true);
    $h = '<section id="maj"' . ($en_cours ? ' data-suivi="' . e(version()) . '"' : '') . '><h2>Mises à jour</h2><p>Version installée : <b>' . e(version()) . '</b></p>';
    if ($en_cours) return $h . '<p role="status" id="maj-texte">Mise à jour en cours. Ne ferme pas l\'ordinateur, la page se recharge toute seule.</p><progress></progress></section>';
    if ($m['erreur']) $h .= '<div class="message erreur">' . e($m['erreur']) . '</div>';
    if ($m['nouvelle']) {
        $h .= '<p>La version <b>' . e($m['version']) . '</b> est disponible. <a href="https://github.com/' . e(depot()) . '/releases/tag/v' . e($m['version']) . '" target="_blank" rel="noopener">Voir les nouveautés</a></p>';
        $h .= maj_windows()
            ? ouvrir_form('maj_installer') . '<p class="aide">Tes données sont sauvegardées avant. Le logiciel est coupé pour tout le monde pendant une à deux minutes.</p><button class="plein">Mettre à jour maintenant</button></form>'
            : '<p class="aide">Sur cet ordinateur, lance cette commande. Elle sauvegarde tes données puis installe la nouvelle version :</p><pre>bash ~/centre-accueil/update.sh</pre>';
    } else $h .= '<p class="aide">' . ($m['version'] !== '' ? 'Tu as la dernière version.' : 'Pas encore vérifié.') . ($m['quand'] ? ' Dernière vérification : ' . date('d/m/Y H:i', (int)$m['quand']) . '.' : '') . '</p>' . ouvrir_form('maj_verifier') . '<button class="ton">Rechercher une mise à jour</button></form>';
    return $h . '</section>';
}
