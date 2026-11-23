<?php
// proforma_search.php — Recherche produits pour la page proforma
// Même pattern que geproductdata.php
include('includes/dbconnection.php');

header('Content-Type: application/json; charset=utf-8');

$term = isset($_POST['q']) ? trim($_POST['q']) : '';

if (strlen($term) < 1) {
    echo json_encode([]);
    exit;
}

$term = $con->real_escape_string($term);

$sql = "SELECT p.ID, p.ProductName, p.Price, p.Stock, p.ModelNumber, c.CategoryName
        FROM tblproducts p
        LEFT JOIN tblcategory c ON c.ID = p.CatID
        WHERE (p.ProductName LIKE '%$term%' OR p.ModelNumber LIKE '%$term%')
          AND p.Status = 1
        ORDER BY p.ProductName
        LIMIT 20";

$result = $con->query($sql);
$out = [];
if ($result && $result->num_rows > 0) {
    while ($row = $result->fetch_assoc()) {
        $out[] = $row;
    }
}

$con->close();
echo json_encode($out);