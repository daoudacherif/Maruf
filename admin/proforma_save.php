<?php
/**
 * proforma_save.php
 * Sauvegarde d'une facture proforma avec ses articles
 */
session_start();
header('Content-Type: application/json; charset=utf-8');

// Activer les logs d'erreur
ini_set('display_errors', 0); // Ne pas afficher les erreurs dans la réponse JSON
ini_set('log_errors', 1);
ini_set('error_log', __DIR__ . '/logs/proforma_errors.log');

// Fonction de log
function logDebug($message, $data = null) {
    $logFile = __DIR__ . '/logs/proforma_debug.log';
    $timestamp = date('Y-m-d H:i:s');
    $logMessage = "[$timestamp] SAVE.PHP - $message";
    if ($data !== null) {
        $logMessage .= " | Data: " . print_r($data, true);
    }
    $logMessage .= PHP_EOL;
    @file_put_contents($logFile, $logMessage, FILE_APPEND);
}

try {
    logDebug("=== DEBUT proforma_save.php ===");
    
    // Vérification session
    if (!isset($_SESSION['imsaid']) || empty($_SESSION['imsaid'])) {
        logDebug("Session non valide");
        echo json_encode([
            'success' => false,
            'message' => 'Session expirée. Veuillez vous reconnecter.'
        ]);
        exit;
    }
    
    $adminID = intval($_SESSION['imsaid']);
    logDebug("Admin ID", $adminID);
    
    // Connexion DB
    include('includes/dbconnection.php');
    
    if (!isset($con) || !$con) {
        logDebug("Connexion DB échouée");
        throw new Exception("Connexion à la base de données échouée");
    }
    
    logDebug("Connexion DB OK");
    
    // Récupération des données POST
    $customerMasterId = isset($_POST['customer_master_id']) ? intval($_POST['customer_master_id']) : 0;
    $customerName     = isset($_POST['customer_name']) ? trim($_POST['customer_name']) : '';
    $customerContact  = isset($_POST['customer_contact']) ? trim($_POST['customer_contact']) : '';
    $proformaDate     = isset($_POST['proforma_date']) ? $_POST['proforma_date'] : date('Y-m-d');
    $validityDays     = isset($_POST['validity_days']) ? intval($_POST['validity_days']) : 7;
    $discount         = isset($_POST['discount']) ? floatval($_POST['discount']) : 0;
    $notes            = isset($_POST['notes']) ? trim($_POST['notes']) : '';
    $proformaStatus   = isset($_POST['proforma_status']) ? $_POST['proforma_status'] : 'draft';
    $itemsJson        = isset($_POST['items_json']) ? $_POST['items_json'] : '[]';
    
    logDebug("Données reçues", [
        'customer_master_id' => $customerMasterId,
        'customer_name' => $customerName,
        'items_json_length' => strlen($itemsJson)
    ]);
    
    // Validation
    if (empty($customerName)) {
        logDebug("Nom client manquant");
        echo json_encode([
            'success' => false,
            'message' => 'Le nom du client est requis'
        ]);
        exit;
    }
    
    // Décoder les articles
    $items = json_decode($itemsJson, true);
    if (!is_array($items) || empty($items)) {
        logDebug("Items invalides ou vides");
        echo json_encode([
            'success' => false,
            'message' => 'Aucun article dans la proforma'
        ]);
        exit;
    }
    
    logDebug("Nombre d'articles", count($items));
    
    // Calcul des totaux
    $totalAmount = 0;
    foreach ($items as $item) {
        $qty = floatval($item['quantity'] ?? 0);
        $price = floatval($item['unit_price'] ?? 0);
        $totalAmount += ($qty * $price);
    }
    
    $netAmount = max(0, $totalAmount - $discount);
    
    logDebug("Montants calculés", [
        'total' => $totalAmount,
        'discount' => $discount,
        'net' => $netAmount
    ]);
    
    // Calcul date d'expiration
    $expiryDate = date('Y-m-d', strtotime($proformaDate . ' + ' . $validityDays . ' days'));
    
    // Génération numéro proforma (format: PF-YYYYMMDD-XXX)
    $prefix = 'PF-' . date('Ymd', strtotime($proformaDate)) . '-';
    
    // Trouver le prochain numéro séquentiel pour aujourd'hui
    $seqQuery = mysqli_query($con, 
        "SELECT proforma_number FROM tbl_proformas 
         WHERE proforma_number LIKE '{$prefix}%' 
         ORDER BY id DESC LIMIT 1");
    
    if ($seqQuery && mysqli_num_rows($seqQuery) > 0) {
        $lastRow = mysqli_fetch_assoc($seqQuery);
        $lastNum = intval(substr($lastRow['proforma_number'], -3));
        $nextNum = $lastNum + 1;
    } else {
        $nextNum = 1;
    }
    
    $proformaNumber = $prefix . str_pad($nextNum, 3, '0', STR_PAD_LEFT);
    logDebug("Numéro proforma généré", $proformaNumber);
    
    // Démarrer transaction
    mysqli_begin_transaction($con);
    
    try {
        // Insertion proforma principale
        $stmt = mysqli_prepare($con,
            "INSERT INTO tbl_proformas (
                proforma_number, customer_master_id, customer_name, customer_contact,
                proforma_date, validity_days, expiry_date,
                total_amount, discount, net_amount, notes, status, created_by, created_at
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())");
        
        if (!$stmt) {
            throw new Exception("Erreur préparation requête proforma: " . mysqli_error($con));
        }
        
        mysqli_stmt_bind_param($stmt, 'sisssissdssi',
            $proformaNumber,
            $customerMasterId,
            $customerName,
            $customerContact,
            $proformaDate,
            $validityDays,
            $expiryDate,
            $totalAmount,
            $discount,
            $netAmount,
            $notes,
            $proformaStatus,
            $adminID
        );
        
        if (!mysqli_stmt_execute($stmt)) {
            throw new Exception("Erreur insertion proforma: " . mysqli_stmt_error($stmt));
        }
        
        $proformaId = mysqli_insert_id($con);
        logDebug("Proforma insérée", ['id' => $proformaId]);
        
        mysqli_stmt_close($stmt);
        
        // Insertion des articles
        $stmtItem = mysqli_prepare($con,
            "INSERT INTO tbl_proforma_items (
                proforma_id, product_id, product_name, quantity, unit_price, total_price,
                type_echeance, nombre_jours
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
        
        if (!$stmtItem) {
            throw new Exception("Erreur préparation requête items: " . mysqli_error($con));
        }
        
        $insertedItems = 0;
        foreach ($items as $item) {
            $productId    = intval($item['product_id'] ?? 0);
            $productName  = trim($item['product_name'] ?? '');
            $quantity     = floatval($item['quantity'] ?? 0);
            $unitPrice    = floatval($item['unit_price'] ?? 0);
            $totalPrice   = $quantity * $unitPrice;
            $typeEcheance = trim($item['type_echeance'] ?? 'immediat');
            $nombreJours  = intval($item['nombre_jours'] ?? 0);
            
            mysqli_stmt_bind_param($stmtItem, 'iisddsi',
                $proformaId,
                $productId,
                $productName,
                $quantity,
                $unitPrice,
                $totalPrice,
                $typeEcheance,
                $nombreJours
            );
            
            if (!mysqli_stmt_execute($stmtItem)) {
                throw new Exception("Erreur insertion item: " . mysqli_stmt_error($stmtItem));
            }
            
            $insertedItems++;
        }
        
        mysqli_stmt_close($stmtItem);
        logDebug("Articles insérés", $insertedItems);
        
        // Valider la transaction
        mysqli_commit($con);
        logDebug("Transaction validée");
        
        // Réponse succès
        echo json_encode([
            'success' => true,
            'proforma_id' => $proformaId,
            'proforma_number' => $proformaNumber,
            'message' => 'Proforma sauvegardée avec succès'
        ]);
        
        logDebug("=== FIN proforma_save.php - SUCCES ===");
        
    } catch (Exception $e) {
        // Annuler la transaction en cas d'erreur
        mysqli_rollback($con);
        logDebug("Transaction annulée - ERREUR", $e->getMessage());
        throw $e;
    }
    
} catch (Exception $e) {
    logDebug("ERREUR GENERALE", $e->getMessage());
    
    echo json_encode([
        'success' => false,
        'message' => 'Erreur serveur: ' . $e->getMessage()
    ]);
}
?>