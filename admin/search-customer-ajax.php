<?php
session_start();
error_reporting(0);
include('includes/dbconnection.php');

// Vérifier la session admin
if (strlen($_SESSION['imsaid'] == 0)) {
    echo json_encode([]);
    exit;
}

// Récupérer le terme de recherche
$term = isset($_GET['term']) ? mysqli_real_escape_string($con, $_GET['term']) : '';

if (strlen($term) < 2) {
    echo json_encode([]);
    exit;
}

// Rechercher les clients correspondants
$sql = "SELECT DISTINCT 
            CustomerName, 
            MobileNumber, 
            BillingNumber,
            ID
        FROM tblcustomer 
        WHERE CustomerName LIKE '%$term%' 
           OR MobileNumber LIKE '%$term%' 
           OR BillingNumber LIKE '%$term%'
        ORDER BY CustomerName ASC
        LIMIT 15";

$result = mysqli_query($con, $sql);
$suggestions = array();

if ($result && mysqli_num_rows($result) > 0) {
    while ($row = mysqli_fetch_assoc($result)) {
        $suggestions[] = array(
            'label' => $row['CustomerName'] . ' - ' . $row['MobileNumber'] . ' (Facture: ' . $row['BillingNumber'] . ')',
            'value' => $row['CustomerName'],
            'billingNumber' => $row['BillingNumber'],
            'mobileNumber' => $row['MobileNumber'],
            'id' => $row['ID']
        );
    }
}

header('Content-Type: application/json');
echo json_encode($suggestions);
?>