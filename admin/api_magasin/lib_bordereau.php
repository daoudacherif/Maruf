<?php
// Lecture des factures / arrivages de la base de VENTE (SELECT uniquement)
// et copie figée dans la base du magasin.

// Lignes d'une facture : comptant (tblcart) ou à terme (tblcreditcart)
function lignes_source_vente($numero)
{
    $lignes = array();
    foreach (array('tblcart', 'tblcreditcart') as $table) {
        $rows = lire(vente(),
            "SELECT c.ID, c.ProductId, c.ProductQty, p.ProductName
             FROM $table c JOIN tblproducts p ON p.ID = c.ProductId
             WHERE c.BillingId = ? AND c.IsCheckOut = 1 ORDER BY c.ID",
            's', array($numero));
        foreach ($rows as $r) {
            $lignes[] = array('src' => $table, 'id' => (int)$r['ID'], 'produit_id' => (int)$r['ProductId'],
                              'produit_nom' => $r['ProductName'], 'qte' => (float)$r['ProductQty']);
        }
    }
    return $lignes;
}

// Lignes d'un arrivage (bon de livraison) : article + quantité, JAMAIS de prix ni de coût
function lignes_source_arrivage($numero)
{
    $rows = lire(vente(),
        "SELECT a.ID, a.ProductID, a.Quantity, p.ProductName
         FROM tblproductarrivals a JOIN tblproducts p ON p.ID = a.ProductID
         WHERE a.DeliveryNote = ? ORDER BY a.ID",
        's', array($numero));
    $lignes = array();
    foreach ($rows as $r) {
        $lignes[] = array('src' => 'tblproductarrivals', 'id' => (int)$r['ID'], 'produit_id' => (int)$r['ProductID'],
                          'produit_nom' => $r['ProductName'], 'qte' => (float)$r['Quantity']);
    }
    return $lignes;
}

function empreinte_lignes($lignes)
{
    $t = array();
    foreach ($lignes as $l) { $t[] = $l['src'] . ':' . $l['id'] . ':' . $l['produit_id'] . ':' . $l['qte']; }
    sort($t);
    return sha1(implode('|', $t));
}

// Charge (ou rafraîchit) un bordereau et renvoie ce que le téléphone doit afficher
function charger_bordereau($type, $numero, $userId)
{
    $numero = trim($numero);
    if ($numero === '' || strlen($numero) > 100) { erreur('Numéro de bordereau invalide'); }
    $mg = mg();

    if ($type === 'vente') {
        $f = lire(vente(), "SELECT CustomerName, BillingDate FROM tblcustomer WHERE BillingNumber = ? LIMIT 1", 's', array($numero));
        if (!$f) { erreur("Facture $numero introuvable", 404); }
        $client = $f[0]['CustomerName']; $date = $f[0]['BillingDate'];
        $source = lignes_source_vente($numero);
    } else {
        $f = lire(vente(),
            "SELECT MIN(a.ArrivalDate) AS d, MAX(s.SupplierName) AS fournisseur
             FROM tblproductarrivals a LEFT JOIN tblsupplier s ON s.ID = a.SupplierID WHERE a.DeliveryNote = ?",
            's', array($numero));
        if (!$f || $f[0]['d'] === null) { erreur("Arrivage $numero introuvable", 404); }
        $client = $f[0]['fournisseur']; $date = $f[0]['d'];
        $source = lignes_source_arrivage($numero);
    }
    if (!$source) { erreur("Aucun article sur ce bordereau", 404); }

    // Les factures / arrivages d'avant le départ du suivi sont déjà dans le stock de départ
    $depNum = (int)param('depart_numero_facture');
    $depDate = param('depart_date');
    if ($type === 'vente' && $depNum > 0 && (int)$numero < $depNum) {
        erreur("Facture antérieure au démarrage du suivi (n° $depNum) : elle n'est pas à servir ici", 409);
    }
    if ($type === 'arrivage' && $depDate && substr($date, 0, 10) < $depDate) {
        erreur("Arrivage antérieur au démarrage du suivi ($depDate) : il n'est pas à réceptionner ici", 409);
    }
    // Documents déjà pris en compte par la reprise du départ : ils ont déjà été servis avant le suivi
    $repJusqua = (int)param('reprise_jusqua_facture');
    if ($type === 'vente' && $repJusqua > 0 && $depNum > 0 && (int)$numero >= $depNum && (int)$numero <= $repJusqua) {
        erreur("Facture $numero déjà prise en compte dans le stock de départ (servie avant le démarrage du suivi)", 409);
    }
    if ($type === 'arrivage' && lire($mg, "SELECT 1 FROM mg_reprise_docs WHERE type = 'arrivage' AND numero = ?", 's', array($numero))) {
        erreur("Arrivage $numero déjà pris en compte dans le stock de départ (reçu avant le démarrage du suivi)", 409);
    }
    $emp = empreinte_lignes($source);

    $b = lire($mg, "SELECT id, empreinte, statut FROM mg_bordereaux WHERE type = ? AND numero = ?", 'ss', array($type, $numero));
    $modifie = false; $diff = array();
    if (!$b) {
        $r = ecrire($mg, "INSERT INTO mg_bordereaux (type, numero, client_nom, date_document, empreinte) VALUES (?,?,?,?,?)",
                    'sssss', array($type, $numero, $client, $date, $emp));
        $bid = (int)$r['id'];
        inserer_lignes($bid, $source);
    } else {
        $bid = (int)$b[0]['id'];
        if ($b[0]['empreinte'] !== $emp) {
            $n = lire($mg, "SELECT COUNT(*) AS n FROM mg_mouvements WHERE bordereau_id = ?", 'i', array($bid));
            if ((int)$n[0]['n'] === 0) {
                // rien n'a encore été fait : on remplace simplement par la version à jour
                ecrire($mg, "DELETE FROM mg_bordereau_lignes WHERE bordereau_id = ?", 'i', array($bid));
                inserer_lignes($bid, $source);
                ecrire($mg, "UPDATE mg_bordereaux SET empreinte = ?, client_nom = ?, statut = 'a_servir' WHERE id = ?", 'ssi', array($emp, $client, $bid));
            } else {
                // du travail a déjà été fait : on prévient, sans rien écraser
                $modifie = true;
                $diff = comparer_lignes($bid, $source);
                ecrire($mg, "UPDATE mg_bordereaux SET statut = 'facture_modifiee' WHERE id = ? AND statut <> 'facture_modifiee'", 'i', array($bid));
            }
        }
    }
    return donnees_bordereau($bid, $modifie, $diff);
}

function inserer_lignes($bid, $source)
{
    foreach ($source as $l) {
        ecrire(mg(), "INSERT INTO mg_bordereau_lignes (bordereau_id, source_ligne_id, produit_id, produit_nom, quantite_prevue) VALUES (?,?,?,?,?)",
               'iiisd', array($bid, $l['id'], $l['produit_id'], $l['produit_nom'], $l['qte']));
        ecrire(mg(), "INSERT INTO mg_produits (id, nom) VALUES (?, ?) ON DUPLICATE KEY UPDATE nom = VALUES(nom)",
               'is', array($l['produit_id'], $l['produit_nom']));
    }
}

// Différences entre la copie du magasin et la version actuelle de la facture
function comparer_lignes($bid, $source)
{
    $ici = array();
    foreach (lire(mg(), "SELECT source_ligne_id, produit_nom, quantite_prevue FROM mg_bordereau_lignes WHERE bordereau_id = ?", 'i', array($bid)) as $r) {
        $ici[(int)$r['source_ligne_id']] = $r;
    }
    $diff = array();
    foreach ($source as $l) {
        if (!isset($ici[$l['id']])) {
            $diff[] = array('genre' => 'ajoute', 'produit' => $l['produit_nom'], 'avant' => 0, 'apres' => $l['qte']);
        } elseif (abs((float)$ici[$l['id']]['quantite_prevue'] - $l['qte']) > 0.0001) {
            $diff[] = array('genre' => 'quantite', 'produit' => $l['produit_nom'], 'avant' => (float)$ici[$l['id']]['quantite_prevue'], 'apres' => $l['qte']);
        }
        unset($ici[$l['id']]);
    }
    foreach ($ici as $r) {
        $diff[] = array('genre' => 'retire', 'produit' => $r['produit_nom'], 'avant' => (float)$r['quantite_prevue'], 'apres' => 0);
    }
    return $diff;
}

function donnees_bordereau($bid, $modifie = false, $diff = array())
{
    $b = lire(mg(), "SELECT id, type, numero, client_nom, date_document, statut FROM mg_bordereaux WHERE id = ?", 'i', array($bid));
    $l = lire(mg(), "SELECT ligne_id, produit_id, produit_nom, quantite_prevue, quantite_traitee FROM v_mg_lignes_avancement WHERE bordereau_id = ? ORDER BY ligne_id", 'i', array($bid));
    // ce qui a réellement été servi par ligne et par article (l'article prévu + les articles de substitution)
    $signe = ($b[0]['type'] === 'vente') ? -1 : 1;
    $servis = array();
    foreach (lire(mg(),
        "SELECT ligne_id, produit_id, MAX(produit_nom) AS produit_nom, SUM(quantite_signee) AS s
         FROM mg_mouvements WHERE bordereau_id = ? AND ligne_id IS NOT NULL AND type IN ('sortie','arrivage','correction','retour')
         GROUP BY ligne_id, produit_id", 'i', array($bid)) as $r) {
        $q = round((float)$r['s'] * $signe, 2);
        if ($q > 0.0001) { $servis[(int)$r['ligne_id']][] = array('produit_id' => (int)$r['produit_id'], 'produit_nom' => $r['produit_nom'], 'qte' => $q); }
    }
    $lignes = array();
    foreach ($l as $r) {
        $lignes[] = array('ligne_id' => (int)$r['ligne_id'], 'produit_id' => (int)$r['produit_id'], 'produit_nom' => $r['produit_nom'],
                          'prevue' => (float)$r['quantite_prevue'], 'traitee' => (float)$r['quantite_traitee'],
                          'servis' => isset($servis[(int)$r['ligne_id']]) ? $servis[(int)$r['ligne_id']] : array());
    }
    return array('ok' => true, 'bordereau' => $b[0], 'lignes' => $lignes, 'modifie' => $modifie, 'differences' => $diff);
}

// Remet à jour le statut (a_servir / en_cours) après des mouvements.
// Le passage à « termine » se fait UNIQUEMENT par le bouton du magasinier (clôture), jamais automatiquement.
function recalculer_statut($bid, $userId)
{
    $b = lire(mg(), "SELECT statut FROM mg_bordereaux WHERE id = ?", 'i', array($bid));
    if (!$b || $b[0]['statut'] === 'facture_modifiee') { return; }
    $l = lire(mg(), "SELECT SUM(CASE WHEN quantite_traitee > 0 THEN 1 ELSE 0 END) AS commencees
                     FROM v_mg_lignes_avancement WHERE bordereau_id = ?", 'i', array($bid));
    $com = (int)$l[0]['commencees'];
    if ($com > 0) {
        ecrire(mg(), "UPDATE mg_bordereaux SET statut = 'en_cours', ouvert_par = IFNULL(ouvert_par, ?) WHERE id = ? AND statut IN ('a_servir','en_cours')", 'ii', array($userId, $bid));
    }
}
