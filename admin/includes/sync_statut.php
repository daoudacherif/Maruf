<?php
/**
 * État de la synchronisation du PC du magasin (écrit par sync/agent.php dans donnees/etat_sync.json).
 * Sur la copie en ligne, ou sans installation magasin, il n'y a pas d'état : rien n'est affiché.
 */
function marouf_etat_sync()
{
    $dossier = isset($GLOBALS['MAROUF_CFG']['dossier_donnees']) ? $GLOBALS['MAROUF_CFG']['dossier_donnees'] : '';
    if ($dossier === '') { return null; }
    $f = rtrim($dossier, '/\\') . '/etat_sync.json';
    if (!is_file($f)) { return array(); }
    $e = json_decode((string)@file_get_contents($f), true);
    return is_array($e) ? $e : array();
}

function marouf_duree($date)
{
    if (!$date) { return 'jamais'; }
    $s = max(0, time() - strtotime($date));
    if ($s < 120) { return 'à l\'instant'; }
    if ($s < 3600) { return 'il y a ' . round($s / 60) . ' min'; }
    if ($s < 172800) { return 'il y a ' . round($s / 3600) . ' h'; }
    return 'il y a ' . round($s / 86400) . ' jours';
}

/** Petit indicateur pour l'en-tête : array(couleur, texte court, détail) ou null. */
function marouf_badge_sync()
{
    $e = marouf_etat_sync();
    if ($e === null) { return null; }
    $derniere = $e['derniere_sauvegarde_envoyee'] ?? null;
    $retard = $derniere ? (time() - strtotime($derniere)) / 3600 : 1e9;
    $sms = (int)($e['sms_en_attente'] ?? 0);
    if (!empty($e['en_ligne']) && $retard < 26) {
        $couleur = '#1f9d55';
        $texte = 'Synchronisé ' . marouf_duree($e['derniere_synchro'] ?? $derniere);
    } elseif ($retard < 72) {
        $couleur = '#e08a00';
        $texte = 'Hors ligne · sauvegarde envoyée ' . marouf_duree($derniere);
    } else {
        $couleur = '#c62828';
        $texte = 'Pas de sauvegarde en ligne depuis ' . ($derniere ? marouf_duree($derniere) : 'l\'installation') . ' : activez internet';
    }
    if ($sms > 0) { $texte .= " · $sms SMS en attente"; }
    return array($couleur, $texte);
}
