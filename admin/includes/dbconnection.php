<?php
// Identifiants de la base de données : lus dans db_config.php (hors GitHub).
// Copiez db_config.sample.php en db_config.php sur le serveur et remplissez les valeurs.
$dbCfgFile = __DIR__ . '/db_config.php';
if (!is_file($dbCfgFile)) {
    die("Configuration manquante : copiez admin/includes/db_config.sample.php en db_config.php.");
}
$dbCfg = require $dbCfgFile;
$GLOBALS['MAROUF_CFG'] = $dbCfg;

$con = mysqli_connect($dbCfg['host'], $dbCfg['user'], $dbCfg['pass'], $dbCfg['name'], isset($dbCfg['port']) ? (int)$dbCfg['port'] : 3306);

if (!$con) {
    die("Connection failed: " . mysqli_connect_error());
}
// Toujours échanger en UTF-8 (accents corrects quel que soit le réglage du serveur)
mysqli_set_charset($con, 'utf8mb4');

/**
 * Copie EN LIGNE en lecture seule.
 * La boutique (PC du magasin) est la seule à enregistrer ventes, stock et paiements ;
 * la copie en ligne sert à consulter. La base refuse toute écriture (SET SESSION ... READ ONLY),
 * sauf sur les pages de signature des clients, dont les signatures redescendent ensuite au magasin.
 */
if (!empty($dbCfg['lecture_seule'])) {
    $pageCourante = basename($_SERVER['SCRIPT_NAME'] ?? '');
    $pagesEcriture = array('signer_invoice.php', 'signer_proforma.php');
    if (!in_array($pageCourante, $pagesEcriture, true)) {
        mysqli_query($con, "SET SESSION TRANSACTION READ ONLY");
        set_exception_handler(function ($e) {
            if ($e instanceof mysqli_sql_exception && (int)$e->getCode() === 1792) {
                http_response_code(403);
                echo '<!doctype html><meta charset="utf-8"><div style="font-family:Arial,sans-serif;max-width:560px;margin:60px auto;padding:24px;border:1px solid #ddd;border-radius:10px">'
                   . '<h2 style="color:#1c3f94;margin-top:0">Copie en ligne : consultation uniquement</h2>'
                   . '<p>Les ventes, paiements et modifications se font sur l\'ordinateur du magasin. '
                   . 'Cette copie est mise à jour à chaque synchronisation.</p>'
                   . '<p><a href="javascript:history.back()">&larr; Retour</a></p></div>';
                exit;
            }
            throw $e;
        });
    }
}

/** true sur la copie en ligne (consultation seule). */
function marouf_lecture_seule()
{
    return !empty($GLOBALS['MAROUF_CFG']['lecture_seule']);
}

/**
 * Adresse à mettre dans les liens envoyés aux clients (WhatsApp, SMS).
 * Au magasin, la boutique tourne en local : les liens doivent pointer vers la copie en ligne
 * ('lien_public' dans db_config.php), où le document est envoyé à la synchronisation suivante.
 * $chemin : chemin depuis la racine du site, ex. 'admin/temp/Facture_0001.html'
 */
function marouf_lien_public($chemin)
{
    $base = isset($GLOBALS['MAROUF_CFG']['lien_public']) ? trim($GLOBALS['MAROUF_CFG']['lien_public']) : '';
    if ($base === '') {
        $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
        $base = ($https ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost');
    }
    return rtrim($base, '/') . '/' . ltrim($chemin, '/');
}
?>
