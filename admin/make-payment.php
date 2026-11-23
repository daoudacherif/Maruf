<?php
session_start();
error_reporting(0);
include('includes/dbconnection.php');
include_once('includes/sms_solde.php');

if (strlen($_SESSION['imsaid'] == 0)) {
    header('location:logout.php');
    exit;
}

if (!isset($_GET['id']) || empty($_GET['id'])) {
    echo "<script>alert('ID client non spécifié.'); window.location.href='customer-details.php';</script>";
    exit;
}

$customerId = intval($_GET['id']);

/* =========================
   Chargement Client & Facture
   ========================= */
$resCustomer = mysqli_query($con, "SELECT * FROM tblcustomer WHERE ID = $customerId LIMIT 1");
if (!$resCustomer || mysqli_num_rows($resCustomer) == 0) {
    echo "<script>alert('Client non trouvé.'); window.location.href='customer-details.php';</script>"; exit;
}
$customerInfo     = mysqli_fetch_assoc($resCustomer);
$billingNumber    = $customerInfo['BillingNumber'];
$customerMasterId = isset($customerInfo['customer_master_id']) ? (int)$customerInfo['customer_master_id'] : 0;
$reelPayeFacture  = min($customerInfo['Paid'], $customerInfo['FinalAmount']);

/* =========================
   SOLDE GLOBAL — source unique : tblcustomer_master
   ========================= */
$globalDues      = 0;
$globalPurchases = 0;
$globalPaid      = 0;
$advanceBalance  = 0;   // ✅ TOUJOURS lu depuis tblcustomer_master.AdvanceBalance

if ($customerMasterId > 0) {
    $r = mysqli_query($con,
        "SELECT TotalDues, TotalPurchases, AdvanceBalance
         FROM tblcustomer_master WHERE id = $customerMasterId LIMIT 1");
    if ($r && mysqli_num_rows($r) > 0) {
        $gd              = mysqli_fetch_assoc($r);
        $globalDues      = (float)$gd['TotalDues'];
        $globalPurchases = (float)$gd['TotalPurchases'];
        $globalPaid      = $globalPurchases - $globalDues;
        $advanceBalance  = (float)$gd['AdvanceBalance'];
    }
}

/* =========================
   Détection colonne BankAccountID
   ========================= */
$hasBankAccountCol = false;
$colChk = mysqli_query($con, "SHOW COLUMNS FROM tblpayments LIKE 'BankAccountID'");
if ($colChk && mysqli_num_rows($colChk) > 0) $hasBankAccountCol = true;

function pm_requires_bank($method) {
    return in_array(mb_strtolower(trim($method)), ['virement','transfer','transfert','cheque','chèque']);
}

/* =========================
   SUPPRESSION D'UN PAIEMENT
   ========================= */
if (isset($_GET['deletePayment'])) {
    $paymentId = intval($_GET['deletePayment']);
    $resPay = mysqli_query($con,
        "SELECT * FROM tblpayments WHERE ID='$paymentId' AND CustomerID='$customerId' LIMIT 1");

    if ($resPay && mysqli_num_rows($resPay) > 0) {
        $payInfo = mysqli_fetch_assoc($resPay);
        $amount  = (float)$payInfo['PaymentAmount'];
        $bankId  = $hasBankAccountCol ? $payInfo['BankAccountID'] : null;

        mysqli_begin_transaction($con);
        try {
            $resDist = mysqli_query($con,
                "SELECT * FROM tblpayment_invoice_distribution WHERE PaymentID = $paymentId");
            $hadAdvance    = false;
            $advanceAmount = 0;

            if ($resDist) {
                while ($dist = mysqli_fetch_assoc($resDist)) {
                    if ($dist['IsAdvance'] == 0 && $dist['InvoiceID'] > 0) {
                        $amtApplied = (float)$dist['AmountApplied'];
                        mysqli_query($con,
                            "UPDATE tblcustomer SET Paid = Paid - $amtApplied, Dues = Dues + $amtApplied
                             WHERE ID = {$dist['InvoiceID']}");
                    }
                    if ($dist['IsAdvance'] == 1) {
                        $hadAdvance    = true;
                        $advanceAmount = (float)$dist['AmountApplied'];
                    }
                }
            }

            // ✅ Annuler l'avance dans les deux tables
            if ($hadAdvance && $advanceAmount > 0 && $customerMasterId > 0) {
                $newAdvBal = $advanceBalance - $advanceAmount;
                $adminId   = (int)$_SESSION['imsaid'];
                mysqli_query($con,
                    "INSERT INTO tbl_customer_advances
                        (CustomerMasterID, AdvanceType, Amount, BalanceAfter, PaymentMethod,
                         RelatedInvoice, Comments, ProcessedBy, ProcessedDate, Status)
                     VALUES ($customerMasterId, 'adjustment', -$advanceAmount, $newAdvBal,
                             'adjustment', '".$con->real_escape_string($billingNumber)."',
                             'Annulation paiement N°$paymentId',
                             $adminId, NOW(), 'active')");
                // ✅ Mettre à jour AdvanceBalance
                mysqli_query($con,
                    "UPDATE tblcustomer_master
                     SET AdvanceBalance = $newAdvBal, LastBalanceUpdate = NOW()
                     WHERE id = $customerMasterId");
            }

            mysqli_query($con,
                "DELETE FROM tblpayment_invoice_distribution WHERE PaymentID = $paymentId");
            if (!mysqli_query($con, "DELETE FROM tblpayments WHERE ID='$paymentId'"))
                throw new Exception("Erreur suppression paiement");

            // Restaurer TotalDues : seulement la part qui payait des dettes
            $duesPart = $amount - $advanceAmount;
            if ($customerMasterId > 0 && $duesPart > 0)
                mysqli_query($con,
                    "UPDATE tblcustomer_master SET TotalDues = TotalDues + $duesPart WHERE id = $customerMasterId");

            if (!empty($bankId))
                mysqli_query($con,
                    "UPDATE tblbankaccounts SET CurrentBalance = CurrentBalance - $amount WHERE ID='$bankId'");

            mysqli_commit($con);
            $msg = 'Paiement supprimé.';
            if ($hadAdvance) $msg .= ' Avance de '.number_format($advanceAmount,0).' GNF annulée.';
            echo "<script>alert('$msg'); window.location.href='make-payment.php?id=$customerId';</script>"; exit;

        } catch (Exception $e) {
            mysqli_rollback($con);
            echo "<script>alert('Erreur: ".addslashes($e->getMessage())."'); window.location.href='make-payment.php?id=$customerId';</script>"; exit;
        }
    } else {
        echo "<script>alert('Paiement introuvable.'); window.location.href='make-payment.php?id=$customerId';</script>"; exit;
    }
}

/* =========================
   Paiements récents
   ========================= */
$resPayments = mysqli_query($con,
    "SELECT * FROM tblpayments WHERE CustomerID = $customerId ORDER BY PaymentDate DESC LIMIT 10");

/* =========================
   Comptes bancaires
   ========================= */
$bankAccounts = [];
$bq = mysqli_query($con,
    "SELECT ID, BankName, AccountNumber FROM tblbankaccounts
     WHERE (Status='active' OR Status IS NULL OR Status='') ORDER BY BankName");
if ($bq) while ($row = mysqli_fetch_assoc($bq)) $bankAccounts[] = $row;

/* =========================
   ENREGISTREMENT D'UN PAIEMENT
   ========================= */
if (isset($_POST['submitPayment'])) {
    $payAmount     = (int)$_POST['payAmount'];
    $paymentMethod = $_POST['paymentMethod'] ?? 'cash';
    $reference     = trim($_POST['reference'] ?? '');
    $comments      = trim($_POST['comments'] ?? '');
    $bankAccountId = null;

    if (pm_requires_bank($paymentMethod)) {
        $bankAccountId = intval($_POST['bank_account'] ?? 0);
        if ($bankAccountId <= 0) {
            echo "<script>alert('Veuillez sélectionner un compte bancaire.'); window.location.href='make-payment.php?id=$customerId';</script>"; exit;
        }
        if (empty($reference)) {
            $lbl = in_array(mb_strtolower($paymentMethod),['cheque','chèque']) ? 'numéro de chèque' : 'référence de virement';
            echo "<script>alert('Veuillez saisir la $lbl.'); window.location.href='make-payment.php?id=$customerId';</script>"; exit;
        }
    }

    if ($payAmount <= 0) {
        echo "<script>alert('Montant invalide.');</script>";
    } else {
        mysqli_begin_transaction($con);
        try {
            // ── Lire états frais ─────────────────────────────────────────
            $rcm = mysqli_query($con,
                "SELECT TotalDues, AdvanceBalance FROM tblcustomer_master WHERE id = $customerMasterId LIMIT 1");
            $rowCM          = mysqli_fetch_assoc($rcm);
            $oldGlobalDues  = (float)$rowCM['TotalDues'];
            $currentAdvance = (float)$rowCM['AdvanceBalance']; // ✅ source unique

            // ── Répartition ───────────────────────────────────────────────
            $resUnpaid = mysqli_query($con,
                "SELECT ID, BillingNumber, FinalAmount, Paid, Dues FROM tblcustomer
                 WHERE customer_master_id = $customerMasterId AND Dues > 0
                 ORDER BY BillingDate ASC");
            $unpaidInvoices = [];
            if ($resUnpaid) while ($inv = mysqli_fetch_assoc($resUnpaid)) $unpaidInvoices[] = $inv;

            $paymentDistribution = [];
            $remaining           = $payAmount;

            // Facture courante en premier
            $curDues  = (float)$customerInfo['Dues'];
            $applyNow = min($remaining, $curDues);
            if ($applyNow > 0) {
                $paymentDistribution[] = ['invoice_id'=>$customerId,'billing_number'=>$billingNumber,'amount'=>$applyNow,'is_advance'=>0];
                $remaining -= $applyNow;
            }
            // Autres factures
            foreach ($unpaidInvoices as $inv) {
                if ($remaining <= 0) break;
                if ($inv['ID'] == $customerId) continue;
                $a = min($remaining, (float)$inv['Dues']);
                if ($a > 0) {
                    $paymentDistribution[] = ['invoice_id'=>$inv['ID'],'billing_number'=>$inv['BillingNumber'],'amount'=>$a,'is_advance'=>0];
                    $remaining -= $a;
                }
            }
            // Surplus → avance
            $overpay = $remaining;
            if ($overpay > 0)
                $paymentDistribution[] = ['invoice_id'=>0,'billing_number'=>'AVANCE','amount'=>$overpay,'is_advance'=>1];

            // ── Nouveaux soldes ───────────────────────────────────────────
            $debtPart      = $payAmount - $overpay;
            $newGlobalDues = max(0, $oldGlobalDues - $debtPart);
            $newAdvBal     = $currentAdvance + $overpay; // ✅ calcul correct

            // ── MAJ factures ──────────────────────────────────────────────
            foreach ($paymentDistribution as $dist) {
                if ($dist['is_advance'] == 0 && $dist['invoice_id'] > 0) {
                    $a = $dist['amount'];
                    if (!mysqli_query($con,
                        "UPDATE tblcustomer SET Paid = Paid + $a, Dues = Dues - $a WHERE ID = {$dist['invoice_id']}"))
                        throw new Exception('Erreur facture '.$dist['billing_number']);
                }
            }

            // ── MAJ tblcustomer_master (TotalDues + AdvanceBalance ensemble) ─
            if (!mysqli_query($con,
                "UPDATE tblcustomer_master
                 SET TotalDues = $newGlobalDues, AdvanceBalance = $newAdvBal, LastBalanceUpdate = NOW()
                 WHERE id = $customerMasterId"))
                throw new Exception('Erreur customer_master');

            // ── Commentaire (ventilation discrète dans le champ Comments) ─
            $ventParts = [];
            foreach ($paymentDistribution as $dist)
                $ventParts[] = ($dist['is_advance']==1)
                    ? "Avance: ".number_format($dist['amount'],0)." GNF"
                    : "Facture ".$dist['billing_number'].": ".number_format($dist['amount'],0)." GNF";
            $autoNote     = implode(" | ", $ventParts);
            $finalComment = $comments ? $comments." | ".$autoNote : $autoNote;

            // ── Insertion paiement ────────────────────────────────────────
            $pm = pm_requires_bank($paymentMethod)
                ? (in_array(mb_strtolower($paymentMethod),['cheque','chèque']) ? 'cheque' : 'virement')
                : mb_strtolower($paymentMethod);
            $refSQL  = $reference     ? "'".$con->real_escape_string($reference)."'" : "NULL";
            $bankSQL = $bankAccountId ? "'$bankAccountId'" : "NULL";

            $colsExtra  = $hasBankAccountCol ? ", BankAccountID" : "";
            $valsExtra  = $hasBankAccountCol ? ", $bankSQL" : "";
            $sqlPay = "INSERT INTO tblpayments
                (CustomerID, BillingNumber, PaymentAmount, PaymentMethod, ReferenceNumber, Comments$colsExtra)
                VALUES ('$customerId','$billingNumber','$payAmount','$pm',
                        $refSQL,'".$con->real_escape_string($finalComment)."'$valsExtra)";
            if (!mysqli_query($con, $sqlPay)) throw new Exception('Erreur insertion paiement');
            $insertedPaymentId = mysqli_insert_id($con);

            // ── Distribution + tbl_customer_advances ─────────────────────
            foreach ($paymentDistribution as $dist) {
                if (!mysqli_query($con,
                    "INSERT INTO tblpayment_invoice_distribution
                        (PaymentID, InvoiceID, BillingNumber, AmountApplied, IsAdvance)
                     VALUES ($insertedPaymentId, {$dist['invoice_id']},
                             '".$con->real_escape_string($dist['billing_number'])."',
                             {$dist['amount']}, {$dist['is_advance']})"))
                    throw new Exception('Erreur distribution '.$dist['billing_number']);

                // ✅ Avance enregistrée avec le bon BalanceAfter
                if ($dist['is_advance'] == 1 && $customerMasterId > 0) {
                    $advAmt    = (float)$dist['amount'];
                    $adminId   = (int)$_SESSION['imsaid'];
                    $advComment= "Surplus paiement N°$insertedPaymentId - Facture $billingNumber";
                    if ($comments) $advComment .= " | ".$comments;

                    if (!mysqli_query($con,
                        "INSERT INTO tbl_customer_advances
                            (CustomerMasterID, AdvanceType, Amount, BalanceAfter, PaymentMethod,
                             BankAccountID, ReferenceNumber, RelatedInvoice,
                             Comments, ProcessedBy, ProcessedDate, Status)
                         VALUES ($customerMasterId, 'deposit', $advAmt, $newAdvBal, '$pm',
                                 $bankSQL, $refSQL,
                                 '".$con->real_escape_string($billingNumber)."',
                                 '".$con->real_escape_string($advComment)."',
                                 $adminId, NOW(), 'active')"))
                        throw new Exception('Erreur tbl_customer_advances');
                }
            }

            // ── Compte bancaire ───────────────────────────────────────────
            if ($bankAccountId)
                if (!mysqli_query($con,
                    "UPDATE tblbankaccounts SET CurrentBalance = CurrentBalance + $payAmount WHERE ID='$bankAccountId'"))
                    throw new Exception('Erreur compte bancaire');

            mysqli_commit($con);
            sms_solde_client($con, 'versement', $payAmount, '', $customerMasterId, '', (string)$insertedPaymentId);
            // Redirection directe vers le reçu (pas d'alert)
            echo "<script>window.location.href='make-payment.php?id=$customerId&printPayment=$insertedPaymentId';</script>"; exit;

        } catch (Exception $e) {
            mysqli_rollback($con);
            echo "<script>alert('Erreur: ".addslashes($e->getMessage())."');</script>";
        }
    }
}

/* =========================
   Données pour le reçu
   ========================= */
$printPaymentId   = isset($_GET['printPayment']) ? intval($_GET['printPayment']) : 0;
$printPaymentData = null;
$printDistribution= [];
$printOverpay     = 0;

if ($printPaymentId > 0) {
    $rp = mysqli_query($con, "SELECT * FROM tblpayments WHERE ID='$printPaymentId' LIMIT 1");
    if ($rp && mysqli_num_rows($rp) > 0) {
        $printPaymentData = mysqli_fetch_assoc($rp);
        $rd = mysqli_query($con,
            "SELECT d.*, c.CustomerName, c.FinalAmount
             FROM tblpayment_invoice_distribution d
             LEFT JOIN tblcustomer c ON d.InvoiceID = c.ID
             WHERE d.PaymentID = $printPaymentId ORDER BY d.IsAdvance ASC, d.ID ASC");
        if ($rd) while ($dist = mysqli_fetch_assoc($rd)) {
            $printDistribution[] = $dist;
            if ($dist['IsAdvance'] == 1) $printOverpay += (float)$dist['AmountApplied'];
        }
    }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <title>Gestion des Stocks | Effectuer un Paiement</title>
    <?php include_once('includes/cs.php'); ?>
    <?php include_once('includes/responsive.php'); ?>
    <style>
        /* ── Interface ── */
        .customer-details{background:#f9f9f9;border-radius:5px;padding:15px;margin-bottom:20px}
        .payment-method-cash{background:#dff0d8}.payment-method-card{background:#d9edf7}
        .payment-method-transfer{background:#fcf8e3}.payment-method-mobile{background:#f2dede}
        .no-bank-hint{font-size:12px;color:#a94442;margin-top:5px}
        .global-balance-box{background:#fff3cd;border:2px solid #ffc107;border-radius:5px;padding:12px;margin-bottom:10px}
        .global-balance-box h5{color:#856404;margin-top:0}
        .advance-balance-box{background:#d4edda;border:2px solid #28a745;border-radius:5px;padding:12px;margin-top:8px}
        .advance-balance-box h5{color:#155724;margin-top:0;margin-bottom:6px}
        .advance-balance-box .advance-amount{font-size:20px;font-weight:bold;color:#28a745}

        /* ── Reçu ── */
        .company-header{text-align:center;margin-bottom:18px;border-bottom:2px solid #222;padding-bottom:12px}
        .company-title{font-size:22px;font-weight:bold;text-transform:uppercase;letter-spacing:1px;margin-bottom:4px}
        .company-subtitle{font-size:13px;margin-bottom:5px}
        .company-contact{font-size:11px;line-height:1.7;color:#444}
        .receipt-box{background:#fafafa;border:1px solid #ddd;border-radius:6px;padding:20px;margin-bottom:16px}
        .receipt-header{text-align:center;border-bottom:2px solid #222;padding-bottom:12px;margin-bottom:16px}
        .receipt-header h2{font-size:22px;font-weight:bold;letter-spacing:2px;margin:0 0 4px}
        .receipt-header .ref{font-size:12px;color:#555}

        /* ★ Le montant total — seul chiffre mis en valeur, grand et clair */
        .receipt-amount-hero{
            font-size:38px;font-weight:bold;color:#1b5e20;
            text-align:center;padding:22px 10px;
            background:#e8f5e9;border-radius:8px;
            border:3px solid #43a047;margin:16px 0;letter-spacing:1px;
        }
        .receipt-amount-hero small{
            display:block;font-size:13px;font-weight:normal;
            color:#388e3c;margin-top:6px;letter-spacing:0;
        }

        /* Infos client */
        .info-tbl{width:100%;border-collapse:collapse;font-size:12px;margin:10px 0}
        .info-tbl td{padding:5px 8px;border-bottom:1px solid #eee}
        .info-tbl td:first-child{font-weight:bold;color:#333;width:38%}

        /* Ventilation — discrète, juste pour la traçabilité */
        .ventilation-note{
            background:#f7f7f7;border:1px dashed #bbb;
            border-radius:4px;padding:10px 14px;margin:14px 0;font-size:11px;color:#666;
        }
        .ventilation-note .vent-title{font-size:12px;font-weight:bold;color:#444;margin-bottom:7px;display:block}
        .vent-row{display:flex;justify-content:space-between;padding:3px 0;border-bottom:1px solid #ebebeb}
        .vent-row:last-child{border-bottom:none}
        .vent-avance{color:#2e7d32;font-weight:bold}

        /* Tableau solde */
        .solde-tbl{width:100%;border-collapse:collapse;font-size:12px;margin:14px 0}
        .solde-tbl td{padding:7px 10px;border:1px solid #ddd}
        .solde-tbl .r-avant td{background:#fff8e1}
        .solde-tbl .r-payment td{background:#e8f5e9}
        .solde-tbl .r-apres td{background:#f5f5f5;font-size:13px;font-weight:bold}
        .solde-tbl .r-avance td{background:#e8f5e9}
        .solde-tbl td:last-child{text-align:right;font-weight:bold}

        /* Signatures */
        .signature-section{margin-top:26px;padding-top:14px;border-top:1px solid #ccc}
        .signature-container{display:flex;justify-content:space-around}
        .signature-box{text-align:center;flex:1;margin:0 12px}
        .signature-label{font-weight:bold;font-size:12px;margin-bottom:0;display:block}
        .signature-line{border-top:1px solid #888;padding-top:4px;font-size:11px;color:#666;margin-top:32px}
        .receipt-footer{text-align:center;margin-top:16px;padding-top:10px;
                        border-top:1px solid #ddd;font-size:11px;color:#777;line-height:1.7}

        @media print {
            header,#header,.header,#sidebar,.sidebar,#user-nav,#search,.navbar,
            footer,#footer,.footer,.no-print,#breadcrumb,#content-header,
            .widget-title,.btn,button,.form-actions{display:none!important}
            body{background:white!important;margin:0!important;padding:0!important;font-size:11px!important}
            #content{margin:0!important;padding:6px!important;width:100%!important;left:0!important;position:relative!important}
            .container-fluid,.row-fluid .span12,.row-fluid .span6{padding:0!important;margin:0!important;width:100%!important;float:none!important}
            .widget-box,.receipt-box{border:none!important;box-shadow:none!important;margin:0!important;padding:6px!important;background:none!important}
            *{color:black!important;text-shadow:none!important}
            .receipt-amount-hero{color:#000!important;background:#f0f0f0!important;border:2px solid #555!important;font-size:28px!important;padding:14px!important}
            .ventilation-note{background:#f9f9f9!important;border:1px dashed #aaa!important}
            .solde-tbl .r-avant td,.solde-tbl .r-payment td,.solde-tbl .r-apres td,.solde-tbl .r-avance td{background:#f5f5f5!important}
            table{page-break-inside:auto;border-collapse:collapse!important}
            tr{page-break-inside:avoid}
            td,th{border:1px solid #aaa!important}
            .signature-section{page-break-inside:avoid}
            @page{margin:0.7cm}
        }
    </style>
</head>
<body>
<div class="no-print">
    <?php include_once('includes/header.php'); ?>
    <?php include_once('includes/sidebar.php'); ?>
</div>

<div id="content">
  <div id="content-header" class="no-print">
    <div id="breadcrumb">
      <a href="dashboard.php" class="tip-bottom"><i class="icon-home"></i> Accueil</a>
      <a href="customer-details.php">Détails Client</a>
      <a href="make-payment.php?id=<?= $customerId; ?>" class="current">Effectuer un Paiement</a>
    </div>
    <h1>Effectuer un Paiement</h1>
  </div>

  <div class="container-fluid">
    <hr class="no-print">

    <?php if ($printPaymentData): ?>
    <!-- ════════════════════════════════════════════════════════
         REÇU — montant total en grand, ventilation discrète
    ════════════════════════════════════════════════════════ -->
    <div id="printAreaReceipt">

        <div class="company-header">
            <div class="company-title">BAH - MAROUF</div>
            <div class="company-subtitle">Vendeur de Matériaux de Constructions</div>
            <div class="company-contact">
                Tél : (+224) 622 49 55 25 &nbsp;/&nbsp; 664 86 63 03 &nbsp;/&nbsp; 655 77 15 15 &nbsp;/&nbsp; 662 77 07 07<br>
                A Sonfonia T7 - Conakry — République de Guinée
            </div>
        </div>

        <div class="receipt-box">
            <div class="receipt-header">
                <h2>REÇU DE PAIEMENT</h2>
                <div class="ref">
                    N° <strong><?= str_pad($printPaymentData['ID'], 6, '0', STR_PAD_LEFT); ?></strong>
                    &nbsp;&bull;&nbsp;
                    <?= date('d/m/Y  H:i', strtotime($printPaymentData['PaymentDate'])); ?>
                </div>
            </div>

            <!-- Infos client -->
            <table class="info-tbl">
                <tr>
                    <td>Client :</td>
                    <td><strong><?= htmlspecialchars($customerInfo['CustomerName']); ?></strong></td>
                </tr>
                <tr>
                    <td>Téléphone :</td>
                    <td><?= htmlspecialchars($customerInfo['MobileNumber']); ?></td>
                </tr>
                <tr>
                    <td>Mode de règlement :</td>
                    <td>
                        <?= htmlspecialchars(ucfirst($printPaymentData['PaymentMethod'])); ?>
                        <?php if (!empty($printPaymentData['ReferenceNumber'])): ?>
                            &nbsp;&bull;&nbsp;Réf : <?= htmlspecialchars($printPaymentData['ReferenceNumber']); ?>
                        <?php endif; ?>
                    </td>
                </tr>
            </table>

            <!-- ★ MONTANT TOTAL — un seul chiffre, grand et visible -->
            <div class="receipt-amount-hero">
                <?= number_format($printPaymentData['PaymentAmount'], 0, ',', '&nbsp;'); ?> GNF
                <small>Montant total encaissé</small>
            </div>

            <?php
            // Préparer la ventilation
            $ventInvoices = [];
            $ventAvance   = 0;
            foreach ($printDistribution as $d) {
                if ($d['IsAdvance'] == 0) $ventInvoices[] = $d;
                else $ventAvance += (float)$d['AmountApplied'];
            }
            $multipleInvoices = count($ventInvoices) > 1;
            $hasAvance        = $ventAvance > 0;
            // N'afficher la note de ventilation que si le paiement a été réparti
            $showVentilation  = $multipleInvoices || $hasAvance;
            ?>

            <?php if ($showVentilation): ?>
            <!-- Note de ventilation — discrète, pour la traçabilité interne -->
            <div class="ventilation-note">
                <span class="vent-title">📋 Détail interne du paiement</span>
                <?php foreach ($ventInvoices as $d): ?>
                <div class="vent-row">
                    <span>
                        Facture N° <?= htmlspecialchars($d['BillingNumber']); ?>
                        <?= ($d['InvoiceID']==$customerId ? ' ★' : ''); ?>
                    </span>
                    <span><?= number_format($d['AmountApplied'], 0, ',', ' '); ?> GNF</span>
                </div>
                <?php endforeach; ?>
                <?php if ($hasAvance): ?>
                <div class="vent-row">
                    <span class="vent-avance">Avance créditée sur le compte</span>
                    <span class="vent-avance">+<?= number_format($ventAvance, 0, ',', ' '); ?> GNF</span>
                </div>
                <?php endif; ?>
                <?php if ($multipleInvoices): ?>
                <div style="margin-top:4px;font-size:10px;color:#999">★ facture depuis laquelle le paiement a été initié</div>
                <?php endif; ?>
            </div>
            <?php endif; ?>

            <!-- Solde avant / après -->
            <?php
            $debtPaid   = $printPaymentData['PaymentAmount'] - $printOverpay;
            $soldeAvant = $globalDues + $debtPaid;
            $soldeApres = $globalDues;
            ?>
            <table class="solde-tbl">
                <tr class="r-avant">
                    <td>Solde dû avant ce paiement :</td>
                    <td><?= number_format(max(0,$soldeAvant), 0, ',', '&nbsp;'); ?> GNF</td>
                </tr>
                <tr class="r-payment">
                    <td>Paiement reçu :</td>
                    <td style="color:#2e7d32">
                        &minus;&nbsp;<?= number_format($printPaymentData['PaymentAmount'], 0, ',', '&nbsp;'); ?> GNF
                    </td>
                </tr>
                <tr class="r-apres">
                    <td>SOLDE DÛ APRÈS PAIEMENT :</td>
                    <td style="color:<?= $soldeApres>0 ? '#c62828' : '#1b5e20'; ?>">
                        <?php if ($soldeApres > 0):
                            echo number_format($soldeApres, 0, ',', '&nbsp;').' GNF';
                        elseif ($soldeApres < 0):
                            echo 'CRÉDIT : '.number_format(abs($soldeApres),0,',','&nbsp;').' GNF ✓';
                        else:
                            echo 'SOLDÉ ✓';
                        endif; ?>
                    </td>
                </tr>
                <?php if ($advanceBalance > 0): ?>
                <tr class="r-avance">
                    <td>💰 Avance disponible sur le compte :</td>
                    <td style="color:#1b5e20"><?= number_format($advanceBalance, 0, ',', '&nbsp;'); ?> GNF</td>
                </tr>
                <?php endif; ?>
            </table>
        </div><!-- receipt-box -->

        <!-- Signatures -->
        <div class="signature-section">
            <div class="signature-container">
                <div class="signature-box">
                    <span class="signature-label">Signature du Caissier</span>
                    <div class="signature-line"><?= date('d/m/Y'); ?></div>
                </div>
                <div class="signature-box">
                    <span class="signature-label">Signature du Client</span>
                    <div class="signature-line"><?= date('d/m/Y'); ?></div>
                </div>
            </div>
        </div>

        <div class="receipt-footer">
            <strong>BAH - MAROUF — A Sonfonia T7 - Conakry</strong><br>
            Merci pour votre règlement &nbsp;—&nbsp; Reçu généré automatiquement
        </div>
    </div><!-- printAreaReceipt -->

    <div class="row-fluid no-print" style="margin-top:20px;text-align:center">
        <button class="btn btn-primary btn-large" onclick="window.print()">
            <i class="icon-print"></i> Imprimer le Reçu
        </button>
        <a href="make-payment.php?id=<?= $customerId; ?>" class="btn btn-default btn-large">
            <i class="icon-arrow-left"></i> Retour aux Paiements
        </a>
    </div>
    <hr class="no-print">

    <?php else: ?>
    <!-- ════════════════════════════════════════════════════════
         FORMULAIRE DE PAIEMENT
    ════════════════════════════════════════════════════════ -->
    <div class="row-fluid">
      <div class="span12">
        <div class="customer-details">
          <div class="row-fluid">
            <div class="span4">
              <h4>Informations Client</h4>
              <p><strong>Nom :</strong> <?= htmlspecialchars($customerInfo['CustomerName']); ?></p>
              <p><strong>Mobile :</strong> <?= htmlspecialchars($customerInfo['MobileNumber']); ?></p>
              <p><strong>Mode de paiement :</strong> <?= htmlspecialchars($customerInfo['ModeofPayment']); ?></p>
            </div>
            <div class="span4">
              <h4>Facture en cours</h4>
              <p><strong>N° :</strong> <?= htmlspecialchars($customerInfo['BillingNumber']); ?></p>
              <p><strong>Date :</strong> <?= date('d/m/Y', strtotime($customerInfo['BillingDate'])); ?></p>
              <p><strong>Total :</strong> <?= number_format($customerInfo['FinalAmount'],0); ?> GNF</p>
              <p><strong>Payé :</strong> <?= number_format($reelPayeFacture,0); ?> GNF</p>
              <p><strong>Reste :</strong> <strong style="color:#c0392b"><?= number_format($customerInfo['Dues'],0); ?> GNF</strong></p>
            </div>
            <div class="span4">
              <div class="global-balance-box">
                <h5><i class="icon-signal"></i> Solde global (toutes factures)</h5>
                <p><strong>Total achats :</strong> <?= number_format($globalPurchases,0); ?> GNF</p>
                <p><strong>Total payé :</strong> <?= number_format($globalPaid,0); ?> GNF</p>
                <p><strong>Reste à payer :</strong>
                  <?php if ($globalDues > 0): ?>
                    <span class="label label-warning" style="font-size:14px"><?= number_format($globalDues,0); ?> GNF</span>
                  <?php elseif ($globalDues < 0): ?>
                    <span class="label label-success" style="font-size:14px">Crédit : <?= number_format(abs($globalDues),0); ?> GNF</span>
                  <?php else: ?>
                    <span class="label label-success" style="font-size:14px">Soldé ✓</span>
                  <?php endif; ?>
                </p>
              </div>
              <?php if ($advanceBalance > 0): ?>
              <div class="advance-balance-box">
                <h5><i class="icon-gift"></i> Avances disponibles</h5>
                <div class="advance-amount">✨ <?= number_format($advanceBalance,0); ?> GNF</div>
                <p style="font-size:11px;margin-top:6px;margin-bottom:0;color:#155724">Utilisable pour de futurs achats</p>
              </div>
              <?php endif; ?>
            </div>
          </div>
        </div>
      </div>
    </div>

    <div class="row-fluid">
      <!-- Formulaire -->
      <div class="span6">
        <div class="widget-box">
          <div class="widget-title"><span class="icon"><i class="icon-money"></i></span><h5>Enregistrer un paiement</h5></div>
          <div class="widget-content">
            <?php if ($globalDues <= 0 && $customerInfo['Dues'] <= 0): ?>
              <div class="alert alert-success">
                <strong>✓ Client à jour !</strong> Toutes les factures sont soldées.
                Un paiement ici sera <strong>crédité en avance</strong>.
                <?php if ($advanceBalance > 0): ?>
                  <br><strong>Avance actuelle : <?= number_format($advanceBalance,0); ?> GNF</strong>
                <?php endif; ?>
              </div>
            <?php else: ?>
              <div class="alert alert-info">
                <strong>💡 Répartition automatique</strong> — appliqué sur les factures les plus anciennes en premier, l'excédent devient une avance.
              </div>
            <?php endif; ?>

            <form method="post" class="form-horizontal">
              <div class="control-group">
                <label class="control-label">Montant reçu :</label>
                <div class="controls">
                  <input type="number" name="payAmount" step="1" min="1"
                         value="<?= max(1,(int)$globalDues); ?>"
                         class="span8" id="payAmountInput" required />
                  <span class="help-block">
                    <strong style="color:#d9534f">Solde global dû : <?= number_format(max(0,$globalDues),0); ?> GNF</strong>
                    <?php if ($advanceBalance > 0): ?>
                      <br><span style="color:#28a745">✨ Avance disponible : <?= number_format($advanceBalance,0); ?> GNF</span>
                    <?php endif; ?>
                    <br>📄 Dû sur cette facture : <?= number_format($customerInfo['Dues'],0); ?> GNF
                  </span>
                </div>
              </div>

              <div class="control-group">
                <label class="control-label">Méthode :</label>
                <div class="controls">
                  <select name="paymentMethod" class="span8" id="paymentMethodGlobal">
                    <option value="cash">Espèces</option>
                    <option value="card">Carte</option>
                    <option value="virement">Virement</option>
                    <option value="cheque">Chèque</option>
                    <option value="mobile">Mobile Money</option>
                  </select>
                </div>
              </div>

              <div class="control-group bank-details-global" style="display:none">
                <label class="control-label">Compte bancaire :</label>
                <div class="controls">
                  <select name="bank_account" class="span8">
                    <option value="">-- Sélectionner --</option>
                    <?php foreach ($bankAccounts as $acc): ?>
                      <option value="<?= (int)$acc['ID']; ?>">
                        <?= htmlspecialchars($acc['BankName'].' — '.$acc['AccountNumber']); ?>
                      </option>
                    <?php endforeach; ?>
                  </select>
                  <?php if (!count($bankAccounts)): ?>
                    <div class="no-bank-hint">⚠️ Aucun compte bancaire actif.</div>
                  <?php endif; ?>
                </div>
              </div>

              <div class="control-group bank-details-global" style="display:none">
                <label class="control-label">Référence :</label>
                <div class="controls">
                  <input type="text" name="reference" class="span8" placeholder="N° chèque ou réf. virement" />
                </div>
              </div>

              <div class="control-group">
                <label class="control-label">Commentaires :</label>
                <div class="controls">
                  <textarea name="comments" class="span8" rows="2" placeholder="Optionnel"></textarea>
                </div>
              </div>

              <div class="form-actions">
                <button type="submit" name="submitPayment" class="btn btn-success btn-large" id="submitBtn">
                  <i class="icon-check"></i> Confirmer <?= number_format(max(1,(int)$globalDues),0); ?> GNF
                </button>
                <a href="customer-details.php" class="btn btn-danger">
                  <i class="icon-remove"></i> Annuler
                </a>
              </div>
            </form>
          </div>
        </div>
      </div>

      <!-- Paiements récents -->
      <div class="span6">
        <div class="widget-box">
          <div class="widget-title"><span class="icon"><i class="icon-time"></i></span><h5>Paiements Récents</h5></div>
          <div class="widget-content nopadding">
            <table class="table table-bordered table-striped">
              <thead>
                <tr><th>Date</th><th>Montant</th><th>Méthode</th><th>Factures</th><th>Actions</th></tr>
              </thead>
              <tbody>
                <?php if ($resPayments && mysqli_num_rows($resPayments) > 0):
                  while ($pay = mysqli_fetch_assoc($resPayments)):
                    $m  = mb_strtolower($pay['PaymentMethod']);
                    $mc = $m==='cash' ? 'payment-method-cash'
                        : ($m==='card' ? 'payment-method-card'
                        : (in_array($m,['virement','cheque','chèque','transfer']) ? 'payment-method-transfer'
                        : 'payment-method-mobile'));
                    $nc = mysqli_fetch_assoc(mysqli_query($con,
                        "SELECT COUNT(*) as nb FROM tblpayment_invoice_distribution
                         WHERE PaymentID={$pay['ID']} AND IsAdvance=0"));
                    $nbF = $nc ? (int)$nc['nb'] : 0;
                    $na  = mysqli_fetch_assoc(mysqli_query($con,
                        "SELECT SUM(AmountApplied) as tot FROM tblpayment_invoice_distribution
                         WHERE PaymentID={$pay['ID']} AND IsAdvance=1"));
                    $advInPay = $na ? (float)$na['tot'] : 0;
                ?>
                <tr class="<?= $mc; ?>">
                  <td><?= date('d/m/Y H:i', strtotime($pay['PaymentDate'])); ?></td>
                  <td>
                    <strong><?= number_format($pay['PaymentAmount'],0); ?> GNF</strong>
                    <?php if ($advInPay > 0): ?>
                      <br><small style="color:#2e7d32">dont <?= number_format($advInPay,0); ?> GNF en avance</small>
                    <?php endif; ?>
                  </td>
                  <td><?= htmlspecialchars(ucfirst($m)); ?></td>
                  <td>
                    <?php if ($nbF > 0): ?>
                      <span class="label label-info"><?= $nbF; ?> facture(s)</span>
                    <?php else: ?>
                      <span class="label label-success">Avance</span>
                    <?php endif; ?>
                  </td>
                  <td>
                    <a href="make-payment.php?id=<?= $customerId; ?>&printPayment=<?= $pay['ID']; ?>"
                       class="btn btn-info btn-mini" title="Reçu"><i class="icon-print"></i></a>
                    <a href="make-payment.php?id=<?= $customerId; ?>&deletePayment=<?= $pay['ID']; ?>"
                       onclick="return confirm('Supprimer ce paiement de <?= number_format($pay['PaymentAmount'],0); ?> GNF ?\nTous les soldes impactés seront annulés.');"
                       class="btn btn-danger btn-mini" title="Supprimer"><i class="icon-trash"></i></a>
                  </td>
                </tr>
                <?php endwhile; else: ?>
                <tr><td colspan="5" style="text-align:center">Aucun paiement enregistré</td></tr>
                <?php endif; ?>
              </tbody>
            </table>
          </div>
          <div class="widget-footer">
            <a href="payment-history.php?cid=<?= $customerId; ?>" class="btn btn-info btn-block">
              <i class="icon-list"></i> Historique complet
            </a>
          </div>
        </div>
      </div>
    </div>
    <?php endif; ?>

  </div>
</div>

<div class="no-print">
    <?php include_once('includes/footer.php'); ?>
</div>

<script src="js/jquery.min.js"></script>
<script src="js/jquery.ui.custom.js"></script>
<script src="js/bootstrap.min.js"></script>
<script src="js/jquery.uniform.js"></script>
<script src="js/select2.min.js"></script>
<script src="js/matrix.js"></script>
<script>
$(function(){
    function needsBank(v){
        return ['virement','transfer','transfert','cheque','chèque'].includes((v||'').toLowerCase());
    }
    $('#paymentMethodGlobal').on('change',function(){
        needsBank($(this).val())
            ? $('.bank-details-global').slideDown(150)
            : $('.bank-details-global').slideUp(150);
        if(!needsBank($(this).val())){
            $('select[name=bank_account]').val('');
            $('input[name=reference]').val('');
        }
    }).trigger('change');

    $('#payAmountInput').on('input',function(){
        var v = parseInt($(this).val())||0;
        $('#submitBtn').html('<i class="icon-check"></i> Confirmer '+(v>0?v.toLocaleString('fr-FR')+' GNF':''));
    });
});
</script>
</body>
</html>