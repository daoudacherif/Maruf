<?php
// Copiez ce fichier en config.php et remplissez les valeurs.
// config.php ne doit JAMAIS être mis sur GitHub ni envoyé à quelqu'un.
return array(
    // Base de VENTE : utilisée en LECTURE SEULE (l'API n'y fait que des SELECT)
    'vente' => array(
        'host' => 'localhost',
        'user' => 'CHANGEZ_MOI',
        'pass' => 'CHANGEZ_MOI',
        'name' => 'CHANGEZ_MOI',
    ),
    // Nouvelle base du MAGASIN (lecture + écriture)
    'magasin' => array(
        'host' => 'localhost',
        'user' => 'CHANGEZ_MOI',
        'pass' => 'CHANGEZ_MOI',
        'name' => 'CHANGEZ_MOI',
    ),
    // Durée de validité de la connexion d'un magasinier sur un téléphone (heures)
    'token_heures' => 72,
    // Clé secrète pour les actions du patron (départ du stock, création de comptes)
    // Mettez une longue phrase au hasard. Ne la donnez pas aux magasiniers.
    'cle_admin' => 'CHANGEZ_MOI',
);
