<?php
session_start();
error_reporting(E_ALL);
ini_set('display_errors', 1);
include('includes/dbconnection.php');
include_once('includes/sms_solde.php');
if(strlen($_SESSION['imsaid'])==0){header('location:logout.php');exit;}
$successMessage='';$errorMessage='';$processedInvoices=[];

// ── SUPPRESSION AVANCE PURE ─────────────────────────────────
if(isset($_POST['delete_advance'])){
    $aid=intval($_POST['advance_id']);
    mysqli_begin_transaction($con);
    try{
        $ar=mysqli_fetch_assoc(mysqli_query($con,"SELECT * FROM tbl_customer_advances WHERE ID=$aid LIMIT 1"));
        if(!$ar)throw new Exception("Avance introuvable.");
        $cmId=$ar['CustomerMasterID'];$amt=floatval($ar['Amount']);
        $mr=mysqli_fetch_assoc(mysqli_query($con,"SELECT AdvanceBalance FROM tblcustomer_master WHERE id=$cmId LIMIT 1"));
        if(!$mr)throw new Exception("Client introuvable.");
        $nb=max(0,floatval($mr['AdvanceBalance'])-$amt);
        mysqli_query($con,"UPDATE tblcustomer_master SET AdvanceBalance=$nb WHERE id=$cmId");
        mysqli_query($con,"UPDATE tbl_customer_advances SET Status='cancelled' WHERE ID=$aid");
        mysqli_commit($con);
        $successMessage="Avance supprimée. Nouveau solde : <strong>".number_format($nb,0,',',' ')." GNF</strong>";
    }catch(Exception $e){mysqli_rollback($con);$errorMessage="Erreur : ".$e->getMessage();}
}

// ── SUPPRESSION PAIEMENT + avance EXC- liée ────────────────
if(isset($_POST['delete_payment'])){
    $pid=intval($_POST['payment_id']);
    mysqli_begin_transaction($con);
    try{
        $pr=mysqli_fetch_assoc(mysqli_query($con,"SELECT * FROM tblpayments WHERE ID=$pid LIMIT 1"));
        if(!$pr)throw new Exception("Paiement introuvable.");
        $pAmt=floatval($pr['PaymentAmount']);$billNum=$pr['BillingNumber'];

        $dr=mysqli_query($con,"SELECT * FROM tblpayment_invoice_distribution WHERE PaymentID=$pid AND IsAdvance=0");
        if($dr&&mysqli_num_rows($dr)>0){
            while($row=mysqli_fetch_assoc($dr)){
                $invId=intval($row['InvoiceID']);$app=floatval($row['AmountApplied']);
                $ir=mysqli_fetch_assoc(mysqli_query($con,"SELECT Paid,Dues FROM tblcustomer WHERE ID=$invId LIMIT 1"));
                if($ir){$np=max(0,floatval($ir['Paid'])-$app);$nd=floatval($ir['Dues'])+$app;mysqli_query($con,"UPDATE tblcustomer SET Paid=$np,Dues=$nd WHERE ID=$invId");}
            }
        } else {
            $bn=mysqli_real_escape_string($con,$billNum);
            $cr=mysqli_fetch_assoc(mysqli_query($con,"SELECT ID,Paid,Dues FROM tblcustomer WHERE BillingNumber='$bn' LIMIT 1"));
            if($cr){$np=max(0,floatval($cr['Paid'])-$pAmt);$nd=floatval($cr['Dues'])+$pAmt;mysqli_query($con,"UPDATE tblcustomer SET Paid=$np,Dues=$nd WHERE ID={$cr['ID']}");}
        }
        mysqli_query($con,"DELETE FROM tblpayment_invoice_distribution WHERE PaymentID=$pid");
        mysqli_query($con,"DELETE FROM tblpayments WHERE ID=$pid");

        $advCancelled=false;$advAmtRemoved=0;
        $er=mysqli_fetch_assoc(mysqli_query($con,"SELECT ID,Amount,CustomerMasterID FROM tbl_customer_advances WHERE ReferenceNumber='EXC-$pid' AND Status='active' LIMIT 1"));
        if(!$er){
            $payDate=$pr['PaymentDate'];
            $er=mysqli_fetch_assoc(mysqli_query($con,"SELECT ID,Amount,CustomerMasterID FROM tbl_customer_advances WHERE ReferenceNumber LIKE 'EXC-%' AND Status='active' AND DATE_FORMAT(ProcessedDate,'%Y-%m-%d %H:%i:%s')=DATE_FORMAT('$payDate','%Y-%m-%d %H:%i:%s') LIMIT 1"));
        }
        if(!$er){
            $payDate=$pr['PaymentDate'];
            $cmIdForSearch=0;
            $custRow=mysqli_fetch_assoc(mysqli_query($con,"SELECT CustomerName,MobileNumber FROM tblcustomer WHERE ID={$pr['CustomerID']} LIMIT 1"));
            if($custRow){
                $cnEsc=mysqli_real_escape_string($con,$custRow['CustomerName']);
                $moEsc=mysqli_real_escape_string($con,$custRow['MobileNumber']);
                $cmRow2=mysqli_fetch_assoc(mysqli_query($con,"SELECT id FROM tblcustomer_master WHERE CustomerName='$cnEsc' AND CustomerContact='$moEsc' LIMIT 1"));
                if($cmRow2)$cmIdForSearch=intval($cmRow2['id']);
            }
            if($cmIdForSearch>0){
                $er=mysqli_fetch_assoc(mysqli_query($con,"SELECT ID,Amount,CustomerMasterID FROM tbl_customer_advances WHERE CustomerMasterID=$cmIdForSearch AND ReferenceNumber LIKE 'EXC-%' AND Status='active' AND ProcessedDate >= DATE_SUB('$payDate', INTERVAL 1 MINUTE) AND ProcessedDate <= DATE_ADD('$payDate', INTERVAL 1 MINUTE) LIMIT 1"));
            }
        }
        if($er){
            $eId=intval($er['ID']);$eAmt=floatval($er['Amount']);$eCmId=intval($er['CustomerMasterID']);
            $em=mysqli_fetch_assoc(mysqli_query($con,"SELECT AdvanceBalance FROM tblcustomer_master WHERE id=$eCmId LIMIT 1"));
            if(!$em)throw new Exception("Client master introuvable pour l'avance ID=$eId.");
            $nb=max(0,floatval($em['AdvanceBalance'])-$eAmt);
            if(!mysqli_query($con,"UPDATE tblcustomer_master SET AdvanceBalance=$nb WHERE id=$eCmId"))throw new Exception("Erreur maj solde avance: ".mysqli_error($con));
            if(!mysqli_query($con,"UPDATE tbl_customer_advances SET Status='cancelled' WHERE ID=$eId"))throw new Exception("Erreur annulation avance: ".mysqli_error($con));
            $advCancelled=true;$advAmtRemoved=$eAmt;
        }
        mysqli_commit($con);
        $successMessage="Paiement de <strong>".number_format($pAmt,0,',',' ')." GNF</strong> supprimé. Dette restaurée.";
        if($advCancelled)$successMessage.="<br>💰 Avance de <strong>".number_format($advAmtRemoved,0,',',' ')." GNF</strong> également annulée.";
    }catch(Exception $e){mysqli_rollback($con);$errorMessage="Erreur suppression : ".$e->getMessage();}
}

// ── NOUVEAU PAIEMENT ────────────────────────────────────────
if(isset($_POST['process_payment'])){
    $payAmt=floatval($_POST['payment_amount']);
    $payMethod=mysqli_real_escape_string($con,$_POST['payment_method']??'Cash');
    $payCom=mysqli_real_escape_string($con,$_POST['payment_comments']??'');
    $cmIdPost=intval($_POST['customer_master_id']??0);

    if(!is_numeric($payAmt)||$payAmt<=0){$errorMessage="Montant invalide.";}
    elseif($cmIdPost<=0){$errorMessage="Identifiant client invalide.";}
    else{
        mysqli_begin_transaction($con);
        try{
            $mr=mysqli_fetch_assoc(mysqli_query($con,"SELECT id,CustomerName,CustomerContact FROM tblcustomer_master WHERE id=$cmIdPost LIMIT 1"));
            if(!$mr)throw new Exception("Client introuvable (ID=$cmIdPost).");
            $cmId=intval($mr['id']);
            $cName=mysqli_real_escape_string($con,$mr['CustomerName']);
            $cMobile=mysqli_real_escape_string($con,$mr['CustomerContact']);

            $ir=mysqli_query($con,"SELECT ID,BillingNumber,Dues,Paid FROM tblcustomer WHERE CustomerName='$cName' AND MobileNumber='$cMobile' AND Dues>0 ORDER BY Dues DESC");
            if(!$ir)throw new Exception("Erreur SQL: ".mysqli_error($con));

            $rem=$payAmt;$processedInvoices=[];$totalProcessed=0;$allInv=[];
            if($ir&&mysqli_num_rows($ir)>0)while($inv=mysqli_fetch_assoc($ir))$allInv[]=$inv;

            $firstBill=!empty($allInv)?$allInv[0]['BillingNumber']:'AVANCE';
            $firstCustId=!empty($allInv)?intval($allInv[0]['ID']):0;
            $ref=($firstBill!=='AVANCE'?$firstBill:'ADV').'-AUTO-'.date('YmdHis');

            $ins=mysqli_query($con,"INSERT INTO tblpayments (CustomerID,BillingNumber,PaymentAmount,PaymentMethod,ReferenceNumber,Comments) VALUES ($firstCustId,'$firstBill',$payAmt,'$payMethod','$ref','$payCom')");
            if(!$ins)throw new Exception("Erreur insertion paiement: ".mysqli_error($con));
            $mainPid=intval(mysqli_insert_id($con));

            foreach($allInv as $inv){
                if($rem<=0)break;
                $invId=intval($inv['ID']);$bn=$inv['BillingNumber'];
                $due=floatval($inv['Dues']);$paid=floatval($inv['Paid']);
                if($due<=0)continue;
                $apply=min($rem,$due);
                $np=$paid+$apply;$nd=$due-$apply;
                mysqli_query($con,"UPDATE tblcustomer SET Paid=$np,Dues=$nd WHERE ID=$invId");
                $bns=mysqli_real_escape_string($con,$bn);
                mysqli_query($con,"INSERT INTO tblpayment_invoice_distribution (PaymentID,InvoiceID,BillingNumber,AmountApplied,IsAdvance) VALUES ($mainPid,$invId,'$bns',$apply,0)");
                $processedInvoices[]=['billing_number'=>$bn,'amount'=>$apply,'previous_due'=>$due,'remaining_due'=>$nd,'is_fully_paid'=>($nd==0)];
                $totalProcessed+=$apply;$rem-=$apply;
            }

            if($rem>0){
                $br=mysqli_fetch_assoc(mysqli_query($con,"SELECT AdvanceBalance FROM tblcustomer_master WHERE id=$cmId LIMIT 1"));
                $curBal=$br?floatval($br['AdvanceBalance']):0;
                $newBal=$curBal+$rem;
                $admin=intval($_SESSION['imsaid']);
                $advRef=(count($processedInvoices)>0)?'EXC-'.$mainPid:'ADV-'.$mainPid;
                if(count($processedInvoices)>0){
                    $advCom=mysqli_real_escape_string($con,"Excédent du versement #$mainPid de ".number_format($payAmt,0,',',' ')." GNF. Dette soldée : ".number_format($totalProcessed,0,',',' ')." GNF. Excédent : ".number_format($rem,0,',',' ')." GNF.");
                }else{
                    $rc=!empty($_POST['payment_comments'])?$_POST['payment_comments']:'Aucune dette en cours.';
                    $advCom=mysqli_real_escape_string($con,"Dépôt d'avance de ".number_format($payAmt,0,',',' ')." GNF. ".$rc);
                }
                $ia=mysqli_query($con,"INSERT INTO tbl_customer_advances (CustomerMasterID,AdvanceType,Amount,BalanceAfter,PaymentMethod,ReferenceNumber,Comments,ProcessedBy,ProcessedDate,Status) VALUES ($cmId,'deposit',$rem,$newBal,'$payMethod','$advRef','$advCom',$admin,NOW(),'active')");
                $advIdNew=intval(mysqli_insert_id($con));
                if(!$ia)throw new Exception("Erreur avance: ".mysqli_error($con));
                mysqli_query($con,"INSERT INTO tblpayment_invoice_distribution (PaymentID,InvoiceID,BillingNumber,AmountApplied,IsAdvance) VALUES ($mainPid,0,'AVANCE',$rem,1)");
                mysqli_query($con,"UPDATE tblcustomer_master SET AdvanceBalance=$newBal WHERE id=$cmId");
                mysqli_commit($con);
                // SMS : versement (si des dettes ont été payées) ou dépôt d'avance pur
                if(count($processedInvoices)>0){sms_solde_client($con,'versement',$payAmt,'',$cmId,'',(string)$mainPid);}
                else{sms_solde_client($con,'depot_avance',$payAmt,'',$cmId,'','adv_deposit_'.$advIdNew);}
                if(count($processedInvoices)>0){
                    $successMessage="✅ <strong>Versement de ".number_format($payAmt,0,',',' ')." GNF</strong> traité sur <strong>".count($processedInvoices)." facture(s)</strong>.<br>💰 Excédent <strong>".number_format($rem,0,',',' ')." GNF</strong> → AVANCE CLIENT.<br>🎯 Solde d'avance : <strong>".number_format($newBal,0,',',' ')." GNF</strong>";
                }else{
                    $successMessage="✅ Avance de <strong>".number_format($payAmt,0,',',' ')." GNF</strong> créée !<br>🎯 Solde d'avance : <strong>".number_format($newBal,0,',',' ')." GNF</strong>";
                }
            }elseif(count($processedInvoices)>0){
                mysqli_commit($con);
                sms_solde_client($con,'versement',$payAmt,'',$cmId,'',(string)$mainPid);
                $successMessage="✅ Paiement de <strong>".number_format($payAmt,0,',',' ')." GNF</strong> traité sur <strong>".count($processedInvoices)." facture(s)</strong>. Toutes les dettes soldées !";
            }else{throw new Exception("Aucune facture à traiter.");}
        }catch(Exception $e){mysqli_rollback($con);$errorMessage="Erreur paiement : ".$e->getMessage();}
    }
}

// ── CHARGEMENT DONNÉES ──────────────────────────────────────
if(!isset($_GET['name'])||!isset($_GET['mobile'])){header('location:client-account.php');exit;}
$customerName=mysqli_real_escape_string($con,$_GET['name']);
$mobile=mysqli_real_escape_string($con,$_GET['mobile']);

$clientMaster=mysqli_fetch_assoc(mysqli_query($con,"SELECT id,CustomerName,CustomerContact,CustomerEmail,CustomerAddress,AdvanceBalance,TotalPurchases,TotalDues,CreditLimit,LastPurchaseDate,Status FROM tblcustomer_master WHERE CustomerName='$customerName' AND CustomerContact='$mobile' LIMIT 1"));
if(!$clientMaster){header('location:client-account.php?error=client_not_found');exit;}
$customerMasterID=intval($clientMaster['id']);
$advanceBalance=floatval($clientMaster['AdvanceBalance']??0);

$invResult=mysqli_query($con,"SELECT ID,BillingNumber,CustomerName,MobileNumber,BillingDate,FinalAmount,Paid,Dues,ModeofPayment FROM tblcustomer WHERE CustomerName='$customerName' AND MobileNumber='$mobile' ORDER BY BillingDate DESC");
$hasAdv=(bool)(mysqli_num_rows(mysqli_query($con,"SHOW TABLES LIKE 'tbl_customer_advances'"))>0);

$advances=[];$totalDeposits=$totalUsage=$totalRefunds=$totalAdj=0;
if($hasAdv){
    $ar=mysqli_query($con,"SELECT ID,AdvanceType,Amount,BalanceAfter,PaymentMethod,ReferenceNumber,Comments,ProcessedDate FROM tbl_customer_advances WHERE CustomerMasterID=$customerMasterID AND Status='active' ORDER BY ProcessedDate DESC");
    if($ar)while($a=mysqli_fetch_assoc($ar)){
        $advances[]=$a;
        $v=floatval($a['Amount']);
        switch($a['AdvanceType']){
            case'deposit':$totalDeposits+=$v;break;
            case'usage':$totalUsage+=abs($v);break;
            case'refund':$totalRefunds+=abs($v);break;
            case'adjustment':$totalAdj+=$v;break;
        }
    }
}

$payments=[];$totalPaymentsSum=0;

// ── Paiements classiques ────────────────────────────────────
$pr=mysqli_query($con,"SELECT p.ID,p.BillingNumber,p.PaymentAmount,p.PaymentMethod,p.ReferenceNumber,p.Comments,p.PaymentDate,p.CustomerID,c.CustomerName,c.MobileNumber,'payment' as TransactionType FROM tblpayments p INNER JOIN tblcustomer c ON p.CustomerID=c.ID WHERE c.CustomerName='$customerName' AND c.MobileNumber='$mobile' ORDER BY p.PaymentDate DESC,p.ID DESC");
if($pr)while($r=mysqli_fetch_assoc($pr)){$payments[]=$r;$totalPaymentsSum+=floatval($r['PaymentAmount']);}

if($hasAdv){
    // ── Dépôts d'avances directs (ADV-) ────────────────────
    $apr=mysqli_query($con,"SELECT ID,'AVANCE' as BillingNumber,Amount as PaymentAmount,PaymentMethod,ReferenceNumber,Comments,ProcessedDate as PaymentDate,CustomerMasterID as CustomerID,'advance' as TransactionType FROM tbl_customer_advances WHERE CustomerMasterID=$customerMasterID AND AdvanceType='deposit' AND Status='active' AND ReferenceNumber LIKE 'ADV-%'");
    if($apr)while($r=mysqli_fetch_assoc($apr)){
        $r['RealAdvanceID']=$r['ID'];
        $r['ID']='adv_deposit_'.$r['ID'];
        $r['CustomerName']=$clientMaster['CustomerName'];
        $r['MobileNumber']=$clientMaster['CustomerContact'];
        $payments[]=$r;
        $totalPaymentsSum+=floatval($r['PaymentAmount']);
    }

    // ── Utilisations d'avances ──────────────────────────────
    $aur=mysqli_query($con,"SELECT ID,RelatedInvoice as BillingNumber,ABS(Amount) as PaymentAmount,PaymentMethod,ReferenceNumber,Comments,ProcessedDate as PaymentDate,CustomerMasterID as CustomerID,'advance_usage' as TransactionType FROM tbl_customer_advances WHERE CustomerMasterID=$customerMasterID AND AdvanceType='usage' AND Status='active'");
    if($aur)while($r=mysqli_fetch_assoc($aur)){
        $r['RealAdvanceID']=$r['ID'];
        $r['ID']='adv_usage_'.$r['ID'];
        $r['CustomerName']=$clientMaster['CustomerName'];
        $r['MobileNumber']=$clientMaster['CustomerContact'];
        $payments[]=$r;
        $totalPaymentsSum+=floatval($r['PaymentAmount']);
    }

    // ── ✅ NOUVEAU : Remboursements d'avances ───────────────
    $arr=mysqli_query($con,"SELECT ID,'REMBOURSEMENT' as BillingNumber,ABS(Amount) as PaymentAmount,PaymentMethod,ReferenceNumber,Comments,ProcessedDate as PaymentDate,CustomerMasterID as CustomerID,'advance_refund' as TransactionType,BalanceAfter FROM tbl_customer_advances WHERE CustomerMasterID=$customerMasterID AND AdvanceType='refund' AND Status='active' ORDER BY ProcessedDate DESC");
    if($arr)while($r=mysqli_fetch_assoc($arr)){
        $r['RealAdvanceID']=$r['ID'];
        $r['ID']='adv_refund_'.$r['ID'];
        $r['CustomerName']=$clientMaster['CustomerName'];
        $r['MobileNumber']=$clientMaster['CustomerContact'];
        $payments[]=$r;
        // Les remboursements sont des sorties, on ne les additionne pas au total encaissé
    }
}

// ── Retours produits ────────────────────────────────────────
$rr=mysqli_query($con,"SELECT r.ID,r.BillingNumber,r.ReturnPrice as PaymentAmount,'Retour' as PaymentMethod,CONCAT('RET-', r.ID) as ReferenceNumber,r.Reason as Comments,r.ReturnDate as PaymentDate,c.ID as CustomerID,c.CustomerName,c.MobileNumber,'return' as TransactionType,r.Quantity,p.ProductName FROM tblreturns r INNER JOIN tblcustomer c ON r.BillingNumber = c.BillingNumber LEFT JOIN tblproducts p ON r.ProductID = p.ID WHERE c.CustomerName='$customerName' AND c.MobileNumber='$mobile' ORDER BY r.ReturnDate DESC");
if($rr)while($r=mysqli_fetch_assoc($rr)){
    $r['ID']='ret_'.$r['ID'];
    $r['IsReturn']=true;
    $r['ReturnQuantity']=$r['Quantity'];
    $r['ReturnProductName']=$r['ProductName'];
    $payments[]=$r;
}

usort($payments,function($a,$b){return strtotime($b['PaymentDate'])-strtotime($a['PaymentDate']);});

// ── SMS DU SOLDE POUR UN MOUVEMENT LISTÉ DANS CETTE PAGE ────
// Seuls les mouvements de l'historique ci-dessous peuvent être notifiés (versement, dépôt d'avance,
// utilisation d'avance, remboursement d'avance, retour). Montant et date sont relus dans la liste, pas dans le formulaire.
if(isset($_POST['send_sms_movement'])){
    $mk=(string)($_POST['mov_key']??'');
    $mov=null;
    foreach($payments as $p){if((string)$p['ID']===$mk){$mov=$p;break;}}
    if(!$mov){$errorMessage="Mouvement introuvable pour ce client.";}
    else{
        $smsTypes=['payment'=>'versement','advance'=>'depot_avance','advance_usage'=>'usage_avance','advance_refund'=>'remboursement_avance','return'=>'retour'];
        $tt=$mov['TransactionType'];
        $smsRef=in_array($tt,['advance_usage','return'])?trim((string)($mov['BillingNumber']??'')):'';
        $okSms=isset($smsTypes[$tt])&&sms_solde_client($con,$smsTypes[$tt],floatval($mov['PaymentAmount']),$smsRef,$customerMasterID,'',$mk,(string)$mov['PaymentDate']);
        if($okSms){$successMessage="📱 SMS du solde envoyé à <strong>".htmlspecialchars($clientMaster['CustomerName'])."</strong>.";}
        else{$errorMessage="SMS non envoyé (numéro du client absent ou invalide, ou service SMS indisponible). Détail dans le journal tblsms_log.";}
    }
}
$smsEnvoyes=sms_solde_deja_envoyes($con,$customerMasterID);

$totalInvoices=$totalAmount=$totalPaid=$totalDue=$unpaidCount=0;$invoices=[];
if($invResult)while($inv=mysqli_fetch_assoc($invResult)){$invoices[]=$inv;$totalInvoices++;$totalAmount+=floatval($inv['FinalAmount']);$totalPaid+=floatval($inv['Paid']);$totalDue+=floatval($inv['Dues']);if(floatval($inv['Dues'])>0)$unpaidCount++;}

// ── DÉTAIL DES ARTICLES PAR FACTURE ────────────────────────
$invoiceItems = [];
foreach($invoices as $inv) {
    $bn = mysqli_real_escape_string($con, $inv['BillingNumber']);
    $checkColumn = mysqli_query($con, "SHOW COLUMNS FROM tblcart LIKE 'CartType'");
    $hasCartType = mysqli_num_rows($checkColumn) > 0;
    if($hasCartType) {
        $itemsRes = mysqli_query($con,
            "SELECT c.ProductQty, c.Price, c.CartType,
                    p.ProductName, p.BrandName, p.ModelNumber
             FROM tblcart c
             LEFT JOIN tblproducts p ON c.ProductId = p.ID
             WHERE c.BillingId = '$bn' AND c.IsCheckOut = 1
             ORDER BY c.ID ASC"
        );
    } else {
        $itemsRes = mysqli_query($con,
            "SELECT c.ProductQty, c.Price,
                    p.ProductName, p.BrandName, p.ModelNumber
             FROM tblcart c
             LEFT JOIN tblproducts p ON c.ProductId = p.ID
             WHERE c.BillingId = '$bn' AND c.IsCheckOut = 1
             ORDER BY c.ID ASC"
        );
    }
    $items = [];
    if($itemsRes) {
        while($item = mysqli_fetch_assoc($itemsRes)) {
            if(!$hasCartType) { $item['CartType'] = 'regular'; }
            $items[] = $item;
        }
    }
    if(empty($items)) {
        $checkColumn2 = mysqli_query($con, "SHOW COLUMNS FROM tblcreditcart LIKE 'CartType'");
        $hasCartType2 = mysqli_num_rows($checkColumn2) > 0;
        if($hasCartType2) {
            $itemsRes2 = mysqli_query($con,
                "SELECT c.ProductQty, c.Price, c.CartType,
                        p.ProductName, p.BrandName, p.ModelNumber,
                        c.TypeEcheance, c.DateEcheance, c.StatutEcheance
                 FROM tblcreditcart c
                 LEFT JOIN tblproducts p ON c.ProductId = p.ID
                 WHERE c.BillingId = '$bn' AND c.IsCheckOut = 1
                 ORDER BY c.ID ASC"
            );
        } else {
            $itemsRes2 = mysqli_query($con,
                "SELECT c.ProductQty, c.Price,
                        p.ProductName, p.BrandName, p.ModelNumber,
                        c.TypeEcheance, c.DateEcheance, c.StatutEcheance
                 FROM tblcreditcart c
                 LEFT JOIN tblproducts p ON c.ProductId = p.ID
                 WHERE c.BillingId = '$bn' AND c.IsCheckOut = 1
                 ORDER BY c.ID ASC"
            );
        }
        if($itemsRes2) {
            while($item = mysqli_fetch_assoc($itemsRes2)) {
                if(!$hasCartType2) { $item['CartType'] = 'credit'; }
                $items[] = $item;
            }
        }
    }
    $invoiceItems[$inv['BillingNumber']] = $items;
}

// ── CALCUL HISTORIQUE RÉEL POUR CHAQUE REÇU ────────────────
$receiptData=[];
$paymentsSorted = $payments;
usort($paymentsSorted, function($a, $b) {
    return strtotime($a['PaymentDate']) - strtotime($b['PaymentDate']);
});
$runningDebt = $totalAmount;
$debtHistory = [];

foreach($paymentsSorted as $pay) {
    $pid = $pay['ID'];
    $isAdv   = ($pay['TransactionType'] === 'advance');
    $isUsage = ($pay['TransactionType'] === 'advance_usage');
    $isRefundAdv = ($pay['TransactionType'] === 'advance_refund');

    if($isAdv) {
        $realAdvId = isset($pay['RealAdvanceID']) ? intval($pay['RealAdvanceID']) : intval($pid);
        $abr = mysqli_fetch_assoc(mysqli_query($con, "SELECT BalanceAfter,Amount FROM tbl_customer_advances WHERE ID=$realAdvId LIMIT 1"));
        $bAfter  = $abr ? floatval($abr['BalanceAfter']) : $advanceBalance;
        $bBefore = max(0, $abr ? $bAfter - floatval($abr['Amount']) : 0);
        $debtHistory[$pid] = [
            'is_advance'         => true,
            'is_usage'           => false,
            'is_refund_adv'      => false,
            'total_paid_by_client'=> floatval($pay['PaymentAmount']),
            'clean_comments'     => $pay['Comments'] ?? '',
            'linked_adv_amount'  => 0,
            'linked_adv_balance' => $bAfter,
            'linked_adv_before'  => $bBefore,
            'has_linked_adv'     => false,
            'debt_after'         => $runningDebt,
            'debt_before'        => $runningDebt,
            'distribution'       => [],
            'excess'             => 0
        ];
        continue;
    }

    if($isUsage) {
        $usageAmt = floatval($pay['PaymentAmount']);
        $dBeforeUsage = $runningDebt;
        $runningDebt = max(0, $runningDebt - $usageAmt);
        $debtHistory[$pid] = [
            'is_advance'         => false,
            'is_usage'           => true,
            'is_refund_adv'      => false,
            'total_paid_by_client'=> $usageAmt,
            'clean_comments'     => $pay['Comments'] ?? '',
            'linked_adv_amount'  => 0,
            'linked_adv_balance' => 0,
            'linked_adv_before'  => 0,
            'has_linked_adv'     => false,
            'debt_after'         => $runningDebt,
            'debt_before'        => $dBeforeUsage,
            'distribution'       => [],
            'excess'             => 0
        ];
        continue;
    }

    // ✅ Remboursement d'avance — ne touche pas la dette factures
    if($isRefundAdv) {
        $realAdvId = isset($pay['RealAdvanceID']) ? intval($pay['RealAdvanceID']) : 0;
        $balAfter = floatval($pay['BalanceAfter'] ?? 0);
        $refAmt   = floatval($pay['PaymentAmount']);
        $balBefore = $balAfter + $refAmt; // solde avant = solde après + montant remboursé
        $debtHistory[$pid] = [
            'is_advance'         => false,
            'is_usage'           => false,
            'is_refund_adv'      => true,
            'total_paid_by_client'=> $refAmt,
            'clean_comments'     => $pay['Comments'] ?? '',
            'linked_adv_amount'  => 0,
            'linked_adv_balance' => $balAfter,
            'linked_adv_before'  => $balBefore,
            'has_linked_adv'     => false,
            'debt_after'         => $runningDebt,
            'debt_before'        => $runningDebt,
            'distribution'       => [],
            'excess'             => 0
        ];
        continue;
    }

    $numericPid = is_numeric($pid) ? intval($pid) : 0;
    $dist = [];
    if($numericPid > 0) {
        $dres = mysqli_query($con, "SELECT * FROM tblpayment_invoice_distribution WHERE PaymentID=$numericPid");
        if($dres) while($dr = mysqli_fetch_assoc($dres)) $dist[] = $dr;
    }

    $totalPaidByClient = floatval($pay['PaymentAmount']);
    $montantRegleSurFactures = floatval(array_sum(array_map(function($dr) {
        return $dr['IsAdvance'] == 0 ? floatval($dr['AmountApplied']) : 0;
    }, $dist)));
    $excess = floatval(array_sum(array_map(function($dr) {
        return $dr['IsAdvance'] == 1 ? floatval($dr['AmountApplied']) : 0;
    }, $dist)));
    if(empty($dist)) { $montantRegleSurFactures = $totalPaidByClient; $excess = 0; }

    $dBefore = $runningDebt;
    $runningDebt = max(0, $runningDebt - $montantRegleSurFactures);
    $dAfter = $runningDebt;

    $lAmt = 0; $lBal = 0; $hasL = false;
    if($hasAdv && $excess > 0 && $numericPid > 0) {
        $er = mysqli_fetch_assoc(mysqli_query($con, "SELECT Amount,BalanceAfter FROM tbl_customer_advances WHERE ReferenceNumber='EXC-$numericPid' AND Status='active' LIMIT 1"));
        if($er) { $lAmt = floatval($er['Amount']); $lBal = floatval($er['BalanceAfter']); $hasL = true; }
    }

    $debtHistory[$pid] = [
        'is_advance'         => false,
        'is_usage'           => false,
        'is_refund_adv'      => false,
        'total_paid_by_client'=> $totalPaidByClient,
        'clean_comments'     => $pay['Comments'] ?? '',
        'linked_adv_amount'  => $lAmt,
        'linked_adv_balance' => $lBal,
        'linked_adv_before'  => 0,
        'has_linked_adv'     => $hasL,
        'debt_after'         => $dAfter,
        'debt_before'        => $dBefore,
        'distribution'       => $dist,
        'excess'             => $excess
    ];
}
$receiptData = $debtHistory;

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

function ml($m){
    return[
        'Cash'          => 'Espèces',
        'cash'          => 'Espèces',
        'Check'         => 'Chèque',
        'Transfer'      => 'Virement',
        'Mobile'        => 'Mobile Money',
        'orange_money'  => 'Orange Money',
        'Orange_Money'  => 'Orange Money',
        'regularisation'=> 'Régularisation',
        'advance'       => 'Avance'
    ][$m] ?? htmlspecialchars((string)$m);
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <title>Détails Financiers - <?php echo htmlspecialchars($clientMaster['CustomerName']);?></title>
  <meta name="viewport" content="width=device-width,initial-scale=1.0">
  <?php include_once('includes/cs.php');?>
  <?php include_once('includes/responsive.php');?>
  <style>
    .fcards{display:flex;gap:15px;margin-bottom:20px;flex-wrap:wrap}
    .fcard{flex:1;min-width:180px;background:#fff;border-radius:8px;padding:15px;box-shadow:0 2px 4px rgba(0,0,0,.1);border-left:4px solid}
    .fcard.blue{border-left-color:#007bff}.fcard.green{border-left-color:#28a745}
    .fcard.red{border-left-color:#dc3545}.fcard.teal{border-left-color:#17a2b8}
    .fval{font-size:20px;font-weight:700;margin-bottom:4px}.flbl{font-size:11px;color:#666;text-transform:uppercase}
    .ap{color:#28a745;font-weight:700}.an{color:#dc3545;font-weight:700}
    .debt-box{background:#fcf8e3;border:1px solid #faebcc;border-radius:5px;padding:15px;margin-bottom:20px}
    .debt-box h4{margin-top:0;color:#8a6d3b}.debt-amt{font-size:24px;font-weight:700;color:#d9534f}
    .sdet{background:#dff0d8;border:1px solid #d6e9c6;border-radius:4px;padding:10px;margin-top:10px}
    .sdet ul{margin:10px 0 0;padding-left:20px}.sdet li{margin:5px 0}
    .inv-section-title{background:#37474f;color:#fff;padding:10px 15px;border-radius:4px 4px 0 0;font-size:13px;font-weight:700;display:flex;align-items:center;justify-content:space-between;}
    .inv-row-header{background:#f0f4f8;font-size:11px;font-weight:700;text-transform:uppercase;color:#555;}
    .inv-row td{vertical-align:middle!important;font-size:12px;}
    .inv-row.paid{background:#f0fff4!important;}
    .inv-row.partial{background:#fffdf0!important;}
    .inv-row.unpaid{background:#fff5f5!important;}
    .status-badge{display:inline-block;padding:3px 9px;border-radius:12px;font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:.4px;}
    .status-badge.soldee{background:#d4edda;color:#155724;}
    .status-badge.partielle{background:#fff3cd;color:#856404;}
    .status-badge.impayee{background:#f8d7da;color:#721c24;}
    .items-toggle{cursor:pointer;color:#337ab7;font-size:11px;white-space:nowrap;}
    .items-toggle:hover{text-decoration:underline;}
    .inv-items-detail{display:none;background:#fafafa;border-top:1px dashed #ddd;}
    .inv-items-detail table{margin:0;font-size:11px;}
    .inv-items-detail td{padding:5px 10px!important;border-bottom:1px solid #f0f0f0!important;}
    .inv-items-detail tr:last-child td{border-bottom:none!important;}
    .inv-items-detail .item-name{font-weight:600;color:#333;}
    .inv-items-detail .item-brand{color:#888;font-size:10px;}
    .inv-progress{height:6px;border-radius:3px;background:#e9ecef;margin-top:4px;overflow:hidden;}
    .inv-progress-bar{height:100%;border-radius:3px;background:#28a745;transition:width .3s;}
    .inv-progress-bar.partial{background:#ffc107;}
    .inv-totals-row td{background:#37474f!important;color:#fff!important;font-weight:700!important;font-size:13px!important;padding:10px 8px!important;}
    .no-items-msg{color:#aaa;font-style:italic;font-size:11px;padding:8px 12px;}
    /* ✅ Style spécifique remboursement avance */
    .row-refund-adv{background:#fdf0ff!important;}
    @media print{.inv-items-detail{display:table-row!important;}.items-toggle{display:none;}}
  </style>
</head>
<body>
<?php include_once('includes/header.php');?>
<?php include_once('includes/sidebar.php');?>
<div id="content">
<div id="content-header">
  <div id="breadcrumb">
    <a href="dashboard.php" class="tip-bottom"><i class="icon-home"></i> Accueil</a>
    <a href="client-account.php">Compte Client</a>
    <a href="#" class="current">Mouvements Financiers</a>
  </div>
  <h1>Détails des Mouvements Financiers</h1>
</div>
<div class="container-fluid">
<div class="row-fluid"><div class="span12">
  <div class="well" style="text-align:center;padding:15px">
    <a href="client-account.php" class="btn btn-inverse"><i class="icon-arrow-left icon-white"></i> Retour</a>
    <button onclick="printReport()" class="btn btn-primary"><i class="icon-print icon-white"></i> Imprimer Rapport</button>
    <button onclick="window.location.reload()" class="btn btn-info"><i class="icon-refresh icon-white"></i> Actualiser</button>
  </div>
</div></div>

<?php if(!empty($successMessage)):?>
<div class="alert alert-success">
  <button type="button" class="close" data-dismiss="alert">&times;</button>
  <strong><i class="icon-ok"></i> Succès!</strong> <?php echo $successMessage;?>
  <?php if(!empty($processedInvoices)):?>
  <div class="sdet"><strong>Détail :</strong><ul>
  <?php foreach($processedInvoices as $pi):?>
    <li><strong>Facture <?php echo htmlspecialchars($pi['billing_number']);?></strong> :
    <?php echo number_format($pi['previous_due'],0,',',' ');?> → payé <strong><?php echo number_format($pi['amount'],0,',',' ');?></strong> →
    reste <strong style="color:<?php echo$pi['remaining_due']>0?'#d9534f':'#5cb85c';?>"><?php echo number_format($pi['remaining_due'],0,',',' ');?></strong>
    <?php if($pi['is_fully_paid']):?><span class="label label-success">SOLDÉE</span><?php endif;?></li>
  <?php endforeach;?>
  </ul></div>
  <?php endif;?>
</div>
<?php endif;?>

<?php if(!empty($errorMessage)):?>
<div class="alert alert-error">
  <button type="button" class="close" data-dismiss="alert">&times;</button>
  <strong><i class="icon-warning-sign"></i> Erreur!</strong> <?php echo htmlspecialchars($errorMessage);?>
</div>
<?php endif;?>

<div class="fcards">
  <div class="fcard blue"><div class="fval"><?php echo $totalInvoices;?></div><div class="flbl">Factures</div></div>
  <div class="fcard blue"><div class="fval"><?php echo number_format($totalAmount,0);?> GNF</div><div class="flbl">Total Facturé</div></div>
  <div class="fcard green"><div class="fval"><?php echo number_format($totalPaid,0);?> GNF</div><div class="flbl">Total Payé</div></div>
  <div class="fcard red"><div class="fval"><?php echo number_format($totalDue,0);?> GNF</div><div class="flbl">Reste à Payer</div></div>
  <div class="fcard teal"><div class="fval <?php echo$advanceBalance>0?'ap':'';?>"><?php echo number_format($advanceBalance,0);?> GNF</div><div class="flbl">Solde Avance</div></div>
</div>

<div class="row-fluid"><div class="span12"><div class="widget-box">
  <div class="widget-title"><span class="icon"><i class="icon-user"></i></span><h5>Informations du Client</h5></div>
  <div class="widget-content"><div class="row-fluid">
    <div class="span6"><table class="table table-bordered">
       <tr><td style="width:40%"><strong>Nom :</strong></td><td><?php echo htmlspecialchars($clientMaster['CustomerName']);?></td></tr>
       <tr><td><strong>Téléphone :</strong></td><td><?php echo htmlspecialchars($clientMaster['CustomerContact']);?></td></tr>
       <tr><td><strong>Email :</strong></td><td><?php echo htmlspecialchars($clientMaster['CustomerEmail']??'Non renseigné');?></td></tr>
       <tr><td><strong>Adresse :</strong></td><td><?php echo htmlspecialchars($clientMaster['CustomerAddress']??'N/A');?></td></tr>
     </table></div>
    <div class="span6"><table class="table table-bordered">
       <tr><td style="width:40%"><strong>Limite Crédit :</strong></td><td><?php echo number_format($clientMaster['CreditLimit'],0);?> GNF</td></tr>
       <tr><td><strong>Dernier Achat :</strong></td><td><?php echo$clientMaster['LastPurchaseDate']?date('d/m/Y',strtotime($clientMaster['LastPurchaseDate'])):'Aucun';?></td></tr>
       <tr><td><strong>Statut :</strong></td><td><span class="label label-<?php echo$clientMaster['Status']=='active'?'success':'warning';?>"><?php echo ucfirst($clientMaster['Status']);?></span></td></tr>
       <tr><td><strong>ID Client :</strong></td><td>#<?php echo$customerMasterID;?></td></tr>
     </table></div>
  </div></div>
</div></div></div>

<!-- SECTION FACTURES -->
<div class="row-fluid"><div class="span12"><div class="widget-box">
  <div class="widget-title">
    <span class="icon"><i class="icon-shopping-cart"></i></span>
    <h5>Historique des Factures &amp; Achats</h5>
    <span class="badge badge-info" style="margin-left:8px;vertical-align:middle"><?php echo $totalInvoices;?> facture(s)</span>
  </div>
  <div class="widget-content nopadding">
    <?php if(!empty($invoices)):?>
    <table class="table table-bordered" style="margin-bottom:0">
      <thead>
        <tr class="inv-row-header">
          <th style="width:30px">#</th>
          <th style="width:130px">N° Facture</th>
          <th style="width:100px">Date</th>
          <th style="width:80px">Mode</th>
          <th style="text-align:right;width:130px">Montant Total</th>
          <th style="text-align:right;width:120px">Payé</th>
          <th style="text-align:right;width:120px">Reste dû</th>
          <th style="text-align:center;width:110px">Statut</th>
          <th style="text-align:center;width:90px">Articles</th>
        </tr>
      </thead>
      <tbody>
      <?php $invCnt=1; foreach($invoices as $inv):
        $fa=floatval($inv['FinalAmount']);$pa=floatval($inv['Paid']);$du=floatval($inv['Dues']);
        $pct=($fa>0)?min(100,round($pa/$fa*100)):0;
        if($du<=0){$rowClass='paid';$badgeClass='soldee';$badgeLabel='Soldée ✓';}
        elseif($pa>0){$rowClass='partial';$badgeClass='partielle';$badgeLabel='Partielle';}
        else{$rowClass='unpaid';$badgeClass='impayee';$badgeLabel='Impayée';}
        $bn=$inv['BillingNumber'];$items=$invoiceItems[$bn]??[];$itemCount=count($items);
      ?>
      <tr class="inv-row <?php echo $rowClass;?>" id="inv-row-<?php echo $inv['ID'];?>">
        <td class="center" style="color:#999;font-size:11px"><?php echo $invCnt++;?></td>
        <td><strong style="font-size:12px"><?php echo htmlspecialchars($bn);?></strong></td>
        <td style="font-size:11px;color:#555"><?php echo date('d/m/Y',strtotime($inv['BillingDate']));?></td>
        <td style="font-size:11px"><?php echo ml($inv['ModeofPayment']??'—');?></td>
        <td style="text-align:right;font-weight:700;font-size:13px"><?php echo number_format($fa,0,',',' ');?> <small style="font-weight:400;color:#888">GNF</small></td>
        <td style="text-align:right;color:#2e7d32;font-weight:600;font-size:12px">
          <?php echo number_format($pa,0,',',' ');?> <small style="font-weight:400;color:#888">GNF</small>
          <div class="inv-progress"><div class="inv-progress-bar <?php echo($pct<100&&$pct>0)?'partial':'';?>" style="width:<?php echo $pct;?>%"></div></div>
        </td>
        <td style="text-align:right;font-weight:700;font-size:13px;color:<?php echo $du>0?'#c62828':'#2e7d32';?>">
          <?php echo number_format($du,0,',',' ');?> <small style="font-weight:400;color:#888">GNF</small>
        </td>
        <td style="text-align:center"><span class="status-badge <?php echo $badgeClass;?>"><?php echo $badgeLabel;?></span></td>
        <td style="text-align:center">
          <?php if($itemCount>0):?>
            <span class="items-toggle" onclick="toggleItems(<?php echo $inv['ID'];?>)">
              <i class="icon-list" id="icon-<?php echo $inv['ID'];?>"></i>
              <span id="toggle-label-<?php echo $inv['ID'];?>"><?php echo $itemCount;?> article(s) ▼</span>
            </span>
          <?php else:?><span class="no-items-msg">—</span><?php endif;?>
        </td>
      </tr>
      <?php if($itemCount>0):?>
      <tr class="inv-items-detail" id="inv-items-<?php echo $inv['ID'];?>">
        <td colspan="9" style="padding:0!important">
          <table style="width:100%;border-collapse:collapse">
            <thead>
              <tr style="background:#eceff1;font-size:10px;font-weight:700;color:#546e7a;text-transform:uppercase">
                <td style="width:30px;padding:6px 10px;text-align:center">#</td>
                <td style="padding:6px 10px">Produit</td>
                <td style="padding:6px 10px;text-align:center;width:80px">Quantité</td>
                <td style="padding:6px 10px;text-align:right;width:120px">Prix Unit.</td>
                <td style="padding:6px 10px;text-align:right;width:130px">Sous-total</td>
                <td style="padding:6px 10px;text-align:center;width:100px">Type</td>
              </tr>
            </thead>
            <tbody>
            <?php $iCnt=1; foreach($items as $item):
              $qty=floatval($item['ProductQty']);$price=floatval($item['Price']);$subtotal=$qty*$price;
              $isCredit=(($item['CartType']??'regular')==='credit');
            ?>
            <tr>
              <td style="text-align:center;padding:6px 10px;color:#aaa;font-size:10px"><?php echo $iCnt++;?></td>
              <td style="padding:6px 10px">
                <span class="item-name"><?php echo htmlspecialchars($item['ProductName']??'Produit supprimé');?></span>
                <?php if(!empty($item['BrandName'])||!empty($item['ModelNumber'])):?>
                <br><span class="item-brand"><?php echo htmlspecialchars(trim(($item['BrandName']??'').' '.($item['ModelNumber']??'')));?></span>
                <?php endif;?>
              </td>
              <td style="text-align:center;padding:6px 10px;font-weight:600"><?php echo number_format($qty,2);?></td>
              <td style="text-align:right;padding:6px 10px"><?php echo number_format($price,0,',',' ');?> GNF</td>
              <td style="text-align:right;padding:6px 10px;font-weight:700;color:#333"><?php echo number_format($subtotal,0,',',' ');?> GNF</td>
              <td style="text-align:center;padding:6px 10px">
                <?php if($isCredit):?>
                  <span style="background:#fff3cd;color:#856404;padding:2px 7px;border-radius:10px;font-size:10px;font-weight:700">Crédit</span>
                  <?php if(!empty($item['TypeEcheance'])&&$item['TypeEcheance']!='immediat'):?>
                  <br><small style="font-size:9px;color:#999"><?php echo htmlspecialchars($item['TypeEcheance']);?></small>
                  <?php endif;?>
                <?php else:?>
                  <span style="background:#d4edda;color:#155724;padding:2px 7px;border-radius:10px;font-size:10px;font-weight:700">Comptant</span>
                <?php endif;?>
              </td>
            </tr>
            <?php endforeach;?>
            </tbody>
            <?php $displayedTotal=array_sum(array_map(function($it){return floatval($it['ProductQty'])*floatval($it['Price']);},$items));?>
            <tfoot>
              <tr style="background:#f5f5f5;border-top:2px solid #ddd">
                <td colspan="4" style="padding:7px 10px;text-align:right;font-weight:700;font-size:12px;color:#555">Total articles : <strong><?php echo $itemCount;?></strong></td>
                <td style="padding:7px 10px;text-align:right;font-weight:700;font-size:14px;color:#37474f"><?php echo number_format($displayedTotal,0,',',' ');?> GNF</td>
                <td></td>
              </tr>
            </tfoot>
          </table>
        </td>
      </tr>
      <?php endif;?>
      <?php endforeach;?>
      </tbody>
      <tfoot>
        <tr class="inv-totals-row">
          <td colspan="4" style="text-align:right">TOTAUX</td>
          <td style="text-align:right"><?php echo number_format($totalAmount,0,',',' ');?> GNF</td>
          <td style="text-align:right;color:#a5d6a7"><?php echo number_format($totalPaid,0,',',' ');?> GNF</td>
          <td style="text-align:right;color:<?php echo $totalDue>0?'#ef9a9a':'#a5d6a7';?>"><?php echo number_format($totalDue,0,',',' ');?> GNF</td>
          <td style="text-align:center"><span style="background:rgba(255,255,255,.15);padding:3px 10px;border-radius:10px;font-size:11px"><?php echo $unpaidCount;?> impayée(s)</span></td>
          <td></td>
        </tr>
      </tfoot>
    </table>
    <?php else:?>
    <div class="alert alert-info" style="margin:20px">Aucune facture enregistrée pour ce client.</div>
    <?php endif;?>
  </div>
</div></div></div>

<div class="row-fluid">
  <div class="span5"><div class="widget-box">
    <div class="widget-title"><span class="icon"><i class="icon-money"></i></span><h5>Effectuer un Paiement</h5></div>
    <div class="widget-content">
      <?php if($totalDue<=0):?>
      <div class="alert alert-success"><strong><i class="icon-ok"></i> Compte soldé !</strong><br>Vous pouvez créer une avance.</div>
      <div style="background:#d4edda;border:1px solid #c3e6cb;border-radius:5px;padding:15px;margin-bottom:15px">
        <h4 style="margin-top:0;color:#155724"><i class="icon-plus-sign"></i> Créer une Avance</h4>
        <div style="font-size:18px;font-weight:700;color:#155724">Solde actuel : <?php echo number_format($advanceBalance,0,',',' ');?> GNF</div>
      </div>
      <?php else:?>
      <div class="debt-box">
        <h4><i class="icon-warning-sign"></i> Dette Totale</h4>
        <div class="debt-amt"><?php echo number_format($totalDue,0,',',' ');?> GNF</div>
        <p style="margin:10px 0 0"><small>Sur <?php echo$unpaidCount;?> facture(s) impayée(s)</small></p>
      </div>
      <?php endif;?>
      <form method="post" class="form-horizontal">
        <input type="hidden" name="customer_master_id" value="<?php echo $customerMasterID; ?>">
        <div class="control-group">
          <label class="control-label"><?php echo$totalDue>0?'Montant à Régler :':'Montant Avance :';?></label>
          <div class="controls">
            <input type="number" name="payment_amount" id="payment_amount" step="1" min="1" class="span11" required autofocus>
            <span class="help-block" style="font-size:12px">
              <?php if($totalDue>0):?>Dette : <strong><?php echo number_format($totalDue,0,',',' ');?> GNF</strong><br>💡 L'excédent sera converti en avance automatiquement
              <?php else:?>💰 Ce montant sera ajouté au solde d'avance<?php endif;?>
            </span>
          </div>
        </div>
        <div class="control-group">
          <label class="control-label">Méthode :</label>
          <div class="controls">
            <select name="payment_method" class="span11">
              <option value="Cash">💰 Espèces</option>
              <option value="Check">🏦 Chèque</option>
              <option value="Transfer">💳 Virement</option>
              <option value="Mobile">📱 Mobile Money</option>
              <option value="orange_money">🟠 Orange Money</option>
            </select>
          </div>
        </div>
        <div class="control-group">
          <label class="control-label">Commentaires :</label>
          <div class="controls"><textarea name="payment_comments" class="span11" rows="2" placeholder="Optionnel"></textarea></div>
        </div>
        <div class="alert alert-info" style="font-size:12px">
          <strong><i class="icon-lightbulb"></i> Système simplifié</strong><br>
          • 1 seul enregistrement par versement<br>
          • Répartition auto sur toutes les factures<br>
          <?php if($totalDue>0):?>• Excédent → <strong>AVANCE CLIENT</strong> automatique<?php endif;?>
        </div>
        <div class="form-actions">
          <button type="submit" name="process_payment" class="btn btn-success btn-large">
            <i class="icon-ok"></i> <?php echo$totalDue>0?'Effectuer le Paiement':'Créer l\'Avance';?>
          </button>
          <a href="client-account.php" class="btn btn-danger"><i class="icon-remove"></i> Annuler</a>
        </div>
      </form>
    </div>
  </div></div>

  <div class="span7"><div class="widget-box">
    <div class="widget-title"><span class="icon"><i class="icon-time"></i></span><h5>Historique des Versements</h5></div>
    <div class="widget-content nopadding">
      <?php if(count($payments)>0):?>
      <table class="table table-bordered table-striped">
        <thead><tr>
          <th width="35">#</th><th width="105">Date</th><th>Versement</th>
          <th width="145">Montant</th><th width="100">Méthode</th><th width="145">Actions</th><th width="110">SMS solde</th>
        </tr></thead>
        <tbody>
        <?php $cnt=1;foreach($payments as $pay):
          $pid=$pay['ID'];
          $rd=$receiptData[$pid]??[];
          $dispAmt=floatval($rd['total_paid_by_client']??$pay['PaymentAmount']);
          $hasL=(bool)($rd['has_linked_adv']??false);
          $dist=$rd['distribution']??[];
          $isRefundAdv=($pay['TransactionType']==='advance_refund');
        ?>
        <tr style="<?php
          if($pay['TransactionType']==='advance')       echo 'background:#e8f5e9!important;';
          elseif($pay['TransactionType']==='advance_usage') echo 'background:#fff3cd!important;';
          elseif($pay['TransactionType']==='advance_refund') echo 'background:#fdf0ff!important;';
          elseif($pay['TransactionType']==='return')    echo 'background:#fee2e2!important;';
        ?>">
          <td class="center"><?php echo$cnt++;?></td>
          <td style="font-size:11px"><?php echo date('d/m/Y H:i',strtotime($pay['PaymentDate']));?></td>
          <td>
            <?php if($pay['TransactionType']==='advance'):?>
              <span class="label label-success" style="font-size:11px"><i class="icon-plus"></i> DÉPÔT AVANCE</span>

            <?php elseif($pay['TransactionType']==='advance_usage'):?>
              <span class="label label-warning" style="font-size:11px"><i class="icon-arrow-right"></i> UTILISATION AVANCE</span>
              <br><span style="font-size:11px">Facture <strong><?php echo htmlspecialchars($pay['BillingNumber']??'Multiple');?></strong></span>

            <?php elseif($pay['TransactionType']==='advance_refund'):?>
              <!-- ✅ Remboursement d'avance -->
              <span class="label" style="font-size:11px;background:#9c27b0;color:#fff"><i class="icon-share-alt"></i> REMBOURSEMENT AVANCE</span>
              <?php
                $balBefore = floatval($rd['linked_adv_before'] ?? 0);
                $balAfter  = floatval($rd['linked_adv_balance'] ?? 0);
              ?>
              <br><small style="font-size:10px;color:#7b1fa2">
                Solde avant : <strong><?php echo number_format($balBefore,0,',',' ');?> GNF</strong>
                → après : <strong><?php echo number_format($balAfter,0,',',' ');?> GNF</strong>
              </small>
              <?php if(!empty($pay['Comments'])):?>
              <br><small style="font-size:10px;color:#888"><?php echo htmlspecialchars(substr($pay['Comments'],0,60));?></small>
              <?php endif;?>

            <?php elseif($pay['TransactionType']==='return'):?>
              <span class="label label-important" style="font-size:11px"><i class="icon-share-alt"></i> RETOUR PRODUIT</span>
              <br><span style="font-size:11px">Facture <strong><?php echo htmlspecialchars($pay['BillingNumber']);?></strong></span>
              <?php if(!empty($pay['ReturnProductName'])):?>
              <br><small style="font-size:10px;color:#666"><?php echo htmlspecialchars($pay['ReturnProductName']);?> (Qté: <?php echo number_format($pay['ReturnQuantity'],2);?>)</small>
              <?php endif;?>

            <?php else:?>
              <?php
                $invNames=[];
                foreach($dist as $dr){if(!$dr['IsAdvance'])$invNames[]=htmlspecialchars($dr['BillingNumber']);}
                $invLabel=!empty($invNames)?implode(', ',$invNames):htmlspecialchars($pay['BillingNumber']);
              ?>
              <span style="font-size:12px">Facture <strong><?php echo$invLabel;?></strong></span>
              <?php if($hasL):?>
                <span class="label label-info" style="font-size:10px;margin-left:4px;vertical-align:middle">+Avance <?php echo number_format($rd['linked_adv_amount']??0,0,',',' ');?> GNF</span>
              <?php endif;?>
            <?php endif;?>
          </td>

          <td class="center" style="font-weight:700;font-size:15px;color:<?php
            if($pay['TransactionType']==='return')          echo '#dc3545';
            elseif($pay['TransactionType']==='advance_usage') echo '#f57c00';
            elseif($pay['TransactionType']==='advance_refund') echo '#9c27b0';
            else                                              echo '#2e7d32';
          ?>">
            <?php if($pay['TransactionType']==='return'||$pay['TransactionType']==='advance_refund'):?>
              −<?php echo number_format($dispAmt,0,',',' ');?> GNF
            <?php else:?>
              <?php echo number_format($dispAmt,0,',',' ');?> GNF
            <?php endif;?>
          </td>

          <td class="center" style="font-size:11px"><?php echo ml($pay['PaymentMethod']??'');?></td>
          <td class="center">
            <div style="display:flex;justify-content:center;gap:4px">
              <?php if($pay['TransactionType']==='return'):?>
                <span class="label label-important" style="font-size:10px">Crédit dette</span>

              <?php elseif($pay['TransactionType']==='advance_refund'):?>
                <!-- Remboursement : pas de reçu ni suppression depuis ici -->
                <span class="label" style="font-size:10px;background:#9c27b0;color:#fff">Remboursé</span>

              <?php elseif($pay['TransactionType']!=='advance_usage'):?>
                <button type="button" class="btn btn-<?php echo($pay['TransactionType']==='advance')?'success':'info';?> btn-mini"
                        onclick="openReceipt('<?php echo$pid;?>')" style="padding:3px 8px">
                  <i class="icon-print"></i> Reçu
                </button>
              <?php endif;?>

              <?php if($pay['TransactionType']==='advance'):?>
                <?php $realAdvIdBtn=isset($pay['RealAdvanceID'])?intval($pay['RealAdvanceID']):intval($pid);?>
                <form method="post" style="margin:0" onsubmit="return confirm('Supprimer cette avance de <?php echo number_format($dispAmt,0,",",".");?> GNF ?\nIrréversible !')">
                  <input type="hidden" name="advance_id" value="<?php echo$realAdvIdBtn;?>">
                  <button type="submit" name="delete_advance" class="btn btn-danger btn-mini" style="padding:3px 8px"><i class="icon-trash"></i></button>
                </form>
              <?php elseif($pay['TransactionType']==='advance_usage'||$pay['TransactionType']==='return'||$pay['TransactionType']==='advance_refund'):?>
                <span class="label" style="font-size:10px">Auto</span>
              <?php else:?>
                <form method="post" style="margin:0" id="delform-<?php echo$pid;?>">
                  <input type="hidden" name="payment_id" value="<?php echo intval($pid);?>">
                  <button type="button" class="btn btn-danger btn-mini" style="padding:3px 8px"
                    onclick="doDelete('<?php echo$pid;?>',<?php echo floatval($pay['PaymentAmount']);?>,<?php echo$hasL?'true':'false';?>)">
                    <i class="icon-trash"></i>
                  </button>
                </form>
              <?php endif;?>
            </div>
          </td>
          <td class="center">
            <?php $smsQuand=$smsEnvoyes[(string)$pid]??null;?>
            <form method="post" style="margin:0">
              <input type="hidden" name="mov_key" value="<?php echo htmlspecialchars((string)$pid);?>">
              <?php if($smsQuand):?>
                <span class="label label-success" style="font-size:10px" title="Envoyé le <?php echo date('d/m/Y H:i',strtotime($smsQuand));?>"><i class="icon-ok icon-white"></i> Envoyé</span>
                <button type="submit" name="send_sms_movement" class="btn btn-mini" style="padding:2px 6px;margin-top:3px"
                        onclick="return confirm('Ce SMS a déjà été envoyé. Le renvoyer au client ?')">Renvoyer</button>
              <?php else:?>
                <button type="submit" name="send_sms_movement" class="btn btn-primary btn-mini" style="padding:3px 8px"
                        onclick="return confirm('Envoyer au client un SMS avec ce mouvement et son solde actuel ?')">
                  <i class="icon-envelope icon-white"></i> Envoyer
                </button>
              <?php endif;?>
            </form>
          </td>
        </tr>
        <?php endforeach;?>
        </tbody>
        <tfoot style="background:#f5f5f5">
          <tr style="font-weight:700">
            <td colspan="3" class="center">TOTAL ENCAISSÉ</td>
            <td class="center" style="color:#2e7d32;font-size:15px"><?php echo number_format($totalPaymentsSum,0,',',' ');?> GNF</td>
            <td colspan="3" class="center"><span class="label label-info"><?php echo count($payments);?> transaction(s)</span></td>
          </tr>
        </tfoot>
      </table>
      <?php else:?>
      <div class="alert alert-info" style="margin:20px">Aucun paiement enregistré.</div>
      <?php endif;?>
    </div>
  </div></div>
</div>

<!-- Reçus individuels -->
<div id="all-receipts" style="display:none">
<?php foreach($payments as $pay):
  $pid=$pay['ID'];
  $isAdv=($pay['TransactionType']==='advance');
  $isUsage=($pay['TransactionType']==='advance_usage');
  $isRefundAdvReceipt=($pay['TransactionType']==='advance_refund');
  if($isUsage) continue; // pas de reçu pour usage
  $rd=$receiptData[$pid]??[];
  $tpc=floatval($rd['total_paid_by_client']??$pay['PaymentAmount']);
  $com=$rd['clean_comments']??'';
  $lAmt=floatval($rd['linked_adv_amount']??0);
  $lBal=floatval($rd['linked_adv_balance']??0);
  $hasL=(bool)($rd['has_linked_adv']??false);
  $dAfter=floatval($rd['debt_after']??0);
  $dBefore=floatval($rd['debt_before']??0);
  $bBefore=floatval($rd['linked_adv_before']??0);
  $dist=$rd['distribution']??[];
  $words=convertNumberToWords($tpc);
  $motive=ml($pay['PaymentMethod']??'');
?>
<div id="receipt-<?php echo$pid;?>">
<div style="width:210mm;min-height:297mm;margin:0;padding:12mm;box-sizing:border-box;font-family:Arial,sans-serif;font-size:12px;line-height:1.4;color:#000">
  <div style="text-align:center;margin-bottom:15px;border-bottom:2px solid #000;padding-bottom:10px">
    <div style="font-size:24px;font-weight:700">BAH - MAROUF</div>
    <div style="font-size:13px;color:#333;margin:3px 0">Vendeur de Matériaux de Constructions — Conakry, Guinée</div>
    <div style="font-size:11px;color:#333;font-weight:700">A Sonfonia T7 - Conakry &nbsp;|&nbsp; Tél : 622 49 55 25 / 664 86 63 03</div>
  </div>
  <div style="display:flex;justify-content:space-between;font-size:11px;color:#666;margin-bottom:15px">
    <span><?php echo date('d/m/Y H:i',strtotime($pay['PaymentDate']));?></span>
    <span><strong>Reçu N° <?php echo$pid;?></strong></span>
  </div>
  <div style="text-align:center;margin:0 0 18px">
    <span style="font-size:20px;font-weight:700;text-decoration:underline">
      <?php
      if($isAdv) echo "REÇU DE DÉPÔT D'AVANCE";
      elseif($isRefundAdvReceipt) echo "REÇU DE REMBOURSEMENT D'AVANCE";
      else echo "REÇU DE PAIEMENT";
      ?>
    </span>
  </div>
  <div style="padding:12px;border:1px solid #ddd;border-radius:5px;background:#f9f9f9;margin-bottom:18px">
    <table style="width:100%;border-collapse:collapse;font-size:13px">
      <tr><td style="width:28%;font-weight:700;padding:5px 0">Client :</td><td style="font-size:14px;font-weight:700"><?php echo htmlspecialchars($clientMaster['CustomerName']);?></td></tr>
      <tr><td style="font-weight:700;padding:5px 0">Téléphone :</td><td style="font-size:14px"><?php echo htmlspecialchars($clientMaster['CustomerContact']);?></td></tr>
      <tr><td style="font-weight:700;padding:5px 0">Méthode :</td><td style="font-size:14px"><?php echo$motive;?></td></tr>
      <?php if(!empty($com)):?>
      <tr><td style="font-weight:700;padding:5px 0">Note :</td><td style="font-size:12px"><?php echo htmlspecialchars($com);?></td></tr>
      <?php endif;?>
    </table>
  </div>
  <div style="text-align:center;padding:18px;background:#f8f9fa;border:2px dashed #000;border-radius:8px;margin-bottom:18px">
    <div style="font-size:13px;font-weight:700;color:#555;margin-bottom:6px;text-transform:uppercase">
      <?php echo $isRefundAdvReceipt ? "Montant Remboursé au Client" : "Montant Total Versé par le Client"; ?>
    </div>
    <div style="font-size:42px;font-weight:700;color:#000;margin-bottom:8px;letter-spacing:-1px"><?php echo number_format($tpc,0,',',' ');?> GNF</div>
    <div style="font-size:13px;font-style:italic;color:#555"><?php echo$words;?> de Francs Guinéens</div>
  </div>

  <?php if($isRefundAdvReceipt):?>
  <!-- Reçu remboursement avance -->
  <div style="border:1px solid #ddd;border-radius:6px;overflow:hidden;margin-bottom:18px">
    <div style="background:#7b1fa2;color:#fff;font-size:13px;font-weight:700;padding:8px 14px">SITUATION DU SOLDE D'AVANCE</div>
    <div style="padding:12px 14px">
      <table style="width:100%;border-collapse:collapse;font-size:13px">
        <tr><td style="padding:5px 0;color:#555">Solde d'avance avant remboursement</td><td style="text-align:right;padding:5px 0"><?php echo number_format($bBefore,0,',',' ');?> GNF</td></tr>
        <tr><td style="padding:5px 0;color:#c62828;font-weight:700">− Montant remboursé</td><td style="text-align:right;padding:5px 0;color:#c62828;font-weight:700">−<?php echo number_format($tpc,0,',',' ');?> GNF</td></tr>
        <tr style="border-top:2px solid #000">
          <td style="padding:7px 0;font-weight:700;font-size:14px">Nouveau solde d'avance</td>
          <td style="text-align:right;padding:7px 0;font-weight:700;font-size:16px;color:#7b1fa2"><?php echo number_format($lBal,0,',',' ');?> GNF</td>
        </tr>
      </table>
    </div>
  </div>

  <?php else:?>
  <?php $invDist=array_filter($dist,function($dr){return$dr['IsAdvance']==0;});if(!$isAdv&&(count($invDist)>0||$hasL)):?>
  <div style="margin-bottom:18px;padding:10px;background:#fff;border:1px solid #ddd;border-radius:5px">
    <div style="font-size:13px;font-weight:700;margin-bottom:8px">📋 RÉPARTITION DU VERSEMENT</div>
    <table style="width:100%;border-collapse:collapse;font-size:13px">
      <?php foreach($invDist as $dr):?>
      <tr style="border-bottom:1px solid #eee">
        <td style="padding:5px 0">Facture <strong><?php echo htmlspecialchars($dr['BillingNumber']);?></strong></td>
        <td style="text-align:right;padding:5px 0;font-weight:700"><?php echo number_format($dr['AmountApplied'],0,',',' ');?> GNF</td>
      </tr>
      <?php endforeach;?>
      <?php if($hasL):?>
      <tr style="border-bottom:1px solid #eee">
        <td style="padding:5px 0;color:#2e7d32">💰 Excédent → Avance client</td>
        <td style="text-align:right;padding:5px 0;font-weight:700;color:#2e7d32">+<?php echo number_format($lAmt,0,',',' ');?> GNF</td>
      </tr>
      <?php endif;?>
      <tr style="border-top:2px solid #000">
        <td style="padding:6px 0;font-weight:700">TOTAL</td>
        <td style="text-align:right;padding:6px 0;font-weight:700"><?php echo number_format($tpc,0,',',' ');?> GNF</td>
      </tr>
    </table>
  </div>
  <?php endif;?>
  <div style="border:1px solid #ddd;border-radius:6px;overflow:hidden;margin-bottom:18px">
    <div style="background:#37474f;color:#fff;font-size:13px;font-weight:700;padding:8px 14px">SITUATION DU COMPTE</div>
    <div style="padding:12px 14px">
    <?php if($isAdv):?>
      <table style="width:100%;border-collapse:collapse;font-size:13px">
        <tr><td style="padding:5px 0;color:#555">Solde d'avance avant</td><td style="text-align:right;padding:5px 0"><?php echo number_format(max(0,$bBefore),0,',',' ');?> GNF</td></tr>
        <tr><td style="padding:5px 0;color:#2e7d32;font-weight:700">+ Dépôt reçu</td><td style="text-align:right;padding:5px 0;color:#2e7d32;font-weight:700">+<?php echo number_format($tpc,0,',',' ');?> GNF</td></tr>
        <tr style="border-top:2px solid #000"><td style="padding:7px 0;font-weight:700;font-size:14px">Nouveau solde d'avance</td><td style="text-align:right;padding:7px 0;font-weight:700;font-size:16px;color:#2e7d32"><?php echo number_format($lBal,0,',',' ');?> GNF</td></tr>
      </table>
    <?php elseif($hasL):?>
      <?php $montantRegle=floatval(array_sum(array_map(function($dr){return$dr['IsAdvance']==0?floatval($dr['AmountApplied']):0;},$dist)));?>
      <table style="width:100%;border-collapse:collapse;font-size:13px">
        <tr><td style="padding:5px 0;color:#555">Dette totale avant</td><td style="text-align:right;padding:5px 0"><?php echo number_format($dBefore,0,',',' ');?> GNF</td></tr>
        <tr><td style="padding:5px 0;color:#2e7d32;font-weight:700">− Montant réglé</td><td style="text-align:right;padding:5px 0;color:#2e7d32;font-weight:700">−<?php echo number_format($montantRegle,0,',',' ');?> GNF</td></tr>
        <tr style="border-top:2px solid #000"><td style="padding:7px 0;font-weight:700;font-size:14px">Dette restante</td><td style="text-align:right;padding:7px 0;font-weight:700;font-size:16px;color:#2e7d32">0 GNF ✅</td></tr>
        <tr><td colspan="2" style="padding:5px 0"><hr style="margin:4px 0;border-color:#eee"></td></tr>
        <tr><td style="padding:5px 0;color:#555">Excédent versé</td><td style="text-align:right;padding:5px 0"><?php echo number_format($lAmt,0,',',' ');?> GNF</td></tr>
        <tr style="background:#e8f5e9"><td style="padding:7px 0;font-weight:700;font-size:14px;color:#2e7d32">💰 Avance disponible</td><td style="text-align:right;padding:7px 0;font-weight:700;font-size:16px;color:#2e7d32"><?php echo number_format($lBal,0,',',' ');?> GNF</td></tr>
      </table>
    <?php else:?>
      <?php $montantRegle2=floatval(array_sum(array_map(function($dr){return$dr['IsAdvance']==0?floatval($dr['AmountApplied']):0;},$dist)));if($montantRegle2<=0)$montantRegle2=$tpc;?>
      <table style="width:100%;border-collapse:collapse;font-size:13px">
        <tr><td style="padding:5px 0;color:#555">Dette totale avant paiement</td><td style="text-align:right;padding:5px 0"><?php echo number_format($dBefore,0,',',' ');?> GNF</td></tr>
        <tr><td style="padding:5px 0;color:#2e7d32;font-weight:700">− Montant réglé</td><td style="text-align:right;padding:5px 0;color:#2e7d32;font-weight:700">−<?php echo number_format($montantRegle2,0,',',' ');?> GNF</td></tr>
        <tr style="border-top:2px solid #000"><td style="padding:7px 0;font-weight:700;font-size:14px">Dette totale restante</td>
          <?php
          // ✅ CORRECTIF : on affiche le VRAI solde actuel du compte ($totalDue,
          // déjà calculé plus haut directement depuis tblcustomer.Dues) au lieu
          // du calcul de simulation $dAfter qui peut dériver (avances de type
          // 'adjustment' non prises en compte dans la reconstitution d'historique).
          ?>
          <td style="text-align:right;padding:7px 0;font-weight:700;font-size:16px;color:<?php echo$totalDue>0?'#c62828':'#2e7d32';?>">
            <?php echo number_format($totalDue,0,',',' ');?> GNF <?php echo$totalDue<=0?'✅':'';?>
          </td>
        </tr>
      </table>
    <?php endif;?>
    </div>
  </div>
  <?php endif;?>

  <div style="margin-top:40px;display:flex;justify-content:space-between">
    <div style="text-align:center;width:45%">
      <div style="font-size:14px;font-weight:700;margin-bottom:8px">LE GÉRANT</div>
      <div style="width:80%;border-top:2px solid #000;margin:0 auto;height:50px"></div>
      <div style="font-size:10px;margin-top:5px;color:#666">Signature et cachet</div>
    </div>
    <div style="text-align:center;width:45%">
      <div style="font-size:14px;font-weight:700;margin-bottom:8px">LE CLIENT</div>
      <div style="width:80%;border-top:2px solid #000;margin:0 auto;height:50px"></div>
      <div style="font-size:10px;margin-top:5px;color:#666">Signature</div>
    </div>
  </div>
  <div style="text-align:center;font-size:10px;color:#999;border-top:1px solid #eee;padding-top:5px;margin-top:15px">
    <?php
    if($isAdv) echo "Ce reçu atteste du dépôt d'avance";
    elseif($isRefundAdvReceipt) echo "Ce reçu atteste du remboursement d'avance";
    else echo "Ce reçu fait foi de paiement";
    ?> — Conservation recommandée | BAH - MAROUF
  </div>
</div>
</div>
<?php endforeach;?>
</div>

</div>
<?php include_once('includes/footer.php');?>
<script src="js/jquery.min.js"></script>
<script src="js/bootstrap.min.js"></script>
<script>
function toggleItems(invId) {
    var row   = document.getElementById('inv-items-' + invId);
    var label = document.getElementById('toggle-label-' + invId);
    var icon  = document.getElementById('icon-' + invId);
    if (!row) return;
    if (row.style.display === 'table-row') {
        row.style.display = 'none';
        label.innerHTML = label.innerHTML.replace('▲','▼');
        icon.className = 'icon-list';
    } else {
        row.style.display = 'table-row';
        label.innerHTML = label.innerHTML.replace('▼','▲');
        icon.className = 'icon-list-alt';
    }
}

function doDelete(pid, amount, hasAdv){
    var fmt = new Intl.NumberFormat('fr-FR').format(Math.round(amount));
    var msg = '⚠️ SUPPRIMER ce versement de ' + fmt + ' GNF ?\n\n→ La dette sera restaurée sur les factures.';
    if(hasAdv) msg += '\n→ L\'avance liée (excédent) sera AUSSI annulée.';
    msg += '\n\nCette action est irréversible !';
    if(!confirm(msg)) return;
    var form = document.getElementById('delform-' + pid);
    if(!form){ alert('Erreur: formulaire introuvable'); return; }
    var inp = document.createElement('input');
    inp.type = 'hidden'; inp.name = 'delete_payment'; inp.value = '1';
    form.appendChild(inp);
    form.submit();
}

document.addEventListener('DOMContentLoaded', function(){
    var btn = document.querySelector('button[name="process_payment"]');
    if(!btn) return;
    btn.closest('form').addEventListener('submit', function(e){
        var amt = parseFloat(document.getElementById('payment_amount').value);
        if(!amt || amt <= 0){ e.preventDefault(); alert('⚠️ Montant invalide.'); }
    });
});

function printReport(){
    var client = {
        name:    <?php echo json_encode($clientMaster['CustomerName']); ?>,
        contact: <?php echo json_encode($clientMaster['CustomerContact']); ?>,
        email:   <?php echo json_encode($clientMaster['CustomerEmail'] ?? ''); ?>,
        address: <?php echo json_encode($clientMaster['CustomerAddress'] ?? ''); ?>
    };
    var totals = {
        invoices:   <?php echo intval($totalInvoices); ?>,
        unpaid:     <?php echo intval($unpaidCount); ?>,
        amount:     <?php echo intval($totalAmount); ?>,
        paid:       <?php echo intval($totalPaid); ?>,
        due:        <?php echo intval($totalDue); ?>,
        advance:    <?php echo intval($advanceBalance); ?>,
        payments:   <?php echo intval($totalPaymentsSum); ?>
    };
    var invoicesData = <?php
        $jsInvoices = [];
        foreach($invoices as $inv) {
            $bn = $inv['BillingNumber'];
            $items = $invoiceItems[$bn] ?? [];
            $jsItems = [];
            foreach($items as $it) {
                $jsItems[] = [
                    'name'  => $it['ProductName'] ?? 'Produit supprimé',
                    'brand' => trim(($it['BrandName']??'').' '.($it['ModelNumber']??'')),
                    'qty'   => floatval($it['ProductQty']),
                    'price' => floatval($it['Price']),
                    'type'  => ($it['CartType']??'regular') === 'credit' ? 'Crédit' : 'Comptant'
                ];
            }
            $fa = floatval($inv['FinalAmount']);
            $pa = floatval($inv['Paid']);
            $du = floatval($inv['Dues']);
            $jsInvoices[] = [
                'billing' => $bn,
                'date'    => date('d/m/Y', strtotime($inv['BillingDate'])),
                'mode'    => ml($inv['ModeofPayment'] ?? '—'),
                'amount'  => intval($fa),
                'paid'    => intval($pa),
                'due'     => intval($du),
                'status'  => $du <= 0 ? 'Soldée' : ($pa > 0 ? 'Partielle' : 'Impayée'),
                'items'   => $jsItems
            ];
        }
        echo json_encode($jsInvoices);
    ?>;
    var transactions = <?php
        $rpRows = [];
        $paymentsChron = array_reverse($payments);
        $typeLabels = [
            'payment'        => 'Paiement',
            'advance'        => 'Dépôt Avance',
            'advance_usage'  => 'Utilisation Avance',
            'advance_refund' => 'Remboursement Avance',
            'return'         => 'Retour Produit'
        ];
        foreach($paymentsChron as $pay){
            $pid = $pay['ID'];
            $rd  = $receiptData[$pid] ?? [];
            $dist = $rd['distribution'] ?? [];
            $invNames = [];
            foreach($dist as $dr){ if(!$dr['IsAdvance']) $invNames[] = $dr['BillingNumber']; }
            $billRef = '';
            if(!empty($invNames)){ $billRef = implode(', ', $invNames); }
            elseif(!empty($pay['BillingNumber']) && !in_array($pay['BillingNumber'],['AVANCE','REMBOURSEMENT'])){ $billRef = $pay['BillingNumber']; }
            else { $billRef = '—'; }
            $isOut = in_array($pay['TransactionType'], ['return','advance_refund']);
            $rpRows[] = [
                'date'    => date('d/m/Y H:i', strtotime($pay['PaymentDate'])),
                'type'    => $typeLabels[$pay['TransactionType']] ?? $pay['TransactionType'],
                'ref'     => $billRef,
                'amount'  => intval($rd['total_paid_by_client'] ?? $pay['PaymentAmount']),
                'method'  => ml($pay['PaymentMethod'] ?? ''),
                'dAfter'  => intval($rd['debt_after'] ?? 0),
                'ttype'   => $pay['TransactionType'],
                'showDebt'=> ($pay['TransactionType'] !== 'advance' && $pay['TransactionType'] !== 'advance_refund'),
                'isOut'   => $isOut
            ];
        }
        echo json_encode($rpRows);
    ?>;

    var fmt = function(n){ return new Intl.NumberFormat('fr-FR').format(n); };
    var printDate = <?php echo json_encode(date('d/m/Y à H:i')); ?>;

    var rows = '';
    for(var i=0;i<transactions.length;i++){
        var t = transactions[i];
        var dColor = t.dAfter>0 ? '#c00000' : '#007000';
        var dVal   = (!t.showDebt) ? '—' : fmt(t.dAfter)+' GNF';
        var amtDisplay = t.isOut ? ('−'+fmt(t.amount)) : fmt(t.amount);
        var amtColor = t.isOut ? '#c00000' : '#007000';
        var bg = '';
        if(t.ttype==='advance')             bg='background:#e8f5e9;';
        else if(t.ttype==='advance_usage')  bg='background:#fff8e1;';
        else if(t.ttype==='advance_refund') bg='background:#fce4ff;';
        else if(t.ttype==='return')         bg='background:#fce4e4;';
        rows += '<tr style="'+bg+'">'
             + '<td style="text-align:center;padding:5px 8px">'+(i+1)+'</td>'
             + '<td style="padding:5px 8px">'+t.date+'</td>'
             + '<td style="padding:5px 8px">'+t.type+'</td>'
             + '<td style="padding:5px 8px">'+t.ref+'</td>'
             + '<td style="text-align:right;padding:5px 8px;font-weight:700;color:'+amtColor+'">'+amtDisplay+' GNF</td>'
             + '<td style="padding:5px 8px">'+t.method+'</td>'
             + '<td style="text-align:right;padding:5px 8px;color:'+dColor+'">'+dVal+'</td>'
             + '</tr>';
    }

    var invRows = '';
    for(var j=0;j<invoicesData.length;j++){
        var inv = invoicesData[j];
        var sBg = inv.status==='Soldée' ? 'background:#f0fff4;' : (inv.status==='Partielle' ? 'background:#fffdf0;' : 'background:#fff5f5;');
        var sDot = inv.status==='Soldée' ? '✓ Soldée' : (inv.status==='Partielle' ? '~ Partielle' : '✗ Impayée');
        invRows += '<tr style="'+sBg+'">'
                + '<td style="padding:5px 8px;text-align:center;color:#999">'+(j+1)+'</td>'
                + '<td style="padding:5px 8px;font-weight:700">'+inv.billing+'</td>'
                + '<td style="padding:5px 8px">'+inv.date+'</td>'
                + '<td style="padding:5px 8px">'+inv.mode+'</td>'
                + '<td style="padding:5px 8px;text-align:right;font-weight:700">'+fmt(inv.amount)+' GNF</td>'
                + '<td style="padding:5px 8px;text-align:right;color:#007000">'+fmt(inv.paid)+' GNF</td>'
                + '<td style="padding:5px 8px;text-align:right;color:'+(inv.due>0?'#c00000':'#007000')+'">'+fmt(inv.due)+' GNF</td>'
                + '<td style="padding:5px 8px;text-align:center">'+sDot+'</td>'
                + '</tr>';
        if(inv.items && inv.items.length > 0){
            invRows += '<tr style="background:#f9f9f9"><td colspan="8" style="padding:0 0 6px 20px">'
                     + '<table style="width:90%;border-collapse:collapse;font-size:10px;color:#555">'
                     + '<tr style="color:#aaa"><td style="padding:2px 6px;width:50%">Produit</td>'
                     + '<td style="padding:2px 6px;text-align:center">Qté</td>'
                     + '<td style="padding:2px 6px;text-align:right">P.U.</td>'
                     + '<td style="padding:2px 6px;text-align:right">S-Total</td>'
                     + '<td style="padding:2px 6px">Type</td></tr>';
            for(var k=0;k<inv.items.length;k++){
                var it = inv.items[k];
                invRows += '<tr>'
                         + '<td style="padding:2px 6px">'+(it.name)+(it.brand?' <span style="color:#aaa">('+it.brand+')</span>':'')+'</td>'
                         + '<td style="padding:2px 6px;text-align:center">'+it.qty+'</td>'
                         + '<td style="padding:2px 6px;text-align:right">'+fmt(it.price)+' GNF</td>'
                         + '<td style="padding:2px 6px;text-align:right;font-weight:700">'+fmt(Math.round(it.qty*it.price))+' GNF</td>'
                         + '<td style="padding:2px 6px">'+it.type+'</td>'
                         + '</tr>';
            }
            invRows += '</table></td></tr>';
        }
    }

    var html =
'<!DOCTYPE html><html lang="fr"><head>'
+'<meta charset="UTF-8"><title>Relevé — '+client.name+'</title>'
+'<style>'
+'@page{size:A4 portrait;margin:15mm}*{box-sizing:border-box}'
+'body{font-family:Arial,Helvetica,sans-serif;font-size:12px;color:#000;margin:0;padding:0}'
+'h1{font-size:20px;text-align:center;margin:0 0 4px}'
+'h2{font-size:14px;font-weight:700;margin:16px 0 6px;color:#37474f;border-bottom:2px solid #37474f;padding-bottom:4px}'
+'.subtitle{text-align:center;font-size:12px;color:#444;margin-bottom:4px}'
+'.printed{text-align:center;font-size:10px;color:#888;margin-bottom:12px}'
+'hr{border:none;border-top:2px solid #000;margin:8px 0 14px}'
+'table{width:100%;border-collapse:collapse;margin-bottom:14px}'
+'th{background:#37474f;color:#fff;padding:6px 8px;text-align:left;font-size:11px}'
+'td{padding:5px 8px;font-size:11px;border-bottom:1px solid #ddd}'
+'.recap th{background:#f0f0f0;color:#000}.recap td{font-weight:700}'
+'.footer{text-align:center;font-size:9px;color:#aaa;border-top:1px solid #ccc;padding-top:6px;margin-top:20px}'
+'tfoot td{border-top:2px solid #000;font-weight:700;background:#f9f9f9}'
+'</style></head><body>'
+'<h1>BAH - MAROUF</h1>'
+'<div class="subtitle">Relevé de Compte Client</div>'
+'<div class="subtitle">Client : <strong>'+client.name+'</strong> &nbsp;|&nbsp; Tél : '+client.contact+'</div>'
+'<div class="printed">Imprimé le : '+printDate+'</div><hr>'
+'<table class="recap"><thead><tr><th>Total Facturé</th><th>Total Payé</th><th>Reste à Payer</th><th>Solde Avance</th></tr></thead>'
+'<tbody><tr>'
+'<td style="text-align:right">'+fmt(totals.amount)+' GNF</td>'
+'<td style="text-align:right;color:#007000">'+fmt(totals.paid)+' GNF</td>'
+'<td style="text-align:right;color:'+(totals.due>0?'#c00000':'#007000')+'">'+fmt(totals.due)+' GNF</td>'
+'<td style="text-align:right;color:#007000">'+fmt(totals.advance)+' GNF</td>'
+'</tr></tbody></table>'
+'<h2>📋 HISTORIQUE DES FACTURES &amp; ACHATS</h2>'
+'<table><thead><tr>'
+'<th style="width:30px">#</th><th style="width:120px">N° Facture</th><th style="width:85px">Date</th>'
+'<th style="width:75px">Mode</th><th style="text-align:right;width:110px">Montant</th>'
+'<th style="text-align:right;width:100px">Payé</th><th style="text-align:right;width:100px">Reste dû</th><th style="width:80px">Statut</th>'
+'</tr></thead><tbody>'+invRows+'</tbody>'
+'<tfoot><tr><td colspan="4" style="text-align:right">TOTAUX</td>'
+'<td style="text-align:right">'+fmt(totals.amount)+' GNF</td>'
+'<td style="text-align:right;color:#007000">'+fmt(totals.paid)+' GNF</td>'
+'<td style="text-align:right;color:'+(totals.due>0?'#c00000':'#007000')+'">'+fmt(totals.due)+' GNF</td>'
+'<td style="text-align:center">'+totals.unpaid+' impayée(s)</td></tr></tfoot></table>'
+'<h2>💰 HISTORIQUE DES VERSEMENTS</h2>'
+'<table><thead><tr>'
+'<th style="width:30px">#</th><th style="width:105px">Date</th><th style="width:140px">Type</th>'
+'<th>Référence</th><th style="text-align:right;width:120px">Montant (GNF)</th>'
+'<th style="width:90px">Méthode</th><th style="text-align:right;width:110px">Dette après</th>'
+'</tr></thead><tbody>'+rows+'</tbody>'
+'<tfoot><tr><td colspan="4" style="text-align:right">TOTAL ENCAISSÉ</td>'
+'<td style="text-align:right">'+fmt(totals.payments)+' GNF</td><td colspan="2"></td></tr></tfoot></table>'
+'<table style="width:45%"><thead><tr><th colspan="2">SITUATION FINALE DU COMPTE</th></tr></thead><tbody>'
+'<tr><td>Nombre de factures</td><td style="text-align:right">'+totals.invoices+'</td></tr>'
+'<tr><td>Factures impayées</td><td style="text-align:right">'+totals.unpaid+'</td></tr>'
+'<tr><td>Reste à payer</td><td style="text-align:right;color:'+(totals.due>0?'#c00000':'#007000')+'">'+fmt(totals.due)+' GNF</td></tr>'
+'<tr><td>Solde d\'avance disponible</td><td style="text-align:right;color:#007000">'+fmt(totals.advance)+' GNF</td></tr>'
+'</tbody></table>'
+'<div class="footer">Document généré automatiquement — BAH - MAROUF, Conakry, Guinée | '+printDate+'</div>'
+'</body></html>';

    var w = window.open('','_blank','width=900,height=1100');
    w.document.open(); w.document.write(html); w.document.close();
    w.onload = function(){ w.focus(); setTimeout(function(){ w.print(); }, 400); };
}

function openReceipt(id){
    var el = document.getElementById('receipt-' + id);
    if(!el){ alert('Reçu introuvable.'); return; }
    var w = window.open('', '_blank', 'width=870,height=1150');
    w.document.write(
        '<!DOCTYPE html><html><head><title>Reçu N°' + id + '</title><meta charset="UTF-8">'
        + '<style>@media print{@page{size:A4 portrait;margin:12mm}body{margin:0;font-family:Arial;font-size:12px}'
        + '*{box-sizing:border-box;-webkit-print-color-adjust:exact!important;print-color-adjust:exact!important}}'
        + 'body{margin:0;color:#000}</style></head>'
        + '<body onload="window.print();setTimeout(function(){window.close();},700);">'
        + el.innerHTML + '</body></html>'
    );
    w.document.close();
}
</script>
</body>
</html>