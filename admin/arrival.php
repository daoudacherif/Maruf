<?php
session_start();
error_reporting(E_ALL);
ini_set('display_errors', 1);
include('includes/dbconnection.php');

// ===================================================
// Auth & contexte admin
// ===================================================
if (empty($_SESSION['imsaid'])) {
    header('Location: logout.php');
    exit;
}
$currentAdminID = intval($_SESSION['imsaid']);

$adminQuery = mysqli_query($con, "SELECT AdminName FROM tbladmin WHERE ID = '$currentAdminID' LIMIT 1");
$adminData = mysqli_fetch_assoc($adminQuery);
$currentAdminName = $adminData['AdminName'] ?? 'Admin';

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
// FONCTION: Mise à jour automatique du prix d'achat moyen
// ===================================================
function updateProductCostPrice($con, $productId) {
    $sql = "
        SELECT 
            AVG(Cost / Quantity) as avgCost,
            MAX(ArrivalDate) as lastUpdate
        FROM (
            SELECT Cost, Quantity, ArrivalDate
            FROM tblproductarrivals 
            WHERE ProductID = $productId 
            AND Quantity > 0 
            AND Cost > 0
            ORDER BY ArrivalDate DESC 
            LIMIT 5
        ) recent_arrivals
    ";
    
    $result = mysqli_query($con, $sql);
    if ($result && mysqli_num_rows($result) > 0) {
        $data = mysqli_fetch_assoc($result);
        $avgCost = $data['avgCost'] ? $data['avgCost'] : 0;
        
        $updateSql = "
            UPDATE tblproducts 
            SET 
                CostPrice = $avgCost,
                LastCostUpdate = NOW()
            WHERE ID = $productId
        ";
        
        mysqli_query($con, $updateSql);
        return $avgCost;
    }
    return 0;
}

// ===================================================
// NAVIGATION ARRIVAGES
// ===================================================

// Ouvrir un arrivage (détails) depuis la nav
if (isset($_GET['openarrival']) && isset($_GET['arrival'])) {
    $_SESSION['arrivalid'] = $_GET['arrival'];
    header("Location: arrival_details.php");
    exit;
}

// Récup liste des arrivages (plus récentes -> anciennes) en utilisant DeliveryNote
$arrivals = [];
$arrRes = mysqli_query($con, "
    SELECT DeliveryNote, MAX(ArrivalDate) AS arrival_at
    FROM tblproductarrivals
    WHERE DeliveryNote IS NOT NULL AND DeliveryNote != ''
    GROUP BY DeliveryNote
    ORDER BY arrival_at DESC
");
while ($r = mysqli_fetch_assoc($arrRes)) {
    $arrivals[] = ['ArrivalNumber'=>$r['DeliveryNote'],'arrival_at'=>$r['arrival_at']];
}
$currentArrival = null; $currentArrivalDate = null; $nextArrival = null; $prevArrival = null;
if (!empty($arrivals)) {
    $requested = isset($_GET['arrival']) ? $_GET['arrival'] : null;
    $nums = array_column($arrivals, 'ArrivalNumber');
    $currentArrival = ($requested && in_array($requested,$nums,true)) ? $requested : $arrivals[0]['ArrivalNumber'];
    $idx = array_search($currentArrival,$nums,true);
    $nextArrival = ($idx > 0) ? $arrivals[$idx-1]['ArrivalNumber'] : null;
    $prevArrival = ($idx < count($arrivals)-1) ? $arrivals[$idx+1]['ArrivalNumber'] : null;
    $currentArrivalDate = $arrivals[$idx]['arrival_at'];
}

// ===================================================
// 🆕 CHARGER UN ARRIVAGE EXISTANT POUR MODIFICATION
// ===================================================
if (isset($_GET['load_arrival'])) {
    $loadDeliveryNote = mysqli_real_escape_string($con, $_GET['load_arrival']);
    
    // Charger les produits de cet arrivage dans le panier
    $loadQuery = mysqli_query($con, "
        SELECT 
            pa.ProductID,
            p.ProductName,
            p.Price,
            pa.Cost / pa.Quantity as UnitCost,
            pa.Quantity,
            pa.Comments,
            pa.SupplierID,
            pa.DeliveryDate
        FROM tblproductarrivals pa
        JOIN tblproducts p ON pa.ProductID = p.ID
        WHERE pa.DeliveryNote = '$loadDeliveryNote'
    ");
    
    if (mysqli_num_rows($loadQuery) > 0) {
        $_SESSION['temp_arrivals'] = array();
        $_SESSION['editing_arrival'] = $loadDeliveryNote;
        
        $supplierID = null;
        $deliveryDate = null;
        
        while ($item = mysqli_fetch_assoc($loadQuery)) {
            if (!$supplierID) $supplierID = $item['SupplierID'];
            if (!$deliveryDate) $deliveryDate = $item['DeliveryDate'];
            
            $_SESSION['temp_arrivals'][] = array(
                'productid' => $item['ProductID'],
                'productname' => $item['ProductName'],
                'unitprice' => $item['Price'],
                'customprice' => $item['UnitCost'],
                'quantity' => $item['Quantity'],
                'comments' => $item['Comments']
            );
        }
        
        $_SESSION['loaded_supplier'] = $supplierID;
        $_SESSION['loaded_delivery_date'] = $deliveryDate;
        $_SESSION['loaded_delivery_note'] = $loadDeliveryNote;
        
        echo "<script>alert('✅ Arrivage chargé: $loadDeliveryNote\\nVous pouvez maintenant ajouter ou modifier des articles.'); window.location='arrival.php';</script>";
        exit;
    }
}

// ===================================================
// Gestion Panier ARRIVAGE : Add / Delete / Update
// ===================================================

// Ajout au panier d'arrivage
if (isset($_POST['addtoarrival'])) {
    $productId = intval($_POST['productid']);
    $quantity = max(0.5, floatval($_POST['quantity']));
    $customPrice = max(0, floatval($_POST['customprice']));
    
    if ($productId > 0 && $customPrice > 0) {
        $prodInfo = mysqli_query($con, "SELECT ProductName, Price FROM tblproducts WHERE ID='$productId' LIMIT 1");
        if (mysqli_num_rows($prodInfo) > 0) {
            $productData = mysqli_fetch_assoc($prodInfo);
            
            if (!isset($_SESSION['temp_arrivals'])) {
                $_SESSION['temp_arrivals'] = array();
            }
            
            $found = false;
            foreach ($_SESSION['temp_arrivals'] as $key => $item) {
                if ($item['productid'] == $productId) {
                    $_SESSION['temp_arrivals'][$key]['quantity'] += $quantity;
                    $_SESSION['temp_arrivals'][$key]['customprice'] = $customPrice;
                    $found = true;
                    break;
                }
            }
            
            if (!$found) {
                $_SESSION['temp_arrivals'][] = array(
                    'productid' => $productId,
                    'productname' => $productData['ProductName'],
                    'unitprice' => $productData['Price'],
                    'customprice' => $customPrice,
                    'quantity' => $quantity,
                    'comments' => ''
                );
            }
        }
    }
    
    header("Location: arrival.php");
    exit;
}

// Supprimer un Article
if (isset($_GET['delid'])) {
    $delid = intval($_GET['delid']);
    
    if (isset($_SESSION['temp_arrivals']) && isset($_SESSION['temp_arrivals'][$delid])) {
        unset($_SESSION['temp_arrivals'][$delid]);
        $_SESSION['temp_arrivals'] = array_values($_SESSION['temp_arrivals']);
    }
    
    header("Location: arrival.php");
    exit;
}

// Vider tout le panier
if (isset($_GET['clear'])) {
    unset($_SESSION['temp_arrivals']);
    unset($_SESSION['editing_arrival']);
    unset($_SESSION['loaded_supplier']);
    unset($_SESSION['loaded_delivery_date']);
    unset($_SESSION['loaded_delivery_note']);
    header("Location: arrival.php");
    exit;
}

// ===================================================
// MISE À JOUR MASSIVE (toutes les lignes)
// ===================================================
if (isset($_POST['update_all'])) {
    $qtys   = $_POST['qty']   ?? [];
    $prices = $_POST['price'] ?? [];

    if (!is_array($qtys) || !is_array($prices) || empty($qtys)) {
        header("Location: arrival.php");
        exit;
    }

    foreach ($qtys as $index => $qtyRaw) {
        $index    = intval($index);
        $newQty   = max(0.5, floatval($qtyRaw));
        $newPrice = isset($prices[$index]) ? max(0, floatval($prices[$index])) : 0;

        if (isset($_SESSION['temp_arrivals'][$index])) {
            $_SESSION['temp_arrivals'][$index]['quantity'] = $newQty;
            $_SESSION['temp_arrivals'][$index]['customprice'] = $newPrice;
        }
    }

    header("Location: arrival.php");
    exit;
}

// ===================================================
// Checkout + Enregistrement des arrivages
// ===================================================
if (isset($_POST['submit'])) {
    // ✅ VALIDATION DES DATES
    $arrivalDate = isset($_POST['arrivaldate']) && !empty($_POST['arrivaldate']) 
        ? mysqli_real_escape_string($con, $_POST['arrivaldate']) 
        : date('Y-m-d');
    
    $deliveryDate = isset($_POST['deliverydate']) && !empty($_POST['deliverydate'])
        ? mysqli_real_escape_string($con, $_POST['deliverydate'])
        : $arrivalDate;
    
    // Validation du format de date d'arrivage
    $dateObj = DateTime::createFromFormat('Y-m-d', $arrivalDate);
    if (!$dateObj || $dateObj->format('Y-m-d') !== $arrivalDate) {
        echo "<script>alert('❌ Date d\\'arrivage invalide!'); window.location='arrival.php';</script>";
        exit;
    }
    
    // Mettre les deux dates à 00:00:00 pour une comparaison juste
    $dateObj->setTime(0, 0, 0);
    $today = new DateTime();
    $today->setTime(0, 0, 0);
    
    // Vérifier que la date n'est pas dans le futur
    if ($dateObj > $today) {
        echo "<script>alert('❌ La date d\\'arrivage ne peut pas être dans le futur!'); window.location='arrival.php';</script>";
        exit;
    }
    
    // Validation du format de date de livraison
    if ($deliveryDate) {
        $dateObj2 = DateTime::createFromFormat('Y-m-d', $deliveryDate);
        if (!$dateObj2 || $dateObj2->format('Y-m-d') !== $deliveryDate) {
            echo "<script>alert('❌ Date de livraison invalide!'); window.location='arrival.php';</script>";
            exit;
        }
        
        // Mettre la date de livraison à 00:00:00 pour comparaison
        $dateObj2->setTime(0, 0, 0);
        
        // Vérifier que la date de livraison n'est pas dans le futur
        if ($dateObj2 > $today) {
            echo "<script>alert('❌ La date de livraison ne peut pas être dans le futur!'); window.location='arrival.php';</script>";
            exit;
        }
    }
    
    $deliveryNote = mysqli_real_escape_string($con, trim($_POST['deliverynote'] ?? ''));
    $supplierID = intval($_POST['supplierid']);
    $isEditing = isset($_SESSION['editing_arrival']);
    
    if (!isset($_SESSION['temp_arrivals']) || empty($_SESSION['temp_arrivals'])) {
        echo "<script>alert('❌ Erreur: Le panier est vide!'); window.location='arrival.php';</script>";
        exit;
    }
    
    if (empty($deliveryNote)) {
        echo "<script>alert('❌ Erreur: Le N° Bon de Livraison est obligatoire!'); window.location='arrival.php';</script>";
        exit;
    }
    
    // 🆕 Vérifier si on modifie un arrivage existant ou si le numéro existe déjà
    $checkQuery = mysqli_query($con, "SELECT COUNT(*) as count FROM tblproductarrivals WHERE DeliveryNote = '$deliveryNote'");
    $checkResult = mysqli_fetch_assoc($checkQuery);
    $deliveryNoteExists = $checkResult['count'] > 0;
    
    // Si le numéro existe et qu'on n'est PAS en mode édition, demander confirmation
    if ($deliveryNoteExists && !$isEditing) {
        // Vérifier si c'est une soumission avec confirmation
        if (!isset($_POST['confirm_add'])) {
            echo "<script>
                if (confirm('⚠️ Ce N° de Bon de Livraison existe déjà!\\n\\nVoulez-vous ajouter ces produits à l\\'arrivage existant \"$deliveryNote\" ?')) {
                    document.getElementById('confirm_add_input').value = '1';
                    document.getElementById('arrivalForm').submit();
                } else {
                    window.location='arrival.php';
                }
            </script>";
            exit;
        }
    }
    
    // Continuer avec l'enregistrement
    mysqli_autocommit($con, FALSE);
    $ok = true;
    
    foreach ($_SESSION['temp_arrivals'] as $item) {
        $productID = intval($item['productid']);
        $quantity = floatval($item['quantity']);
        $customPrice = floatval($item['customprice']);
        $comment = mysqli_real_escape_string($con, $item['comments']);
        $cost = $customPrice * $quantity;
        
        // 🆕 Si on modifie un arrivage existant, vérifier si ce produit existe déjà
        if ($deliveryNoteExists) {
            $existingCheck = mysqli_query($con, "
                SELECT ID, Quantity FROM tblproductarrivals 
                WHERE DeliveryNote = '$deliveryNote' AND ProductID = '$productID'
                LIMIT 1
            ");
            
            if (mysqli_num_rows($existingCheck) > 0) {
                // Produit existe déjà, mettre à jour
                $existing = mysqli_fetch_assoc($existingCheck);
                $arrivalID = $existing['ID'];
                $oldQty = floatval($existing['Quantity']);
                
                $sqlUpdate = "
                    UPDATE tblproductarrivals 
                    SET 
                        Quantity = $quantity,
                        Cost = $cost,
                        Comments = '$comment',
                        ArrivalDate = '$arrivalDate',
                        DeliveryDate = ".($deliveryDate?"'$deliveryDate'":"NULL").",
                        SupplierID = '$supplierID'
                    WHERE ID = $arrivalID
                ";
                $queryUpdate = mysqli_query($con, $sqlUpdate);
                
                if (!$queryUpdate) {
                    $ok = false;
                    break;
                }
                
                // Ajuster le stock (différence entre nouvelle et ancienne quantité)
                $stockDiff = $quantity - $oldQty;
                
            } else {
                // Nouveau produit dans cet arrivage
                $sqlInsert = "
                    INSERT INTO tblproductarrivals(ProductID, SupplierID, ArrivalDate, DeliveryDate, DeliveryNote, Quantity, Cost, Paid, Dues, Comments)
                    VALUES('$productID', '$supplierID', '$arrivalDate', ".($deliveryDate?"'$deliveryDate'":"NULL").", '$deliveryNote', '$quantity', '$cost', 0, 0, '$comment')
                ";
                $queryInsert = mysqli_query($con, $sqlInsert);
                
                if (!$queryInsert) {
                    $ok = false;
                    break;
                }
                
                $stockDiff = $quantity;
            }
        } else {
            // Nouvel arrivage
            $sqlInsert = "
                INSERT INTO tblproductarrivals(ProductID, SupplierID, ArrivalDate, DeliveryDate, DeliveryNote, Quantity, Cost, Paid, Dues, Comments)
                VALUES('$productID', '$supplierID', '$arrivalDate', ".($deliveryDate?"'$deliveryDate'":"NULL").", '$deliveryNote', '$quantity', '$cost', 0, 0, '$comment')
            ";
            $queryInsert = mysqli_query($con, $sqlInsert);
            
            if (!$queryInsert) {
                $ok = false;
                break;
            }
            
            $stockDiff = $quantity;
        }
        
        // Mettre à jour le stock
        $stockQ = mysqli_query($con, "SELECT $stockColumnName FROM tblproducts WHERE ID='$productID' LIMIT 1");
        if (!$stockQ || mysqli_num_rows($stockQ) == 0) {
            $ok = false;
            break;
        }
        
        $stockR = mysqli_fetch_assoc($stockQ);
        $currentStock = floatval($stockR[$stockColumnName] ?? 0);
        $newStock = $currentStock + $stockDiff;
        
        $sqlUpdateStock = "UPDATE tblproducts SET $stockColumnName = $newStock WHERE ID=$productID";
        $updateResult = mysqli_query($con, $sqlUpdateStock);
        
        if (!$updateResult) {
            $ok = false;
            break;
        }

        // ✅ NOUVEAU : Mise à jour automatique du prix de vente (Price)
        // au prix d'achat saisi à l'arrivage (sans marge). Le dernier
        // arrivage enregistré fait toujours foi, même si ce n'est pas
        // le prix le plus bas ou le plus récent en date.
        if ($customPrice > 0) {
            $sqlUpdatePrice = "UPDATE tblproducts SET Price = $customPrice WHERE ID=$productID";
            $updatePriceResult = mysqli_query($con, $sqlUpdatePrice);

            if (!$updatePriceResult) {
                $ok = false;
                break;
            }
        }

        // Update cost price
        updateProductCostPrice($con, $productID);
    }
    
    if ($ok) {
        mysqli_commit($con);
        mysqli_autocommit($con, TRUE);
        
        unset($_SESSION['temp_arrivals']);
        unset($_SESSION['editing_arrival']);
        unset($_SESSION['loaded_supplier']);
        unset($_SESSION['loaded_delivery_date']);
        unset($_SESSION['loaded_delivery_note']);
        $_SESSION['arrivalid'] = $deliveryNote;
        
        $action = $deliveryNoteExists ? "mis à jour" : "créé";
        echo "<script>alert('✅ Arrivage $action: $deliveryNote\\nDate: " . date('d/m/Y', strtotime($arrivalDate)) . "'); window.location='arrival.php';</script>";
        exit;
    } else {
        mysqli_rollback($con);
        mysqli_autocommit($con, TRUE);
        echo "<script>alert('❌ Erreur lors de l\\'enregistrement de l\\'arrivage!'); window.location='arrival.php';</script>";
        exit;
    }
}

// ===================================================
// Données auxiliaires
// ===================================================

$productNames = [];
$productQuery = mysqli_query($con, "SELECT ProductName FROM tblproducts ORDER BY ProductName");
while ($row = mysqli_fetch_assoc($productQuery)) $productNames[] = $row['ProductName'];

$suppliers = [];
$supplierQuery = mysqli_query($con, "SELECT ID, SupplierName FROM tblsupplier ORDER BY SupplierName");
while ($row = mysqli_fetch_assoc($supplierQuery)) $suppliers[] = $row;

// Liste des arrivages récents (utilisant DeliveryNote)
$sqlArrivals = "
  SELECT 
    DeliveryNote,
    MIN(ArrivalDate) as ArrivalDate,
    COUNT(*) as ProductCount,
    SUM(Cost) as TotalCost
  FROM tblproductarrivals
  WHERE DeliveryNote IS NOT NULL AND DeliveryNote != ''
  GROUP BY DeliveryNote
  ORDER BY ArrivalDate DESC
  
";
$resArrivals = mysqli_query($con, $sqlArrivals);
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <title>Système de Gestion | Arrivages de Produits</title>
    <?php include_once('includes/cs.php'); ?>
    <?php include_once('includes/responsive.php'); ?>
    <style>
        .user-cart-indicator{background:#f8f8f8;border-left:4px solid #27a9e3;padding:10px;margin-bottom:15px}
        .user-cart-indicator i{margin-right:5px;color:#27a9e3}
        .inline-num{width:80px}
        .btn-mini{padding:2px 8px}
        .version-badge{background:#27ae60;color:white;padding:3px 8px;border-radius:3px;font-size:11px;font-weight:bold;margin-left:10px}
        .unique-arrival-badge{background:#3498db;color:white;padding:3px 8px;border-radius:3px;font-size:11px;font-weight:bold;margin-left:10px}
        .stock-mode-badge{background:#e74c3c;color:white;padding:3px 8px;border-radius:3px;font-size:11px;font-weight:bold;margin-left:10px}
        .edit-mode-badge{background:#ff9800;color:white;padding:3px 8px;border-radius:3px;font-size:11px;font-weight:bold;margin-left:10px;animation:pulse 2s infinite}
        @keyframes pulse{0%,100%{opacity:1}50%{opacity:0.7}}
        .custom-price{background-color:#e8f4f8;border:1px solid #bee5eb;padding:5px;border-radius:3px}
        .delivery-fields{background:#f8f9fa;border:2px solid #dee2e6;border-radius:8px;padding:20px;margin:15px 0;box-shadow:0 2px 4px rgba(0,0,0,0.05)}
        .delivery-fields h6{color:#495057;margin-bottom:15px;font-size:16px;border-bottom:2px solid #28a745;padding-bottom:5px}
        .delivery-note{background-color:#e3f2fd;border:2px solid #2196f3;border-radius:4px;font-family:'Courier New',monospace;padding:8px}
        .delivery-date{background-color:#fff3e0;border:2px solid #ff9800;border-radius:4px;padding:8px}
        .cart-total{font-weight:bold;color:#007bff;font-size:18px}
        .arrival-row:hover{background-color:#f5f5f5;cursor:pointer}
        
        /* ✅ Styles pour les champs de date d'arrivage */
        input[name="arrivaldate"] {
            background-color: #e8f5e9;
            border: 2px solid #66bb6a;
            border-radius: 4px;
            padding: 8px;
            font-weight: bold;
        }
        
        .date-icon {
            color: #28a745;
            margin-right: 5px;
        }
        
        .help-inline {
            font-size: 11px;
            color: #6c757d;
            font-style: italic;
            display: block;
            margin-top: 3px;
        }

        /* ✅ Info mise à jour automatique du prix de vente */
        .price-sync-info {
            background:#fff3e0;
            border:1px solid #ffcc80;
            border-radius:4px;
            padding:8px 12px;
            margin-bottom:15px;
            color:#8a5a00;
            font-size:12px;
        }
    </style>
</head>
<body>
    <?php include_once('includes/header.php'); ?>
    <?php include_once('includes/sidebar.php'); ?>
  
    <div id="content">
        <div id="content-header">
            <div id="breadcrumb">
                <a href="dashboard.php" class="tip-bottom"><i class="icon-home"></i> Accueil</a>
                <a href="arrival.php" class="current">Arrivages de Produits</a>
            </div>
            
            <h1>Arrivages de Produits 
                <span class="stock-mode-badge">📦 Gestion des Stocks</span>
                <span class="version-badge">✅ Dates Validées</span>
                <span class="unique-arrival-badge">📋 N° Bon = N° Arrivage</span>
                <?php if (isset($_SESSION['editing_arrival'])): ?>
                <span class="edit-mode-badge">✏️ MODE ÉDITION: <?= htmlspecialchars($_SESSION['editing_arrival']); ?></span>
                <?php endif; ?>
            </h1>

            <!-- ====== NAVIGATION ARRIVAGES ====== -->
            <?php if (!empty($arrivals)) : ?>
            <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;margin:10px 0;padding:10px;border:1px solid #ddd;border-radius:6px;background:#fafafa">
                <strong style="margin-right:10px"><i class="icon-file"></i> Navigation arrivages :</strong>

                <?php if ($prevArrival): ?>
                    <a class="btn btn-mini" href="arrival.php?arrival=<?= htmlspecialchars($prevArrival); ?>" title="Arrivage précédent (plus ancien)">
                        <i class="icon-chevron-left"></i>
                    </a>
                <?php else: ?>
                    <button class="btn btn-mini disabled" title="Pas d'arrivage plus ancien"><i class="icon-chevron-left"></i></button>
                <?php endif; ?>

                <span style="min-width:260px">
                    Arrivage n° <strong><?= htmlspecialchars($currentArrival); ?></strong>
                    <?php if ($currentArrivalDate): ?>
                        <small class="muted">— <?= htmlspecialchars(date('d/m/Y H:i', strtotime($currentArrivalDate))); ?></small>
                    <?php endif; ?>
                </span>

                <?php if ($nextArrival): ?>
                    <a class="btn btn-mini" href="arrival.php?arrival=<?= htmlspecialchars($nextArrival); ?>" title="Arrivage suivant (plus récent)">
                        <i class="icon-chevron-right"></i>
                    </a>
                <?php else: ?>
                    <button class="btn btn-mini disabled" title="Pas d'arrivage plus récent"><i class="icon-chevron-right"></i></button>
                <?php endif; ?>

                <a class="btn btn-info btn-mini" style="margin-left:8px"
                   href="arrival.php?openarrival=1&arrival=<?= htmlspecialchars($currentArrival); ?>">
                   <i class="icon-list"></i> Voir les détails
                </a>
                
                <a class="btn btn-warning btn-mini" style="margin-left:8px"
                   href="arrival.php?load_arrival=<?= htmlspecialchars($currentArrival); ?>"
                   onclick="return confirm('Charger cet arrivage pour modification ?');">
                   <i class="icon-edit"></i> Modifier
                </a>
            </div>
            <?php endif; ?>
            <!-- ====== /NAVIGATION ARRIVAGES ====== -->
        </div>
  
        <div class="container-fluid">
            <hr>

            <div class="user-cart-indicator">
                <i class="icon-user"></i> <strong>Arrivages gérés par: <?= htmlspecialchars($currentAdminName); ?></strong>
                <p class="text-muted small">📦 Système d'arrivage avec validation automatique des dates et modification possible des arrivages existants</p>
            </div>

            <!-- ✅ Info: le prix d'achat saisi met à jour le prix de vente -->
            <div class="price-sync-info">
                <i class="icon-info-sign"></i> <strong>Info:</strong> Le <strong>prix de vente</strong> du produit sera automatiquement mis à jour avec le <strong>prix d'achat saisi ici</strong> dès la validation de l'arrivage (le dernier prix saisi fait foi).
            </div>

            <!-- WIDGET TOTAL PANIER FIXE -->
            <?php if (isset($_SESSION['temp_arrivals']) && count($_SESSION['temp_arrivals']) > 0) {
              $totalPanierWidget = 0;
              foreach ($_SESSION['temp_arrivals'] as $item) {
                $totalPanierWidget += ($item['customprice'] * $item['quantity']);
              }
            ?>
            <div class="alert alert-success" style="margin-bottom: 20px; position: sticky; top: 0; z-index: 100; box-shadow: 0 2px 4px rgba(0,0,0,0.1);">
              <div class="row-fluid">
                <div class="span8">
                  <strong><i class="icon-shopping-cart"></i> PANIER D'ARRIVAGE:</strong> 
                  <?php echo count($_SESSION['temp_arrivals']); ?> produit(s) en attente
                  <?php if (isset($_SESSION['editing_arrival'])): ?>
                  <span class="label label-warning">✏️ Modification: <?= htmlspecialchars($_SESSION['editing_arrival']); ?></span>
                  <?php endif; ?>
                </div>
                <div class="span4" style="text-align: right;">
                  <strong>TOTAL: <span class="cart-total" id="main-cart-total"><?php echo number_format($totalPanierWidget, 2); ?></span> GNF</strong>
                </div>
              </div>
            </div>
            <?php } ?>

            <!-- Recherche produit -->
            <div class="row-fluid">
                <div class="span12">
                    <form method="get" action="arrival.php" class="form-inline">
                        <label>Rechercher des Articles :</label>
                        <input type="text" name="searchTerm" class="span3" placeholder="Nom du produit..." list="productsList" />
                        <datalist id="productsList">
                            <?php foreach ($productNames as $pname): ?>
                                <option value="<?= htmlspecialchars($pname); ?>"></option>
                            <?php endforeach; ?>
                        </datalist>
                        <button type="submit" class="btn btn-primary">Rechercher</button>
                    </form>
                </div>
            </div>
            <hr>

            <!-- Résultats de recherche -->
            <?php if (!empty($_GET['searchTerm'])): 
                $searchTerm = mysqli_real_escape_string($con, $_GET['searchTerm']);
                $sql = "SELECT p.ID, p.ProductName, p.ModelNumber, p.Price, p.$stockColumnName as Stock
                        FROM tblproducts p 
                        WHERE p.ProductName LIKE '%$searchTerm%' OR p.ModelNumber LIKE '%$searchTerm%'";
                $res = mysqli_query($con, $sql);
                $count = mysqli_num_rows($res);
            ?>
            <div class="row-fluid">
                <div class="span12">
                    <h4>Résultats pour "<em><?= htmlentities($searchTerm); ?></em>"</h4>
                    <?php if ($count > 0): ?>
                        <table class="table table-bordered table-striped">
                            <thead>
                                <tr>
                                    <th>#</th>
                                    <th>Nom du Produit</th>
                                    <th>Prix Actuel</th>
                                    <th>Prix d'Achat</th>
                                    <th>Stock Actuel</th>
                                    <th>Quantité</th>
                                    <th>Ajouter</th>
                                </tr>
                            </thead>
                            <tbody>
                            <?php $i=1; while ($row = mysqli_fetch_assoc($res)): ?>
                                <tr>
                                    <td><?= $i++; ?></td>
                                    <td><?= htmlspecialchars($row['ProductName']); ?></td>
                                    <td><?= number_format(floatval($row['Price']),2); ?> GNF</td>
                                    <td>
                                        <form method="post" action="arrival.php" style="margin:0;">
                                            <input type="hidden" name="productid" value="<?= (int)$row['ID']; ?>" />
                                            <input type="number" name="customprice" step="any" value="<?= htmlspecialchars(number_format(floatval($row['Price']),2,'.','')); ?>" class="inline-num custom-price" placeholder="Prix d'achat" />
                                    </td>
                                    <td><?= floatval($row['Stock']); ?></td>
                                    <td>
                                            <input type="number" name="quantity" value="1" min="0.5" step="0.5" class="inline-num" placeholder="Qté" />
                                    </td>
                                    <td>
                                        <button type="submit" name="addtoarrival" class="btn btn-success btn-mini">
                                            <i class="icon-plus"></i> Ajouter
                                        </button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                            </tbody>
                        </table>
                    <?php else: ?>
                        <p style="color:red;">Aucun produit trouvé.</p>
                    <?php endif; ?>
                </div>
            </div>
            <hr>
            <?php endif; ?>
  
            <!-- Checkout -->
            <div class="row-fluid">
                <div class="span12">
                        
                        <!-- Tableau du panier avec édition Qté/Prix -->
                        <div class="widget-box">
                            <div class="widget-title">
                                <span class="icon"><i class="icon-th"></i></span>
                                <h5>📦 Articles en Attente d'Arrivage</h5>
                                <?php if (isset($_SESSION['temp_arrivals']) && count($_SESSION['temp_arrivals']) > 0) { ?>
                                <a href="arrival.php?clear=1" class="btn btn-small btn-danger" style="float:right;margin:3px;" onclick="return confirm('Vider tout le panier ?');">
                                    <i class="icon-remove"></i> Tout Effacer
                                </a>
                                <?php } ?>
                            </div>

                            <!-- Formulaire global pour MAJ massive -->
                            <form method="post" action="arrival.php" id="bulkUpdateForm">
                                <div class="widget-content nopadding">
                                    <table class="table table-bordered" style="font-size: 14px">
                                        <thead>
                                            <tr>
                                                <th>#</th>
                                                <th>Nom du Produit</th>
                                                <th>Prix de Référence</th>
                                                <th>Prix d'Achat (= futur prix de vente)</th>
                                                <th>Quantité</th>
                                                <th>Coût Total</th>
                                                <th>Commentaires</th>
                                                <th>Action</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php
                                            if (isset($_SESSION['temp_arrivals']) && count($_SESSION['temp_arrivals']) > 0) {
                                                $cnt=1; $grandTotal=0;
                                                foreach ($_SESSION['temp_arrivals'] as $index => $item) {
                                                    $pq = floatval($item['quantity']);
                                                    $ppu = floatval($item['customprice']);
                                                    $ref = floatval($item['unitprice']);
                                                    $lineTotal = $pq * $ppu;
                                                    $grandTotal += $lineTotal;
                                                    ?>
                                                    <tr>
                                                        <td><?= $cnt++; ?></td>
                                                        <td><?= htmlspecialchars($item['productname']); ?></td>
                                                        <td><small><?= number_format($ref,2); ?> GNF</small></td>

                                                        <td>
                                                            <input type="number"
                                                                   step="any"
                                                                   name="price[<?= $index; ?>]"
                                                                   value="<?= htmlspecialchars(number_format($ppu,2,'.','')); ?>"
                                                                   class="inline-num custom-price cart-price-input"> GNF
                                                        </td>

                                                        <td>
                                                            <input type="number"
                                                                   name="qty[<?= $index; ?>]"
                                                                   min="0.5" step="0.5"
                                                                   value="<?= floatval($pq); ?>"
                                                                   class="inline-num cart-quantity-input">
                                                        </td>

                                                        <td class="line-total"><?= number_format($lineTotal,2); ?> GNF</td>
                                                        
                                                        <td>
                                                            <input type="text" name="comments[<?= $index; ?>]" 
                                                                   value="<?= htmlspecialchars($item['comments']); ?>"
                                                                   placeholder="Notes..." style="width:100px" />
                                                        </td>

                                                        <td style="text-align:center;">
                                                            <a href="arrival.php?delid=<?= $index; ?>" 
                                                               class="btn btn-mini btn-danger"
                                                               onclick="return confirm('Voulez-vous vraiment supprimer cet article ?');">
                                                               <i class="icon-trash"></i>
                                                            </a>
                                                        </td>
                                                    </tr>
                                                <?php } ?>
                                                <tr style="background-color: #f8f9fa; border-top: 2px solid #007bff;">
                                                    <td colspan="5" style="text-align:right; font-weight:bold; font-size:16px; padding:10px;">
                                                        <strong>TOTAL DU PANIER:</strong>
                                                    </td>
                                                    <td colspan="3" style="font-weight:bold; font-size:18px; color:#007bff; padding:10px;">
                                                        <strong><span class="cart-total"><?= number_format($grandTotal,2); ?></span> GNF</strong>
                                                    </td>
                                                </tr>
                                            <?php } else { ?>
                                                <tr><td colspan="8" style="color:red; text-align:center;">Aucun article dans le panier. Utilisez la recherche ci-dessus.</td></tr>
                                            <?php } ?>
                                        </tbody>
                                    </table>
                                </div>

                                <div class="text-right" style="padding:10px">
                                    <button type="submit" name="update_all" class="btn btn-warning" <?= (isset($_SESSION['temp_arrivals']) && count($_SESSION['temp_arrivals']) > 0 ? '' : 'disabled'); ?>>
                                        <i class="icon-refresh"></i> Mettre à jour tout le panier
                                    </button>
                                </div>
                            </form>
                        </div> <!-- widget-box -->

                        <?php if (isset($_SESSION['temp_arrivals']) && count($_SESSION['temp_arrivals']) > 0) { ?>
                        
                        <!-- FORMULAIRE DE VALIDATION -->
                        <form method="post" action="arrival.php" name="submitForm" id="arrivalForm">
                        <input type="hidden" name="confirm_add" id="confirm_add_input" value="">
                        
                        <!-- Section informations d'arrivage -->
                        <div class="delivery-fields">
                            <h6><i class="icon-truck"></i> 🚚 Informations de Livraison</h6>
                            
                            <?php if (isset($_SESSION['editing_arrival'])): ?>
                            <div class="alert alert-warning" style="margin-bottom: 15px; padding: 8px;">
                              <i class="icon-warning-sign"></i> <strong>MODE ÉDITION:</strong> Vous modifiez l'arrivage 
                              <strong><?= htmlspecialchars($_SESSION['editing_arrival']); ?></strong>
                            </div>
                            <?php else: ?>
                            <div class="alert alert-info" style="margin-bottom: 15px; padding: 8px;">
                              <i class="icon-info-sign"></i> <strong>Dates par défaut :</strong> Aujourd'hui (<?php echo date('d/m/Y'); ?>). 
                              Les dates ne peuvent pas être dans le futur.
                            </div>
                            <?php endif; ?>
                            
                            <div class="row-fluid">
                                <div class="span4">
                                    <div class="control-group">
                                        <label class="control-label"><i class="icon-calendar date-icon"></i> Date d'Arrivage: <span style="color:red">*</span></label>
                                        <div class="controls">
                                            <input type="date" 
                                                   name="arrivaldate" 
                                                   value="<?php echo date('Y-m-d'); ?>" 
                                                   max="<?php echo date('Y-m-d'); ?>"
                                                   required />
                                            <span class="help-inline">📅 Date de réception en stock (obligatoire)</span>
                                        </div>
                                    </div>
                                </div>
                                <div class="span4">
                                    <div class="control-group">
                                        <label class="control-label"><i class="icon-calendar date-icon"></i> Date de Livraison:</label>
                                        <div class="controls">
                                            <input type="date" 
                                                   name="deliverydate" 
                                                   value="<?php echo isset($_SESSION['loaded_delivery_date']) ? $_SESSION['loaded_delivery_date'] : date('Y-m-d'); ?>" 
                                                   max="<?php echo date('Y-m-d'); ?>"
                                                   class="delivery-date" />
                                            <span class="help-inline">🚚 Date de livraison par le fournisseur</span>
                                        </div>
                                    </div>
                                </div>
                                <div class="span4">
                                    <div class="control-group">
                                        <label class="control-label"><i class="icon-barcode"></i> N° Bon de Livraison: <span style="color:red">*</span></label>
                                        <div class="controls">
                                            <input type="text" 
                                                   name="deliverynote" 
                                                   placeholder="Ex: BL2025-001" 
                                                   maxlength="100" 
                                                   class="delivery-note" 
                                                   value="<?= isset($_SESSION['loaded_delivery_note']) ? htmlspecialchars($_SESSION['loaded_delivery_note']) : ''; ?>"
                                                   <?= isset($_SESSION['editing_arrival']) ? 'readonly' : ''; ?>
                                                   required />
                                            <span class="help-inline" style="<?= isset($_SESSION['editing_arrival']) ? 'color:#ff9800' : 'color:#d9534f'; ?>;font-weight:bold">
                                                <?= isset($_SESSION['editing_arrival']) ? '✏️ Mode édition - Numéro verrouillé' : '📋 OBLIGATOIRE - Ce numéro sera utilisé comme N° d\'arrivage'; ?>
                                            </span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="row-fluid">
                                <div class="span12">
                                    <div class="control-group">
                                        <label class="control-label">Sélectionner Fournisseur: <span style="color:red">*</span></label>
                                        <div class="controls">
                                            <select name="supplierid" id="supplier-select" required class="span6">
                                                <option value="">-- Choisir Fournisseur --</option>
                                                <?php foreach ($suppliers as $supplier): ?>
                                                    <option value="<?= $supplier['ID']; ?>" 
                                                            <?= (isset($_SESSION['loaded_supplier']) && $_SESSION['loaded_supplier'] == $supplier['ID']) ? 'selected' : ''; ?>>
                                                        <?= htmlspecialchars($supplier['SupplierName']); ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
  
                        <div class="form-actions" style="text-align:center;">
                            <button class="btn btn-primary btn-large" type="submit" name="submit" id="submit-btn">
                                <i class="icon-ok"></i> <?= isset($_SESSION['editing_arrival']) ? '✏️ Mettre à Jour' : '📦 Valider & Créer'; ?> l'Arrivage (<span class="cart-total"><?= number_format($grandTotal,2); ?></span> GNF)
                            </button>
                        </div>
                        <?php } ?>
                    </form>
                </div>
            </div>

            <hr>

            <!-- LISTE DES ARRIVAGES RÉCENTS -->
            <div class="row-fluid">
                <div class="span12">
                    <div class="widget-box">
                        <div class="widget-title">
                            <span class="icon"><i class="icon-th"></i></span>
                            <h5>📋 Arrivages Récents</h5>
                        </div>
                        <div class="widget-content nopadding">
                            <table class="table table-bordered table-striped data-table">
                                <thead>
                                    <tr>
                                        <th>#</th>
                                        <th>Date d'Arrivage</th>
                                        <th>N° d'Arrivage</th>
                                        <th>Nombre de Produits</th>
                                        <th>Coût Total</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php
                                    $cnt = 1;
                                    while ($row = mysqli_fetch_assoc($resArrivals)) {
                                        ?>
                                        <tr class="arrival-row">
                                            <td><?= $cnt++; ?></td>
                                            <td><?= date('d/m/Y', strtotime($row['ArrivalDate'])); ?></td>
                                            <td><strong><?= htmlspecialchars($row['DeliveryNote']); ?></strong></td>
                                            <td><?= $row['ProductCount']; ?> produit(s)</td>
                                            <td><?= number_format($row['TotalCost'], 2); ?> GNF</td>
                                            <td style="text-align:center;">
                                                <a href="arrival_details.php?arrival=<?= htmlspecialchars($row['DeliveryNote']); ?>" 
                                                   class="btn btn-info btn-mini">
                                                    <i class="icon-list"></i> Détails
                                                </a>
                                                <a href="arrival.php?load_arrival=<?= htmlspecialchars($row['DeliveryNote']); ?>" 
                                                   class="btn btn-warning btn-mini"
                                                   onclick="return confirm('Charger cet arrivage pour modification ?');">
                                                    <i class="icon-edit"></i> Modifier
                                                </a>
                                            </td>
                                        </tr>
                                        <?php
                                    }
                                    ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
  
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
    // ✅ VALIDATION DES DATES (pas de dates futures)
    function validateDateInputs() {
        const dateInputs = document.querySelectorAll('input[type="date"]');
        const today = new Date();
        today.setHours(0, 0, 0, 0);
        
        dateInputs.forEach(function(input) {
            input.addEventListener('change', function() {
                const selectedDate = new Date(this.value);
                selectedDate.setHours(0, 0, 0, 0);
                
                if (selectedDate > today) {
                    alert('⚠️ La date ne peut pas être dans le futur.');
                    this.value = '<?php echo date('Y-m-d'); ?>';
                }
            });
        });
    }
    
    // Fonction pour mettre à jour le total du panier en temps réel
    function updateCartTotal() {
      const priceInputs = document.querySelectorAll('.cart-price-input');
      const quantityInputs = document.querySelectorAll('.cart-quantity-input');
      const lineTotals = document.querySelectorAll('.line-total');
      let totalCart = 0;
      
      priceInputs.forEach(function(priceInput, index) {
        const price = parseFloat(priceInput.value) || 0;
        const qty = parseFloat(quantityInputs[index].value) || 0;
        const lineTotal = price * qty;
        
        if (lineTotals[index]) {
          lineTotals[index].textContent = lineTotal.toFixed(2) + ' GNF';
        }
        
        totalCart += lineTotal;
      });
      
      const totalDisplays = document.querySelectorAll('.cart-total');
      totalDisplays.forEach(function(display) {
        display.textContent = totalCart.toFixed(2);
      });
    }

    // Fonction pour générer automatiquement un numéro de bon de livraison
    function generateDeliveryNote() {
        const today = new Date();
        const year = today.getFullYear();
        const month = String(today.getMonth() + 1).padStart(2, '0');
        const day = String(today.getDate()).padStart(2, '0');
        const time = String(today.getHours()).padStart(2, '0') + String(today.getMinutes()).padStart(2, '0');
        
        return `BL${year}${month}${day}-${time}`;
    }

    document.addEventListener('DOMContentLoaded', function() {
      // ✅ Validation des dates
      validateDateInputs();
      
      // Panier temporaire
      const cartPriceInputs = document.querySelectorAll('.cart-price-input');
      const cartQuantityInputs = document.querySelectorAll('.cart-quantity-input');
      
      cartPriceInputs.forEach(function(input) {
        input.addEventListener('input', updateCartTotal);
      });
      
      cartQuantityInputs.forEach(function(input) {
        input.addEventListener('input', updateCartTotal);
      });

      // Bouton auto-génération bon de livraison (seulement si pas en mode édition)
      const deliveryNoteInput = document.querySelector('input[name="deliverynote"]');
      if (deliveryNoteInput && !deliveryNoteInput.hasAttribute('readonly')) {
        const autoBtn = document.createElement('button');
        autoBtn.type = 'button';
        autoBtn.className = 'btn btn-mini btn-info';
        autoBtn.innerHTML = '✨ Auto';
        autoBtn.title = 'Générer un numéro automatique';
        autoBtn.style.marginLeft = '5px';
        
        autoBtn.addEventListener('click', function() {
          deliveryNoteInput.value = generateDeliveryNote();
        });
        
        if (deliveryNoteInput.parentNode) {
          deliveryNoteInput.parentNode.appendChild(autoBtn);
        }
      }

      // Synchroniser date de livraison avec date d'arrivage
      const arrivalDateInput = document.querySelector('input[name="arrivaldate"]');
      const deliveryDateInput = document.querySelector('input[name="deliverydate"]');
      
      if (arrivalDateInput && deliveryDateInput) {
        arrivalDateInput.addEventListener('change', function() {
          if (!deliveryDateInput.value) {
            deliveryDateInput.value = this.value;
          }
        });
      }
    });
    </script>
</body>
</html>