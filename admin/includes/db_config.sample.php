<?php
// Copiez ce fichier en db_config.php et remplissez les valeurs.
// db_config.php ne doit JAMAIS être mis sur GitHub.
return array(
    'host' => 'localhost',
    'user' => 'NOM_UTILISATEUR_BDD',
    'pass' => 'MOT_DE_PASSE_BDD',
    'name' => 'NOM_DE_LA_BDD',
    'port' => 3306,

    // Adresse de la copie en ligne, utilisée dans les liens envoyés aux clients
    // (factures, proformas, signatures). Ex. 'https://marouf.mondomaine.com'
    // Vide = adresse de la page en cours.
    'lien_public' => '',

    // PC du magasin : dossier des données de l'installation (état de la synchronisation). Vide ailleurs.
    'dossier_donnees' => '',

    // true UNIQUEMENT sur la copie en ligne : consultation seule, la base refuse les écritures.
    'lecture_seule' => false,
);
