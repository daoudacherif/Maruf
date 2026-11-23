<?php
// Catalogue, stock, inventaire, historique, résumé du jour, rapprochement, départ

function catalogue()
{
    foreach (lire(vente(), "SELECT ID, ProductName FROM tblproducts ORDER BY ProductName") as $p) {
        ecrire(mg(), "INSERT INTO mg_produits (id, nom) VALUES (?, ?) ON DUPLICATE KEY UPDATE nom = VALUES(nom)", 'is', array((int)$p['ID'], $p['ProductName']));
    }
    return lire(mg(), "SELECT id, nom FROM mg_produits ORDER BY nom");
}

function stock_magasin($q)
{
    $like = '%' . $q . '%';
    return lire(mg(),
        "SELECT p.id, p.nom, IFNULL(s.stock, 0) AS stock
         FROM mg_produits p LEFT JOIN v_mg_stock s ON s.produit_id = p.id
         WHERE p.nom LIKE ? ORDER BY p.nom LIMIT 600", 's', array($like));
}

function stock_d_un_article($pid)
{
    $r = lire(mg(), "SELECT IFNULL(SUM(quantite_signee), 0) AS s FROM mg_mouvements WHERE produit_id = ?", 'i', array($pid));
    return (float)$r[0]['s'];
}

// Comptage physique : on enregistre l'ÉCART entre le comptage et le stock calculé
function faire_inventaire($user, $in)
{
    $session = isset($in['session_uuid']) ? $in['session_uuid'] : '';
    if (!uuid_valide($session)) { erreur('session_uuid invalide'); }
    $motif = isset($in['motif']) ? substr($in['motif'], 0, 200) : 'Inventaire physique';
    $out = array();
    foreach ((isset($in['lignes']) ? $in['lignes'] : array()) as $l) {
        $pid = (int)$l['produit_id'];
        $compte = nombre(isset($l['quantite']) ? $l['quantite'] : null);
        $p = produit_connu($pid);
        if (!$p || $compte === null || $compte < 0) { $out[] = array('produit_id' => $pid, 'statut' => 'refuse'); continue; }
        $u = uuid_depuis($session . '-' . $pid);
        if (lire(mg(), "SELECT id FROM mg_mouvements WHERE uuid = ?", 's', array($u))) { $out[] = array('produit_id' => $pid, 'statut' => 'deja'); continue; }
        $delta = round($compte - stock_d_un_article($pid), 2);
        if (abs($delta) < 0.005) { $out[] = array('produit_id' => $pid, 'statut' => 'identique'); continue; }
        ecrire(mg(), "INSERT INTO mg_mouvements (uuid, user_id, type, sens, produit_id, produit_nom, quantite, motif, cree_le_telephone)
                      VALUES (?,?,?,?,?,?,?,?,NOW())",
               'sisiisds', array($u, $user['id'], 'inventaire', $delta > 0 ? 1 : -1, $pid, $p['nom'], abs($delta), $motif));
        $out[] = array('produit_id' => $pid, 'statut' => 'ok', 'ecart' => $delta);
    }
    return $out;
}

function historique($g)
{
    $w = array('1=1'); $t = ''; $p = array();
    $dateOk = function ($d) { return preg_match('/^\d{4}-\d{2}-\d{2}$/', $d); };
    if (!empty($g['du']) && $dateOk($g['du'])) { $w[] = 'm.cree_le_serveur >= ?'; $t .= 's'; $p[] = $g['du'] . ' 00:00:00'; }
    if (!empty($g['au']) && $dateOk($g['au'])) { $w[] = 'm.cree_le_serveur <= ?'; $t .= 's'; $p[] = $g['au'] . ' 23:59:59'; }
    if (!empty($g['user_id']))    { $w[] = 'm.user_id = ?';          $t .= 'i'; $p[] = (int)$g['user_id']; }
    if (!empty($g['produit_id'])) { $w[] = 'm.produit_id = ?';       $t .= 'i'; $p[] = (int)$g['produit_id']; }
    if (!empty($g['type']))       { $w[] = 'm.type = ?';             $t .= 's'; $p[] = $g['type']; }
    if (!empty($g['bordereau']))  { $w[] = 'b.numero = ?';           $t .= 's'; $p[] = $g['bordereau']; }
    $limite = min(1000, max(1, (int)(isset($g['limite']) ? $g['limite'] : 200)));
    $from = "FROM mg_mouvements m JOIN mg_users u ON u.id = m.user_id LEFT JOIN mg_bordereaux b ON b.id = m.bordereau_id
             LEFT JOIN mg_substitutions su ON su.id = m.substitution_id";
    $where = implode(' AND ', $w);
    // solde après chaque geste : seulement quand on regarde un seul article
    $solde = !empty($g['produit_id'])
        ? ", (SELECT SUM(x.quantite_signee) FROM mg_mouvements x WHERE x.produit_id = m.produit_id AND x.id <= m.id) AS solde" : '';
    $mouvements = lire(mg(),
        "SELECT m.id, m.cree_le_serveur AS date_serveur, m.cree_le_telephone AS date_telephone, u.nom AS magasinier, m.type,
                m.produit_id, m.produit_nom, m.quantite_signee AS quantite, b.type AS bordereau_type, b.numero AS bordereau, b.client_nom, m.motif,
                m.substitution_id, m.annule_mouvement_id, su.produit_prevu_nom AS remplace $solde
         $from WHERE $where ORDER BY m.id DESC LIMIT $limite", $t, $p);
    $resume = lire(mg(),
        "SELECT m.type, COUNT(*) AS nb, SUM(m.quantite_signee) AS qte $from WHERE $where GROUP BY m.type", $t, $p);
    $out = array('mouvements' => $mouvements, 'resume' => $resume, 'limite' => $limite);
    if (!empty($g['produit_id'])) {
        $pr = lire(mg(), "SELECT p.id, p.nom, IFNULL(s.stock, 0) AS stock FROM mg_produits p LEFT JOIN v_mg_stock s ON s.produit_id = p.id WHERE p.id = ?", 'i', array((int)$g['produit_id']));
        $out['produit'] = $pr ? $pr[0] : null;
    }
    return $out;
}

function resume_jour($jour)
{
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $jour)) { erreur('Date invalide'); }
    return array(
        'ok' => true, 'jour' => $jour,
        'articles' => lire(mg(), "SELECT produit_id, produit_nom, arrivages, sorties, retours FROM v_mg_resume_jour WHERE jour = ? ORDER BY produit_nom", 's', array($jour)),
        'par_magasinier' => lire(mg(), "SELECT magasinier, type, nb_mouvements, quantite_totale FROM v_mg_activite_par_user WHERE jour = ? ORDER BY magasinier, type", 's', array($jour)),
        'stock_actuel_articles_du_jour' => lire(mg(),
            "SELECT s.produit_id, s.produit_nom, s.stock FROM v_mg_stock s
             WHERE s.produit_id IN (SELECT produit_id FROM v_mg_resume_jour WHERE jour = ?) ORDER BY s.produit_nom", 's', array($jour))
    );
}

// Somme par article, indexée par id
function par_article($rows, $cleId, $cleVal)
{
    $o = array();
    foreach ($rows as $r) { $o[(int)$r[$cleId]] = (float)$r[$cleVal]; }
    return $o;
}

// Rapprochement : pourquoi le stock du magasin diffère de celui de la base de vente
function rapprochement()
{
    $depNum = (int)param('depart_numero_facture');
    $depDate = param('depart_date');
    if ($depNum <= 0) { erreur("Le départ du stock n'est pas encore fixé (admin_depart)", 409); }
    $v = vente();

    $base = array(); $noms = array();
    foreach (lire($v, "SELECT ID, ProductName, Stock FROM tblproducts") as $r) { $base[(int)$r['ID']] = (float)$r['Stock']; $noms[(int)$r['ID']] = $r['ProductName']; }

    $facture = array();
    foreach (array('tblcart', 'tblcreditcart') as $t) {
        foreach (lire($v, "SELECT ProductId AS pid, SUM(ProductQty) AS q FROM $t WHERE IsCheckOut = 1 AND CAST(BillingId AS UNSIGNED) >= ? GROUP BY ProductId", 'i', array($depNum)) as $r) {
            $pid = (int)$r['pid']; $facture[$pid] = (isset($facture[$pid]) ? $facture[$pid] : 0) + (float)$r['q'];
        }
    }
    $arrBase = par_article(lire($v, "SELECT ProductID AS pid, SUM(Quantity) AS q FROM tblproductarrivals WHERE ArrivalDate >= ? GROUP BY ProductID", 's', array($depDate)), 'pid', 'q');
    $retBase = par_article(lire($v, "SELECT ProductID AS pid, SUM(Quantity) AS q FROM tblreturns WHERE ReturnDate >= ? GROUP BY ProductID", 's', array($depDate)), 'pid', 'q');

    // côté magasin : les annulations sont rattachées au type du geste annulé
    $mgType = array();
    foreach (lire(mg(),
        "SELECT m.produit_id AS pid,
                COALESCE(o.type, IF(m.type = 'correction' AND m.ligne_id IS NOT NULL, IF(bb.type = 'vente', 'sortie', 'arrivage'), m.type)) AS t,
                SUM(m.quantite_signee) AS s
         FROM mg_mouvements m LEFT JOIN mg_mouvements o ON o.id = m.annule_mouvement_id LEFT JOIN mg_bordereaux bb ON bb.id = m.bordereau_id
         GROUP BY m.produit_id, COALESCE(o.type, IF(m.type = 'correction' AND m.ligne_id IS NOT NULL, IF(bb.type = 'vente', 'sortie', 'arrivage'), m.type))") as $r) {
        $mgType[(int)$r['pid']][$r['t']] = (float)$r['s'];
        if (!isset($noms[(int)$r['pid']])) { $noms[(int)$r['pid']] = '#' . $r['pid']; }
    }
    $stockMg = par_article(lire(mg(), "SELECT produit_id AS pid, stock AS s FROM v_mg_stock", '', array()), 'pid', 's');

    $subs = array();
    foreach (lire(mg(), "SELECT produit_prevu_id AS a, produit_servi_id AS b, quantite FROM mg_substitutions WHERE statut <> 'traite'") as $s) {
        $subs[(int)$s['a']] = (isset($subs[(int)$s['a']]) ? $subs[(int)$s['a']] : 0) + (float)$s['quantite'];
        $subs[(int)$s['b']] = (isset($subs[(int)$s['b']]) ? $subs[(int)$s['b']] : 0) - (float)$s['quantite'];
    }

    $ids = array_unique(array_merge(array_keys($base), array_keys($stockMg)));
    $out = array();
    foreach ($ids as $pid) {
        $t = isset($mgType[$pid]) ? $mgType[$pid] : array();
        $sMg = isset($stockMg[$pid]) ? $stockMg[$pid] : 0.0;
        $sBase = isset($base[$pid]) ? $base[$pid] : 0.0;
        $sortiesMg = -1 * (isset($t['sortie']) ? $t['sortie'] : 0.0);      // positif
        $arrMg = isset($t['arrivage']) ? $t['arrivage'] : 0.0;
        $retMg = isset($t['retour']) ? $t['retour'] : 0.0;
        $nonServiTotal = (isset($facture[$pid]) ? $facture[$pid] : 0.0) - $sortiesMg;
        $subsP = isset($subs[$pid]) ? $subs[$pid] : 0.0;
        $nonRecu = (isset($arrBase[$pid]) ? $arrBase[$pid] : 0.0) - $arrMg;
        $retDiff = $retMg - (isset($retBase[$pid]) ? $retBase[$pid] : 0.0);
        $inexplique = ($sMg - $sBase) - $nonServiTotal + $nonRecu - $retDiff;
        $ligne = array(
            'produit_id' => $pid, 'produit' => isset($noms[$pid]) ? $noms[$pid] : '#' . $pid,
            'stock_magasin' => round($sMg, 2), 'stock_base' => round($sBase, 2), 'ecart' => round($sMg - $sBase, 2),
            'facture_non_servi' => round($nonServiTotal - $subsP, 2), 'substitutions_en_attente' => round($subsP, 2),
            'arrive_non_recu' => round($nonRecu, 2), 'retours_non_alignes' => round($retDiff, 2),
            'inexplique' => round($inexplique, 2));
        if (abs($ligne['ecart']) > 0.004 || abs($ligne['inexplique']) > 0.004 || abs($nonServiTotal) > 0.004 || abs($nonRecu) > 0.004) { $out[] = $ligne; }
    }
    usort($out, function ($a, $b) { return abs($b['inexplique']) <=> abs($a['inexplique']); });
    return $out;
}

// Départ : le stock du magasin devient égal à celui de la base de vente (à faire quand tout est aligné)
function fixer_depart($in)
{
    $force = !empty($in['force']);
    if (param('depart_fait') === '1' && !$force) { erreur('Le départ a déjà été fixé', 409); }
    $v = vente();
    $max = lire($v, "SELECT MAX(CAST(BillingNumber AS UNSIGNED)) AS m FROM tblcustomer");
    $num = !empty($in['depart_numero_facture']) ? (int)$in['depart_numero_facture'] : ((int)$max[0]['m'] + 1);
    $date = !empty($in['depart_date']) ? $in['depart_date'] : date('Y-m-d');
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) { erreur('depart_date invalide'); }

    // compte technique qui signe le stock de départ
    $u = lire(mg(), "SELECT id FROM mg_users WHERE nom = 'DEPART'");
    if ($u) { $uid = (int)$u[0]['id']; }
    else { $uid = (int)ecrire(mg(), "INSERT INTO mg_users (nom, code_hash, actif) VALUES ('DEPART', ?, 0)", 's', array(password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT)))['id']; }

    catalogue();
    $n = 0;
    mg()->begin_transaction();
    try {
        foreach (lire($v, "SELECT ID, ProductName, Stock FROM tblproducts") as $p) {
            $pid = (int)$p['ID'];
            ecrire(mg(), "INSERT INTO mg_depart (produit_id, stock_base) VALUES (?, ?) ON DUPLICATE KEY UPDATE stock_base = VALUES(stock_base), pris_le = NOW()", 'id', array($pid, (float)$p['Stock']));
            $delta = round((float)$p['Stock'] - stock_d_un_article($pid), 2);
            if (abs($delta) < 0.005) { continue; }
            ecrire(mg(), "INSERT INTO mg_mouvements (uuid, user_id, type, sens, produit_id, produit_nom, quantite, motif, cree_le_telephone)
                          VALUES (?,?,?,?,?,?,?,?,NOW())",
                   'sisiisds', array(uuid_depuis('depart-' . date('YmdHis') . '-' . $pid), $uid, 'inventaire', $delta > 0 ? 1 : -1, $pid, $p['ProductName'], abs($delta), 'Stock de départ'));
            $n++;
        }
        foreach (array('depart_numero_facture' => (string)$num, 'depart_date' => $date, 'depart_fait' => '1') as $k => $val) {
            ecrire(mg(), "INSERT INTO mg_parametres (cle, valeur) VALUES (?, ?) ON DUPLICATE KEY UPDATE valeur = VALUES(valeur)", 'ss', array($k, $val));
        }
        mg()->commit();
    } catch (Exception $e) { mg()->rollback(); throw $e; }
    return array('articles_initialises' => $n, 'depart_numero_facture' => $num, 'depart_date' => $date);
}
