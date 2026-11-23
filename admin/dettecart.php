<?php 
// ⚙️ CONFIGURATION MAXIMALE pour gros paniers
@ini_set('max_input_vars', 10000);
@ini_set('max_execution_time', 600);
@ini_set('memory_limit', '512M');
@ini_set('post_max_size', '100M');
@set_time_limit(600);

@ini_set('display_errors', 1);
@ini_set('display_startup_errors', 1);
@error_reporting(E_ALL);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
include('includes/dbconnection.php');
include_once('includes/sms_solde.php');

// ===================================================
// Auth & contexte admin
// ===================================================
if (empty($_SESSION['imsaid'])) {
    header('Location: logout.php');
    exit;
}
$currentAdminID = intval($_SESSION['imsaid']);

$adminQuery = mysqli_query($con, "SELECT AdminName FROM tbladmin WHERE ID = '$currentAdminID' LIMIT 1");
$adminData  = mysqli_fetch_assoc($adminQuery);
$currentAdminName = $adminData['AdminName'] ?? 'Admin';

// ===================================================
// Génération numéro de facture séquentiel
// ===================================================
function generateUniqueBillingNumber($con) {
    $queryCart = mysqli_query($con, "SELECT MAX(CAST(BillingId AS UNSIGNED)) as maxBilling FROM tblcreditcart WHERE BillingId IS NOT NULL");
    $maxCart = 0;
    if ($queryCart && $row = mysqli_fetch_assoc($queryCart)) $maxCart = intval($row['maxBilling']);

    $queryCustomer = mysqli_query($con, "SELECT MAX(CAST(BillingNumber AS UNSIGNED)) as maxBilling FROM tblcustomer WHERE BillingNumber IS NOT NULL");
    $maxCustomer = 0;
    if ($queryCustomer && $row = mysqli_fetch_assoc($queryCustomer)) $maxCustomer = intval($row['maxBilling']);

    $queryCartComptant = mysqli_query($con, "SELECT MAX(CAST(BillingId AS UNSIGNED)) as maxBilling FROM tblcart WHERE BillingId IS NOT NULL");
    $maxCartComptant = 0;
    if ($queryCartComptant && $row = mysqli_fetch_assoc($queryCartComptant)) $maxCartComptant = intval($row['maxBilling']);

    $lastNumber = max($maxCart, $maxCustomer, $maxCartComptant);
    $nextNumber = $lastNumber + 1;
    if ($nextNumber > 99999) $nextNumber = 1;
    $billingnum = str_pad($nextNumber, 4, '0', STR_PAD_LEFT);
    error_log("DEBUG CREDIT: Numéro de facture séquentiel généré: $billingnum (précédent: $lastNumber)");
    return $billingnum;
}

// ===================================================
// Navigation factures
// ===================================================
if (isset($_GET['openinvoice']) && isset($_GET['bill'])) {
    $_SESSION['invoiceid'] = intval($_GET['bill']);
    header("Location: invoice_dettecard.php");
    exit;
}

$invoices = [];
$invRes = mysqli_query($con, "
    SELECT BillingId, MAX(CartDate) AS billed_at
    FROM tblcreditcart
    WHERE IsCheckOut = 1 AND BillingId IS NOT NULL AND AdminID = '$currentAdminID'
    GROUP BY BillingId
    ORDER BY billed_at DESC
");
while ($r = mysqli_fetch_assoc($invRes)) {
    $invoices[] = ['BillingId' => (int)$r['BillingId'], 'billed_at' => $r['billed_at']];
}
$currentBill = null; $currentBillDate = null; $nextBill = null; $prevBill = null;
if (!empty($invoices)) {
    $requested = isset($_GET['bill']) ? (int)$_GET['bill'] : null;
    $ids = array_column($invoices, 'BillingId');
    $currentBill = ($requested && in_array($requested, $ids, true)) ? $requested : $invoices[0]['BillingId'];
    $idx = array_search($currentBill, $ids, true);
    $nextBill = ($idx > 0) ? $invoices[$idx-1]['BillingId'] : null;
    $prevBill = ($idx < count($invoices)-1) ? $invoices[$idx+1]['BillingId'] : null;
    $currentBillDate = $invoices[$idx]['billed_at'];
}

// ===================================================
// Fonctions crédit & avances
// ===================================================
function getCustomerFullBalance($con, $customerMasterId) {
    $id = intval($customerMasterId);
    $query = "SELECT CustomerName, CustomerContact, TotalDues, CreditLimit, AdvanceBalance, TotalPurchases, LastPurchaseDate
              FROM tblcustomer_master 
              WHERE id = '$id' AND Status = 'active'
              LIMIT 1";
    $result = mysqli_query($con, $query);
    if (!$result || mysqli_num_rows($result) == 0) return null;
    $c = mysqli_fetch_assoc($result);
    $creditLimit    = floatval($c['CreditLimit']);
    $totalDues      = floatval($c['TotalDues']);
    $advanceBalance = floatval($c['AdvanceBalance']);
    $soldeNet       = $totalDues - $advanceBalance; // positif = doit de l'argent, négatif = en avance
    return [
        'name'                => $c['CustomerName'],
        'contact'             => $c['CustomerContact'],
        'total_dues'          => $totalDues,
        'advance_balance'     => $advanceBalance,
        'solde_net'           => $soldeNet,
        'credit_limit'        => $creditLimit,
        'remaining_credit'    => $creditLimit > 0 ? ($creditLimit - $totalDues) : -1,
        'total_purchases'     => floatval($c['TotalPurchases']),
        'last_purchase'       => $c['LastPurchaseDate'],
        'credit_usage_percent'=> $creditLimit > 0 ? round(($totalDues / $creditLimit) * 100, 2) : 0
    ];
}

function checkCreditLimit($con, $customerContact, $newAmount) {
    $result = [
        'allowed'          => false,
        'message'          => '',
        'current_dues'     => 0,
        'credit_limit'     => 0,
        'remaining_credit' => 0,
        'advance_balance'  => 0,
        'customer_name'    => ''
    ];
    $query = "SELECT CustomerName, TotalDues, CreditLimit, AdvanceBalance
              FROM tblcustomer_master 
              WHERE CustomerContact = '" . mysqli_real_escape_string($con, $customerContact) . "' 
              AND Status = 'active' 
              LIMIT 1";
    $customerResult = mysqli_query($con, $query);
    if (!$customerResult || mysqli_num_rows($customerResult) == 0) {
        $result['message'] = 'Client introuvable ou inactif';
        return $result;
    }
    $customer = mysqli_fetch_assoc($customerResult);
    $result['customer_name']   = $customer['CustomerName'];
    $result['current_dues']    = floatval($customer['TotalDues']);
    $result['credit_limit']    = floatval($customer['CreditLimit']);
    $result['advance_balance'] = floatval($customer['AdvanceBalance']);

    // L'avance réduit la dette effective
    $effectiveDues = max(0, $newAmount - $result['advance_balance']);

    if ($result['credit_limit'] == 0) {
        $result['allowed']          = true;
        $result['message']          = 'Aucune limite de crédit - Achat autorisé';
        $result['remaining_credit'] = -1;
        return $result;
    }
    $result['remaining_credit'] = $result['credit_limit'] - $result['current_dues'];
    if (($result['current_dues'] + $effectiveDues) <= $result['credit_limit']) {
        $result['allowed'] = true;
        $result['message'] = 'Crédit suffisant';
    } else {
        $result['allowed'] = false;
        $exceeded = ($result['current_dues'] + $effectiveDues) - $result['credit_limit'];
        $result['message'] = "Plafond dépassé de " . number_format($exceeded, 0, ',', ' ') . " GNF";
    }
    return $result;
}

function sendSmsNotification($to, $message) {
    if (empty($to) || empty($message)) return false;
    $to = preg_replace('/[^0-9+]/', '', trim($to));
    if (!preg_match('/^(\+?224)?6[0-9]{8}$/', $to)) return false;
    if (strlen($message) > 665) return false;
    $url          = "https://api.nimbasms.com/v1/messages";
    $service_id   = "0b0aa04ddcf33f25a796fc8aac76b66e";
    $secret_token = "Lt-PsM_2LdTPZPtkCmL5DXHiRJVcJRlj8p5nTxQap9iPJoknVoyXGR8uv-wT6aVEErBgJBRoqPbp8cHyKGzqgSw3CkC_ypLH4u8SAV3NjH8";
    $sender_name  = "SMS 9080";
    $authString   = base64_encode($service_id . ":" . $secret_token);
    $postData     = json_encode(["sender_name" => $sender_name, "to" => [$to], "message" => $message]);
    $headers      = ["Authorization: Basic " . $authString, "Content-Type: application/json", "Content-Length: " . strlen($postData)];
    $ch = curl_init();
    curl_setopt_array($ch, [CURLOPT_URL => $url, CURLOPT_POST => true, CURLOPT_HTTPHEADER => $headers, CURLOPT_POSTFIELDS => $postData, CURLOPT_RETURNTRANSFER => true, CURLOPT_SSL_VERIFYPEER => false, CURLOPT_TIMEOUT => 30, CURLOPT_CONNECTTIMEOUT => 10]);
    $response = curl_exec($ch); $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    return ($httpCode == 201);
}

function updateCustomerMasterStats($con, $customerMasterId) {
    $updateQuery = "UPDATE tblcustomer_master cm SET 
        TotalPurchases   = COALESCE((SELECT SUM(FinalAmount) FROM tblcustomer WHERE customer_master_id = cm.id), 0),
        TotalDues        = COALESCE((SELECT SUM(Dues) FROM tblcustomer WHERE customer_master_id = cm.id), 0),
        LastPurchaseDate = COALESCE((SELECT MAX(BillingDate) FROM tblcustomer WHERE customer_master_id = cm.id), cm.LastPurchaseDate)
        WHERE cm.id = '$customerMasterId'";
    mysqli_query($con, $updateQuery);
}

// ===================================================
// Config échéances (session)
// ===================================================
if (isset($_POST['save_config'])) {
    $_SESSION['default_echeance_days'] = intval($_POST['default_days']);
    $_SESSION['default_echeance_type'] = mysqli_real_escape_string($con, $_POST['default_type']);
    header("Location: dettecart.php");
    exit;
}
$defaultDays = $_SESSION['default_echeance_days'] ?? 30;
$defaultType = $_SESSION['default_echeance_type'] ?? '30_jours';

function calculateEcheanceDate($typeEcheance, $nombreJours = 0) {
    switch ($typeEcheance) {
        case 'immediat'   : return date('Y-m-d');
        case '7_jours'    : return date('Y-m-d', strtotime('+7 days'));
        case '15_jours'   : return date('Y-m-d', strtotime('+15 days'));
        case '30_jours'   : return date('Y-m-d', strtotime('+30 days'));
        case '60_jours'   : return date('Y-m-d', strtotime('+60 days'));
        case '90_jours'   : return date('Y-m-d', strtotime('+90 days'));
        case 'personnalise': return date('Y-m-d', strtotime("+$nombreJours days"));
        default           : return date('Y-m-d');
    }
}

// ===================================================
// Panier CREDIT : Add / Delete / Update / Remise
// ===================================================
if (isset($_POST['addtocart'])) {
    $productId     = intval($_POST['productid']);
    $quantity      = max(0.5, floatval($_POST['quantity']));
    $price         = max(0, floatval($_POST['price']));
    $typeEcheance  = mysqli_real_escape_string($con, $_POST['type_echeance']);
    $nombreJours   = intval($_POST['nombre_jours']);
    $dateEcheance  = calculateEcheanceDate($typeEcheance, $nombreJours);

    $stockCheck = mysqli_query($con, "SELECT Stock, ProductName FROM tblproducts WHERE ID='$productId' LIMIT 1");
    if (!($row = mysqli_fetch_assoc($stockCheck))) { header("Location: dettecart.php"); exit; }
    $stockVal = floatval($row['Stock']);
    if ($stockVal <= 0 || $quantity > $stockVal) { header("Location: dettecart.php"); exit; }

    $existCheck = mysqli_query($con, "SELECT ID, ProductQty FROM tblcreditcart WHERE ProductId='$productId' AND IsCheckOut=0 AND AdminID='$currentAdminID' LIMIT 1");
    if (mysqli_num_rows($existCheck) > 0) {
        $c      = mysqli_fetch_assoc($existCheck);
        $newQty = floatval($c['ProductQty']) + $quantity;
        if ($newQty > $stockVal) { header("Location: dettecart.php"); exit; }
        mysqli_query($con, "UPDATE tblcreditcart 
            SET ProductQty='$newQty', Price='" . number_format($price,2,'.','') . "', 
                TypeEcheance='$typeEcheance', NombreJours='$nombreJours', DateEcheance='$dateEcheance'
            WHERE ID='{$c['ID']}' AND AdminID='$currentAdminID' AND IsCheckOut=0");
    } else {
        mysqli_query($con, "INSERT INTO tblcreditcart(ProductId, ProductQty, Price, IsCheckOut, TypeEcheance, NombreJours, DateEcheance, AdminID)
            VALUES('$productId', '$quantity', '" . number_format($price,2,'.','') . "', 0, '$typeEcheance', '$nombreJours', '$dateEcheance', '$currentAdminID')");
    }
    header("Location: dettecart.php"); exit;
}

if (isset($_GET['delid'])) {
    $delid = intval($_GET['delid']);
    mysqli_query($con, "DELETE FROM tblcreditcart WHERE ID='$delid' AND IsCheckOut=0 AND AdminID='$currentAdminID'");
    header("Location: dettecart.php"); exit;
}

if (isset($_POST['update_all'])) {
    error_log("=== DÉBUT UPDATE_ALL ===");
    $startTime = microtime(true);
    $qtys   = $_POST['qty']   ?? [];
    $prices = $_POST['price'] ?? [];
    if (!is_array($qtys) || !is_array($prices) || empty($qtys)) { header("Location: dettecart.php"); exit; }
    $itemCount  = count($qtys);
    $cartIds    = array_keys($qtys);
    $cartIdsStr = implode(',', array_map('intval', $cartIds));
    $stockQuery  = "SELECT c.ID, c.ProductId, p.Stock, p.ProductName FROM tblcreditcart c JOIN tblproducts p ON p.ID = c.ProductId WHERE c.ID IN ($cartIdsStr) AND c.IsCheckOut = 0 AND c.AdminID = '$currentAdminID'";
    $stockResult = mysqli_query($con, $stockQuery);
    if (!$stockResult) { header("Location: dettecart.php"); exit; }
    $stockData = [];
    while ($row = mysqli_fetch_assoc($stockResult)) $stockData[$row['ID']] = ['stock' => floatval($row['Stock']), 'name' => $row['ProductName']];
    foreach ($qtys as $cartId => $qtyRaw) {
        $cartId = intval($cartId); $newQty = max(0.5, floatval($qtyRaw));
        if (!isset($stockData[$cartId])) { echo "<script>alert('Erreur: Article introuvable dans le panier'); window.location='dettecart.php';</script>"; exit; }
        if ($newQty > $stockData[$cartId]['stock']) {
            $name  = $stockData[$cartId]['name']; $stock = $stockData[$cartId]['stock'];
            echo "<script>alert('Stock insuffisant pour " . addslashes($name) . "\\nDemandé: $newQty\\nDisponible: $stock'); window.location='dettecart.php';</script>"; exit;
        }
    }
    mysqli_autocommit($con, false);
    $ok = true; $whenQty = []; $whenPrice = []; $allIds = [];
    foreach ($qtys as $cartId => $qtyRaw) {
        $cartId   = intval($cartId);
        $newQty   = max(0.5, floatval($qtyRaw));
        $newPrice = isset($prices[$cartId]) ? max(0, floatval($prices[$cartId])) : 0;
        if ($newPrice <= 0) { $ok = false; break; }
        $whenQty[]   = "WHEN $cartId THEN $newQty";
        $whenPrice[] = "WHEN $cartId THEN $newPrice";
        $allIds[]    = $cartId;
    }
    if ($ok && !empty($allIds)) {
        $idsStr    = implode(',', $allIds);
        $qtyCase   = implode(' ', $whenQty);
        $priceCase = implode(' ', $whenPrice);
        $bulkUpdate = "UPDATE tblcreditcart SET ProductQty = CASE ID $qtyCase END, Price = CASE ID $priceCase END WHERE ID IN ($idsStr) AND IsCheckOut = 0 AND AdminID = '$currentAdminID'";
        if (!mysqli_query($con, $bulkUpdate)) $ok = false;
    }
    if ($ok) mysqli_commit($con); else mysqli_rollback($con);
    mysqli_autocommit($con, true);
    header("Location: dettecart.php"); exit;
}

if (isset($_POST['applyDiscount'])) {
    $discountValue = max(0, floatval($_POST['discount']));
    $grandTotal    = 0;
    $cartQuery     = mysqli_query($con, "SELECT ProductQty, Price FROM tblcreditcart WHERE IsCheckOut=0 AND AdminID='$currentAdminID'");
    while ($row = mysqli_fetch_assoc($cartQuery)) $grandTotal += floatval($row['ProductQty']) * floatval($row['Price']);
    $isPercentage = isset($_POST['discountType']) && $_POST['discountType'] === 'percentage';
    if ($isPercentage) { $discountValue = min(100, $discountValue); $actualDiscount = ($discountValue / 100) * $grandTotal; }
    else { $actualDiscount = min($grandTotal, $discountValue); }
    $_SESSION['credit_discount']      = $actualDiscount;
    $_SESSION['credit_discountType']  = $isPercentage ? 'percentage' : 'absolute';
    $_SESSION['credit_discountValue'] = $discountValue;
    header("Location: dettecart.php"); exit;
}
$discount      = $_SESSION['credit_discount']      ?? 0;
$discountType  = $_SESSION['credit_discountType']  ?? 'absolute';
$discountValue = $_SESSION['credit_discountValue'] ?? 0;

// ===================================================
// AJAX : solde client
// ===================================================
if (isset($_POST['get_customer_balance']) && isset($_POST['customer_master_id'])) {
    $cmId    = intval($_POST['customer_master_id']);
    $balance = getCustomerFullBalance($con, $cmId);
    header('Content-Type: application/json');
    echo json_encode($balance ?? ['error' => 'Client introuvable']);
    exit;
}

// ===================================================
// Données auxiliaires
// ===================================================
$hasStockIssue = false; $stockIssueProducts = [];

$productNames = [];
$productQuery = mysqli_query($con, "SELECT ProductName FROM tblproducts ORDER BY ProductName");
while ($row = mysqli_fetch_assoc($productQuery)) $productNames[] = $row['ProductName'];

$existingCustomers = [];
$customerQuery = mysqli_query($con, "SELECT id, CustomerName, CustomerContact, CustomerEmail, TotalDues, CreditLimit, AdvanceBalance FROM tblcustomer_master WHERE Status = 'active' ORDER BY CustomerName");
while ($row = mysqli_fetch_assoc($customerQuery)) $existingCustomers[] = $row;

$bankAccounts = [];
$bankQuery = mysqli_query($con, "SELECT ID, BankName, AccountNumber FROM tblbankaccounts WHERE Status = 'active'");
while ($row = mysqli_fetch_assoc($bankQuery)) $bankAccounts[] = $row;

// ===================================================
// CHECKOUT
// ===================================================
if (isset($_POST['submit'])) {
    error_log("=== DÉBUT CHECKOUT ===");
    $startTime = microtime(true);

    $customerMasterId = intval($_POST['existing_customer'] ?? 0);
    if ($customerMasterId <= 0) { echo "<script>alert('Veuillez sélectionner un client'); window.location='dettecart.php';</script>"; exit; }

    $customerInfo = mysqli_query($con, "SELECT CustomerName, CustomerContact, CustomerEmail, CustomerAddress FROM tblcustomer_master WHERE id='$customerMasterId' AND Status='active' LIMIT 1");
    if (!($customerData = mysqli_fetch_assoc($customerInfo))) { echo "<script>alert('Client introuvable'); window.location='dettecart.php';</script>"; exit; }

    $custname    = mysqli_real_escape_string($con, $customerData['CustomerName']);
    $custmobile  = mysqli_real_escape_string($con, $customerData['CustomerContact']);
    $custemail   = mysqli_real_escape_string($con, $customerData['CustomerEmail']);
    $custaddress = mysqli_real_escape_string($con, $customerData['CustomerAddress']);

    $invoiceDate = isset($_POST['invoice_date']) && !empty($_POST['invoice_date']) ? mysqli_real_escape_string($con, $_POST['invoice_date']) : date('Y-m-d');
    $dateObj     = DateTime::createFromFormat('Y-m-d', $invoiceDate);
    if (!$dateObj || $dateObj->format('Y-m-d') !== $invoiceDate) { echo "<script>alert('Date de facture invalide'); window.location='dettecart.php';</script>"; exit; }
    $invoiceDatetime = $invoiceDate . ' ' . date('H:i:s');

    $modepayment     = mysqli_real_escape_string($con, $_POST['modepayment']);
    $paidNow         = max(0, floatval($_POST['paid']));
    $sendSms         = isset($_POST['send_sms']) && $_POST['send_sms'] == '1';
    $bankAccountId   = null;
    $paymentReference= null;

    if (in_array($modepayment, ['cheque','virement']) && $paidNow > 0) {
        $bankAccountId    = intval($_POST['bank_account'] ?? 0);
        $paymentReference = mysqli_real_escape_string($con, $_POST['payment_reference'] ?? '');
        if (!$bankAccountId || $paymentReference === '') { echo "<script>alert('Informations bancaires incomplètes'); window.location='dettecart.php';</script>"; exit; }
    }

    $totalsQuery = mysqli_query($con, "SELECT SUM(ProductQty * Price) as total, COUNT(*) as itemCount FROM tblcreditcart WHERE IsCheckOut=0 AND AdminID='$currentAdminID'");
    $totalsData  = mysqli_fetch_assoc($totalsQuery);
    $grandTotal  = floatval($totalsData['total'] ?? 0);
    $itemCount   = intval($totalsData['itemCount'] ?? 0);

    $netTotal = max(0, $grandTotal - $discount);
    $dues     = max(0, $netTotal - $paidNow);

    // ★ CORRECTION : cette page (dettecart.php = "panier à terme") ne sert
    // qu'à créer des ventes à TERME. Le bouton radio "modepayment" ci-dessus
    // décrit uniquement la MÉTHODE du versement initial (utile pour tracer
    // un paiement par chèque/virement et ses infos bancaires) — il ne doit
    // JAMAIS déterminer le statut global de la facture. Tant qu'il reste un
    // solde dû (Dues > 0), la facture DOIT être enregistrée avec
    // ModeofPayment='credit' dans tblcustomer, sinon tous les écrans qui
    // filtrent sur ModeofPayment='credit' (transact.php, product-return.php,
    // client-account-details.php...) traitent la facture comme une vente
    // comptant classique : un retour dessus est alors compté à tort comme
    // une vraie sortie de caisse, alors qu'aucun argent complet n'était entré.
    $modepaymentForInvoice = ($dues > 0) ? 'credit' : $modepayment;

    if ($dues > 0) {
        $creditCheck = checkCreditLimit($con, $custmobile, $dues);
        if (!$creditCheck['allowed']) { echo "<script>alert('Plafond de crédit dépassé\\n" . addslashes($creditCheck['message']) . "'); window.location='dettecart.php';</script>"; exit; }
    }

    $billingnum = generateUniqueBillingNumber($con);
    mysqli_autocommit($con, FALSE);
    $ok = true;

    // 1) Valider panier
    if (!mysqli_query($con, "UPDATE tblcreditcart SET BillingId='$billingnum', IsCheckOut=1, StatutEcheance='en_cours', CartDate='$invoiceDatetime' WHERE IsCheckOut=0 AND AdminID='$currentAdminID'")) {
        $ok = false; error_log("ERREUR: Échec validation panier - " . mysqli_error($con));
    }

    // 2) Enregistrer facture
    // ★ CORRECTION : on utilise $modepaymentForInvoice (force 'credit' si Dues > 0)
    // au lieu de $modepayment (choix brut du radio, non fiable pour le statut).
    if ($ok) {
        $insertCustomer = mysqli_query($con, "INSERT INTO tblcustomer (BillingNumber, CustomerName, MobileNumber, ModeOfPayment, BillingDate, FinalAmount, Paid, Dues, customer_master_id) VALUES('$billingnum', '$custname', '$custmobile', '$modepaymentForInvoice', '$invoiceDatetime', '$netTotal', '$paidNow', '$dues', '$customerMasterId')");
        if (!$insertCustomer) { $ok = false; error_log("ERREUR: Échec insertion facture - " . mysqli_error($con)); }
        else { $billingRecordId = mysqli_insert_id($con); }
    }

    // 3) Paiement initial
    // Note : ici on garde bien $modepayment (la méthode réelle du versement :
    // cash / card / cheque / virement) pour la traçabilité du paiement,
    // même si la facture elle-même est enregistrée en 'credit'.
    if ($ok && $paidNow > 0) {
        $ref = $paymentReference ? $paymentReference : "INV-$billingnum-INITIAL";
        $insertPayment = mysqli_query($con, "INSERT INTO tblpayments(CustomerID, BillingNumber, PaymentAmount, PaymentDate, PaymentMethod, ReferenceNumber, BankAccountID, Comments) VALUES('$billingRecordId', '$billingnum', '$paidNow', NOW(), '$modepayment', '$ref', " . ($bankAccountId ? "'$bankAccountId'" : "NULL") . ", 'Paiement initial')");
        if (!$insertPayment) { $ok = false; error_log("ERREUR: Échec paiement - " . mysqli_error($con)); }
        if ($ok && $bankAccountId) mysqli_query($con, "UPDATE tblbankaccounts SET CurrentBalance = CurrentBalance + $paidNow WHERE ID = '$bankAccountId'");
    }

    // 4) Décrémentation stock
    if ($ok) {
        $stockUpdate = "UPDATE tblproducts p JOIN tblcreditcart c ON p.ID = c.ProductId SET p.Stock = p.Stock - c.ProductQty WHERE c.BillingId='$billingnum' AND c.IsCheckOut = 1 AND c.AdminID='$currentAdminID'";
        if (!mysqli_query($con, $stockUpdate)) { $ok = false; error_log("ERREUR: Échec décrémentation stock - " . mysqli_error($con)); }
    }

    // 4b) Utilisation de l'avance client
    $advanceUsed = 0;
    $advUsageId  = 0;
    if ($ok && $dues > 0) {
        $advRes  = mysqli_query($con, "SELECT AdvanceBalance FROM tblcustomer_master WHERE id='$customerMasterId' LIMIT 1");
        $advRow  = mysqli_fetch_assoc($advRes);
        $currentAdvance = floatval($advRow['AdvanceBalance'] ?? 0);

        if ($currentAdvance > 0) {
            $advanceUsed       = min($currentAdvance, $dues);
            $newAdvanceBalance = $currentAdvance - $advanceUsed;
            $dues              = max(0, $dues - $advanceUsed);

            // Mettre à jour le solde d'avance
            if (!mysqli_query($con, "UPDATE tblcustomer_master SET AdvanceBalance='$newAdvanceBalance' WHERE id='$customerMasterId'")) {
                $ok = false; error_log("ERREUR: Mise à jour AdvanceBalance - " . mysqli_error($con));
            }

            // Enregistrer le mouvement dans tbl_customer_advances
            if ($ok) {
                $advComment = mysqli_real_escape_string($con, "Utilisation automatique sur facture $billingnum");
                $insertAdv  = mysqli_query($con, "INSERT INTO tbl_customer_advances (CustomerMasterID, AdvanceType, Amount, BalanceAfter, PaymentMethod, RelatedInvoice, Comments, ProcessedBy) VALUES('$customerMasterId', 'usage', '-$advanceUsed', '$newAdvanceBalance', 'advance', '$billingnum', '$advComment', '$currentAdminID')");
                $advUsageId = $insertAdv ? mysqli_insert_id($con) : 0;
                if (!$insertAdv) { $ok = false; error_log("ERREUR: Enregistrement mouvement avance - " . mysqli_error($con)); }
            }

            // Mettre à jour la dette dans tblcustomer
            // ★ CORRECTION : on recalcule ici si la facture doit rester 'credit'.
            // Si l'avance a suffi à tout couvrir (Dues retombé à 0), on repasse
            // ModeOfPayment sur la méthode réelle du versement initial ($modepayment) ;
            // sinon elle reste 'credit'.
            if ($ok) {
                $modepaymentFinal = ($dues > 0) ? 'credit' : $modepayment;
                mysqli_query($con, "UPDATE tblcustomer SET Dues='$dues', Paid=Paid+'$advanceUsed', ModeOfPayment='$modepaymentFinal' WHERE BillingNumber='$billingnum'");
            }

            error_log("CHECKOUT: Avance utilisée: $advanceUsed GNF, reste dû: $dues GNF");
        }
    }

    // 5) MAJ stats
    if ($ok) updateCustomerMasterStats($con, $customerMasterId);

    if ($ok) {
        mysqli_commit($con);
        mysqli_autocommit($con, TRUE);
        $totalTime = round((microtime(true) - $startTime) * 1000);

        // SMS solde : l'avance du client vient d'être utilisée sur cette facture
        if ($advanceUsed > 0) {
            @sms_solde_client($con, 'usage_avance', $advanceUsed, $billingnum, (int)$customerMasterId, '', 'adv_usage_' . $advUsageId);
        }

        // SMS
        if ($sendSms) {
            $echeanceInfo = mysqli_query($con, "SELECT DateEcheance FROM tblcreditcart WHERE BillingId='$billingnum' AND AdminID='$currentAdminID' LIMIT 1");
            $echeanceData = mysqli_fetch_assoc($echeanceInfo);
            if ($dues > 0 && !empty($echeanceData['DateEcheance'])) {
                $dateEcheanceFr = date('d/m/Y', strtotime($echeanceData['DateEcheance']));
                $smsMessage = "Bonjour $custname, votre commande (Facture No: $billingnum) a été validée. Solde dû: " . number_format($dues, 0, ',', ' ') . " GNF. Échéance: $dateEcheanceFr. Merci.";
            } else {
                $smsMessage = "Bonjour $custname, votre commande (Facture No: $billingnum) a été validée avec succès. Merci.";
            }
            @sendSmsNotification($custmobile, $smsMessage);
        }

        unset($_SESSION['credit_discount'], $_SESSION['credit_discountType'], $_SESSION['credit_discountValue']);
        $_SESSION['invoiceid'] = $billingnum;

        $message = "✅ Facture créée: $billingnum\nDate: " . date('d/m/Y', strtotime($invoiceDate));
        if ($advanceUsed > 0) {
            $message .= "\n💳 Avance déduite: " . number_format($advanceUsed, 0, ',', ' ') . " GNF";
            $message .= "\n📋 Reste dû: " . number_format($dues, 0, ',', ' ') . " GNF";
        } else {
            $message .= "\n📋 Montant dû: " . number_format($dues, 0, ',', ' ') . " GNF";
        }
        $message .= "\n⚡ Traitée en: {$totalTime}ms";

        echo "<script>alert(" . json_encode($message) . "); window.location='invoice_dettecard.php?print=auto';</script>";
        exit;
    } else {
        mysqli_rollback($con);
        mysqli_autocommit($con, TRUE);
        echo "<script>alert('Erreur lors de la validation. Consultez les logs.'); window.location='dettecart.php';</script>";
        exit;
    }
}

// ===================================================
// Vérifier stock pour bannière d'alerte
// ===================================================
$cartProducts = mysqli_query($con, "SELECT c.ID, c.ProductId, c.ProductQty, p.Stock, p.ProductName FROM tblcreditcart c JOIN tblproducts p ON p.ID = c.ProductId WHERE c.IsCheckOut=0 AND c.AdminID='$currentAdminID'");
while ($product = mysqli_fetch_assoc($cartProducts)) {
    if (floatval($product['Stock']) <= 0 || floatval($product['Stock']) < floatval($product['ProductQty'])) {
        $hasStockIssue = true; $stockIssueProducts[] = $product['ProductName'];
    }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <title>Système de Gestion d'Inventaire | Panier à Terme</title>
    <?php include_once('includes/cs.php'); ?>
    <?php include_once('includes/responsive.php'); ?>
    <style>
        .stock-warning { color: #d9534f; font-weight: bold; margin-left: 5px; }
        tr.stock-error { background: #f2dede !important; }
        .global-warning { background: #f2dede; border: 1px solid #ebccd1; color: #a94442; padding: 10px 15px; margin-bottom: 15px; border-radius: 4px; }
        .stock-status { padding: 2px 5px; border-radius: 3px; font-size: 12px; font-weight: bold; }
        .stock-ok { background: #dff0d8; color: #3c763d; }
        .stock-warning { background: #fcf8e3; color: #8a6d3b; }
        .stock-danger { background: #f2dede; color: #a94442; }
        .user-cart-indicator { background: #f8f8f8; border-left: 4px solid #27a9e3; padding: 10px; margin-bottom: 15px; }
        .user-cart-indicator i { margin-right: 5px; color: #27a9e3; }
        .config-echeances { background: #f0f8ff; border: 1px solid #b8daff; border-radius: 4px; padding: 15px; margin-bottom: 20px; }
        .config-form { background: #f8f9fa; padding: 15px; border-radius: 4px; border: 1px solid #dee2e6; }
        .sms-option { background: #f8f9fa; border: 1px solid #dee2e6; border-radius: 4px; padding: 10px; margin: 10px 0; }
        .sms-option .help-text { font-size: 12px; color: #6c757d; margin-left: 20px; margin-top: 5px; }
        .customer-selection { background: #f8f9fa; border: 1px solid #dee2e6; border-radius: 4px; padding: 15px; margin-bottom: 15px; }
        .customer-form-section { display: block; border-top: 1px solid #dee2e6; padding-top: 15px; margin-top: 10px; }
        .echeance-selection { background: #fff8dc; border: 1px solid #f5deb3; border-radius: 4px; padding: 15px; margin-bottom: 15px; }
        .echeance-badge { background: #17a2b8; color: #fff; padding: 2px 6px; border-radius: 3px; font-size: 11px; }
        .echeance-date { font-weight: bold; color: #28a745; }
        .bank-details { background: #f0f7ff; border: 1px solid #c2e0ff; border-radius: 4px; padding: 15px; margin: 15px 0; display: none; }
        .bank-account-select, .bank-reference-input { width: 100%; padding: 8px; border: 1px solid #ced4da; border-radius: 4px; }
        .bank-link { display: inline-block; margin-top: 10px; padding: 5px 10px; background: #17a2b8; color: #fff; border-radius: 3px; text-decoration: none; font-size: 12px; }
        .bank-link:hover { background: #138496; color: #fff; text-decoration: none; }
        .inline-num { width: 80px; }
        .btn-mini { padding: 2px 8px; }
        .version-badge { background: #27ae60; color: white; padding: 3px 8px; border-radius: 3px; font-size: 11px; font-weight: bold; margin-left: 10px; }
        .unique-billing-badge { background: #3498db; color: white; padding: 3px 8px; border-radius: 3px; font-size: 11px; font-weight: bold; margin-left: 10px; }
        .invoice-date-section { background: #e8f5e9; border: 2px solid #66bb6a; border-radius: 6px; padding: 15px; margin-bottom: 15px; }
        .invoice-date-section label { font-weight: bold; color: #2e7d32; font-size: 14px; margin-right: 10px; }
        .invoice-date-section input[type="date"] { padding: 8px 12px; border: 1px solid #66bb6a; border-radius: 4px; font-size: 14px; min-width: 200px; }
        .invoice-date-section .help-text { color: #558b2f; font-size: 12px; margin-left: 10px; }
        .date-icon { color: #66bb6a; margin-right: 5px; }
        .perf-badge { background: #e67e22; color: white; padding: 3px 8px; border-radius: 3px; font-size: 11px; font-weight: bold; margin-left: 10px; }

        /* ===== SOLDE CLIENT ===== */
        #solde_client_panel {
            display: none;
            margin-top: 12px;
            border-radius: 6px;
            overflow: hidden;
            border: 1px solid #d0d0d0;
        }
        .solde-header {
            background: #2c3e50;
            color: #fff;
            padding: 8px 14px;
            font-weight: bold;
            font-size: 13px;
        }
        .solde-header i { margin-right: 6px; }
        .solde-body {
            display: flex;
            flex-wrap: wrap;
            gap: 0;
        }
        .solde-card {
            flex: 1 1 33%;
            padding: 12px 16px;
            border-right: 1px solid #e0e0e0;
            border-bottom: 1px solid #e0e0e0;
            min-width: 150px;
        }
        .solde-card:last-child { border-right: none; }
        .solde-card .label-txt {
            font-size: 11px;
            color: #777;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 4px;
        }
        .solde-card .value-txt {
            font-size: 16px;
            font-weight: bold;
        }
        .solde-card.dette .value-txt   { color: #c0392b; }
        .solde-card.avance .value-txt  { color: #27ae60; }
        .solde-card.net-dette .value-txt { color: #e67e22; }
        .solde-card.net-avance .value-txt { color: #27ae60; }
        .solde-card.plafond .value-txt { color: #2980b9; }
        .solde-footer {
            background: #f5f5f5;
            padding: 7px 14px;
            font-size: 12px;
            color: #555;
            border-top: 1px solid #e0e0e0;
        }
        .solde-loading {
            padding: 12px 14px;
            color: #888;
            font-size: 13px;
        }
        .solde-error {
            padding: 10px 14px;
            color: #a94442;
            background: #f2dede;
            font-size: 13px;
        }
        /* barre de crédit */
        .credit-bar-outer {
            height: 6px;
            background: #e0e0e0;
            border-radius: 3px;
            margin-top: 5px;
            overflow: hidden;
        }
        .credit-bar-inner {
            height: 6px;
            border-radius: 3px;
            transition: width 0.4s;
        }
        /* ★ CORRECTION : rappel visuel sur le sens réel du mode de paiement */
        .payment-method-note {
            background: #fff3cd;
            border: 1px solid #ffeeba;
            color: #856404;
            border-radius: 4px;
            padding: 8px 12px;
            font-size: 12px;
            margin-top: 8px;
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
                <a href="dettecart.php" class="current">Panier à Terme</a>
            </div>
            <h1>Panier à Terme
                <span class="version-badge">✅ Demi-quantités</span>
                <span class="unique-billing-badge">📊 Numéros séquentiels</span>
                <span class="perf-badge">🚀 Ultra-optimisé</span>
            </h1>

            <!-- Navigation factures -->
            <?php if (!empty($invoices)) : ?>
            <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;margin:10px 0;padding:10px;border:1px solid #ddd;border-radius:6px;background:#fafafa">
                <strong style="margin-right:10px"><i class="icon-file"></i> Navigation factures :</strong>
                <?php if ($prevBill): ?>
                    <a class="btn btn-mini" href="dettecart.php?bill=<?= (int)$prevBill; ?>"><i class="icon-chevron-left"></i></a>
                <?php else: ?>
                    <button class="btn btn-mini disabled"><i class="icon-chevron-left"></i></button>
                <?php endif; ?>
                <span style="min-width:260px">
                    Facture n° <strong><?= htmlspecialchars($currentBill); ?></strong>
                    <?php if ($currentBillDate): ?><small class="muted">— <?= htmlspecialchars(date('d/m/Y H:i', strtotime($currentBillDate))); ?></small><?php endif; ?>
                </span>
                <?php if ($nextBill): ?>
                    <a class="btn btn-mini" href="dettecart.php?bill=<?= (int)$nextBill; ?>"><i class="icon-chevron-right"></i></a>
                <?php else: ?>
                    <button class="btn btn-mini disabled"><i class="icon-chevron-right"></i></button>
                <?php endif; ?>
                <a class="btn btn-info btn-mini" style="margin-left:8px" href="dettecart.php?openinvoice=1&bill=<?= (int)$currentBill; ?>">
                    <i class="icon-print"></i> Ouvrir la facture
                </a>
            </div>
            <?php endif; ?>
        </div>

        <div class="container-fluid">
            <hr>

            <!-- Config échéances -->
            <div class="config-echeances">
                <h4><i class="icon-cog"></i> ⚙️ Configuration Échéances par Défaut</h4>
                <div class="config-form">
                    <form method="post" class="form-horizontal">
                        <div class="control-group">
                            <label class="control-label"><strong>Type d'échéance :</strong></label>
                            <div class="controls">
                                <select name="default_type" style="width:150px;">
                                    <option value="immediat"    <?= ($defaultType=='immediat')?'selected':''; ?>>Immédiat</option>
                                    <option value="7_jours"     <?= ($defaultType=='7_jours')?'selected':''; ?>>7 jours</option>
                                    <option value="15_jours"    <?= ($defaultType=='15_jours')?'selected':''; ?>>15 jours</option>
                                    <option value="30_jours"    <?= ($defaultType=='30_jours')?'selected':''; ?>>30 jours</option>
                                    <option value="60_jours"    <?= ($defaultType=='60_jours')?'selected':''; ?>>60 jours</option>
                                    <option value="90_jours"    <?= ($defaultType=='90_jours')?'selected':''; ?>>90 jours</option>
                                    <option value="personnalise" <?= ($defaultType=='personnalise')?'selected':''; ?>>Personnalisé</option>
                                </select>
                            </div>
                        </div>
                        <div class="control-group">
                            <label class="control-label"><strong>Nombre de jours :</strong></label>
                            <div class="controls">
                                <input type="number" name="default_days" value="<?= (int)$defaultDays; ?>" min="1" max="365" style="width:80px;" />
                                <span class="help-inline">jours (1–365)</span>
                            </div>
                        </div>
                        <div class="form-actions" style="text-align:center;margin-bottom:0;">
                            <button type="submit" name="save_config" class="btn btn-success"><i class="icon-ok"></i> Sauvegarder</button>
                            <div style="margin-top:10px;">
                                <span style="color:#28a745;font-size:11px;font-weight:bold;">Configuration actuelle :
                                <?php switch($defaultType){
                                    case 'immediat': echo 'Immédiat'; break; case '7_jours': echo '7 jours'; break;
                                    case '15_jours': echo '15 jours'; break; case '30_jours': echo '30 jours'; break;
                                    case '60_jours': echo '60 jours'; break; case '90_jours': echo '90 jours'; break;
                                    case 'personnalise': echo "Personnalisé ($defaultDays jours)"; break;
                                    default: echo "$defaultDays jours";
                                } ?></span>
                            </div>
                        </div>
                    </form>
                </div>
            </div>

            <div class="user-cart-indicator">
                <i class="icon-user"></i> <strong>Panier géré par: <?= htmlspecialchars($currentAdminName); ?></strong>
                <p class="text-muted small">💳 Système d'échéances + plafonds de crédit | 🚀 Version ultra-optimisée</p>
            </div>

            <?php if ($hasStockIssue): ?>
            <div class="global-warning">
                <strong><i class="icon-warning-sign"></i> Attention !</strong> Problèmes de stock :
                <ul><?php foreach($stockIssueProducts as $p) echo "<li>".htmlspecialchars($p)."</li>"; ?></ul>
            </div>
            <script>
                document.addEventListener('DOMContentLoaded', function(){
                    var b = document.querySelector('button[name="submit"]');
                    if(b){b.disabled=true;b.style.opacity="0.5";b.style.cursor="not-allowed";}
                });
            </script>
            <?php endif; ?>

            <!-- Recherche produit -->
            <div class="row-fluid">
                <div class="span12">
                    <form method="get" action="dettecart.php" class="form-inline">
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
                $res   = mysqli_query($con, "SELECT p.ID, p.ProductName, p.Price, p.Stock, c.CategoryName FROM tblproducts p LEFT JOIN tblcategory c ON c.ID = p.CatID WHERE p.ProductName LIKE '%$searchTerm%'");
                $count = mysqli_num_rows($res);
            ?>
            <div class="row-fluid">
                <div class="span12">
                    <h4>Résultats pour "<em><?= htmlentities($searchTerm); ?></em>"</h4>
                    <?php if ($count > 0): ?>
                        <table class="table table-bordered table-striped">
                            <thead>
                                <tr><th>#</th><th>Nom du Produit</th><th>Catégorie</th><th>Prix</th><th>Stock</th><th>Échéance</th><th>Prix/Qté</th><th>Ajouter</th></tr>
                            </thead>
                            <tbody>
                            <?php $i=1; while ($row = mysqli_fetch_assoc($res)):
                                $stockVal   = floatval($row['Stock']);
                                $disableAdd = ($stockVal <= 0);
                                $rowClass   = $disableAdd ? 'class="stock-error"' : '';
                                $status     = ($stockVal<=0) ? '<span class="stock-status stock-danger">Rupture</span>'
                                            : (($stockVal<5) ? '<span class="stock-status stock-warning">Faible</span>'
                                            : '<span class="stock-status stock-ok">Disponible</span>');
                            ?>
                                <tr <?= $rowClass; ?>>
                                    <td><?= $i++; ?></td>
                                    <td><?= htmlspecialchars($row['ProductName']); ?></td>
                                    <td><?= htmlspecialchars($row['CategoryName']); ?></td>
                                    <td><?= number_format($row['Price'],2); ?></td>
                                    <td><?= floatval($row['Stock']).' '.$status; ?></td>
                                    <td>
                                        <form method="post" action="dettecart.php" style="margin:0;">
                                            <input type="hidden" name="productid" value="<?= (int)$row['ID']; ?>" />
                                            <select name="type_echeance" class="echeance-select" style="width:110px;font-size:11px;">
                                                <option value="immediat"    <?= ($defaultType=='immediat')?'selected':''; ?>>Immédiat</option>
                                                <option value="7_jours"     <?= ($defaultType=='7_jours')?'selected':''; ?>>7 jours</option>
                                                <option value="15_jours"    <?= ($defaultType=='15_jours')?'selected':''; ?>>15 jours</option>
                                                <option value="30_jours"    <?= ($defaultType=='30_jours')?'selected':''; ?>>30 jours</option>
                                                <option value="60_jours"    <?= ($defaultType=='60_jours')?'selected':''; ?>>60 jours</option>
                                                <option value="90_jours"    <?= ($defaultType=='90_jours')?'selected':''; ?>>90 jours</option>
                                                <option value="personnalise" <?= ($defaultType=='personnalise')?'selected':''; ?>>Personnalisé</option>
                                            </select>
                                            <input type="number" name="nombre_jours" min="1" max="365" value="<?= (int)$defaultDays; ?>" style="width:60px;font-size:11px;<?= ($defaultType=='personnalise')?'':'display:none;'; ?>" class="jours-custom" />
                                    </td>
                                    <td>
                                        <input type="number" name="price" step="any" value="<?= htmlspecialchars(number_format($row['Price'],2,'.','')); ?>" class="inline-num" />
                                        <input type="number" name="quantity" value="1" min="0.5" step="0.5" max="<?= floatval($row['Stock']); ?>" class="inline-num" <?= $disableAdd?'disabled':''; ?> />
                                    </td>
                                    <td>
                                        <button type="submit" name="addtocart" class="btn btn-success btn-mini" <?= $disableAdd?'disabled':''; ?>><i class="icon-plus"></i></button>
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

            <!-- Remise -->
            <div class="row-fluid">
                <div class="span12">
                    <form method="post" class="form-inline" style="text-align:right;">
                        <label>Remise :</label>
                        <input type="number" name="discount" step="any" value="<?= $discountValue; ?>" class="inline-num" />
                        <select name="discountType" style="width:120px;margin-left:5px;">
                            <option value="absolute"   <?= ($discountType=='absolute')?'selected':''; ?>>Valeur absolue</option>
                            <option value="percentage" <?= ($discountType=='percentage')?'selected':''; ?>>Pourcentage (%)</option>
                        </select>
                        <button class="btn btn-info" type="submit" name="applyDiscount" style="margin-left:5px;">Appliquer</button>
                    </form>
                    <hr>

                    <!-- Checkout -->
                    <form method="post" class="form-horizontal" name="submit">

                        <!-- Date de facture -->
                        <div class="invoice-date-section">
                            <i class="icon-calendar date-icon"></i>
                            <label for="invoice_date">Date de la facture :</label>
                            <input type="date" id="invoice_date" name="invoice_date"
                                   value="<?php echo date('Y-m-d'); ?>"
                                   max="<?php echo date('Y-m-d'); ?>" required>
                            <span class="help-text">
                                <i class="icon-info-sign"></i> Date par défaut : aujourd'hui (<?php echo date('d/m/Y'); ?>)
                            </span>
                        </div>

                        <!-- ===== SÉLECTION CLIENT ===== -->
                        <div class="customer-selection">
                            <h4><i class="icon-user"></i> 💳 Informations Client</h4>
                            <div class="customer-form-section">
                                <div class="control-group">
                                    <label class="control-label">Sélectionner le Client :</label>
                                    <div class="controls">
                                        <select name="existing_customer" id="customer_select" class="span6" required>
                                            <option value="">-- Choisir un client --</option>
                                            <?php foreach ($existingCustomers as $customer): ?>
                                                <option value="<?= $customer['id']; ?>"
                                                        data-name="<?= htmlspecialchars($customer['CustomerName']); ?>"
                                                        data-contact="<?= htmlspecialchars($customer['CustomerContact']); ?>"
                                                        data-email="<?= htmlspecialchars($customer['CustomerEmail']); ?>"
                                                        data-dues="<?= $customer['TotalDues']; ?>"
                                                        data-advance="<?= $customer['AdvanceBalance']; ?>"
                                                        data-limit="<?= $customer['CreditLimit']; ?>">
                                                    <?= htmlspecialchars($customer['CustomerName']); ?>
                                                    (<?= htmlspecialchars($customer['CustomerContact']); ?>)
                                                    <?php if ($customer['TotalDues'] > 0): ?>
                                                        — Dette: <?= number_format($customer['TotalDues'], 0, ',', ' '); ?> GNF
                                                    <?php endif; ?>
                                                    <?php if ($customer['AdvanceBalance'] > 0): ?>
                                                        — Avance: <?= number_format($customer['AdvanceBalance'], 0, ',', ' '); ?> GNF
                                                    <?php endif; ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                </div>

                                <!-- ===== PANNEAU SOLDE CLIENT (s'affiche dès la sélection) ===== -->
                                <div id="solde_client_panel">
                                    <div class="solde-header">
                                        <i class="icon-user"></i>
                                        <span id="solde_client_nom">—</span>
                                        <span style="float:right;font-size:11px;font-weight:normal;opacity:0.8">
                                            <i class="icon-phone"></i> <span id="solde_client_tel">—</span>
                                        </span>
                                    </div>
                                    <div id="solde_client_body">
                                        <div class="solde-loading"><i class="icon-spinner"></i> Chargement…</div>
                                    </div>
                                </div>
                                <!-- fin panneau solde -->

                            </div>
                        </div>
                        <!-- fin customer-selection -->

                        <!-- Mode de paiement -->
                        <div class="control-group">
                            <label class="control-label">Méthode du versement initial :</label>
                            <div class="controls">
                                <label><input type="radio" name="modepayment" value="cash" checked> Espèces</label>
                                <label><input type="radio" name="modepayment" value="card"> Carte</label>
                                <label><input type="radio" name="modepayment" value="cheque"> Chèque</label>
                                <label><input type="radio" name="modepayment" value="virement"> Virement</label>
                                <label><input type="radio" name="modepayment" value="credit"> Crédit (Terme)</label>
                                <!-- ★ CORRECTION : ce choix ne décrit que la méthode de l'éventuel
                                     versement fait maintenant. Tant qu'il reste un solde dû, la
                                     facture est automatiquement enregistrée comme "Vente à Terme"
                                     (ModeofPayment='credit'), quel que soit le bouton sélectionné ici. -->
                                <div class="payment-method-note">
                                    <i class="icon-info-sign"></i> Ce choix concerne uniquement la méthode du
                                    <strong>versement fait maintenant</strong> (ex: espèces, chèque…).
                                    S'il reste un solde dû après ce versement, la facture sera automatiquement
                                    classée <strong>« Vente à Terme »</strong>, quel que soit le bouton coché ici.
                                </div>
                            </div>
                        </div>

                        <!-- Montant payé -->
                        <div class="control-group">
                            <label class="control-label">Montant Payé Maintenant :</label>
                            <div class="controls">
                                <input type="number" name="paid" id="paid_amount" step="any" value="0" class="span6" onchange="refreshSoldePreview()" />
                                <p style="font-size:12px;color:#666;">(Laissez 0 si rien n'est payé maintenant)</p>
                            </div>
                        </div>

                        <!-- Infos bancaires -->
                        <div id="bank-details" class="bank-details">
                            <div class="control-group">
                                <label class="control-label" id="reference-label">Numéro de Chèque :</label>
                                <div class="controls">
                                    <select name="bank_account" class="bank-account-select">
                                        <option value="">-- Sélectionner un compte --</option>
                                        <?php foreach ($bankAccounts as $account): ?>
                                            <option value="<?= $account['ID']; ?>">
                                                <?= htmlspecialchars($account['BankName']); ?> - <?= htmlspecialchars($account['AccountNumber']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <a href="manage_bankaccounts.php" class="bank-link"><i class="icon-plus"></i> Gérer les comptes</a>
                                </div>
                            </div>
                            <div class="control-group">
                                <label class="control-label" id="reference-label-2">Référence :</label>
                                <div class="controls">
                                    <input type="text" name="payment_reference" class="bank-reference-input" />
                                </div>
                            </div>
                        </div>

                        <!-- SMS -->
                        <div class="control-group">
                            <label class="control-label">Notification SMS :</label>
                            <div class="controls">
                                <div class="sms-option">
                                    <label><input type="checkbox" name="send_sms" value="1" checked> <i class="icon-comment"></i> Envoyer un SMS avec les détails d'échéance</label>
                                    <div class="help-text">Le client recevra un SMS avec les détails de sa commande et la date d'échéance.</div>
                                </div>
                            </div>
                        </div>

                        <div class="form-actions" style="text-align:center;">
                            <button class="btn btn-primary btn-large" type="submit" name="submit" id="submit_button" <?= $hasStockIssue ? 'disabled' : ''; ?>>
                                <i class="icon-ok"></i> 💳 Valider & Créer la Facture
                            </button>
                        </div>
                    </form>

                    <!-- Tableau du panier -->
                    <div class="widget-box">
                        <div class="widget-title">
                            <span class="icon"><i class="icon-th"></i></span>
                            <h5>Articles dans le Panier avec Échéances</h5>
                        </div>
                        <form method="post" action="dettecart.php" id="bulkUpdateForm">
                            <div class="widget-content nopadding">
                                <table class="table table-bordered" style="font-size:14px">
                                    <thead>
                                        <tr>
                                            <th>#</th><th>Nom du Produit</th><th>Qté</th><th>Stock</th>
                                            <th>Prix base</th><th>Prix appliqué</th><th>Total</th>
                                            <th>Échéance</th><th>Date d'échéance</th><th>Action</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                    <?php
                                    $ret = mysqli_query($con, "
                                        SELECT c.ID as cid, c.ProductQty, c.Price as cartPrice,
                                               c.TypeEcheance, c.NombreJours, c.DateEcheance,
                                               p.ProductName, p.Stock, p.Price as basePrice
                                        FROM tblcreditcart c
                                        LEFT JOIN tblproducts p ON p.ID = c.ProductId
                                        WHERE c.IsCheckOut = 0 AND c.AdminID = '$currentAdminID'
                                        ORDER BY c.ID ASC
                                    ");
                                    $cnt=1; $grandTotal=0; $num=mysqli_num_rows($ret);
                                    if ($num > 0) {
                                        while ($row = mysqli_fetch_assoc($ret)) {
                                            $pq    = floatval($row['ProductQty']);
                                            $ppu   = floatval($row['cartPrice']);
                                            $base  = floatval($row['basePrice']);
                                            $stock = floatval($row['Stock']);
                                            $lineTotal = $pq * $ppu;
                                            $grandTotal += $lineTotal;
                                            $stockIssue = ($stock <= 0 || $stock < $pq);
                                            $rowClass   = $stockIssue ? 'class="stock-error"' : '';
                                            $stockStatus= $stockIssue ? '<br><span class="label label-important">Attention</span>' : '';
                                            $prixModifie= ($base>0 && $ppu!=$base);
                                            $typeEcheanceLabels = ['immediat'=>'Immédiat','7_jours'=>'7 jours','15_jours'=>'15 jours','30_jours'=>'30 jours','60_jours'=>'60 jours','90_jours'=>'90 jours','personnalise'=>'Personnalisé'];
                                            $typeEcheanceLabel  = $typeEcheanceLabels[$row['TypeEcheance']] ?? 'Immédiat';
                                            if ($row['TypeEcheance']=='personnalise') $typeEcheanceLabel .= ' ('.$row['NombreJours'].' j)';
                                            $dateEcheance = $row['DateEcheance'] ? date('d/m/Y', strtotime($row['DateEcheance'])) : '—';
                                    ?>
                                            <tr <?= $rowClass; ?>>
                                                <td><?= $cnt++; ?></td>
                                                <td><?= htmlspecialchars($row['ProductName']).$stockStatus; ?></td>
                                                <td><input type="number" name="qty[<?= (int)$row['cid']; ?>]" min="0.5" step="0.5" max="<?= $stock; ?>" value="<?= $pq; ?>" class="inline-num"></td>
                                                <td><?= $stock; ?></td>
                                                <td><?= number_format($base,2); ?> GNF</td>
                                                <td <?= $prixModifie?'style="color:#f89406;font-weight:bold"':''; ?>>
                                                    <input type="number" step="any" name="price[<?= (int)$row['cid']; ?>]" value="<?= htmlspecialchars(number_format($ppu,2,'.','')); ?>" class="inline-num">
                                                    <?php if($prixModifie && $base>0){ $var=(($ppu/$base)-1)*100; $sym=$var>=0?'+':''; ?>
                                                        <br><small class="muted">(<?= $sym.number_format($var,1); ?>% vs base)</small>
                                                    <?php } ?>
                                                </td>
                                                <td><?= number_format($lineTotal,2); ?> GNF</td>
                                                <td><span class="echeance-badge"><?= $typeEcheanceLabel; ?></span></td>
                                                <td><span class="echeance-date"><?= $dateEcheance; ?></span></td>
                                                <td style="min-width:170px;text-align:center;">
                                                    <a href="dettecart.php?delid=<?= (int)$row['cid']; ?>"
                                                       class="btn btn-mini btn-danger"
                                                       onclick="return confirm('Voulez-vous vraiment supprimer cet article ?');">
                                                       <i class="icon-trash"></i> Supprimer
                                                    </a>
                                                </td>
                                            </tr>
                                    <?php }
                                        $netTotal = max(0, $grandTotal - ($discount ?? 0)); ?>
                                        <tr>
                                            <th colspan="6" style="text-align:right">Total Général</th>
                                            <th colspan="4" style="text-align:center"><?= number_format($grandTotal,2); ?></th>
                                        </tr>
                                        <tr>
                                            <th colspan="6" style="text-align:right">Remise <?= ($discountType=='percentage')?'('.$discountValue.'%)':''; ?></th>
                                            <th colspan="4" style="text-align:center"><?= number_format($discount,2); ?></th>
                                        </tr>
                                        <tr>
                                            <th colspan="6" style="text-align:right;color:green">Total Net</th>
                                            <th colspan="4" style="text-align:center;color:green"><?= number_format($netTotal,2); ?></th>
                                        </tr>
                                    <?php } else { ?>
                                        <tr><td colspan="10" style="color:red;text-align:center;">Aucun article dans le panier</td></tr>
                                    <?php } ?>
                                    </tbody>
                                </table>
                            </div>
                            <div class="text-right" style="padding:10px">
                                <button type="submit" name="update_all" class="btn btn-warning btn-large" <?= ($num>0?'':'disabled'); ?>>
                                    <i class="icon-refresh"></i> Mettre à jour tout le panier (<?= $num; ?> articles)
                                </button>
                            </div>
                        </form>
                    </div>
                    <!-- fin widget-box -->

                </div>
            </div>
            <!-- fin row-fluid -->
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
    var netTotal = <?php echo isset($netTotal) ? $netTotal : 0; ?>;
    var discount  = <?php echo isset($discount)  ? $discount  : 0; ?>;

    // =========================================================
    // Formatage nombre
    // =========================================================
    function fmtNum(n) {
        try { return Number(n).toLocaleString('fr-FR'); } catch(e) { return String(Math.round(n)).replace(/\B(?=(\d{3})+(?!\d))/g,' '); }
    }

    // =========================================================
    // Affichage panneau solde client
    // =========================================================
    function showSoldePanel(data) {
        if (!data || data.error) {
            document.getElementById('solde_client_body').innerHTML =
                '<div class="solde-error"><i class="icon-warning-sign"></i> ' + (data ? data.error : 'Erreur inconnue') + '</div>';
            return;
        }

        var paidNow   = parseFloat(document.getElementById('paid_amount').value) || 0;
        var dues      = data.total_dues;
        var advance   = data.advance_balance;
        var soldeNet  = data.solde_net;   // = dues - advance (positif => doit de l'argent)
        var limit     = data.credit_limit;
        var remaining = data.remaining_credit;

        // Après facturation : combien restera-t-il dû ?
        var factureNet     = netTotal;                        // montant de la facture en cours
        var advUsed        = Math.min(advance, Math.max(0, factureNet - paidNow));
        var newDetteFact   = Math.max(0, factureNet - paidNow - advUsed);
        var newAdvBalance  = advance - advUsed;
        var totalDuesApres = dues + newDetteFact;
        var soldeNetApres  = totalDuesApres - newAdvBalance;

        // Couleur solde actuel
        var soldeClass = soldeNet > 0 ? 'net-dette' : 'net-avance';
        var soldeTxt   = soldeNet > 0
            ? '⚠️ Doit ' + fmtNum(soldeNet) + ' GNF'
            : (soldeNet < 0 ? '✅ En avance de ' + fmtNum(Math.abs(soldeNet)) + ' GNF' : '✅ Soldé');

        // Barre crédit
        var barHtml = '';
        if (limit > 0) {
            var pct = Math.min(100, Math.round((dues / limit) * 100));
            var barColor = pct > 80 ? '#e74c3c' : pct > 60 ? '#f39c12' : '#27ae60';
            barHtml = '<div class="solde-card plafond">'
                    + '<div class="label-txt">Plafond crédit</div>'
                    + '<div class="value-txt">' + fmtNum(limit) + ' GNF</div>'
                    + '<div class="credit-bar-outer"><div class="credit-bar-inner" style="width:' + pct + '%;background:' + barColor + '"></div></div>'
                    + '<small style="color:#999;font-size:10px">' + pct + '% utilisé — reste ' + fmtNum(Math.max(0, remaining)) + ' GNF</small>'
                    + '</div>';
        }

        // Prévisualisation après facture
        var previewHtml = '';
        if (factureNet > 0) {
            var previewColor = soldeNetApres > 0 ? '#c0392b' : '#27ae60';
            var previewTxt   = soldeNetApres > 0
                ? 'Après facture : devra <strong>' + fmtNum(soldeNetApres) + ' GNF</strong>'
                : 'Après facture : solde avance restant <strong>' + fmtNum(Math.abs(soldeNetApres)) + ' GNF</strong>';
            if (advUsed > 0) previewTxt += ' <em style="color:#888;font-size:11px">(avance déduite : ' + fmtNum(advUsed) + ' GNF)</em>';
            previewHtml = '<div class="solde-footer" style="color:' + previewColor + '">'
                        + '<i class="icon-arrow-right"></i> ' + previewTxt
                        + '</div>';
        }

        var html = '<div class="solde-body">'
                 + '<div class="solde-card dette">'
                 + '  <div class="label-txt">Dette totale</div>'
                 + '  <div class="value-txt">' + fmtNum(dues) + ' GNF</div>'
                 + '</div>'
                 + '<div class="solde-card avance">'
                 + '  <div class="label-txt">Avance disponible</div>'
                 + '  <div class="value-txt">' + fmtNum(advance) + ' GNF</div>'
                 + '</div>'
                 + '<div class="solde-card ' + soldeClass + '">'
                 + '  <div class="label-txt">Solde net</div>'
                 + '  <div class="value-txt" style="font-size:13px">' + soldeTxt + '</div>'
                 + '</div>'
                 + barHtml
                 + '</div>'
                 + previewHtml;

        document.getElementById('solde_client_body').innerHTML = html;
    }

    // =========================================================
    // Charger le solde via AJAX
    // =========================================================
    var _lastCustomerId = null;

    function loadCustomerSolde(customerId) {
        if (!customerId) {
            document.getElementById('solde_client_panel').style.display = 'none';
            return;
        }
        _lastCustomerId = customerId;

        // Afficher nom & tél depuis le <option>
        var sel = document.getElementById('customer_select');
        var opt = sel.options[sel.selectedIndex];
        document.getElementById('solde_client_nom').textContent = opt.getAttribute('data-name') || '—';
        document.getElementById('solde_client_tel').textContent = opt.getAttribute('data-contact') || '—';

        // Panneau visible avec loader
        document.getElementById('solde_client_panel').style.display = 'block';
        document.getElementById('solde_client_body').innerHTML =
            '<div class="solde-loading"><i class="icon-spinner icon-spin"></i> Chargement du solde…</div>';

        var xhr = new XMLHttpRequest();
        xhr.open('POST', 'dettecart.php', true);
        xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
        xhr.onreadystatechange = function() {
            if (xhr.readyState === 4 && xhr.status === 200) {
                // Vérifier que c'est toujours le même client sélectionné
                if (_lastCustomerId != customerId) return;
                try {
                    var data = JSON.parse(xhr.responseText);
                    showSoldePanel(data);
                } catch(e) {
                    document.getElementById('solde_client_body').innerHTML =
                        '<div class="solde-error">Erreur de communication avec le serveur.</div>';
                }
            }
        };
        xhr.send('get_customer_balance=1&customer_master_id=' + encodeURIComponent(customerId));
    }

    // Rafraîchir la prévisualisation quand le montant payé change
    function refreshSoldePreview() {
        var sel = document.getElementById('customer_select');
        if (sel && sel.value) loadCustomerSolde(sel.value);
    }

    // =========================================================
    // Init
    // =========================================================
    document.addEventListener('DOMContentLoaded', function() {

        // Sélection client → charger solde
        var sel = document.getElementById('customer_select');
        if (sel) {
            sel.addEventListener('change', function() {
                loadCustomerSolde(this.value);
            });
            // Si déjà une valeur au chargement
            if (sel.value) loadCustomerSolde(sel.value);
        }

        // Échéances personnalisées
        document.querySelectorAll('.echeance-select').forEach(function(select) {
            var customInput = select.parentNode.querySelector('.jours-custom');
            function sync() { if(customInput) customInput.style.display = (select.value === 'personnalise') ? 'inline-block' : 'none'; }
            select.addEventListener('change', sync); sync();
        });

        // Infos bancaires
        var radios  = document.querySelectorAll('input[name="modepayment"]');
        var bankBox = document.getElementById('bank-details');
        var refLbl  = document.getElementById('reference-label');
        var refLbl2 = document.getElementById('reference-label-2');
        function toggleBank() {
            var checked = document.querySelector('input[name="modepayment"]:checked');
            var val = checked ? checked.value : 'cash';
            if (val === 'cheque' || val === 'virement') {
                bankBox.style.display = 'block';
                var t = (val === 'cheque') ? 'Numéro de Chèque :' : 'Référence de Virement :';
                refLbl.textContent = t; refLbl2.textContent = t;
            } else { bankBox.style.display = 'none'; }
        }
        radios.forEach(function(r) { r.addEventListener('change', toggleBank); }); toggleBank();

        // Validation formulaire
        var form = document.querySelector('form[name="submit"]');
        if (form) {
            form.addEventListener('submit', function(e) {
                var s = document.getElementById('customer_select');
                if (!s || !s.value) { alert('Veuillez sélectionner un client'); e.preventDefault(); return false; }
            });
        }

        // Date future interdite
        var dateInput = document.getElementById('invoice_date');
        if (dateInput) {
            dateInput.addEventListener('change', function() {
                var selected = new Date(this.value);
                var today    = new Date(); today.setHours(0,0,0,0);
                if (selected > today) { alert('⚠️ La date de facture ne peut pas être dans le futur.'); this.value = '<?php echo date('Y-m-d'); ?>'; }
            });
        }
    });
    </script>
</body>
</html>