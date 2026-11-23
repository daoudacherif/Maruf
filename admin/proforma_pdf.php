<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
session_start();

include('includes/dbconnection.php');

if (strlen($_SESSION['imsaid']) == 0) {
    die(json_encode(['success' => false, 'message' => 'Session expirée']));
}

$proformaId = isset($_GET['id']) ? intval($_GET['id']) : 0;

if ($proformaId <= 0) {
    die(json_encode(['success' => false, 'message' => 'ID invalide']));
}

// Récupérer les détails
$pfQuery = mysqli_query($con, "SELECT p.*, a.AdminName 
                                FROM tbl_proformas p
                                LEFT JOIN tbladmin a ON a.ID = p.created_by
                                WHERE p.id = '$proformaId'");

if (!$pfQuery || mysqli_num_rows($pfQuery) === 0) {
    die(json_encode(['success' => false, 'message' => 'Proforma introuvable']));
}

$proforma = mysqli_fetch_assoc($pfQuery);

// Vérifier si la proforma a été signée
$signQuery = mysqli_query($con, "SELECT * FROM tbl_proforma_signatures 
                                 WHERE proforma_id='$proformaId' AND signed_at IS NOT NULL 
                                 ORDER BY signed_at DESC LIMIT 1");
$signature = mysqli_num_rows($signQuery) > 0 ? mysqli_fetch_assoc($signQuery) : null;

// Récupérer les articles
$itemsQuery = mysqli_query($con, "SELECT * FROM tbl_proforma_items WHERE proforma_id = '$proformaId'");
$items = [];
while ($row = mysqli_fetch_assoc($itemsQuery)) {
    $items[] = $row;
}

$formattedDate = date("d/m/Y", strtotime($proforma['proforma_date']));
$formattedExpiry = date("d/m/Y", strtotime($proforma['expiry_date']));
$discount = floatval($proforma['discount']);
$netAmount = floatval($proforma['net_amount']);

// Créer le contenu HTML du PDF
ob_start();
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <style>
        body { font-family: Arial, sans-serif; margin: 20px; }
        .header { text-align: center; border-bottom: 2px solid #333; padding-bottom: 15px; margin-bottom: 20px; }
        .header h1 { margin: 0; font-size: 20px; }
        .header p { margin: 5px 0; font-size: 12px; }
        .proforma-title { color: #f39c12; font-size: 18px; font-weight: bold; margin: 20px 0; }
        table { width: 100%; border-collapse: collapse; margin: 20px 0; font-size: 12px; }
        table, th, td { border: 1px solid #333; }
        th, td { padding: 8px; text-align: left; }
        th { background-color: #f0f0f0; font-weight: bold; }
        .text-right { text-align: right; }
        .text-center { text-align: center; }
        .total-row { background-color: #ffe0e0; font-weight: bold; }
        .signature { margin-top: 50px; display: flex; justify-content: space-around; page-break-inside: avoid; }
        .signature div { text-align: center; width: 45%; }
        .signature-image { max-width: 200px; border: 1px solid #333; padding: 5px; margin: 10px auto; display: block; }
        .signature-info { font-size: 10px; color: #666; margin-top: 5px; }
        .footer { text-align: center; margin-top: 30px; padding-top: 15px; border-top: 1px solid #ddd; font-size: 11px; }
        .signed-badge { 
            background-color: #28a745; 
            color: white; 
            padding: 5px 15px; 
            border-radius: 5px; 
            display: inline-block; 
            font-size: 12px; 
            font-weight: bold;
            margin: 10px 0;
        }
    </style>
</head>
<body>
    <div class="header">
        <h1>BAH - MAROUF</h1>
        <p>Vendeur de Matériaux de Constructions</p>
        <p>Tél : (+224) 622 49 55 25 / 664 86 63 03 / 655 77 15 15 / 662 77 07 07</p>
        <p>A Sonfonia T7 - Conakry - République de Guinée</p>
    </div>

    <div class="proforma-title">Proforma #<?php echo htmlspecialchars($proforma['proforma_number']); ?></div>

    <?php if ($signature): ?>
    <div style="text-align: center;">
        <span class="signed-badge">✓ SIGNÉ PAR LE CLIENT</span>
    </div>
    <?php endif; ?>

    <table>
        <tr>
            <th width="25%">Nom du client:</th>
            <td width="25%"><?php echo htmlspecialchars($proforma['customer_name']); ?></td>
            <th width="25%">Téléphone:</th>
            <td width="25%"><?php echo htmlspecialchars($proforma['customer_contact']); ?></td>
        </tr>
        <tr>
            <th>Date:</th>
            <td><?php echo $formattedDate; ?></td>
            <th>Validité:</th>
            <td><?php echo $proforma['validity_days']; ?> jours (expire le <?php echo $formattedExpiry; ?>)</td>
        </tr>
        <?php if ($discount > 0): ?>
        <tr>
            <th>Remise:</th>
            <td colspan="3"><?php echo number_format($discount, 2); ?> GNF</td>
        </tr>
        <?php endif; ?>
        <tr>
            <th>Montant total:</th>
            <td colspan="3"><strong><?php echo number_format($netAmount, 2); ?> GNF</strong></td>
        </tr>
    </table>

    <table>
        <thead>
            <tr>
                <th width="5%" class="text-center">N°</th>
                <th width="40%">Article</th>
                <th width="15%" class="text-center">Qté</th>
                <th width="20%" class="text-right">Prix unitaire</th>
                <th width="20%" class="text-right">Total</th>
            </tr>
        </thead>
        <tbody>
        <?php
        $cnt = 1;
        $subtotal = 0;
        foreach ($items as $item):
            $qty = floatval($item['quantity']);
            $price = floatval($item['unit_price']);
            $lineTotal = $qty * $price;
            $subtotal += $lineTotal;
        ?>
            <tr>
                <td class="text-center"><?php echo $cnt; ?></td>
                <td><?php echo htmlspecialchars($item['product_name']); ?></td>
                <td class="text-center"><?php echo $qty; ?></td>
                <td class="text-right"><?php echo number_format($price, 2); ?></td>
                <td class="text-right"><?php echo number_format($lineTotal, 2); ?></td>
            </tr>
        <?php 
            $cnt++;
        endforeach;
        ?>
        <tr>
            <th colspan="4" class="text-right">Sous-total</th>
            <th class="text-right"><?php echo number_format($subtotal, 2); ?></th>
        </tr>
        <?php if ($discount > 0): ?>
        <tr style="color: #5cb85c;">
            <th colspan="4" class="text-right">Remise</th>
            <th class="text-right">- <?php echo number_format($discount, 2); ?></th>
        </tr>
        <?php endif; ?>
        <tr class="total-row">
            <th colspan="4" class="text-right">TOTAL GÉNÉRAL</th>
            <th class="text-right"><?php echo number_format($netAmount, 2); ?></th>
        </tr>
        </tbody>
    </table>

    <p style="margin-top: 20px;">Merci pour votre confiance!</p>
    <p><small>Cette proforma est valable jusqu'au <?php echo $formattedExpiry; ?>.</small></p>

    <!-- Section Signatures -->
    <div class="signature">
        <div>
            <p><strong>Signature du Vendeur</strong></p>
            <div style="height: 80px; border-bottom: 1px solid #333; margin: 20px 0;"></div>
            <p class="signature-info">Date: <?php echo date("d/m/Y"); ?></p>
        </div>
        <div>
            <p><strong>Signature du Client</strong></p>
            <?php if ($signature): ?>
                <img src="<?php echo htmlspecialchars($signature['signature_data']); ?>" 
                     alt="Signature du client" 
                     class="signature-image">
                <p class="signature-info">
                    Signé électroniquement le: <?php echo date("d/m/Y à H:i", strtotime($signature['signed_at'])); ?>
                </p>
                <p class="signature-info">
                    IP: <?php echo htmlspecialchars($signature['ip_address'] ?? 'N/A'); ?>
                </p>
            <?php else: ?>
                <div style="height: 80px; border-bottom: 1px solid #333; margin: 20px 0;"></div>
                <p class="signature-info">Date: <?php echo date("d/m/Y"); ?></p>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($signature): ?>
    <div style="background-color: #f0f8ff; border: 1px solid #b8daff; padding: 10px; border-radius: 5px; margin-top: 20px; font-size: 11px;">
        <strong>Note de vérification:</strong> Ce document a été signé électroniquement par le client. 
        La signature et l'heure de signature peuvent être vérifiées dans notre système.
    </div>
    <?php endif; ?>

    <div class="footer">
        <strong>NB : Les marchandises vendues ne sont ni reprises, ni échangées.</strong>
    </div>
</body>
</html>
<?php
$html = ob_get_clean();

// Créer le dossier temp s'il n'existe pas
if (!is_dir('temp')) {
    mkdir('temp', 0755, true);
}

// Sauvegarder le HTML comme fichier
$pdfFileName = 'Proforma_' . $proforma['proforma_number'] . '.html';
$pdfPath = 'temp/' . $pdfFileName;

file_put_contents($pdfPath, $html);

// Retourner l'URL
$protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http';
$fullUrl = $protocol . '://' . $_SERVER['HTTP_HOST'] . '/admin/' . $pdfPath;

header('Content-Type: application/json');
echo json_encode([
    'success' => true,
    'filename' => $pdfFileName,
    'path' => $pdfPath,
    'fullUrl' => $fullUrl,
    'signed' => ($signature ? true : false)
]);
?>