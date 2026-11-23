<?php
/**
 * Connexion des autres appareils du magasin (téléphones, tablettes, autres PC) par le Wi-Fi,
 * même sans internet, et état de la synchronisation avec l'hébergement.
 */
session_start();
include('includes/dbconnection.php');
require_once 'includes/sync_statut.php';
if (strlen($_SESSION['imsaid'] ?? '') == 0) { header('location:logout.php'); exit; }

// Adresses de ce PC sur le réseau local (Wi-Fi ou partage de connexion du téléphone)
$port = (int)($_SERVER['SERVER_PORT'] ?? 80);
$ips = array();
foreach ((array)@gethostbynamel(gethostname()) as $ip) {
    if (preg_match('/^(127\.|169\.254\.)/', $ip)) { continue; }
    $ips[] = $ip;
}
$adresses = array_map(function ($ip) use ($port) {
    return 'http://' . $ip . ($port !== 80 ? ':' . $port : '') . '/admin/login.php';
}, $ips);

$etat = marouf_etat_sync();
function d($x) { return htmlspecialchars((string)$x, ENT_QUOTES, 'UTF-8'); }
?><!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Connecter un appareil — BAH - MAROUF</title>
  <style>
    body { margin: 0; font-family: system-ui, "Segoe UI", Arial, sans-serif; background: #eef2fb; color: #1d2433; }
    header { background: #1c3f94; color: #fff; padding: 14px 20px; display: flex; justify-content: space-between; align-items: center; }
    header a { color: #fff; }
    main { max-width: 900px; margin: 0 auto; padding: 22px 16px 60px; }
    .carte { background: #fff; border: 1px solid #dfe4ee; border-radius: 12px; padding: 20px; margin-bottom: 18px; }
    h1 { font-size: 20px; margin: 0; } h2 { font-size: 18px; color: #1c3f94; margin: 0 0 10px; }
    .qr { display: flex; flex-wrap: wrap; gap: 24px; align-items: center; }
    .qr .code { background: #fff; padding: 10px; border: 1px solid #dfe4ee; border-radius: 10px; }
    .adresse { font-size: 20px; font-weight: 700; word-break: break-all; }
    ol { padding-left: 20px; line-height: 1.7; } .petit { color: #5b6475; font-size: 14px; }
    table { border-collapse: collapse; width: 100%; font-size: 15px; } td { padding: 7px 4px; border-bottom: 1px solid #eef0f5; }
    td:first-child { color: #5b6475; width: 55%; }
  </style>
</head>
<body>
<header><h1>BAH - MAROUF — Connecter un appareil</h1><a href="dashboard.php">&larr; Retour</a></header>
<main>
  <div class="carte">
    <h2>Utiliser l'application sur un téléphone ou une tablette</h2>
    <?php if (!$adresses): ?>
      <p>Ce PC n'est connecté à aucun réseau. Allumez le Wi-Fi ou le partage de connexion du téléphone, puis rechargez cette page.</p>
    <?php else: ?>
      <ol>
        <li>Connectez l'appareil au <b>même Wi-Fi</b> que ce PC (ou au partage de connexion du même téléphone). Internet n'est pas nécessaire.</li>
        <li>Ouvrez l'appareil photo de l'appareil et <b>scannez le code</b>, ou tapez l'adresse dans le navigateur.</li>
        <li>Connectez-vous avec votre nom et votre mot de passe habituels.</li>
      </ol>
      <?php foreach ($adresses as $i => $a): ?>
        <div class="qr" style="margin-top:14px">
          <div class="code" id="qr<?php echo $i; ?>" data-texte="<?php echo d($a); ?>"></div>
          <div><div class="petit">Adresse</div><div class="adresse"><?php echo d($a); ?></div></div>
        </div>
      <?php endforeach; ?>
      <p class="petit" style="margin-top:16px">L'adresse peut changer quand le PC change de réseau : revenez sur cette page pour obtenir le nouveau code.</p>
    <?php endif; ?>
  </div>

  <?php if ($etat !== null): ?>
  <div class="carte">
    <h2>Synchronisation avec l'hébergement</h2>
    <table>
      <tr><td>Connexion internet</td><td><b><?php echo !empty($etat['en_ligne']) ? 'oui' : 'non'; ?></b></td></tr>
      <tr><td>Dernière synchronisation</td><td><?php echo d(marouf_duree($etat['derniere_synchro'] ?? null)); ?></td></tr>
      <tr><td>Dernière sauvegarde envoyée en ligne</td><td><?php echo d(marouf_duree($etat['derniere_sauvegarde_envoyee'] ?? null)); ?></td></tr>
      <tr><td>Dernière sauvegarde sur ce PC</td><td><?php echo d(marouf_duree($etat['derniere_sauvegarde_locale'] ?? null)); ?></td></tr>
      <tr><td>SMS en attente d'envoi</td><td><?php echo (int)($etat['sms_en_attente'] ?? 0); ?></td></tr>
      <tr><td>Version de l'application</td><td><?php echo d(trim((string)@file_get_contents(__DIR__ . '/../VERSION'))); ?></td></tr>
    </table>
    <p class="petit">Tout se fait seul toutes les 5 minutes quand internet est disponible.
    Pensez à allumer le partage de connexion au moins une fois par jour, par exemple le soir, pour que les ventes soient sauvegardées en ligne.</p>
  </div>
  <?php endif; ?>
</main>
<script src="js/qrcode.js"></script>
<script>
  document.querySelectorAll('[data-texte]').forEach(function (el) {
    var qr = qrcode(0, 'M');
    qr.addData(el.getAttribute('data-texte'));
    qr.make();
    el.innerHTML = qr.createSvgTag(6, 2);
  });
</script>
</body>
</html>
