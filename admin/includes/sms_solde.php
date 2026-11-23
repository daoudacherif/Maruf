<?php
/**
 * SMS "solde du compte client" envoyé après chaque opération sur le compte :
 * versement, dépôt d'avance, remboursement d'avance, retour de marchandises, utilisation d'avance.
 *
 * Règles :
 *  - à appeler APRÈS le commit de l'opération (le solde lu est donc le solde final) ;
 *  - ne lève jamais d'exception et n'empêche jamais l'opération : en cas de problème
 *    (pas de numéro, réseau coupé, clé refusée) l'opération reste valide, l'échec est seulement journalisé ;
 *  - les identifiants Nimba sont lus dans includes/sms_config.php (hors GitHub).
 *
 * Utilisation :  sms_solde_client($con, 'versement', 50000, 'F123', $customerMasterId);
 *                sms_solde_client($con, 'retour', 20000, 'F123', 0, $mobile);   // client retrouvé par son numéro
 */

function sms_solde_sans_accents($t)
{
    return strtr($t, array(
        'à' => 'a', 'â' => 'a', 'ä' => 'a', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e', 'î' => 'i', 'ï' => 'i',
        'ô' => 'o', 'ö' => 'o', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ç' => 'c', 'œ' => 'oe',
        'À' => 'A', 'Â' => 'A', 'É' => 'E', 'È' => 'E', 'Ê' => 'E', 'Ô' => 'O', 'Ç' => 'C', '’' => "'", '—' => '-', '–' => '-',
    ));
}

function sms_solde_gnf($x)
{
    return number_format((float)$x, 0, ',', ' ') . ' GNF';
}

// Numéro guinéen -> 224XXXXXXXXX, ou null s'il n'est pas valide
function sms_solde_numero($brut)
{
    $n = preg_replace('/[^0-9+]/', '', trim((string)$brut));
    if (!preg_match('/^(\+?224)?(6[0-9]{8})$/', $n, $m)) { return null; }
    return '224' . $m[2];
}

// Mouvements déjà notifiés par SMS pour un client : array(code du mouvement => date du dernier envoi réussi)
function sms_solde_deja_envoyes($con, $masterId)
{
    $res = array();
    try {
        $masterId = (int)$masterId;
        $r = mysqli_query($con, "SELECT OpKey, MAX(CreatedAt) AS quand FROM tblsms_log
                                 WHERE CustomerMasterID = $masterId AND (Success = 1 OR Pending = 1) AND OpKey <> '' GROUP BY OpKey");
        if ($r) {
            while ($x = mysqli_fetch_assoc($r)) {
                // un même SMS peut couvrir plusieurs mouvements (ex. un retour de plusieurs articles) : codes séparés par |
                foreach (explode('|', $x['OpKey']) as $k) {
                    if ($k !== '' && (!isset($res[$k]) || $res[$k] < $x['quand'])) { $res[$k] = $x['quand']; }
                }
            }
        }
    } catch (Throwable $e) { /* table pas encore créée : aucun SMS envoyé */ }
    return $res;
}

// Crée / met à niveau la table des SMS (journal + file d'attente hors connexion)
function sms_solde_table($con)
{
    static $fait = false;
    if ($fait) { return; }
    $fait = true;
    @mysqli_query($con, "CREATE TABLE IF NOT EXISTS tblsms_log (
        ID INT AUTO_INCREMENT PRIMARY KEY,
        CustomerMasterID INT NULL,
        OpKey VARCHAR(255) NOT NULL DEFAULT '',
        Phone VARCHAR(20) NULL,
        OperationType VARCHAR(30) NOT NULL,
        Amount DECIMAL(15,2) NULL,
        Message VARCHAR(700) NOT NULL,
        Success TINYINT(1) NOT NULL DEFAULT 0,
        HttpCode INT NULL,
        ErrorText VARCHAR(255) NULL,
        CreatedAt TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        KEY idx_client (CustomerMasterID, CreatedAt)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    // File d'attente : un SMS non parti faute de réseau est renvoyé à la connexion suivante
    @mysqli_query($con, "ALTER TABLE tblsms_log
        ADD COLUMN IF NOT EXISTS Pending TINYINT(1) NOT NULL DEFAULT 0,
        ADD COLUMN IF NOT EXISTS Attempts INT NOT NULL DEFAULT 1,
        ADD COLUMN IF NOT EXISTS SentAt DATETIME NULL,
        ADD INDEX IF NOT EXISTS idx_pending (Pending, ID)");
}

function sms_solde_journal($con, $masterId, $numero, $type, $montant, $message, $ok, $code, $erreur, $opKey = '', $enAttente = false)
{
    sms_solde_table($con);
    $st = @mysqli_prepare($con, "INSERT INTO tblsms_log (CustomerMasterID, OpKey, Phone, OperationType, Amount, Message, Success, HttpCode, ErrorText, Pending, SentAt)
                                 VALUES (?,?,?,?,?,?,?,?,?,?, IF(? = 1, NOW(), NULL))");
    if (!$st) { return; }
    $mid  = $masterId > 0 ? (int)$masterId : null;
    $okI  = $ok ? 1 : 0;
    $pend = (!$ok && $enAttente) ? 1 : 0;
    $err  = $erreur !== '' ? substr($erreur, 0, 250) : null;
    $key  = substr((string)$opKey, 0, 255);
    mysqli_stmt_bind_param($st, 'isssdsiisii', $mid, $key, $numero, $type, $montant, $message, $okI, $code, $err, $pend, $okI);
    @mysqli_stmt_execute($st);
    mysqli_stmt_close($st);
}

// Configuration Nimba, ou null si les SMS ne sont pas configurés / désactivés
function sms_solde_config()
{
    $cfgFile = __DIR__ . '/sms_config.php';
    if (!is_file($cfgFile)) { return null; }
    $cfg = include $cfgFile;
    if (empty($cfg['actif']) || empty($cfg['service_id']) || empty($cfg['secret_token']) || empty($cfg['sender_name'])) { return null; }
    return $cfg;
}

/**
 * Envoi d'un SMS par Nimba. Délai court pour ne jamais bloquer l'écran.
 * @return array(int code HTTP (0 = pas de réseau), string erreur)
 */
function sms_nimba_envoyer($cfg, $numero, $message)
{
    $postData = json_encode(array('sender_name' => $cfg['sender_name'], 'to' => array($numero), 'message' => $message));
    $ch = curl_init('https://api.nimbasms.com/v1/messages');
    curl_setopt_array($ch, array(
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $postData,
        CURLOPT_HTTPHEADER     => array(
            'Authorization: Basic ' . base64_encode($cfg['service_id'] . ':' . $cfg['secret_token']),
            'Content-Type: application/json',
        ),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 4,
        CURLOPT_TIMEOUT        => 8,
    ));
    curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err  = curl_error($ch);
    curl_close($ch);
    return array($code, $err);
}

// Échec à réessayer plus tard ? (pas de réseau, serveur indisponible, trop de demandes)
function sms_echec_temporaire($code)
{
    return $code === 0 || $code === 408 || $code === 429 || $code >= 500;
}

/**
 * Renvoie les SMS restés en attente (appelé par la synchronisation dès que la connexion revient).
 * Les SMS de plus de 7 jours ne sont plus envoyés (information devenue trop ancienne).
 * @return array('envoyes' => n, 'echecs' => n, 'restants' => n)
 */
function sms_outbox_envoyer($con, $max = 50)
{
    $bilan = array('envoyes' => 0, 'echecs' => 0, 'restants' => 0);
    sms_solde_table($con);
    $cfg = sms_solde_config();
    if (!$cfg) { return $bilan; }
    @mysqli_query($con, "UPDATE tblsms_log SET Pending = 0, ErrorText = 'abandonné : plus de 7 jours en attente'
                         WHERE Pending = 1 AND CreatedAt < NOW() - INTERVAL 7 DAY");
    $r = mysqli_query($con, "SELECT ID, Phone, Message FROM tblsms_log WHERE Pending = 1 ORDER BY ID LIMIT " . (int)$max);
    while ($r && ($x = mysqli_fetch_assoc($r))) {
        list($code, $err) = sms_nimba_envoyer($cfg, $x['Phone'], $x['Message']);
        $id = (int)$x['ID'];
        if ($code === 201) {
            mysqli_query($con, "UPDATE tblsms_log SET Success = 1, Pending = 0, HttpCode = 201, ErrorText = NULL, SentAt = NOW(), Attempts = Attempts + 1 WHERE ID = $id");
            $bilan['envoyes']++;
        } elseif (sms_echec_temporaire($code)) {
            $e = mysqli_real_escape_string($con, substr($err !== '' ? $err : 'HTTP ' . $code, 0, 250));
            mysqli_query($con, "UPDATE tblsms_log SET HttpCode = $code, ErrorText = '$e', Attempts = Attempts + 1 WHERE ID = $id");
            if ($code === 0) { break; }   // toujours pas de réseau : inutile d'insister
        } else {
            mysqli_query($con, "UPDATE tblsms_log SET Pending = 0, HttpCode = $code, ErrorText = 'refusé par Nimba (HTTP $code)', Attempts = Attempts + 1 WHERE ID = $id");
            $bilan['echecs']++;
        }
    }
    $r = mysqli_query($con, "SELECT COUNT(*) FROM tblsms_log WHERE Pending = 1");
    $bilan['restants'] = $r ? (int)mysqli_fetch_row($r)[0] : 0;
    return $bilan;
}

/**
 * @param string $type  versement | depot_avance | remboursement_avance | retour | usage_avance
 * @return bool true si le SMS a été accepté par Nimba (false s'il est en attente de réseau)
 */
function sms_solde_client($con, $type, $montant, $reference = '', $masterId = 0, $contactSecours = '', $opKey = '', $dateOp = '')
{
    try {
        $cfg = sms_solde_config();
        if (!$cfg) { return false; }

        // Solde FRAIS lu en base (l'opération vient d'être validée)
        $masterId = (int)$masterId;
        if ($masterId > 0) {
            $st = mysqli_prepare($con, "SELECT id, CustomerName, CustomerContact, TotalDues, AdvanceBalance FROM tblcustomer_master WHERE id = ? LIMIT 1");
            mysqli_stmt_bind_param($st, 'i', $masterId);
        } else {
            $c = trim((string)$contactSecours);
            if ($c === '') { return false; }
            $st = mysqli_prepare($con, "SELECT id, CustomerName, CustomerContact, TotalDues, AdvanceBalance FROM tblcustomer_master WHERE CustomerContact = ? ORDER BY id LIMIT 1");
            mysqli_stmt_bind_param($st, 's', $c);
        }
        mysqli_stmt_execute($st);
        $cm = mysqli_fetch_assoc(mysqli_stmt_get_result($st));
        mysqli_stmt_close($st);
        if (!$cm) { return false; }

        $numero = sms_solde_numero($cm['CustomerContact']);
        if ($numero === null) {
            sms_solde_journal($con, (int)$cm['id'], null, $type, $montant, '(non envoyé)', false, null, 'numéro client absent ou invalide', $opKey);
            return false;
        }

        // Dette = somme des dettes des factures du client (même règle que la page « détails du compte client » :
        // certains écrans ne remettent pas TotalDues à jour, les factures sont la référence).
        $mid = (int)$cm['id'];
        $stD = mysqli_prepare($con, "SELECT COALESCE(SUM(GREATEST(Dues, 0)), 0) FROM tblcustomer
                                     WHERE customer_master_id = ? OR (CustomerName = ? AND MobileNumber = ?)");
        mysqli_stmt_bind_param($stD, 'iss', $mid, $cm['CustomerName'], $cm['CustomerContact']);
        mysqli_stmt_execute($stD);
        mysqli_stmt_bind_result($stD, $detteFactures);
        mysqli_stmt_fetch($stD);
        mysqli_stmt_close($stD);

        $dette  = max(0, (float)$detteFactures);
        $avance = max(0, (float)$cm['AdvanceBalance']);
        $nom    = mb_substr(trim($cm['CustomerName']), 0, 25);
        $m      = sms_solde_gnf($montant);
        $ref    = trim((string)$reference);
        $refTxt = $ref !== '' ? ' (facture ' . $ref . ')' : '';
        $ts     = $dateOp !== '' ? strtotime($dateOp) : false;
        $date   = date('d/m/Y', $ts ? $ts : time());   // date du mouvement (aujourd'hui s'il n'est pas précisé)

        switch ($type) {
            case 'versement':            $phrase = "versement de $m recu le $date"; break;
            case 'depot_avance':         $phrase = "depot d'avance de $m recu le $date"; break;
            case 'remboursement_avance': $phrase = "remboursement d'avance de $m effectue le $date"; break;
            case 'retour':               $phrase = "retour de marchandises de $m enregistre$refTxt"; break;
            case 'usage_avance':         $phrase = "avance de $m utilisee$refTxt"; break;
            default: return false;
        }

        if ($dette > 0 && $avance > 0)      { $solde = 'dette ' . sms_solde_gnf($dette) . ', avance ' . sms_solde_gnf($avance); }
        elseif ($dette > 0)                 { $solde = 'dette ' . sms_solde_gnf($dette); }
        elseif ($avance > 0)                { $solde = 'avance ' . sms_solde_gnf($avance); }
        else                                { $solde = 'compte solde (0 GNF)'; }

        $message = sms_solde_sans_accents("BAH - MAROUF: $nom, $phrase. Solde actuel: $solde. Merci.");

        // Envoi Nimba ; sans réseau, le SMS est mis en file d'attente et partira à la prochaine connexion
        list($code, $err) = sms_nimba_envoyer($cfg, $numero, $message);
        $ok = ($code === 201);
        $attente = !$ok && sms_echec_temporaire($code);
        sms_solde_journal($con, (int)$cm['id'], $numero, $type, $montant, $message, $ok, $code,
                          $ok ? '' : ($attente ? 'en attente de réseau' : ($err !== '' ? $err : 'HTTP ' . $code)), $opKey, $attente);
        if (!$ok && !$attente) { error_log("SMS solde client: échec HTTP $code $err"); }
        return $ok;
    } catch (Throwable $e) {
        error_log('SMS solde client: ' . $e->getMessage());
        return false;
    }
}
