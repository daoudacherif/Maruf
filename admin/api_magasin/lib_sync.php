<?php
// Enregistrement des gestes du magasinier envoyés par le téléphone.
// Chaque geste porte un uuid créé sur le téléphone : renvoyer deux fois le
// même geste (réseau coupé, nouvel essai) ne crée jamais de doublon.

function produit_connu($pid)
{
    $r = lire(mg(), "SELECT id, nom FROM mg_produits WHERE id = ?", 'i', array($pid));
    if ($r) { return $r[0]; }
    $v = lire(vente(), "SELECT ID, ProductName FROM tblproducts WHERE ID = ?", 'i', array($pid));
    if (!$v) { return null; }
    ecrire(mg(), "INSERT INTO mg_produits (id, nom) VALUES (?, ?) ON DUPLICATE KEY UPDATE nom = VALUES(nom)", 'is', array($pid, $v[0]['ProductName']));
    return array('id' => $pid, 'nom' => $v[0]['ProductName']);
}

function traite_ligne($ligneId)
{
    $r = lire(mg(), "SELECT bordereau_id, produit_id, quantite_prevue, quantite_traitee FROM v_mg_lignes_avancement WHERE ligne_id = ?", 'i', array($ligneId));
    return $r ? $r[0] : null;
}

function traiter_synchro($user, $in)
{
    $mg = mg();
    $res = array('substitutions' => array(), 'mouvements' => array(), 'clotures' => array());
    $touches = array();

    $mg->begin_transaction();
    try {
        // 1) substitutions d'abord (les mouvements peuvent s'y référer)
        $subIds = array();
        foreach ((isset($in['substitutions']) ? $in['substitutions'] : array()) as $s) {
            $u = isset($s['uuid']) ? $s['uuid'] : '';
            if (!uuid_valide($u)) { $res['substitutions'][] = array('uuid' => $u, 'statut' => 'refuse', 'raison' => 'uuid invalide'); continue; }
            $ex = lire($mg, "SELECT id FROM mg_substitutions WHERE uuid = ?", 's', array($u));
            if ($ex) { $subIds[$u] = (int)$ex[0]['id']; $res['substitutions'][] = array('uuid' => $u, 'statut' => 'deja'); continue; }
            $lg = traite_ligne((int)$s['ligne_id']);
            $pr = produit_connu((int)$s['produit_prevu_id']);
            $sv = produit_connu((int)$s['produit_servi_id']);
            $q = nombre(isset($s['quantite']) ? $s['quantite'] : null);
            if (!$lg || !$pr || !$sv || $q === null || $q <= 0 || (int)$lg['bordereau_id'] !== (int)$s['bordereau_id']) {
                $res['substitutions'][] = array('uuid' => $u, 'statut' => 'refuse', 'raison' => 'données incohérentes'); continue;
            }
            $r = ecrire($mg, "INSERT INTO mg_substitutions (uuid, bordereau_id, ligne_id, produit_prevu_id, produit_prevu_nom, produit_servi_id, produit_servi_nom, quantite, user_id, note)
                              VALUES (?,?,?,?,?,?,?,?,?,?)",
                        'siiisisdis', array($u, (int)$s['bordereau_id'], (int)$s['ligne_id'], $pr['id'], $pr['nom'], $sv['id'], $sv['nom'], $q, $user['id'],
                                            isset($s['note']) ? substr($s['note'], 0, 250) : null));
            $subIds[$u] = (int)$r['id'];
            $res['substitutions'][] = array('uuid' => $u, 'statut' => 'ok');
        }

        // 2) mouvements
        foreach ((isset($in['mouvements']) ? $in['mouvements'] : array()) as $m) {
            $res['mouvements'][] = un_mouvement($user, $m, $subIds, $touches);
        }

        // 3) clôtures demandées par le magasinier (bouton "Terminé")
        foreach ((isset($in['clotures']) ? $in['clotures'] : array()) as $c) {
            $bid = (int)(isset($c['bordereau_id']) ? $c['bordereau_id'] : 0);
            $b = lire($mg, "SELECT statut FROM mg_bordereaux WHERE id = ?", 'i', array($bid));
            if (!$b) { $res['clotures'][] = array('bordereau_id' => $bid, 'statut' => 'refuse'); continue; }
            ecrire($mg, "UPDATE mg_bordereaux SET statut = 'termine', termine_par = ?, termine_le = NOW() WHERE id = ? AND statut <> 'termine'", 'ii', array($user['id'], $bid));
            $res['clotures'][] = array('bordereau_id' => $bid, 'statut' => 'ok');
        }

        foreach (array_keys($touches) as $bid) { recalculer_statut($bid, $user['id']); }
        $mg->commit();
    } catch (Exception $e) {
        $mg->rollback();
        throw $e;
    }
    return $res;
}

// Retire une quantité déjà traitée sur une ligne de bordereau (jamais plus que ce qui a été servi pour cet article).
// Vente : l'article revient en stock. 'retour' = après clôture (retour client), 'correction' = avant clôture.
function retrait_ligne($user, $m, $type, $u, $date, $motif, &$touches, $sortie)
{
    $mg = mg();
    $q = nombre(isset($m['quantite']) ? $m['quantite'] : null);
    $bid = (int)(isset($m['bordereau_id']) ? $m['bordereau_id'] : 0);
    $lid = (int)(isset($m['ligne_id']) ? $m['ligne_id'] : 0);
    $p = produit_connu((int)(isset($m['produit_id']) ? $m['produit_id'] : 0));
    $lg = $lid ? traite_ligne($lid) : null;
    if ($q === null || $q <= 0 || !$p || !$lg || (int)$lg['bordereau_id'] !== $bid) { return $sortie('refuse', 'données incohérentes'); }
    $bt = lire($mg, "SELECT type FROM mg_bordereaux WHERE id = ?", 'i', array($bid));
    $vente = ($bt && $bt[0]['type'] === 'vente');
    if ($type === 'retour' && !$vente) { return $sortie('refuse', 'un retour ne concerne qu\'une facture'); }
    $r = lire($mg, "SELECT IFNULL(SUM(quantite_signee), 0) AS s FROM mg_mouvements
                    WHERE bordereau_id = ? AND ligne_id = ? AND produit_id = ? AND type IN ('sortie','arrivage','correction','retour')",
              'iii', array($bid, $lid, (int)$p['id']));
    $net = (float)$r[0]['s'] * ($vente ? -1 : 1);
    if ($q > $net + 0.0001) { return $sortie('refuse', 'plus que ce qui a été servi', array('deja_traitee' => $net)); }

    ecrire($mg, "INSERT INTO mg_mouvements (uuid, user_id, type, sens, produit_id, produit_nom, quantite, bordereau_id, ligne_id, motif, cree_le_telephone)
                 VALUES (?,?,?,?,?,?,?,?,?,?,?)",
           'sisiisdiiss', array($u, $user['id'], $type, $vente ? 1 : -1, (int)$p['id'], $p['nom'], $q, $bid, $lid,
                                $motif ? $motif : ($type === 'retour' ? 'Retour client' : 'Correction'), $date));
    // article servi à la place d'un autre : la substitution suit la quantité
    if ((int)$p['id'] !== (int)$lg['produit_id']) {
        $reste = $q;
        foreach (lire($mg, "SELECT id, quantite FROM mg_substitutions WHERE ligne_id = ? AND produit_servi_id = ? AND quantite > 0 ORDER BY id DESC", 'ii', array($lid, (int)$p['id'])) as $s) {
            if ($reste <= 0.0001) { break; }
            $t = min($reste, (float)$s['quantite']);
            $nq = round((float)$s['quantite'] - $t, 2);
            ecrire($mg, "UPDATE mg_substitutions SET quantite = ?, statut = IF(? <= 0.0001, 'traite', statut), note = IF(? <= 0.0001, 'Annulée', note) WHERE id = ?", 'dddi', array($nq, $nq, $nq, (int)$s['id']));
            $reste -= $t;
        }
    }
    $touches[$bid] = true;
    return $sortie('ok');
}

function un_mouvement($user, $m, $subIds, &$touches)
{
    $mg = mg();
    $u = isset($m['uuid']) ? $m['uuid'] : '';
    $sortie = function ($statut, $raison = '', $extra = array()) use ($u) {
        return array_merge(array('uuid' => $u, 'statut' => $statut, 'raison' => $raison), $extra);
    };
    if (!uuid_valide($u)) { return $sortie('refuse', 'uuid invalide'); }
    if (lire($mg, "SELECT id FROM mg_mouvements WHERE uuid = ?", 's', array($u))) { return $sortie('deja'); }

    $type = isset($m['type']) ? $m['type'] : '';
    $date = isset($m['date_tel']) && strtotime($m['date_tel']) ? date('Y-m-d H:i:s', strtotime($m['date_tel'])) : date('Y-m-d H:i:s');
    $motif = isset($m['motif']) ? substr($m['motif'], 0, 250) : null;

    // --- Retrait de quantité sur une ligne (décocher / diminuer / retour client sur un bordereau) ---
    if (($type === 'correction' && empty($m['annule_uuid'])) || ($type === 'retour' && !empty($m['ligne_id']))) {
        return retrait_ligne($user, $m, $type, $u, $date, $motif, $touches, $sortie);
    }

    // --- Annulation d'un mouvement précédent : crée le mouvement inverse ---
    if ($type === 'correction') {
        $au = isset($m['annule_uuid']) ? $m['annule_uuid'] : '';
        $o = lire($mg, "SELECT id, produit_id, produit_nom, quantite, sens, bordereau_id, ligne_id, substitution_id FROM mg_mouvements WHERE uuid = ?", 's', array($au));
        if (!$o) { return $sortie('refuse', 'mouvement à annuler introuvable (pas encore envoyé ?)'); }
        $o = $o[0];
        if (lire($mg, "SELECT id FROM mg_mouvements WHERE annule_mouvement_id = ?", 'i', array((int)$o['id']))) { return $sortie('refuse', 'déjà annulé'); }
        $sens = -1 * (int)$o['sens'];
        $r = ecrire($mg, "INSERT INTO mg_mouvements (uuid, user_id, type, sens, produit_id, produit_nom, quantite, bordereau_id, ligne_id, substitution_id, annule_mouvement_id, motif, cree_le_telephone)
                          VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)",
                    'sisiisdiiiiss', array($u, $user['id'], 'correction', $sens, (int)$o['produit_id'], $o['produit_nom'], (float)$o['quantite'],
                        $o['bordereau_id'] === null ? null : (int)$o['bordereau_id'], $o['ligne_id'] === null ? null : (int)$o['ligne_id'],
                        $o['substitution_id'] === null ? null : (int)$o['substitution_id'], (int)$o['id'], $motif ? $motif : 'Annulation', $date));
        if ($o['bordereau_id'] !== null) { $touches[(int)$o['bordereau_id']] = true; }
        return $sortie('ok');
    }

    $sensParType = array('arrivage' => 1, 'sortie' => -1, 'retour' => 1);
    if (!isset($sensParType[$type])) { return $sortie('refuse', 'type de geste inconnu'); }
    $sens = $sensParType[$type];
    $q = nombre(isset($m['quantite']) ? $m['quantite'] : null);
    if ($q === null || $q <= 0 || $q > 1000000) { return $sortie('refuse', 'quantité invalide'); }
    $p = produit_connu((int)(isset($m['produit_id']) ? $m['produit_id'] : 0));
    if (!$p) { return $sortie('refuse', 'article inconnu'); }

    $bid = isset($m['bordereau_id']) && $m['bordereau_id'] ? (int)$m['bordereau_id'] : null;
    $lid = isset($m['ligne_id']) && $m['ligne_id'] ? (int)$m['ligne_id'] : null;
    $subId = null;

    if ($lid !== null) {
        if ($type === 'retour') { return $sortie('refuse', 'un retour ne se rattache pas à une ligne'); }
        $lg = traite_ligne($lid);
        if (!$lg || (int)$lg['bordereau_id'] !== $bid) { return $sortie('refuse', 'ligne inconnue'); }
        $bt = lire($mg, "SELECT type FROM mg_bordereaux WHERE id = ?", 'i', array($bid));
        if (($bt[0]['type'] === 'vente' && $type !== 'sortie') || ($bt[0]['type'] === 'arrivage' && $type !== 'arrivage')) {
            return $sortie('refuse', 'geste incompatible avec ce bordereau');
        }
        if ((int)$lg['produit_id'] !== (int)$p['id']) {
            // article différent de celui du bordereau : uniquement via une substitution enregistrée
            $su = isset($m['substitution_uuid']) ? $m['substitution_uuid'] : '';
            if ($type !== 'sortie' || !isset($subIds[$su])) { return $sortie('refuse', 'article différent : enregistrez une substitution'); }
            $subId = $subIds[$su];
        }
        $reste = (float)$lg['quantite_prevue'] - (float)$lg['quantite_traitee'];
        if ($q > $reste + 0.0001) {
            return $sortie('refuse', 'depassement', array('prevue' => (float)$lg['quantite_prevue'], 'deja_traitee' => (float)$lg['quantite_traitee']));
        }
        $touches[$bid] = true;
    } elseif ($bid !== null) {
        if (!lire($mg, "SELECT id FROM mg_bordereaux WHERE id = ?", 'i', array($bid))) { return $sortie('refuse', 'bordereau inconnu'); }
    }

    ecrire($mg, "INSERT INTO mg_mouvements (uuid, user_id, type, sens, produit_id, produit_nom, quantite, bordereau_id, ligne_id, substitution_id, motif, cree_le_telephone)
                 VALUES (?,?,?,?,?,?,?,?,?,?,?,?)",
           'sisiisdiiiss', array($u, $user['id'], $type, $sens, (int)$p['id'], $p['nom'], $q, $bid, $lid, $subId, $motif, $date));
    return $sortie('ok');
}
