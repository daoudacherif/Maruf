<?php
session_start();
error_reporting(E_ALL);
ini_set('display_errors', 1);
include('includes/dbconnection.php');

if (strlen($_SESSION['imsaid']==0)) {
  header('location:logout.php');
  exit;
}

$currentAdminID = intval($_SESSION['imsaid']);
$adminQuery = mysqli_query($con, "SELECT AdminName FROM tbladmin WHERE ID = '$currentAdminID' LIMIT 1");
$adminData = mysqli_fetch_assoc($adminQuery);
$currentAdminName = $adminData['AdminName'] ?? 'Admin';

// Vérifier si la table d'historique existe
$historyTableExists = false;
$checkTable = mysqli_query($con, "SHOW TABLES LIKE 'tblarrival_modification_history'");
if ($checkTable && mysqli_num_rows($checkTable) > 0) {
    $historyTableExists = true;
}

// Vérifier le nom de la colonne Stock
$tableCheck = mysqli_query($con, "DESCRIBE tblproducts");
$stockColumnName = "Stock";
if ($tableCheck) {
    while ($col = mysqli_fetch_assoc($tableCheck)) {
        if (strtolower($col['Field']) === 'stock') {
            $stockColumnName = $col['Field'];
            break;
        }
    }
}

// ===================================================
// FONCTIONS
// ===================================================

function getSupplierBalance($con, $supplierID) {
    $supplierID = intval($supplierID);
    if ($supplierID <= 0) return 0;
    
    $purchasesQuery = mysqli_query($con, "SELECT COALESCE(SUM(Cost), 0) as TotalPurchases FROM tblproductarrivals WHERE SupplierID = $supplierID");
    if (!$purchasesQuery) return 0;
    $purchasesRow = mysqli_fetch_assoc($purchasesQuery);
    $totalPurchases = floatval($purchasesRow['TotalPurchases']);
    
    $paymentsQuery = mysqli_query($con, "SELECT COALESCE(SUM(Amount), 0) as TotalPayments FROM tblsupplierpayments WHERE SupplierID = $supplierID");
    if (!$paymentsQuery) return 0;
    $paymentsRow = mysqli_fetch_assoc($paymentsQuery);
    $totalPayments = floatval($paymentsRow['TotalPayments']);
    
    return $totalPurchases - $totalPayments;
}

function updateProductCostPrice($con, $productId) {
    $sql = "SELECT AVG(Cost / Quantity) as avgCost FROM (
        SELECT Cost, Quantity FROM tblproductarrivals 
        WHERE ProductID = $productId AND Quantity > 0 AND Cost > 0
        ORDER BY ArrivalDate DESC LIMIT 5
    ) recent_arrivals";
    
    $result = mysqli_query($con, $sql);
    if ($result && mysqli_num_rows($result) > 0) {
        $data = mysqli_fetch_assoc($result);
        $avgCost = $data['avgCost'] ? $data['avgCost'] : 0;
        mysqli_query($con, "UPDATE tblproducts SET CostPrice = $avgCost, LastCostUpdate = NOW() WHERE ID = $productId");
        return $avgCost;
    }
    return 0;
}

// ===================================================
// TRAITEMENT DES MODIFICATIONS
// ===================================================

if (isset($_POST['update_arrival_item'])) {
    $itemID = intval($_POST['item_id']);
    $newProductID = intval($_POST['product_id']);
    $newQuantity = max(0.5, floatval($_POST['quantity']));
    $newUnitPrice = max(0, floatval($_POST['unit_price']));
    $newCost = $newQuantity * $newUnitPrice;
    $comments = mysqli_real_escape_string($con, $_POST['comments']); // Toujours nécessaire pour l'UPDATE
    $modificationReason = trim($_POST['modification_reason']); // Plus besoin d'échapper, on utilise des prepared statements
    
    if (empty($modificationReason)) {
        echo "<script>alert('❌ Veuillez indiquer la raison de la modification!'); window.history.back();</script>";
        exit;
    }
    
    $oldQuery = mysqli_query($con, "SELECT * FROM tblproductarrivals WHERE ID = $itemID LIMIT 1");
    if (mysqli_num_rows($oldQuery) == 0) {
        echo "<script>alert('❌ Article non trouvé!'); window.history.back();</script>";
        exit;
    }
    
    $oldData = mysqli_fetch_assoc($oldQuery);
    $oldProductID = $oldData['ProductID'];
    $oldQuantity = floatval($oldData['Quantity']);
    $oldCost = floatval($oldData['Cost']);
    $deliveryNote = $oldData['DeliveryNote'];
    
    mysqli_autocommit($con, FALSE);
    
    try {
        // Restaurer stock ancien produit
        $oldStockQuery = mysqli_query($con, "SELECT $stockColumnName FROM tblproducts WHERE ID = $oldProductID LIMIT 1");
        if ($oldStockQuery && mysqli_num_rows($oldStockQuery) > 0) {
            $oldStockRow = mysqli_fetch_assoc($oldStockQuery);
            $oldStock = floatval($oldStockRow[$stockColumnName]);
            $restoredStock = $oldStock - $oldQuantity;
            if (!mysqli_query($con, "UPDATE tblproducts SET $stockColumnName = $restoredStock WHERE ID = $oldProductID")) {
                throw new Exception("Erreur restauration stock ancien produit");
            }
        }
        
        // Ajouter au stock nouveau produit
        $newStockQuery = mysqli_query($con, "SELECT $stockColumnName FROM tblproducts WHERE ID = $newProductID LIMIT 1");
        if ($newStockQuery && mysqli_num_rows($newStockQuery) > 0) {
            $newStockRow = mysqli_fetch_assoc($newStockQuery);
            $newStock = floatval($newStockRow[$stockColumnName]);
            $updatedStock = $newStock + $newQuantity;
            if (!mysqli_query($con, "UPDATE tblproducts SET $stockColumnName = $updatedStock WHERE ID = $newProductID")) {
                throw new Exception("Erreur mise à jour stock nouveau produit");
            }
        }
        
        // Mettre à jour l'arrivage
        if (!mysqli_query($con, "UPDATE tblproductarrivals SET ProductID = $newProductID, Quantity = $newQuantity, Cost = $newCost, Comments = '$comments' WHERE ID = $itemID")) {
            throw new Exception("Erreur mise à jour arrivage");
        }
        
        // Enregistrer dans l'historique
        $oldProductQuery = mysqli_query($con, "SELECT ProductName FROM tblproducts WHERE ID = $oldProductID LIMIT 1");
        $oldProductRow = mysqli_fetch_assoc($oldProductQuery);
        $oldProductName = $oldProductRow ? $oldProductRow['ProductName'] : 'Produit #' . $oldProductID;
        
        $newProductQuery = mysqli_query($con, "SELECT ProductName FROM tblproducts WHERE ID = $newProductID LIMIT 1");
        $newProductRow = mysqli_fetch_assoc($newProductQuery);
        $newProductName = $newProductRow ? $newProductRow['ProductName'] : 'Produit #' . $newProductID;
        
        $oldUnitPrice = $oldQuantity > 0 ? ($oldCost / $oldQuantity) : 0;
        
        $changes = [];
        if ($oldProductID != $newProductID) $changes[] = "Produit: '$oldProductName' → '$newProductName'";
        if ($oldQuantity != $newQuantity) $changes[] = "Quantité: $oldQuantity → $newQuantity";
        if (abs($oldUnitPrice - $newUnitPrice) > 0.01) $changes[] = "Prix unitaire: " . number_format($oldUnitPrice, 2) . " → " . number_format($newUnitPrice, 2);
        if ($oldCost != $newCost) $changes[] = "Coût total: " . number_format($oldCost, 2) . " → " . number_format($newCost, 2);
        
        $changesSummary = implode(" | ", $changes);
        
        // Enregistrer dans l'historique avec requête préparée
        if ($historyTableExists) {
            try {
                $stmt = $con->prepare("INSERT INTO tblarrival_modification_history (ArrivalItemID, DeliveryNote, ModifiedBy, ModificationDate, OldProductID, NewProductID, OldQuantity, NewQuantity, OldCost, NewCost, ChangesSummary, Reason) VALUES (?, ?, ?, NOW(), ?, ?, ?, ?, ?, ?, ?, ?)");
                
                if ($stmt) {
                    // 11 paramètres: i s i i i d d d d s s
                    $stmt->bind_param("isiiiddddss", 
                        $itemID,
                        $deliveryNote,
                        $currentAdminID,
                        $oldProductID,
                        $newProductID,
                        $oldQuantity,
                        $newQuantity,
                        $oldCost,
                        $newCost,
                        $changesSummary,
                        $modificationReason
                    );
                    
                    $stmt->execute();
                    $stmt->close();
                }
            } catch (Exception $historyError) {
                // Si l'historique échoue, on continue quand même (pas critique)
                error_log("Erreur historique: " . $historyError->getMessage());
            }
        }
        
        // Mettre à jour les prix de revient moyens
        if ($oldProductID != $newProductID) {
            updateProductCostPrice($con, $oldProductID);
            updateProductCostPrice($con, $newProductID);
        } else {
            updateProductCostPrice($con, $newProductID);
        }
        
        mysqli_commit($con);
        mysqli_autocommit($con, TRUE);
        
        // Utiliser json_encode pour éviter tout problème d'échappement
        $changesSummaryJSON = json_encode($changesSummary);
        $deliveryNoteJSON = json_encode($deliveryNote); // Utiliser deliveryNote qui vient de la base
        
        echo "<script>";
        echo "const changesSummary = " . $changesSummaryJSON . ";";
        echo "const deliveryNote = " . $deliveryNoteJSON . ";";
        echo "alert(`✅ Modification enregistrée avec succès!\\n\\nChangements: \${changesSummary}\\n\\nLe solde fournisseur a été mis à jour automatiquement.`);";
        echo "window.location.href = 'arrival_details.php?arrival=' + encodeURIComponent(deliveryNote);";
        echo "</script>";
        exit;
        
    } catch (Exception $e) {
        mysqli_rollback($con);
        mysqli_autocommit($con, TRUE);
        $errorMsg = json_encode($e->getMessage());
        echo "<script>alert('❌ Erreur: ' + " . $errorMsg . "); window.history.back();</script>";
        exit;
    }
}

// ===================================================
// SUPPRESSION D'UN ARTICLE
// ===================================================

if (isset($_GET['delete_item'])) {
    $itemID = intval($_GET['delete_item']);
    $reason = $_GET['reason'] ?? 'Suppression manuelle'; // Plus besoin d'échapper, on utilise des prepared statements
    
    $itemQuery = mysqli_query($con, "SELECT * FROM tblproductarrivals WHERE ID = $itemID LIMIT 1");
    if (mysqli_num_rows($itemQuery) == 0) {
        echo "<script>alert('❌ Article non trouvé!'); window.history.back();</script>";
        exit;
    }
    
    $itemData = mysqli_fetch_assoc($itemQuery);
    $productID = $itemData['ProductID'];
    $quantity = floatval($itemData['Quantity']);
    $cost = floatval($itemData['Cost']);
    $deliveryNote = $itemData['DeliveryNote'];
    
    mysqli_autocommit($con, FALSE);
    
    try {
        // Restaurer le stock
        $stockQuery = mysqli_query($con, "SELECT $stockColumnName FROM tblproducts WHERE ID = $productID LIMIT 1");
        if ($stockQuery && mysqli_num_rows($stockQuery) > 0) {
            $stockRow = mysqli_fetch_assoc($stockQuery);
            $currentStock = floatval($stockRow[$stockColumnName]);
            $newStock = $currentStock - $quantity;
            mysqli_query($con, "UPDATE tblproducts SET $stockColumnName = $newStock WHERE ID = $productID");
        }
        
        // Enregistrer dans l'historique
        $productNameQuery = mysqli_query($con, "SELECT ProductName FROM tblproducts WHERE ID = $productID LIMIT 1");
        $productNameRow = mysqli_fetch_assoc($productNameQuery);
        $productName = $productNameRow ? $productNameRow['ProductName'] : 'Produit #' . $productID;
        
        if ($historyTableExists) {
            try {
                $changesSummary = "SUPPRESSION: $productName (Qté: $quantity, Coût: $cost GNF)";
                
                $stmt = $con->prepare("INSERT INTO tblarrival_modification_history (ArrivalItemID, DeliveryNote, ModifiedBy, ModificationDate, OldProductID, NewProductID, OldQuantity, NewQuantity, OldCost, NewCost, ChangesSummary, Reason) VALUES (?, ?, ?, NOW(), ?, NULL, ?, 0, ?, 0, ?, ?)");
                
                if ($stmt) {
                    // 8 paramètres: i s i i d d s s
                    $stmt->bind_param("isiiddss",
                        $itemID,
                        $deliveryNote,
                        $currentAdminID,
                        $productID,
                        $quantity,
                        $cost,
                        $changesSummary,
                        $reason
                    );
                    
                    $stmt->execute();
                    $stmt->close();
                }
            } catch (Exception $historyError) {
                // Si l'historique échoue, on continue quand même
                error_log("Erreur historique suppression: " . $historyError->getMessage());
            }
        }
        
        // Supprimer l'article
        mysqli_query($con, "DELETE FROM tblproductarrivals WHERE ID = $itemID");
        
        // Mettre à jour le prix de revient
        updateProductCostPrice($con, $productID);
        
        mysqli_commit($con);
        mysqli_autocommit($con, TRUE);
        
        $deliveryNoteJSON = json_encode($deliveryNote);
        echo "<script>";
        echo "const deliveryNote = " . $deliveryNoteJSON . ";";
        echo "alert('✅ Article supprimé avec succès!\\nStock restauré et solde fournisseur mis à jour automatiquement.');";
        echo "window.location.href = 'arrival_details.php?arrival=' + encodeURIComponent(deliveryNote);";
        echo "</script>";
        exit;
        
    } catch (Exception $e) {
        mysqli_rollback($con);
        mysqli_autocommit($con, TRUE);
        $errorMsg = json_encode($e->getMessage());
        echo "<script>alert('❌ Erreur lors de la suppression: ' + " . $errorMsg . "); window.history.back();</script>";
        exit;
    }
}

// ===================================================
// RÉCUPÉRATION DES DONNÉES
// ===================================================

$arrivalNumber = '';
if (isset($_GET['arrival'])) {
    $arrivalNumber = mysqli_real_escape_string($con, $_GET['arrival']);
} elseif (isset($_SESSION['arrivalid'])) {
    $arrivalNumber = mysqli_real_escape_string($con, $_SESSION['arrivalid']);
}

if (empty($arrivalNumber)) {
    header('location:arrival.php');
    exit;
}

$sql = "SELECT MIN(a.ArrivalDate) as ArrivalDate, MIN(a.DeliveryDate) as DeliveryDate, MIN(a.DeliveryNote) as DeliveryNote, MIN(a.SupplierID) as SupplierID, SUM(a.Cost) as TotalCost, COUNT(DISTINCT a.ProductID) as ProductCount FROM tblproductarrivals a WHERE a.DeliveryNote = '$arrivalNumber'";

$arrivalResult = mysqli_query($con, $sql);

if (!$arrivalResult || mysqli_num_rows($arrivalResult) == 0) {
    die("Aucun arrivage trouvé pour: " . htmlspecialchars($arrivalNumber));
}

$arrivalRow = mysqli_fetch_assoc($arrivalResult);

$supplierID = isset($arrivalRow['SupplierID']) ? intval($arrivalRow['SupplierID']) : 0;

if ($supplierID > 0) {
    $supplierQuery = mysqli_query($con, "SELECT SupplierName, Phone, Address FROM tblsupplier WHERE ID = '$supplierID' LIMIT 1");
    $supplierRow = mysqli_fetch_assoc($supplierQuery);
    $supplierDues = getSupplierBalance($con, $supplierID);
} else {
    $supplierRow = array('SupplierName' => 'Non défini', 'Phone' => '', 'Address' => '');
    $supplierDues = 0;
}

$totalCost = $arrivalRow['TotalCost'];
$formattedDate = date("d/m/Y", strtotime($arrivalRow['ArrivalDate']));
$deliveryDate = $arrivalRow['DeliveryDate'] ? date("d/m/Y", strtotime($arrivalRow['DeliveryDate'])) : '-';

$productSql = "SELECT a.ID as ArrivalItemID, a.ProductID, p.ProductName, a.Quantity, a.Cost, a.Comments FROM tblproductarrivals a JOIN tblproducts p ON a.ProductID = p.ID WHERE a.DeliveryNote = '$arrivalNumber' ORDER BY p.ProductName ASC";

$productResult = mysqli_query($con, $productSql);

// Récupérer tous les produits pour le select
$allProductsQuery = mysqli_query($con, "SELECT ID, ProductName FROM tblproducts ORDER BY ProductName ASC");
$allProducts = [];
while($p = mysqli_fetch_assoc($allProductsQuery)) {
    $allProducts[] = $p;
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Détails Arrivage #<?= htmlspecialchars($arrivalNumber); ?> - Mode Édition</title>
<style>
* { margin: 0; padding: 0; box-sizing: border-box; }
body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif; background: #f5f7fa; color: #333; line-height: 1.6; }
.navbar { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; padding: 1rem 2rem; box-shadow: 0 2px 4px rgba(0,0,0,0.1); }
.navbar h1 { font-size: 1.5rem; font-weight: 600; }
.navbar .user-info { font-size: 0.9rem; opacity: 0.9; margin-top: 0.3rem; }
.container { max-width: 1400px; margin: 2rem auto; padding: 0 1rem; }
.breadcrumb { background: white; padding: 1rem; border-radius: 8px; margin-bottom: 1rem; box-shadow: 0 1px 3px rgba(0,0,0,0.1); }
.breadcrumb a { color: #667eea; text-decoration: none; margin-right: 0.5rem; }
.breadcrumb a:hover { text-decoration: underline; }
.alert { padding: 1rem; border-radius: 8px; margin-bottom: 1rem; }
.alert-info { background: #e3f2fd; border-left: 4px solid #2196f3; color: #0d47a1; }
.alert-warning { background: #fff3cd; border-left: 4px solid #ffc107; color: #856404; }
.alert-success { background: #d4edda; border-left: 4px solid #28a745; color: #155724; }
.card { background: white; border-radius: 12px; box-shadow: 0 2px 8px rgba(0,0,0,0.1); margin-bottom: 1.5rem; overflow: hidden; }
.card-header { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; padding: 1.25rem 1.5rem; font-weight: 600; font-size: 1.1rem; }
.card-body { padding: 1.5rem; }
.info-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 1.5rem; margin-bottom: 1.5rem; }
.info-item { padding: 1rem; background: #f8f9fa; border-radius: 8px; border-left: 4px solid #667eea; }
.info-item label { font-weight: 600; color: #666; font-size: 0.9rem; display: block; margin-bottom: 0.3rem; }
.info-item .value { font-size: 1.1rem; color: #333; }
.balance { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; padding: 1.5rem; border-radius: 12px; margin: 1.5rem 0; text-align: center; }
.balance .amount { font-size: 2rem; font-weight: 700; margin: 0.5rem 0; }
table { width: 100%; border-collapse: collapse; }
table th, table td { padding: 1rem; text-align: left; border-bottom: 1px solid #e0e0e0; }
table th { background: #f8f9fa; font-weight: 600; color: #666; font-size: 0.9rem; text-transform: uppercase; letter-spacing: 0.5px; }
table tr:hover { background: #f8f9fa; }
.edit-mode { background: #fff3cd !important; border-left: 4px solid #ffc107; }
.edit-controls { display: none; }
.edit-mode .edit-controls { display: inline-block; }
.edit-mode .view-controls { display: none; }
.inline-edit-input { width: 100%; padding: 0.5rem; border: 1px solid #ced4da; border-radius: 4px; font-size: 0.95rem; }
.btn { display: inline-block; padding: 0.6rem 1.2rem; border-radius: 6px; text-decoration: none; font-weight: 500; cursor: pointer; border: none; transition: all 0.3s; font-size: 0.95rem; }
.btn-primary { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; }
.btn-primary:hover { transform: translateY(-2px); box-shadow: 0 4px 12px rgba(102, 126, 234, 0.4); }
.btn-success { background: #28a745; color: white; }
.btn-success:hover { background: #218838; }
.btn-danger { background: #dc3545; color: white; }
.btn-danger:hover { background: #c82333; }
.btn-warning { background: #ffc107; color: #333; }
.btn-warning:hover { background: #e0a800; }
.btn-secondary { background: #6c757d; color: white; }
.btn-secondary:hover { background: #5a6268; }
.btn-sm { padding: 0.4rem 0.8rem; font-size: 0.875rem; }
.btn-group { display: flex; gap: 0.5rem; align-items: center; justify-content: center; margin: 2rem 0; flex-wrap: wrap; }
.modification-badge { background: #ff9800; color: white; padding: 0.2rem 0.5rem; border-radius: 4px; font-size: 0.75rem; margin-left: 0.5rem; }
.history-section { background: #f8f9fa; border-radius: 12px; padding: 1.5rem; margin-top: 2rem; display: none; }
.history-item { background: white; padding: 1rem; margin-bottom: 1rem; border-left: 3px solid #007bff; border-radius: 4px; }
.history-item.deletion { border-left-color: #dc3545; }
.modal { display: none; position: fixed; z-index: 1000; left: 0; top: 0; width: 100%; height: 100%; overflow: auto; background-color: rgba(0,0,0,0.5); }
.modal-content { background-color: #fefefe; margin: 5% auto; padding: 0; border-radius: 12px; box-shadow: 0 4px 20px rgba(0,0,0,0.3); width: 90%; max-width: 600px; }
.modal-header { padding: 1.5rem; background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; border-radius: 12px 12px 0 0; }
.modal-header h3 { margin: 0; font-size: 1.3rem; }
.modal-body { padding: 1.5rem; }
.modal-footer { padding: 1rem 1.5rem; background: #f8f9fa; border-radius: 0 0 12px 12px; text-align: right; }
.close { color: white; float: right; font-size: 28px; font-weight: bold; cursor: pointer; line-height: 1; }
.close:hover { opacity: 0.7; }
.form-group { margin-bottom: 1.5rem; }
.form-group label { display: block; margin-bottom: 0.5rem; font-weight: 600; color: #333; }
.form-group textarea, .form-group select { width: 100%; padding: 0.75rem; border: 1px solid #ced4da; border-radius: 6px; font-size: 1rem; font-family: inherit; }
.form-group textarea:focus, .form-group select:focus { outline: none; border-color: #667eea; box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.1); }
@media print {
    .navbar, .breadcrumb, .alert, .btn, .edit-controls, .view-controls, .history-section, .btn-group { display: none !important; }
    .card { box-shadow: none; border: 1px solid #ddd; }
    body { background: white; }
}

/* ===== Bon de réception (QR) : imprimé seul, sans prix ===== */
#printAreaReception { display: none; }
#printAreaReception .company-header { text-align: center; border-bottom: 2px solid #333; padding-bottom: 12px; margin-bottom: 18px; }
#printAreaReception .company-title { font-size: 20px; font-weight: bold; text-transform: uppercase; }
#printAreaReception .company-subtitle { font-size: 14px; margin: 3px 0 6px; }
#printAreaReception .company-contact { font-size: 12px; }
#printAreaReception .reception-head { overflow: hidden; border-bottom: 1px solid #eee; padding-bottom: 10px; margin-bottom: 14px; }
#printAreaReception .reception-title { color: #2E8B57; font-size: 24px; font-weight: bold; margin-top: 10px; }
#printAreaReception table { width: 100%; border-collapse: collapse; margin-bottom: 16px; }
#printAreaReception th, #printAreaReception td { border: 1px solid #999; padding: 8px; text-align: left; font-size: 14px; background: #fff; text-transform: none; letter-spacing: 0; }
#printAreaReception th { background: #f1f1f1; }
#printAreaReception .sign-row { display: flex; justify-content: space-between; margin-top: 50px; font-weight: bold; font-size: 14px; }
#printAreaReception .sign-row div { width: 30%; text-align: center; }
@media print {
    body.print-reception .navbar,
    body.print-reception .container,
    body.print-reception .modal { display: none !important; }
    body.print-reception #printAreaReception { display: block !important; padding: 10px 20px; }
    body.print-reception { background: white; }
}
@media (max-width: 768px) {
    .container { padding: 0 0.5rem; }
    .info-grid { grid-template-columns: 1fr; }
    table { font-size: 0.85rem; }
    table th, table td { padding: 0.5rem; }
    .btn-group { flex-direction: column; width: 100%; }
    .btn-group .btn { width: 100%; }
}
</style>
</head>
<body>

<div class="navbar">
    <h1>📦 Système de Gestion d'Inventaire</h1>
    <div class="user-info">👤 Connecté en tant que: <strong><?= htmlspecialchars($currentAdminName); ?></strong></div>
</div>

<div class="container">
    <div class="breadcrumb">
        <a href="dashboard.php">🏠 Accueil</a> /
        <a href="arrival.php">📦 Arrivages</a> /
        <strong>Détails Arrivage #<?= htmlspecialchars($arrivalNumber); ?></strong>
    </div>
    
    <div class="alert alert-info">
        <strong>🎨 Mode Édition Activé:</strong> Vous pouvez modifier les produits, quantités et prix. Les stocks et soldes fournisseurs seront automatiquement mis à jour.
    </div>
    
    <?php if (!$historyTableExists): ?>
    <div class="alert alert-warning">
        <strong>⚠️ Historique désactivé:</strong> Exécutez le script SQL <code>sql_simple_arrival_history.sql</code> pour activer l'historique des modifications.
    </div>
    <?php endif; ?>
    
    <div class="card">
        <div class="card-header">
            📋 Informations Fournisseur
        </div>
        <div class="card-body">
            <div class="info-grid">
                <div class="info-item">
                    <label>Nom du fournisseur</label>
                    <div class="value"><?= htmlspecialchars($supplierRow['SupplierName']); ?></div>
                </div>
                <div class="info-item">
                    <label>Téléphone</label>
                    <div class="value"><?= htmlspecialchars($supplierRow['Phone']); ?></div>
                </div>
                <div class="info-item">
                    <label>Adresse</label>
                    <div class="value"><?= htmlspecialchars($supplierRow['Address']); ?></div>
                </div>
            </div>
            
            <div class="balance">
                <div>💰 Solde Fournisseur Actuel</div>
                <div class="amount" style="color: <?= $supplierDues > 0 ? '#ffeb3b' : '#4caf50'; ?>">
                    <?= number_format($supplierDues, 2); ?> GNF
                </div>
                <div style="font-size: 0.9rem; opacity: 0.9;">
                    <?php if ($supplierDues > 0): ?>
                        (Montant à payer)
                    <?php elseif ($supplierDues < 0): ?>
                        (Avance payée)
                    <?php else: ?>
                        (Soldé)
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
    
    <div class="card">
        <div class="card-header">
            📦 Informations Arrivage #<?= htmlspecialchars($arrivalNumber); ?>
        </div>
        <div class="card-body">
            <div class="info-grid">
                <div class="info-item">
                    <label>Date d'arrivage</label>
                    <div class="value"><?= $formattedDate; ?></div>
                </div>
                <div class="info-item">
                    <label>Date de livraison</label>
                    <div class="value"><?= $deliveryDate; ?></div>
                </div>
                <div class="info-item">
                    <label>Nombre de produits</label>
                    <div class="value"><?= $arrivalRow['ProductCount']; ?> produit(s)</div>
                </div>
                <div class="info-item">
                    <label>Coût total</label>
                    <div class="value" style="color: #667eea; font-weight: bold; font-size: 1.3rem;">
                        <?= number_format($totalCost, 2); ?> GNF
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <div class="card">
        <div class="card-header">
            📝 Liste des Produits (Éditable)
        </div>
        <div class="card-body" style="padding: 0; overflow-x: auto;">
            <table id="productsTable">
                <thead>
                    <tr>
                        <th style="width: 50px;">#</th>
                        <th>Produit</th>
                        <th style="width: 120px;">Quantité</th>
                        <th style="width: 150px;">Prix Unitaire</th>
                        <th style="width: 150px;">Coût Total</th>
                        <th style="width: 200px;">Commentaires</th>
                        <th style="width: 150px;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                <?php
                if ($productResult && mysqli_num_rows($productResult) > 0) {
                    $cnt = 1;
                    $gtotal = 0;
                    
                    while ($productRow = mysqli_fetch_assoc($productResult)) {
                        $arrivalItemID = $productRow['ArrivalItemID'];
                        $productID = $productRow['ProductID'];
                        $qty = floatval($productRow['Quantity']);
                        $cost = floatval($productRow['Cost']);
                        $unitPrice = $qty > 0 ? ($cost / $qty) : 0;
                        $gtotal += $cost;
                        
                        $isModified = false;
                        if ($historyTableExists) {
                            $modCheck = mysqli_query($con, "SELECT COUNT(*) as cnt FROM tblarrival_modification_history WHERE ArrivalItemID = $arrivalItemID");
                            $modRow = mysqli_fetch_assoc($modCheck);
                            $isModified = ($modRow && $modRow['cnt'] > 0);
                        }
                ?>
                    <tr id="row-<?= $arrivalItemID; ?>" data-item-id="<?= $arrivalItemID; ?>">
                        <td><?= $cnt; ?></td>
                        <td>
                            <span class="view-mode">
                                <?= htmlspecialchars($productRow['ProductName']); ?>
                                <?php if ($isModified): ?>
                                    <span class="modification-badge">Modifié</span>
                                <?php endif; ?>
                            </span>
                            <select class="edit-controls inline-edit-input product-select" data-field="product_id" style="display:none;">
                                <?php foreach($allProducts as $p): ?>
                                    <option value="<?= $p['ID']; ?>" <?= $p['ID'] == $productID ? 'selected' : ''; ?>>
                                        <?= htmlspecialchars($p['ProductName']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </td>
                        <td>
                            <span class="view-mode quantity-display"><?= $qty; ?></span>
                            <input type="number" step="0.5" min="0.5" value="<?= $qty; ?>" class="edit-controls inline-edit-input quantity-input" data-field="quantity" style="display:none;">
                        </td>
                        <td>
                            <span class="view-mode unit-price-display"><?= number_format($unitPrice, 2); ?> GNF</span>
                            <input type="number" step="any" min="0" value="<?= number_format($unitPrice, 2, '.', ''); ?>" class="edit-controls inline-edit-input unit-price-input" data-field="unit_price" style="display:none;">
                        </td>
                        <td class="cost-display" style="font-weight: 600;"><?= number_format($cost, 2); ?> GNF</td>
                        <td>
                            <span class="view-mode"><?= htmlspecialchars($productRow['Comments']); ?></span>
                            <input type="text" value="<?= htmlspecialchars($productRow['Comments']); ?>" class="edit-controls inline-edit-input" data-field="comments" style="display:none;">
                        </td>
                        <td style="text-align:center;">
                            <div class="view-controls">
                                <button class="btn btn-warning btn-sm edit-btn" title="Modifier">✏️</button>
                                <button class="btn btn-danger btn-sm delete-btn" title="Supprimer">🗑️</button>
                            </div>
                            <div class="edit-controls" style="display:none;">
                                <button class="btn btn-success btn-sm save-btn" title="Enregistrer">✅</button>
                                <button class="btn btn-secondary btn-sm cancel-btn" title="Annuler">❌</button>
                            </div>
                        </td>
                    </tr>
                <?php
                        $cnt++;
                    }
                ?>
                    <tr style="background: #f8f9fa; font-weight: bold;">
                        <td colspan="4" style="text-align: right; font-size: 1.1rem;">TOTAL DE L'ARRIVAGE:</td>
                        <td colspan="3" style="font-size: 1.3rem; color: #667eea;" id="grandTotal"><?= number_format($gtotal, 2); ?> GNF</td>
                    </tr>
                <?php
                } else {
                ?>
                    <tr>
                        <td colspan="7" style="text-align:center; color:#999; padding: 2rem;">Aucun produit trouvé</td>
                    </tr>
                <?php
                }
                ?>
                </tbody>
            </table>
        </div>
    </div>
    
    <div class="btn-group">
        <a href="arrival.php" class="btn btn-secondary">◀ Retour aux Arrivages</a>
        <button onclick="window.print()" class="btn btn-primary">🖨️ Imprimer</button>
        <button onclick="imprimerReception()" class="btn btn-success">🖨️ Bon de réception (QR)</button>
        <button onclick="toggleHistory()" class="btn btn-warning">📜 Historique des Modifications</button>
    </div>
    
    <?php if ($historyTableExists): ?>
    <div class="history-section" id="historySection">
        <h3 style="margin-bottom: 1rem;">📜 Historique des Modifications</h3>
        <?php
        $historyQuery = mysqli_query($con, "SELECT h.*, a.AdminName as ModifierName, op.ProductName as OldProductName, np.ProductName as NewProductName FROM tblarrival_modification_history h LEFT JOIN tbladmin a ON h.ModifiedBy = a.ID LEFT JOIN tblproducts op ON h.OldProductID = op.ID LEFT JOIN tblproducts np ON h.NewProductID = np.ID WHERE h.DeliveryNote = '$arrivalNumber' ORDER BY h.ModificationDate DESC");
        
        if ($historyQuery && mysqli_num_rows($historyQuery) > 0) {
            while($history = mysqli_fetch_assoc($historyQuery)) {
                $isDeletion = is_null($history['NewProductID']);
                $historyClass = $isDeletion ? 'deletion' : '';
        ?>
            <div class="history-item <?= $historyClass; ?>">
                <div style="display: flex; justify-content: space-between; align-items: start; flex-wrap: wrap; gap: 1rem;">
                    <div style="flex: 1;">
                        <strong style="font-size: 1.1rem;"><?= $isDeletion ? '🗑️ SUPPRESSION' : '✏️ MODIFICATION'; ?></strong>
                        <p style="margin: 0.5rem 0; color: #666;"><?= htmlspecialchars($history['ChangesSummary']); ?></p>
                        <p style="margin: 0.5rem 0; font-size: 0.9rem;"><strong>Raison:</strong> <?= htmlspecialchars($history['Reason']); ?></p>
                    </div>
                    <div style="text-align: right; font-size: 0.9rem; color: #666;">
                        <p><strong>Par:</strong> <?= htmlspecialchars($history['ModifierName']); ?></p>
                        <p><strong>Le:</strong> <?= date('d/m/Y H:i', strtotime($history['ModificationDate'])); ?></p>
                    </div>
                </div>
            </div>
        <?php
            }
        } else {
        ?>
            <p style="text-align: center; color: #999; padding: 2rem;">Aucune modification enregistrée pour cet arrivage.</p>
        <?php
        }
        ?>
    </div>
    <?php endif; ?>
</div>

<!-- Bon de réception imprimable (avec QR à scanner par le magasinier) -->
<div id="printAreaReception">
    <div class="company-header">
        <div class="company-title">BAH - MAROUF</div>
        <div class="company-subtitle">Vendeur de Matériaux de Constructions</div>
        <div class="company-contact">
            Tél : (+224) 622 49 55 25 / 664 86 63 03 / 655 77 15 15 / 662 77 07 07<br>
            A Sonfonia T7 - Conakry<br>
            République de Guinée
        </div>
    </div>
    <div class="reception-head">
        <div class="qr-bordereau" data-code="MAROUF:A:<?= htmlspecialchars($arrivalNumber); ?>" style="float:right"></div>
        <div class="reception-title">Bon de Réception #<?= htmlspecialchars($arrivalNumber); ?></div>
    </div>
    <table>
        <tr><th width="30%">Fournisseur :</th><td><?= htmlspecialchars($supplierRow['SupplierName']); ?></td></tr>
        <tr><th>Date d'arrivage :</th><td><?= $formattedDate; ?></td></tr>
        <tr><th>Date de livraison :</th><td><?= $deliveryDate; ?></td></tr>
    </table>
    <table>
        <thead><tr><th style="width:6%">N°</th><th>Nom de l'article</th><th style="width:16%">Quantité</th><th style="width:16%">Reçu</th></tr></thead>
        <tbody>
        <?php
        if ($productResult && mysqli_num_rows($productResult) > 0) {
            mysqli_data_seek($productResult, 0);
            $rn = 1;
            while ($rrow = mysqli_fetch_assoc($productResult)) {
                echo '<tr><td>' . $rn++ . '</td><td>' . htmlspecialchars($rrow['ProductName']) . '</td><td>' . floatval($rrow['Quantity']) . '</td><td></td></tr>';
            }
        }
        ?>
        </tbody>
    </table>
    <div class="sign-row">
        <div>Signature du Magasinier<br><br><br>Date : <?= date('d/m/Y'); ?></div>
        <div>Signature du Chauffeur<br><br><br>Date : <?= date('d/m/Y'); ?></div>
    </div>
</div>

<!-- Modal Modification -->
<div id="modificationModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <span class="close" onclick="closeModal('modificationModal')">&times;</span>
            <h3>📝 Raison de la Modification</h3>
        </div>
        <div class="modal-body">
            <form id="modificationForm" method="post">
                <input type="hidden" name="item_id" id="modal_item_id">
                <input type="hidden" name="product_id" id="modal_product_id">
                <input type="hidden" name="quantity" id="modal_quantity">
                <input type="hidden" name="unit_price" id="modal_unit_price">
                <input type="hidden" name="comments" id="modal_comments">
                
                <div class="alert alert-info">
                    <strong>Modifications détectées:</strong>
                    <ul id="changesList" style="margin-top: 0.5rem; margin-bottom: 0;"></ul>
                </div>
                
                <div class="form-group">
                    <label>Raison de la modification: <span style="color:red">*</span></label>
                    <textarea name="modification_reason" id="modification_reason" rows="4" placeholder="Ex: Erreur de saisie, prix fournisseur modifié, quantité corrigée..." required></textarea>
                </div>
            </form>
        </div>
        <div class="modal-footer">
            <button class="btn btn-secondary" onclick="closeModal('modificationModal')">Annuler</button>
            <button class="btn btn-primary" onclick="submitModification()">✅ Valider la Modification</button>
        </div>
    </div>
</div>

<!-- Modal Suppression -->
<div id="deletionModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <span class="close" onclick="closeModal('deletionModal')">&times;</span>
            <h3>🗑️ Confirmer la Suppression</h3>
        </div>
        <div class="modal-body">
            <div class="alert alert-warning">
                <strong>⚠️ Attention!</strong> Cette action est irréversible.
            </div>
            <p id="deleteConfirmText" style="margin: 1rem 0;"></p>
            
            <div class="form-group">
                <label>Raison de la suppression: <span style="color:red">*</span></label>
                <textarea id="deletion_reason" rows="4" placeholder="Ex: Article livré par erreur, doublon..." required></textarea>
            </div>
        </div>
        <div class="modal-footer">
            <button class="btn btn-secondary" onclick="closeModal('deletionModal')">Annuler</button>
            <button class="btn btn-danger" id="confirmDeleteBtn">🗑️ Confirmer la Suppression</button>
        </div>
    </div>
</div>

<script>
let currentEditRow = null;
let originalValues = {};
let itemToDelete = null;

function toggleHistory() {
    const section = document.getElementById('historySection');
    section.style.display = section.style.display === 'none' ? 'block' : 'none';
}

function closeModal(modalId) {
    document.getElementById(modalId).style.display = 'none';
}

function showModal(modalId) {
    document.getElementById(modalId).style.display = 'block';
}

window.onclick = function(event) {
    if (event.target.classList.contains('modal')) {
        event.target.style.display = 'none';
    }
}

// Mode édition
document.addEventListener('click', function(e) {
    if (e.target.closest('.edit-btn')) {
        const row = e.target.closest('tr');
        const itemId = row.dataset.itemId;
        
        originalValues[itemId] = {
            productId: row.querySelector('.product-select').value,
            quantity: row.querySelector('.quantity-input').value,
            unitPrice: row.querySelector('.unit-price-input').value,
            comments: row.querySelector('[data-field="comments"]').value
        };
        
        row.classList.add('edit-mode');
        row.querySelectorAll('.view-mode').forEach(el => el.style.display = 'none');
        row.querySelectorAll('.edit-controls').forEach(el => el.style.display = 'inline-block');
        
        currentEditRow = row;
    }
    
    if (e.target.closest('.cancel-btn')) {
        const row = e.target.closest('tr');
        const itemId = row.dataset.itemId;
        
        if (originalValues[itemId]) {
            row.querySelector('.product-select').value = originalValues[itemId].productId;
            row.querySelector('.quantity-input').value = originalValues[itemId].quantity;
            row.querySelector('.unit-price-input').value = originalValues[itemId].unitPrice;
            row.querySelector('[data-field="comments"]').value = originalValues[itemId].comments;
        }
        
        row.classList.remove('edit-mode');
        row.querySelectorAll('.view-mode').forEach(el => el.style.display = '');
        row.querySelectorAll('.edit-controls').forEach(el => el.style.display = 'none');
        
        currentEditRow = null;
    }
    
    if (e.target.closest('.save-btn')) {
        const row = e.target.closest('tr');
        const itemId = row.dataset.itemId;
        
        const newValues = {
            productId: row.querySelector('.product-select').value,
            productName: row.querySelector('.product-select option:checked').textContent,
            quantity: parseFloat(row.querySelector('.quantity-input').value),
            unitPrice: parseFloat(row.querySelector('.unit-price-input').value),
            comments: row.querySelector('[data-field="comments"]').value
        };
        
        const changes = [];
        const oldProductName = row.querySelector('.view-mode').textContent.trim().replace('Modifié', '').trim();
        
        if (originalValues[itemId].productId != newValues.productId) {
            changes.push(`Produit: "${oldProductName}" → "${newValues.productName}"`);
        }
        if (parseFloat(originalValues[itemId].quantity) != newValues.quantity) {
            changes.push(`Quantité: ${originalValues[itemId].quantity} → ${newValues.quantity}`);
        }
        if (parseFloat(originalValues[itemId].unitPrice) != newValues.unitPrice) {
            changes.push(`Prix unitaire: ${parseFloat(originalValues[itemId].unitPrice).toFixed(2)} → ${newValues.unitPrice.toFixed(2)}`);
        }
        if (originalValues[itemId].comments != newValues.comments) {
            changes.push(`Commentaires modifiés`);
        }
        
        if (changes.length === 0) {
            alert('⚠️ Aucune modification détectée!');
            row.classList.remove('edit-mode');
            row.querySelectorAll('.view-mode').forEach(el => el.style.display = '');
            row.querySelectorAll('.edit-controls').forEach(el => el.style.display = 'none');
            return;
        }
        
        document.getElementById('modal_item_id').value = itemId;
        document.getElementById('modal_product_id').value = newValues.productId;
        document.getElementById('modal_quantity').value = newValues.quantity;
        document.getElementById('modal_unit_price').value = newValues.unitPrice;
        document.getElementById('modal_comments').value = newValues.comments;
        
        document.getElementById('changesList').innerHTML = '<li>' + changes.join('</li><li>') + '</li>';
        
        showModal('modificationModal');
    }
    
    if (e.target.closest('.delete-btn')) {
        const row = e.target.closest('tr');
        const itemId = row.dataset.itemId;
        const productName = row.querySelector('.view-mode').textContent.trim().replace('Modifié', '').trim();
        const quantity = row.querySelector('.quantity-display').textContent;
        const cost = row.querySelector('.cost-display').textContent;
        
        itemToDelete = itemId;
        
        document.getElementById('deleteConfirmText').innerHTML =
            `Êtes-vous sûr de vouloir supprimer cet article?<br><br>` +
            `<strong>Produit:</strong> ${productName}<br>` +
            `<strong>Quantité:</strong> ${quantity}<br>` +
            `<strong>Coût:</strong> ${cost}<br><br>` +
            `Le stock sera diminué et le solde fournisseur sera mis à jour automatiquement.`;
        
        showModal('deletionModal');
    }
});

// Calcul en temps réel
document.addEventListener('input', function(e) {
    if (e.target.classList.contains('quantity-input') || e.target.classList.contains('unit-price-input')) {
        const row = e.target.closest('tr');
        const qty = parseFloat(row.querySelector('.quantity-input').value) || 0;
        const unitPrice = parseFloat(row.querySelector('.unit-price-input').value) || 0;
        const cost = qty * unitPrice;
        
        row.querySelector('.cost-display').textContent = cost.toFixed(2) + ' GNF';
        updateGrandTotal();
    }
});

function updateGrandTotal() {
    let total = 0;
    document.querySelectorAll('#productsTable tbody tr').forEach(function(row) {
        const costText = row.querySelector('.cost-display')?.textContent;
        if (costText) {
            const cost = parseFloat(costText.replace(/[^\d.-]/g, '')) || 0;
            if (!isNaN(cost)) total += cost;
        }
    });
    const grandTotalEl = document.getElementById('grandTotal');
    if (grandTotalEl) {
        grandTotalEl.textContent = total.toFixed(2) + ' GNF';
    }
}

function submitModification() {
    const reason = document.getElementById('modification_reason').value.trim();
    
    if (reason === '') {
        alert('⚠️ Veuillez indiquer la raison de la modification!');
        return;
    }
    
    const form = document.getElementById('modificationForm');
    form.action = 'arrival_details.php?arrival=' + encodeURIComponent('<?= $arrivalNumber; ?>');
    
    const input = document.createElement('input');
    input.type = 'hidden';
    input.name = 'update_arrival_item';
    input.value = '1';
    form.appendChild(input);
    
    form.submit();
}

document.getElementById('confirmDeleteBtn').addEventListener('click', function() {
    const reason = document.getElementById('deletion_reason').value.trim();
    
    if (reason === '') {
        alert('⚠️ Veuillez indiquer la raison de la suppression!');
        return;
    }
    
    if (itemToDelete) {
        const arrivalNum = '<?= addslashes($arrivalNumber); ?>';
        window.location.href = 'arrival_details.php?arrival=' + encodeURIComponent(arrivalNum) + '&delete_item=' + itemToDelete + '&reason=' + encodeURIComponent(reason);
    }
});
</script>

<script src="js/qrcode.js"></script>
<script src="js/qr_bordereau.js"></script>
<script>
function imprimerReception() {
    document.body.classList.add('print-reception');
    window.print();
}
window.addEventListener('afterprint', function () { document.body.classList.remove('print-reception'); });
</script>

</body>
</html>