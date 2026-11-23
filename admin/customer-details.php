<?php
session_start();
error_reporting(0);
include('includes/dbconnection.php');
$con->set_charset("utf8mb4");

// Vérification de la connexion admin
if (empty($_SESSION['imsaid'])) {
    header('location:logout.php');
    exit;
}

/* ============================================================
   FILTRES — même logique que daily-repport.php
   Par défaut : date du jour (start = end = aujourd'hui)
   ============================================================ */
$today = date('Y-m-d');
$start = isset($_GET['start']) ? trim($_GET['start']) : $today;
$end   = isset($_GET['end'])   ? trim($_GET['end'])   : $today;

// Dates valides uniquement (AAAA-MM-JJ), sinon aujourd'hui
$regexDate = '/^\d{4}-\d{2}-\d{2}$/';
if (!preg_match($regexDate, $start)) $start = $today;
if (!preg_match($regexDate, $end))   $end   = $today;
if ($start > $end) { $tmp = $start; $start = $end; $end = $tmp; }

$startDateTime = $start . " 00:00:00";
$endDateTime   = $end   . " 23:59:59";

// Type de facture (basé sur ModeofPayment, comme dans le rapport)
$typesFacture = array(
    ''             => 'Tous les types',
    'regular'      => 'Ventes régulières (espèces / carte / virement)',
    'orange_money' => 'Orange Money',
    'advance'      => 'Ventes avec avance',
    'credit'       => 'Ventes à terme (crédit)',
);
$type = isset($_GET['type']) ? trim($_GET['type']) : '';
if (!array_key_exists($type, $typesFacture)) $type = '';

// Statut
$statut = isset($_GET['statut']) ? trim($_GET['statut']) : '';
if (!in_array($statut, array('', 'solde', 'attente'), true)) $statut = '';

/* ---------- Clause WHERE commune (liste + totaux) ---------- */
$where  = " WHERE cust.BillingDate BETWEEN ? AND ?";
$bTypes = 'ss';
$bVals  = array($startDateTime, $endDateTime);

if ($type === 'regular') {
    $where .= " AND LOWER(cust.ModeofPayment) NOT IN ('credit','advance','orange_money')";
} elseif ($type !== '') {
    $where .= " AND LOWER(cust.ModeofPayment) = ?";
    $bTypes .= 's';
    $bVals[] = $type;
}
if ($statut === 'solde') {
    $where .= " AND cust.Dues <= 0";
} elseif ($statut === 'attente') {
    $where .= " AND cust.Dues > 0";
}

function runQuery($con, $sql, $types, $vals) {
    $stmt = $con->prepare($sql);
    $stmt->bind_param($types, ...$vals);
    $stmt->execute();
    $res = $stmt->get_result();
    $stmt->close();
    return $res;
}

/* ---------- Totaux (même filtre que la liste) ---------- */
$sqlTotals = "SELECT
        COUNT(*)                               AS totalFactures,
        COUNT(DISTINCT cust.CustomerName)      AS totalCustomers,
        COALESCE(SUM(cust.FinalAmount), 0)     AS totalSales,
        COALESCE(SUM(cust.Paid), 0)            AS totalPaid,
        COALESCE(SUM(cust.Dues), 0)            AS totalDues,
        COUNT(CASE WHEN cust.Dues <= 0 THEN 1 END) AS paidInvoices,
        COUNT(CASE WHEN cust.Dues > 0  THEN 1 END) AS pendingInvoices
    FROM tblcustomer cust" . $where;
$rowTotals = runQuery($con, $sqlTotals, $bTypes, $bVals)->fetch_assoc();

/* ---------- Liste des factures ---------- */
$sqlList = "SELECT cust.* FROM tblcustomer cust" . $where . " ORDER BY cust.BillingDate DESC, cust.ID DESC";
$resList = runQuery($con, $sqlList, $bTypes, $bVals);

/* ---------- Helpers ---------- */
function h($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function fr_date($d) { return $d ? date('d/m/Y', strtotime($d)) : ''; }
function gnf($n) { return number_format((float)$n, 0, ',', ' '); }
function typeBadge($mode) {
    $m = strtolower(trim((string)$mode));
    switch ($m) {
        case 'orange_money': return '<span class="label" style="background:#ff6600;">Orange Money</span>';
        case 'advance':      return '<span class="label label-warning">Avance</span>';
        case 'credit':       return '<span class="label" style="background:#f0ad4e;">À terme</span>';
        case '':             return '';
        default:             return '<span class="label label-success">' . h(ucfirst($mode)) . '</span>';
    }
}

// Paramètres actuels (pour conserver les filtres dans les liens)
function urlWith($extra) {
    global $start, $end, $type, $statut;
    $p = array('start' => $start, 'end' => $end);
    if ($type !== '')   $p['type'] = $type;
    if ($statut !== '') $p['statut'] = $statut;
    return 'customer-details.php?' . http_build_query(array_merge($p, $extra));
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <title>Gestion des Stocks | Détails Client</title>
    <?php include_once('includes/cs.php'); ?>
    <?php include_once('includes/responsive.php'); ?>
    <style>
        .status-paid    { background-color:#dff0d8; color:#3c763d; padding:5px 10px; border-radius:3px; font-weight:bold; }
        .status-pending { background-color:#fcf8e3; color:#8a6d3b; padding:5px 10px; border-radius:3px; font-weight:bold; }
        .btn-action { margin-right: 5px; }
        .customer-summary { background-color:#f9f9f9; border-radius:5px; padding:15px; margin-bottom:20px; }
        .summary-box { text-align:center; padding:15px; border-radius:5px; margin-bottom:15px; }
        .summary-box h4 { margin-top: 0; }
        .summary-box h3 { margin: 5px 0; font-size: 24px; }
        .total-sales   { background-color: #d9edf7; }
        .total-paid    { background-color: #dff0d8; }
        .total-pending { background-color: #fcf8e3; }

        .filter-bar { background:#fff; border:1px solid #ddd; border-radius:5px; padding:12px 15px 4px; margin-bottom:15px; }
        .filter-bar .filter-field { display:inline-block; vertical-align:bottom; margin:0 12px 8px 0; }
        .filter-bar label { display:block; font-weight:bold; font-size:12px; margin-bottom:3px; }
        .filter-bar input[type="date"] { width:150px; margin-bottom:0; }
        .filter-bar select { width:230px; margin-bottom:0; }
        .filter-bar .btn { margin-bottom:0; }
        .quick-periods { margin-bottom:8px; }
        .quick-periods a { margin-right:4px; }
        .filter-info { background:#d9edf7; color:#31708f; padding:8px 12px; border-radius:4px; margin-bottom:15px; }
    </style>
</head>
<body>
<?php include_once('includes/header.php'); ?>
<?php include_once('includes/sidebar.php'); ?>

<div id="content">
  <div id="content-header">
    <div id="breadcrumb">
      <a href="dashboard.php" title="Aller à l'accueil" class="tip-bottom"><i class="icon-home"></i> Accueil</a>
      <a href="customer-details.php" class="current">Détails Client</a>
    </div>
    <h1>Clients / Factures</h1>
  </div>

  <div class="container-fluid">
    <hr>

    <!-- ===== Filtres ===== -->
    <div class="row-fluid">
      <div class="span12">
        <form method="get" action="customer-details.php" class="filter-bar" id="filterForm">
          <div class="filter-field">
            <label for="start">Du</label>
            <input type="date" id="start" name="start" value="<?php echo h($start); ?>" required>
          </div>
          <div class="filter-field">
            <label for="end">Au</label>
            <input type="date" id="end" name="end" value="<?php echo h($end); ?>" required>
          </div>
          <div class="filter-field">
            <label for="type">Type de facture</label>
            <select id="type" name="type">
              <?php foreach ($typesFacture as $val => $lib) { ?>
                <option value="<?php echo h($val); ?>" <?php echo $type === $val ? 'selected' : ''; ?>><?php echo h($lib); ?></option>
              <?php } ?>
            </select>
          </div>
          <div class="filter-field">
            <label for="statut">Statut</label>
            <select id="statut" name="statut" style="width:140px;">
              <option value="">Tous</option>
              <option value="solde"   <?php echo $statut === 'solde'   ? 'selected' : ''; ?>>Soldé</option>
              <option value="attente" <?php echo $statut === 'attente' ? 'selected' : ''; ?>>En attente</option>
            </select>
          </div>
          <div class="filter-field">
            <button type="submit" class="btn btn-success"><i class="icon-search"></i> Filtrer</button>
            <a href="customer-details.php" class="btn"><i class="icon-refresh"></i> Aujourd'hui</a>
          </div>

          <div class="quick-periods">
            <small><strong>Périodes rapides :</strong></small>
            <?php
            $periodes = array(
                "Aujourd'hui"   => array($today, $today),
                'Hier'          => array(date('Y-m-d', strtotime('-1 day')), date('Y-m-d', strtotime('-1 day'))),
                'Cette semaine' => array(date('Y-m-d', strtotime('monday this week')), $today),
                'Ce mois'       => array(date('Y-m-01'), $today),
                'Mois dernier'  => array(date('Y-m-01', strtotime('first day of last month')), date('Y-m-t', strtotime('last day of last month'))),
                '30 derniers jours' => array(date('Y-m-d', strtotime('-30 days')), $today),
                'Cette année'   => array(date('Y-01-01'), $today),
            );
            foreach ($periodes as $libelle => $p) {
                $actif = ($start === $p[0] && $end === $p[1]);
                echo '<a href="' . h(urlWith(array('start' => $p[0], 'end' => $p[1]))) . '" class="btn btn-mini' . ($actif ? ' btn-info' : '') . '">' . h($libelle) . '</a>';
            }
            ?>
          </div>
        </form>

        <div class="filter-info">
          <i class="icon-calendar"></i>
          <?php if ($start === $end) { ?>
            Factures du <strong><?php echo fr_date($start); ?></strong>
          <?php } else { ?>
            Factures du <strong><?php echo fr_date($start); ?></strong> au <strong><?php echo fr_date($end); ?></strong>
          <?php } ?>
          <?php if ($type !== '')         echo ' — ' . h($typesFacture[$type]); ?>
          <?php if ($statut === 'solde')   echo ' — soldées'; ?>
          <?php if ($statut === 'attente') echo ' — en attente'; ?>
          — <?php echo (int)$rowTotals['totalFactures']; ?> facture(s)
        </div>
      </div>
    </div>

    <!-- ===== Résumé (calculé avec le filtre) ===== -->
    <div class="row-fluid">
      <div class="span12 customer-summary">
        <div class="row-fluid">
          <div class="span3">
            <div class="summary-box total-sales">
              <h4>Total Factures</h4>
              <h3><?php echo gnf($rowTotals['totalSales']); ?></h3>
              <p><?php echo (int)$rowTotals['totalFactures']; ?> factures — <?php echo (int)$rowTotals['totalCustomers']; ?> clients</p>
            </div>
          </div>
          <div class="span3">
            <div class="summary-box total-paid">
              <h4>Montants Payés</h4>
              <h3><?php echo gnf($rowTotals['totalPaid']); ?></h3>
              <p><?php echo (int)$rowTotals['paidInvoices']; ?> factures soldées</p>
            </div>
          </div>
          <div class="span3">
            <div class="summary-box total-pending">
              <h4>Montants Dus</h4>
              <h3><?php echo gnf($rowTotals['totalDues']); ?></h3>
              <p><?php echo (int)$rowTotals['pendingInvoices']; ?> factures en attente</p>
            </div>
          </div>
          <div class="span3">
            <div class="summary-box">
              <h4>Actions Rapides</h4>
              <a href="payment-history.php?start=<?php echo h($start); ?>&end=<?php echo h($end); ?>" class="btn btn-info btn-block">
                <i class="icon-time"></i> Historique des Paiements
              </a>
              <a href="daily-repport.php?start=<?php echo h($start); ?>&end=<?php echo h($end); ?>" class="btn btn-success btn-block" style="margin-top:5px;">
                <i class="icon-signal"></i> Rapport Financier
              </a>
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- ===== Liste des factures ===== -->
    <div class="row-fluid">
      <div class="span12">
        <div class="widget-box">
          <div class="widget-title">
            <span class="icon"><i class="icon-th"></i></span>
            <h5>Liste des Factures</h5>
          </div>
          <div class="widget-content nopadding">
            <table class="table table-bordered data-table">
              <thead>
                <tr>
                  <th width="4%">N°</th>
                  <th width="9%">Facture #</th>
                  <th width="18%">Client</th>
                  <th width="9%">Date</th>
                  <th width="9%">Type</th>
                  <th width="10%">Montant</th>
                  <th width="10%">Payé</th>
                  <th width="10%">Dû</th>
                  <th width="8%">Statut</th>
                  <th width="13%">Actions</th>
                </tr>
              </thead>
              <tbody>
                <?php
                $totalAmount = 0; $totalPaid = 0; $totalDues = 0;
                $cnt = 1;
                while ($row = $resList->fetch_assoc()) {
                    $totalAmount += (float)$row['FinalAmount'];
                    $totalPaid   += (float)$row['Paid'];
                    $totalDues   += (float)$row['Dues'];
                ?>
                <tr class="gradeX">
                  <td><?php echo $cnt; ?></td>
                  <td><?php echo h($row['BillingNumber']); ?></td>
                  <td>
                    <strong><?php echo h($row['CustomerName']); ?></strong>
                    <?php if (!empty($row['MobileNumber'])) { ?><br><small><?php echo h($row['MobileNumber']); ?></small><?php } ?>
                  </td>
                  <td><?php echo fr_date($row['BillingDate']); ?></td>
                  <td><?php echo typeBadge($row['ModeofPayment']); ?></td>
                  <td class="col-montant" data-val="<?php echo (float)$row['FinalAmount']; ?>"><?php echo gnf($row['FinalAmount']); ?></td>
                  <td class="col-paye"    data-val="<?php echo (float)$row['Paid']; ?>"><?php echo gnf($row['Paid']); ?></td>
                  <td class="col-du"      data-val="<?php echo (float)$row['Dues']; ?>"><?php echo gnf($row['Dues']); ?></td>
                  <td>
                    <?php if ($row['Dues'] <= 0) { ?>
                      <span class="status-paid">Soldé</span>
                    <?php } else { ?>
                      <span class="status-pending">En attente</span>
                    <?php } ?>
                  </td>
                  <td>
                    <?php if ($row['Dues'] > 0) { ?>
                      <a href="make-payment.php?id=<?php echo (int)$row['ID']; ?>" class="btn btn-info btn-mini btn-action" title="Effectuer un paiement"><i class="icon-money"></i></a>
                    <?php } ?>
                    <a href="view-customer.php?id=<?php echo (int)$row['ID']; ?>" class="btn btn-success btn-mini btn-action" title="Voir les détails"><i class="icon-eye-open"></i></a>
                    <a href="payment-history.php?cid=<?php echo (int)$row['ID']; ?>" class="btn btn-primary btn-mini btn-action" title="Historique des paiements"><i class="icon-time"></i></a>
                  </td>
                </tr>
                <?php
                    $cnt++;
                }
                ?>
              </tbody>
              <tfoot>
                <tr>
                  <th colspan="5" style="text-align:right; font-weight:bold;">Totaux :</th>
                  <th id="foot-montant" style="font-weight:bold;"><?php echo gnf($totalAmount); ?></th>
                  <th id="foot-paye"    style="font-weight:bold;"><?php echo gnf($totalPaid); ?></th>
                  <th id="foot-du"      style="font-weight:bold;"><?php echo gnf($totalDues); ?></th>
                  <th colspan="2"></th>
                </tr>
              </tfoot>
            </table>
          </div>
        </div>
      </div>
    </div>
  </div>
</div>

<!-- Footer -->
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
(function ($) {
    // Vérification des dates (comme dans le rapport financier)
    $('#filterForm').on('submit', function (e) {
        if ($('#start').val() > $('#end').val()) {
            alert('La date de début ne peut pas être après la date de fin.');
            e.preventDefault();
        }
    });

    // Les totaux du pied de tableau suivent aussi la recherche DataTables
    function formatFR(n) {
        return Math.round(n).toString().replace(/\B(?=(\d{3})+(?!\d))/g, ' ');
    }
    function recalculerPied() {
        var tbl = $('.data-table');
        var dt = (tbl.dataTable && $.fn.dataTable) ? tbl.dataTable() : null;
        var lignes = (dt && dt.$) ? dt.$('tr', { "filter": "applied" }) : tbl.find('tbody tr');
        var m = 0, p = 0, d = 0;
        lignes.each(function () {
            m += parseFloat($(this).find('.col-montant').data('val') || 0);
            p += parseFloat($(this).find('.col-paye').data('val') || 0);
            d += parseFloat($(this).find('.col-du').data('val') || 0);
        });
        $('#foot-montant').text(formatFR(m));
        $('#foot-paye').text(formatFR(p));
        $('#foot-du').text(formatFR(d));
    }
    $(function () { $('.data-table').on('draw draw.dt', recalculerPied); });
})(jQuery);
</script>
</body>
</html>