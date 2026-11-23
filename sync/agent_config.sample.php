<?php
// Configuration de l'agent du PC du magasin. Écrite par l'installateur dans sync/agent_config.php.
// agent_config.php ne doit JAMAIS être mis sur GitHub.
return array(
    // API du serveur de synchronisation
    'serveur' => 'https://mondomaine.com/sync/cloud/api.php',
    // Clé partagée (même valeur que 'cle_boutique' dans sync/cloud/config.php)
    'cle' => 'CHANGEZ_MOI',

    // Dossiers de l'installation
    'racine' => 'C:/BahMarouf',
    'app' => 'C:/BahMarouf/app',
    'mariadb_bin' => 'C:/BahMarouf/runtime/mariadb/bin',
    'cainfo' => 'C:/BahMarouf/runtime/cacert.pem',
    'url_locale' => 'http://127.0.0.1:8080',

    // Base locale
    'db' => array('host' => '127.0.0.1', 'port' => 3310, 'user' => 'marouf', 'pass' => 'CHANGEZ_MOI', 'name' => 'marouf'),

    // Journaux d'erreurs envoyés au tableau de bord
    'journaux' => array(
        'C:/BahMarouf/donnees/journaux/php_errors.log',
        'C:/BahMarouf/donnees/journaux/apache_error.log',
    ),
);
