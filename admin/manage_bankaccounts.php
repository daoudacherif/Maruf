<?php
// manage_bankaccounts.php (avec Réactiver en POST + CSRF)
session_start();
require_once 'includes/dbconnection.php';

if (empty($_SESSION['imsaid'])) {
    header('Location: logout.php');
    exit;
}

/* ==== Debug propre (enlever si besoin en prod) ==== */
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
try { mysqli_set_charset($con, 'utf8mb4'); } catch (Throwable $e) {}

/* ================== CSRF ================== */
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
function e($v){ return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function postv($k,$d=''){ return isset($_POST[$k]) ? trim($_POST[$k]) : $d; }
function check_csrf(){
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        throw new RuntimeException('Token CSRF invalide.');
    }
}

/* =============== VALIDATION ============== */
function validate_bank_payload($p,&$err){
    if ($p['bank_name']==='')      $err[]="Nom de la banque requis.";
    if ($p['account_number']==='') $err[]="Numéro de compte requis.";
    if ($p['account_holder']==='') $err[]="Titulaire requis.";
    foreach (['bank_name','account_number','account_holder','branch'] as $k){
        if (isset($p[$k]) && mb_strlen($p[$k])>255) $err[]="« ".str_replace('_',' ',$k)." » dépasse 255 caractères.";
    }
}

$successMsg = $errorMsg = null;

/* ================== ACTIONS ================== */
try {
    // AJOUT
    if (isset($_POST['add_bank_account'])) {
        check_csrf();
        $p = [
            'bank_name'      => postv('bank_name'),
            'account_number' => postv('account_number'),
            'account_holder' => postv('account_holder'),
            'branch'         => postv('branch'),
        ];
        $err = [];
        validate_bank_payload($p,$err);

        // anti-duplication
        $st = mysqli_prepare($con, "SELECT 1 FROM tblbankaccounts WHERE BankName=? AND AccountNumber=? LIMIT 1");
        mysqli_stmt_bind_param($st, "ss", $p['bank_name'], $p['account_number']);
        mysqli_stmt_execute($st);
        mysqli_stmt_store_result($st);
        if (mysqli_stmt_num_rows($st) > 0) $err[]="Ce compte existe déjà (même banque et numéro).";
        mysqli_stmt_close($st);

        if ($err) throw new RuntimeException(implode(' ', $err));

        $st = mysqli_prepare(
            $con,
            "INSERT INTO tblbankaccounts(BankName,AccountNumber,AccountHolder,Branch,CurrentBalance,Status)
             VALUES(?,?,?,?,0.00,'active')"
        );
        mysqli_stmt_bind_param($st, "ssss", $p['bank_name'],$p['account_number'],$p['account_holder'],$p['branch']);
        mysqli_stmt_execute($st);
        mysqli_stmt_close($st);
        $successMsg = "Compte bancaire ajouté avec succès.";
    }

    // MISE À JOUR (modal)
    if (isset($_POST['update_bank_account'])) {
        check_csrf();
        $id = (int)($_POST['account_id'] ?? 0);
        $p = [
            'bank_name'      => postv('bank_name'),
            'account_number' => postv('account_number'),
            'account_holder' => postv('account_holder'),
            'branch'         => postv('branch'),
            'status'         => (in_array($_POST['status'] ?? 'active', ['active','inactive'], true) ? $_POST['status'] : 'active'),
        ];
        $err = [];
        if ($id<=0) $err[]="ID de compte invalide.";
        validate_bank_payload($p,$err);

        // duplication sur un autre ID
        $st = mysqli_prepare($con, "SELECT 1 FROM tblbankaccounts WHERE BankName=? AND AccountNumber=? AND ID<>? LIMIT 1");
        mysqli_stmt_bind_param($st, "ssi", $p['bank_name'], $p['account_number'], $id);
        mysqli_stmt_execute($st);
        mysqli_stmt_store_result($st);
        if (mysqli_stmt_num_rows($st) > 0) $err[]="Un autre compte possède ce numéro dans cette banque.";
        mysqli_stmt_close($st);

        if ($err) throw new RuntimeException(implode(' ', $err));

        $st = mysqli_prepare($con,
            "UPDATE tblbankaccounts
             SET BankName=?, AccountNumber=?, AccountHolder=?, Branch=?, Status=?
             WHERE ID=?"
        );
        mysqli_stmt_bind_param($st, "sssssi",
            $p['bank_name'],$p['account_number'],$p['account_holder'],$p['branch'],$p['status'],$id
        );
        mysqli_stmt_execute($st);
        $affected = mysqli_stmt_affected_rows($st);
        mysqli_stmt_close($st);

        $successMsg = ($affected>0) ? "Compte bancaire mis à jour avec succès."
                                    : "Aucune modification effectuée (données identiques ?).";
    }

    // ARCHIVER (soft delete) en POST
    if (isset($_POST['archive_bank_account'])) {
        check_csrf();
        $id = (int)($_POST['account_id'] ?? 0);
        $st = mysqli_prepare($con, "UPDATE tblbankaccounts SET Status='inactive' WHERE ID=?");
        mysqli_stmt_bind_param($st, "i", $id);
        mysqli_stmt_execute($st);
        $affected = mysqli_stmt_affected_rows($st);
        mysqli_stmt_close($st);
        $successMsg = $affected>0 ? "Compte archivé (inactif)." : "Aucune modification (déjà inactif ?).";
    }

    // RÉACTIVER (désarchiver) en POST
    if (isset($_POST['unarchive_bank_account'])) {
        check_csrf();
        $id = (int)($_POST['account_id'] ?? 0);
        $st = mysqli_prepare($con, "UPDATE tblbankaccounts SET Status='active' WHERE ID=?");
        mysqli_stmt_bind_param($st, "i", $id);
        mysqli_stmt_execute($st);
        $affected = mysqli_stmt_affected_rows($st);
        mysqli_stmt_close($st);
        $successMsg = $affected>0 ? "Compte réactivé (actif)." : "Aucune modification (déjà actif ?).";
    }

    // SUPPRESSION DÉFINITIVE en POST (optionnel)
    if (isset($_POST['delete_bank_account'])) {
        check_csrf();
        $id = (int)($_POST['account_id'] ?? 0);
        $st = mysqli_prepare($con, "DELETE FROM tblbankaccounts WHERE ID=?");
        mysqli_stmt_bind_param($st, "i", $id);
        mysqli_stmt_execute($st);
        $affected = mysqli_stmt_affected_rows($st);
        mysqli_stmt_close($st);
        $successMsg = $affected>0 ? "Compte supprimé définitivement." : "Aucune ligne supprimée (ID introuvable ?).";
    }

} catch (Throwable $th) {
    $errorMsg = $th->getMessage();
}

/* ================== LISTING ================== */
// Recherche
$q = trim($_GET['q'] ?? '');
$where = "1";
$params = []; $types = "";
if ($q !== '') {
    $where = "(BankName LIKE CONCAT('%',?,'%') OR AccountNumber LIKE CONCAT('%',?,'%') OR AccountHolder LIKE CONCAT('%',?,'%'))";
    $params = [$q,$q,$q]; $types = "sss";
}

// Tri
$sortable = ['BankName','AccountNumber','AccountHolder','Branch','CurrentBalance','Status','CreatedDate'];
$sort = $_GET['sort'] ?? 'BankName';
$dir  = (($_GET['dir'] ?? 'asc') === 'desc') ? 'DESC' : 'ASC';
if (!in_array($sort, $sortable, true)) $sort = 'BankName';

// Pagination
$perPage = 10;
$page = max(1, (int)($_GET['page'] ?? 1));
$offset = ($page - 1) * $perPage;

// Total rows
$sqlCount = "SELECT COUNT(*) FROM tblbankaccounts WHERE $where";
$st = mysqli_prepare($con, $sqlCount);
if ($types) { mysqli_stmt_bind_param($st, $types, ...$params); }
mysqli_stmt_execute($st);
mysqli_stmt_bind_result($st, $totalRows);
mysqli_stmt_fetch($st);
mysqli_stmt_close($st);
$totalPages = max(1, (int)ceil($totalRows / $perPage));

// Sélection paginée (sans get_result)
$sql = "SELECT ID,BankName,AccountNumber,AccountHolder,Branch,CurrentBalance,Status,CreatedDate
        FROM tblbankaccounts
        WHERE $where
        ORDER BY $sort $dir
        LIMIT ? OFFSET ?";
$st = mysqli_prepare($con, $sql);
if ($types) {
    $types2 = $types . "ii";
    $params2 = array_merge($params, [$perPage, $offset]);
    mysqli_stmt_bind_param($st, $types2, ...$params2);
} else {
    mysqli_stmt_bind_param($st, "ii", $perPage, $offset);
}
mysqli_stmt_execute($st);
mysqli_stmt_store_result($st);
mysqli_stmt_bind_result($st, $r_id,$r_bank,$r_acc,$r_holder,$r_branch,$r_bal,$r_status,$r_created);

$rows = [];
while (mysqli_stmt_fetch($st)) {
    $rows[] = [
        'ID'             => $r_id,
        'BankName'       => $r_bank,
        'AccountNumber'  => $r_acc,
        'AccountHolder'  => $r_holder,
        'Branch'         => $r_branch,
        'CurrentBalance' => $r_bal,
        'Status'         => $r_status,
        'CreatedDate'    => $r_created,
    ];
}
mysqli_stmt_free_result($st);
mysqli_stmt_close($st);

// Totaux rapides
$totals = ['active'=>0,'inactive'=>0,'sum'=>0.00];
try {
  $sumRes = mysqli_query($con, "SELECT 
    SUM(CurrentBalance) AS sumBal,
    SUM(CASE WHEN Status='active' THEN 1 ELSE 0 END) AS nbAct,
    SUM(CASE WHEN Status='inactive' THEN 1 ELSE 0 END) AS nbInact
  FROM tblbankaccounts");
  if ($sumRow = $sumRes ? mysqli_fetch_assoc($sumRes) : null) {
      $totals['sum'] = (float)($sumRow['sumBal'] ?? 0);
      $totals['active'] = (int)($sumRow['nbAct'] ?? 0);
      $totals['inactive'] = (int)($sumRow['nbInact'] ?? 0);
  }
} catch (Throwable $e) {}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <title>Gestion des Comptes Bancaires</title>
    <?php include_once 'includes/cs.php'; ?>
    <style>
        :root{ --primary:#E43636; --bg:#F6EFD2; --muted:#E2DDB4; --ink:#000; }
        .header-accent{border-left:6px solid var(--primary); padding-left:10px;}
        .bank-form-container,.bank-list-container{
          background:#fff;border:1px solid #eee;border-radius:14px;padding:18px;box-shadow:0 4px 16px rgba(0,0,0,.05)
        }
        .metrics{display:flex;gap:12px;flex-wrap:wrap;margin:0 0 14px}
        .metric{flex:1;min-width:200px;background:var(--bg);border:1px solid var(--muted);border-radius:12px;padding:12px}
        .metric h3{margin:0;font-size:14px;color:#333}
        .metric .val{font-size:20px;font-weight:700}
        .toolbar{display:flex;gap:10px;align-items:center;justify-content:space-between;margin:10px 0 14px}
        .toolbar .search{display:flex;gap:8px}
        .badge{display:inline-block;padding:2px 8px;border-radius:999px;font-size:12px}
        .badge-active{background:#eaf7ef;color:#1e7e34;border:1px solid #c3e6cb}
        .badge-inactive{background:#fdecea;color:#b02a37;border:1px solid #f5c2c7}
        .bank-table{width:100%;border-collapse:collapse}
        .bank-table th,.bank-table td{padding:10px 12px;border-bottom:1px solid #f0f0f0}
        .bank-table th{background:#fafafa}
        .actions .btn-mini{margin-right:6px}
        .btn-primary{background:var(--primary);border-color:var(--primary)}
        .page-link{padding:6px 10px;border:1px solid #ddd;border-radius:8px;margin:0 3px;display:inline-block}
        .page-link.active{background:var(--primary);color:#fff;border-color:var(--primary)}
        .required{color:var(--primary)}
        .alert-message{padding:10px 15px;margin-bottom:20px;border-radius:4px;font-weight:700}
        .alert-success{background:#d4edda;border:1px solid #c3e6cb;color:#155724}
        .alert-error{background:#f8d7da;border:1px solid #f5c6cb;color:#721c24}
        form.inline{display:inline}
    </style>
</head>
<body>
<?php include_once 'includes/header.php'; ?>
<?php include_once 'includes/sidebar.php'; ?>

<div id="content">
  <div id="content-header">
    <div id="breadcrumb">
      <a href="dashboard.php" class="tip-bottom"><i class="icon-home"></i> Accueil</a>
      <a href="#" class="current">Comptes bancaires</a>
    </div>
    <h1 class="header-accent">Gestion des Comptes Bancaires</h1>
  </div>

  <div class="container-fluid">
    <?php if ($successMsg): ?>
      <div class="alert-message alert-success"><i class="icon-ok"></i> <?= e($successMsg) ?></div>
    <?php endif; ?>
    <?php if ($errorMsg): ?>
      <div class="alert-message alert-error"><i class="icon-warning-sign"></i> <?= e($errorMsg) ?></div>
    <?php endif; ?>

    <!-- METRICS -->
    <div class="metrics">
      <div class="metric"><h3>Comptes actifs</h3><div class="val"><?= (int)$totals['active'] ?></div></div>
      <div class="metric"><h3>Comptes inactifs</h3><div class="val"><?= (int)$totals['inactive'] ?></div></div>
      <div class="metric"><h3>Solde cumulé (GNF)</h3><div class="val"><?= number_format($totals['sum'], 2, '.', ' ') ?></div></div>
    </div>

    <!-- FORM AJOUT -->
    <div class="bank-form-container">
      <div class="widget-box">
        <div class="widget-title"><h5><i class="icon-plus"></i> Ajouter un nouveau compte</h5></div>
        <div class="widget-content">
          <form method="post" class="form-horizontal" autocomplete="off">
            <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
            <div class="control-group">
              <label class="control-label">Nom de la Banque <span class="required">*</span></label>
              <div class="controls"><input type="text" name="bank_name" required class="span8" maxlength="255"></div>
            </div>
            <div class="control-group">
              <label class="control-label">Numéro de Compte <span class="required">*</span></label>
              <div class="controls"><input type="text" name="account_number" required class="span8" maxlength="255"></div>
            </div>
            <div class="control-group">
              <label class="control-label">Titulaire <span class="required">*</span></label>
              <div class="controls"><input type="text" name="account_holder" required class="span8" maxlength="255"></div>
            </div>
            <div class="control-group">
              <label class="control-label">Agence</label>
              <div class="controls"><input type="text" name="branch" class="span8" maxlength="255"></div>
            </div>
            <div class="form-actions">
              <button type="submit" name="add_bank_account" class="btn btn-success"><i class="icon-save"></i> Ajouter</button>
              <button type="reset" class="btn"><i class="icon-refresh"></i> Réinitialiser</button>
            </div>
          </form>
        </div>
      </div>
    </div>

    <!-- LISTE -->
    <div class="bank-list-container">
      <div class="widget-box">
        <div class="widget-title"><h5><i class="icon-list"></i> Liste des comptes</h5></div>
        <div class="widget-content">
          <div class="toolbar">
            <form method="get" class="search">
              <input type="text" name="q" class="span6" placeholder="Rechercher banque / N° compte / titulaire" value="<?= e($q) ?>">
              <button class="btn"><i class="icon-search"></i> Rechercher</button>
            </form>
            <div>
              <a href="?sort=BankName&dir=<?= strtolower($dir)==='asc'?'desc':'asc' ?>&q=<?= urlencode($q) ?>" class="page-link">Trier: Banque</a>
              <a href="?sort=CurrentBalance&dir=<?= strtolower($dir)==='asc'?'desc':'asc' ?>&q=<?= urlencode($q) ?>" class="page-link">Solde</a>
              <a href="?sort=Status&dir=<?= strtolower($dir)==='asc'?'desc':'asc' ?>&q=<?= urlencode($q) ?>" class="page-link">Statut</a>
            </div>
          </div>

          <?php if (count($rows) > 0): ?>
          <table class="bank-table">
            <thead>
              <tr>
                <th>Banque</th>
                <th>Numéro</th>
                <th>Titulaire</th>
                <th>Agence</th>
                <th>Solde (GNF)</th>
                <th>Créé le</th>
                <th>Statut</th>
                <th>Actions</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($rows as $account): ?>
              <tr>
                <td><?= e($account['BankName']) ?></td>
                <td><?= e($account['AccountNumber']) ?></td>
                <td><?= e($account['AccountHolder']) ?></td>
                <td><?= e($account['Branch'] ?? '-') ?></td>
                <td><?= number_format((float)$account['CurrentBalance'], 2, '.', ' ') ?></td>
                <td><?= e(date('d/m/Y', strtotime($account['CreatedDate']))) ?></td>
                <td>
                  <?php if ($account['Status'] === 'active'): ?>
                    <span class="badge badge-active">Actif</span>
                  <?php else: ?>
                    <span class="badge badge-inactive">Inactif</span>
                  <?php endif; ?>
                </td>
                <td class="actions">
                  <a href="#editModal<?= (int)$account['ID'] ?>" data-toggle="modal" class="btn btn-info btn-mini">
                    <i class="icon-edit"></i> Modifier
                  </a>

                  <?php if ($account['Status'] === 'active'): ?>
                    <!-- ARCHIVER -->
                    <form method="post" class="inline" onsubmit="return confirm('Archiver ce compte ?');">
                      <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
                      <input type="hidden" name="account_id" value="<?= (int)$account['ID'] ?>">
                      <button type="submit" name="archive_bank_account" class="btn btn-warning btn-mini">
                        <i class="icon-folder-close"></i> Archiver
                      </button>
                    </form>
                  <?php else: ?>
                    <!-- RÉACTIVER -->
                    <form method="post" class="inline" onsubmit="return confirm('Réactiver ce compte ?');">
                      <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
                      <input type="hidden" name="account_id" value="<?= (int)$account['ID'] ?>">
                      <button type="submit" name="unarchive_bank_account" class="btn btn-success btn-mini">
                        <i class="icon-ok"></i> Réactiver
                      </button>
                    </form>
                  <?php endif; ?>

                  <!-- SUPPRIMER -->
                  <form method="post" class="inline" onsubmit="return confirm('Supprimer définitivement ? Action irréversible.');">
                    <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
                    <input type="hidden" name="account_id" value="<?= (int)$account['ID'] ?>">
                    <button type="submit" name="delete_bank_account" class="btn btn-danger btn-mini">
                      <i class="icon-trash"></i> Supprimer
                    </button>
                  </form>
                </td>
              </tr>

              <!-- MODAL EDIT -->
              <div id="editModal<?= (int)$account['ID'] ?>" class="modal hide">
                <div class="modal-header" style="background:#E43636;color:#fff;border-radius:5px 5px 0 0">
                  <button data-dismiss="modal" class="close">×</button>
                  <h3>Modifier le compte</h3>
                </div>
                <form method="post">
                  <div class="modal-body">
                    <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
                    <input type="hidden" name="account_id" value="<?= (int)$account['ID'] ?>">
                    <div class="control-group">
                      <label class="control-label">Banque <span class="required">*</span></label>
                      <div class="controls"><input type="text" name="bank_name" value="<?= e($account['BankName']) ?>" required maxlength="255"></div>
                    </div>
                    <div class="control-group">
                      <label class="control-label">Numéro <span class="required">*</span></label>
                      <div class="controls"><input type="text" name="account_number" value="<?= e($account['AccountNumber']) ?>" required maxlength="255"></div>
                    </div>
                    <div class="control-group">
                      <label class="control-label">Titulaire <span class="required">*</span></label>
                      <div class="controls"><input type="text" name="account_holder" value="<?= e($account['AccountHolder']) ?>" required maxlength="255"></div>
                    </div>
                    <div class="control-group">
                      <label class="control-label">Agence</label>
                      <div class="controls"><input type="text" name="branch" value="<?= e($account['Branch']) ?>" maxlength="255"></div>
                    </div>
                    <div class="control-group">
                      <label class="control-label">Statut</label>
                      <div class="controls">
                        <select name="status">
                          <option value="active"  <?= $account['Status']==='active'?'selected':''; ?>>Actif</option>
                          <option value="inactive"<?= $account['Status']==='inactive'?'selected':''; ?>>Inactif</option>
                        </select>
                      </div>
                    </div>
                  </div>
                  <div class="modal-footer">
                    <button type="submit" name="update_bank_account" class="btn btn-primary"><i class="icon-save"></i> Enregistrer</button>
                    <a data-dismiss="modal" class="btn"><i class="icon-remove"></i> Annuler</a>
                  </div>
                </form>
              </div>
              <?php endforeach; ?>
            </tbody>
          </table>

          <!-- PAGINATION -->
          <div style="margin-top:10px">
            <?php for ($p=1; $p<=$totalPages; $p++): ?>
              <a class="page-link <?= $p===$page?'active':'' ?>" href="?page=<?= $p ?>&q=<?= urlencode($q) ?>&sort=<?= urlencode($sort) ?>&dir=<?= urlencode(strtolower($dir)) ?>"><?= $p ?></a>
            <?php endfor; ?>
          </div>

          <?php else: ?>
            <div class="alert alert-info"><strong>Aucun compte trouvé.</strong> Ajoute ton premier compte bancaire.</div>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </div>
</div>

<?php include_once 'includes/footer.php'; ?>
<script>
document.addEventListener('DOMContentLoaded', function() {
  <?php if (isset($_POST['update_bank_account']) && isset($errorMsg) && isset($_POST['account_id'])): ?>
    setTimeout(function(){
      $('#editModal<?= (int)$_POST['account_id'] ?>').modal('show');
    }, 300);
  <?php endif; ?>
});
</script>
</body>
</html>
