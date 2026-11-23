<?php
// Fonctions communes de l'API du stock magasin (compatible PHP 7.2)
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
ini_set('display_errors', '0');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$CFG = require __DIR__ . '/config.php';

// « Époque » du magasin : change quand le magasin est remis à zéro. Les téléphones effacent alors leurs anciennes données de test.
function epoque_magasin()
{
    static $e = false;
    if ($e === false) {
        try { $e = param('epoque'); } catch (Exception $x) { $e = null; }
    }
    return $e;
}

function reponse($data, $code = 200)
{
    if (is_array($data)) { $ep = epoque_magasin(); if ($ep !== null) { $data['epoque'] = $ep; } }
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
    exit;
}

// Envoie la réponse au téléphone TOUT DE SUITE, puis laisse le script continuer (envoi Drive en arrière-plan)
function reponse_puis_continuer($data)
{
    if (is_array($data)) { $ep = epoque_magasin(); if ($ep !== null) { $data['epoque'] = $ep; } }
    $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
    ignore_user_abort(true);
    http_response_code(200);
    header('Content-Length: ' . strlen($json));
    header('Connection: close');
    echo $json;
    while (ob_get_level() > 0) { @ob_end_flush(); }
    flush();
    if (function_exists('fastcgi_finish_request')) { fastcgi_finish_request(); }
    elseif (function_exists('litespeed_finish_request')) { litespeed_finish_request(); }
}

function erreur($msg, $code = 400, $extra = array())
{
    reponse(array_merge(array('ok' => false, 'erreur' => $msg), $extra), $code);
}

function db($nom)
{
    global $CFG;
    static $cx = array();
    if (!isset($cx[$nom])) {
        $c = $CFG[$nom];
        $m = new mysqli($c['host'], $c['user'], $c['pass'], $c['name']);
        $m->set_charset('utf8mb4');
        $m->query("SET time_zone = '+00:00'");
        $cx[$nom] = $m;
    }
    return $cx[$nom];
}

function vente() { return db('vente'); }
function mg()     { return db('magasin'); }

// Requête préparée : renvoie les lignes (SELECT)
function lire($db, $sql, $types = '', $p = array())
{
    $st = $db->prepare($sql);
    if ($types !== '') {
        $refs = array($types);
        foreach ($p as $k => $v) { $refs[] = &$p[$k]; }
        call_user_func_array(array($st, 'bind_param'), $refs);
    }
    $st->execute();
    $res = $st->get_result();
    $rows = array();
    if ($res) { while ($r = $res->fetch_assoc()) { $rows[] = $r; } }
    $st->close();
    return $rows;
}

// Requête préparée : INSERT / UPDATE / DELETE, renvoie id inséré et lignes touchées
function ecrire($db, $sql, $types = '', $p = array())
{
    $st = $db->prepare($sql);
    if ($types !== '') {
        $refs = array($types);
        foreach ($p as $k => $v) { $refs[] = &$p[$k]; }
        call_user_func_array(array($st, 'bind_param'), $refs);
    }
    $st->execute();
    $out = array('id' => $db->insert_id, 'n' => $st->affected_rows);
    $st->close();
    return $out;
}

function corps_json()
{
    $j = json_decode(file_get_contents('php://input'), true);
    return is_array($j) ? $j : array();
}

function entete_token()
{
    if (!empty($_SERVER['HTTP_X_TOKEN'])) { return $_SERVER['HTTP_X_TOKEN']; }
    return '';
}

// Magasinier connecté (ou erreur 401)
function utilisateur()
{
    $tok = entete_token();
    if ($tok === '') { erreur('Non connecté', 401); }
    $r = lire(mg(),
        "SELECT u.id, u.nom FROM mg_api_tokens t JOIN mg_users u ON u.id = t.user_id
         WHERE t.token_hash = ? AND t.expire_le > NOW() AND u.actif = 1",
        's', array(hash('sha256', $tok)));
    if (!$r) { erreur('Session expirée, reconnectez-vous', 401); }
    return array('id' => (int)$r[0]['id'], 'nom' => $r[0]['nom']);
}

function exiger_admin()
{
    global $CFG;
    $cle = isset($_SERVER['HTTP_X_ADMIN']) ? $_SERVER['HTTP_X_ADMIN'] : '';
    if ($cle === '' || !hash_equals($CFG['cle_admin'], $cle)) { erreur('Action réservée au patron', 403); }
}

function param($cle)
{
    $r = lire(mg(), "SELECT valeur FROM mg_parametres WHERE cle = ?", 's', array($cle));
    return $r ? $r[0]['valeur'] : null;
}

function nombre($v)
{
    return is_numeric($v) ? (float)$v : null;
}

// UUID déterministe à partir d'un texte (pour rendre une opération rejouable)
function uuid_depuis($txt)
{
    $h = md5($txt);
    return substr($h, 0, 8) . '-' . substr($h, 8, 4) . '-' . substr($h, 12, 4) . '-' . substr($h, 16, 4) . '-' . substr($h, 20, 12);
}

function uuid_valide($u)
{
    return is_string($u) && preg_match('/^[0-9a-fA-F\-]{36}$/', $u);
}
