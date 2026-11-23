<?php
session_start();
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);
include('includes/dbconnection.php');

// Vérifie que l'admin est connecté
if (empty($_SESSION['imsaid'])) {
    header('Location: logout.php');
    exit;
}

// ---------------------------------------------------------------
// Chargement du client à modifier
// ---------------------------------------------------------------
$id = isset($_GET['id']) ? intval($_GET['id']) : 0;
if ($id <= 0) {
    $_SESSION['message'] = "⚠️ Client invalide.";
    $_SESSION['messageType'] = "error";
    header('Location: manage_customers.php');
    exit;
}

$stmt = mysqli_prepare($con, "SELECT id, CustomerName, CustomerContact, CustomerEmail, CustomerAddress, Status FROM tblcustomer_master WHERE id = ?");
mysqli_stmt_bind_param($stmt, 'i', $id);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);
$customer = mysqli_fetch_assoc($result);
mysqli_stmt_close($stmt);

if (!$customer) {
    $_SESSION['message'] = "⚠️ Client introuvable (id $id).";
    $_SESSION['messageType'] = "error";
    header('Location: manage_customers.php');
    exit;
}

// Normalise les valeurs potentiellement NULL en chaîne vide (évite les
// dépréciations PHP 8.1+ de htmlspecialchars() et simplifie l'affichage)
foreach (['CustomerName', 'CustomerContact', 'CustomerEmail', 'CustomerAddress', 'Status'] as $field) {
    $customer[$field] = $customer[$field] ?? '';
}
if ($customer['Status'] === '') {
    $customer['Status'] = 'active';
}

// Nombre de factures liées (info + décision de synchronisation)
$invStmt = mysqli_prepare($con, "SELECT COUNT(*) AS cnt FROM tblcustomer WHERE customer_master_id = ?");
mysqli_stmt_bind_param($invStmt, 'i', $id);
mysqli_stmt_execute($invStmt);
$invResult = mysqli_stmt_get_result($invStmt);
$invoiceCount = intval((mysqli_fetch_assoc($invResult) ?? ['cnt' => 0])['cnt']);
mysqli_stmt_close($invStmt);

// Détecter si le nom/téléphone figé sur les anciennes factures diverge déjà du client
$driftStmt = mysqli_prepare($con, "SELECT COUNT(*) AS cnt FROM tblcustomer WHERE customer_master_id = ? AND (CustomerName != ? OR MobileNumber != ?)");
mysqli_stmt_bind_param($driftStmt, 'iss', $id, $customer['CustomerName'], $customer['CustomerContact']);
mysqli_stmt_execute($driftStmt);
$driftResult = mysqli_stmt_get_result($driftStmt);
$driftCount = intval((mysqli_fetch_assoc($driftResult) ?? ['cnt' => 0])['cnt']);
mysqli_stmt_close($driftStmt);

// Jeton CSRF
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$errors = [];

// ---------------------------------------------------------------
// Traitement du formulaire
// ---------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        $errors[] = "Session expirée ou requête invalide, veuillez réessayer.";
    } else {

        $newName    = trim($_POST['CustomerName'] ?? '');
        $newContact = trim($_POST['CustomerContact'] ?? '');
        $newEmail   = trim($_POST['CustomerEmail'] ?? '');
        $newAddress = trim($_POST['CustomerAddress'] ?? '');
        $newStatus  = ($_POST['Status'] ?? 'active') === 'inactive' ? 'inactive' : 'active';
        $syncInvoices = isset($_POST['sync_invoices']);

        // --- Validation ---
        if ($newName === '') {
            $errors[] = "Le nom du client est obligatoire.";
        } elseif (mb_strlen($newName) > 255) {
            $errors[] = "Le nom est trop long (255 caractères maximum).";
        }

        if ($newContact !== '' && !preg_match('/^\+?[0-9][0-9\-\s]{5,19}$/', $newContact)) {
            $errors[] = "Le numéro de téléphone contient des caractères invalides.";
        }

        if ($newEmail !== '' && !filter_var($newEmail, FILTER_VALIDATE_EMAIL)) {
            $errors[] = "L'adresse email n'est pas valide.";
        }

        // --- Unicité du numéro de téléphone (hors ce client) ---
        if (empty($errors) && $newContact !== '') {
            $checkStmt = mysqli_prepare($con, "SELECT id, CustomerName FROM tblcustomer_master WHERE CustomerContact = ? AND id != ? LIMIT 1");
            mysqli_stmt_bind_param($checkStmt, 'si', $newContact, $id);
            mysqli_stmt_execute($checkStmt);
            $checkResult = mysqli_stmt_get_result($checkStmt);
            if ($dup = mysqli_fetch_assoc($checkResult)) {
                $errors[] = "Ce numéro est déjà utilisé par « " . htmlspecialchars($dup['CustomerName']) . " » (id " . intval($dup['id']) . "). Deux clients ne peuvent pas partager le même numéro.";
            }
            mysqli_stmt_close($checkStmt);
        }

        // --- Enregistrement ---
        if (empty($errors)) {
            mysqli_begin_transaction($con);
            $ok = true;

            $updateStmt = mysqli_prepare($con, "UPDATE tblcustomer_master SET CustomerName = ?, CustomerContact = ?, CustomerEmail = ?, CustomerAddress = ?, Status = ? WHERE id = ?");
            mysqli_stmt_bind_param($updateStmt, 'sssssi', $newName, $newContact, $newEmail, $newAddress, $newStatus, $id);
            $ok = $ok && mysqli_stmt_execute($updateStmt);
            mysqli_stmt_close($updateStmt);

            if ($ok && $syncInvoices) {
                // Met à jour le nom/téléphone figés sur les factures existantes,
                // pour que toute page qui affiche encore ces colonnes reste cohérente.
                // Le lien réel (customer_master_id) n'est jamais touché.
                $syncStmt = mysqli_prepare($con, "UPDATE tblcustomer SET CustomerName = ?, MobileNumber = ? WHERE customer_master_id = ?");
                mysqli_stmt_bind_param($syncStmt, 'ssi', $newName, $newContact, $id);
                $ok = $ok && mysqli_stmt_execute($syncStmt);
                mysqli_stmt_close($syncStmt);
            }

            if ($ok) {
                mysqli_commit($con);
                $_SESSION['message'] = "✅ Client mis à jour avec succès" . ($syncInvoices ? " (factures existantes synchronisées)." : " (ID et factures liées inchangés).");
                $_SESSION['messageType'] = "success";
                header('Location: manage_customers.php');
                exit;
            } else {
                mysqli_rollback($con);
                $errors[] = "Erreur lors de la mise à jour : " . mysqli_error($con);
            }
        }

        // Ré-affiche les valeurs saisies en cas d'erreur
        $customer['CustomerName']    = $newName;
        $customer['CustomerContact'] = $newContact;
        $customer['CustomerEmail']   = $newEmail;
        $customer['CustomerAddress'] = $newAddress;
        $customer['Status']          = $newStatus;
    }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>Modifier Client | Système de Gestion d'Inventaire</title>
    <?php include_once('includes/cs.php'); ?>
    <?php include_once('includes/responsive.php'); ?>
    <style>
        .edit-card {
            background: white;
            border-radius: 10px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.1);
            overflow: hidden;
            max-width: 700px;
            margin: 0 auto;
        }
        .edit-card .widget-title {
            background: #f8f9fa;
            padding: 20px;
            border-bottom: 2px solid #dee2e6;
        }
        .edit-card .widget-title h5 { margin: 0; font-size: 18px; font-weight: 600; color: #495057; }
        .edit-card .widget-content { padding: 25px; }

        .form-group-modern { margin-bottom: 20px; }
        .form-group-modern label {
            display: block;
            font-weight: 600;
            color: #495057;
            margin-bottom: 6px;
            font-size: 13px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        .form-group-modern input[type=text],
        .form-group-modern input[type=email],
        .form-group-modern textarea,
        .form-group-modern select {
            width: 100%;
            padding: 10px 12px;
            border: 2px solid #dee2e6;
            border-radius: 6px;
            font-size: 14px;
            box-sizing: border-box;
            transition: border-color 0.2s;
        }
        .form-group-modern input:focus,
        .form-group-modern textarea:focus,
        .form-group-modern select:focus {
            border-color: #007bff;
            outline: none;
        }
        .form-hint { font-size: 12px; color: #7f8c8d; margin-top: 4px; }

        .info-box {
            background: linear-gradient(135deg, #e7f3ff, #d0e7ff);
            border: 1px solid #b8daff;
            border-radius: 8px;
            padding: 14px 16px;
            margin-bottom: 20px;
            font-size: 13px;
            color: #004085;
            display: flex;
            gap: 10px;
            align-items: flex-start;
        }
        .warning-box {
            background: linear-gradient(135deg, #fff3cd, #ffeaa7);
            border: 1px solid #ffeaa7;
            color: #856404;
        }
        .sync-option {
            background: #f8f9fa;
            border: 2px solid #dee2e6;
            border-radius: 8px;
            padding: 15px;
            margin-bottom: 20px;
        }
        .sync-option label { display: flex; align-items: flex-start; gap: 10px; cursor: pointer; font-weight: 600; color: #495057; text-transform: none; letter-spacing: 0; font-size: 14px;}
        .sync-option input[type=checkbox] { margin-top: 3px; width: auto; }
        .sync-option .form-hint { margin-left: 24px; }

        .alert-modern {
            padding: 15px 20px; border-radius: 8px; margin-bottom: 20px;
            display: flex; align-items: center; gap: 10px; font-weight: 500;
        }
        .alert-modern.error { background: linear-gradient(135deg, #f8d7da, #f5c6cb); color: #721c24; border: 1px solid #f5c6cb; }
        .alert-modern ul { margin: 0; padding-left: 18px; }

        .form-actions { display: flex; gap: 10px; margin-top: 25px; }
        .btn-save {
            background-color: #5cb85c; border: 2px solid #4cae4c; color: white;
            padding: 10px 24px; border-radius: 6px; font-weight: 500; cursor: pointer;
            display: inline-flex; align-items: center; gap: 8px; text-decoration: none;
        }
        .btn-save:hover { background-color: #449d44; color: white; text-decoration: none; }
        .btn-cancel {
            background-color: white; border: 2px solid #dee2e6; color: #6c757d;
            padding: 10px 24px; border-radius: 6px; font-weight: 500;
            display: inline-flex; align-items: center; gap: 8px; text-decoration: none;
        }
        .btn-cancel:hover { border-color: #6c757d; color: #495057; text-decoration: none; }
    </style>
</head>
<body>
    <?php include_once('includes/header.php'); ?>
    <?php include_once('includes/sidebar.php'); ?>

    <div id="content">
        <div id="content-header">
            <div id="breadcrumb">
                <a href="dashboard.php" class="tip-bottom"><i class="icon-home"></i> Accueil</a>
                <a href="manage_customers.php"><i class="icon-group"></i> Répertoire Clients</a>
                <a href="edit_customer_master.php?id=<?php echo $id; ?>" class="current"><i class="icon-edit"></i> Modifier Client</a>
            </div>
            <h1><i class="icon-edit"></i> Modifier le client</h1>
        </div>

        <div class="container-fluid">

            <?php if (!empty($errors)): ?>
            <div class="alert-modern error">
                <i class="icon-warning-sign"></i>
                <ul>
                    <?php foreach ($errors as $err): ?>
                        <li><?php echo htmlspecialchars($err); ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
            <?php endif; ?>

            <div class="edit-card">
                <div class="widget-title">
                    <h5><i class="icon-user"></i> <?php echo htmlspecialchars($customer['CustomerName']); ?> <small style="color:#adb5bd; font-weight: normal;">(id <?php echo $id; ?>)</small></h5>
                </div>
                <div class="widget-content">

                    <div class="info-box">
                        <i class="icon-info-sign"></i>
                        <div>
                            Ce client a <strong><?php echo $invoiceCount; ?></strong> facture(s) liée(s).
                            Le lien avec ses factures se fait par son identifiant interne (id <?php echo $id; ?>)
                            et <strong>ne sera jamais modifié</strong> par ce formulaire, quoi que vous changiez ci-dessous.
                        </div>
                    </div>

                    <?php if ($driftCount > 0): ?>
                    <div class="info-box warning-box">
                        <i class="icon-warning-sign"></i>
                        <div>
                            <strong><?php echo $driftCount; ?> facture(s)</strong> de ce client affichent déjà un nom ou un numéro
                            différent de sa fiche actuelle (ancienne saisie). Cochez l'option de synchronisation
                            ci-dessous pour uniformiser.
                        </div>
                    </div>
                    <?php endif; ?>

                    <form method="post" action="edit_customer_master.php?id=<?php echo $id; ?>">
                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">

                        <div class="form-group-modern">
                            <label for="CustomerName"><i class="icon-user"></i> Nom du client *</label>
                            <input type="text" id="CustomerName" name="CustomerName" maxlength="255"
                                   value="<?php echo htmlspecialchars($customer['CustomerName']); ?>" required>
                        </div>

                        <div class="form-group-modern">
                            <label for="CustomerContact"><i class="icon-phone"></i> Numéro de téléphone</label>
                            <input type="text" id="CustomerContact" name="CustomerContact" maxlength="20"
                                   placeholder="ex: 622-09-17-54"
                                   value="<?php echo htmlspecialchars($customer['CustomerContact']); ?>">
                            <div class="form-hint">Doit être unique — un numéro déjà utilisé par un autre client sera refusé.</div>
                        </div>

                        <div class="form-group-modern">
                            <label for="CustomerEmail"><i class="icon-envelope"></i> Email</label>
                            <input type="email" id="CustomerEmail" name="CustomerEmail" maxlength="255"
                                   value="<?php echo htmlspecialchars($customer['CustomerEmail']); ?>">
                        </div>

                        <div class="form-group-modern">
                            <label for="CustomerAddress"><i class="icon-map-marker"></i> Adresse</label>
                            <textarea id="CustomerAddress" name="CustomerAddress" rows="2"><?php echo htmlspecialchars($customer['CustomerAddress']); ?></textarea>
                        </div>

                        <div class="form-group-modern">
                            <label for="Status"><i class="icon-flag"></i> Statut</label>
                            <select id="Status" name="Status">
                                <option value="active" <?php echo $customer['Status'] === 'active' ? 'selected' : ''; ?>>Actif</option>
                                <option value="inactive" <?php echo $customer['Status'] === 'inactive' ? 'selected' : ''; ?>>Inactif</option>
                            </select>
                        </div>

                        <?php if ($invoiceCount > 0): ?>
                        <div class="sync-option">
                            <label>
                                <input type="checkbox" name="sync_invoices" value="1" <?php echo $driftCount > 0 ? '' : 'checked'; ?>>
                                Mettre également à jour le nom/téléphone affichés sur les <?php echo $invoiceCount; ?> facture(s) existante(s)
                            </label>
                            <div class="form-hint">
                                Recommandé : garde l'historique cohérent avec la fiche client. Le lien entre le client
                                et ses factures reste basé sur l'id interne, jamais sur le nom.
                            </div>
                        </div>
                        <?php endif; ?>

                        <div class="form-actions">
                            <button type="submit" class="btn-save"><i class="icon-ok"></i> Enregistrer</button>
                            <a href="manage_customers.php" class="btn-cancel"><i class="icon-arrow-left"></i> Annuler</a>
                        </div>
                    </form>

                </div>
            </div>

            <?php include_once('includes/footer.php'); ?>
        </div>
    </div>

    <script src="js/jquery.min.js"></script>
    <script src="js/bootstrap.min.js"></script>
    <script src="js/matrix.js"></script>
</body>
</html>