<?php
session_start();
error_reporting(E_ALL);
ini_set('display_errors', 1);
include('includes/dbconnection.php');
include_once('includes/sms_solde.php');

if (strlen($_SESSION['imsaid']) == 0) {
    header('location:logout.php');
    exit;
}

$currentAdminID = intval($_SESSION['imsaid']);

// =========================================================
// TRAITEMENT : Régulariser UN client
// =========================================================
if (isset($_POST['regulariser_client'])) {
    $cmId = intval($_POST['customer_master_id']);

    mysqli_autocommit($con, false);
    try {
        // Relire les valeurs fraîches en mode FOR UPDATE
        $res = mysqli_query($con,
            "SELECT id, CustomerName, TotalDues, AdvanceBalance
             FROM tblcustomer_master
             WHERE id = '$cmId' AND Status = 'active'
             LIMIT 1");
        if (!$res || mysqli_num_rows($res) == 0) throw new Exception("Client introuvable.");

        $cm      = mysqli_fetch_assoc($res);
        $dues    = floatval($cm['TotalDues']);
        $advance = floatval($cm['AdvanceBalance']);
        $name    = $cm['CustomerName'];

        if ($dues <= 0)    throw new Exception("$name n'a pas de dette à régulariser.");
        if ($advance <= 0) throw new Exception("$name n'a pas d'avance disponible.");

        // Montant à compenser
        $compensation   = min($dues, $advance);
        $newDues        = $dues    - $compensation;
        $newAdvance     = $advance - $compensation;

        // 1) Mettre à jour tblcustomer_master
        if (!mysqli_query($con,
            "UPDATE tblcustomer_master
             SET TotalDues       = '$newDues',
                 AdvanceBalance  = '$newAdvance',
                 LastBalanceUpdate = NOW()
             WHERE id = '$cmId'")) {
            throw new Exception("Échec MAJ customer_master : " . mysqli_error($con));
        }

        // 2) Répercuter la réduction de dette sur les factures tblcustomer,
        //    en soldant les plus anciennes en premier
        $remaining = $compensation;
        $invoices = mysqli_query($con,
            "SELECT ID, BillingNumber, Dues
             FROM tblcustomer
             WHERE customer_master_id = '$cmId' AND Dues > 0
             ORDER BY BillingDate ASC");

        while ($inv = mysqli_fetch_assoc($invoices)) {
            if ($remaining <= 0) break;
            $invDues   = floatval($inv['Dues']);
            $toApply   = min($remaining, $invDues);
            $newInvDues = $invDues - $toApply;

            if (!mysqli_query($con,
                "UPDATE tblcustomer
                 SET Dues = '$newInvDues',
                     Paid = Paid + '$toApply'
                 WHERE ID = '{$inv['ID']}'")) {
                throw new Exception("Échec MAJ facture {$inv['BillingNumber']} : " . mysqli_error($con));
            }
            $remaining -= $toApply;
        }

        // 3) Enregistrer le mouvement dans tbl_customer_advances
        $comment = mysqli_real_escape_string($con,
            "Régularisation dette/avance — Compensation de " . number_format($compensation, 0, ',', ' ') . " GNF");
        if (!mysqli_query($con,
            "INSERT INTO tbl_customer_advances
                (CustomerMasterID, AdvanceType, Amount, BalanceAfter,
                 PaymentMethod, Comments, ProcessedBy, ProcessedDate, Status)
             VALUES
                ('$cmId', 'usage', '-$compensation', '$newAdvance',
                 'regularisation', '$comment', '$currentAdminID', NOW(), 'active')")) {
            throw new Exception("Échec enregistrement mouvement avance : " . mysqli_error($con));
        }
        $usageRowId = mysqli_insert_id($con);

        mysqli_commit($con);
        mysqli_autocommit($con, true);

        // SMS solde : l'avance a servi à compenser la dette
        @sms_solde_client($con, 'usage_avance', $compensation, '', $cmId, '', 'adv_usage_' . $usageRowId);

        $_SESSION['reg_success'] = "✅ <strong>$name</strong> régularisé avec succès.<br>"
            . "💳 Avance utilisée : <strong>" . number_format($compensation, 0, ',', ' ') . " GNF</strong><br>"
            . "📋 Dette restante : <strong>" . number_format($newDues, 0, ',', ' ') . " GNF</strong><br>"
            . "🏦 Avance restante : <strong>" . number_format($newAdvance, 0, ',', ' ') . " GNF</strong>";

    } catch (Exception $e) {
        mysqli_rollback($con);
        mysqli_autocommit($con, true);
        $_SESSION['reg_error'] = "❌ " . $e->getMessage();
    }
    header('Location: regularisation_avances.php');
    exit;
}

// =========================================================
// TRAITEMENT : Régulariser TOUS les clients d'un coup
// =========================================================
if (isset($_POST['regulariser_tous'])) {
    mysqli_autocommit($con, false);
    $totalClients    = 0;
    $totalCompense   = 0;
    $errors          = [];
    $smsQueue        = []; // [client, montant compensé, id du mouvement] à notifier après le commit

    try {
        $clients = mysqli_query($con,
            "SELECT id, CustomerName, TotalDues, AdvanceBalance
             FROM tblcustomer_master
             WHERE Status = 'active' AND TotalDues > 0 AND AdvanceBalance > 0
             ORDER BY CustomerName");

        while ($cm = mysqli_fetch_assoc($clients)) {
            $cmId    = intval($cm['id']);
            $dues    = floatval($cm['TotalDues']);
            $advance = floatval($cm['AdvanceBalance']);
            $name    = $cm['CustomerName'];

            $compensation = min($dues, $advance);
            $newDues      = $dues    - $compensation;
            $newAdvance   = $advance - $compensation;

            if (!mysqli_query($con,
                "UPDATE tblcustomer_master
                 SET TotalDues = '$newDues', AdvanceBalance = '$newAdvance', LastBalanceUpdate = NOW()
                 WHERE id = '$cmId'")) {
                $errors[] = "$name : " . mysqli_error($con);
                continue;
            }

            // Répercuter sur les factures
            $remaining = $compensation;
            $invoices  = mysqli_query($con,
                "SELECT ID, BillingNumber, Dues FROM tblcustomer
                 WHERE customer_master_id = '$cmId' AND Dues > 0
                 ORDER BY BillingDate ASC");
            while ($inv = mysqli_fetch_assoc($invoices)) {
                if ($remaining <= 0) break;
                $toApply    = min($remaining, floatval($inv['Dues']));
                $newInvDues = floatval($inv['Dues']) - $toApply;
                mysqli_query($con,
                    "UPDATE tblcustomer SET Dues = '$newInvDues', Paid = Paid + '$toApply'
                     WHERE ID = '{$inv['ID']}'");
                $remaining -= $toApply;
            }

            // Mouvement avance
            $comment = mysqli_real_escape_string($con,
                "Régularisation groupée dette/avance — " . number_format($compensation, 0, ',', ' ') . " GNF");
            mysqli_query($con,
                "INSERT INTO tbl_customer_advances
                    (CustomerMasterID, AdvanceType, Amount, BalanceAfter,
                     PaymentMethod, Comments, ProcessedBy, ProcessedDate, Status)
                 VALUES
                    ('$cmId', 'usage', '-$compensation', '$newAdvance',
                     'regularisation', '$comment', '$currentAdminID', NOW(), 'active')");
            $smsQueue[] = [$cmId, $compensation, mysqli_insert_id($con)];

            $totalClients++;
            $totalCompense += $compensation;
        }

        mysqli_commit($con);
        mysqli_autocommit($con, true);

        // SMS solde à chaque client régularisé. Budget de 25 secondes pour ne pas faire expirer la page :
        // les clients non notifiés gardent le bouton « Envoyer » dans leur page « Détails du compte ».
        $smsEnvoyes = 0; $debutSms = time();
        foreach ($smsQueue as $q) {
            if (time() - $debutSms > 25) { break; }
            if (@sms_solde_client($con, 'usage_avance', $q[1], '', $q[0], '', 'adv_usage_' . $q[2])) { $smsEnvoyes++; }
        }

        $_SESSION['reg_success'] = "✅ Régularisation groupée terminée.<br>"
            . "👥 Clients traités : <strong>$totalClients</strong><br>"
            . "💰 Total compensé : <strong>" . number_format($totalCompense, 0, ',', ' ') . " GNF</strong>"
            . "<br>📱 SMS envoyés : <strong>$smsEnvoyes / " . count($smsQueue) . "</strong>"
            . (count($errors) ? "<br>⚠️ Erreurs : " . implode(', ', $errors) : '');

    } catch (Exception $e) {
        mysqli_rollback($con);
        mysqli_autocommit($con, true);
        $_SESSION['reg_error'] = "❌ Erreur globale : " . $e->getMessage();
    }
    header('Location: regularisation_avances.php');
    exit;
}

// =========================================================
// AFFICHAGE : Récupérer les clients avec dette ET avance
// =========================================================
$clientsARegulariser = [];
$resClients = mysqli_query($con,
    "SELECT id, CustomerName, CustomerContact, TotalDues, AdvanceBalance,
            LEAST(TotalDues, AdvanceBalance) AS compensation,
            TotalDues - LEAST(TotalDues, AdvanceBalance) AS dette_apres,
            AdvanceBalance - LEAST(TotalDues, AdvanceBalance) AS avance_apres
     FROM tblcustomer_master
     WHERE Status = 'active' AND TotalDues > 0 AND AdvanceBalance > 0
     ORDER BY CustomerName");
while ($r = mysqli_fetch_assoc($resClients)) {
    $clientsARegulariser[] = $r;
}

// Stats globales
$statsRes = mysqli_query($con,
    "SELECT
        COUNT(*)                                      AS nb_clients,
        SUM(LEAST(TotalDues, AdvanceBalance))         AS total_compense,
        SUM(TotalDues - LEAST(TotalDues, AdvanceBalance))    AS total_dettes_apres,
        SUM(AdvanceBalance - LEAST(TotalDues, AdvanceBalance)) AS total_avances_apres
     FROM tblcustomer_master
     WHERE Status = 'active' AND TotalDues > 0 AND AdvanceBalance > 0");
$stats = mysqli_fetch_assoc($statsRes);
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <title>Régularisation Avances/Dettes Clients</title>
    <?php include_once('includes/cs.php'); ?>
    <?php include_once('includes/responsive.php'); ?>
    <style>
        .reg-hero {
            background: linear-gradient(135deg, #1a237e 0%, #283593 100%);
            color: #fff;
            border-radius: 8px;
            padding: 24px 30px;
            margin-bottom: 24px;
            display: flex;
            align-items: center;
            gap: 20px;
        }
        .reg-hero i { font-size: 40px; opacity: 0.85; }
        .reg-hero h2 { margin: 0 0 4px 0; font-size: 22px; font-weight: bold; }
        .reg-hero p  { margin: 0; font-size: 13px; opacity: 0.85; }

        /* Cartes stats */
        .stats-row {
            display: flex;
            gap: 16px;
            margin-bottom: 24px;
            flex-wrap: wrap;
        }
        .stat-card {
            flex: 1;
            min-width: 180px;
            border-radius: 8px;
            padding: 18px 20px;
            color: #fff;
            position: relative;
            overflow: hidden;
        }
        .stat-card .stat-icon {
            position: absolute;
            right: 14px;
            top: 12px;
            font-size: 32px;
            opacity: 0.25;
        }
        .stat-card .stat-label { font-size: 11px; text-transform: uppercase; letter-spacing: 0.5px; opacity: 0.85; margin-bottom: 6px; }
        .stat-card .stat-value { font-size: 20px; font-weight: bold; }
        .stat-card.blue   { background: #1976d2; }
        .stat-card.green  { background: #388e3c; }
        .stat-card.orange { background: #f57c00; }
        .stat-card.red    { background: #c62828; }

        /* Bouton tous */
        .btn-regulariser-tous {
            background: #1976d2;
            color: #fff;
            border: none;
            border-radius: 6px;
            padding: 10px 22px;
            font-size: 14px;
            font-weight: bold;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            margin-bottom: 20px;
        }
        .btn-regulariser-tous:hover { background: #1565c0; }

        /* Tableau */
        .reg-table { width: 100%; border-collapse: collapse; font-size: 13px; }
        .reg-table thead th {
            background: #37474f;
            color: #fff;
            padding: 10px 12px;
            text-align: left;
            font-weight: 600;
            font-size: 12px;
            text-transform: uppercase;
            letter-spacing: 0.4px;
        }
        .reg-table tbody tr:nth-child(even) { background: #f5f7fa; }
        .reg-table tbody tr:hover           { background: #e8eaf6; }
        .reg-table td { padding: 10px 12px; border-bottom: 1px solid #e0e0e0; vertical-align: middle; }

        .chip {
            display: inline-block;
            padding: 3px 10px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: bold;
        }
        .chip-red    { background: #ffcdd2; color: #c62828; }
        .chip-green  { background: #c8e6c9; color: #1b5e20; }
        .chip-blue   { background: #bbdefb; color: #0d47a1; }
        .chip-orange { background: #ffe0b2; color: #e65100; }
        .chip-grey   { background: #eeeeee; color: #555; }

        .arrow-col { text-align: center; color: #90a4ae; font-size: 18px; }

        .btn-reg {
            background: #43a047;
            color: #fff;
            border: none;
            border-radius: 4px;
            padding: 6px 14px;
            font-size: 12px;
            font-weight: bold;
            cursor: pointer;
            white-space: nowrap;
        }
        .btn-reg:hover { background: #388e3c; }

        .empty-state {
            text-align: center;
            padding: 50px 20px;
            color: #78909c;
        }
        .empty-state i { font-size: 48px; display: block; margin-bottom: 14px; }
        .empty-state h4 { margin: 0 0 8px 0; color: #546e7a; }

        .alert-reg {
            border-radius: 6px;
            padding: 14px 18px;
            margin-bottom: 20px;
            font-size: 13px;
            line-height: 1.6;
        }
        .alert-success-reg { background: #e8f5e9; border-left: 4px solid #43a047; color: #1b5e20; }
        .alert-error-reg   { background: #ffebee; border-left: 4px solid #e53935; color: #b71c1c; }

        .confirm-overlay {
            display: none;
            position: fixed;
            inset: 0;
            background: rgba(0,0,0,0.5);
            z-index: 9999;
            align-items: center;
            justify-content: center;
        }
        .confirm-overlay.active { display: flex; }
        .confirm-box {
            background: #fff;
            border-radius: 10px;
            padding: 30px;
            max-width: 420px;
            width: 90%;
            box-shadow: 0 20px 60px rgba(0,0,0,0.3);
            text-align: center;
        }
        .confirm-box h4 { margin: 0 0 10px 0; font-size: 18px; color: #1a237e; }
        .confirm-box p  { color: #555; font-size: 13px; margin-bottom: 20px; line-height: 1.5; }
        .confirm-box .confirm-detail {
            background: #f5f5f5;
            border-radius: 6px;
            padding: 12px 16px;
            margin-bottom: 20px;
            text-align: left;
            font-size: 13px;
        }
        .confirm-box .confirm-detail strong { display: block; margin-bottom: 4px; color: #333; }
        .confirm-actions { display: flex; gap: 12px; justify-content: center; }
        .btn-confirm-yes { background: #43a047; color: #fff; border: none; border-radius: 5px; padding: 9px 24px; font-size: 13px; font-weight: bold; cursor: pointer; }
        .btn-confirm-no  { background: #e0e0e0; color: #555; border: none; border-radius: 5px; padding: 9px 24px; font-size: 13px; cursor: pointer; }
        .btn-confirm-yes:hover { background: #388e3c; }
        .btn-confirm-no:hover  { background: #bdbdbd; }
    </style>
</head>
<body>
<?php include_once('includes/header.php'); ?>
<?php include_once('includes/sidebar.php'); ?>

<div id="content">
    <div id="content-header">
        <div id="breadcrumb">
            <a href="dashboard.php" class="tip-bottom"><i class="icon-home"></i> Accueil</a>
            <a href="regularisation_avances.php" class="current">Régularisation Avances/Dettes</a>
        </div>
        <h1>Régularisation Avances / Dettes</h1>
    </div>

    <div class="container-fluid">
        <hr>

        <!-- Messages -->
        <?php if (isset($_SESSION['reg_success'])): ?>
        <div class="alert-reg alert-success-reg">
            <?= $_SESSION['reg_success']; ?>
        </div>
        <?php unset($_SESSION['reg_success']); endif; ?>

        <?php if (isset($_SESSION['reg_error'])): ?>
        <div class="alert-reg alert-error-reg">
            <?= htmlspecialchars($_SESSION['reg_error']); ?>
        </div>
        <?php unset($_SESSION['reg_error']); endif; ?>

        <!-- Hero -->
        <div class="reg-hero">
            <i class="icon-exchange"></i>
            <div>
                <h2>Compensation Dettes ↔ Avances</h2>
                <p>
                    Cette page identifie les clients ayant simultanément une dette et une avance,
                    et applique une compensation automatique : l'avance est utilisée pour réduire
                    la dette, facture par facture (de la plus ancienne à la plus récente).
                </p>
            </div>
        </div>

        <?php if (count($clientsARegulariser) > 0): ?>

        <!-- Cartes statistiques -->
        <div class="stats-row">
            <div class="stat-card blue">
                <i class="icon-group stat-icon"></i>
                <div class="stat-label">Clients concernés</div>
                <div class="stat-value"><?= intval($stats['nb_clients']); ?></div>
            </div>
            <div class="stat-card green">
                <i class="icon-exchange stat-icon"></i>
                <div class="stat-label">Total à compenser</div>
                <div class="stat-value"><?= number_format($stats['total_compense'], 0, ',', ' '); ?> GNF</div>
            </div>
            <div class="stat-card red">
                <i class="icon-warning-sign stat-icon"></i>
                <div class="stat-label">Dettes restantes après</div>
                <div class="stat-value"><?= number_format($stats['total_dettes_apres'], 0, ',', ' '); ?> GNF</div>
            </div>
            <div class="stat-card orange">
                <i class="icon-arrow-up stat-icon"></i>
                <div class="stat-label">Avances restantes après</div>
                <div class="stat-value"><?= number_format($stats['total_avances_apres'], 0, ',', ' '); ?> GNF</div>
            </div>
        </div>

        <!-- Bouton tout régulariser -->
        <form method="post" onsubmit="return confirmTous(event)">
            <button type="submit" name="regulariser_tous" class="btn-regulariser-tous">
                <i class="icon-bolt"></i>
                Tout régulariser (<?= count($clientsARegulariser); ?> clients)
            </button>
        </form>

        <!-- Tableau -->
        <div class="widget-box">
            <div class="widget-title">
                <span class="icon"><i class="icon-th"></i></span>
                <h5>Clients à régulariser</h5>
            </div>
            <div class="widget-content nopadding">
                <table class="reg-table">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Client</th>
                            <th>Contact</th>
                            <th>Dette actuelle</th>
                            <th>Avance disponible</th>
                            <th style="text-align:center">→</th>
                            <th>Compensation</th>
                            <th>Dette après</th>
                            <th>Avance après</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($clientsARegulariser as $i => $c): ?>
                        <tr>
                            <td><?= $i + 1; ?></td>
                            <td><strong><?= htmlspecialchars($c['CustomerName']); ?></strong></td>
                            <td><?= htmlspecialchars($c['CustomerContact']); ?></td>
                            <td><span class="chip chip-red"><?= number_format($c['TotalDues'],    0, ',', ' '); ?> GNF</span></td>
                            <td><span class="chip chip-green"><?= number_format($c['AdvanceBalance'], 0, ',', ' '); ?> GNF</span></td>
                            <td class="arrow-col">⇒</td>
                            <td><span class="chip chip-blue"><?= number_format($c['compensation'],  0, ',', ' '); ?> GNF</span></td>
                            <td>
                                <?php if ($c['dette_apres'] > 0): ?>
                                    <span class="chip chip-orange"><?= number_format($c['dette_apres'], 0, ',', ' '); ?> GNF</span>
                                <?php else: ?>
                                    <span class="chip chip-grey">✅ Soldé</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($c['avance_apres'] > 0): ?>
                                    <span class="chip chip-green"><?= number_format($c['avance_apres'], 0, ',', ' '); ?> GNF</span>
                                <?php else: ?>
                                    <span class="chip chip-grey">—</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <button type="button" class="btn-reg"
                                    onclick="openConfirm(
                                        <?= $c['id']; ?>,
                                        '<?= htmlspecialchars(addslashes($c['CustomerName'])); ?>',
                                        '<?= number_format($c['TotalDues'],    0, ',', '.'); ?>',
                                        '<?= number_format($c['AdvanceBalance'], 0, ',', '.'); ?>',
                                        '<?= number_format($c['compensation'],  0, ',', '.'); ?>',
                                        '<?= number_format($c['dette_apres'],   0, ',', '.'); ?>',
                                        '<?= number_format($c['avance_apres'],  0, ',', '.'); ?>'
                                    )">
                                    <i class="icon-ok"></i> Régulariser
                                </button>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <?php else: ?>
        <!-- Aucun client -->
        <div class="empty-state">
            <i class="icon-ok-circle"></i>
            <h4>Aucun client à régulariser</h4>
            <p>Tous vos clients sont déjà en situation nette — aucun n'a simultanément une dette et une avance.</p>
        </div>
        <?php endif; ?>

    </div><!-- container-fluid -->
</div><!-- content -->

<!-- Modale de confirmation individuelle -->
<div class="confirm-overlay" id="confirmOverlay">
    <div class="confirm-box">
        <h4><i class="icon-exchange"></i> Confirmer la régularisation</h4>
        <p>Vous allez compenser la dette par l'avance disponible pour ce client.</p>
        <div class="confirm-detail" id="confirmDetail"></div>
        <form method="post" id="confirmForm">
            <input type="hidden" name="customer_master_id" id="confirmClientId">
            <div class="confirm-actions">
                <button type="button" class="btn-confirm-no" onclick="closeConfirm()">Annuler</button>
                <button type="submit" name="regulariser_client" class="btn-confirm-yes">
                    <i class="icon-ok"></i> Confirmer
                </button>
            </div>
        </form>
    </div>
</div>

<?php include_once('includes/footer.php'); ?>

<script src="js/jquery.min.js"></script>
<script src="js/jquery.ui.custom.js"></script>
<script src="js/bootstrap.min.js"></script>
<script src="js/jquery.uniform.js"></script>
<script src="js/select2.min.js"></script>
<script src="js/matrix.js"></script>

<script>
function fmtGNF(n) {
    return n.toString().replace(/\B(?=(\d{3})+(?!\d))/g, ' ') + ' GNF';
}

function openConfirm(id, name, dette, avance, compensation, detteApres, avanceApres) {
    document.getElementById('confirmClientId').value = id;
    document.getElementById('confirmDetail').innerHTML =
        '<strong>' + name + '</strong>' +
        '<table style="width:100%;margin-top:8px;font-size:12px;border-collapse:collapse">' +
        '<tr><td style="padding:3px 0;color:#c62828">Dette actuelle :</td><td style="text-align:right;font-weight:bold;color:#c62828">' + dette + ' GNF</td></tr>' +
        '<tr><td style="padding:3px 0;color:#1b5e20">Avance disponible :</td><td style="text-align:right;font-weight:bold;color:#1b5e20">' + avance + ' GNF</td></tr>' +
        '<tr><td colspan="2"><hr style="margin:6px 0;border-color:#ddd"></td></tr>' +
        '<tr><td style="padding:3px 0;color:#0d47a1">Compensation :</td><td style="text-align:right;font-weight:bold;color:#0d47a1">' + compensation + ' GNF</td></tr>' +
        '<tr><td style="padding:3px 0;color:#e65100">Dette après :</td><td style="text-align:right;font-weight:bold;color:#e65100">' + (detteApres > 0 ? detteApres + ' GNF' : '✅ Soldée') + '</td></tr>' +
        '<tr><td style="padding:3px 0;color:#388e3c">Avance après :</td><td style="text-align:right;font-weight:bold;color:#388e3c">' + (avanceApres > 0 ? avanceApres + ' GNF' : '—') + '</td></tr>' +
        '</table>';
    document.getElementById('confirmOverlay').classList.add('active');
}

function closeConfirm() {
    document.getElementById('confirmOverlay').classList.remove('active');
}

function confirmTous(e) {
    var n = <?= count($clientsARegulariser); ?>;
    var total = '<?= number_format($stats['total_compense'] ?? 0, 0, ',', ' '); ?>';
    if (!confirm('⚠️ Régulariser ' + n + ' clients ?\n\nTotal compensé : ' + total + ' GNF\n\nCette action est irréversible. Confirmer ?')) {
        e.preventDefault();
        return false;
    }
    return true;
}

// Fermer la modale en cliquant dehors
document.getElementById('confirmOverlay').addEventListener('click', function(e) {
    if (e.target === this) closeConfirm();
});
</script>
</body>
</html>