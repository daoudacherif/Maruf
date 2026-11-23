/**
 * Sauvegardes BAH - MAROUF dans VOTRE Google Drive.
 *
 * Installation (une seule fois, 5 minutes) : voir LISEZMOI.md dans ce dossier.
 *
 * Le serveur d'hébergement appelle ce script après chaque sauvegarde reçue du magasin.
 * Les fichiers sont rangés dans « Sauvegardes BAH-MAROUF / AAAA-MM ».
 * Conservation : toutes les sauvegardes des 60 derniers jours, puis la plus récente de chaque mois.
 */

var DOSSIER_RACINE = 'Sauvegardes BAH-MAROUF';
var JOURS_CONSERVES = 60;

function doPost(e) {
  var rep;
  try {
    var req = JSON.parse(e.postData.contents);
    var secret = PropertiesService.getScriptProperties().getProperty('SECRET');
    if (!secret || req.secret !== secret) {
      return sortie({ ok: false, erreur: 'secret refusé' });
    }
    if (req.action === 'deposer') {
      rep = deposer(req.nom, req.contenu);
    } else if (req.action === 'lister') {
      rep = lister();
    } else if (req.action === 'lire') {
      rep = lire(req.id);
    } else {
      rep = { ok: false, erreur: 'action inconnue' };
    }
  } catch (err) {
    rep = { ok: false, erreur: String(err) };
  }
  return sortie(rep);
}

function sortie(objet) {
  return ContentService.createTextOutput(JSON.stringify(objet)).setMimeType(ContentService.MimeType.JSON);
}

function dossier(parent, nom) {
  var it = parent.getFoldersByName(nom);
  return it.hasNext() ? it.next() : parent.createFolder(nom);
}

function racine() {
  return dossier(DriveApp.getRootFolder(), DOSSIER_RACINE);
}

function deposer(nom, contenuBase64) {
  if (!/^sauvegarde_\d{8}_\d{6}\.sql\.gz$/.test(nom)) {
    return { ok: false, erreur: 'nom de fichier refusé' };
  }
  var mois = nom.substr(11, 4) + '-' + nom.substr(15, 2);
  var d = dossier(racine(), mois);
  var existants = d.getFilesByName(nom);
  if (existants.hasNext()) {
    return { ok: true, id: existants.next().getId(), deja: true };
  }
  var blob = Utilities.newBlob(Utilities.base64Decode(contenuBase64), 'application/gzip', nom);
  var f = d.createFile(blob);
  nettoyer();
  return { ok: true, id: f.getId() };
}

function tousLesFichiers() {
  var liste = [];
  var mois = racine().getFolders();
  while (mois.hasNext()) {
    var m = mois.next();
    var fichiers = m.getFiles();
    while (fichiers.hasNext()) {
      var f = fichiers.next();
      if (/^sauvegarde_\d{8}_\d{6}\.sql\.gz$/.test(f.getName())) {
        liste.push(f);
      }
    }
  }
  liste.sort(function (a, b) { return a.getName() < b.getName() ? 1 : -1; });
  return liste;
}

function lister() {
  var liste = tousLesFichiers().slice(0, 200).map(function (f) {
    return { id: f.getId(), nom: f.getName(), taille: f.getSize(), date: f.getDateCreated().toISOString() };
  });
  return { ok: true, fichiers: liste };
}

function lire(id) {
  var f = DriveApp.getFileById(id);
  // On ne lit que des fichiers rangés dans le dossier des sauvegardes
  var parents = f.getParents();
  var dansDossier = false;
  while (parents.hasNext()) {
    var p = parents.next().getParents();
    while (p.hasNext()) {
      if (p.next().getName() === DOSSIER_RACINE) { dansDossier = true; }
    }
  }
  if (!dansDossier) {
    return { ok: false, erreur: 'fichier hors du dossier des sauvegardes' };
  }
  return { ok: true, nom: f.getName(), contenu: Utilities.base64Encode(f.getBlob().getBytes()) };
}

function nettoyer() {
  var limite = new Date();
  limite.setDate(limite.getDate() - JOURS_CONSERVES);
  var limiteTexte = Utilities.formatDate(limite, 'GMT', 'yyyyMMdd');
  var garderParMois = {};
  tousLesFichiers().forEach(function (f) {      // du plus récent au plus ancien
    var jour = f.getName().substr(11, 8);
    if (jour >= limiteTexte) { return; }
    var mois = jour.substr(0, 6);
    if (garderParMois[mois]) {
      f.setTrashed(true);                       // dans la corbeille Drive (récupérable 30 jours)
    } else {
      garderParMois[mois] = true;
    }
  });
}
