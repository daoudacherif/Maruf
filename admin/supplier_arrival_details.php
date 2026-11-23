<?php
session_start();
error_reporting(E_ALL);
ini_set('display_errors', 1);
include('includes/dbconnection.php');

if (strlen($_SESSION['imsaid']==0)) {
  header('location:logout.php');
  exit;
}

// Récupérer le numéro d'arrivage (DeliveryNote) et le fournisseur
$arrivalNumber = '';
$supplierID = 0;

if (isset($_GET['arrival'])) {
    $arrivalNumber = mysqli_real_escape_string($con, $_GET['arrival']);
}
if (isset($_GET['supplier'])) {
    $supplierID = intval($_GET['supplier']);
}

if (empty($arrivalNumber)) {
    header('location:supplier-payments.php');
    exit;
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<title>Système de Gestion | Détails Arrivage Fournisseur</title>
<?php include_once('includes/cs.php');?>
<?php include_once('includes/responsive.php'); ?>
<style>
  .arrival-box {
    background-color: #f9f9f9;
    border: 1px solid #ddd;
    border-radius: 4px;
    padding: 15px;
    margin-bottom: 20px;
  }
  .arrival-header {
    border-bottom: 1px solid #eee;
    padding-bottom: 10px;
    margin-bottom: 15px;
  }
  .arrival-total {
    font-weight: bold;
    color: #27ae60;
  }
  .supplier-info td, .supplier-info th {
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
    display: flex;
    align-items: center;
    justify-content: center;
    flex-direction: column;
  }
  
  .company-logo {
    margin-bottom: 15px;
  }
  .company-logo img {
    max-width: 120px;
    max-height: 80px;
    object-fit: contain;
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
    display: flex;
    justify-content: space-between;
    align-items: center;
    width: 100%;
  }
  .company-contact .left-info {
    text-align: left;
    flex: 1;
  }
  .company-contact .right-info {
    background-color: #333;
    color: white;
    padding: 5px 10px;
    border-radius: 3px;
  }

  .delivery-badge {
    display: inline-block;
    padding: 3px 7px;
    background-color: #3498db;
    color: white;
    border-radius: 3px;
    font-size: 12px;
    margin-left: 10px;
  }
  
  .delivery-info {
    background-color: #e3f2fd;
    padding: 10px;
    border: 1px solid #2196f3;
    border-radius: 4px;
    margin-top: 10px;
    margin-bottom: 10px;
  }

  .signature-section {
    margin-top: 40px;
    margin-bottom: 30px;
    padding: 20px 0;
    border-top: 1px solid #ddd;
  }
  
  .signature-box {
    text-align: center;
    padding: 15px;
    margin: 0 5px;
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

  .arrival-footer {
    text-align: center;
    margin-top: 20px;
    padding-top: 15px;
    border-top: 1px solid #ddd;
    font-size: 12px;
    color: #666;
  }

  .payment-status {
    background-color: #fff3cd;
    border: 1px solid #ffc107;
    padding: 10px;
    border-radius: 4px;
    margin: 15px 0;
  }

  .payment-status.paid {
    background-color: #d4edda;
    border-color: #28a745;
  }

  .payment-status.partial {
    background-color: #fff3cd;
    border-color: #ffc107;
  }
  
  @media print {
    header, #header, .header, 
    #sidebar, .sidebar, 
    #user-nav, #search, .navbar, 
    footer, #footer, .footer,
    .no-print, #breadcrumb, 
    #content-header, .widget-title {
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
    
    .widget-box, .arrival-box {
      border: none !important;
      box-shadow: none !important;
      margin: 0 !important;
      padding: 0 !important;
      background: none !important;
    }

    .company-logo img {
      max-width: 100px !important;
      max-height: 70px !important;
      print-color-adjust: exact;
      -webkit-print-color-adjust: exact;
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
    
    .arrival-total {
      color: #27ae60 !important;
    }

    .company-contact .right-info {
      background-color: #333 !important;
      color: white !important;
    }
    
    a, a:visited {
      text-decoration: underline;
    }
    a[href]:after {
      content: "";
    }
    
    .delivery-badge {
      border: 1px solid #000;
      background-color: transparent !important;
      color: #000 !important;
    }
    
    .delivery-info, .payment-status {
      background-color: transparent !important;
      border: 1px dashed #000 !important;
    }

    .signature-section {
      margin-top: 30px !important;
      margin-bottom: 20px !important;
      padding: 15px 0 !important;
      border-top: 2px solid #000 !important;
      page-break-inside: avoid;
    }
    
    .signature-box {
      padding: 10px !important;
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
<div class="no-print">
  <?php include_once('includes/header.php');?>
  <?php include_once('includes/sidebar.php');?>
</div>

<div id="content">
  <div id="content-header" class="no-print">
    <div id="breadcrumb"> 
      <a href="dashboard.php" title="Aller à l'accueil" class="tip-bottom"><i class="icon-home"></i> Accueil</a> 
      <a href="supplier-payments.php">Paiements Fournisseurs</a>
      <a href="#" class="current">Détails Arrivage</a> 
    </div>
    <h1>Détails de l'Arrivage #<?= htmlspecialchars($arrivalNumber); ?></h1>
  </div>
  
  <div class="container-fluid">
    <hr class="no-print">
    <div class="row-fluid">
      <div class="span12">
        <?php
        // Récupérer les informations de l'arrivage
        $sql = "SELECT 
                  MIN(a.ArrivalDate) as ArrivalDate,
                  MIN(a.DeliveryDate) as DeliveryDate,
                  MIN(a.DeliveryNote) as DeliveryNote,
                  MIN(a.SupplierID) as SupplierID,
                  SUM(a.Cost) as TotalCost,
                  SUM(a.Paid) as TotalPaid,
                  SUM(a.Dues) as TotalDues,
                  COUNT(DISTINCT a.ProductID) as ProductCount
                FROM 
                  tblproductarrivals a
                WHERE 
                  a.DeliveryNote = '$arrivalNumber'";
        
        if ($supplierID > 0) {
            $sql .= " AND a.SupplierID = '$supplierID'";
        }
        
        $arrivalResult = mysqli_query($con, $sql);
        
        if($arrivalResult && mysqli_num_rows($arrivalResult) > 0) {
          $arrivalRow = mysqli_fetch_assoc($arrivalResult);
          
          // Récupérer les infos du fournisseur
          $supplierID = $arrivalRow['SupplierID'];
          $supplierQuery = mysqli_query($con, "SELECT SupplierName, Phone, Email, Address FROM tblsupplier WHERE ID = '$supplierID' LIMIT 1");
          $supplierRow = mysqli_fetch_assoc($supplierQuery);
          
          $totalCost = floatval($arrivalRow['TotalCost']);
          $totalPaid = floatval($arrivalRow['TotalPaid']);
          $totalDues = floatval($arrivalRow['TotalDues']);
          $formattedDate = date("d/m/Y", strtotime($arrivalRow['ArrivalDate']));
          $deliveryDate = $arrivalRow['DeliveryDate'] ? date("d/m/Y", strtotime($arrivalRow['DeliveryDate'])) : '-';
          
          // Calculer le statut de paiement
          $paymentStatus = 'unpaid';
          if ($totalPaid >= $totalCost) {
              $paymentStatus = 'paid';
          } elseif ($totalPaid > 0) {
              $paymentStatus = 'partial';
          }
        ?>
        <div id="printArea">
          <div class="arrival-box">
            <div class="arrival-header">
              <div class="row-fluid">
                <div class="span6">
                  <h3>
                    Arrivage #<?= htmlspecialchars($arrivalNumber); ?>
                    <span class="delivery-badge">Entrée en Stock</span>
                  </h3>
                  <p>Date d'arrivage: <?= $formattedDate; ?></p>
                </div>
                <div class="span6 text-right">
                  <h4>Système de Gestion d'Inventaire</h4>
                  <p>Bon de Réception Fournisseur</p>
                </div>
              </div>
            </div>
            
            <table class="table supplier-info">
              <tr>
                <th width="25%">Fournisseur:</th>
                <td width="25%"><strong><?= htmlspecialchars($supplierRow['SupplierName'] ?? 'N/A'); ?></strong></td>
                <th width="25%">Contact:</th>
                <td width="25%"><?= htmlspecialchars($supplierRow['Phone'] ?? 'N/A'); ?></td>
              </tr>
              <?php if (!empty($supplierRow['Email'])): ?>
              <tr>
                <th>Email:</th>
                <td><?= htmlspecialchars($supplierRow['Email']); ?></td>
                <th>Adresse:</th>
                <td><?= htmlspecialchars($supplierRow['Address'] ?? 'N/A'); ?></td>
              </tr>
              <?php else: ?>
              <tr>
                <th>Adresse:</th>
                <td colspan="3"><?= htmlspecialchars($supplierRow['Address'] ?? 'N/A'); ?></td>
              </tr>
              <?php endif; ?>
            </table>
            
            <?php if ($arrivalRow['DeliveryNote'] || $arrivalRow['DeliveryDate']): ?>
            <div class="delivery-info">
              <div class="row-fluid">
                <div class="span6">
                  <strong>Date de Livraison:</strong> <?= $deliveryDate; ?>
                </div>
                <div class="span6">
                  <strong>N° Bon de Livraison:</strong> <?= htmlspecialchars($arrivalRow['DeliveryNote'] ?? '-'); ?>
                </div>
              </div>
            </div>
            <?php endif; ?>

            <!-- Statut de paiement -->
            <div class="payment-status <?= $paymentStatus; ?>">
              <div class="row-fluid">
                <div class="span4">
                  <strong>Montant Total:</strong> <?= number_format($totalCost, 2); ?> GNF
                </div>
                <div class="span4">
                  <strong>Montant Payé:</strong> <?= number_format($totalPaid, 2); ?> GNF
                </div>
                <div class="span4">
                  <strong>Solde Restant:</strong> 
                  <span style="color: <?= ($totalDues > 0) ? '#dc3545' : '#28a745'; ?>">
                    <?= number_format($totalDues, 2); ?> GNF
                  </span>
                </div>
              </div>
            </div>
          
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
                      <th width="30%">Nom du produit</th>
                      <th width="15%">Quantité</th>
                      <th width="15%">Prix Unitaire</th>
                      <th width="15%">Coût Total</th>
                      <th width="20%">Commentaires</th>
                    </tr>
                  </thead>
                  <tbody>
                  <?php
                  // Récupérer les produits de l'arrivage
                  $productSql = "SELECT 
                                  p.ProductName,
                                  a.Quantity,
                                  a.Cost,
                                  a.Comments
                                FROM 
                                  tblproductarrivals a
                                JOIN 
                                  tblproducts p ON a.ProductID = p.ID
                                WHERE 
                                  a.DeliveryNote = '$arrivalNumber'";
                  
                  if ($supplierID > 0) {
                      $productSql .= " AND a.SupplierID = '$supplierID'";
                  }
                  
                  $productSql .= " ORDER BY p.ProductName ASC";
                  
                  $productResult = mysqli_query($con, $productSql);
                  
                  if($productResult && mysqli_num_rows($productResult) > 0) {
                    $cnt = 1;
                    $gtotal = 0;
                    
                    while($productRow = mysqli_fetch_assoc($productResult)) {
                      $qty = floatval($productRow['Quantity']);
                      $cost = floatval($productRow['Cost']);
                      $unitPrice = $qty > 0 ? ($cost / $qty) : 0;
                      $gtotal += $cost;
                  ?>
                    <tr>
                      <td><?= $cnt; ?></td>
                      <td><?= htmlspecialchars($productRow['ProductName']); ?></td>
                      <td><?= $qty; ?></td>
                      <td><?= number_format($unitPrice, 2); ?> GNF</td>
                      <td><?= number_format($cost, 2); ?> GNF</td>
                      <td><?= htmlspecialchars($productRow['Comments']); ?></td>
                    </tr>
                  <?php
                      $cnt++;
                    }
                  ?>
                    <tr style="background-color: #f8f9fa;">
                      <th colspan="4" class="text-right arrival-total">Coût Total de l'Arrivage</th>
                      <th class="arrival-total" colspan="2"><?= number_format($gtotal, 2); ?> GNF</th>
                    </tr>
                  <?php 
                  } else { 
                  ?>
                    <tr>
                      <td colspan="6" class="text-center">Aucun produit trouvé pour cet arrivage</td>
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
                <p style="margin-top: 20px;">Marchandises reçues et contrôlées.</p>
                <p><small>Ce bon de réception a été généré automatiquement par le système de gestion des fournisseurs.</small></p>
              </div>
            </div>
          </div>

          <!-- Section des signatures -->
          <div class="signature-section">
            <div class="row-fluid">
              <div class="span4">
                <div class="signature-box">
                  <p class="signature-label">Signature du Responsable Stock:</p>
                  <div class="signature-line"></div>
                  <p class="signature-date">Date: <?= date("d/m/Y"); ?></p>
                </div>
              </div>
              <div class="span4">
                <div class="signature-box">
                  <p class="signature-label">Signature du Fournisseur:</p>
                  <div class="signature-line"></div>
                  <p class="signature-date">Date: <?= date("d/m/Y"); ?></p>
                </div>
              </div>
              <div class="span4">
                <div class="signature-box">
                  <p class="signature-label">Signature du Chauffeur:</p>
                  <div class="signature-line"></div>
                  <p class="signature-date">Date: <?= date("d/m/Y"); ?></p>
                </div>
              </div>
            </div>
          </div>

          <!-- Pied de page -->
          <div class="arrival-footer">
            <strong>BAH - MAROUF — A Sonfonia T7 - Conakry</strong>
          </div>
            
          <!-- Boutons d'action -->
          <div class="row-fluid no-print" style="margin-top: 20px;">
            <div class="span12 text-center">
              <button class="btn btn-primary" onclick="window.print();">
                <i class="icon-print"></i> Imprimer Bon de Réception
              </button>
              <a href="supplier-payments.php?supplierSearch=<?= $supplierID; ?>" class="btn btn-info">
                <i class="icon-arrow-left"></i> Retour au Fournisseur
              </a>
              <a href="supplier-payments.php" class="btn btn-warning">
                <i class="icon-list"></i> Liste des Fournisseurs
              </a>
            </div>
          </div>
        </div>
        <?php 
        } else { 
        ?>
          <div class="alert alert-error">
            <button class="close" data-dismiss="alert">×</button>
            <strong>Erreur!</strong> Aucun arrivage trouvé pour le numéro: <strong><?= htmlspecialchars($arrivalNumber); ?></strong>
            <br><small>Vérifiez que ce numéro existe dans la base de données.</small>
          </div>
          <div class="text-center">
            <a href="supplier-payments.php" class="btn btn-info">
              <i class="icon-arrow-left"></i> Retour aux Paiements Fournisseurs
            </a>
          </div>
        <?php 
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
<script src="js/jquery.ui.custom.js"></script> 
<script src="js/bootstrap.min.js"></script> 
<script src="js/jquery.uniform.js"></script> 
<script src="js/select2.min.js"></script> 
<script src="js/jquery.dataTables.min.js"></script> 
<script src="js/matrix.js"></script> 
<script src="js/matrix.tables.js"></script>
</body>
</html>