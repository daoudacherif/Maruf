<?php
session_start();
error_reporting(0);
include('includes/dbconnection.php');

// Vérifier si l'admin est connecté
if (strlen($_SESSION['imsaid'] == 0)) {
  header('location:logout.php');
  exit;
}

// ==========================
// API AUTOCOMPLETE AJAX
// ==========================
if (isset($_GET['action']) && $_GET['action'] === 'autocomplete') {
  header('Content-Type: application/json');
  $term = mysqli_real_escape_string($con, $_GET['term']);
  $sql = "SELECT DISTINCT CustomerName, CustomerContact 
          FROM tblcustomer_master 
          WHERE CustomerName LIKE '%$term%' OR CustomerContact LIKE '%$term%'
          ORDER BY CustomerName ASC 
          LIMIT 15";
  $result = mysqli_query($con, $sql);
  $suggestions = array();
  while ($row = mysqli_fetch_assoc($result)) {
    $suggestions[] = array(
      'label' => $row['CustomerName'] . ' (' . $row['CustomerContact'] . ')',
      'value' => $row['CustomerName']
    );
  }
  echo json_encode($suggestions);
  exit;
}

// ==========================
// 1) Filtres
// ==========================
$searchTerm = '';
$whereClause = 'WHERE 1=1';
if (isset($_GET['searchTerm']) && !empty($_GET['searchTerm'])) {
  $searchTerm = mysqli_real_escape_string($con, $_GET['searchTerm']);
  $whereClause .= " AND (cm.CustomerName LIKE '%$searchTerm%' OR cm.CustomerContact LIKE '%$searchTerm%')";
}

$dateFrom = isset($_GET['date_from']) && $_GET['date_from'] !== '' ? $_GET['date_from'] : '';
$dateTo   = isset($_GET['date_to'])   && $_GET['date_to']   !== '' ? $_GET['date_to']   : '';
$hasPeriod = !empty($dateFrom) || !empty($dateTo);

// Construction des bornes de dates
// IMPORTANT : "Facturé", "Payé" et "Dette restante" sont TOUS calculés sur les
// factures dont la date d'émission (BillingDate) tombe dans la période choisie.
// "Payé" = ce qui a déjà été réglé sur CES factures (colonne tblcustomer.Paid,
// tenue à jour en temps réel), pas seulement les paiements encaissés pendant
// la période elle-même. Ainsi on a toujours : Facturé - Payé = Dette restante.
// "Encaissé (cash)" reste calculé sur PaymentDate à titre d'indicateur de
// trésorerie séparé, mais n'entre plus dans le calcul de la dette.
if (!empty($dateFrom) && !empty($dateTo)) {
  $dateStart = "$dateFrom 00:00:00";
  $dateEnd   = "$dateTo 23:59:59";
  $filterFactures  = "AND tc.BillingDate  BETWEEN '$dateStart' AND '$dateEnd'";
  $filterAvances   = "AND ca.ProcessedDate BETWEEN '$dateStart' AND '$dateEnd'";
  $filterPayments  = "AND p.PaymentDate   BETWEEN '$dateStart' AND '$dateEnd'";
} elseif (!empty($dateFrom)) {
  $dateStart = "$dateFrom 00:00:00";
  $dateEnd   = null;
  $filterFactures  = "AND tc.BillingDate  >= '$dateStart'";
  $filterAvances   = "AND ca.ProcessedDate >= '$dateStart'";
  $filterPayments  = "AND p.PaymentDate   >= '$dateStart'";
} elseif (!empty($dateTo)) {
  $dateStart = null;
  $dateEnd   = "$dateTo 23:59:59";
  $filterFactures  = "AND tc.BillingDate  <= '$dateEnd'";
  $filterAvances   = "AND ca.ProcessedDate <= '$dateEnd'";
  $filterPayments  = "AND p.PaymentDate   <= '$dateEnd'";
} else {
  $filterFactures  = '';
  $filterAvances   = '';
  $filterPayments  = '';
}

// ==========================
// 2) Requête principale
// ==========================
if ($hasPeriod) {
  /*
   * LOGIQUE CORRIGÉE :
   * ==================
   * - totalBilled = SUM(tblcustomer.FinalAmount) des factures dont BillingDate
   *                  tombe dans la période (factures ÉMISES pendant la période).
   * - totalPaid   = SUM(tblcustomer.Paid) de CES MÊMES factures.
   *                  C'est ce qui a déjà été réglé dessus, à la date d'aujourd'hui,
   *                  peu importe quand le règlement a eu lieu.
   * - totalDue    = SUM(tblcustomer.Dues) de CES MÊMES factures.
   *                  => totalBilled = totalPaid + totalDue, TOUJOURS cohérent.
   * - totalEncaisseCash = SUM(tblpayments.PaymentAmount) réellement reçus
   *                  pendant la période (basé sur PaymentDate), avances exclues.
   *                  Indicateur de trésorerie, séparé de la dette.
   * - totalDueMaster = solde global actuel du client (toutes périodes, hors filtre).
   */

  $sql = "
    SELECT
      cm.id,
      cm.CustomerName,
      cm.CustomerContact                             AS MobileNumber,
      cm.TotalDues                                   AS totalDueMaster,
      cm.AdvanceBalance                              AS advanceMaster,

      /* Facturé sur la période (factures émises dans la période) */
      COALESCE((
        SELECT SUM(tc.FinalAmount)
        FROM tblcustomer tc
        WHERE tc.customer_master_id = cm.id
          $filterFactures
      ), 0) AS totalBilled,

      /* Payé sur CES factures de la période (colonne Paid, à jour) */
      COALESCE((
        SELECT SUM(tc.Paid)
        FROM tblcustomer tc
        WHERE tc.customer_master_id = cm.id
          $filterFactures
      ), 0) AS totalPaid,

      /* Dette restante sur CES factures de la période (colonne Dues, à jour) */
      COALESCE((
        SELECT SUM(tc.Dues)
        FROM tblcustomer tc
        WHERE tc.customer_master_id = cm.id
          $filterFactures
      ), 0) AS totalDue,

      /* Indicateur trésorerie : cash réellement encaissé dans la période */
      COALESCE((
        SELECT SUM(p.PaymentAmount)
        FROM tblpayments p
        INNER JOIN tblcustomer tc ON tc.ID = p.CustomerID
        WHERE tc.customer_master_id = cm.id
          AND p.BillingNumber NOT LIKE 'AVANCE%'
          $filterPayments
      ), 0) AS totalEncaisseCash,

      /* Avances reçues (dépôts) sur la période */
      COALESCE((
        SELECT SUM(ca.Amount)
        FROM tbl_customer_advances ca
        WHERE ca.CustomerMasterID = cm.id
          AND ca.AdvanceType = 'deposit'
          AND ca.Status = 'active'
          $filterAvances
      ), 0) AS totalAdvanceIn,

      /* Avances utilisées/remboursées sur la période */
      COALESCE((
        SELECT SUM(ABS(ca.Amount))
        FROM tbl_customer_advances ca
        WHERE ca.CustomerMasterID = cm.id
          AND ca.AdvanceType IN ('usage','refund')
          AND ca.Status = 'active'
          $filterAvances
      ), 0) AS totalAdvanceOut

    FROM tblcustomer_master cm
    $whereClause
    ORDER BY cm.CustomerName ASC
  ";

} else {
  /* Mode global : lecture des colonnes agrégées du master (rapide) */
  $sql = "
    SELECT
      cm.id,
      cm.CustomerName,
      cm.CustomerContact       AS MobileNumber,
      cm.TotalPurchases        AS totalBilled,
      cm.TotalDues             AS totalDueMaster,
      cm.AdvanceBalance        AS advanceMaster,
      (cm.TotalPurchases - cm.TotalDues) AS totalPaid,
      cm.TotalDues             AS totalDue,
      0                        AS totalEncaisseCash,
      0                        AS totalAdvanceIn,
      0                        AS totalAdvanceOut
    FROM tblcustomer_master cm
    $whereClause
    ORDER BY cm.CustomerName ASC
  ";
}

$res = mysqli_query($con, $sql);
?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <title>Compte Client</title>
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <?php include_once('includes/cs.php'); ?>
  <?php include_once('includes/responsive.php'); ?>
  <link rel="stylesheet" href="https://code.jquery.com/ui/1.13.2/themes/base/jquery-ui.css">
  <style>
    .advance-positive { color: #28a745; font-weight: bold; }
    .advance-zero     { color: #6c757d; }
    .due-negative     { color: #dc3545; font-weight: bold; }

    .summary-box {
      background: #f8f9fa; padding: 15px 20px; border-radius: 5px;
      margin-bottom: 20px; border-left: 4px solid #007bff;
    }
    .summary-box h4 { margin-top: 0; color: #007bff; }
    .summary-item   { display: inline-block; margin-right: 25px; margin-bottom: 10px; }
    .summary-label  { font-weight: bold; color: #555; display: block; font-size:12px; }
    .summary-value  { font-size: 1.15em; color: #333; }

    .filter-bar {
      background: #f9f9f9; border: 1px solid #ddd; border-radius: 4px;
      padding: 12px 15px; margin-bottom: 15px;
    }
    .filter-bar .filter-group {
      display: inline-block; margin-right: 15px; margin-bottom: 8px; vertical-align: middle;
    }
    .filter-bar label { font-weight: bold; margin-right: 5px; font-size:13px; }
    .filter-bar input[type=date] { width: 150px; }

    .badge-period {
      display: inline-block; background: #fff3cd; border: 1px solid #ffc107;
      border-radius: 4px; padding: 5px 12px; font-size: 13px;
      margin-bottom: 10px; color: #856404;
    }
    .col-period { background: #fffde7 !important; }

    .btn-print { background-color:#5bc0de; border-color:#46b8da; color:white; }
    .btn-print:hover { background-color:#31b0d5; color:white; }

    .info-calcul {
      background: #e8f4f8; border: 1px solid #bee5eb; border-radius: 4px;
      padding: 8px 14px; font-size: 12px; color: #0c5460; margin-bottom: 10px;
    }
    .info-calcul i { margin-right: 5px; }

    .print-table  { display: none; }
    .print-header { display: none; }

    @media print {
      .no-print,
      .screen-table,
      header, #header, nav, .navbar, .nav,
      #sidebar, .sidebar,
      #content-header, #breadcrumb, .breadcrumb,
      footer, #footer, .footer,
      .filter-bar, .badge-period, .info-calcul,
      .widget-box, .widget-title, .widget-content,
      .summary-box,
      .btn, .button,
      .dataTables_wrapper,
      .pagination, .pager,
      input, select, .form-control,
      .dropdown, .modal, .tooltip {
        display: none !important;
        visibility: hidden !important;
      }

      .print-header { display: block !important; }
      .print-table  { display: block !important; }

      body {
        margin:0 !important; padding:15px !important;
        background:white !important; color:black !important;
        font-family: Arial, sans-serif !important;
        font-size:16px !important;
      }
      #content { margin:0 !important; padding:0 !important; width:100% !important; }
      .container-fluid { margin:0 !important; padding:0 !important; width:100% !important; }

      .print-header {
        text-align:center; margin-bottom:15px;
        border-bottom:2px solid #000; padding-bottom:8px;
      }
      .print-header h2 { font-size:20px; font-weight:bold; margin:0 0 4px 0; color:black; }
      .print-header p  { font-size:13px; margin:2px 0; color:black; }

      .print-table table {
        width:100%; font-size:12px; border-collapse:collapse;
        margin:0; background:white;
      }
      .print-table th,
      .print-table td {
        border:1px solid #000; padding:5px 6px;
        text-align:left; vertical-align:top;
        background:white; color:black; font-size:12px; line-height:1.3;
      }
      .print-table th { background:#ddd !important; font-weight:bold; text-align:center; }
      .print-table tfoot tr { background:#eee !important; font-weight:bold; }
      .print-table .col-period { background:#fffde7 !important; }
      .print-table thead { display: table-header-group; }
      .print-table tfoot { display: table-footer-group; }
      .print-table tr    { page-break-inside: avoid; page-break-after: auto; }
    }

    .ui-autocomplete {
      max-height: 250px; overflow-y: auto; overflow-x: hidden;
      z-index: 10000 !important; font-size: 14px;
      background: white; border: 1px solid #ccc;
      border-radius: 4px; box-shadow: 0 2px 8px rgba(0,0,0,0.15);
    }
    .ui-menu-item { padding: 8px 12px; cursor: pointer; border-bottom: 1px solid #f0f0f0; }
    .ui-menu-item:hover, .ui-menu-item.ui-state-focus { background-color: #e8f4f8; }
    .ui-helper-hidden-accessible { display: none; }
    #searchInput { width: 300px !important; padding: 6px 12px; font-size: 14px; }
  </style>
</head>
<body>

<?php include_once('includes/header.php'); ?>
<?php include_once('includes/sidebar.php'); ?>

<div id="content">
  <div id="content-header" class="no-print">
    <div id="breadcrumb">
      <a href="dashboard.php" title="Aller à l'accueil" class="tip-bottom">
        <i class="icon-home"></i> Accueil
      </a>
      <a href="client-account.php" class="current">Compte Client</a>
    </div>
    <h1>Compte Client</h1>
  </div>

  <div class="container-fluid">
    <hr class="no-print">

    <!-- EN-TÊTE IMPRESSION -->
    <div class="print-header">
      <h2>LISTE DES COMPTES CLIENTS</h2>
      <p>Date d'impression : <?= date('d/m/Y H:i') ?></p>
      <?php if ($hasPeriod): ?>
        <p><strong>Période :</strong>
          <?= !empty($dateFrom) ? 'Du ' . date('d/m/Y', strtotime($dateFrom)) : '' ?>
          <?= !empty($dateTo)   ? ' au ' . date('d/m/Y', strtotime($dateTo))  : '' ?>
        </p>
        <p><em>Facturé / Payé / Dette restante portent sur les factures ÉMISES pendant la période.</em></p>
        <p><em>Encaissé (cash) = paiements réellement reçus dans la période, indicateur séparé.</em></p>
      <?php else: ?>
        <p>Situation globale — toutes périodes confondues</p>
      <?php endif; ?>
      <?php if (!empty($searchTerm)): ?>
        <p><strong>Filtre client :</strong> <?= htmlspecialchars($searchTerm) ?></p>
      <?php endif; ?>
    </div>

    <!-- BOUTON IMPRIMER -->
    <div class="no-print" style="margin-bottom:10px;">
      <button onclick="window.print()" class="btn btn-print">
        <i class="icon-print"></i> Imprimer la liste complète
      </button>
    </div>

    <!-- FORMULAIRE RECHERCHE + FILTRE DATES -->
    <form method="get" action="client-account.php" id="searchForm" class="no-print">
      <div class="filter-bar">
        <div class="filter-group">
          <label><i class="icon-search"></i> Client :</label>
          <input type="text" name="searchTerm" id="searchInput"
                 placeholder="Nom ou téléphone"
                 value="<?= htmlspecialchars($searchTerm) ?>"
                 autocomplete="off" />
        </div>
        <div class="filter-group">
          <label>Du :</label>
          <input type="date" name="date_from" class="form-control"
                 value="<?= htmlspecialchars($dateFrom) ?>">
        </div>
        <div class="filter-group">
          <label>Au :</label>
          <input type="date" name="date_to" class="form-control"
                 value="<?= htmlspecialchars($dateTo) ?>">
        </div>
        <div class="filter-group">
          <button type="submit" class="btn btn-success">
            <i class="icon-filter"></i> Appliquer
          </button>
          <a href="client-account.php" class="btn btn-default" style="margin-left:5px;">
            <i class="icon-refresh"></i> Réinitialiser
          </a>
        </div>
      </div>
    </form>

    <?php if ($hasPeriod): ?>
      <div class="badge-period no-print">
        <i class="icon-calendar"></i>
        <strong>Période filtrée :</strong>
        <?= !empty($dateFrom) ? 'Du ' . date('d/m/Y', strtotime($dateFrom)) : '' ?>
        <?= !empty($dateTo)   ? ' au ' . date('d/m/Y', strtotime($dateTo)) : '' ?>
        — Les montants affichés correspondent aux <strong>factures émises sur cette période</strong>.
      </div>
      <div class="info-calcul no-print">
        <i class="icon-info-sign"></i>
        <strong>Calcul :</strong>
        <em>Facturé / Payé / Dette restante</em> portent tous sur les factures dont la date d'émission tombe dans la période choisie
        (Facturé = Payé + Dette restante, toujours cohérent).
        <em>Encaissé (cash)</em> = paiements réellement reçus dans la période (indicateur de trésorerie séparé, peut concerner d'anciennes factures).
        <em>Solde global (master)</em> = dette totale actuelle du client, toutes périodes confondues.
      </div>
    <?php endif; ?>

    <?php
    // ====================================================
    // Calcul des totaux
    // ====================================================
    mysqli_data_seek($res, 0);
    $grandBilled        = 0;
    $grandPaid          = 0;
    $grandDue           = 0;
    $grandEncaisseCash  = 0;
    $grandAdvanceIn     = 0;
    $grandAdvanceOut    = 0;
    $grandDueMaster     = 0;
    $grandAdvanceMaster = 0;
    $totalClients       = 0;

    while ($row = mysqli_fetch_assoc($res)) {
      $grandBilled        += floatval($row['totalBilled']);
      $grandPaid          += floatval($row['totalPaid']);
      $grandDue           += floatval($row['totalDue']);
      $grandEncaisseCash  += floatval($row['totalEncaisseCash']);
      $grandAdvanceIn     += floatval($row['totalAdvanceIn']);
      $grandAdvanceOut    += floatval($row['totalAdvanceOut']);
      $grandDueMaster     += floatval($row['totalDueMaster']);
      $grandAdvanceMaster += floatval($row['advanceMaster']);
      $totalClients++;
    }
    mysqli_data_seek($res, 0);
    ?>

    <!-- RÉSUMÉ -->
    <div class="summary-box no-print">
      <h4><i class="icon-signal"></i> Résumé <?= $hasPeriod ? '— Période filtrée' : 'Global' ?></h4>
      <div class="summary-item">
        <span class="summary-label">Nombre de clients</span>
        <span class="summary-value"><?= $totalClients ?></span>
      </div>
      <div class="summary-item">
        <span class="summary-label">Total Facturé <?= $hasPeriod ? '(période)' : '' ?></span>
        <span class="summary-value"><?= number_format($grandBilled, 0, ',', ' ') ?> GNF</span>
      </div>
      <div class="summary-item">
        <span class="summary-label">Total Payé <?= $hasPeriod ? '(période)' : '' ?></span>
        <span class="summary-value" style="color:#2e7d32;"><?= number_format($grandPaid, 0, ',', ' ') ?> GNF</span>
      </div>
      <div class="summary-item" style="border-left:3px solid #dc3545; padding-left:10px;">
        <span class="summary-label">Dette restante <?= $hasPeriod ? '(période)' : '' ?></span>
        <span class="summary-value due-negative"><?= number_format($grandDue, 0, ',', ' ') ?> GNF</span>
      </div>
      <?php if ($hasPeriod): ?>
        <div class="summary-item">
          <span class="summary-label">Encaissé (cash reçu, période)</span>
          <span class="summary-value" style="color:#2e7d32;"><?= number_format($grandEncaisseCash, 0, ',', ' ') ?> GNF</span>
        </div>
        <div class="summary-item">
          <span class="summary-label">Avances reçues (période)</span>
          <span class="summary-value advance-positive"><?= number_format($grandAdvanceIn, 0, ',', ' ') ?> GNF</span>
        </div>
        <div class="summary-item">
          <span class="summary-label">Avances utilisées (période)</span>
          <span class="summary-value" style="color:#e65100;"><?= number_format($grandAdvanceOut, 0, ',', ' ') ?> GNF</span>
        </div>
        <div class="summary-item" style="border-left:3px solid #dc3545; padding-left:10px;">
          <span class="summary-label">Solde global actuel (toutes périodes)</span>
          <span class="summary-value due-negative"><?= number_format($grandDueMaster, 0, ',', ' ') ?> GNF</span>
        </div>
      <?php else: ?>
        <div class="summary-item">
          <span class="summary-label">Total Avances</span>
          <span class="summary-value advance-positive"><?= number_format($grandAdvanceMaster, 0, ',', ' ') ?> GNF</span>
        </div>
      <?php endif; ?>
    </div>

    <!-- TABLEAU ÉCRAN — DataTables avec pagination -->
    <div class="screen-table">
      <div class="widget-box">
        <div class="widget-title no-print">
          <span class="icon"><i class="icon-th"></i></span>
          <h5>Liste des clients
            <?php if ($hasPeriod): ?>
              — Mouvements du <?= !empty($dateFrom) ? date('d/m/Y', strtotime($dateFrom)) : '...' ?>
              au <?= !empty($dateTo) ? date('d/m/Y', strtotime($dateTo)) : '...' ?>
            <?php endif; ?>
          </h5>
        </div>
        <div class="widget-content nopadding">
          <table class="table table-bordered table-striped data-table">
            <thead>
              <tr>
                <th>#</th>
                <th>Nom du client</th>
                <th>Téléphone</th>
                <?php if ($hasPeriod): ?>
                  <th class="col-period">Facturé <small>(période)</small></th>
                  <th class="col-period">Payé <small>(période)</small></th>
                  <th class="col-period">Dette restante <small>(période)</small></th>
                  <th>Encaissé <small>(cash, période)</small></th>
                  <th>Avances reçues <small>(période)</small></th>
                  <th>Avances utilisées <small>(période)</small></th>
                  <th>Solde global <small>(toutes périodes)</small></th>
                <?php else: ?>
                  <th>Total Facturé</th>
                  <th>Total Payé</th>
                  <th>Dette restante</th>
                  <th>Solde Avance</th>
                <?php endif; ?>
                <th>Action</th>
              </tr>
              <?php if ($hasPeriod): ?>
              <tr>
                <th colspan="11" style="text-align:center; font-size:11px; background:#fffacd; padding:5px;">
                  <i class="icon-info-sign"></i>
                  Colonnes jaunes = factures ÉMISES sur la période (Facturé = Payé + Dette restante) &nbsp;|&nbsp;
                  Encaissé (cash) = paiements reçus dans la période, indicateur séparé &nbsp;|&nbsp;
                  Solde global = dette totale actuelle du client
                </th>
              </tr>
              <?php endif; ?>
            </thead>
            <tbody>
            <?php
            $cnt = 1;
            while ($row = mysqli_fetch_assoc($res)):
              $customerId    = $row['id'];
              $customerName  = $row['CustomerName'];
              $mobile        = $row['MobileNumber'];
              $billed        = floatval($row['totalBilled']);
              $paid          = floatval($row['totalPaid']);
              $due           = floatval($row['totalDue']);
              $dueMaster     = floatval($row['totalDueMaster']);
              $encaisseCash  = floatval($row['totalEncaisseCash']);
              $advanceIn     = floatval($row['totalAdvanceIn']);
              $advanceOut    = floatval($row['totalAdvanceOut']);
              $advanceMaster = floatval($row['advanceMaster']);
              $dueClass  = $due > 0       ? 'due-negative'     : '';
              $dueMClass = $dueMaster > 0 ? 'due-negative'     : '';
              $advClass  = $advanceMaster > 0 ? 'advance-positive' : 'advance-zero';
            ?>
              <tr>
                <td><?= $cnt++ ?></td>
                <td><?= htmlspecialchars($customerName) ?></td>
                <td><?= htmlspecialchars($mobile) ?></td>
                <?php if ($hasPeriod): ?>
                  <td class="col-period" style="text-align:right;"><?= number_format($billed,     0, ',', ' ') ?></td>
                  <td class="col-period" style="text-align:right; color:#2e7d32;"><?= number_format($paid, 0, ',', ' ') ?></td>
                  <td class="col-period <?= $dueClass ?>" style="text-align:right;"><?= number_format($due, 0, ',', ' ') ?></td>
                  <td style="text-align:right; color:#2e7d32;"><?= number_format($encaisseCash, 0, ',', ' ') ?></td>
                  <td class="advance-positive" style="text-align:right;"><?= number_format($advanceIn,  0, ',', ' ') ?></td>
                  <td style="text-align:right; color:#e65100;"><?= number_format($advanceOut, 0, ',', ' ') ?></td>
                  <td class="<?= $dueMClass ?>" style="text-align:right;"><?= number_format($dueMaster, 0, ',', ' ') ?></td>
                <?php else: ?>
                  <td style="text-align:right;"><?= number_format($billed,        0, ',', ' ') ?></td>
                  <td style="text-align:right; color:#2e7d32;"><?= number_format($paid, 0, ',', ' ') ?></td>
                  <td class="<?= $dueClass ?>" style="text-align:right;"><?= number_format($due, 0, ',', ' ') ?></td>
                  <td class="<?= $advClass ?>" style="text-align:right;"><?= number_format($advanceMaster, 0, ',', ' ') ?></td>
                <?php endif; ?>
                <td>
                  <a href="client-account-details.php?name=<?= urlencode($customerName) ?>&mobile=<?= urlencode($mobile) ?><?= $hasPeriod ? '&date_from='.urlencode($dateFrom).'&date_to='.urlencode($dateTo) : '' ?>"
                     class="btn btn-info btn-small" title="Voir détails">
                    <i class="icon-eye-open"></i> Détails
                  </a>
                </td>
              </tr>
            <?php endwhile; ?>
            </tbody>
            <tfoot>
              <tr style="font-weight:bold; background:#f0f0f0;">
                <td colspan="3" style="text-align:right;">TOTAL GÉNÉRAL</td>
                <?php if ($hasPeriod): ?>
                  <td style="text-align:right;"><?= number_format($grandBilled,     0, ',', ' ') ?></td>
                  <td style="text-align:right; color:#2e7d32;"><?= number_format($grandPaid, 0, ',', ' ') ?></td>
                  <td class="due-negative" style="text-align:right;"><?= number_format($grandDue, 0, ',', ' ') ?></td>
                  <td style="text-align:right; color:#2e7d32;"><?= number_format($grandEncaisseCash, 0, ',', ' ') ?></td>
                  <td class="advance-positive" style="text-align:right;"><?= number_format($grandAdvanceIn,  0, ',', ' ') ?></td>
                  <td style="text-align:right; color:#e65100;"><?= number_format($grandAdvanceOut, 0, ',', ' ') ?></td>
                  <td class="due-negative" style="text-align:right;"><?= number_format($grandDueMaster, 0, ',', ' ') ?></td>
                <?php else: ?>
                  <td style="text-align:right;"><?= number_format($grandBilled, 0, ',', ' ') ?></td>
                  <td style="text-align:right; color:#2e7d32;"><?= number_format($grandPaid, 0, ',', ' ') ?></td>
                  <td class="due-negative" style="text-align:right;"><?= number_format($grandDue, 0, ',', ' ') ?></td>
                  <td class="advance-positive" style="text-align:right;">—</td>
                <?php endif; ?>
                <td></td>
              </tr>
            </tfoot>
          </table>
        </div>
      </div>
    </div>
    <!-- FIN TABLEAU ÉCRAN -->


    <!-- TABLEAU IMPRESSION — Toutes les lignes, sans DataTables -->
    <div class="print-table">
      <table>
        <thead>
          <tr>
            <th>#</th>
            <th>Nom du client</th>
            <th>Téléphone</th>
            <?php if ($hasPeriod): ?>
              <th class="col-period">Facturé (période)</th>
              <th class="col-period">Payé (période)</th>
              <th class="col-period">Dette restante (période)</th>
              <th>Encaissé (cash, période)</th>
              <th>Avances reçues (période)</th>
              <th>Avances utilisées (période)</th>
              <th>Solde global (toutes périodes)</th>
            <?php else: ?>
              <th>Total Facturé</th>
              <th>Total Payé</th>
              <th>Dette restante</th>
              <th>Solde Avance</th>
            <?php endif; ?>
          </tr>
        </thead>
        <tbody>
          <?php
          $resPrint = mysqli_query($con, $sql);
          $cnt = 1;
          while ($rowP = mysqli_fetch_assoc($resPrint)):
            $billed        = floatval($rowP['totalBilled']);
            $paid          = floatval($rowP['totalPaid']);
            $due           = floatval($rowP['totalDue']);
            $dueMaster     = floatval($rowP['totalDueMaster']);
            $encaisseCash  = floatval($rowP['totalEncaisseCash']);
            $advanceIn     = floatval($rowP['totalAdvanceIn']);
            $advanceOut    = floatval($rowP['totalAdvanceOut']);
            $advanceMaster = floatval($rowP['advanceMaster']);
          ?>
          <tr>
            <td><?= $cnt++ ?></td>
            <td><?= htmlspecialchars($rowP['CustomerName']) ?></td>
            <td><?= htmlspecialchars($rowP['MobileNumber']) ?></td>
            <?php if ($hasPeriod): ?>
              <td style="text-align:right;"><?= number_format($billed,       0, ',', ' ') ?></td>
              <td style="text-align:right;"><?= number_format($paid,         0, ',', ' ') ?></td>
              <td style="text-align:right;"><?= number_format($due,          0, ',', ' ') ?></td>
              <td style="text-align:right;"><?= number_format($encaisseCash, 0, ',', ' ') ?></td>
              <td style="text-align:right;"><?= number_format($advanceIn,    0, ',', ' ') ?></td>
              <td style="text-align:right;"><?= number_format($advanceOut,   0, ',', ' ') ?></td>
              <td style="text-align:right;"><?= number_format($dueMaster,    0, ',', ' ') ?></td>
            <?php else: ?>
              <td style="text-align:right;"><?= number_format($billed,        0, ',', ' ') ?></td>
              <td style="text-align:right;"><?= number_format($paid,          0, ',', ' ') ?></td>
              <td style="text-align:right;"><?= number_format($due,           0, ',', ' ') ?></td>
              <td style="text-align:right;"><?= number_format($advanceMaster, 0, ',', ' ') ?></td>
            <?php endif; ?>
          </tr>
          <?php endwhile; ?>
        </tbody>
        <tfoot>
          <tr>
            <td colspan="3" style="text-align:right; font-weight:bold;">TOTAL GÉNÉRAL</td>
            <?php if ($hasPeriod): ?>
              <td style="text-align:right;"><?= number_format($grandBilled,       0, ',', ' ') ?></td>
              <td style="text-align:right;"><?= number_format($grandPaid,         0, ',', ' ') ?></td>
              <td style="text-align:right;"><?= number_format($grandDue,          0, ',', ' ') ?></td>
              <td style="text-align:right;"><?= number_format($grandEncaisseCash, 0, ',', ' ') ?></td>
              <td style="text-align:right;"><?= number_format($grandAdvanceIn,    0, ',', ' ') ?></td>
              <td style="text-align:right;"><?= number_format($grandAdvanceOut,   0, ',', ' ') ?></td>
              <td style="text-align:right;"><?= number_format($grandDueMaster,    0, ',', ' ') ?></td>
            <?php else: ?>
              <td style="text-align:right;"><?= number_format($grandBilled,        0, ',', ' ') ?></td>
              <td style="text-align:right;"><?= number_format($grandPaid,          0, ',', ' ') ?></td>
              <td style="text-align:right;"><?= number_format($grandDue,           0, ',', ' ') ?></td>
              <td style="text-align:right;">—</td>
            <?php endif; ?>
          </tr>
        </tfoot>
      </table>
    </div>
    <!-- FIN TABLEAU IMPRESSION -->

  </div><!-- container-fluid -->
</div><!-- content -->

<?php include_once('includes/footer.php'); ?>

<script src="js/jquery.min.js"></script>
<script src="https://code.jquery.com/ui/1.13.2/jquery-ui.min.js"></script>
<script src="js/bootstrap.min.js"></script>
<script src="js/jquery.uniform.js"></script>
<script src="js/select2.min.js"></script>
<script src="js/jquery.dataTables.min.js"></script>
<script src="js/matrix.js"></script>
<script src="js/matrix.tables.js"></script>

<script type="text/javascript">
$(document).ready(function() {

  if ($.fn.DataTable.isDataTable('.data-table')) {
    $('.data-table').DataTable().destroy();
  }
  $('.data-table').dataTable({
    "destroy"    : true,
    "pageLength" : 50,
    "lengthMenu" : [[25, 50, 100, -1], [25, 50, 100, "Tous"]],
    "language"   : { "url": "//cdn.datatables.net/plug-ins/1.10.24/i18n/French.json" }
  });

  // Autocomplete
  $("#searchInput").autocomplete({
    source: function(request, response) {
      $.ajax({
        url     : "client-account.php",
        type    : "GET",
        dataType: "json",
        data    : { action: 'autocomplete', term: request.term },
        success : function(data) { response(data); },
        error   : function() { response([]); }
      });
    },
    minLength: 1,
    delay    : 300,
    select   : function(event, ui) {
      setTimeout(function() { $("#searchForm").submit(); }, 100);
      return true;
    }
  });

  $('.tip-top').tooltip({ placement: 'top' });
});
</script>

</body>
</html>