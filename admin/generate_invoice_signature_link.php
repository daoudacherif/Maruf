<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
session_start();

include('includes/dbconnection.php');

if (strlen($_SESSION['imsaid']) == 0) {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Non autorisé']);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true);
$billingNumber = isset($input['billing_number']) ? mysqli_real_escape_string($con, $input['billing_number']) : '';

if (empty($billingNumber)) {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Numéro de facture invalide']);
    exit;
}

// Vérifier que la facture existe
$invoiceQuery = mysqli_query($con, "SELECT * FROM tblcustomer WHERE BillingNumber='$billingNumber'");
if (!$invoiceQuery || mysqli_num_rows($invoiceQuery) === 0) {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Facture introuvable']);
    exit;
}

// Vérifier si un lien existe déjà
$existingQuery = mysqli_query($con, "SELECT * FROM tbl_invoice_signatures 
                                     WHERE billing_number='$billingNumber' 
                                     AND signed_at IS NULL 
                                     ORDER BY created_at DESC LIMIT 1");

if ($existingQuery && mysqli_num_rows($existingQuery) > 0) {
    $existing = mysqli_fetch_assoc($existingQuery);
    $token = $existing['token'];
} else {
    $token = bin2hex(random_bytes(32));
    
    $insertQuery = mysqli_query($con, "INSERT INTO tbl_invoice_signatures (billing_number, token) 
                                       VALUES ('$billingNumber', '$token')");
    
    if (!$insertQuery) {
        header('Content-Type: application/json');
        echo json_encode([
            'success' => false, 
            'message' => 'Erreur lors de la création du lien: ' . mysqli_error($con)
        ]);
        exit;
    }
}

$protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host = $_SERVER['HTTP_HOST'];
$signatureUrl = $protocol . '://' . $host . '/admin/signer_invoice.php?token=' . $token;

header('Content-Type: application/json');
echo json_encode([
    'success' => true,
    'signature_url' => $signatureUrl,
    'token' => $token
]);
?>