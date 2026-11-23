<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
session_start();

include('includes/dbconnection.php');

// Vérifier l'authentification
if (strlen($_SESSION['imsaid']) == 0) {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Non autorisé']);
    exit;
}

// Lire les données POST
$input = json_decode(file_get_contents('php://input'), true);
$proformaId = isset($input['proforma_id']) ? intval($input['proforma_id']) : 0;

if ($proformaId <= 0) {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'ID proforma invalide']);
    exit;
}

// Vérifier que la proforma existe
$pfQuery = mysqli_query($con, "SELECT * FROM tbl_proformas WHERE id='$proformaId'");
if (!$pfQuery || mysqli_num_rows($pfQuery) === 0) {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Proforma introuvable']);
    exit;
}

// Vérifier si un lien de signature existe déjà
$existingQuery = mysqli_query($con, "SELECT * FROM tbl_proforma_signatures 
                                     WHERE proforma_id='$proformaId' 
                                     AND signed_at IS NULL 
                                     ORDER BY created_at DESC LIMIT 1");

if ($existingQuery && mysqli_num_rows($existingQuery) > 0) {
    // Réutiliser le token existant
    $existing = mysqli_fetch_assoc($existingQuery);
    $token = $existing['token'];
} else {
    // Générer un nouveau token unique
    $token = bin2hex(random_bytes(32));
    
    // Insérer dans la table
    $insertQuery = mysqli_query($con, "INSERT INTO tbl_proforma_signatures (proforma_id, token) 
                                       VALUES ('$proformaId', '$token')");
    
    if (!$insertQuery) {
        header('Content-Type: application/json');
        echo json_encode([
            'success' => false, 
            'message' => 'Erreur lors de la création du lien: ' . mysqli_error($con)
        ]);
        exit;
    }
}

// Générer l'URL complète
$protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host = $_SERVER['HTTP_HOST'];
$signatureUrl = $protocol . '://' . $host . '/admin/signer_proforma.php?token=' . $token;

header('Content-Type: application/json');
echo json_encode([
    'success' => true,
    'signature_url' => $signatureUrl,
    'token' => $token
]);
?>