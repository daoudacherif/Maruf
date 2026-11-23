<?php 
session_start();
error_reporting(E_ALL);
include('includes/dbconnection.php');

if (empty($_SESSION['imsaid'])) {
    header('location:logout.php');
    exit;
}

$productId = isset($_GET['pid']) ? intval($_GET['pid']) : 0;

if ($productId == 0) {
    header('location:manage-product.php');
    exit;
}

$start = isset($_GET['start']) ? $_GET['start'] : date('Y-m-d', strtotime('-30 days'));
$end   = isset($_GET['end'])   ? $_GET['end']   : date('Y-m-d');

$filterType = isset($_GET['type']) ? $_GET['type'] : 'all';

$productQuery = "SELECT p.*, c.CategoryName FROM tblproducts p LEFT JOIN tblcategory c ON p.CatID = c.ID WHERE p.ID = ?";
$stmt = mysqli_prepare($con, $productQuery);
mysqli_stmt_bind_param($stmt, "i", $productId);
mysqli_stmt_execute($stmt);
$productResult = mysqli_stmt_get_result($stmt);
$product = mysqli_fetch_assoc($productResult);

if (!$product) {
    echo "<script>alert('Produit non trouvé'); window.location.href='manage-product.php';</script>";
    exit;
}

function getHistoryQuery($filterType, $start, $end, $productId) {
    $queries = [];

    // Ventes régulières — DATE() pour inclure le premier et dernier jour
    if ($filterType == 'all' || $filterType == 'vente') {
        $queries[] = "
            SELECT 
                c.CartDate as date_transaction,
                'Vente' as movement_type,
                -c.ProductQty as quantity,
                c.Price as unit_price,
                (c.ProductQty * c.Price) as total_amount,
                CONCAT('Facture #', cust.BillingNumber) as reference,
                CONCAT(cust.CustomerName, ' (', cust.ModeofPayment, ')') as details,
                c.CartDate as sort_date,
                cust.ModeofPayment as payment_mode,
                NULL as invoice_creation_date
            FROM tblcart c
            INNER JOIN tblcustomer cust ON cust.BillingNumber = c.BillingId
            WHERE c.ProductId = {$productId}
              AND c.IsCheckOut = 1
              AND DATE(c.CartDate) >= '{$start}'
              AND DATE(c.CartDate) <= '{$end}'
        ";
    }

    // Ventes à crédit — DATE() pour inclure le premier et dernier jour
    if ($filterType == 'all' || $filterType == 'vente_credit') {
        $queries[] = "
            SELECT 
                cc.CartDate as date_transaction,
                'Vente à Crédit' as movement_type,
                -cc.ProductQty as quantity,
                cc.Price as unit_price,
                (cc.ProductQty * cc.Price) as total_amount,
                CONCAT('Facture Crédit #', cc.BillingId) as reference,
                CONCAT('Échéance: ', cc.TypeEcheance) as details,
                cc.CartDate as sort_date,
                'credit' as payment_mode,
                NULL as invoice_creation_date
            FROM tblcreditcart cc
            WHERE cc.ProductId = {$productId}
              AND cc.IsCheckOut = 1
              AND DATE(cc.CartDate) >= '{$start}'
              AND DATE(cc.CartDate) <= '{$end}'
        ";
    }

    // Retours — DATE() pour inclure le premier et dernier jour
    if ($filterType == 'all' || $filterType == 'retour') {
        $queries[] = "
            SELECT 
                CAST(r.ReturnDate AS DATETIME) as date_transaction,
                'Retour' as movement_type,
                r.Quantity as quantity,
                COALESCE(r.ReturnPrice / NULLIF(r.Quantity, 0), 0) as unit_price,
                COALESCE(r.ReturnPrice, 0) as total_amount,
                CONCAT('Retour #', r.ID, ' - Facture #', r.BillingNumber) as reference,
                COALESCE(r.Reason, 'Non spécifié') as details,
                CAST(r.ReturnDate AS DATETIME) as sort_date,
                'retour' as payment_mode,
                DATE_FORMAT(cust.BillingDate, '%d/%m/%Y') as invoice_creation_date
            FROM tblreturns r
            LEFT JOIN tblcustomer cust ON cust.BillingNumber = r.BillingNumber
            WHERE r.ProductID = {$productId}
              AND DATE(r.ReturnDate) >= '{$start}'
              AND DATE(r.ReturnDate) <= '{$end}'
        ";
    }

    // Arrivages — DATE() pour inclure le premier et dernier jour
    if ($filterType == 'all' || $filterType == 'arrivage') {
        $queries[] = "
            SELECT 
                CAST(pa.ArrivalDate AS DATETIME) as date_transaction,
                'Arrivage' as movement_type,
                pa.Quantity as quantity,
                COALESCE(pa.Cost / NULLIF(pa.Quantity, 0), 0) as unit_price,
                COALESCE(pa.Cost, 0) as total_amount,
                CONCAT('Arrivage #', pa.ID, ' - BL: ', COALESCE(pa.DeliveryNote, 'N/A')) as reference,
                CONCAT('Fournisseur: ', COALESCE(s.SupplierName, 'N/A')) as details,
                CAST(pa.ArrivalDate AS DATETIME) as sort_date,
                'arrivage' as payment_mode,
                NULL as invoice_creation_date
            FROM tblproductarrivals pa
            LEFT JOIN tblsupplier s ON pa.SupplierID = s.ID
            WHERE pa.ProductID = {$productId}
              AND DATE(pa.ArrivalDate) >= '{$start}'
              AND DATE(pa.ArrivalDate) <= '{$end}'
        ";
    }

    if (empty($queries)) return null;

    return "(" . implode(") UNION ALL (", $queries) . ") ORDER BY sort_date DESC";
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8">
  <title>Historique Complet - <?= htmlspecialchars($product['ProductName']) ?></title>
  <?php include_once('includes/cs.php'); ?>
  <?php include_once('includes/responsive.php'); ?>
  <style>
    .product-info {
        background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        color: white;
        padding: 20px;
        border-radius: 8px;
        margin-bottom: 20px;
        box-shadow: 0 4px 6px rgba(0,0,0,0.1);
    }
    .product-info h3 { color: white; margin-top: 0; }
    .movement-out { color: #dc3545; font-weight: bold; }
    .movement-in  { color: #28a745; font-weight: bold; }
    .current-stock {
        font-size: 1.5em;
        font-weight: bold;
        color: #ffd700;
        text-shadow: 2px 2px 4px rgba(0,0,0,0.3);
    }
    .alert-low-stock {
        background-color: #fff3cd;
        border-color: #ffeaa7;
        color: #856404;
        padding: 10px;
        border-radius: 4px;
        margin-top: 10px;
    }
    .stat-card {
        background: white;
        padding: 20px;
        border-radius: 8px;
        box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        text-align: center;
        margin-bottom: 20px;
    }
    .stat-card h4 {
        color: #666;
        font-size: 14px;
        margin-bottom: 10px;
        text-transform: uppercase;
    }
    .stat-card .stat-value { font-size: 32px; font-weight: bold; margin: 10px 0; }
    .stat-card.sales .stat-value   { color: #dc3545; }
    .stat-card.returns .stat-value { color: #17a2b8; }
    .stat-card.revenue .stat-value { color: #28a745; }
    .stat-card.stock .stat-value   { color: #ffc107; }
    .filter-box {
        background: #f8f9fa;
        padding: 15px;
        border-radius: 8px;
        margin-bottom: 20px;
    }
    .badge-vente        { background-color: #dc3545; }
    .badge-vente-credit { background-color: #fd7e14; }
    .badge-retour       { background-color: #17a2b8; }
    .badge-arrivage     { background-color: #28a745; }
    .summary-row        { background-color: #e9ecef; font-weight: bold; }

    .retour-block {
        border: 1px solid #b2ebf2;
        border-radius: 5px;
        padding: 5px 7px;
        margin-top: 5px;
        background-color: #f0fbfc;
        text-align: left;
        font-size: 11px;
        line-height: 1.8;
    }
    .retour-block-header {
        font-weight: bold;
        color: #17a2b8;
        font-size: 12px;
        border-bottom: 1px dashed #b2ebf2;
        padding-bottom: 3px;
        margin-bottom: 3px;
    }
    .retour-qty-badge {
        display: inline-block;
        background-color: #17a2b8;
        color: white;
        border-radius: 10px;
        padding: 1px 7px;
        font-weight: bold;
        font-size: 11px;
        margin-left: 4px;
    }
    .retour-date-retour  { color: #e67e22; font-weight: bold; }
    .retour-date-facture { color: #888; font-style: italic; }
    .retour-total-line {
        margin-top: 4px;
        padding-top: 4px;
        border-top: 1px solid #b2ebf2;
        font-weight: bold;
        color: #17a2b8;
        text-align: right;
        font-size: 12px;
    }

    @media print {
      .no-print { display: none !important; }
    }
  </style>
</head>
<body>
<div class="no-print">
  <?php include_once('includes/header.php'); ?>
  <?php include_once('includes/sidebar.php'); ?>
</div>

<div id="content">
  <div id="content-header" class="no-print">
    <div id="breadcrumb">
      <a href="dashboard.php" class="tip-bottom"><i class="icon-home"></i> Accueil</a>
      <a href="manage-product.php" class="tip-bottom">Gestion Produits</a>
      <strong>Historique Complet</strong>
    </div>
    <h1>Historique Complet du Produit</h1>
  </div>

  <div class="container-fluid">

    <!-- Informations du produit -->
    <div class="row-fluid">
      <div class="span12">
        <div class="product-info">
          <div class="row-fluid">
            <div class="span6">
              <h3><i class="icon-tag"></i> <?= htmlspecialchars($product['ProductName']) ?></h3>
              <p><strong>Catégorie:</strong> <?= htmlspecialchars($product['CategoryName']) ?></p>
              <p><strong>Marque:</strong> <?= htmlspecialchars($product['BrandName']) ?></p>
              <p><strong>Modèle:</strong> <?= htmlspecialchars($product['ModelNumber']) ?></p>
            </div>
            <div class="span6">
              <p class="current-stock">
                <i class="icon-signal"></i> Stock Actuel: <?= $product['Stock'] ?> unités
              </p>
              <p><strong>Prix de Vente:</strong> <?= number_format($product['Price'], 2) ?> GNF</p>
              <p><strong>Statut:</strong>
                <span class="badge <?= $product['Status'] == 1 ? 'badge-success' : 'badge-important' ?>">
                  <?= $product['Status'] == 1 ? 'Actif' : 'Inactif' ?>
                </span>
              </p>
              <?php if ($product['Stock'] <= 5 && $product['Stock'] > 0): ?>
                <div class="alert-low-stock">
                  <i class="icon-warning-sign"></i> <strong>Attention!</strong> Stock faible
                </div>
              <?php elseif ($product['Stock'] == 0): ?>
                <div class="alert alert-danger">
                  <i class="icon-warning-sign"></i> <strong>Rupture de stock!</strong>
                </div>
              <?php endif; ?>
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- Statistiques rapides -->
    <div class="row-fluid">
      <div class="span3">
        <div class="stat-card sales">
          <h4><i class="icon-shopping-cart"></i> Total Vendu</h4>
          <?php
          $stmt = mysqli_prepare($con, "
            SELECT 
              (SELECT COALESCE(SUM(ProductQty),0) FROM tblcart WHERE ProductId=? AND IsCheckOut=1) +
              (SELECT COALESCE(SUM(ProductQty),0) FROM tblcreditcart WHERE ProductId=? AND IsCheckOut=1) as total_sold
          ");
          mysqli_stmt_bind_param($stmt, "ii", $productId, $productId);
          mysqli_stmt_execute($stmt);
          $salesData = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
          ?>
          <div class="stat-value"><?= number_format($salesData['total_sold'], 0) ?></div>
          <small>unités vendues</small>
        </div>
      </div>
      <div class="span3">
        <div class="stat-card returns">
          <h4><i class="icon-repeat"></i> Total Retourné</h4>
          <?php
          $stmt = mysqli_prepare($con, "SELECT COALESCE(SUM(Quantity),0) as total_returned FROM tblreturns WHERE ProductID=?");
          mysqli_stmt_bind_param($stmt, "i", $productId);
          mysqli_stmt_execute($stmt);
          $returnsData = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
          ?>
          <div class="stat-value"><?= number_format($returnsData['total_returned'], 0) ?></div>
          <small>unités retournées</small>
        </div>
      </div>
      <div class="span3">
        <div class="stat-card revenue">
          <h4><i class="icon-money"></i> Chiffre d'Affaires</h4>
          <?php
          $stmt = mysqli_prepare($con, "
            SELECT 
              (SELECT COALESCE(SUM(c.ProductQty * c.Price),0) FROM tblcart c WHERE c.ProductId=? AND c.IsCheckOut=1) +
              (SELECT COALESCE(SUM(cc.ProductQty * cc.Price),0) FROM tblcreditcart cc WHERE cc.ProductId=? AND cc.IsCheckOut=1) as total_revenue
          ");
          mysqli_stmt_bind_param($stmt, "ii", $productId, $productId);
          mysqli_stmt_execute($stmt);
          $revenueData = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
          ?>
          <div class="stat-value"><?= number_format($revenueData['total_revenue'], 0) ?></div>
          <small>GNF</small>
        </div>
      </div>
      <div class="span3">
        <div class="stat-card stock">
          <h4><i class="icon-inbox"></i> Ventes Nettes</h4>
          <div class="stat-value"><?= number_format($salesData['total_sold'] - $returnsData['total_returned'], 0) ?></div>
          <small>unités (vendues - retournées)</small>
        </div>
      </div>
    </div>

    <hr>

    <!-- Filtres -->
    <div class="row-fluid no-print">
      <div class="span12">
        <div class="filter-box">
          <form method="get" class="form-inline" style="margin:0;">
            <input type="hidden" name="pid" value="<?= $productId ?>">
            <div class="control-group" style="display:inline-block;margin-right:15px;">
              <label style="display:inline-block;margin-right:5px;">Du:</label>
              <input type="date" name="start" value="<?= $start ?>" class="input-medium">
            </div>
            <div class="control-group" style="display:inline-block;margin-right:15px;">
              <label style="display:inline-block;margin-right:5px;">Au:</label>
              <input type="date" name="end" value="<?= $end ?>" class="input-medium">
            </div>
            <div class="control-group" style="display:inline-block;margin-right:15px;">
              <label style="display:inline-block;margin-right:5px;">Type:</label>
              <select name="type" class="input-medium">
                <option value="all"          <?= $filterType=='all'          ? 'selected':'' ?>>Tous les mouvements</option>
                <option value="vente"        <?= $filterType=='vente'        ? 'selected':'' ?>>Ventes régulières</option>
                <option value="vente_credit" <?= $filterType=='vente_credit' ? 'selected':'' ?>>Ventes à crédit</option>
                <option value="retour"       <?= $filterType=='retour'       ? 'selected':'' ?>>Retours</option>
                <option value="arrivage"     <?= $filterType=='arrivage'     ? 'selected':'' ?>>Arrivages</option>
              </select>
            </div>
            <button type="submit" class="btn btn-primary"><i class="icon-filter"></i> Filtrer</button>
            <a href="?pid=<?= $productId ?>" class="btn"><i class="icon-refresh"></i> Réinitialiser</a>
            <button type="button" class="btn btn-success" onclick="window.print();"><i class="icon-print"></i> Imprimer</button>
          </form>
        </div>
      </div>
    </div>

    <!-- Historique détaillé -->
    <div class="row-fluid">
      <div class="span12">
        <div class="widget-box">
          <div class="widget-title">
            <span class="icon"><i class="icon-list"></i></span>
            <h5>Historique Détaillé des Mouvements (<?= date('d/m/Y', strtotime($start)) ?> au <?= date('d/m/Y', strtotime($end)) ?>)</h5>
          </div>
          <div class="widget-content nopadding">
            <table class="table table-bordered table-striped data-table">
              <thead>
                <tr>
                  <th width="12%">Date & Heure</th>
                  <th width="12%">Type</th>
                  <th width="10%">Quantité</th>
                  <th width="12%">Prix Unitaire</th>
                  <th width="12%">Montant Total</th>
                  <th width="15%">Référence</th>
                  <th width="27%">Détails</th>
                </tr>
              </thead>
              <tbody>
                <?php
                // On passe uniquement $start et $end — plus de $startDateTime/$endDateTime
                $historyQuery = getHistoryQuery($filterType, $start, $end, $productId);
                $dailyTotals  = [];

                if ($historyQuery) {
                    $result = mysqli_query($con, $historyQuery);

                    if (!$result) {
                        echo '<tr><td colspan="7" class="text-center text-danger">Erreur SQL: ' . mysqli_error($con) . '</td></tr>';
                    } elseif (mysqli_num_rows($result) > 0) {
                        $totalIn = $totalOut = $totalAmount = 0;

                        while ($row = mysqli_fetch_assoc($result)) {
                            $quantity      = floatval($row['quantity']);
                            $movement_type = $row['movement_type'];
                            $unit_price    = floatval($row['unit_price']);
                            $total         = floatval($row['total_amount']);
                            $dateOnly      = date('Y-m-d', strtotime($row['date_transaction']));

                            if (!isset($dailyTotals[$dateOnly])) {
                                $dailyTotals[$dateOnly] = [
                                    'ventes'         => 0,
                                    'ventes_credit'  => 0,
                                    'retours'        => 0,
                                    'retours_detail' => [],
                                    'arrivages'      => 0,
                                    'total'          => 0
                                ];
                            }

                            if ($movement_type == 'Vente') {
                                $dailyTotals[$dateOnly]['ventes'] += abs($quantity);
                            } elseif ($movement_type == 'Vente à Crédit') {
                                $dailyTotals[$dateOnly]['ventes_credit'] += abs($quantity);
                            } elseif ($movement_type == 'Retour') {
                                $dailyTotals[$dateOnly]['retours'] += $quantity;
                                $dailyTotals[$dateOnly]['retours_detail'][] = [
                                    'reference'           => $row['reference'],
                                    'details'             => $row['details'],
                                    'qty'                 => $quantity,
                                    'date_retour'         => date('d/m/Y', strtotime($row['date_transaction'])),
                                    'date_facture_origin' => $row['invoice_creation_date'] ?? 'N/A'
                                ];
                            } elseif ($movement_type == 'Arrivage') {
                                $dailyTotals[$dateOnly]['arrivages'] += $quantity;
                            }

                            $dailyTotals[$dateOnly]['total'] += $quantity;

                            if ($quantity < 0) {
                                $css_class        = 'movement-out';
                                $quantity_display = number_format($quantity, 2);
                                $totalOut        += abs($quantity);
                                $badge_class      = 'badge-vente';
                            } else {
                                $css_class        = 'movement-in';
                                $quantity_display = '+' . number_format($quantity, 2);
                                $totalIn         += $quantity;
                                $badge_class      = $movement_type == 'Retour' ? 'badge-retour' : 'badge-arrivage';
                            }
                            if ($movement_type == 'Vente à Crédit') $badge_class = 'badge-vente-credit';

                            $totalAmount += abs($total);
                            ?>
                            <tr>
                              <td><?= date('d/m/Y H:i', strtotime($row['date_transaction'])) ?></td>
                              <td><span class="badge <?= $badge_class ?>"><?= $movement_type ?></span></td>
                              <td class="<?= $css_class ?>" style="text-align:right;">
                                <strong><?= $quantity_display ?></strong>
                              </td>
                              <td style="text-align:right;"><?= number_format($unit_price, 2) ?></td>
                              <td style="text-align:right;"><strong><?= number_format($total, 2) ?></strong></td>
                              <td><?= htmlspecialchars($row['reference']) ?></td>
                              <td><?= htmlspecialchars($row['details']) ?></td>
                            </tr>
                            <?php
                        }
                        ?>
                        <tr class="summary-row">
                          <td colspan="2" style="text-align:right;"><strong>RÉSUMÉ:</strong></td>
                          <td style="text-align:right;">
                            <span class="movement-in">+<?= number_format($totalIn, 2) ?></span> /
                            <span class="movement-out">-<?= number_format($totalOut, 2) ?></span>
                          </td>
                          <td></td>
                          <td style="text-align:right;"><strong><?= number_format($totalAmount, 2) ?> GNF</strong></td>
                          <td colspan="2">Solde net: <strong><?= number_format($totalIn - $totalOut, 2) ?></strong> unités</td>
                        </tr>
                        <?php
                    } else {
                        echo '<tr><td colspan="7" class="text-center" style="padding:40px;">
                                <i class="icon-info-sign" style="font-size:48px;color:#ccc;"></i>
                                <p style="margin-top:10px;color:#999;">Aucun mouvement trouvé pour cette période</p>
                              </td></tr>';
                    }
                } else {
                    echo '<tr><td colspan="7" class="text-center text-danger">Erreur lors du chargement</td></tr>';
                }
                ?>
              </tbody>
            </table>
          </div>
        </div>
      </div>
    </div>

    <!-- Tableau des totaux par jour -->
    <?php if (!empty($dailyTotals)): ?>
    <div class="row-fluid" style="margin-top:20px;">
      <div class="span12">
        <div class="widget-box">
          <div class="widget-title">
            <span class="icon"><i class="icon-calendar"></i></span>
            <h5>Totaux par Jour</h5>
          </div>
          <div class="widget-content nopadding">
            <table class="table table-bordered table-striped">
              <thead>
                <tr>
                  <th width="13%">Date</th>
                  <th width="13%" class="text-center">Ventes Comptant</th>
                  <th width="13%" class="text-center">Ventes à Crédit</th>
                  <th width="13%" class="text-center">Total Ventes</th>
                  <th width="20%" class="text-center">Retours (détail par facture)</th>
                  <th width="13%" class="text-center">Arrivages</th>
                  <th width="10%" class="text-center" style="background-color:#f0f0f0;"><strong>Solde Net</strong></th>
                </tr>
              </thead>
              <tbody>
                <?php
                krsort($dailyTotals);
                $grandTotalVentes       = 0;
                $grandTotalVentesCredit = 0;
                $grandTotalRetours      = 0;
                $grandTotalArrivages    = 0;
                $grandTotalNet          = 0;

                foreach ($dailyTotals as $date => $totals):
                    $totalVentes = $totals['ventes'] + $totals['ventes_credit'];
                    $soldeNet    = $totals['total'];

                    $grandTotalVentes       += $totals['ventes'];
                    $grandTotalVentesCredit += $totals['ventes_credit'];
                    $grandTotalRetours      += $totals['retours'];
                    $grandTotalArrivages    += $totals['arrivages'];
                    $grandTotalNet          += $soldeNet;

                    $soldeClass = $soldeNet < 0 ? 'movement-out' : ($soldeNet > 0 ? 'movement-in' : '');
                ?>
                <tr>
                  <td><strong><?= date('d/m/Y', strtotime($date)) ?></strong></td>
                  <td class="text-center"><?= $totals['ventes'] > 0 ? number_format($totals['ventes'], 2) : '-' ?></td>
                  <td class="text-center"><?= $totals['ventes_credit'] > 0 ? number_format($totals['ventes_credit'], 2) : '-' ?></td>
                  <td class="text-center"><strong><?= $totalVentes > 0 ? number_format($totalVentes, 2) : '-' ?></strong></td>

                  <!-- Colonne Retours : total + détail par facture -->
                  <td>
                    <?php if ($totals['retours'] > 0): ?>
                      <?php foreach ($totals['retours_detail'] as $rd): ?>
                        <div class="retour-block">
                          <div class="retour-block-header">
                            <i class="icon-arrow-left"></i>
                            <?= htmlspecialchars($rd['reference']) ?>
                            <span class="retour-qty-badge">
                              <?= number_format($rd['qty'], 2) ?> unité<?= $rd['qty'] > 1 ? 's' : '' ?>
                            </span>
                          </div>
                          <div class="retour-date-retour">
                            <i class="icon-calendar"></i> Retourné le : <?= $rd['date_retour'] ?>
                          </div>
                          <div class="retour-date-facture">
                            <i class="icon-time"></i> Facture créée le : <?= $rd['date_facture_origin'] ?>
                          </div>
                          <?php if (!empty($rd['details']) && $rd['details'] != 'Non spécifié'): ?>
                            <div style="color:#555; margin-top:2px;">
                              <i class="icon-info-sign"></i> <?= htmlspecialchars($rd['details']) ?>
                            </div>
                          <?php endif; ?>
                        </div>
                      <?php endforeach; ?>
                      <div class="retour-total-line">
                        Total retourné : <?= number_format($totals['retours'], 2) ?> unité<?= $totals['retours'] > 1 ? 's' : '' ?>
                      </div>
                    <?php else: ?>
                      <span style="color:#ccc;">-</span>
                    <?php endif; ?>
                  </td>

                  <td class="text-center"><?= $totals['arrivages'] > 0 ? number_format($totals['arrivages'], 2) : '-' ?></td>
                  <td class="text-center <?= $soldeClass ?>" style="background-color:#f9f9f9;">
                    <strong><?= number_format($soldeNet, 2) ?></strong>
                  </td>
                </tr>
                <?php endforeach; ?>

                <!-- Total général -->
                <tr style="background-color:#e9ecef; font-weight:bold;">
                  <td><strong>TOTAL GÉNÉRAL</strong></td>
                  <td class="text-center"><?= number_format($grandTotalVentes, 2) ?></td>
                  <td class="text-center"><?= number_format($grandTotalVentesCredit, 2) ?></td>
                  <td class="text-center"><strong><?= number_format($grandTotalVentes + $grandTotalVentesCredit, 2) ?></strong></td>
                  <td class="text-center"><?= number_format($grandTotalRetours, 2) ?> unité<?= $grandTotalRetours > 1 ? 's' : '' ?></td>
                  <td class="text-center"><?= number_format($grandTotalArrivages, 2) ?></td>
                  <td class="text-center <?= $grandTotalNet < 0 ? 'movement-out' : 'movement-in' ?>" style="background-color:#ddd;">
                    <strong><?= number_format($grandTotalNet, 2) ?></strong>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>
      </div>
    </div>
    <?php endif; ?>

  </div>
</div>

<div class="no-print">
  <?php include_once('includes/footer.php'); ?>
</div>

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
    $('.data-table').dataTable({
        "order": [[ 0, "desc" ]],
        "pageLength": 50,
        "language": {
            "sProcessing":   "Traitement en cours...",
            "sSearch":       "Rechercher&nbsp;:",
            "sLengthMenu":   "Afficher _MENU_ &eacute;l&eacute;ments",
            "sInfo":         "Affichage de l'&eacute;l&eacute;ment _START_ &agrave; _END_ sur _TOTAL_ &eacute;l&eacute;ments",
            "sInfoEmpty":    "Affichage de l'&eacute;l&eacute;ment 0 &agrave; 0 sur 0 &eacute;l&eacute;ment",
            "sInfoFiltered": "(filtr&eacute; de _MAX_ &eacute;l&eacute;ments au total)",
            "sZeroRecords":  "Aucun &eacute;l&eacute;ment &agrave; afficher",
            "sEmptyTable":   "Aucune donn&eacute;e disponible dans le tableau",
            "oPaginate": {
                "sFirst":    "Premier",
                "sPrevious": "Pr&eacute;c&eacute;dent",
                "sNext":     "Suivant",
                "sLast":     "Dernier"
            }
        }
    });
});
</script>
</body>
</html>