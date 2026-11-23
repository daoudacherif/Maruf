<?php
session_start();
error_reporting(0);
include('includes/dbconnection.php');
if (strlen($_SESSION['imsaid']==0)) {
  header('location:logout.php');
  exit();
} else {

  // Activer/Désactiver/Supprimer
  if(isset($_GET['action']) && isset($_GET['id'])) {
    $id = intval($_GET['id']);

    if($_GET['action'] == 'activate') {
      $stmt = $con->prepare("UPDATE tbladmin SET Status=1 WHERE ID=?");
      $stmt->bind_param("i", $id);
      if($stmt->execute()) {
        echo "<script>alert('Utilisateur activé avec succès.');</script>";
        echo "<script>window.location.href='profile.php'</script>";
        exit();
      }
    }

    if($_GET['action'] == 'deactivate') {
      $stmt = $con->prepare("UPDATE tbladmin SET Status=0 WHERE ID=?");
      $stmt->bind_param("i", $id);
      if($stmt->execute()) {
        echo "<script>alert('Utilisateur désactivé avec succès.');</script>";
        echo "<script>window.location.href='profile.php'</script>";
        exit();
      }
    }

    if($_GET['action'] == 'delete') {
      $stmt = $con->prepare("DELETE FROM tbladmin WHERE ID=?");
      $stmt->bind_param("i", $id);
      if($stmt->execute()) {
        echo "<script>alert('Utilisateur supprimé avec succès.');</script>";
        echo "<script>window.location.href='profile.php'</script>";
        exit();
      }
    }
  }

  // Création utilisateur (restreint à username = 'saler')
  if(isset($_POST['createUser'])) {
    $adminid = $_SESSION['imsaid'];
    $username = $_POST['username'];

    if($username == 'saler') {
      $adminname = $_POST['adminname'];
      $password = password_hash($_POST['password'], PASSWORD_DEFAULT);
      $mobileno = $_POST['mobileno'];
      $email = $_POST['email'];
      $regdate = date('Y-m-d H:i:s');
      $status = 1;

      $stmt = $con->prepare("SELECT ID FROM tbladmin WHERE Email=?");
      $stmt->bind_param("s", $email);
      $stmt->execute();
      $result = $stmt->get_result();

      if($result->num_rows > 0) {
        echo '<script>alert("Cette adresse e-mail est déjà utilisée. Veuillez en utiliser une autre.")</script>';
      } else {
        $stmt = $con->prepare("INSERT INTO tbladmin(AdminName, UserName, MobileNumber, Email, Password, AdminRegdate, Status)
                               VALUES(?, ?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("ssssssi", $adminname, $username, $mobileno, $email, $password, $regdate, $status);
        if($stmt->execute()) {
          echo '<script>alert("Nouvel utilisateur saler créé avec succès.")</script>';
        } else {
          echo '<script>alert("Échec de la création. Veuillez réessayer.")</script>';
        }
      }
    } else {
      echo '<script>alert("Vous ne pouvez créer que des utilisateurs avec le nom d\'utilisateur \"saler\".")</script>';
    }
  }

  // === SAUVEGARDE DES AUTORISATIONS ===
  if (isset($_POST['savePermissions']) && isset($_POST['user_id'])) {
    $userId = (int)$_POST['user_id'];
    $selected = isset($_POST['pages']) ? array_map('intval', $_POST['pages']) : [];

    $con->begin_transaction();
    try {
      // Récup toutes les pages
      $all = $con->query("SELECT id FROM tbl_pages");
      $stmtUp = $con->prepare("
        INSERT INTO tbl_user_page_access (user_id, page_id, allowed)
        VALUES (?, ?, ?)
        ON DUPLICATE KEY UPDATE allowed=VALUES(allowed)
      ");
      while ($p = $all->fetch_assoc()) {
        $pid = (int)$p['id'];
        $allowed = in_array($pid, $selected, true) ? 1 : 0;
        $stmtUp->bind_param("iii", $userId, $pid, $allowed);
        $stmtUp->execute();
      }
      $con->commit();
      echo "<script>alert('Autorisations mises à jour');</script>";
      echo "<script>window.location.href='profile.php?permissions=1&id={$userId}'</script>";
      exit();
    } catch (Exception $e) {
      $con->rollback();
      echo "<script>alert(\"Erreur lors de l'enregistrement des autorisations\");</script>";
    }
  }
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<title>Système de gestion des stocks || Gestion des utilisateurs</title>
<?php include_once('includes/cs.php');?>
<?php include_once('includes/responsive.php'); ?>
<?php include_once('includes/header.php');?>
<?php include_once('includes/sidebar.php');?>
</head>
<body>
<div id="content">
<div id="content-header">
  <div id="breadcrumb"> <a href="dashboard.php" title="Aller à l'accueil" class="tip-bottom"><i class="icon-home"></i> Accueil</a> <a href="manage-users.php" class="tip-bottom">Gestion des utilisateurs</a></div>
  <h1>Gestion des utilisateurs</h1>
</div>
<div class="container-fluid">
  <hr>
  <div class="row-fluid">
    <div class="span12">

      <!-- Création d'utilisateur -->
      <div class="widget-box">
        <div class="widget-title"> <span class="icon"> <i class="icon-align-justify"></i> </span>
          <h5>Créer un nouvel utilisateur</h5>
        </div>
        <div class="widget-content nopadding">
          <form method="post" class="form-horizontal">
            <div class="control-group">
              <label class="control-label">Nom d'administrateur :</label>
              <div class="controls">
                <input type="text" class="span11" name="adminname" id="adminname" required='true' />
              </div>
            </div>

            <!-- username = saler (imposé) -->
            <input type="hidden" name="username" value="saler">

            <div class="control-group">
              <label class="control-label">Mot de passe :</label>
              <div class="controls">
                <input type="password" class="span11" name="password" id="password" required='true' />
              </div>
            </div>
            <div class="control-group">
              <label class="control-label">Numéro de contact :</label>
              <div class="controls">
                <input type="text" class="span11" name="mobileno" id="mobileno" required='true' maxlength='10' pattern='[0-9]+' />
              </div>
            </div>
            <div class="control-group">
              <label class="control-label">Adresse e-mail :</label>
              <div class="controls">
                <input type="email" class="span11" name="email" id="email" required='true' />
              </div>
            </div>
            <div class="form-actions">
              <button type="submit" class="btn btn-success" name="createUser">Créer utilisateur</button>
            </div>
          </form>
        </div>
      </div>

      <!-- Édition des autorisations (affiché si ?permissions=1&id=...) -->
      <?php if (isset($_GET['permissions']) && isset($_GET['id'])):
        $uid = (int)$_GET['id'];

        // Récup info user
        $stmtU = $con->prepare("SELECT AdminName, UserName, Email FROM tbladmin WHERE ID=?");
        $stmtU->bind_param("i", $uid);
        $stmtU->execute();
        $userRes = $stmtU->get_result();
        $userData = $userRes->fetch_assoc();

        // Pages + état (autorisé par défaut si pas de règle)
        $pagesRes = $con->query("
          SELECT p.id, p.file, p.label, p.section,
                 COALESCE(upa.allowed, 1) AS allowed_default_one
          FROM tbl_pages p
          LEFT JOIN tbl_user_page_access upa
                 ON upa.page_id = p.id AND upa.user_id = {$uid}
          ORDER BY COALESCE(p.section,''), p.label
        ");
      ?>
      <div class="widget-box">
        <div class="widget-title"> <span class="icon"><i class="icon-lock"></i></span>
          <h5>Autorisations de menu — <?php echo htmlspecialchars($userData['AdminName']); ?> (<?php echo htmlspecialchars($userData['UserName']); ?>)</h5>
        </div>
        <div class="widget-content nopadding">
          <form method="post" class="form-horizontal" style="padding:15px;">
            <input type="hidden" name="user_id" value="<?php echo $uid; ?>" />
            <?php
              $currentSection = null;
              while ($p = $pagesRes->fetch_assoc()):
                if ($currentSection !== $p['section']) {
                  if ($currentSection !== null) echo "</div>"; // fermer groupe précédent
                  $currentSection = $p['section'];
                  echo '<div class="controls" style="margin:15px 0;"><h4 style="margin-bottom:10px;">'.htmlspecialchars($currentSection ?: 'Autres').'</h4>';
                }
            ?>
              <label class="checkbox">
                <input type="checkbox" name="pages[]" value="<?php echo (int)$p['id']; ?>"
                       <?php echo ((int)$p['allowed_default_one'] === 1 ? 'checked' : ''); ?>>
                <?php echo htmlspecialchars($p['label']); ?> <small class="muted">(<?php echo htmlspecialchars($p['file']); ?>)</small>
              </label>
            <?php endwhile; if ($currentSection !== null) echo "</div>"; ?>

            <div class="form-actions">
              <button type="submit" class="btn btn-success" name="savePermissions">Enregistrer</button>
              <a href="profile.php" class="btn btn-default">Retour</a>
            </div>
          </form>
        </div>
      </div>
      <?php endif; ?>

      <!-- Liste des utilisateurs -->
      <div class="widget-box">
        <div class="widget-title"> <span class="icon"><i class="icon-th"></i></span>
          <h5>Liste des utilisateurs</h5>
        </div>
        <div class="widget-content nopadding">
          <table class="table table-bordered data-table">
            <thead>
              <tr>
                <th>#</th>
                <th>Nom</th>
                <th>Nom d'utilisateur</th>
                <th>Contact</th>
                <th>Email</th>
                <th>Date d'inscription</th>
                <th>Statut</th>
                <th>Action</th>
              </tr>
            </thead>
            <tbody>
              <?php
              $stmt = $con->prepare("SELECT * FROM tbladmin ORDER BY AdminRegdate DESC");
              $stmt->execute();
              $result = $stmt->get_result();
              $cnt=1;
              while ($row = $result->fetch_assoc()) {
              ?>
              <tr class="gradeX">
                <td><?php echo $cnt; ?></td>
                <td><?php echo htmlspecialchars($row['AdminName']); ?></td>
                <td><?php echo htmlspecialchars($row['UserName']); ?></td>
                <td><?php echo htmlspecialchars($row['MobileNumber']); ?></td>
                <td><?php echo htmlspecialchars($row['Email']); ?></td>
                <td><?php echo htmlspecialchars($row['AdminRegdate']); ?></td>
                <td>
                  <?php 
                  if($row['Status'] == 1) {
                    echo '<span class="label label-success">Actif</span>';
                  } else {
                    echo '<span class="label label-important">Inactif</span>';
                  }
                  ?>
                </td>
                <td class="center">
                  <?php if($row['Status'] == 1) { ?>
                    <a href="profile.php?action=deactivate&id=<?php echo $row['ID']; ?>" class="btn btn-warning btn-mini" onclick="return confirm('Êtes-vous sûr de vouloir désactiver cet utilisateur?')">Désactiver</a>
                  <?php } else { ?>
                    <a href="profile.php?action=activate&id=<?php echo $row['ID']; ?>" class="btn btn-success btn-mini" onclick="return confirm('Êtes-vous sûr de vouloir activer cet utilisateur?')">Activer</a>
                  <?php } ?>
                  <a href="profile.php?action=delete&id=<?php echo $row['ID']; ?>" class="btn btn-danger btn-mini" onclick="return confirm('Êtes-vous sûr de vouloir supprimer cet utilisateur? Cette action est irréversible.')">Supprimer</a>

                  <!-- Nouveau : Configurer accès -->
                  <a href="profile.php?permissions=1&id=<?php echo $row['ID']; ?>" class="btn btn-primary btn-mini">
                    Configurer accès
                  </a>
                </td>
              </tr>
              <?php $cnt++; } ?>
            </tbody>
          </table>
        </div>
      </div>

    </div>
  </div>
</div>
</div>
<?php include_once('includes/footer.php');?>
<?php include_once('includes/js.php');?>
</body>
</html>
<?php } ?>
