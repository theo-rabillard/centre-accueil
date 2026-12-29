<?php
// Double vérification : code à 6 chiffres (TOTP, RFC 6238) et codes de secours.
function b32(string $b): string { $a = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'; $bits = ''; foreach (str_split($b) as $c) $bits .= str_pad(decbin(ord($c)), 8, '0', STR_PAD_LEFT); $r = ''; foreach (str_split($bits, 5) as $x) $r .= $a[bindec(str_pad($x, 5, '0'))]; return $r; }
function code_totp(string $secret, int $t): string { $h = hash_hmac('sha1', pack('J', $t), $secret, true); $o = ord($h[19]) & 15; return str_pad((string)((unpack('N', substr($h, $o, 4))[1] & 0x7fffffff) % 1000000), 6, '0', STR_PAD_LEFT); }
// Renvoie le numéro de la période si le code est bon. Un code déjà utilisé est refusé.
function verifier_totp(string $secret, string $code, int $dernier): ?int { $n = intdiv(time(), 30); foreach ([0, -1, 1] as $d) if ($n + $d > $dernier && hash_equals(code_totp($secret, $n + $d), $code)) return $n + $d; return null; }
function hache_secours(string $c): string { return hash_hmac('sha256', strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $c)), cle()); }
function a2f_demandee(array $moi): bool { return $moi['sensible'] && $moi['totp'] === null; }
function verifier_a2f(array $u, string $code): bool {
    $c = preg_replace('/\s+/', '', $code);
    if (preg_match('/^\d{6}$/', $c)) { $n = verifier_totp(dechiffrer($u['totp']), $c, (int)$u['totp_dernier']); return $n !== null && q('UPDATE users SET totp_dernier=? WHERE id=? AND totp_dernier<?', [$n, $u['id'], $n])->rowCount() > 0; }
    $l = json_decode($u['totp_secours'] ?? '[]', true) ?: []; $h = hache_secours($c); if (!in_array($h, $l, true)) return false;
    q('UPDATE users SET totp_secours=? WHERE id=?', [json_encode(array_values(array_diff($l, [$h]))), $u['id']]); journal('A utilisé un code de secours', $u); return true;
}
function section_a2f(array $moi): string {
    $h = '<section id="a2f"><h2>Double vérification</h2>';
    if ($c = $_SESSION['a2f_secours'] ?? null) { unset($_SESSION['a2f_secours']); return $h . '<p><b>C\'est activé.</b> Note ces codes de secours maintenant, ils ne seront plus affichés. Chacun marche une seule fois, si tu perds ton téléphone.</p><ul class="codes">' . implode('', array_map(fn($x) => "<li>$x</li>", $c)) . '</ul><div class="boutons"><button type="button" class="ton" data-imprime>Imprimer</button><a class="bouton plein" href="?p=tableau">C\'est noté, continuer</a></div></section>'; }
    if ($moi['totp'] !== null) return $h . '<p>Activée. Il reste ' . count(json_decode($moi['totp_secours'] ?? '[]', true) ?: []) . ' codes de secours.</p>' . ($moi['sensible'] ? '<p class="aide">Elle est obligatoire pour ton rôle. Téléphone perdu ? Un administrateur peut la remettre à zéro dans Comptes.</p></section>' : '') . ($moi['sensible'] ? '' : ouvrir_form('a2f_retirer') . saisie('mdp', 'Mot de passe pour la retirer', '', 'type="password" required autocomplete="current-password"') . '<button class="ton">Retirer</button></form></section>');
    if (a2f_demandee($moi)) $h .= '<div class="message erreur">Ton rôle oblige à activer la double vérification avant de continuer.</div>';
    if (empty($_SESSION['a2f_secret'])) return $h . '<p class="aide">En plus du mot de passe, un code affiché par une appli de ton téléphone (Google Authenticator, Microsoft Authenticator, Aegis…) sera demandé. Ça marche sans Internet.</p>' . ouvrir_form('a2f_preparer') . '<button class="plein">Activer</button></form></section>';
    $s = b32(base64_decode($_SESSION['a2f_secret'])); $n = 'Centre d\'accueil'; $uri = 'otpauth://totp/' . rawurlencode("$n:{$moi['login']}") . "?secret=$s&issuer=" . rawurlencode($n);
    return $h . '<ol><li>Dans l\'appli, ajoute un compte et scanne ce QR code.</li><li>Tape le code à 6 chiffres affiché.</li></ol><i class="qr" data-qr="' . e($uri) . '"></i><p class="aide">Tu ne peux pas scanner ? Tape cette clé : <code>' . trim(chunk_split($s, 4, ' ')) . '</code></p>' . ouvrir_form('a2f_activer') . saisie('code', 'Code à 6 chiffres', '', 'required inputmode="numeric" autocomplete="one-time-code" maxlength="7"') . '<button class="plein">Vérifier et activer</button></form></section><script src="libs/qrcode.js"></script><script src="scan.js?v=' . e(version()) . '"></script>';
}
function actions_a2f(string $a, array $moi): string {
    if ($a === 'a2f_preparer') { exiger($moi['totp'] === null, 'Elle est déjà activée.'); $_SESSION['a2f_secret'] = base64_encode(random_bytes(20)); return '?p=profil#a2f'; }
    if ($a === 'a2f_activer') {
        exiger(!empty($_SESSION['a2f_secret']) && $moi['totp'] === null, 'Recommence l\'activation.'); $s = base64_decode($_SESSION['a2f_secret']); $n = verifier_totp($s, preg_replace('/\s+/', '', post('code', 10)), 0); exiger($n !== null, "Ce code n'est pas bon. Vérifie que l'heure du téléphone et de l'ordinateur est juste.");
        $l = []; for ($i = 0; $i < 8; $i++) { $x = substr(b32(random_bytes(7)), 0, 10); $l[] = substr($x, 0, 5) . '-' . substr($x, 5); }
        q('UPDATE users SET totp=?, totp_dernier=?, totp_secours=? WHERE id=?', [chiffrer($s), $n, json_encode(array_map('hache_secours', $l)), $moi['id']]); unset($_SESSION['a2f_secret']); $_SESSION['a2f_secours'] = $l; $_SESSION['confirme'] = $_SESSION['confirme_med'] = time(); journal('A activé la double vérification'); return '?p=profil#a2f';
    }
    exiger(!$moi['sensible'], 'La double vérification est obligatoire pour ton rôle.'); exiger(!trop_d_essais($moi['login']), "Trop d'essais. Attends 5 minutes."); if (!password_verify((string)($_POST['mdp'] ?? ''), $moi['pass_hash'])) { q('INSERT INTO login_failures (login) VALUES (?)', [$moi['login']]); throw new Refus('Mot de passe incorrect.'); }
    q('UPDATE users SET totp=NULL, totp_secours=NULL WHERE id=?', [$moi['id']]); journal('A retiré la double vérification'); message('Double vérification retirée.'); return '?p=profil';
}
