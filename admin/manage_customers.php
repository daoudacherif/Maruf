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

// Gestion de la suppression
if (isset($_GET['delete_id'])) {
    $deleteId = intval($_GET['delete_id']);
    
    // Vérifier s'il y a des factures liées
    $checkInvoices = mysqli_query($con, "SELECT COUNT(*) as count FROM tblcustomer WHERE customer_master_id = '$deleteId'");
    $invoiceCount = mysqli_fetch_assoc($checkInvoices)['count'] ?? 0;
    
    if ($invoiceCount == 0) {
        $deleteQuery = "DELETE FROM tblcustomer_master WHERE id = '$deleteId'";
        if (mysqli_query($con, $deleteQuery)) {
            $_SESSION['message'] = "✅ Client supprimé avec succès";
            $_SESSION['messageType'] = "success";
        } else {
            $_SESSION['message'] = "❌ Erreur lors de la suppression : " . mysqli_error($con);
            $_SESSION['messageType'] = "error";
        }
    } else {
        $_SESSION['message'] = "⚠️ Impossible de supprimer ce client car il a $invoiceCount facture(s) associée(s)";
        $_SESSION['messageType'] = "error";
    }
    
    // ✅ REDIRECTION OBLIGATOIRE pour recharger la page
    header('Location: manage_customers.php');
    exit;
}

// Récupérer le message depuis la session
$message = $_SESSION['message'] ?? null;
$messageType = $_SESSION['messageType'] ?? null;
unset($_SESSION['message'], $_SESSION['messageType']);

// Recherche et filtres
$searchTerm = '';
$debtFilter = isset($_GET['debt_filter']) ? $_GET['debt_filter'] : '';
$sortOrder = isset($_GET['sort']) ? $_GET['sort'] : 'alpha'; // alpha, recent, debt
$whereClause = 'WHERE 1=1';

if (!empty($_GET['search'])) {
    $searchTerm = mysqli_real_escape_string($con, $_GET['search']);
    $whereClause .= " AND (
        cm.CustomerName    LIKE '%$searchTerm%' OR
        cm.CustomerContact LIKE '%$searchTerm%' OR
        cm.CustomerEmail   LIKE '%$searchTerm%'
    )";
}

// Filtre par statut de créances
if (!empty($debtFilter)) {
    switch ($debtFilter) {
        case 'no_debt':
            $whereClause .= " AND cm.TotalDues = 0";
            break;
        case 'has_debt':
            $whereClause .= " AND cm.TotalDues > 0";
            break;
        case 'high_debt':
            $whereClause .= " AND cm.TotalDues >= 1000000"; // Plus d'1 million
            break;
    }
}

// Pagination
$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$recordsPerPage = 20;
$offset = ($page - 1) * $recordsPerPage;

// Sous-requête pour compter les factures par client
$invoiceCountSubquery = "
    SELECT customer_master_id, COUNT(*) AS TotalInvoices
    FROM tblcustomer
    GROUP BY customer_master_id
";

// Déterminer l'ordre de tri
$orderBy = "cm.CustomerName ASC"; // Par défaut : ordre alphabétique
switch ($sortOrder) {
    case 'recent':
        $orderBy = "cm.LastPurchaseDate DESC, cm.id DESC";
        break;
    case 'debt':
        $orderBy = "cm.TotalDues DESC, cm.CustomerName ASC";
        break;
    case 'alpha':
    default:
        $orderBy = "cm.CustomerName ASC";
        break;
}

// Requête principale
$baseQuery = "
SELECT 
    cm.id,
    cm.CustomerName,
    cm.CustomerContact,
    cm.CustomerEmail,
    cm.CustomerAddress,
    cm.CustomerRegdate,
    cm.Status,
    cm.TotalPurchases,
    cm.TotalDues,
    cm.LastPurchaseDate,
    COALESCE(inv.TotalInvoices, 0) AS TotalInvoices
FROM tblcustomer_master cm
LEFT JOIN ($invoiceCountSubquery) inv
    ON inv.customer_master_id = cm.id
$whereClause
";

// Compter le total après filtres
$countQuery = "
    SELECT COUNT(*) AS total
    FROM tblcustomer_master cm
    $whereClause
";
$countResult = mysqli_query($con, $countQuery);
$totalRecords = $countResult ? intval(mysqli_fetch_assoc($countResult)['total']) : 0;
$totalPages = max(1, ceil($totalRecords / $recordsPerPage));

// Récupérer les clients avec pagination
$customersQuery = "$baseQuery ORDER BY $orderBy LIMIT $offset, $recordsPerPage";
$customersResult = mysqli_query($con, $customersQuery);

// Pour l'impression : récupérer TOUS les clients (sans pagination)
$allCustomersQuery = "$baseQuery ORDER BY $orderBy";
$allCustomersResult = mysqli_query($con, $allCustomersQuery);

// Statistiques générales
$statsQuery = "
    SELECT 
        COUNT(*) as total_customers,
        COALESCE(SUM(TotalPurchases), 0) as total_revenue,
        COALESCE(SUM(TotalDues), 0) as total_dues,
        COUNT(CASE WHEN TotalDues > 0 THEN 1 END) as customers_with_dues,
        COUNT(CASE WHEN TotalDues >= 1000000 THEN 1 END) as customers_high_debt,
        AVG(CASE WHEN TotalDues > 0 THEN TotalDues END) as avg_debt
    FROM tblcustomer_master
    WHERE Status = 'active'
";
$statsRes = mysqli_query($con, $statsQuery);
$stats = $statsRes ? mysqli_fetch_assoc($statsRes) : [
    'total_customers' => 0,
    'total_revenue' => 0,
    'total_dues' => 0,
    'customers_with_dues' => 0,
    'customers_high_debt' => 0,
    'avg_debt' => 0
];
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>Répertoire Clients | Système de Gestion d'Inventaire</title>
    <?php include_once('includes/cs.php'); ?>
    <?php include_once('includes/responsive.php'); ?>
    <style>
        .stats-dashboard { 
            display: flex; 
            gap: 15px; 
            margin-bottom: 20px; 
            flex-wrap: wrap; 
        }
        .stat-card { 
            flex: 1; 
            min-width: 200px; 
            background: #fff; 
            border-radius: 10px; 
            padding: 20px; 
            box-shadow: 0 2px 10px rgba(0,0,0,0.08); 
            border-left: 4px solid; 
            transition: transform 0.2s, box-shadow 0.2s; 
        }
        .stat-card:hover { 
            transform: translateY(-3px); 
            box-shadow: 0 4px 20px rgba(0,0,0,0.12); 
        }
        .stat-card.primary { border-left-color: #007bff; }
        .stat-card.success { border-left-color: #28a745; }
        .stat-card.warning { border-left-color: #ffc107; }
        .stat-card.danger { border-left-color: #dc3545; }
        .stat-value { 
            font-size: 32px; 
            font-weight: bold; 
            margin-bottom: 8px; 
            color: #2c3e50; 
        }
        .stat-label { 
            font-size: 13px; 
            color: #7f8c8d; 
            text-transform: uppercase; 
            font-weight: 600; 
            letter-spacing: 0.5px; 
        }
        .stat-icon { 
            float: right; 
            font-size: 28px; 
            opacity: 0.2; 
            margin-top: -10px; 
        }
        
        .filters-section { 
            background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%); 
            padding: 20px; 
            border-radius: 10px; 
            margin-bottom: 25px; 
            box-shadow: 0 2px 10px rgba(0,0,0,0.05); 
        }
        .filter-title { 
            color: #495057; 
            font-weight: 600; 
            margin-bottom: 15px; 
            font-size: 16px; 
        }
        .filter-buttons { 
            display: flex; 
            gap: 8px; 
            flex-wrap: wrap; 
            margin-bottom: 15px; 
        }
        .filter-btn { 
            padding: 8px 16px; 
            border: 2px solid #dee2e6; 
            background: white; 
            color: #6c757d; 
            border-radius: 25px; 
            text-decoration: none; 
            font-size: 13px; 
            font-weight: 500; 
            transition: all 0.2s; 
        }
        .filter-btn:hover { 
            border-color: #007bff; 
            color: #007bff; 
            text-decoration: none; 
            transform: translateY(-1px);
        }
        .filter-btn.active { 
            background: #007bff; 
            border-color: #007bff; 
            color: white; 
        }
        .filter-btn.success { border-color: #28a745; color: #28a745; }
        .filter-btn.success.active { background: #28a745; border-color: #28a745; color: white; }
        .filter-btn.danger { border-color: #dc3545; color: #dc3545; }
        .filter-btn.danger.active { background: #dc3545; border-color: #dc3545; color: white; }
        
        .sort-buttons {
            display: flex;
            gap: 8px;
            margin-bottom: 15px;
            flex-wrap: wrap;
        }
        .sort-btn {
            padding: 6px 12px;
            border: 1px solid #dee2e6;
            background: white;
            color: #6c757d;
            border-radius: 6px;
            text-decoration: none;
            font-size: 12px;
            transition: all 0.2s;
        }
        .sort-btn:hover {
            background: #f8f9fa;
            text-decoration: none;
        }
        .sort-btn.active {
            background: #007bff;
            color: white;
            border-color: #007bff;
        }
        
        .debt-badge { 
            padding: 6px 12px; 
            border-radius: 20px; 
            font-size: 11px; 
            font-weight: 600; 
            text-transform: uppercase; 
            letter-spacing: 0.5px; 
            display: inline-block; 
        }
        .debt-ok { 
            background: linear-gradient(135deg, #d4edda, #c3e6cb); 
            color: #155724; 
            border: 1px solid #c3e6cb; 
        }
        .debt-warning { 
            background: linear-gradient(135deg, #fff3cd, #ffeaa7); 
            color: #856404; 
            border: 1px solid #ffeaa7; 
        }
        .debt-danger { 
            background: linear-gradient(135deg, #f8d7da, #f5c6cb); 
            color: #721c24; 
            border: 1px solid #f5c6cb; 
        }
        
        .modern-table { 
            background: white; 
            border-radius: 10px; 
            overflow: hidden; 
            box-shadow: 0 4px 20px rgba(0,0,0,0.1); 
        }
        .modern-table .widget-title { 
            background: #f8f9fa; 
            color: #495057; 
            padding: 20px; 
            margin: 0; 
            border-bottom: 2px solid #dee2e6;
        }
        .modern-table .widget-title h5 { 
            margin: 0; 
            font-size: 18px; 
            font-weight: 600; 
        }
        .modern-table table { margin: 0; }
        .modern-table thead th { 
            background: #f8f9fa; 
            color: #495057; 
            font-weight: 600; 
            padding: 15px 12px; 
            border-bottom: 2px solid #dee2e6; 
            font-size: 13px; 
            text-transform: uppercase; 
            letter-spacing: 0.5px; 
        }
        .modern-table tbody tr { 
            transition: background-color 0.2s; 
        }
        .modern-table tbody tr:hover { 
            background-color: #f8f9fa; 
        }
        .modern-table tbody td { 
            padding: 15px 12px; 
            vertical-align: middle; 
            border-bottom: 1px solid #f1f3f4; 
        }
        
        .action-buttons { 
            display: flex; 
            gap: 6px; 
            flex-wrap: wrap; 
        }
        .btn-modern { 
            padding: 6px 12px; 
            border-radius: 6px; 
            font-size: 12px; 
            font-weight: 500; 
            border: none; 
            cursor: pointer; 
            transition: all 0.2s; 
            display: inline-flex; 
            align-items: center; 
            gap: 4px; 
            text-decoration: none;
        }
        .btn-modern:hover { 
            transform: translateY(-1px); 
            box-shadow: 0 4px 12px rgba(0,0,0,0.15); 
            text-decoration: none;
        }
        .btn-modern.btn-info { 
            background: linear-gradient(135deg, #17a2b8, #20c997); 
            color: white; 
        }
        .btn-modern.btn-warning { 
            background: linear-gradient(135deg, #ffc107, #fd7e14); 
            color: #212529; 
        }
        .btn-modern.btn-danger { 
            background: linear-gradient(135deg, #dc3545, #e74c3c); 
            color: white; 
        }
        
        .alert-modern { 
            padding: 15px 20px; 
            border-radius: 8px; 
            margin-bottom: 20px; 
            display: flex; 
            align-items: center; 
            gap: 10px; 
            font-weight: 500; 
        }
        .alert-modern.success { 
            background: linear-gradient(135deg, #d4edda, #c3e6cb); 
            color: #155724; 
            border: 1px solid #c3e6cb; 
        }
        .alert-modern.error { 
            background: linear-gradient(135deg, #f8d7da, #f5c6cb); 
            color: #721c24; 
            border: 1px solid #f5c6cb; 
        }
        
        .modern-pagination { 
            display: flex; 
            justify-content: center; 
            align-items: center; 
            gap: 8px; 
            margin-top: 30px; 
        }
        .modern-pagination a { 
            padding: 10px 15px; 
            background: white; 
            color: #6c757d; 
            text-decoration: none; 
            border-radius: 8px; 
            border: 1px solid #dee2e6; 
            font-weight: 500; 
            transition: all 0.2s; 
        }
        .modern-pagination a:hover { 
            background: #007bff; 
            color: white; 
            border-color: #007bff; 
            transform: translateY(-1px); 
        }
        .modern-pagination a.active { 
            background: #007bff; 
            color: white; 
            border-color: #007bff; 
        }
        
        .customer-name {
            font-weight: 600;
            color: #2c3e50;
            font-size: 14px;
        }
        .customer-email {
            color: #7f8c8d;
            font-size: 12px;
            font-style: italic;
        }
        .customer-phone {
            color: #3498db;
            text-decoration: none;
            font-weight: 500;
        }
        .customer-phone:hover {
            color: #2980b9;
            text-decoration: underline;
        }

        /* Boutons d'action en haut */
        .action-buttons-top {
            display: flex;
            gap: 10px;
            margin-bottom: 15px;
            flex-wrap: wrap;
        }
        
        .btn-print {
            background-color: #5bc0de;
            border-color: #46b8da;
            color: white;
            padding: 10px 20px;
            border-radius: 6px;
            font-weight: 500;
            transition: all 0.2s;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            border: 2px solid #46b8da;
        }
        .btn-print:hover {
            background-color: #31b0d5;
            border-color: #269abc;
            color: white;
            text-decoration: none;
            transform: translateY(-1px);
            box-shadow: 0 4px 12px rgba(0,0,0,0.15);
        }
        
        .btn-add-customer {
            background-color: #5cb85c;
            border-color: #4cae4c;
            color: white;
            padding: 10px 20px;
            border-radius: 6px;
            font-weight: 500;
            transition: all 0.2s;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            border: 2px solid #4cae4c;
        }
        .btn-add-customer:hover {
            background-color: #449d44;
            border-color: #398439;
            color: white;
            text-decoration: none;
            transform: translateY(-1px);
            box-shadow: 0 4px 12px rgba(0,0,0,0.15);
        }

        /* Styles pour l'impression */
        .print-header {
            display: none;
        }
        
        .print-table {
            display: none;
        }

        @media print {
            /* Masquer tous les éléments d'interface */
            .no-print,
            header,
            #header,
            nav,
            .navbar,
            .nav,
            #sidebar,
            .sidebar,
            #content-header,
            #breadcrumb,
            .breadcrumb,
            footer,
            #footer,
            .footer,
            .btn,
            .button,
            .action-buttons,
            .action-buttons-top,
            .alert,
            .alert-modern,
            .stats-dashboard,
            .filters-section,
            .modern-pagination,
            input,
            select,
            textarea,
            .form-control,
            .filter-buttons,
            .sort-buttons {
                display: none !important;
                visibility: hidden !important;
            }

            /* Masquer le tableau avec pagination */
            .screen-table {
                display: none !important;
            }

            /* Afficher le tableau d'impression */
            .print-table {
                display: block !important;
            }

            /* Styles pour la page d'impression */
            body {
                margin: 0 !important;
                padding: 15px !important;
                background: white !important;
                color: black !important;
                font-family: Arial, sans-serif !important;
                font-size: 12px !important;
                line-height: 1.3 !important;
            }

            #content {
                margin: 0 !important;
                padding: 0 !important;
                width: 100% !important;
                max-width: none !important;
            }

            .container-fluid {
                margin: 0 !important;
                padding: 0 !important;
                width: 100% !important;
            }

            /* En-tête d'impression */
            .print-header {
                display: block !important;
                text-align: center !important;
                margin-bottom: 20px !important;
                border-bottom: 2px solid #000 !important;
                padding-bottom: 10px !important;
            }

            .print-header h1 {
                font-size: 18px !important;
                margin: 0 0 10px 0 !important;
                font-weight: bold !important;
                color: black !important;
            }

            .print-header p {
                font-size: 12px !important;
                margin: 0 !important;
                color: black !important;
            }

            /* Styles du tableau pour l'impression */
            .print-table table {
                width: 100% !important;
                font-size: 9px !important;
                border-collapse: collapse !important;
                margin: 0 !important;
                background: white !important;
            }

            .print-table th,
            .print-table td {
                border: 1px solid #000 !important;
                padding: 4px 6px !important;
                text-align: left !important;
                vertical-align: top !important;
                background: white !important;
                color: black !important;
                font-size: 9px !important;
                line-height: 1.2 !important;
            }

            .print-table th {
                background: #f0f0f0 !important;
                font-weight: bold !important;
                text-align: center !important;
            }

            /* Éviter les coupures de page */
            .print-table tr {
                page-break-inside: avoid !important;
            }

            /* Forcer les couleurs en noir */
            .debt-badge,
            .customer-name,
            .customer-email,
            .customer-phone {
                color: black !important;
            }
        }
        
        @media (max-width: 768px) {
            .stats-dashboard { flex-direction: column; }
            .filter-buttons { flex-direction: column; }
            .action-buttons { flex-direction: column; }
            .action-buttons-top { flex-direction: column; }
        }
        
        .fade-in { 
            animation: fadeIn 0.5s ease-in; 
        }
        @keyframes fadeIn { 
            from { opacity: 0; transform: translateY(20px); } 
            to { opacity: 1; transform: translateY(0); } 
        }
    </style>
</head>
<body>
    <?php include_once('includes/header.php'); ?>
    <?php include_once('includes/sidebar.php'); ?>
    
    <div id="content">
        <div id="content-header" class="no-print">
            <div id="breadcrumb">
                <a href="dashboard.php" class="tip-bottom">
                    <i class="icon-home"></i> Accueil
                </a>
                <a href="manage_customers.php" class="current">
                    <i class="icon-group"></i> Répertoire Clients
                </a>
            </div>
            <h1><i class="icon-group"></i> Répertoire des Clients</h1>
        </div>

        <!-- En-tête pour l'impression -->
        <div class="print-header">
            <h1>RÉPERTOIRE DES CLIENTS</h1>
            <p>Date d'impression : <?= date('d/m/Y H:i') ?></p>
            <p>Total clients : <?php echo $totalRecords; ?></p>
        </div>
        
        <div class="container-fluid">
            <!-- Messages de confirmation/erreur -->
            <?php if (isset($message)): ?>
            <div class="alert-modern <?php echo $messageType; ?> fade-in">
                <i class="icon-<?php echo $messageType == 'success' ? 'ok' : 'warning-sign'; ?>"></i>
                <?php echo $message; ?>
            </div>
            <?php endif; ?>

            <!-- Boutons d'action en haut -->
            <div class="row-fluid no-print">
                <div class="span12">
                    <div class="action-buttons-top">
                        <button onclick="window.print()" class="btn btn-print">
                            <i class="icon-print"></i> Imprimer le répertoire
                        </button>
                        <a href="add_customer_master.php" class="btn-add-customer">
                            <i class="icon-plus-sign"></i> Ajouter un nouveau client
                        </a>
                    </div>
                </div>
            </div>

            <!-- Tableau de bord des statistiques -->
            <div class="stats-dashboard fade-in">
                <div class="stat-card primary">
                    <div class="stat-value"><?php echo number_format($stats['total_customers']); ?></div>
                    <div class="stat-label">Total Clients</div>
                    <i class="icon-group stat-icon"></i>
                </div>
                <div class="stat-card success">
                    <div class="stat-value"><?php echo number_format($stats['total_revenue'] / 1000000, 1); ?>M</div>
                    <div class="stat-label">Chiffre d'Affaires (GNF)</div>
                    <i class="icon-money stat-icon"></i>
                </div>
                <div class="stat-card warning">
                    <div class="stat-value"><?php echo number_format($stats['total_dues'] / 1000000, 1); ?>M</div>
                    <div class="stat-label">Créances Totales (GNF)</div>
                    <i class="icon-time stat-icon"></i>
                </div>
                <div class="stat-card danger">
                    <div class="stat-value"><?php echo number_format($stats['customers_with_dues']); ?></div>
                    <div class="stat-label">Clients avec Créances</div>
                    <i class="icon-warning-sign stat-icon"></i>
                </div>
            </div>

            <!-- Section de filtres et recherche -->
            <div class="filters-section fade-in">
                <!-- Tri -->
                <div class="filter-title">
                    <i class="icon-sort"></i> Trier par
                </div>
                <div class="sort-buttons">
                    <a href="?<?php echo http_build_query(array_merge($_GET, ['sort' => 'alpha', 'page' => 1])); ?>" 
                       class="sort-btn <?php echo $sortOrder == 'alpha' ? 'active' : ''; ?>">
                        <i class="icon-sort-by-alphabet"></i> A → Z
                    </a>
                    <a href="?<?php echo http_build_query(array_merge($_GET, ['sort' => 'recent', 'page' => 1])); ?>" 
                       class="sort-btn <?php echo $sortOrder == 'recent' ? 'active' : ''; ?>">
                        <i class="icon-time"></i> Plus récents
                    </a>
                    <a href="?<?php echo http_build_query(array_merge($_GET, ['sort' => 'debt', 'page' => 1])); ?>" 
                       class="sort-btn <?php echo $sortOrder == 'debt' ? 'active' : ''; ?>">
                        <i class="icon-arrow-down"></i> Créances (décroissant)
                    </a>
                </div>

                <!-- Filtres par créances -->
                <div class="filter-title">
                    <i class="icon-filter"></i> Filtrer par créances
                </div>
                <div class="filter-buttons">
                    <a href="?<?php echo http_build_query(array_merge($_GET, ['debt_filter' => '', 'page' => 1])); ?>" 
                       class="filter-btn <?php echo empty($debtFilter) ? 'active' : ''; ?>">
                        <i class="icon-th-list"></i> Tous (<?php echo number_format($stats['total_customers']); ?>)
                    </a>
                    <a href="?<?php echo http_build_query(array_merge($_GET, ['debt_filter' => 'no_debt', 'page' => 1])); ?>" 
                       class="filter-btn success <?php echo $debtFilter == 'no_debt' ? 'active' : ''; ?>">
                        <i class="icon-ok"></i> Sans Créances (<?php echo number_format($stats['total_customers'] - $stats['customers_with_dues']); ?>)
                    </a>
                    <a href="?<?php echo http_build_query(array_merge($_GET, ['debt_filter' => 'has_debt', 'page' => 1])); ?>" 
                       class="filter-btn danger <?php echo $debtFilter == 'has_debt' ? 'active' : ''; ?>">
                        <i class="icon-warning-sign"></i> Avec Créances (<?php echo number_format($stats['customers_with_dues']); ?>)
                    </a>
                    <a href="?<?php echo http_build_query(array_merge($_GET, ['debt_filter' => 'high_debt', 'page' => 1])); ?>" 
                       class="filter-btn danger <?php echo $debtFilter == 'high_debt' ? 'active' : ''; ?>">
                        <i class="icon-fire"></i> Créances Élevées (<?php echo number_format($stats['customers_high_debt']); ?>)
                    </a>
                </div>

                <!-- Barre de recherche -->
                <form method="get" class="form-inline" style="margin-top: 15px;">
                    <div class="row-fluid">
                        <div class="span8">
                            <div class="input-append" style="width: 100%;">
                                <input type="text" name="search" value="<?php echo htmlspecialchars($searchTerm); ?>" 
                                       placeholder="🔍 Rechercher par nom, téléphone ou email..." 
                                       class="span11" style="width: 85%;">
                                <button type="submit" class="btn btn-primary">
                                    <i class="icon-search"></i> Rechercher
                                </button>
                            </div>
                        </div>
                        <div class="span4">
                            <?php if (!empty($debtFilter)): ?>
                                <input type="hidden" name="debt_filter" value="<?php echo htmlspecialchars($debtFilter); ?>">
                            <?php endif; ?>
                            <?php if (!empty($sortOrder) && $sortOrder != 'alpha'): ?>
                                <input type="hidden" name="sort" value="<?php echo htmlspecialchars($sortOrder); ?>">
                            <?php endif; ?>
                            <?php if (!empty($searchTerm) || !empty($debtFilter)): ?>
                            <a href="manage_customers.php" class="btn btn-warning">
                                <i class="icon-remove"></i> Réinitialiser
                            </a>
                            <?php endif; ?>
                        </div>
                    </div>
                </form>
            </div>

            <!-- Liste des clients (écran avec pagination) -->
            <div class="modern-table fade-in screen-table">
                <div class="widget-title">
                    <h5>
                        <i class="icon-list"></i> 
                        Liste des Clients (<?php echo $totalRecords; ?> résultat<?php echo $totalRecords > 1 ? 's' : ''; ?>)
                    </h5>
                </div>
                <div class="widget-content nopadding">
                    <table class="table table-striped table-bordered">
                        <thead>
                            <tr>
                                <th width="5%">#</th>
                                <th width="20%">Client</th>
                                <th width="15%">Contact</th>
                                <th width="12%">Total Achats</th>
                                <th width="12%">Créances</th>
                                <th width="10%">Statut</th>
                                <th width="12%">Dernière Vente</th>
                                <th width="8%">Factures</th>
                                <th width="15%">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php 
                            if ($customersResult && mysqli_num_rows($customersResult) > 0) {
                                mysqli_data_seek($customersResult, 0); // Réinitialiser le pointeur
                                $i = $offset + 1;
                                while ($customer = mysqli_fetch_assoc($customersResult)) {
                                    $lastPurchase = $customer['LastPurchaseDate'] ? 
                                        date('d/m/Y', strtotime($customer['LastPurchaseDate'])) : 
                                        '<span class="text-muted">Jamais</span>';
                                    
                                    $totalDues = floatval($customer['TotalDues']);
                                    $totalPurchases = floatval($customer['TotalPurchases']);
                                    
                                    // Déterminer le statut de la créance
                                    $debtStatus = '';
                                    $debtClass = '';
                                    
                                    if ($totalDues == 0) {
                                        $debtStatus = 'À jour';
                                        $debtClass = 'debt-ok';
                                    } elseif ($totalDues >= 1000000) {
                                        $debtStatus = 'Créance élevée';
                                        $debtClass = 'debt-danger';
                                    } else {
                                        $debtStatus = 'En cours';
                                        $debtClass = 'debt-warning';
                                    }
                                    ?>
                                    <tr>
                                        <td><strong><?php echo $i++; ?></strong></td>
                                        <td>
                                            <div class="customer-name">
                                                <?php echo htmlspecialchars($customer['CustomerName']); ?>
                                            </div>
                                            <?php if ($customer['CustomerEmail']): ?>
                                            <div class="customer-email">
                                                <?php echo htmlspecialchars($customer['CustomerEmail']); ?>
                                            </div>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <a href="tel:<?php echo htmlspecialchars($customer['CustomerContact']); ?>" 
                                               class="customer-phone">
                                                <i class="icon-phone"></i> 
                                                <?php echo htmlspecialchars($customer['CustomerContact']); ?>
                                            </a>
                                        </td>
                                        <td>
                                            <strong style="color: #28a745;">
                                                <?php echo number_format($totalPurchases, 0, ',', ' '); ?> GNF
                                            </strong>
                                        </td>
                                        <td>
                                            <strong style="color: <?php echo $totalDues > 0 ? '#dc3545' : '#28a745'; ?>;">
                                                <?php echo number_format($totalDues, 0, ',', ' '); ?> GNF
                                            </strong>
                                        </td>
                                        <td>
                                            <span class="debt-badge <?php echo $debtClass; ?>">
                                                <?php echo $debtStatus; ?>
                                            </span>
                                        </td>
                                        <td>
                                            <?php echo $lastPurchase; ?>
                                        </td>
                                        <td class="text-center">
                                            <strong><?php echo intval($customer['TotalInvoices']); ?></strong>
                                        </td>
                                        <td>
                                            <div class="action-buttons">
                                                <a href="customer_details.php?id=<?php echo intval($customer['id']); ?>" 
                                                   class="btn-modern btn-info" 
                                                   title="Voir détails">
                                                    <i class="icon-eye-open"></i>
                                                </a>
                                                <a href="edit_customer_master.php?id=<?php echo intval($customer['id']); ?>" 
                                                   class="btn-modern btn-warning" 
                                                   title="Modifier">
                                                    <i class="icon-edit"></i>
                                                </a>
                                                <?php if (intval($customer['TotalInvoices']) == 0): ?>
                                                <a href="manage_customers.php?delete_id=<?php echo intval($customer['id']); ?>" 
                                                   onclick="return confirm('⚠️ Êtes-vous sûr de vouloir supprimer ce client ?\n\nClient: <?php echo addslashes($customer['CustomerName']); ?>')" 
                                                   class="btn-modern btn-danger" 
                                                   title="Supprimer">
                                                    <i class="icon-trash"></i>
                                                </a>
                                                <?php else: ?>
                                                <span class="btn-modern btn-danger" 
                                                      style="opacity: 0.5; cursor: not-allowed;" 
                                                      title="Impossible de supprimer (factures existantes)">
                                                    <i class="icon-lock"></i>
                                                </span>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                    </tr>
                                    <?php
                                }
                            } else {
                                ?>
                                <tr>
                                    <td colspan="9" class="text-center" style="color: #6c757d; padding: 40px;">
                                        <i class="icon-info-sign" style="font-size: 48px; margin-bottom: 15px; opacity: 0.5;"></i>
                                        <br>
                                        <strong style="font-size: 16px;">
                                            <?php 
                                            if (!empty($searchTerm)) {
                                                echo 'Aucun client trouvé pour "' . htmlspecialchars($searchTerm) . '"';
                                            } else {
                                                echo 'Aucun client enregistré';
                                            }
                                            ?>
                                        </strong>
                                        <br><br>
                                        <?php if (empty($searchTerm)): ?>
                                        <a href="add_customer_master.php" class="btn btn-primary">
                                            <i class="icon-plus"></i> Ajouter votre premier client
                                        </a>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                                <?php
                            }
                            ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Tableau pour l'impression (tous les clients) -->
            <div class="print-table">
                <table>
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Nom du Client</th>
                            <th>Téléphone</th>
                            <th>Email</th>
                            <th>Total Achats (GNF)</th>
                            <th>Créances (GNF)</th>
                            <th>Statut</th>
                            <th>Factures</th>
                            <th>Dernière Vente</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php 
                        if ($allCustomersResult && mysqli_num_rows($allCustomersResult) > 0) {
                            $i = 1;
                            while ($customer = mysqli_fetch_assoc($allCustomersResult)) {
                                $lastPurchase = $customer['LastPurchaseDate'] ? 
                                    date('d/m/Y', strtotime($customer['LastPurchaseDate'])) : 
                                    'Jamais';
                                
                                $totalDues = floatval($customer['TotalDues']);
                                $totalPurchases = floatval($customer['TotalPurchases']);
                                
                                // Déterminer le statut de la créance
                                if ($totalDues == 0) {
                                    $debtStatus = 'À jour';
                                } elseif ($totalDues >= 1000000) {
                                    $debtStatus = 'Créance élevée';
                                } else {
                                    $debtStatus = 'En cours';
                                }
                                ?>
                                <tr>
                                    <td><?php echo $i++; ?></td>
                                    <td><?php echo htmlspecialchars($customer['CustomerName']); ?></td>
                                    <td><?php echo htmlspecialchars($customer['CustomerContact']); ?></td>
                                    <td><?php echo htmlspecialchars($customer['CustomerEmail']); ?></td>
                                    <td><?php echo number_format($totalPurchases, 0, ',', ' '); ?></td>
                                    <td><?php echo number_format($totalDues, 0, ',', ' '); ?></td>
                                    <td><?php echo $debtStatus; ?></td>
                                    <td><?php echo intval($customer['TotalInvoices']); ?></td>
                                    <td><?php echo $lastPurchase; ?></td>
                                </tr>
                                <?php
                            }
                        }
                        ?>
                    </tbody>
                </table>
            </div>

            <!-- Pagination moderne -->
            <?php if ($totalPages > 1): ?>
            <div class="modern-pagination fade-in">
                <?php if ($page > 1): ?>
                    <a href="?<?php echo http_build_query(array_merge($_GET, ['page' => 1])); ?>">
                        <i class="icon-fast-backward"></i>
                    </a>
                    <a href="?<?php echo http_build_query(array_merge($_GET, ['page' => $page-1])); ?>">
                        <i class="icon-chevron-left"></i> Précédent
                    </a>
                <?php endif; ?>
                
                <?php
                $start = max(1, $page - 2);
                $end = min($totalPages, $page + 2);
                
                for ($i = $start; $i <= $end; $i++): ?>
                    <a href="?<?php echo http_build_query(array_merge($_GET, ['page' => $i])); ?>" 
                       class="<?php echo $i == $page ? 'active' : ''; ?>">
                        <?php echo $i; ?>
                    </a>
                <?php endfor; ?>
                
                <?php if ($page < $totalPages): ?>
                    <a href="?<?php echo http_build_query(array_merge($_GET, ['page' => $page+1])); ?>">
                        Suivant <i class="icon-chevron-right"></i>
                    </a>
                    <a href="?<?php echo http_build_query(array_merge($_GET, ['page' => $totalPages])); ?>">
                        <i class="icon-fast-forward"></i>
                    </a>
                <?php endif; ?>
                
                <span style="margin-left: 15px; color: #6c757d; font-size: 13px;">
                    Page <?php echo $page; ?> sur <?php echo $totalPages; ?>
                </span>
            </div>
            <?php endif; ?>

            <?php include_once('includes/footer.php'); ?>
        </div>
    </div>
    
    <script src="js/jquery.min.js"></script>
    <script src="js/bootstrap.min.js"></script>
    <script src="js/matrix.js"></script>
    
    <script>
    $(document).ready(function() {
        // Effet hover sur les cartes statistiques
        $('.stat-card').hover(
            function() { 
                $(this).css('transform', 'translateY(-5px) scale(1.02)'); 
            },
            function() { 
                $(this).css('transform', 'translateY(0) scale(1)'); 
            }
        );
        
        // Animation au chargement
        $('.fade-in').each(function(index) {
            $(this).css({
                'animation-delay': (index * 0.1) + 's'
            });
        });
        
        // Confirmation de suppression améliorée
        $('a[onclick^="return confirm"]').on('click', function(e) {
            e.preventDefault();
            const href = $(this).attr('href');
            const customerName = $(this).closest('tr').find('.customer-name').text().trim();
            
            if (confirm('⚠️ ATTENTION !\n\nVoulez-vous vraiment supprimer ce client ?\n\n' +
                       '👤 Client: ' + customerName + '\n\n' +
                       'Cette action est irréversible.')) {
                window.location.href = href;
            }
        });
        
        // Message de confirmation auto-disparaissant
        setTimeout(function() {
            $('.alert-modern').fadeOut('slow');
        }, 5000);
    });
    </script>
</body>
</html>