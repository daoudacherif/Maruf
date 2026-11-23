<?php
// includes/sidebar.php
if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once __DIR__.'/dbconnection.php';
require_once __DIR__.'/permissions.php';

// Récup user connecté
$adminid = $_SESSION['imsaid'] ?? 0;
$username = '';
if ($adminid) {
  $stmtU = $con->prepare("SELECT UserName FROM tbladmin WHERE ID=?");
  $stmtU->bind_param("i", $adminid);
  $stmtU->execute();
  $resU = $stmtU->get_result();
  if ($resU && $resU->num_rows) {
    $username = $resU->fetch_assoc()['UserName'];
  }
}

$current = basename($_SERVER['PHP_SELF']);
?>
<div id="sidebar">
  <ul>
    <?php if (canAccess($con, $adminid, 'dashboard.php')): ?>
    <li class="<?php echo $current==='dashboard.php'?'active':''; ?>">
      <a href="dashboard.php"><i class="icon icon-home"></i> <span>Tableau de bord</span></a>
    </li>
    <?php endif; ?>

    <!-- Catégories -->
    <?php if (anyVisible($con, $adminid, ['add-category.php','manage-category.php'])): ?>
    <li class="submenu">
      <a href="#"><i class="icon icon-th-list"></i> <span>Catégories</span></a>
      <ul>
        <?php if (canAccess($con, $adminid, 'add-category.php')): ?>
          <li><a href="add-category.php">Ajouter une catégorie</a></li>
        <?php endif; ?>
        <?php if (canAccess($con, $adminid, 'manage-category.php')): ?>
          <li><a href="manage-category.php">Gérer les catégories</a></li>
        <?php endif; ?>
      </ul>
    </li>
    <?php endif; ?>

    <!-- Articles -->
    <?php if (anyVisible($con, $adminid, ['add-product.php','manage-product.php','inventory.php'])): ?>
    <li class="submenu">
      <a href="#"><i class="icon icon-info-sign"></i> <span>Articles</span></a>
      <ul>
        <?php if (canAccess($con, $adminid, 'add-product.php')): ?>
          <li><a href="add-product.php">Ajouter un Article</a></li>
        <?php endif; ?>
        <?php if (canAccess($con, $adminid, 'manage-product.php')): ?>
          <li><a href="manage-product.php">Gérer les Articles</a></li>
        <?php endif; ?>
        <?php if (canAccess($con, $adminid, 'inventory.php')): ?>
          <li><a href="inventory.php">Inventaire</a></li>
        <?php endif; ?>
      </ul>
    </li>
    <?php endif; ?>

    <!-- Ventes -->
    <?php if (anyVisible($con, $adminid, ['cart.php','quick_sales.php','dettecart.php','return.php','transact.php','admin_invoices.php'])): ?>
    <li class="submenu">
      <a href="#"><i class="icon-shopping-cart"></i> <span>Ventes</span></a>
      <ul>
        <?php if (canAccess($con, $adminid, 'cart.php')): ?>
          <li><a href="cart.php">Comptant</a></li>
        <?php endif; ?>
        <?php if (canAccess($con, $adminid, 'quick_sales.php')): ?>
          <li><a href="quick_sales.php">Vente rapide</a></li>
        <?php endif; ?>
        <?php if (canAccess($con, $adminid, 'dettecart.php')): ?>
          <li><a href="dettecart.php">Terme</a></li>
        <?php endif; ?>
        <?php if (canAccess($con, $adminid, 'return.php')): ?>
          <li><a href="return.php">Retour</a></li>
        <?php endif; ?>
        <?php if (canAccess($con, $adminid, 'transact.php')): ?>
          <li><a href="transact.php">Transactions</a></li>
        <?php endif; ?>
        <?php if (canAccess($con, $adminid, 'factures.php')): ?>
          <li><a href="factures.php">c'est ici on supprime madame rougui</a></li>
        <?php endif; ?>
        <?php if ($username != 'saler' && canAccess($con, $adminid, 'admin_invoices.php')): ?>
          <li><a href="admin_invoices.php">Gestion utilisateur</a></li>
        <?php endif; ?>
      </ul>
    </li>
    <?php endif; ?>

    <!-- Recherche -->
    <?php if (anyVisible($con, $adminid, ['search.php','invoice-search.php'])): ?>
    <li class="submenu">
      <a href="#"><i class="icon-search"></i> <span>Recherche</span></a>
      <ul>
        <?php if (canAccess($con, $adminid, 'search.php')): ?>
          <li><a href="search.php">Rechercher</a></li>
        <?php endif; ?>
        <?php if (canAccess($con, $adminid, 'invoice-search.php')): ?>
          <li><a href="invoice-search.php">Factures</a></li>
        <?php endif; ?>
      </ul>
    </li>
    <?php endif; ?>

    <!-- Fournisseurs -->
    <?php if (anyVisible($con, $adminid, ['arrival.php','supplier.php','supplier-payments.php'])): ?>
    <li class="submenu">
      <a href="#"><i class="icon-group"></i> <span>Fournisseurs</span></a>
      <ul>
        <?php if (canAccess($con, $adminid, 'arrival.php')): ?>
          <li><a href="arrival.php">Arrivage</a></li>
        <?php endif; ?>
        <?php if (canAccess($con, $adminid, 'supplier.php')): ?>
          <li><a href="supplier.php">Liste des fournisseurs</a></li>
        <?php endif; ?>
        <?php if (canAccess($con, $adminid, 'supplier-payments.php')): ?>
          <li><a href="supplier-payments.php">Paiements</a></li>
        <?php endif; ?>
      </ul>
    </li>
    <?php endif; ?>

    <!-- Clients -->
    <?php if (anyVisible($con, $adminid, ['client-account.php','customer-details.php','manage_customers.php','recouvrement.php','employee-salary.php'])): ?>
    <li class="submenu">
      <a href="#"><i class="icon-group"></i> <span>Clients</span></a>
      <ul>
        <?php if (canAccess($con, $adminid, 'client-account.php')): ?>
          <li><a href="client-account.php">Compte client</a></li>
        <?php endif; ?>
        <?php if (canAccess($con, $adminid, 'advance-management.php')): ?>
          <li><a href="advance-management.php"> Avance client </a></li>
        <?php endif; ?>
        <?php if (canAccess($con, $adminid, 'customer-details.php')): ?>
          <li><a href="customer-details.php">Détails client</a></li>
        <?php endif; ?>
        <?php if (canAccess($con, $adminid, 'manage_customers.php')): ?>
          <li><a href="manage_customers.php">Gestion des clients</a></li>
        <?php endif; ?>
        <?php if (canAccess($con, $adminid, 'recouvrement.php')): ?>
          <li><a href="recouvrement.php">Recouvrement</a></li>
        <?php endif; ?>
        <?php if (canAccess($con, $adminid, 'employee-salary.php')): ?>
          <li><a href="employee-salary.php">Employés</a></li>
        <?php endif; ?>
      </ul>
    </li>
    <?php endif; ?>

    <!-- Rapports -->
    <?php if (anyVisible($con, $adminid, ['stock-report.php','sales-report.php','daily-report.php','depense.php','manage_bankaccounts.php'])): ?>
    <li class="submenu">
      <a href="#"><i class="icon icon-th-list"></i> <span>Rapports</span></a>
      <ul>
        <?php if (canAccess($con, $adminid, 'stock-report.php')): ?>
          <li><a href="stock-report.php">Stock</a></li>
        <?php endif; ?>
        <?php if (canAccess($con, $adminid, 'sales-report.php')): ?>
          <li><a href="sales-report.php">Ventes</a></li>
        <?php endif; ?>
        <?php if (canAccess($con, $adminid, 'daily-report.php')): ?>
          <li><a href="daily-report.php">Journalier</a></li>
        <?php endif; ?>
        <?php if (canAccess($con, $adminid, 'depense.php')): ?>
          <li><a href="depense.php">Dépenses</a></li>
        <?php endif; ?>
        <?php if (canAccess($con, $adminid, 'manage_bankaccounts.php')): ?>
          <li><a href="manage_bankaccounts.php">Compte bancaire</a></li>
        <?php endif; ?>
      </ul>
    </li>
    <?php endif; ?>
  </ul>
</div>
