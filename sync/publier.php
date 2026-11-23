<?php
/**
 * Publication d'une mise à jour (sur VOTRE PC de développement).
 *
 *   php sync/publier.php 1.0.1 "Correction du calcul des dettes"
 *
 * 1. écrit le numéro dans VERSION et crée un commit « Version x.y.z » ;
 * 2. fabrique l'archive à partir de ce commit (git archive : uniquement les fichiers suivis, jamais les mots de passe) ;
 * 3. l'envoie au serveur, qui la propose aux magasins et met à jour la copie en ligne.
 * Les PC des magasins l'installent tout seuls à leur prochaine connexion.
 *
 * Configuration : sync/publication_config.php (hors GitHub) :
 *   <?php return array('serveur' => 'https://.../sync/cloud/api.php', 'cle_publication' => '...');
 */
if (PHP_SAPI !== 'cli') { exit; }
$racine = dirname(__DIR__);
chdir($racine);
$cfg = require __DIR__ . '/publication_config.php';

$version = $argv[1] ?? '';
$notes = $argv[2] ?? '';
if (!preg_match('/^\d+\.\d+\.\d+$/', $version)) { fwrite(STDERR, "Usage : php sync/publier.php 1.2.3 \"notes\"\n"); exit(1); }

exec('git status --porcelain', $sortie);
if ($sortie) { fwrite(STDERR, "Des modifications ne sont pas commitées. Commitez-les d'abord :\n" . implode("\n", $sortie) . "\n"); exit(1); }

$actuelle = trim(@file_get_contents('VERSION'));
if (version_compare($version, $actuelle) <= 0) { fwrite(STDERR, "La version doit être supérieure à $actuelle\n"); exit(1); }
file_put_contents('VERSION', $version . "\n");
passthru('git commit -q -m ' . escapeshellarg("Version $version" . ($notes !== '' ? " : $notes" : '')) . ' -- VERSION', $r);
if ($r !== 0) { exit(1); }

$zip = sys_get_temp_dir() . "/marouf-$version.zip";
passthru('git archive --format=zip -o ' . escapeshellarg($zip) . ' HEAD', $r);
if ($r !== 0) { exit(1); }
$corps = file_get_contents($zip);

// Contrôle de syntaxe de chaque fichier PHP avant l'envoi : une version cassée n'est jamais publiée
$za = new ZipArchive();
$za->open($zip);
$erreurs = array();
for ($i = 0; $i < $za->numFiles; $i++) {
    $nom = $za->getNameIndex($i);
    if (substr($nom, -4) !== '.php' || preg_match('#^admin/(tcpdf|dompdf)/#', $nom)) { continue; }
    try { token_get_all($za->getFromIndex($i), TOKEN_PARSE); }
    catch (Throwable $e) { $erreurs[] = "$nom ligne " . $e->getLine() . ' : ' . $e->getMessage(); }
}
$za->close();
@unlink($zip);
if ($erreurs) {
    passthru('git reset -q --soft HEAD~1');
    passthru('git checkout -q -- VERSION');
    fwrite(STDERR, "Publication annulée, erreurs de syntaxe :\n" . implode("\n", $erreurs) . "\n");
    exit(1);
}

$date = (string)time();
$sig = hash_hmac('sha256', "publier\n$date\n" . hash('sha256', $corps), $cfg['cle_publication']);
$ch = curl_init($cfg['serveur'] . '?action=publier');
$opts = array(
    CURLOPT_POST => true, CURLOPT_POSTFIELDS => $corps, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 600,
    CURLOPT_HTTPHEADER => array('Content-Type: application/zip', 'Expect:', "X-Marouf-Date: $date", "X-Marouf-Signature: $sig",
                                "X-Marouf-Version: $version", 'X-Marouf-Notes: ' . rawurlencode($notes)),
);
if (!empty($cfg['cainfo'])) { $opts[CURLOPT_CAINFO] = $cfg['cainfo']; }
curl_setopt_array($ch, $opts);
$rep = curl_exec($ch);
$code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$err = curl_error($ch);
curl_close($ch);
echo "HTTP $code $err\n$rep\n";
if ($code !== 200) {
    fwrite(STDERR, "Échec : le commit « Version $version » est créé mais pas publié. Corrigez puis relancez avec un nouveau numéro, ou annulez le commit.\n");
    exit(1);
}
echo "Version $version publiée. Pensez à pousser sur GitHub : git push\n";
