<?php
session_start();
error_reporting(E_ALL);
ini_set('display_errors', 1);
include('includes/dbconnection.php');
// ── Forcer une collation uniforme pour toute la connexion ──────────────────
$con->set_charset("utf8mb4");
$con->query("SET collation_connection = 'utf8mb4_general_ci'");
$con->query("SET collation_database  = 'utf8mb4_general_ci'");
$con->query("SET collation_server    = 'utf8mb4_general_ci'");
// ──────────────────────────────────────────────────────────────────────────
use Dompdf\Dompdf;

echo "<!-- DEBUG: Script démarré -->\n";

if (empty($_SESSION['imsaid'])) {
    header('location:logout.php');
    exit;
}

echo "<!-- DEBUG: Session OK -->\n";
if (file_exists('dompdf/autoload.inc.php')) {
    require_once 'dompdf/autoload.inc.php';
    $dompdf_available = true;
} else {
    $dompdf_available = false;
}

$start = isset($_GET['start']) ? $_GET['start'] : date('Y-m-d', strtotime('-30 days'));
$end   = isset($_GET['end'])   ? $_GET['end']   : date('Y-m-d');

$startDateTime = $start . " 00:00:00";
$endDateTime   = $end   . " 23:59:59";

$export = isset($_GET['export']) ? $_GET['export'] : '';

// ─────────────────────────────────────────────────────────────────────────────
// 1. VENTES RÉGULIÈRES (hors OM, hors credit, hors advance)
//    On exclut orange_money ici car elles sont comptées séparément dans $totalSalesOM
// ─────────────────────────────────────────────────────────────────────────────
$sqlSalesRegular = "
  SELECT COALESCE(SUM(cust.FinalAmount), 0) AS totalSales
  FROM tblcustomer cust
  WHERE cust.ModeofPayment != 'credit'
    AND cust.ModeofPayment != 'advance'
    AND LOWER(cust.ModeofPayment) != 'orange_money'
    AND cust.BillingDate BETWEEN ? AND ?
    AND EXISTS (
      SELECT 1 FROM tblcart c
      WHERE c.BillingId = cust.BillingNumber
        AND c.IsCheckOut = '1'
    )
";
$stmtSalesRegular = $con->prepare($sqlSalesRegular);
$stmtSalesRegular->bind_param('ss', $startDateTime, $endDateTime);
$stmtSalesRegular->execute();
$rowSalesRegular   = $stmtSalesRegular->get_result()->fetch_assoc();
$totalSalesRegular = floatval($rowSalesRegular['totalSales']);
$stmtSalesRegular->close();

// ─────────────────────────────────────────────────────────────────────────────
// 2. VENTES AVEC AVANCES
// ─────────────────────────────────────────────────────────────────────────────
$sqlSalesAdvance = "
  SELECT COALESCE(SUM(cust.FinalAmount), 0) AS totalSales
  FROM tblcustomer cust
  WHERE cust.ModeofPayment = 'advance'
    AND cust.BillingDate BETWEEN ? AND ?
    AND EXISTS (
      SELECT 1 FROM tblcart c
      WHERE c.BillingId = cust.BillingNumber
        AND c.IsCheckOut = '1'
    )
";
$stmtSalesAdvance = $con->prepare($sqlSalesAdvance);
$stmtSalesAdvance->bind_param('ss', $startDateTime, $endDateTime);
$stmtSalesAdvance->execute();
$rowSalesAdvance   = $stmtSalesAdvance->get_result()->fetch_assoc();
$totalSalesAdvance = floatval($rowSalesAdvance['totalSales']);
$stmtSalesAdvance->close();

// ─────────────────────────────────────────────────────────────────────────────
// 3. VENTES À CRÉDIT
// ─────────────────────────────────────────────────────────────────────────────
$sqlSalesCredit = "
  SELECT COALESCE(SUM(cust.FinalAmount), 0) AS totalSales
  FROM tblcustomer cust
  WHERE cust.ModeofPayment = 'credit'
    AND cust.BillingDate BETWEEN ? AND ?
    AND EXISTS (
      SELECT 1 FROM tblcart c
      WHERE c.BillingId = cust.BillingNumber
        AND c.IsCheckOut = '1'
    )
";
$stmtSalesCredit = $con->prepare($sqlSalesCredit);
$stmtSalesCredit->bind_param('ss', $startDateTime, $endDateTime);
$stmtSalesCredit->execute();
$rowSalesCredit   = $stmtSalesCredit->get_result()->fetch_assoc();
$totalSalesCredit = floatval($rowSalesCredit['totalSales']);
$stmtSalesCredit->close();

// ─────────────────────────────────────────────────────────────────────────────
// 4. PAIEMENTS REÇUS via tblpayments (hors avances, hors orange_money)
//    Ces paiements représentent le cash encaissé sur des factures à terme / crédit
//
//    ✅ CORRECTIF : un versement mixte (règlement de dette + excédent -> avance)
//    génère UN SEUL enregistrement tblpayments, mais DEUX lignes dans
//    tblpayment_invoice_distribution (IsAdvance=0 pour la part factures,
//    IsAdvance=1 pour la part excédent/avance). L'ancien filtre
//    "p.ID NOT IN (... WHERE IsAdvance=1)" excluait TOUT le paiement dès
//    qu'une seule de ses lignes était une avance, faisant disparaître la
//    part réellement encaissée pour régler la dette. On calcule maintenant
//    le montant à partir des lignes de distribution IsAdvance=0 uniquement
//    (avec repli sur PaymentAmount si aucune ligne de distribution n'existe,
//    pour rester compatible avec d'anciens paiements sans distribution).
// ─────────────────────────────────────────────────────────────────────────────
$sqlPaidAmounts = "
  SELECT COALESCE(SUM(
    CASE
      WHEN EXISTS (
        SELECT 1 FROM tblpayment_invoice_distribution pid
        WHERE pid.PaymentID = p.ID
      )
      THEN COALESCE((
        SELECT SUM(pid2.AmountApplied)
        FROM tblpayment_invoice_distribution pid2
        WHERE pid2.PaymentID = p.ID AND pid2.IsAdvance = 0
      ), 0)
      ELSE p.PaymentAmount
    END
  ), 0) AS totalPaid
  FROM tblpayments p
  WHERE p.PaymentDate BETWEEN ? AND ?
    AND p.PaymentMethod != 'advance'
    AND LOWER(p.PaymentMethod) != 'orange_money'
";
$stmtPaidAmounts = $con->prepare($sqlPaidAmounts);
$stmtPaidAmounts->bind_param('ss', $startDateTime, $endDateTime);
$stmtPaidAmounts->execute();
$rowPaidAmounts = $stmtPaidAmounts->get_result()->fetch_assoc();
$totalPaid      = floatval($rowPaidAmounts['totalPaid']);
$stmtPaidAmounts->close();

// ─────────────────────────────────────────────────────────────────────────────
// 5a. VENTES FACTURÉES DIRECTEMENT EN ORANGE MONEY (depuis tblcustomer)
//     Ce sont les factures dont ModeofPayment = 'orange_money'
//     Le montant OM exact est dans tblpayments (inséré par cart.php)
//     On utilise tblcustomer pour le FinalAmount de la facture
// ─────────────────────────────────────────────────────────────────────────────
$sqlSalesOM = "
  SELECT
    COALESCE(SUM(cust.FinalAmount), 0) AS totalSalesOM,
    COUNT(*)                            AS countSalesOM
  FROM tblcustomer cust
  WHERE LOWER(cust.ModeofPayment) = 'orange_money'
    AND cust.BillingDate BETWEEN ? AND ?
    AND EXISTS (
      SELECT 1 FROM tblcart c
      WHERE c.BillingId = cust.BillingNumber
        AND c.IsCheckOut = '1'
    )
";
$stmtSalesOM = $con->prepare($sqlSalesOM);
$stmtSalesOM->bind_param('ss', $startDateTime, $endDateTime);
$stmtSalesOM->execute();
$rowSalesOM   = $stmtSalesOM->get_result()->fetch_assoc();
$totalSalesOM = floatval($rowSalesOM['totalSalesOM']);
$countSalesOM = intval($rowSalesOM['countSalesOM']);
$stmtSalesOM->close();

// ─────────────────────────────────────────────────────────────────────────────
// 5b. MONTANT EXACT ORANGE MONEY enregistré dans tblpayments (payment_method = orange_money)
//     Inclut :
//       - Le montant OM saisi lors de la facturation (cart.php → INSERT tblpayments)
//       - Les paiements OM reçus sur d'autres factures (paiements manuels)
// ─────────────────────────────────────────────────────────────────────────────
$sqlOrangeMoney = "
  SELECT
    COALESCE(SUM(p.PaymentAmount), 0) AS totalOM,
    COUNT(*)                           AS countOM
  FROM tblpayments p
  WHERE p.PaymentDate BETWEEN ? AND ?
    AND LOWER(p.PaymentMethod) = 'orange_money'
    AND p.ID NOT IN (
      SELECT DISTINCT pid.PaymentID
      FROM tblpayment_invoice_distribution pid
      WHERE pid.IsAdvance = 1
    )
";
$stmtOM = $con->prepare($sqlOrangeMoney);
$stmtOM->bind_param('ss', $startDateTime, $endDateTime);
$stmtOM->execute();
$rowOM   = $stmtOM->get_result()->fetch_assoc();
$totalOM = floatval($rowOM['totalOM']);
$countOM = intval($rowOM['countOM']);
$stmtOM->close();

// ─────────────────────────────────────────────────────────────────────────────
// 5c. MONTANT CASH enregistré dans tblpayments pour les factures OM
//     (quand le client paie une partie en OM et le reste en cash)
// ─────────────────────────────────────────────────────────────────────────────
$sqlCashFromOM = "
  SELECT COALESCE(SUM(p.PaymentAmount), 0) AS totalCashFromOM
  FROM tblpayments p
  WHERE p.PaymentDate BETWEEN ? AND ?
    AND LOWER(p.PaymentMethod) = 'cash'
    AND p.BillingNumber IN (
      SELECT CONVERT(cust.BillingNumber USING utf8mb4)
      FROM tblcustomer cust
      WHERE LOWER(cust.ModeofPayment) = 'orange_money'
    )
    AND p.ID NOT IN (
      SELECT DISTINCT pid.PaymentID
      FROM tblpayment_invoice_distribution pid
      WHERE pid.IsAdvance = 1
    )
";
$stmtCashFromOM = $con->prepare($sqlCashFromOM);
$stmtCashFromOM->bind_param('ss', $startDateTime, $endDateTime);
$stmtCashFromOM->execute();
$rowCashFromOM   = $stmtCashFromOM->get_result()->fetch_assoc();
$totalCashFromOM = floatval($rowCashFromOM['totalCashFromOM']);
$stmtCashFromOM->close();

// Totaux combinés Orange Money
// $totalOM = montant OM réel enregistré dans tblpayments (depuis cart.php)
// $countOM = nombre de paiements OM dans tblpayments
// Pour l'affichage "factures payées OM" on garde $countSalesOM / $totalSalesOM
$totalOMCombined = $totalOM; // Le vrai montant OM = ce qui est dans tblpayments avec method=orange_money
$countOMCombined = $countOM;

// ─────────────────────────────────────────────────────────────────────────────
// 6. Détail factures Orange Money (depuis tblcustomer)
// ─────────────────────────────────────────────────────────────────────────────
$sqlVentesOM = "
  SELECT
    cust.BillingNumber, cust.CustomerName, cust.MobileNumber,
    cust.BillingDate, cust.FinalAmount, cust.Paid, cust.Dues,
    COALESCE((
      SELECT SUM(p2.PaymentAmount)
      FROM tblpayments p2
      WHERE CONVERT(p2.BillingNumber USING utf8mb4) = CONVERT(cust.BillingNumber USING utf8mb4)
        AND LOWER(p2.PaymentMethod) = 'orange_money'
    ), 0) AS AmountOM,
    COALESCE((
      SELECT SUM(p3.PaymentAmount)
      FROM tblpayments p3
      WHERE CONVERT(p3.BillingNumber USING utf8mb4) = CONVERT(cust.BillingNumber USING utf8mb4)
        AND LOWER(p3.PaymentMethod) = 'cash'
    ), 0) AS AmountCash
  FROM tblcustomer cust
  WHERE LOWER(cust.ModeofPayment) = 'orange_money'
    AND cust.BillingDate BETWEEN ? AND ?
    AND EXISTS (
      SELECT 1 FROM tblcart c
      WHERE c.BillingId = cust.BillingNumber
        AND c.IsCheckOut = '1'
    )
  ORDER BY cust.BillingDate DESC
";
$stmtVentesOM = $con->prepare($sqlVentesOM);
$stmtVentesOM->bind_param('ss', $startDateTime, $endDateTime);
$stmtVentesOM->execute();
$resultVentesOM = $stmtVentesOM->get_result();
$ventesOM = [];
while ($row = $resultVentesOM->fetch_assoc()) $ventesOM[] = $row;
$stmtVentesOM->close();

// ─────────────────────────────────────────────────────────────────────────────
// 7. Transactions Orange Money détaillées via tblpayments
// ─────────────────────────────────────────────────────────────────────────────
$sqlOMTransactions = "
  SELECT
    p.ID, p.PaymentAmount, p.PaymentDate, p.PaymentMethod,
    p.ReferenceNumber, p.Comments, c.CustomerName, c.MobileNumber,
    p.BillingNumber
  FROM tblpayments p
  JOIN tblcustomer c ON p.CustomerID = c.ID
  WHERE p.PaymentDate BETWEEN ? AND ?
    AND LOWER(p.PaymentMethod) = 'orange_money'
    AND p.ID NOT IN (
      SELECT DISTINCT pid.PaymentID
      FROM tblpayment_invoice_distribution pid
      WHERE pid.IsAdvance = 1
    )
  ORDER BY p.PaymentDate DESC
";
$stmtOMTrans = $con->prepare($sqlOMTransactions);
$stmtOMTrans->bind_param('ss', $startDateTime, $endDateTime);
$stmtOMTrans->execute();
$resultOMTrans  = $stmtOMTrans->get_result();
$omTransactions = [];
while ($row = $resultOMTrans->fetch_assoc()) $omTransactions[] = $row;
$stmtOMTrans->close();

// ─────────────────────────────────────────────────────────────────────────────
// 8. Avances clients Orange Money
// ─────────────────────────────────────────────────────────────────────────────
$sqlOMAdvances = "
  SELECT
    ca.ID, ca.Amount, ca.BalanceAfter, ca.ProcessedDate, ca.AdvanceType,
    ca.ReferenceNumber, ca.Comments, ca.RelatedInvoice,
    cm.CustomerName, cm.CustomerContact
  FROM tbl_customer_advances ca
  JOIN tblcustomer_master cm ON ca.CustomerMasterID = cm.id
  WHERE ca.ProcessedDate BETWEEN ? AND ?
    AND LOWER(ca.PaymentMethod) = 'orange_money'
    AND ca.Status = 'active'
  ORDER BY ca.ProcessedDate DESC
";
$stmtOMAdv = $con->prepare($sqlOMAdvances);
$stmtOMAdv->bind_param('ss', $startDateTime, $endDateTime);
$stmtOMAdv->execute();
$resultOMAdv = $stmtOMAdv->get_result();
$omAdvances  = [];
$totalOMAdv  = 0;
while ($row = $resultOMAdv->fetch_assoc()) {
    $omAdvances[] = $row;
    if ($row['AdvanceType'] === 'deposit') $totalOMAdv += floatval($row['Amount']);
}
$stmtOMAdv->close();

// ─────────────────────────────────────────────────────────────────────────────
// 9. STATISTIQUES PAR MÉTHODE DE PAIEMENT (depuis tblpayments, hors avances)
// ─────────────────────────────────────────────────────────────────────────────
$sqlPaymentMethods = "
  SELECT p.PaymentMethod, COUNT(*) as count, SUM(p.PaymentAmount) as total
  FROM tblpayments p
  WHERE p.PaymentDate BETWEEN ? AND ?
    AND p.PaymentMethod != 'advance'
    AND p.ID NOT IN (
      SELECT DISTINCT pid.PaymentID
      FROM tblpayment_invoice_distribution pid
      WHERE pid.IsAdvance = 1
    )
  GROUP BY p.PaymentMethod
  ORDER BY total DESC
";
$stmtPaymentMethods = $con->prepare($sqlPaymentMethods);
$stmtPaymentMethods->bind_param('ss', $startDateTime, $endDateTime);
$stmtPaymentMethods->execute();
$resultPaymentMethods = $stmtPaymentMethods->get_result();
$paymentMethods = [];
while ($row = $resultPaymentMethods->fetch_assoc()) {
    $paymentMethods[$row['PaymentMethod']] = ['count' => $row['count'], 'total' => $row['total']];
}
$stmtPaymentMethods->close();

// ─────────────────────────────────────────────────────────────────────────────
// 10. DÉPÔTS / RETRAITS DE CAISSE
// ─────────────────────────────────────────────────────────────────────────────
$sqlTransactions = "
  SELECT
    COALESCE(SUM(CASE WHEN TransType='IN'  THEN Amount ELSE 0 END), 0) AS totalDeposits,
    COALESCE(SUM(CASE WHEN TransType='OUT' THEN Amount ELSE 0 END), 0) AS totalWithdrawals
  FROM tblcashtransactions WHERE TransDate BETWEEN ? AND ?
";
$stmtTransactions = $con->prepare($sqlTransactions);
$stmtTransactions->bind_param('ss', $startDateTime, $endDateTime);
$stmtTransactions->execute();
$rowTransactions  = $stmtTransactions->get_result()->fetch_assoc();
$totalDeposits    = floatval($rowTransactions['totalDeposits']);
$totalWithdrawals = floatval($rowTransactions['totalWithdrawals']);
$stmtTransactions->close();

// ─────────────────────────────────────────────────────────────────────────────
// 11. AVANCES CLIENTS (globales)
// ─────────────────────────────────────────────────────────────────────────────
$sqlAdvances = "
  SELECT
    COALESCE(SUM(CASE WHEN AdvanceType='deposit' THEN Amount          ELSE 0 END), 0) AS totalAdvanceDeposits,
    COALESCE(SUM(CASE WHEN AdvanceType='usage'   THEN ABS(Amount)     ELSE 0 END), 0) AS totalAdvanceUsage,
    COALESCE(SUM(CASE WHEN AdvanceType='refund'  THEN ABS(Amount)     ELSE 0 END), 0) AS totalAdvanceRefunds
  FROM tbl_customer_advances
  WHERE ProcessedDate BETWEEN ? AND ? AND Status = 'active'
    AND COALESCE(PaymentMethod, '') <> 'retour' -- avance issue d'un retour : aucun argent encaissé
";
$stmtAdvances = $con->prepare($sqlAdvances);
$stmtAdvances->bind_param('ss', $startDateTime, $endDateTime);
$stmtAdvances->execute();
$rowAdvances          = $stmtAdvances->get_result()->fetch_assoc();
$totalAdvanceDeposits = floatval($rowAdvances['totalAdvanceDeposits']);
$totalAdvanceUsage    = floatval($rowAdvances['totalAdvanceUsage']);
$totalAdvanceRefunds  = floatval($rowAdvances['totalAdvanceRefunds']);
$stmtAdvances->close();

// ─────────────────────────────────────────────────────────────────────────────
// 12. RETOURS
//
//     ✅ CORRECTIF : un retour sur une facture À TERME (credit) ne doit PAS
//     impacter la caisse, car aucun cash n'était encore entré au moment de
//     la vente (Paid=0 ou partiel, Dues>0) — seule la dette du client est
//     réduite (voir product-return.php). Seuls les retours sur des factures
//     déjà réglées en espèces / OM / etc. représentent une vraie sortie de
//     caisse. On joint donc tblreturns à tblcustomer (via BillingNumber) et
//     on exclut les retours dont la facture d'origine est en ModeofPayment
//     = 'credit'. Le LEFT JOIN (au lieu d'un INNER JOIN) garde le comptage
//     d'origine si la facture source a été supprimée entre-temps.
// ─────────────────────────────────────────────────────────────────────────────
$sqlReturns = "
  SELECT COALESCE(SUM(
    CASE
      WHEN r.ReturnPrice IS NOT NULL AND r.ReturnPrice > 0 THEN r.ReturnPrice
      ELSE r.Quantity * COALESCE(
        (SELECT c.Price FROM tblcart c WHERE c.BillingId = r.BillingNumber AND c.ProductId = r.ProductID ORDER BY c.ID DESC LIMIT 1),
        (SELECT cc.Price FROM tblcreditcart cc WHERE cc.BillingId = r.BillingNumber AND cc.ProductId = r.ProductID ORDER BY cc.ID DESC LIMIT 1),
        (SELECT p.Price FROM tblproducts p WHERE p.ID = r.ProductID)
      )
    END
  ), 0) AS totalReturns
  FROM tblreturns r
  LEFT JOIN tblcustomer cust ON cust.BillingNumber = r.BillingNumber
  WHERE r.ReturnDate BETWEEN ? AND ?
    AND (cust.BillingNumber IS NULL OR LOWER(cust.ModeofPayment) != 'credit')
    AND NOT EXISTS (SELECT 1 FROM tbl_customer_advances ra WHERE ra.PaymentMethod = 'retour' AND ra.Status = 'active' AND ra.RelatedInvoice = r.BillingNumber COLLATE utf8mb4_unicode_ci AND CONCAT('-', SUBSTRING(ra.ReferenceNumber, 5), '-') LIKE CONCAT('%-', r.ID, '-%')) -- retour mis en avance : pas de sortie de caisse
";
$stmtReturns = $con->prepare($sqlReturns);
$stmtReturns->bind_param('ss', $startDateTime, $endDateTime);
$stmtReturns->execute();
$rowReturns   = $stmtReturns->get_result()->fetch_assoc();
$totalReturns = floatval($rowReturns['totalReturns']);
$stmtReturns->close();

// ─────────────────────────────────────────────────────────────────────────────
// 13. SOLDE FINAL
//     Entrées  : ventes régulières + ventes OM (FinalAmount) + paiements reçus cash
//              + cash complémentaire des factures OM mixtes + dépôts caisse + dépôts avances
//     Sorties  : retraits + retours + remboursements avances
//
//     NB : $totalSalesRegular exclut déjà les factures OM
//          $totalSalesOM = FinalAmount total des factures ModeofPayment='orange_money'
//          $totalPaid    = paiements reçus (hors avances, hors OM) depuis tblpayments
//          $totalCashFromOM = complément cash sur factures OM (déjà dans $totalPaid si
//                            PaymentMethod='cash', mais on le distingue pour info)
// ─────────────────────────────────────────────────────────────────────────────
$netBalance = ($totalSalesRegular + $totalOM + $totalPaid + $totalDeposits + $totalAdvanceDeposits)
            - ($totalWithdrawals + $totalReturns + $totalAdvanceRefunds);

// Total entrées affiché
$totalEntrees = $totalSalesRegular + $totalOM + $totalPaid + $totalAdvanceDeposits + $totalDeposits;
$totalSorties = $totalWithdrawals + $totalReturns + $totalAdvanceRefunds;

// ─────────────────────────────────────────────────────────────────────────────
// 14. LISTE UNIFIÉE DES TRANSACTIONS (10 blocs UNION ALL = 20 paramètres)
// ─────────────────────────────────────────────────────────────────────────────
// Utilisateur ayant réalisé la vente : AdminID du panier de la facture (tblcart / tblcreditcart)
function sqlSaleUser($billingExpr, $convert = false) {
    $a = $convert ? "CONVERT(c9.BillingId USING utf8mb4) = CONVERT($billingExpr USING utf8mb4)" : "c9.BillingId = $billingExpr";
    $b = $convert ? "CONVERT(cc9.BillingId USING utf8mb4) = CONVERT($billingExpr USING utf8mb4)" : "cc9.BillingId = $billingExpr";
    return "(SELECT CONVERT(ad9.AdminName USING utf8mb4) FROM tbladmin ad9 WHERE ad9.ID = COALESCE("
         . "(SELECT c9.AdminID FROM tblcart c9 WHERE $a LIMIT 1),"
         . "(SELECT cc9.AdminID FROM tblcreditcart cc9 WHERE $b LIMIT 1)) LIMIT 1)";
}
$uSale = sqlSaleUser('cust.BillingNumber');
$uPay  = sqlSaleUser('p.BillingNumber', true);
$uAdv  = "(SELECT CONVERT(ad8.AdminName USING utf8mb4) FROM tbladmin ad8 WHERE ad8.ID = ca.ProcessedBy LIMIT 1)";

$sqlList = "
  -- 1. Ventes régulières (SANS Orange Money, SANS avance, SANS crédit)
  SELECT 'Vente' AS Type, cust.FinalAmount AS Amount,
       cust.BillingDate AS Date,
       CONVERT(CONCAT('Facture #', cust.BillingNumber, ' - ', cust.CustomerName) USING utf8mb4) AS Comment,
       cust.BillingNumber AS InvoiceNo, " . $uSale . " AS UserName
  FROM tblcustomer cust
  JOIN tblcart c ON c.BillingId = cust.BillingNumber
  WHERE c.IsCheckOut='1'
    AND cust.BillingDate BETWEEN ? AND ?
    AND cust.ModeofPayment != 'credit'
    AND cust.ModeofPayment != 'advance'
    AND LOWER(cust.ModeofPayment) != 'orange_money'
  GROUP BY cust.BillingNumber

  UNION ALL

  -- 2. Ventes Orange Money (distinguées)
  SELECT 'Vente Orange Money' AS Type, cust.FinalAmount AS Amount,
       cust.BillingDate AS Date,
       CONVERT(CONCAT('Facture #', cust.BillingNumber, ' - ', cust.CustomerName, ' (Orange Money)') USING utf8mb4) AS Comment,
       cust.BillingNumber AS InvoiceNo, " . $uSale . " AS UserName
  FROM tblcustomer cust
  JOIN tblcart c ON c.BillingId = cust.BillingNumber
  WHERE c.IsCheckOut='1'
    AND cust.BillingDate BETWEEN ? AND ?
    AND LOWER(cust.ModeofPayment) = 'orange_money'
  GROUP BY cust.BillingNumber

  UNION ALL

  -- 3. Ventes Avance
  SELECT 'Vente Avance' AS Type, cust.FinalAmount AS Amount,
       cust.BillingDate AS Date,
       CONVERT(CONCAT('Facture #', cust.BillingNumber, ' - ', cust.CustomerName, ' (AVANCE)') USING utf8mb4) AS Comment,
       cust.BillingNumber AS InvoiceNo, " . $uSale . " AS UserName
  FROM tblcustomer cust
  JOIN tblcart c ON c.BillingId = cust.BillingNumber
  WHERE c.IsCheckOut='1'
    AND cust.BillingDate BETWEEN ? AND ?
    AND cust.ModeofPayment = 'advance'
  GROUP BY cust.BillingNumber

  UNION ALL

  -- 4. Ventes à Terme
  SELECT 'Vente a Terme' AS Type, cust.FinalAmount AS Amount,
       cust.BillingDate AS Date,
       CONVERT(CONCAT('Facture #', cust.BillingNumber, ' - ', cust.CustomerName) USING utf8mb4) AS Comment,
       cust.BillingNumber AS InvoiceNo, " . $uSale . " AS UserName
  FROM tblcustomer cust
  JOIN tblcart c ON c.BillingId = cust.BillingNumber
  WHERE c.IsCheckOut='1'
    AND cust.BillingDate BETWEEN ? AND ?
    AND cust.ModeofPayment = 'credit'
  GROUP BY cust.BillingNumber

  UNION ALL

  -- 5. Paiements clients (cash/virement/etc., hors avances, hors OM)
  -- ✅ CORRECTIF : Amount = uniquement la part appliquée aux factures
  -- (lignes de tblpayment_invoice_distribution avec IsAdvance=0). Avant, un
  -- paiement mixte (règlement de dette + excédent transformé en avance)
  -- était entièrement exclu dès qu'une seule de ses lignes de répartition
  -- était une avance, faisant disparaître la part réellement encaissée
  -- pour régler la dette. On garde un repli sur PaymentAmount pour les
  -- anciens paiements sans ligne de distribution.
  SELECT 'Paiement Client' AS Type,
       CASE
         WHEN EXISTS (
           SELECT 1 FROM tblpayment_invoice_distribution pid
           WHERE pid.PaymentID = p.ID
         )
         THEN COALESCE((
           SELECT SUM(pid2.AmountApplied)
           FROM tblpayment_invoice_distribution pid2
           WHERE pid2.PaymentID = p.ID AND pid2.IsAdvance = 0
         ), 0)
         ELSE p.PaymentAmount
       END AS Amount,
       p.PaymentDate AS Date,
       CONVERT(CONCAT(c.CustomerName, ' (', p.PaymentMethod,
          CASE WHEN p.ReferenceNumber IS NOT NULL AND p.ReferenceNumber != ''
               THEN CONCAT(', Ref: ', p.ReferenceNumber)
               ELSE ''
          END, ')') USING utf8mb4) AS Comment,
       CONVERT(p.BillingNumber USING utf8mb4) AS InvoiceNo, " . $uPay . " AS UserName
  FROM tblpayments p
  JOIN tblcustomer c ON p.CustomerID = c.ID
  WHERE p.PaymentDate BETWEEN ? AND ?
    AND p.PaymentMethod != 'advance'
    AND LOWER(p.PaymentMethod) != 'orange_money'
    AND (
      NOT EXISTS (
        SELECT 1 FROM tblpayment_invoice_distribution pid
        WHERE pid.PaymentID = p.ID
      )
      OR EXISTS (
        SELECT 1 FROM tblpayment_invoice_distribution pid
        WHERE pid.PaymentID = p.ID AND pid.IsAdvance = 0
      )
    )

  UNION ALL

  -- 6. Paiements Orange Money via tblpayments
  SELECT 'Paiement OM Recu' AS Type, p.PaymentAmount AS Amount,
       p.PaymentDate AS Date,
       CONVERT(CONCAT(c.CustomerName, ' - Facture #', p.BillingNumber, ' (Orange Money',
          CASE WHEN p.ReferenceNumber IS NOT NULL AND p.ReferenceNumber != ''
               THEN CONCAT(', Ref: ', p.ReferenceNumber)
               ELSE ''
          END, ')') USING utf8mb4) AS Comment,
       CONVERT(p.BillingNumber USING utf8mb4) AS InvoiceNo, " . $uPay . " AS UserName
  FROM tblpayments p
  JOIN tblcustomer c ON p.CustomerID = c.ID
  WHERE p.PaymentDate BETWEEN ? AND ?
    AND LOWER(p.PaymentMethod) = 'orange_money'
    AND p.ID NOT IN (
      SELECT DISTINCT pid.PaymentID
      FROM tblpayment_invoice_distribution pid
      WHERE pid.IsAdvance = 1
    )

  UNION ALL

  -- 7. Caisse (dépôts/retraits)
  SELECT
    CASE WHEN TransType='IN' THEN 'Depot' WHEN TransType='OUT' THEN 'Retrait' ELSE TransType END AS Type,
    Amount, TransDate AS Date,
    CONVERT(COALESCE(Comments, '') USING utf8mb4) AS Comment,
    CONVERT('' USING utf8mb4) AS InvoiceNo, CONVERT('' USING utf8mb4) AS UserName
  FROM tblcashtransactions WHERE TransDate BETWEEN ? AND ?

  UNION ALL

  -- 8. Dépôts avances
  SELECT 'Depot Avance' AS Type, ca.Amount AS Amount,
       ca.ProcessedDate AS Date,
       CONVERT(CONCAT(cm.CustomerName, ' - ', ca.PaymentMethod,
          CASE WHEN ca.Comments IS NOT NULL AND ca.Comments != '' THEN CONCAT(' (', ca.Comments, ')') ELSE '' END)
       USING utf8mb4) AS Comment,
       CONVERT('' USING utf8mb4) AS InvoiceNo, " . $uAdv . " AS UserName
  FROM tbl_customer_advances ca
  JOIN tblcustomer_master cm ON ca.CustomerMasterID = cm.id
  WHERE ca.ProcessedDate BETWEEN ? AND ?
    AND ca.AdvanceType = 'deposit' AND ca.Status = 'active'
    AND COALESCE(ca.PaymentMethod, '') <> 'retour' -- retour mis en avance : hors caisse, pas dans la liste

  UNION ALL

  -- 9. Utilisations avances
  SELECT 'Utilisation Avance' AS Type, ABS(ca.Amount) AS Amount,
       ca.ProcessedDate AS Date,
       CONVERT(CONCAT(cm.CustomerName,
          CASE WHEN ca.RelatedInvoice IS NOT NULL AND ca.RelatedInvoice != '' THEN CONCAT(' - Facture #', ca.RelatedInvoice) ELSE '' END,
          CASE WHEN ca.Comments IS NOT NULL AND ca.Comments != '' THEN CONCAT(' (', ca.Comments, ')') ELSE '' END)
       USING utf8mb4) AS Comment,
       CONVERT(COALESCE(ca.RelatedInvoice,'') USING utf8mb4) AS InvoiceNo, " . $uAdv . " AS UserName
  FROM tbl_customer_advances ca
  JOIN tblcustomer_master cm ON ca.CustomerMasterID = cm.id
  WHERE ca.ProcessedDate BETWEEN ? AND ?
    AND ca.AdvanceType = 'usage' AND ca.Status = 'active'

  UNION ALL

  -- 10. Remboursements avances
  SELECT 'Remboursement Avance' AS Type, ABS(ca.Amount) AS Amount,
       ca.ProcessedDate AS Date,
       CONVERT(CONCAT(cm.CustomerName, ' - ', ca.PaymentMethod,
          CASE WHEN ca.Comments IS NOT NULL AND ca.Comments != '' THEN CONCAT(' (', ca.Comments, ')') ELSE '' END)
       USING utf8mb4) AS Comment,
       CONVERT('' USING utf8mb4) AS InvoiceNo, " . $uAdv . " AS UserName
  FROM tbl_customer_advances ca
  JOIN tblcustomer_master cm ON ca.CustomerMasterID = cm.id
  WHERE ca.ProcessedDate BETWEEN ? AND ?
    AND ca.AdvanceType = 'refund' AND ca.Status = 'active'

  UNION ALL

  -- 11. Retours
  SELECT 'Retour' AS Type,
     CASE
       WHEN r.ReturnPrice IS NOT NULL AND r.ReturnPrice > 0 THEN r.ReturnPrice
       ELSE r.Quantity * COALESCE(
         (SELECT c.Price FROM tblcart c WHERE c.BillingId = r.BillingNumber AND c.ProductId = r.ProductID ORDER BY c.ID DESC LIMIT 1),
         (SELECT cc.Price FROM tblcreditcart cc WHERE cc.BillingId = r.BillingNumber AND cc.ProductId = r.ProductID ORDER BY cc.ID DESC LIMIT 1),
         (SELECT p.Price FROM tblproducts p WHERE p.ID = r.ProductID)
       )
     END AS Amount,
     r.ReturnDate AS Date,
     CONVERT(CONCAT('Facture #', r.BillingNumber, ' - ', COALESCE(r.Reason,'')) USING utf8mb4) AS Comment,
     CONVERT(r.BillingNumber USING utf8mb4) AS InvoiceNo, " . sqlSaleUser('r.BillingNumber', true) . " AS UserName
  FROM tblreturns r WHERE r.ReturnDate BETWEEN ? AND ?
    AND NOT EXISTS (SELECT 1 FROM tbl_customer_advances ra WHERE ra.PaymentMethod = 'retour' AND ra.Status = 'active' AND ra.RelatedInvoice = r.BillingNumber COLLATE utf8mb4_unicode_ci AND CONCAT('-', SUBSTRING(ra.ReferenceNumber, 5), '-') LIKE CONCAT('%-', r.ID, '-%')) -- retour mis en avance : hors caisse, pas dans la liste

  ORDER BY Date DESC
";

$stmtList = $con->prepare($sqlList);
// 11 blocs × 2 params = 22 paramètres
$stmtList->bind_param(
    'ssssssssssssssssssssss',
    $startDateTime, $endDateTime, // 1. Vente régulière
    $startDateTime, $endDateTime, // 2. Vente Orange Money
    $startDateTime, $endDateTime, // 3. Vente Avance
    $startDateTime, $endDateTime, // 4. Vente à Terme
    $startDateTime, $endDateTime, // 5. Paiement Client (hors OM)
    $startDateTime, $endDateTime, // 6. Paiement OM Reçu
    $startDateTime, $endDateTime, // 7. Caisse
    $startDateTime, $endDateTime, // 8. Dépôt Avance
    $startDateTime, $endDateTime, // 9. Utilisation Avance
    $startDateTime, $endDateTime, // 10. Remboursement Avance
    $startDateTime, $endDateTime  // 11. Retour
);
$stmtList->execute();
$resultList = $stmtList->get_result();

// ─────────────────────────────────────────────────────────────────────────────
// 15. STATISTIQUES PAR PRODUIT
// ─────────────────────────────────────────────────────────────────────────────
$sqlProducts = "
  SELECT
    p.ID, p.ProductName,
    COALESCE(cat.CategoryName, 'N/A') AS CategoryName,
    p.BrandName, p.Stock AS initial_stock,
    COALESCE((
      SELECT SUM(c.ProductQty) FROM tblcart c
      INNER JOIN tblcustomer cust ON cust.BillingNumber = c.BillingId
      WHERE c.ProductId = p.ID AND c.IsCheckOut = 1
        AND cust.BillingDate BETWEEN ? AND ?
        AND cust.ModeofPayment != 'credit' AND cust.ModeofPayment != 'advance'
    ), 0) +
    COALESCE((
      SELECT SUM(cc.ProductQty) FROM tblcreditcart cc
      WHERE cc.ProductId = p.ID AND cc.IsCheckOut = 1 AND cc.CartDate BETWEEN ? AND ?
    ), 0) AS sold_qty,
    COALESCE((SELECT SUM(Quantity) FROM tblreturns WHERE ProductID = p.ID AND ReturnDate BETWEEN ? AND ?), 0) AS returned_qty,
    p.Price,
    COALESCE((
      SELECT SUM(c.ProductQty * c.Price) FROM tblcart c
      INNER JOIN tblcustomer cust ON cust.BillingNumber = c.BillingId
      WHERE c.ProductId = p.ID AND c.IsCheckOut = 1
        AND cust.BillingDate BETWEEN ? AND ?
        AND cust.ModeofPayment != 'credit' AND cust.ModeofPayment != 'advance'
    ), 0) +
    COALESCE((
      SELECT SUM(cc.ProductQty * cc.Price) FROM tblcreditcart cc
      WHERE cc.ProductId = p.ID AND cc.IsCheckOut = 1 AND cc.CartDate BETWEEN ? AND ?
    ), 0) AS total_sales
  FROM tblproducts p
  LEFT JOIN tblcategory cat ON cat.ID = p.CatID
  WHERE (
    EXISTS (
      SELECT 1 FROM tblcart c
      INNER JOIN tblcustomer cust ON cust.BillingNumber = c.BillingId
      WHERE c.ProductId = p.ID AND c.IsCheckOut = 1
        AND cust.BillingDate BETWEEN ? AND ?
        AND cust.ModeofPayment != 'credit' AND cust.ModeofPayment != 'advance'
    )
    OR EXISTS (
      SELECT 1 FROM tblcreditcart cc
      WHERE cc.ProductId = p.ID AND cc.IsCheckOut = 1 AND cc.CartDate BETWEEN ? AND ?
    )
  )
  ORDER BY total_sales DESC
";
$stmtProducts = $con->prepare($sqlProducts);
$stmtProducts->bind_param(
    'ssssssssssssss',
    $startDateTime, $endDateTime,
    $startDateTime, $endDateTime,
    $startDateTime, $endDateTime,
    $startDateTime, $endDateTime,
    $startDateTime, $endDateTime,
    $startDateTime, $endDateTime,
    $startDateTime, $endDateTime
);
$stmtProducts->execute();
$resultProducts = $stmtProducts->get_result();

// ═════════════════════════════════════════════════════════════════════════════
// A) Export PDF
// ═════════════════════════════════════════════════════════════════════════════
if ($export === 'pdf' && $dompdf_available) {
    $dompdf = new Dompdf();
    ob_start();
    ?>
    <style>
        body { font-family: Arial, sans-serif; font-size: 12px; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 20px; }
        th, td { border: 1px solid #ddd; padding: 8px; text-align: left; }
        th { background-color: #f2f2f2; }
        h2 { color: #333; }
        .text-right { text-align: right; }
        .om-section { background-color: #fff3e0; border: 2px solid #ff6600; padding: 10px; margin-bottom: 15px; }
        .om-row { background-color: #fff3e0; }
        .om-total { font-weight: bold; color: #ff6600; }
    </style>
    <h2>Rapport Financier du <?php echo date('d/m/Y', strtotime($start)); ?> au <?php echo date('d/m/Y', strtotime($end)); ?></h2>
    <div class="summary">
        <h3>Résumé</h3>
        <table>
            <tr><th>Ventes régulières (hors avances, hors OM, hors crédit)</th><td class="text-right"><?php echo number_format($totalSalesRegular, 2); ?></td></tr>
            <tr><th>Ventes avec Avances (informatif)</th><td class="text-right" style="color:#856404;font-style:italic"><?php echo number_format($totalSalesAdvance, 2); ?></td></tr>
            <tr><th>Paiements reçus des clients (cash/virement, hors OM, hors avances)</th><td class="text-right"><?php echo number_format($totalPaid, 2); ?></td></tr>
            <tr style="background:#fff3e0">
                <th>🟠 Total Orange Money (factures OM + paiements OM reçus)</th>
                <td class="text-right om-total">
                    <?php echo number_format($totalSalesOM, 2); ?> GNF (<?php echo $countSalesOM; ?> facture(s))
                    + <?php echo number_format($totalOM, 2); ?> GNF (<?php echo $countOM; ?> paiement(s) reçu(s))
                    <?php if ($totalOMAdv > 0): ?><br>+ <?php echo number_format($totalOMAdv, 2); ?> GNF avances OM<?php endif; ?>
                </td>
            </tr>
            <?php if ($totalCashFromOM > 0): ?>
            <tr><th>💵 Complément cash sur factures OM (inclus dans caisse)</th><td class="text-right"><?php echo number_format($totalCashFromOM, 2); ?></td></tr>
            <?php endif; ?>
            <tr><th>Dépôts caisse</th><td class="text-right"><?php echo number_format($totalDeposits, 2); ?></td></tr>
            <tr><th>Dépôts avances clients</th><td class="text-right"><?php echo number_format($totalAdvanceDeposits, 2); ?></td></tr>
            <tr><th><strong>TOTAL ENTRÉES</strong></th><td class="text-right"><strong><?php echo number_format($totalEntrees, 2); ?></strong></td></tr>
            <tr><th>Retraits caisse</th><td class="text-right"><?php echo number_format($totalWithdrawals, 2); ?></td></tr>
            <tr><th>Retours produits</th><td class="text-right"><?php echo number_format($totalReturns, 2); ?></td></tr>
            <tr><th>Remboursements avances</th><td class="text-right"><?php echo number_format($totalAdvanceRefunds, 2); ?></td></tr>
            <tr><th><strong>TOTAL SORTIES</strong></th><td class="text-right"><strong><?php echo number_format($totalSorties, 2); ?></strong></td></tr>
            <tr><th>Ventes à terme (informatif)</th><td class="text-right"><?php echo number_format($totalSalesCredit, 2); ?></td></tr>
            <tr><th><strong>SOLDE FINAL</strong></th><td class="text-right"><strong><?php echo number_format($netBalance, 2); ?></strong></td></tr>
        </table>
    </div>
    <?php if ($countSalesOM > 0 || count($omTransactions) > 0 || count($omAdvances) > 0): ?>
    <div class="om-section">
        <h3>🟠 Transactions Orange Money détaillées</h3>
        <?php if (count($ventesOM) > 0): ?>
        <h4>Factures émises payées en Orange Money</h4>
        <table>
            <tr><th>#</th><th>Date</th><th>Client</th><th>Téléphone</th><th>Facture</th><th>Total facture</th><th>Dont OM</th><th>Dont Cash</th></tr>
            <?php foreach ($ventesOM as $i => $v): ?>
            <tr class="om-row">
                <td><?php echo $i + 1; ?></td>
                <td><?php echo date('d/m/Y H:i', strtotime($v['BillingDate'])); ?></td>
                <td><?php echo htmlspecialchars($v['CustomerName']); ?></td>
                <td><?php echo htmlspecialchars($v['MobileNumber']); ?></td>
                <td><?php echo htmlspecialchars($v['BillingNumber']); ?></td>
                <td class="text-right"><?php echo number_format($v['FinalAmount'], 2); ?></td>
                <td class="text-right om-total"><?php echo number_format($v['AmountOM'], 2); ?></td>
                <td class="text-right"><?php echo number_format($v['AmountCash'], 2); ?></td>
            </tr>
            <?php endforeach; ?>
        </table>
        <?php endif; ?>
        <?php if (count($omTransactions) > 0): ?>
        <h4>Paiements reçus via Orange Money</h4>
        <table>
            <tr><th>#</th><th>Date</th><th>Client</th><th>Facture</th><th>Montant</th><th>Référence</th></tr>
            <?php foreach ($omTransactions as $i => $t): ?>
            <tr>
                <td><?php echo $i + 1; ?></td>
                <td><?php echo date('d/m/Y H:i', strtotime($t['PaymentDate'])); ?></td>
                <td><?php echo htmlspecialchars($t['CustomerName']); ?></td>
                <td><?php echo htmlspecialchars($t['BillingNumber']); ?></td>
                <td class="text-right"><?php echo number_format($t['PaymentAmount'], 2); ?></td>
                <td><?php echo htmlspecialchars($t['ReferenceNumber'] ?? '—'); ?></td>
            </tr>
            <?php endforeach; ?>
        </table>
        <?php endif; ?>
        <?php if (count($omAdvances) > 0): ?>
        <h4>Avances clients (Orange Money)</h4>
        <table>
            <tr><th>#</th><th>Date</th><th>Client</th><th>Type</th><th>Montant</th><th>Solde après</th></tr>
            <?php foreach ($omAdvances as $i => $a): ?>
            <tr>
                <td><?php echo $i + 1; ?></td>
                <td><?php echo date('d/m/Y H:i', strtotime($a['ProcessedDate'])); ?></td>
                <td><?php echo htmlspecialchars($a['CustomerName']); ?></td>
                <td><?php echo htmlspecialchars($a['AdvanceType']); ?></td>
                <td class="text-right"><?php echo number_format($a['Amount'], 2); ?></td>
                <td class="text-right"><?php echo number_format($a['BalanceAfter'], 2); ?></td>
            </tr>
            <?php endforeach; ?>
        </table>
        <?php endif; ?>
    </div>
    <?php endif; ?>
    <h3>Transactions détaillées</h3>
    <table>
        <tr><th>#</th><th>Type</th><th>Montant</th><th>Date</th><th>Commentaire</th></tr>
        <?php $cnt = 1; $resultList->data_seek(0);
        while ($row = $resultList->fetch_assoc()): ?>
        <tr <?php if (in_array($row['Type'], ['Vente Orange Money','Paiement OM Recu'])) echo 'style="background:#fff3e0"'; ?>>
            <td><?php echo $cnt++; ?></td>
            <td><?php echo $row['Type']; ?></td>
            <td class="text-right"><?php echo number_format($row['Amount'], 2); ?></td>
            <td><?php echo date('d/m/Y H:i', strtotime($row['Date'])); ?></td>
            <td><?php echo htmlspecialchars($row['Comment']); ?></td>
        </tr>
        <?php endwhile; ?>
    </table>
    <h3>Produits Vendus</h3>
    <table>
        <tr><th>#</th><th>Produit</th><th>Catégorie</th><th>Qté Vendue</th><th>Retours</th><th>Ventes Totales</th></tr>
        <?php $cnt = 1; $resultProducts->data_seek(0);
        while ($row = $resultProducts->fetch_assoc()): ?>
        <tr>
            <td><?php echo $cnt++; ?></td>
            <td><?php echo htmlspecialchars($row['ProductName']); ?></td>
            <td><?php echo htmlspecialchars($row['CategoryName']); ?></td>
            <td><?php echo number_format($row['sold_qty'], 2); ?></td>
            <td><?php echo number_format($row['returned_qty'], 2); ?></td>
            <td class="text-right"><?php echo number_format($row['total_sales'], 2); ?></td>
        </tr>
        <?php endwhile; ?>
    </table>
    <?php
    $html = ob_get_clean();
    $dompdf->loadHtml($html);
    $dompdf->setPaper('A4', 'portrait');
    $dompdf->render();
    $dompdf->stream("rapport_financier_" . date('Ymd') . ".pdf", ["Attachment" => true]);
    exit;
}

// ═════════════════════════════════════════════════════════════════════════════
// B) Export Excel
// ═════════════════════════════════════════════════════════════════════════════
if ($export === 'excel') {
    $filename = "rapport_financier_" . date('Ymd') . ".xls";
    header("Content-Type: application/vnd.ms-excel");
    header("Content-Disposition: attachment; filename=\"$filename\"");
    header("Cache-Control: max-age=0");
    echo '<style>table{border-collapse:collapse;}th,td{border:1px solid black;padding:5px;}th{background-color:#f2f2f2;}.text-right{text-align:right;}.om-row{background-color:#fff3e0;}</style>';
    echo "<h2>Rapport Financier du " . date('d/m/Y', strtotime($start)) . " au " . date('d/m/Y', strtotime($end)) . "</h2>";
    echo "<h3>Résumé</h3><table border='1'>";
    echo "<tr><th>Ventes régulières (hors avances, hors OM, hors crédit)</th><td class='text-right'>" . number_format($totalSalesRegular, 2) . "</td></tr>";
    echo "<tr><th>Paiements reçus cash/virement (hors OM, hors avances)</th><td class='text-right'>" . number_format($totalPaid, 2) . "</td></tr>";
    echo "<tr class='om-row'><th>🟠 Factures OM (" . $countSalesOM . " facture(s))</th><td class='text-right'>" . number_format($totalSalesOM, 2) . " GNF</td></tr>";
    echo "<tr class='om-row'><th>🟠 Paiements OM reçus (" . $countOM . " paiement(s))</th><td class='text-right'>" . number_format($totalOM, 2) . " GNF</td></tr>";
    if ($totalCashFromOM > 0) echo "<tr><th>💵 Complément cash sur factures OM</th><td class='text-right'>" . number_format($totalCashFromOM, 2) . "</td></tr>";
    echo "<tr><th>Dépôts caisse</th><td class='text-right'>" . number_format($totalDeposits, 2) . "</td></tr>";
    echo "<tr><th>Dépôts avances</th><td class='text-right'>" . number_format($totalAdvanceDeposits, 2) . "</td></tr>";
    echo "<tr><th>TOTAL ENTRÉES</th><td class='text-right'>" . number_format($totalEntrees, 2) . "</td></tr>";
    echo "<tr><th>Retraits</th><td class='text-right'>" . number_format($totalWithdrawals, 2) . "</td></tr>";
    echo "<tr><th>Retours</th><td class='text-right'>" . number_format($totalReturns, 2) . "</td></tr>";
    echo "<tr><th>Remboursements avances</th><td class='text-right'>" . number_format($totalAdvanceRefunds, 2) . "</td></tr>";
    echo "<tr><th>TOTAL SORTIES</th><td class='text-right'>" . number_format($totalSorties, 2) . "</td></tr>";
    echo "<tr><th>SOLDE FINAL</th><td class='text-right'>" . number_format($netBalance, 2) . "</td></tr>";
    echo "</table>";

    if ($countSalesOM > 0 || count($omTransactions) > 0 || count($omAdvances) > 0) {
        echo "<h3>🟠 Transactions Orange Money</h3>";
        if (count($ventesOM) > 0) {
            echo "<h4>Factures émises payées en Orange Money</h4><table border='1'>";
            echo "<tr><th>#</th><th>Date</th><th>Client</th><th>Téléphone</th><th>Facture</th><th>Total</th><th>Dont OM</th><th>Dont Cash</th></tr>";
            foreach ($ventesOM as $i => $v) {
                echo "<tr class='om-row'><td>" . ($i + 1) . "</td><td>" . date('d/m/Y H:i', strtotime($v['BillingDate'])) . "</td><td>" . htmlspecialchars($v['CustomerName']) . "</td><td>" . htmlspecialchars($v['MobileNumber']) . "</td><td>" . htmlspecialchars($v['BillingNumber']) . "</td><td class='text-right'>" . number_format($v['FinalAmount'], 2) . "</td><td class='text-right'>" . number_format($v['AmountOM'], 2) . "</td><td class='text-right'>" . number_format($v['AmountCash'], 2) . "</td></tr>";
            }
            echo "</table>";
        }
        if (count($omTransactions) > 0) {
            echo "<h4>Paiements reçus via Orange Money</h4><table border='1'>";
            echo "<tr><th>#</th><th>Date</th><th>Client</th><th>Facture</th><th>Montant</th><th>Référence</th></tr>";
            foreach ($omTransactions as $i => $t) {
                echo "<tr><td>" . ($i + 1) . "</td><td>" . date('d/m/Y H:i', strtotime($t['PaymentDate'])) . "</td><td>" . htmlspecialchars($t['CustomerName']) . "</td><td>" . htmlspecialchars($t['BillingNumber']) . "</td><td class='text-right'>" . number_format($t['PaymentAmount'], 2) . "</td><td>" . htmlspecialchars($t['ReferenceNumber'] ?? '—') . "</td></tr>";
            }
            echo "</table>";
        }
        if (count($omAdvances) > 0) {
            echo "<h4>Avances clients (Orange Money)</h4><table border='1'>";
            echo "<tr><th>#</th><th>Date</th><th>Client</th><th>Type</th><th>Montant</th><th>Solde après</th></tr>";
            foreach ($omAdvances as $i => $a) {
                echo "<tr><td>" . ($i + 1) . "</td><td>" . date('d/m/Y H:i', strtotime($a['ProcessedDate'])) . "</td><td>" . htmlspecialchars($a['CustomerName']) . "</td><td>" . htmlspecialchars($a['AdvanceType']) . "</td><td class='text-right'>" . number_format($a['Amount'], 2) . "</td><td class='text-right'>" . number_format($a['BalanceAfter'], 2) . "</td></tr>";
            }
            echo "</table>";
        }
    }
    echo "<h3>Paiements par Méthode</h3><table border='1'><tr><th>Méthode</th><th>Montant</th><th>Transactions</th></tr>";
    foreach ($paymentMethods as $method => $data) {
        echo "<tr><td>" . htmlspecialchars($method) . "</td><td class='text-right'>" . number_format($data['total'], 2) . "</td><td>" . $data['count'] . "</td></tr>";
    }
    echo "</table>";
    echo "<h3>Transactions détaillées</h3><table border='1'><tr><th>#</th><th>Type</th><th>Montant</th><th>Date</th><th>Commentaire</th></tr>";
    $cnt = 1;
    $resultList->data_seek(0);
    while ($row = $resultList->fetch_assoc()) {
        $isOM     = in_array($row['Type'], ['Vente Orange Money', 'Paiement OM Recu']);
        $rowStyle = $isOM ? " class='om-row'" : "";
        echo "<tr$rowStyle><td>" . $cnt++ . "</td><td>" . $row['Type'] . "</td><td class='text-right'>" . number_format($row['Amount'], 2) . "</td><td>" . date('d/m/Y H:i', strtotime($row['Date'])) . "</td><td>" . htmlspecialchars($row['Comment']) . "</td></tr>";
    }
    echo "</table>";
    echo "<h3>Produits Vendus</h3><table border='1'><tr><th>#</th><th>Produit</th><th>Catégorie</th><th>Qté Vendue</th><th>Retours</th><th>Ventes Totales</th></tr>";
    $cnt = 1;
    $resultProducts->data_seek(0);
    while ($row = $resultProducts->fetch_assoc()) {
        echo "<tr><td>" . $cnt++ . "</td><td>" . htmlspecialchars($row['ProductName']) . "</td><td>" . htmlspecialchars($row['CategoryName']) . "</td><td>" . number_format($row['sold_qty'], 2) . "</td><td>" . number_format($row['returned_qty'], 2) . "</td><td class='text-right'>" . number_format($row['total_sales'], 2) . "</td></tr>";
    }
    echo "</table>";
    exit;
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Rapport Financier</title>
    <?php include_once('includes/cs.php'); ?>
    <?php include_once('includes/responsive.php'); ?>
    <style>
        @media print {
            header, #header, .header, #sidebar, .sidebar, #user-nav, #search, .navbar,
            footer, #footer, .footer, .no-print, #breadcrumb, #content-header, .widget-title { display: none !important; }
            .print-header { display: block; text-align: center; margin-bottom: 20px; }
            body { background: white !important; margin: 0 !important; padding: 0 !important; }
            #content { margin: 0 !important; padding: 0 !important; width: 100% !important; left: 0 !important; position: relative !important; }
            .container-fluid { padding: 0 !important; margin: 0 !important; width: 100% !important; }
            .row-fluid .span12 { width: 100% !important; margin: 0 !important; float: none !important; }
            .widget-box { border: none !important; box-shadow: none !important; margin: 0 !important; padding: 0 !important; background: none !important; }
            table { page-break-inside: auto; }
            tr { page-break-inside: avoid; page-break-after: auto; }
            thead { display: table-header-group; }
            tfoot { display: table-footer-group; }
            .data-table { width: 100%; border-collapse: collapse; margin-bottom: 20px; }
            .data-table th, .data-table td { border: 1px solid #000 !important; padding: 8px !important; text-align: left; }
            .data-table th { font-weight: bold; background-color: #f5f5f5 !important; }
            h1, h2, h3, h4, h5 { page-break-after: avoid; }
            * { color: black !important; }
            .btn, .form-actions, .pagination { display: none !important; }
            .dataTables_wrapper .dataTables_filter,
            .dataTables_wrapper .dataTables_paginate,
            .dataTables_wrapper .dataTables_info,
            .dataTables_wrapper .dataTables_length { display: none !important; }
        }
        .print-header { display: none; }
        .text-right { text-align: right; }
        .table th { font-weight: bold; }
        .summary-box { background-color: #f9f9f9; border: 1px solid #ddd; border-radius: 4px; padding: 15px; margin-bottom: 20px; }
        .label-credit          { background-color: #d9534f; color: #fff !important; }
        .label-comptant        { background-color: #5cb85c; color: #fff !important; }
        .row-terme             { background-color: #fdecea !important; }
        .row-comptant          { background-color: #eaf7ea !important; }
        .label-payment         { background-color: #5bc0de; }
        .label-advance-deposit { background-color: #5cb85c; }
        .label-advance-usage   { background-color: #f0ad4e; }
        .label-advance-refund  { background-color: #d9534f; }
        .label-vente-om        { background-color: #ff6600; color: #fff !important; }
        .label-paiement-om     { background-color: #e65c00; color: #fff !important; }
        .payment-method-cash     { background-color: #dff0d8; }
        .payment-method-card     { background-color: #d9edf7; }
        .payment-method-transfer { background-color: #fcf8e3; }
        .payment-method-mobile   { background-color: #f2dede; }
        .payment-stats { text-align: center; padding: 10px; border-radius: 5px; margin-bottom: 10px; }
        .payment-stats h4 { margin-top: 0; }
        .payment-stats h3 { margin: 5px 0; font-size: 24px; }
        .excluded-info { background:#e7f3ff; border:1px solid #b8daff; border-radius:4px; padding:12px; margin-bottom:20px; color:#004085; }
        .om-row    { background-color: #fff3e0 !important; }
        .om-badge  { background:#ff6600; color:#fff; padding:3px 10px; border-radius:10px; font-size:12px; font-weight:bold; }
        .om-total-box { background:#ff6600; color:#fff; border-radius:6px; padding:12px 20px; display:inline-block; margin-bottom:12px; }
        .om-total-box .om-amount { font-size:26px; font-weight:700; }
        .om-total-box .om-label  { font-size:12px; opacity:.85; }
        .cash-badge { background:#28a745; color:#fff; padding:2px 7px; border-radius:3px; font-size:11px; font-weight:bold; }
        .om-breakdown-box {
            background: #fff8f3;
            border: 1px solid #ffccaa;
            border-radius: 5px;
            padding: 10px 15px;
            margin: 8px 0 0 0;
            font-size: 13px;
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
            <a href="dashboard.php" title="Accueil" class="tip-bottom"><i class="icon-home"></i> Accueil</a>
            <a href="report.php" class="current">Rapport Financier</a>
        </div>
        <h1>Rapport Financier</h1>
    </div>

    <div class="container-fluid">
        <hr class="no-print">

        <div class="excluded-info no-print">
            <strong><i class="icon-info-sign"></i> Information :</strong>
            Les ventes Orange Money sont comptabilisées séparément.
            Le montant OM exact provient de <code>tblpayments</code> (enregistré lors de la facturation).
            Le complément cash éventuel est compté dans la caisse.
        </div>

        <!-- Formulaire de filtre -->
        <div class="row-fluid no-print">
            <div class="span12">
                <div class="widget-box">
                    <div class="widget-title">
                        <span class="icon"><i class="icon-calendar"></i></span>
                        <h5>Sélectionner la période du rapport</h5>
                    </div>
                    <div class="widget-content nopadding">
                        <form method="get" class="form-horizontal" action="<?php echo htmlspecialchars($_SERVER['PHP_SELF']); ?>">
                            <div class="control-group">
                                <label class="control-label">De Date :</label>
                                <div class="controls">
                                    <input type="date" class="span11" name="start" id="start" value="<?php echo $start; ?>" required>
                                </div>
                            </div>
                            <div class="control-group">
                                <label class="control-label">À Date :</label>
                                <div class="controls">
                                    <input type="date" class="span11" name="end" id="end" value="<?php echo $end; ?>" required>
                                </div>
                            </div>
                            <div class="form-actions">
                                <button type="submit" class="btn btn-success"><i class="icon-search"></i> Afficher le Rapport</button>
                                <button type="button" class="btn btn-primary" onclick="window.print();"><i class="icon-print"></i> Imprimer</button>
                                <a href="<?php echo htmlspecialchars($_SERVER['PHP_SELF']); ?>?start=<?php echo $start; ?>&end=<?php echo $end; ?>&export=pdf" class="btn btn-danger"><i class="icon-file"></i> Exporter PDF</a>
                                <a href="<?php echo htmlspecialchars($_SERVER['PHP_SELF']); ?>?start=<?php echo $start; ?>&end=<?php echo $end; ?>&export=excel" class="btn btn-info"><i class="icon-table"></i> Exporter Excel</a>
                                <a href="payment-history.php?start=<?php echo $start; ?>&end=<?php echo $end; ?>" class="btn"><i class="icon-time"></i> Historique des paiements</a>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>

        <div id="printArea">
            <div class="print-header">
                <h2>Système de Gestion d'Inventaire</h2>
                <h3>Rapport Financier du <?php echo date('d/m/Y', strtotime($start)); ?> au <?php echo date('d/m/Y', strtotime($end)); ?></h3>
                <p>Période : <?php echo round((strtotime($end) - strtotime($start)) / 86400); ?> jours</p>
            </div>

            <!-- ══ TABLEAU RÉCAPITULATIF ══ -->
            <div class="row-fluid">
                <div class="span12">
                    <div class="widget-box summary-box">
                        <div class="widget-title">
                            <span class="icon"><i class="icon-signal"></i></span>
                            <h5>Résumé du <?php echo date('d/m/Y', strtotime($start)); ?> au <?php echo date('d/m/Y', strtotime($end)); ?></h5>
                            <span class="label label-info">Période : <?php echo round((strtotime($end) - strtotime($start)) / 86400); ?> jours</span>
                        </div>
                        <div class="widget-content">
                            <table class="table table-bordered">
                                <thead>
                                    <tr><th colspan="2" style="text-align:center;background:#dff0d8;">ENTRÉES</th></tr>
                                </thead>
                                <tbody>
                                    <!-- Ventes régulières -->
                                    <tr>
                                        <th>Ventes régulières (espèces / carte / virement / chèque)</th>
                                        <td class="text-right"><?php echo number_format($totalSalesRegular, 2); ?> GNF</td>
                                    </tr>

                                    <!-- Ventes avec avances (informatif) -->
                                    <tr style="color:#856404;font-style:italic;">
                                        <th>Ventes avec Avances
                                            <small style="font-weight:normal;">(informatif — non incluses dans le solde)</small>
                                        </th>
                                        <td class="text-right"><?php echo number_format($totalSalesAdvance, 2); ?> GNF</td>
                                    </tr>

                                    <!-- Paiements reçus (cash/virement, hors OM, hors avances) -->
                                    <tr>
                                        <th>Paiements clients reçus (espèces / virement / chèque, hors OM)
                                            <small style="font-weight:normal;display:block;">Règlements sur factures à terme ou crédit</small>
                                        </th>
                                        <td class="text-right"><?php echo number_format($totalPaid, 2); ?> GNF</td>
                                    </tr>

                                    <!-- ══ LIGNE ORANGE MONEY ══ -->
                                    <tr class="om-row">
                                        <th>
                                            🟠 Caisse Orange Money
                                            <div class="om-breakdown-box">
                                                🟠 <strong>OM encaissé :</strong>
                                                <strong style="color:#ff6600;"><?php echo number_format($totalOM, 2); ?> GNF</strong>
                                                &nbsp;|&nbsp;
                                                💵 <strong>Cash :</strong>
                                                <strong style="color:#28a745;"><?php echo number_format($totalCashFromOM, 2); ?> GNF</strong>
                                                <?php if ($totalOMAdv > 0): ?>
                                                &nbsp;|&nbsp; 📦 <strong>Avances OM :</strong>
                                                <strong style="color:#d44f00;"><?php echo number_format($totalOMAdv, 2); ?> GNF</strong>
                                                <?php endif; ?>
                                            </div>
                                        </th>
                                        <td class="text-right" style="font-weight:700;color:#ff6600;vertical-align:middle;">
                                            <?php echo number_format($totalOM, 2); ?> GNF
                                        </td>
                                    </tr>
                                    <!-- ══ FIN LIGNE ORANGE MONEY ══ -->

                                    <!-- Dépôts avances clients -->
                                    <tr>
                                        <th>Dépôts d'avances clients</th>
                                        <td class="text-right"><?php echo number_format($totalAdvanceDeposits, 2); ?> GNF</td>
                                    </tr>

                                    <!-- Dépôts caisse -->
                                    <tr>
                                        <th>Dépôts caisse</th>
                                        <td class="text-right"><?php echo number_format($totalDeposits, 2); ?> GNF</td>
                                    </tr>

                                    <!-- Total entrées -->
                                    <tr style="background:#e8f5e9;">
                                        <th><strong>TOTAL ENTRÉES</strong></th>
                                        <td class="text-right"><strong><?php echo number_format($totalEntrees, 2); ?> GNF</strong></td>
                                    </tr>
                                </tbody>

                                <thead>
                                    <tr><th colspan="2" style="text-align:center;background:#f2dede;">SORTIES</th></tr>
                                </thead>
                                <tbody>
                                    <tr>
                                        <th>Retraits caisse</th>
                                        <td class="text-right"><?php echo number_format($totalWithdrawals, 2); ?> GNF</td>
                                    </tr>
                                    <tr>
                                        <th>Retours produits</th>
                                        <td class="text-right"><?php echo number_format($totalReturns, 2); ?> GNF</td>
                                    </tr>
                                    <tr>
                                        <th>Remboursements d'avances clients</th>
                                        <td class="text-right"><?php echo number_format($totalAdvanceRefunds, 2); ?> GNF</td>
                                    </tr>
                                    <tr style="color:#856404;font-style:italic;">
                                        <th>Utilisations d'avances <small style="font-weight:normal;">(informatif)</small></th>
                                        <td class="text-right"><?php echo number_format($totalAdvanceUsage, 2); ?> GNF</td>
                                    </tr>
                                    <tr style="background:#f9d7da;">
                                        <th><strong>TOTAL SORTIES</strong></th>
                                        <td class="text-right"><strong><?php echo number_format($totalSorties, 2); ?> GNF</strong></td>
                                    </tr>
                                </tbody>

                                <thead>
                                    <tr><th colspan="2" style="text-align:center;background:#d9edf7;">INFORMATIONS COMPLÉMENTAIRES</th></tr>
                                </thead>
                                <tbody>
                                    <tr style="color:#856404;font-style:italic;">
                                        <th>Ventes à terme <small style="font-weight:normal;">(non incluses dans le solde)</small></th>
                                        <td class="text-right"><?php echo number_format($totalSalesCredit, 2); ?> GNF</td>
                                    </tr>
                                </tbody>

                                <tfoot>
                                    <tr style="background:#333;color:#fff;">
                                        <th style="color:#fff;font-size:15px;">SOLDE FINAL (EN CAISSE)</th>
                                        <td class="text-right" style="color:#fff;font-size:16px;font-weight:700;">
                                            <?php echo number_format($netBalance, 2); ?> GNF
                                        </td>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

            <!-- ══ STATISTIQUES PAR MÉTHODE DE PAIEMENT ══ -->
            <?php if (count($paymentMethods) > 0): ?>
            <div class="row-fluid">
                <div class="span12">
                    <div class="widget-box">
                        <div class="widget-title">
                            <span class="icon"><i class="icon-money"></i></span>
                            <h5>Paiements par Méthode (hors avances clients)</h5>
                        </div>
                        <div class="widget-content">
                            <div class="row-fluid">
                                <?php foreach ($paymentMethods as $method => $data):
                                    $methodClass = '';
                                    switch ($method) {
                                        case 'Cash':         $methodClass = 'payment-method-cash';     break;
                                        case 'Card':         $methodClass = 'payment-method-card';     break;
                                        case 'Transfer':     $methodClass = 'payment-method-transfer'; break;
                                        case 'Mobile':       $methodClass = 'payment-method-mobile';   break;
                                        case 'orange_money': $methodClass = '';                        break;
                                    }
                                    $displayName = ($method === 'orange_money') ? '🟠 Orange Money' : htmlspecialchars($method);
                                    $isOM        = ($method === 'orange_money');
                                ?>
                                <div class="span3">
                                    <div class="payment-stats <?php echo $methodClass; ?>"
                                         <?php if ($isOM) echo 'style="background:#fff3e0;border:2px solid #ff6600;"'; ?>>
                                        <h4><?php echo $displayName; ?></h4>
                                        <h3 <?php if ($isOM) echo 'style="color:#ff6600;"'; ?>>
                                            <?php echo number_format($data['total'], 2); ?>
                                        </h3>
                                        <p><?php echo $data['count']; ?> transaction(s)</p>
                                    </div>
                                </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <?php endif; ?>

            <!-- ══ PRODUITS VENDUS ══ -->
            <div class="row-fluid">
                <div class="span12">
                    <div class="widget-box">
                        <div class="widget-title">
                            <span class="icon"><i class="icon-star"></i></span>
                            <h5>Produits Vendus (hors avances clients)</h5>
                        </div>
                        <div class="widget-content">
                            <table class="table table-bordered table-striped data-table">
                                <thead>
                                    <tr>
                                        <th width="5%">N°</th>
                                        <th width="30%">Produit</th>
                                        <th width="15%">Catégorie</th>
                                        <th width="10%">Qté Vendue</th>
                                        <th width="10%">Retours</th>
                                        <th width="15%">Prix Unitaire</th>
                                        <th width="15%">Ventes Totales</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php $resultProducts->data_seek(0); $cnt = 1;
                                    while ($row = $resultProducts->fetch_assoc()): ?>
                                    <tr>
                                        <td><?php echo $cnt++; ?></td>
                                        <td><?php echo htmlspecialchars($row['ProductName']); ?></td>
                                        <td><?php echo htmlspecialchars($row['CategoryName']); ?></td>
                                        <td><?php echo number_format($row['sold_qty'], 2); ?></td>
                                        <td><?php echo number_format($row['returned_qty'], 2); ?></td>
                                        <td class="text-right"><?php echo number_format($row['Price'], 2); ?></td>
                                        <td class="text-right"><?php echo number_format($row['total_sales'], 2); ?></td>
                                    </tr>
                                    <?php endwhile; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

            <!-- ══ TRANSACTIONS DÉTAILLÉES ══ -->
            <div class="row-fluid">
                <div class="span12">
                    <div class="widget-box">
                        <div class="widget-title">
                            <span class="icon"><i class="icon-th"></i></span>
                            <h5>Transactions détaillées (avec avances clients)</h5>
                        </div>
                        <div class="widget-content">
                            <table class="table table-bordered data-table">
                                <thead>
                                    <tr>
                                        <th width="4%">N°</th>
                                        <th width="12%">Type</th>
                                        <th width="13%">Montant</th>
                                        <th width="14%">Date</th>
                                        <th width="31%">Commentaire</th>
                                        <th width="12%" class="no-print">Utilisateur</th>
                                        <th width="8%" class="no-print">Facture</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php $resultList->data_seek(0); $cnt = 1;
                                    while ($row = $resultList->fetch_assoc()):
                                        $isVenteOM    = ($row['Type'] === 'Vente Orange Money');
                                        $isPaiementOM = ($row['Type'] === 'Paiement OM Recu');
                                        $isAnyOM      = $isVenteOM || $isPaiementOM;

                                        $typeClass = '';
                                        switch ($row['Type']) {
                                            case 'Vente':                $typeClass = 'label-comptant';        break;
                                            case 'Vente Orange Money':   $typeClass = 'label-vente-om';        break;
                                            case 'Paiement OM Recu':     $typeClass = 'label-paiement-om';     break;
                                            case 'Vente Avance':         $typeClass = 'label label-warning';   break;
                                            case 'Vente a Terme':        $typeClass = 'label-credit';          break;
                                            case 'Paiement Client':      $typeClass = 'label-payment';         break;
                                            case 'Depot':               $typeClass = 'label-info';            break;
                                            case 'Retrait':              $typeClass = 'label-warning';         break;
                                            case 'Retour':               $typeClass = 'label-important';       break;
                                            case 'Depot Avance':        $typeClass = 'label-advance-deposit'; break;
                                            case 'Utilisation Avance':   $typeClass = 'label-advance-usage';   break;
                                            case 'Remboursement Avance': $typeClass = 'label-advance-refund';  break;
                                        }
                                    ?>
                                    <tr <?php
                                            if ($isAnyOM) echo 'class="om-row"';
                                            elseif ($row['Type'] === 'Vente a Terme') echo 'class="row-terme"';
                                            elseif ($row['Type'] === 'Vente') echo 'class="row-comptant"';
                                        ?>>
                                        <td><?php echo $cnt++; ?></td>
                                        <td>
                                            <span class="label <?php echo $typeClass; ?>">
                                                <?php
                                                if ($isVenteOM)    echo '🟠 Vente OM';
                                                elseif ($isPaiementOM) echo '🟠 Paiement OM';
                                                elseif ($row['Type'] === 'Vente') echo 'Vente Comptant';
                                                elseif ($row['Type'] === 'Vente a Terme') echo 'Vente à Terme (crédit)';
                                                else               echo $row['Type'];
                                                ?>
                                            </span>
                                        </td>
                                        <td class="text-right"
                                            <?php if ($isAnyOM) echo 'style="font-weight:700;color:#ff6600;"'; ?>>
                                            <?php echo number_format($row['Amount'], 2); ?> GNF
                                        </td>
                                        <td><?php echo date('d/m/Y H:i', strtotime($row['Date'])); ?></td>
                                        <td><?php echo htmlspecialchars($row['Comment']); ?></td>
                                        <td class="no-print"><?php echo !empty($row['UserName']) ? htmlspecialchars($row['UserName']) : '—'; ?></td>
                                        <td class="no-print">
                                            <?php if (!empty($row['InvoiceNo'])): ?>
                                            <a href="invoice-search.php?invoice=<?php echo urlencode($row['InvoiceNo']); ?>" target="_blank" class="btn btn-mini btn-primary" title="Afficher la facture #<?php echo htmlspecialchars($row['InvoiceNo']); ?>"><i class="icon-file icon-white"></i> Facture</a>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                    <?php endwhile;
                                    $stmtList->close();
                                    $stmtProducts->close();
                                    ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

            <!-- ══ SECTION ORANGE MONEY DÉTAILLÉE ══ -->
            <?php if ($countSalesOM > 0 || count($omTransactions) > 0 || count($omAdvances) > 0): ?>
            <div class="row-fluid">
                <div class="span12">
                    <div class="widget-box" style="border:2px solid #ff6600;">
                        <div class="widget-title" style="background:#ff6600;">
                            <span class="icon"><i class="icon-phone" style="color:#fff;"></i></span>
                            <h5 style="color:#fff;">🟠 Transactions Orange Money — Détail complet</h5>
                            <span style="margin-left:10px;background:rgba(255,255,255,.25);border-radius:10px;padding:2px 12px;font-size:12px;color:#fff;">
                                <?php echo $countSalesOM; ?> facture(s) ·
                                <?php echo $countOM; ?> paiement(s) reçu(s) ·
                                <?php echo count($omAdvances); ?> avance(s)
                            </span>
                        </div>
                        <div class="widget-content">

                            <!-- Totaux OM -->
                            <div style="display:flex;gap:20px;flex-wrap:wrap;margin-bottom:20px;">
                                <div class="om-total-box" style="background:#ff6600;">
                                    <div class="om-label">🟠 Orange Money encaissé</div>
                                    <div class="om-amount"><?php echo number_format($totalOM, 2); ?> GNF</div>
                                    <div style="font-size:11px;opacity:.85;"><?php echo $countOM; ?> paiement(s) · <?php echo $countSalesOM; ?> facture(s)</div>
                                </div>
                                <?php if ($totalCashFromOM > 0): ?>
                                <div class="om-total-box" style="background:#28a745;">
                                    <div class="om-label">💵 Complément cash</div>
                                    <div class="om-amount"><?php echo number_format($totalCashFromOM, 2); ?> GNF</div>
                                    <div style="font-size:11px;opacity:.85;">Comptabilisé en caisse</div>
                                </div>
                                <?php endif; ?>
                                <?php if ($totalOMAdv > 0): ?>
                                <div class="om-total-box" style="background:#d44f00;">
                                    <div class="om-label">📦 Avances clients OM</div>
                                    <div class="om-amount"><?php echo number_format($totalOMAdv, 2); ?> GNF</div>
                                    <div style="font-size:11px;opacity:.85;"><?php echo count($omAdvances); ?> opération(s)</div>
                                </div>
                                <?php endif; ?>
                            </div>

                            <!-- 1. Factures émises en Orange Money -->
                            <?php if (count($ventesOM) > 0): ?>
                            <h5 style="color:#ff6600;border-bottom:2px solid #ff6600;padding-bottom:5px;margin-bottom:10px;">
                                1. Factures émises et payées via Orange Money
                            </h5>
                            <table class="table table-bordered data-table">
                                <thead>
                                    <tr style="background:#fff3e0;">
                                        <th width="5%">#</th>
                                        <th width="16%">Date</th>
                                        <th width="20%">Client</th>
                                        <th width="12%">Téléphone</th>
                                        <th width="10%">N° Facture</th>
                                        <th width="12%">Total facture</th>
                                        <th width="12%">Dont OM 🟠</th>
                                        <th width="13%">Dont Cash 💵</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($ventesOM as $i => $v): ?>
                                    <tr class="om-row">
                                        <td><?php echo $i + 1; ?></td>
                                        <td><?php echo date('d/m/Y H:i', strtotime($v['BillingDate'])); ?></td>
                                        <td><?php echo htmlspecialchars($v['CustomerName']); ?></td>
                                        <td><?php echo htmlspecialchars($v['MobileNumber']); ?></td>
                                        <td><?php echo htmlspecialchars($v['BillingNumber']); ?></td>
                                        <td class="text-right"><?php echo number_format($v['FinalAmount'], 2); ?> GNF</td>
                                        <td class="text-right" style="font-weight:700;color:#ff6600;">
                                            <?php echo number_format($v['AmountOM'] > 0 ? $v['AmountOM'] : $v['FinalAmount'], 2); ?> GNF
                                        </td>
                                        <td class="text-right" style="color:#28a745;font-weight:bold;">
                                            <?php echo number_format($v['AmountCash'], 2); ?> GNF
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                                <tfoot>
                                    <tr style="background:#ff6600;color:#fff;font-weight:700;">
                                        <td colspan="5" style="text-align:right;color:#fff;">TOTAL FACTURES OM</td>
                                        <td class="text-right" style="color:#fff;"><?php echo number_format(array_sum(array_column($ventesOM, 'FinalAmount')), 2); ?> GNF</td>
                                        <td class="text-right" style="color:#fff;"><?php echo number_format($totalSalesOM, 2); ?> GNF</td>
                                        <td class="text-right" style="color:#fff;"><?php echo number_format($totalCashFromOM, 2); ?> GNF</td>
                                    </tr>
                                </tfoot>
                            </table>
                            <?php else: ?>
                            <div class="alert alert-info">Aucune facture émise directement en Orange Money sur cette période.</div>
                            <?php endif; ?>

                            <!-- 2. Paiements reçus via tblpayments -->
                            <?php if (count($omTransactions) > 0): ?>
                            <h5 style="color:#e65c00;border-bottom:2px solid #e65c00;padding-bottom:5px;margin:20px 0 10px;">
                                2. Paiements clients reçus via Orange Money
                            </h5>
                            <table class="table table-bordered data-table">
                                <thead>
                                    <tr style="background:#fff3e0;">
                                        <th width="5%">#</th>
                                        <th width="18%">Date</th>
                                        <th width="22%">Client</th>
                                        <th width="12%">Téléphone</th>
                                        <th width="13%">N° Facture</th>
                                        <th width="15%">Montant</th>
                                        <th width="15%">Référence</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($omTransactions as $i => $t): ?>
                                    <tr class="om-row">
                                        <td><?php echo $i + 1; ?></td>
                                        <td><?php echo date('d/m/Y H:i', strtotime($t['PaymentDate'])); ?></td>
                                        <td><?php echo htmlspecialchars($t['CustomerName']); ?></td>
                                        <td><?php echo htmlspecialchars($t['MobileNumber']); ?></td>
                                        <td><?php echo htmlspecialchars($t['BillingNumber']); ?></td>
                                        <td class="text-right" style="font-weight:700;color:#ff6600;">
                                            <?php echo number_format($t['PaymentAmount'], 2); ?> GNF
                                        </td>
                                        <td><?php echo htmlspecialchars($t['ReferenceNumber'] ?? '—'); ?></td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                                <tfoot>
                                    <tr style="background:#e65c00;color:#fff;font-weight:700;">
                                        <td colspan="5" style="text-align:right;color:#fff;">TOTAL PAIEMENTS OM</td>
                                        <td class="text-right" style="color:#fff;"><?php echo number_format($totalOM, 2); ?> GNF</td>
                                        <td></td>
                                    </tr>
                                </tfoot>
                            </table>
                            <?php else: ?>
                            <div class="alert alert-info" style="margin-top:10px;">Aucun paiement client reçu via Orange Money sur cette période.</div>
                            <?php endif; ?>

                            <!-- 3. Avances clients OM -->
                            <?php if (count($omAdvances) > 0): ?>
                            <h5 style="color:#d44f00;border-bottom:2px solid #d44f00;padding-bottom:5px;margin:20px 0 10px;">
                                3. Avances clients enregistrées via Orange Money
                            </h5>
                            <table class="table table-bordered data-table">
                                <thead>
                                    <tr style="background:#fff3e0;">
                                        <th width="5%">#</th>
                                        <th width="18%">Date</th>
                                        <th width="22%">Client</th>
                                        <th width="12%">Téléphone</th>
                                        <th width="13%">Type</th>
                                        <th width="15%">Montant</th>
                                        <th width="15%">Solde après</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($omAdvances as $i => $a):
                                        $advTypeLabel = [
                                            'deposit'    => '<span class="label label-success">Dépôt</span>',
                                            'usage'      => '<span class="label label-warning">Utilisation</span>',
                                            'refund'     => '<span class="label label-danger">Remboursement</span>',
                                            'adjustment' => '<span class="label label-info">Ajustement</span>',
                                        ][$a['AdvanceType']] ?? htmlspecialchars($a['AdvanceType']);
                                    ?>
                                    <tr class="om-row">
                                        <td><?php echo $i + 1; ?></td>
                                        <td><?php echo date('d/m/Y H:i', strtotime($a['ProcessedDate'])); ?></td>
                                        <td><?php echo htmlspecialchars($a['CustomerName']); ?></td>
                                        <td><?php echo htmlspecialchars($a['CustomerContact']); ?></td>
                                        <td><?php echo $advTypeLabel; ?></td>
                                        <td class="text-right" style="font-weight:700;color:#d44f00;">
                                            <?php echo number_format($a['Amount'], 2); ?> GNF
                                        </td>
                                        <td class="text-right"><?php echo number_format($a['BalanceAfter'], 2); ?> GNF</td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                                <tfoot>
                                    <tr style="background:#d44f00;color:#fff;font-weight:700;">
                                        <td colspan="5" style="text-align:right;color:#fff;">TOTAL AVANCES OM (dépôts)</td>
                                        <td class="text-right" style="color:#fff;"><?php echo number_format($totalOMAdv, 2); ?> GNF</td>
                                        <td></td>
                                    </tr>
                                </tfoot>
                            </table>
                            <?php endif; ?>

                        </div>
                    </div>
                </div>
            </div>
            <?php else: ?>
            <div class="row-fluid">
                <div class="span12">
                    <div class="alert alert-info" style="border-left:4px solid #ff6600;">
                        <i class="icon-info-sign"></i> <strong>🟠 Orange Money :</strong>
                        Aucune transaction Orange Money enregistrée sur cette période
                        (<?php echo date('d/m/Y', strtotime($start)); ?> → <?php echo date('d/m/Y', strtotime($end)); ?>).
                    </div>
                </div>
            </div>
            <?php endif; ?>
            <!-- ══ FIN SECTION ORANGE MONEY ══ -->

            <div class="row-fluid print-visible">
                <div class="span12">
                    <p style="margin-top:20px;">
                        <small>
                            Rapport généré le <?php echo date("d/m/Y H:i"); ?> —
                            ✅ OM séparé de la caisse · Complément cash distingué · Collation corrigée
                        </small>
                    </p>
                </div>
            </div>
        </div><!-- /printArea -->
    </div><!-- /container-fluid -->
</div><!-- /content -->

<div class="no-print">
    <?php include_once('includes/footer.php'); ?>
</div>

<script src="js/jquery.min.js"></script>
<script src="js/jquery.ui.custom.js"></script>
<script src="js/bootstrap.min.js"></script>
<script src="js/jquery.uniform.js"></script>
<script src="js/select2.min.js"></script>
<script src="js/jquery.dataTables.min.js"></script>
<script src="js/matrix.js"></script>
<script src="js/matrix.tables.js"></script>
<script>
    // Impression : afficher toutes les lignes (sans pagination ni filtre DataTables)
    var printState = [];
    function expandTablesForPrint() {
        printState = [];
        $('.data-table').each(function () {
            var t = $(this).dataTable({ "bRetrieve": true });
            var st = t.fnSettings();
            printState.push({ t: t, len: st._iDisplayLength, filter: st.oPreviousSearch.sSearch });
            st._iDisplayLength = -1;
            t.fnFilter('');
            t.fnDraw();
        });
    }
    function restoreTablesAfterPrint() {
        printState.forEach(function (o) {
            var st = o.t.fnSettings();
            st._iDisplayLength = o.len;
            if (o.filter) o.t.fnFilter(o.filter);
            o.t.fnDraw();
        });
        printState = [];
    }
    window.addEventListener('beforeprint', expandTablesForPrint);
    window.addEventListener('afterprint', restoreTablesAfterPrint);

    document.addEventListener('DOMContentLoaded', function () {
        const form = document.querySelector('form');
        form && form.addEventListener('submit', function (e) {
            const startDate = new Date(document.getElementById('start').value);
            const endDate   = new Date(document.getElementById('end').value);
            if (startDate > endDate) {
                alert('La date de début ne peut pas être après la date de fin.');
                e.preventDefault();
            }
        });
    });
</script>
</body>
</html>