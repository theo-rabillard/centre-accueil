<?php
// Sauvegardes : un seul fichier, compressé puis chiffré (AES-256-GCM) avec le mot de passe de sauvegarde.
// Il contient tout, y compris de quoi relire les dossiers médicaux sur un autre ordinateur.
const SAUVE_MARQUE = "CENTRESAUVEGARDE1\n";
const SAUVE_TOURS = 600000;
const SAUVE_NOM = '/^centre-(auto|manuel|avant-restauration)-\d{4}-\d\d-\d\d_\d\d-\d\d-\d\d\.centre$/';
const COLONNES_CHIFFREES = ['medical_notes' => 'contenu_chiffre', 'medical_dossiers' => 'contenu_chiffre', 'constantes' => 'contenu_chiffre', 'traitements' => 'contenu_chiffre', 'rendez_vous' => 'contenu_chiffre', 'users' => 'totp'];

function sauve_dossier(): string { return getenv('CENTRE_SAUVEGARDES') ?: '/sauvegardes'; }
function sauve_mdp(): string { $m = reglage('sauve_mdp'); return $m === '' ? '' : dechiffrer($m); }
function sauve_cle(string $mdp, string $sel): string { return hash_pbkdf2('sha256', $mdp, $sel, SAUVE_TOURS, 32, true); }
function tables(): array { return db()->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN); }

function sauver(string $fichier, string $mdp): void {
    @set_time_limit(0); $f = @fopen("$fichier.tmp", 'wb'); exiger((bool)$f, "Impossible d'écrire dans ce dossier.");
    $sel = random_bytes(16); $k = sauve_cle($mdp, $sel); $ecrire = function (string $x) use ($f) { if ($x !== '' && fwrite($f, $x) !== strlen($x)) throw new Refus("Il n'y a plus assez de place pour la sauvegarde."); };
    $ecrire(SAUVE_MARQUE . $sel); $z = deflate_init(ZLIB_ENCODING_GZIP); $tampon = ''; $n = 0; $lignes = 0;
    $bloc = function (string $d, bool $fin) use (&$n, $k, $ecrire) { $iv = random_bytes(12); $c = openssl_encrypt($d, 'aes-256-gcm', $k, OPENSSL_RAW_DATA, $iv, $tag, pack('NC', $n++, $fin ? 1 : 0)); $ecrire(pack('CN', $fin ? 1 : 0, strlen($c)) . $iv . $tag . $c); };
    $ligne = function (array $x) use (&$tampon, $z, $bloc) { $tampon .= deflate_add($z, json_encode($x, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n", ZLIB_NO_FLUSH); while (strlen($tampon) >= 1 << 20) { $bloc(substr($tampon, 0, 1 << 20), false); $tampon = substr($tampon, 1 << 20); } };
    $tampon_sql = class_exists('Pdo\Mysql') ? \Pdo\Mysql::ATTR_USE_BUFFERED_QUERY : PDO::MYSQL_ATTR_USE_BUFFERED_QUERY;
    $tables = array_values(array_diff(tables(), ['login_failures', 'migrations', 'appareils'])); $mig = db()->query('SELECT nom FROM migrations ORDER BY nom')->fetchAll(PDO::FETCH_COLUMN);
    try {
        db()->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ'); db()->exec('START TRANSACTION WITH CONSISTENT SNAPSHOT');
        $ligne(['version' => version(), 'le' => date('c'), 'centre' => reglage('centre'), 'migrations' => $mig, 'cle' => base64_encode(cle())]);
        db()->setAttribute($tampon_sql, false);
        foreach ($tables as $t) { $s = db()->query("SELECT * FROM `$t`"); while ($r = $s->fetch()) { $x = ['t' => $t]; if ($t === 'article_images') { $r['donnees'] = base64_encode($r['donnees']); $x['b'] = 'donnees'; } $ligne($x + ['r' => $r]); $lignes++; } $s->closeCursor(); }
    } finally { db()->setAttribute($tampon_sql, true); try { db()->exec('COMMIT'); } catch (PDOException $x) {} }
    $ligne(['fin' => $lignes]); $tampon .= deflate_add($z, '', ZLIB_FINISH); $bloc($tampon, true); exiger(fflush($f) && fclose($f), "La sauvegarde n'a pas pu être terminée.");
    foreach (lire_sauvegarde("$fichier.tmp", $mdp) as $_); // relit tout : une sauvegarde illisible ne sert à rien
    exiger(@rename("$fichier.tmp", $fichier), "La sauvegarde n'a pas pu être enregistrée.");
}
// Lit et vérifie le fichier morceau par morceau. Un octet changé ou un morceau manquant est détecté.
function lire_sauvegarde(string $fichier, string $mdp): Generator {
    $f = @fopen($fichier, 'rb'); exiger((bool)$f, 'Fichier introuvable.'); exiger(fread($f, strlen(SAUVE_MARQUE)) === SAUVE_MARQUE, "Ce fichier n'est pas une sauvegarde du logiciel.");
    $k = sauve_cle($mdp, (string)fread($f, 16)); $z = inflate_init(ZLIB_ENCODING_GZIP); $n = 0; $reste = ''; $lignes = 0; $complet = false;
    for ($fin = false; !$fin;) {
        $e = stream_get_contents($f, 33); exiger(strlen((string)$e) === 33, 'La sauvegarde est incomplète.'); ['f' => $x, 'l' => $l] = unpack('Cf/Nl', $e); exiger($l <= 64 << 20, 'La sauvegarde est abîmée.'); $fin = $x === 1;
        $c = $l ? stream_get_contents($f, $l) : ''; $d = openssl_decrypt((string)$c, 'aes-256-gcm', $k, OPENSSL_RAW_DATA, substr($e, 5, 12), substr($e, 17, 16), pack('NC', $n++, $x));
        exiger($d !== false, $n === 1 ? 'Mot de passe de sauvegarde incorrect.' : 'La sauvegarde est abîmée.');
        foreach (str_split($d, 65536) as $bout) { $reste .= inflate_add($z, $bout); $p = 0; while (($q = strpos($reste, "\n", $p)) !== false) { $o = json_decode(substr($reste, $p, $q - $p), true, 32, JSON_THROW_ON_ERROR); $p = $q + 1; if (isset($o['fin'])) $complet = $o['fin'] === $lignes; else { if (isset($o['t'])) $lignes++; yield $o; } } $reste = substr($reste, $p); }
    }
    fclose($f); exiger($complet, 'La sauvegarde est incomplète.');
}
function restaurer(string $fichier, string $mdp): array {
    @set_time_limit(0); $meta = null;
    foreach (lire_sauvegarde($fichier, $mdp) as $o) $meta ??= $o; // tout est vérifié avant de toucher à la base
    foreach ($meta['migrations'] as $m) exiger(preg_match('/^[\w.-]+\.sql$/', $m) && is_file(__DIR__ . "/../migrations/$m"), "Cette sauvegarde vient d'une version plus récente ({$meta['version']}). Mets d'abord le logiciel à jour.");
    $secours = null; if (tables() && installe()) { $secours = sauve_dossier() . '/centre-avant-restauration-' . date('Y-m-d_H-i-s') . '.centre'; sauver($secours, $mdp); }
    try { remplir_base($fichier, $mdp, $meta); }
    catch (Throwable $x) { error_log((string)$x); if ($secours) { foreach (lire_sauvegarde($secours, $mdp) as $o) { remplir_base($secours, $mdp, $o); break; } } throw new Refus("La restauration a échoué." . ($secours ? " Les données d'avant ont été remises." : '')); }
    regler('sauve_derniere', (string)time()); regler('sauve_erreur', ''); return $meta;
}
function remplir_base(string $fichier, string $mdp, array $meta): void {
    $avant = base64_decode($meta['cle']); db()->exec('SET FOREIGN_KEY_CHECKS=0');
    foreach (tables() as $t) db()->exec("DROP TABLE `$t`");
    migrer($meta['migrations']); foreach (tables() as $t) if ($t !== 'migrations') db()->exec("DELETE FROM `$t`");
    db()->beginTransaction(); $prep = [];
    foreach (lire_sauvegarde($fichier, $mdp) as $o) {
        if (!isset($o['t'])) continue; ['t' => $t, 'r' => $r] = $o; if (isset($o['b'])) $r[$o['b']] = base64_decode($r[$o['b']]);
        $c = COLONNES_CHIFFREES[$t] ?? null; if ($c && ($r[$c] ?? null) !== null) $r[$c] = rechiffrer($r[$c], $avant); if ($t === 'settings' && $r['k'] === 'sauve_mdp') $r['v'] = rechiffrer($r['v'], $avant);
        $s = $prep["$t:" . count($r)] ??= db()->prepare("INSERT INTO `$t` (`" . implode('`,`', array_map(fn($x) => preg_replace('/\W/', '', $x), array_keys($r))) . '`) VALUES (' . implode(',', array_fill(0, count($r), '?')) . ')'); $s->execute(array_values($r));
    }
    db()->commit(); db()->exec('SET FOREIGN_KEY_CHECKS=1'); migrer();
}
function rechiffrer(string $b, string $ancienne): string { if (hash_equals($ancienne, cle())) return $b; $r = base64_decode($b); $t = openssl_decrypt(substr($r, 28), 'aes-256-gcm', $ancienne, OPENSSL_RAW_DATA, substr($r, 0, 12), substr($r, 12, 16)); if ($t === false) throw new RuntimeException('Donnée illisible dans la sauvegarde'); return chiffrer($t); }

// Fait une sauvegarde, la copie vers la clé ou le dossier choisi, et garde les 14 dernières automatiques.
function sauver_partout(string $type): string {
    $mdp = sauve_mdp(); exiger($mdp !== '', 'Choisis d\'abord un mot de passe de sauvegarde.'); $d = sauve_dossier(); $nom = "centre-$type-" . date('Y-m-d_H-i-s') . '.centre'; sauver("$d/$nom", $mdp); regler('sauve_derniere', (string)time()); $err = '';
    if (($c = reglage('sauve_dest')) !== '') { if (is_dir($c) && @copy("$d/$nom", "$c/$nom.tmp") && @hash_file('sha256', "$c/$nom.tmp") === hash_file('sha256', "$d/$nom") && @rename("$c/$nom.tmp", "$c/$nom")) { regler('sauve_copie', (string)time()); menage($c); } else $err = "La copie n'a pas pu se faire vers « $c ». La clé est-elle branchée ?"; }
    menage($d); regler('sauve_erreur', $err); return $nom;
}
function menage(string $d): void { $l = array_filter(@scandir($d) ?: [], fn($x) => str_starts_with($x, 'centre-auto-') && preg_match(SAUVE_NOM, $x)); rsort($l); foreach (array_slice($l, 14) as $x) @unlink("$d/$x"); }
function sauve_liste(): array { $r = []; foreach (array_unique(array_filter([sauve_dossier(), reglage('sauve_dest')])) as $i => $d) foreach (@scandir($d) ?: [] as $x) if (preg_match(SAUVE_NOM, $x)) $r[$x] ??= "$d/$x"; uksort($r, fn($a, $b) => strcmp(substr($b, -26), substr($a, -26))); return $r; }
function sauve_alerte(): string {
    if (sauve_mdp() === '') return 'Les sauvegardes automatiques ne sont pas activées.'; if (($e = reglage('sauve_erreur')) !== '') return $e;
    return time() - (int)reglage('sauve_derniere', '0') > 3 * 86400 ? 'La dernière sauvegarde a plus de 3 jours.' : '';
}
function disques(): array { $j = maj_windows() ? @json_decode((string)@file_get_contents(getenv('CENTRE_MAJ') . '/disques.json'), true) : null; return is_array($j) ? $j : []; }
function taille(int $o): string { return $o < 1 << 20 ? max(1, intdiv($o, 1024)) . ' Ko' : str_replace('.', ',', (string)round($o / (1 << 20), 1)) . ' Mo'; }
function ecran_sauvegardes(array $moi): string {
    $dest = reglage('sauve_dest'); $ok = sauve_mdp() !== ''; $al = sauve_alerte(); $h = entete('Sauvegardes', $ok ? ouvrir_form('sauve_faire') . '<button class="plein">Sauvegarder maintenant</button></form>' : ''); if ($al && $ok) $h .= '<div class="message erreur">' . e($al) . '</div>';
    $h .= '<section><h2>Sauvegarde automatique</h2><p class="aide">Une fois par jour, dès que le logiciel tourne. Le fichier est chiffré : sans le mot de passe de sauvegarde, personne ne peut le lire, toi non plus. Note-le ailleurs que sur cet ordinateur.</p>' . ouvrir_form('sauve_regler') . saisie('mdp', $ok ? 'Nouveau mot de passe de sauvegarde' : 'Mot de passe de sauvegarde *', '', 'type="password" autocomplete="new-password"' . ($ok ? '' : ' required'), $ok ? 'Laisse vide pour garder le même. Les anciens fichiers gardent leur ancien mot de passe.' : '12 caractères minimum. Différent de ton mot de passe de connexion.') . saisie('mdp2', 'Confirme', '', 'type="password" autocomplete="new-password"' . ($ok ? '' : ' required'));
    if (maj_windows()) {
        $h .= '<fieldset><legend>Copier aussi vers</legend>'; $vu = $dest === ''; $h .= '<label class="case"><input type="radio" name="dest" value=""' . ($vu ? ' checked' : '') . '> Nulle part (cet ordinateur seulement)</label>';
        foreach (disques() as $x) { $c = $dest !== '' && str_starts_with($dest, rtrim($x['chemin'], '\\/')); $vu = $vu || $c; $h .= '<label class="case"><input type="radio" name="dest" value="' . e($x['chemin']) . '"' . ($c ? ' checked' : '') . '> ' . e($x['nom']) . '</label>'; }
        $h .= '<label class="case"><input type="radio" name="dest" value="autre"' . ($vu ? '' : ' checked') . '> Un autre dossier :</label>' . saisie('chemin', 'Chemin du dossier', $vu ? '' : dirname($dest), 'maxlength="250" placeholder="D:\Sauvegardes"') . '<p class="aide">Pour Google Drive, installe « Google Drive pour ordinateur » : son dossier apparaît ici. Branche ta clé USB puis recharge la page pour la voir.</p></fieldset>';
    }
    $h .= '<button class="plein">Enregistrer</button></form></section>'; $l = sauve_liste();
    $h .= '<section><h2>Fichiers</h2>'; if (!$l) $h .= '<p class="aide">Aucune sauvegarde pour le moment.</p>'; else { $h .= '<ul class="liste">'; foreach ($l as $n => $c) $h .= '<li><span><b>' . e(preg_replace('/^centre-(.+)-(\d{4})-(\d\d)-(\d\d)_(\d\d)-(\d\d)-.*$/', '$4/$3/$2 $5:$6', $n)) . '</b> · ' . ['auto' => 'automatique', 'manuel' => 'à la main', 'avant-restauration' => 'avant une restauration'][preg_match(SAUVE_NOM, $n, $m) ? $m[1] : 'auto'] . ' · ' . taille((int)@filesize($c)) . '</span><a class="bouton ton" href="?p=sauvegarde-fichier&amp;f=' . e($n) . '">Télécharger</a></li>'; $h .= '</ul>'; }
    $o = ''; foreach ($l as $n => $_) $o .= '<option value="' . e($n) . '">' . e($n) . '</option>';
    return $h . '</section><section><h2>Restaurer</h2><p class="aide">Remplace <b>toutes</b> les données actuelles par celles du fichier. Une sauvegarde de l\'état actuel est faite juste avant.</p>' . str_replace('<form ', '<form enctype="multipart/form-data" ', ouvrir_form('sauve_restaurer')) . '<label class="champ"><span>Fichier de la liste</span><select name="nom"><option value="">Choisir…</option>' . $o . '</select></label><label class="champ"><span>ou un fichier sur clé USB ou Drive</span><input type="file" name="fichier" accept=".centre"></label>' . saisie('mdp', 'Mot de passe de cette sauvegarde *', '', 'type="password" required autocomplete="off"') . saisie('sur', 'Tape RESTAURER pour confirmer *', '', 'required autocomplete="off"') . '<button class="danger">Restaurer</button></form></section>';
}
function envoyer_sauvegarde(): never {
    $n = lire('f'); $l = sauve_liste(); if (!isset($l[$n])) { http_response_code(404); exit('Fichier introuvable'); } journal("A téléchargé la sauvegarde $n"); session_write_close(); set_time_limit(0);
    header('Content-Type: application/octet-stream'); header('Content-Disposition: attachment; filename="' . $n . '"'); header('Content-Length: ' . filesize($l[$n])); while (ob_get_level()) ob_end_clean(); readfile($l[$n]); exit;
}
function fichier_restaure(): string {
    $f = $_FILES['fichier'] ?? null; if (is_array($f) && ($f['error'] ?? 4) !== UPLOAD_ERR_NO_FILE) { exiger($f['error'] === UPLOAD_ERR_OK && is_uploaded_file($f['tmp_name']), 'Le fichier n\'a pas été reçu en entier (512 Mo maximum).'); return $f['tmp_name']; }
    $n = post('nom'); $l = $n === '' ? [] : sauve_liste(); exiger(isset($l[$n]), 'Choisis un fichier de sauvegarde.'); return $l[$n];
}
function actions_sauvegarde(string $a, array $moi): string {
    if ($a === 'sauve_faire') { $n = sauver_partout('manuel'); journal("A fait une sauvegarde : $n"); $e = reglage('sauve_erreur'); message('Sauvegarde faite.' . ($e ? " $e" : ''), $e !== ''); return '?p=sauvegardes'; }
    if ($a === 'sauve_restaurer') {
        exiger(post('sur') === 'RESTAURER', 'Tape RESTAURER en majuscules pour confirmer.'); $m = restaurer(fichier_restaure(), (string)($_POST['mdp'] ?? '')); journal("A restauré la sauvegarde du {$m['le']}", ['id' => null, 'nom' => $moi['nom']]);
        $_SESSION = []; session_regenerate_id(true); message('Restauration terminée. Connecte-toi avec un compte de la sauvegarde.'); return '?';
    }
    $m = (string)($_POST['mdp'] ?? ''); if ($m !== '' || sauve_mdp() === '') { exiger(mb_strlen($m) >= 12, 'Le mot de passe de sauvegarde doit faire au moins 12 caractères.'); exiger($m === ($_POST['mdp2'] ?? ''), 'Les deux mots de passe sont différents.'); }
    if (maj_windows()) {
        $d = post('dest', 250); $c = $d === 'autre' ? post('chemin', 250) : $d; exiger($d === '' || $d === 'autre' || in_array($d, array_column(disques(), 'chemin'), true), 'Destination inconnue.');
        if ($c !== '') { exiger((bool)preg_match('~^([A-Za-z]:[\\\\/]|/)~', $c) && is_dir($c), "Ce dossier n'existe pas ou n'est pas branché."); $c = rtrim($c, '\\/') . '/Sauvegardes-Centre'; exiger((is_dir($c) || @mkdir($c)) && @file_put_contents("$c/essai.tmp", '1') !== false, "Impossible d'écrire dans ce dossier."); @unlink("$c/essai.tmp"); } else exiger($d !== 'autre', 'Indique le chemin du dossier.');
        regler('sauve_dest', $c); regler('sauve_erreur', '');
    }
    if ($m !== '') regler('sauve_mdp', chiffrer($m)); journal('A réglé les sauvegardes'); $n = sauver_partout('manuel'); $e = reglage('sauve_erreur'); message('Sauvegardes activées. La première est faite.' . ($e ? " $e" : ''), $e !== ''); return '?p=sauvegardes';
}
