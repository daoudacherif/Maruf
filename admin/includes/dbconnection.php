<?php
// Identifiants de la base de données : lus dans db_config.php (hors GitHub).
// Copiez db_config.sample.php en db_config.php sur le serveur et remplissez les valeurs.
$dbCfgFile = __DIR__ . '/db_config.php';
if (!is_file($dbCfgFile)) {
    die("Configuration manquante : copiez admin/includes/db_config.sample.php en db_config.php.");
}
$dbCfg = require $dbCfgFile;
$con = mysqli_connect($dbCfg['host'], $dbCfg['user'], $dbCfg['pass'], $dbCfg['name']);

if (!$con) {
    die("Connection failed: " . mysqli_connect_error());
}
?>
