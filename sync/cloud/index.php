<?php
/**
 * Tableau de bord de maintenance (pour vous, à distance) :
 * état du magasin, sauvegardes, corrections à distance, erreurs, versions.
 */
require __DIR__ . '/lib.php';

session_name('marouf_sync');
session_set_cookie_params(array('httponly' => true, 'samesite' => 'Strict', 'secure' => !empty($_SERVER['HTTPS'])));
session_start();

function h($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function jeton() { if (empty($_SESSION['csrf'])) { $_SESSION['csrf'] = bin2hex(random_bytes(16)); } return $_SESSION['csrf']; }
function verifier_jeton() { if (!hash_equals(jeton(), (string)($_POST['csrf'] ?? ''))) { http_response_code(400); exit('Session expirée, rechargez la page.'); } }
function il_y_a($date)
{
    if (!$date) { return 'jamais'; }
    $s = time() - strtotime($date);
    if ($s < 90) { return 'à l\'instant'; }
    if ($s < 3600) { return 'il y a ' . round($s / 60) . ' min'; }
    if ($s < 86400) { return 'il y a ' . round($s / 3600) . ' h'; }
    return 'il y a ' . round($s / 86400) . ' j';
}
function taille($o) { return $o > 1048576 ? round($o / 1048576, 1) . ' Mo' : round($o / 1024) . ' Ko'; }

/* ---------- Connexion ---------- */
if (isset($_GET['sortir'])) { session_destroy(); header('Location: index.php'); exit; }
if (empty($_SESSION['admin'])) {
    $erreur = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        // Freine les essais répétés
        $_SESSION['essais'] = ($_SESSION['essais'] ?? 0) + 1;
        if ($_SESSION['essais'] > 5) { sleep(min(10, $_SESSION['essais'])); }
        if (password_verify((string)($_POST['mdp'] ?? ''), (string)cfg('admin_hash'))) {
            session_regenerate_id(true);
            $_SESSION['admin'] = true;
            $_SESSION['essais'] = 0;
            header('Location: index.php');
            exit;
        }
        $erreur = 'Mot de passe incorrect';
    }
    ?><!doctype html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Maintenance — <?= h(cfg('nom_magasin')) ?></title>
    <style>body{font-family:system-ui,Segoe UI,Arial,sans-serif;background:#eef2fb;display:grid;place-items:center;min-height:100vh;margin:0}
    form{background:#fff;padding:28px;border-radius:12px;box-shadow:0 6px 24px rgba(0,0,0,.08);width:min(340px,90vw)}
    h1{font-size:20px;color:#1c3f94;margin:0 0 16px}input{width:100%;padding:11px;border:1px solid #ccd;border-radius:8px;font-size:16px;box-sizing:border-box}
    button{margin-top:12px;width:100%;padding:11px;border:0;border-radius:8px;background:#1c3f94;color:#fff;font-weight:600;font-size:16px}
    .e{color:#c62828;margin-top:10px}</style></head><body>
    <form method="post"><h1>Maintenance — <?= h(cfg('nom_magasin')) ?></h1>
    <input type="password" name="mdp" placeholder="Mot de passe" autofocus required>
    <button>Entrer</button><?php if ($erreur) { echo '<div class="e">' . h($erreur) . '</div>'; } ?></form></body></html><?php
    exit;
}

/* ---------- Actions ---------- */
$message = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifier_jeton();
    $a = $_POST['action'] ?? '';
    if ($a === 'correction') {
        $note = trim((string)($_POST['note'] ?? ''));
        $sql  = trim((string)($_POST['requetes'] ?? ''));
        if ($note === '' || $sql === '') {
            $message = 'Indiquez une description et les requêtes SQL.';
        } else {
            $st = db()->prepare("INSERT INTO cloud_corrections (note, requetes, creee) VALUES (?, ?, NOW())");
            $st->bind_param('ss', $note, $sql);
            $st->execute();
            journal('info', "Correction préparée : $note");
            $message = 'Correction enregistrée : elle sera appliquée au magasin à la prochaine synchronisation.';
        }
    } elseif ($a === 'restaurer' || $a === 'drive_restaurer') {
        // Ordre de restauration : appliqué par le PC du magasin à sa prochaine synchronisation
        if (empty($_POST['confirme'])) {
            $message = 'Cochez la case de confirmation pour restaurer.';
        } else {
            try {
                if ($a === 'drive_restaurer') {
                    $j = drive_appel(array('action' => 'lire', 'id' => (string)$_POST['id']), 300);
                    $f = chemin_sauvegarde($j['nom']);
                    if (!$f) { throw new RuntimeException('nom de fichier inattendu'); }
                    if (!is_file($f)) { file_put_contents($f, base64_decode($j['contenu'])); }
                    $nom = $j['nom'];
                } else {
                    $nom = basename((string)$_POST['fichier']);
                    $f = chemin_sauvegarde($nom);
                    if (!$f || !is_file($f)) { throw new RuntimeException('sauvegarde introuvable'); }
                }
                $note = "Restaurer la sauvegarde $nom" . ($a === 'drive_restaurer' ? ' (Google Drive)' : '');
                $vide = '';
                $type = 'restauration';
                $st = db()->prepare("INSERT INTO cloud_corrections (note, requetes, type, fichier, creee) VALUES (?, ?, ?, ?, NOW())");
                $st->bind_param('ssss', $note, $vide, $type, $nom);
                $st->execute();
                journal('info', $note . ' : ordre envoyé au magasin');
                $message = "Restauration de $nom programmée : le magasin l'appliquera à sa prochaine synchronisation (après une sauvegarde de sécurité).";
            } catch (Throwable $e) {
                $message = 'Restauration impossible : ' . $e->getMessage();
            }
        }
    } elseif ($a === 'drive_envoyer') {
        $n = drive_envoyer_en_attente(10);
        $message = "$n sauvegarde(s) envoyée(s) vers Google Drive.";
    } elseif ($a === 'annuler') {
        $id = (int)$_POST['id'];
        db()->query("UPDATE cloud_corrections SET statut = 'annulee' WHERE id = $id AND statut = 'attente'");
        $message = db()->affected_rows ? 'Correction annulée.' : 'Trop tard : la correction a déjà été envoyée au magasin.';
    }
    $_SESSION['message'] = $message;
    header('Location: index.php' . (isset($_POST['onglet']) ? '#' . preg_replace('/[^a-z]/', '', $_POST['onglet']) : ''));
    exit;
}
if (!empty($_SESSION['message'])) { $message = $_SESSION['message']; unset($_SESSION['message']); }

/* ---------- Téléchargement d'une sauvegarde ---------- */
if (isset($_GET['sauvegarde'])) {
    $nom = basename((string)$_GET['sauvegarde']);
    if (preg_match('/^sauvegarde_\d{8}_\d{6}\.sql\.gz$/', $nom)) {
        $f = dossier('sauvegardes/' . substr($nom, 11, 4) . '-' . substr($nom, 15, 2)) . '/' . $nom;
        if (is_file($f)) {
            header('Content-Type: application/gzip');
            header('Content-Disposition: attachment; filename="' . $nom . '"');
            header('Content-Length: ' . filesize($f));
            readfile($f);
            exit;
        }
    }
    http_response_code(404); exit('Sauvegarde introuvable');
}

/* ---------- Données ---------- */
$etat     = etat_lire('etat_magasin', array());
$contact  = etat_lire('dernier_contact');
$sauv     = etat_lire('derniere_sauvegarde');
$version  = derniere_version();
$sauvegardes = glob(dossier('sauvegardes') . '/*/sauvegarde_*.sql.gz');
rsort($sauvegardes);
$corrections = db()->query("SELECT * FROM cloud_corrections ORDER BY id DESC LIMIT 30")->fetch_all(MYSQLI_ASSOC);
$erreurs = db()->query("SELECT * FROM cloud_journal ORDER BY id DESC LIMIT 40")->fetch_all(MYSQLI_ASSOC);
$sigAttente = (int)db()->query("SELECT COUNT(*) FROM cloud_signatures WHERE recue_magasin IS NULL")->fetch_row()[0];
$driveAttente = etat_lire('drive_attente', array());
$driveEnvoi = etat_lire('drive_dernier_envoi');
$driveErreur = etat_lire('drive_derniere_erreur');
$driveListe = null; $driveListeErreur = '';
if (isset($_GET['drive']) && drive_actif()) {
    try { $driveListe = drive_appel(array('action' => 'lister'))['fichiers']; }
    catch (Throwable $e) { $driveListeErreur = $e->getMessage(); }
}
function formulaire_restaurer($champs, $libelle)
{
    $h = '<form method="post" style="display:flex;gap:6px;align-items:center;flex-wrap:wrap" onsubmit="return confirm(\'Remplacer les données du magasin par cette sauvegarde ?\')">'
       . '<input type="hidden" name="csrf" value="' . h(jeton()) . '"><input type="hidden" name="onglet" value="sauvegardes">';
    foreach ($champs as $k => $v) { $h .= '<input type="hidden" name="' . h($k) . '" value="' . h($v) . '">'; }
    return $h . '<label class="petit"><input type="checkbox" name="confirme" value="1" required> les ventes faites depuis seront perdues</label>'
              . '<button style="background:#c62828;padding:6px 10px">' . h($libelle) . '</button></form>';
}

$retardH = $sauv ? (time() - strtotime($sauv['quand'])) / 3600 : 1e9;
$alerte = $retardH > 72 ? 'rouge' : ($retardH > 26 ? 'orange' : 'vert');
?><!doctype html>
<html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Maintenance — <?= h(cfg('nom_magasin')) ?></title>
<style>
:root{--b:#1c3f94;--bp:#eef2fb;--g:#5b6475;--bd:#dfe4ee;--r:#c62828;--o:#e08a00;--v:#1f9d55}
*{box-sizing:border-box}body{margin:0;font-family:system-ui,Segoe UI,Arial,sans-serif;background:var(--bp);color:#1d2433}
header{background:var(--b);color:#fff;padding:14px 20px;display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap}
header h1{font-size:18px;margin:0}header a{color:#fff}
main{max-width:1100px;margin:0 auto;padding:20px 16px 60px}
.msg{background:#fff8e1;border:1px solid #f0d27a;padding:10px 14px;border-radius:8px;margin-bottom:16px}
.cartes{display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:12px;margin-bottom:22px}
.carte{background:#fff;border:1px solid var(--bd);border-radius:10px;padding:14px 16px}
.carte small{color:var(--g);display:block;font-size:13px}.carte b{font-size:19px;display:block;margin-top:4px}
.pastille{display:inline-block;width:10px;height:10px;border-radius:50%;margin-right:6px}
.vert{background:var(--v)}.orange{background:var(--o)}.rouge{background:var(--r)}
section{background:#fff;border:1px solid var(--bd);border-radius:10px;padding:16px 18px;margin-bottom:20px}
h2{font-size:17px;color:var(--b);margin:0 0 12px}
table{width:100%;border-collapse:collapse;font-size:14px}th,td{text-align:left;padding:7px 6px;border-bottom:1px solid var(--bd);vertical-align:top}
th{color:var(--g);font-weight:600}
textarea,input[type=text]{width:100%;padding:9px;border:1px solid #ccd;border-radius:8px;font:14px ui-monospace,Consolas,monospace}
input[type=text]{font-family:inherit}
button{padding:9px 16px;border:0;border-radius:8px;background:var(--b);color:#fff;font-weight:600;cursor:pointer}
.petit{font-size:13px;color:var(--g)}pre{white-space:pre-wrap;word-break:break-word;margin:0;font-size:12.5px;max-height:220px;overflow:auto;background:#f7f8fb;padding:8px;border-radius:6px}
.statut{font-weight:600}.st-ok{color:var(--v)}.st-echec{color:var(--r)}.st-attente,.st-envoyee{color:var(--o)}.st-annulee{color:var(--g)}
.scroll{overflow-x:auto}
</style></head><body>
<header><h1>Maintenance — <?= h(cfg('nom_magasin')) ?></h1><a href="?sortir=1">Se déconnecter</a></header>
<main>
<?php if ($message) { echo '<div class="msg">' . h($message) . '</div>'; } ?>

<div class="cartes">
  <div class="carte"><small>Dernière sauvegarde reçue</small><b><span class="pastille <?= $alerte ?>"></span><?= h($sauv ? il_y_a($sauv['quand']) : 'aucune') ?></b>
    <span class="petit"><?= h($sauv ? $sauv['quand'] . ' · ' . taille($sauv['taille']) : '') ?></span></div>
  <div class="carte"><small>Dernier contact du PC</small><b><?= h(il_y_a($contact)) ?></b><span class="petit"><?= h($contact ?: '') ?></span></div>
  <div class="carte"><small>Version au magasin / publiée</small><b><?= h(($etat['version'] ?? '?') . ' / ' . ($version['version'] ?? '—')) ?></b></div>
  <div class="carte"><small>SMS en attente au magasin</small><b><?= h($etat['sms_en_attente'] ?? '?') ?></b></div>
  <div class="carte"><small>Signatures à transmettre</small><b><?= $sigAttente ?></b></div>
  <div class="carte"><small>Google Drive</small>
    <b style="font-size:16px"><?php if (!drive_actif()) { echo 'non configuré'; } elseif ($driveAttente) { echo '<span class="pastille orange"></span>' . count($driveAttente) . ' en attente'; } else { echo '<span class="pastille vert"></span>à jour'; } ?></b>
    <span class="petit"><?= h($driveEnvoi ? 'dernier envoi ' . il_y_a($driveEnvoi['quand']) : '') ?><?= h($driveAttente && $driveErreur ? ' · ' . $driveErreur['erreur'] : '') ?></span></div>
  <div class="carte"><small>PC du magasin</small><b style="font-size:15px"><?= h($etat['windows'] ?? '?') ?></b>
    <span class="petit">Disque libre : <?= h(isset($etat['disque_libre']) ? taille($etat['disque_libre']) : '?') ?></span></div>
</div>

<section id="corrections">
  <h2>Corrections à distance</h2>
  <p class="petit">Les requêtes SQL sont exécutées sur la base du magasin à la prochaine synchronisation,
  après une sauvegarde de sécurité. Le résultat s'affiche ci-dessous. Testez-les d'abord sur la copie en ligne en lecture (SELECT).</p>
  <form method="post">
    <input type="hidden" name="csrf" value="<?= h(jeton()) ?>"><input type="hidden" name="action" value="correction"><input type="hidden" name="onglet" value="corrections">
    <p><input type="text" name="note" placeholder="Description (ex. Corriger le solde du client 12)" required maxlength="255"></p>
    <p><textarea name="requetes" rows="5" placeholder="UPDATE tblcustomer SET Dues = 0 WHERE BillingNumber = '000968';" required></textarea></p>
    <button>Envoyer au magasin</button>
  </form>
  <div class="scroll"><table style="margin-top:14px">
    <tr><th>#</th><th>Description</th><th>Statut</th><th>Créée</th><th>Résultat</th><th></th></tr>
    <?php foreach ($corrections as $c): ?>
    <tr><td><?= (int)$c['id'] ?></td><td><?= h($c['note']) ?><pre><?= h($c['requetes']) ?></pre></td>
      <td class="statut st-<?= h($c['statut']) ?>"><?= h(array('attente' => 'en attente', 'envoyee' => 'envoyée', 'ok' => 'appliquée', 'echec' => 'échec', 'annulee' => 'annulée')[$c['statut']]) ?></td>
      <td><?= h($c['creee']) ?></td><td><?= $c['resultat'] !== null ? '<pre>' . h($c['resultat']) . '</pre>' : '' ?></td>
      <td><?php if ($c['statut'] === 'attente'): ?><form method="post"><input type="hidden" name="csrf" value="<?= h(jeton()) ?>"><input type="hidden" name="action" value="annuler"><input type="hidden" name="onglet" value="corrections"><input type="hidden" name="id" value="<?= (int)$c['id'] ?>"><button style="background:#888">Annuler</button></form><?php endif; ?></td></tr>
    <?php endforeach; if (!$corrections) { echo '<tr><td colspan="6" class="petit">Aucune correction.</td></tr>'; } ?>
  </table></div>
</section>

<section id="journal">
  <h2>Erreurs et événements récents</h2>
  <div class="scroll"><table>
    <tr><th>Reçu</th><th>Type</th><th>Détail</th></tr>
    <?php foreach ($erreurs as $e): ?>
    <tr><td style="white-space:nowrap"><?= h($e['recu']) ?></td><td><?= h($e['type']) ?></td><td><pre><?= h($e['texte']) ?></pre></td></tr>
    <?php endforeach; if (!$erreurs) { echo '<tr><td colspan="3" class="petit">Rien à signaler.</td></tr>'; } ?>
  </table></div>
</section>

<section id="sauvegardes">
  <h2>Sauvegardes (<?= count($sauvegardes) ?>)</h2>
  <p class="petit">Sur l'hébergement : toutes les sauvegardes des 30 derniers jours, puis une par mois.
  « Restaurer au magasin » remet la base du magasin dans l'état de la sauvegarde choisie, à sa prochaine synchronisation
  (l'état actuel est sauvegardé juste avant).</p>
  <div class="scroll"><table>
    <tr><th>Fichier</th><th>Taille</th><th></th><th></th></tr>
    <?php foreach (array_slice($sauvegardes, 0, 60) as $s): ?>
    <tr><td><?= h(basename($s)) ?></td><td><?= taille(filesize($s)) ?></td><td><a href="?sauvegarde=<?= h(basename($s)) ?>">Télécharger</a></td>
      <td><?= formulaire_restaurer(array('action' => 'restaurer', 'fichier' => basename($s)), 'Restaurer au magasin') ?></td></tr>
    <?php endforeach; ?>
  </table></div>
</section>

<section id="drive">
  <h2>Google Drive</h2>
  <?php if (!drive_actif()): ?>
    <p class="petit">Non configuré : voir sync/google_drive/LISEZMOI.md, puis renseignez 'drive' dans sync/cloud/config.php.</p>
  <?php else: ?>
    <p class="petit">Chaque sauvegarde reçue est copiée dans votre Drive (dossier « Sauvegardes BAH-MAROUF »).
    Conservation : 60 jours, puis une par mois.</p>
    <?php if ($driveAttente): ?>
      <form method="post"><input type="hidden" name="csrf" value="<?= h(jeton()) ?>"><input type="hidden" name="action" value="drive_envoyer"><input type="hidden" name="onglet" value="drive">
      <button><?= count($driveAttente) ?> sauvegarde(s) en attente : envoyer maintenant</button></form>
    <?php endif; ?>
    <?php if ($driveListe === null && !$driveListeErreur): ?>
      <p><a href="?drive=1#drive">Afficher les sauvegardes présentes dans Drive</a></p>
    <?php elseif ($driveListeErreur): ?>
      <p class="petit" style="color:#c62828"><?= h($driveListeErreur) ?></p>
    <?php else: ?>
      <div class="scroll"><table>
        <tr><th>Fichier dans Drive</th><th>Taille</th><th></th></tr>
        <?php foreach ($driveListe as $d): ?>
        <tr><td><?= h($d['nom']) ?></td><td><?= taille($d['taille']) ?></td>
          <td><?= formulaire_restaurer(array('action' => 'drive_restaurer', 'id' => $d['id']), 'Restaurer au magasin') ?></td></tr>
        <?php endforeach; if (!$driveListe) { echo '<tr><td colspan="3" class="petit">Aucune sauvegarde dans Drive pour le moment.</td></tr>'; } ?>
      </table></div>
    <?php endif; ?>
  <?php endif; ?>
</section>

<section>
  <h2>Version publiée</h2>
  <?php if ($version): ?>
  <p><b><?= h($version['version']) ?></b> — publiée le <?= h($version['publiee']) ?> (<?= taille($version['taille']) ?>)<br><span class="petit"><?= h($version['notes']) ?></span></p>
  <?php else: ?><p class="petit">Aucune version publiée. Utilisez l'outil de publication depuis votre PC.</p><?php endif; ?>
</section>
</main></body></html>
