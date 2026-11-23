<?php
session_start();
error_reporting(0);
include('includes/dbconnection.php');
if (strlen($_SESSION['imsaid']==0)) {
  header('location:logout.php');
} else {
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<title>Système de Gestion d'Inventaire || Rechercher Facture</title>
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
  .search-form {
    background-color: #f5f5f5;
    padding: 15px;
    border-radius: 4px;
    margin-bottom: 20px;
  }
  .customer-info td, .customer-info th {
    padding: 8px;
  }
  .print-header {
    display: none;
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
  .company-contact .left-info {
    text-align: center;
  }
  
  .credit-badge {
    display: inline-block;
    padding: 3px 7px;
    background-color: #f0ad4e;
    color: white;
    border-radius: 3px;
    font-size: 12px;
    margin-left: 10px;
  }
  .credit-badge, .cash-badge {
    padding: 5px 12px;
    font-size: 14px;
    font-weight: bold;
    text-transform: uppercase;
    vertical-align: middle;
  }
  .credit-badge { background-color: #d9534f; }
  .cash-badge {
    display: inline-block;
    background-color: #5cb85c;
    color: white;
    border-radius: 3px;
    margin-left: 10px;
  }
  
  .dues-info {
    background-color: #fff3cd;
    padding: 10px;
    border: 1px solid #ffeeba;
    border-radius: 4px;
    margin-top: 10px;
    margin-bottom: 10px;
  }
  
  .payment-label {
    font-weight: bold;
    color: #856404;
  }

  .signature-section {
    margin-top: 40px;
    margin-bottom: 30px;
    padding: 20px 0;
    border-top: 1px solid #ddd;
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    flex-wrap: wrap;
  }
  
  .signature-box {
    text-align: center;
    padding: 15px;
    margin: 0 5px;
    flex: 1;
    min-width: 200px;
  }
  
  .signature-label {
    font-weight: bold;
    font-size: 14px;
    margin-bottom: 15px;
    color: #333;
  }
  
  .signature-line {
    border-bottom: 2px solid #333;
    height: 50px;
    margin-bottom: 10px;
    position: relative;
  }
  
  .signature-date {
    font-size: 12px;
    color: #666;
    margin-top: 10px;
  }
  
  .signature-image {
    max-width: 200px;
    max-height: 80px;
    border: 1px solid #ddd;
    padding: 5px;
    margin: 10px auto;
    display: block;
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

  .invoice-footer {
    text-align: center;
    margin-top: 20px;
    padding-top: 15px;
    border-top: 1px solid #ddd;
    font-size: 12px;
    color: #666;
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
    .signature-alert {
      display: none !important;
    }
    
    .print-header {
      display: block;
      text-align: center;
      margin-bottom: 20px;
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
    
    .container-fluid {
      padding: 0 !important;
      margin: 0 !important;
      width: 100% !important;
    }
    
    .row-fluid .span12 {
      width: 100% !important;
      margin: 0 !important;
      float: none !important;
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
    tfoot { display: table-footer-group; }
    
    hr, br.print-hidden {
      display: none !important;
    }
    
    * {
      color: black !important;
      text-shadow: none !important;
      filter: none !important;
      -ms-filter: none !important;
    }
    
    .invoice-total {
      color: #d9534f !important;
    }
    
    a, a:visited {
      text-decoration: underline;
    }
    a[href]:after {
      content: "";
    }
    
    .credit-badge, .cash-badge {
      border: 1px solid #000;
      background-color: transparent !important;
      color: #000 !important;
    }
    
    .dues-info {
      background-color: transparent !important;
      border: 1px dashed #000 !important;
    }
    
    .payment-label {
      color: #000 !important;
    }

    .signature-section {
      margin-top: 30px !important;
      margin-bottom: 20px !important;
      padding: 15px 0 !important;
      border-top: 2px solid #000 !important;
      page-break-inside: avoid;
      display: flex !important;
      justify-content: space-between !important;
    }
    
    .signature-box {
      padding: 10px !important;
      flex: 1 !important;
    }
    
    .signature-label {
      color: black !important;
      font-weight: bold !important;
      font-size: 12px !important;
    }
    
    .signature-line {
      border-bottom: 2px solid #000 !important;
      height: 40px !important;
    }
    
    .signature-date {
      color: black !important;
      font-size: 10px !important;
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
    <div id="breadcrumb"> <a href="dashboard.php" title="Aller à l'accueil" class="tip-bottom"><i class="icon-home"></i> Accueil</a> <a href="invoice-search.php" class="current">Rechercher Facture</a> </div>
    <h1>Rechercher Facture</h1>
  </div>
  
  <div class="container-fluid">
    <hr class="no-print">
    <div class="row-fluid">
      <div class="span12">
        <!-- Formulaire de recherche -->
        <div class="widget-box search-form no-print">
          <div class="widget-title">
            <span class="icon"><i class="icon-search"></i></span>
            <h5>Rechercher une Facture</h5>
          </div>
          <div class="widget-content">
            <form method="post" class="form-horizontal">
              <div class="control-group">
                <label class="control-label">Rechercher par :</label>
                <div class="controls">
                  <input type="text" class="span6" name="searchdata" id="searchdata" value="<?php echo isset($_POST['searchdata']) ? htmlspecialchars($_POST['searchdata']) : (isset($_GET['invoice']) ? htmlspecialchars($_GET['invoice']) : ''); ?>" required='true' placeholder="Numéro de facture ou numéro de mobile"/>
                  <button class="btn btn-primary" type="submit" name="search"><i class="icon-search"></i> Rechercher</button>
                </div>
              </div>
            </form>
          </div>
        </div>
      
        <?php
        // Recherche via formulaire (POST) ou via lien direct ?invoice=NUMERO (ex: rapport financier)
        $searchRequested = isset($_POST['search']) || (isset($_GET['invoice']) && $_GET['invoice'] !== '');
        if($searchRequested) {
          $sdata = mysqli_real_escape_string($con, isset($_POST['search']) ? $_POST['searchdata'] : $_GET['invoice']);
        ?>
        <div class="no-print">
          <h4 align="center">Résultat pour le mot-clé "<?php echo htmlspecialchars($sdata); ?>"</h4>
        </div>
        
        <?php
          $stmt = mysqli_prepare($con, "SELECT DISTINCT 
                                      tblcustomer.CustomerName,
                                      tblcustomer.MobileNumber,
                                      tblcustomer.ModeofPayment,
                                      tblcustomer.BillingDate,
                                      tblcustomer.BillingNumber,
                                      tblcustomer.FinalAmount,
                                      tblcustomer.Paid,
                                      tblcustomer.Dues
                                    FROM 
                                      tblcustomer
                                    LEFT JOIN 
                                      tblcart ON tblcustomer.BillingNumber = tblcart.BillingId
                                    LEFT JOIN 
                                      tblcreditcart ON tblcustomer.BillingNumber = tblcreditcart.BillingId
                                    WHERE 
                                      tblcustomer.BillingNumber = ? OR tblcustomer.MobileNumber = ?
                                    LIMIT 1");
        
        mysqli_stmt_bind_param($stmt, "ss", $sdata, $sdata);
        mysqli_stmt_execute($stmt);
        $customerResult = mysqli_stmt_get_result($stmt);
        
        if(mysqli_num_rows($customerResult) > 0) {
          $customerRow = mysqli_fetch_assoc($customerResult);
          $invoiceid = $customerRow['BillingNumber'];
          $finalAmount = $customerRow['FinalAmount'];
          $paidAmount = $customerRow['Paid'];
          $duesAmount = $customerRow['Dues'];
          $formattedDate = date("d/m/Y", strtotime($customerRow['BillingDate']));
          
          // Vérifier si la facture a été signée
          $signQuery = mysqli_query($con, "SELECT * FROM tbl_invoice_signatures 
                                           WHERE billing_number='$invoiceid' AND signed_at IS NOT NULL 
                                           ORDER BY signed_at DESC LIMIT 1");
          $signature = mysqli_num_rows($signQuery) > 0 ? mysqli_fetch_assoc($signQuery) : null;
          
          $isCredit = ($customerRow['Dues'] > 0 || $customerRow['ModeofPayment'] == 'credit');
          
          $checkCreditCart = mysqli_query($con, "SELECT COUNT(*) as count FROM tblcreditcart WHERE BillingId='$invoiceid'");
          $checkRegularCart = mysqli_query($con, "SELECT COUNT(*) as count FROM tblcart WHERE BillingId='$invoiceid'");
          
          $creditItems = 0;
          $regularItems = 0;
          
          if ($rowCredit = mysqli_fetch_assoc($checkCreditCart)) {
            $creditItems = $rowCredit['count'];
          }
          
          if ($rowRegular = mysqli_fetch_assoc($checkRegularCart)) {
            $regularItems = $rowRegular['count'];
          }
          
          $useTable = ($creditItems > 0) ? 'tblcreditcart' : 'tblcart';
        ?>
        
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
        
        <div id="printArea">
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
          
          <div class="invoice-box">
            <div class="invoice-header">
              <div class="row-fluid">
                <div class="span6">
                  <h3>
                    Facture #<?php echo htmlspecialchars($invoiceid); ?>
                    <?php if ($isCredit): ?>
                    <span class="credit-badge">Vente à Terme<?php echo ($duesAmount > 0) ? ' — Non soldée' : ' — Soldée'; ?></span>
                    <?php else: ?>
                    <span class="cash-badge">Comptant</span>
                    <?php endif; ?>
                  </h3>
                  <p>Date: <?php echo $formattedDate; ?></p>
                </div>
                <div class="span6 text-right">
                  <h4>Système de Gestion d'Inventaire</h4>
                  <p>Facture Recherchée</p>
                </div>
              </div>
            </div>
            
            <table class="table customer-info">
              <tr>
                <th width="25%">Nom du client:</th>
                <td width="25%"><?php echo htmlspecialchars($customerRow['CustomerName']); ?></td>
                <th width="25%">Numéro de mobile:</th>
                <td width="25%"><?php echo htmlspecialchars($customerRow['MobileNumber']); ?></td>
              </tr>
              <tr>
                <th>Type de vente:</th>
                <td><strong><?php echo $isCredit ? 'À TERME (crédit)' : 'COMPTANT'; ?></strong></td>
                <th>Mode de paiement:</th>
                <td><?php echo htmlspecialchars($customerRow['ModeofPayment']); ?></td>
              </tr>
            </table>
            
            <?php if ($isCredit): ?>
            <div class="dues-info">
              <div class="row-fluid">
                <div class="span4">
                  <span class="payment-label">Montant total:</span> 
                  <span class="payment-value"><?php echo number_format($finalAmount, 2); ?> GNF</span>
                </div>
                <div class="span4">
                  <span class="payment-label">Montant payé:</span> 
                  <span class="payment-value"><?php echo number_format($paidAmount, 2); ?> GNF</span>
                </div>
                <div class="span4">
                  <span class="payment-label">Reste à payer:</span> 
                  <span class="payment-value"><?php echo number_format($duesAmount, 2); ?> GNF</span>
                </div>
              </div>
            </div>
            <?php endif; ?>
          
            <div class="widget-box">
              <div class="widget-title no-print"> 
                <span class="icon"><i class="icon-th"></i></span>
                <h5>Détails des produits</h5>
              </div>
              <div class="widget-content nopadding">
                <table class="table table-bordered table-striped">
                  <thead>
                    <tr>
                      <th width="5%">N°</th>
                      <th width="35%">Nom du produit</th>
                      <th width="15%">Référence</th>
                      <th width="10%">Quantité</th>
                      <th width="15%">Prix unitaire</th>
                      <th width="20%">Total</th>
                    </tr>
                  </thead>
                  <tbody>
                  <?php
                  $stmt = mysqli_prepare($con, "SELECT 
                                              tblproducts.ProductName,
                                              tblproducts.ModelNumber,
                                              tblproducts.Price,
                                              $useTable.ProductQty,
                                              $useTable.Price as CartPrice
                                            FROM 
                                              $useTable
                                            JOIN 
                                              tblproducts ON $useTable.ProductId = tblproducts.ID
                                            WHERE 
                                              $useTable.BillingId = ?
                                            ORDER BY
                                              tblproducts.ProductName ASC");
                  
                  mysqli_stmt_bind_param($stmt, "s", $invoiceid);
                  mysqli_stmt_execute($stmt);
                  $productResult = mysqli_stmt_get_result($stmt);
                  
                  if(mysqli_num_rows($productResult) > 0) {
                    $cnt = 1;
                    $gtotal = 0;
                    
                    while($productRow = mysqli_fetch_assoc($productResult)) {
                      $pq = $productRow['ProductQty'];
                      $ppu = $productRow['CartPrice'] ?: $productRow['Price'];
                      $total = $pq * $ppu;
                      $gtotal += $total;
                  ?>
                    <tr>
                      <td><?php echo $cnt; ?></td>
                      <td><?php echo htmlspecialchars($productRow['ProductName']); ?></td>
                      <td><?php echo htmlspecialchars($productRow['ModelNumber']); ?></td>
                      <td><?php echo $pq; ?></td>
                      <td><?php echo number_format($ppu, 2); ?></td>
                      <td><?php echo number_format($total, 2); ?></td>
                    </tr>
                  <?php
                      $cnt++;
                    }
                    $displayTotal = $finalAmount ?: $gtotal;
                  ?>
                    <tr>
                      <th colspan="5" class="text-right invoice-total">Total général</th>
                      <th class="invoice-total"><?php echo number_format($displayTotal, 2); ?></th>
                    </tr>
                  <?php 
                  } else { 
                  ?>
                    <tr>
                      <td colspan="6" class="text-center">Aucun produit trouvé pour cette facture</td>
                    </tr>
                  <?php 
                  } 
                  ?>
                  </tbody>
                </table>
              </div>
            </div>
            
            <div class="row-fluid">
              <div class="span12">
                <p style="margin-top: 20px;">Merci pour votre achat!</p>
                <p><small>Cette facture a été générée automatiquement par le système.</small></p>
              </div>
            </div>
          </div>

          <!-- Section des signatures - Version corrigée avec flexbox pour meilleur alignement horizontal -->
          <div class="signature-section">
            <div class="signature-box">
              <p class="signature-label">Signature du Vendeur:</p>
              <div class="signature-line"></div>
              <p class="signature-date">Date: <?php echo date("d/m/Y"); ?></p>
            </div>
            <div class="signature-box">
              <p class="signature-label">Signature du Client:</p>
              <?php if ($signature): ?>
                <img src="<?php echo htmlspecialchars($signature['signature_data']); ?>" 
                     alt="Signature" class="signature-image">
                <p class="signature-date">Signé le: <?php echo date("d/m/Y", strtotime($signature['signed_at'])); ?></p>
              <?php else: ?>
                <div class="signature-line"></div>
                <p class="signature-date">Date: <?php echo date("d/m/Y"); ?></p>
              <?php endif; ?>
            </div>
            <div class="signature-box">
              <p class="signature-label">Signature du Chauffeur:</p>
              <div class="signature-line"></div>
              <p class="signature-date">Date: <?php echo date("d/m/Y"); ?></p>
            </div>
          </div>

          <div class="invoice-footer">
            <strong>NB : Les marchandises vendues ne sont ni reprises, ni échangées.</strong>
          </div>
            
          <!-- Boutons d'action -->
          <div class="row-fluid no-print" style="margin-top: 20px;">
            <div class="span12 text-center">
              <button class="btn btn-primary" onclick="window.print();">
                <i class="icon-print"></i> Imprimer Facture
              </button>
              
              <?php if (!empty($customerRow['MobileNumber'])): ?>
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
        <?php 
        } else { 
        ?>
          <div class="alert alert-error">
            <button class="close" data-dismiss="alert">×</button>
            <strong>Erreur!</strong> Aucune facture trouvée pour ce numéro de facture ou numéro de mobile.
          </div>
        <?php 
        }
        } 
        ?>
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

<?php if(!empty($searchRequested) && isset($customerResult) && mysqli_num_rows($customerResult) > 0): ?>
<script>
function sendWhatsApp() {
  var billingId = '<?php echo $invoiceid; ?>';
  var customerPhone = '<?php echo addslashes($customerRow['MobileNumber']); ?>';
  var customerName = '<?php echo addslashes($customerRow['CustomerName']); ?>';
  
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
  var billingId = '<?php echo $invoiceid; ?>';
  var customerPhone = '<?php echo addslashes($customerRow['MobileNumber']); ?>';
  var customerName = '<?php echo addslashes($customerRow['CustomerName']); ?>';
  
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
<?php endif; ?>

</body>
</html>
<?php } ?>