<?php
session_start();

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

include('includes/dbconnection.php');

// Auth
if (!isset($_SESSION['imsaid']) || empty($_SESSION['imsaid'])) {
    header("Location: login.php");
    exit;
}

$currentAdminID   = $_SESSION['imsaid'];
$adminQuery       = mysqli_query($con, "SELECT AdminName FROM tbladmin WHERE ID = '$currentAdminID'");
$adminData        = mysqli_fetch_assoc($adminQuery);
$currentAdminName = $adminData['AdminName'];

// ─── Fonctions ────────────────────────────────────────────────────────────────

function generateProformaNumber($con) {
    $q   = mysqli_query($con, "SELECT MAX(CAST(REPLACE(proforma_number,'PRO-','') AS UNSIGNED)) as maxNum FROM tbl_proformas");
    $max = 0;
    if ($q && $row = mysqli_fetch_assoc($q)) $max = intval($row['maxNum']);
    return 'PRO-' . str_pad($max + 1, 5, '0', STR_PAD_LEFT);
}

function calcEcheance($type, $jours) {
    switch ($type) {
        case '7_jours':      return date('Y-m-d', strtotime('+7 days'));
        case '15_jours':     return date('Y-m-d', strtotime('+15 days'));
        case '30_jours':     return date('Y-m-d', strtotime('+30 days'));
        case '60_jours':     return date('Y-m-d', strtotime('+60 days'));
        case '90_jours':     return date('Y-m-d', strtotime('+90 days'));
        case 'personnalise': return date('Y-m-d', strtotime('+' . intval($jours) . ' days'));
        default:             return date('Y-m-d');
    }
}

// ─── ACTION : Ajouter article (le même produit peut être ajouté plusieurs fois) ─

if (isset($_POST['addToProforma'])) {
    $productId = intval($_POST['productid']);
    $quantity  = max(0.5, floatval($_POST['quantity']));
    $price     = max(0, floatval($_POST['price']));
    $typeEch   = $_POST['type_echeance'] ?? '30_jours';
    $nbJours   = intval($_POST['nombre_jours'] ?? 30);

    $stockRes = mysqli_query($con, "SELECT Stock, ProductName FROM tblproducts WHERE ID='$productId' LIMIT 1");
    if (!$stockRes || mysqli_num_rows($stockRes) === 0) {
        echo "<script>alert('Produit introuvable.'); window.location.href='quick_sales.php';</script>";
        exit;
    }
    $sRow  = mysqli_fetch_assoc($stockRes);
    $stock = floatval($sRow['Stock']);
    $pname = $sRow['ProductName'];

    if (!isset($_SESSION['pf_items'])) $_SESSION['pf_items'] = [];

    // Toujours une NOUVELLE ligne : même produit possible plusieurs fois
    $_SESSION['pf_items'][] = [
        'product_id'    => $productId,
        'product_name'  => $pname,
        'stock'         => $stock,
        'quantity'      => $quantity,
        'unit_price'    => $price,
        'type_echeance' => $typeEch,
        'nombre_jours'  => $nbJours,
    ];

    // Recherche réinitialisée après l'ajout (champ vide, prêt pour la recherche suivante)
    header("Location: quick_sales.php?added=1");
    exit;
}

// ─── ACTION : Supprimer article ───────────────────────────────────────────────

if (isset($_GET['delitem'])) {
    $idx = intval($_GET['delitem']);
    if (isset($_SESSION['pf_items'][$idx])) {
        array_splice($_SESSION['pf_items'], $idx, 1);
    }
    header("Location: quick_sales.php");
    exit;
}

// ─── ACTION : Mettre à jour article (quantité / prix inline) ──────────────────

if (isset($_POST['updateItem'])) {
    $idx   = intval($_POST['item_idx']);
    $qty   = max(0.5, floatval($_POST['new_qty']));
    $price = max(0, floatval($_POST['new_price']));
    $tEch  = $_POST['new_echeance'] ?? '30_jours';
    $nbJ   = intval($_POST['new_jours'] ?? 30);

    if (isset($_SESSION['pf_items'][$idx])) {
        $_SESSION['pf_items'][$idx]['quantity']      = $qty;
        $_SESSION['pf_items'][$idx]['unit_price']    = $price;
        $_SESSION['pf_items'][$idx]['type_echeance'] = $tEch;
        $_SESSION['pf_items'][$idx]['nombre_jours']  = $nbJ;
    }
    header("Location: quick_sales.php");
    exit;
}

// ─── ACTION : Vider ───────────────────────────────────────────────────────────

if (isset($_POST['clearProforma'])) {
    $_SESSION['pf_items'] = [];
    header("Location: quick_sales.php");
    exit;
}

// ─── ACTION : Charger une proforma pour modification ──────────────────────────

if (isset($_GET['editproforma'])) {
    $pfId  = intval($_GET['editproforma']);
    $pfRes = mysqli_query($con, "SELECT * FROM tbl_proformas WHERE id='$pfId' AND status != 'converted' LIMIT 1");
    if (!$pfRes || mysqli_num_rows($pfRes) === 0) {
        echo "<script>alert('Proforma introuvable ou déjà convertie.'); window.location.href='quick_sales.php?tab=list';</script>";
        exit;
    }
    $pfData   = mysqli_fetch_assoc($pfRes);
    $itemsRes = mysqli_query($con, "SELECT pi.*, p.Stock FROM tbl_proforma_items pi LEFT JOIN tblproducts p ON p.ID = pi.product_id WHERE pi.proforma_id='$pfId'");
    $_SESSION['pf_items'] = [];
    while ($r = mysqli_fetch_assoc($itemsRes)) {
        $_SESSION['pf_items'][] = [
            'product_id'    => $r['product_id'],
            'product_name'  => $r['product_name'],
            'stock'         => floatval($r['Stock'] ?? 0),
            'quantity'      => floatval($r['quantity']),
            'unit_price'    => floatval($r['unit_price']),
            'type_echeance' => $r['type_echeance'],
            'nombre_jours'  => intval($r['nombre_jours']),
        ];
    }
    $_SESSION['edit_proforma_id']   = $pfId;
    $_SESSION['edit_proforma_data'] = $pfData;
    header("Location: quick_sales.php?editing=1");
    exit;
}

// ─── ACTION : Annuler l'édition ───────────────────────────────────────────────

if (isset($_POST['cancelEdit'])) {
    unset($_SESSION['edit_proforma_id'], $_SESSION['edit_proforma_data']);
    $_SESSION['pf_items'] = [];
    header("Location: quick_sales.php?tab=list");
    exit;
}

// ─── ACTION : SAUVEGARDER (création OU mise à jour) ───────────────────────────

if (isset($_POST['saveProforma'])) {
    $items = isset($_SESSION['pf_items']) ? $_SESSION['pf_items'] : [];
    if (empty($items)) {
        echo "<script>alert('Ajoutez au moins un article.'); window.location.href='quick_sales.php';</script>";
        exit;
    }

    $custName    = mysqli_real_escape_string($con, trim($_POST['customer_name'] ?? ''));
    $custContact = mysqli_real_escape_string($con, trim($_POST['customer_contact'] ?? ''));
    $custId      = intval($_POST['customer_master_id'] ?? 0);
    $pfDate      = mysqli_real_escape_string($con, $_POST['proforma_date'] ?? date('Y-m-d'));
    $validity    = intval($_POST['validity_days'] ?? 7);
    $discount    = max(0, floatval($_POST['discount'] ?? 0));
    $discType    = $_POST['discount_type'] ?? 'absolute';
    $notes       = mysqli_real_escape_string($con, trim($_POST['notes'] ?? ''));
    $status      = mysqli_real_escape_string($con, $_POST['proforma_status'] ?? 'draft');

    if (empty($custName)) {
        echo "<script>alert('Nom du client requis.'); window.location.href='quick_sales.php';</script>";
        exit;
    }

    $total   = 0.0;
    foreach ($items as $it) $total += floatval($it['quantity']) * floatval($it['unit_price']);
    $discAbs = ($discType === 'percentage') ? min($total, ($discount / 100) * $total) : min($total, $discount);
    $net     = max(0.0, $total - $discAbs);
    $expiry  = date('Y-m-d', strtotime($pfDate . ' +' . $validity . ' days'));
    $cSQL    = $custId > 0 ? "'$custId'" : 'NULL';

    $editId = isset($_SESSION['edit_proforma_id']) ? intval($_SESSION['edit_proforma_id']) : 0;

    mysqli_autocommit($con, false);
    $ok = true;

    if ($editId > 0) {
        // ── Mise à jour ──
        $ok = mysqli_query($con,
            "UPDATE tbl_proformas SET
             customer_master_id=$cSQL, customer_name='$custName', customer_contact='$custContact',
             proforma_date='$pfDate', validity_days='$validity', expiry_date='$expiry',
             total_amount='$total', discount='$discAbs', net_amount='$net',
             notes='$notes', status='$status'
             WHERE id='$editId'");

        if ($ok) {
            $ok = mysqli_query($con, "DELETE FROM tbl_proforma_items WHERE proforma_id='$editId'");
            if ($ok) {
                foreach ($items as $it) {
                    $pid    = intval($it['product_id']);
                    $pname  = mysqli_real_escape_string($con, $it['product_name']);
                    $qty    = floatval($it['quantity']);
                    $uprice = floatval($it['unit_price']);
                    $ltot   = $qty * $uprice;
                    $tEch   = mysqli_real_escape_string($con, $it['type_echeance']);
                    $nbJ    = intval($it['nombre_jours']);
                    if (!mysqli_query($con,
                        "INSERT INTO tbl_proforma_items
                         (proforma_id, product_id, product_name, quantity, unit_price, total_price, type_echeance, nombre_jours)
                         VALUES ('$editId','$pid','$pname','$qty','$uprice','$ltot','$tEch','$nbJ')")) {
                        $ok = false;
                        break;
                    }
                }
            }
        }
        $pfNum = isset($_SESSION['edit_proforma_data']['proforma_number'])
            ? $_SESSION['edit_proforma_data']['proforma_number']
            : '#' . $editId;

    } else {
        // ── Création ──
        $pfNum = generateProformaNumber($con);
        $ins   = mysqli_query($con,
            "INSERT INTO tbl_proformas
             (proforma_number, customer_master_id, customer_name, customer_contact,
              proforma_date, validity_days, expiry_date, total_amount, discount, net_amount,
              notes, status, created_by)
             VALUES
             ('$pfNum', $cSQL, '$custName', '$custContact',
              '$pfDate', '$validity', '$expiry', '$total',
              '$discAbs', '$net', '$notes', '$status', '$currentAdminID')");

        if (!$ins) {
            $ok = false;
        } else {
            $pfId = intval(mysqli_insert_id($con));
            foreach ($items as $it) {
                $pid    = intval($it['product_id']);
                $pname  = mysqli_real_escape_string($con, $it['product_name']);
                $qty    = floatval($it['quantity']);
                $uprice = floatval($it['unit_price']);
                $ltot   = $qty * $uprice;
                $tEch   = mysqli_real_escape_string($con, $it['type_echeance']);
                $nbJ    = intval($it['nombre_jours']);
                if (!mysqli_query($con,
                    "INSERT INTO tbl_proforma_items
                     (proforma_id, product_id, product_name, quantity, unit_price, total_price, type_echeance, nombre_jours)
                     VALUES ('$pfId','$pid','$pname','$qty','$uprice','$ltot','$tEch','$nbJ')")) {
                    $ok = false;
                    break;
                }
            }
        }
    }

    if ($ok) {
        mysqli_commit($con);
        mysqli_autocommit($con, true);
        $_SESSION['pf_items'] = [];
        unset($_SESSION['edit_proforma_id'], $_SESSION['edit_proforma_data']);
        $msg = $editId > 0 ? "Proforma $pfNum mise à jour !" : "Proforma $pfNum sauvegardée !";
        echo "<script>alert('$msg'); window.location.href='quick_sales.php?tab=list';</script>";
    } else {
        mysqli_rollback($con);
        mysqli_autocommit($con, true);
        echo "<script>alert('Erreur base de données.'); window.location.href='quick_sales.php';</script>";
    }
    exit;
}

// ─── ACTION : CONVERTIR ───────────────────────────────────────────────────────

if (isset($_POST['convertProforma'])) {
    $pfId        = intval($_POST['proforma_id']);
    $convertType = $_POST['convert_type'] ?? '';

    if (!$pfId || !in_array($convertType, ['dette', 'cart'])) {
        echo "<script>alert('Paramètres invalides.'); window.location.href='quick_sales.php?tab=list';</script>";
        exit;
    }

    $pfRes = mysqli_query($con, "SELECT * FROM tbl_proformas WHERE id='$pfId' LIMIT 1");
    if (!$pfRes || mysqli_num_rows($pfRes) === 0) {
        echo "<script>alert('Proforma introuvable.'); window.location.href='quick_sales.php?tab=list';</script>";
        exit;
    }
    $pf = mysqli_fetch_assoc($pfRes);

    $itemsRes = mysqli_query($con, "SELECT * FROM tbl_proforma_items WHERE proforma_id='$pfId'");
    $items    = [];
    while ($r = mysqli_fetch_assoc($itemsRes)) $items[] = $r;

    if (empty($items)) {
        echo "<script>alert('Proforma vide.'); window.location.href='quick_sales.php?tab=list';</script>";
        exit;
    }

    // Vérification stock : on cumule les quantités par produit (doublons possibles)
    $needed = [];
    $names  = [];
    foreach ($items as $it) {
        $pid          = intval($it['product_id']);
        $needed[$pid] = ($needed[$pid] ?? 0) + floatval($it['quantity']);
        $names[$pid]  = $it['product_name'];
    }
    $stockErrors = [];
    foreach ($needed as $pid => $qty) {
        $sRes  = mysqli_query($con, "SELECT Stock FROM tblproducts WHERE ID='$pid' LIMIT 1");
        $sRow  = mysqli_fetch_assoc($sRes);
        $dispo = $sRow ? floatval($sRow['Stock']) : 0;
        if (!$sRow || $dispo < $qty) {
            $stockErrors[] = '- ' . $names[$pid] . ' : demandé ' . $qty . ', disponible ' . $dispo;
        }
    }
    if (!empty($stockErrors)) {
        $msg = 'Conversion impossible. Stock insuffisant pour :\\n' . implode('\\n', $stockErrors);
        echo "<script>alert('" . addslashes($msg) . "'); window.location.href='quick_sales.php?tab=list';</script>";
        exit;
    }

    if ($convertType === 'dette') {
        mysqli_query($con, "DELETE FROM tblcreditcart WHERE IsCheckOut=0 AND AdminID='$currentAdminID'");
    } else {
        mysqli_query($con, "DELETE FROM tblcart WHERE IsCheckOut=0 AND AdminID='$currentAdminID'");
    }

    $skipped = 0;
    foreach ($items as $it) {
        $pid   = intval($it['product_id']);
        $qty   = floatval($it['quantity']);
        $price = floatval($it['unit_price']);

        if ($convertType === 'dette') {
            $tEch    = mysqli_real_escape_string($con, $it['type_echeance']);
            $nbJ     = intval($it['nombre_jours']);
            $dateEch = calcEcheance($tEch, $nbJ);
            if (!mysqli_query($con,
                "INSERT INTO tblcreditcart
                 (ProductId, ProductQty, Price, IsCheckOut, TypeEcheance, NombreJours, DateEcheance, AdminID)
                 VALUES ('$pid','$qty','$price',0,'$tEch','$nbJ','$dateEch','$currentAdminID')")) {
                $skipped++;
            }
        } else {
            $pf2 = number_format($price, 2, '.', '');
            if (!mysqli_query($con,
                "INSERT INTO tblcart (ProductId, ProductQty, Price, IsCheckOut, AdminID)
                 VALUES ('$pid','$qty','$pf2',0,'$currentAdminID')")) {
                $skipped++;
            }
        }
    }

    if (floatval($pf['discount']) > 0) {
        if ($convertType === 'dette') {
            $_SESSION['credit_discount']      = floatval($pf['discount']);
            $_SESSION['credit_discountType']  = 'absolute';
            $_SESSION['credit_discountValue'] = floatval($pf['discount']);
        } else {
            $_SESSION['discount']      = floatval($pf['discount']);
            $_SESSION['discountType']  = 'absolute';
            $_SESSION['discountValue'] = floatval($pf['discount']);
        }
    }

    mysqli_query($con, "UPDATE tbl_proformas SET status='converted', converted_to='$convertType' WHERE id='$pfId'");

    $dest = ($convertType === 'dette') ? 'dettecart.php' : 'cart.php';
    $msg  = 'Articles importés dans ' . $dest . ' !';
    if ($skipped > 0) $msg .= ' (' . $skipped . ' ligne(s) non importée(s))';

    echo "<script>alert('" . addslashes($msg) . "'); window.location.href='" . $dest . "';</script>";
    exit;
}

// ─── Données pour l'affichage HTML ────────────────────────────────────────────

$tablesExist = false;
$chk = mysqli_query($con, "SHOW TABLES LIKE 'tbl_proformas'");
if ($chk && mysqli_num_rows($chk) > 0) $tablesExist = true;

$pfItems = isset($_SESSION['pf_items']) ? $_SESSION['pf_items'] : [];

$proformasList = [];
if ($tablesExist) {
    $pfRes = mysqli_query($con,
        "SELECT p.*, a.AdminName
         FROM tbl_proformas p
         LEFT JOIN tbladmin a ON a.ID = p.created_by
         ORDER BY p.created_at DESC");
    while ($r = mysqli_fetch_assoc($pfRes)) $proformasList[] = $r;
}
$pfCount = count($proformasList);

$existingCustomers = [];
$cRes = mysqli_query($con,
    "SELECT id, CustomerName, CustomerContact, CreditLimit
     FROM tblcustomer_master WHERE Status='active' ORDER BY CustomerName");
while ($r = mysqli_fetch_assoc($cRes)) $existingCustomers[] = $r;

$productNames = [];
$pnRes = mysqli_query($con, "SELECT DISTINCT ProductName FROM tblproducts WHERE Status=1 ORDER BY ProductName ASC");
while ($row = mysqli_fetch_assoc($pnRes)) $productNames[] = $row['ProductName'];

$activeTab = isset($_GET['tab']) && $_GET['tab'] === 'list' ? 'list' : 'create';

$pfSubtotal = 0.0;
foreach ($pfItems as $it) $pfSubtotal += floatval($it['quantity']) * floatval($it['unit_price']);

$isEditing = isset($_SESSION['edit_proforma_id']) && $_SESSION['edit_proforma_id'] > 0;
$editData  = $isEditing ? $_SESSION['edit_proforma_data'] : null;
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <title>Système de gestion | Proforma</title>
    <?php include_once('includes/cs.php'); ?>
    <?php include_once('includes/responsive.php'); ?>
    <style>
        .stock-status        { padding: 2px 5px; border-radius: 3px; font-size: 12px; font-weight: bold; }
        .stock-ok            { background: #dff0d8; color: #3c763d; }
        .stock-warning       { background: #fcf8e3; color: #8a6d3b; }
        .stock-danger        { background: #f2dede; color: #a94442; }
        tr.stock-error       { background: #f2dede !important; }
        .user-cart-indicator { background: #f8f8f8; border-left: 4px solid #27a9e3; padding: 10px; margin-bottom: 15px; }
        .delete-btn          { background: #d9534f; color: #fff; padding: 4px 12px; text-decoration: none; border-radius: 4px; font-size: 12px; }
        .delete-btn:hover    { background: #c9302c; }
        .search-section      { background: #f8f9fa; border: 1px solid #dee2e6; border-radius: 8px; padding: 20px; margin-bottom: 25px; }
        .search-section h4   { color: #27a9e3; margin-bottom: 15px; font-size: 16px; }
        .pf-status           { padding: 2px 9px; border-radius: 11px; font-size: 11px; font-weight: 600; }
        .s-draft             { background: #f0f4f8; color: #5a6776; }
        .s-sent              { background: #e3f2fd; color: #1565c0; }
        .s-converted         { background: #f3e5f5; color: #6a1b9a; }
        .s-expired           { background: #fff3e0; color: #e65100; }

        /* Styles champs inline éditables */
        .inline-edit-input {
            border: 1px solid #ddd;
            border-radius: 4px;
            padding: 3px 6px;
            text-align: center;
            font-size: 13px;
            transition: border-color 0.2s;
        }
        .inline-edit-input:focus {
            border-color: #27a9e3;
            outline: none;
            box-shadow: 0 0 0 2px rgba(39,169,227,0.15);
        }
        .inline-edit-input.modified {
            border-color: #f0ad4e;
            background: #fffbf0;
        }
        .btn-validate {
            background: #5cb85c;
            color: #fff;
            border: none;
            border-radius: 4px;
            padding: 3px 8px;
            cursor: pointer;
            font-size: 13px;
            font-weight: bold;
            transition: background 0.15s;
        }
        .btn-validate:hover { background: #449d44; }
        .inline-form        { margin: 0; display: flex; align-items: center; gap: 4px; }
        .total-cell         { font-weight: bold; }
        .edit-mode-banner   {
            background: #fff8e1;
            border-left: 4px solid #f0ad4e;
            padding: 10px 16px;
            margin-bottom: 15px;
            border-radius: 0 4px 4px 0;
            display: flex;
            align-items: center;
            gap: 12px;
            flex-wrap: wrap;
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
            <a href="quick_sales.php" class="current">Factures Proforma</a>
        </div>
        <h1>Factures Proforma</h1>
    </div>

    <div class="container-fluid">
        <hr>

        <?php if (!$tablesExist): ?>
        <div class="alert alert-danger">
            <strong>Tables SQL manquantes !</strong> Exécutez le SQL dans phpMyAdmin puis rechargez.
            <hr>
            <details>
                <summary>Voir le SQL</summary>
                <pre style="font-size:11px;background:#fff;padding:10px;border:1px solid #ccc">CREATE TABLE IF NOT EXISTS `tbl_proformas` (
    `id` int(11) NOT NULL AUTO_INCREMENT,
    `proforma_number` varchar(20) NOT NULL,
    `customer_master_id` int(11) DEFAULT NULL,
    `customer_name` varchar(255) NOT NULL,
    `customer_contact` varchar(20) DEFAULT NULL,
    `proforma_date` date NOT NULL,
    `validity_days` int(11) DEFAULT 7,
    `expiry_date` date DEFAULT NULL,
    `total_amount` decimal(16,2) DEFAULT 0.00,
    `discount` decimal(16,2) DEFAULT 0.00,
    `net_amount` decimal(16,2) DEFAULT 0.00,
    `notes` text DEFAULT NULL,
    `status` enum('draft','sent','accepted','rejected','expired','converted') DEFAULT 'draft',
    `converted_to` varchar(20) DEFAULT NULL,
    `created_by` int(11) NOT NULL,
    `created_at` timestamp DEFAULT current_timestamp(),
    PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `tbl_proforma_items` (
    `id` int(11) NOT NULL AUTO_INCREMENT,
    `proforma_id` int(11) NOT NULL,
    `product_id` int(11) NOT NULL,
    `product_name` varchar(255) NOT NULL,
    `quantity` decimal(10,2) NOT NULL DEFAULT 1.00,
    `unit_price` decimal(16,2) NOT NULL DEFAULT 0.00,
    `total_price` decimal(16,2) NOT NULL DEFAULT 0.00,
    `type_echeance` varchar(20) DEFAULT 'immediat',
    `nombre_jours` int(11) DEFAULT 0,
    PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;</pre>
            </details>
        </div>
        <?php else: ?>

        <div class="user-cart-indicator">
            <i class="icon-user"></i>
            <strong>Proforma gérée par : <?php echo htmlspecialchars($currentAdminName); ?></strong>
        </div>

        <ul class="nav nav-tabs" style="margin-bottom:20px">
            <li <?php echo $activeTab === 'create' ? 'class="active"' : ''; ?>>
                <a href="quick_sales.php"><i class="icon-plus-sign"></i> Nouvelle</a>
            </li>
            <li <?php echo $activeTab === 'list' ? 'class="active"' : ''; ?>>
                <a href="quick_sales.php?tab=list">
                    <i class="icon-list"></i> Mes Proformas
                    <?php if ($pfCount > 0): ?><span class="badge badge-warning"><?php echo $pfCount; ?></span><?php endif; ?>
                </a>
            </li>
        </ul>

        <?php if ($activeTab === 'create'): ?>

        <?php if ($isEditing && $editData): ?>
        <!-- Bannière mode édition -->
        <div class="edit-mode-banner">
            <i class="icon-edit" style="font-size:16px;color:#f0ad4e"></i>
            <span>
                <strong>Mode édition —</strong>
                <?php echo htmlspecialchars($editData['proforma_number']); ?>
                &nbsp;|&nbsp; Client : <strong><?php echo htmlspecialchars($editData['customer_name']); ?></strong>
            </span>
            <form method="post" action="quick_sales.php" style="margin:0;margin-left:auto">
                <button type="submit" name="cancelEdit" class="btn btn-small btn-default"
                        onclick="return confirm('Annuler les modifications et revenir à la liste ?');">
                    <i class="icon-remove"></i> Annuler les modifications
                </button>
            </form>
        </div>
        <?php endif; ?>

        <!-- ── Recherche ────────────────────────────────────────────── -->
        <div class="search-section">
            <h4><i class="icon-search"></i> Rechercher des Articles</h4>
            <form method="get" action="quick_sales.php" class="form-inline">
                <input type="text" name="searchTerm" class="span4"
                       placeholder="Nom du produit..."
                       list="productsList" autocomplete="off"
                       <?php echo isset($_GET['added']) ? 'autofocus' : ''; ?>
                       value="<?php echo isset($_GET['searchTerm']) ? htmlspecialchars($_GET['searchTerm']) : ''; ?>">
                <datalist id="productsList">
                    <?php foreach ($productNames as $pn): ?>
                        <option value="<?php echo htmlspecialchars($pn); ?>"></option>
                    <?php endforeach; ?>
                </datalist>
                <button type="submit" class="btn btn-primary">
                    <i class="icon-search"></i> Rechercher
                </button>
                <?php if (!empty($_GET['searchTerm'])): ?>
                    <a href="quick_sales.php" class="btn"><i class="icon-remove"></i> Effacer</a>
                <?php endif; ?>
            </form>
        </div>

        <!-- ── Résultats de recherche ───────────────────────────────── -->
        <?php if (!empty($_GET['searchTerm'])): ?>
        <?php
            $searchTerm = mysqli_real_escape_string($con, $_GET['searchTerm']);
            $sql  = "SELECT p.ID, p.ProductName, p.ModelNumber, p.Price, p.Stock, c.CategoryName
                     FROM tblproducts p
                     LEFT JOIN tblcategory c ON c.ID = p.CatID
                     WHERE p.ProductName LIKE ? OR p.ModelNumber LIKE ?";
            $stmt = mysqli_prepare($con, $sql);
            $like = '%' . $searchTerm . '%';
            mysqli_stmt_bind_param($stmt, 'ss', $like, $like);
            mysqli_stmt_execute($stmt);
            $res   = mysqli_stmt_get_result($stmt);
            $count = mysqli_num_rows($res);
        ?>
        <div class="widget-box">
            <div class="widget-title">
                <span class="icon"><i class="icon-search"></i></span>
                <h5>Résultats pour "<?php echo htmlspecialchars($_GET['searchTerm']); ?>"</h5>
            </div>
            <div class="widget-content nopadding">
                <?php if ($count > 0): ?>
                <table class="table table-bordered table-striped">
                    <thead>
                        <tr>
                            <th>#</th><th>Produit</th><th>Catégorie</th><th>Prix</th><th>Stock</th>
                            <th>Prix appliqué</th><th>Qté</th><th>Échéance</th><th>Ajouter</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php $i = 1; while ($row = mysqli_fetch_assoc($res)):
                        $sBadge = $row['Stock'] <= 0
                            ? '<span class="stock-status stock-danger">Rupture</span>'
                            : ($row['Stock'] < 5
                                ? $row['Stock'] . ' <span class="stock-status stock-warning">Faible</span>'
                                : $row['Stock'] . ' <span class="stock-status stock-ok">OK</span>');
                    ?>
                    <tr>
                        <td><?php echo $i++; ?></td>
                        <td><strong><?php echo htmlspecialchars($row['ProductName']); ?></strong></td>
                        <td><?php echo htmlspecialchars($row['CategoryName'] ?? ''); ?></td>
                        <td><?php echo number_format($row['Price'], 0); ?> GNF</td>
                        <td><?php echo $sBadge; ?></td>
                        <td>
                            <form method="post" action="quick_sales.php" style="margin:0;display:flex;gap:4px;flex-wrap:wrap">
                                <input type="hidden" name="productid" value="<?php echo intval($row['ID']); ?>">
                                <input type="hidden" name="searchTerm" value="<?php echo htmlspecialchars($_GET['searchTerm']); ?>">
                                <input type="number" name="price" step="any"
                                       value="<?php echo floatval($row['Price']); ?>"
                                       style="width:100px">
                        </td>
                        <td>
                                <input type="number" name="quantity" value="1"
                                       min="0.5" step="0.5"
                                       style="width:60px">
                        </td>
                        <td>
                                <select name="type_echeance" style="width:110px">
                                    <option value="immediat">Immédiat</option>
                                    <option value="7_jours">7 jours</option>
                                    <option value="15_jours">15 jours</option>
                                    <option value="30_jours" selected>30 jours</option>
                                    <option value="60_jours">60 jours</option>
                                    <option value="90_jours">90 jours</option>
                                    <option value="personnalise">Perso</option>
                                </select>
                                <input type="number" name="nombre_jours" value="30" min="1" max="365"
                                       style="width:50px;display:none">
                        </td>
                        <td>
                                <button type="submit" name="addToProforma" class="btn btn-success btn-small">
                                    <i class="icon-plus"></i> Ajouter
                                </button>
                            </form>
                        </td>
                    </tr>
                    <?php endwhile; ?>
                    </tbody>
                </table>
                <?php else: ?>
                <div style="padding:20px;text-align:center;color:#999">Aucun article trouvé.</div>
                <?php endif; ?>
            </div>
        </div>
        <?php endif; ?>

        <!-- ── Tableau articles de la proforma ─────────────────────── -->
        <div class="widget-box" style="margin-top:20px">
            <div class="widget-title">
                <span class="icon"><i class="icon-th"></i></span>
                <h5>Articles dans la Proforma
                    <span style="background:#dff0d8;color:#3c763d;padding:2px 9px;border-radius:11px;font-size:12px;margin-left:8px">
                        <?php echo count($pfItems); ?> article(s)
                    </span>
                </h5>
            </div>
            <div class="widget-content nopadding">
                <table class="table table-bordered" id="proforma-table">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Produit</th>
                            <th style="width:130px">Quantité</th>
                            <th style="width:70px">Stock</th>
                            <th style="width:160px">Prix unitaire (GNF)</th>
                            <th style="width:130px">Total</th>
                            <th style="width:80px">Échéance</th>
                            <th style="width:90px">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (empty($pfItems)): ?>
                        <tr>
                            <td colspan="8" style="text-align:center;color:red;padding:16px">
                                Aucun article — recherchez et ajoutez des produits
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($pfItems as $idx => $it):
                            $lt  = floatval($it['quantity']) * floatval($it['unit_price']);
                            $stk = floatval($it['stock']);
                            $echLabels = [
                                'immediat'    => 'Immédiat',
                                '7_jours'     => '7j',
                                '15_jours'    => '15j',
                                '30_jours'    => '30j',
                                '60_jours'    => '60j',
                                '90_jours'    => '90j',
                                'personnalise' => $it['nombre_jours'] . 'j',
                            ];
                            $ech = $echLabels[$it['type_echeance']] ?? $it['type_echeance'];
                        ?>
                        <tr id="row-<?php echo $idx; ?>">
                            <td><?php echo $idx + 1; ?></td>
                            <td><strong><?php echo htmlspecialchars($it['product_name']); ?></strong></td>

                            <!-- Quantité éditable inline -->
                            <td>
                                <form method="post" action="quick_sales.php"
                                      class="inline-form" id="form-qty-<?php echo $idx; ?>">
                                    <input type="hidden" name="item_idx"    value="<?php echo $idx; ?>">
                                    <input type="hidden" name="new_echeance" value="<?php echo htmlspecialchars($it['type_echeance']); ?>">
                                    <input type="hidden" name="new_jours"   value="<?php echo intval($it['nombre_jours']); ?>">
                                    <!-- Prix caché, mis à jour par JS avant soumission -->
                                    <input type="hidden" name="new_price"
                                           id="hprice-<?php echo $idx; ?>"
                                           value="<?php echo floatval($it['unit_price']); ?>">
                                    <input type="number"
                                           class="inline-edit-input"
                                           id="qty-<?php echo $idx; ?>"
                                           name="new_qty"
                                           value="<?php echo floatval($it['quantity']); ?>"
                                           min="0.5" step="0.5"
                                           style="width:70px"
                                           data-original="<?php echo floatval($it['quantity']); ?>"
                                           oninput="markModified(this)"
                                           onkeydown="if(event.key==='Enter'){event.preventDefault();submitRow(<?php echo $idx; ?>,'qty');}">
                                    <button type="submit" name="updateItem"
                                            class="btn-validate"
                                            onclick="syncPrice(<?php echo $idx; ?>)"
                                            title="Valider la quantité">✓</button>
                                </form>
                            </td>

                            <td><?php echo $stk; ?></td>

                            <!-- Prix éditable inline -->
                            <td>
                                <form method="post" action="quick_sales.php"
                                      class="inline-form" id="form-price-<?php echo $idx; ?>">
                                    <input type="hidden" name="item_idx"    value="<?php echo $idx; ?>">
                                    <input type="hidden" name="new_echeance" value="<?php echo htmlspecialchars($it['type_echeance']); ?>">
                                    <input type="hidden" name="new_jours"   value="<?php echo intval($it['nombre_jours']); ?>">
                                    <!-- Quantité cachée, mise à jour par JS avant soumission -->
                                    <input type="hidden" name="new_qty"
                                           id="hqty-<?php echo $idx; ?>"
                                           value="<?php echo floatval($it['quantity']); ?>">
                                    <input type="number"
                                           class="inline-edit-input"
                                           id="price-<?php echo $idx; ?>"
                                           name="new_price"
                                           value="<?php echo floatval($it['unit_price']); ?>"
                                           min="0" step="any"
                                           style="width:110px;text-align:right"
                                           data-original="<?php echo floatval($it['unit_price']); ?>"
                                           oninput="markModified(this)"
                                           onkeydown="if(event.key==='Enter'){event.preventDefault();submitRow(<?php echo $idx; ?>,'price');}">
                                    <button type="submit" name="updateItem"
                                            class="btn-validate"
                                            onclick="syncQty(<?php echo $idx; ?>)"
                                            title="Valider le prix">✓</button>
                                </form>
                            </td>

                            <td class="total-cell" id="total-<?php echo $idx; ?>">
                                <?php echo number_format($lt, 0); ?> GNF
                            </td>
                            <td><?php echo $ech; ?></td>
                            <td>
                                <a href="quick_sales.php?delitem=<?php echo $idx; ?>"
                                   onclick="return confirm('Retirer cet article ?');"
                                   class="delete-btn">
                                    <i class="icon-trash"></i> Supprimer
                                </a>
                            </td>
                        </tr>
                        <?php endforeach; ?>

                        <!-- Ligne total général -->
                        <tr style="background:#f9f9f9">
                            <td colspan="5" style="text-align:right"><strong>TOTAL GÉNÉRAL</strong></td>
                            <td colspan="3">
                                <strong id="grand-total"><?php echo number_format($pfSubtotal, 0); ?> GNF</strong>
                            </td>
                        </tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <?php if (!empty($pfItems)): ?>
        <!-- ── Formulaire sauvegarde / informations client ──────────── -->
        <div class="widget-box" style="margin-top:20px">
            <div class="widget-title">
                <span class="icon"><i class="icon-save"></i></span>
                <h5>Informations Client</h5>
            </div>
            <div class="widget-content" style="padding:15px">
                <form method="post" action="quick_sales.php" class="form-horizontal">

                    <div class="control-group">
                        <label class="control-label">Date :</label>
                        <div class="controls">
                            <input type="date" name="proforma_date"
                                   value="<?php echo $editData ? $editData['proforma_date'] : date('Y-m-d'); ?>"
                                   max="<?php echo date('Y-m-d'); ?>" required>
                            &nbsp; Validité :
                            <input type="number" name="validity_days"
                                   value="<?php echo $editData ? intval($editData['validity_days']) : 7; ?>"
                                   min="1" max="365" style="width:60px"> jours
                        </div>
                    </div>

                    <div class="control-group">
                        <label class="control-label">Client existant :</label>
                        <div class="controls">
                            <select name="customer_master_id" class="span8"
                                    onchange="
                                        var o = this.options[this.selectedIndex];
                                        document.getElementById('cust_name').value    = o.getAttribute('data-name')    || '';
                                        document.getElementById('cust_contact').value = o.getAttribute('data-contact') || '';
                                    ">
                                <option value="0">-- Optionnel --</option>
                                <?php foreach ($existingCustomers as $c): ?>
                                <option value="<?php echo intval($c['id']); ?>"
                                        <?php echo ($editData && intval($editData['customer_master_id']) === intval($c['id'])) ? 'selected' : ''; ?>
                                        data-name="<?php echo htmlspecialchars($c['CustomerName']); ?>"
                                        data-contact="<?php echo htmlspecialchars($c['CustomerContact']); ?>">
                                    <?php echo htmlspecialchars($c['CustomerName']); ?>
                                    (<?php echo htmlspecialchars($c['CustomerContact']); ?>)
                                </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="control-group">
                        <label class="control-label">Nom :</label>
                        <div class="controls">
                            <input type="text" name="customer_name" id="cust_name" class="span8" required
                                   value="<?php echo $editData ? htmlspecialchars($editData['customer_name']) : ''; ?>">
                        </div>
                    </div>

                    <div class="control-group">
                        <label class="control-label">Téléphone :</label>
                        <div class="controls">
                            <input type="text" name="customer_contact" id="cust_contact" class="span8"
                                   value="<?php echo $editData ? htmlspecialchars($editData['customer_contact']) : ''; ?>">
                        </div>
                    </div>

                    <div class="control-group">
                        <label class="control-label">Remise :</label>
                        <div class="controls form-inline">
                            <input type="number" name="discount" step="any"
                                   value="<?php echo $editData ? floatval($editData['discount']) : 0; ?>"
                                   style="width:80px">
                            <select name="discount_type" style="width:140px;margin-left:5px">
                                <option value="absolute">Valeur absolue</option>
                                <option value="percentage">Pourcentage (%)</option>
                            </select>
                        </div>
                    </div>

                    <div class="control-group">
                        <label class="control-label">Statut :</label>
                        <div class="controls">
                            <select name="proforma_status" style="width:160px">
                                <option value="draft" <?php echo (!$editData || $editData['status'] === 'draft') ? 'selected' : ''; ?>>
                                    Brouillon
                                </option>
                                <option value="sent" <?php echo ($editData && $editData['status'] === 'sent') ? 'selected' : ''; ?>>
                                    Envoyée
                                </option>
                            </select>
                        </div>
                    </div>

                    <div class="control-group">
                        <label class="control-label">Notes :</label>
                        <div class="controls">
                            <textarea name="notes" class="span8" rows="3"><?php
                                echo $editData ? htmlspecialchars($editData['notes']) : '';
                            ?></textarea>
                        </div>
                    </div>

                    <div class="form-actions" style="text-align:center">
                        <button type="submit" name="saveProforma" class="btn btn-primary">
                            <i class="icon-save"></i>
                            <?php echo $isEditing ? 'Mettre à jour la Proforma' : 'Sauvegarder la Proforma'; ?>
                        </button>
                        &nbsp;
                        <?php if ($isEditing): ?>
                        <button type="submit" name="cancelEdit" class="btn btn-default"
                                onclick="return confirm('Annuler les modifications ?');">
                            <i class="icon-remove"></i> Annuler
                        </button>
                        <?php else: ?>
                        <button type="submit" name="clearProforma" class="btn btn-danger"
                                onclick="return confirm('Vider tous les articles ?');">
                            <i class="icon-trash"></i> Vider
                        </button>
                        <?php endif; ?>
                    </div>

                </form>
            </div>
        </div>
        <?php endif; ?>

        <?php else: ?>
        <!-- ══ ONGLET LISTE ══════════════════════════════════════════ -->
        <div class="widget-box">
            <div class="widget-title">
                <span class="icon"><i class="icon-list"></i></span>
                <h5>Toutes les proformas</h5>
            </div>
            <div class="widget-content nopadding">
                <?php if (empty($proformasList)): ?>
                <div style="text-align:center;padding:40px;color:#999">Aucune proforma créée.</div>
                <?php else: ?>
                <div style="padding:10px">
                    <input type="text" id="pfSearch" placeholder="Rechercher (N°, client, contact, statut, créateur...)"
                           style="width:100%;max-width:420px;margin:0" autocomplete="off">
                    <span id="pfSearchCount" style="margin-left:10px;color:#777"></span>
                </div>
                <table class="table table-bordered table-striped" id="pfListTable">
                    <thead>
                        <tr>
                            <th>N°</th><th>Client</th><th>Date</th><th>Expiration</th>
                            <th>Total Net</th><th>Statut</th><th>Créé par</th><th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php
                    $slabels = [
                        'draft'   => 'Brouillon',
                        'sent'    => 'Envoyée',
                        'converted' => 'Convertie',
                        'expired' => 'Expirée',
                    ];
                    foreach ($proformasList as $pf):
                        $isExp  = in_array($pf['status'], ['draft','sent'])
                                  && strtotime($pf['expiry_date']) < strtotime('today');
                        $dstat  = $isExp ? 'expired' : $pf['status'];
                        $slabel = ($pf['status'] === 'converted')
                            ? 'Convertie → ' . ($pf['converted_to'] === 'dette' ? 'Terme' : 'Comptant')
                            : ($slabels[$dstat] ?? $dstat);
                    ?>
                    <tr>
                        <td><strong><?php echo htmlspecialchars($pf['proforma_number']); ?></strong></td>
                        <td>
                            <strong><?php echo htmlspecialchars($pf['customer_name']); ?></strong>
                            <?php if ($pf['customer_contact']): ?>
                            <br><small><?php echo htmlspecialchars($pf['customer_contact']); ?></small>
                            <?php endif; ?>
                        </td>
                        <td><?php echo date('d/m/Y', strtotime($pf['proforma_date'])); ?></td>
                        <td><?php echo date('d/m/Y', strtotime($pf['expiry_date'])); ?></td>
                        <td><strong><?php echo number_format($pf['net_amount'], 0); ?> GNF</strong></td>
                        <td><span class="pf-status s-<?php echo $dstat; ?>"><?php echo $slabel; ?></span></td>
                        <td><small><?php echo htmlspecialchars($pf['AdminName'] ?? 'N/A'); ?></small></td>
                        <td>
                            <div style="display:flex;gap:5px;flex-wrap:wrap">

                                <!-- Voir -->
                                <a href="proforma_details.php?id=<?php echo intval($pf['id']); ?>"
                                   class="btn btn-info btn-mini" target="_blank">
                                    <i class="icon-eye-open"></i> Voir
                                </a>

                                <?php if ($pf['status'] !== 'converted'): ?>

                                <!-- Modifier -->
                                <a href="quick_sales.php?editproforma=<?php echo intval($pf['id']); ?>"
                                   class="btn btn-warning btn-mini"
                                   onclick="return confirm('Charger cette proforma pour modification ?');">
                                    <i class="icon-edit"></i> Modifier
                                </a>

                                <!-- Convertir → Terme -->
                                <form method="post" action="quick_sales.php?tab=list" style="margin:0"
                                      onsubmit="return confirm('Convertir vers panier À TERME ?');">
                                    <input type="hidden" name="proforma_id"  value="<?php echo $pf['id']; ?>">
                                    <input type="hidden" name="convert_type" value="dette">
                                    <button type="submit" name="convertProforma" class="btn btn-warning btn-mini">
                                        → Terme
                                    </button>
                                </form>

                                <!-- Convertir → Comptant -->
                                <form method="post" action="quick_sales.php?tab=list" style="margin:0"
                                      onsubmit="return confirm('Convertir vers panier COMPTANT ?');">
                                    <input type="hidden" name="proforma_id"  value="<?php echo $pf['id']; ?>">
                                    <input type="hidden" name="convert_type" value="cart">
                                    <button type="submit" name="convertProforma" class="btn btn-success btn-mini">
                                        → Comptant
                                    </button>
                                </form>

                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <?php endif; ?>
            </div>
        </div>
        <?php endif; ?>

        <?php endif; ?>
    </div><!-- /container-fluid -->
</div><!-- /content -->

<?php include_once('includes/footer.php'); ?>

<script src="js/jquery.min.js"></script>
<script src="js/bootstrap.min.js"></script>
<script src="js/matrix.js"></script>

<script>
/**
 * Marque un champ comme modifié (bordure orange) dès que l'utilisateur tape
 */
function markModified(input) {
    var original = parseFloat(input.getAttribute('data-original'));
    var current  = parseFloat(input.value);
    if (current !== original) {
        input.classList.add('modified');
    } else {
        input.classList.remove('modified');
    }
    // Mise à jour visuelle du total en temps réel
    var idx = input.id.replace('qty-','').replace('price-','');
    updateTotalPreview(idx);
}

/**
 * Met à jour le total de la ligne en temps réel (aperçu avant soumission)
 */
function updateTotalPreview(idx) {
    var qtyEl   = document.getElementById('qty-'   + idx);
    var priceEl = document.getElementById('price-' + idx);
    var totalEl = document.getElementById('total-' + idx);
    if (!qtyEl || !priceEl || !totalEl) return;

    var qty   = parseFloat(qtyEl.value)   || 0;
    var price = parseFloat(priceEl.value) || 0;
    var total = qty * price;

    totalEl.textContent = formatGNF(total) + ' GNF';
    updateGrandTotal();
}

/**
 * Recalcule et affiche le total général à partir de toutes les lignes visibles
 */
function updateGrandTotal() {
    var grandTotal = 0;
    var rows = document.querySelectorAll('[id^="total-"]');
    rows.forEach(function(cell) {
        var val = parseFloat(cell.textContent.replace(/\s/g,'').replace('GNF','').replace(/[.,]/g,'')) || 0;
        grandTotal += val;
    });
    var gtEl = document.getElementById('grand-total');
    if (gtEl) gtEl.textContent = formatGNF(grandTotal) + ' GNF';
}

/**
 * Synchronise le prix caché avant soumission du formulaire Quantité
 */
function syncPrice(idx) {
    var priceVal = document.getElementById('price-' + idx).value;
    document.getElementById('hprice-' + idx).value = priceVal;
}

/**
 * Synchronise la quantité cachée avant soumission du formulaire Prix
 */
function syncQty(idx) {
    var qtyVal = document.getElementById('qty-' + idx).value;
    document.getElementById('hqty-' + idx).value = qtyVal;
}

/**
 * Soumission via touche Entrée sur un champ
 */
function submitRow(idx, field) {
    var form;
    if (field === 'qty') {
        syncPrice(idx);
        form = document.getElementById('form-qty-' + idx);
    } else {
        syncQty(idx);
        form = document.getElementById('form-price-' + idx);
    }
    // form.submit() n'envoie pas le nom du bouton : on ajoute le champ updateItem
    var h = document.createElement('input');
    h.type = 'hidden'; h.name = 'updateItem'; h.value = '1';
    form.appendChild(h);
    form.submit();
}

/**
 * Formate un nombre en séparateur de milliers (style GNF)
 */
function formatGNF(n) {
    return Math.round(n).toString().replace(/\B(?=(\d{3})+(?!\d))/g, ' ');
}
</script>

<script>
(function () {
    var input = document.getElementById('pfSearch');
    var table = document.getElementById('pfListTable');
    if (!input || !table) return;
    var rows  = table.querySelectorAll('tbody tr');
    var count = document.getElementById('pfSearchCount');
    function norm(s) {
        return s.toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '');
    }
    var texts = Array.prototype.map.call(rows, function (r) { return norm(r.textContent); });
    function filter() {
        var terms = norm(input.value).split(/\s+/).filter(Boolean);
        var shown = 0;
        rows.forEach(function (r, i) {
            var ok = terms.every(function (t) { return texts[i].indexOf(t) !== -1; });
            r.style.display = ok ? '' : 'none';
            if (ok) shown++;
        });
        count.textContent = terms.length ? shown + ' / ' + rows.length + ' résultat(s)' : rows.length + ' proforma(s)';
    }
    input.addEventListener('input', filter);
    filter();
})();
</script>
</body>
</html>