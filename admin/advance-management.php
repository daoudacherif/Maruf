<?php
session_start();
error_reporting(0);
include('includes/dbconnection.php');
include_once('includes/sms_solde.php');

// Auth
if (strlen($_SESSION['imsaid'] == 0)) {
    header('location:logout.php');
    exit;
}
$currentAdminID = $_SESSION['imsaid'];

// Récupérer nom admin
$adminQuery = mysqli_query($con, "SELECT AdminName FROM tbladmin WHERE ID = '$currentAdminID'");
$adminData = mysqli_fetch_assoc($adminQuery);
$currentAdminName = $adminData['AdminName'] ?? 'Admin';

/* =========================
   FONCTIONS UTILITAIRES
   ========================= */
function formatCurrency($amount) {
    return number_format($amount, 0, ',', ' ') . ' GNF';
}

function getPaymentMethodBadge($method) {
    $badges = [
        'cash' => '<span class="label label-success">Espèces</span>',
        'virement' => '<span class="label label-info">Virement</span>',
        'cheque' => '<span class="label label-warning">Chèque</span>',
        'card' => '<span class="label label-primary">Carte</span>'
    ];
    return $badges[$method] ?? '<span class="label">' . htmlspecialchars($method) . '</span>';
}

function getAdvanceTypeBadge($type) {
    $badges = [
        'deposit' => '<span class="label label-success">Dépôt</span>',
        'usage' => '<span class="label label-info">Utilisation</span>',
        'refund' => '<span class="label label-warning">Remboursement</span>',
        'adjustment' => '<span class="label label-important">Ajustement</span>'
    ];
    return $badges[$type] ?? '<span class="label">' . htmlspecialchars($type) . '</span>';
}

function pm_requires_bank($method) {
    return in_array(strtolower(trim($method)), ['virement', 'cheque', 'chèque']);
}

/* =========================
   CALCUL DU SOLDE DE CAISSE
   Même logique que transact.php :
   Ventes du jour + paiements cash + dépôts avances cash
   − retraits manuels − retours − remboursements avances cash
   ========================= */
function getCurrentCashBalance($con) {

    // 1. Ventes régulières du jour (hors credit et hors advance)
    $rowSales = mysqli_fetch_assoc(mysqli_query($con, "
        SELECT COALESCE(SUM(cust.FinalAmount), 0) AS totalSales
        FROM tblcustomer cust
        WHERE cust.ModeofPayment != 'credit'
          AND cust.ModeofPayment != 'advance'
          AND EXISTS (
            SELECT 1 FROM tblcart c
            WHERE c.BillingId = cust.BillingNumber
              AND DATE(c.CartDate) = CURDATE()
              AND c.IsCheckOut = '1'
          )
    "));
    $todayRegularSales = floatval($rowSales['totalSales']);

    // 2. Paiements clients en ESPÈCES du jour (hors 'advance')
    $resPayMethods = mysqli_query($con, "
        SELECT TRIM(PaymentMethod) AS PaymentMethod, SUM(PaymentAmount) AS total
        FROM tblpayments
        WHERE DATE(PaymentDate) = CURDATE()
          AND PaymentMethod != 'advance'
        GROUP BY TRIM(PaymentMethod)
    ");
    $cashPayments = 0.0;
    while ($row = mysqli_fetch_assoc($resPayMethods)) {
        if (strcasecmp(trim($row['PaymentMethod']), 'Cash') === 0) {
            $cashPayments = floatval($row['total']);
        }
    }

    // 3. Avances clients du jour en ESPÈCES uniquement
    $rowAdv = mysqli_fetch_assoc(mysqli_query($con, "
        SELECT
            COALESCE(SUM(CASE WHEN AdvanceType='deposit' THEN Amount       ELSE 0 END), 0) AS totalDeposits,
            COALESCE(SUM(CASE WHEN AdvanceType='refund'  THEN ABS(Amount)  ELSE 0 END), 0) AS totalRefunds
        FROM tbl_customer_advances
        WHERE DATE(ProcessedDate) = CURDATE()
          AND Status = 'active'
          AND LOWER(TRIM(PaymentMethod)) = 'cash'
    "));
    $advDeposits = floatval($rowAdv['totalDeposits']);
    $advRefunds  = floatval($rowAdv['totalRefunds']);

    // 4. Dépôts et retraits manuels du jour (tblcashtransactions)
    $rowManual = mysqli_fetch_assoc(mysqli_query($con, "
        SELECT
            COALESCE(SUM(CASE WHEN TransType='IN'  THEN Amount ELSE 0 END), 0) AS deposits,
            COALESCE(SUM(CASE WHEN TransType='OUT' THEN Amount ELSE 0 END), 0) AS withdrawals
        FROM tblcashtransactions
        WHERE DATE(TransDate) = CURDATE()
    "));
    $todayDeposits    = floatval($rowManual['deposits']);
    $todayWithdrawals = floatval($rowManual['withdrawals']);

    // 5. Retours du jour
    $rowReturns = mysqli_fetch_assoc(mysqli_query($con, "
        SELECT COALESCE(SUM(
            CASE
                WHEN r.ReturnPrice IS NOT NULL AND r.ReturnPrice > 0 THEN r.ReturnPrice
                ELSE r.Quantity * COALESCE(
                    (SELECT c.Price FROM tblcart c
                     WHERE c.BillingId = r.BillingNumber AND c.ProductId = r.ProductID
                     ORDER BY c.ID DESC LIMIT 1),
                    (SELECT cc.Price FROM tblcreditcart cc
                     WHERE cc.BillingId = r.BillingNumber AND cc.ProductId = r.ProductID
                     ORDER BY cc.ID DESC LIMIT 1),
                    (SELECT p2.Price FROM tblproducts p2 WHERE p2.ID = r.ProductID)
                )
            END
        ), 0) AS totalReturns
        FROM tblreturns r
        WHERE DATE(r.ReturnDate) = CURDATE()
          AND NOT EXISTS (SELECT 1 FROM tbl_customer_advances ra WHERE ra.PaymentMethod = 'retour' AND ra.Status = 'active' AND ra.RelatedInvoice = r.BillingNumber COLLATE utf8mb4_unicode_ci AND CONCAT('-', SUBSTRING(ra.ReferenceNumber, 5), '-') LIKE CONCAT('%-', r.ID, '-%')) -- retour mis en avance : pas de sortie de caisse
    "));
    $todayReturns = floatval($rowReturns['totalReturns']);

    // Formule identique à transact.php
    return $todayDeposits + $todayRegularSales + $cashPayments + $advDeposits
         - ($todayWithdrawals + $todayReturns + $advRefunds);
}

/* =========================
   Enregistrer une transaction de caisse
   BalanceAfter = solde des lignes manuelles du jour uniquement
   NB : n'est plus appelée pour les dépôts/remboursements d'avances,
   car ceux-ci sont déjà comptés via tbl_customer_advances
   dans getCurrentCashBalance() (évite le double comptage).
   ========================= */
function recordCashTransaction($con, $transType, $amount, $comments) {
    $rowBal = mysqli_fetch_assoc(mysqli_query($con, "
        SELECT COALESCE(SUM(CASE WHEN TransType='IN' THEN Amount ELSE -Amount END), 0) AS bal
        FROM tblcashtransactions
        WHERE DATE(TransDate) = CURDATE()
    "));
    $currentManualBalance = floatval($rowBal['bal']);
    $newBalance = ($transType === 'IN')
        ? $currentManualBalance + $amount
        : $currentManualBalance - $amount;

    $transDate = date('Y-m-d H:i:s');
    $comments  = mysqli_real_escape_string($con, $comments);
    return mysqli_query($con,
        "INSERT INTO tblcashtransactions (TransDate, TransType, Amount, BalanceAfter, Comments)
         VALUES ('$transDate', '$transType', '$amount', '$newBalance', '$comments')"
    );
}

/* =========================
   Recalculer le solde d'avance client
   ========================= */
function recalculateCustomerAdvanceBalance($con, $customerMasterId) {
    $customerMasterId = intval($customerMasterId);
    $result = mysqli_query($con, "
        SELECT COALESCE(SUM(
            CASE
                WHEN AdvanceType = 'deposit'                    THEN Amount
                WHEN AdvanceType IN ('usage', 'refund')         THEN Amount
                WHEN AdvanceType = 'adjustment'                 THEN Amount
                ELSE 0
            END
        ), 0) as calculated_balance
        FROM tbl_customer_advances
        WHERE CustomerMasterID = $customerMasterId AND Status = 'active'
    ");
    if (!$result) return false;
    $row = mysqli_fetch_assoc($result);
    return mysqli_query($con,
        "UPDATE tblcustomer_master SET AdvanceBalance = " . floatval($row['calculated_balance']) . " WHERE id = $customerMasterId"
    );
}

/* =========================
   TRAITEMENT DES ACTIONS
   ========================= */

// ── Dépôt d'avance ──────────────────────────────────────────
if (isset($_POST['deposit_advance'])) {
    $customerMasterId = intval($_POST['customer_master_id']);
    $amount           = max(0, floatval($_POST['amount']));
    $paymentMethod    = mysqli_real_escape_string($con, $_POST['payment_method']);
    $comments         = mysqli_real_escape_string($con, $_POST['comments']);
    $bankAccountId    = null;
    $referenceNumber  = null;

    if ($customerMasterId <= 0 || $amount <= 0) {
        echo "<script>alert('Données invalides.'); window.location.href='advance-management.php';</script>"; exit;
    }
    $customerCheck = mysqli_query($con,
        "SELECT CustomerName, AdvanceBalance FROM tblcustomer_master WHERE id = '$customerMasterId' AND Status = 'active'"
    );
    if (!$customerCheck || mysqli_num_rows($customerCheck) == 0) {
        echo "<script>alert('Client introuvable.'); window.location.href='advance-management.php';</script>"; exit;
    }
    $customerData   = mysqli_fetch_assoc($customerCheck);
    $customerName   = $customerData['CustomerName'];
    $currentBalance = floatval($customerData['AdvanceBalance']);

    if (pm_requires_bank($paymentMethod)) {
        $bankAccountId   = intval($_POST['bank_account'] ?? 0);
        $referenceNumber = mysqli_real_escape_string($con, $_POST['reference_number'] ?? '');
        if ($bankAccountId <= 0 || empty($referenceNumber)) {
            echo "<script>alert('Compte bancaire et référence requis.'); window.location.href='advance-management.php';</script>"; exit;
        }
    }

    mysqli_begin_transaction($con);
    try {
        $balanceAfter = $currentBalance + $amount;
        if (!mysqli_query($con,
            "INSERT INTO tbl_customer_advances
             (CustomerMasterID, AdvanceType, Amount, BalanceAfter, PaymentMethod, BankAccountID, ReferenceNumber, Comments, ProcessedBy)
             VALUES ('$customerMasterId', 'deposit', '$amount', '$balanceAfter', '$paymentMethod',
             " . ($bankAccountId   ? "'$bankAccountId'"   : "NULL") . ",
             " . ($referenceNumber ? "'$referenceNumber'" : "NULL") . ",
             '$comments', '$currentAdminID')"
        )) throw new Exception('Erreur insertion avance: ' . mysqli_error($con));
        $newAdvanceRowId = mysqli_insert_id($con);

        if (!recalculateCustomerAdvanceBalance($con, $customerMasterId))
            throw new Exception('Erreur mise à jour solde client: ' . mysqli_error($con));

        // ✅ CORRECTIF : plus d'écriture dans tblcashtransactions pour les dépôts cash.
        // Le dépôt est déjà pris en compte dans le solde de caisse via
        // tbl_customer_advances (AdvanceType='deposit', PaymentMethod='cash').

        if ($bankAccountId) {
            if (!mysqli_query($con, "UPDATE tblbankaccounts SET CurrentBalance = CurrentBalance + $amount WHERE ID = '$bankAccountId'"))
                throw new Exception('Erreur mise à jour compte bancaire: ' . mysqli_error($con));
        }
        mysqli_commit($con);
        sms_solde_client($con, 'depot_avance', $amount, '', $customerMasterId, '', 'adv_deposit_' . $newAdvanceRowId);
        echo "<script>alert('Dépôt de " . formatCurrency($amount) . " enregistré.\\nNouveau solde: " . formatCurrency($balanceAfter) . "'); window.location.href='advance-management.php';</script>";
        exit;
    } catch (Exception $e) {
        mysqli_rollback($con);
        echo "<script>alert('Erreur: " . addslashes($e->getMessage()) . "'); window.location.href='advance-management.php';</script>"; exit;
    }
}

// ── Remboursement d'avance ──────────────────────────────────
if (isset($_POST['refund_advance'])) {
    $customerMasterId = intval($_POST['customer_master_id']);
    $amount           = max(0, floatval($_POST['amount']));
    $paymentMethod    = mysqli_real_escape_string($con, $_POST['payment_method']);
    $comments         = mysqli_real_escape_string($con, $_POST['comments']);
    $bankAccountId    = pm_requires_bank($paymentMethod) ? intval($_POST['bank_account'] ?? 0)                               : null;
    $referenceNumber  = pm_requires_bank($paymentMethod) ? mysqli_real_escape_string($con, $_POST['reference_number'] ?? '') : null;

    $balanceQuery   = mysqli_query($con, "SELECT AdvanceBalance, CustomerName FROM tblcustomer_master WHERE id = '$customerMasterId'");
    $customerData   = mysqli_fetch_assoc($balanceQuery);
    $currentBalance = floatval($customerData['AdvanceBalance']);
    $customerName   = $customerData['CustomerName'];

    if ($amount > $currentBalance) {
        echo "<script>alert('Montant supérieur au solde d\\'avance disponible (" . formatCurrency($currentBalance) . ").'); window.location.href='advance-management.php';</script>"; exit;
    }

    // ✅ Vérification caisse avec la même formule que transact.php
    if (strtolower(trim($paymentMethod)) === 'cash') {
        $cashBalance = getCurrentCashBalance($con);
        if ($amount > $cashBalance) {
            echo "<script>alert('Solde de caisse insuffisant.\\nSolde disponible aujourd\\'hui : " . formatCurrency($cashBalance) . "'); window.location.href='advance-management.php';</script>"; exit;
        }
    }

    mysqli_begin_transaction($con);
    try {
        $balanceAfter = $currentBalance - $amount;
        if (!mysqli_query($con,
            "INSERT INTO tbl_customer_advances
             (CustomerMasterID, AdvanceType, Amount, BalanceAfter, PaymentMethod, BankAccountID, ReferenceNumber, Comments, ProcessedBy)
             VALUES ('$customerMasterId', 'refund', '-$amount', '$balanceAfter', '$paymentMethod',
             " . ($bankAccountId   ? "'$bankAccountId'"   : "NULL") . ",
             " . ($referenceNumber ? "'$referenceNumber'" : "NULL") . ",
             '$comments', '$currentAdminID')"
        )) throw new Exception('Erreur insertion remboursement: ' . mysqli_error($con));
        $newAdvanceRowId = mysqli_insert_id($con);

        if (!recalculateCustomerAdvanceBalance($con, $customerMasterId))
            throw new Exception('Erreur mise à jour solde client: ' . mysqli_error($con));

        // ✅ CORRECTIF : plus d'écriture dans tblcashtransactions pour les remboursements cash.
        // Le remboursement est déjà déduit du solde de caisse via
        // tbl_customer_advances (AdvanceType='refund', PaymentMethod='cash').
        // Avant, il était déduit deux fois (avance + ligne OUT en caisse).

        if ($bankAccountId) {
            if (!mysqli_query($con, "UPDATE tblbankaccounts SET CurrentBalance = CurrentBalance - $amount WHERE ID = '$bankAccountId'"))
                throw new Exception('Erreur mise à jour compte bancaire: ' . mysqli_error($con));
        }
        mysqli_commit($con);
        sms_solde_client($con, 'remboursement_avance', $amount, '', $customerMasterId, '', 'adv_refund_' . $newAdvanceRowId);
        echo "<script>alert('Remboursement de " . formatCurrency($amount) . " effectué.\\nNouveau solde: " . formatCurrency($balanceAfter) . "'); window.location.href='advance-management.php';</script>";
        exit;
    } catch (Exception $e) {
        mysqli_rollback($con);
        echo "<script>alert('Erreur: " . addslashes($e->getMessage()) . "'); window.location.href='advance-management.php';</script>"; exit;
    }
}

/* =========================
   RÉCUPÉRATION DES DONNÉES
   ========================= */

$searchTerm = isset($_GET['search']) ? mysqli_real_escape_string($con, trim($_GET['search'])) : '';
$filterType = isset($_GET['filter']) ? $_GET['filter'] : 'all';

// ✅ Solde caisse = même calcul que transact.php
$currentCashBalance = getCurrentCashBalance($con);

// Statistiques globales
$stats = mysqli_fetch_assoc(mysqli_query($con, "
    SELECT
        COUNT(DISTINCT cm.id) as total_customers_with_advances,
        COALESCE(SUM(cm.AdvanceBalance), 0) as total_advance_balance,
        COALESCE(SUM(CASE WHEN ca.AdvanceType = 'deposit' THEN ca.Amount ELSE 0 END), 0) as total_deposits,
        COALESCE(SUM(CASE WHEN ca.AdvanceType = 'usage'   THEN ABS(ca.Amount) ELSE 0 END), 0) as total_usage,
        COALESCE(SUM(CASE WHEN ca.AdvanceType = 'refund'  THEN ABS(ca.Amount) ELSE 0 END), 0) as total_refunds,
        COUNT(CASE WHEN DATE(ca.ProcessedDate) = CURDATE() THEN 1 END) as transactions_today
    FROM tblcustomer_master cm
    LEFT JOIN tbl_customer_advances ca ON cm.id = ca.CustomerMasterID AND ca.Status = 'active'
    WHERE cm.Status = 'active' AND cm.AdvanceBalance > 0
"));

// Liste des clients
$customersQuery = "
    SELECT cm.id as CustomerID, cm.CustomerName, cm.CustomerContact, cm.AdvanceBalance,
        COALESCE(SUM(CASE WHEN ca.AdvanceType = 'deposit' THEN ca.Amount ELSE 0 END), 0) as TotalDeposits,
        COALESCE(SUM(CASE WHEN ca.AdvanceType = 'usage'   THEN ABS(ca.Amount) ELSE 0 END), 0) as TotalUsage,
        COALESCE(SUM(CASE WHEN ca.AdvanceType = 'refund'  THEN ABS(ca.Amount) ELSE 0 END), 0) as TotalRefunds,
        COUNT(ca.ID) as TotalTransactions,
        MAX(ca.ProcessedDate) as LastAdvanceDate
    FROM tblcustomer_master cm
    LEFT JOIN tbl_customer_advances ca ON cm.id = ca.CustomerMasterID AND ca.Status = 'active'
    WHERE cm.Status = 'active'";
if ($filterType == 'with_balance')  $customersQuery .= " AND cm.AdvanceBalance > 0";
elseif ($filterType == 'no_balance') $customersQuery .= " AND cm.AdvanceBalance = 0";
if (!empty($searchTerm)) $customersQuery .= " AND (cm.CustomerName LIKE '%$searchTerm%' OR cm.CustomerContact LIKE '%$searchTerm%')";
$customersQuery .= " GROUP BY cm.id, cm.CustomerName, cm.CustomerContact, cm.AdvanceBalance ORDER BY cm.AdvanceBalance DESC, cm.CustomerName ASC";

$customersWithAdvances = [];
$r = mysqli_query($con, $customersQuery);
if ($r) while ($row = mysqli_fetch_assoc($r)) $customersWithAdvances[] = $row;

// Tous les clients actifs
$allCustomers = [];
$r = mysqli_query($con, "SELECT id, CustomerName, CustomerContact, AdvanceBalance FROM tblcustomer_master WHERE Status = 'active' ORDER BY CustomerName");
if ($r) while ($row = mysqli_fetch_assoc($r)) $allCustomers[] = $row;

// Comptes bancaires
$bankAccounts = [];
$r = mysqli_query($con, "SELECT ID, BankName, AccountNumber FROM tblbankaccounts WHERE Status = 'active' ORDER BY BankName");
if ($r) while ($row = mysqli_fetch_assoc($r)) $bankAccounts[] = $row;

// Dernières transactions
$recentTransactions = [];
$r = mysqli_query($con, "
    SELECT ca.*, cm.CustomerName, cm.CustomerContact, a.AdminName
    FROM tbl_customer_advances ca
    JOIN tblcustomer_master cm ON ca.CustomerMasterID = cm.id
    JOIN tbladmin a ON ca.ProcessedBy = a.ID
    WHERE ca.Status = 'active'
    ORDER BY ca.ProcessedDate DESC LIMIT 20
");
if ($r) while ($row = mysqli_fetch_assoc($r)) $recentTransactions[] = $row;

// Historique client sélectionné
$selectedCustomerId = isset($_GET['customer_id']) ? intval($_GET['customer_id']) : 0;
$customerHistory = [];
$customerInfo    = null;
if ($selectedCustomerId > 0) {
    $customerInfo = mysqli_fetch_assoc(mysqli_query($con,
        "SELECT CustomerName, CustomerContact, AdvanceBalance FROM tblcustomer_master WHERE id = '$selectedCustomerId'"
    ));
    $r = mysqli_query($con, "
        SELECT ca.*, a.AdminName FROM tbl_customer_advances ca
        JOIN tbladmin a ON ca.ProcessedBy = a.ID
        WHERE ca.CustomerMasterID = '$selectedCustomerId' AND ca.Status = 'active'
        ORDER BY ca.ProcessedDate DESC
    ");
    if ($r) while ($row = mysqli_fetch_assoc($r)) $customerHistory[] = $row;
}

$customersForRefund = array_filter($allCustomers, fn($c) => $c['AdvanceBalance'] > 0);
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <title>Gestion des Avances Clients</title>
    <?php include_once('includes/cs.php'); ?>
    <?php include_once('includes/responsive.php'); ?>
    <style>
        .advance-summary{background:#f8f9fa;border:1px solid #dee2e6;border-radius:5px;padding:15px;margin-bottom:20px}
        .advance-card{background:#fff;border:1px solid #ddd;border-radius:5px;padding:15px;margin-bottom:15px;box-shadow:0 2px 4px rgba(0,0,0,.1)}
        .balance-positive{color:#28a745;font-weight:bold}
        .balance-zero{color:#6c757d}
        .balance-negative{color:#dc3545;font-weight:bold}
        .bank-details{background:#f0f7ff;border:1px solid #c2e0ff;border-radius:4px;padding:15px;margin:15px 0;display:none}
        .form-section{background:#fff;border:1px solid #ddd;border-radius:5px;padding:20px;margin-bottom:20px}
        .stats-box{text-align:center;padding:15px;border-radius:5px;margin-bottom:15px}
        .stats-deposits{background:#d4edda;border:1px solid #c3e6cb}
        .stats-usage{background:#d1ecf1;border:1px solid #bee5eb}
        .stats-refunds{background:#fff3cd;border:1px solid #ffeaa7}
        .stats-cash{background:#e8f4fd;border:1px solid #b8ddf5}
        .cash-balance-warning{background:#fff3cd;border:1px solid #ffeaa7;border-radius:4px;padding:10px;margin:10px 0;font-weight:bold}
        .search-filter-box{background:#fff;border:1px solid #ddd;border-radius:5px;padding:15px;margin-bottom:20px}
        .filter-btn{margin-right:5px}
        .no-data-message{text-align:center;padding:30px;color:#666;font-style:italic}
        .customer-row:hover{background-color:#f5f5f5}
        .amount-positive{color:#28a745;font-weight:bold}
        .amount-negative{color:#dc3545;font-weight:bold}
        .cash-info-box{background:#e8f4fd;border:1px solid #b8ddf5;border-radius:4px;padding:8px 12px;margin:8px 0;font-size:12px}
    </style>
</head>
<body>
<?php include_once('includes/header.php'); ?>
<?php include_once('includes/sidebar.php'); ?>

<div id="content">
    <div id="content-header">
        <div id="breadcrumb">
            <a href="dashboard.php" class="tip-bottom"><i class="icon-home"></i> Accueil</a>
            <a href="advance-management.php" class="current">Gestion des Avances Clients</a>
        </div>
        <h1>Gestion des Avances Clients</h1>
        <?php if (count($customersWithAdvances) == 0 && count($allCustomers) > 0): ?>
            <div style="background:#fff3cd;border:1px solid #ffc107;padding:10px;margin:10px 0;border-radius:4px;font-size:12px;">
                <strong>⚠️ Aucun résultat ?</strong>
                <a href="diagnostic_avances.php" style="color:#007bff;text-decoration:underline;">Diagnostic</a> |
                <a href="recalculate_balances.php" style="color:#007bff;text-decoration:underline;">Recalculer les soldes</a>
            </div>
        <?php endif; ?>
    </div>

    <div class="container-fluid"><hr>

        <!-- Tableau de bord -->
        <div class="row-fluid"><div class="span12">
            <div class="advance-summary">
                <h4><i class="icon-info-sign"></i> Tableau de Bord des Avances</h4>
                <div class="row-fluid">
                    <div class="span3"><div class="stats-box stats-deposits">
                        <h5>Clients avec Avances</h5><h3><?php echo $stats['total_customers_with_advances']; ?></h3>
                        <small>Solde &gt; 0</small>
                    </div></div>
                    <div class="span3"><div class="stats-box stats-usage">
                        <h5>Total Avances Actives</h5><h3><?php echo formatCurrency($stats['total_advance_balance']); ?></h3>
                        <small>Solde total disponible</small>
                    </div></div>
                    <div class="span3"><div class="stats-box stats-deposits">
                        <h5>Total Dépôts</h5><h3 class="amount-positive"><?php echo formatCurrency($stats['total_deposits']); ?></h3>
                        <small>Tous les dépôts</small>
                    </div></div>
                    <div class="span3"><div class="stats-box stats-refunds">
                        <h5>Total Remboursements</h5><h3 class="amount-negative"><?php echo formatCurrency($stats['total_refunds']); ?></h3>
                        <small>Tous les remboursements</small>
                    </div></div>
                </div>
                <div class="row-fluid">
                    <div class="span6"><div class="stats-box stats-cash">
                        <h5>💰 Solde Caisse du Jour</h5>
                        <h3 class="<?php echo $currentCashBalance < 0 ? 'balance-negative' : 'balance-positive'; ?>">
                            <?php echo formatCurrency($currentCashBalance); ?>
                        </h3>
                        <small>Ventes + paiements cash + avances dépôts − retraits − retours − remboursements avances</small>
                    </div></div>
                    <div class="span6"><div class="stats-box stats-usage">
                        <h5>Transactions Aujourd'hui</h5>
                        <h3><?php echo $stats['transactions_today']; ?></h3>
                        <small>Opérations du jour</small>
                    </div></div>
                </div>
                <div class="row-fluid"><div class="span12">
                    <p><strong>Géré par :</strong> <?php echo htmlspecialchars($currentAdminName); ?> &nbsp;|&nbsp;
                       <strong>Date :</strong> <?php echo date('d/m/Y H:i'); ?></p>
                    <?php if ($currentCashBalance < 100000): ?>
                        <div class="cash-balance-warning">
                            <i class="icon-warning-sign"></i> Solde de caisse faible (<?php echo formatCurrency($currentCashBalance); ?>)
                        </div>
                    <?php endif; ?>
                </div></div>
            </div>
        </div></div>

        <!-- Formulaires -->
        <div class="row-fluid">

            <!-- Dépôt d'avance -->
            <div class="span6"><div class="form-section">
                <h4><i class="icon-plus"></i> Dépôt d'Avance</h4>
                <form method="post" class="form-horizontal">
                    <div class="control-group">
                        <label class="control-label">Client :</label>
                        <div class="controls">
                            <select name="customer_master_id" class="span11" required>
                                <option value="">-- Sélectionner un client --</option>
                                <?php foreach ($allCustomers as $c): ?>
                                    <option value="<?php echo $c['id']; ?>">
                                        <?php echo htmlspecialchars($c['CustomerName']) . ' (' . $c['CustomerContact'] . ')'; ?>
                                        - Solde: <?php echo formatCurrency($c['AdvanceBalance']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="control-group">
                        <label class="control-label">Montant :</label>
                        <div class="controls">
                            <input type="number" name="amount" step="any" min="0.01" class="span11" required placeholder="Montant en GNF">
                        </div>
                    </div>
                    <div class="control-group">
                        <label class="control-label">Mode de paiement :</label>
                        <div class="controls">
                            <select name="payment_method" class="span11 payment-method-select" required>
                                <option value="cash">Espèces</option>
                                <option value="virement">Virement</option>
                                <option value="cheque">Chèque</option>
                                <option value="card">Carte</option>
                            </select>
                        </div>
                    </div>
                    <div class="bank-details">
                        <div class="control-group">
                            <label class="control-label">Compte bancaire :</label>
                            <div class="controls">
                                <select name="bank_account" class="span11">
                                    <option value="">-- Sélectionner --</option>
                                    <?php foreach ($bankAccounts as $acc): ?>
                                        <option value="<?php echo $acc['ID']; ?>">
                                            <?php echo htmlspecialchars($acc['BankName']) . ' - ' . htmlspecialchars($acc['AccountNumber']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <div class="control-group">
                            <label class="control-label">Référence :</label>
                            <div class="controls">
                                <input type="text" name="reference_number" class="span11" placeholder="N° chèque ou référence virement">
                            </div>
                        </div>
                    </div>
                    <div class="control-group">
                        <label class="control-label">Commentaires :</label>
                        <div class="controls">
                            <textarea name="comments" class="span11" rows="3" placeholder="Commentaires optionnels"></textarea>
                        </div>
                    </div>
                    <div class="form-actions">
                        <button type="submit" name="deposit_advance" class="btn btn-success">
                            <i class="icon-plus"></i> Enregistrer le Dépôt
                        </button>
                        <span class="help-block"><small><i class="icon-info-sign"></i> Les dépôts en espèces sont ajoutés automatiquement à la caisse</small></span>
                    </div>
                </form>
            </div></div>

            <!-- Remboursement d'avance -->
            <div class="span6"><div class="form-section">
                <h4><i class="icon-minus"></i> Remboursement d'Avance</h4>

                <!-- ✅ Solde caisse affiché avant de saisir -->
                <div class="cash-info-box">
                    <i class="icon-info-sign"></i> <strong>Solde caisse disponible aujourd'hui :</strong>
                    <span class="<?php echo $currentCashBalance > 0 ? 'balance-positive' : 'balance-negative'; ?>">
                        <?php echo formatCurrency($currentCashBalance); ?>
                    </span><br>
                    <span style="color:#888;font-size:11px;">(Ventes + paiements cash + dépôts avances − retraits − retours − remboursements avances)</span>
                </div>

                <form method="post" class="form-horizontal">
                    <div class="control-group">
                        <label class="control-label">Client :</label>
                        <div class="controls">
                            <select name="customer_master_id" class="span11 customer-balance-select" required>
                                <option value="">-- Sélectionner un client --</option>
                                <?php if (empty($customersForRefund)): ?>
                                    <option value="" disabled>Aucun client avec solde disponible</option>
                                <?php else: ?>
                                    <?php foreach ($customersForRefund as $c): ?>
                                        <option value="<?php echo $c['id']; ?>" data-balance="<?php echo $c['AdvanceBalance']; ?>">
                                            <?php echo htmlspecialchars($c['CustomerName']) . ' (' . $c['CustomerContact'] . ')'; ?>
                                            - Solde: <?php echo formatCurrency($c['AdvanceBalance']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </select>
                            <div id="balance-info" class="help-block" style="display:none;">
                                Solde avance : <span id="available-balance" class="balance-positive">0 GNF</span>
                            </div>
                        </div>
                    </div>
                    <div class="control-group">
                        <label class="control-label">Montant :</label>
                        <div class="controls">
                            <input type="number" name="amount" step="any" min="0.01" class="span11" id="refund-amount" required placeholder="Montant à rembourser">
                        </div>
                    </div>
                    <div class="control-group">
                        <label class="control-label">Mode de paiement :</label>
                        <div class="controls">
                            <select name="payment_method" class="span11 payment-method-select refund-payment-method" required>
                                <option value="cash">Espèces</option>
                                <option value="virement">Virement</option>
                                <option value="cheque">Chèque</option>
                            </select>
                            <div id="cash-warning" class="help-block" style="display:none; color:#555;">
                                <i class="icon-info-sign"></i> Solde caisse :
                                <strong class="<?php echo $currentCashBalance > 0 ? 'balance-positive' : 'balance-negative'; ?>">
                                    <?php echo formatCurrency($currentCashBalance); ?>
                                </strong>
                            </div>
                        </div>
                    </div>
                    <div class="bank-details">
                        <div class="control-group">
                            <label class="control-label">Compte bancaire :</label>
                            <div class="controls">
                                <select name="bank_account" class="span11">
                                    <option value="">-- Sélectionner --</option>
                                    <?php foreach ($bankAccounts as $acc): ?>
                                        <option value="<?php echo $acc['ID']; ?>">
                                            <?php echo htmlspecialchars($acc['BankName']) . ' - ' . htmlspecialchars($acc['AccountNumber']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <div class="control-group">
                            <label class="control-label">Référence :</label>
                            <div class="controls">
                                <input type="text" name="reference_number" class="span11" placeholder="Référence virement ou chèque">
                            </div>
                        </div>
                    </div>
                    <div class="control-group">
                        <label class="control-label">Commentaires :</label>
                        <div class="controls">
                            <textarea name="comments" class="span11" rows="3" placeholder="Raison du remboursement"></textarea>
                        </div>
                    </div>
                    <div class="form-actions">
                        <button type="submit" name="refund_advance" class="btn btn-warning" <?php echo empty($customersForRefund) ? 'disabled' : ''; ?>>
                            <i class="icon-minus"></i> Effectuer le Remboursement
                        </button>
                        <span class="help-block"><small><i class="icon-info-sign"></i> Les remboursements en espèces sont déduits de la caisse</small></span>
                    </div>
                </form>
            </div></div>
        </div>

        <!-- Recherche et filtres -->
        <div class="row-fluid"><div class="span12">
            <div class="search-filter-box">
                <form method="get" class="form-inline">
                    <div class="row-fluid">
                        <div class="span6">
                            <input type="text" name="search" class="span10"
                                   placeholder="Rechercher par nom ou téléphone..."
                                   value="<?php echo htmlspecialchars($searchTerm); ?>">
                            <button type="submit" class="btn btn-primary"><i class="icon-search"></i> Rechercher</button>
                        </div>
                        <div class="span6" style="text-align:right;">
                            <div class="btn-group">
                                <a href="?filter=all<?php echo !empty($searchTerm) ? '&search='.urlencode($searchTerm) : ''; ?>"
                                   class="btn filter-btn <?php echo $filterType=='all' ? 'btn-primary' : ''; ?>">
                                    <i class="icon-th-list"></i> Tous (<?php echo count($allCustomers); ?>)
                                </a>
                                <a href="?filter=with_balance<?php echo !empty($searchTerm) ? '&search='.urlencode($searchTerm) : ''; ?>"
                                   class="btn filter-btn <?php echo $filterType=='with_balance' ? 'btn-success' : ''; ?>">
                                    <i class="icon-ok"></i> Avec Solde
                                </a>
                                <a href="?filter=no_balance<?php echo !empty($searchTerm) ? '&search='.urlencode($searchTerm) : ''; ?>"
                                   class="btn filter-btn <?php echo $filterType=='no_balance' ? 'btn-inverse' : ''; ?>">
                                    <i class="icon-ban-circle"></i> Sans Solde
                                </a>
                            </div>
                            <?php if (!empty($searchTerm) || $filterType != 'all'): ?>
                                <a href="advance-management.php" class="btn btn-warning">
                                    <i class="icon-refresh"></i> Réinitialiser
                                </a>
                            <?php endif; ?>
                        </div>
                    </div>
                </form>
            </div>
        </div></div>

        <!-- Liste des clients -->
        <div class="row-fluid"><div class="span12">
            <div class="widget-box">
                <div class="widget-title">
                    <span class="icon"><i class="icon-list"></i></span>
                    <h5>
                        <?php
                        if ($filterType=='with_balance')     echo 'Clients avec Avances Disponibles';
                        elseif ($filterType=='no_balance')   echo 'Clients sans Avance';
                        else                                 echo 'Tous les Clients';
                        ?>
                        (<?php echo count($customersWithAdvances); ?> résultat<?php echo count($customersWithAdvances)>1?'s':''; ?>)
                    </h5>
                </div>
                <div class="widget-content nopadding">
                    <table class="table table-bordered table-striped">
                        <thead><tr>
                            <th>#</th><th>Client</th><th>Contact</th>
                            <th>Solde Avance</th><th>Total Dépôts</th><th>Total Utilisé</th>
                            <th>Total Remboursé</th><th>Nb Trans.</th><th>Dernier Mouvement</th><th>Actions</th>
                        </tr></thead>
                        <tbody>
                            <?php if (empty($customersWithAdvances)): ?>
                                <tr><td colspan="10"><div class="no-data-message">
                                    <i class="icon-info-sign"></i>
                                    <?php
                                    if (!empty($searchTerm))            echo "Aucun client trouvé pour '<strong>".htmlspecialchars($searchTerm)."</strong>'";
                                    elseif ($filterType=='with_balance') echo "Aucun client n'a d'avance disponible.";
                                    elseif ($filterType=='no_balance')   echo "Aucun client sans avance trouvé.";
                                    else                                  echo "Aucun client actif trouvé.";
                                    ?>
                                </div></td></tr>
                            <?php else: ?>
                                <?php $cnt=1; foreach ($customersWithAdvances as $c): ?>
                                    <tr class="customer-row">
                                        <td><?php echo $cnt++; ?></td>
                                        <td><strong><?php echo htmlspecialchars($c['CustomerName']); ?></strong></td>
                                        <td><?php echo htmlspecialchars($c['CustomerContact']); ?></td>
                                        <td><span class="<?php echo $c['AdvanceBalance']>0?'balance-positive':'balance-zero'; ?>">
                                            <?php echo formatCurrency($c['AdvanceBalance']); ?>
                                        </span></td>
                                        <td class="amount-positive"><?php echo formatCurrency($c['TotalDeposits']); ?></td>
                                        <td><?php echo formatCurrency($c['TotalUsage']); ?></td>
                                        <td class="amount-negative"><?php echo formatCurrency($c['TotalRefunds']); ?></td>
                                        <td><?php echo $c['TotalTransactions']; ?></td>
                                        <td><?php echo $c['LastAdvanceDate'] ? date('d/m/Y H:i', strtotime($c['LastAdvanceDate'])) : '<span class="balance-zero">-</span>'; ?></td>
                                        <td>
                                            <a href="advance-management.php?customer_id=<?php echo $c['CustomerID']; ?>" class="btn btn-info btn-mini">
                                                <i class="icon-eye-open"></i> Historique
                                            </a>
                                            <?php if ($c['AdvanceBalance']>0): ?>
                                                <a href="make-payment.php?advance_customer=<?php echo $c['CustomerID']; ?>" class="btn btn-success btn-mini">
                                                    <i class="icon-shopping-cart"></i> Utiliser
                                                </a>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div></div>

        <!-- Historique client sélectionné -->
        <?php if ($selectedCustomerId > 0 && $customerInfo): ?>
        <div class="row-fluid"><div class="span12">
            <div class="widget-box">
                <div class="widget-title">
                    <span class="icon"><i class="icon-user"></i></span>
                    <h5>Historique des Avances — <?php echo htmlspecialchars($customerInfo['CustomerName']); ?></h5>
                    <div class="buttons">
                        <a href="advance-management.php" class="btn btn-mini"><i class="icon-arrow-left"></i> Retour</a>
                    </div>
                </div>
                <div class="widget-content">
                    <div class="advance-card">
                        <div class="row-fluid">
                            <div class="span4"><h4>Solde : <span class="balance-positive"><?php echo formatCurrency($customerInfo['AdvanceBalance']); ?></span></h4></div>
                            <div class="span4"><p><strong>Contact :</strong> <?php echo htmlspecialchars($customerInfo['CustomerContact']); ?></p></div>
                            <div class="span4"><p><strong>Transactions :</strong> <?php echo count($customerHistory); ?></p></div>
                        </div>
                    </div>
                    <?php if (empty($customerHistory)): ?>
                        <div class="no-data-message"><i class="icon-info-sign"></i> Aucune transaction pour ce client.</div>
                    <?php else: ?>
                        <table class="table table-bordered table-striped">
                            <thead><tr>
                                <th>Date</th><th>Type</th><th>Montant</th><th>Solde Après</th>
                                <th>Mode</th><th>Référence</th><th>Commentaires</th><th>Traité par</th>
                            </tr></thead>
                            <tbody>
                                <?php foreach ($customerHistory as $t): ?>
                                    <tr>
                                        <td><?php echo date('d/m/Y H:i', strtotime($t['ProcessedDate'])); ?></td>
                                        <td><?php echo getAdvanceTypeBadge($t['AdvanceType']); ?></td>
                                        <td><span class="<?php echo $t['Amount']>=0?'amount-positive':'amount-negative'; ?>">
                                            <?php echo ($t['Amount']>=0?'+':'').formatCurrency($t['Amount']); ?>
                                        </span></td>
                                        <td><?php echo formatCurrency($t['BalanceAfter']); ?></td>
                                        <td><?php echo getPaymentMethodBadge($t['PaymentMethod']); ?></td>
                                        <td><?php echo htmlspecialchars($t['ReferenceNumber']??'-'); ?></td>
                                        <td><?php echo htmlspecialchars($t['Comments']??'-'); ?></td>
                                        <td><?php echo htmlspecialchars($t['AdminName']); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php endif; ?>
                </div>
            </div>
        </div></div>
        <?php endif; ?>

        <!-- Transactions récentes -->
        <div class="row-fluid"><div class="span12">
            <div class="widget-box">
                <div class="widget-title">
                    <span class="icon"><i class="icon-time"></i></span>
                    <h5>Transactions Récentes (20 dernières)</h5>
                </div>
                <div class="widget-content nopadding">
                    <table class="table table-bordered table-striped">
                        <thead><tr>
                            <th>Date</th><th>Client</th><th>Type</th>
                            <th>Montant</th><th>Mode</th><th>Commentaires</th><th>Traité par</th>
                        </tr></thead>
                        <tbody>
                            <?php if (empty($recentTransactions)): ?>
                                <tr><td colspan="7"><div class="no-data-message"><i class="icon-info-sign"></i> Aucune transaction récente.</div></td></tr>
                            <?php else: ?>
                                <?php foreach ($recentTransactions as $t): ?>
                                    <tr>
                                        <td><?php echo date('d/m/Y H:i', strtotime($t['ProcessedDate'])); ?></td>
                                        <td>
                                            <a href="advance-management.php?customer_id=<?php echo $t['CustomerMasterID']; ?>">
                                                <?php echo htmlspecialchars($t['CustomerName']); ?>
                                            </a><br>
                                            <small><?php echo htmlspecialchars($t['CustomerContact']); ?></small>
                                        </td>
                                        <td><?php echo getAdvanceTypeBadge($t['AdvanceType']); ?></td>
                                        <td><span class="<?php echo $t['Amount']>=0?'amount-positive':'amount-negative'; ?>">
                                            <?php echo ($t['Amount']>=0?'+':'').formatCurrency($t['Amount']); ?>
                                        </span></td>
                                        <td><?php echo getPaymentMethodBadge($t['PaymentMethod']); ?></td>
                                        <td><?php echo htmlspecialchars(substr($t['Comments']??'-', 0, 50)); ?></td>
                                        <td><?php echo htmlspecialchars($t['AdminName']); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div></div>

    </div><!-- /container-fluid -->
</div><!-- /content -->

<?php include_once('includes/footer.php'); ?>

<script src="js/jquery.min.js"></script>
<script src="js/jquery.ui.custom.js"></script>
<script src="js/bootstrap.min.js"></script>
<script src="js/jquery.uniform.js"></script>
<script src="js/select2.min.js"></script>
<script src="js/matrix.js"></script>

<script>
$(document).ready(function () {

    // ✅ Solde caisse du jour (même formule que transact.php)
    var currentCashBalance = <?php echo $currentCashBalance; ?>;

    // Afficher/masquer les champs bancaires
    $('.payment-method-select').on('change', function () {
        var method = $(this).val();
        var bankDetails = $(this).closest('form').find('.bank-details');
        if (method === 'virement' || method === 'cheque') {
            bankDetails.slideDown(200);
            bankDetails.find('select, input').prop('required', true);
        } else {
            bankDetails.slideUp(200);
            bankDetails.find('select, input').prop('required', false);
        }
        if ($(this).hasClass('refund-payment-method')) {
            $('#cash-warning').toggle(method === 'cash');
        }
    });

    // Afficher le solde d'avance du client sélectionné
    $('.customer-balance-select').on('change', function () {
        var balance = parseFloat($(this).find(':selected').data('balance')) || 0;
        if (balance > 0) {
            $('#available-balance').text(formatCurrency(balance));
            $('#balance-info').show();
            $('#refund-amount').attr('max', balance);
        } else {
            $('#balance-info').hide();
            $('#refund-amount').removeAttr('max');
        }
    });

    // Validation montant en temps réel
    $('#refund-amount').on('input', function () {
        var amount = parseFloat($(this).val()) || 0;
        var maxBalance = parseFloat($(this).attr('max')) || 0;
        var method = $('.refund-payment-method').val();

        $(this).siblings('.help-block.balance-error, .help-block.cash-error').remove();
        $(this).css('border-color', '');

        if (maxBalance > 0 && amount > maxBalance) {
            $(this).css('border-color', '#dc3545');
            $(this).after('<div class="help-block balance-error" style="color:#dc3545;"><i class="icon-warning-sign"></i> Supérieur au solde d\'avance (' + formatCurrency(maxBalance) + ')</div>');
        }
        if (method === 'cash' && amount > currentCashBalance) {
            $(this).css('border-color', '#dc3545');
            $(this).after('<div class="help-block cash-error" style="color:#dc3545;"><i class="icon-warning-sign"></i> Supérieur au solde caisse du jour (' + formatCurrency(currentCashBalance) + ')</div>');
        }
    });

    $('.refund-payment-method').on('change', function () {
        $('#refund-amount').trigger('input');
    });

    function formatCurrency(amount) {
        return new Intl.NumberFormat('fr-FR').format(Math.abs(amount)) + ' GNF';
    }

    // Validation à la soumission
    $('form[method="post"]').on('submit', function (e) {
        var form = $(this);
        var amount = parseFloat(form.find('input[name="amount"]').val()) || 0;
        var method = form.find('select[name="payment_method"]').val();
        var isRefund = form.find('button[name="refund_advance"]').length > 0;
        var customerName = form.find('select[name="customer_master_id"] option:selected').text().split('(')[0].trim();

        if (isRefund) {
            var maxBalance = parseFloat($('#refund-amount').attr('max')) || 0;
            if (maxBalance > 0 && amount > maxBalance) {
                e.preventDefault();
                alert('Montant (' + formatCurrency(amount) + ') supérieur au solde d\'avance (' + formatCurrency(maxBalance) + ')');
                return false;
            }
            if (method === 'cash' && amount > currentCashBalance) {
                e.preventDefault();
                alert('Solde caisse insuffisant.\nMontant demandé : ' + formatCurrency(amount) + '\nSolde disponible : ' + formatCurrency(currentCashBalance));
                return false;
            }
        }

        if (method === 'virement' || method === 'cheque') {
            var bankAccount = form.find('select[name="bank_account"]').val();
            var refNumber = form.find('input[name="reference_number"]').val();
            if (!bankAccount || !refNumber) {
                e.preventDefault();
                alert('Veuillez sélectionner un compte bancaire et saisir une référence.');
                return false;
            }
        }

        var action = isRefund ? 'remboursement' : 'dépôt';
        if (!confirm('Confirmer le ' + action + ' de ' + formatCurrency(amount) + ' pour ' + customerName + ' ?')) {
            e.preventDefault();
            return false;
        }
    });

    $('input[name="search"]').focus();
});
</script>
</body>
</html>