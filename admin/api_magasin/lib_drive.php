<?php
// Envoi des bordereaux TERMINÉS vers Google Drive (PDF classé par mois).
// Principe : l'API envoie le bordereau en HTML à un petit script Google (Apps Script) qui
// appartient à VOTRE compte Google ; ce script fabrique le PDF et le range dans votre Drive.
// Aucun prix n'apparaît sur le PDF. Si Drive est injoignable, l'envoi est retenté plus tard :
// le travail des magasiniers n'est JAMAIS bloqué par Drive.

function drive_actif()
{
    global $CFG;
    return !empty($CFG['drive']['url']) && !empty($CFG['drive']['secret']);
}

function drive_h($t) { return htmlspecialchars((string)$t, ENT_QUOTES, 'UTF-8'); }

function drive_nombre($x)
{
    $x = round((float)$x, 2);
    return rtrim(rtrim(number_format($x, 2, ',', ' '), '0'), ',');
}

function drive_date($d, $avecHeure = true)
{
    $t = $d ? strtotime($d) : false;
    return $t ? date($avecHeure ? 'd/m/Y H:i' : 'd/m/Y', $t) : '';
}

function drive_nom_fichier($b, $version)
{
    $client = (string)$b['client_nom'];
    if (function_exists('iconv')) {
        $x = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $client);
        if ($x !== false) { $client = $x; }
    }
    $client = trim(preg_replace('/[^A-Za-z0-9]+/', '-', $client), '-');
    $client = substr($client, 0, 30);
    $numero = trim(preg_replace('/[^A-Za-z0-9]+/', '-', (string)$b['numero']), '-');
    $date = $b['termine_le'] ? date('Y-m-d', strtotime($b['termine_le'])) : date('Y-m-d');
    $nom = ($b['type'] === 'vente' ? 'V-' : 'A-') . $numero . '_' . $date . ($client !== '' ? '_' . $client : '') . ($version > 1 ? '_v' . $version : '');
    return $nom . '.pdf';
}

// Construit le document (HTML simple, sans prix) pour un bordereau terminé
function drive_document($bid, $version)
{
    $b = lire(mg(), "SELECT b.id, b.type, b.numero, b.client_nom, b.date_document, b.statut, b.importe_le, b.termine_le, ut.nom AS termine_par
                     FROM mg_bordereaux b LEFT JOIN mg_users ut ON ut.id = b.termine_par WHERE b.id = ?", 'i', array($bid));
    if (!$b) { return null; }
    $b = $b[0];
    $vente = ($b['type'] === 'vente');
    $lignes = lire(mg(), "SELECT ligne_id, produit_nom, quantite_prevue, quantite_traitee FROM v_mg_lignes_avancement WHERE bordereau_id = ? ORDER BY ligne_id", 'i', array($bid));
    $mv = lire(mg(), "SELECT m.id, m.ligne_id, m.type, m.produit_nom, m.quantite, m.quantite_signee, m.cree_le_telephone, m.motif, m.annule_mouvement_id, u.nom AS magasinier
                      FROM mg_mouvements m JOIN mg_users u ON u.id = m.user_id WHERE m.bordereau_id = ? ORDER BY m.id", 'i', array($bid));
    $parLigne = array();
    foreach ($mv as $m) { $parLigne[(int)$m['ligne_id']][] = $m; }
    $subs = lire(mg(), "SELECT s.produit_prevu_nom, s.produit_servi_nom, s.quantite, s.note, s.cree_le, u.nom AS magasinier
                        FROM mg_substitutions s JOIN mg_users u ON u.id = s.user_id WHERE s.bordereau_id = ? ORDER BY s.id", 'i', array($bid));

    $titre = $vente ? 'Bordereau de sortie' : "Bon de réception d'arrivage";
    $th = 'style="border:1px solid #444;padding:5px;background:#e8e8e8;text-align:left;font-size:12px"';
    $td = 'style="border:1px solid #444;padding:5px;vertical-align:top;font-size:12px"';
    $html = '<html><head><meta charset="utf-8"><title>' . drive_h($titre) . '</title></head>'
          . '<body style="font-family:Arial,Helvetica,sans-serif;color:#111">'
          . '<h2 style="margin:0">BAH - MAROUF</h2>'
          . '<h3 style="margin:4px 0 12px 0">' . drive_h($titre) . ' n° ' . drive_h($b['numero']) . ($version > 1 ? ' (version ' . (int)$version . ')' : '') . '</h3>'
          . '<table style="font-size:12px;margin-bottom:12px">'
          . ($vente ? '<tr><td><b>Client :</b></td><td>' . drive_h($b['client_nom']) . '</td></tr>' : '')
          . '<tr><td><b>Date du document :</b>&nbsp;</td><td>' . drive_h(drive_date($b['date_document'], false)) . '</td></tr>'
          . '<tr><td><b>Terminé par :</b></td><td>' . drive_h($b['termine_par']) . ' le ' . drive_h(drive_date($b['termine_le'])) . '</td></tr>'
          . '</table>'
          . '<table style="border-collapse:collapse;width:100%"><tr>'
          . '<th ' . $th . '>Article</th><th ' . $th . '>' . ($vente ? 'Prévu' : 'Attendu') . '</th><th ' . $th . '>' . ($vente ? 'Servi' : 'Reçu') . '</th><th ' . $th . '>Détail (qui, quand)</th></tr>';
    foreach ($lignes as $l) {
        $detail = array();
        $lid = (int)$l['ligne_id'];
        if (isset($parLigne[$lid])) {
            foreach ($parLigne[$lid] as $m) {
                $q = drive_nombre($m['quantite']);
                $txt = ($m['type'] === 'correction' ? 'Annulation de ' . $q : $q)
                     . ((string)$m['produit_nom'] !== (string)$l['produit_nom'] ? ' (' . drive_h($m['produit_nom']) . ')' : '');
                $detail[] = drive_h($txt) . ' — ' . drive_h($m['magasinier']) . ' ' . drive_h(drive_date($m['cree_le_telephone']));
            }
        }
        $reste = (float)$l['quantite_prevue'] - (float)$l['quantite_traitee'];
        $html .= '<tr><td ' . $td . '>' . drive_h($l['produit_nom']) . '</td><td ' . $td . '>' . drive_nombre($l['quantite_prevue']) . '</td>'
               . '<td ' . $td . '>' . drive_nombre($l['quantite_traitee']) . ($reste > 0.0001 ? '<br><b>reste ' . drive_nombre($reste) . '</b>' : '') . '</td>'
               . '<td ' . $td . '>' . implode('<br>', $detail) . '</td></tr>';
    }
    $html .= '</table>';
    if ($subs) {
        $html .= '<h4 style="margin:16px 0 6px 0">Substitutions (article différent de celui facturé)</h4>'
               . '<table style="border-collapse:collapse;width:100%"><tr><th ' . $th . '>Prévu</th><th ' . $th . '>Servi à la place</th><th ' . $th . '>Quantité</th><th ' . $th . '>Par</th><th ' . $th . '>Note</th></tr>';
        foreach ($subs as $s) {
            $html .= '<tr><td ' . $td . '>' . drive_h($s['produit_prevu_nom']) . '</td><td ' . $td . '>' . drive_h($s['produit_servi_nom']) . '</td><td ' . $td . '>'
                   . drive_nombre($s['quantite']) . '</td><td ' . $td . '>' . drive_h($s['magasinier']) . ' ' . drive_h(drive_date($s['cree_le'])) . '</td><td ' . $td . '>' . drive_h($s['note']) . '</td></tr>';
        }
        $html .= '</table>';
    }
    $html .= '<p style="font-size:10px;color:#666;margin-top:18px">Document généré automatiquement le ' . date('d/m/Y H:i') . '. Les gestes sont signés et horodatés dans la base du magasin.</p></body></html>';

    return array(
        'nom' => drive_nom_fichier($b, $version),
        'dossier' => ($vente ? 'Bordereaux de vente' : "Bons d'arrivage") . '/' . ($b['termine_le'] ? date('Y-m', strtotime($b['termine_le'])) : date('Y-m')),
        'html' => $html,
    );
}

// Envoie un document au script Google. Retourne array('ok'=>bool, 'url'=>..., 'erreur'=>...)
function drive_envoyer($nom, $dossier, $html)
{
    global $CFG;
    if (!drive_actif()) { return array('ok' => false, 'erreur' => 'Drive non configuré'); }
    if (!function_exists('curl_init')) { return array('ok' => false, 'erreur' => 'extension curl absente du serveur'); }
    $ch = curl_init($CFG['drive']['url']);
    curl_setopt_array($ch, array(
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode(array('secret' => $CFG['drive']['secret'], 'nom' => $nom, 'dossier' => $dossier, 'html' => $html), JSON_UNESCAPED_UNICODE),
        CURLOPT_HTTPHEADER => array('Content-Type: application/json; charset=utf-8'),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,   // Google répond par une redirection ; elle est suivie en GET
        CURLOPT_MAXREDIRS => 5,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => 45,
    ));
    $rep = curl_exec($ch);
    $err = curl_error($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($rep === false) { return array('ok' => false, 'erreur' => 'réseau : ' . $err); }
    $j = json_decode($rep, true);
    if (!is_array($j)) { return array('ok' => false, 'erreur' => 'réponse inattendue de Google (HTTP ' . $code . ') : vérifiez l\'adresse et le déploiement du script'); }
    if (empty($j['ok'])) { return array('ok' => false, 'erreur' => isset($j['erreur']) ? (string)$j['erreur'] : 'refusé par le script'); }
    return array('ok' => true, 'url' => isset($j['url']) ? (string)$j['url'] : '');
}

// Met en file les bordereaux terminés pas encore envoyés (seulement ceux terminés APRÈS l'activation de Drive)
function drive_mettre_en_file()
{
    if (!drive_actif()) { return 0; }
    ecrire(mg(), "INSERT IGNORE INTO mg_parametres (cle, valeur) VALUES ('drive_depuis', NOW())");
    $depuis = param('drive_depuis');
    $r = ecrire(mg(),
        "INSERT INTO mg_drive_envois (bordereau_id, version)
         SELECT b.id, 1 FROM mg_bordereaux b
         WHERE b.statut = 'termine' AND b.termine_le >= ?
           AND NOT EXISTS (SELECT 1 FROM mg_drive_envois e WHERE e.bordereau_id = b.id)", 's', array($depuis));
    return $r['n'];
}

// Traite au plus $max envois en attente. Retourne un petit compte rendu.
function drive_traiter_file($max)
{
    $cr = array('envoyes' => 0, 'echecs' => 0);
    if (!drive_actif()) { return $cr; }
    @set_time_limit(120);
    $liste = lire(mg(), "SELECT id, bordereau_id, version FROM mg_drive_envois
                         WHERE statut = 'a_envoyer' AND (prochain_essai IS NULL OR prochain_essai <= NOW())
                         ORDER BY id LIMIT " . (int)$max);
    foreach ($liste as $e) {
        $id = (int)$e['id'];
        ecrire(mg(), "UPDATE mg_drive_envois SET tentatives = tentatives + 1, prochain_essai = DATE_ADD(NOW(), INTERVAL 5 MINUTE) WHERE id = ?", 'i', array($id));
        $doc = drive_document((int)$e['bordereau_id'], (int)$e['version']);
        if (!$doc) { ecrire(mg(), "UPDATE mg_drive_envois SET statut = 'echec', derniere_erreur = 'bordereau introuvable' WHERE id = ?", 'i', array($id)); $cr['echecs']++; continue; }
        $r = drive_envoyer($doc['nom'], $doc['dossier'], $doc['html']);
        if ($r['ok']) {
            ecrire(mg(), "UPDATE mg_drive_envois SET statut = 'envoye', envoye_le = NOW(), derniere_erreur = NULL, drive_nom = ?, drive_url = ? WHERE id = ?",
                   'ssi', array($doc['nom'], $r['url'], $id));
            $cr['envoyes']++;
        } else {
            ecrire(mg(), "UPDATE mg_drive_envois SET derniere_erreur = ?, statut = IF(tentatives >= 8, 'echec', 'a_envoyer') WHERE id = ?",
                   'si', array(substr($r['erreur'], 0, 250), $id));
            $cr['echecs']++;
        }
    }
    return $cr;
}

// Remet un bordereau en file (nouvelle version) : après une correction, ou pour le renvoyer
function drive_renvoyer($bid)
{
    $b = lire(mg(), "SELECT statut FROM mg_bordereaux WHERE id = ?", 'i', array($bid));
    if (!$b) { return array('ok' => false, 'erreur' => 'bordereau inconnu'); }
    $v = lire(mg(), "SELECT IFNULL(MAX(version), 0) AS v FROM mg_drive_envois WHERE bordereau_id = ?", 'i', array($bid));
    $n = (int)$v[0]['v'] + 1;
    ecrire(mg(), "INSERT INTO mg_drive_envois (bordereau_id, version) VALUES (?, ?)", 'ii', array($bid, $n));
    return array('ok' => true, 'version' => $n);
}
