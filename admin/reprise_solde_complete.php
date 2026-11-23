<?php
session_start();
error_reporting(E_ALL);
include('includes/dbconnection.php');

/**
 * ============================================================
 * SCRIPT DE REPRISE DE SOLDE COMPLET - VERSION FINALE
 * ============================================================
 * 
 * LOGIQUE :
 * 1. TOUS les clients → tblcustomer_master
 * 2. Solde >= 0 (dettes ou soldés) → Facture dans tblcustomer
 * 3. Solde < 0 (avances/crédits) → Insertion dans tbl_customer_advances
 */

// ============================================================
// CONFIGURATION
// ============================================================
$adminID = 12; // Votre ID admin

// ============================================================
// DONNÉES CLIENTS (À REMPLACER PAR VOS DONNÉES)
// ============================================================
$clients = [
    ['nom' => 'Abdoulaye Coyah', 'contact' => '622-09-17-54', 'solde' => 7730000],
    ['nom' => 'Abdourahmane balde', 'contact' => '628-05-67', 'solde' => 245315000],
    ['nom' => 'Ibrahim Sow', 'contact' => '624-11-22-33', 'solde' => -1000000], // Avance
    ['nom' => 'Alpha Condé', 'contact' => '626-77-88-99', 'solde' => 0], // Soldé
    ['nom' => 'Fatoumata Bah', 'contact' => '625-44-55-66', 'solde' => -500000], // Avance
    // Ajoutez tous vos clients ici
];

// ============================================================
// FONCTION : Obtenir le prochain numéro de facture
// ============================================================
function getNextBillingNumber($con) {
    $queries = [
        "SELECT MAX(CAST(BillingId AS UNSIGNED)) as maxBilling FROM tblcreditcart WHERE BillingId IS NOT NULL",
        "SELECT MAX(CAST(BillingNumber AS UNSIGNED)) as maxBilling FROM tblcustomer WHERE BillingNumber IS NOT NULL",
        "SELECT MAX(CAST(BillingId AS UNSIGNED)) as maxBilling FROM tblcart WHERE BillingId IS NOT NULL"
    ];
    
    $maxNumber = 0;
    foreach ($queries as $query) {
        $result = mysqli_query($con, $query);
        if ($result && $row = mysqli_fetch_assoc($result)) {
            $current = intval($row['maxBilling']);
            if ($current > $maxNumber) {
                $maxNumber = $current;
            }
        }
    }
    
    $nextNumber = $maxNumber + 1;
    if ($nextNumber > 99999) {
        $nextNumber = 1;
    }
    
    return $nextNumber;
}

?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Reprise de Solde Complète</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); min-height: 100vh; padding: 20px; }
        .container { max-width: 1400px; margin: 0 auto; background: white; padding: 30px; border-radius: 15px; box-shadow: 0 10px 40px rgba(0,0,0,0.3); }
        h1 { color: #2c3e50; margin-bottom: 10px; font-size: 32px; }
        .subtitle { color: #7f8c8d; margin-bottom: 30px; font-size: 16px; }
        .section { background: #f8f9fa; padding: 20px; margin: 20px 0; border-radius: 8px; border-left: 4px solid #3498db; }
        .section h2 { color: #34495e; margin-bottom: 15px; font-size: 20px; }
        .stats { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 15px; margin: 20px 0; }
        .stat-card { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); padding: 20px; border-radius: 10px; color: white; text-align: center; box-shadow: 0 5px 15px rgba(0,0,0,0.2); }
        .stat-value { font-size: 32px; font-weight: bold; margin-bottom: 5px; }
        .stat-label { font-size: 14px; opacity: 0.9; }
        .success { background: #d4edda; color: #155724; padding: 20px; border-radius: 8px; margin: 20px 0; border-left: 4px solid #28a745; }
        .error { background: #f8d7da; color: #721c24; padding: 20px; border-radius: 8px; margin: 20px 0; border-left: 4px solid #dc3545; }
        .warning { background: #fff3cd; color: #856404; padding: 20px; border-radius: 8px; margin: 20px 0; border-left: 4px solid #ffc107; }
        table { width: 100%; border-collapse: collapse; margin: 15px 0; box-shadow: 0 2px 10px rgba(0,0,0,0.1); }
        th, td { padding: 12px; text-align: left; border: 1px solid #dee2e6; }
        th { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; font-weight: 600; }
        tr:nth-child(even) { background: #f8f9fa; }
        tr:hover { background: #e9ecef; }
        .amount { text-align: right; font-family: 'Courier New', monospace; font-weight: bold; }
        .positive { color: #28a745; }
        .negative { color: #dc3545; }
        .zero { color: #6c757d; }
        .badge { display: inline-block; padding: 4px 12px; border-radius: 12px; font-size: 12px; font-weight: bold; }
        .badge-invoice { background: #17a2b8; color: white; }
        .badge-advance { background: #28a745; color: white; }
        .badge-zero { background: #6c757d; color: white; }
        .btn { display: inline-block; padding: 12px 24px; margin: 5px; background: #3498db; color: white; text-decoration: none; border-radius: 5px; border: none; cursor: pointer; font-size: 16px; transition: all 0.3s; }
        .btn:hover { background: #2980b9; transform: translateY(-2px); box-shadow: 0 5px 15px rgba(52, 152, 219, 0.3); }
        .progress { width: 100%; height: 30px; background: #e9ecef; border-radius: 15px; overflow: hidden; margin: 20px 0; }
        .progress-bar { height: 100%; background: linear-gradient(90deg, #667eea 0%, #764ba2 100%); text-align: center; line-height: 30px; color: white; font-weight: bold; transition: width 0.5s; }
        .icon { font-size: 24px; margin-right: 10px; }
    </style>
</head>
<body>
    <div class="container">
        <h1><span class="icon">🔄</span>Reprise de Solde Complète</h1>
        <p class="subtitle">Insertion intelligente : Factures pour dettes/soldés, Avances pour crédits</p>
        <p><strong>Date d'exécution :</strong> <?php echo date('d/m/Y H:i:s'); ?></p>

        <?php
        // ============================================================
        // PHASE 1 : ANALYSE DES DONNÉES
        // ============================================================
        echo '<div class="section">';
        echo '<h2><span class="icon">📊</span>Phase 1 : Analyse des Données</h2>';
        
        $totalClients = count($clients);
        $clientsAvecFacture = 0;  // Solde >= 0
        $clientsAvecAvance = 0;   // Solde < 0
        $totalDettes = 0;
        $totalAvances = 0;
        
        foreach ($clients as $client) {
            $solde = floatval($client['solde']);
            if ($solde >= 0) {
                $clientsAvecFacture++;
                $totalDettes += $solde;
            } else {
                $clientsAvecAvance++;
                $totalAvances += abs($solde);
            }
        }
        
        echo '<div class="stats">';
        echo '<div class="stat-card">';
        echo '<div class="stat-value">' . $totalClients . '</div>';
        echo '<div class="stat-label">Total Clients</div>';
        echo '</div>';
        echo '<div class="stat-card">';
        echo '<div class="stat-value">' . $clientsAvecFacture . '</div>';
        echo '<div class="stat-label">Factures à créer</div>';
        echo '</div>';
        echo '<div class="stat-card">';
        echo '<div class="stat-value">' . $clientsAvecAvance . '</div>';
        echo '<div class="stat-label">Avances à créer</div>';
        echo '</div>';
        echo '<div class="stat-card">';
        echo '<div class="stat-value">' . number_format($totalDettes, 0, ',', ' ') . '</div>';
        echo '<div class="stat-label">Total Dettes (GNF)</div>';
        echo '</div>';
        echo '<div class="stat-card">';
        echo '<div class="stat-value">' . number_format($totalAvances, 0, ',', ' ') . '</div>';
        echo '<div class="stat-label">Total Avances (GNF)</div>';
        echo '</div>';
        echo '</div>';
        echo '</div>';

        // ============================================================
        // PHASE 2 : EXÉCUTION DE LA REPRISE
        // ============================================================
        echo '<div class="section">';
        echo '<h2><span class="icon">⚡</span>Phase 2 : Exécution de la Reprise</h2>';
        
        $successMaster = 0;
        $successFactures = 0;
        $successAvances = 0;
        $errors = 0;
        $details = [];
        
        // Obtenir le prochain numéro de facture
        $nextBillingNum = getNextBillingNumber($con);
        $currentBillingNum = $nextBillingNum;
        
        // Commencer une transaction
        mysqli_begin_transaction($con);
        
        try {
            foreach ($clients as $client) {
                $nom = mysqli_real_escape_string($con, $client['nom']);
                $contact = mysqli_real_escape_string($con, $client['contact']);
                $solde = floatval($client['solde']);
                $customerMasterID = null;
                
                // ============================================================
                // ÉTAPE 1 : Insertion/Mise à jour dans tblcustomer_master
                // ============================================================
                $checkMaster = "SELECT id FROM tblcustomer_master 
                               WHERE CustomerName = '$nom' AND CustomerContact = '$contact' LIMIT 1";
                $resultMaster = mysqli_query($con, $checkMaster);
                
                if ($resultMaster && mysqli_num_rows($resultMaster) > 0) {
                    // Client existe
                    $row = mysqli_fetch_assoc($resultMaster);
                    $customerMasterID = $row['id'];
                    
                    // Mettre à jour
                    $updateMaster = "UPDATE tblcustomer_master 
                                    SET TotalDues = $solde,
                                        Notes = CONCAT(IFNULL(Notes, ''), '\n[Reprise " . date('d/m/Y H:i') . "] Solde: $solde')
                                    WHERE id = $customerMasterID";
                    mysqli_query($con, $updateMaster);
                } else {
                    // Créer nouveau client
                    $insertMaster = "INSERT INTO tblcustomer_master 
                                    (CustomerName, CustomerContact, CustomerEmail, Status, TotalDues, 
                                     Notes, CustomerRegdate)
                                    VALUES ('$nom', '$contact', '', 'active', $solde,
                                            '[Reprise " . date('d/m/Y H:i') . "] Solde initial: $solde',
                                            NOW())";
                    
                    if (mysqli_query($con, $insertMaster)) {
                        $customerMasterID = mysqli_insert_id($con);
                    } else {
                        throw new Exception("Erreur création client master: " . mysqli_error($con));
                    }
                }
                
                $successMaster++;
                
                // ============================================================
                // ÉTAPE 2 : Traitement selon le type de solde
                // ============================================================
                $actionType = '';
                $reference = '';
                
                if ($solde >= 0) {
                    // SOLDE >= 0 → CRÉER FACTURE
                    $billingNumber = str_pad($currentBillingNum, 4, '0', STR_PAD_LEFT);
                    $dateFacture = date('Y-m-d H:i:s');
                    
                    $insertFacture = "INSERT INTO tblcustomer 
                                     (BillingNumber, CustomerName, MobileNumber, ModeofPayment, 
                                      BillingDate, FinalAmount, Paid, Dues, customer_master_id)
                                     VALUES ('$billingNumber', '$nom', '$contact', 'credit',
                                             '$dateFacture', $solde, 0, $solde, $customerMasterID)";
                    
                    if (mysqli_query($con, $insertFacture)) {
                        $successFactures++;
                        $actionType = 'Facture';
                        $reference = $billingNumber;
                        $currentBillingNum++;
                    } else {
                        throw new Exception("Erreur création facture: " . mysqli_error($con));
                    }
                    
                } else {
                    // SOLDE < 0 → CRÉER AVANCE
                    $montantAvance = abs($solde);
                    $transactionRef = 'REP-' . date('YmdHis') . '-' . $customerMasterID;
                    
                    $insertAvance = "INSERT INTO tbl_customer_advances 
                                    (CustomerMasterID, AdvanceType, Amount, ProcessedBy, 
                                     ProcessedDate, Status, Notes, TransactionReference)
                                    VALUES ($customerMasterID, 'deposit', $montantAvance, $adminID,
                                            NOW(), 'active',
                                            'Reprise de solde - Avance client du " . date('d/m/Y') . "',
                                            '$transactionRef')";
                    
                    if (mysqli_query($con, $insertAvance)) {
                        // Appeler la procédure stockée pour mettre à jour AdvanceBalance
                        $callProc = "CALL UpdateCustomerAdvanceBalance($customerMasterID)";
                        mysqli_query($con, $callProc);
                        
                        $successAvances++;
                        $actionType = 'Avance';
                        $reference = $transactionRef;
                    } else {
                        throw new Exception("Erreur création avance: " . mysqli_error($con));
                    }
                }
                
                // Stocker les détails
                $details[] = [
                    'nom' => $client['nom'],
                    'contact' => $contact,
                    'solde' => $solde,
                    'action' => $actionType,
                    'reference' => $reference
                ];
            }
            
            // Valider la transaction
            mysqli_commit($con);
            
            // ============================================================
            // AFFICHAGE DES RÉSULTATS
            // ============================================================
            echo '<div class="success">';
            echo '<h3><span class="icon">✅</span>Reprise de solde réussie !</h3>';
            echo '<p>Toutes les opérations ont été exécutées avec succès.</p>';
            echo '</div>';
            
            // Statistiques détaillées
            echo '<div class="stats">';
            echo '<div class="stat-card">';
            echo '<div class="stat-value">' . $successMaster . '</div>';
            echo '<div class="stat-label">Clients créés/mis à jour</div>';
            echo '</div>';
            echo '<div class="stat-card">';
            echo '<div class="stat-value">' . $successFactures . '</div>';
            echo '<div class="stat-label">Factures créées</div>';
            echo '</div>';
            echo '<div class="stat-card">';
            echo '<div class="stat-value">' . $successAvances . '</div>';
            echo '<div class="stat-label">Avances créées</div>';
            echo '</div>';
            echo '<div class="stat-card">';
            echo '<div class="stat-value">' . number_format($totalDettes, 0, ',', ' ') . '</div>';
            echo '<div class="stat-label">Dettes totales (GNF)</div>';
            echo '</div>';
            echo '<div class="stat-card">';
            echo '<div class="stat-value">' . number_format($totalAvances, 0, ',', ' ') . '</div>';
            echo '<div class="stat-label">Avances totales (GNF)</div>';
            echo '</div>';
            echo '</div>';
            
            // Tableau détaillé
            echo '<h3><span class="icon">📋</span>Détails des Opérations</h3>';
            echo '<table>';
            echo '<tr>';
            echo '<th>Client</th>';
            echo '<th>Contact</th>';
            echo '<th>Solde</th>';
            echo '<th>Type</th>';
            echo '<th>Action</th>';
            echo '<th>Référence</th>';
            echo '</tr>';
            
            foreach ($details as $detail) {
                $soldeClass = '';
                $typeBadge = '';
                
                if ($detail['solde'] > 0) {
                    $soldeClass = 'negative';
                    $typeBadge = '<span class="badge badge-invoice">DETTE</span>';
                } elseif ($detail['solde'] < 0) {
                    $soldeClass = 'positive';
                    $typeBadge = '<span class="badge badge-advance">CRÉDIT</span>';
                } else {
                    $soldeClass = 'zero';
                    $typeBadge = '<span class="badge badge-zero">SOLDÉ</span>';
                }
                
                echo '<tr>';
                echo '<td>' . htmlspecialchars($detail['nom']) . '</td>';
                echo '<td>' . htmlspecialchars($detail['contact']) . '</td>';
                echo '<td class="amount ' . $soldeClass . '">' . number_format($detail['solde'], 0, ',', ' ') . ' GNF</td>';
                echo '<td>' . $typeBadge . '</td>';
                echo '<td><strong>' . $detail['action'] . '</strong></td>';
                echo '<td><code>' . $detail['reference'] . '</code></td>';
                echo '</tr>';
            }
            echo '</table>';
            
        } catch (Exception $e) {
            mysqli_rollback($con);
            
            echo '<div class="error">';
            echo '<h3><span class="icon">❌</span>Erreur lors de la reprise</h3>';
            echo '<p>' . htmlspecialchars($e->getMessage()) . '</p>';
            echo '<p><strong>La transaction a été annulée.</strong> Aucune modification n\'a été apportée à la base de données.</p>';
            echo '</div>';
        }
        
        echo '</div>';
        
        // ============================================================
        // PHASE 3 : VÉRIFICATION
        // ============================================================
        if ($successMaster > 0) {
            echo '<div class="section">';
            echo '<h2><span class="icon">🔍</span>Phase 3 : Vérification</h2>';
            
            echo '<div class="warning">';
            echo '<h4>Requêtes SQL de vérification :</h4>';
            echo '<p>Exécutez ces requêtes dans phpMyAdmin pour vérifier :</p>';
            
            echo '<h5>1. Vérifier les clients dans customer_master :</h5>';
            echo '<pre style="background: #2c3e50; color: #ecf0f1; padding: 15px; border-radius: 5px; overflow-x: auto;">SELECT CustomerName, CustomerContact, TotalDues, AdvanceBalance
FROM tblcustomer_master
WHERE CustomerName IN (\'' . implode("','", array_map(function($c) { return mysqli_real_escape_string($GLOBALS['con'], $c['nom']); }, array_slice($clients, 0, 5))) . '\');</pre>';
            
            echo '<h5>2. Vérifier les factures créées :</h5>';
            echo '<pre style="background: #2c3e50; color: #ecf0f1; padding: 15px; border-radius: 5px; overflow-x: auto;">SELECT BillingNumber, CustomerName, MobileNumber, FinalAmount, Dues
FROM tblcustomer
WHERE BillingNumber >= \'' . str_pad($nextBillingNum, 4, '0', STR_PAD_LEFT) . '\'
ORDER BY BillingNumber DESC;</pre>';
            
            echo '<h5>3. Vérifier les avances créées :</h5>';
            echo '<pre style="background: #2c3e50; color: #ecf0f1; padding: 15px; border-radius: 5px; overflow-x: auto;">SELECT ca.ID, cm.CustomerName, ca.AdvanceType, ca.Amount, ca.TransactionReference
FROM tbl_customer_advances ca
JOIN tblcustomer_master cm ON ca.CustomerMasterID = cm.id
WHERE ca.TransactionReference LIKE \'REP-%\'
ORDER BY ca.ID DESC;</pre>';
            
            echo '<h5>4. Totaux globaux :</h5>';
            echo '<pre style="background: #2c3e50; color: #ecf0f1; padding: 15px; border-radius: 5px; overflow-x: auto;">SELECT 
    COUNT(*) as NbClients,
    SUM(CASE WHEN TotalDues > 0 THEN TotalDues ELSE 0 END) as TotalDettes,
    SUM(CASE WHEN TotalDues < 0 THEN ABS(TotalDues) ELSE 0 END) as TotalCredits,
    SUM(AdvanceBalance) as TotalAvanceBalance
FROM tblcustomer_master;</pre>';
            
            echo '</div>';
            echo '</div>';
        }
        ?>

        <!-- Récapitulatif final -->
        <div class="section" style="background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; border: none;">
            <h2><span class="icon">📊</span>Récapitulatif Final</h2>
            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-top: 20px;">
                <div>
                    <h3>✅ Opérations Réussies</h3>
                    <ul style="list-style: none; padding-left: 0; margin-top: 10px;">
                        <li>✔️ Clients dans master : <strong><?php echo $successMaster; ?></strong></li>
                        <li>✔️ Factures créées : <strong><?php echo $successFactures; ?></strong></li>
                        <li>✔️ Avances créées : <strong><?php echo $successAvances; ?></strong></li>
                    </ul>
                </div>
                <div>
                    <h3>💰 Montants Traités</h3>
                    <ul style="list-style: none; padding-left: 0; margin-top: 10px;">
                        <li>📈 Total dettes : <strong><?php echo number_format($totalDettes, 0, ',', ' '); ?> GNF</strong></li>
                        <li>📉 Total avances : <strong><?php echo number_format($totalAvances, 0, ',', ' '); ?> GNF</strong></li>
                        <li>💵 Balance nette : <strong><?php echo number_format($totalDettes - $totalAvances, 0, ',', ' '); ?> GNF</strong></li>
                    </ul>
                </div>
            </div>
        </div>

        <div style="text-align: center; margin-top: 30px;">
            <a href="dashboard.php" class="btn">🏠 Retour au tableau de bord</a>
            <a href="customer-list.php" class="btn">👥 Voir les clients</a>
        </div>
    </div>
</body>
</html>