<?php
// Extracteur PDF/Excel vers PHP - BAH - MAROUF
header('Content-Type: text/html; charset=utf-8');
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Extracteur PDF/Excel - BAH - MAROUF</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            padding: 20px;
        }
        .container { max-width: 1400px; margin: 0 auto; }
        h1 {
            color: white;
            text-align: center;
            margin-bottom: 10px;
            font-size: 2.5rem;
            text-shadow: 2px 2px 4px rgba(0,0,0,0.2);
        }
        .subtitle {
            color: rgba(255,255,255,0.9);
            text-align: center;
            margin-bottom: 30px;
            font-size: 1.1rem;
        }
        .main-card {
            background: white;
            border-radius: 15px;
            padding: 30px;
            box-shadow: 0 10px 40px rgba(0,0,0,0.2);
            margin-bottom: 25px;
        }
        .section-title {
            font-size: 1.3rem;
            color: #333;
            margin-bottom: 15px;
            padding-bottom: 10px;
            border-bottom: 2px solid #667eea;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .section-title .icon {
            width: 30px;
            height: 30px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 0.9rem;
        }
        .input-zone {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
        }
        @media (max-width: 900px) {
            .input-zone { grid-template-columns: 1fr; }
        }
        .input-group {
            display: flex;
            flex-direction: column;
        }
        .input-group label {
            font-weight: 600;
            color: #555;
            margin-bottom: 8px;
        }
        textarea {
            width: 100%;
            height: 300px;
            padding: 15px;
            border: 2px solid #e0e0e0;
            border-radius: 10px;
            font-family: 'Courier New', monospace;
            font-size: 13px;
            resize: vertical;
            transition: border-color 0.3s;
        }
        textarea:focus {
            outline: none;
            border-color: #667eea;
        }
        .help-text {
            font-size: 0.85rem;
            color: #888;
            margin-top: 8px;
        }
        .format-examples {
            background: #f8f9fa;
            border-radius: 8px;
            padding: 15px;
            margin-top: 15px;
        }
        .format-examples h4 {
            color: #333;
            margin-bottom: 10px;
            font-size: 0.95rem;
        }
        .format-examples code {
            display: block;
            background: #e9ecef;
            padding: 10px;
            border-radius: 5px;
            font-size: 12px;
            margin: 5px 0;
            overflow-x: auto;
        }
        .btn-container {
            display: flex;
            gap: 15px;
            justify-content: center;
            margin: 25px 0;
            flex-wrap: wrap;
        }
        .btn {
            padding: 14px 35px;
            border: none;
            border-radius: 8px;
            font-size: 1rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .btn-primary {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
        }
        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 20px rgba(102, 126, 234, 0.4);
        }
        .btn-secondary {
            background: #6c757d;
            color: white;
        }
        .btn-secondary:hover { background: #5a6268; }
        .btn-success {
            background: #28a745;
            color: white;
        }
        .btn-success:hover { background: #218838; }
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 15px;
            margin-bottom: 25px;
        }
        .stat-card {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            padding: 20px;
            border-radius: 12px;
            color: white;
            text-align: center;
        }
        .stat-card.success { background: linear-gradient(135deg, #28a745 0%, #20c997 100%); }
        .stat-card.danger { background: linear-gradient(135deg, #dc3545 0%, #fd7e14 100%); }
        .stat-card.warning { background: linear-gradient(135deg, #ffc107 0%, #fd7e14 100%); }
        .stat-card.info { background: linear-gradient(135deg, #17a2b8 0%, #6610f2 100%); }
        .stat-card .value {
            font-size: 2rem;
            font-weight: bold;
            display: block;
        }
        .stat-card .label {
            font-size: 0.9rem;
            opacity: 0.9;
            margin-top: 5px;
        }
        .output-section { display: none; }
        .output-section.active { display: block; }
        #outputCode {
            background: #1e1e1e;
            color: #d4d4d4;
            font-family: 'Courier New', monospace;
            font-size: 13px;
            border: none;
            border-radius: 10px;
        }
        .copy-feedback {
            position: fixed;
            bottom: 30px;
            right: 30px;
            background: #28a745;
            color: white;
            padding: 15px 25px;
            border-radius: 8px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.2);
            display: none;
        }
        .preview-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 15px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            border-radius: 10px;
            overflow: hidden;
        }
        .preview-table th {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 12px;
            text-align: left;
            font-weight: 600;
        }
        .preview-table td {
            padding: 10px 12px;
            border-bottom: 1px solid #eee;
        }
        .preview-table tr:hover { background: #f8f9fa; }
        .preview-table tr:last-child td { border-bottom: none; }
        .badge {
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 600;
        }
        .badge-danger { background: #dc3545; color: white; }
        .badge-success { background: #28a745; color: white; }
        .badge-warning { background: #ffc107; color: #333; }
        .amount-positive { color: #dc3545; font-weight: 600; }
        .amount-negative { color: #28a745; font-weight: 600; }
        .amount-zero { color: #6c757d; font-weight: 600; }
        .error-box {
            background: #f8d7da;
            border: 1px solid #f5c6cb;
            color: #721c24;
            padding: 15px;
            border-radius: 8px;
            margin: 15px 0;
            display: none;
        }
        .error-box.active { display: block; }
        .instructions {
            background: #e7f3ff;
            border-left: 4px solid #667eea;
            padding: 15px 20px;
            border-radius: 0 8px 8px 0;
            margin-bottom: 20px;
        }
        .instructions h4 { color: #333; margin-bottom: 10px; }
        .instructions ol { margin-left: 20px; color: #555; }
        .instructions li { margin: 5px 0; }
    </style>
</head>
<body>
    <div class="container">
        <h1>Extracteur PDF/Excel vers PHP</h1>
        <p class="subtitle">Convertissez vos donnees clients en tableau PHP pret a emploi</p>
        
        <div class="main-card">
            <div class="instructions">
                <h4>Comment utiliser cet outil :</h4>
                <ol>
                    <li>Copiez les donnees de votre PDF ou fichier Excel</li>
                    <li>Collez-les dans la zone de texte ci-dessous</li>
                    <li>Cliquez sur "Generer le code PHP"</li>
                    <li>Copiez le code genere et collez-le dans reprise_solde_complete.php</li>
                </ol>
            </div>
        </div>
        
        <div class="main-card">
            <div class="section-title">
                <span class="icon">1</span>
                Collez vos donnees
            </div>
            
            <div class="input-zone">
                <div class="input-group">
                    <label for="rawData">Donnees brutes (copiees du PDF/Excel)</label>
                    <textarea id="rawData" placeholder="Collez ici les donnees copiees depuis votre PDF ou Excel...

Formats acceptes:
- Nom | Contact | Solde
- Nom    Contact    Solde (tabulations)
- Nom;Contact;Solde (point-virgule)

Exemple:
Mamadou Diallo | 622-12-34-56 | 5000000
Aissatou Barry | 623-98-76-54 | 3500000
Ibrahim Sow | 624-11-22-33 | -1000000"></textarea>
                    <p class="help-text">Accepte les separateurs: | (pipe), tabulation, ; (point-virgule)</p>
                </div>
                
                <div class="input-group">
                    <label>Formats acceptes</label>
                    <div class="format-examples">
                        <h4>Format 1: Pipe (|)</h4>
                        <code>Mamadou Diallo | 622-12-34-56 | 5000000</code>
                        
                        <h4>Format 2: Tabulation</h4>
                        <code>Mamadou Diallo    622-12-34-56    5000000</code>
                        
                        <h4>Format 3: Point-virgule (;)</h4>
                        <code>Mamadou Diallo;622-12-34-56;5000000</code>
                        
                        <h4>Format 4: CSV avec en-tetes</h4>
                        <code>Nom,Contact,Solde<br>Mamadou Diallo,622-12-34-56,5000000</code>
                        
                        <h4 style="margin-top: 15px; color: #28a745;">Notes :</h4>
                        <ul style="font-size: 0.85rem; color: #555; margin-left: 15px;">
                            <li>Soldes positifs = Dettes (factures)</li>
                            <li>Soldes negatifs = Avances/Credits (pas de facture)</li>
                            <li>Soldes a 0 = Clients soldes (facture a 0)</li>
                        </ul>
                    </div>
                </div>
            </div>
            
            <div class="btn-container">
                <button class="btn btn-primary" onclick="generatePHP()">
                    Generer le code PHP
                </button>
                <button class="btn btn-secondary" onclick="clearAll()">
                    Effacer tout
                </button>
            </div>
            
            <div class="error-box" id="errorBox"></div>
        </div>
        
        <div class="output-section" id="outputSection">
            <div class="main-card">
                <div class="section-title">
                    <span class="icon">2</span>
                    Statistiques
                </div>
                
                <div class="stats-grid">
                    <div class="stat-card">
                        <span class="value" id="statTotal">0</span>
                        <span class="label">Total Clients</span>
                    </div>
                    <div class="stat-card success">
                        <span class="value" id="statFactures">0</span>
                        <span class="label">Factures</span>
                    </div>
                    <div class="stat-card danger">
                        <span class="value" id="statAvances">0</span>
                        <span class="label">Avances</span>
                    </div>
                    <div class="stat-card warning">
                        <span class="value" id="statTotalDettes">0</span>
                        <span class="label">Total Dettes</span>
                    </div>
                    <div class="stat-card info">
                        <span class="value" id="statTotalAvances">0</span>
                        <span class="label">Total Avances</span>
                    </div>
                    <div class="stat-card">
                        <span class="value" id="statBalance">0</span>
                        <span class="label">Balance Nette</span>
                    </div>
                </div>
            </div>
            
            <div class="main-card">
                <div class="section-title">
                    <span class="icon">3</span>
                    Apercu des donnees
                </div>
                <div style="overflow-x: auto;">
                    <table class="preview-table" id="previewTable">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>Nom</th>
                                <th>Contact</th>
                                <th>Solde (GNF)</th>
                                <th>Type</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>
            </div>
            
            <div class="main-card">
                <div class="section-title">
                    <span class="icon">4</span>
                    Code PHP genere
                </div>
                <textarea id="outputCode" rows="20" readonly></textarea>
                <div class="btn-container">
                    <button class="btn btn-success" onclick="copyToClipboard()">
                        Copier le code
                    </button>
                    <button class="btn btn-primary" onclick="downloadPHP()">
                        Telecharger .php
                    </button>
                </div>
            </div>
        </div>
    </div>
    
    <div class="copy-feedback" id="copyFeedback">
        Code copie !
    </div>
    
    <script>
        function parseData(rawData) {
            var lines = rawData.trim().split('\n').filter(function(line) { return line.trim(); });
            var clients = [];
            var errors = [];
            
            var firstLine = lines[0].toLowerCase();
            var hasHeader = firstLine.indexOf('nom') !== -1 || firstLine.indexOf('client') !== -1 || 
                           firstLine.indexOf('contact') !== -1 || firstLine.indexOf('solde') !== -1;
            var startIndex = hasHeader ? 1 : 0;
            
            for (var i = startIndex; i < lines.length; i++) {
                var line = lines[i].trim();
                if (!line) continue;
                
                var parts;
                if (line.indexOf('|') !== -1) {
                    parts = line.split('|').map(function(p) { return p.trim(); });
                } else if (line.indexOf(';') !== -1) {
                    parts = line.split(';').map(function(p) { return p.trim(); });
                } else if (line.indexOf(',') !== -1 && line.split(',').length >= 3) {
                    parts = line.split(',').map(function(p) { return p.trim(); });
                } else if (line.indexOf('\t') !== -1) {
                    parts = line.split('\t').map(function(p) { return p.trim(); });
                } else {
                    parts = line.split(/\s{2,}/).map(function(p) { return p.trim(); });
                }
                
                if (parts.length < 3) {
                    errors.push('Ligne ' + (i + 1) + ': Format invalide');
                    continue;
                }
                
                var nom = parts[0].trim();
                var contact = parts[1].trim();
                var soldeStr = parts[parts.length - 1].trim();
                
                if (parts.length > 3) {
                    contact = parts.slice(1, -1).join(' ').trim();
                }
                
                soldeStr = soldeStr.replace(/\s/g, '').replace(/,/g, '.').replace(/GNF/gi, '');
                soldeStr = soldeStr.replace(/[^\d.\-]/g, '');
                
                var solde = parseFloat(soldeStr);
                
                if (isNaN(solde)) {
                    errors.push('Ligne ' + (i + 1) + ': Solde invalide');
                    continue;
                }
                
                if (!nom) {
                    errors.push('Ligne ' + (i + 1) + ': Nom manquant');
                    continue;
                }
                
                clients.push({
                    nom: nom,
                    contact: contact || '',
                    solde: solde
                });
            }
            
            return { clients: clients, errors: errors };
        }
        
        function generatePHP() {
            var rawData = document.getElementById('rawData').value;
            var errorBox = document.getElementById('errorBox');
            var outputSection = document.getElementById('outputSection');
            
            if (!rawData.trim()) {
                errorBox.className = 'error-box active';
                errorBox.innerHTML = 'Veuillez coller des donnees dans la zone de texte.';
                outputSection.className = 'output-section';
                return;
            }
            
            var result = parseData(rawData);
            var clients = result.clients;
            var errors = result.errors;
            
            if (clients.length === 0) {
                errorBox.className = 'error-box active';
                errorBox.innerHTML = 'Aucune donnee valide trouvee.<br>' + 
                    (errors.length > 0 ? '<br>Erreurs:<br>' + errors.slice(0, 5).join('<br>') : '');
                outputSection.className = 'output-section';
                return;
            }
            
            var totalDettes = 0;
            var totalAvances = 0;
            var nbFactures = 0;
            var nbAvances = 0;
            
            clients.forEach(function(c) {
                if (c.solde >= 0) {
                    totalDettes += c.solde;
                    nbFactures++;
                } else {
                    totalAvances += Math.abs(c.solde);
                    nbAvances++;
                }
            });
            
            document.getElementById('statTotal').textContent = clients.length;
            document.getElementById('statFactures').textContent = nbFactures;
            document.getElementById('statAvances').textContent = nbAvances;
            document.getElementById('statTotalDettes').textContent = formatNumber(totalDettes);
            document.getElementById('statTotalAvances').textContent = formatNumber(totalAvances);
            document.getElementById('statBalance').textContent = formatNumber(totalDettes - totalAvances);
            
            var tbody = document.querySelector('#previewTable tbody');
            tbody.innerHTML = '';
            
            clients.forEach(function(c, i) {
                var type = c.solde > 0 ? 'DETTE' : (c.solde < 0 ? 'CREDIT' : 'SOLDE');
                var badgeClass = c.solde > 0 ? 'badge-danger' : (c.solde < 0 ? 'badge-success' : 'badge-warning');
                var amountClass = c.solde > 0 ? 'amount-positive' : (c.solde < 0 ? 'amount-negative' : 'amount-zero');
                var action = c.solde >= 0 ? 'Facture' : 'Avance';
                
                tbody.innerHTML += '<tr>' +
                    '<td>' + (i + 1) + '</td>' +
                    '<td>' + escapeHtml(c.nom) + '</td>' +
                    '<td>' + escapeHtml(c.contact) + '</td>' +
                    '<td class="' + amountClass + '">' + formatNumber(c.solde) + '</td>' +
                    '<td><span class="badge ' + badgeClass + '">' + type + '</span></td>' +
                    '<td>' + action + '</td>' +
                    '</tr>';
            });
            
            var now = new Date();
            var dateStr = now.toLocaleString('fr-FR');
            
            var phpCode = '<' + '?php\n' +   // coupé en deux : sinon PHP croit que son propre code commence ici
                '/**\n' +
                ' * Tableau de clients genere automatiquement\n' +
                ' * Date: ' + dateStr + '\n' +
                ' * Total: ' + clients.length + ' clients\n' +
                ' * Dettes: ' + nbFactures + ' = ' + formatNumber(totalDettes) + ' GNF\n' +
                ' * Avances: ' + nbAvances + ' = ' + formatNumber(totalAvances) + ' GNF\n' +
                ' */\n\n' +
                '$clients = [\n';
            
            clients.forEach(function(c) {
                var nomEscaped = c.nom.replace(/'/g, "\\'");
                var contactEscaped = c.contact.replace(/'/g, "\\'");
                phpCode += "    ['nom' => '" + nomEscaped + "', 'contact' => '" + contactEscaped + "', 'solde' => " + c.solde + "],\n";
            });
            
            phpCode += '];\n?' + '>';
            
            document.getElementById('outputCode').value = phpCode;
            outputSection.className = 'output-section active';
            
            if (errors.length > 0) {
                errorBox.className = 'error-box active';
                errorBox.innerHTML = errors.length + ' ligne(s) ignoree(s):<br>' + errors.slice(0, 5).join('<br>');
            } else {
                errorBox.className = 'error-box';
            }
            
            outputSection.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
        
        function formatNumber(num) {
            return new Intl.NumberFormat('fr-FR').format(Math.round(num));
        }
        
        function escapeHtml(text) {
            var div = document.createElement('div');
            div.textContent = text;
            return div.innerHTML;
        }
        
        function copyToClipboard() {
            var code = document.getElementById('outputCode');
            code.select();
            document.execCommand('copy');
            
            var feedback = document.getElementById('copyFeedback');
            feedback.style.display = 'block';
            setTimeout(function() {
                feedback.style.display = 'none';
            }, 2000);
        }
        
        function downloadPHP() {
            var code = document.getElementById('outputCode').value;
            var blob = new Blob([code], { type: 'text/plain' });
            var url = URL.createObjectURL(blob);
            var a = document.createElement('a');
            a.href = url;
            a.download = 'clients_data.php';
            document.body.appendChild(a);
            a.click();
            document.body.removeChild(a);
            URL.revokeObjectURL(url);
        }
        
        function clearAll() {
            document.getElementById('rawData').value = '';
            document.getElementById('outputCode').value = '';
            document.getElementById('outputSection').className = 'output-section';
            document.getElementById('errorBox').className = 'error-box';
        }
    </script>
</body>
</html>