<?php
session_start();
error_reporting(E_ALL);
ini_set('display_errors', 1);
include('includes/dbconnection.php');

// Check admin login
if (strlen($_SESSION['imsaid'] == 0)) {
  header('location:logout.php');
  exit;
}

/* ============================
   RÉCUP LISTE DES COMPTES BANCAIRES ACTIFS
   ============================ */
$bankAccounts = [];
$qBanks = mysqli_query($con, "SELECT ID, BankName, AccountNumber, CurrentBalance FROM tblbankaccounts WHERE Status='active' ORDER BY BankName ASC");
if ($qBanks) {
  while ($b = mysqli_fetch_assoc($qBanks)) {
    $bankAccounts[] = $b;
  }
}

/* ============================
   RUBRIQUES DE CAISSE + FOURNISSEURS (avec solde dû)
   Nécessite la migration migrations/001_rubriques_caisse.sql
   ============================ */
function supplierDue($con, $supplierId) {
  $supplierId = intval($supplierId);
  $r = mysqli_fetch_assoc(mysqli_query($con, "
    SELECT COALESCE((SELECT SUM(Cost)   FROM tblproductarrivals WHERE SupplierID = $supplierId), 0)
         - COALESCE((SELECT SUM(Amount) FROM tblsupplierpayments WHERE SupplierID = $supplierId), 0) AS due
  "));
  $due = floatval($r['due'] ?? 0);
  return $due > 0 ? $due : 0.0;   // même règle que supplier-payments.php
}

$cashCatsOk = false;
$chk = mysqli_query($con, "SHOW TABLES LIKE 'tblcashcategories'");
if ($chk && mysqli_num_rows($chk) > 0) { $cashCatsOk = true; }

$categoryMessage = '';
if ($cashCatsOk && isset($_POST['add_category'])) {
  $catName = trim($_POST['cat_name'] ?? '');
  $catType = (($_POST['cat_type'] ?? '') === 'IN') ? 'IN' : 'OUT';
  if ($catName === '' || mb_strlen($catName) > 100) {
    $categoryMessage = "Nom de rubrique invalide.";
  } else {
    $n = mysqli_real_escape_string($con, $catName);
    $dup = mysqli_query($con, "SELECT ID FROM tblcashcategories WHERE CategoryName='$n' AND CategoryType='$catType' LIMIT 1");
    if ($dup && mysqli_num_rows($dup) > 0) {
      mysqli_query($con, "UPDATE tblcashcategories SET Status=1 WHERE CategoryName='$n' AND CategoryType='$catType'");
      $categoryMessage = "Cette rubrique existait déjà : elle est (ré)activée.";
    } else {
      mysqli_query($con, "INSERT INTO tblcashcategories(CategoryName, CategoryType, IsSupplierPayment, Status, SortOrder) VALUES('$n', '$catType', 0, 1, 50)");
      $categoryMessage = "Rubrique « ".$catName." » ajoutée.";
    }
  }
  echo "<script>alert(".json_encode($categoryMessage).");window.location.href='transact.php';</script>";
  exit;
}
if ($cashCatsOk && isset($_POST['toggle_category'])) {
  $cid = intval($_POST['cat_id'] ?? 0);
  // La rubrique « Paiement fournisseur » est protégée : jamais désactivable
  mysqli_query($con, "UPDATE tblcashcategories SET Status = 1 - Status WHERE ID = $cid AND IsSupplierPayment = 0");
  echo "<script>window.location.href='transact.php';</script>";
  exit;
}

$cashCategories = [];
$suppliersDue = [];
if ($cashCatsOk) {
  $qc = mysqli_query($con, "SELECT ID, CategoryName, CategoryType, IsSupplierPayment, Status FROM tblcashcategories ORDER BY SortOrder, CategoryName");
  if ($qc) { while ($c = mysqli_fetch_assoc($qc)) { $cashCategories[] = $c; } }
  $qs = mysqli_query($con, "SELECT ID, SupplierName FROM tblsupplier ORDER BY SupplierName ASC");
  if ($qs) {
    while ($sp = mysqli_fetch_assoc($qs)) {
      $due = supplierDue($con, $sp['ID']);
      if ($due > 0) { $sp['due'] = $due; $suppliersDue[] = $sp; }
    }
  }
}

/* ============================
   1) CALCULER LE SOLDE DU JOUR (24h)
   ============================ */

// 1.1 Ventes régulières du jour (après remises) - EXCLUANT 'advance'
$sqlRegularSales = "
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
";
$rowRegularSales = mysqli_fetch_assoc(mysqli_query($con, $sqlRegularSales));
$todayRegularSales = floatval($rowRegularSales['totalSales']);

// 1.2 Ventes à crédit du jour (info)
$sqlCreditSales = "
  SELECT COALESCE(SUM(cust.FinalAmount), 0) AS totalSales
  FROM tblcustomer cust
  WHERE cust.ModeofPayment = 'credit'
    AND EXISTS (
      SELECT 1 FROM tblcart c 
      WHERE c.BillingId = cust.BillingNumber 
        AND DATE(c.CartDate) = CURDATE()
        AND c.IsCheckOut = '1'
    )
";
$rowCreditSales = mysqli_fetch_assoc(mysqli_query($con, $sqlCreditSales));
$todayCreditSales = floatval($rowCreditSales['totalSales']);

// 1.3 Paiements clients du jour (EXCLUANT les paiements 'advance')
$rowCustomerPayments = mysqli_fetch_assoc(mysqli_query($con, "
  SELECT COALESCE(SUM(PaymentAmount), 0) AS totalPaid
  FROM tblpayments
  WHERE DATE(PaymentDate) = CURDATE()
    AND PaymentMethod != 'advance'
"));
$todayCustomerPayments = floatval($rowCustomerPayments['totalPaid']);

// ✅ Avances clients du jour
$sqlAdvances = "
  SELECT
    COALESCE(SUM(CASE WHEN AdvanceType='deposit' THEN Amount ELSE 0 END), 0) AS totalDeposits,
    COALESCE(SUM(CASE WHEN AdvanceType='usage' THEN ABS(Amount) ELSE 0 END), 0) AS totalUsage,
    COALESCE(SUM(CASE WHEN AdvanceType='refund' THEN ABS(Amount) ELSE 0 END), 0) AS totalRefunds
  FROM tbl_customer_advances
  WHERE DATE(ProcessedDate) = CURDATE()
    AND Status = 'active'
    AND COALESCE(PaymentMethod, '') <> 'retour' -- avance issue d'un retour : aucun argent encaissé
";
$resAdvances = mysqli_query($con, $sqlAdvances);
if (!$resAdvances) {
    die("ERREUR SQL AVANCES: " . mysqli_error($con));
}
$rowAdvances = mysqli_fetch_assoc($resAdvances);
$todayAdvanceDeposits = floatval($rowAdvances['totalDeposits']);
$todayAdvanceUsage = floatval($rowAdvances['totalUsage']);
$todayAdvanceRefunds = floatval($rowAdvances['totalRefunds']);

// 1.3.1 Détail par méthode (pour extraire Cash) - EXCLUANT 'advance'
//
// ✅ CORRECTIF : un versement mixte (règlement de dette + excédent transformé
// en avance) génère UNE SEULE ligne dans tblpayments avec le montant TOTAL
// versé (ex: 2 000 000), mais DEUX lignes dans
// tblpayment_invoice_distribution (une IsAdvance=0 pour la part factures,
// une IsAdvance=1 pour l'excédent). Avant ce correctif, cashPayments prenait
// le montant total du paiement (2 000 000) SANS soustraire la part déjà
// comptée séparément dans tbl_customer_advances (todayAdvanceDeposits),
// ce qui doublait l'excédent dans le solde du jour. On ne compte
// maintenant que la part réellement appliquée aux factures (IsAdvance=0),
// avec repli sur PaymentAmount pour les anciens paiements sans ligne de
// distribution.
$resPaymentMethods = mysqli_query($con, "
  SELECT TRIM(p.PaymentMethod) AS PaymentMethod, COUNT(*) count,
    SUM(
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
    ) AS total
  FROM tblpayments p
  WHERE DATE(p.PaymentDate) = CURDATE()
    AND p.PaymentMethod != 'advance'
  GROUP BY TRIM(p.PaymentMethod)
");
$paymentsByMethod = [];
$cashPayments = 0.0;
while ($row = mysqli_fetch_assoc($resPaymentMethods)) {
  $method = trim($row['PaymentMethod'] ?? '');
  if (strcasecmp($method, 'Cash') === 0) {
    $cashPayments = (float)$row['total'];
  }
  $paymentsByMethod[$method] = $row;
}

// 1.4 Dépôts/Retraits manuels du jour (tblcashtransactions)
$rowManual = mysqli_fetch_assoc(mysqli_query($con, "
  SELECT
    COALESCE(SUM(CASE WHEN TransType='IN' THEN Amount ELSE 0 END), 0) AS deposits,
    COALESCE(SUM(CASE WHEN TransType='OUT' THEN Amount ELSE 0 END), 0) AS withdrawals
  FROM tblcashtransactions
  WHERE DATE(TransDate) = CURDATE()
"));
$todayDeposits = floatval($rowManual['deposits']);
$todayWithdrawals = floatval($rowManual['withdrawals']);

/* 1.5 Retours du jour — CORRIGÉ (ReturnPrice -> prix ticket -> prix produit)
 *
 * ✅ CORRECTIF : un retour sur une facture À TERME (credit) ne représente
 * PAS une sortie de caisse, car aucun cash n'était encore entré au moment
 * de la vente (Paid=0 ou partiel, Dues>0) — seule la dette du client est
 * réduite. On exclut donc les retours dont la facture d'origine est en
 * ModeofPayment='credit' (même correctif que celui appliqué à report.php).
 */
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
  LEFT JOIN tblcustomer cust ON cust.BillingNumber = r.BillingNumber
  WHERE DATE(r.ReturnDate) = CURDATE()
    AND (cust.BillingNumber IS NULL OR LOWER(cust.ModeofPayment) != 'credit')
    AND NOT EXISTS (SELECT 1 FROM tbl_customer_advances ra WHERE ra.PaymentMethod = 'retour' AND ra.Status = 'active' AND ra.RelatedInvoice = r.BillingNumber COLLATE utf8mb4_unicode_ci AND CONCAT('-', SUBSTRING(ra.ReferenceNumber, 5), '-') LIKE CONCAT('%-', r.ID, '-%')) -- retour mis en avance : pas de sortie de caisse
"));
$todayReturns = floatval($rowReturns['totalReturns']);

/* 1.6 Solde de caisse du jour - AVEC AVANCES INTÉGRÉES */
$todayBalance = $todayDeposits + $todayRegularSales + $cashPayments + $todayAdvanceDeposits 
              - ($todayWithdrawals + $todayReturns + $todayAdvanceRefunds);

/* 1.7 Théorique (info) */
$todayTotalTheoretical = $todayDeposits + $todayRegularSales + $todayCustomerPayments + $todayAdvanceDeposits 
                       - ($todayWithdrawals + $todayReturns + $todayAdvanceRefunds);

/* 1.8 Info remises - EXCLUANT les factures 'advance' */
$rowBeforeDisc = mysqli_fetch_assoc(mysqli_query($con, "
  SELECT COALESCE(SUM(c.ProductQty * p.Price), 0) AS totalSalesBeforeDiscount
  FROM tblcart c
  JOIN tblproducts p ON p.ID = c.ProductId
  WHERE c.IsCheckOut = '1'
    AND DATE(c.CartDate) = CURDATE()
    AND EXISTS (
      SELECT 1 FROM tblcustomer cust 
      WHERE cust.BillingNumber = c.BillingId 
      AND cust.ModeofPayment != 'advance'
    )
"));
$todayRegularSalesBeforeDiscount = floatval($rowBeforeDisc['totalSalesBeforeDiscount']);
$todayDiscountGiven = $todayRegularSalesBeforeDiscount - $todayRegularSales;

/* ============================
   (OPTIONNEL) DÉTAIL DES RETOURS DU JOUR — pour visibilité
   ✅ CORRECTIF : on filtre aussi ce détail pour exclure les retours sur
   factures à terme (credit), afin qu'il reste cohérent avec le total
   $todayReturns affiché juste au-dessus dans le même bloc caisse.
   ============================ */
$returnsRows = [];
$resReturnsDetail = mysqli_query($con, "
  SELECT 
    r.ID,
    r.BillingNumber,
    r.ReturnDate,
    r.ProductID,
    r.Quantity,
    r.Reason,
    r.ReturnPrice,
    p.ProductName,
    p.ModelNumber,
    (
      CASE 
        WHEN r.ReturnPrice IS NOT NULL AND r.ReturnPrice > 0 THEN r.ReturnPrice
        ELSE r.Quantity * COALESCE(
          (SELECT c.Price FROM tblcart c 
           WHERE c.BillingId = r.BillingNumber AND c.ProductId = r.ProductID 
           ORDER BY c.ID DESC LIMIT 1),
          (SELECT cc.Price FROM tblcreditcart cc 
           WHERE cc.BillingId = r.BillingNumber AND cc.ProductId = r.ProductID 
           ORDER BY cc.ID DESC LIMIT 1),
          (SELECT pp.Price FROM tblproducts pp WHERE pp.ID = r.ProductID)
        )
      END
    ) AS AmountFixed
  FROM tblreturns r
  JOIN tblproducts p ON p.ID = r.ProductID
  LEFT JOIN tblcustomer cust ON cust.BillingNumber = r.BillingNumber
  WHERE DATE(r.ReturnDate) = CURDATE()
    AND (cust.BillingNumber IS NULL OR LOWER(cust.ModeofPayment) != 'credit')
    AND NOT EXISTS (SELECT 1 FROM tbl_customer_advances ra WHERE ra.PaymentMethod = 'retour' AND ra.Status = 'active' AND ra.RelatedInvoice = r.BillingNumber COLLATE utf8mb4_unicode_ci AND CONCAT('-', SUBSTRING(ra.ReferenceNumber, 5), '-') LIKE CONCAT('%-', r.ID, '-%')) -- retour mis en avance : pas de sortie de caisse
  ORDER BY r.ReturnDate DESC
");
if ($resReturnsDetail && mysqli_num_rows($resReturnsDetail) > 0) {
  while ($rr = mysqli_fetch_assoc($resReturnsDetail)) {
    $returnsRows[] = $rr;
  }
}

/* ============================
   2) NOUVELLE TRANSACTION MANUELLE (+ dépôt depuis banque avec contrôles)
   ============================ */
$transactionError = '';

if (isset($_POST['submit'])) {
  $transtype = $_POST['transtype']; // 'IN' ou 'OUT'
  $amount = floatval($_POST['amount']);
  $comments_preset = isset($_POST['comments_preset']) ? $_POST['comments_preset'] : '';
  $comments_input  = isset($_POST['comments']) ? trim($_POST['comments']) : '';

  // NEW: Source pour les dépôts
  $in_source = isset($_POST['in_source']) ? $_POST['in_source'] : 'manual'; // 'manual' | 'bank'
  $bank_account_id = isset($_POST['bank_account_id']) ? intval($_POST['bank_account_id']) : 0;

  // Date de la transaction (par défaut aujourd'hui, jamais dans le futur)
  $transDateInput = isset($_POST['trans_date']) ? trim($_POST['trans_date']) : '';
  $dtObj = DateTime::createFromFormat('Y-m-d', $transDateInput);
  $dateValid = $dtObj && $dtObj->format('Y-m-d') === $transDateInput;
  $transDay = $dateValid ? $transDateInput : date('Y-m-d');
  $transDateSql = mysqli_real_escape_string($con, $transDay . ' ' . date('H:i:s'));
  $transDaySql = mysqli_real_escape_string($con, $transDay);
  $isToday = ($transDay === date('Y-m-d'));

  // Rubrique choisie (facultative) et fournisseur (rubrique « Paiement fournisseur »)
  $category_id = isset($_POST['category_id']) ? intval($_POST['category_id']) : 0;
  $supplier_id = isset($_POST['supplier_id']) ? intval($_POST['supplier_id']) : 0;
  $category = null;
  if ($category_id > 0 && $cashCatsOk && in_array($transtype, ['IN', 'OUT'], true)) {
    $qCat = mysqli_query($con, "SELECT * FROM tblcashcategories WHERE ID=$category_id AND Status=1 AND CategoryType='$transtype' LIMIT 1");
    if ($qCat && mysqli_num_rows($qCat) > 0) { $category = mysqli_fetch_assoc($qCat); }
  }
  $isSupplierPay = ($category && intval($category['IsSupplierPayment']) === 1 && $transtype === 'OUT');
  if ($category) { $comments_preset = $category['CategoryName']; }
  $catCols = $category ? ', CategoryID' : '';
  $catVals = $category ? ', '.intval($category['ID']) : '';

  if (!in_array($transtype, ['IN', 'OUT'], true)) {
    $transactionError = "Type de transaction invalide.";
  }
  else if ($category_id > 0 && !$category) {
    $transactionError = "Rubrique introuvable, inactive ou incompatible avec le type choisi.";
  }
  else if ($amount <= 0) {
    $transactionError = "Montant invalide. Doit être > 0";
  }
  else if ($dateValid && $transDay > date('Y-m-d')) {
    $transactionError = "La date ne peut pas être dans le futur.";
  }
  // ✅ CORRECTIF : le contrôle de solde s'applique à TOUTE sortie, quelle que soit la date saisie
  // (avant, il n'était fait que pour la date du jour : choisir une date passée le contournait).
  else if ($transtype == 'OUT' && round($amount, 2) > round($todayBalance, 2)) {
    $transactionError = "Impossible d'effectuer ce retrait : montant (".number_format($amount, 0, ',', ' ').") supérieur au solde en caisse (".number_format(max($todayBalance, 0), 0, ',', ' ').").";
  }
  else if ($isSupplierPay) {
    // Retrait « Paiement fournisseur » : sortie de caisse + règlement du fournisseur, en une seule opération
    $qSup = mysqli_query($con, "SELECT ID, SupplierName FROM tblsupplier WHERE ID=$supplier_id LIMIT 1");
    if ($supplier_id <= 0 || !$qSup || mysqli_num_rows($qSup) == 0) {
      $transactionError = "Veuillez sélectionner le fournisseur à payer.";
    } else {
      $sup = mysqli_fetch_assoc($qSup);
      $due = supplierDue($con, $sup['ID']);
      if (round($amount, 2) > round($due, 2)) {
        $transactionError = "Le montant (".number_format($amount, 0, ',', ' ').") dépasse le solde dû à ".$sup['SupplierName']." (".number_format($due, 0, ',', ' ').").";
      } else {
        mysqli_begin_transaction($con);
        try {
          $note = $comments_input !== '' && strcasecmp($comments_input, $category['CategoryName']) !== 0 ? $comments_input : '';
          $supComment = mysqli_real_escape_string($con, mb_substr($note !== '' ? $note : 'Paiement depuis la caisse', 0, 255));
          $insSp = mysqli_query($con, "
            INSERT INTO tblsupplierpayments(SupplierID, PaymentDate, Amount, Comments, PaymentMode)
            VALUES ({$sup['ID']}, '$transDaySql', '$amount', '$supComment', 'espece')
          ");
          if (!$insSp) { throw new Exception("Erreur d'enregistrement du paiement fournisseur."); }
          $spId = mysqli_insert_id($con);

          $rowCurrentBal = mysqli_fetch_assoc(mysqli_query($con, "
            SELECT COALESCE(SUM(CASE WHEN TransType='IN' THEN Amount ELSE 0 END), 0) -
                   COALESCE(SUM(CASE WHEN TransType='OUT' THEN Amount ELSE 0 END), 0) AS currentBalance
            FROM tblcashtransactions WHERE DATE(TransDate) = '$transDaySql'
          "));
          $newBal = floatval($rowCurrentBal['currentBalance']) - $amount;

          $cashComment = "Paiement fournisseur: ".$sup['SupplierName'].($note !== '' ? " - $note" : '');
          $cashComment = mysqli_real_escape_string($con, mb_substr($cashComment, 0, 255));
          $insCash = mysqli_query($con, "
            INSERT INTO tblcashtransactions(TransDate, TransType, Amount, BalanceAfter, Comments, CategoryID, SupplierPaymentID)
            VALUES ('$transDateSql', 'OUT', '$amount', '$newBal', '$cashComment', ".intval($category['ID']).", $spId)
          ");
          if (!$insCash) { throw new Exception("Erreur d'enregistrement de la sortie de caisse."); }

          mysqli_commit($con);
          $reste = max(0, $due - $amount);
          $msg = "Paiement enregistré : caisse débitée et compte de ".$sup['SupplierName']." mis à jour. Reste dû : ".number_format($reste, 0, ',', ' ');
          echo "<script>alert(".json_encode($msg).");window.location.href='transact.php';</script>";
          exit;
        } catch (Exception $e) {
          mysqli_rollback($con);
          $transactionError = "Échec du paiement fournisseur : ".$e->getMessage();
        }
      }
    }
  }
  else if ($transtype == 'IN' && $in_source === 'bank') {
    // Dépôt en caisse depuis un compte bancaire
    if ($bank_account_id <= 0) {
      $transactionError = "Veuillez sélectionner un compte bancaire.";
    } else {
      // Récupérer le compte
      $q = mysqli_query($con, "SELECT ID, BankName, AccountNumber, CurrentBalance FROM tblbankaccounts WHERE ID='$bank_account_id' AND Status='active' LIMIT 1");
      if (!$q || mysqli_num_rows($q) == 0) {
        $transactionError = "Compte bancaire introuvable ou inactif.";
      } else {
        $bank = mysqli_fetch_assoc($q);
        $bankBalance = floatval($bank['CurrentBalance']);

        // === VÉRIF RIGIDE SOLDE BANCAIRE ===
        if ($amount > $bankBalance) {
          $transactionError = "Solde insuffisant sur le compte bancaire sélectionné.";
        } else {
          // Tout est OK -> Transaction SQL
          mysqli_begin_transaction($con);
          try {
            // Running balance des transactions CASH du jour
            $rowCurrentBal = mysqli_fetch_assoc(mysqli_query($con, "
              SELECT COALESCE(SUM(CASE WHEN TransType='IN' THEN Amount ELSE 0 END), 0) -
                     COALESCE(SUM(CASE WHEN TransType='OUT' THEN Amount ELSE 0 END), 0) AS currentBalance
              FROM tblcashtransactions
              WHERE DATE(TransDate) = '$transDaySql'
            "));
            $currentBal = floatval($rowCurrentBal['currentBalance']);
            $newBal = $currentBal + $amount;

            // Commentaire enrichi
            $autoComment = "Dépôt depuis banque {$bank['BankName']} ({$bank['AccountNumber']})";
            if ($comments_preset) $autoComment .= " - $comments_preset";
            if ($comments_input)  $autoComment .= " - $comments_input";

            // 1) Insérer la transaction en espèces
            $ins = mysqli_query($con, "
              INSERT INTO tblcashtransactions(TransDate, TransType, Amount, BalanceAfter, Comments$catCols)
              VALUES ('$transDateSql', 'IN', '$amount', '$newBal', '".mysqli_real_escape_string($con, $autoComment)."'$catVals)
            ");
            if (!$ins) { throw new Exception("Erreur d'insertion de la transaction caisse."); }

            // 2) Débiter le compte bancaire
            $updBank = mysqli_query($con, "
              UPDATE tblbankaccounts 
              SET CurrentBalance = CurrentBalance - '$amount'
              WHERE ID = '{$bank['ID']}'
            ");
            if (!$updBank) { throw new Exception("Erreur de mise à jour du compte bancaire."); }

            mysqli_commit($con);
            echo "<script>alert('Dépôt enregistré et compte bancaire débité.');</script>";
            echo "<script>window.location.href='transact.php'</script>";
            exit;
          } catch (Exception $e) {
            mysqli_rollback($con);
            $transactionError = "Échec du dépôt depuis la banque : ".$e->getMessage();
          }
        }
      }
    }
  }
  else {
    // Dépôts/Retraits classiques (comme avant)
    $rowCurrentBal = mysqli_fetch_assoc(mysqli_query($con, "
      SELECT COALESCE(SUM(CASE WHEN TransType='IN' THEN Amount ELSE 0 END), 0) -
             COALESCE(SUM(CASE WHEN TransType='OUT' THEN Amount ELSE 0 END), 0) AS currentBalance
      FROM tblcashtransactions
      WHERE DATE(TransDate) = '$transDaySql'
    "));
    $currentBal = floatval($rowCurrentBal['currentBalance']);
    $newBal = ($transtype == 'IN') ? $currentBal + $amount : $currentBal - $amount;

    $commentFinal = $comments_input;
    if ($category) {
      if ($commentFinal === '') $commentFinal = $category['CategoryName'];
      elseif (stripos($commentFinal, $category['CategoryName']) === false) $commentFinal = $category['CategoryName'].' : '.$commentFinal;
    }
    if (!$commentFinal) $commentFinal = $comments_preset ?: ($transtype=='IN'?'Dépôt':'Retrait');
    $commentFinal = mb_substr($commentFinal, 0, 255);

    $sqlInsert = "
      INSERT INTO tblcashtransactions(TransDate, TransType, Amount, BalanceAfter, Comments$catCols)
      VALUES ('$transDateSql', '$transtype', '$amount', '$newBal', '".mysqli_real_escape_string($con, $commentFinal)."'$catVals)
    ";
    
    if (mysqli_query($con, $sqlInsert)) {
      echo "<script>alert('Transaction enregistrée!');</script>";
      echo "<script>window.location.href='transact.php'</script>";
      exit;
    } else {
      $transactionError = "Erreur lors de l'insertion de la transaction";
    }
  }

  if ($transactionError) {
    echo "<script>alert(".json_encode($transactionError).");</script>";
  }
}

// Désactiver retraits si solde insuffisant
$outDisabled = ($todayBalance <= 0);
$maxWithdrawal = ($todayBalance > 0) ? $todayBalance : 0;

/* ============================
   3) DONNÉES POUR L'AFFICHAGE + LES REÇUS IMPRIMABLES
   ============================
   On charge les transactions dans des tableaux PHP (au lieu de les
   afficher directement pendant le while()) afin de pouvoir réutiliser
   les mêmes données pour générer un reçu imprimable par transaction,
   sur le même principe que les reçus de client-account-details.php.
*/
$todayTransactions = [];
$resList = mysqli_query($con, "SELECT * FROM tblcashtransactions WHERE DATE(TransDate)=CURDATE() ORDER BY ID DESC");
if ($resList) {
  while ($row = mysqli_fetch_assoc($resList)) {
    $todayTransactions[] = $row;
  }
}

$historyTransactions = [];
$resHistory = mysqli_query($con, "
  SELECT * FROM tblcashtransactions 
  WHERE DATE(TransDate) < CURDATE() 
  ORDER BY TransDate DESC, ID DESC 
  LIMIT 100
");
if ($resHistory) {
  while ($row = mysqli_fetch_assoc($resHistory)) {
    $historyTransactions[] = $row;
  }
}

// Conversion d'un montant en toutes lettres (français) — pour les reçus
function convertNumberToWords($n){
    $n=intval($n);if($n==0)return'zéro';
    $u=['','un','deux','trois','quatre','cinq','six','sept','huit','neuf','dix','onze','douze','treize','quatorze','quinze','seize','dix-sept','dix-huit','dix-neuf'];
    $t=['','','vingt','trente','quarante','cinquante','soixante','soixante-dix','quatre-vingt','quatre-vingt-dix'];
    $w='';if($n<0){$w.='moins ';$n=abs($n);}
    if($n>=1000000){$m=floor($n/1000000);$w.=convertNumberToWords($m).' million'.($m>1?'s':'');$n%=1000000;if($n)$w.=' ';}
    if($n>=1000){$k=floor($n/1000);$w.=($k>1?convertNumberToWords($k).' ':'').'mille';$n%=1000;if($n)$w.=' ';}
    if($n>=100){$h=floor($n/100);$w.=($h>1?$u[$h].' ':'').'cent'.($h>1&&$n%100==0?'s':'');$n%=100;if($n)$w.=' ';}
    if($n>=20){$d=floor($n/10);$w.=$t[$d];$r=$n%10;if($r){$w.=($d==7||$d==9)?'-'.$u[10+$r]:'-'.$u[$r];}elseif($d==8)$w.='s';}elseif($n>0)$w.=$u[$n];
    return $w;
}

?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <title>Gestion d'inventaire | Transactions en espèces</title>
  <?php include_once('includes/cs.php'); ?>
  <?php include_once('includes/responsive.php'); ?>
  <style>
    .balance-box { border: 1px solid #ccc; padding: 15px; margin-bottom: 20px; background-color: #f9f9f9; }
    .text-success { color: #468847; } .text-error { color: #b94a48; }
    .text-warning { color: #c09853; } .text-info { color: #3a87ad; }
    .highlight-daily { background-color: #fffacd; font-weight: bold; }
    .not-in-cash { background-color: #f2f2f2; font-style: italic; }
    .transaction-type { display:inline-block; padding:2px 6px; font-size:12px; font-weight:bold; border-radius:3px; text-align:center; }
    .type-in { background:#dff0d8; color:#468847; } .type-out { background:#f2dede; color:#b94a48; }
    .alert-info { background:#d9edf7; border-color:#bce8f1; color:#3a87ad; padding:8px; margin-bottom:15px; border-radius:4px; }
    .discount-info { background:#fff3cd; border:1px solid #ffeaa7; border-radius:4px; padding:8px; margin-top:10px; color:#856404; }
    .bank-select { background:#f7f7ff; padding:10px; border-radius:4px; border:1px dashed #cbd5e1; }
    .muted { color:#777; font-size:12px; }
    .help-inline.small { font-size:12px; }
    /* Retours (corrigés) */
    .returns-box { border:1px solid #fca5a5; background:#fff5f5; padding:10px; border-radius:4px; margin-top:10px; }
    .returns-title { color:#b91c1c; margin:0 0 8px; }
    .return-amount { font-weight:bold; color:#dc2626; }
    .return-reason { background:#fef3c7; padding:2px 6px; border-radius:3px; font-size:11px; color:#92400e; }
    .return-date { font-size:12px; color:#6b7280; }
    /* Avances clients */
    .advances-box { border:1px solid #3b82f6; background:#eff6ff; padding:10px; border-radius:4px; margin-top:10px; }
    .advances-title { color:#1e40af; margin:0 0 8px; }
    .advance-deposit { background:#d1fae5; color:#065f46; }
    .advance-usage { background:#fef3c7; color:#92400e; }
    .advance-refund { background:#fee2e2; color:#991b1b; }
    /* Nouveau style pour les paiements advance exclus */
    .excluded-info { background:#e7f3ff; border:1px solid #b8daff; border-radius:4px; padding:8px; margin-top:10px; color:#004085; }
    /* Reçus caisse */
    .btn-receipt { padding:2px 8px; font-size:11px; }
  </style>
</head>
<body>
<?php include_once('includes/header.php'); ?>
<?php include_once('includes/sidebar.php'); ?>

<div id="content">
  <div id="content-header">
    <div id="breadcrumb">
      <a href="dashboard.php" class="tip-bottom"><i class="icon-home"></i> Accueil</a>
      <a href="transact.php" class="current">Transactions en espèces</a>
    </div>
    <h1>Transactions en espèces (PÉRIODE: AUJOURD'HUI UNIQUEMENT)</h1>
  </div>

  <div class="container-fluid">
    <hr>

    <div class="alert-info">
      <strong>Info:</strong> Les ventes du jour (<?php echo number_format($todayRegularSales, 2); ?>), paiements clients en espèces (<?php echo number_format($cashPayments, 2); ?>) et dépôts d'avances clients (<?php echo number_format($todayAdvanceDeposits, 2); ?>) sont inclus automatiquement dans la caisse.
      <?php if ($todayCustomerPayments > $cashPayments): ?>
      <br><strong>Note:</strong> Les paiements clients non-espèces (<?php echo number_format($todayCustomerPayments - $cashPayments, 2); ?>) ne sont pas dans la caisse.
      <?php endif; ?>
    </div>

    <!-- SECTION: Info sur l'exclusion des paiements 'advance' -->
    <div class="excluded-info">
      <strong><i class="icon-info-sign"></i> Information importante:</strong> 
      Les factures réalisées avec des avances clients (mode 'advance') sont exclues, mais les <strong>dépôts et remboursements d'avances</strong> sont inclus car ce sont de vrais mouvements de liquidités.
    </div>

    <!-- Résumé du solde -->
    <div class="row-fluid">
      <div class="span12">
        <div class="balance-box">
          <div class="row-fluid">
            <div class="span7">
              <h3>Solde en caisse (aujourd'hui): <span class="<?php echo ($todayBalance > 0) ? 'text-success' : 'text-error'; ?> highlight-daily">
                <?php echo number_format($todayBalance, 2); ?>
              </span></h3>
              
              <h4>Détail du jour:</h4>
              <table class="table table-bordered table-striped" style="width:auto;">
                <thead>
                  <tr>
                    <th colspan="2" style="text-align:center; background:#f5f5f5;">ENTRÉES</th>
                  </tr>
                </thead>
                <tbody>
                  <tr><td>Ventes régulières (après remises, hors avances):</td><td style="text-align:right;"><strong>+<?php echo number_format($todayRegularSales, 2); ?></strong></td></tr>
                  <?php if ($todayDiscountGiven > 0): ?>
                  <tr>
                    <td colspan="2" class="discount-info">
                      <small><strong>Remises:</strong> Avant: <?php echo number_format($todayRegularSalesBeforeDiscount, 2); ?> | Remises: -<?php echo number_format($todayDiscountGiven, 2); ?> | Après: <?php echo number_format($todayRegularSales, 2); ?></small>
                    </td>
                  </tr>
                  <?php endif; ?>
                  <tr><td>Paiements clients en espèces:</td><td style="text-align:right;"><strong>+<?php echo number_format($cashPayments, 2); ?></strong></td></tr>
                  <?php if ($todayCustomerPayments > $cashPayments): ?>
                  <tr class="not-in-cash"><td>Autres paiements clients (non inclus):</td><td style="text-align:right;">(+<?php echo number_format($todayCustomerPayments - $cashPayments, 2); ?>)</td></tr>
                  <?php endif; ?>
                  <tr style="background:#d1fae5;"><td><strong>Dépôts d'avances clients:</strong></td><td style="text-align:right;"><strong>+<?php echo number_format($todayAdvanceDeposits, 2); ?></strong></td></tr>
                  <tr><td>Dépôts manuels caisse:</td><td style="text-align:right;">+<?php echo number_format($todayDeposits, 2); ?></td></tr>
                </tbody>
                
                <thead>
                  <tr>
                    <th colspan="2" style="text-align:center; background:#f5f5f5;">SORTIES</th>
                  </tr>
                </thead>
                <tbody>
                  <tr><td>Retraits caisse:</td><td style="text-align:right;">-<?php echo number_format($todayWithdrawals, 2); ?></td></tr>
                  <tr><td>Retours produits (hors ventes à terme):</td><td style="text-align:right;">-<?php echo number_format($todayReturns, 2); ?></td></tr>
                  <tr style="background:#fee2e2;"><td><strong>Remboursements d'avances clients:</strong></td><td style="text-align:right;"><strong>-<?php echo number_format($todayAdvanceRefunds, 2); ?></strong></td></tr>
                  <tr class="not-in-cash"><td>Utilisations d'avances (informatif):</td><td style="text-align:right;">(<?php echo number_format($todayAdvanceUsage, 2); ?>)</td></tr>
                </tbody>
                
                <tfoot>
                  <tr>
                    <th>SOLDE EN CAISSE:</th>
                    <th style="text-align:right;" class="<?php echo ($todayBalance >= 0) ? 'text-success' : 'text-error'; ?> highlight-daily">
                      <?php echo number_format($todayBalance, 2); ?>
                    </th>
                  </tr>
                </tfoot>
              </table>
            </div>

            <div class="span5">
              <div style="padding:20px; background:#eee; border-radius:5px;">
                <h4>Guide d'utilisation:</h4>
                <ul>
                  <li>Pour <strong>réapprovisionner la caisse depuis une banque</strong> : Type = <strong>Dépôt (IN)</strong> → Source = <strong>Depuis une banque</strong> → choisir le compte.</li>
                  <li>Le compte bancaire sera <strong>débité</strong> et la caisse <strong>créditée</strong> automatiquement.</li>
                  <li><strong>Les dépôts et remboursements d'avances clients</strong> sont inclus dans le solde caisse.</li>
                </ul>
                <?php if ($todayBalance <= 0): ?>
                  <p class="text-error"><strong>SOLDE INSUFFISANT:</strong> retraits désactivés.</p>
                <?php else: ?>
                  <p><strong>Max retrait aujourd'hui:</strong> <?php echo number_format($maxWithdrawal, 2); ?></p>
                <?php endif; ?>
                <?php if (empty($bankAccounts)): ?>
                  <p class="text-warning"><strong>⚠ Aucun compte bancaire actif trouvé.</strong><br><span class="muted">Ajoute des comptes dans <em>tblbankaccounts</em> (Status='active').</span></p>
                <?php endif; ?>
              </div>
            </div>
          </div>

          <!-- Bloc retours du jour (corrigés) -->
          <?php if (!empty($returnsRows)): ?>
          <div class="returns-box">
            <h4 class="returns-title"><i class="icon-undo"></i> Retours du jour impactant la caisse (ventes comptant / OM uniquement)</h4>
            <table class="table table-bordered table-striped" style="margin:0;">
              <thead>
                <tr style="background:#ffe4e6;">
                  <th width="8%">ID</th>
                  <th width="14%">Heure</th>
                  <th width="28%">Produit</th>
                  <th width="12%">Référence</th>
                  <th width="10%">Qté</th>
                  <th width="14%">Montant</th>
                  <th width="14%">Motif</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($returnsRows as $r): ?>
                <tr>
                  <td><?php echo (int)$r['ID']; ?></td>
                  <td><span class="return-date"><?php echo date('d/m/Y H:i', strtotime($r['ReturnDate'])); ?></span></td>
                  <td><?php echo htmlspecialchars($r['ProductName'] ?? ''); ?></td>
                  <td><?php echo htmlspecialchars($r['ModelNumber'] ?? ''); ?></td>
                  <td class="text-center"><strong><?php echo (int)$r['Quantity']; ?></strong></td>
                  <td class="text-right"><span class="return-amount"><?php echo number_format($r['AmountFixed'], 2); ?></span></td>
                  <td><span class="return-reason"><?php echo htmlspecialchars($r['Reason'] ?? ''); ?></span></td>
                </tr>
                <?php endforeach; ?>
              </tbody>
              <tfoot>
                <tr style="background:#ffe4e6;">
                  <th colspan="5" class="text-right">TOTAL RETOURNÉ (impact caisse) :</th>
                  <th class="text-right"><span class="return-amount"><?php echo number_format($todayReturns, 2); ?></span></th>
                  <th></th>
                </tr>
              </tfoot>
            </table>
          </div>
          <?php endif; ?>
          <!-- /Bloc retours -->
        </div>
      </div>
    </div>

    <!-- Formulaire de nouvelle transaction -->
    <div class="row-fluid">
      <div class="span12">
        <div class="widget-box">
          <div class="widget-title">
            <span class="icon"><i class="icon-plus"></i></span>
            <h5>Ajouter une nouvelle transaction</h5>
          </div>
          <div class="widget-content nopadding">
            <form method="post" class="form-horizontal" id="cashForm">
              <div class="control-group">
                <label class="control-label">Type de transaction :</label>
                <div class="controls">
                  <select name="transtype" id="transtype" required>
                    <option value="IN">Dépôt (IN)</option>
                    <?php if (!$outDisabled): ?>
                    <option value="OUT">Retrait (OUT)</option>
                    <?php endif; ?>
                  </select>
                  <?php if ($outDisabled): ?>
                    <span class="help-inline text-error">Retraits désactivés (solde insuffisant)</span>
                  <?php endif; ?>
                </div>
              </div>

              <!-- NEW: Source du dépôt (visible seulement si IN) -->
              <div class="control-group" id="inSourceRow">
                <label class="control-label">Source du dépôt :</label>
                <div class="controls">
                  <label class="radio inline">
                    <input type="radio" name="in_source" value="manual" checked> Autre (espèces reçues)
                  </label>
                  <label class="radio inline">
                    <input type="radio" name="in_source" value="bank" <?php echo empty($bankAccounts)?'disabled':''; ?>> Depuis une banque
                  </label>
                  <?php if (empty($bankAccounts)): ?>
                    <span class="help-inline text-warning">Aucun compte actif</span>
                  <?php endif; ?>
                </div>
              </div>

              <!-- NEW: Sélection du compte bancaire + solde disponible -->
              <div class="control-group" id="bankSelectRow" style="display:none;">
                <label class="control-label">Compte bancaire :</label>
                <div class="controls bank-select">
                  <select name="bank_account_id" id="bank_account_id" <?php echo empty($bankAccounts)?'disabled':''; ?>>
                    <option value="">-- Sélectionner un compte --</option>
                    <?php foreach ($bankAccounts as $b): ?>
                      <option 
                        value="<?php echo $b['ID']; ?>"
                        data-balance="<?php echo htmlspecialchars($b['CurrentBalance'], ENT_QUOTES); ?>">
                        <?php echo htmlspecialchars(strtoupper($b['BankName']).' - '.$b['AccountNumber'].' | Solde: '.number_format($b['CurrentBalance'],2)); ?>
                      </option>
                    <?php endforeach; ?>
                  </select>
                  <span class="help-block small">
                    <strong>Solde disponible: </strong><span id="bank-balance-text">—</span>
                  </span>
                  <span id="bank-amount-warning" class="help-inline text-error" style="display:none;">
                    Montant supérieur au solde disponible du compte.
                  </span>
                </div>
              </div>

              <div class="control-group">
                <label class="control-label">Date :</label>
                <div class="controls">
                  <input type="date" name="trans_date" id="trans_date" value="<?php echo date('Y-m-d'); ?>" max="<?php echo date('Y-m-d'); ?>" required />
                  <span class="help-inline muted">Par défaut : aujourd'hui</span>
                </div>
              </div>

              <div class="control-group">
                <label class="control-label">Montant :</label>
                <div class="controls">
                  <input type="number" name="amount" id="amount" step="0.01" min="0.01" required />
                  <span id="amount-warning" class="help-inline text-error" style="display:none;">
                    Le montant doit être inférieur au solde du jour (<?php echo number_format($todayBalance, 2); ?>)
                  </span>
                </div>
              </div>

              <?php if ($cashCatsOk): ?>
              <div class="control-group">
                <label class="control-label">Rubrique :</label>
                <div class="controls">
                  <select name="category_id" id="category_id">
                    <option value="">-- Choisir une rubrique --</option>
                  </select>
                </div>
              </div>

              <!-- Fournisseur : visible seulement pour la rubrique « Paiement fournisseur » -->
              <div class="control-group" id="supplierRow" style="display:none;">
                <label class="control-label">Fournisseur :</label>
                <div class="controls bank-select">
                  <select name="supplier_id" id="supplier_id">
                    <option value="">-- Sélectionner un fournisseur --</option>
                    <?php foreach ($suppliersDue as $sp): ?>
                      <option value="<?php echo (int)$sp['ID']; ?>" data-due="<?php echo htmlspecialchars($sp['due'], ENT_QUOTES); ?>">
                        <?php echo htmlspecialchars($sp['SupplierName'].' — Solde dû : '.number_format($sp['due'], 0, ',', ' ')); ?>
                      </option>
                    <?php endforeach; ?>
                  </select>
                  <span class="help-block small">
                    <strong>Solde dû : </strong><span id="supplier-due-text">—</span>
                    <?php if (empty($suppliersDue)): ?><span class="text-warning"> (aucun fournisseur avec un solde dû)</span><?php endif; ?>
                  </span>
                  <span id="supplier-amount-warning" class="help-inline text-error" style="display:none;">
                    Le montant dépasse le solde dû à ce fournisseur.
                  </span>
                  <span class="help-block small muted">Le compte du fournisseur sera mis à jour automatiquement (inutile de passer par « Paiement fournisseur »).</span>
                </div>
              </div>
              <?php endif; ?>

              <div class="control-group">
                <label class="control-label"></label>
                <div class="controls">
                  <input type="text" name="comments" id="comments" placeholder="Commentaire (obligatoire)" required />
                </div>
              </div>

              <div class="form-actions">
                <button type="submit" name="submit" id="submitBtn" class="btn btn-success">Enregistrer la transaction</button>
              </div>
            </form>
          </div>
        </div>
      </div>
    </div>

    <?php if ($cashCatsOk): ?>
    <div class="row-fluid">
      <div class="span12">
        <div class="widget-box collapsible">
          <div class="widget-title">
            <span class="icon"><i class="icon-tags"></i></span>
            <h5>Gérer les rubriques</h5>
          </div>
          <div class="widget-content">
            <form method="post" class="form-inline" style="margin-bottom:10px;">
              <input type="text" name="cat_name" maxlength="100" placeholder="Nouvelle rubrique (ex : Transport)" required />
              <select name="cat_type" style="width:auto;">
                <option value="OUT">Retrait (OUT)</option>
                <option value="IN">Dépôt (IN)</option>
              </select>
              <button type="submit" name="add_category" class="btn btn-primary btn-small">Ajouter la rubrique</button>
            </form>
            <table class="table table-bordered table-condensed" style="width:auto;">
              <thead><tr><th>Rubrique</th><th>Type</th><th>État</th><th></th></tr></thead>
              <tbody>
              <?php foreach ($cashCategories as $c): ?>
                <tr>
                  <td><?php echo htmlspecialchars($c['CategoryName']); ?><?php echo $c['IsSupplierPayment'] ? ' <span class="label label-info">met à jour le fournisseur</span>' : ''; ?></td>
                  <td><?php echo $c['CategoryType']; ?></td>
                  <td><?php echo $c['Status'] ? 'Active' : 'Désactivée'; ?></td>
                  <td>
                    <?php if (!$c['IsSupplierPayment']): ?>
                    <form method="post" style="margin:0;">
                      <input type="hidden" name="cat_id" value="<?php echo (int)$c['ID']; ?>">
                      <button type="submit" name="toggle_category" class="btn btn-mini"><?php echo $c['Status'] ? 'Désactiver' : 'Réactiver'; ?></button>
                    </form>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        </div>
      </div>
    </div>
    <?php endif; ?>

    <hr>

    <!-- Liste des transactions d'aujourd'hui -->
    <div class="row-fluid">
      <div class="span12">
        <div class="widget-box">
          <div class="widget-title">
            <span class="icon"><i class="icon-th"></i></span>
            <h5>Transactions caisse d'aujourd'hui</h5>
          </div>
          <div class="widget-content nopadding">
            <table class="table table-bordered">
              <thead>
                <tr>
                  <th width="5%">#</th>
                  <th width="13%">Date/Heure</th>
                  <th width="8%">Type</th>
                  <th width="13%">Montant</th>
                  <th width="13%">Solde après</th>
                  <th width="33%">Commentaires</th>
                  <th width="15%">Actions</th>
                </tr>
              </thead>
              <tbody>
                <?php
                if (count($todayTransactions) > 0) {
                  $cnt = 1;
                  foreach ($todayTransactions as $row) {
                    $typeClass = ($row['TransType']=='IN') ? 'type-in' : 'type-out';
                    $typeLabel = $row['TransType'];
                    echo '<tr>
                      <td>'.$cnt.'</td>
                      <td>'.date('d/m/Y H:i', strtotime($row['TransDate'])).'</td>
                      <td><span class="transaction-type '.$typeClass.'">'.$typeLabel.'</span></td>
                      <td style="text-align:right;">'.number_format($row['Amount'], 2).'</td>
                      <td style="text-align:right;">'.number_format($row['BalanceAfter'], 2).'</td>
                      <td>'.htmlspecialchars($row['Comments'] ?? '').'</td>
                      <td class="text-center"><button type="button" class="btn btn-info btn-mini btn-receipt" onclick="openCashReceipt(\'t'.$row['ID'].'\')"><i class="icon-print"></i> Reçu</button></td>
                    </tr>';
                    $cnt++;
                  }
                } else {
                  echo '<tr><td colspan="7" style="text-align:center;">Aucune transaction aujourd\'hui</td></tr>';
                }
                ?>
              </tbody>
            </table>
          </div>
        </div>
      </div>
    </div>

    <!-- Historique (30 jours) -->
    <div class="row-fluid">
      <div class="span12">
        <div class="widget-box">
          <div class="widget-title">
            <span class="icon"><i class="icon-time"></i></span>
            <h5>Historique des transactions caisse (30 derniers jours)</h5>
          </div>
          <div class="widget-content nopadding">
            <table class="table table-bordered">
              <thead>
                <tr>
                  <th width="5%">#</th>
                  <th width="10%">Date</th>
                  <th width="8%">Type</th>
                  <th width="13%">Montant</th>
                  <th width="13%">Solde après</th>
                  <th width="36%">Commentaires</th>
                  <th width="15%">Actions</th>
                </tr>
              </thead>
              <tbody>
                <?php
                if (count($historyTransactions) > 0) {
                  $cnt = 1;
                  foreach ($historyTransactions as $row) {
                    $typeClass = ($row['TransType']=='IN') ? 'type-in' : 'type-out';
                    $typeLabel = $row['TransType'];
                    echo '<tr>
                      <td>'.$cnt.'</td>
                      <td>'.date('d/m/Y', strtotime($row['TransDate'])).'</td>
                      <td><span class="transaction-type '.$typeClass.'">'.$typeLabel.'</span></td>
                      <td style="text-align:right;">'.number_format($row['Amount'], 2).'</td>
                      <td style="text-align:right;">'.number_format($row['BalanceAfter'], 2).'</td>
                      <td>'.htmlspecialchars($row['Comments'] ?? '').'</td>
                      <td class="text-center"><button type="button" class="btn btn-info btn-mini btn-receipt" onclick="openCashReceipt(\'h'.$row['ID'].'\')"><i class="icon-print"></i> Reçu</button></td>
                    </tr>';
                    $cnt++;
                  }
                } else {
                  echo '<tr><td colspan="7" style="text-align:center;">Pas d\'historique disponible</td></tr>';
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

<!-- ══════════════════════════════════════════════════════════════════
     REÇUS IMPRIMABLES DES TRANSACTIONS DE CAISSE
     (même principe que les reçus de client-account-details.php)
     Un reçu par transaction affichée : 't{ID}' pour les transactions du
     jour, 'h{ID}' pour l'historique — préfixes distincts pour éviter tout
     conflit d'ID entre les deux tableaux.
     ══════════════════════════════════════════════════════════════════ -->
<div id="all-receipts" style="display:none">
<?php
// On génère un reçu pour chaque transaction affichée (jour + historique).
$receiptSets = [
    't' => $todayTransactions,
    'h' => $historyTransactions,
];
foreach ($receiptSets as $prefix => $set):
  foreach ($set as $row):
    $rid = $prefix . $row['ID'];
    $isIn = ($row['TransType'] === 'IN');
    $amt = floatval($row['Amount']);
    $balAfter = floatval($row['BalanceAfter']);
    $words = convertNumberToWords($amt);
?>
<div id="receipt-<?php echo $rid; ?>">
<div style="width:210mm;min-height:297mm;margin:0;padding:12mm;box-sizing:border-box;font-family:Arial,sans-serif;font-size:12px;line-height:1.4;color:#000">
  <div style="text-align:center;margin-bottom:15px;border-bottom:2px solid #000;padding-bottom:10px">
    <div style="font-size:24px;font-weight:700">BAH - MAROUF</div>
    <div style="font-size:13px;color:#333;margin:3px 0">Vendeur de Matériaux de Constructions — Conakry, Guinée</div>
    <div style="font-size:11px;color:#333;font-weight:700">A Sonfonia T7 - Conakry &nbsp;|&nbsp; Tél : 622 49 55 25 / 664 86 63 03</div>
  </div>
  <div style="display:flex;justify-content:space-between;font-size:11px;color:#666;margin-bottom:15px">
    <span><?php echo date('d/m/Y H:i', strtotime($row['TransDate'])); ?></span>
    <span><strong>Reçu Caisse N° <?php echo htmlspecialchars($row['ID']); ?></strong></span>
  </div>
  <div style="text-align:center;margin:0 0 18px">
    <span style="font-size:20px;font-weight:700;text-decoration:underline">
      <?php echo $isIn ? "REÇU DE DÉPÔT DE CAISSE" : "REÇU DE SORTIE DE CAISSE"; ?>
    </span>
  </div>
  <div style="padding:12px;border:1px solid #ddd;border-radius:5px;background:#f9f9f9;margin-bottom:18px">
    <table style="width:100%;border-collapse:collapse;font-size:13px">
      <tr><td style="width:28%;font-weight:700;padding:5px 0">Type :</td><td style="font-size:14px;font-weight:700;color:<?php echo $isIn ? '#468847' : '#b94a48'; ?>"><?php echo $isIn ? 'DÉPÔT (IN)' : 'RETRAIT / SORTIE (OUT)'; ?></td></tr>
      <?php if (!empty($row['Comments'])): ?>
      <tr><td style="font-weight:700;padding:5px 0">Motif / Note :</td><td style="font-size:13px"><?php echo htmlspecialchars($row['Comments']); ?></td></tr>
      <?php endif; ?>
    </table>
  </div>
  <div style="text-align:center;padding:18px;background:#f8f9fa;border:2px dashed #000;border-radius:8px;margin-bottom:18px">
    <div style="font-size:13px;font-weight:700;color:#555;margin-bottom:6px;text-transform:uppercase">
      <?php echo $isIn ? "Montant Déposé en Caisse" : "Montant Sorti de la Caisse"; ?>
    </div>
    <div style="font-size:42px;font-weight:700;color:#000;margin-bottom:8px;letter-spacing:-1px"><?php echo number_format($amt,0,',',' ');?> GNF</div>
    <div style="font-size:13px;font-style:italic;color:#555"><?php echo $words;?> de Francs Guinéens</div>
  </div>
  <?php if ($prefix === 't'): ?>
  <div style="border:1px solid #ddd;border-radius:6px;overflow:hidden;margin-bottom:18px">
    <div style="background:#37474f;color:#fff;font-size:13px;font-weight:700;padding:8px 14px">SITUATION DE LA CAISSE</div>
    <div style="padding:12px 14px">
      <table style="width:100%;border-collapse:collapse;font-size:13px">
        <tr><td style="padding:5px 0;color:<?php echo $isIn ? '#2e7d32' : '#c62828'; ?>;font-weight:700"><?php echo $isIn ? '+ Dépôt' : '− Retrait';?></td><td style="text-align:right;padding:5px 0;color:<?php echo $isIn ? '#2e7d32' : '#c62828'; ?>;font-weight:700"><?php echo $isIn ? '+' : '−'; ?><?php echo number_format($amt,0,',',' ');?> GNF</td></tr>
        <tr style="border-top:2px solid #000">
          <td style="padding:7px 0;font-weight:700;font-size:14px">Nouveau solde de caisse</td>
          <td style="text-align:right;padding:7px 0;font-weight:700;font-size:16px;color:<?php echo $isIn ? '#2e7d32' : '#c62828'; ?>"><?php echo number_format($balAfter,0,',',' ');?> GNF</td>
        </tr>
      </table>
    </div>
  </div>
  <?php endif; ?>
  <div style="margin-top:40px;display:flex;justify-content:space-between">
    <div style="text-align:center;width:45%">
      <div style="font-size:14px;font-weight:700;margin-bottom:8px">LE GÉRANT</div>
      <div style="width:80%;border-top:2px solid #000;margin:0 auto;height:50px"></div>
      <div style="font-size:10px;margin-top:5px;color:#666">Signature et cachet</div>
    </div>
    <div style="text-align:center;width:45%">
      <div style="font-size:14px;font-weight:700;margin-bottom:8px">RESPONSABLE CAISSE</div>
      <div style="width:80%;border-top:2px solid #000;margin:0 auto;height:50px"></div>
      <div style="font-size:10px;margin-top:5px;color:#666">Signature</div>
    </div>
  </div>
  <div style="text-align:center;font-size:10px;color:#999;border-top:1px solid #eee;padding-top:5px;margin-top:15px">
    Ce reçu fait foi de mouvement de caisse — Conservation recommandée | BAH - MAROUF
  </div>
</div>
</div>
<?php
  endforeach;
endforeach;
?>
</div>
<!-- ══ FIN REÇUS IMPRIMABLES ══ -->

<?php include_once('includes/footer.php'); ?>

<!-- Scripts -->
<script src="js/jquery.min.js"></script>
<script src="js/jquery.ui.custom.js"></script>
<script src="js/bootstrap.min.js"></script>
<script src="js/jquery.uniform.js"></script>
<script src="js/select2.min.js"></script>
<script src="js/jquery.dataTables.min.js"></script>
<script src="js/matrix.js"></script>
<script src="js/matrix.tables.js"></script>

<script>
function openCashReceipt(id){
    var el = document.getElementById('receipt-' + id);
    if(!el){ alert('Reçu introuvable.'); return; }
    var w = window.open('', '_blank', 'width=870,height=1150');
    w.document.write(
        '<!DOCTYPE html><html><head><title>Reçu Caisse</title><meta charset="UTF-8">'
        + '<style>@media print{@page{size:A4 portrait;margin:12mm}body{margin:0;font-family:Arial;font-size:12px}'
        + '*{box-sizing:border-box;-webkit-print-color-adjust:exact!important;print-color-adjust:exact!important}}'
        + 'body{margin:0;color:#000}</style></head>'
        + '<body onload="window.print();setTimeout(function(){window.close();},700);">'
        + el.innerHTML + '</body></html>'
    );
    w.document.close();
}

(function(){
  function formatNumber(n){ try{ return (parseFloat(n)||0).toLocaleString(); }catch(e){ return n; } }

  function toggleInFields(){
    var type = $('#transtype').val();
    if(type === 'IN'){
      $('#inSourceRow').show();
      var src = $('input[name="in_source"]:checked').val();
      if(src === 'bank'){ 
        $('#bankSelectRow').show();
        updateBankBalanceUI();
        applyBankMax();
      } else { 
        $('#bankSelectRow').hide();
        clearBankMax();
      }
    } else {
      $('#inSourceRow').hide();
      $('#bankSelectRow').hide();
      clearBankMax();
    }
    validateForm();
  }

  function getSelectedBankBalance(){
    var opt = $('#bank_account_id option:selected');
    var bal = parseFloat(opt.data('balance'));
    return isNaN(bal) ? null : bal;
  }

  function updateBankBalanceUI(){
    var bal = getSelectedBankBalance();
    if(bal === null){
      $('#bank-balance-text').text('—');
    } else {
      $('#bank-balance-text').text(formatNumber(bal.toFixed(2)));
    }
  }

  function applyBankMax(){
    var bal = getSelectedBankBalance();
    if(bal !== null){
      $('#amount').attr('max', bal.toFixed(2));
      if(!$('#amount').val()){
        $('#amount').attr('placeholder', 'Max ' + bal.toFixed(2));
      }
    }
  }

  function clearBankMax(){
    $('#amount').removeAttr('max').attr('placeholder','');
    $('#bank-amount-warning').hide();
  }

  function validateBankAmount(){
    var src = $('input[name="in_source"]:checked').val();
    if($('#transtype').val() === 'IN' && src === 'bank'){
      var bal = getSelectedBankBalance();
      var amt = parseFloat($('#amount').val()) || 0;
      if(bal !== null && amt > bal){
        $('#bank-amount-warning').show();
        $('#submitBtn').prop('disabled', true);
        return false;
      } else {
        $('#bank-amount-warning').hide();
        return true;
      }
    } else {
      $('#bank-amount-warning').hide();
      return true;
    }
  }

  function validateCashWithdrawal(){
    var transType = $('#transtype').val();
    var amt = parseFloat($('#amount').val()) || 0;
    var todayBalance = <?php echo $todayBalance; ?>;
    if (transType === 'OUT' && amt > todayBalance) {
      $('#amount-warning').show();
      return false;
    } else {
      $('#amount-warning').hide();
      return true;
    }
  }

  /* ---- Rubriques + fournisseur ---- */
  var CATEGORIES = <?php echo json_encode(array_values(array_filter($cashCategories, function($c){ return $c['Status']; })), JSON_UNESCAPED_UNICODE); ?>;

  function fillCategories(){
    var type = $('#transtype').val();
    var $sel = $('#category_id');
    if(!$sel.length) return;
    var cur = $sel.val();
    $sel.find('option:not(:first)').remove();
    $.each(CATEGORIES, function(i, c){
      if(c.CategoryType === type){
        $sel.append($('<option>').val(c.ID).attr('data-supplier', c.IsSupplierPayment).text(c.CategoryName));
      }
    });
    $sel.val(cur);
    if($sel.val() !== cur){ $sel.val(''); }
    toggleSupplier();
  }

  function isSupplierRubrique(){
    return $('#transtype').val() === 'OUT' && $('#category_id option:selected').attr('data-supplier') === '1';
  }

  function toggleSupplier(){
    if(isSupplierRubrique()){ $('#supplierRow').show(); }
    else { $('#supplierRow').hide(); $('#supplier_id').val(''); }
    validateForm();
  }

  function validateSupplier(){
    if(!isSupplierRubrique()){ $('#supplier-amount-warning').hide(); return true; }
    var due = parseFloat($('#supplier_id option:selected').attr('data-due'));
    $('#supplier-due-text').text(isNaN(due) ? '—' : formatNumber(due));
    var amt = parseFloat($('#amount').val()) || 0;
    if($('#supplier_id').val() === ''){ $('#supplier-amount-warning').hide(); return false; }
    if(!isNaN(due) && amt > due){ $('#supplier-amount-warning').show(); return false; }
    $('#supplier-amount-warning').hide();
    return true;
  }

  function validateForm(){
    var ok1 = validateBankAmount();
    var ok2 = validateCashWithdrawal();
    var ok3 = validateSupplier();
    $('#submitBtn').prop('disabled', !(ok1 && ok2 && ok3));
  }

  $('#transtype').on('change', function(){ fillCategories(); toggleInFields(); });
  $('#category_id').on('change', function(){
    var name = $('#category_id option:selected').text();
    if($(this).val() !== '' && $.trim($('#comments').val()) === ''){ $('#comments').val(name); }
    toggleSupplier();
  });
  $('#supplier_id').on('change', validateForm);
  $('input[name="in_source"]').on('change', function(){
    toggleInFields();
  });
  $('#bank_account_id').on('change', function(){
    updateBankBalanceUI();
    applyBankMax();
    validateForm();
  });
  $('#trans_date').on('change', validateForm);
  $('#amount').on('input change', function(){
    validateForm();
  });


  // Validation finale
  $('#cashForm').on('submit', function(e){
    if(!validateBankAmount() || !validateCashWithdrawal() || !validateSupplier()){
      e.preventDefault();
      return false;
    }
    // Si dépôt depuis banque, exiger un compte
    if ($('#transtype').val() === 'IN' && $('input[name="in_source"]:checked').val() === 'bank') {
      if (!$('#bank_account_id').val()) {
        e.preventDefault();
        alert('Veuillez sélectionner un compte bancaire pour le dépôt.');
        return false;
      }
    }
    return true;
  });

  // init
  fillCategories();
  toggleInFields();
  updateBankBalanceUI();
})();
</script>
</body>
</html>