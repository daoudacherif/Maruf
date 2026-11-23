<?php
session_start();
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-cache, must-revalidate');
header('Expires: Mon, 26 Jul 1997 05:00:00 GMT');

include('includes/dbconnection.php');

// Fonction pour retourner JSON
function jsonResponse($ok, $msg, $value = null) {
    echo json_encode(['ok' => $ok, 'msg' => $msg, 'value' => $value], JSON_UNESCAPED_UNICODE);
    exit;
}

// Vérifier session admin
if (empty($_SESSION['imsaid'])) {
    jsonResponse(false, 'Session expirée. Veuillez vous reconnecter.');
}

// Vérifier que c'est bien POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(false, 'Méthode non autorisée');
}

// Vérifier CSRF token
if (empty($_POST['csrf']) || $_POST['csrf'] !== $_SESSION['csrf_token']) {
    jsonResponse(false, 'Token de sécurité invalide');
}

// Vérifier action
if (empty($_POST['action']) || $_POST['action'] !== 'inline_update') {
    jsonResponse(false, 'Action invalide');
}

// Récupérer les paramètres
$id    = isset($_POST['id']) ? intval($_POST['id']) : 0;
$field = isset($_POST['field']) ? trim($_POST['field']) : '';
$value = isset($_POST['value']) ? trim($_POST['value']) : '';

if ($id <= 0) {
    jsonResponse(false, 'ID produit invalide');
}

// Valider le champ et la valeur
switch ($field) {
    case 'Stock':
        if (!ctype_digit($value)) {
            jsonResponse(false, 'Le stock doit être un nombre entier positif');
        }
        $value = intval($value);
        break;
        
    case 'Price':
        $value = str_replace(',', '.', $value);
        if (!is_numeric($value) || floatval($value) < 0) {
            jsonResponse(false, 'Le prix doit être un nombre positif valide');
        }
        $value = floatval($value);
        break;
        
    default:
        jsonResponse(false, 'Champ non autorisé');
}

// Vérifier que le produit existe
$checkQuery = "SELECT ID FROM tblproducts WHERE ID = ?";
if ($stmt = mysqli_prepare($con, $checkQuery)) {
    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);
    mysqli_stmt_store_result($stmt);
    
    if (mysqli_stmt_num_rows($stmt) === 0) {
        mysqli_stmt_close($stmt);
        jsonResponse(false, 'Produit introuvable');
    }
    mysqli_stmt_close($stmt);
} else {
    jsonResponse(false, 'Erreur de vérification: ' . mysqli_error($con));
}

// Mettre à jour selon le type de champ
if ($field === 'Stock') {
    // Pour le stock, on utilise INT
    $updateQuery = "UPDATE tblproducts SET Stock = ? WHERE ID = ?";
    if ($stmt = mysqli_prepare($con, $updateQuery)) {
        mysqli_stmt_bind_param($stmt, 'ii', $value, $id);
        
        if (mysqli_stmt_execute($stmt)) {
            mysqli_stmt_close($stmt);
            jsonResponse(true, 'Stock mis à jour avec succès', $value);
        } else {
            $error = mysqli_error($con);
            mysqli_stmt_close($stmt);
            jsonResponse(false, 'Erreur de mise à jour: ' . $error);
        }
    } else {
        jsonResponse(false, 'Erreur de préparation: ' . mysqli_error($con));
    }
} elseif ($field === 'Price') {
    // Pour le prix, on utilise DECIMAL - noter que votre table utilise DECIMAL(10,0)
    $updateQuery = "UPDATE tblproducts SET Price = ? WHERE ID = ?";
    if ($stmt = mysqli_prepare($con, $updateQuery)) {
        mysqli_stmt_bind_param($stmt, 'di', $value, $id);
        
        if (mysqli_stmt_execute($stmt)) {
            mysqli_stmt_close($stmt);
            $returnValue = number_format($value, 2, '.', '');
            jsonResponse(true, 'Prix mis à jour avec succès', $returnValue);
        } else {
            $error = mysqli_error($con);
            mysqli_stmt_close($stmt);
            jsonResponse(false, 'Erreur de mise à jour: ' . $error);
        }
    } else {
        jsonResponse(false, 'Erreur de préparation: ' . mysqli_error($con));
    }
}
?>