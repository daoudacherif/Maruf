/* Stock Magasin BAH - MAROUF — application du magasinier (PWA, sans dépendance sauf jsQR) */
(function () {
'use strict';

var API = (window.APP_CONFIG && window.APP_CONFIG.API) || '../index.php';
var $app = document.getElementById('app');
var S = { user: null, token: null, ecran: 'login', rec: null, en_ligne: navigator.onLine, enSync: false, nbFile: 0, nbRefus: 0, equipe: [], produits: [], tab: 'historique', draft: null, lignes: [],
  f: { du: '', au: '', type: '', produit: null, bord: '', limite: 200 }, jour: '' };

// ---------- utilitaires ----------
function h(s) { return String(s === null || s === undefined ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
function nb(x) { x = Math.round(Number(x) * 100) / 100; return String(x).replace('.', ','); }
function parseNb(s) { var x = parseFloat(String(s).replace(',', '.')); return isFinite(x) ? x : null; }
function uuid() {
  if (window.crypto && crypto.randomUUID) { return crypto.randomUUID(); }
  var b = new Uint8Array(16); crypto.getRandomValues(b); b[6] = (b[6] & 15) | 64; b[8] = (b[8] & 63) | 128;
  var x = Array.prototype.map.call(b, function (v) { return ('0' + v.toString(16)).slice(-2); }).join('');
  return x.slice(0, 8) + '-' + x.slice(8, 12) + '-' + x.slice(12, 16) + '-' + x.slice(16, 20) + '-' + x.slice(20);
}
function maintenant() { var d = new Date(), p = function (n) { return ('0' + n).slice(-2); }; return d.getFullYear() + '-' + p(d.getMonth() + 1) + '-' + p(d.getDate()) + ' ' + p(d.getHours()) + ':' + p(d.getMinutes()) + ':' + p(d.getSeconds()); }
function aujourdhui() { return maintenant().slice(0, 10); }
var toastT;
function toast(msg, ms) { var t = document.getElementById('toast'); t.textContent = msg; t.className = 'on'; clearTimeout(toastT); toastT = setTimeout(function () { t.className = ''; }, ms || 2500); }
function vibre(n) { try { if (navigator.vibrate) { navigator.vibrate(n || 30); } } catch (e) {} }

// ---------- stockage local (IndexedDB) ----------
var dbp;
function idb() {
  if (dbp) { return dbp; }
  dbp = new Promise(function (ok, ko) {
    var r = indexedDB.open('magasin', 1);
    r.onupgradeneeded = function () {
      var d = r.result;
      d.createObjectStore('kv', { keyPath: 'k' });
      d.createObjectStore('queue', { keyPath: 'id', autoIncrement: true });
      d.createObjectStore('bord', { keyPath: 'cle' });
      d.createObjectStore('faits', { keyPath: 'uuid' });
    };
    r.onsuccess = function () { ok(r.result); };
    r.onerror = function () { ko(r.error); };
  });
  return dbp;
}
function tx(store, mode, fn) {
  return idb().then(function (d) {
    return new Promise(function (ok, ko) {
      var t = d.transaction(store, mode), s = t.objectStore(store), res = fn(s);
      t.oncomplete = function () { ok(res && res.result !== undefined ? res.result : undefined); };
      t.onerror = t.onabort = function () { ko(t.error); };
    });
  });
}
function kvGet(k) { return tx('kv', 'readonly', function (s) { return s.get(k); }).then(function (r) { return r ? r.v : null; }); }
function kvSet(k, v) { return tx('kv', 'readwrite', function (s) { return s.put({ k: k, v: v }); }); }
function kvDel(k) { return tx('kv', 'readwrite', function (s) { return s.delete(k); }); }
function qAll() { return tx('queue', 'readonly', function (s) { return s.getAll(); }); }
function qAdd(item) { return tx('queue', 'readwrite', function (s) { return s.add(item); }); }
function qPut(item) { return tx('queue', 'readwrite', function (s) { return s.put(item); }); }
function qDel(id) { return tx('queue', 'readwrite', function (s) { return s.delete(id); }); }
function bGet(c) { return tx('bord', 'readonly', function (s) { return s.get(c); }); }
function bPut(o) { return tx('bord', 'readwrite', function (s) { return s.put(o); }); }
function bAll() { return tx('bord', 'readonly', function (s) { return s.getAll(); }); }
function bDel(c) { return tx('bord', 'readwrite', function (s) { return s.delete(c); }); }
function fGet(u) { return tx('faits', 'readonly', function (s) { return s.get(u); }); }
function fPut(o) { return tx('faits', 'readwrite', function (s) { return s.put(o); }); }
function fAll() { return tx('faits', 'readonly', function (s) { return s.getAll(); }); }

// ---------- remise à zéro du magasin : le téléphone efface ses anciennes données ----------
var epoquePhone = null, epoqueVue = null, resetEnCours = false;
function viderStore(nom) { return tx(nom, 'readwrite', function (s) { return s.clear(); }); }
function viderBrouillons() {
  return tx('kv', 'readwrite', function (s) {
    var c = s.openCursor();
    c.onsuccess = function () { var cur = c.result; if (cur) { if (/^draft:/.test(cur.key)) { cur.delete(); } cur.continue(); } };
    return c;
  });
}
function verifierEpoque(e) {
  if (e === null || e === undefined || epoqueVue === e || e === epoquePhone) { return; }
  epoqueVue = e; resetEnCours = true;
  Promise.all([viderStore('bord'), viderStore('faits'), viderStore('queue'), viderBrouillons()]).then(function () {
    epoquePhone = e; return kvSet('epoque', e);
  }).then(function () {
    S.rec = null; S.draft = null; if (S.ecran === 'bord') { S.ecran = 'accueil'; }
    resetEnCours = false;
    return rafraichirCompteurs();
  }).then(function () { dessiner(); toast('Magasin remis à zéro : anciennes données de test effacées', 4000); })
    .catch(function () { resetEnCours = false; epoqueVue = null; });
}

// ---------- réseau ----------
function api(route, o) {
  o = o || {};
  var url = API + '?r=' + encodeURIComponent(route);
  if (o.params) { Object.keys(o.params).forEach(function (k) { url += '&' + encodeURIComponent(k) + '=' + encodeURIComponent(o.params[k]); }); }
  var hd = { 'Accept': 'application/json' };
  if (S.token) { hd['X-Token'] = S.token; }
  var opt = { method: o.body ? 'POST' : 'GET', headers: hd, cache: 'no-store' };
  if (o.body) { hd['Content-Type'] = 'application/json'; opt.body = JSON.stringify(o.body); }
  var ctl = window.AbortController ? new AbortController() : null;
  if (ctl) { opt.signal = ctl.signal; }
  var timer = setTimeout(function () { if (ctl) { ctl.abort(); } }, o.timeout || 20000);
  return fetch(url, opt).then(function (r) {
    clearTimeout(timer);
    return r.text().then(function (txt) {
      var j; try { j = JSON.parse(txt); } catch (e) { var er = new Error('Réponse illisible du serveur'); er.serveur = true; throw er; }
      if (j && j.epoque !== undefined) { verifierEpoque(j.epoque); }
      if (r.status === 401 && route !== 'login') { var e1 = new Error(j.erreur || 'Session expirée'); e1.auth = true; throw e1; }
      if (!r.ok || j.ok === false) { var e2 = new Error(j.erreur || ('Erreur ' + r.status)); e2.serveur = true; e2.code = r.status; e2.data = j; throw e2; }
      return j;
    });
  }, function () { clearTimeout(timer); var e = new Error('Pas de réseau'); e.hors = true; throw e; });
}

// ---------- file d'attente & synchronisation ----------
function rafraichirCompteurs() {
  return qAll().then(function (q) {
    S.nbFile = q.filter(function (i) { return i.etat !== 'refuse' && i.user === S.user; }).length;
    S.nbRefus = q.filter(function (i) { return i.etat === 'refuse' && i.user === S.user; }).length;
    majEntete();
  });
}
function majEntete() {
  var el = document.getElementById('pastilles');
  if (!el) { return; }
  var p = '';
  if (!S.en_ligne) { p += '<span class="pastille hors">Hors réseau</span>'; }
  if (S.nbRefus) { p += '<span class="pastille hors" data-act="refus">⚠ ' + S.nbRefus + ' refusé(s)</span>'; }
  if (S.nbFile) { p += '<span class="pastille file">' + (S.enSync ? '⟳ ' : '') + S.nbFile + ' à envoyer</span>'; }
  el.innerHTML = p;
}
var touches = {};
function synchroniser(silencieux) {
  if (S.enSync || resetEnCours || !S.token || !S.user) { return Promise.resolve(); }
  S.enSync = true; majEntete();
  return qAll().then(function (q) {
    var mine = q.filter(function (i) { return i.user === S.user && i.etat !== 'refuse'; });
    if (!mine.length) { return null; }
    touches = {};
    mine.forEach(function (i) { if (i.data && i.data.bordereau_id) { touches[i.data.bordereau_id] = true; } });
    var corps = { substitutions: [], mouvements: [], clotures: [], epoque: epoquePhone };
    var cleK = { substitution: 'substitutions', mouvement: 'mouvements', cloture: 'clotures' };
    mine.forEach(function (i) { corps[cleK[i.kind]].push(i.data); });
    return api('synchro', { body: corps, timeout: 45000 }).then(function (rep) {
      var res = rep.resultats || {};
      var table = {};
      ['substitutions', 'mouvements'].forEach(function (k) { (res[k] || []).forEach(function (r) { table['u:' + r.uuid] = r; }); });
      (res.clotures || []).forEach(function (r) { table['c:' + r.bordereau_id] = r; });
      var jobs = [];
      mine.forEach(function (i) {
        var r = i.kind === 'cloture' ? table['c:' + i.data.bordereau_id] : table['u:' + i.data.uuid];
        if (!r) { return; }
        if (r.statut === 'ok' || r.statut === 'deja' || r.statut === 'identique') { jobs.push(qDel(i.id)); }
        else { i.etat = 'refuse'; i.raison = r.raison || 'refusé'; jobs.push(qPut(i)); }
      });
      return Promise.all(jobs);
    });
  }).then(function () {
    return rafraichirOuverts();
  }).catch(function (e) {
    if (e.auth) { deconnecterSession('Session expirée : reconnectez-vous (vos gestes sont gardés).'); }
    else if (!silencieux && !e.hors) { toast('Envoi impossible : ' + e.message, 4000); }
  }).then(function () { touches = {}; S.enSync = false; return rafraichirCompteurs(); }).then(function () { if (S.ecran === 'bord' || S.ecran === 'accueil') { dessiner(); } });
}
function rafraichirOuverts() {
  // met à jour les bordereaux gardés sur le téléphone avec l'état du serveur
  if (!S.en_ligne) { return Promise.resolve(); }
  return bAll().then(function (recs) {
    return recs.filter(function (r) { return r.bordereau.statut !== 'termine' || touches[r.bordereau.id]; }).reduce(function (p, r) {
      return p.then(function () {
        return api('bordereau', { params: { type: r.bordereau.type, numero: r.bordereau.numero } }).then(function (n) {
          n.cle = r.cle; return bPut(n).then(function () { if (S.rec && S.rec.cle === n.cle) { S.rec = n; } });
        }).catch(function (e) { if (e.auth) { throw e; } });
      });
    }, Promise.resolve());
  });
}

// ---------- session ----------
function chargerSession() {
  return Promise.all([kvGet('token'), kvGet('user'), kvGet('equipe'), kvGet('produits'), kvGet('epoque')]).then(function (v) {
    S.token = v[0]; S.user = v[1]; S.equipe = v[2] || []; S.produits = v[3] || []; epoquePhone = v[4];
    S.ecran = S.token ? 'accueil' : 'login';
  });
}
function deconnecterSession(msg) {
  S.token = null; kvDel('token'); S.ecran = 'login'; if (msg) { toast(msg, 4500); } dessiner();
}
function chargerEquipe() {
  return api('equipe').then(function (r) { S.equipe = r.equipe || []; kvSet('equipe', S.equipe); }).catch(function () {});
}
function chargerProduits() {
  if (!S.en_ligne || !S.token) { return Promise.resolve(); }
  return api('produits').then(function (r) { S.produits = r.produits || []; kvSet('produits', S.produits); }).catch(function () {});
}
function connexion(nom, code) {
  return api('login', { body: { nom: nom, code: code } }).then(function (r) {
    S.token = r.token; S.user = r.nom; S.ecran = 'accueil';
    return Promise.all([kvSet('token', r.token), kvSet('user', r.nom)]);
  }).then(function () { return rafraichirCompteurs(); }).then(function () { dessiner(); chargerProduits(); synchroniser(true); });
}

// ---------- ouvrir un bordereau ----------
function lireCode(txt) {
  txt = String(txt || '').trim();
  var m = /^MAROUF:([VA]):(.+)$/i.exec(txt);
  if (m) { return { type: m[1].toUpperCase() === 'A' ? 'arrivage' : 'vente', numero: m[2].trim() }; }
  if (/^[A-Za-z0-9\-_.\/]+$/.test(txt)) { return { type: null, numero: txt }; }
  return null;
}
function ouvrir(type, numero) {
  var cle = type + ':' + numero;
  return api('bordereau', { params: { type: type, numero: numero } }).then(function (rep) {
    rep.cle = rep.bordereau.type + ':' + rep.bordereau.numero; return bPut(rep).then(function () { return rep; });
  }, function (e) {
    if (e.hors) { return bGet(cle).then(function (r) { if (r) { toast('Hors réseau : copie gardée sur le téléphone'); return r; } throw new Error('Pas de réseau et ce bordereau n\'a jamais été ouvert sur ce téléphone'); }); }
    throw e;
  }).then(function (rec) { return entrerBord(rec); });
}
function entrerBord(rec) {
  S.rec = rec; S.ecran = 'bord'; S.ouvertLigne = null;
  return kvGet('draft:' + rec.cle).then(function (d) {
    S.draft = (d && d.cle === rec.cle) ? d : null;
    dessiner(); window.scrollTo(0, 0);
  });
}
function ouvrirCode(txt) {
  var c = lireCode(txt);
  if (!c) { toast('Code non reconnu'); return; }
  if (c.type) { ouvrir(c.type, c.numero).catch(function (e) { alerte(e.message); }); return; }
  ouvrir('vente', c.numero).catch(function (e) {
    if (e.serveur && e.code === 404) { return ouvrir('arrivage', c.numero); }
    throw e;
  }).catch(function (e) { alerte(e.message); });
}
function alerte(msg) {
  modal('<h2>Attention</h2><p>' + h(msg) + '</p><button data-act="fermer">OK</button>');
}

// ---------- gestes ----------
// Principe : tout ce que fait le magasinier sur un bordereau (cocher, décocher, quantité, autre article) reste un BROUILLON
// sur le téléphone. Rien n'est enregistré au stock tant qu'il n'appuie pas sur « Valider ».
function copieSubs(a) { return a.map(function (x) { return { pid: x.pid, nom: x.nom, q: x.q }; }); }
function sommeSubs(subs) { return subs.reduce(function (t, x) { return t + x.q; }, 0); }
function egalLigne(a, b) {
  if (Math.abs(a.main - b.main) > 0.0001 || a.subs.length !== b.subs.length) { return false; }
  return a.subs.every(function (x) { return b.subs.some(function (y) { return y.pid === x.pid && Math.abs(y.q - x.q) < 0.0001; }); });
}
// état « réel » de chaque ligne = serveur + gestes déjà validés mais pas encore envoyés
function lignesAvecLocal(rec) {
  return qAll().then(function (q) {
    var bid = rec.bordereau.id, delta = {}, attente = {};
    q.forEach(function (i) {
      var d = i.data;
      if (i.kind !== 'mouvement' || i.user !== S.user || i.etat === 'refuse' || d.bordereau_id !== bid || !d.ligne_id) { return; }
      var signe = (d.type === 'sortie' || d.type === 'arrivage') ? 1 : ((d.type === 'retour' || (d.type === 'correction' && !d.annule_uuid)) ? -1 : 0);
      if (!signe) { return; }
      delta[d.ligne_id] = delta[d.ligne_id] || {};
      delta[d.ligne_id][d.produit_id] = (delta[d.ligne_id][d.produit_id] || 0) + signe * d.quantite;
      attente[d.ligne_id] = true;
    });
    return rec.lignes.map(function (l) {
      var map = {}, noms = {};
      (l.servis || []).forEach(function (x) { map[x.produit_id] = x.qte; noms[x.produit_id] = x.produit_nom; });
      if (!l.servis && l.traitee) { map[l.produit_id] = l.traitee; }
      var dl = delta[l.ligne_id] || {};
      Object.keys(dl).forEach(function (p) { map[p] = (map[p] || 0) + dl[p]; if (!noms[p]) { noms[p] = (S.produits.filter(function (x) { return String(x.id) === p; })[0] || {}).nom || ('#' + p); } });
      var main = Math.max(0, map[l.produit_id] || 0), subs = [];
      Object.keys(map).forEach(function (p) { if (Number(p) !== l.produit_id && map[p] > 0.0001) { subs.push({ pid: Number(p), nom: noms[p], q: map[p] }); } });
      return { ligne_id: l.ligne_id, produit_id: l.produit_id, produit_nom: l.produit_nom, prevue: l.prevue, main: main, subs: subs, enAttente: !!attente[l.ligne_id] };
    });
  });
}
function valeurLigne(l) { var d = S.draft && S.draft.l[l.ligne_id]; return d ? d : { main: l.main, subs: l.subs }; }
function modifierLigne(l, fn) {
  if (!S.draft) { S.draft = { cle: S.rec.cle, l: {} }; }
  var cur = S.draft.l[l.ligne_id] || { main: l.main, subs: copieSubs(l.subs) };
  fn(cur);
  cur.main = Math.max(0, Math.round(cur.main * 100) / 100);
  if (egalLigne(cur, { main: l.main, subs: l.subs })) { delete S.draft.l[l.ligne_id]; } else { S.draft.l[l.ligne_id] = cur; }
  var cle = S.rec.cle, p;
  if (!Object.keys(S.draft.l).length) { S.draft = null; p = kvDel('draft:' + cle); } else { p = kvSet('draft:' + cle, S.draft); }
  vibre(20);
  return p.then(function () { dessiner(); });
}
function abandonnerBrouillon() {
  var cle = S.rec.cle; S.draft = null; S.ouvertLigne = null;
  return kvDel('draft:' + cle).then(function () { dessiner(); });
}

// calcule ce qu'il faut enregistrer pour passer de l'état réel au brouillon
function planifier(rec, L) {
  var arr = rec.bordereau.type === 'arrivage', apres = rec.bordereau.statut === 'termine';
  var plan = { retraits: [], ajouts: [], restant: [], erreur: null, change: false };
  L.forEach(function (l) {
    if (l.prevue <= 0) { return; }
    var v = valeurLigne(l);
    var total = v.main + sommeSubs(v.subs);
    if (total > l.prevue + 0.0001) { plan.erreur = l.produit_nom + ' : ' + nb(total) + ' pour ' + nb(l.prevue) + ' prévu'; return; }
    if (total < l.prevue - 0.0001) { plan.restant.push({ nom: l.produit_nom, total: total, prevue: l.prevue }); }
    var avant = {}, apresM = {}, noms = {};
    avant[l.produit_id] = l.main; apresM[l.produit_id] = v.main; noms[l.produit_id] = l.produit_nom;
    l.subs.forEach(function (x) { avant[x.pid] = x.q; noms[x.pid] = x.nom; });
    v.subs.forEach(function (x) { apresM[x.pid] = x.q; noms[x.pid] = x.nom; });
    Object.keys(noms).forEach(function (p) {
      var d = Math.round(((apresM[p] || 0) - (avant[p] || 0)) * 100) / 100;
      if (Math.abs(d) < 0.0001) { return; }
      plan.change = true;
      var o = { ligne: l, pid: Number(p), nom: noms[p], q: Math.abs(d) };
      if (d < 0) { plan.retraits.push(o); } else { plan.ajouts.push(o); }
    });
  });
  plan.apres = apres; plan.arr = arr;
  return plan;
}
function executerPlan(rec, plan) {
  var b = rec.bordereau, t = Promise.resolve();
  var retour = !plan.arr;           // facture : toute quantité en moins par rapport à ce qui est enregistré = retour client
  plan.retraits.forEach(function (o) {
    t = t.then(function () {
      return qAdd({ kind: 'mouvement', user: S.user, data: { uuid: uuid(), type: retour ? 'retour' : 'correction', produit_id: o.pid, quantite: o.q,
        bordereau_id: b.id, ligne_id: o.ligne.ligne_id, motif: retour ? 'Retour client — facture n° ' + b.numero : 'Correction réception n° ' + b.numero, date_tel: maintenant() } });
    });
  });
  plan.ajouts.forEach(function (o) {
    t = t.then(function () {
      var subUuid = null, p = Promise.resolve();
      if (o.pid !== o.ligne.produit_id) {
        subUuid = uuid();
        p = qAdd({ kind: 'substitution', user: S.user, data: { uuid: subUuid, bordereau_id: b.id, ligne_id: o.ligne.ligne_id, produit_prevu_id: o.ligne.produit_id, produit_servi_id: o.pid, quantite: o.q } });
      }
      return p.then(function () {
        var m = { uuid: uuid(), type: plan.arr ? 'arrivage' : 'sortie', produit_id: o.pid, quantite: o.q, bordereau_id: b.id, ligne_id: o.ligne.ligne_id, date_tel: maintenant() };
        if (subUuid) { m.substitution_uuid = subUuid; }
        return qAdd({ kind: 'mouvement', user: S.user, data: m });
      });
    });
  });
  if (!plan.apres) { t = t.then(function () { return qAdd({ kind: 'cloture', user: S.user, data: { bordereau_id: b.id } }); }); }
  return t.then(function () {
    b.statut = 'termine'; return bPut(rec);
  }).then(function () { S.draft = null; return kvDel('draft:' + rec.cle); })
    .then(function () { return rafraichirCompteurs(); })
    .then(function () {
      toast(plan.apres ? 'Modifications enregistrées ✔' : 'Bordereau terminé ✔');
      S.ecran = 'accueil'; S.rec = null; dessiner(); synchroniser(true);
    });
}
function valider(rec, L) {
  var plan = planifier(rec, L);
  if (plan.erreur) { alerte('Quantité trop grande — ' + plan.erreur); return; }
  if (plan.apres && !plan.change) { toast('Aucune modification à enregistrer'); return; }
  var go = function () { executerPlan(rec, plan); };
  var retourClient = !plan.arr && plan.retraits.length;
  if (retourClient || plan.apres || !plan.restant.length) {
    if (!retourClient) { go(); return; }
    modal('<h2>Retour client</h2><p>' + plan.retraits.map(function (o) { return h(o.nom) + ' : −' + nb(o.q); }).join('<br>') +
      '</p><p class="petit-txt">Ces articles seront remis en stock et notés comme retour sur la facture ' + h(rec.bordereau.numero) + '.</p>' +
      '<div class="rang"><button class="gris" data-act="fermer">Non</button><button id="ok-term">Oui, enregistrer</button></div>');
    document.getElementById('ok-term').onclick = function () { fermerModal(); go(); };
    return;
  }
  modal('<h2>Il reste des articles</h2><p>' + plan.restant.map(function (l) { return h(l.nom) + ' : ' + nb(l.total) + ' / ' + nb(l.prevue); }).join('<br>') +
    '</p><p class="petit-txt">Terminer quand même ? Ce qui n\'est pas coché restera non servi.</p><div class="rang"><button class="gris" data-act="fermer">Non, continuer</button><button class="orange" id="ok-term">Oui, terminer</button></div>');
  document.getElementById('ok-term').onclick = function () { fermerModal(); go(); };
}

// ---------- fenêtres ----------
function modal(html) { var m = document.getElementById('modal'); m.innerHTML = '<div class="feuille">' + html + '</div>'; m.hidden = false; }
function fermerModal() { var m = document.getElementById('modal'); m.hidden = true; m.innerHTML = ''; }

function choisirProduit(titre, cb, exclu) {
  modal('<div class="haut-modal"><button class="retour-m" data-act="fermer" aria-label="Retour">‹ Retour</button><h2>' + h(titre) + '</h2></div><input id="rech" placeholder="Chercher un article…" autocomplete="off"><div id="res"></div><button class="gris" data-act="fermer" style="margin-top:10px">Retour</button>');
  var inp = document.getElementById('rech'), res = document.getElementById('res');
  function filtre() {
    var mots = inp.value.toLowerCase().split(/\s+/).filter(Boolean);
    var l = S.produits.filter(function (p) { var n = p.nom.toLowerCase(); return mots.every(function (m) { return n.indexOf(m) >= 0; }); }).slice(0, 40);
    res.innerHTML = l.length ? l.map(function (p) { return '<div class="carte cliquable" data-pid="' + p.id + '">' + h(p.nom) + '</div>'; }).join('') :
      '<p class="muet">' + (S.produits.length ? 'Aucun article' : 'Catalogue non chargé (réseau requis une fois)') + '</p>';
  }
  inp.oninput = filtre; filtre(); setTimeout(function () { inp.focus(); }, 50);
  res.onclick = function (e) {
    var c = e.target.closest('[data-pid]'); if (!c) { return; }
    var p = S.produits.filter(function (x) { return String(x.id) === c.getAttribute('data-pid'); })[0];
    fermerModal(); cb(p);
  };
}
function demanderQuantite(titre, sousTitre, def, max, cb, zeroOk) {
  modal('<h2>' + h(titre) + '</h2><p class="petit-txt">' + h(sousTitre) + '</p>' +
    '<div class="rang"><button class="gris" id="moins">−</button><input id="qte" inputmode="decimal" value="' + nb(def) + '" style="text-align:center;font-size:26px"><button class="gris" id="plus">+</button></div>' +
    '<div class="rang"><button class="gris" data-act="fermer">Annuler</button><button id="valider">Valider</button></div>');
  var q = document.getElementById('qte');
  document.getElementById('moins').onclick = function () { q.value = nb(Math.max(0, (parseNb(q.value) || 0) - 1)); };
  document.getElementById('plus').onclick = function () { q.value = nb((parseNb(q.value) || 0) + 1); };
  document.getElementById('valider').onclick = function () {
    var v = parseNb(q.value);
    if (v === null || v < 0 || (v === 0 && !zeroOk)) { toast('Quantité invalide'); return; }
    if (max !== null && v > max + 0.0001) { toast('Maximum : ' + nb(max)); return; }
    fermerModal(); cb(v);
  };
  setTimeout(function () { q.focus(); q.select(); }, 50);
}
function substituer(rec, ligne) {
  var v = valeurLigne(ligne), autres = v.subs;
  choisirProduit('Article réellement servi à la place de : ' + ligne.produit_nom, function (servi) {
    if (servi.id === ligne.produit_id) { toast('C\'est le même article : utilisez la case ou la quantité'); return; }
    var exist = v.subs.filter(function (x) { return x.pid === servi.id; })[0];
    var max = ligne.prevue - sommeSubs(autres) + (exist ? exist.q : 0);
    demanderQuantite('Quantité servie', servi.nom + ' (à la place de ' + ligne.produit_nom + ')', Math.min(max, Math.max(0, ligne.prevue - v.main) || max), max, function (q) {
      modifierLigne(ligne, function (c) {
        var e = c.subs.filter(function (x) { return x.pid === servi.id; })[0];
        if (e) { e.q = q; } else { c.subs.push({ pid: servi.id, nom: servi.nom, q: q }); }
        c.ok = true; c.main = Math.min(c.main, Math.max(0, ligne.prevue - sommeSubs(c.subs)));   // le reste du prévu diminue d'autant
      });
    });
  });
}

// ---------- scan ----------
var scanFlux = null, scanActif = false;
function arreterScan() {
  scanActif = false;
  if (scanFlux) { scanFlux.getTracks().forEach(function (t) { t.stop(); }); scanFlux = null; }
  var s = document.getElementById('scan'); if (s) { s.remove(); }
}
function lancerScan(cb) {
  if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) { alerte('Caméra indisponible (il faut une adresse https). Tapez le numéro à la main.'); return; }
  var s = document.createElement('div'); s.id = 'scan';
  s.innerHTML = '<video playsinline muted></video><div class="viseur"></div><div class="bas"><p class="centre">Visez le QR d\'un bordereau, d\'un arrivage ou d\'une facture (retour, correction…)</p>' +
    '<div class="rang"><input id="scan-num" placeholder="Ou tapez le numéro" autocomplete="off"><button class="petit" id="scan-ok" style="flex:0 0 30%">Ouvrir</button></div><button class="gris" id="scan-x">Fermer</button></div>';
  document.body.appendChild(s);
  document.getElementById('scan-x').onclick = arreterScan;
  var tape = function () { var n = document.getElementById('scan-num').value.trim(); if (n) { arreterScan(); cb(n); } };
  document.getElementById('scan-ok').onclick = tape;
  document.getElementById('scan-num').onkeydown = function (e) { if (e.key === 'Enter') { tape(); } };
  var v = s.querySelector('video');
  navigator.mediaDevices.getUserMedia({ video: { facingMode: { ideal: 'environment' } }, audio: false }).then(function (flux) {
    scanFlux = flux; v.srcObject = flux; scanActif = true; return v.play();
  }).then(function () {
    var det = null;
    try { if (window.BarcodeDetector) { det = new BarcodeDetector({ formats: ['qr_code', 'code_128', 'code_39', 'ean_13'] }); } } catch (e) { try { det = new BarcodeDetector({ formats: ['qr_code'] }); } catch (e2) { det = null; } }
    var cv = document.createElement('canvas'), cx = cv.getContext('2d', { willReadFrequently: true });
    (function boucle() {
      if (!scanActif) { return; }
      var fin = function (txt) { arreterScan(); vibre(60); cb(txt); };
      if (v.readyState >= 2 && v.videoWidth) {
        if (det) {
          det.detect(v).then(function (r) { if (r && r.length) { fin(r[0].rawValue); } else { setTimeout(boucle, 120); } }, function () { setTimeout(boucle, 200); });
          return;
        }
        var w = Math.min(640, v.videoWidth), hh = Math.round(v.videoHeight * w / v.videoWidth);
        cv.width = w; cv.height = hh; cx.drawImage(v, 0, 0, w, hh);
        var im = cx.getImageData(0, 0, w, hh), c = window.jsQR && jsQR(im.data, w, hh, { inversionAttempts: 'dontInvert' });
        if (c && c.data) { fin(c.data); return; }
      }
      setTimeout(boucle, 150);
    })();
  }).catch(function (e) { arreterScan(); alerte('Impossible d\'ouvrir la caméra : ' + (e && e.message ? e.message : e)); });
}

// ---------- écrans ----------
var IC = {
  home: '<svg viewBox="0 0 24 24"><path d="M3 11l9-8 9 8"/><path d="M5 10v10h14V10"/></svg>',
  scan: '<svg viewBox="0 0 24 24"><path d="M4 8V5a1 1 0 011-1h3M16 4h3a1 1 0 011 1v3M20 16v3a1 1 0 01-1 1h-3M8 20H5a1 1 0 01-1-1v-3"/><path d="M4 12h16"/></svg>',
  stock: '<svg viewBox="0 0 24 24"><path d="M21 8l-9-5-9 5 9 5 9-5z"/><path d="M3 8v8l9 5 9-5V8"/><path d="M12 13v8"/></svg>',
  trace: '<svg viewBox="0 0 24 24"><circle cx="11" cy="11" r="7"/><path d="M21 21l-4.3-4.3"/></svg>',
  retour: '<svg viewBox="0 0 24 24"><path d="M9 14L4 9l5-5"/><path d="M4 9h11a5 5 0 010 10h-3"/></svg>',
  compte: '<svg viewBox="0 0 24 24"><path d="M9 11l3 3 8-8"/><path d="M20 12v7a2 2 0 01-2 2H6a2 2 0 01-2-2V5a2 2 0 012-2h9"/></svg>',
  sync: '<svg viewBox="0 0 24 24"><path d="M21 12a9 9 0 01-15.5 6.2L3 16"/><path d="M3 12A9 9 0 0118.5 5.8L21 8"/><path d="M21 3v5h-5M3 21v-5h5"/></svg>'
};
function entete(titre, retour, sous) {
  var ini = (S.user || '?').trim().charAt(0).toUpperCase();
  return '<header class="top">' + (retour ? '<button class="retour" data-act="accueil" aria-label="Retour">‹</button>' : '<div class="avatar">' + h(ini) + '</div>') +
    '<div class="nom">' + h(titre) + (sous ? '<span class="sous">' + h(sous) + '</span>' : '') + '</div><div id="pastilles"></div></header>';
}
function navBas() {
  var a = { accueil: 'accueil', bord: 'accueil', retour: 'accueil', stock: 'stock', trace: 'trace', refus: 'accueil', inventaire: 'inventaire' }[S.ecran];
  function it(act, cle, lib) { return '<a data-act="' + act + '" class="' + (a === act ? 'actif' : '') + '">' + IC[cle] + '<span>' + lib + '</span></a>'; }
  return '<nav class="bas">' + it('accueil', 'home', 'Accueil') + it('stock', 'stock', 'Stock') +
    '<a data-act="scan" class="scan"><span class="rond">' + IC.scan + '</span><span class="t">Scanner</span></a>' +
    it('trace', 'trace', 'Suivi') + it('inventaire', 'compte', 'Comptage') + '</nav>';
}
function dessiner() {
  var f = ecrans[S.ecran] || ecrans.accueil;
  Promise.resolve(f()).then(function (html) { $app.innerHTML = html + (S.ecran === 'login' ? '' : navBas()); majEntete(); if (ecransPost[S.ecran]) { ecransPost[S.ecran](); } });
}
var ecrans = {}, ecransPost = {};

ecrans.login = function () {
  var opts = S.equipe.map(function (n) { return '<option>' + h(n) + '</option>'; }).join('');
  return Promise.resolve('<header class="top"><div class="nom">Stock Magasin BAH - MAROUF</div><div id="pastilles"></div></header><main>' +
    '<h2>Connexion</h2>' +
    (S.equipe.length ? '<select id="nom">' + opts + '</select>' : '<input id="nom" placeholder="Votre nom" autocomplete="username">') +
    '<div style="height:10px"></div><input id="code" type="password" inputmode="numeric" placeholder="Code secret" autocomplete="current-password">' +
    '<div style="height:12px"></div><button id="go" class="grand">Se connecter</button>' +
    '<p class="petit-txt centre">Votre code est personnel : tout ce que vous faites est enregistré à votre nom.</p></main>');
};
ecransPost.login = function () {
  if (S.user) { var sel = document.getElementById('nom'); if (sel) { sel.value = S.user; } }
  var go = function () {
    var nom = document.getElementById('nom').value.trim(), code = document.getElementById('code').value;
    if (!nom || !code) { toast('Nom et code'); return; }
    var b = document.getElementById('go'); b.disabled = true;
    connexion(nom, code).catch(function (e) { b.disabled = false; toast(e.hors ? 'Pas de réseau : connexion impossible' : e.message, 3500); });
  };
  document.getElementById('go').onclick = go;
  document.getElementById('code').onkeydown = function (e) { if (e.key === 'Enter') { go(); } };
  if (!S.equipe.length) { chargerEquipe().then(function () { if (S.equipe.length && S.ecran === 'login') { dessiner(); } }); }
};

ecrans.accueil = function () {
  return bAll().then(function (recs) {
    var en = recs.filter(function (r) { return r.bordereau.statut !== 'termine'; }).sort(function (a, b) { return b.bordereau.id - a.bordereau.id; });
    var liste = en.length ? en.map(function (r) {
      var b = r.bordereau, u = r.lignes.filter(function (l) { return l.prevue > 0; }), fin = u.filter(function (l) { return l.traitee >= l.prevue - 0.0001; }).length;
      var pc = u.length ? Math.round(100 * fin / u.length) : 0;
      return '<div class="carte cliquable bord-carte" data-ouvrir="' + h(r.cle) + '"><div class="tete"><b>' + (b.type === 'arrivage' ? 'Arrivage ' : 'Facture ') + '#' + h(b.numero) + '</b>' +
        (b.statut === 'facture_modifiee' ? '<span class="badge mod">modifiée</span>' : '<span class="badge">' + fin + '/' + u.length + '</span>') + '</div>' +
        '<div class="petit-txt">' + h(b.client_nom || '') + '</div><div class="barre"><i style="width:' + pc + '%"></i></div></div>';
    }).join('') : '<div class="carte centre muet">Aucun bordereau en cours.<br>Scannez un QR pour commencer.</div>';
    var fin5 = recs.filter(function (r) { return r.bordereau.statut === 'termine'; }).sort(function (a, b) { return b.bordereau.id - a.bordereau.id; }).slice(0, 5);
    var finis = fin5.length ? '<h3>Terminés récemment <span style="text-transform:none;letter-spacing:0">(touchez pour un retour ou une correction)</span></h3>' + fin5.map(function (r) {
      var b = r.bordereau;
      return '<div class="carte cliquable bord-carte" data-ouvrir="' + h(r.cle) + '"><div class="tete"><b>' + (b.type === 'arrivage' ? 'Arrivage ' : 'Facture ') + '#' + h(b.numero) + '</b><span class="badge">terminé</span></div>' +
        '<div class="petit-txt">' + h(b.client_nom || '') + '</div></div>';
    }).join('') : '';
    return entete('Bonjour ' + (S.user || ''), false, 'BAH - MAROUF — Magasin') + '<main>' +
      '<div class="hero"><div class="rang" style="margin:0"><input id="num" placeholder="N° de facture, d\'arrivage ou de retour" inputmode="text" autocomplete="off"><button class="petit" id="ouvrir-num" style="flex:0 0 32%">Ouvrir</button></div></div>' +
      '<h3>En cours</h3>' + liste + finis +
      '<h3>Raccourcis</h3><div class="grille">' +
      '<button class="tuile" data-act="retour">' + IC.retour + 'Retour sans bordereau</button>' +
      '<button class="tuile" data-act="sync">' + IC.sync + 'Envoyer maintenant</button></div>' +
      '<div style="height:14px"></div><button class="gris" data-act="deconnexion">Changer de magasinier</button><p class="petit-txt centre" style="margin-top:14px">Version 3 — un seul scanner</p></main>';
  });
};
ecransPost.accueil = function () {
  var go = function () { var v = document.getElementById('num').value; if (v.trim()) { ouvrirCode(v); } };
  document.getElementById('ouvrir-num').onclick = go;
  document.getElementById('num').onkeydown = function (e) { if (e.key === 'Enter') { go(); } };
  if (S.en_ligne) {
    api('bordereaux_en_cours').then(function (r) {
      // bordereaux commencés par un collègue : proposés mais pas ouverts d'office
      return bAll().then(function (recs) {
        var connus = {}; recs.forEach(function (x) { connus[x.cle] = 1; });
        var autres = (r.bordereaux || []).filter(function (b) { return !connus[b.type + ':' + b.numero]; });
        if (!autres.length || S.ecran !== 'accueil') { return; }
        var m = document.querySelector('main'); var d = document.createElement('div');
        d.innerHTML = '<h3>Commencés par un collègue</h3>' + autres.map(function (b) {
          return '<div class="carte cliquable" data-code="' + h(b.type + ':' + b.numero) + '"><b>' + (b.type === 'arrivage' ? '📥 ' : '🧾 ') + h(b.numero) + '</b> <span class="petit-txt">' + h(b.client_nom || '') + ' — ' + b.lignes_finies + '/' + b.lignes + '</span></div>';
        }).join('');
        m.insertBefore(d, m.querySelector('h3:nth-of-type(2)'));
      });
    }).catch(function () {});
  }
};

ecrans.bord = function () {
  var rec = S.rec; if (!rec) { S.ecran = 'accueil'; return ecrans.accueil(); }
  return lignesAvecLocal(rec).then(function (L) {
    var b = rec.bordereau, arr = b.type === 'arrivage', termine = b.statut === 'termine';
    S.lignes = L;
    var utiles = L.filter(function (l) { return l.prevue > 0; });
    var tot = function (l) { var v = valeurLigne(l); return v.main + sommeSubs(v.subs); };
    var fini = utiles.filter(function (l) { return tot(l) >= l.prevue - 0.0001; }).length;
    var pc = utiles.length ? Math.round(100 * fini / utiles.length) : 0;
    var nbMod = S.draft ? Object.keys(S.draft.l).length : 0;
    var dateTxt = b.date_document ? String(b.date_document).slice(0, 10).split('-').reverse().join('/') : '';
    var html = entete((arr ? 'Arrivage #' : 'Facture #') + b.numero, true, b.client_nom || '') + '<main>';
    html += '<div class="entreprise"><div class="titre">BAH - MAROUF</div><div class="sous-titre">Vendeur de Matériaux de Constructions</div>' +
      '<div class="contact">Tél : (+224) 622 49 55 25 / 664 86 63 03 / 655 77 15 15 / 662 77 07 07<br>A Sonfonia T7 - Conakry — République de Guinée</div></div>';
    html += '<div class="boite-facture"><div class="entete-doc"><h3 class="titre-doc">' + (arr ? 'Bon de Réception #' : 'Bordereau de Livraison #') + h(b.numero) + '</h3></div>' +
      '<table class="infos"><tr><th>' + (arr ? 'Fournisseur' : 'Nom du client') + ' :</th><td>' + h(b.client_nom || '—') + '</td></tr>' +
      '<tr><th>' + (arr ? 'Date de réception' : 'Date de livraison') + ' :</th><td>' + h(dateTxt) + '</td></tr></table>' +
      '<div class="avancement"><div class="anneau" style="--p:' + pc + '"><span>' + pc + '%</span></div><div><b>' + fini + ' / ' + utiles.length + ' articles</b><br><span class="petit-txt">' + (arr ? 'reçus' : 'servis') + '</span></div></div>';
    if (rec.modifie || b.statut === 'facture_modifiee') {
      html += '<div class="bandeau"><b>⚠ La facture a été modifiée après le début du travail</b><br>' +
        (rec.differences || []).map(function (d) { return '• ' + h(d.produit) + ' : ' + (d.genre === 'ajoute' ? 'ajouté (' + nb(d.apres) + ')' : d.genre === 'retire' ? 'retiré (' + nb(d.avant) + ')' : nb(d.avant) + ' → ' + nb(d.apres)); }).join('<br>') +
        '<div style="height:8px"></div><button class="orange" data-act="accepter">Accepter la nouvelle version</button></div>';
    }
    if (termine) { html += '<div class="bandeau ok"><b>✔ Bordereau terminé</b><br><span class="petit-txt">' + (arr ? 'Pour corriger la réception' : 'Pour un retour client') + ' : changez la quantité (ou décochez l\'article), puis appuyez sur « Valider les modifications ».</span></div>'; }
    if (nbMod) { html += '<div class="bandeau brouillon"><b>Modifications non validées (' + nbMod + ')</b><br><span class="petit-txt">Rien n\'est enregistré tant que vous n\'avez pas validé.</span><div style="height:8px"></div><button class="gris petit" data-act="abandon">Annuler mes modifications</button></div>'; }
    html += '<div class="articles"><div class="th"><span>N°</span><span>' + (arr ? 'Article à recevoir' : 'Article à livrer') + '</span><span style="text-align:center">' + (arr ? 'Reçu' : 'Servi') + '</span><span></span></div>';
    var n = 0;
    L.forEach(function (l) {
      if (l.prevue <= 0) { return; }
      n++;
      var v = valeurLigne(l), t = v.main + sommeSubs(v.subs), modif = !!(S.draft && S.draft.l[l.ligne_id]);
      var cl = t >= l.prevue - 0.0001 ? 'fini' : (t > 0 ? 'partiel' : '');
      var conf = modif && v.ok && cl !== 'fini';   // quantité saisie à la main : la case montre qu'elle est prise en compte
      html += '<div class="art-ligne ' + cl + (conf ? ' confirme' : '') + (modif ? ' modifie' : '') + (S.ouvertLigne === l.ligne_id ? ' ouvert' : '') + '" data-ligne="' + l.ligne_id + '"><div class="rang1">' +
        '<span class="num">' + n + '</span><div class="nom-art" data-act="outils">' + h(l.produit_nom) +
        (l.enAttente && !modif ? '<div class="petit-txt">à envoyer…</div>' : '') + (modif ? '<div class="petit-txt">modifié</div>' : '') + '</div>' +
        '<div class="qte" data-act="qte"><b>' + nb(t) + '</b><small>sur ' + nb(l.prevue) + '</small></div>' +
        '<div class="case" data-act="cocher">' + (cl === 'fini' || conf ? '✓' : '') + '</div></div>';
      v.subs.forEach(function (x) {
        html += '<div class="sub"><span>↳ servi à la place : <b>' + h(x.nom) + '</b></span><b>× ' + nb(x.q) + '</b><button class="x" data-act="retirer-sub" data-sp="' + x.pid + '" aria-label="Retirer">✕</button></div>';
      });
      html += '<div class="outils"><button class="gris" data-act="qte">Quantité…</button>' + (arr ? '' : '<button class="gris" data-act="subst">Autre article</button>') + '<button class="gris" data-act="zero">Remettre à 0</button></div></div>';
    });
    html += '</div><p class="legende">Une quantité en moins sur un article déjà enregistré = retour client. Touchez la case pour tout servir ou pour décocher. Touchez la quantité pour la changer. Touchez le nom pour « Autre article ». Rien n\'est enregistré avant « Valider ».</p><div class="pied-doc">Merci pour votre confiance !<b>NB : Les marchandises vendues ne sont ni reprises, ni échangées.</b></div></div>';
    html += '<div class="pied"><button class="grand' + (termine && !nbMod ? ' gris' : '') + '" data-act="terminer">' + (termine ? '✔ Valider les modifications' : '✔ Valider et terminer') + '</button></div></main>';
    return html;
  });
};

ecrans.retour = function () {
  return Promise.resolve(entete('Retour client', true) + '<main><p>Article rapporté par un client (remis en stock).</p>' +
    '<button class="sec" id="choix">' + (S.retourProd ? h(S.retourProd.nom) : 'Choisir l\'article') + '</button>' +
    '<div style="height:8px"></div><input id="rq" inputmode="decimal" placeholder="Quantité"><div style="height:8px"></div>' +
    '<input id="rm" placeholder="Raison / n° de facture (obligatoire)"><div style="height:12px"></div><button class="grand" id="rok">Enregistrer le retour</button></main>');
};
ecransPost.retour = function () {
  document.getElementById('choix').onclick = function () { choisirProduit('Article retourné', function (p) { S.retourProd = p; dessiner(); }); };
  document.getElementById('rok').onclick = function () {
    var q = parseNb(document.getElementById('rq').value), m = document.getElementById('rm').value.trim();
    if (!S.retourProd) { toast('Choisissez l\'article'); return; }
    if (q === null || q <= 0) { toast('Quantité invalide'); return; }
    if (!m) { toast('Indiquez la raison'); return; }
    var mv = { uuid: uuid(), type: 'retour', produit_id: S.retourProd.id, quantite: q, motif: m, date_tel: maintenant() };
    qAdd({ kind: 'mouvement', user: S.user, data: mv }).then(function () { S.retourProd = null; return rafraichirCompteurs(); })
      .then(function () { toast('Retour enregistré ✔'); S.ecran = 'accueil'; dessiner(); synchroniser(true); });
  };
};

ecrans.stock = function () {
  return Promise.resolve(entete('Stock du magasin', true) + '<main><input id="q" placeholder="Chercher un article…" autocomplete="off"><div id="liste"></div></main>');
};
ecransPost.stock = function () {
  var q = document.getElementById('q'), t, liste = document.getElementById('liste');
  function charge() {
    if (!S.en_ligne) { liste.innerHTML = '<p class="muet">Hors réseau : le stock n\'est pas disponible.</p>'; return; }
    api('stock', { params: { q: q.value.trim() } }).then(function (r) {
      liste.innerHTML = '<table>' + (r.stock || []).map(function (s) { return '<tr><td>' + h(s.nom) + '</td><td class="n"><b>' + nb(s.stock) + '</b></td></tr>'; }).join('') + '</table>';
    }).catch(function (e) { liste.innerHTML = '<p class="neg">' + h(e.message) + '</p>'; });
  }
  q.oninput = function () { clearTimeout(t); t = setTimeout(charge, 350); };
  charge();
};

function dMoins(n) { var d = new Date(); d.setDate(d.getDate() - n); var p = function (x) { return ('0' + x).slice(-2); }; return d.getFullYear() + '-' + p(d.getMonth() + 1) + '-' + p(d.getDate()); }
var LIB = { sortie: 'Sortie', arrivage: 'Arrivage', retour: 'Retour', inventaire: 'Comptage', correction: 'Correction' };
function fr(d) { return String(d).slice(0, 10).split('-').reverse().join('/'); }
ecrans.trace = function () {
  var tabs = [['historique', 'Historique'], ['jour', 'Un jour'], ['subs', 'Substitutions']];
  if (!S.f.du && !S.f.au && !S.f.init) { S.f.du = dMoins(30); S.f.au = aujourdhui(); S.f.init = true; }
  if (!S.jour) { S.jour = aujourdhui(); }
  var f = S.f, filtres = '';
  if (S.tab === 'historique') {
    filtres = '<div class="carte filtres"><div class="chips"><button class="petit gris" data-chip="0">Aujourd\'hui</button><button class="petit gris" data-chip="7">7 jours</button><button class="petit gris" data-chip="30">30 jours</button><button class="petit gris" data-chip="tout">Tout</button></div>' +
      '<div class="dates"><span class="petit-txt">Du</span><input type="date" id="f-du" value="' + h(f.du) + '"><span class="petit-txt">au</span><input type="date" id="f-au" value="' + h(f.au) + '"></div>' +
      '<div class="rang"><select id="f-type"><option value="">Tous les gestes</option>' + Object.keys(LIB).map(function (k) { return '<option value="' + k + '"' + (f.type === k ? ' selected' : '') + '>' + LIB[k] + '</option>'; }).join('') + '</select></div>' +
      '<div class="rang"><button class="sec" id="f-prod">' + (f.produit ? h(f.produit.nom) : 'Tous les articles') + '</button>' + (f.produit ? '<button class="gris petit" id="f-prod-x" style="flex:0 0 52px">✕</button>' : '') + '</div>' +
      '<input id="f-bord" placeholder="N° de facture / d\'arrivage" value="' + h(f.bord) + '"></div><div id="resume"></div>';
  } else if (S.tab === 'jour') {
    filtres = '<div class="carte filtres"><label>Jour<input type="date" id="f-jour" value="' + h(S.jour) + '"></label></div>';
  }
  return Promise.resolve(entete('Traçabilité', true) + '<main><div class="rang">' + tabs.map(function (t) {
    return '<button class="petit ' + (S.tab === t[0] ? '' : 'gris') + '" data-tab="' + t[0] + '">' + t[1] + '</button>';
  }).join('') + '</div>' + filtres + '<div id="liste"><p class="muet">Chargement…</p></div></main>');
};
ecransPost.trace = function () {
  var liste = document.getElementById('liste');
  if (!S.en_ligne) { liste.innerHTML = '<p class="muet">Hors réseau.</p>'; return; }
  var erreurTrace = function (e) { liste.innerHTML = '<p class="neg">' + h(e.message) + '</p>'; };
  if (S.tab === 'historique') {
    var f = S.f, tm;
    var charge = function () {
      var p = { limite: f.limite };
      if (f.du) { p.du = f.du; } if (f.au) { p.au = f.au; } if (f.type) { p.type = f.type; } if (f.produit) { p.produit_id = f.produit.id; } if (f.bord) { p.bordereau = f.bord; }
      api('mouvements', { params: p }).then(function (r) { dessinerTrace(r); }).catch(erreurTrace);
    };
    var relance = function () { f.limite = 200; clearTimeout(tm); tm = setTimeout(charge, 300); };
    document.getElementById('f-du').onchange = function () { f.du = this.value; relance(); };
    document.getElementById('f-au').onchange = function () { f.au = this.value; relance(); };
    document.getElementById('f-type').onchange = function () { f.type = this.value; relance(); };
    document.getElementById('f-bord').oninput = function () { f.bord = this.value.trim(); relance(); };
    document.getElementById('f-prod').onclick = function () { choisirProduit('Voir l\'historique d\'un article', function (p) { f.produit = p; f.limite = 200; dessiner(); }); };
    var px = document.getElementById('f-prod-x'); if (px) { px.onclick = function () { f.produit = null; f.limite = 200; dessiner(); }; }
    Array.prototype.forEach.call(document.querySelectorAll('[data-chip]'), function (bt) {
      bt.onclick = function () {
        var c = bt.getAttribute('data-chip');
        if (c === 'tout') { f.du = ''; f.au = ''; } else { f.du = dMoins(Number(c)); f.au = aujourdhui(); }
        document.getElementById('f-du').value = f.du; document.getElementById('f-au').value = f.au; relance();
      };
    });
    charge();
  } else if (S.tab === 'jour') {
    var charger = function () {
      api('resume', { params: { jour: S.jour } }).then(function (r) {
        liste.innerHTML = '<h3>Articles du ' + h(fr(S.jour)) + '</h3><table><tr><th>Article</th><th class="n">Entrées</th><th class="n">Sorties</th><th class="n">Retours</th></tr>' + (r.articles || []).map(function (a) {
          return '<tr><td>' + h(a.produit_nom) + '</td><td class="n">' + nb(a.arrivages) + '</td><td class="n">' + nb(a.sorties) + '</td><td class="n">' + nb(a.retours) + '</td></tr>';
        }).join('') + '</table>' + ((r.articles || []).length ? '' : '<p class="muet">Rien ce jour-là.</p>') + '<h3>Par magasinier</h3><table>' + (r.par_magasinier || []).map(function (p) {
          return '<tr><td>' + h(p.magasinier) + '</td><td>' + h(LIB[p.type] || p.type) + '</td><td class="n">' + p.nb_mouvements + ' gestes</td></tr>';
        }).join('') + '</table>';
      }).catch(erreurTrace);
    };
    document.getElementById('f-jour').onchange = function () { if (this.value) { S.jour = this.value; charger(); } };
    charger();
  } else {
    api('substitutions', { params: { statut: 'a_verifier' } }).then(function (r) {
      var l = r.substitutions || [];
      liste.innerHTML = (l.length ? '<p class="petit-txt">À remettre au comptable (articles servis à la place de ceux de la facture).</p>' : '<p class="muet">Aucune substitution en attente.</p>') +
        l.map(function (s) {
          return '<div class="carte"><b>' + h(s.produit_prevu_nom) + '</b> → <b>' + h(s.produit_servi_nom) + '</b> × ' + nb(s.quantite) + '<br><span class="petit-txt">Facture ' + h(s.bordereau) + ' — ' + h(s.magasinier) + ' — ' + h(String(s.cree_le).slice(5, 16)) + '</span></div>';
        }).join('') + (l.length ? '<button id="remis">Marquer « remis au comptable »</button>' : '');
      var bt = document.getElementById('remis');
      if (bt) { bt.onclick = function () { api('substitutions_statut', { body: { statut: 'remis_comptable', ids: l.map(function (s) { return s.id; }) } }).then(function () { toast('Fait ✔'); dessiner(); }).catch(function (e) { toast(e.message); }); }; }
    }).catch(erreurTrace);
  }
};
function dessinerTrace(r) {
  var liste = document.getElementById('liste'), res = document.getElementById('resume');
  if (!liste || S.ecran !== 'trace') { return; }
  var par = {}; (r.resume || []).forEach(function (x) { par[x.type] = x; });
  var q = function (t) { return par[t] ? Number(par[t].qte) : 0; };
  var autres = q('correction') + q('inventaire');
  var cartes = '<div class="stats">' +
    '<div class="stat"><small>Arrivages</small><b class="pos">+' + nb(q('arrivage')) + '</b></div>' +
    '<div class="stat"><small>Sorties</small><b class="neg">' + nb(q('sortie')) + '</b></div>' +
    '<div class="stat"><small>Retours</small><b class="pos">+' + nb(q('retour')) + '</b></div>' +
    '<div class="stat"><small>Corrections / comptages</small><b>' + (autres > 0 ? '+' : '') + nb(autres) + '</b></div></div>';
  if (r.produit) { cartes = '<div class="carte stock-art"><small>Stock actuel — ' + h(r.produit.nom) + '</small><b>' + nb(r.produit.stock) + '</b></div>' + cartes; }
  res.innerHTML = cartes;
  var l = r.mouvements || [], jour = '', html = '';
  l.forEach(function (m) {
    var d = String(m.date_serveur), j = d.slice(0, 10);
    if (j !== jour) { jour = j; html += '<h3>' + h(fr(j)) + '</h3>'; }
    var q = Number(m.quantite), ref = '';
    if (m.bordereau) { ref = (m.bordereau_type === 'arrivage' ? 'Arrivage n° ' : 'Facture n° ') + m.bordereau + (m.client_nom ? ' — ' + m.client_nom : ''); }
    html += '<div class="carte tr t-' + h(m.type) + '"><div class="tr-h"><b class="lien" data-fprod="' + m.produit_id + '" data-nom="' + h(m.produit_nom) + '">' + h(m.produit_nom) + '</b><span class="' + (q >= 0 ? 'pos' : 'neg') + '">' + (q > 0 ? '+' : '') + nb(q) + '</span></div>' +
      '<div class="petit-txt"><span class="badge">' + h(LIB[m.type] || m.type) + '</span> ' + h(d.slice(11, 16)) + ' — ' + h(m.magasinier) + '</div>' +
      (ref ? '<div class="petit-txt">' + h(ref) + '</div>' : '') +
      (m.remplace ? '<div class="petit-txt">Servi à la place de : <b>' + h(m.remplace) + '</b></div>' : '') +
      (m.motif ? '<div class="petit-txt">' + h(m.motif) + '</div>' : '') +
      (m.solde !== undefined && m.solde !== null ? '<div class="petit-txt">Stock après : <b>' + nb(m.solde) + '</b></div>' : '') + '</div>';
  });
  if (!l.length) { html = '<p class="muet">Aucun geste pour ces filtres.</p>'; }
  if (l.length >= r.limite) { html += '<button class="gris" data-act="plus-trace">Afficher plus</button>'; }
  liste.innerHTML = html;
}

ecrans.refus = function () {
  return qAll().then(function (q) {
    var r = q.filter(function (i) { return i.etat === 'refuse' && i.user === S.user; });
    return entete('Gestes refusés', true) + '<main><p class="petit-txt">Ces gestes n\'ont pas été acceptés par le serveur (ex. quantité supérieure à la facture). Rien n\'a été compté en stock.</p>' +
      (r.map(function (i) {
        var d = i.data, desc = i.kind === 'mouvement' ? (d.type + ' ' + (d.quantite || '')) : i.kind;
        return '<div class="carte"><b>' + h(desc) + '</b><br><span class="neg">' + h(i.raison) + '</span><br><button class="petit gris" data-supp="' + i.id + '" style="margin-top:6px">Supprimer</button></div>';
      }).join('') || '<p class="muet">Aucun.</p>') + '</main>';
  });
};

ecrans.inventaire = function () {
  return Promise.resolve(entete('Comptage physique', true) + '<main><p>Comptez un article et saisissez la quantité réelle : l\'écart avec le stock est enregistré à votre nom.</p>' +
    '<button class="sec" id="choix">' + (S.invProd ? h(S.invProd.nom) : 'Choisir l\'article') + '</button><div style="height:8px"></div>' +
    '<input id="iq" inputmode="decimal" placeholder="Quantité comptée"><div style="height:12px"></div><button class="grand" id="iok">Enregistrer le comptage</button></main>');
};
ecransPost.inventaire = function () {
  document.getElementById('choix').onclick = function () { choisirProduit('Article compté', function (p) { S.invProd = p; dessiner(); }); };
  document.getElementById('iok').onclick = function () {
    var q = parseNb(document.getElementById('iq').value);
    if (!S.invProd) { toast('Choisissez l\'article'); return; }
    if (q === null || q < 0) { toast('Quantité invalide'); return; }
    if (!S.en_ligne) { toast('Le comptage demande du réseau'); return; }
    api('inventaire', { body: { session_uuid: uuid(), motif: 'Comptage de ' + S.user, lignes: [{ produit_id: S.invProd.id, quantite: q }] } }).then(function (r) {
      var x = (r.resultat || [])[0] || {};
      toast(x.statut === 'identique' ? 'Le stock était déjà exact ✔' : x.statut === 'ok' ? 'Écart enregistré : ' + (x.ecart > 0 ? '+' : '') + nb(x.ecart) : 'Refusé', 3500);
      S.invProd = null; S.ecran = 'accueil'; dessiner();
    }).catch(function (e) { toast(e.message, 3500); });
  };
};

// ---------- clics ----------
function ligneDe(el) { var n = el.closest('[data-ligne]'); if (!n) { return null; } var id = Number(n.getAttribute('data-ligne')); return (S.lignes || []).filter(function (l) { return l.ligne_id === id; })[0] || null; }
document.addEventListener('click', function (e) {
  var t = e.target;
  var ouvr = t.closest('[data-ouvrir]');
  if (ouvr) { bGet(ouvr.getAttribute('data-ouvrir')).then(function (r) { if (r) { entrerBord(r); ouvrir(r.bordereau.type, r.bordereau.numero).catch(function () {}); } }); return; }
  var fp = t.closest('[data-fprod]'); if (fp) { S.f.produit = { id: Number(fp.getAttribute('data-fprod')), nom: fp.getAttribute('data-nom') }; S.f.limite = 200; dessiner(); window.scrollTo(0, 0); return; }
  var cd = t.closest('[data-code]');
  if (cd) { ouvrirCode('MAROUF:' + (cd.getAttribute('data-code').split(':')[0] === 'arrivage' ? 'A' : 'V') + ':' + cd.getAttribute('data-code').split(':').slice(1).join(':')); return; }
  var tb = t.closest('[data-tab]'); if (tb) { S.tab = tb.getAttribute('data-tab'); dessiner(); return; }
  var sp = t.closest('[data-supp]'); if (sp) { qDel(Number(sp.getAttribute('data-supp'))).then(rafraichirCompteurs).then(dessiner); return; }
  var pid = t.closest('[data-act]'); if (!pid) { return; }
  var act = pid.getAttribute('data-act'), rec = S.rec;
  switch (act) {
    case 'fermer': fermerModal(); break;
    case 'accueil': S.ecran = 'accueil'; S.rec = null; dessiner(); break;
    case 'scan': lancerScan(ouvrirCode); break;
    case 'retour': case 'stock': case 'trace': case 'inventaire': case 'refus': S.ecran = act; S.rec = null; dessiner(); window.scrollTo(0, 0); break;
    case 'sync': synchroniser(false).then(function () { toast(S.nbFile ? 'Encore ' + S.nbFile + ' à envoyer' : 'Tout est envoyé ✔'); }); break;
    case 'deconnexion': if (S.nbFile && !confirm('Des gestes ne sont pas encore envoyés. Ils seront gardés et envoyés à votre prochaine connexion. Continuer ?')) { break; } S.token = null; kvDel('token'); S.ecran = 'login'; dessiner(); break;
    case 'cocher': {
      var l = ligneDe(pid); if (!l || !rec) { break; }
      var vc = valeurLigne(l);
      var tc = vc.main + sommeSubs(vc.subs);
      if (tc >= l.prevue - 0.0001) { modifierLigne(l, function (c) { c.main = 0; c.subs = []; c.ok = false; }); }
      else { modifierLigne(l, function (c) { c.main = Math.max(0, l.prevue - sommeSubs(c.subs)); c.ok = false; }); }
      break; }
    case 'qte': {
      var lq = ligneDe(pid); if (!lq || !rec) { break; }
      var vq = valeurLigne(lq), maxq = lq.prevue - sommeSubs(vq.subs), arrq = rec.bordereau.type === 'arrivage';
      demanderQuantite(arrq ? 'Quantité reçue' : 'Quantité servie', lq.produit_nom + ' — prévu ' + nb(lq.prevue), Math.min(vq.main, maxq), maxq,
        function (q) { modifierLigne(lq, function (c) { c.main = q; c.ok = true; }); }, true);
      break; }
    case 'subst': { var ls = ligneDe(pid); if (ls) { substituer(rec, ls); } break; }
    case 'zero': { var lz = ligneDe(pid); if (lz) { modifierLigne(lz, function (c) { c.main = 0; c.subs = []; }); } break; }
    case 'retirer-sub': {
      var lr = ligneDe(pid), sp = Number(pid.getAttribute('data-sp'));
      if (lr) { modifierLigne(lr, function (c) { c.subs = c.subs.filter(function (x) { return x.pid !== sp; }); }); } break; }
    case 'abandon': if (rec) { abandonnerBrouillon(); } break;
    case 'outils': { var lo = ligneDe(pid); if (lo) { S.ouvertLigne = (S.ouvertLigne === lo.ligne_id) ? null : lo.ligne_id; dessiner(); } break; }
    case 'terminer': if (rec) { valider(rec, S.lignes); } break;
    case 'plus-trace': S.f.limite += 200; dessiner(); break;
    case 'accepter':
      api('accepter_modification', { body: { bordereau_id: rec.bordereau.id } }).then(function (n) {
        n.cle = rec.cle; S.rec = n; return bPut(n);
      }).then(function () { toast('Nouvelle version acceptée ✔'); dessiner(); }).catch(function (er) { toast(er.hors ? 'Réseau requis pour accepter' : er.message, 3500); });
      break;
  }
});

// ---------- démarrage ----------
window.addEventListener('online', function () { S.en_ligne = true; majEntete(); synchroniser(true); });
window.addEventListener('offline', function () { S.en_ligne = false; majEntete(); });
setInterval(function () { if (S.token && S.en_ligne && S.nbFile) { synchroniser(true); } }, 30000);

if ('serviceWorker' in navigator) { window.addEventListener('load', function () { navigator.serviceWorker.register('sw.js?v=10').catch(function () {}); }); }
if (navigator.storage && navigator.storage.persist) { try { navigator.storage.persist(); } catch (e) {} }

chargerSession().then(rafraichirCompteurs).then(function () {
  dessiner();
  if (S.token) { chargerProduits(); synchroniser(true); } else { chargerEquipe().then(function () { if (S.ecran === 'login') { dessiner(); } }); }
}).catch(function (e) { $app.innerHTML = '<main><p class="neg">Stockage du téléphone indisponible : ' + h(e && e.message) + '</p></main>'; });

})();
