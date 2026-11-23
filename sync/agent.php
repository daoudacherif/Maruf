<?php
/**
 * Agent de synchronisation du PC du magasin BAH - MAROUF.
 *
 * Lancé toutes les 5 minutes par le Planificateur de tâches Windows (sans fenêtre) :
 *     php.exe sync\agent.php            -> une passe complète
 *     php.exe sync\agent.php restaurer  -> remplace la base locale par la dernière sauvegarde en ligne (PC neuf)
 *
 * Sans internet : seule la sauvegarde locale quotidienne est faite, le magasin continue normalement.
 * Avec internet : SMS en attente, signatures des clients, corrections à distance, envoi des documents,
 *                 sauvegarde vers le serveur, état + erreurs, mises à jour de l'application.
 */

if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
error_reporting(E_ALL);
ini_set('display_errors', '1');
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

$CFG = require __DIR__ . '/agent_config.php';
define('RACINE', rtrim(str_replace('\\', '/', $CFG['racine']), '/'));
define('DONNEES', RACINE . '/donnees');
define('APP', rtrim(str_replace('\\', '/', $CFG['app']), '/'));
@mkdir(DONNEES . '/sauvegardes', 0750, true);
@mkdir(DONNEES . '/journaux', 0750, true);

/* ------------------------------------------------------------------ */
/*  Outils                                                              */
/* ------------------------------------------------------------------ */

function trace($msg)
{
    $ligne = date('Y-m-d H:i:s') . '  ' . $msg . "\n";
    echo $ligne;
    $f = DONNEES . '/journaux/agent.log';
    if (is_file($f) && filesize($f) > 2 * 1024 * 1024) { @rename($f, $f . '.1'); }
    file_put_contents($f, $ligne, FILE_APPEND);
}

function etat($maj = null)
{
    static $etat = null;
    $f = DONNEES . '/etat_sync.json';
    if ($etat === null) { $etat = is_file($f) ? (json_decode(file_get_contents($f), true) ?: array()) : array(); }
    if ($maj !== null) {
        $etat = array_merge($etat, $maj);
        file_put_contents($f . '.tmp', json_encode($etat, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        @rename($f . '.tmp', $f);
    }
    return $etat;
}

function version_locale()
{
    $f = APP . '/VERSION';
    return is_file($f) ? trim(file_get_contents($f)) : '0.0.0';
}

function bdd()
{
    global $CFG;
    static $db = null;
    if ($db === null) {
        $c = $CFG['db'];
        $db = new mysqli($c['host'], $c['user'], $c['pass'], $c['name'], (int)$c['port']);
        $db->set_charset('utf8mb4');
    }
    return $db;
}

/**
 * Appel signé au serveur. Retourne array(code HTTP, corps, entêtes) ; code 0 = pas de réseau.
 */
function appel($action, $corps = '', $post = false, $entetes = array(), $delai = 60, $versFichier = null, $parametres = array())
{
    global $CFG;
    $date = (string)time();
    $sig = hash_hmac('sha256', $action . "\n" . $date . "\n" . hash('sha256', $corps), $CFG['cle']);
    $h = array_merge(array('X-Marouf-Date: ' . $date, 'X-Marouf-Signature: ' . $sig, 'Expect:'), $entetes);
    $ch = curl_init($CFG['serveur'] . '?' . http_build_query(array_merge(array('action' => $action), $parametres)));
    $recus = array();
    $opts = array(
        CURLOPT_HTTPHEADER     => $h,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT        => $delai,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_HEADERFUNCTION => function ($c, $l) use (&$recus) {
            $p = explode(':', $l, 2);
            if (count($p) === 2) { $recus[strtolower(trim($p[0]))] = trim($p[1]); }
            return strlen($l);
        },
    );
    if (!empty($CFG['cainfo'])) { $opts[CURLOPT_CAINFO] = $CFG['cainfo']; }
    if ($post) { $opts[CURLOPT_POST] = true; $opts[CURLOPT_POSTFIELDS] = $corps; }
    $fh = null;
    if ($versFichier) { $fh = fopen($versFichier, 'wb'); $opts[CURLOPT_FILE] = $fh; }
    else { $opts[CURLOPT_RETURNTRANSFER] = true; }
    curl_setopt_array($ch, $opts);
    $rep = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    if ($fh) { fclose($fh); $rep = ''; }
    if ($code === 0 && $err !== '') { trace("réseau : $err"); }
    return array($code, (string)$rep, $recus);
}

function appel_json($action, $donnees = null, $delai = 60)
{
    $corps = $donnees === null ? '' : json_encode($donnees, JSON_UNESCAPED_UNICODE);
    list($code, $rep) = appel($action, $corps, $donnees !== null, $donnees !== null ? array('Content-Type: application/json') : array(), $delai);
    $j = json_decode($rep, true);
    if ($code !== 200 || !is_array($j) || empty($j['ok'])) {
        throw new RuntimeException("$action : HTTP $code " . (is_array($j) && isset($j['erreur']) ? $j['erreur'] : substr($rep, 0, 200)));
    }
    return $j;
}

/**
 * Sauvegarde complète de la base locale (structure + données + procédures + déclencheurs), compressée.
 * Le mot de passe passe par un fichier temporaire, jamais par la ligne de commande.
 */
function sauvegarder($fichier)
{
    global $CFG;
    $c = $CFG['db'];
    $opt = tempnam(sys_get_temp_dir(), 'mrf');
    file_put_contents($opt, "[client]\nuser={$c['user']}\npassword=\"" . addcslashes($c['pass'], '"\\') . "\"\nhost={$c['host']}\nport={$c['port']}\n");
    $exe = rtrim($CFG['mariadb_bin'], '/\\') . '/mariadb-dump.exe';
    $cmd = '"' . $exe . '" --defaults-extra-file="' . $opt . '" --single-transaction --routines --triggers --events'
         . ' --default-character-set=utf8mb4 --hex-blob --add-drop-table ' . escapeshellarg($c['name']);
    $p = proc_open($cmd, array(1 => array('pipe', 'w'), 2 => array('pipe', 'w')), $tubes, null, null, array('bypass_shell' => true));
    if (!is_resource($p)) { @unlink($opt); throw new RuntimeException('mariadb-dump introuvable'); }
    $gz = gzopen($fichier . '.tmp', 'wb6');
    $hash = hash_init('sha256');
    while (!feof($tubes[1])) {
        $bloc = fread($tubes[1], 262144);
        if ($bloc === false || $bloc === '') { continue; }
        gzwrite($gz, $bloc);
        // L'empreinte ignore la date de fin pour reconnaître une base inchangée
        hash_update($hash, preg_replace('/^-- Dump completed on .*$/m', '', $bloc));
    }
    gzclose($gz);
    $erreurs = stream_get_contents($tubes[2]);
    fclose($tubes[1]); fclose($tubes[2]);
    $ret = proc_close($p);
    @unlink($opt);
    if ($ret !== 0) { @unlink($fichier . '.tmp'); throw new RuntimeException('sauvegarde échouée : ' . trim($erreurs)); }
    rename($fichier . '.tmp', $fichier);
    return hash_final($hash);
}

/** Exécute un script SQL (corrections, migrations) en s'arrêtant à la première erreur. */
function executer_sql($db, $sql)
{
    $resultats = array();
    $db->multi_query($sql);
    $i = 0;
    do {
        $i++;
        if ($r = $db->store_result()) {
            $lignes = $r->fetch_all(MYSQLI_ASSOC);
            $resultats[] = "#$i : " . count($lignes) . ' ligne(s) ' . json_encode(array_slice($lignes, 0, 20), JSON_UNESCAPED_UNICODE);
            $r->free();
        } else {
            $resultats[] = "#$i : " . $db->affected_rows . ' ligne(s) modifiée(s)';
        }
    } while ($db->more_results() && $db->next_result());
    return implode("\n", $resultats);
}

/* ------------------------------------------------------------------ */
/*  Étapes                                                              */
/* ------------------------------------------------------------------ */

/** Une sauvegarde locale par jour, même sans internet ; 30 jours conservés (+ clé USB si présente). */
function sauvegarde_locale_quotidienne()
{
    $f = DONNEES . '/sauvegardes/locale_' . date('Ymd') . '.sql.gz';
    if (is_file($f)) { return; }
    sauvegarder($f);
    trace('sauvegarde locale : ' . basename($f));
    foreach (glob(DONNEES . '/sauvegardes/locale_*.sql.gz') as $v) {
        if (filemtime($v) < time() - 30 * 86400) { @unlink($v); }
    }
    // Copie sur une clé USB contenant un dossier « SAUVEGARDE_MAROUF »
    foreach (range('D', 'Z') as $l) {
        $d = $l . ':/SAUVEGARDE_MAROUF';
        if (is_dir($d) && is_writable($d)) {
            @copy($f, $d . '/' . basename($f));
            trace("copie sur clé USB $l:");
        }
    }
    etat(array('derniere_sauvegarde_locale' => date('Y-m-d H:i:s')));
}

function sms_en_attente()
{
    $con = bdd();
    require_once APP . '/admin/includes/sms_solde.php';
    $bilan = sms_outbox_envoyer($con);
    if ($bilan['envoyes'] || $bilan['echecs']) { trace("SMS : {$bilan['envoyes']} envoyé(s), {$bilan['echecs']} refusé(s), {$bilan['restants']} en attente"); }
    etat(array('sms_en_attente' => $bilan['restants']));
    return $bilan;
}

function signatures()
{
    $j = appel_json('signatures');
    if (empty($j['signatures'])) { return 0; }
    $db = bdd();
    $recues = array();
    foreach ($j['signatures'] as $s) {
        if (!preg_match('/^[a-f0-9]{64}$/', $s['token'])) { continue; }
        $table = $s['type'] === 'facture' ? 'tbl_invoice_signatures' : 'tbl_proforma_signatures';
        $st = $db->prepare("UPDATE `$table` SET signature_data = ?, signed_at = ?, ip_address = ? WHERE token = ? AND signed_at IS NULL");
        $st->bind_param('ssss', $s['signature_data'], $s['signed_at'], $s['ip_address'], $s['token']);
        $st->execute();
        if ($s['type'] === 'proforma') {
            $st = $db->prepare("UPDATE tbl_proformas p JOIN tbl_proforma_signatures s ON s.proforma_id = p.id SET p.status = 'accepted' WHERE s.token = ?");
            $st->bind_param('s', $s['token']);
            $st->execute();
        }
        $recues[] = array('type' => $s['type'], 'token' => $s['token']);
    }
    appel_json('signatures_ok', array('recues' => $recues));
    trace(count($recues) . ' signature(s) client reçue(s)');
    return count($recues);
}

function corrections()
{
    $j = appel_json('corrections');
    if (empty($j['corrections'])) { return 0; }
    // Sauvegarde de sécurité avant toute correction
    $secu = DONNEES . '/sauvegardes/avant_correction_' . date('Ymd_His') . '.sql.gz';
    sauvegarder($secu);
    $db = bdd();
    foreach ($j['corrections'] as $c) {
        $ok = true;
        try {
            if (($c['type'] ?? 'sql') === 'restauration') {
                // Ordre donné depuis le tableau de bord : remettre la base dans l'état d'une sauvegarde
                $f = DONNEES . '/sauvegardes/restauration_' . date('Ymd_His') . '.sql.gz';
                list($code) = appel('telecharger_sauvegarde', '', false, array(), 900, $f, array('fichier' => $c['fichier']));
                if ($code !== 200 || filesize($f) < 100) { @unlink($f); throw new RuntimeException("sauvegarde {$c['fichier']} introuvable (HTTP $code)"); }
                importer_local($f);
                $msg = "Base du magasin restaurée depuis {$c['fichier']}.";
            } else {
                $db->begin_transaction();
                $msg = executer_sql($db, $c['requetes']);
                $db->commit();
            }
        } catch (Throwable $e) {
            try { $db->rollback(); } catch (Throwable $e2) {}
            $ok = false;
            $msg = 'Erreur : ' . $e->getMessage() . "\n(sauvegarde de sécurité : " . basename($secu) . ')';
        }
        appel_json('correction_resultat', array('id' => (int)$c['id'], 'ok' => $ok, 'message' => $msg));
        trace("correction #{$c['id']} « {$c['note']} » : " . ($ok ? 'appliquée' : 'ÉCHEC'));
    }
    return count($j['corrections']);
}

/** Envoie les factures/proformas générées depuis la dernière fois (pour les liens WhatsApp). */
function documents()
{
    $deja = etat()['documents_envoyes'] ?? array();
    $lot = array(); $taille = 0; $n = 0;
    foreach (glob(APP . '/admin/temp/{Facture,Proforma}_*.html', GLOB_BRACE) as $f) {
        $nom = basename($f);
        $empreinte = filemtime($f) . '-' . filesize($f);
        if (isset($deja[$nom]) && $deja[$nom] === $empreinte) { continue; }
        $lot[] = array('nom' => $nom, 'contenu' => base64_encode(file_get_contents($f)), '_e' => $empreinte);
        $taille += filesize($f);
        if (count($lot) >= 40 || $taille > 4 * 1024 * 1024) { $n += envoyer_lot($lot, $deja); $lot = array(); $taille = 0; }
    }
    if ($lot) { $n += envoyer_lot($lot, $deja); }
    if ($n) { trace("$n document(s) envoyé(s)"); }
    return $n;
}

function envoyer_lot($lot, &$deja)
{
    $envoi = array_map(function ($d) { return array('nom' => $d['nom'], 'contenu' => $d['contenu']); }, $lot);
    $j = appel_json('documents', array('fichiers' => $envoi), 120);
    $recus = array_flip($j['recus']);
    foreach ($lot as $d) { if (isset($recus[$d['nom']])) { $deja[$d['nom']] = $d['_e']; } }
    etat(array('documents_envoyes' => $deja));
    return count($j['recus']);
}

/** Envoie une sauvegarde si la base a changé (ou au moins une fois par jour). */
function sauvegarde_serveur($forcer = false)
{
    $f = DONNEES . '/sauvegardes/envoi.sql.gz';
    $empreinte = sauvegarder($f);
    $e = etat();
    $recente = isset($e['derniere_sauvegarde_envoyee']) && strtotime($e['derniere_sauvegarde_envoyee']) > time() - 86400;
    if (!$forcer && $recente && ($e['empreinte_envoyee'] ?? '') === $empreinte) { return false; }
    $info = json_encode(array('version' => version_locale(), 'machine' => php_uname('n')));
    list($code, $rep) = appel('sauvegarde', file_get_contents($f), true,
                              array('Content-Type: application/gzip', 'X-Marouf-Info: ' . $info), 600);
    $j = json_decode($rep, true);
    if ($code !== 200 || empty($j['ok'])) {
        throw new RuntimeException('envoi de la sauvegarde : HTTP ' . $code . ' ' . ($j['erreur'] ?? substr($rep, 0, 200)));
    }
    etat(array('derniere_sauvegarde_envoyee' => date('Y-m-d H:i:s'), 'empreinte_envoyee' => $empreinte));
    trace('sauvegarde envoyée au serveur (' . round(filesize($f) / 1024) . ' Ko)');
    return true;
}

/** Nouvelles lignes des journaux d'erreurs depuis le dernier envoi. */
function nouvelles_erreurs()
{
    global $CFG;
    $e = etat();
    $pos = $e['positions_journaux'] ?? array();
    $texte = '';
    foreach ((array)($CFG['journaux'] ?? array()) as $f) {
        if (!is_file($f)) { continue; }
        $t = filesize($f);
        $p = isset($pos[$f]) && $pos[$f] <= $t ? $pos[$f] : max(0, $t - 20000);
        if ($t > $p) {
            $h = fopen($f, 'rb'); fseek($h, max($p, $t - 100000));
            $texte .= '== ' . basename($f) . " ==\n" . fread($h, 100000) . "\n";
            fclose($h);
        }
        $pos[$f] = $t;
    }
    return array($texte, $pos);
}

function envoyer_etat($evenements)
{
    list($erreurs, $pos) = nouvelles_erreurs();
    $db = bdd();
    $tailleBdd = (int)$db->query("SELECT COALESCE(SUM(data_length + index_length), 0) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()")->fetch_row()[0];
    $e = etat();
    $etat = array(
        'version' => version_locale(),
        'windows' => php_uname('s') . ' ' . php_uname('r') . ' (build ' . php_uname('v') . ')',
        'machine' => php_uname('n'),
        'disque_libre' => @disk_free_space(RACINE),
        'taille_bdd' => $tailleBdd,
        'sms_en_attente' => $e['sms_en_attente'] ?? null,
        'derniere_sauvegarde_locale' => $e['derniere_sauvegarde_locale'] ?? null,
        'heure_pc' => date('Y-m-d H:i:s'),
    );
    appel_json('etat', array('etat' => $etat, 'erreurs' => $erreurs, 'evenements' => $evenements));
    etat(array('positions_journaux' => $pos));
}

/* ------------------------------------------------------------------ */
/*  Mises à jour de l'application                                       */
/* ------------------------------------------------------------------ */

function lien_app_vers($cible)
{
    // « app » est une jonction Windows vers releases\<version> : bascule quasi instantanée
    $app = str_replace('/', '\\', APP);
    $cible = str_replace('/', '\\', $cible);
    if (is_dir($app) || is_link($app)) { exec('cmd /c rmdir "' . $app . '"', $o, $r); }
    exec('cmd /c mklink /J "' . $app . '" "' . $cible . '"', $o, $r);
    if ($r !== 0) { throw new RuntimeException('impossible de créer la jonction app'); }
}

function app_repond()
{
    global $CFG;
    $ch = curl_init(rtrim($CFG['url_locale'], '/') . '/admin/login.php');
    curl_setopt_array($ch, array(CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20));
    $rep = (string)curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return $code === 200 && stripos($rep, 'Fatal error') === false && stripos($rep, 'Parse error') === false;
}

function appliquer_migrations($dossierVersion)
{
    $db = bdd();
    $db->query("CREATE TABLE IF NOT EXISTS marouf_migrations (nom VARCHAR(190) PRIMARY KEY, appliquee DATETIME NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $faites = array_column($db->query("SELECT nom FROM marouf_migrations")->fetch_all(MYSQLI_ASSOC), 'nom');
    $liste = glob($dossierVersion . '/migrations/*.sql');
    sort($liste);
    foreach ($liste as $f) {
        $nom = basename($f);
        if (in_array($nom, $faites, true)) { continue; }
        executer_sql($db, file_get_contents($f));
        $st = $db->prepare("INSERT INTO marouf_migrations (nom, appliquee) VALUES (?, NOW())");
        $st->bind_param('s', $nom);
        $st->execute();
        trace("migration appliquée : $nom");
    }
}

/**
 * Vérifie la syntaxe de tous les fichiers PHP d'une version (hors bibliothèques PDF tierces).
 * Une version qui ne se compile pas n'est jamais installée.
 */
function verifier_syntaxe($dossier)
{
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dossier, FilesystemIterator::SKIP_DOTS));
    $erreurs = array();
    foreach ($it as $f) {
        $chemin = str_replace('\\', '/', $f->getPathname());
        if (substr($chemin, -4) !== '.php' || preg_match('#/admin/(tcpdf|dompdf)/#', $chemin)) { continue; }
        try { token_get_all(file_get_contents($chemin), TOKEN_PARSE); }
        catch (Throwable $e) { $erreurs[] = substr($chemin, strlen($dossier) + 1) . ' ligne ' . $e->getLine() . ' : ' . $e->getMessage(); }
    }
    if ($erreurs) { throw new RuntimeException("erreur de syntaxe : " . implode(' ; ', array_slice($erreurs, 0, 5))); }
}

function mise_a_jour()
{
    $j = appel_json('mise_a_jour');
    $v = $j['version'];
    $locale = version_locale();
    if (!$v || version_compare($v['version'], $locale) <= 0) { return null; }
    // Version déjà refusée (cassée) : on ne la retélécharge pas toutes les 5 minutes
    if ((etat()['version_refusee'] ?? '') === $v['version'] . '|' . $v['sha256']) { return null; }
    if (!preg_match('/^\d+\.\d+\.\d+$/', $v['version'])) { return null; }

    trace("mise à jour disponible : $locale -> {$v['version']}");
    $zip = DONNEES . '/telechargement.zip';
    list($code) = appel('telecharger_version', '', false, array(), 900, $zip);
    if ($code !== 200 || hash_file('sha256', $zip) !== $v['sha256']) {
        @unlink($zip);
        throw new RuntimeException('téléchargement de la mise à jour invalide');
    }

    $releases = RACINE . '/releases';
    $nouveau = $releases . '/' . $v['version'];
    $ancien = realpath(APP);
    if (is_dir($nouveau)) { exec('cmd /c rmdir /s /q "' . str_replace('/', '\\', $nouveau) . '"'); }
    $za = new ZipArchive();
    if ($za->open($zip) !== true || !$za->extractTo($nouveau)) { throw new RuntimeException('archive illisible'); }
    $za->close();
    @unlink($zip);
    try {
        verifier_syntaxe($nouveau);
    } catch (Throwable $e) {
        exec('cmd /c rmdir /s /q "' . str_replace('/', '\\', $nouveau) . '"');
        etat(array('version_refusee' => $v['version'] . '|' . $v['sha256']));
        throw new RuntimeException("version {$v['version']} refusée, " . $e->getMessage());
    }

    // On garde la configuration et les documents du magasin
    foreach (array('admin/includes/db_config.php', 'admin/includes/sms_config.php', 'admin/api_magasin/config.php', 'sync/agent_config.php') as $c) {
        if (is_file($ancien . '/' . $c)) { @mkdir(dirname($nouveau . '/' . $c), 0750, true); copy($ancien . '/' . $c, $nouveau . '/' . $c); }
    }
    @mkdir($nouveau . '/admin/temp', 0750, true);
    foreach (glob($ancien . '/admin/temp/*.html') as $d) { $c = $nouveau . '/admin/temp/' . basename($d); copy($d, $c); touch($c, filemtime($d)); }

    // Sauvegarde, migrations, bascule, contrôle ; retour arrière automatique si l'application ne répond plus
    sauvegarder(DONNEES . '/sauvegardes/avant_maj_' . $v['version'] . '_' . date('Ymd_His') . '.sql.gz');
    try {
        appliquer_migrations($nouveau);
        lien_app_vers($nouveau);
        if (!app_repond()) { throw new RuntimeException("la nouvelle version ne répond pas"); }
    } catch (Throwable $e) {
        lien_app_vers($ancien);
        trace('mise à jour annulée, retour à ' . basename($ancien) . ' : ' . $e->getMessage());
        etat(array('version_refusee' => $v['version'] . '|' . $v['sha256']));
        throw new RuntimeException("mise à jour {$v['version']} annulée : " . $e->getMessage());
    }
    trace("mise à jour installée : {$v['version']}");

    // On garde les 3 dernières versions
    $toutes = glob($releases . '/*', GLOB_ONLYDIR);
    usort($toutes, function ($a, $b) { return version_compare(basename($b), basename($a)); });
    foreach (array_slice($toutes, 3) as $vieille) {
        if (realpath($vieille) !== realpath(APP)) { exec('cmd /c rmdir /s /q "' . str_replace('/', '\\', $vieille) . '"'); }
    }
    return $v['version'];
}

/* ------------------------------------------------------------------ */
/*  Restauration (PC neuf)                                              */
/* ------------------------------------------------------------------ */

/** PC neuf : récupère la dernière sauvegarde du serveur. */
function restaurer()
{
    $f = DONNEES . '/sauvegardes/restauration_' . date('Ymd_His') . '.sql.gz';
    list($code) = appel('derniere_sauvegarde', '', false, array(), 900, $f);
    if ($code !== 200 || filesize($f) < 100) { @unlink($f); throw new RuntimeException("aucune sauvegarde récupérée (HTTP $code)"); }
    importer_local($f);
}

/** Remplace la base locale par le contenu d'une sauvegarde .sql.gz (après une sauvegarde de sécurité). */
function importer_local($f)
{
    global $CFG;
    sauvegarder(DONNEES . '/sauvegardes/avant_restauration_' . date('Ymd_His') . '.sql.gz');
    $c = $CFG['db'];
    $opt = tempnam(sys_get_temp_dir(), 'mrf');
    file_put_contents($opt, "[client]\nuser={$c['user']}\npassword=\"" . addcslashes($c['pass'], '"\\') . "\"\nhost={$c['host']}\nport={$c['port']}\n");
    $cmd = '"' . rtrim($CFG['mariadb_bin'], '/\\') . '/mariadb.exe" --defaults-extra-file="' . $opt . '" --default-character-set=utf8mb4 ' . escapeshellarg($c['name']);
    $p = proc_open($cmd, array(0 => array('pipe', 'r'), 2 => array('pipe', 'w')), $tubes, null, null, array('bypass_shell' => true));
    // Ligne par ligne, en retirant les DEFINER : les objets appartiendront au compte qui restaure
    $gz = gzopen($f, 'rb');
    while (($ligne = gzgets($gz)) !== false) {
        if (stripos($ligne, 'DEFINER') !== false) { $ligne = preg_replace('/DEFINER\s*=\s*`[^`]*`@`[^`]*`/i', '', $ligne); }
        if (@fwrite($tubes[0], $ligne) === false) { break; }
    }
    gzclose($gz);
    fclose($tubes[0]);
    $err = stream_get_contents($tubes[2]);
    $ret = proc_close($p);
    @unlink($opt);
    if ($ret !== 0) { throw new RuntimeException('restauration échouée : ' . trim($err)); }
    trace('base restaurée depuis ' . basename($f));
    etat(array('empreinte_envoyee' => ''));   // la prochaine synchro renverra ce nouvel état au serveur
}

/* ------------------------------------------------------------------ */
/*  Programme principal                                                 */
/* ------------------------------------------------------------------ */

$verrou = fopen(DONNEES . '/agent.lock', 'c');
if (!flock($verrou, LOCK_EX | LOCK_NB)) { exit(0); }   // une passe est déjà en cours

if (($argv[1] ?? '') === 'restaurer') {
    try { restaurer(); exit(0); } catch (Throwable $e) { trace('ERREUR ' . $e->getMessage()); exit(1); }
}
// Secours sans serveur : fichier téléchargé depuis Google Drive
if (($argv[1] ?? '') === 'restaurer-fichier') {
    try {
        $f = $argv[2] ?? '';
        if (!is_file($f) || substr($f, -7) !== '.sql.gz') { throw new RuntimeException('indiquez le chemin du fichier .sql.gz'); }
        importer_local($f);
        exit(0);
    } catch (Throwable $e) { trace('ERREUR ' . $e->getMessage()); exit(1); }
}

$evenements = array();
$etape = function ($nom, $fn) use (&$evenements) {
    try { return $fn(); }
    catch (Throwable $e) {
        trace("ERREUR $nom : " . $e->getMessage());
        $evenements[] = "Erreur $nom : " . $e->getMessage();
        return null;
    }
};

$etape('sauvegarde locale', 'sauvegarde_locale_quotidienne');

list($code) = appel('ping', '', false, array(), 15);
if ($code !== 200) {
    etat(array('en_ligne' => false, 'derniere_tentative' => date('Y-m-d H:i:s')));
    exit(0);   // pas de connexion : le magasin continue, on réessaiera dans 5 minutes
}
etat(array('en_ligne' => true, 'dernier_contact' => date('Y-m-d H:i:s')));

$etape('SMS en attente', 'sms_en_attente');
$etape('signatures', 'signatures');
$nCorr = $etape('corrections', 'corrections');
$etape('documents', 'documents');
$etape('sauvegarde serveur', function () use ($nCorr) { return sauvegarde_serveur($nCorr > 0); });
$maj = $etape('mise à jour', 'mise_a_jour');
if ($maj) { $evenements[] = "Mise à jour $maj installée"; $etape('sauvegarde serveur', function () { return sauvegarde_serveur(true); }); }
$etape('état', function () use ($evenements) { envoyer_etat($evenements); });
etat(array('derniere_synchro' => date('Y-m-d H:i:s')));
