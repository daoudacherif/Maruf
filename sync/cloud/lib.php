<?php
/**
 * Serveur de synchronisation BAH - MAROUF (partie en ligne).
 *
 * Rôle : recevoir les sauvegardes du PC du magasin, tenir à jour la copie en ligne (consultation),
 * garder l'historique des sauvegardes, transmettre au magasin les corrections et les signatures
 * des clients, publier les mises à jour, et afficher l'état du magasin dans un tableau de bord.
 *
 * Règle d'or : le PC du magasin est la seule source des données. La copie en ligne est remplacée
 * à chaque sauvegarde reçue ; seules les tables « cloud_* » (propres au serveur) sont conservées.
 */

define('MAROUF_CLOUD', true);

function cfg($cle = null)
{
    static $cfg = null;
    if ($cfg === null) {
        $f = __DIR__ . '/config.php';
        if (!is_file($f)) {
            http_response_code(500);
            exit('Configuration manquante : copiez config.sample.php en config.php.');
        }
        $cfg = require $f;
    }
    return $cle === null ? $cfg : (isset($cfg[$cle]) ? $cfg[$cle] : null);
}

/** Connexion à la base de la copie en ligne (exceptions activées). */
function db()
{
    static $db = null;
    if ($db === null) {
        mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
        $c = cfg('db');
        $db = new mysqli($c['host'], $c['user'], $c['pass'], $c['name'], isset($c['port']) ? (int)$c['port'] : 3306);
        $db->set_charset('utf8mb4');
        tables_cloud($db);
    }
    return $db;
}

/** Tables propres au serveur : elles ne sont jamais dans les sauvegardes du magasin, donc jamais écrasées. */
function tables_cloud($db)
{
    $db->query("CREATE TABLE IF NOT EXISTS cloud_etat (
        cle VARCHAR(64) PRIMARY KEY,
        valeur MEDIUMTEXT NULL,
        maj DATETIME NOT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $db->query("CREATE TABLE IF NOT EXISTS cloud_journal (
        id INT AUTO_INCREMENT PRIMARY KEY,
        recu DATETIME NOT NULL,
        type VARCHAR(20) NOT NULL,
        texte MEDIUMTEXT NOT NULL,
        KEY idx_recu (recu)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $db->query("CREATE TABLE IF NOT EXISTS cloud_corrections (
        id INT AUTO_INCREMENT PRIMARY KEY,
        note VARCHAR(255) NOT NULL,
        requetes MEDIUMTEXT NOT NULL,
        statut ENUM('attente','envoyee','ok','echec','annulee') NOT NULL DEFAULT 'attente',
        resultat TEXT NULL,
        creee DATETIME NOT NULL,
        envoyee DATETIME NULL,
        appliquee DATETIME NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $db->query("CREATE TABLE IF NOT EXISTS cloud_signatures (
        id INT AUTO_INCREMENT PRIMARY KEY,
        type ENUM('facture','proforma') NOT NULL,
        token CHAR(64) NOT NULL,
        signature_data LONGTEXT NOT NULL,
        signed_at DATETIME NOT NULL,
        ip_address VARCHAR(45) NULL,
        recue_magasin DATETIME NULL,
        UNIQUE KEY uk_token (type, token)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}

function etat_lire($cle, $defaut = null)
{
    $st = db()->prepare("SELECT valeur FROM cloud_etat WHERE cle = ?");
    $st->bind_param('s', $cle);
    $st->execute();
    $r = $st->get_result()->fetch_row();
    return $r ? json_decode($r[0], true) : $defaut;
}

function etat_ecrire($cle, $valeur)
{
    $v = json_encode($valeur, JSON_UNESCAPED_UNICODE);
    $st = db()->prepare("INSERT INTO cloud_etat (cle, valeur, maj) VALUES (?, ?, NOW())
                         ON DUPLICATE KEY UPDATE valeur = VALUES(valeur), maj = NOW()");
    $st->bind_param('ss', $cle, $v);
    $st->execute();
}

function journal($type, $texte)
{
    $st = db()->prepare("INSERT INTO cloud_journal (recu, type, texte) VALUES (NOW(), ?, ?)");
    $st->bind_param('ss', $type, $texte);
    $st->execute();
}

/** Dossier de stockage (hors du dossier public). */
function dossier($sous = '')
{
    $d = rtrim(cfg('donnees'), '/\\') . ($sous !== '' ? '/' . $sous : '');
    if (!is_dir($d)) { mkdir($d, 0750, true); }
    return $d;
}

function json_sortie($donnees, $code = 200)
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($donnees, JSON_UNESCAPED_UNICODE);
    exit;
}

/* ------------------------------------------------------------------ */
/*  Authentification des appels du magasin : signature HMAC-SHA256      */
/* ------------------------------------------------------------------ */

/**
 * Chaque appel porte :
 *   X-Marouf-Date : horodatage Unix (refusé s'il a plus de 15 min d'écart)
 *   X-Marouf-Signature : hmac_sha256(clé, action . "\n" . date . "\n" . sha256(corps))
 * La clé est partagée avec le PC du magasin (config) ; elle ne circule jamais.
 */
function verifier_signature($action, $corps, $cle)
{
    $date = isset($_SERVER['HTTP_X_MAROUF_DATE']) ? (int)$_SERVER['HTTP_X_MAROUF_DATE'] : 0;
    $sig  = isset($_SERVER['HTTP_X_MAROUF_SIGNATURE']) ? (string)$_SERVER['HTTP_X_MAROUF_SIGNATURE'] : '';
    if (!$cle || abs(time() - $date) > 900) { return false; }
    $attendu = hash_hmac('sha256', $action . "\n" . $date . "\n" . hash('sha256', $corps), $cle);
    return hash_equals($attendu, $sig);
}

/* ------------------------------------------------------------------ */
/*  Import d'une sauvegarde SQL dans la copie en ligne                  */
/* ------------------------------------------------------------------ */

/**
 * Exécute un fichier SQL produit par mariadb-dump, instruction par instruction.
 * mariadb-dump écrit chaque instruction sur des lignes se terminant par le délimiteur
 * (les retours à la ligne dans les valeurs sont échappés), et change de délimiteur
 * avec « DELIMITER » pour les procédures et déclencheurs.
 */
function importer_sql($db, $fichierGz)
{
    $h = gzopen($fichierGz, 'rb');
    if (!$h) { throw new RuntimeException('Sauvegarde illisible'); }
    $delim = ';';
    $tampon = '';
    $n = 0;
    $db->query("SET FOREIGN_KEY_CHECKS = 0");
    $db->query("SET UNIQUE_CHECKS = 0");
    try {
        while (($ligne = gzgets($h)) !== false) {
            $l = rtrim($ligne, "\r\n");
            if ($tampon === '') {
                $t = ltrim($l);
                if ($t === '' || strpos($t, '-- ') === 0 || $t === '--') { continue; }
                if (preg_match('/^DELIMITER\s+(\S+)/i', $t, $m)) { $delim = $m[1]; continue; }
            }
            $tampon .= $l . "\n";
            if (substr(rtrim($l), -strlen($delim)) === $delim) {
                $sql = substr(rtrim($tampon), 0, -strlen($delim));
                $tampon = '';
                // Les comptes MySQL du magasin n'existent pas sur l'hébergement
                $sql = preg_replace('/DEFINER\s*=\s*`[^`]*`@`[^`]*`/i', '', $sql);
                if (trim($sql) === '') { continue; }
                $db->query($sql);
                $n++;
            }
        }
        if (trim($tampon) !== '') {
            $db->query(preg_replace('/DEFINER\s*=\s*`[^`]*`@`[^`]*`/i', '', $tampon));
            $n++;
        }
    } finally {
        gzclose($h);
        $db->query("SET FOREIGN_KEY_CHECKS = 1");
        $db->query("SET UNIQUE_CHECKS = 1");
    }
    return $n;
}

/* ------------------------------------------------------------------ */
/*  Signatures des clients faites sur la copie en ligne                 */
/* ------------------------------------------------------------------ */

function table_existe($db, $table)
{
    $st = $db->prepare("SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?");
    $st->bind_param('s', $table);
    $st->execute();
    return (bool)$st->get_result()->fetch_row();
}

/** Recopie dans cloud_signatures les signatures faites en ligne (avant qu'une sauvegarde ne les écrase). */
function capturer_signatures()
{
    $db = db();
    $n = 0;
    foreach (array('facture' => 'tbl_invoice_signatures', 'proforma' => 'tbl_proforma_signatures') as $type => $table) {
        if (!table_existe($db, $table)) { continue; }
        $r = $db->query("SELECT token, signature_data, signed_at, ip_address FROM `$table`
                         WHERE signed_at IS NOT NULL AND signature_data IS NOT NULL AND signature_data <> ''");
        $st = $db->prepare("INSERT IGNORE INTO cloud_signatures (type, token, signature_data, signed_at, ip_address) VALUES (?,?,?,?,?)");
        while ($x = $r->fetch_assoc()) {
            if (!preg_match('/^[a-f0-9]{64}$/', $x['token'])) { continue; }
            $st->bind_param('sssss', $type, $x['token'], $x['signature_data'], $x['signed_at'], $x['ip_address']);
            $st->execute();
            $n += $st->affected_rows > 0 ? 1 : 0;
        }
    }
    return $n;
}

/** Remet sur la copie en ligne les signatures que le magasin n'a pas encore reçues. */
function reappliquer_signatures()
{
    $db = db();
    $r = $db->query("SELECT type, token, signature_data, signed_at, ip_address FROM cloud_signatures WHERE recue_magasin IS NULL");
    while ($x = $r->fetch_assoc()) {
        $table = $x['type'] === 'facture' ? 'tbl_invoice_signatures' : 'tbl_proforma_signatures';
        if (!table_existe($db, $table)) { continue; }
        $st = $db->prepare("UPDATE `$table` SET signature_data = ?, signed_at = ?, ip_address = ? WHERE token = ? AND signed_at IS NULL");
        $st->bind_param('ssss', $x['signature_data'], $x['signed_at'], $x['ip_address'], $x['token']);
        $st->execute();
    }
}

/* ------------------------------------------------------------------ */
/*  Versions                                                           */
/* ------------------------------------------------------------------ */

function compare_versions($a, $b)
{
    return version_compare((string)$a, (string)$b);
}

function derniere_version()
{
    $f = dossier('versions') . '/derniere.json';
    return is_file($f) ? json_decode(file_get_contents($f), true) : null;
}
