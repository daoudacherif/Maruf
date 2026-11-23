<?php
// Copiez ce fichier en config.php sur l'hébergement et remplissez les valeurs.
// config.php ne doit JAMAIS être mis sur GitHub.
return array(
    // Base de données de la copie en ligne (la même que admin/includes/db_config.php en ligne)
    'db' => array(
        'host' => '127.0.0.1',
        'user' => 'NOM_UTILISATEUR_BDD',
        'pass' => 'MOT_DE_PASSE_BDD',
        'name' => 'NOM_DE_LA_BDD',
        'port' => 3306,
    ),

    // Dossier de stockage des sauvegardes et des versions, HORS du dossier public
    // Ex. sur Hostinger : '/home/u123456789/domains/mondomaine.com/marouf_donnees'
    'donnees' => '/chemin/hors/public_html/marouf_donnees',

    // Dossier de la copie en ligne de l'application (là où se trouve index.php)
    // Ex. '/home/u123456789/domains/mondomaine.com/public_html'
    'app_dir' => '/chemin/vers/public_html',

    // Clé partagée avec le PC du magasin (64 caractères hexadécimaux, même valeur dans sync/agent_config.php)
    'cle_boutique' => 'CHANGEZ_MOI',

    // Clé de publication des mises à jour (uniquement sur votre PC de développement)
    'cle_publication' => 'CHANGEZ_MOI',

    // Mot de passe du tableau de bord : empreinte password_hash()
    'admin_hash' => 'CHANGEZ_MOI',

    // Copie des sauvegardes dans Google Drive (voir sync/google_drive/LISEZMOI.md). Laisser vide pour désactiver.
    'drive' => array(
        'url' => '',      // URL de l'application Web Apps Script (se termine par /exec)
        'secret' => '',   // même valeur que la propriété SECRET du script
    ),

    // Nom affiché dans le tableau de bord
    'nom_magasin' => 'BAH - MAROUF',
);
