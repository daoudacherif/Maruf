<?php
/**
 * rectify-stock.php
 * Handler AJAX pour la rectification de stock par période.
 * Supporte les quantités décimales (ex: 2.5 unités).
 */

session_start();
ini_set('display_errors', 0);
header('Content-Type: application/json; charset=utf-8');

if (empty($_SESSION['imsaid'])) {
    echo json_encode(['ok' => false, 'msg' => 'Non authentifié']); exit;
}

include('includes/dbconnection.php');

/* ── CSRF ── */
$csrf = $_POST['csrf'] ?? '';
if (empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $csrf)) {
    echo json_encode(['ok' => false, 'msg' => 'Token CSRF invalide']); exit;
}

/* ── Paramètres — floatval pour les décimaux ── */
$pid       = intval($_POST['pid']       ?? 0);
$new_stock = isset($_POST['new_stock']) ? floatval(str_replace(',', '.', $_POST['new_stock'])) : -1;
$reason    = trim($_POST['reason']      ?? '');
$date      = trim($_POST['date']        ?? '');
$dateFrom  = trim($_POST['date_from']   ?? '');
$dateTo    = trim($_POST['date_to']     ?? '');
$adminId   = intval($_SESSION['imsaid']);

/* ── Validations ── */
if ($pid <= 0)     { echo json_encode(['ok'=>false,'msg'=>'Produit invalide']); exit; }
if ($new_stock < 0){ echo json_encode(['ok'=>false,'msg'=>'Stock invalide (doit être ≥ 0)']); exit; }
if (empty($reason)){ echo json_encode(['ok'=>false,'msg'=>'Motif requis']); exit; }
if (empty($date) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
    echo json_encode(['ok'=>false,'msg'=>'Date invalide']); exit;
}

/* ── Filtres "après dateTo" (IDENTIQUES à manage-product.php) ──
   Sans date de fin : aucune reconstitution, le stock de référence est p.Stock. */
if (empty($dateTo) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
    $dateTo      = '';
    $cartAfter = $creditAfter = $retAfter = $arrAfter = " AND 1=0";
} else {
    $safeDate    = mysqli_real_escape_string($con, $dateTo);
    $cartAfter   = " AND CartDate > '$safeDate 23:59:59'";
    $creditAfter = " AND CartDate > '$safeDate 23:59:59'";
    $retAfter    = " AND ReturnDate > '$safeDate'";
    $arrAfter    = " AND ArrivalDate > '$safeDate'";
}

/* ── Stock reconstitué à dateTo ── */
$stockQ = mysqli_query($con, "
    SELECT
      p.Stock AS stock_reel,
      (
        p.Stock
        - COALESCE((SELECT SUM(Quantity)    FROM tblproductarrivals WHERE ProductID=p.ID $arrAfter),   0)
        + COALESCE((SELECT SUM(ProductQty)  FROM tblcart            WHERE ProductId=p.ID AND IsCheckOut=1 $cartAfter),   0)
        + COALESCE((SELECT SUM(ProductQty)  FROM tblcreditcart      WHERE ProductId=p.ID AND IsCheckOut=1 $creditAfter), 0)
        - COALESCE((SELECT SUM(Quantity)    FROM tblreturns          WHERE ProductID=p.ID $retAfter),   0)
      ) AS current_stock
    FROM tblproducts p
    WHERE p.ID = $pid
");

if (!$stockQ || mysqli_num_rows($stockQ) === 0) {
    echo json_encode(['ok'=>false,'msg'=>'Produit introuvable']); exit;
}

$stockRow    = mysqli_fetch_assoc($stockQ);
$stockReel   = floatval($stockRow['stock_reel']);
$stockPeriod = floatval($stockRow['current_stock']);

/* ── Calcul de l'écart en décimal ── */
// Arrondi à 2 décimales pour éviter les erreurs de virgule flottante
$diff    = round($new_stock - $stockPeriod, 2);
$absQty  = abs($diff);

if ($diff == 0) {
    echo json_encode(['ok'=>true,'nochange'=>true,'msg'=>'Aucun écart — stock déjà correct']); exit;
}

/* ── Motif complet avec période ── */
$periodLabel = '';
if (!empty($dateFrom) || !empty($dateTo)) {
    if (!empty($dateFrom)) $periodLabel .= 'Du '  .date('d/m/Y', strtotime($dateFrom)).' ';
    if (!empty($dateTo))   $periodLabel .= 'au '  .date('d/m/Y', strtotime($dateTo));
    $reason .= ' [Période : '.trim($periodLabel).']';
}

$safeReason = mysqli_real_escape_string($con, $reason);
$safeDate   = mysqli_real_escape_string($con, $date);
$movType    = $diff > 0 ? 'entree' : 'sortie';

/* ── Transaction ── */
mysqli_begin_transaction($con);

try {
    // 1. Mettre à jour p.Stock
    $newStockReel = round($stockReel + $diff, 2);
    if ($newStockReel < 0) $newStockReel = 0;

    $upd = mysqli_query($con, "UPDATE tblproducts SET Stock = $newStockReel WHERE ID = $pid");
    if (!$upd) throw new Exception('Erreur update stock : '.mysqli_error($con));

    // 2. Journal des mouvements.
    //    Si le trigger after_product_stock_update existe, il a déjà créé une ligne
    //    ("Mise à jour directe du stock") : on la complète au lieu d'en ajouter une 2e.
    $hasTrigger = false;
    $tq = mysqli_query($con, "SELECT 1 FROM information_schema.TRIGGERS
                              WHERE TRIGGER_SCHEMA = DATABASE()
                                AND TRIGGER_NAME = 'after_product_stock_update' LIMIT 1");
    if ($tq && mysqli_num_rows($tq) > 0) $hasTrigger = true;

    $movId = 0;
    if ($hasTrigger) {
        $mq = mysqli_query($con, "SELECT MAX(ID) AS id FROM tblstock_movements
                                  WHERE ProductID = $pid AND Reason = 'Mise à jour directe du stock'");
        $mr = $mq ? mysqli_fetch_assoc($mq) : null;
        $movId = intval($mr['id'] ?? 0);
    }
    if ($movId > 0) {
        $ok = mysqli_query($con, "UPDATE tblstock_movements
            SET MovementType='$movType', Quantity=$absQty, Reason='$safeReason',
                MovementDate='$safeDate 12:00:00', CreatedBy=$adminId
            WHERE ID = $movId");
        if (!$ok) throw new Exception('Erreur mouvement : '.mysqli_error($con));
    } else {
        $ok = mysqli_query($con, "INSERT INTO tblstock_movements
            (ProductID, MovementType, Quantity, Reason, MovementDate, CreatedBy)
            VALUES ($pid, '$movType', $absQty, '$safeReason', '$safeDate 12:00:00', $adminId)");
        if (!$ok) throw new Exception('Erreur insertion mouvement : '.mysqli_error($con));
        $movId = mysqli_insert_id($con);
    }

    mysqli_commit($con);

    echo json_encode([
        'ok'          => true,
        'diff'        => $diff,
        'new_stock'   => $new_stock,
        'stock_reel'  => $newStockReel,
        'movement_id' => $movId
    ]);

} catch (Exception $e) {
    mysqli_rollback($con);
    echo json_encode(['ok'=>false,'msg'=>$e->getMessage()]);
}