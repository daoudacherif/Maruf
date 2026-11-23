<?php
// includes/permissions.php
if (!function_exists('canAccess')) {
  function canAccess(mysqli $con, int $userId, string $file): bool {
    // 1) ID de page
    $stmt = $con->prepare("SELECT id FROM tbl_pages WHERE file = ?");
    $stmt->bind_param("s", $file);
    $stmt->execute();
    $res = $stmt->get_result();
    if (!$res || $res->num_rows === 0) {
      // Page non enregistrée => autorisée (ne pas casser l'existant)
      return true;
    }
    $pageId = (int)$res->fetch_assoc()['id'];

    // 2) Règle définie ?
    $stmt2 = $con->prepare("SELECT allowed FROM tbl_user_page_access WHERE user_id=? AND page_id=?");
    $stmt2->bind_param("ii", $userId, $pageId);
    $stmt2->execute();
    $res2 = $stmt2->get_result();
    if ($res2 && $res2->num_rows > 0) {
      return (int)$res2->fetch_assoc()['allowed'] === 1;
    }

    // 3) Pas de règle -> autorisé par défaut
    return true;
  }
}

if (!function_exists('anyVisible')) {
  function anyVisible(mysqli $con, int $userId, array $files): bool {
    foreach ($files as $f) {
      if (canAccess($con, $userId, $f)) return true;
    }
    return false;
  }
}
