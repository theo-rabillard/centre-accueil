<?php
// Appareils autorisés : les administrateurs et les médecins n'entrent que depuis l'appareil validé par un administrateur.
// L'appareil est reconnu par une clé secrète gardée dans son navigateur, et par son adresse IP.
// Un nom par type de connexion : un navigateur refuse de remplacer en HTTP un cookie posé en HTTPS.
function cle_appareil(): string {
    static $c; if ($c) return $c; $cookie = 'centre_appareil' . (empty($_SERVER['HTTPS']) ? '' : '_s'); $x = $_COOKIE[$cookie] ?? '';
    if (!is_string($x) || !preg_match('/^[a-f0-9]{64}$/', $x)) $x = bin2hex(random_bytes(32));
    setcookie($cookie, $x, ['expires' => time() + 390 * 86400, 'path' => '/', 'httponly' => true, 'samesite' => 'Strict', 'secure' => !empty($_SERVER['HTTPS'])]); return $c = $x;
}
function ip_visite(): string { return zone() === 'local' ? 'Cet ordinateur' : mb_substr($_SERVER['REMOTE_ADDR'] ?? '?', 0, 60); }
function ip_fixe(): bool { return reglage('ip_fixe', '1') === '1'; }
function nom_appareil(): string {
    $u = $_SERVER['HTTP_USER_AGENT'] ?? ''; $s = 'Appareil inconnu'; foreach (['iPhone' => 'iPhone', 'iPad' => 'iPad', 'Android' => 'Android', 'Windows' => 'Windows', 'Macintosh' => 'Mac', 'CrOS' => 'Chromebook', 'Linux' => 'Linux'] as $k => $n) if (str_contains($u, $k)) { $s = $n; break; }
    if ($s === 'Android' && preg_match('/Android [\d.]+; ([^;)]{2,40})/', $u, $m) && $m[1] !== 'K') $s .= ' ' . trim($m[1]);
    foreach (['Edg' => 'Edge', 'OPR/' => 'Opera', 'SamsungBrowser' => 'Samsung Internet', 'Firefox' => 'Firefox', 'FxiOS' => 'Firefox', 'CriOS' => 'Chrome', 'Chrome' => 'Chrome', 'Safari' => 'Safari'] as $k => $n) if (str_contains($u, $k)) return mb_substr("$s, $n", 0, 120); return mb_substr($s, 0, 120);
}
// Petit code affiché des deux côtés : l'administrateur vérifie qu'il valide le bon appareil.
function code_appareil(array $a): string { return str_pad((string)(hexdec(substr($a['jeton'], 0, 8)) % 10000), 4, '0', STR_PAD_LEFT); }
// Aucun administrateur n'a encore d'appareil : le premier qui se connecte sur l'ordinateur du logiciel est accepté.
function premier_admin(array $moi): bool {
    return zone() === 'local' && in_array('systeme', $moi['droits_role'], true) && !db()->query("SELECT 1 FROM appareils a JOIN users u ON u.id=a.user_id JOIN roles r ON r.id=u.role_id WHERE a.statut='ok' AND u.actif=1 AND FIND_IN_SET('systeme', r.droits) LIMIT 1")->fetch();
}
function appareil(array $moi): array {
    $j = hash('sha256', cle_appareil()); $ip = ip_visite(); $lire = fn() => q('SELECT * FROM appareils WHERE user_id=? AND jeton=?', [$moi['id'], $j])->fetch(); $a = $lire();
    if (!$a) { q('INSERT IGNORE INTO appareils (user_id,jeton,nom,ip) VALUES (?,?,?,?)', [$moi['id'], $j, nom_appareil(), $ip]); q("DELETE FROM appareils WHERE user_id=? AND statut='attente' AND id NOT IN (SELECT id FROM (SELECT id FROM appareils WHERE user_id=? AND statut='attente' ORDER BY id DESC LIMIT 5) x)", [$moi['id'], $moi['id']]); journal("Demande un accès depuis un nouvel appareil : $ip, " . nom_appareil(), $moi); $a = $lire(); }
    if ($a['statut'] !== 'ok' && premier_admin($moi)) { accepter_appareil($a, (int)$moi['id'], $ip); journal("Premier appareil administrateur accepté : $ip", $moi); return $lire(); }
    if ($a['statut'] === 'ok' && ip_fixe() && $a['ip_validee'] !== $ip) { q("UPDATE appareils SET statut='attente', ip=?, vu=NOW() WHERE id=?", [$ip, $a['id']]); journal("Adresse IP changée : {$a['ip_validee']} vers $ip, à valider de nouveau", $moi); return $lire(); }
    if ($a['ip'] !== $ip || strtotime($a['vu']) < time() - 60) q('UPDATE appareils SET ip=?, vu=NOW() WHERE id=?', [$ip, $a['id']]); return $a;
}
function accepter_appareil(array $a, int $par, string $ip): void { q("DELETE FROM appareils WHERE user_id=? AND id<>? AND statut='ok'", [$a['user_id'], $a['id']]); q("UPDATE appareils SET statut='ok', ip_validee=?, valide_par=?, valide_le=NOW() WHERE id=?", [$ip, $par, $a['id']]); }
function appareils_en_attente(): int { return (int)db()->query("SELECT COUNT(*) FROM appareils a JOIN users u ON u.id=a.user_id WHERE a.statut='attente' AND u.actif=1")->fetchColumn(); }
function ecran_attente_appareil(array $a): string {
    $non = $a['statut'] === 'refuse';
    return '<div class="centre"><section class="etroit" data-appareil="' . e($a['statut']) . '"><h1>' . ($non ? 'Appareil refusé' : 'En attente de validation') . '</h1><p>' . ($non ? "Un administrateur a refusé cet appareil. Va le voir si c'est une erreur." : 'Un administrateur doit accepter cet appareil avant que tu puisses entrer. La page s\'ouvre toute seule dès que c\'est fait.') . '</p><dl><div><dt>Code à lui donner</dt><dd class="gros">' . code_appareil($a) . '</dd></div><div><dt>Adresse IP</dt><dd>' . e($a['ip']) . '</dd></div><div><dt>Appareil</dt><dd>' . e($a['nom']) . '</dd></div></dl>'
        . ($non ? '' : '<progress></progress><p class="aide">Seul administrateur ? Va sur l\'ordinateur où le logiciel est installé.</p>') . ouvrir_form('deconnexion') . '<button class="ton">Se déconnecter</button></form></section></div>';
}
function ecran_appareils(array $moi): string {
    $l = db()->query("SELECT a.*, u.nom qui, u.login, u.actif, r.nom role, v.nom par, (SELECT COUNT(*) FROM appareils b WHERE b.user_id=a.user_id AND b.statut='ok' AND b.id<>a.id) autre FROM appareils a JOIN users u ON u.id=a.user_id JOIN roles r ON r.id=u.role_id LEFT JOIN users v ON v.id=a.valide_par ORDER BY a.vu DESC")->fetchAll(); $soi = hash('sha256', cle_appareil());
    $h = entete('Appareils') . '<p class="aide">Les administrateurs et les médecins n\'entrent que depuis un seul appareil, accepté ici. Compare le code avec celui affiché sur leur écran avant de valider.</p>';
    foreach (['attente' => ['À valider', 'Aucune demande.'], 'ok' => ['Appareils acceptés', 'Aucun appareil.'], 'refuse' => ['Refusés', '']] as $s => [$t, $vide]) {
        $g = array_filter($l, fn($a) => $a['statut'] === $s && $a['actif']); if (!$g && !$vide) continue; $h .= "<section" . ($s === 'attente' ? ' data-attente="' . count($g) . '"' : '') . "><h2>$t</h2>"; if (!$g) { $h .= "<p class=\"aide\">$vide</p></section>"; continue; } $h .= '<ul class="liste">';
        foreach ($g as $a) { $moi_ici = $a['user_id'] == $moi['id'] && $a['jeton'] === $soi; $b = fn($x, $n, $c) => ouvrir_form($x) . cache('id', $a['id']) . "<button class=\"$c\">$n</button></form>";
            $h .= '<li><span><b>' . e($a['qui']) . '</b> (' . e($a['login']) . ') <span class="puce">' . e($a['role']) . '</span><br>IP <b>' . e($a['ip']) . '</b> · ' . e($a['nom']) . ($s === 'attente' ? ' · code <b>' . code_appareil($a) . '</b>' : '') . '<br><small>' . ($s === 'ok' ? 'Accepté le ' . dt($a['valide_le']) . ($a['par'] ? ' par ' . e($a['par']) : '') . ' · vu le ' . dt($a['vu']) : ($a['ip_validee'] && $s === 'attente' ? 'Déjà accepté avant avec l\'IP ' . e($a['ip_validee']) . ' · ' : '') . 'Vu le ' . dt($a['vu'])) . ($s === 'attente' && $a['autre'] ? ' · <b>remplacera son appareil actuel</b>' : '') . '</small></span><span class="boutons">'
                . ($s === 'ok' ? ($moi_ici ? '<span class="puce vif">Cet appareil</span>' : $b('appareil_retirer', 'Retirer', 'texte')) : $b('appareil_valider', 'Valider', 'plein') . ($s === 'attente' ? $b('appareil_refuser', 'Refuser', 'texte') : $b('appareil_retirer', 'Oublier', 'texte'))) . '</span></li>'; }
        $h .= '</ul></section>'; }
    return $h . '<section><h2>Adresse IP</h2>' . ouvrir_form('appareil_regle') . '<label class="case"><input type="checkbox" name="ip_fixe"' . (ip_fixe() ? ' checked' : '') . '> Redemander une validation si l\'adresse IP de l\'appareil change</label><p class="aide">Une box donne parfois une nouvelle adresse à un appareil. Si ça arrive trop souvent, réserve une adresse fixe dans la box ou décoche cette case : l\'appareil reste reconnu par sa clé secrète. Couper ou remettre la connexion chiffrée demande aussi une nouvelle validation pour les appareils du réseau.</p><button class="plein">Enregistrer</button></form></section>';
}
function actions_appareils(string $a, array $moi, int $id): string {
    if ($a === 'appareil_regle') { $f = isset($_POST['ip_fixe']) ? '1' : '0'; regler('ip_fixe', $f); if ($f === '1') q("UPDATE appareils SET ip_validee=ip WHERE statut='ok'"); journal($f ? "A exigé une adresse IP fixe pour les appareils" : "N'exige plus une adresse IP fixe pour les appareils"); message('Réglage enregistré.'); return '?p=appareils'; }
    $x = q('SELECT a.*, u.login FROM appareils a JOIN users u ON u.id=a.user_id WHERE a.id=?', [$id])->fetch(); exiger((bool)$x, 'Cet appareil n\'est plus dans la liste.'); exiger(!($x['user_id'] == $moi['id'] && $x['jeton'] === hash('sha256', cle_appareil())), 'Tu ne peux pas retirer l\'appareil que tu utilises.');
    if ($a === 'appareil_valider') { exiger($x['statut'] !== 'ok', 'Cet appareil est déjà accepté.'); exiger($x['user_id'] != $moi['id'] || $x['ip'] === 'Cet ordinateur' || admin_niveau() === 'reseau', 'Tu perdrais la zone admin : elle n\'est pas ouverte au réseau, et cet appareil remplacerait celui-ci. Ouvre-la d\'abord dans Sécurité, ou garde cet appareil.'); db()->beginTransaction(); accepter_appareil($x, (int)$moi['id'], $x['ip']); db()->commit(); $t = 'accepté'; }
    elseif ($a === 'appareil_refuser') { q("UPDATE appareils SET statut='refuse' WHERE id=?", [$id]); $t = 'refusé'; } else { q('DELETE FROM appareils WHERE id=?', [$id]); $t = 'retiré'; }
    journal("Appareil $t pour « {$x['login']} » : {$x['ip']}, {$x['nom']}"); message("Appareil $t."); return '?p=appareils';
}
// Accès de secours, lancé seulement depuis l'ordinateur : l'administrateur refait sa double vérification et son appareil.
function secours_admin(): void {
    regler('admin_acces', 'local'); $l = q('SELECT u.id FROM users u JOIN roles r ON r.id=u.role_id WHERE r.protege=1')->fetchAll(PDO::FETCH_COLUMN); foreach ($l as $i) { q('DELETE FROM appareils WHERE user_id=?', [$i]); q('UPDATE users SET totp=NULL, totp_secours=NULL WHERE id=?', [$i]); }
    journal("ACCÈS DE SECOURS utilisé sur l'ordinateur : appareils et double vérification des administrateurs système remis à zéro");
}
