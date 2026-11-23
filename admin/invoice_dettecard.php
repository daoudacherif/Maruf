<?php
session_start();
error_reporting(0);
include('includes/dbconnection.php');
if (strlen($_SESSION['imsaid']==0)) {
  header('location:logout.php');
} else {
  $printAutomatically = isset($_GET['print']) && $_GET['print'] == 'auto';
  $billingid = $_SESSION['invoiceid'];

  // ── Récupérer les infos client + facture ────────────────────────────────
  $ret = mysqli_query($con, "SELECT DISTINCT 
      tblcustomer.CustomerName,
      tblcustomer.MobileNumber,
      tblcustomer.ModeofPayment,
      tblcustomer.BillingDate,
      tblcustomer.FinalAmount,
      tblcustomer.Paid,
      tblcustomer.Dues,
      tblcustomer.customer_master_id,
      tblcustomer_master.TotalDues       AS CustomerTotalDues,
      tblcustomer_master.TotalPurchases  AS CustomerTotalPurchases,
      tblcustomer_master.CreditLimit     AS CustomerCreditLimit,
      tblcustomer_master.AdvanceBalance  AS CustomerAdvanceBalance
    FROM tblcreditcart
    JOIN tblcustomer       ON tblcustomer.BillingNumber    = tblcreditcart.BillingId
    LEFT JOIN tblcustomer_master ON tblcustomer_master.id  = tblcustomer.customer_master_id
    WHERE tblcustomer.BillingNumber = '$billingid'");

  $customerRow = mysqli_fetch_array($ret);

  $formattedDate       = $customerRow ? date("d/m/Y", strtotime($customerRow['BillingDate'])) : '';
  $finalAmount         = $customerRow ? floatval($customerRow['FinalAmount'])        : 0;
  $paidAmount          = $customerRow ? floatval($customerRow['Paid'])               : 0;
  $duesAmount          = $customerRow ? floatval($customerRow['Dues'])               : 0;
  $customerTotalDues   = $customerRow ? floatval($customerRow['CustomerTotalDues'])  : 0;
  $customerMasterId    = $customerRow ? intval($customerRow['customer_master_id'])   : 0;
  $advanceBalance      = $customerRow ? floatval($customerRow['CustomerAdvanceBalance']) : 0;

  // ── Récupérer le montant d'avance utilisé pour cette facture ────────────
  $advanceUsed = 0;
  if ($customerMasterId > 0) {
    $billingIdEsc = mysqli_real_escape_string($con, $billingid);
    $advRes = mysqli_query($con,
      "SELECT SUM(ABS(Amount)) as total_used
       FROM tbl_customer_advances
       WHERE CustomerMasterID = '$customerMasterId'
         AND RelatedInvoice   = '$billingIdEsc'
         AND AdvanceType      = 'usage'
         AND Status           = 'active'"
    );
    if ($advRes && mysqli_num_rows($advRes) > 0) {
      $advRow      = mysqli_fetch_assoc($advRes);
      $advanceUsed = floatval($advRow['total_used']);
    }
  }

  // ── Récupérer la date d'échéance ────────────────────────────────────────
  $dateEcheanceTxt = '—';
  $resEcheance = mysqli_query($con,
    "SELECT DateEcheance FROM tblcreditcart
     WHERE BillingId = '$billingid' AND IsCheckOut = 1 AND DateEcheance IS NOT NULL
     ORDER BY DateEcheance ASC LIMIT 1");
  if ($resEcheance && mysqli_num_rows($resEcheance) > 0) {
    $dateEcheanceTxt = date('d/m/Y', strtotime(mysqli_fetch_assoc($resEcheance)['DateEcheance']));
  }

  // ── Articles ─────────────────────────────────────────────────────────────
  $retItems = mysqli_query($con,
    "SELECT tblproducts.ProductName, tblproducts.ModelNumber, tblproducts.Price,
            tblcreditcart.ProductQty, tblcreditcart.Price as CartPrice
     FROM tblcreditcart
     JOIN tblproducts ON tblproducts.ID = tblcreditcart.ProductId
     WHERE tblcreditcart.BillingId = '$billingid'");
  $items = []; $gtotal = 0;
  while ($r = mysqli_fetch_array($retItems)) {
    $ppu = floatval($r['CartPrice']) ?: floatval($r['Price']);
    $items[] = ['name' => $r['ProductName'], 'model' => $r['ModelNumber'],
                'qty'  => $r['ProductQty'],  'ppu'   => $ppu,
                'total'=> floatval($r['ProductQty']) * $ppu];
    $gtotal += floatval($r['ProductQty']) * $ppu;
  }

  // ── Fonction helper pour générer le bloc paiement ──────────────────────
  // $customerTotalDues  = TotalDues brut (somme des factures impayées)
  // $advanceBalance     = AdvanceBalance restante APRÈS régularisation
  // La dette nette réelle = TotalDues - AdvanceBalance (si positif)
  function renderPaymentBlock($finalAmount, $paidAmount, $advanceUsed, $duesAmount,
                               $advanceBalance, $customerTotalDues, $dateEcheanceTxt, $mode = 'invoice') {
    $isInvoice  = ($mode === 'invoice');
    $dotColor   = $isInvoice ? '#856404' : '#28a745';
    $labelColor = $isInvoice ? '#856404' : '#155724';
    $bgColor    = $isInvoice ? '#fff3cd' : '#e7f3e7';
    $bdrColor   = $isInvoice ? '#ffeeba' : '#d4edda';

    // ── Calcul de la dette nette réelle ────────────────────────────────
    // Après régularisation, AdvanceBalance est déjà déduite de TotalDues.
    // La dette nette = TotalDues - AdvanceBalance restante
    $detteNette   = max(0, $customerTotalDues - $advanceBalance);
    $avanceExcede = max(0, $advanceBalance - $customerTotalDues); // avance > dette => client en crédit

    ob_start();
    ?>
    <div class="dues-info" style="background-color:<?= $bgColor; ?>;border:1px solid <?= $bdrColor; ?>;border-radius:4px;padding:15px;margin:10px 0;">

      <!-- Ligne 1 : montants de la facture en cours -->
      <table style="width:100%;border-collapse:collapse;margin-bottom:12px;">
        <tr>
          <td style="width:25%;padding:5px;vertical-align:top;">
            <span class="payment-label" style="color:<?= $labelColor; ?>">Montant total :</span>
            <span class="payment-value"><?= number_format($finalAmount, 0, ',', ' '); ?> GNF</span>
          </td>
          <td style="width:25%;padding:5px;vertical-align:top;">
            <span class="payment-label" style="color:<?= $labelColor; ?>">Montant payé :</span>
            <span class="payment-value"><?= number_format($paidAmount, 0, ',', ' '); ?> GNF</span>
          </td>
          <td style="width:25%;padding:5px;vertical-align:top;">
            <span class="payment-label" style="color:<?= $labelColor; ?>">Reste sur cette facture :</span>
            <span class="payment-value"><?= number_format($duesAmount, 0, ',', ' '); ?> GNF</span>
          </td>
          <td style="width:25%;padding:5px;vertical-align:top;">
            <span class="payment-label" style="color:<?= $labelColor; ?>">Échéance :</span>
            <span class="payment-value"><?= htmlspecialchars($dateEcheanceTxt); ?></span>
          </td>
        </tr>
      </table>

      <?php if ($advanceUsed > 0): ?>
      <!-- Bloc avance utilisée sur CETTE facture -->
      <div style="background:#e8f5e9;border:1px solid #a5d6a7;border-radius:4px;padding:8px 14px;margin-bottom:12px;">
        <span style="font-weight:bold;color:#1b5e20;font-size:12px;">
          💳 Avance déduite sur cette facture : <strong><?= number_format($advanceUsed, 0, ',', ' '); ?> GNF</strong>
        </span>
      </div>
      <?php endif; ?>

      <!-- Séparateur -->
      <div style="border-top:2px dotted <?= $dotColor; ?>;margin:12px 0;"></div>

      <!-- SOLDE RÉEL DU CLIENT -->
      <?php if ($avanceExcede > 0): ?>
        <!-- Le client a plus d'avance que de dette → il est en crédit -->
        <div style="text-align:center;">
          <span class="payment-label" style="color:#1b5e20;font-size:<?= $isInvoice ? '13px' : '11px'; ?>;">
            SOLDE CLIENT (avance disponible) :
          </span><br>
          <span class="payment-value" style="color:#1b5e20;font-weight:bold;font-size:<?= $isInvoice ? '16px' : '14px'; ?>;background-color:#c8e6c9;padding:5px 10px;border-radius:3px;border:1px solid #a5d6a7;">
            ✅ +<?= number_format($avanceExcede, 0, ',', ' '); ?> GNF en avance
          </span>
        </div>

      <?php elseif ($detteNette > 0): ?>
        <!-- Le client a encore une dette nette réelle -->
        <table style="width:100%;border-collapse:collapse;">
          <tr>
            <td style="width:50%;padding:5px;text-align:center;vertical-align:top;">
              <span class="payment-label" style="color:#d9534f;font-size:<?= $isInvoice ? '13px' : '11px'; ?>;">
                DETTE NETTE RÉELLE DU CLIENT :
              </span><br>
              <span class="payment-value" style="color:#d9534f;font-weight:bold;font-size:<?= $isInvoice ? '18px' : '15px'; ?>;background-color:#f8d7da;padding:5px 12px;border-radius:3px;border:1px solid #f5c6cb;">
                <?= number_format($detteNette, 0, ',', ' '); ?> GNF
              </span>
              <?php if ($advanceBalance > 0): ?>
              <br><small style="color:#388e3c;font-size:10px;margin-top:3px;display:inline-block;">
                (après déduction de <?= number_format($advanceBalance, 0, ',', ' '); ?> GNF d'avance)
              </small>
              <?php endif; ?>
            </td>
            <?php if ($advanceBalance > 0): ?>
            <td style="width:50%;padding:5px;text-align:center;vertical-align:top;">
              <span class="payment-label" style="color:#1b5e20;font-size:<?= $isInvoice ? '13px' : '11px'; ?>;">
                AVANCE RESTANTE :
              </span><br>
              <span class="payment-value" style="color:#1b5e20;font-weight:bold;font-size:<?= $isInvoice ? '16px' : '14px'; ?>;background-color:#c8e6c9;padding:5px 10px;border-radius:3px;border:1px solid #a5d6a7;">
                <?= number_format($advanceBalance, 0, ',', ' '); ?> GNF
              </span>
            </td>
            <?php endif; ?>
          </tr>
        </table>

      <?php else: ?>
        <!-- Ni dette ni avance → soldé -->
        <div style="text-align:center;">
          <span class="payment-value" style="color:#1b5e20;font-weight:bold;font-size:15px;background-color:#c8e6c9;padding:6px 14px;border-radius:3px;border:1px solid #a5d6a7;">
            ✅ Client soldé — aucun montant dû
          </span>
        </div>
      <?php endif; ?>

    </div>
    <?php
    return ob_get_clean();
  }

  // ── Fonction pour générer le tableau d'articles ─────────────────────────
  function renderItemsTable($items, $gtotal) {
    ob_start(); ?>
    <table class="table table-bordered invoice-table" style="font-size:15px">
      <thead>
        <tr>
          <th width="5%">N°</th>
          <th width="30%">Nom de l'Article</th>
          <th width="15%">N° Modèle</th>
          <th width="10%">Quantité</th>
          <th width="15%">Prix unitaire</th>
          <th width="15%">Total</th>
        </tr>
      </thead>
      <tbody>
      <?php foreach ($items as $i => $row): ?>
        <tr>
          <td><?= $i + 1; ?></td>
          <td><?= htmlspecialchars($row['name']); ?></td>
          <td><?= htmlspecialchars($row['model']); ?></td>
          <td><?= $row['qty']; ?></td>
          <td><?= number_format($row['ppu'], 2); ?></td>
          <td><?= number_format($row['total'], 2); ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
      <tfoot>
        <tr>
          <th colspan="5" style="text-align:right;color:#d9534f;font-weight:bold;font-size:15px">Total général</th>
          <th style="text-align:center;color:#d9534f;font-weight:bold;font-size:15px"><?= number_format($gtotal, 2); ?></th>
        </tr>
      </tfoot>
    </table>
    <?php return ob_get_clean();
  }

  // ── Fonction en-tête entreprise ─────────────────────────────────────────
  function renderCompanyHeader() { ?>
    <div class="company-header">
      <div class="company-info">
        <div class="company-title">BAH - MAROUF</div>
        <div class="company-subtitle">Vendeur de Matériaux de Constructions</div>
        <div class="company-contact">
          <div class="left-info">
            Tél : (+224) 622 49 55 25 / 664 86 63 03 / 655 77 15 15 / 662 77 07 07<br>
            A Sonfonia T7 - Conakry<br>
            République de Guinée
          </div>
        </div>
      </div>
    </div>
  <?php }

  // ── Fonction infos client ────────────────────────────────────────────────
  function renderCustomerInfo($customerRow, $formattedDate, $labelDate = 'Date :') { ?>
    <div class="customer-info">
      <table class="table" width="100%" border="1">
        <tr>
          <th width="25%">Nom du client :</th>
          <td width="25%"><?= htmlspecialchars($customerRow['CustomerName']); ?></td>
          <th width="25%">Numéro du client :</th>
          <td width="25%"><?= htmlspecialchars($customerRow['MobileNumber']); ?></td>
        </tr>
        <tr>
          <th>Mode de paiement :</th>
          <td colspan="3"><?= htmlspecialchars($customerRow['ModeofPayment']); ?></td>
        </tr>
        <tr>
          <th><?= $labelDate; ?></th>
          <td colspan="3"><?= $formattedDate; ?></td>
        </tr>
      </table>
    </div>
  <?php }

  // ── Fonction signatures ──────────────────────────────────────────────────
  function renderSignatures() { ?>
    <div class="signature-section">
      <div class="signature-container">
        <div class="signature-box">
          <p class="signature-label">Signature du Vendeur :</p>
          <p class="signature-date">Date : <?= date("d/m/Y"); ?></p>
        </div>
        <div class="signature-box">
          <p class="signature-label">Signature du Client :</p>
          <p class="signature-date">Date : <?= date("d/m/Y"); ?></p>
        </div>
        <div class="signature-box">
          <p class="signature-label">Signature du Chauffeur :</p>
          <p class="signature-date">Date : <?= date("d/m/Y"); ?></p>
        </div>
      </div>
    </div>
  <?php }
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<title>Système de Gestion d'Inventaire || Facture à Terme</title>
<?php include_once('includes/cs.php'); ?>
<?php include_once('includes/responsive.php'); ?>
<style>
  .invoice-box { background-color:#f9f9f9;border:1px solid #ddd;border-radius:4px;padding:15px;margin-bottom:20px; }
  .invoice-header { border-bottom:1px solid #eee;padding-bottom:10px;margin-bottom:15px; }
  .invoice-total { font-weight:bold;color:#d9534f; }
  .company-header { text-align:center;margin-bottom:20px;border-bottom:2px solid #333;padding-bottom:15px; }
  .company-title { font-size:18px;font-weight:bold;margin-bottom:5px;text-transform:uppercase; }
  .company-subtitle { font-size:14px;margin-bottom:10px; }
  .company-contact { font-size:12px;text-align:center; }
  .invoice-footer { text-align:center;margin-top:30px;padding-top:15px;border-top:1px solid #ddd;font-size:12px;color:#666; }
  .payment-label { font-weight:bold;font-size:12px;display:block;margin-bottom:3px; }
  .payment-value { font-weight:bold;font-size:13px;display:block; }
  .delivery-title { color:#2E8B57; }
  .print-buttons { text-align:center;margin-top:20px; }
  .btn-delivery { background-color:#5cb85c!important;border-color:#4cae4c!important; }
  .btn-delivery:hover { background-color:#449d44!important;border-color:#398439!important; }
  .signature-section { margin-top:40px;margin-bottom:30px;padding:20px 0;border-top:1px solid #ddd; }
  .signature-container { display:flex;justify-content:space-between;align-items:center;width:100%; }
  .signature-box { text-align:center;padding:15px;flex:1;margin:0 10px; }
  .signature-label { font-weight:bold;font-size:14px;margin-bottom:30px;color:#333; }
  .signature-date { font-size:12px;color:#666;margin-top:10px; }

  @media print {
    header,#header,.header,#sidebar,.sidebar,#user-nav,#search,.navbar,
    footer,#footer,.footer,.no-print,#breadcrumb,#content-header,
    .widget-title,.print-buttons { display:none!important; }
    body { background:white!important;margin:0!important;padding:0!important; }
    #content { margin:0!important;padding:0!important;width:100%!important;left:0!important;position:relative!important; }
    .container-fluid { padding:0!important;margin:0!important;width:100%!important; }
    .row-fluid .span12 { width:100%!important;margin:0!important;float:none!important; }
    .widget-box,.invoice-box { border:none!important;box-shadow:none!important;margin:0!important;padding:0!important;background:none!important; }
    table { page-break-inside:auto; }
    tr { page-break-inside:avoid;page-break-after:auto; }
    thead { display:table-header-group; }
    tfoot { display:table-footer-group; }
    * { color:black!important;text-shadow:none!important; }
    .invoice-total { color:#d9534f!important; }
    .delivery-title { color:#2E8B57!important; }
    a[href]:after { content:""; }
    .btn-print,.btn-delivery { display:none!important; }
    .dues-info { background-color:transparent!important;border:1px solid #000!important;padding:10px!important; }
    .payment-label { color:black!important;font-weight:bold!important;font-size:10px!important; }
    .payment-value { color:black!important;font-size:11px!important; }
    .signature-section { margin-top:30px!important;margin-bottom:20px!important;padding:15px 0!important;border-top:2px solid #000!important;page-break-inside:avoid; }
    .signature-label { color:black!important;font-weight:bold!important;font-size:12px!important;margin-bottom:20px!important; }
    .signature-date { color:black!important;font-size:10px!important; }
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
      <a href="dettecart.php" class="current">Facture à Terme</a>
    </div>
    <h1>Facture à Terme</h1>
  </div>

  <div class="container-fluid">
    <hr class="no-print">
    <div class="row-fluid">
      <div class="span12">

        <!-- ═══════════════════════════════════════════════ -->
        <!--              ZONE FACTURE À TERME               -->
        <!-- ═══════════════════════════════════════════════ -->
        <div id="printAreaInvoice">
          <?php renderCompanyHeader(); ?>

          <div class="invoice-box">
            <div class="invoice-header">
              <h3>Facture à Terme #<?= htmlspecialchars($billingid); ?></h3>
            </div>

            <?php if ($customerRow): renderCustomerInfo($customerRow, $formattedDate, 'Date :'); endif; ?>

            <?= renderPaymentBlock($finalAmount, $paidAmount, $advanceUsed, $duesAmount,
                                   $advanceBalance, $customerTotalDues, $dateEcheanceTxt, 'invoice'); ?>

            <div class="widget-box">
              <div class="widget-title no-print">
                <span class="icon"><i class="icon-th"></i></span>
                <h5>Inventaire des Articles</h5>
              </div>
              <div class="widget-content nopadding">
                <?= renderItemsTable($items, $gtotal); ?>
                <div class="row-fluid">
                  <div class="span12">
                    <p style="margin-top:20px;">Merci pour votre achat!</p>
                    <p><small>Cette facture a été générée automatiquement par le système.</small></p>
                  </div>
                </div>
              </div>
            </div>
          </div>

          <?php renderSignatures(); ?>
          <div class="invoice-footer"><strong>NB : Les marchandises vendues ne sont ni reprises, ni échangées.</strong></div>
        </div>

        <!-- ═══════════════════════════════════════════════ -->
        <!--           ZONE BORDEREAU DE LIVRAISON           -->
        <!-- ═══════════════════════════════════════════════ -->
        <div id="printAreaDelivery" style="display:none;">
          <?php renderCompanyHeader(); ?>

          <div class="invoice-box">
            <div class="invoice-header" style="overflow:hidden">
              <div class="qr-bordereau" data-code="MAROUF:V:<?= htmlspecialchars($billingid); ?>" style="float:right"></div>
              <h3 class="delivery-title">Bordereau de Livraison #<?= htmlspecialchars($billingid); ?></h3>
            </div>

            <?php if ($customerRow): renderCustomerInfo($customerRow, $formattedDate, 'Date de livraison :'); endif; ?>

            <?= renderPaymentBlock($finalAmount, $paidAmount, $advanceUsed, $duesAmount,
                                   $advanceBalance, $customerTotalDues, $dateEcheanceTxt, 'delivery'); ?>

            <div class="widget-box">
              <div class="widget-title no-print">
                <span class="icon"><i class="icon-th"></i></span>
                <h5>Articles à Livrer</h5>
              </div>
              <div class="widget-content nopadding">
                <?= renderItemsTable($items, $gtotal); ?>
                <div class="row-fluid">
                  <div class="span12">
                    <p style="margin-top:20px;">Merci pour votre confiance!</p>
                    <p><small>Ce bordereau de livraison a été généré automatiquement par le système.</small></p>
                  </div>
                </div>
              </div>
            </div>
          </div>

          <?php renderSignatures(); ?>
          <div class="invoice-footer"><strong>NB : Les marchandises vendues ne sont ni reprises, ni échangées.</strong></div>
        </div>

        <!-- Boutons d'impression -->
        <div class="row-fluid no-print print-buttons" style="margin-top:20px;">
          <div class="span12 text-center">
            <button class="btn btn-primary btn-print" onclick="printInvoice()">
              <i class="icon-print"></i> Imprimer Facture à Terme
            </button>
            <button class="btn btn-success btn-delivery" onclick="printDelivery()">
              <i class="icon-truck"></i> Imprimer Bordereau de Livraison
            </button>
          </div>
        </div>

      </div>
    </div>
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
function printInvoice() {
  document.getElementById('printAreaDelivery').style.display = 'none';
  document.getElementById('printAreaInvoice').style.display  = 'block';
  window.print();
  setTimeout(function() {
    document.getElementById('printAreaInvoice').style.display  = 'block';
    document.getElementById('printAreaDelivery').style.display = 'none';
  }, 100);
}
function printDelivery() {
  document.getElementById('printAreaInvoice').style.display  = 'none';
  document.getElementById('printAreaDelivery').style.display = 'block';
  window.print();
  setTimeout(function() {
    document.getElementById('printAreaInvoice').style.display  = 'block';
    document.getElementById('printAreaDelivery').style.display = 'none';
  }, 100);
}
</script>

<?php if ($printAutomatically): ?>
<script>
window.onload = function() {
  setTimeout(function() { window.print(); }, 1000);
};
</script>
<?php endif; ?>

<script src="js/qrcode.js"></script>
<script src="js/qr_bordereau.js"></script>

</body>
</html>
<?php } ?>