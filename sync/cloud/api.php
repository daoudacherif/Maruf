<?php
/**
 * API appelée par le PC du magasin (agent de synchronisation) et par l'outil de publication.
 * Toutes les actions sont signées (voir verifier_signature dans lib.php).
 */
require __DIR__ . '/lib.php';

set_time_limit(600);
ignore_user_abort(true);

$action = isset($_GET['action']) ? (string)$_GET['action'] : '';
$corps  = file_get_contents('php://input');
if ($corps === false) { $corps = ''; }

$actionsPublication = array('publier');
$cle = in_array($action, $actionsPublication, true) ? cfg('cle_publication') : cfg('cle_boutique');
if (!verifier_signature($action, $corps, $cle)) {
    json_sortie(array('ok' => false, 'erreur' => 'signature refusée'), 403);
}

function corps_json($corps)
{
    $j = json_decode($corps, true);
    if (!is_array($j)) { json_sortie(array('ok' => false, 'erreur' => 'JSON invalide'), 400); }
    return $j;
}

try {
    switch ($action) {

    /* Test de connexion + heure du serveur + version disponible */
    case 'ping':
        etat_ecrire('dernier_contact', date('Y-m-d H:i:s'));
        $v = derniere_version();
        json_sortie(array('ok' => true, 'heure' => date('c'), 'version' => $v ? $v['version'] : null));

    /* Réception d'une sauvegarde complète (SQL compressé) -> historique + mise à jour de la copie en ligne */
    case 'sauvegarde':
        if (strlen($corps) < 100 || substr($corps, 0, 2) !== "\x1f\x8b") {
            json_sortie(array('ok' => false, 'erreur' => 'sauvegarde vide ou non compressée'), 400);
        }
        $info = isset($_SERVER['HTTP_X_MAROUF_INFO']) ? json_decode($_SERVER['HTTP_X_MAROUF_INFO'], true) : array();
        $nom = 'sauvegarde_' . date('Ymd_His') . '.sql.gz';
        $f = dossier('sauvegardes/' . date('Y-m')) . '/' . $nom;
        file_put_contents($f, $corps, LOCK_EX);

        // Contrôle d'intégrité : la sauvegarde doit se terminer par la marque de fin de mariadb-dump
        $fin = '';
        $h = gzopen($f, 'rb');
        while (!gzeof($h)) { $fin = substr($fin . gzread($h, 65536), -4096); }
        gzclose($h);
        if (strpos($fin, 'Dump completed') === false) {
            @unlink($f);
            json_sortie(array('ok' => false, 'erreur' => 'sauvegarde incomplète'), 400);
        }

        // 1) garder les signatures faites en ligne, 2) remplacer la copie, 3) remettre les signatures
        capturer_signatures();
        $n = importer_sql(db(), $f);
        reappliquer_signatures();

        // Historique : on garde toutes les sauvegardes des 30 derniers jours,
        // puis une par mois (la plus récente de chaque mois)
        $tous = glob(dossier('sauvegardes') . '/*/sauvegarde_*.sql.gz');
        sort($tous);
        $limite = date('Ymd', strtotime('-30 days'));
        $parMois = array();
        foreach ($tous as $s) {
            if (!preg_match('/sauvegarde_(\d{8})_\d{6}/', $s, $m)) { continue; }
            if ($m[1] >= $limite) { continue; }
            $mois = substr($m[1], 0, 6);
            if (isset($parMois[$mois])) { @unlink($parMois[$mois]); }
            $parMois[$mois] = $s;
        }

        etat_ecrire('derniere_sauvegarde', array(
            'quand' => date('Y-m-d H:i:s'), 'fichier' => basename($f), 'taille' => strlen($corps),
            'instructions' => $n, 'info' => $info,
        ));

        // Copie dans Google Drive : après avoir répondu au magasin (sa connexion n'est pas occupée pour ça)
        if (drive_actif()) {
            $attente = etat_lire('drive_attente', array());
            $attente[] = basename($f);
            etat_ecrire('drive_attente', array_values(array_unique($attente)));
        }
        repondre_puis_continuer(array('ok' => true, 'fichier' => basename($f), 'instructions' => $n));
        drive_envoyer_en_attente();
        exit;

    /* Factures / proformas générées au magasin : copiées sur le site public pour les liens WhatsApp */
    case 'documents':
        $j = corps_json($corps);
        $dest = rtrim(cfg('app_dir'), '/\\') . '/admin/temp';
        if (!is_dir($dest)) { mkdir($dest, 0755, true); }
        $recus = array();
        foreach ((isset($j['fichiers']) ? $j['fichiers'] : array()) as $doc) {
            $nom = isset($doc['nom']) ? basename((string)$doc['nom']) : '';
            if (!preg_match('/^(Facture|Proforma)_[A-Za-z0-9_-]{1,40}\.html$/', $nom)) { continue; }
            $contenu = base64_decode(isset($doc['contenu']) ? $doc['contenu'] : '', true);
            if ($contenu === false || strlen($contenu) > 5 * 1024 * 1024) { continue; }
            file_put_contents($dest . '/' . $nom, $contenu, LOCK_EX);
            $recus[] = $nom;
        }
        json_sortie(array('ok' => true, 'recus' => $recus));

    /* Signatures faites en ligne par les clients, à enregistrer au magasin */
    case 'signatures':
        capturer_signatures();
        $r = db()->query("SELECT type, token, signature_data, signed_at, ip_address FROM cloud_signatures
                          WHERE recue_magasin IS NULL ORDER BY id LIMIT 100");
        json_sortie(array('ok' => true, 'signatures' => $r->fetch_all(MYSQLI_ASSOC)));

    case 'signatures_ok':
        $j = corps_json($corps);
        $st = db()->prepare("UPDATE cloud_signatures SET recue_magasin = NOW() WHERE type = ? AND token = ?");
        $n = 0;
        foreach ((isset($j['recues']) ? $j['recues'] : array()) as $s) {
            $type = (string)$s['type']; $token = (string)$s['token'];
            $st->bind_param('ss', $type, $token);
            $st->execute();
            $n += $st->affected_rows;
        }
        json_sortie(array('ok' => true, 'confirmees' => $n));

    /* Corrections préparées depuis le tableau de bord, à appliquer au magasin */
    case 'corrections':
        $r = db()->query("SELECT id, note, requetes, type, fichier FROM cloud_corrections WHERE statut IN ('attente','envoyee') ORDER BY id");
        $liste = $r->fetch_all(MYSQLI_ASSOC);
        if ($liste) { db()->query("UPDATE cloud_corrections SET statut = 'envoyee', envoyee = NOW() WHERE statut = 'attente'"); }
        json_sortie(array('ok' => true, 'corrections' => $liste));

    case 'correction_resultat':
        $j = corps_json($corps);
        $id = (int)$j['id'];
        $statut = !empty($j['ok']) ? 'ok' : 'echec';
        $msg = substr((string)(isset($j['message']) ? $j['message'] : ''), 0, 60000);
        $st = db()->prepare("UPDATE cloud_corrections SET statut = ?, resultat = ?, appliquee = NOW() WHERE id = ? AND statut = 'envoyee'");
        $st->bind_param('ssi', $statut, $msg, $id);
        $st->execute();
        json_sortie(array('ok' => true));

    /* État du magasin + erreurs récentes (pour le tableau de bord) */
    case 'etat':
        $j = corps_json($corps);
        etat_ecrire('etat_magasin', isset($j['etat']) ? $j['etat'] : array());
        if (!empty($j['erreurs'])) { journal('erreur', substr((string)$j['erreurs'], 0, 200000)); }
        if (!empty($j['evenements'])) {
            foreach ((array)$j['evenements'] as $e) { journal('info', substr((string)$e, 0, 2000)); }
        }
        // Ménage : 90 jours de journal
        db()->query("DELETE FROM cloud_journal WHERE recu < NOW() - INTERVAL 90 DAY");
        json_sortie(array('ok' => true));

    /* Mises à jour de l'application */
    case 'mise_a_jour':
        $v = derniere_version();
        json_sortie(array('ok' => true, 'version' => $v));

    case 'telecharger_version':
        $v = derniere_version();
        if (!$v) { json_sortie(array('ok' => false, 'erreur' => 'aucune version'), 404); }
        $f = dossier('versions') . '/' . $v['fichier'];
        header('Content-Type: application/zip');
        header('Content-Length: ' . filesize($f));
        readfile($f);
        exit;

    /* Une sauvegarde précise de l'historique (ordre de restauration donné depuis le tableau de bord) */
    case 'telecharger_sauvegarde':
        $f = chemin_sauvegarde($_GET['fichier'] ?? '');
        if (!$f || !is_file($f)) { json_sortie(array('ok' => false, 'erreur' => 'sauvegarde introuvable'), 404); }
        header('Content-Type: application/gzip');
        header('Content-Length: ' . filesize($f));
        readfile($f);
        exit;

    /* Dernière sauvegarde (pour réinstaller un PC neuf sans rien perdre) */
    case 'derniere_sauvegarde':
        $d = etat_lire('derniere_sauvegarde');
        $liste = glob(dossier('sauvegardes') . '/*/sauvegarde_*.sql.gz');
        sort($liste);
        if (!$liste) { json_sortie(array('ok' => false, 'erreur' => 'aucune sauvegarde'), 404); }
        $f = end($liste);
        header('Content-Type: application/gzip');
        header('Content-Length: ' . filesize($f));
        header('X-Marouf-Fichier: ' . basename($f));
        readfile($f);
        exit;

    /* Publication d'une nouvelle version (depuis votre PC, avec la clé de publication) */
    case 'publier':
        $version = isset($_SERVER['HTTP_X_MAROUF_VERSION']) ? (string)$_SERVER['HTTP_X_MAROUF_VERSION'] : '';
        if (!preg_match('/^\d+\.\d+\.\d+$/', $version)) { json_sortie(array('ok' => false, 'erreur' => 'version invalide'), 400); }
        $actuelle = derniere_version();
        if ($actuelle && compare_versions($version, $actuelle['version']) <= 0) {
            json_sortie(array('ok' => false, 'erreur' => 'la version doit être supérieure à ' . $actuelle['version']), 409);
        }
        $nom = 'marouf-' . $version . '.zip';
        $f = dossier('versions') . '/' . $nom;
        file_put_contents($f, $corps, LOCK_EX);
        $zip = new ZipArchive();
        if ($zip->open($f) !== true || $zip->locateName('VERSION') === false) {
            @unlink($f);
            json_sortie(array('ok' => false, 'erreur' => 'archive invalide (fichier VERSION manquant)'), 400);
        }
        // Une version dont un fichier PHP ne se compile pas est refusée (ni proposée aux magasins, ni installée en ligne)
        $erreurs = array();
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $n = $zip->getNameIndex($i);
            if (substr($n, -4) !== '.php' || preg_match('#^admin/(tcpdf|dompdf)/#', $n)) { continue; }
            try { token_get_all($zip->getFromIndex($i), TOKEN_PARSE); }
            catch (Throwable $e) { $erreurs[] = "$n ligne " . $e->getLine() . ' : ' . $e->getMessage(); }
        }
        $zip->close();
        if ($erreurs) {
            @unlink($f);
            json_sortie(array('ok' => false, 'erreur' => 'erreurs de syntaxe : ' . implode(' ; ', array_slice($erreurs, 0, 5))), 400);
        }
        $info = array('version' => $version, 'fichier' => $nom, 'sha256' => hash_file('sha256', $f),
                      'taille' => filesize($f), 'publiee' => date('Y-m-d H:i:s'),
                      'notes' => isset($_SERVER['HTTP_X_MAROUF_NOTES']) ? substr(rawurldecode($_SERVER['HTTP_X_MAROUF_NOTES']), 0, 500) : '');
        file_put_contents(dossier('versions') . '/derniere.json', json_encode($info, JSON_UNESCAPED_UNICODE), LOCK_EX);

        // La copie en ligne passe aussi à la nouvelle version
        $deploye = deployer_copie_en_ligne($f);
        journal('info', "Version $version publiée" . ($deploye ? ' et installée sur la copie en ligne' : ''));
        json_sortie(array('ok' => true, 'version' => $info, 'copie_en_ligne' => $deploye));

    default:
        json_sortie(array('ok' => false, 'erreur' => 'action inconnue'), 404);
    }
} catch (Throwable $e) {
    @journal('erreur', "API $action : " . $e->getMessage());
    json_sortie(array('ok' => false, 'erreur' => $e->getMessage()), 500);
}

/**
 * Installe la version sur la copie en ligne, en gardant ses fichiers de configuration
 * et les documents déjà envoyés.
 */
function deployer_copie_en_ligne($zipFichier)
{
    $app = rtrim((string)cfg('app_dir'), '/\\');
    if ($app === '' || !is_dir($app)) { return false; }
    $proteges = array(
        'admin/includes/db_config.php', 'admin/includes/sms_config.php',
        'admin/api_magasin/config.php', 'sync/cloud/config.php', 'sync/agent_config.php',
    );
    $zip = new ZipArchive();
    if ($zip->open($zipFichier) !== true) { return false; }
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $nom = str_replace('\\', '/', $zip->getNameIndex($i));
        if ($nom === '' || substr($nom, -1) === '/' || strpos($nom, '..') !== false) { continue; }
        if (in_array($nom, $proteges, true) || strpos($nom, 'admin/temp/') === 0) { continue; }
        $dest = $app . '/' . $nom;
        if (!is_dir(dirname($dest))) { mkdir(dirname($dest), 0755, true); }
        file_put_contents($dest, $zip->getFromIndex($i), LOCK_EX);
    }
    $zip->close();
    return true;
}
