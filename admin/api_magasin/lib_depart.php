<?php
// Départ du magasin à partir d'un COMPTAGE physique, puis reprise des mouvements faits depuis ce comptage.
//   stock au comptage = (comptage saisi, sinon stock actuel de la base + ventes - arrivages - retours faits depuis)
//   puis on rejoue : - ventes + arrivages + retours  => stock actuel du magasin.
// Sans 'appliquer' : simple simulation (rien n'est écrit).

function compte_technique($nom)
{
    $u = lire(mg(), "SELECT id FROM mg_users WHERE nom = ?", 's', array($nom));
    if ($u) { return (int)$u[0]['id']; }
    $r = ecrire(mg(), "INSERT INTO mg_users (nom, code_hash, actif) VALUES (?, ?, 0)", 'ss', array($nom, password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT)));
    return (int)$r['id'];
}

function somme_par_produit($rows)
{
    $o = array();
    foreach ($rows as $r) { $o[(int)$r['pid']] = (isset($o[(int)$r['pid']]) ? $o[(int)$r['pid']] : 0) + (float)$r['q']; }
    return $o;
}

function fixer_depart_comptage($in)
{
    $dateC = isset($in['date_comptage']) ? $in['date_comptage'] : '';
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateC)) { erreur('date_comptage invalide (format AAAA-MM-JJ)'); }
    $heure = (isset($in['heure_comptage']) && preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $in['heure_comptage'])) ? $in['heure_comptage'] : '23:59:59';
    if (strlen($heure) === 5) { $heure .= ':00'; }
    $dtC = $dateC . ' ' . $heure;
    $suivant = date('Y-m-d', strtotime($dateC . ' +1 day'));
    $appliquer = !empty($in['appliquer']);
    if ($appliquer && param('depart_fait') === '1' && empty($in['force'])) {
        erreur("Le départ a déjà été fixé. Videz d'abord le magasin (vider_magasin.sql).", 409);
    }

    $v = vente();
    $m = lire($v, "SELECT MAX(CAST(BillingNumber AS UNSIGNED)) AS m FROM tblcustomer");
    $maxNum = (int)$m[0]['m'];
    if (!empty($in['premiere_facture'])) {
        $num = (int)$in['premiere_facture'];
    } else {
        // Fenêtre des 300 derniers numéros : une vieille facture modifiée récemment (la date se met à jour toute seule) ne doit pas passer pour « la 1re après le comptage »
        $r = lire($v, "SELECT MIN(CAST(BillingNumber AS UNSIGNED)) AS n FROM tblcustomer WHERE BillingDate > ? AND CAST(BillingNumber AS UNSIGNED) >= ?", 'si', array($dtC, max(0, $maxNum - 300)));
        $num = ($r && $r[0]['n'] !== null) ? (int)$r[0]['n'] : $maxNum + 1;
    }

    $sans = !empty($in['sans_reprise']);
    if ($sans) { $num = $maxNum + 1; } // départ vierge : toutes les factures existantes sont « avant », rien n'est repris

    // mouvements de la base de vente faits depuis le comptage
    $fact = array();
    foreach (array('tblcart', 'tblcreditcart') as $t) {
        foreach (lire($v, "SELECT ProductId AS pid, SUM(ProductQty) AS q FROM $t WHERE IsCheckOut = 1 AND CAST(BillingId AS UNSIGNED) >= ? AND CAST(BillingId AS UNSIGNED) <= ? GROUP BY ProductId", 'ii', array($num, $maxNum)) as $x) {
            $p = (int)$x['pid']; $fact[$p] = (isset($fact[$p]) ? $fact[$p] : 0) + (float)$x['q'];
        }
    }
    $arr = somme_par_produit(lire($v, "SELECT ProductID AS pid, SUM(Quantity) AS q FROM tblproductarrivals WHERE ArrivalDate >= ? GROUP BY ProductID", 's', array($suivant)));
    $ret = somme_par_produit(lire($v, "SELECT ProductID AS pid, SUM(Quantity) AS q FROM tblreturns WHERE ReturnDate > ? GROUP BY ProductID", 's', array($dtC)));
    if ($sans) { $arr = array(); $ret = array(); }
    $notes = array_column(lire($v, "SELECT DISTINCT DeliveryNote AS n FROM tblproductarrivals WHERE ArrivalDate >= ? AND DeliveryNote IS NOT NULL AND DeliveryNote <> ''", 's', array($suivant)), 'n');
    if ($sans) { $notes = array(); }
    $compte = array();
    foreach (lire(mg(), "SELECT produit_id, quantite FROM mg_stock_compte") as $c) { $compte[(int)$c['produit_id']] = (float)$c['quantite']; }

    $lignes = array(); $negatifs = array(); $ecarts = array(); $touches = 0;
    foreach (lire($v, "SELECT ID, ProductName, Stock FROM tblproducts ORDER BY ProductName") as $p) {
        $pid = (int)$p['ID'];
        $f = isset($fact[$pid]) ? $fact[$pid] : 0; $a = isset($arr[$pid]) ? $arr[$pid] : 0; $r = isset($ret[$pid]) ? $ret[$pid] : 0;
        $now = (float)$p['Stock'];
        $debut = isset($compte[$pid]) ? $compte[$pid] : $now + $f - $a - $r;
        $fin = $debut - $f + $a + $r;
        $lignes[] = array('pid' => $pid, 'nom' => $p['ProductName'], 'now' => $now, 'f' => $f, 'a' => $a, 'r' => $r, 'debut' => $debut, 'fin' => $fin);
        if ($f || $a || $r) { $touches++; }
        if ($debut < -0.0001) { $negatifs[] = array('produit' => $p['ProductName'], 'stock_au_comptage' => round($debut, 2), 'stock_base_actuel' => $now, 'vendu' => $f, 'arrive' => $a, 'retours' => $r); }
        if (abs($fin - $now) > 0.005) { $ecarts[] = array('produit' => $p['ProductName'], 'comptage' => isset($compte[$pid]) ? $compte[$pid] : null, 'stock_magasin_apres_reprise' => round($fin, 2), 'stock_base_actuel' => $now, 'ecart' => round($fin - $now, 2)); }
    }
    $premieres = lire($v, "SELECT BillingNumber AS numero, BillingDate AS date_facture, CustomerName AS client FROM tblcustomer WHERE CAST(BillingNumber AS UNSIGNED) >= ? ORDER BY CAST(BillingNumber AS UNSIGNED) LIMIT 8", 'i', array($num));
    $avant = lire($v, "SELECT BillingNumber AS numero, BillingDate AS date_facture FROM tblcustomer WHERE CAST(BillingNumber AS UNSIGNED) < ? ORDER BY CAST(BillingNumber AS UNSIGNED) DESC LIMIT 3", 'i', array($num));

    $res = array('simulation' => !$appliquer, 'comptage' => $dtC, 'premiere_facture_apres_comptage' => $num, 'derniere_facture_reprise' => $maxNum,
                 'nb_factures_reprises' => max(0, $maxNum - $num + 1), 'arrivages_repris' => $notes, 'articles_touches' => $touches,
                 'dernieres_factures_avant' => $avant, 'premieres_factures_reprises' => $premieres,
                 'stock_negatif_au_comptage' => $negatifs, 'ecarts_comptage_contre_base' => $ecarts);
    $res['alerte'] = ($res['nb_factures_reprises'] > 300) ? ("Anormal : " . $res['nb_factures_reprises'] . " factures seraient reprises. Vérifiez la date et l'heure du comptage, ou indiquez vous-même le n° de la 1re facture.") : null;
    if (!$appliquer) { return $res; }
    if ($res['alerte'] && empty($in['force'])) { erreur($res['alerte'] . " Rien n'a été écrit.", 409); }

    catalogue();
    $uDep = compte_technique('DEPART'); $uRep = compte_technique('REPRISE');
    $mot = "Reprise des mouvements faits depuis le comptage du " . date('d/m/Y', strtotime($dateC)) . " (factures n° $num à $maxNum)";
    $ins = "INSERT INTO mg_mouvements (uuid, user_id, type, sens, produit_id, produit_nom, quantite, motif, cree_le_telephone) VALUES (?,?,?,?,?,?,?,?,NOW())";
    $nMv = 0;
    mg()->begin_transaction();
    try {
        foreach ($lignes as $l) {
            $pid = $l['pid']; $nom = substr($l['nom'], 0, 200);
            ecrire(mg(), "INSERT INTO mg_depart (produit_id, stock_base) VALUES (?, ?) ON DUPLICATE KEY UPDATE stock_base = VALUES(stock_base), pris_le = NOW()", 'id', array($pid, $l['now']));
            $u = uuid_depuis('depart-compte-' . $dateC . '-' . $pid);
            if (abs($l['debut']) > 0.004 && !lire(mg(), "SELECT id FROM mg_mouvements WHERE uuid = ?", 's', array($u))) {
                ecrire(mg(), $ins, 'sisiisds', array($u, $uDep, 'inventaire', $l['debut'] > 0 ? 1 : -1, $pid, $nom, abs($l['debut']), 'Stock de départ (comptage du ' . date('d/m/Y', strtotime($dateC)) . ')'));
                $nMv++;
            }
            foreach (array(array('sortie', -1, $l['f']), array('arrivage', 1, $l['a']), array('retour', 1, $l['r'])) as $g) {
                if ($g[2] <= 0.004) { continue; }
                $u = uuid_depuis('reprise-' . $g[0] . '-' . $pid . '-' . $num);
                if (lire(mg(), "SELECT id FROM mg_mouvements WHERE uuid = ?", 's', array($u))) { continue; }
                ecrire(mg(), $ins, 'sisiisds', array($u, $uRep, $g[0], $g[1], $pid, $nom, $g[2], $mot));
                $nMv++;
            }
        }
        foreach ($notes as $n) { ecrire(mg(), "INSERT IGNORE INTO mg_reprise_docs (type, numero) VALUES ('arrivage', ?)", 's', array($n)); }
        $params = array('depart_numero_facture' => (string)$num, 'depart_date' => $suivant, 'depart_fait' => '1',
                        'reprise_jusqua_facture' => (string)$maxNum, 'depart_comptage' => $dtC);
        foreach ($params as $k => $val) {
            ecrire(mg(), "INSERT INTO mg_parametres (cle, valeur) VALUES (?, ?) ON DUPLICATE KEY UPDATE valeur = VALUES(valeur)", 'ss', array($k, $val));
        }
        mg()->commit();
    } catch (Exception $e) { mg()->rollback(); throw $e; }
    $res['mouvements_crees'] = $nMv;
    return $res;
}