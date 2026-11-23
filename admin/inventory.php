<?php 
session_start();
error_reporting(E_ALL);
ini_set('display_errors', 1);
include('includes/dbconnection.php');

// Vérifier si l'admin est connecté
if (empty($_SESSION['imsaid'])) {
    header('location:logout.php');
    exit;
}

// Récupérer les filtres
$searchTerm = isset($_GET['search']) ? mysqli_real_escape_string($con, $_GET['search']) : '';
$sortParam = isset($_GET['sort']) ? $_GET['sort'] : '';

$today = date('Y-m-d');
$dateFrom = isset($_GET['date_from']) && $_GET['date_from'] !== '' ? $_GET['date_from'] : $today;
$dateTo   = isset($_GET['date_to'])   && $_GET['date_to']   !== '' ? $_GET['date_to']   : $today;

// Construire la requête de base
$whereClause = "WHERE 1=1";
if (!empty($searchTerm)) {
    $whereClause .= " AND (p.ProductName LIKE '%$searchTerm%' OR p.BrandName LIKE '%$searchTerm%' OR p.ModelNumber LIKE '%$searchTerm%')";
}

// Déterminer l'ordre de tri
$sortOrder = "current_stock ASC, p.ID DESC";
if (!empty($sortParam)) {
    switch ($sortParam) {
        case 'name_asc':     $sortOrder = "p.ProductName ASC"; break;
        case 'name_desc':    $sortOrder = "p.ProductName DESC"; break;
        case 'stock_asc':    $sortOrder = "current_stock ASC, p.ID DESC"; break;
        case 'stock_desc':   $sortOrder = "current_stock DESC, p.ID DESC"; break;
        case 'category_asc': $sortOrder = "c.CategoryName ASC, p.ProductName ASC"; break;
        case 'category_desc':$sortOrder = "c.CategoryName DESC, p.ProductName ASC"; break;
    }
}

// -------------------------------------------------------
// FILTRES SUR LA PÉRIODE — utilisation de DATE() pour
// inclure correctement le premier et le dernier jour
// -------------------------------------------------------
$cartDateFilter        = "";
$creditCartDateFilter  = "";
$returnsDateFilter     = "";
$arrivalsDateFilter    = "";

if (!empty($dateFrom) && !empty($dateTo)) {
    $cartDateFilter       = " AND DATE(CartDate) >= '$dateFrom' AND DATE(CartDate) <= '$dateTo'";
    $creditCartDateFilter = " AND DATE(CartDate) >= '$dateFrom' AND DATE(CartDate) <= '$dateTo'";
    $returnsDateFilter    = " AND DATE(ReturnDate) >= '$dateFrom' AND DATE(ReturnDate) <= '$dateTo'";
    $arrivalsDateFilter   = " AND DATE(ArrivalDate) >= '$dateFrom' AND DATE(ArrivalDate) <= '$dateTo'";
} elseif (!empty($dateFrom)) {
    $cartDateFilter       = " AND DATE(CartDate) >= '$dateFrom'";
    $creditCartDateFilter = " AND DATE(CartDate) >= '$dateFrom'";
    $returnsDateFilter    = " AND DATE(ReturnDate) >= '$dateFrom'";
    $arrivalsDateFilter   = " AND DATE(ArrivalDate) >= '$dateFrom'";
} elseif (!empty($dateTo)) {
    $cartDateFilter       = " AND DATE(CartDate) <= '$dateTo'";
    $creditCartDateFilter = " AND DATE(CartDate) <= '$dateTo'";
    $returnsDateFilter    = " AND DATE(ReturnDate) <= '$dateTo'";
    $arrivalsDateFilter   = " AND DATE(ArrivalDate) <= '$dateTo'";
}

// -------------------------------------------------------
// FILTRES APRÈS LA PÉRIODE — utilisation de DATE()
// -------------------------------------------------------
$cartAfterFilter       = "";
$creditCartAfterFilter = "";
$returnsAfterFilter    = "";
$arrivalsAfterFilter   = "";

if (!empty($dateTo)) {
    $cartAfterFilter       = " AND DATE(CartDate) > '$dateTo'";
    $creditCartAfterFilter = " AND DATE(CartDate) > '$dateTo'";
    $returnsAfterFilter    = " AND DATE(ReturnDate) > '$dateTo'";
    $arrivalsAfterFilter   = " AND DATE(ArrivalDate) > '$dateTo'";
}

// -------------------------------------------------------
// REQUÊTE PRINCIPALE
// -------------------------------------------------------
// NOTE IMPORTANTE :
//  - current_stock reste calculé sur TOUS les mouvements (peu importe le mode
//    de paiement) car le stock physique bouge quel que soit comment le client a payé.
//  - sold_qty EXCLUT désormais Orange Money et avance côté tblcart, pour rester
//    cohérent avec la définition "Ventes comptant" utilisée dans report.php.
//    tblcreditcart n'est PAS jointe à tblcustomer (désaccord de charset
//    utf8mb3/utf8mb4 entre les deux tables) ; elle est dédiée au crédit par
//    construction, donc sommée directement sans vérification supplémentaire.
$sqlAll = "
  SELECT
    p.ID           AS pid,
    p.ProductName,
    COALESCE(c.CategoryName, 'N/A') AS CategoryName,
    p.BrandName,
    p.ModelNumber,
    p.Stock        AS stock_reel,

    /* Stock reconstitué à la fin de la période (tous mouvements, tous modes de paiement) */
    (
      p.Stock
      - COALESCE((
            SELECT SUM(Quantity)
            FROM tblproductarrivals
            WHERE ProductID = p.ID $arrivalsAfterFilter
        ), 0)
      + COALESCE((
            SELECT SUM(ProductQty)
            FROM tblcart
            WHERE ProductId = p.ID AND IsCheckOut = 1 $cartAfterFilter
        ), 0)
      + COALESCE((
            SELECT SUM(ProductQty)
            FROM tblcreditcart
            WHERE ProductId = p.ID AND IsCheckOut = 1 $creditCartAfterFilter
        ), 0)
      - COALESCE((
            SELECT SUM(Quantity)
            FROM tblreturns
            WHERE ProductID = p.ID $returnsAfterFilter
        ), 0)
    ) AS current_stock,

    /* Ventes sur la période filtrée — EXCLUT Orange Money et avance côté tblcart
       (aligné sur la logique 'Ventes comptant' de report.php) */
    COALESCE((
        SELECT SUM(c.ProductQty)
        FROM tblcart c
        INNER JOIN tblcustomer cust ON cust.BillingNumber = c.BillingId
        WHERE c.ProductId = p.ID AND c.IsCheckOut = 1
          AND cust.ModeofPayment != 'advance'
          AND LOWER(cust.ModeofPayment) != 'orange_money'
          $cartDateFilter
    ), 0) + COALESCE((
        SELECT SUM(cc.ProductQty)
        FROM tblcreditcart cc
        WHERE cc.ProductId = p.ID AND cc.IsCheckOut = 1
          $creditCartDateFilter
    ), 0) AS sold_qty,

    /* Retours sur la période filtrée */
    COALESCE((
        SELECT SUM(Quantity)
        FROM tblreturns
        WHERE ProductID = p.ID $returnsDateFilter
    ), 0) AS returned_qty,

    /* Arrivages sur la période filtrée */
    COALESCE((
        SELECT SUM(Quantity)
        FROM tblproductarrivals
        WHERE ProductID = p.ID $arrivalsDateFilter
    ), 0) AS arrivals_qty,

    p.Status
  FROM tblproducts p
  LEFT JOIN tblcategory c ON c.ID = p.CatID
  $whereClause
  ORDER BY $sortOrder
";

$allResults = mysqli_query($con, $sqlAll);

if (!$allResults) {
    die("Erreur SQL : " . mysqli_error($con) . "<br><br>Requête : " . htmlspecialchars($sqlAll));
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8">
  <title>Inventaire des Articles</title>
  <?php include_once('includes/cs.php'); ?>
  <?php include_once('includes/responsive.php'); ?>
  <style>
    .stock-critical { color: #c62828; font-weight: bold; }
    .stock-low      { color: #ef6c00; font-weight: bold; }
    .stock-good     { color: #2e7d32; }

    .filter-group { display: inline-block; margin-right: 15px; margin-bottom: 10px; }
    .filter-group label { margin-right: 8px; font-weight: bold; }

    .print-header        { display: none; }
    .print-table         { display: none; }
    .print-summary-table { display: none; }

    .action-buttons { white-space: nowrap; }

    .btn-print { background-color:#5bc0de; border-color:#46b8da; color:white; margin-bottom:15px; }
    .btn-print:hover { background-color:#31b0d5; border-color:#269abc; color:white; }

    .marge-positive { color: #2e7d32; font-weight: bold; }
    .marge-negative { color: #c62828; font-weight: bold; }

    @media print {
      .no-print,
      .screen-table,
      header, #header, nav, .navbar, .nav,
      #sidebar, .sidebar,
      #content-header, #breadcrumb, .breadcrumb,
      footer, #footer, .footer,
      .widget-title, .btn, .button, .action-buttons,
      .alert,
      .dataTables_wrapper .dataTables_length,
      .dataTables_wrapper .dataTables_filter,
      .dataTables_wrapper .dataTables_info,
      .dataTables_wrapper .dataTables_paginate,
      .dataTables_wrapper .dataTables_processing,
      .pagination, .pager,
      input, select, textarea, .form-control,
      .dropdown, .modal, .tooltip, .popover {
        display: none !important;
        visibility: hidden !important;
      }

      .print-table { display: block !important; }

      body {
        margin: 0 !important; padding: 15px !important;
        background: white !important; color: black !important;
        font-family: Arial, sans-serif !important;
        font-size: 16px !important; line-height: 1.3 !important;
      }

      #content { margin:0 !important; padding:0 !important; width:100% !important; max-width:none !important; }
      .container-fluid { margin:0 !important; padding:0 !important; width:100% !important; }
      .row-fluid  { margin:0 !important; width:100% !important; }
      .span12     { width:100% !important; margin:0 !important; }
      .widget-box { border:none !important; background:transparent !important; box-shadow:none !important; margin:0 !important; }
      .widget-content { padding:0 !important; background:transparent !important; }

      .print-table table {
        width:100% !important; font-size:12px !important;
        border-collapse:collapse !important; margin:0 !important; background:white !important;
      }
      .print-table th,
      .print-table td {
        border:1px solid #000 !important; padding:5px 6px !important;
        text-align:left !important; vertical-align:top !important;
        background:white !important; color:black !important;
        font-size:12px !important; line-height:1.3 !important;
      }
      .print-table th { background:#f0f0f0 !important; font-weight:bold !important; text-align:center !important; }

      .print-header {
        display:block !important; text-align:center !important;
        margin-bottom:20px !important; border-bottom:2px solid #000 !important; padding-bottom:10px !important;
      }
      .print-header h1 { font-size:22px !important; margin:0 0 10px 0 !important; font-weight:bold !important; color:black !important; }
      .print-header p  { font-size:14px !important; margin:0 !important; color:black !important; }

      .print-summary-table { display:block !important; margin-top:20px !important; page-break-inside:avoid !important; }
      .print-summary-table h3 { font-size:16px !important; margin:0 0 10px 0 !important; font-weight:bold !important; color:black !important; }
      .print-summary-table table { width:100% !important; border-collapse:collapse !important; font-size:13px !important; }
      .print-summary-table td { border:1px solid #000 !important; padding:6px !important; background:white !important; color:black !important; }

      .print-table tr { page-break-inside: avoid !important; }

      .stock-critical, .stock-low, .stock-good { color:black !important; font-weight:bold !important; }
      .marge-positive, .marge-negative { color:black !important; font-weight:bold !important; }
      hr { display:none !important; }
    }
  </style>
</head>
<body>
<?php include_once('includes/header.php'); ?>
<?php include_once('includes/sidebar.php'); ?>

<div id="content">
  <div id="content-header" class="no-print">
    <div id="breadcrumb">
      <a href="dashboard.php" class="tip-bottom"><i class="icon-home"></i> Accueil</a>
      <strong>Voir l'Inventaire des Articles</strong>
    </div>
    <h1>Inventaire des Articles</h1>
  </div>

  <!-- En-tête impression -->
  <div class="print-header">
    <h1>INVENTAIRE DES ARTICLES</h1>
    <p>Date d'impression : <?= date('d/m/Y H:i') ?></p>
    <?php if (!empty($dateFrom) || !empty($dateTo)): ?>
      <p><strong>Période : </strong>
        <?php if (!empty($dateFrom)): ?>Du <?= date('d/m/Y', strtotime($dateFrom)) ?><?php endif; ?>
        <?php if (!empty($dateTo)): ?><?= !empty($dateFrom) ? ' au ' : 'Jusqu\'au ' ?><?= date('d/m/Y', strtotime($dateTo)) ?><?php endif; ?>
      </p>
      <p><em>Le "Stock Actuel" reflète l'état du stock à la date de fin de période.</em></p>
    <?php else: ?>
      <p><strong>Mouvements : </strong>Toutes les périodes — Stock Actuel = état en temps réel</p>
    <?php endif; ?>
  </div>

  <div class="container-fluid">
    <hr class="no-print">

    <!-- Alerte filtre actif -->
    <div class="row-fluid no-print">
      <div class="span12">
        <?php if (!empty($dateFrom) || !empty($dateTo)): ?>
          <div class="alert alert-info" style="margin-bottom:10px; padding:8px 14px;">
            <i class="icon-filter"></i>
            <strong>Filtre actif :</strong>
            <?php if (!empty($dateFrom)): ?>Du <?= date('d/m/Y', strtotime($dateFrom)) ?><?php endif; ?>
            <?php if (!empty($dateTo)): ?><?= !empty($dateFrom) ? ' au ' : 'Jusqu\'au ' ?><?= date('d/m/Y', strtotime($dateTo)) ?><?php endif; ?>
            — <em>Le Stock Actuel est recalculé à la date de fin de période.</em>
          </div>
        <?php endif; ?>

        <button onclick="window.print()" class="btn btn-print">
          <i class="icon-print"></i> Imprimer l'inventaire
        </button>
        <button onclick="resetFilters()" class="btn btn-default" style="margin-left:5px;">
          <i class="icon-refresh"></i> Réinitialiser
        </button>
      </div>
    </div>

    <!-- Filtres -->
    <div class="no-print" style="margin:10px 0; padding:10px; background:#f9f9f9; border:1px solid #ddd;">
      <form method="GET" id="filterForm">
        <div class="filter-group">
          <label><strong>Date début :</strong></label>
          <input type="date" name="date_from" class="form-control"
                 style="width:160px;" value="<?= htmlspecialchars($dateFrom) ?>">
        </div>
        <div class="filter-group">
          <label><strong>Date fin :</strong></label>
          <input type="date" name="date_to" class="form-control"
                 style="width:160px;" value="<?= htmlspecialchars($dateTo) ?>">
        </div>
        <div class="filter-group">
          <label><strong>Rechercher :</strong></label>
          <input type="text" name="search" class="form-control" placeholder="Nom, marque, modèle..."
                 style="width:200px;" value="<?= htmlspecialchars($searchTerm) ?>">
        </div>
        <div class="filter-group">
          <label><strong>Trier par :</strong></label>
          <select name="sort" class="form-control" style="width:220px;">
            <option value="">Par défaut (Stock croissant)</option>
            <option value="name_asc"      <?= ($sortParam=='name_asc')      ?'selected':'' ?>>Nom (A → Z)</option>
            <option value="name_desc"     <?= ($sortParam=='name_desc')     ?'selected':'' ?>>Nom (Z → A)</option>
            <option value="stock_asc"     <?= ($sortParam=='stock_asc')     ?'selected':'' ?>>Stock (croissant)</option>
            <option value="stock_desc"    <?= ($sortParam=='stock_desc')    ?'selected':'' ?>>Stock (décroissant)</option>
            <option value="category_asc"  <?= ($sortParam=='category_asc')  ?'selected':'' ?>>Catégorie (A → Z)</option>
            <option value="category_desc" <?= ($sortParam=='category_desc') ?'selected':'' ?>>Catégorie (Z → A)</option>
          </select>
        </div>
        <div class="filter-group">
          <button type="submit" class="btn btn-success">Appliquer</button>
        </div>
      </form>
    </div>

    <!-- Tableau ÉCRAN -->
    <div class="row-fluid screen-table">
      <div class="span12">
        <div class="widget-box">
          <div class="widget-title no-print">
            <span class="icon"><i class="icon-th"></i></span>
            <h5>Inventaire des Articles</h5>
          </div>
          <div class="widget-content nopadding">
            <table class="table table-bordered data-table">
              <thead>
                <tr>
                  <th>N°</th>
                  <th>Nom du Article</th>
                  <th>Catégorie</th>
                  <th>Arrivages<?= (!empty($dateFrom)||!empty($dateTo)) ? ' *' : '' ?></th>
                  <th>Stock Initial<?= (!empty($dateFrom)||!empty($dateTo)) ? ' *' : '' ?></th>
                  <th>Vendus<?= (!empty($dateFrom)||!empty($dateTo)) ? ' *' : '' ?></th>
                  <th>Retournés<?= (!empty($dateFrom)||!empty($dateTo)) ? ' *' : '' ?></th>
                  <th>Stock <?= (!empty($dateTo)) ? 'au '.date('d/m/Y', strtotime($dateTo)) : 'Actuel' ?></th>
                  <th class="no-print">Actions</th>
                </tr>
                <?php if (!empty($dateFrom) || !empty($dateTo)): ?>
                <tr class="no-print">
                  <th colspan="9" style="text-align:center; font-size:11px; background:#fffacd; padding:5px;">
                    <i class="icon-info-sign"></i> * Colonnes filtrées par période —
                    Le stock affiché est reconstitué à la date de fin de période
                  </th>
                </tr>
                <?php endif; ?>
              </thead>
              <tbody>
                <?php
                mysqli_data_seek($allResults, 0);
                if (mysqli_num_rows($allResults) > 0) {
                  $cnt = 1;
                  while ($row = mysqli_fetch_assoc($allResults)) {
                    $current_stock = floatval($row['current_stock']);
                    $sold          = floatval($row['sold_qty']);
                    $returned      = floatval($row['returned_qty']);
                    $arrivals      = floatval($row['arrivals_qty']);
                    $initial_stock = $current_stock + $sold - $returned - $arrivals;

                    if ($current_stock <= 0)     $stockClass = 'stock-critical';
                    elseif ($current_stock <= 5) $stockClass = 'stock-low';
                    else                         $stockClass = 'stock-good';
                    ?>
                    <tr>
                      <td><?= $cnt ?></td>
                      <td><?= htmlspecialchars($row['ProductName']) ?></td>
                      <td><?= htmlspecialchars($row['CategoryName']) ?></td>
                      <td><strong><?= number_format($arrivals, 2, ',', ' ') ?></strong></td>
                      <td><?= number_format($initial_stock, 2, ',', ' ') ?></td>
                      <td><?= number_format($sold, 2, ',', ' ') ?></td>
                      <td><?= number_format($returned, 2, ',', ' ') ?></td>
                      <td class="<?= $stockClass ?>">
                        <?= $current_stock <= 0 ? 'Épuisé' : number_format($current_stock, 2, ',', ' ') ?>
                      </td>
                      <td class="no-print">
                        <div class="action-buttons">
                          <a href="product-history.php?pid=<?= $row['pid'] ?>"
                             class="btn btn-info btn-mini tip-top" title="Voir l'historique">
                            <i class="icon-time"></i> Historique
                          </a>
                        </div>
                      </td>
                    </tr>
                    <?php $cnt++; }
                } else {
                  echo '<tr><td colspan="9" class="text-center">Aucun Article trouvé</td></tr>';
                }
                ?>
              </tbody>
            </table>
          </div>
        </div>
      </div>
    </div>

    <!-- Tableau IMPRESSION -->
    <div class="print-table">
      <table>
        <thead>
          <tr>
            <th>N°</th>
            <th>Nom du Article</th>
            <th>Catégorie</th>
            <th>Arrivages<?= (!empty($dateFrom)||!empty($dateTo)) ? ' *' : '' ?></th>
            <th>Stock Initial<?= (!empty($dateFrom)||!empty($dateTo)) ? ' *' : '' ?></th>
            <th>Vendus<?= (!empty($dateFrom)||!empty($dateTo)) ? ' *' : '' ?></th>
            <th>Retournés<?= (!empty($dateFrom)||!empty($dateTo)) ? ' *' : '' ?></th>
            <th>Stock <?= (!empty($dateTo)) ? 'au '.date('d/m/Y', strtotime($dateTo)) : 'Actuel' ?></th>
          </tr>
        </thead>
        <tbody>
          <?php
          $allResults2 = mysqli_query($con, $sqlAll);
          if ($allResults2 && mysqli_num_rows($allResults2) > 0) {
            $cnt = 1;
            while ($row = mysqli_fetch_assoc($allResults2)) {
              $current_stock = floatval($row['current_stock']);
              $sold          = floatval($row['sold_qty']);
              $returned      = floatval($row['returned_qty']);
              $arrivals      = floatval($row['arrivals_qty']);
              $initial_stock = $current_stock + $sold - $returned - $arrivals;
              ?>
              <tr>
                <td><?= $cnt++ ?></td>
                <td><?= htmlspecialchars($row['ProductName']) ?></td>
                <td><?= htmlspecialchars($row['CategoryName']) ?></td>
                <td><?= number_format($arrivals, 2, ',', ' ') ?></td>
                <td><?= number_format($initial_stock, 2, ',', ' ') ?></td>
                <td><?= number_format($sold, 2, ',', ' ') ?></td>
                <td><?= number_format($returned, 2, ',', ' ') ?></td>
                <td><?= $current_stock <= 0 ? 'Épuisé' : number_format($current_stock, 2, ',', ' ') ?></td>
              </tr>
              <?php
            }
          }
          ?>
        </tbody>
      </table>
    </div>

    <!-- RÉSUMÉ -->
    <div class="row-fluid" style="margin-top:20px;">
      <div class="span12">
        <?php
        // Stats globales (stock actuel réel)
        $statsQuery = "
          SELECT
            COUNT(*) as total_products,
            SUM(CASE WHEN Stock = 0 THEN 1 ELSE 0 END) as products_out_of_stock,
            SUM(CASE WHEN Stock <= 5 AND Stock > 0 THEN 1 ELSE 0 END) as products_low_stock,
            SUM(Stock) as total_stock_actuel,
            SUM(Stock * COALESCE(CostPrice, 0)) as valeur_stock_actuel
          FROM tblproducts WHERE Status = 1";
        if (!empty($searchTerm)) {
          $statsQuery .= " AND (ProductName LIKE '%$searchTerm%' OR BrandName LIKE '%$searchTerm%' OR ModelNumber LIKE '%$searchTerm%')";
        }
        $statsResult = mysqli_query($con, $statsQuery);
        $stats = mysqli_fetch_assoc($statsResult);

        // Ventes comptant régulières période — EXCLUT crédit, avance, Orange Money
        // (aligné sur la logique de report.php)
        $r = mysqli_fetch_assoc(mysqli_query($con, "
            SELECT
                COALESCE(SUM(c.ProductQty), 0)           AS qty,
                COALESCE(SUM(c.ProductQty * c.Price), 0) AS montant
            FROM tblcart c
            INNER JOIN tblcustomer cust ON cust.BillingNumber = c.BillingId
            WHERE c.IsCheckOut = 1
              AND cust.ModeofPayment != 'credit'
              AND cust.ModeofPayment != 'advance'
              AND LOWER(cust.ModeofPayment) != 'orange_money'
              $cartDateFilter
        "));
        $totalVentesRegulieres        = floatval($r['qty']);
        $totalVentesMontantRegulieres = floatval($r['montant']);

        // Ventes Orange Money période — isolées du "comptant", pour info
        $r = mysqli_fetch_assoc(mysqli_query($con, "
            SELECT
                COALESCE(SUM(c.ProductQty), 0)           AS qty,
                COALESCE(SUM(c.ProductQty * c.Price), 0) AS montant
            FROM tblcart c
            INNER JOIN tblcustomer cust ON cust.BillingNumber = c.BillingId
            WHERE c.IsCheckOut = 1
              AND LOWER(cust.ModeofPayment) = 'orange_money'
              $cartDateFilter
        "));
        $totalVentesOM        = floatval($r['qty']);
        $totalVentesMontantOM = floatval($r['montant']);

        // Ventes à crédit période — SANS jointure vers tblcustomer.
        // tblcreditcart est une table dédiée aux ventes à crédit par construction ;
        // une jointure BillingId/BillingNumber échouerait silencieusement à cause
        // d'un désaccord de charset (tblcreditcart=utf8mb3 vs tblcustomer=utf8mb4).
        $r = mysqli_fetch_assoc(mysqli_query($con, "
            SELECT
                COALESCE(SUM(cc.ProductQty), 0)           AS qty,
                COALESCE(SUM(cc.ProductQty * cc.Price), 0) AS montant
            FROM tblcreditcart cc
            WHERE cc.IsCheckOut = 1
              $creditCartDateFilter
        "));
        $totalVentesCredit        = floatval($r['qty']);
        $totalVentesMontantCredit = floatval($r['montant']);

        $totalVentes        = $totalVentesRegulieres + $totalVentesCredit;
        $totalVentesMontant = $totalVentesMontantRegulieres + $totalVentesMontantCredit;

        // Coût d'Achat Moyen Pondéré (CAMP)
        $campQuery = "
            SELECT COALESCE(SUM(ventes.qty * COALESCE(p.CostPrice, 0)), 0) AS cout_total_ventes
            FROM tblproducts p
            INNER JOIN (
                SELECT pid, SUM(qty) AS qty
                FROM (
                    SELECT ProductId AS pid, SUM(ProductQty) AS qty
                    FROM tblcart
                    WHERE IsCheckOut = 1 $cartDateFilter
                    GROUP BY ProductId
                    UNION ALL
                    SELECT ProductId AS pid, SUM(ProductQty) AS qty
                    FROM tblcreditcart
                    WHERE IsCheckOut = 1 $creditCartDateFilter
                    GROUP BY ProductId
                ) all_ventes
                GROUP BY pid
            ) ventes ON ventes.pid = p.ID
        ";
        $campResult      = mysqli_query($con, $campQuery);
        $coutTotalVentes = 0;
        if ($campResult) {
            $campRow         = mysqli_fetch_assoc($campResult);
            $coutTotalVentes = floatval($campRow['cout_total_ventes']);
        }

        // Marge Brute
        $margeBrute   = $totalVentesMontant - $coutTotalVentes;
        $tauxMarge    = ($totalVentesMontant > 0) ? ($margeBrute / $totalVentesMontant * 100) : 0;

        // Arrivages période
        $r = mysqli_fetch_assoc(mysqli_query($con, "
            SELECT COALESCE(SUM(Quantity),0) AS qty, COALESCE(SUM(Cost),0) AS montant
            FROM tblproductarrivals WHERE 1=1 $arrivalsDateFilter
        "));
        $totalArrivages        = floatval($r['qty']);
        $totalArrivagesMontant = floatval($r['montant']);

        // Retours période — même cascade de prix que report.php :
        // 1) ReturnPrice si renseigné, 2) prix historique tblcart, 3) tblcreditcart,
        // 4) prix catalogue en dernier recours
        $r = mysqli_fetch_assoc(mysqli_query($con, "
            SELECT
              COALESCE(SUM(r.Quantity), 0) AS qty,
              COALESCE(SUM(
                CASE
                  WHEN r.ReturnPrice IS NOT NULL AND r.ReturnPrice > 0 THEN r.ReturnPrice
                  ELSE r.Quantity * COALESCE(
                    (SELECT c.Price FROM tblcart c WHERE c.BillingId = r.BillingNumber AND c.ProductId = r.ProductID ORDER BY c.ID DESC LIMIT 1),
                    (SELECT cc.Price FROM tblcreditcart cc WHERE cc.BillingId = r.BillingNumber AND cc.ProductId = r.ProductID ORDER BY cc.ID DESC LIMIT 1),
                    (SELECT p.Price FROM tblproducts p WHERE p.ID = r.ProductID)
                  )
                END
              ), 0) AS montant
            FROM tblreturns r
            WHERE 1=1 $returnsDateFilter
        "));
        $totalRetours        = floatval($r['qty']);
        $totalRetoursMontant = floatval($r['montant']);

        // Stock reconstitué à dateTo (résumé global) — utilisation de DATE()
        if (!empty($dateTo)) {
            $r2 = mysqli_fetch_assoc(mysqli_query($con,
                "SELECT COALESCE(SUM(Quantity),0) AS qty FROM tblproductarrivals WHERE DATE(ArrivalDate) > '$dateTo'"
            ));
            $arrApres = floatval($r2['qty']);

            $r2 = mysqli_fetch_assoc(mysqli_query($con,
                "SELECT COALESCE(SUM(ProductQty),0) AS qty FROM tblcart WHERE IsCheckOut=1 AND DATE(CartDate) > '$dateTo'"
            ));
            $ventesApres = floatval($r2['qty']);

            $r2 = mysqli_fetch_assoc(mysqli_query($con,
                "SELECT COALESCE(SUM(ProductQty),0) AS qty FROM tblcreditcart WHERE IsCheckOut=1 AND DATE(CartDate) > '$dateTo'"
            ));
            $ventesApres += floatval($r2['qty']);

            $r2 = mysqli_fetch_assoc(mysqli_query($con,
                "SELECT COALESCE(SUM(Quantity),0) AS qty FROM tblreturns WHERE DATE(ReturnDate) > '$dateTo'"
            ));
            $retoursApres    = floatval($r2['qty']);
            $stockFinPeriode = floatval($stats['total_stock_actuel']) - $arrApres + $ventesApres - $retoursApres;
        } else {
            $stockFinPeriode = floatval($stats['total_stock_actuel']);
        }

        $margeClass = ($margeBrute >= 0) ? 'marge-positive' : 'marge-negative';
        ?>

        <!-- TABLEAU DE BORD ÉCRAN -->
        <div class="no-print" style="margin-top:25px;">
          <table style="width:100%; border-collapse:collapse; font-family:Arial, sans-serif; font-size:14px; border:2px solid #000;">
            <thead>
              <tr>
                <th style="background:#1a237e; color:#fff; text-align:center; padding:10px 15px; font-size:15px; letter-spacing:2px; width:60%;">
                  TABLEAU DE BORD<?= (!empty($dateFrom)||!empty($dateTo))
                    ? ' — '.(!empty($dateFrom) ? date('d/m/Y',strtotime($dateFrom)) : '')
                      .((!empty($dateFrom)&&!empty($dateTo)) ? ' au ' : '')
                      .(!empty($dateTo) ? date('d/m/Y',strtotime($dateTo)) : '')
                    : '' ?>
                </th>
                <th style="background:#1a237e; color:#fff; text-align:center; padding:10px 15px; font-size:15px; letter-spacing:2px; width:40%;">
                  MONTANT (GNF)
                </th>
              </tr>
            </thead>
            <tbody>

              <tr style="border-bottom:1px solid #bbb;">
                <td style="padding:12px 15px; font-weight:bold; letter-spacing:1px; background:#f5f5f5;">
                  VALEUR TOTALE ENTRÉES MDES :
                </td>
                <td style="padding:12px 15px; text-align:right; font-size:15px; background:#f5f5f5;">
                  <?= number_format($totalArrivagesMontant, 0, ',', ' ') ?>
                </td>
              </tr>

              <tr style="border-bottom:1px solid #ddd;">
                <td style="padding:12px 15px; font-weight:bold; letter-spacing:1px;">
                  VALORISATION SORTIES MDES / AU PRIX DE VENTE / CA :
                </td>
                <td style="padding:12px 15px; text-align:right; font-size:15px; font-weight:bold;">
                  <?= number_format($totalVentesMontant, 0, ',', ' ') ?>
                </td>
              </tr>
              <tr style="border-bottom:1px solid #eee;">
                <td style="padding:6px 15px 6px 35px; font-size:12px; color:#333;">
                  &rarr; Ventes comptant (régulières) :
                </td>
                <td style="padding:6px 15px; text-align:right; font-size:12px; color:#333;">
                  <?= number_format($totalVentesMontantRegulieres, 0, ',', ' ') ?>
                </td>
              </tr>
              <tr style="border-bottom:1px solid #eee;">
                <td style="padding:6px 15px 6px 35px; font-size:12px; color:#333;">
                  &rarr; Ventes à crédit :
                </td>
                <td style="padding:6px 15px; text-align:right; font-size:12px; color:#333;">
                  <?= number_format($totalVentesMontantCredit, 0, ',', ' ') ?>
                </td>
              </tr>
              <?php if ($totalVentesOM > 0): ?>
              <tr style="border-bottom:1px solid #eee; background:#fff3e0;">
                <td style="padding:6px 15px 6px 35px; font-size:12px; color:#ff6600;">
                  &rarr; 🟠 Ventes Orange Money (hors comptant/crédit ci-dessus) :
                </td>
                <td style="padding:6px 15px; text-align:right; font-size:12px; color:#ff6600;">
                  <?= number_format($totalVentesMontantOM, 0, ',', ' ') ?>
                </td>
              </tr>
              <?php endif; ?>
              <tr style="border-bottom:1px solid #bbb;">
                <td style="padding:6px 15px 10px 35px; font-size:12px; color:#c62828;">
                  &rarr; Retours marchandises (prix historique réel, sinon prix de vente) :
                </td>
                <td style="padding:6px 15px 10px 15px; text-align:right; font-size:12px; color:#c62828;">
                  - <?= number_format($totalRetoursMontant, 0, ',', ' ') ?>
                </td>
              </tr>

              <tr style="border-bottom:2px solid #000;">
                <td style="padding:12px 15px; font-weight:bold; letter-spacing:1px; border:2px solid #000; background:#f9f9f9;">
                  VALORISATION SORTIES MDES / AU PRIX DE CESSION :
                  <br><span style="font-size:11px; font-weight:normal; color:#555;">
                    (Coût d'achat des marchandises vendues)
                  </span>
                </td>
                <td style="padding:12px 15px; text-align:right; font-size:15px; border:2px solid #000; background:#f9f9f9;">
                  <?= number_format($coutTotalVentes, 0, ',', ' ') ?>
                </td>
              </tr>

              <tr style="border-bottom:2px solid #000; background:#fffde7;">
                <td style="padding:14px 15px; font-weight:bold; font-size:15px; letter-spacing:1px; border-bottom:2px solid #000;">
                  MARGE BRUTE SUR LE CHIFFRE D'AFFAIRE :
                </td>
                <td style="padding:14px 15px; text-align:right; font-size:20px; font-weight:bold; border-bottom:2px solid #000;" class="<?= $margeClass ?>">
                  <?= number_format($margeBrute, 0, ',', ' ') ?>
                </td>
              </tr>

              <tr style="border-bottom:2px solid #000; background:#fffde7;">
                <td style="padding:12px 15px; font-weight:bold; font-size:14px; letter-spacing:1px; border-bottom:2px solid #000;">
                  Pctage MARGE BRUTE / CA :
                </td>
                <td style="padding:12px 15px; text-align:right; font-size:20px; font-weight:bold; border-bottom:2px solid #000;" class="<?= $margeClass ?>">
                  <?= number_format($tauxMarge, 2, ',', ' ') ?> %
                </td>
              </tr>

            </tbody>
          </table>

          <div style="text-align:center; margin-top:18px; padding:12px; border:2px solid #000; background:#e8f5e9; display:inline-block; width:100%; box-sizing:border-box;">
            <span style="font-size:16px; font-weight:bold; letter-spacing:1px;">
              Valeur STOCK : &nbsp;&nbsp;
              <span style="font-size:20px; text-decoration:underline;">
                <?= number_format($stats['valeur_stock_actuel'], 0, ',', ' ') ?> GNF
              </span>
            </span>
          </div>

          <?php if ($totalVentes == 0): ?>
            <p style="color:#888; font-style:italic; margin-top:10px; font-size:12px; text-align:center;">
              Aucune vente enregistrée sur cette période.
            </p>
          <?php endif; ?>
        </div>
        <!-- FIN TABLEAU DE BORD ÉCRAN -->

        <!-- TABLEAU DE BORD IMPRESSION -->
        <div class="print-summary-table">
          <h3 style="text-align:center; letter-spacing:2px; margin-bottom:10px;">
            TABLEAU DE BORD<?= (!empty($dateFrom)||!empty($dateTo))
              ? ' — '.(!empty($dateFrom) ? date('d/m/Y',strtotime($dateFrom)) : '')
                .((!empty($dateFrom)&&!empty($dateTo)) ? ' au ' : '')
                .(!empty($dateTo) ? date('d/m/Y',strtotime($dateTo)) : '')
              : '' ?>
          </h3>
          <table>
            <tr style="background:#1a237e;">
              <td style="color:#fff; font-weight:bold; letter-spacing:2px; padding:8px 12px; width:65%;">R U B R I Q U E</td>
              <td style="color:#fff; font-weight:bold; letter-spacing:2px; padding:8px 12px; text-align:right; width:35%;">MONTANT</td>
            </tr>
            <tr>
              <td style="font-weight:bold; padding:9px 12px; letter-spacing:1px;">VALEUR TOTALE ENTRÉES MDES :</td>
              <td style="text-align:right; padding:9px 12px;"><?= number_format($totalArrivagesMontant, 0, ',', ' ') ?></td>
            </tr>
            <tr>
              <td style="font-weight:bold; padding:9px 12px; letter-spacing:1px;">VALORISATION SORTIES MDES / AU PRIX DE VENTE / CA :</td>
              <td style="text-align:right; padding:9px 12px; font-weight:bold;"><?= number_format($totalVentesMontant, 0, ',', ' ') ?></td>
            </tr>
            <tr>
              <td style="padding:5px 12px 5px 28px; font-size:11px;">&rarr; Ventes comptant (régulières) :</td>
              <td style="text-align:right; padding:5px 12px; font-size:11px;"><?= number_format($totalVentesMontantRegulieres, 0, ',', ' ') ?></td>
            </tr>
            <tr>
              <td style="padding:5px 12px 5px 28px; font-size:11px;">&rarr; Ventes à crédit :</td>
              <td style="text-align:right; padding:5px 12px; font-size:11px;"><?= number_format($totalVentesMontantCredit, 0, ',', ' ') ?></td>
            </tr>
            <?php if ($totalVentesOM > 0): ?>
            <tr>
              <td style="padding:5px 12px 5px 28px; font-size:11px; color:#ff6600;">&rarr; 🟠 Ventes Orange Money :</td>
              <td style="text-align:right; padding:5px 12px; font-size:11px; color:#ff6600;"><?= number_format($totalVentesMontantOM, 0, ',', ' ') ?></td>
            </tr>
            <?php endif; ?>
            <tr>
              <td style="padding:5px 12px 9px 28px; font-size:11px;">&rarr; Retours marchandises :</td>
              <td style="text-align:right; padding:5px 12px 9px 12px; font-size:11px;">- <?= number_format($totalRetoursMontant, 0, ',', ' ') ?></td>
            </tr>
            <tr style="border:2px solid #000;">
              <td style="font-weight:bold; padding:9px 12px; letter-spacing:1px; border:2px solid #000;">VALORISATION SORTIES MDES / AU PRIX DE CESSION :</td>
              <td style="text-align:right; padding:9px 12px; border:2px solid #000;"><?= number_format($coutTotalVentes, 0, ',', ' ') ?></td>
            </tr>
            <tr style="border-bottom:2px solid #000;">
              <td style="font-weight:bold; font-size:14px; padding:10px 12px; letter-spacing:1px; border-bottom:2px solid #000;">MARGE BRUTE SUR LE CHIFFRE D'AFFAIRE :</td>
              <td style="text-align:right; font-weight:bold; font-size:16px; padding:10px 12px; border-bottom:2px solid #000;"><?= number_format($margeBrute, 0, ',', ' ') ?></td>
            </tr>
            <tr style="border-bottom:2px solid #000;">
              <td style="font-weight:bold; padding:9px 12px; letter-spacing:1px; border-bottom:2px solid #000;">Pctage MARGE BRUTE / CA :</td>
              <td style="text-align:right; font-weight:bold; font-size:16px; padding:9px 12px; border-bottom:2px solid #000;"><?= number_format($tauxMarge, 2, ',', ' ') ?> %</td>
            </tr>
          </table>
          <p style="text-align:center; font-weight:bold; font-size:15px; margin-top:15px; text-decoration:underline;">
            Valeur STOCK : &nbsp; <?= number_format($stats['valeur_stock_actuel'], 0, ',', ' ') ?> GNF
          </p>
        </div>
        <!-- FIN TABLEAU DE BORD IMPRESSION -->

      </div>
    </div>

  </div><!-- container-fluid -->
</div><!-- content -->

<?php include_once('includes/footer.php'); ?>

<script src="js/jquery.min.js"></script>
<script src="js/jquery.ui.custom.js"></script>
<script src="js/bootstrap.min.js"></script>
<script src="js/jquery.uniform.js"></script>
<script src="js/select2.min.js"></script>
<script src="js/jquery.dataTables.min.js"></script>
<script src="js/matrix.js"></script>
<script src="js/matrix.tables.js"></script>

<script>
$(document).ready(function() {
    if ($.fn.DataTable.isDataTable('.data-table')) {
        $('.data-table').DataTable().destroy();
    }
    $('.data-table').dataTable({
        "destroy": true,
        "pageLength": 500,
        "lengthMenu": [[50, 100, 250, 500, -1], [50, 100, 250, 500, "Tous"]],
        "order": [[7, "asc"]],
        "language": {
            "url": "//cdn.datatables.net/plug-ins/1.10.24/i18n/French.json"
        }
    });
    $('.tip-top').tooltip({ placement: 'top' });
});

function resetFilters() {
    document.getElementById('filterForm').reset();
    window.location.href = window.location.pathname;
}
</script>
</body>
</html>