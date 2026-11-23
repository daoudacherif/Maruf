<?php
session_start();
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);
ini_set('log_errors', 1);
ini_set('error_log', '/tmp/php_errors.log');

include('includes/dbconnection.php');
include_once('includes/sms_solde.php');

// Auth
if (!isset($_SESSION['imsaid']) || empty($_SESSION['imsaid'])) {
    header("Location: login.php");
    exit;
}
$currentAdminID = $_SESSION['imsaid'];

// Admin name (affichage)
$adminQuery = mysqli_query($con, "SELECT AdminName FROM tbladmin WHERE ID = '".intval($currentAdminID)."'");
$adminData = mysqli_fetch_assoc($adminQuery);
$currentAdminName = $adminData['AdminName'] ?? 'Admin';

/* ===================== FONCTIONS AVANCES ===================== */

function generateUniqueBillingNumber($con) {
    $queryCart = mysqli_query($con, "SELECT BillingId FROM tblcart WHERE BillingId IS NOT NULL ORDER BY CAST(BillingId AS UNSIGNED) DESC LIMIT 1");
    $maxCart = 0;
    if ($queryCart && $row = mysqli_fetch_assoc($queryCart)) {
        $maxCart = intval($row['BillingId']);
    }
    
    $queryCustomer = mysqli_query($con, "SELECT BillingNumber FROM tblcustomer WHERE BillingNumber IS NOT NULL ORDER BY CAST(BillingNumber AS UNSIGNED) DESC LIMIT 1");
    $maxCustomer = 0;
    if ($queryCustomer && $row = mysqli_fetch_assoc($queryCustomer)) {
        $maxCustomer = intval($row['BillingNumber']);
    }
    
    $queryCreditCart = mysqli_query($con, "SELECT BillingId FROM tblcreditcart WHERE BillingId IS NOT NULL ORDER BY CAST(BillingId AS UNSIGNED) DESC LIMIT 1");
    $maxCreditCart = 0;
    if ($queryCreditCart && $row = mysqli_fetch_assoc($queryCreditCart)) {
        $maxCreditCart = intval($row['BillingId']);
    }
    
    $lastNumber = max($maxCart, $maxCustomer, $maxCreditCart);
    $nextNumber = $lastNumber + 1;
    
    if ($nextNumber > 99999) {
        $nextNumber = 1;
    }
    
    $billingnum = str_pad($nextNumber, 4, '0', STR_PAD_LEFT);
    
    error_log("DEBUG: Numéro de facture séquentiel généré: $billingnum (précédent: $lastNumber)");
    
    return $billingnum;
}

function getCustomerAdvanceBalance($con, $customerContact) {
    $contact = mysqli_real_escape_string($con, $customerContact);
    $query = "SELECT id, CustomerName, TotalDues FROM tblcustomer_master WHERE CustomerContact = '$contact' AND Status = 'active' AND TotalDues < 0 LIMIT 1";
    $result = mysqli_query($con, $query);
    if ($result && mysqli_num_rows($result) > 0) {
        $data = mysqli_fetch_assoc($result);
        $data['AdvanceBalance'] = abs($data['TotalDues']);
        return $data;
    }
    return null;
}

function useCustomerAdvance($con, $customerMasterId, $amountUsed, $invoiceNumber, $adminId) {
    error_log("DEBUG useCustomerAdvance: Customer=$customerMasterId, Amount=$amountUsed");
    
    $balanceQuery = mysqli_query($con, "SELECT AdvanceBalance FROM tblcustomer_master WHERE id = '$customerMasterId'");
    if (!$balanceQuery) {
        error_log("DEBUG: Erreur requête balance: " . mysqli_error($con));
        return false;
    }
    
    $balanceData = mysqli_fetch_assoc($balanceQuery);
    $currentBalance = floatval($balanceData['AdvanceBalance'] ?? 0);
    
    error_log("DEBUG: Solde actuel: $currentBalance");
    
    if ($currentBalance <= 0 || $amountUsed > $currentBalance) {
        error_log("DEBUG: Pas assez d'avance (disponible: $currentBalance, demandé: $amountUsed)");
        return false;
    }
    
    $newBalance = $currentBalance - $amountUsed;
    
    $updateQuery = "UPDATE tblcustomer_master SET AdvanceBalance = '$newBalance' WHERE id = '$customerMasterId'";
    if (!mysqli_query($con, $updateQuery)) {
        error_log("DEBUG: Erreur mise à jour balance: " . mysqli_error($con));
        return false;
    }
    
    $description = "Utilisation avance pour facture $invoiceNumber";
    $sql = "INSERT INTO tbl_customer_advances 
            (CustomerMasterID, AdvanceType, Amount, BalanceAfter, PaymentMethod, RelatedInvoice, Comments, ProcessedBy, ProcessedDate, Status) 
            VALUES ('$customerMasterId', 'usage', '-$amountUsed', '$newBalance', 'advance', '$invoiceNumber', '$description', '$adminId', NOW(), 'active')";
    
    $result = mysqli_query($con, $sql);
    if (!$result) {
        error_log("DEBUG: Erreur insertion historique: " . mysqli_error($con));
        return false;
    }
    
    $GLOBALS['dernier_usage_avance_id'] = mysqli_insert_id($con); // pour le SMS solde
    error_log("DEBUG: Avance utilisée avec succès");
    return true;
}

function pm_requires_bank($method) {
    return in_array(strtolower(trim($method)), ['virement', 'cheque', 'chèque']);
}

/**
 * Recherche un client dans tblcustomer_master par numéro de téléphone.
 * S'il n'existe pas, le crée automatiquement.
 * Retourne l'id du client (int) ou null en cas d'échec.
 */
function findOrCreateCustomerMaster($con, $name, $contact) {
    $contactEsc = mysqli_real_escape_string($con, trim($contact));
    $nameEsc    = mysqli_real_escape_string($con, trim($name));

    if ($contactEsc === '') {
        error_log("DEBUG findOrCreateCustomerMaster: numéro de téléphone vide, impossible de lier/créer");
        return null;
    }

    // 1. Recherche d'un client existant avec ce numéro
    $q = mysqli_query($con, "SELECT id FROM tblcustomer_master WHERE CustomerContact = '$contactEsc' LIMIT 1");
    if ($q && $row = mysqli_fetch_assoc($q)) {
        error_log("DEBUG findOrCreateCustomerMaster: client existant trouvé, id=" . $row['id']);
        return intval($row['id']);
    }

    // 2. Aucun client trouvé -> création automatique
    $ins = mysqli_query($con, "
        INSERT INTO tblcustomer_master (CustomerName, CustomerContact, Status, CustomerRegdate)
        VALUES ('$nameEsc', '$contactEsc', 'active', NOW())
    ");
    if ($ins) {
        $newId = mysqli_insert_id($con);
        error_log("DEBUG findOrCreateCustomerMaster: nouveau client créé, id=$newId");
        return $newId;
    }

    error_log("DEBUG findOrCreateCustomerMaster: échec création - " . mysqli_error($con));
    return null;
}

/* ===================== NAVIGATION FACTURES ===================== */
if (isset($_GET['bill']) && !isset($_GET['openinvoice'])) {
    $currentBill = mysqli_real_escape_string($con, $_GET['bill']);
    error_log("DEBUG: Navigation vers facture: $currentBill");
}

if (isset($_GET['openinvoice']) && isset($_GET['bill'])) {
    $_SESSION['invoiceid'] = $_GET['bill'];
    error_log("DEBUG: Ouverture facture dans invoice.php: " . $_GET['bill']);
    header("Location: invoice.php");
    exit;
}

$invoices = [];
$invRes = mysqli_query($con, "
    SELECT BillingId, MAX(CartDate) AS billed_at
    FROM tblcart
    WHERE IsCheckOut = 1
      AND BillingId IS NOT NULL
      AND AdminID = '".intval($currentAdminID)."'
    GROUP BY BillingId
    ORDER BY CAST(BillingId AS UNSIGNED) DESC, billed_at DESC
");

if (!$invRes) {
    error_log("ERREUR SQL navigation: " . mysqli_error($con));
}

while ($r = mysqli_fetch_assoc($invRes)) {
    $invoices[] = [
        'BillingId' => $r['BillingId'],
        'billed_at' => $r['billed_at'],
    ];
}

$currentBill = null; 
$currentBillDate = null; 
$nextBill = null; 
$prevBill = null;

if (!empty($invoices)) {
    $requested = isset($_GET['bill']) ? $_GET['bill'] : null;
    $ids = array_column($invoices, 'BillingId');
    
    error_log("DEBUG: Facture demandée: " . ($requested ?? 'null'));
    error_log("DEBUG: Factures disponibles: " . implode(', ', $ids));
    
    if ($requested && in_array($requested, $ids, true)) {
        $currentBill = $requested;
        error_log("DEBUG: Facture trouvée dans la liste");
    } else {
        $currentBill = $invoices[0]['BillingId'];
        error_log("DEBUG: Utilisation de la dernière facture: $currentBill");
    }
    
    $idx = array_search($currentBill, $ids, true);
    
    if ($idx !== false) {
        $nextBill = ($idx > 0) ? $invoices[$idx - 1]['BillingId'] : null;
        $prevBill = ($idx < count($invoices) - 1) ? $invoices[$idx + 1]['BillingId'] : null;
        $currentBillDate = $invoices[$idx]['billed_at'];
        
        error_log("DEBUG: Index: $idx, Next: " . ($nextBill ?? 'null') . ", Prev: " . ($prevBill ?? 'null'));
    }
}

/* ===== Remise ===== */
if (isset($_POST['applyDiscount'])) {
    $discountValue = max(0, floatval($_POST['discount']));
    $grandTotal = 0;
    $cartQuery = mysqli_query($con, "SELECT ProductQty, Price FROM tblcart WHERE IsCheckOut=0 AND AdminID='$currentAdminID'");
    while ($row = mysqli_fetch_assoc($cartQuery)) {
        $qty = floatval($row['ProductQty']);
        $price = floatval($row['Price']);
        $grandTotal += $qty * $price;
    }

    $isPercentage = isset($_POST['discountType']) && $_POST['discountType'] === 'percentage';
    if ($isPercentage) {
        $discountValue = min(100, $discountValue);
        $actualDiscount = ($discountValue / 100) * $grandTotal;
    } else {
        $actualDiscount = min($grandTotal, $discountValue);
    }

    $_SESSION['discount']      = $actualDiscount;
    $_SESSION['discountType']  = $isPercentage ? 'percentage' : 'absolute';
    $_SESSION['discountValue'] = $discountValue;

    header("Location: cart.php");
    exit;
}

$discount     = $_SESSION['discount']     ?? 0;
$discountType = $_SESSION['discountType'] ?? 'absolute';
$discountValue= $_SESSION['discountValue']?? 0;

/* ===== Suppression d'un item ===== */
if (isset($_GET['delid'])) {
    $delid = intval($_GET['delid']);
    mysqli_query($con, "DELETE FROM tblcart WHERE ID = $delid AND IsCheckOut = 0 AND AdminID = '$currentAdminID'");
    header("Location: cart.php");
    exit;
}

/* ===== Mise à jour massive ===== */
if (isset($_POST['update_all'])) {
    $qtys   = $_POST['qty']   ?? [];
    $prices = $_POST['price'] ?? [];

    if (!is_array($qtys) || !is_array($prices) || empty($qtys)) {
        header("Location: cart.php");
        exit;
    }

    mysqli_autocommit($con, false);
    $ok = true;

    foreach ($qtys as $cartId => $qtyRaw) {
        $cartId   = intval($cartId);
        $newQty   = max(0.5, floatval($qtyRaw));
        $newPrice = isset($prices[$cartId]) ? max(0, floatval($prices[$cartId])) : null;

        if ($newPrice === null) { $ok = false; break; }

        $sql  = "SELECT c.ID, c.ProductId, p.ProductName, p.Stock
                 FROM tblcart c
                 JOIN tblproducts p ON p.ID = c.ProductId
                 WHERE c.ID = ? AND c.IsCheckOut = 0 AND c.AdminID = ?
                 LIMIT 1";
        $stmt = mysqli_prepare($con, $sql);
        mysqli_stmt_bind_param($stmt, 'ii', $cartId, $currentAdminID);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);

        if (!$res || mysqli_num_rows($res) === 0) { $ok = false; break; }

        $line  = mysqli_fetch_assoc($res);
        $stock = floatval($line['Stock']);

        if ($stock <= 0 || $newQty > $stock) { $ok = false; break; }

        $newPriceSQL = number_format($newPrice, 2, '.', '');
        $upd = mysqli_query($con, "
            UPDATE tblcart
            SET ProductQty = '{$newQty}', Price = '{$newPriceSQL}'
            WHERE ID = '{$cartId}' AND IsCheckOut = 0 AND AdminID = '{$currentAdminID}'
        ");
        if (!$upd) { $ok = false; break; }
    }

    if ($ok) { mysqli_commit($con); }
    else     { mysqli_rollback($con); }
    mysqli_autocommit($con, true);

    header("Location: cart.php");
    exit;
}

/* ===== Ajout au panier ===== */
if (isset($_POST['addtocart'])) {
    $productId = intval($_POST['productid']);
    $quantity  = max(0.5, floatval($_POST['quantity']));
    $price     = max(0, floatval($_POST['price']));

    $stockRes = mysqli_query($con, "SELECT Stock, ProductName FROM tblproducts WHERE ID='$productId' LIMIT 1");
    if (!$stockRes || mysqli_num_rows($stockRes) === 0) {
        header("Location: cart.php"); exit;
    }
    $row = mysqli_fetch_assoc($stockRes);
    $stock = floatval($row['Stock']);

    if ($stock <= 0) { header("Location: cart.php"); exit; }
    if ($quantity > $stock) { header("Location: cart.php"); exit; }

    $exist = mysqli_query($con, "SELECT ID, ProductQty FROM tblcart WHERE ProductId='$productId' AND IsCheckOut=0 AND AdminID='$currentAdminID' LIMIT 1");
    if (mysqli_num_rows($exist) > 0) {
        $c = mysqli_fetch_assoc($exist);
        $newQty = floatval($c['ProductQty']) + $quantity;
        if ($newQty > $stock) { header("Location: cart.php"); exit; }
        mysqli_query($con, "UPDATE tblcart SET ProductQty='$newQty', Price='".number_format($price,2,'.','')."' WHERE ID='{$c['ID']}'");
    } else {
        mysqli_query($con, "INSERT INTO tblcart(ProductId, ProductQty, Price, IsCheckOut, AdminID) VALUES('$productId','$quantity','".number_format($price,2,'.','')."',0,'$currentAdminID')");
    }

    header("Location: cart.php");
    exit;
}

/* ===== Checkout comptant ===== */
if (isset($_POST['submit'])) {
    error_log("DEBUG: Formulaire soumis");
    
    $custname    = mysqli_real_escape_string($con, trim($_POST['customername']));
    $custmobile  = preg_replace('/[^0-9+]/','', $_POST['mobilenumber']);
    if (preg_match('/^[0-9]{9}$/', $custmobile)) {
        $custmobile = '+224' . $custmobile;
    } elseif (preg_match('/^224[0-9]{9}$/', $custmobile)) {
        $custmobile = '+' . $custmobile;
    }

    $invoiceDate = isset($_POST['invoice_date']) && !empty($_POST['invoice_date']) 
        ? mysqli_real_escape_string($con, $_POST['invoice_date']) 
        : date('Y-m-d');
    
    $dateObj = DateTime::createFromFormat('Y-m-d', $invoiceDate);
    if (!$dateObj || $dateObj->format('Y-m-d') !== $invoiceDate) {
        error_log("DEBUG: Format de date invalide: $invoiceDate");
        header("Location: cart.php?error=invalid_date");
        exit;
    }
    
    $invoiceDatetime = $invoiceDate . ' ' . date('H:i:s');
    error_log("DEBUG: Date facture: $invoiceDatetime");

    $modepayment = mysqli_real_escape_string($con, $_POST['modepayment']);
    error_log("DEBUG: Mode paiement initial: " . $modepayment);

    // ===== ORANGE MONEY : récupération du montant =====
    $orangeMoneyAmount = null;
    if ($modepayment === 'orange_money') {
        $orangeMoneyAmount = floatval($_POST['orange_money_amount'] ?? 0);
        // Le montant réel sera fixé après calcul du grossTotal si vide
    }

    $useAdvance = isset($_POST['use_advance']) && $_POST['use_advance'] == '1';
    $advanceAmount = 0;
    $customerMasterId = null;
    
    error_log("DEBUG: Use advance: " . ($useAdvance ? 'OUI' : 'NON'));
    
    if ($useAdvance) {
        $modepayment = 'advance';
        error_log("DEBUG: Mode paiement forcé à: advance");
        
        $customerMasterId = intval($_POST['advance_customer_id'] ?? 0);
        $maxAdvance = floatval($_POST['max_advance'] ?? 0);
        $requestedAdvance = floatval($_POST['advance_amount'] ?? 0);
        $advanceAmount = $requestedAdvance > 0 ? min($requestedAdvance, $maxAdvance) : $maxAdvance;
        
        error_log("DEBUG: Customer ID: $customerMasterId, Advance: $advanceAmount");
        
        if ($customerMasterId <= 0 || $advanceAmount <= 0) {
            error_log("DEBUG: Échec - Customer ID ou montant avance invalide");
            header("Location: cart.php?error=advance_invalid"); 
            exit;
        }

        $customerCheck = mysqli_query($con, "SELECT CustomerName, CustomerContact FROM tblcustomer_master WHERE id = '$customerMasterId' AND Status = 'active'");
        if ($customerCheck && mysqli_num_rows($customerCheck) > 0) {
            $customerData = mysqli_fetch_assoc($customerCheck);
            $custname = $customerData['CustomerName'];
            $custmobile = $customerData['CustomerContact'];
            error_log("DEBUG: Client trouvé: " . $custname);
        } else {
            error_log("DEBUG: Échec - Client non trouvé");
            header("Location: cart.php?error=customer_not_found"); 
            exit;
        }
    }

    $bankAccountId    = null;
    $paymentReference = null;
    if (in_array($modepayment, ['cheque','virement'], true)) {
        $bankAccountId    = intval($_POST['bank_account'] ?? 0);
        $paymentReference = mysqli_real_escape_string($con, trim($_POST['payment_reference'] ?? ''));
        if ($bankAccountId <= 0 || $paymentReference === '') {
            error_log("DEBUG: Échec - Données bancaires manquantes");
            header("Location: cart.php?error=bank_info_missing"); 
            exit;
        }
    }

    /* ===== Lien avec la fiche client (tblcustomer_master) =====
       - Si le client a été choisi dans le sélecteur "Client existant", on utilise son ID directement.
       - Sinon (saisie manuelle / nouveau client), on cherche un client avec ce numéro de téléphone
         dans tblcustomer_master ; s'il n'existe pas, on le crée automatiquement.
       - En mode "avance", $customerMasterId est déjà résolu plus haut : on n'y touche pas. */
    if (!$useAdvance) {
        $selectedMasterId = isset($_POST['customer_master_id_selected']) ? intval($_POST['customer_master_id_selected']) : 0;
        if ($selectedMasterId > 0) {
            $customerMasterId = $selectedMasterId;
            error_log("DEBUG: Client existant sélectionné dans la liste, master ID: $customerMasterId");
        } else {
            $customerMasterId = findOrCreateCustomerMaster($con, $custname, $custmobile);
            error_log("DEBUG: Résolution auto client (find-or-create), master ID: " . ($customerMasterId ?? 'NULL'));
        }
    }

    $grand = 0;
    $cartQ = mysqli_query($con, "SELECT ProductQty, Price FROM tblcart WHERE IsCheckOut=0 AND AdminID='$currentAdminID'");
    while ($r = mysqli_fetch_assoc($cartQ)) {
        $qty = floatval($r['ProductQty']);
        $price = floatval($r['Price']);
        $grand += $qty * $price;
    }
    $grossTotal = max(0, $grand - ($discount ?? 0));
    $netTotal = max(0, $grossTotal - $advanceAmount);

    // ===== ORANGE MONEY : si montant non saisi, utiliser le total =====
    if ($modepayment === 'orange_money' && ($orangeMoneyAmount <= 0)) {
        $orangeMoneyAmount = $grossTotal;
    }

    error_log("DEBUG: Grand total: $grand, Discount: $discount, Gross: $grossTotal, Net: $netTotal");
    if ($modepayment === 'orange_money') {
        error_log("DEBUG: Montant Orange Money: $orangeMoneyAmount");
    }

    $stockCheck = mysqli_query($con,"
        SELECT p.ProductName, p.Stock, c.ProductQty
        FROM tblcart c
        JOIN tblproducts p ON p.ID=c.ProductId
        WHERE c.IsCheckOut=0 AND c.AdminID='$currentAdminID'
    ");
    $hasError = false;
    while ($row = mysqli_fetch_assoc($stockCheck)) {
        $stockVal = floatval($row['Stock']);
        $qtyVal = floatval($row['ProductQty']);
        if ($stockVal <= 0 || $stockVal < $qtyVal) { 
            error_log("DEBUG: Problème stock: " . $row['ProductName'] . " (stock: {$stockVal}, demandé: {$qtyVal})");
            $hasError = true; 
            break; 
        }
    }
    if ($grossTotal <= 0) {
        error_log("DEBUG: Échec - Total <= 0");
        $hasError = true;
    }

    if ($hasError) { 
        error_log("DEBUG: Échec - Erreur validation");
        header("Location: cart.php?error=validation_failed"); 
        exit; 
    }

    $billingnum = generateUniqueBillingNumber($con);

    mysqli_autocommit($con, FALSE);
    $ok = true;

    $q1 = mysqli_query($con, "UPDATE tblcart SET BillingId='$billingnum', IsCheckOut=1, CartDate='$invoiceDatetime' WHERE IsCheckOut=0 AND AdminID='$currentAdminID'");
    if (!$q1) {
        error_log("DEBUG: Échec mise à jour panier: " . mysqli_error($con));
        $ok = false;
    }

    if ($ok) {
        $masterIdSQL = $customerMasterId ? "'$customerMasterId'" : "NULL";
        $paidAmount = $grossTotal;
        $duesAmount = 0;
        
        $q2 = mysqli_query($con, "
            INSERT INTO tblcustomer
              (BillingNumber, CustomerName, MobileNumber, ModeofPayment, BillingDate, FinalAmount, Discount, Paid, Dues, customer_master_id)
            VALUES
              ('$billingnum', '$custname', '$custmobile', '$modepayment', '$invoiceDatetime', '$grossTotal', '$discount', '$paidAmount', '$duesAmount', $masterIdSQL)
        ");
        if (!$q2) {
            $sqlError = mysqli_error($con);
            error_log("❌ ERREUR INSERT CUSTOMER: " . $sqlError);
            
            if (strpos($sqlError, 'Discount') !== false || strpos($sqlError, "Unknown column") !== false) {
                echo "<script>
                    alert('⚠️ ERREUR CRITIQUE\\n\\nLa colonne Discount n\\'existe pas dans la table tblcustomer.\\n\\nExécutez cette requête SQL dans phpMyAdmin:\\n\\nALTER TABLE tblcustomer ADD COLUMN Discount DECIMAL(10,2) DEFAULT 0 AFTER FinalAmount;\\n\\nErreur SQL: " . addslashes($sqlError) . "');
                    window.location='cart.php';
                </script>";
                exit;
            } else {
                echo "<script>
                    alert('⚠️ ERREUR SQL\\n\\n" . addslashes($sqlError) . "');
                    window.location='cart.php';
                </script>";
                exit;
            }
        }
    }

    $customerRowId = $ok ? mysqli_insert_id($con) : 0;

    // ===== ORANGE MONEY : enregistrement dans tblpayments =====
    // Cela permet au rapport de voir le montant OM exact et le complément cash
    if ($ok && $modepayment === 'orange_money' && $customerRowId > 0) {

        // Si montant OM non saisi ou 0, on prend le total complet
        if ($orangeMoneyAmount <= 0) {
            $orangeMoneyAmount = $grossTotal;
        }
        // Le montant OM ne peut pas dépasser le total
        $orangeMoneyAmount = min($orangeMoneyAmount, $grossTotal);
        $cashRemainder     = round($grossTotal - $orangeMoneyAmount, 2);

        // 1. Insérer la partie Orange Money
        $omAmtSQL = number_format($orangeMoneyAmount, 2, '.', '');
        $q_om = mysqli_query($con, "
            INSERT INTO tblpayments
              (CustomerID, BillingNumber, PaymentAmount, PaymentDate, PaymentMethod, Comments)
            VALUES
              ('$customerRowId', '$billingnum', '$omAmtSQL', '$invoiceDatetime',
               'orange_money', 'Paiement Orange Money - Facture $billingnum')
        ");
        if (!$q_om) {
            error_log("DEBUG: Échec insertion paiement OM: " . mysqli_error($con));
            $ok = false;
        }

        // 2. Si reste à payer en cash, l'enregistrer aussi
        if ($ok && $cashRemainder > 0) {
            $cashSQL = number_format($cashRemainder, 2, '.', '');
            $q_cash = mysqli_query($con, "
                INSERT INTO tblpayments
                  (CustomerID, BillingNumber, PaymentAmount, PaymentDate, PaymentMethod, Comments)
                VALUES
                  ('$customerRowId', '$billingnum', '$cashSQL', '$invoiceDatetime',
                   'cash', 'Complement cash - Facture $billingnum')
            ");
            if (!$q_cash) {
                error_log("DEBUG: Échec insertion paiement cash reste OM: " . mysqli_error($con));
                $ok = false;
            }
        }

        error_log("DEBUG: OM=$orangeMoneyAmount GNF, Cash restant=$cashRemainder GNF");
    }
    // ===== FIN ORANGE MONEY =====

    if ($ok && $useAdvance && $advanceAmount > 0) {
        error_log("DEBUG: Tentative utilisation avance");
        if (!useCustomerAdvance($con, $customerMasterId, $advanceAmount, $billingnum, $currentAdminID)) {
            error_log("DEBUG: Échec utilisation avance");
            $ok = false;
        }
    }

    if ($ok) {
        $q5 = mysqli_query($con, "
            UPDATE tblproducts p
            JOIN tblcart c ON p.ID = c.ProductId
            SET p.Stock = p.Stock - c.ProductQty
            WHERE c.BillingId = '$billingnum'
              AND c.IsCheckOut = 1
              AND c.AdminID = '$currentAdminID'
        ");
        if (!$q5) {
            error_log("DEBUG: Échec mise à jour stock: " . mysqli_error($con));
            $ok = false;
        }
    }

    if ($ok) {
        error_log("DEBUG: Transaction réussie");
        mysqli_commit($con);
        mysqli_autocommit($con, TRUE);

        // SMS solde : avance du client utilisée pour payer cette facture
        if ($useAdvance && $advanceAmount > 0) {
            @sms_solde_client($con, 'usage_avance', $advanceAmount, $billingnum, (int)$customerMasterId, '', 'adv_usage_' . (int)($GLOBALS['dernier_usage_avance_id'] ?? 0));
        }

        $_SESSION['invoiceid'] = $billingnum;
        // Stocker le montant OM en session pour affichage sur la facture si besoin
        if ($modepayment === 'orange_money' && $orangeMoneyAmount > 0) {
            $_SESSION['orange_money_amount'] = $orangeMoneyAmount;
        } else {
            unset($_SESSION['orange_money_amount']);
        }
        unset($_SESSION['discount'], $_SESSION['discountType'], $_SESSION['discountValue']);

        $message = "Facture créée : $billingnum";
        if ($useAdvance && $advanceAmount > 0) {
            $message .= "\\nMode de paiement : Avance Client";
            $message .= "\\nTotal facture : " . number_format($grossTotal, 0) . " GNF";
            $message .= "\\nAvance utilisée : " . number_format($advanceAmount, 0) . " GNF";
            $message .= "\\nMontant cash payé : " . number_format($netTotal, 0) . " GNF";
        } elseif ($modepayment === 'orange_money') {
            $message .= "\\nMode de paiement : Orange Money 📱";
            $message .= "\\nMontant Orange Money : " . number_format($orangeMoneyAmount, 0) . " GNF";
        }
        $message .= "\\nDate de facturation : " . date('d/m/Y', strtotime($invoiceDate));
        
        echo "<script>alert('$message'); window.location.href='invoice.php?print=auto';</script>";
        exit;
    } else {
        error_log("DEBUG: Transaction échouée - rollback");
        mysqli_rollback($con);
        mysqli_autocommit($con, TRUE);
        header("Location: cart.php?error=transaction_failed");
        exit;
    }
}

/* ===== Datalist produits ===== */
$productNames = [];
$productNamesQuery = mysqli_query($con, "SELECT DISTINCT ProductName FROM tblproducts ORDER BY ProductName ASC");
while ($row = mysqli_fetch_assoc($productNamesQuery)) $productNames[] = $row['ProductName'];

/* ===== Problèmes stock ===== */
$hasStockIssue = false; $stockIssueProducts=[];
$cartProducts = mysqli_query($con, "
    SELECT c.ID, c.ProductId, c.ProductQty, p.Stock, p.ProductName 
    FROM tblcart c
    JOIN tblproducts p ON p.ID = c.ProductId
    WHERE c.IsCheckOut=0 AND c.AdminID='$currentAdminID'
");
while ($p = mysqli_fetch_assoc($cartProducts)) {
    $stockVal = floatval($p['Stock']);
    $qtyVal = floatval($p['ProductQty']);
    if ($stockVal <= 0 || $stockVal < $qtyVal) {
        $hasStockIssue = true; $stockIssueProducts[] = $p['ProductName'];
    }
}

/* ===== Comptes bancaires actifs ===== */
$bankAccounts = [];
$bankQuery = mysqli_query($con, "SELECT ID, BankName, AccountNumber FROM tblbankaccounts WHERE Status='active' ORDER BY BankName");
while ($row = mysqli_fetch_assoc($bankQuery)) $bankAccounts[] = $row;

/* ===== Clients existants (pour sélection rapide, évite la resaisie) ===== */
$allCustomersMaster = [];
$allCustQuery = mysqli_query($con, "
    SELECT id, CustomerName, CustomerContact 
    FROM tblcustomer_master 
    WHERE Status = 'active' 
    ORDER BY CustomerName ASC
");
if ($allCustQuery) {
    while ($row = mysqli_fetch_assoc($allCustQuery)) $allCustomersMaster[] = $row;
}

/* ===== Clients avec avances ===== */
$customersWithAdvances = [];
$advanceQuery = mysqli_query($con, "
    SELECT cm.id, cm.CustomerName, cm.CustomerContact, 
           COALESCE(cm.AdvanceBalance, 0) as AdvanceBalance
    FROM tblcustomer_master cm 
    WHERE cm.Status = 'active' 
    AND (
        cm.AdvanceBalance > 0 
        OR EXISTS (
            SELECT 1 FROM tbl_customer_advances ca 
            WHERE ca.CustomerMasterID = cm.id 
            AND ca.Status = 'active' 
            AND ca.AdvanceType = 'deposit'
        )
    )
    ORDER BY cm.CustomerName
");

if ($advanceQuery) {
    while ($row = mysqli_fetch_assoc($advanceQuery)) {
        if ($row['AdvanceBalance'] == 0) {
            $balanceQuery = mysqli_query($con, "
                SELECT COALESCE(SUM(
                    CASE 
                        WHEN AdvanceType = 'deposit' THEN Amount
                        WHEN AdvanceType IN ('usage', 'refund') THEN -ABS(Amount)
                        WHEN AdvanceType = 'adjustment' THEN Amount
                        ELSE 0
                    END
                ), 0) as RealBalance
                FROM tbl_customer_advances
                WHERE CustomerMasterID = {$row['id']} AND Status = 'active'
            ");
            if ($balanceQuery) {
                $balanceData = mysqli_fetch_assoc($balanceQuery);
                $row['AdvanceBalance'] = max(0, $balanceData['RealBalance']);
            }
        }
        
        if ($row['AdvanceBalance'] > 0) {
            $customersWithAdvances[] = $row;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <title>Système de gestion des stocks | Panier (Comptant)</title>
    <?php include_once('includes/cs.php'); ?>
    <?php include_once('includes/responsive.php'); ?>
    <style>
        .stock-warning{color:#d9534f;font-weight:bold;margin-left:5px}
        tr.stock-error{background:#f2dede!important;border-left:3px solid #d9534f!important}
        .global-warning{background:#f2dede;border:1px solid #ebccd1;color:#a94442;padding:10px 15px;margin-bottom:15px;border-radius:4px}
        .stock-status{padding:2px 5px;border-radius:3px;font-size:12px;font-weight:bold}
        .stock-ok{background:#dff0d8;color:#3c763d}
        .stock-warning{background:#fcf8e3;color:#8a6d3b}
        .stock-danger{background:#f2dede;color:#a94442}
        .user-cart-indicator{background:#f8f8f8;border-left:4px solid #27a9e3;padding:10px;margin-bottom:15px}
        .delete-btn{background:#d9534f;border:1px solid #d43f3a;color:#fff;padding:4px 12px;text-decoration:none;border-radius:4px;font-size:12px;font-weight:bold}
        .delete-btn:hover{background:#c9302c;color:#fff;text-decoration:none}
        .bank-details{background:#f0f7ff;border:1px solid #c2e0ff;border-radius:4px;padding:12px;margin-top:10px;display:none}
        .bank-account-select,.bank-reference-input{width:100%;padding:8px;border:1px solid #ced4da;border-radius:4px}
        .inline-num{width:80px}
        .btn-mini{padding:2px 8px}
        .advance-section{background:#f8f9fa;border:1px solid #dee2e6;border-radius:5px;padding:15px;margin:10px 0}
        .advance-calculation{background:#fff3cd;border:1px solid #ffeaa7;border-radius:4px;padding:10px;margin-top:10px}
        .advance-info{background:#e7f3ff;border:1px solid #b8daff;border-radius:3px;padding:8px;margin-top:5px}
        #advance_amount_input:invalid{border-color:#dc3545}
        .advance-customer-option{color:#28a745;font-weight:bold}
        .text-muted{opacity:0.6}
        #payment_mode_notice{margin-top:5px;padding:8px;background:#d1ecf1;border:1px solid #bee5eb;border-radius:3px;color:#0c5460;font-size:12px;font-weight:bold}
        .version-badge{background:#27ae60;color:white;padding:3px 8px;border-radius:3px;font-size:11px;font-weight:bold;margin-left:10px}
        .unique-billing-badge{background:#3498db;color:white;padding:3px 8px;border-radius:3px;font-size:11px;font-weight:bold;margin-left:10px}
        .invoice-date-section{background:#e8f5e9;border:2px solid #66bb6a;border-radius:6px;padding:15px;margin-bottom:15px}
        .invoice-date-section label{font-weight:bold;color:#2e7d32;font-size:14px;margin-right:10px}
        .invoice-date-section input[type="date"]{padding:8px 12px;border:1px solid #66bb6a;border-radius:4px;font-size:14px;min-width:200px}
        .invoice-date-section .help-text{color:#558b2f;font-size:12px;margin-left:10px}
        .date-icon{color:#66bb6a;margin-right:5px}
        .orange-money-badge{background:#ff6600;color:white;padding:2px 7px;border-radius:3px;font-size:11px;font-weight:bold;margin-left:4px}
        /* Orange Money details box */
        .orange-money-details{
            display:none;
            background:#fff3e0;
            border:2px solid #ff6600;
            border-radius:6px;
            padding:15px;
            margin-top:10px;
        }
        .orange-money-details label{
            color:#e65100;
            font-weight:bold;
        }
        .orange-money-details input[type="number"]{
            border-color:#ff6600;
            font-size:15px;
            font-weight:bold;
        }
        .orange-money-details .help-block{
            color:#bf360c;
            font-size:11px;
            margin-top:4px;
        }
        .om-total-preview{
            background:#ffe0b2;
            border:1px solid #ff6600;
            border-radius:4px;
            padding:8px 12px;
            margin-top:8px;
            font-size:13px;
            color:#bf360c;
        }
        /* Sélecteur client existant */
        .existing-customer-box{
            background:#eef7ff;
            border:2px solid #27a9e3;
            border-radius:6px;
            padding:12px 15px;
            margin-bottom:15px;
        }
        .existing-customer-box label.control-label{
            color:#1565c0;
            font-weight:bold;
        }
        .existing-customer-hint{
            font-size:12px;
            color:#0c5460;
            margin-top:6px;
        }
        input.locked-field{
            background:#f2f2f2 !important;
            cursor:not-allowed;
        }
        .field-with-suggestions{position:relative;}
        .customer-suggestions-box{
            position:absolute;
            top:100%;
            left:0;
            right:0;
            z-index:50;
            background:#fff;
            border:1px solid #27a9e3;
            border-top:none;
            border-radius:0 0 4px 4px;
            max-height:220px;
            overflow-y:auto;
            box-shadow:0 4px 10px rgba(0,0,0,0.12);
            display:none;
        }
        .customer-suggestion-item{
            padding:8px 12px;
            cursor:pointer;
            border-bottom:1px solid #eee;
            font-size:13px;
        }
        .customer-suggestion-item:last-child{border-bottom:none;}
        .customer-suggestion-item:hover, .customer-suggestion-item.active{
            background:#eef7ff;
        }
        .customer-suggestion-item .cs-name{font-weight:bold;color:#1565c0;}
        .customer-suggestion-item .cs-contact{color:#555;margin-left:6px;}
        .customer-suggestion-empty{
            padding:8px 12px;
            font-size:12px;
            color:#888;
            font-style:italic;
        }
        .unlock-customer-link{
            font-size:11px;
            color:#c0392b;
            margin-left:10px;
            cursor:pointer;
            text-decoration:underline;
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
            <a href="cart.php" class="current">Panier (Facturation comptant)</a>
        </div>
        <h1>Panier — Facturation comptant 
            <span class="version-badge">✅ Demi-quantités activées</span>
            <span class="unique-billing-badge">📊 Numéros séquentiels (0001-99999)</span>
        </h1>

        <!-- Navigation factures -->
        <?php if (!empty($invoices)) : ?>
        <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;margin:10px 0;padding:10px;border:1px solid #ddd;border-radius:6px;background:#fafafa">
            <strong style="margin-right:10px"><i class="icon-file"></i> Navigation factures :</strong>

            <?php if ($prevBill): ?>
                <a class="btn btn-mini" href="cart.php?bill=<?= urlencode($prevBill); ?>" title="Facture précédente (plus ancienne)">
                    <i class="icon-chevron-left"></i> Précédente
                </a>
            <?php else: ?>
                <button class="btn btn-mini disabled" title="Pas de facture plus ancienne" disabled>
                    <i class="icon-chevron-left"></i> Précédente
                </button>
            <?php endif; ?>

            <span style="min-width:240px; font-weight:bold; text-align:center; padding:0 15px;">
                Facture n° <?= htmlspecialchars($currentBill); ?>
                <?php if ($currentBillDate): ?>
                    <small style="color:#666; display:block; font-weight:normal; margin-top:3px;">
                        <?= htmlspecialchars(date('d/m/Y H:i', strtotime($currentBillDate))); ?>
                    </small>
                <?php endif; ?>
            </span>

            <?php if ($nextBill): ?>
                <a class="btn btn-mini" href="cart.php?bill=<?= urlencode($nextBill); ?>" title="Facture suivante (plus récente)">
                    Suivante <i class="icon-chevron-right"></i>
                </a>
            <?php else: ?>
                <button class="btn btn-mini disabled" title="Pas de facture plus récente" disabled>
                    Suivante <i class="icon-chevron-right"></i>
                </button>
            <?php endif; ?>

            <a class="btn btn-info btn-mini" style="margin-left:8px"
               href="cart.php?openinvoice=1&bill=<?= urlencode($currentBill); ?>">
               <i class="icon-print"></i> Ouvrir dans Invoice
            </a>
        </div>
        <?php endif; ?>
    </div>

    <div class="container-fluid">
        <hr>
        <div class="user-cart-indicator">
            <i class="icon-user"></i> <strong>Panier géré par: <?php echo htmlspecialchars($currentAdminName); ?></strong>
        </div>

        <?php if ($hasStockIssue): ?>
        <div class="global-warning">
            <strong><i class="icon-warning-sign"></i> Attention !</strong> Problèmes de stock :
            <ul><?php foreach($stockIssueProducts as $p) echo "<li>".htmlspecialchars($p)."</li>"; ?></ul>
            Veuillez corriger avant de valider la commande.
        </div>
        <script>
            document.addEventListener('DOMContentLoaded',()=>{
                const b=document.querySelector('button[name="submit"]');
                if(b){b.disabled=true;b.title="Veuillez d'abord résoudre les problèmes de stock";b.style.opacity="0.5";b.style.cursor="not-allowed";}
            });
        </script>
        <?php endif; ?>

        <!-- Recherche / ajout -->
        <div class="row-fluid">
            <div class="span12">
                <form method="get" action="cart.php" class="form-inline">
                    <label>Rechercher des Articles :</label>
                    <input type="text" name="searchTerm" class="span3" placeholder="Nom du produit..." list="productsList" />
                    <datalist id="productsList">
                        <?php foreach ($productNames as $pname) echo '<option value="'.htmlspecialchars($pname).'"></option>'; ?>
                    </datalist>
                    <button type="submit" class="btn btn-primary">Rechercher</button>
                </form>
            </div>
        </div>
        <hr>

        <?php
        if (!empty($_GET['searchTerm'])) {
            $searchTerm = mysqli_real_escape_string($con, $_GET['searchTerm']);
            $sql = "
                SELECT p.ID, p.ProductName, p.ModelNumber, p.Price, p.Stock, c.CategoryName
                FROM tblproducts p
                LEFT JOIN tblcategory c ON c.ID=p.CatID
                WHERE p.ProductName LIKE ? OR p.ModelNumber LIKE ?
            ";
            $stmt = mysqli_prepare($con, $sql);
            $like = "%$searchTerm%";
            mysqli_stmt_bind_param($stmt, "ss", $like, $like);
            mysqli_stmt_execute($stmt);
            $res = mysqli_stmt_get_result($stmt);
            $count = mysqli_num_rows($res);
            ?>
            <div class="row-fluid">
                <div class="span12">
                    <h4>Résultats pour "<em><?= htmlspecialchars($_GET['searchTerm']) ?></em>"</h4>
                    <?php if ($count>0) { ?>
                    <table class="table table-bordered table-striped">
                        <thead>
                            <tr>
                                <th>#</th><th>Produit</th><th>Catégorie</th><th>Modèle</th>
                                <th>Prix</th><th>Stock</th><th>Prix appliqué</th><th>Qté</th><th>Ajouter</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php $i=1; while($row=mysqli_fetch_assoc($res)):
                            $stockVal = floatval($row['Stock']);
                            $disable = ($stockVal<=0);
                            $rowClass = $disable ? 'class="stock-error"' : '';
                            $status = ($stockVal<=0) ? '<span class="stock-status stock-danger">Rupture</span>' :
                                      (($stockVal<5)?'<span class="stock-status stock-warning">Faible</span>' :
                                      '<span class="stock-status stock-ok">Disponible</span>');
                        ?>
                        <tr <?= $rowClass; ?>>
                            <td><?= $i++; ?></td>
                            <td><?= htmlspecialchars($row['ProductName'] ?? ''); ?></td>
                            <td><?= htmlspecialchars($row['CategoryName'] ?? ''); ?></td>
                            <td><?= htmlspecialchars($row['ModelNumber'] ?? ''); ?></td>
                            <td><?= number_format($row['Price'] ?? 0, 2); ?> GNF</td>
                            <td><?= floatval($row['Stock']).' '.$status; ?></td>
                            <td>
                                <form method="post" action="cart.php" style="margin:0;">
                                    <input type="hidden" name="productid" value="<?= (int)$row['ID']; ?>" />
                                    <input type="number" step="any" name="price" value="<?= number_format($row['Price'] ?? 0, 2, '.', ''); ?>" class="inline-num" />
                            </td>
                            <td>
                                <input type="number" name="quantity" value="1" min="0.5" step="0.5" max="<?= floatval($row['Stock']); ?>" class="inline-num" <?= $disable?'disabled':''; ?> />
                            </td>
                            <td>
                                <button type="submit" name="addtocart" class="btn btn-success btn-small" <?= $disable?'disabled':''; ?>>
                                    <i class="icon-plus"></i> Ajouter
                                </button>
                                </form>
                            </td>
                        </tr>
                        <?php endwhile; ?>
                        </tbody>
                    </table>
                    <?php } else { ?>
                        <p style="color:red;">Aucun article trouvé.</p>
                    <?php } ?>
                </div>
            </div>
            <hr>
        <?php } ?>

        <!-- Panier + Remise + Paiement -->
        <div class="row-fluid">
            <div class="span12">
                <!-- Remise -->
                <form method="post" class="form-inline" style="text-align:right;">
                    <label>Remise :</label>
                    <input type="number" name="discount" step="any" value="<?php echo $discountValue; ?>" class="inline-num" />
                    <select name="discountType" style="width:140px; margin-left:5px;">
                        <option value="absolute"   <?= ($discountType=='absolute')?'selected':''; ?>>Valeur absolue</option>
                        <option value="percentage" <?= ($discountType=='percentage')?'selected':''; ?>>Pourcentage (%)</option>
                    </select>
                    <button class="btn btn-info" type="submit" name="applyDiscount" style="margin-left:5px;">Appliquer</button>
                </form>
                <hr>

                <!-- Checkout -->
                <form method="post" class="form-horizontal" name="submit">
                    
                    <div class="invoice-date-section">
                        <i class="icon-calendar date-icon"></i>
                        <label for="invoice_date">Date de la facture :</label>
                        <input type="date" 
                               id="invoice_date" 
                               name="invoice_date" 
                               value="<?php echo date('Y-m-d'); ?>" 
                               max="<?php echo date('Y-m-d'); ?>"
                               required>
                        <span class="help-text">
                            <i class="icon-info-sign"></i> 
                            Date par défaut : aujourd'hui (<?php echo date('d/m/Y'); ?>)
                        </span>
                    </div>

                    <!-- ===== Sélection d'un client existant (évite la resaisie) ===== -->
                    <div class="existing-customer-box">
                        <div class="control-group" style="margin-bottom:0;">
                            <label class="control-label"><i class="icon-search"></i> Client existant :</label>
                            <div class="controls">
                                <select id="existing_customer_select" style="width:100%;">
                                    <option value="">-- Nouveau client (saisie manuelle ci-dessous) --</option>
                                    <?php foreach ($allCustomersMaster as $c): ?>
                                        <option value="<?= (int)$c['id']; ?>"
                                                data-name="<?= htmlspecialchars($c['CustomerName']); ?>"
                                                data-contact="<?= htmlspecialchars($c['CustomerContact']); ?>">
                                            <?= htmlspecialchars($c['CustomerName']); ?> — <?= htmlspecialchars($c['CustomerContact']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <input type="hidden" name="customer_master_id_selected" id="customer_master_id_selected" value="">
                                <div class="existing-customer-hint">
                                    Tapez le nom ou le numéro pour retrouver un client déjà enregistré.
                                    Si vous saisissez un nouveau client ci-dessous, il sera automatiquement enregistré pour la prochaine fois.
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <div class="control-group">
                        <label class="control-label">Nom du client :</label>
                        <div class="controls field-with-suggestions">
                            <input type="text" class="span11" name="customername" id="customername_input" autocomplete="off" required />
                            <div id="name_suggestions" class="customer-suggestions-box"></div>
                            <span id="unlock_customer_link" class="unlock-customer-link" style="display:none;">✖ Ce n'est pas ce client — saisir manuellement</span>
                        </div>
                    </div>

                    <div class="control-group">
                        <label class="control-label">Téléphone du client :</label>
                        <div class="controls field-with-suggestions">
                            <input type="tel" class="span11" name="mobilenumber" id="mobilenumber_input"
                                   autocomplete="off"
                                   required
                                   pattern="^(?:\+?224)?[0-9]{9}$"
                                   placeholder="XXXXXXXXX ou +224XXXXXXXXX"
                                   title="Entrez 9 chiffres (numéro national) ou +224 suivi de 9 chiffres">
                            <div id="phone_suggestions" class="customer-suggestions-box"></div>
                        </div>
                    </div>

                    <div class="control-group">
                        <label class="control-label">Mode de paiement :</label>
                        <div class="controls">
                            <label><input type="radio" name="modepayment" value="cash" checked> Espèces</label>
                            <label><input type="radio" name="modepayment" value="card"> Carte</label>
                            <label><input type="radio" name="modepayment" value="cheque"> Chèque</label>
                            <label><input type="radio" name="modepayment" value="virement"> Virement</label>
                            <label>
                                <input type="radio" name="modepayment" value="orange_money">
                                Orange Money <span class="orange-money-badge">📱 OM</span>
                            </label>
                        </div>
                    </div>

                    <!-- ===== Détails Orange Money ===== -->
                    <div id="orange-money-details" class="orange-money-details">
                        <div class="control-group" style="margin-bottom:0;">
                            <label class="control-label" style="color:#e65100; font-weight:bold;">
                                📱 Montant Orange Money :
                            </label>
                            <div class="controls">
                                <div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
                                    <input type="number" 
                                           id="orange_money_amount_input"
                                           name="orange_money_amount" 
                                           step="1"
                                           min="0"
                                           class="span8"
                                           placeholder="Montant payé via Orange Money"
                                           style="border:2px solid #ff6600; font-size:15px; font-weight:bold; padding:8px;">
                                    <span style="font-weight:bold; color:#e65100; font-size:15px;">GNF</span>
                                </div>
                                <div class="help-block">
                                    <i class="icon-info-sign"></i> 
                                    Pré-rempli avec le total net de la facture. Vous pouvez le modifier si besoin.
                                </div>
                                <div class="om-total-preview" id="om_total_preview" style="display:none;">
                                    📊 Total facture : <strong id="om_invoice_total">0</strong> GNF &nbsp;|&nbsp;
                                    💰 Montant OM saisi : <strong id="om_entered_amount" style="color:#e65100;">0</strong> GNF
                                    <span id="om_diff_block"></span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- ===== Détails bancaires pour cheque/virement ===== -->
                    <div id="bank-details" class="bank-details">
                        <div class="control-group">
                            <label class="control-label">Compte bancaire :</label>
                            <div class="controls">
                                <select name="bank_account" class="bank-account-select">
                                    <option value="">-- Sélectionner un compte --</option>
                                    <?php foreach ($bankAccounts as $acc): ?>
                                        <option value="<?= (int)$acc['ID']; ?>">
                                            <?= htmlspecialchars($acc['BankName']); ?> - <?= htmlspecialchars($acc['AccountNumber']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <a href="manage_bankaccounts.php" class="btn btn-info btn-mini" style="margin-top:8px;">
                                    <i class="icon-plus"></i> Gérer les comptes
                                </a>
                            </div>
                        </div>
                        <div class="control-group">
                            <label class="control-label" id="reference-label">Numéro de Chèque :</label>
                            <div class="controls">
                                <input type="text" name="payment_reference" class="bank-reference-input" />
                            </div>
                        </div>
                    </div>

                    <!-- Section Utilisation d'Avances -->
                    <div class="control-group">
                        <label class="control-label">Utiliser une avance :</label>
                        <div class="controls">
                            <label style="margin-bottom: 10px;">
                                <input type="checkbox" id="use_advance_checkbox" name="use_advance" value="1"> 
                                Déduire une avance client existante
                            </label>
                            
                            <div id="advance_section" style="display: none;" class="advance-section">
                                <div style="margin-bottom: 10px;">
                                    <label>Client avec avance :</label>
                                    <select name="advance_customer_id" id="advance_customer_select" class="span10" style="margin-bottom: 5px;">
                                        <option value="">-- Sélectionner un client --</option>
                                        <?php foreach ($customersWithAdvances as $customer): ?>
                                            <option value="<?php echo $customer['id']; ?>" 
                                                    data-balance="<?php echo $customer['AdvanceBalance']; ?>"
                                                    data-name="<?php echo htmlspecialchars($customer['CustomerName']); ?>"
                                                    data-contact="<?php echo htmlspecialchars($customer['CustomerContact']); ?>">
                                                <?php echo htmlspecialchars($customer['CustomerName']); ?> - 
                                                Avance: <?php echo number_format($customer['AdvanceBalance'], 0); ?> GNF
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <div id="advance_info" style="display: none;" class="advance-info">
                                        <strong>Client:</strong> <span id="selected_customer_name"></span><br>
                                        <strong>Contact:</strong> <span id="selected_customer_contact"></span><br>
                                        <strong>Avance disponible:</strong> <span id="available_advance" style="color: #28a745; font-weight: bold;">0 GNF</span>
                                    </div>
                                </div>
                                
                                <div style="margin-bottom: 10px;">
                                    <label>Montant à utiliser :</label>
                                    <input type="number" name="advance_amount" id="advance_amount_input" 
                                           step="any" min="0" class="span10" placeholder="Montant de l'avance à déduire">
                                    <input type="hidden" name="max_advance" id="max_advance_hidden" value="0">
                                    <div class="help-block" style="margin-top: 5px; font-size: 11px; color: #666;">
                                        Laissez vide ou 0 pour utiliser le maximum possible
                                    </div>
                                </div>
                                
                                <div id="advance_calculation" style="display: none;" class="advance-calculation">
                                    <h6>Calcul avec avance :</h6>
                                    <div>Total facture: <span id="calc_total">0</span> GNF</div>
                                    <div>Avance utilisée: <span id="calc_advance">0</span> GNF</div>
                                    <div style="font-weight: bold; color: #28a745;">Restant à payer: <span id="calc_remaining">0</span> GNF</div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="text-center">
                        <button class="btn btn-primary" type="submit" name="submit" <?= $hasStockIssue ? 'disabled' : ''; ?>>
                            Valider & Créer la facture (comptant)
                        </button>
                    </div>
                </form>

                <!-- Tableau panier -->
                <div class="widget-box" style="margin-top:20px;">
                    <div class="widget-title">
                        <span class="icon"><i class="icon-th"></i></span>
                        <h5>Articles dans le panier</h5>
                    </div>

                    <form method="post" action="cart.php" id="bulkUpdateForm">
                        <div class="widget-content nopadding">
                            <table class="table table-bordered" style="font-size:15px">
                                <thead>
                                    <tr>
                                        <th>#</th><th>Article</th><th>Qté</th><th>Stock</th>
                                        <th>Prix base</th><th>Prix appliqué</th><th>Total</th><th>Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php
                                    $ret = mysqli_query($con, "
                                      SELECT c.ID as cid, c.ProductQty, c.Price as cartPrice,
                                             p.ProductName, p.Stock, p.Price as basePrice
                                      FROM tblcart c
                                      LEFT JOIN tblproducts p ON p.ID=c.ProductId
                                      WHERE c.IsCheckOut=0 AND c.AdminID='$currentAdminID'
                                      ORDER BY c.ID ASC
                                    ");
                                    $cnt=1; $grandTotal=0; $num=mysqli_num_rows($ret);
                                    if ($num>0){
                                        while($row=mysqli_fetch_assoc($ret)){
                                            $pq=floatval($row['ProductQty']);
                                            $ppu=floatval($row['cartPrice']);
                                            $base=floatval($row['basePrice']); 
                                            $stock=floatval($row['Stock']);
                                            $line=$pq*$ppu; $grandTotal += $line;

                                            $stockIssue = ($stock <=0 || $stock < $pq);
                                            $rowClass = $stockIssue ? 'class="stock-error"' : '';
                                            $stockStatus = $stockIssue ? '<br><span class="label label-important">Attention</span>' : '';
                                            $prixModifie = ($base>0 && $ppu!=$base);
                                            ?>
                                            <tr <?= $rowClass; ?>>
                                                <td><?= $cnt++; ?></td>
                                                <td><?= htmlspecialchars($row['ProductName']).$stockStatus; ?></td>

                                                <td>
                                                    <input type="number"
                                                           name="qty[<?= (int)$row['cid']; ?>]"
                                                           min="0.5" step="0.5"
                                                           max="<?= floatval($stock); ?>"
                                                           value="<?= floatval($pq); ?>"
                                                           class="inline-num">
                                                </td>

                                                <td><?= floatval($stock); ?></td>

                                                <td><?= number_format($base,2); ?> GNF</td>

                                                <td <?= $prixModifie?'style="color:#f89406;font-weight:bold"':''; ?>>
                                                    <input type="number"
                                                           step="any"
                                                           name="price[<?= (int)$row['cid']; ?>]"
                                                           value="<?= htmlspecialchars(number_format($ppu,2,'.','')); ?>"
                                                           class="inline-num">
                                                    <?php if($prixModifie && $base>0){
                                                        $var=(($ppu/$base)-1)*100; $sym=$var>=0?'+':''; ?>
                                                        <br><small class="muted">(<?= $sym.number_format($var,1); ?>% vs base)</small>
                                                    <?php } ?>
                                                </td>

                                                <td><?= number_format($line,2); ?> GNF</td>

                                                <td class="action-column" style="min-width:160px;text-align:center;">
                                                    <a href="cart.php?delid=<?= (int)$row['cid']; ?>"
                                                       class="delete-btn"
                                                       onclick="return confirm('Retirer cet article ?');">✖ Supprimer</a>
                                                </td>
                                            </tr>
                                        <?php }
                                        $netTotal = $grandTotal - ($discount ?? 0);
                                        if ($netTotal < 0) $netTotal = 0; ?>
                                        <tr>
                                            <th colspan="6" style="text-align:right">Total Général</th>
                                            <th colspan="2" style="text-align:center" id="grand_total_display"><?= number_format($grandTotal,2); ?> GNF</th>
                                        </tr>
                                        <tr>
                                            <th colspan="6" style="text-align:right">
                                                Remise <?= ($discountType=='percentage')?'('.$discountValue.'%)':''; ?>
                                            </th>
                                            <th colspan="2" style="text-align:center" id="discount_display"><?= number_format($discount,2); ?> GNF</th>
                                        </tr>
                                        <tr>
                                            <th colspan="6" style="text-align:right;color:green">Total Net</th>
                                            <th colspan="2" style="text-align:center;color:green" id="net_total_display"><?= number_format($netTotal,2); ?> GNF</th>
                                        </tr>
                                    <?php } else { ?>
                                        <tr><td colspan="8" style="color:red;text-align:center">Aucun article dans le panier</td></tr>
                                    <?php } ?>
                                </tbody>
                            </table>
                        </div>

                        <div class="text-right" style="padding:10px">
                            <button type="submit" name="update_all" class="btn btn-warning" <?= $num>0 ? '' : 'disabled'; ?>>
                                <i class="icon-refresh"></i> Mettre à jour tout le panier
                            </button>
                        </div>
                    </form>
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
// Total net courant (grand total - remise)
var currentGrandTotal = <?php echo isset($grandTotal) ? floatval($grandTotal) : 0; ?> - <?php echo isset($discount) ? floatval($discount) : 0; ?>;
if (currentGrandTotal < 0) currentGrandTotal = 0;

// Liste des clients existants (id, nom, téléphone) pour la recherche en direct
var allCustomersData = <?php echo json_encode($allCustomersMaster, JSON_UNESCAPED_UNICODE); ?>;

document.addEventListener('DOMContentLoaded', function(){

    /* ===== Helpers ===== */
    function formatNumber(num) {
        return new Intl.NumberFormat('fr-FR').format(Math.round(num));
    }

    /* ===== Sélecteur de client existant + recherche en direct ===== */
    var $existingCustomerSelect = $('#existing_customer_select');
    var $customerMasterIdHidden = $('#customer_master_id_selected');
    var $customerNameInput = $('#customername_input');
    var $customerMobileInput = $('#mobilenumber_input');
    var $nameSuggestions = $('#name_suggestions');
    var $phoneSuggestions = $('#phone_suggestions');
    var $unlockLink = $('#unlock_customer_link');

    if ($existingCustomerSelect.length && $.fn.select2) {
        $existingCustomerSelect.select2({
            placeholder: 'Rechercher un client par nom ou numéro...',
            allowClear: true,
            width: '100%'
        });
    }

    function lockCustomerFields(locked) {
        if (locked) {
            $customerNameInput.addClass('locked-field').prop('readonly', true);
            $customerMobileInput.addClass('locked-field').prop('readonly', true);
            $unlockLink.show();
        } else {
            $customerNameInput.removeClass('locked-field').prop('readonly', false);
            $customerMobileInput.removeClass('locked-field').prop('readonly', false);
            $unlockLink.hide();
        }
    }

    // Applique un client sélectionné (depuis le menu déroulant OU une suggestion en direct)
    function applyExistingCustomer(id, name, contact) {
        $customerNameInput.val(name);
        $customerMobileInput.val(contact);
        $customerMasterIdHidden.val(id);
        lockCustomerFields(true);
        hideSuggestions();

        // Garder le menu déroulant synchronisé, sans redéclencher la boucle change->change
        if ($existingCustomerSelect.val() != id) {
            $existingCustomerSelect.val(id).trigger('change.select2');
        }
    }

    function clearExistingCustomer(clearFields) {
        $customerMasterIdHidden.val('');
        lockCustomerFields(false);
        if ($existingCustomerSelect.val()) {
            $existingCustomerSelect.val('').trigger('change.select2');
        }
        if (clearFields) {
            $customerNameInput.val('');
            $customerMobileInput.val('');
        }
    }

    function hideSuggestions() {
        $nameSuggestions.hide().empty();
        $phoneSuggestions.hide().empty();
    }

    $existingCustomerSelect.on('change', function () {
        var option = $(this).find(':selected');
        var id = $(this).val();

        if (id) {
            applyExistingCustomer(id, option.data('name'), option.data('contact'));
        } else {
            clearExistingCustomer(false);
        }
    });

    $unlockLink.on('click', function () {
        clearExistingCustomer(true);
        $customerNameInput.trigger('focus');
    });

    // --- Recherche en direct pendant la saisie ---
    function normalizeDigits(str) {
        return (str || '').replace(/[^0-9]/g, '');
    }

    function renderSuggestions($box, matches) {
        $box.empty();
        if (matches.length === 0) {
            $box.hide();
            return;
        }
        matches.slice(0, 8).forEach(function (c) {
            var $item = $('<div class="customer-suggestion-item"></div>')
                .append($('<span class="cs-name"></span>').text(c.CustomerName))
                .append($('<span class="cs-contact"></span>').text(c.CustomerContact))
                .on('click', function () {
                    applyExistingCustomer(c.id, c.CustomerName, c.CustomerContact);
                });
            $box.append($item);
        });
        $box.show();
    }

    $customerNameInput.on('input', function () {
        if ($customerMasterIdHidden.val()) return; // déjà un client verrouillé, pas de re-suggestion
        var term = this.value.trim().toLowerCase();
        $phoneSuggestions.hide().empty();
        if (term.length < 2) { $nameSuggestions.hide().empty(); return; }

        var matches = allCustomersData.filter(function (c) {
            return c.CustomerName.toLowerCase().indexOf(term) !== -1;
        });
        renderSuggestions($nameSuggestions, matches);
    });

    $customerMobileInput.on('input', function () {
        if ($customerMasterIdHidden.val()) return; // déjà un client verrouillé, pas de re-suggestion
        var typedDigits = normalizeDigits(this.value);
        $nameSuggestions.hide().empty();
        if (typedDigits.length < 3) { $phoneSuggestions.hide().empty(); return; }

        var matches = allCustomersData.filter(function (c) {
            return normalizeDigits(c.CustomerContact).indexOf(typedDigits) !== -1;
        });
        renderSuggestions($phoneSuggestions, matches);
    });

    // Fermer les suggestions si on clique ailleurs
    $(document).on('click', function (e) {
        if (!$(e.target).closest('.field-with-suggestions').length) {
            $nameSuggestions.hide();
            $phoneSuggestions.hide();
        }
    });

    /* ===== Chèque / Virement ===== */
    const radios  = document.querySelectorAll('input[name="modepayment"]');
    const bankBox = document.getElementById('bank-details');
    const refLabel= document.getElementById('reference-label');
    const omBox   = document.getElementById('orange-money-details');
    const omInput = document.getElementById('orange_money_amount_input');
    const omPreview     = document.getElementById('om_total_preview');
    const omInvoiceTotal= document.getElementById('om_invoice_total');
    const omEnteredAmt  = document.getElementById('om_entered_amount');
    const omDiffBlock   = document.getElementById('om_diff_block');

    function togglePaymentDetails() {
        const checked = document.querySelector('input[name="modepayment"]:checked');
        const val = checked ? checked.value : 'cash';

        // --- Chèque / Virement ---
        if (val === 'cheque' || val === 'virement') {
            bankBox.style.display = 'block';
            refLabel.textContent = (val === 'cheque') ? 'Numéro de Chèque :' : 'Référence de Virement :';
        } else {
            bankBox.style.display = 'none';
        }

        // --- Orange Money ---
        if (val === 'orange_money') {
            omBox.style.display = 'block';
            // Pré-remplir avec le total net si le champ est vide ou à 0
            if (omInput && (omInput.value === '' || parseFloat(omInput.value) === 0)) {
                omInput.value = Math.round(currentGrandTotal);
            }
            updateOmPreview();
        } else {
            omBox.style.display = 'none';
            omPreview.style.display = 'none';
        }
    }

    function updateOmPreview() {
        const entered = parseFloat(omInput.value) || 0;
        const total   = currentGrandTotal;

        omInvoiceTotal.textContent  = formatNumber(total);
        omEnteredAmt.textContent    = formatNumber(entered);

        if (entered > 0) {
            const diff = entered - total;
            if (diff > 0) {
                omDiffBlock.innerHTML = ' &nbsp;| <span style="color:#2e7d32; font-weight:bold;">✅ Excédent : ' + formatNumber(diff) + ' GNF</span>';
            } else if (diff < 0) {
                omDiffBlock.innerHTML = ' &nbsp;| <span style="color:#c62828; font-weight:bold;">⚠️ Manque : ' + formatNumber(Math.abs(diff)) + ' GNF</span>';
            } else {
                omDiffBlock.innerHTML = ' &nbsp;| <span style="color:#1565c0; font-weight:bold;">✔ Montant exact</span>';
            }
            omPreview.style.display = 'block';
        } else {
            omPreview.style.display = 'none';
        }
    }

    radios.forEach(r => r.addEventListener('change', togglePaymentDetails));
    togglePaymentDetails(); // init

    if (omInput) {
        omInput.addEventListener('input', updateOmPreview);
    }

    /* ===== Avances clients ===== */
    $('#use_advance_checkbox').on('change', function() {
        const advanceSection   = $('#advance_section');
        const paymentModeInputs= $('input[name="modepayment"]');
        const paymentModeControls = paymentModeInputs.closest('.controls');
        
        if ($(this).is(':checked')) {
            advanceSection.slideDown(200);
            $('#advance_customer_select').prop('required', true);
            
            if (!$('#payment_mode_notice').length) {
                paymentModeControls.append(
                    '<div id="payment_mode_notice">' +
                    '<i class="icon-info-sign"></i> <strong>Le mode de paiement sera automatiquement défini sur "Avance Client" lors de la validation.</strong>' +
                    '</div>'
                );
            }
            
            paymentModeInputs.prop('disabled', true);
            paymentModeInputs.parent().addClass('text-muted');
            omBox.style.display = 'none'; // Cacher OM si avance activée

            // La sélection "client existant" perd son sens en mode avance,
            // car le client est déjà imposé par l'avance choisie.
            $existingCustomerSelect.prop('disabled', true);
            
        } else {
            advanceSection.slideUp(200);
            $('#advance_customer_select').prop('required', false);
            resetAdvanceCalculation();
            
            $('#payment_mode_notice').remove();
            paymentModeInputs.prop('disabled', false);
            paymentModeInputs.parent().removeClass('text-muted');
            togglePaymentDetails(); // Réafficher les détails selon le mode sélectionné

            $existingCustomerSelect.prop('disabled', false);
        }
    });

    $('#advance_customer_select').on('change', function() {
        const option  = $(this).find(':selected');
        const balance = parseFloat(option.data('balance')) || 0;
        const name    = option.data('name') || '';
        const contact = option.data('contact') || '';
        
        if (option.val()) {
            $('#selected_customer_name').text(name);
            $('#selected_customer_contact').text(contact);
            $('#available_advance').text(formatNumber(balance) + ' GNF');
            $('#max_advance_hidden').val(balance);
            $('#advance_amount_input').attr('max', balance);
            $('#advance_info').show();
            
            if ($('input[name="customername"]').val() === '') {
                $('input[name="customername"]').val(name);
            }
            if ($('input[name="mobilenumber"]').val() === '') {
                $('input[name="mobilenumber"]').val(contact);
            }
            
            updateAdvanceCalculation();
        } else {
            $('#advance_info').hide();
            $('#advance_calculation').hide();
            $('#max_advance_hidden').val(0);
            $('#advance_amount_input').removeAttr('max');
        }
    });

    $('#advance_amount_input').on('input', function() {
        updateAdvanceCalculation();
    });

    function updateAdvanceCalculation() {
        const maxAdvance      = parseFloat($('#max_advance_hidden').val()) || 0;
        const requestedAdvance= parseFloat($('#advance_amount_input').val()) || 0;
        const actualAdvance   = Math.min(requestedAdvance || maxAdvance, Math.min(maxAdvance, currentGrandTotal));
        const remaining       = Math.max(0, currentGrandTotal - actualAdvance);
        
        if (maxAdvance > 0 && $('#advance_customer_select').val()) {
            $('#calc_total').text(formatNumber(currentGrandTotal));
            $('#calc_advance').text(formatNumber(actualAdvance));
            $('#calc_remaining').text(formatNumber(remaining));
            $('#advance_calculation').show();
            
            if (!$('#advance_amount_input').val()) {
                $('#advance_amount_input').val(actualAdvance);
            }
        } else {
            $('#advance_calculation').hide();
        }
    }

    function resetAdvanceCalculation() {
        $('#advance_info').hide();
        $('#advance_calculation').hide();
        $('#advance_customer_select').val('');
        $('#advance_amount_input').val('');
        $('#max_advance_hidden').val(0);
        $('input[name="customername"]').val('');
        $('input[name="mobilenumber"]').val('');
    }

    /* ===== Validation date ===== */
    const dateInput = document.getElementById('invoice_date');
    if (dateInput) {
        dateInput.addEventListener('change', function() {
            const selectedDate = new Date(this.value);
            const today = new Date();
            today.setHours(0, 0, 0, 0);
            
            if (selectedDate > today) {
                alert('⚠️ La date de facture ne peut pas être dans le futur.');
                this.value = '<?php echo date('Y-m-d'); ?>';
            }
        });
    }
});
</script>
</body>
</html>