<?php
// API du stock magasin. Appel : index.php?r=<route>
require __DIR__ . '/bootstrap.php';
require __DIR__ . '/lib_bordereau.php';
require __DIR__ . '/lib_sync.php';
require __DIR__ . '/lib_rapports.php';
require __DIR__ . '/lib_drive.php';
require __DIR__ . '/lib_depart.php';

$r = isset($_GET['r']) ? $_GET['r'] : '';
$post = ($_SERVER['REQUEST_METHOD'] === 'POST');

try {
    switch ($r) {

    case 'equipe': // liste des noms pour l'écran de connexion (aucune donnée sensible)
        reponse(array('ok' => true, 'equipe' => array_column(lire(mg(), "SELECT nom FROM mg_users WHERE actif = 1 ORDER BY nom"), 'nom')));

    case 'login':
        if (!$post) { erreur('POST attendu', 405); }
        $in = corps_json();
        $nom = isset($in['nom']) ? trim($in['nom']) : '';
        $code = isset($in['code']) ? (string)$in['code'] : '';
        $u = lire(mg(), "SELECT id, nom, code_hash, echecs, bloque_jusqua FROM mg_users WHERE nom = ? AND actif = 1", 's', array($nom));
        if ($u && $u[0]['bloque_jusqua'] && strtotime($u[0]['bloque_jusqua'] . ' UTC') > time()) {
            erreur('Compte bloqué quelques minutes après trop d\'essais', 429);
        }
        if (!$u || !password_verify($code, $u[0]['code_hash'])) {
            if ($u) {
                $e = (int)$u[0]['echecs'] + 1;
                ecrire(mg(), "UPDATE mg_users SET echecs = ?, bloque_jusqua = IF(? >= 5, DATE_ADD(NOW(), INTERVAL 15 MINUTE), NULL) WHERE id = ?", 'iii', array($e, $e, (int)$u[0]['id']));
            }
            sleep(1);
            erreur('Nom ou code incorrect', 401);
        }
        ecrire(mg(), "UPDATE mg_users SET echecs = 0, bloque_jusqua = NULL WHERE id = ?", 'i', array((int)$u[0]['id']));
        $tok = bin2hex(random_bytes(32));
        ecrire(mg(), "INSERT INTO mg_api_tokens (user_id, token_hash, appareil, expire_le) VALUES (?, ?, ?, DATE_ADD(NOW(), INTERVAL ? HOUR))",
               'issi', array((int)$u[0]['id'], hash('sha256', $tok), substr(isset($_SERVER['HTTP_USER_AGENT']) ? $_SERVER['HTTP_USER_AGENT'] : '', 0, 100), (int)$CFG['token_heures']));
        reponse(array('ok' => true, 'token' => $tok, 'nom' => $u[0]['nom']));

    case 'bordereau': // ouvrir un bordereau par son numéro (scan du QR)
        $u = utilisateur();
        $type = (isset($_GET['type']) && $_GET['type'] === 'arrivage') ? 'arrivage' : 'vente';
        reponse(charger_bordereau($type, isset($_GET['numero']) ? $_GET['numero'] : '', $u['id']));

    case 'bordereaux_en_cours': // les bordereaux commencés mais pas terminés
        utilisateur();
        reponse(array('ok' => true, 'bordereaux' => lire(mg(),
            "SELECT b.id, b.type, b.numero, b.client_nom, b.statut,
                    (SELECT COUNT(*) FROM v_mg_lignes_avancement a WHERE a.bordereau_id = b.id) AS lignes,
                    (SELECT COUNT(*) FROM v_mg_lignes_avancement a WHERE a.bordereau_id = b.id AND a.quantite_traitee >= a.quantite_prevue - 0.0001) AS lignes_finies
             FROM mg_bordereaux b WHERE b.statut IN ('en_cours','facture_modifiee') ORDER BY b.id DESC LIMIT 100")));

    case 'accepter_modification': // le magasinier accepte la version à jour de la facture
        $u = utilisateur();
        $in = corps_json();
        $bid = (int)(isset($in['bordereau_id']) ? $in['bordereau_id'] : 0);
        $b = lire(mg(), "SELECT type, numero FROM mg_bordereaux WHERE id = ?", 'i', array($bid));
        if (!$b) { erreur('Bordereau inconnu', 404); }
        $src = ($b[0]['type'] === 'vente') ? lignes_source_vente($b[0]['numero']) : lignes_source_arrivage($b[0]['numero']);
        $deja = array();
        foreach (lire(mg(), "SELECT id, source_ligne_id FROM mg_bordereau_lignes WHERE bordereau_id = ?", 'i', array($bid)) as $l) { $deja[(int)$l['source_ligne_id']] = (int)$l['id']; }
        foreach ($src as $l) {
            if (isset($deja[$l['id']])) {
                ecrire(mg(), "UPDATE mg_bordereau_lignes SET quantite_prevue = ? WHERE id = ?", 'di', array($l['qte'], $deja[$l['id']]));
            } else {
                inserer_lignes($bid, array($l));
            }
            unset($deja[$l['id']]);
        }
        foreach ($deja as $sid => $lid) { // ligne retirée de la facture : plus rien à servir
            ecrire(mg(), "UPDATE mg_bordereau_lignes SET quantite_prevue = 0 WHERE id = ?", 'i', array($lid));
        }
        ecrire(mg(), "UPDATE mg_bordereaux SET empreinte = ?, statut = 'en_cours' WHERE id = ?", 'si', array(empreinte_lignes($src), $bid));
        recalculer_statut($bid, $u['id']);
        reponse(donnees_bordereau($bid));

    case 'synchro': // envoi des gestes faits (même hors ligne)
        if (!$post) { erreur('POST attendu', 405); }
        $u = utilisateur();
        $corps = corps_json();
        // Un téléphone qui n'a pas connu la remise à zéro du magasin ne doit rien renvoyer (anciennes données de test)
        $epSrv = epoque_magasin();
        if ($epSrv !== null && (!isset($corps['epoque']) || $corps['epoque'] !== $epSrv)) {
            erreur('Le magasin a été remis à zéro : ce téléphone va effacer ses anciennes données.', 409);
        }
        $sortie = array('ok' => true, 'resultats' => traiter_synchro($u, $corps));
        if (!drive_actif()) { reponse($sortie); }
        // Drive : on met en file, on répond au téléphone, PUIS on envoie (Drive ne ralentit ni ne bloque jamais le magasinier)
        try { drive_mettre_en_file(); } catch (Exception $e) { error_log('Drive file: ' . $e->getMessage()); }
        reponse_puis_continuer($sortie);
        try { drive_traiter_file(3); } catch (Exception $e) { error_log('Drive envoi: ' . $e->getMessage()); }
        exit;

    case 'produits': // catalogue pour la recherche (mis en cache sur le téléphone)
        utilisateur();
        reponse(array('ok' => true, 'produits' => catalogue()));

    case 'stock':
        utilisateur();
        reponse(array('ok' => true, 'stock' => stock_magasin(isset($_GET['q']) ? trim($_GET['q']) : '')));

    case 'inventaire': // comptage physique : crée les écarts en mouvements 'inventaire'
        if (!$post) { erreur('POST attendu', 405); }
        $u = utilisateur();
        reponse(array('ok' => true, 'resultat' => faire_inventaire($u, corps_json())));

    case 'resume': // arrivages / sorties / retours du jour, par article et par magasinier
        utilisateur();
        reponse(resume_jour(isset($_GET['jour']) ? $_GET['jour'] : date('Y-m-d')));

    case 'mouvements': // historique complet, visible par tous les magasiniers
        utilisateur();
        reponse(array_merge(array('ok' => true), historique($_GET)));

    case 'substitutions':
        utilisateur();
        $st = isset($_GET['statut']) ? $_GET['statut'] : 'a_verifier';
        reponse(array('ok' => true, 'substitutions' => lire(mg(),
            "SELECT s.id, s.cree_le, b.numero AS bordereau, s.produit_prevu_nom, s.produit_servi_nom, s.quantite, u.nom AS magasinier, s.statut, s.remis_le, s.note
             FROM mg_substitutions s JOIN mg_bordereaux b ON b.id = s.bordereau_id JOIN mg_users u ON u.id = s.user_id
             WHERE s.statut = ? ORDER BY s.cree_le DESC LIMIT 500", 's', array($st))));

    case 'substitutions_statut': // remettre au comptable / marquer traité
        if (!$post) { erreur('POST attendu', 405); }
        $u = utilisateur();
        $in = corps_json();
        $statut = (isset($in['statut']) && $in['statut'] === 'traite') ? 'traite' : 'remis_comptable';
        $n = 0;
        foreach ((isset($in['ids']) ? $in['ids'] : array()) as $id) {
            $x = ecrire(mg(), "UPDATE mg_substitutions SET statut = ?, remis_le = IF(? = 'remis_comptable', NOW(), remis_le), remis_par = IF(? = 'remis_comptable', ?, remis_par) WHERE id = ?",
                        'sssii', array($statut, $statut, $statut, $u['id'], (int)$id));
            $n += $x['n'];
        }
        reponse(array('ok' => true, 'modifiees' => $n));

    case 'rapprochement': // fin de mois : stock du magasin contre stock de la base de vente
        utilisateur();
        reponse(array('ok' => true, 'lignes' => rapprochement()));

    // ---------- actions du patron (clé admin) ----------
    case 'admin_creer_magasinier':
        if (!$post) { erreur('POST attendu', 405); }
        exiger_admin();
        $in = corps_json();
        $nom = isset($in['nom']) ? trim($in['nom']) : '';
        $code = isset($in['code']) ? (string)$in['code'] : '';
        if ($nom === '' || strlen($code) < 4) { erreur('Nom et code (4 chiffres minimum) obligatoires'); }
        ecrire(mg(), "INSERT INTO mg_users (nom, code_hash) VALUES (?, ?) ON DUPLICATE KEY UPDATE code_hash = VALUES(code_hash), actif = 1, echecs = 0, bloque_jusqua = NULL",
               'ss', array($nom, password_hash($code, PASSWORD_DEFAULT)));
        reponse(array('ok' => true));

    case 'admin_users': // liste complète des magasiniers (page de gestion des utilisateurs)
        exiger_admin();
        reponse(array('ok' => true, 'utilisateurs' => lire(mg(),
            "SELECT u.id, u.nom, u.actif, u.echecs, u.bloque_jusqua, u.cree_le,
                    (SELECT MAX(t.cree_le) FROM mg_api_tokens t WHERE t.user_id = u.id) AS derniere_connexion,
                    (SELECT COUNT(*) FROM mg_mouvements m WHERE m.user_id = u.id) AS nb_gestes,
                    (SELECT MAX(m.cree_le_serveur) FROM mg_mouvements m WHERE m.user_id = u.id) AS dernier_geste
             FROM mg_users u WHERE u.nom <> 'DEPART' ORDER BY u.actif DESC, u.nom")));

    case 'admin_user_actif': // activer / désactiver (désactiver = déconnecte aussi ses téléphones)
        if (!$post) { erreur('POST attendu', 405); }
        exiger_admin();
        $in = corps_json();
        $uid = (int)(isset($in['id']) ? $in['id'] : 0);
        $actif = !empty($in['actif']) ? 1 : 0;
        $x = ecrire(mg(), "UPDATE mg_users SET actif = ? WHERE id = ? AND nom <> 'DEPART'", 'ii', array($actif, $uid));
        if (!$actif) { ecrire(mg(), "UPDATE mg_api_tokens SET expire_le = NOW() WHERE user_id = ?", 'i', array($uid)); }
        reponse(array('ok' => true, 'modifies' => $x['n']));

    case 'admin_user_debloquer': // remet à zéro les essais ratés
        if (!$post) { erreur('POST attendu', 405); }
        exiger_admin();
        $in = corps_json();
        ecrire(mg(), "UPDATE mg_users SET echecs = 0, bloque_jusqua = NULL WHERE id = ?", 'i', array((int)(isset($in['id']) ? $in['id'] : 0)));
        reponse(array('ok' => true));

    case 'admin_depart': // fixe le stock de départ : le magasin démarre égal à la base de vente
        if (!$post) { erreur('POST attendu', 405); }
        exiger_admin();
        reponse(array('ok' => true, 'resultat' => fixer_depart(corps_json())));

    case 'admin_depart_comptage': // départ à partir d'un comptage + reprise des mouvements depuis (simulation sans "appliquer")
        if (!$post) { erreur('POST attendu', 405); }
        exiger_admin();
        reponse(array('ok' => true, 'resultat' => fixer_depart_comptage(corps_json())));

    case 'admin_drive_test': // envoie un petit PDF de test pour vérifier la liaison avec Drive
        exiger_admin();
        $r = drive_envoyer('TEST_connexion_' . date('Ymd_His') . '.pdf', 'Tests',
            '<html><head><meta charset="utf-8"></head><body style="font-family:Arial"><h2>BAH - MAROUF</h2><p>Test de connexion : si vous lisez ce PDF dans votre Drive, la liaison fonctionne.</p><p>' . date('d/m/Y H:i') . '</p></body></html>');
        reponse($r, $r['ok'] ? 200 : 502);

    case 'admin_drive_traiter': // traite la file d'envoi (peut être appelé par une tâche planifiée de l'hébergeur)
        exiger_admin();
        drive_mettre_en_file();
        reponse(array('ok' => true, 'resultat' => drive_traiter_file(10)));

    case 'admin_drive_etat': // où en sont les envois
        exiger_admin();
        reponse(array('ok' => true, 'envois' => lire(mg(),
            "SELECT e.id, b.type, b.numero, e.version, e.statut, e.tentatives, e.derniere_erreur, e.drive_nom, e.drive_url, e.cree_le, e.envoye_le
             FROM mg_drive_envois e JOIN mg_bordereaux b ON b.id = e.bordereau_id ORDER BY e.id DESC LIMIT 100")));

    case 'admin_drive_renvoyer': // renvoyer un bordereau (nouvelle version du PDF) ; corps {"type":"vente","numero":"0415"}
        if (!$post) { erreur('POST attendu', 405); }
        exiger_admin();
        $in = corps_json();
        $bo = lire(mg(), "SELECT id FROM mg_bordereaux WHERE type = ? AND numero = ?", 'ss',
                   array(isset($in['type']) ? $in['type'] : 'vente', isset($in['numero']) ? (string)$in['numero'] : ''));
        if (!$bo) { erreur('Bordereau introuvable', 404); }
        reponse(drive_renvoyer((int)$bo[0]['id']));

    default:
        erreur('Route inconnue', 404);
    }
} catch (Exception $e) {
    error_log('API magasin: ' . $e->getMessage());
    erreur('Erreur du serveur', 500);
}
