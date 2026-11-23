<?php
session_start();
include('includes/dbconnection.php');

$token = isset($_GET['token']) ? strtolower(trim($_GET['token'])) : '';

// Un lien valide contient exactement 64 caractères hexadécimaux (protège la requête SQL)
if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
    die('Lien invalide');
}

// Vérifier le token et récupérer la proforma
$tokenQuery = mysqli_query($con, "SELECT * FROM tbl_proforma_signatures WHERE token='$token' AND signed_at IS NULL");

if (!$tokenQuery || mysqli_num_rows($tokenQuery) === 0) {
    $table = strpos($p_ = basename(__FILE__), 'proforma') !== false ? 'tbl_proforma_signatures' : 'tbl_invoice_signatures';
    $deja = mysqli_query($con, "SELECT 1 FROM $table WHERE token='$token' LIMIT 1");
    if ($deja && mysqli_num_rows($deja) > 0) {
        die('Ce document a déjà été signé. Merci !');
    }
    // Lien créé au magasin mais pas encore synchronisé avec la copie en ligne
    die('<div style="font-family:Arial,sans-serif;max-width:520px;margin:60px auto;padding:24px;border:1px solid #ddd;border-radius:10px">'
      . '<h2 style="color:#1c3f94;margin-top:0">Document bientôt disponible</h2>'
      . '<p>Votre document est en cours d’envoi depuis le magasin. Réessayez ce lien un peu plus tard.</p>'
      . '<p>BAH - MAROUF — Tél : 622 49 55 25</p></div>');
}

$signData = mysqli_fetch_assoc($tokenQuery);
$proformaId = $signData['proforma_id'];

// Récupérer les détails de la proforma
$pfQuery = mysqli_query($con, "SELECT * FROM tbl_proformas WHERE id='$proformaId'");
$proforma = mysqli_fetch_assoc($pfQuery);

if (!$proforma) {
    die('Proforma introuvable');
}

// Traitement de la signature
if (isset($_POST['submit_signature'])) {
    $signatureData = $_POST['signature_data'];
    
    if (empty($signatureData)) {
        $error = 'Veuillez signer avant de valider';
    } else {
        // Sauvegarder la signature
        $signatureData = mysqli_real_escape_string($con, $signatureData);
        
        mysqli_query($con, "UPDATE tbl_proforma_signatures 
                           SET signature_data='$signatureData', 
                               signed_at=NOW(),
                               ip_address='{$_SERVER['REMOTE_ADDR']}'
                           WHERE token='$token'");
        
        // Mettre à jour le statut de la proforma
        mysqli_query($con, "UPDATE tbl_proformas SET status='accepted' WHERE id='$proformaId'");
        
        $success = true;
    }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Signature de Proforma - BAH - MAROUF</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: Arial, sans-serif;
            background: #f5f5f5;
            padding: 20px;
        }
        .container {
            max-width: 800px;
            margin: 0 auto;
            background: white;
            padding: 30px;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        .header {
            text-align: center;
            border-bottom: 2px solid #f39c12;
            padding-bottom: 20px;
            margin-bottom: 30px;
        }
        .header h1 {
            color: #333;
            font-size: 24px;
            margin-bottom: 10px;
        }
        .header p {
            color: #666;
            font-size: 14px;
        }
        .info-box {
            background: #f8f9fa;
            border-left: 4px solid #f39c12;
            padding: 15px;
            margin-bottom: 30px;
        }
        .info-box h3 {
            color: #f39c12;
            font-size: 18px;
            margin-bottom: 10px;
        }
        .info-row {
            display: flex;
            margin-bottom: 8px;
            font-size: 14px;
        }
        .info-row strong {
            width: 150px;
            color: #333;
        }
        .info-row span {
            color: #666;
        }
        .signature-section {
            margin-top: 30px;
        }
        .signature-section h3 {
            color: #333;
            margin-bottom: 15px;
        }
        #signature-pad {
            border: 2px solid #ddd;
            border-radius: 5px;
            cursor: crosshair;
            display: block;
            margin: 0 auto;
            background: white;
            touch-action: none;
        }
        .signature-controls {
            text-align: center;
            margin-top: 15px;
        }
        .btn {
            padding: 12px 30px;
            border: none;
            border-radius: 5px;
            font-size: 16px;
            cursor: pointer;
            margin: 0 5px;
            font-weight: bold;
        }
        .btn-clear {
            background: #dc3545;
            color: white;
        }
        .btn-clear:hover {
            background: #c82333;
        }
        .btn-submit {
            background: #28a745;
            color: white;
        }
        .btn-submit:hover {
            background: #218838;
        }
        .success-message {
            background: #d4edda;
            border: 1px solid #c3e6cb;
            color: #155724;
            padding: 20px;
            border-radius: 5px;
            text-align: center;
            margin-top: 20px;
        }
        .success-message h2 {
            margin-bottom: 10px;
        }
        .error-message {
            background: #f8d7da;
            border: 1px solid #f5c6cb;
            color: #721c24;
            padding: 15px;
            border-radius: 5px;
            margin-bottom: 20px;
        }
        @media (max-width: 600px) {
            .container {
                padding: 15px;
            }
            #signature-pad {
                width: 100% !important;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>🖊️ Signature de Proforma</h1>
            <p>BAH - MAROUF - Vendeur de Matériaux de Constructions</p>
        </div>

        <?php if (isset($success)): ?>
            <div class="success-message">
                <h2>✅ Signature enregistrée avec succès !</h2>
                <p>Merci d'avoir signé cette proforma.</p>
                <p>Vous recevrez une confirmation par WhatsApp/Email.</p>
            </div>
        <?php else: ?>
            
            <?php if (isset($error)): ?>
                <div class="error-message"><?php echo $error; ?></div>
            <?php endif; ?>

            <div class="info-box">
                <h3>Proforma #<?php echo htmlspecialchars($proforma['proforma_number']); ?></h3>
                <div class="info-row">
                    <strong>Client :</strong>
                    <span><?php echo htmlspecialchars($proforma['customer_name']); ?></span>
                </div>
                <div class="info-row">
                    <strong>Date :</strong>
                    <span><?php echo date('d/m/Y', strtotime($proforma['proforma_date'])); ?></span>
                </div>
                <div class="info-row">
                    <strong>Montant total :</strong>
                    <span><?php echo number_format($proforma['net_amount'], 2); ?> GNF</span>
                </div>
                <div class="info-row">
                    <strong>Validité :</strong>
                    <span>Jusqu'au <?php echo date('d/m/Y', strtotime($proforma['expiry_date'])); ?></span>
                </div>
            </div>

            <div class="signature-section">
                <h3>Veuillez signer ci-dessous :</h3>
                <p style="color: #666; margin-bottom: 15px; font-size: 14px;">
                    Utilisez votre doigt (mobile) ou votre souris (ordinateur) pour dessiner votre signature
                </p>

                <canvas id="signature-pad" width="600" height="200"></canvas>

                <form method="POST" id="signature-form">
                    <input type="hidden" name="signature_data" id="signature-data">
                    
                    <div class="signature-controls">
                        <button type="button" class="btn btn-clear" onclick="clearSignature()">
                            🗑️ Effacer
                        </button>
                        <button type="submit" name="submit_signature" class="btn btn-submit">
                            ✅ Valider la signature
                        </button>
                    </div>
                </form>
            </div>
        <?php endif; ?>
    </div>

    <script>
        const canvas = document.getElementById('signature-pad');
        const ctx = canvas.getContext('2d');
        let isDrawing = false;
        let lastX = 0;
        let lastY = 0;

        // Configuration du canvas
        ctx.strokeStyle = '#000';
        ctx.lineWidth = 2;
        ctx.lineCap = 'round';
        ctx.lineJoin = 'round';

        // Fonction pour obtenir les coordonnées
        function getCoordinates(e) {
            const rect = canvas.getBoundingClientRect();
            const x = (e.clientX || e.touches[0].clientX) - rect.left;
            const y = (e.clientY || e.touches[0].clientY) - rect.top;
            return { x, y };
        }

        // Événements souris
        canvas.addEventListener('mousedown', (e) => {
            isDrawing = true;
            const coords = getCoordinates(e);
            lastX = coords.x;
            lastY = coords.y;
        });

        canvas.addEventListener('mousemove', (e) => {
            if (!isDrawing) return;
            const coords = getCoordinates(e);
            
            ctx.beginPath();
            ctx.moveTo(lastX, lastY);
            ctx.lineTo(coords.x, coords.y);
            ctx.stroke();
            
            lastX = coords.x;
            lastY = coords.y;
        });

        canvas.addEventListener('mouseup', () => {
            isDrawing = false;
        });

        canvas.addEventListener('mouseleave', () => {
            isDrawing = false;
        });

        // Événements tactiles (mobile)
        canvas.addEventListener('touchstart', (e) => {
            e.preventDefault();
            isDrawing = true;
            const coords = getCoordinates(e);
            lastX = coords.x;
            lastY = coords.y;
        });

        canvas.addEventListener('touchmove', (e) => {
            e.preventDefault();
            if (!isDrawing) return;
            const coords = getCoordinates(e);
            
            ctx.beginPath();
            ctx.moveTo(lastX, lastY);
            ctx.lineTo(coords.x, coords.y);
            ctx.stroke();
            
            lastX = coords.x;
            lastY = coords.y;
        });

        canvas.addEventListener('touchend', () => {
            isDrawing = false;
        });

        // Effacer la signature
        function clearSignature() {
            ctx.clearRect(0, 0, canvas.width, canvas.height);
        }

        // Soumettre le formulaire
        document.getElementById('signature-form').addEventListener('submit', function(e) {
            const signatureData = canvas.toDataURL();
            
            // Vérifier si le canvas est vide
            const blank = document.createElement('canvas');
            blank.width = canvas.width;
            blank.height = canvas.height;
            
            if (canvas.toDataURL() === blank.toDataURL()) {
                e.preventDefault();
                alert('Veuillez signer avant de valider');
                return false;
            }
            
            document.getElementById('signature-data').value = signatureData;
        });
    </script>
</body>
</html>