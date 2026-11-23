<?php
session_start();
error_reporting(E_ALL);
ini_set('display_errors', 1);
include('includes/dbconnection.php');

// Vérifier si l'admin est connecté
if (strlen($_SESSION['imsaid']) == 0) {
  header('location:logout.php');
  exit;
}

// ─────────────────────────────────────────────────────────────────────────────
// RÉGLAGE RETOURS : tblreturns.ReturnPrice contient-il le MONTANT TOTAL de la
// ligne retournée (false) ou le PRIX UNITAIRE (true) ?
// La suppression de facture ci-dessous fait SUM(ReturnPrice) comme un total,
// donc la valeur par défaut est false. Vérifiez dans votre page de retour.
// ─────────────────────────────────────────────────────────────────────────────
define('RETURN_PRICE_IS_UNIT_PRICE', false);

// Log pour débogage
function debug_log($message) {
  $logFile = 'debug_suppression.log';
  $timestamp = date('Y-m-d H:i:s');
  file_put_contents($logFile, "[$timestamp] $message\n", FILE_APPEND);
}

// ==========================
// 1) Gérer la suppression d'une facture COMPLÈTE
// ==========================
if (isset($_GET['delete_id']) && !empty($_GET['delete_id']) && isset($_GET['action']) && $_GET['action'] == 'delete_invoice') {
  debug_log("=== DÉBUT SUPPRESSION FACTURE ===");
  debug_log("BillingId reçu: " . $_GET['delete_id']);
  debug_log("Type: " . (isset($_GET['type']) ? $_GET['type'] : 'non défini'));

  $billingId  = mysqli_real_escape_string($con, $_GET['delete_id']);
  $type       = isset($_GET['type']) ? $_GET['type'] : 'cart';
  $tableToUse = ($type == 'credit') ? 'tblcreditcart' : 'tblcart';

  debug_log("BillingId: $billingId — Table: $tableToUse");

  mysqli_autocommit($con, FALSE);
  debug_log("Transaction démarrée");

  try {
    // ── 1. Vérifier que la facture existe ──────────────────────────────────
    $checkResult = mysqli_query($con, "SELECT COUNT(*) as count FROM $tableToUse WHERE BillingId = '$billingId'");
    $checkData   = mysqli_fetch_assoc($checkResult);
    debug_log("Nombre d'articles trouvés: " . $checkData['count']);
    if ($checkData['count'] == 0) {
      throw new Exception("Aucune facture trouvée avec l'ID $billingId dans $tableToUse");
    }

    // ── 2. Récupérer les articles pour restaurer le stock ──────────────────
    $cartQuery = mysqli_query($con, "SELECT ProductId, ProductQty FROM $tableToUse WHERE BillingId = '$billingId'");
    if (!$cartQuery) throw new Exception('Échec récupération articles: ' . mysqli_error($con));

    $itemsRestored = 0;
    while ($item = mysqli_fetch_assoc($cartQuery)) {
      $productId = $item['ProductId'];
      $quantity  = $item['ProductQty'];
      debug_log("Restauration produit $productId: +$quantity");
      if (!mysqli_query($con, "UPDATE tblproducts SET Stock = Stock + $quantity WHERE ID = $productId")) {
        throw new Exception('Échec mise à jour stock produit ' . $productId . ': ' . mysqli_error($con));
      }
      $itemsRestored++;
    }
    debug_log("Total produits restaurés: $itemsRestored");

    // ── 3. Récupérer les informations du client ────────────────────────────
    $customerMasterId  = null;
    $customerName      = null;
    $customerMobile    = null;
    
    $custRes = mysqli_query($con, "SELECT customer_master_id, CustomerName, MobileNumber FROM tblcustomer WHERE BillingNumber = '$billingId' LIMIT 1");
    if ($custRes && mysqli_num_rows($custRes) > 0) {
      $custRow          = mysqli_fetch_assoc($custRes);
      $customerMasterId = intval($custRow['customer_master_id']);
      $customerName     = $custRow['CustomerName'];
      $customerMobile   = $custRow['MobileNumber'];
      debug_log("customer_master_id: $customerMasterId, Nom: $customerName, Mobile: $customerMobile");
    }

    // ── 4. ★ NOUVEAU : Gérer les RETOURS de cette facture ──────────────────
    $returnsRestored = 0;
    $returnsAmount = 0;
    
    $returnsQuery = mysqli_query($con, "SELECT ProductID, Quantity FROM tblreturns WHERE BillingNumber = '$billingId'");
    if ($returnsQuery) {
      while ($ret = mysqli_fetch_assoc($returnsQuery)) {
        $prodId = $ret['ProductID'];
        $retQty = $ret['Quantity'];
        // Les retours avaient AJOUTÉ au stock, on doit RETIRER maintenant
        mysqli_query($con, "UPDATE tblproducts SET Stock = Stock - $retQty WHERE ID = $prodId");
        $returnsRestored++;
        debug_log("Stock retour annulé: Produit $prodId -$retQty");
      }
      
      // Compter le montant total des retours
      $retAmtQuery = mysqli_query($con, "SELECT SUM(ReturnPrice) as total FROM tblreturns WHERE BillingNumber = '$billingId'");
      if ($retAmtQuery) {
        $retAmtRow = mysqli_fetch_assoc($retAmtQuery);
        $returnsAmount = floatval($retAmtRow['total']);
        debug_log("Montant total des retours: $returnsAmount GNF");
      }
      
      // Supprimer les retours
      mysqli_query($con, "DELETE FROM tblreturns WHERE BillingNumber = '$billingId'");
      debug_log("Retours supprimés: $returnsRestored");
    }

    // ── 5. Restaurer les avances UTILISÉES pour cette facture ──────────────
    $advanceRestored   = 0;
    $advanceMontant    = 0;

    if ($customerMasterId) {
      // Récupérer le total des avances utilisées
      $advUsageQuery = mysqli_query($con,
        "SELECT SUM(ABS(Amount)) as total_used
         FROM tbl_customer_advances
         WHERE CustomerMasterID = '$customerMasterId'
           AND RelatedInvoice   = '$billingId'
           AND AdvanceType      = 'usage'
           AND Status           = 'active'"
      );

      if ($advUsageQuery && mysqli_num_rows($advUsageQuery) > 0) {
        $advRow       = mysqli_fetch_assoc($advUsageQuery);
        $advanceMontant = floatval($advRow['total_used']);
        debug_log("Montant d'avance USAGE à restituer: $advanceMontant GNF");

        if ($advanceMontant > 0) {
          // Restituer l'avance dans tblcustomer_master
          if (!mysqli_query($con,
            "UPDATE tblcustomer_master
             SET AdvanceBalance = AdvanceBalance + $advanceMontant
             WHERE id = '$customerMasterId'")) {
            throw new Exception('Échec restauration AdvanceBalance: ' . mysqli_error($con));
          }

          // Supprimer les lignes d'utilisation d'avance
          if (!mysqli_query($con,
            "DELETE FROM tbl_customer_advances
             WHERE CustomerMasterID = '$customerMasterId'
               AND RelatedInvoice   = '$billingId'
               AND AdvanceType      = 'usage'")) {
            throw new Exception('Échec suppression mouvements avance usage: ' . mysqli_error($con));
          }

          $advanceRestored = 1;
          debug_log("Avance USAGE restituée: $advanceMontant GNF");
        }
      }
    }

    // ── 5b. Annuler les avances créées par les RETOURS de cette facture ────
    // La facture disparaît : le client ne garde pas l'avance qu'elle avait créée.
    // On passe après l'étape 5 pour tenir compte de l'avance qui vient d'être restituée.
    $returnAdvanceCancelled = 0;
    $returnAdvanceShortfall = 0;
    $retAdvQuery = mysqli_query($con,
      "SELECT ID, CustomerMasterID, Amount FROM tbl_customer_advances
       WHERE RelatedInvoice = '$billingId' AND PaymentMethod = 'retour'
         AND AdvanceType = 'deposit' AND Status = 'active' FOR UPDATE"
    );
    if ($retAdvQuery) {
      while ($ra = mysqli_fetch_assoc($retAdvQuery)) {
        $raMaster = intval($ra['CustomerMasterID']);
        $raAmount = floatval($ra['Amount']);
        $balRow   = mysqli_fetch_assoc(mysqli_query($con, "SELECT AdvanceBalance FROM tblcustomer_master WHERE id = $raMaster FOR UPDATE"));
        $balance  = $balRow ? max(0, floatval($balRow['AdvanceBalance'])) : 0;
        $taken    = min($balance, $raAmount);
        if (!mysqli_query($con, "UPDATE tblcustomer_master SET AdvanceBalance = AdvanceBalance - $taken WHERE id = $raMaster")) {
          throw new Exception("Échec retrait de l'avance du retour: " . mysqli_error($con));
        }
        if (!mysqli_query($con, "UPDATE tbl_customer_advances SET Status = 'cancelled' WHERE ID = " . intval($ra['ID']))) {
          throw new Exception("Échec annulation du mouvement d'avance: " . mysqli_error($con));
        }
        $returnAdvanceCancelled += $taken;
        $returnAdvanceShortfall += $raAmount - $taken;
        debug_log("Avance de retour annulée: $taken GNF (déjà dépensé: " . ($raAmount - $taken) . " GNF)");
      }
    }

    // ── 6. ★ NOUVEAU : Supprimer les avances EXCÉDENTAIRES (EXC-) ──────────
    $excessAdvanceDeleted = 0;
    $excessAdvanceAmount = 0;
    
    // Récupérer les IDs de paiements liés à cette facture
    $paymentIdsQuery = mysqli_query($con, "SELECT ID FROM tblpayments WHERE BillingNumber = '$billingId'");
    if ($paymentIdsQuery) {
      $paymentIds = [];
      while ($pRow = mysqli_fetch_assoc($paymentIdsQuery)) {
        $paymentIds[] = intval($pRow['ID']);
      }
      
      if (!empty($paymentIds) && $customerMasterId) {
        foreach ($paymentIds as $payId) {
          // Chercher les avances EXC- liées à ce paiement
          $excQuery = mysqli_query($con, 
            "SELECT ID, Amount FROM tbl_customer_advances 
             WHERE CustomerMasterID = '$customerMasterId' 
             AND ReferenceNumber = 'EXC-$payId' 
             AND AdvanceType = 'deposit' 
             AND Status = 'active'"
          );
          
          if ($excQuery && mysqli_num_rows($excQuery) > 0) {
            $excRow = mysqli_fetch_assoc($excQuery);
            $excId = $excRow['ID'];
            $excAmt = floatval($excRow['Amount']);
            
            // Retirer l'avance excédentaire du solde
            mysqli_query($con, 
              "UPDATE tblcustomer_master 
               SET AdvanceBalance = GREATEST(0, AdvanceBalance - $excAmt) 
               WHERE id = '$customerMasterId'"
            );
            
            // Supprimer l'avance excédentaire
            mysqli_query($con, "DELETE FROM tbl_customer_advances WHERE ID = $excId");
            
            $excessAdvanceDeleted++;
            $excessAdvanceAmount += $excAmt;
            debug_log("Avance excédentaire EXC-$payId supprimée: $excAmt GNF");
          }
        }
      }
    }

    // ── 7. ★ NOUVEAU : Supprimer les distributions de paiements ────────────
    $distributionsDeleted = 0;
    $distQuery = mysqli_query($con, "DELETE FROM tblpayment_invoice_distribution WHERE BillingNumber = '$billingId'");
    if ($distQuery) {
      $distributionsDeleted = mysqli_affected_rows($con);
      debug_log("Distributions supprimées: $distributionsDeleted");
    }

    // ── 8. Supprimer les PAIEMENTS liés ────────────────────────────────────
    $deletedPayments = 0;
    $deletePaymentsResult = mysqli_query($con, "DELETE FROM tblpayments WHERE BillingNumber = '$billingId'");
    if ($deletePaymentsResult) {
      $deletedPayments = mysqli_affected_rows($con);
      debug_log("Paiements supprimés: $deletedPayments");
    }

    // ── 9. Supprimer les articles du panier ────────────────────────────────
    $deleteCartResult = mysqli_query($con, "DELETE FROM $tableToUse WHERE BillingId = '$billingId'");
    if (!$deleteCartResult) throw new Exception('Échec suppression articles panier: ' . mysqli_error($con));
    $deletedCartItems = mysqli_affected_rows($con);
    debug_log("Articles supprimés: $deletedCartItems");

    // ── 10. Supprimer le dossier CLIENT ────────────────────────────────────
    $deletedCustomer = 0;
    $deleteCustomerResult = mysqli_query($con, "DELETE FROM tblcustomer WHERE BillingNumber = '$billingId'");
    if ($deleteCustomerResult) {
      $deletedCustomer = mysqli_affected_rows($con);
      debug_log("Client supprimé: $deletedCustomer");
    }

    // ── 11. Mettre à jour les stats customer_master ────────────────────────
    if ($customerMasterId) {
      mysqli_query($con,
        "UPDATE tblcustomer_master cm SET
           TotalPurchases   = COALESCE((SELECT SUM(FinalAmount) FROM tblcustomer WHERE customer_master_id = cm.id), 0),
           TotalDues        = COALESCE((SELECT SUM(Dues)        FROM tblcustomer WHERE customer_master_id = cm.id), 0),
           LastPurchaseDate = COALESCE((SELECT MAX(BillingDate) FROM tblcustomer WHERE customer_master_id = cm.id), cm.LastPurchaseDate)
         WHERE cm.id = '$customerMasterId'"
      );
      debug_log("Stats customer_master mises à jour pour id=$customerMasterId");
    }

    // ── Commit ─────────────────────────────────────────────────────────────
    mysqli_commit($con);
    mysqli_autocommit($con, TRUE);
    debug_log("Transaction committée avec succès");

    $successMsg  = "✅ Facture $billingId supprimée avec succès!\n\n";
    $successMsg .= "📦 Articles supprimés: $deletedCartItems\n";
    $successMsg .= "♻️ Stock restauré: $itemsRestored produit(s)\n";
    $successMsg .= "👤 Client supprimé: $deletedCustomer\n";
    $successMsg .= "💳 Paiements supprimés: $deletedPayments\n";
    $successMsg .= "📋 Distributions supprimées: $distributionsDeleted";
    
    if ($returnsRestored > 0) {
      $successMsg .= "\n🔄 Retours annulés: $returnsRestored (" . number_format($returnsAmount, 0, ',', ' ') . " GNF)";
    }
    
    if ($advanceMontant > 0) {
      $successMsg .= "\n💰 Avance restituée: " . number_format($advanceMontant, 0, ',', ' ') . " GNF";
    }

    if ($returnAdvanceCancelled > 0) {
      $successMsg .= "\n↩️ Avance créée par les retours retirée: " . number_format($returnAdvanceCancelled, 0, ',', ' ') . " GNF";
    }
    if ($returnAdvanceShortfall > 0) {
      $successMsg .= "\n⚠️ " . number_format($returnAdvanceShortfall, 0, ',', ' ') . " GNF de cette avance étaient déjà dépensés : à régler avec le client";
    }

    if ($excessAdvanceDeleted > 0) {
      $successMsg .= "\n🗑️ Avances excédent supprimées: $excessAdvanceDeleted (" . number_format($excessAdvanceAmount, 0, ',', ' ') . " GNF)";
    }

    $_SESSION['success_message'] = $successMsg;
    debug_log("=== FIN SUPPRESSION FACTURE (SUCCÈS) ===\n");
    header('Location: factures.php');
    exit;

  } catch (Exception $e) {
    mysqli_rollback($con);
    mysqli_autocommit($con, TRUE);
    debug_log("ERREUR: " . $e->getMessage());
    $_SESSION['error_message'] = "❌ Erreur lors de la suppression: " . $e->getMessage();
    debug_log("=== FIN SUPPRESSION FACTURE (ERREUR) ===\n");
    header('Location: factures.php');
    exit;
  }
}

// ==========================
// 2) Gérer la suppression d'une transaction de caisse
// ==========================
if (isset($_GET['delete_transaction_id']) && !empty($_GET['delete_transaction_id']) && isset($_GET['action']) && $_GET['action'] == 'delete_transaction') {
  debug_log("=== DÉBUT SUPPRESSION TRANSACTION ===");
  debug_log("Transaction ID: " . $_GET['delete_transaction_id']);

  $transactionId = intval($_GET['delete_transaction_id']);

  mysqli_autocommit($con, FALSE);

  try {
    $transactionQuery = mysqli_query($con, "SELECT * FROM tblcashtransactions WHERE ID = $transactionId");
    if (!$transactionQuery || mysqli_num_rows($transactionQuery) == 0) throw new Exception('Transaction introuvable');

    $transactionData  = mysqli_fetch_assoc($transactionQuery);
    $deletedTransDate = $transactionData['TransDate'];
    $deletedAmount    = $transactionData['Amount'];
    $deletedTransType = $transactionData['TransType'];

    debug_log("Transaction trouvée: Type=$deletedTransType, Montant=$deletedAmount");

    if (!mysqli_query($con, "DELETE FROM tblcashtransactions WHERE ID = $transactionId")) {
      throw new Exception('Échec suppression transaction: ' . mysqli_error($con));
    }
    debug_log("Transaction supprimée");

    // Recalculer les soldes postérieurs
    $balanceQuery = mysqli_query($con,
      "SELECT ID, Amount, TransType FROM tblcashtransactions
       WHERE (TransDate > '$deletedTransDate') OR (TransDate = '$deletedTransDate' AND ID > $transactionId)
       ORDER BY TransDate ASC, ID ASC"
    );
    if (!$balanceQuery) throw new Exception('Échec récupération transactions pour recalcul: ' . mysqli_error($con));

    $previousBalanceQuery = mysqli_query($con,
      "SELECT BalanceAfter FROM tblcashtransactions
       WHERE (TransDate < '$deletedTransDate') OR (TransDate = '$deletedTransDate' AND ID < $transactionId)
       ORDER BY TransDate DESC, ID DESC LIMIT 1"
    );
    $currentBalance = ($previousBalanceQuery && mysqli_num_rows($previousBalanceQuery) > 0)
      ? floatval(mysqli_fetch_assoc($previousBalanceQuery)['BalanceAfter'])
      : 0;
    debug_log("Solde de base pour recalcul: $currentBalance");

    $updatedTransactions = 0;
    while ($transaction = mysqli_fetch_assoc($balanceQuery)) {
      $ttype = strtolower($transaction['TransType']);
      if ($ttype == 'in' || $ttype == 'credit' || $ttype == 'deposit') {
        $currentBalance += $transaction['Amount'];
      } else {
        $currentBalance -= $transaction['Amount'];
      }
      if (!mysqli_query($con, "UPDATE tblcashtransactions SET BalanceAfter = $currentBalance WHERE ID = " . $transaction['ID'])) {
        throw new Exception('Échec mise à jour solde: ' . mysqli_error($con));
      }
      $updatedTransactions++;
    }
    debug_log("Soldes recalculés: $updatedTransactions transactions");

    mysqli_commit($con);
    mysqli_autocommit($con, TRUE);

    $successMsg  = "✅ Transaction supprimée avec succès!\n";
    $successMsg .= "📋 Type: $deletedTransType\n";
    $successMsg .= "💰 Montant: " . number_format($deletedAmount, 2) . " GNF\n";
    $successMsg .= "🔄 Soldes recalculés: $updatedTransactions transactions";

    $_SESSION['success_message'] = $successMsg;
    debug_log("=== FIN SUPPRESSION TRANSACTION (SUCCÈS) ===\n");
    header('Location: factures.php');
    exit;

  } catch (Exception $e) {
    mysqli_rollback($con);
    mysqli_autocommit($con, TRUE);
    debug_log("ERREUR: " . $e->getMessage());
    $_SESSION['error_message'] = "❌ Erreur lors de la suppression: " . $e->getMessage();
    debug_log("=== FIN SUPPRESSION TRANSACTION (ERREUR) ===\n");
    header('Location: factures.php');
    exit;
  }
}

// ==========================
// 3) ★ NOUVEAU : Gérer la suppression d'un RETOUR
// ==========================
// Supprimer un retour = défaire ce que le retour avait fait :
//   • le retour avait REMIS la quantité en stock  → on la RETIRE du stock
//   • le retour avait baissé la dette (Dues) et/ou le payé (Paid) → on les remet
//     (voir étape 3). FinalAmount n'est pas touché : un retour ne le modifie pas.
//   • le retour avait crédité l'avance du client → on retire ce crédit
//     Le trigger sync_master_after_invoice_update répercute sur
//     tblcustomer_master, puis on recalcule le compte client à partir des
//     factures pour être sûr qu'il est exact.
// Les lignes de tblcart / tblcreditcart ne sont pas touchées : la suppression
// de facture ci-dessus montre que les retours ne modifient pas ces lignes.
if (isset($_GET['delete_return_id']) && !empty($_GET['delete_return_id']) && isset($_GET['action']) && $_GET['action'] == 'delete_return') {
  debug_log("=== DÉBUT SUPPRESSION RETOUR ===");
  debug_log("Retour ID: " . $_GET['delete_return_id']);

  $returnId = intval($_GET['delete_return_id']);
  // Stock insuffisant, l'utilisateur a choisi :
  //   force=1 → suppression définitive : stock mis à 0 au minimum
  //   force=2 → suppression pour REFAIRE le retour : on retire la quantité exacte,
  //             le stock peut être négatif un instant, le nouveau retour le rétablit
  $forceMode = isset($_GET['force']) ? $_GET['force'] : '';
  $force     = in_array($forceMode, ['1', '2'], true);
  $exactStock = ($forceMode === '2');
  debug_log("Mode forcé: " . ($force ? $forceMode : 'non'));

  mysqli_autocommit($con, FALSE);

  try {
    // ── 1. Lire le retour (verrouillé pendant la transaction) ──────────────
    $retQuery = mysqli_query($con, "SELECT * FROM tblreturns WHERE ID = $returnId FOR UPDATE");
    if (!$retQuery || mysqli_num_rows($retQuery) == 0) {
      throw new Exception("Retour #$returnId introuvable (déjà supprimé ?)");
    }
    $ret           = mysqli_fetch_assoc($retQuery);
    $billingNumber = mysqli_real_escape_string($con, $ret['BillingNumber']);
    $productId     = intval($ret['ProductID']);
    $retQty        = floatval($ret['Quantity']);
    $returnAmount  = RETURN_PRICE_IS_UNIT_PRICE
                     ? round(floatval($ret['ReturnPrice']) * $retQty)
                     : round(floatval($ret['ReturnPrice']));

    debug_log("Retour: facture={$ret['BillingNumber']}, produit=$productId, qté=$retQty, montant=$returnAmount");

    // ── 2. Retirer du stock la quantité qui avait été retournée ────────────
    $prodQuery = mysqli_query($con, "SELECT ProductName, Stock FROM tblproducts WHERE ID = $productId FOR UPDATE");
    if (!$prodQuery || mysqli_num_rows($prodQuery) == 0) {
      throw new Exception("Produit #$productId introuvable : impossible de corriger le stock");
    }
    $prod        = mysqli_fetch_assoc($prodQuery);
    $productName = $prod['ProductName'];
    $stockBefore = floatval($prod['Stock']);

    if ($stockBefore < $retQty && !$force) {
      // On ne supprime rien, mais on propose à l'utilisateur de confirmer
      $_SESSION['return_force_prompt'] = [
        'id'      => $returnId,
        'billing' => $ret['BillingNumber'],
        'product' => $productName,
        'stock'   => $stockBefore,
        'qty'     => $retQty,
      ];
      throw new Exception(
        "Stock insuffisant pour annuler ce retour : « $productName » n'a plus que $stockBefore en stock "
        . "alors que le retour portait sur $retQty. Les articles retournés ont probablement déjà été revendus."
      );
    }

    if ($exactStock) {
      // Suppression pour refaire le retour : retrait exact (stock négatif possible un instant)
      $stockRemoved = $retQty;
      $stockSql     = "Stock - $retQty";
    } else {
      // Quantité réellement retirée : jamais plus que le stock disponible (pas de stock négatif)
      $stockRemoved = min($stockBefore, $retQty);
      $stockSql     = "GREATEST(0, Stock - $retQty)";
    }
    $stockAfter = $stockBefore - $stockRemoved;

    if (!mysqli_query($con, "UPDATE tblproducts SET Stock = $stockSql WHERE ID = $productId")) {
      throw new Exception('Échec mise à jour du stock: ' . mysqli_error($con));
    }
    debug_log("Stock produit $productId: $stockBefore → $stockAfter (retiré: $stockRemoved sur $retQty)");

    // ── 3. Remettre le montant du retour sur la facture ────────────────────
    $invoiceAdjusted  = false;
    $customerMasterId = null;
    $customerName     = null;

    $restoredPaid      = 0;  // remis sur le « Payé » de la facture
    $restoredDues      = 0;  // remis sur le « Reste à payer » de la facture
    $advanceWithdrawn  = 0;  // retiré du solde d'avance du client
    $advanceShortfall  = 0;  // part de l'avance déjà dépensée, redevenue une dette

    $invQuery = mysqli_query($con,
      "SELECT ID, customer_master_id, CustomerName, FinalAmount, Paid, Dues, ModeofPayment FROM tblcustomer
       WHERE BillingNumber = '$billingNumber' LIMIT 1 FOR UPDATE"
    );
    if ($invQuery && mysqli_num_rows($invQuery) > 0) {
      $inv              = mysqli_fetch_assoc($invQuery);
      $invoiceId        = intval($inv['ID']);
      $customerMasterId = intval($inv['customer_master_id']);
      $customerName     = $inv['CustomerName'];

      // Ce retour avait-il crédité l'avance du client ? (référence RET-12-13 : lignes 12 et 13)
      $advQuery = mysqli_query($con,
        "SELECT ID, CustomerMasterID, Amount, ReferenceNumber FROM tbl_customer_advances
         WHERE RelatedInvoice = '$billingNumber' AND PaymentMethod = 'retour'
           AND AdvanceType = 'deposit' AND Status = 'active'
           AND CONCAT('-', SUBSTRING(ReferenceNumber, 5), '-') LIKE '%-$returnId-%'
         LIMIT 1 FOR UPDATE"
      );
      $advRow = $advQuery ? mysqli_fetch_assoc($advQuery) : null;

      if ($advRow) {
        // Retour mis en avance : on reprend l'avance. La part qui avait effacé
        // de la dette (le reste du montant) retourne sur la dette.
        $advId     = intval($advRow['ID']);
        $advMaster = intval($advRow['CustomerMasterID']);
        $advAmount = floatval($advRow['Amount']);
        $toTake    = min($returnAmount, $advAmount);

        $balRow  = mysqli_fetch_assoc(mysqli_query($con, "SELECT AdvanceBalance FROM tblcustomer_master WHERE id = $advMaster FOR UPDATE"));
        $balance = $balRow ? max(0, floatval($balRow['AdvanceBalance'])) : 0;

        // Si le client a déjà dépensé cette avance, le manque redevient une dette sur la facture
        $advanceWithdrawn = min($balance, $toTake);
        $advanceShortfall = $toTake - $advanceWithdrawn;
        $restoredPaid     = $advanceWithdrawn;
        $restoredDues     = ($returnAmount - $toTake) + $advanceShortfall;

        if (!mysqli_query($con, "UPDATE tblcustomer_master SET AdvanceBalance = AdvanceBalance - $advanceWithdrawn WHERE id = $advMaster")) {
          throw new Exception("Échec retrait de l'avance: " . mysqli_error($con));
        }

        // Le mouvement d'avance ne garde que les autres lignes de ce retour
        $remainingIds = array_values(array_diff(explode('-', substr($advRow['ReferenceNumber'], 4)), [(string)$returnId]));
        $remainingAmt = $advAmount - $toTake;
        if ($remainingAmt > 0 && count($remainingIds) > 0) {
          $newRef = mysqli_real_escape_string($con, 'RET-' . implode('-', $remainingIds));
          $advSql = "UPDATE tbl_customer_advances SET Amount = $remainingAmt, ReferenceNumber = '$newRef' WHERE ID = $advId";
        } else {
          $advSql = "UPDATE tbl_customer_advances SET Status = 'cancelled' WHERE ID = $advId";
        }
        if (!mysqli_query($con, $advSql)) {
          throw new Exception("Échec mise à jour du mouvement d'avance: " . mysqli_error($con));
        }
      } else {
        // Pas d'avance liée : retour en espèces, retour sur dette, ou ancien retour.
        // Payé + Reste = Montant − Retours : l'écart dit ce que les retours ont
        // réellement retiré de la facture. S'il est nul (ancien retour sur une
        // facture soldée, qui n'avait rien changé), il n'y a rien à remettre.
        $gap     = max(0, floatval($inv['FinalAmount']) - floatval($inv['Paid']) - floatval($inv['Dues']));
        $restore = min($returnAmount, $gap);
        if (strtolower(trim($inv['ModeofPayment'])) === 'credit') {
          $restoredDues = $restore;  // facture à terme : le retour réduisait la dette
        } else {
          $restoredPaid = $restore;  // facture réglée : le retour était une sortie de caisse, annulée ici
        }
      }

      // BillingDate = BillingDate : indispensable, sinon la colonne
      // (ON UPDATE current_timestamp) prendrait la date du jour.
      if (!mysqli_query($con,
        "UPDATE tblcustomer SET
           Paid        = Paid + $restoredPaid,
           Dues        = Dues + $restoredDues,
           BillingDate = BillingDate
         WHERE ID = $invoiceId")) {
        throw new Exception('Échec mise à jour de la facture: ' . mysqli_error($con));
      }
      $invoiceAdjusted = true;
      debug_log("Facture ID $invoiceId: Paid +$restoredPaid, Dues +$restoredDues, avance -$advanceWithdrawn");
    } else {
      debug_log("Facture {$ret['BillingNumber']} introuvable dans tblcustomer : seul le stock est corrigé");
    }

    // ── 4. Supprimer le retour ─────────────────────────────────────────────
    if (!mysqli_query($con, "DELETE FROM tblreturns WHERE ID = $returnId")) {
      throw new Exception('Échec suppression du retour: ' . mysqli_error($con));
    }
    debug_log("Retour #$returnId supprimé");

    // ── 5. Recalculer le compte client à partir de ses factures ────────────
    if ($customerMasterId) {
      if (!mysqli_query($con,
        "UPDATE tblcustomer_master cm SET
           TotalPurchases = COALESCE((SELECT SUM(FinalAmount) FROM tblcustomer WHERE customer_master_id = cm.id), 0),
           TotalDues      = COALESCE((SELECT SUM(Dues)        FROM tblcustomer WHERE customer_master_id = cm.id), 0)
         WHERE cm.id = $customerMasterId")) {
        throw new Exception('Échec recalcul du compte client: ' . mysqli_error($con));
      }
      debug_log("Compte client id=$customerMasterId recalculé");
    }

    // ── Commit ─────────────────────────────────────────────────────────────
    mysqli_commit($con);
    mysqli_autocommit($con, TRUE);

    $successMsg  = "✅ Retour supprimé avec succès!\n\n";
    $successMsg .= "🧾 Facture: {$ret['BillingNumber']}\n";
    if ($exactStock && $stockAfter < 0) {
      $successMsg .= "📦 Produit: $productName — stock provisoire: $stockAfter\n";
      $successMsg .= "👉 Refaites maintenant le retour de $retQty : le stock reviendra à $stockBefore\n";
    } elseif ($stockRemoved < $retQty) {
      $successMsg .= "📦 Produit: $productName — stock mis à 0 (seulement $stockRemoved retiré(s) sur $retQty)\n";
      $successMsg .= "⚠️ Pensez à faire un inventaire physique de ce produit\n";
    } else {
      $successMsg .= "📦 Produit: $productName (−$retQty retiré(s) du stock)\n";
    }
    $successMsg .= "💰 Montant du retour: " . number_format($returnAmount, 0, ',', ' ') . " GNF";
    if ($invoiceAdjusted) {
      if ($restoredPaid > 0) {
        $successMsg .= "\n🧾 Remis sur le payé de la facture: " . number_format($restoredPaid, 0, ',', ' ') . " GNF";
      }
      if ($restoredDues > 0) {
        $successMsg .= "\n🧾 Remis sur le reste à payer: " . number_format($restoredDues, 0, ',', ' ') . " GNF";
      }
      if ($advanceWithdrawn > 0) {
        $successMsg .= "\n↩️ Retiré de l'avance du client: " . number_format($advanceWithdrawn, 0, ',', ' ') . " GNF";
      }
      if ($advanceShortfall > 0) {
        $successMsg .= "\n⚠️ " . number_format($advanceShortfall, 0, ',', ' ') . " GNF d'avance étaient déjà dépensés : ajoutés au reste à payer";
      }
      if ($customerMasterId) {
        $successMsg .= "\n👤 Compte client recalculé: " . $customerName;
      }
    } else {
      $successMsg .= "\n⚠️ Facture introuvable : seul le stock a été corrigé";
    }

    $_SESSION['success_message'] = $successMsg;
    debug_log("=== FIN SUPPRESSION RETOUR (SUCCÈS) ===\n");
    header('Location: factures.php#tab-retours');
    exit;

  } catch (Exception $e) {
    mysqli_rollback($con);
    mysqli_autocommit($con, TRUE);
    debug_log("ERREUR: " . $e->getMessage());
    $_SESSION['error_message'] = "❌ Erreur lors de la suppression du retour: " . $e->getMessage();
    debug_log("=== FIN SUPPRESSION RETOUR (ERREUR) ===\n");
    header('Location: factures.php#tab-retours');
    exit;
  }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <title>Gestion des stocks | Factures et Transactions</title>
  <?php include_once('includes/cs.php'); ?>
  <?php include_once('includes/responsive.php'); ?>
</head>
<body>

<?php include_once('includes/header.php'); ?>
<?php include_once('includes/sidebar.php'); ?>

<div id="content">
  <div id="content-header">
    <div id="breadcrumb">
      <a href="dashboard.php" title="Aller à l'accueil" class="tip-bottom">
        <i class="icon-home"></i> Accueil
      </a>
      <a href="factures.php" class="current">Factures & Transactions</a>
    </div>
    <h1>Gérer les factures et transactions</h1>
  </div>

  <div class="container-fluid">
    <hr>

    <?php
    if (isset($_SESSION['success_message'])) {
      echo '<div class="alert alert-success">
              <button type="button" class="close" data-dismiss="alert">&times;</button>
              <strong>✅ Succès!</strong><br>' . nl2br(htmlspecialchars($_SESSION['success_message'])) . '
            </div>';
      unset($_SESSION['success_message']);
    }
    if (isset($_SESSION['error_message'])) {
      echo '<div class="alert alert-error">
              <button type="button" class="close" data-dismiss="alert">&times;</button>
              <strong>❌ Erreur!</strong><br>' . nl2br(htmlspecialchars($_SESSION['error_message'])) . '
            </div>';
      unset($_SESSION['error_message']);
    }

    // Proposition de forcer la suppression d'un retour malgré un stock insuffisant
    if (isset($_SESSION['return_force_prompt'])) {
      $fp = $_SESSION['return_force_prompt'];
      unset($_SESSION['return_force_prompt']);
      $fpStock = rtrim(rtrim(number_format($fp['stock'], 2, '.', ''), '0'), '.');
      $fpQty   = rtrim(rtrim(number_format($fp['qty'],   2, '.', ''), '0'), '.');
      ?>
      <div class="alert alert-block">
        <h4>Supprimer ce retour quand même ?</h4>
        <p>
          Facture <strong><?= htmlspecialchars($fp['billing']); ?></strong> —
          « <?= htmlspecialchars($fp['product']); ?> » : il reste <strong><?= $fpStock; ?></strong> en stock
          pour un retour de <strong><?= $fpQty; ?></strong>.
          Dans les deux cas, le montant du retour est remis sur la facture et le compte du client est recalculé.
        </p>
        <p>
          <strong>Vous allez refaire ce retour tout de suite ?</strong>
          Le stock sera diminué de <?= $fpQty; ?> exactement (il passera un instant à
          <?= rtrim(rtrim(number_format($fp['stock'] - $fp['qty'], 2, '.', ''), '0'), '.'); ?>),
          puis le nouveau retour le ramènera à <?= $fpStock; ?>.
        </p>
        <p>
          <strong>Vous supprimez ce retour définitivement ?</strong>
          Le stock sera mis à 0 ; faites ensuite un inventaire physique de ce produit.
        </p>
        <p>
          <a href="factures.php?delete_return_id=<?= intval($fp['id']); ?>&action=delete_return&force=2"
             class="btn btn-primary"
             onclick="return confirm('Supprimer ce retour pour le refaire ensuite ?')">
            <i class="icon-repeat"></i> Supprimer pour refaire le retour
          </a>
          <a href="factures.php?delete_return_id=<?= intval($fp['id']); ?>&action=delete_return&force=1"
             class="btn btn-danger"
             onclick="return confirm('Supprimer définitivement ce retour et mettre le stock à 0 ?')">
            <i class="icon-trash"></i> Supprimer définitivement
          </a>
          <a href="factures.php#tab-retours" class="btn">Annuler</a>
        </p>
      </div>
      <?php
    }
    ?>

    <div class="widget-box">
      <div class="widget-title">
        <ul class="nav nav-tabs">
          <li class="active"><a data-toggle="tab" href="#tab-comptant">Factures Comptant</a></li>
          <li><a data-toggle="tab" href="#tab-credit">Factures à Terme</a></li>
          <li><a data-toggle="tab" href="#tab-transactions">Transactions de Caisse</a></li>
          <li><a data-toggle="tab" href="#tab-retours">Retours</a></li>
        </ul>
      </div>
      <div class="widget-content tab-content">

        <!-- ═══ ONGLET FACTURES COMPTANT ═══ -->
        <div id="tab-comptant" class="tab-pane active">
          <div class="widget-box">
            <div class="widget-title">
              <span class="icon"><i class="icon-th"></i></span>
              <h5>Liste des factures comptant</h5>
            </div>
            <div class="widget-content nopadding">
              <table class="table table-bordered data-table">
                <thead>
                  <tr>
                    <th>#</th>
                    <th>Numéro de facture</th>
                    <th>Date</th>
                    <th>Nombre d'articles</th>
                    <th>Total</th>
                    <th>Action</th>
                  </tr>
                </thead>
                <tbody>
                  <?php
                  $factureComptantQuery = mysqli_query($con,
                    "SELECT BillingId, CartDate, COUNT(*) as ItemCount, SUM(Price * ProductQty) as Total
                     FROM tblcart WHERE IsCheckOut = 1
                     GROUP BY BillingId, CartDate
                     ORDER BY CartDate DESC"
                  );
                  $cnt = 1;
                  while ($row = mysqli_fetch_assoc($factureComptantQuery)):
                  ?>
                  <tr>
                    <td><?= $cnt++; ?></td>
                    <td><?= htmlspecialchars($row['BillingId']); ?></td>
                    <td><?= date('d/m/Y H:i', strtotime($row['CartDate'])); ?></td>
                    <td><?= htmlspecialchars($row['ItemCount']); ?></td>
                    <td><?= number_format($row['Total'], 2); ?> GNF</td>
                    <td>
                      <a href="facture-details.php?id=<?= urlencode($row['BillingId']); ?>&type=cart" class="btn btn-info btn-mini">
                        <i class="icon-eye-open"></i> Détails
                      </a>
                      <a href="factures.php?delete_id=<?= urlencode($row['BillingId']); ?>&type=cart&action=delete_invoice"
                         class="btn btn-danger btn-mini"
                         onclick="return confirm('⚠️ SUPPRESSION COMPLÈTE DE LA FACTURE\n\nCette action va supprimer:\n• Articles de la facture\n• Client associé\n• Paiements liés\n• Distributions\n• Retours effectués\n• Avances excédentaires\n\nLe stock sera restauré.\n\n✋ Cette action est IRRÉVERSIBLE!\n\nConfirmer?')">
                        <i class="icon-trash"></i> Supprimer
                      </a>
                    </td>
                  </tr>
                  <?php endwhile; ?>
                </tbody>
              </table>
            </div>
          </div>
        </div>

        <!-- ═══ ONGLET FACTURES À TERME ═══ -->
        <div id="tab-credit" class="tab-pane">
          <div class="widget-box">
            <div class="widget-title">
              <span class="icon"><i class="icon-th"></i></span>
              <h5>Liste des factures à terme</h5>
            </div>
            <div class="widget-content nopadding">
              <table class="table table-bordered data-table">
                <thead>
                  <tr>
                    <th>#</th>
                    <th>Numéro de facture</th>
                    <th>Date</th>
                    <th>Nombre d'articles</th>
                    <th>Total</th>
                    <th>Action</th>
                  </tr>
                </thead>
                <tbody>
                  <?php
                  $factureCreditQuery = mysqli_query($con,
                    "SELECT c.BillingId, c.CartDate,
                            COUNT(c.ID) as ItemCount,
                            SUM(c.Price * c.ProductQty) as Total,
                            cust.CustomerName,
                            cust.Dues,
                            cm.AdvanceBalance,
                            adv.total_advance_used
                     FROM tblcreditcart c
                     LEFT JOIN tblcustomer cust ON cust.BillingNumber = c.BillingId
                     LEFT JOIN tblcustomer_master cm ON cm.id = cust.customer_master_id
                     LEFT JOIN (
                       SELECT RelatedInvoice, SUM(ABS(Amount)) as total_advance_used
                       FROM tbl_customer_advances
                       WHERE AdvanceType = 'usage' AND Status = 'active'
                       GROUP BY RelatedInvoice
                     ) adv ON adv.RelatedInvoice = c.BillingId
                     WHERE c.IsCheckOut = 1
                     GROUP BY c.BillingId, c.CartDate, cust.CustomerName, cust.Dues, cm.AdvanceBalance, adv.total_advance_used
                     ORDER BY c.CartDate DESC"
                  );
                  $cnt = 1;
                  while ($row = mysqli_fetch_assoc($factureCreditQuery)):
                    $duesClass   = ($row['Dues'] > 0) ? 'text-warning' : 'text-success';
                    $duesText    = ($row['Dues'] > 0) ? 'Impayé: ' . number_format($row['Dues'], 2) . ' GNF' : 'Soldé';
                    $advUsed     = floatval($row['total_advance_used']);
                    
                    $confirmMsg  = "⚠️ SUPPRESSION COMPLÈTE DE LA FACTURE\n\n"
                                 . "Cette action va supprimer:\n"
                                 . "• " . $row['ItemCount'] . " article(s)\n"
                                 . "• Client: " . addslashes($row['CustomerName']) . "\n"
                                 . "• Paiements et distributions\n"
                                 . "• Retours effectués\n"
                                 . "• Stock sera restauré";
                    if ($advUsed > 0) {
                      $confirmMsg .= "\n• Avance restituée: " . number_format($advUsed, 0, ',', '.') . " GNF";
                    }
                    $confirmMsg .= "\n\n✋ Cette action est IRRÉVERSIBLE!\n\nConfirmer?";
                  ?>
                  <tr>
                    <td><?= $cnt++; ?></td>
                    <td><?= htmlspecialchars($row['BillingId']); ?></td>
                    <td><?= date('d/m/Y H:i', strtotime($row['CartDate'])); ?></td>
                    <td><?= htmlspecialchars($row['ItemCount']); ?></td>
                    <td>
                      <?= number_format($row['Total'], 2); ?> GNF
                      <br><small class="<?= $duesClass; ?>"><?= htmlspecialchars($duesText); ?></small>
                      <?php if ($row['CustomerName']): ?>
                        <br><small class="text-muted">Client: <?= htmlspecialchars($row['CustomerName']); ?></small>
                      <?php endif; ?>
                      <?php if ($advUsed > 0): ?>
                        <br><small class="text-info">
                          <i class="icon-arrow-left"></i> Avance utilisée: <?= number_format($advUsed, 0, ',', ' '); ?> GNF
                        </small>
                      <?php endif; ?>
                    </td>
                    <td>
                      <a href="facture-details.php?id=<?= urlencode($row['BillingId']); ?>&type=credit" class="btn btn-info btn-mini">
                        <i class="icon-eye-open"></i> Détails
                      </a>
                      <a href="factures.php?delete_id=<?= urlencode($row['BillingId']); ?>&type=credit&action=delete_invoice"
                         class="btn btn-danger btn-mini"
                         onclick="return confirm(<?= htmlspecialchars(json_encode($confirmMsg)); ?>)">
                        <i class="icon-trash"></i> Supprimer
                      </a>
                    </td>
                  </tr>
                  <?php endwhile; ?>
                </tbody>
              </table>
            </div>
          </div>
        </div>

        <!-- ═══ ONGLET TRANSACTIONS DE CAISSE ═══ -->
        <div id="tab-transactions" class="tab-pane">
          <div class="widget-box">
            <div class="widget-title">
              <span class="icon"><i class="icon-th"></i></span>
              <h5>Liste des transactions de caisse</h5>
            </div>
            <div class="widget-content nopadding">
              <table class="table table-bordered data-table">
                <thead>
                  <tr>
                    <th>#</th>
                    <th>Date</th>
                    <th>Type</th>
                    <th>Montant</th>
                    <th>Solde après</th>
                    <th>Commentaires</th>
                    <th>Action</th>
                  </tr>
                </thead>
                <tbody>
                  <?php
                  $transactionQuery = mysqli_query($con,
                    "SELECT ID, TransDate, TransType, Amount, BalanceAfter, Comments
                     FROM tblcashtransactions
                     ORDER BY TransDate DESC, ID DESC"
                  );
                  $cnt = 1;
                  while ($row = mysqli_fetch_assoc($transactionQuery)):
                    $ttype         = strtolower($row['TransType']);
                    $isCredit      = in_array($ttype, ['in','credit','deposit','dépôt']);
                    $typeClass     = $isCredit ? 'label label-success' : 'label label-important';
                    $amountClass   = $isCredit ? 'text-success' : 'text-error';
                  ?>
                  <tr>
                    <td><?= $cnt++; ?></td>
                    <td><?= date('d/m/Y H:i', strtotime($row['TransDate'])); ?></td>
                    <td><span class="<?= $typeClass; ?>"><?= htmlspecialchars($row['TransType']); ?></span></td>
                    <td class="<?= $amountClass; ?>"><?= number_format($row['Amount'], 2); ?> GNF</td>
                    <td><strong><?= number_format($row['BalanceAfter'], 2); ?> GNF</strong></td>
                    <td><?= !empty($row['Comments']) ? htmlspecialchars($row['Comments']) : '<em class="text-muted">Aucun</em>'; ?></td>
                    <td>
                      <a href="factures.php?delete_transaction_id=<?= $row['ID']; ?>&action=delete_transaction"
                         class="btn btn-danger btn-mini"
                         onclick="return confirm('⚠️ SUPPRESSION DE TRANSACTION\n\nCette action va:\n• Supprimer la transaction\n• Recalculer tous les soldes suivants\n\nType: <?= addslashes($row['TransType']); ?>\nMontant: <?= number_format($row['Amount'], 2); ?> GNF\n\n✋ Cette action est IRRÉVERSIBLE!\n\nConfirmer?')">
                        <i class="icon-trash"></i> Supprimer
                      </a>
                    </td>
                  </tr>
                  <?php endwhile; ?>
                </tbody>
              </table>
            </div>
          </div>
        </div>

        <!-- ═══ ★ NOUVEAU : ONGLET RETOURS ═══ -->
        <div id="tab-retours" class="tab-pane">
          <div class="widget-box">
            <div class="widget-title">
              <span class="icon"><i class="icon-th"></i></span>
              <h5>Liste des retours</h5>
            </div>
            <div class="widget-content nopadding">
              <table class="table table-bordered data-table">
                <thead>
                  <tr>
                    <th>#</th>
                    <th>Date du retour</th>
                    <th>Facture</th>
                    <th>Client</th>
                    <th>Produit</th>
                    <th>Quantité</th>
                    <th>Montant</th>
                    <th>Motif</th>
                    <th>Action</th>
                  </tr>
                </thead>
                <tbody>
                  <?php
                  $returnsListQuery = mysqli_query($con,
                    "SELECT r.ID, r.BillingNumber, r.ReturnDate, r.Quantity, r.ReturnPrice, r.Reason,
                            p.ProductName, p.Stock,
                            cust.CustomerName,
                            CASE WHEN EXISTS (SELECT 1 FROM tblcreditcart cc WHERE cc.BillingId = r.BillingNumber)
                                 THEN 'credit' ELSE 'cart' END AS InvoiceType
                     FROM tblreturns r
                     LEFT JOIN tblproducts p    ON p.ID = r.ProductID
                     LEFT JOIN tblcustomer cust ON cust.BillingNumber = r.BillingNumber
                     ORDER BY r.ReturnDate DESC, r.ID DESC"
                  );
                  $cnt = 1;
                  while ($returnsListQuery && ($row = mysqli_fetch_assoc($returnsListQuery))):
                    $qty       = floatval($row['Quantity']);
                    $amount    = RETURN_PRICE_IS_UNIT_PRICE
                                 ? floatval($row['ReturnPrice']) * $qty
                                 : floatval($row['ReturnPrice']);
                    $typeLabel = ($row['InvoiceType'] == 'credit') ? 'À terme' : 'Comptant';
                    $prodName  = $row['ProductName'] ? $row['ProductName'] : 'Produit supprimé';

                    $confirmMsg  = "⚠️ SUPPRESSION DU RETOUR\n\n"
                                 . "Facture: " . $row['BillingNumber'] . "\n"
                                 . "Produit: " . $prodName . " (qté " . $qty . ")\n"
                                 . "Montant: " . number_format($amount, 0, ',', ' ') . " GNF\n\n"
                                 . "Cette action va:\n"
                                 . "• Retirer " . $qty . " du stock\n"
                                 . "• Remettre " . number_format($amount, 0, ',', ' ') . " GNF sur la facture et le reste à payer\n"
                                 . "• Recalculer le compte du client\n\n"
                                 . "✋ Cette action est IRRÉVERSIBLE!\n\nConfirmer?";
                  ?>
                  <tr>
                    <td><?= $cnt++; ?></td>
                    <td><?= date('d/m/Y H:i', strtotime($row['ReturnDate'])); ?></td>
                    <td>
                      <a href="facture-details.php?id=<?= urlencode($row['BillingNumber']); ?>&type=<?= $row['InvoiceType']; ?>">
                        <?= htmlspecialchars($row['BillingNumber']); ?>
                      </a>
                      <br><small class="text-muted"><?= $typeLabel; ?></small>
                    </td>
                    <td><?= $row['CustomerName'] ? htmlspecialchars($row['CustomerName']) : '<em class="text-muted">—</em>'; ?></td>
                    <td><?= htmlspecialchars($prodName); ?></td>
                    <td><?= rtrim(rtrim(number_format($qty, 2, '.', ''), '0'), '.'); ?></td>
                    <td><?= number_format($amount, 0, ',', ' '); ?> GNF</td>
                    <td><?= !empty($row['Reason']) ? htmlspecialchars($row['Reason']) : '<em class="text-muted">Aucun</em>'; ?></td>
                    <td>
                      <a href="factures.php?delete_return_id=<?= intval($row['ID']); ?>&action=delete_return"
                         class="btn btn-danger btn-mini"
                         onclick="return confirm(<?= htmlspecialchars(json_encode($confirmMsg)); ?>)">
                        <i class="icon-trash"></i> Supprimer
                      </a>
                    </td>
                  </tr>
                  <?php endwhile; ?>
                </tbody>
              </table>
            </div>
          </div>
        </div>

      </div><!-- tab-content -->
    </div><!-- widget-box -->
  </div><!-- container-fluid -->
</div><!-- content -->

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
  // Rouvrir le bon onglet après une suppression (ex: factures.php#tab-retours)
  $(function () {
    if (window.location.hash) {
      $('.nav-tabs a[href="' + window.location.hash + '"]').tab('show');
    }
  });
</script>
</body>
</html>