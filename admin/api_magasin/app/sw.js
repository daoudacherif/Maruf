// Garde l'application disponible sans réseau. Les appels à l'API ne passent jamais par ici.
var VERSION = 'magasin-v10';
var FICHIERS = ['./', 'index.html', 'style.css', 'app.js', 'config.js', 'jsQR.js', 'manifest.json', 'icons/icon-192.png', 'icons/icon-512.png'];

self.addEventListener('install', function (e) {
  e.waitUntil(caches.open(VERSION).then(function (c) { return c.addAll(FICHIERS); }).then(function () { return self.skipWaiting(); }));
});
self.addEventListener('activate', function (e) {
  e.waitUntil(caches.keys().then(function (ks) {
    return Promise.all(ks.filter(function (k) { return k !== VERSION; }).map(function (k) { return caches.delete(k); }));
  }).then(function () { return self.clients.claim(); }));
});
self.addEventListener('fetch', function (e) {
  var req = e.request, url = new URL(req.url);
  if (req.method !== 'GET' || url.origin !== location.origin || url.search.indexOf('r=') !== -1 || /index\.php$/.test(url.pathname)) { return; }
  // réseau d'abord (on reçoit les mises à jour), sinon la copie gardée
  e.respondWith(fetch(req).then(function (rep) {
    if (rep && rep.ok) { var copie = rep.clone(); caches.open(VERSION).then(function (c) { c.put(req, copie); }); }
    return rep;
  }).catch(function () {
    return caches.match(req).then(function (r) { return r || caches.match('index.html'); });
  }));
});
