<?php
/**
 * create_logs_directory.php
 * Script pour créer le répertoire de logs et les fichiers nécessaires
 * À exécuter une seule fois pour initialiser le système de debug
 */

$logsDir = __DIR__ . '/logs';

// Créer le dossier logs s'il n'existe pas
if (!file_exists($logsDir)) {
    if (mkdir($logsDir, 0755, true)) {
        echo "✓ Dossier logs créé avec succès : $logsDir<br>";
    } else {
        die("✗ ERREUR : Impossible de créer le dossier logs<br>");
    }
} else {
    echo "✓ Le dossier logs existe déjà<br>";
}

// Créer les fichiers de log
$logFiles = [
    'proforma_errors.log' => 'Log des erreurs PHP',
    'proforma_debug.log' => 'Log de débogage détaillé'
];

foreach ($logFiles as $filename => $description) {
    $filepath = $logsDir . '/' . $filename;
    
    if (!file_exists($filepath)) {
        $header = "# $description\n";
        $header .= "# Créé le : " . date('Y-m-d H:i:s') . "\n";
        $header .= str_repeat("=", 80) . "\n\n";
        
        if (file_put_contents($filepath, $header)) {
            chmod($filepath, 0644);
            echo "✓ Fichier créé : $filename<br>";
        } else {
            echo "✗ Erreur lors de la création de : $filename<br>";
        }
    } else {
        echo "✓ Le fichier $filename existe déjà<br>";
    }
}

// Créer un fichier .htaccess pour protéger les logs
$htaccessPath = $logsDir . '/.htaccess';
$htaccessContent = "# Protection du dossier logs\n";
$htaccessContent .= "Order Deny,Allow\n";
$htaccessContent .= "Deny from all\n";

if (!file_exists($htaccessPath)) {
    if (file_put_contents($htaccessPath, $htaccessContent)) {
        echo "✓ Fichier .htaccess créé pour protéger les logs<br>";
    }
}

echo "<br><strong>Installation terminée !</strong><br>";
echo "<br>Vous pouvez maintenant utiliser proforma_fixed.php<br>";
echo "<br>Les logs seront enregistrés dans :<br>";
echo "- $logsDir/proforma_errors.log (erreurs PHP)<br>";
echo "- $logsDir/proforma_debug.log (debug détaillé)<br>";
?>