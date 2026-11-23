<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
session_start();

include('includes/dbconnection.php');

if (strlen($_SESSION['imsaid']) == 0) {
  header('location:logout.php');
  exit;
}

// Récupérer l'ID de la proforma depuis l'URL
$proformaId = isset($_GET['id']) ? intval($_GET['id']) : 0;

if ($proformaId <= 0) {
  echo "<script>alert('Proforma invalide.'); window.location.href='proformat.php?tab=list';</script>";
  exit;
}

// Récupérer les détails de la proforma
$pfQuery = mysqli_query($con, "SELECT p.*, a.AdminName 
                                FROM tbl_proformas p
                                LEFT JOIN tbladmin a ON a.ID = p.created_by
                                WHERE p.id = '$proformaId'");

if (!$pfQuery || mysqli_num_rows($pfQuery) === 0) {
  echo "<script>alert('Proforma introuvable.'); window.location.href='proformat.php?tab=list';</script>";
  exit;
}

$proforma = mysqli_fetch_assoc($pfQuery);

// Vérifier si la table des signatures existe avant d'y accéder
$signature = null;
$sigTableCheck = mysqli_query($con, "SHOW TABLES LIKE 'tbl_proforma_signatures'");
if ($sigTableCheck && mysqli_num_rows($sigTableCheck) > 0) {
  $signQuery = mysqli_query($con, "SELECT * FROM tbl_proforma_signatures 
                                   WHERE proforma_id='$proformaId' AND signed_at IS NOT NULL 
                                   ORDER BY signed_at DESC LIMIT 1");
  $signature = ($signQuery && mysqli_num_rows($signQuery) > 0) ? mysqli_fetch_assoc($signQuery) : null;
}

// Récupérer les articles de la proforma
$itemsQuery = mysqli_query($con, "SELECT * FROM tbl_proforma_items WHERE proforma_id = '$proformaId'");
$items = [];
while ($row = mysqli_fetch_assoc($itemsQuery)) {
  $items[] = $row;
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<title>Système de Gestion d'Inventaire || Proforma</title>
<?php include_once('includes/cs.php');?>
<?php include_once('includes/responsive.php'); ?>
<style>
  /* Styles interface normale */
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
  .print-buttons {
    text-align: center;
    margin-top: 20px;
  }
  .btn-whatsapp {
    background-color: #25D366 !important;
    border-color: #25D366 !important;
    color: white !important;
  }
  .btn-whatsapp:hover {
    background-color: #128C7E !important;
    border-color: #128C7E !important;
  }
  .btn-signature {
    background-color: #6c757d !important;
    border-color: #6c757d !important;
    color: white !important;
  }
  .btn-signature:hover {
    background-color: #5a6268 !important;
    border-color: #545b62 !important;
  }
  .proforma-title {
    color: #f39c12;
  }
  .discount-row {
    color: #5cb85c !important;
  }
  
  /* Alerte signature */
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
  .signature-image {
    max-width: 300px;
    border: 1px solid #ddd;
    padding: 10px;
    background: white;
    border-radius: 5px;
    margin-top: 10px;
  }
  
  /* Loader pour génération PDF */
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
  
  /* Styles impression */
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
    
    .container-fluid {
      padding: 0 !important;
      margin: 0 !important;
      width: 100% !important;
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
    
    .proforma-title {
      color: #f39c12 !important;
    }
    
    .discount-row {
      color: #006400 !important;
    }
    
    .signature-section {
      margin-top: 30px !important;
      margin-bottom: 20px !important;
      padding: 15px 0 !important;
      border-top: 2px solid #000 !important;
      page-break-inside: avoid;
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
  <h4>Génération du PDF en cours...</h4>
  <p>Veuillez patienter</p>
  <div class="spinner-border" role="status">
    <span class="sr-only">Loading...</span>
  </div>
</div>

<!-- Éléments cachés à l'impression -->
<div class="no-print">
  <?php include_once('includes/header.php');?>
  <?php include_once('includes/sidebar.php');?>
</div>

<div id="content">
  <div id="content-header" class="no-print">
    <div id="breadcrumb">
      <a href="dashboard.php" class="tip-bottom"><i class="icon-home"></i> Accueil</a>
      <a href="proformat.php?tab=list">Proformas</a>
      <a href="#" class="current">Détails Proforma</a>
    </div>
    <h1>Détails de la Proforma</h1>
  </div>
  
  <div class="container-fluid">
    <hr class="no-print">
    <div class="row-fluid">
      <div class="span12">
        
        <!-- Alerte si signature reçue -->
        <?php if ($signature): ?>
        <div class="signature-alert no-print">
          <h4>✅ Proforma signée par le client</h4>
          <p><strong>Date de signature :</strong> <?php echo date('d/m/Y à H:i', strtotime($signature['signed_at'])); ?></p>
          <p><strong>Signature :</strong></p>
          <img src="<?php echo htmlspecialchars($signature['signature_data']); ?>" 
               alt="Signature client" class="signature-image">
        </div>
        <?php endif; ?>
        
        <!-- Zone d'impression -->
        <div id="printAreaProforma">
          <!-- En-tête entreprise -->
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
              <h3 class="proforma-title">Proforma #<?php echo htmlspecialchars($proforma['proforma_number']); ?></h3>
            </div>

            <?php
            $formattedDate   = date("d/m/Y", strtotime($proforma['proforma_date']));
            $formattedExpiry = date("d/m/Y", strtotime($proforma['expiry_date']));
            $discount        = floatval($proforma['discount']);
            $totalAmount     = floatval($proforma['total_amount']);
            $netAmount       = floatval($proforma['net_amount']);
            
            $status    = $proforma['status'];
            $isExpired = in_array($status, ['draft','sent']) && strtotime($proforma['expiry_date']) < strtotime('today');
            $displayStatus = $isExpired ? 'Expirée' : $status;
            $statusLabels  = [
              'draft'     => 'Brouillon',
              'sent'      => 'Envoyée',
              'accepted'  => 'Acceptée',
              'rejected'  => 'Rejetée',
              'converted' => 'Convertie',
              'Expirée'   => 'Expirée'
            ];
            $statusText = $statusLabels[$displayStatus] ?? $displayStatus;
            ?>
            
            <div class="customer-info">
              <table class="table" width="100%" border="1">
                <tr>
                  <th width="25%">Nom du client:</th>
                  <td width="25%"><?php echo htmlspecialchars($proforma['customer_name']); ?></td>
                  <th width="25%">Numéro du client:</th>
                  <td width="25%"><?php echo htmlspecialchars($proforma['customer_contact']); ?></td>
                </tr>
                <tr>
                  <th>Date de la proforma:</th>
                  <td><?php echo $formattedDate; ?></td>
                  <th>Validité:</th>
                  <td><?php echo $proforma['validity_days']; ?> jours (expire le <?php echo $formattedExpiry; ?>)</td>
                </tr>
                <tr>
                  <th>Statut:</th>
                  <td colspan="3">
                    <strong style="color: <?php echo $isExpired ? '#e65100' : '#1565c0'; ?>">
                      <?php echo $statusText; ?>
                    </strong>
                  </td>
                </tr>
                <?php if ($discount > 0): ?>
                <tr>
                  <th>Remise (Discount):</th>
                  <td colspan="3"><?php echo number_format($discount, 2); ?> GNF</td>
                </tr>
                <?php endif; ?>
                <tr>
                  <th>Montant total (avec remise):</th>
                  <td colspan="3" style="font-weight: bold; color: #d9534f;">
                    <?php echo number_format($netAmount, 2); ?> GNF
                  </td>
                </tr>
                <?php if (!empty($proforma['notes'])): ?>
                <tr>
                  <th>Notes:</th>
                  <td colspan="3"><?php echo nl2br(htmlspecialchars($proforma['notes'])); ?></td>
                </tr>
                <?php endif; ?>
                <tr>
                  <th>Créée par:</th>
                  <td colspan="3"><?php echo htmlspecialchars($proforma['AdminName'] ?? 'N/A'); ?></td>
                </tr>
              </table>
            </div>
            
            <div class="widget-box">
              <div class="widget-title no-print">
                <span class="icon"><i class="icon-th"></i></span>
                <h5>Articles de la Proforma</h5>
              </div>
              <div class="widget-content nopadding">
                <table class="table table-bordered" style="font-size: 15px">
                  <thead>
                    <tr>
                      <th width="5%">N°</th>
                      <th width="30%">Nom du Article</th>
                      <th width="10%">Quantité</th>
                      <th width="15%">Prix unitaire</th>
                      <th width="15%">Total</th>
                      <th width="15%">Échéance</th>
                    </tr>
                  </thead>
                  <tbody>
                  <?php
                  $cnt      = 1;
                  $subtotal = 0;
                  $echLabels = [
                    'immediat'     => 'Immédiat',
                    '7_jours'      => '7 jours',
                    '15_jours'     => '15 jours',
                    '30_jours'     => '30 jours',
                    '60_jours'     => '60 jours',
                    '90_jours'     => '90 jours',
                    'personnalise' => 'Personnalisé'
                  ];
                  
                  foreach ($items as $item):
                    $qty       = floatval($item['quantity']);
                    $price     = floatval($item['unit_price']);
                    $lineTotal = $qty * $price;
                    $subtotal += $lineTotal;
                    
                    $echType = $item['type_echeance'];
                    $echText = $echLabels[$echType] ?? $echType;
                    if ($echType === 'personnalise') {
                      $echText .= ' (' . $item['nombre_jours'] . ' jours)';
                    }
                  ?>
                    <tr>
                      <td><?php echo $cnt; ?></td>
                      <td><?php echo htmlspecialchars($item['product_name']); ?></td>
                      <td><?php echo $qty; ?></td>
                      <td><?php echo number_format($price, 2); ?></td>
                      <td><?php echo number_format($lineTotal, 2); ?></td>
                      <td><small><?php echo $echText; ?></small></td>
                    </tr>
                  <?php 
                    $cnt++;
                  endforeach;
                  ?>
                  
                  <!-- Sous-total -->
                  <tr>
                    <th colspan="4" style="text-align: right; font-weight: bold; font-size: 15px">Sous-total</th>
                    <th colspan="2" style="text-align: center; font-weight: bold; font-size: 15px">
                      <?php echo number_format($subtotal, 2); ?>
                    </th>
                  </tr>
                  
                  <!-- Remise -->
                  <?php if ($discount > 0): ?>
                  <tr class="discount-row">
                    <th colspan="4" style="text-align: right; font-weight: bold; font-size: 15px">
                      Remise (Discount)
                    </th>
                    <th colspan="2" style="text-align: center; font-weight: bold; font-size: 15px">
                      - <?php echo number_format($discount, 2); ?>
                    </th>
                  </tr>
                  <?php endif; ?>
                  
                  <!-- Total -->
                  <tr>
                    <th colspan="4" style="text-align: right; color: #d9534f; font-weight: bold; font-size: 15px" class="invoice-total">
                      Total général (après remise)
                    </th>
                    <th colspan="2" style="text-align: center; color: #d9534f; font-weight: bold; font-size: 15px" class="invoice-total">
                      <?php echo number_format($netAmount, 2); ?>
                    </th>
                  </tr>
                  </tbody>
                </table>
                
                <div class="row-fluid">
                  <div class="span12">
                    <p style="margin-top: 20px;">Merci pour votre confiance!</p>
                    <p><small>Cette proforma est valable jusqu'au <?php echo $formattedExpiry; ?>.</small></p>
                  </div>
                </div>
              </div>
            </div>
          </div>
          
          <!-- Signatures -->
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
                       alt="Signature" style="max-width: 200px; border: 1px solid #ddd; padding: 5px;">
                  <p class="signature-date">Signé le: <?php echo date("d/m/Y", strtotime($signature['signed_at'])); ?></p>
                <?php else: ?>
                  <p class="signature-date">Date: <?php echo date("d/m/Y"); ?></p>
                <?php endif; ?>
              </div>
            </div>
          </div>
          
          <!-- Pied de page -->
          <div class="invoice-footer">
            <strong>NB : Les marchandises vendues ne sont ni reprises, ni échangées.</strong>
          </div>
        </div>
        
        <!-- Boutons d'action -->
        <div class="row-fluid no-print print-buttons">
          <div class="span12 text-center">
            <button class="btn btn-primary" onclick="window.print()">
              <i class="icon-print"></i> Imprimer Proforma
            </button>
            
            <?php if (!empty($proforma['customer_contact'])): ?>
            <button class="btn btn-whatsapp" onclick="sendWhatsApp()">
              <i class="icon-comment"></i> Envoyer par WhatsApp
            </button>
            
            <?php if (!$signature): ?>
            <button class="btn btn-signature" onclick="sendSignatureLink()">
              <i class="icon-edit"></i> Demander signature
            </button>
            <?php endif; ?>
            <?php endif; ?>
            
            <a href="proformat.php?tab=list" class="btn">
              <i class="icon-arrow-left"></i> Retour à la liste
            </a>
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
function sendWhatsApp() {
  var proformaId = <?php echo $proformaId; ?>;
  var customerPhone = '<?php echo addslashes($proforma['customer_contact']); ?>';
  var customerName = '<?php echo addslashes($proforma['customer_name']); ?>';
  var proformaNumber = '<?php echo addslashes($proforma['proforma_number']); ?>';
  
  document.getElementById('pdfOverlay').classList.add('active');
  document.getElementById('pdfLoader').classList.add('active');
  
  fetch('proforma_pdf.php?id=' + proformaId)
    .then(response => response.json())
    .then(data => {
      document.getElementById('pdfOverlay').classList.remove('active');
      document.getElementById('pdfLoader').classList.remove('active');
      
      if (data.success) {
        var cleanPhone = customerPhone.replace(/[\s\-\(\)]/g, '');
        if (!cleanPhone.startsWith('+')) {
          if (cleanPhone.startsWith('224')) {
            cleanPhone = '+' + cleanPhone;
          } else if (cleanPhone.startsWith('0')) {
            cleanPhone = '+224' + cleanPhone.substring(1);
          } else {
            cleanPhone = '+224' + cleanPhone;
          }
        }
        
        var message = '🎉 *BAH - MAROUF - Proforma #' + proformaNumber + '*\n\n';
        message += '👤 Client: ' + customerName + '\n';
        message += '💰 Montant: <?php echo number_format($netAmount, 0); ?> GNF\n';
        message += '📅 Valable jusqu\'au: <?php echo $formattedExpiry; ?>\n\n';
        message += '📄 *Téléchargez votre proforma PDF ici:*\n';
        message += data.fullUrl + '\n\n';
        message += '✅ Cliquez sur le lien ci-dessus pour télécharger\n\n';
        message += '📞 BAH - MAROUF\n';
        message += 'Tel: 622 49 55 25 / 664 86 63 03';
        
        var whatsappURL = 'https://wa.me/' + cleanPhone + '?text=' + encodeURIComponent(message);
        window.open(whatsappURL, '_blank');
      } else {
        alert('Erreur lors de la génération du PDF: ' + (data.message || 'Erreur inconnue'));
      }
    })
    .catch(error => {
      document.getElementById('pdfOverlay').classList.remove('active');
      document.getElementById('pdfLoader').classList.remove('active');
      console.error('Erreur:', error);
      alert('Erreur lors de la génération du PDF. Vérifiez la console pour plus de détails.');
    });
}

function sendSignatureLink() {
  var proformaId = <?php echo $proformaId; ?>;
  var customerPhone = '<?php echo addslashes($proforma['customer_contact']); ?>';
  var customerName = '<?php echo addslashes($proforma['customer_name']); ?>';
  var proformaNumber = '<?php echo addslashes($proforma['proforma_number']); ?>';
  
  if (confirm('Envoyer un lien de signature au client par WhatsApp ?')) {
    document.getElementById('pdfOverlay').classList.add('active');
    document.getElementById('pdfLoader').classList.add('active');
    
    fetch('generate_signature_link.php', {
      method: 'POST',
      headers: {'Content-Type': 'application/json'},
      body: JSON.stringify({ proforma_id: proformaId })
    })
    .then(response => response.json())
    .then(data => {
      document.getElementById('pdfOverlay').classList.remove('active');
      document.getElementById('pdfLoader').classList.remove('active');
      
      if (data.success) {
        var cleanPhone = customerPhone.replace(/[\s\-\(\)]/g, '');
        if (!cleanPhone.startsWith('+')) {
          if (cleanPhone.startsWith('224')) {
            cleanPhone = '+' + cleanPhone;
          } else if (cleanPhone.startsWith('0')) {
            cleanPhone = '+224' + cleanPhone.substring(1);
          } else {
            cleanPhone = '+224' + cleanPhone;
          }
        }
        
        var message = '📝 *BAH - MAROUF - Signature de Proforma*\n\n';
        message += 'Bonjour ' + customerName + ',\n\n';
        message += 'Veuillez signer votre proforma #' + proformaNumber + ' en cliquant sur ce lien:\n\n';
        message += '✍️ ' + data.signature_url + '\n\n';
        message += 'Montant: <?php echo number_format($netAmount, 0); ?> GNF\n\n';
        message += 'Merci!\n';
        message += 'BAH - MAROUF - Tel: 622 49 55 25';
        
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
</body>
</html>
