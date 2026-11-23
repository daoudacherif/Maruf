<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
session_start();

include('includes/dbconnection.php');

if (strlen($_SESSION['imsaid']) == 0) {
  header('location:logout.php');
  exit;
}
$billingid = mysqli_real_escape_string($con, $_SESSION['invoiceid']);

// ✅ CODE DE DEBUG - À AJOUTER TEMPORAIREMENT
error_log("DEBUG invoice.php - Session invoiceid: " . $_SESSION['invoiceid']);
error_log("DEBUG invoice.php - billingid après escape: " . $billingid);

// Vérifier ce qui existe réellement dans la base
$debugQuery = mysqli_query($con, "SELECT BillingNumber FROM tblcustomer ORDER BY ID DESC LIMIT 5");
error_log("DEBUG - Dernières factures dans tblcustomer:");
while($d = mysqli_fetch_assoc($debugQuery)) {
    error_log("  - BillingNumber: [" . $d['BillingNumber'] . "]");
}

$debugQuery2 = mysqli_query($con, "SELECT DISTINCT BillingId FROM tblcart WHERE BillingId IS NOT NULL ORDER BY CAST(BillingId AS UNSIGNED) DESC LIMIT 5");
error_log("DEBUG - Dernières factures dans tblcart:");
while($d = mysqli_fetch_assoc($debugQuery2)) {
    error_log("  - BillingId: [" . $d['BillingId'] . "]");
}

// ✅ CORRECTION: Garder le format string avec les zéros et sécuriser
$billingid = mysqli_real_escape_string($con, $_SESSION['invoiceid']);

// Vérifier si la facture existe d'abord
$checkInvoice = mysqli_query($con, "SELECT * FROM tblcustomer WHERE BillingNumber='$billingid'");

if (!$checkInvoice || mysqli_num_rows($checkInvoice) === 0) {
    echo "<script>alert('Facture introuvable. Numéro: $billingid'); window.location.href='dashboard.php';</script>";
    exit;
}

// Vérifier si la facture a été signée
$signQuery = mysqli_query($con, "SELECT * FROM tbl_invoice_signatures 
                                 WHERE billing_number='$billingid' AND signed_at IS NOT NULL 
                                 ORDER BY signed_at DESC LIMIT 1");
$signature = mysqli_num_rows($signQuery) > 0 ? mysqli_fetch_assoc($signQuery) : null;

// Récupérer les infos client
$ret = mysqli_query($con, "SELECT DISTINCT 
                          tblcustomer.CustomerName,
                          tblcustomer.MobileNumber,
                          tblcustomer.ModeofPayment,
                          tblcustomer.BillingDate,
                          tblcustomer.Discount,
                          tblcustomer.FinalAmount,
                          tblcustomer.Paid,
                          tblcustomer.Dues
                        FROM 
                          tblcustomer
                        WHERE 
                          tblcustomer.BillingNumber='$billingid'");

// Vérifier si des données ont été retournées
if (!$ret || mysqli_num_rows($ret) === 0) {
    echo "<script>alert('Impossible de récupérer les données de la facture $billingid'); window.location.href='dashboard.php';</script>";
    exit;
}

$customerData = mysqli_fetch_assoc($ret);

// Valeurs par défaut si NULL
$customerData['CustomerName'] = $customerData['CustomerName'] ?? 'N/A';
$customerData['MobileNumber'] = $customerData['MobileNumber'] ?? 'N/A';
$customerData['ModeofPayment'] = $customerData['ModeofPayment'] ?? 'N/A';
$customerData['BillingDate'] = $customerData['BillingDate'] ?? date('Y-m-d');
$customerData['Discount'] = floatval($customerData['Discount'] ?? 0);
$customerData['FinalAmount'] = floatval($customerData['FinalAmount'] ?? 0);
$customerData['Paid'] = floatval($customerData['Paid'] ?? 0);
$customerData['Dues'] = floatval($customerData['Dues'] ?? 0);
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<title>Système de Gestion d'Inventaire || Facture</title>
<?php include_once('includes/cs.php');?>
<?php include_once('includes/responsive.php'); ?>
<style>
  .invoice-box {
    background-color: #f9f9f9;
    border: 1px solid #ddd;
    border-radius: 4px;
    padding: 15px;
    margin-bottom: 20px;
  }
  .invoice-header {
    border-bottom: 1px solid #eee;
    padding-bottom: 10px;
    margin-bottom: 15px;
  }
  .invoice-total {
    font-weight: bold;
    color: #d9534f;
  }
  .customer-info td, .customer-info th {
    padding: 8px;
  }
  .company-header {
    text-align: center;
    margin-bottom: 20px;
    border-bottom: 2px solid #333;
    padding-bottom: 15px;
  }
  .company-title {
    font-size: 18px;
    font-weight: bold;
    margin-bottom: 5px;
    text-transform: uppercase;
  }
  .company-subtitle {
    font-size: 14px;
    margin-bottom: 10px;
  }
  .company-contact {
    font-size: 12px;
    text-align: center;
  }
  .invoice-footer {
    text-align: center;
    margin-top: 30px;
    padding-top: 15px;
    border-top: 1px solid #ddd;
    font-size: 12px;
    color: #666;
  }
  .signature-section {
    margin-top: 40px;
    margin-bottom: 30px;
    padding: 20px 0;
    border-top: 1px solid #ddd;
  }
  .signature-container {
    display: flex;
    justify-content: space-between;
    align-items: center;
    width: 100%;
  }
  .signature-box {
    text-align: center;
    padding: 15px;
    flex: 1;
    margin: 0 10px;
  }
  .signature-label {
    font-weight: bold;
    font-size: 14px;
    margin-bottom: 30px;
    color: #333;
  }
  .signature-date {
    font-size: 12px;
    color: #666;
    margin-top: 10px;
  }
  .signature-image {
    max-width: 200px;
    border: 1px solid #ddd;
    padding: 5px;
    margin: 10px auto;
    display: block;
  }
  .print-buttons {
    text-align: center;
    margin-top: 20px;
  }
  .btn-delivery {
    background-color: #5cb85c !important;
    border-color: #4cae4c !important;
  }
  .btn-delivery:hover {
    background-color: #449d44 !important;
    border-color: #398439 !important;
  }
  .btn-whatsapp {
    background-color: #25D366 !important;
    border-color: #25D366 !important;
    color: white !important;
  }
  .btn-whatsapp:hover {
    background-color: #128C7E !important;
  }
  .btn-signature {
    background-color: #6c757d !important;
    border-color: #6c757d !important;
    color: white !important;
  }
  .btn-signature:hover {
    background-color: #5a6268 !important;
  }
  .signature-alert {
    background-color: #d4edda;
    border: 1px solid #c3e6cb;
    color: #155724;
    padding: 15px;
    border-radius: 5px;
    margin-bottom: 20px;
  }
  .signature-alert h4 {
    margin: 0 0 10px 0;
    font-size: 16px;
  }
  .discount-row {
    color: #5cb85c !important;
  }
  .paid-row {
    color: #337ab7 !important;
  }
  .dues-row {
    color: #f0ad4e !important;
  }
  .delivery-title {
    color: #2E8B57;
  }
  .pdf-loader {
    display: none;
    position: fixed;
    top: 50%;
    left: 50%;
    transform: translate(-50%, -50%);
    background: white;
    padding: 30px;
    border-radius: 8px;
    box-shadow: 0 4px 12px rgba(0,0,0,0.3);
    z-index: 9999;
    text-align: center;
  }
  .pdf-loader.active {
    display: block;
  }
  .overlay {
    display: none;
    position: fixed;
    top: 0;
    left: 0;
    width: 100%;
    height: 100%;
    background: rgba(0,0,0,0.5);
    z-index: 9998;
  }
  .overlay.active {
    display: block;
  }
  
  @media print {
    header, #header, .header, 
    #sidebar, .sidebar, 
    #user-nav, #search, .navbar, 
    footer, #footer, .footer,
    .no-print, #breadcrumb, 
    #content-header, .widget-title,
    .print-buttons, .signature-alert {
      display: none !important;
    }
    
    body {
      background: white !important;
      margin: 0 !important;
      padding: 0 !important;
    }
    
    #content {
      margin: 0 !important;
      padding: 0 !important;
      width: 100% !important;
      left: 0 !important;
      position: relative !important;
    }
    
    .widget-box, .invoice-box {
      border: none !important;
      box-shadow: none !important;
      margin: 0 !important;
      padding: 0 !important;
      background: none !important;
    }
    
    table { page-break-inside: auto; }
    tr { page-break-inside: avoid; page-break-after: auto; }
    thead { display: table-header-group; }
    
    .signature-section {
      margin-top: 30px !important;
      margin-bottom: 20px !important;
      padding: 15px 0 !important;
      border-top: 2px solid #000 !important;
      page-break-inside: avoid;
    }
    
    .delivery-title {
      color: #2E8B57 !important;
    }
    
    * {
      color: black !important;
      text-shadow: none !important;
      filter: none !important;
    }
  }
</style>
</head>
<body>
<!-- Loader PDF -->
<div class="overlay" id="pdfOverlay"></div>
<div class="pdf-loader" id="pdfLoader">
  <h4>Génération en cours...</h4>
  <p>Veuillez patienter</p>
</div>

<div class="no-print">
  <?php include_once('includes/header.php');?>
  <?php include_once('includes/sidebar.php');?>
</div>

<div id="content">
  <div id="content-header" class="no-print">
    <div id="breadcrumb">
      <a href="dashboard.php" class="tip-bottom"><i class="icon-home"></i> Accueil</a>
      <a href="#" class="current">Facture</a>
    </div>
    <h1>Facture</h1>
  </div>
  
  <div class="container-fluid">
    <hr class="no-print">
    <div class="row-fluid">
      <div class="span12">
        
        <!-- Alerte si signature reçue -->
        <?php if ($signature): ?>
        <div class="signature-alert no-print">
          <h4>✅ Facture signée par le client</h4>
          <p><strong>Date de signature :</strong> <?php echo date('d/m/Y à H:i', strtotime($signature['signed_at'])); ?></p>
          <p><strong>Signature :</strong></p>
          <img src="<?php echo htmlspecialchars($signature['signature_data']); ?>" 
               alt="Signature client" class="signature-image">
        </div>
        <?php endif; ?>
        
        <!-- Zone d'impression pour la facture -->
        <div id="printAreaInvoice">
          <div class="company-header">
            <div class="company-info">
              <div class="company-title">BAH - MAROUF</div>
              <div class="company-subtitle">Vendeur de Matériaux de Constructions</div>
              <div class="company-contact">
                Tél : (+224) 622 49 55 25 / 664 86 63 03 / 655 77 15 15 / 662 77 07 07<br>
                A Sonfonia T7 - Conakry<br>
                République de Guinée
              </div>
            </div>
          </div>
          
          <div class="invoice-box">
            <div class="invoice-header">
              <h3>Facture #<?php echo htmlspecialchars($billingid); ?></h3>
            </div>

            <?php
            $formattedDate = date("d/m/Y", strtotime($customerData['BillingDate']));
            $discount = $customerData['Discount'];
            $finalAmount = $customerData['FinalAmount'];
            $paid = $customerData['Paid'];
            $dues = $customerData['Dues'];
            ?>
            <div class="customer-info">
              <table class="table" width="100%" border="1">
                <tr>
                  <th width="25%">Nom du client:</th>
                  <td width="25%"><?php echo htmlspecialchars($customerData['CustomerName']); ?></td>
                  <th width="25%">Numéro du client:</th>
                  <td width="25%"><?php echo htmlspecialchars($customerData['MobileNumber']); ?></td>
                </tr>
                <tr>
                  <th>Mode de paiement:</th>
                  <td colspan="3"><?php echo htmlspecialchars($customerData['ModeofPayment']); ?></td>
                </tr>
                <tr>
                  <th>Date:</th>
                  <td colspan="3"><?php echo $formattedDate; ?></td>
                </tr>
                <tr>
                  <th>Remise (Discount):</th>
                  <td colspan="3"><?php echo number_format($discount, 2); ?> GNF</td>
                </tr>
                <tr>
                  <th>Montant final (avec remise):</th>
                  <td colspan="3" style="font-weight: bold; color: #d9534f;">
                    <?php echo number_format($finalAmount, 2); ?> GNF
                  </td>
                </tr>
                <tr>
                  <th>Payé:</th>
                  <td><?php echo number_format($paid, 2); ?> GNF</td>
                  <th>Reste à payer:</th>
                  <td><?php echo number_format($dues, 2); ?> GNF</td>
                </tr>
              </table>
            </div>
            
            <div class="widget-box">
              <div class="widget-title no-print">
                <span class="icon"><i class="icon-th"></i></span>
                <h5>Inventaire des Articles</h5>
              </div>
              <div class="widget-content nopadding">
                <table class="table table-bordered" style="font-size: 15px">
                  <thead>
                    <tr>
                      <th width="5%">N°</th>
                      <th width="30%">Nom du Article</th>
                      <th width="15%">Numéro de modèle</th>
                      <th width="10%">Quantité</th>
                      <th width="15%">Prix unitaire</th>
                      <th width="15%">Total</th>
                    </tr>
                  </thead>
                  <tbody>
                  <?php
                  $ret = mysqli_query($con, "SELECT 
                                            tblproducts.ProductName,
                                            tblproducts.ModelNumber,
                                            tblproducts.Price,
                                            tblcart.ProductQty,
                                            tblcart.Price as CartPrice
                                          FROM 
                                            tblcart
                                          JOIN 
                                            tblproducts ON tblproducts.ID=tblcart.ProductId
                                          WHERE 
                                            tblcart.BillingId='$billingid'");
                  $cnt = 1;
                  $subtotal = 0;

                  while ($row = mysqli_fetch_array($ret)) {
                    $pq = floatval($row['ProductQty']);
                    $ppu = $row['CartPrice'] ? floatval($row['CartPrice']) : floatval($row['Price']);
                    $total = $pq * $ppu;
                  ?>
                    <tr>
                      <td><?php echo $cnt; ?></td>
                      <td><?php echo htmlspecialchars($row['ProductName'] ?? 'N/A'); ?></td>
                      <td><?php echo htmlspecialchars($row['ModelNumber'] ?? 'N/A'); ?></td>
                      <td><?php echo $pq; ?></td>
                      <td><?php echo number_format($ppu, 2); ?></td>
                      <td><?php echo number_format($total, 2); ?></td>
                    </tr>
                  <?php 
                    $cnt++;
                    $subtotal += $total;
                  }
                  $totalAfterDiscount = $subtotal - $discount;
                  ?>
                  
                  <tr>
                    <th colspan="5" style="text-align: right; font-weight: bold; font-size: 15px">Sous-total</th>
                    <th style="text-align: center; font-weight: bold; font-size: 15px"><?php echo number_format($subtotal, 2); ?></th>
                  </tr>
                  
                  <?php if ($discount > 0): ?>
                  <tr class="discount-row">
                    <th colspan="5" style="text-align: right; font-weight: bold; font-size: 15px">Remise (Discount)</th>
                    <th style="text-align: center; font-weight: bold; font-size: 15px">
                      - <?php echo number_format($discount, 2); ?>
                    </th>
                  </tr>
                  <?php endif; ?>
                  
                  <tr>
                    <th colspan="5" style="text-align: right; color: #d9534f; font-weight: bold; font-size: 15px" class="invoice-total">
                      Total général (après remise)
                    </th>
                    <th style="text-align: center; color: #d9534f; font-weight: bold; font-size: 15px" class="invoice-total">
                      <?php echo number_format($totalAfterDiscount, 2); ?>
                    </th>
                  </tr>
                  
                  <?php if ($paid > 0): ?>
                  <tr class="paid-row">
                    <th colspan="5" style="text-align: right; font-weight: bold; font-size: 15px;">Payé</th>
                    <th style="text-align: center; font-weight: bold; font-size: 15px;">
                      <?php echo number_format($paid, 2); ?>
                    </th>
                  </tr>
                  <?php endif; ?>
                  
                  <?php if ($dues > 0): ?>
                  <tr class="dues-row">
                    <th colspan="5" style="text-align: right; font-weight: bold; font-size: 15px;">Reste à payer</th>
                    <th style="text-align: center; font-weight: bold; font-size: 15px;">
                      <?php echo number_format($dues, 2); ?>
                    </th>
                  </tr>
                  <?php endif; ?>
                  
                  </tbody>
                </table>
                
                <div class="row-fluid">
                  <div class="span12">
                    <p style="margin-top: 20px;">Merci pour votre achat!</p>
                    <p><small>Cette facture a été générée automatiquement par le système.</small></p>
                  </div>
                </div>
              </div>
            </div>
          </div>
          
          <!-- Section des signatures -->
          <div class="signature-section">
            <div class="signature-container">
              <div class="signature-box">
                <p class="signature-label">Signature du Vendeur:</p>
                <p class="signature-date">Date: <?php echo date("d/m/Y"); ?></p>
              </div>
              <div class="signature-box">
                <p class="signature-label">Signature du Client:</p>
                <?php if ($signature): ?>
                  <img src="<?php echo htmlspecialchars($signature['signature_data']); ?>" 
                       alt="Signature" class="signature-image">
                  <p class="signature-date">Signé le: <?php echo date("d/m/Y", strtotime($signature['signed_at'])); ?></p>
                <?php else: ?>
                  <p class="signature-date">Date: <?php echo date("d/m/Y"); ?></p>
                <?php endif; ?>
              </div>
              <div class="signature-box">
                <p class="signature-label">Signature du Chauffeur:</p>
                <p class="signature-date">Date: <?php echo date("d/m/Y"); ?></p>
              </div>
            </div>
          </div>
          
          <div class="invoice-footer">
            <strong>NB : Les marchandises vendues ne sont ni reprises, ni échangées.</strong>
          </div>
        </div>
        
        <!-- Zone d'impression pour le bordereau de livraison -->
        <div id="printAreaDelivery" style="display: none;">
          <div class="company-header">
            <div class="company-info">
              <div class="company-title">BAH - MAROUF</div>
              <div class="company-subtitle">Vendeur de Matériaux de Constructions</div>
              <div class="company-contact">
                Tél : (+224) 622 49 55 25 / 664 86 63 03 / 655 77 15 15 / 662 77 07 07<br>
                A Sonfonia T7 - Conakry<br>
                République de Guinée
              </div>
            </div>
          </div>
          
          <div class="invoice-box">
            <div class="invoice-header" style="overflow:hidden">
              <div class="qr-bordereau" data-code="MAROUF:V:<?php echo htmlspecialchars($billingid); ?>" style="float:right"></div>
              <h3 class="delivery-title">Bordereau de Livraison #<?php echo htmlspecialchars($billingid); ?></h3>
            </div>

            <div class="customer-info">
              <table class="table" width="100%" border="1">
                <tr>
                  <th width="25%">Nom du client:</th>
                  <td width="25%"><?php echo htmlspecialchars($customerData['CustomerName']); ?></td>
                  <th width="25%">Numéro du client:</th>
                  <td width="25%"><?php echo htmlspecialchars($customerData['MobileNumber']); ?></td>
                </tr>
                <tr>
                  <th>Mode de paiement:</th>
                  <td colspan="3"><?php echo htmlspecialchars($customerData['ModeofPayment']); ?></td>
                </tr>
                <tr>
                  <th>Date de livraison:</th>
                  <td colspan="3"><?php echo $formattedDate; ?></td>
                </tr>
                <tr>
                  <th>Remise (Discount):</th>
                  <td colspan="3"><?php echo number_format($discount, 2); ?> GNF</td>
                </tr>
                <tr>
                  <th>Montant total:</th>
                  <td colspan="3" style="font-weight: bold; color: #d9534f;">
                    <?php echo number_format($finalAmount, 2); ?> GNF
                  </td>
                </tr>
              </table>
            </div>
            
            <div class="widget-box">
              <div class="widget-title no-print">
                <span class="icon"><i class="icon-th"></i></span>
                <h5>Articles à Livrer</h5>
              </div>
              <div class="widget-content nopadding">
                <table class="table table-bordered" style="font-size: 15px">
                  <thead>
                    <tr>
                      <th width="5%">N°</th>
                      <th width="30%">Nom du Article</th>
                      <th width="15%">Numéro de modèle</th>
                      <th width="10%">Quantité</th>
                      <th width="15%">Prix unitaire</th>
                      <th width="15%">Total</th>
                    </tr>
                  </thead>
                  <tbody>
                  <?php
                  $ret = mysqli_query($con, "SELECT 
                                            tblproducts.ProductName,
                                            tblproducts.ModelNumber,
                                            tblproducts.Price,
                                            tblcart.ProductQty,
                                            tblcart.Price as CartPrice
                                          FROM 
                                            tblcart
                                          JOIN 
                                            tblproducts ON tblproducts.ID=tblcart.ProductId
                                          WHERE 
                                            tblcart.BillingId='$billingid'");
                  $cnt = 1;
                  $subtotal = 0;

                  while ($row = mysqli_fetch_array($ret)) {
                    $pq = floatval($row['ProductQty']);
                    $ppu = $row['CartPrice'] ? floatval($row['CartPrice']) : floatval($row['Price']);
                    $total = $pq * $ppu;
                  ?>
                    <tr>
                      <td><?php echo $cnt; ?></td>
                      <td><?php echo htmlspecialchars($row['ProductName'] ?? 'N/A'); ?></td>
                      <td><?php echo htmlspecialchars($row['ModelNumber'] ?? 'N/A'); ?></td>
                      <td><?php echo $pq; ?></td>
                      <td><?php echo number_format($ppu, 2); ?></td>
                      <td><?php echo number_format($total, 2); ?></td>
                    </tr>
                  <?php 
                    $cnt++;
                    $subtotal += $total;
                  }
                  $totalAfterDiscount = $subtotal - $discount;
                  ?>
                  
                  <tr>
                    <th colspan="5" style="text-align: right; font-weight: bold; font-size: 15px">Sous-total</th>
                    <th style="text-align: center; font-weight: bold; font-size: 15px"><?php echo number_format($subtotal, 2); ?></th>
                  </tr>
                  
                  <?php if ($discount > 0): ?>
                  <tr class="discount-row">
                    <th colspan="5" style="text-align: right; font-weight: bold; font-size: 15px">Remise (Discount)</th>
                    <th style="text-align: center; font-weight: bold; font-size: 15px">
                      - <?php echo number_format($discount, 2); ?>
                    </th>
                  </tr>
                  <?php endif; ?>
                  
                  <tr>
                    <th colspan="5" style="text-align: right; color: #d9534f; font-weight: bold; font-size: 15px" class="invoice-total">
                      Total général (après remise)
                    </th>
                    <th style="text-align: center; color: #d9534f; font-weight: bold; font-size: 15px" class="invoice-total">
                      <?php echo number_format($totalAfterDiscount, 2); ?>
                    </th>
                  </tr>
                  
                  </tbody>
                </table>
                
                <div class="row-fluid">
                  <div class="span12">
                    <p style="margin-top: 20px;">Merci pour votre confiance!</p>
                    <p><small>Ce bordereau de livraison a été généré automatiquement par le système.</small></p>
                  </div>
                </div>
              </div>
            </div>
          </div>
          
          <!-- Section des signatures pour bordereau -->
          <div class="signature-section">
            <div class="signature-container">
              <div class="signature-box">
                <p class="signature-label">Signature du Vendeur:</p>
                <p class="signature-date">Date: <?php echo date("d/m/Y"); ?></p>
              </div>
              <div class="signature-box">
                <p class="signature-label">Signature du Client:</p>
                <?php if ($signature): ?>
                  <img src="<?php echo htmlspecialchars($signature['signature_data']); ?>" 
                       alt="Signature" class="signature-image">
                  <p class="signature-date">Signé le: <?php echo date("d/m/Y", strtotime($signature['signed_at'])); ?></p>
                <?php else: ?>
                  <p class="signature-date">Date: <?php echo date("d/m/Y"); ?></p>
                <?php endif; ?>
              </div>
              <div class="signature-box">
                <p class="signature-label">Signature du Chauffeur:</p>
                <p class="signature-date">Date: <?php echo date("d/m/Y"); ?></p>
              </div>
            </div>
          </div>
          
          <div class="invoice-footer">
            <strong>NB : Les marchandises vendues ne sont ni reprises, ni échangées.</strong>
          </div>
        </div>
        
        <!-- Boutons d'action -->
        <div class="row-fluid no-print print-buttons">
          <div class="span12 text-center">
            <button class="btn btn-primary btn-print" onclick="printInvoice()">
              <i class="icon-print"></i> Imprimer Facture
            </button>
            
            <button class="btn btn-success btn-delivery" onclick="printDelivery()">
              <i class="icon-truck"></i> Imprimer Bordereau de Livraison
            </button>
            
            <?php if (!empty($customerData['MobileNumber']) && $customerData['MobileNumber'] !== 'N/A'): ?>
            <button class="btn btn-whatsapp" onclick="sendWhatsApp()">
              <i class="icon-comment"></i> Envoyer par WhatsApp
            </button>
            
            <?php if (!$signature): ?>
            <button class="btn btn-signature" onclick="sendSignatureLink()">
              <i class="icon-edit"></i> Demander signature
            </button>
            <?php endif; ?>
            <?php endif; ?>
          </div>
        </div>
      </div>
    </div>
  </div>
</div>

<div class="no-print">
  <?php include_once('includes/footer.php');?>
</div>

<script src="js/jquery.min.js"></script>
<script src="js/bootstrap.min.js"></script>
<script src="js/matrix.js"></script>

<script>
// Fonction pour imprimer la facture
function printInvoice() {
  document.getElementById('printAreaDelivery').style.display = 'none';
  document.getElementById('printAreaInvoice').style.display = 'block';
  window.print();
  setTimeout(function() {
    document.getElementById('printAreaInvoice').style.display = 'block';
    document.getElementById('printAreaDelivery').style.display = 'none';
  }, 100);
}

// Fonction pour imprimer le bordereau de livraison
function printDelivery() {
  document.getElementById('printAreaInvoice').style.display = 'none';
  document.getElementById('printAreaDelivery').style.display = 'block';
  window.print();
  setTimeout(function() {
    document.getElementById('printAreaInvoice').style.display = 'block';
    document.getElementById('printAreaDelivery').style.display = 'none';
  }, 100);
}

function sendWhatsApp() {
  var billingId = '<?php echo $billingid; ?>';
  var customerPhone = '<?php echo addslashes($customerData['MobileNumber']); ?>';
  var customerName = '<?php echo addslashes($customerData['CustomerName']); ?>';
  
  document.getElementById('pdfOverlay').classList.add('active');
  document.getElementById('pdfLoader').classList.add('active');
  
  fetch('invoice_pdf.php?id=' + billingId)
    .then(response => response.json())
    .then(data => {
      document.getElementById('pdfOverlay').classList.remove('active');
      document.getElementById('pdfLoader').classList.remove('active');
      
      if (data.success) {
        var cleanPhone = customerPhone.replace(/[\s\-\(\)]/g, '');
        if (!cleanPhone.startsWith('+')) {
          cleanPhone = cleanPhone.startsWith('224') ? '+' + cleanPhone :
                       cleanPhone.startsWith('0') ? '+224' + cleanPhone.substring(1) :
                       '+224' + cleanPhone;
        }
        
        var message = '🎉 *BAH - MAROUF - Facture #' + billingId + '*\n\n';
        message += '👤 Client: ' + customerName + '\n';
        message += '💰 Montant: <?php echo number_format($finalAmount, 0); ?> GNF\n';
        message += '📅 Date: <?php echo $formattedDate; ?>\n\n';
        message += '📄 *Téléchargez votre facture PDF ici:*\n';
        message += data.fullUrl + '\n\n';
        message += '✅ Cliquez sur le lien ci-dessus\n\n';
        message += '📞 BAH - MAROUF - Tel: 622 49 55 25';
        
        var whatsappURL = 'https://wa.me/' + cleanPhone + '?text=' + encodeURIComponent(message);
        window.open(whatsappURL, '_blank');
      } else {
        alert('Erreur: ' + (data.message || 'Erreur inconnue'));
      }
    })
    .catch(error => {
      document.getElementById('pdfOverlay').classList.remove('active');
      document.getElementById('pdfLoader').classList.remove('active');
      console.error('Erreur:', error);
      alert('Erreur lors de la génération du PDF');
    });
}

function sendSignatureLink() {
  var billingId = '<?php echo $billingid; ?>';
  var customerPhone = '<?php echo addslashes($customerData['MobileNumber']); ?>';
  var customerName = '<?php echo addslashes($customerData['CustomerName']); ?>';
  
  if (confirm('Envoyer un lien de signature au client par WhatsApp ?')) {
    document.getElementById('pdfOverlay').classList.add('active');
    document.getElementById('pdfLoader').classList.add('active');
    
    fetch('generate_invoice_signature_link.php', {
      method: 'POST',
      headers: {'Content-Type': 'application/json'},
      body: JSON.stringify({ billing_number: billingId })
    })
    .then(response => response.json())
    .then(data => {
      document.getElementById('pdfOverlay').classList.remove('active');
      document.getElementById('pdfLoader').classList.remove('active');
      
      if (data.success) {
        var cleanPhone = customerPhone.replace(/[\s\-\(\)]/g, '');
        if (!cleanPhone.startsWith('+')) {
          cleanPhone = cleanPhone.startsWith('224') ? '+' + cleanPhone :
                       cleanPhone.startsWith('0') ? '+224' + cleanPhone.substring(1) :
                       '+224' + cleanPhone;
        }
        
        var message = '📝 *BAH - MAROUF - Signature de Facture*\n\n';
        message += 'Bonjour ' + customerName + ',\n\n';
        message += 'Veuillez signer votre facture #' + billingId + ' en cliquant sur ce lien:\n\n';
        message += '✍️ ' + data.signature_url + '\n\n';
        message += 'Montant: <?php echo number_format($finalAmount, 0); ?> GNF\n\n';
        message += 'Merci!\nBAH - MAROUF - Tel: 622 49 55 25';
        
        var whatsappURL = 'https://wa.me/' + cleanPhone + '?text=' + encodeURIComponent(message);
        window.open(whatsappURL, '_blank');
        
        alert('Lien de signature généré et envoyé !');
      } else {
        alert('Erreur: ' + data.message);
      }
    })
    .catch(error => {
      document.getElementById('pdfOverlay').classList.remove('active');
      document.getElementById('pdfLoader').classList.remove('active');
      console.error('Erreur:', error);
      alert('Erreur lors de la génération du lien');
    });
  }
}
</script>
<script src="js/qrcode.js"></script>
<script src="js/qr_bordereau.js"></script>

</body>
</html>