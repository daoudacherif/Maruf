// Dessine le code QR des bordereaux. Cherche tous les éléments
//   <div class="qr-bordereau" data-code="MAROUF:V:0415"></div>
// et y insère un QR en SVG (net à l'impression, aucune image à charger).
// Format du code :  MAROUF:V:<n° facture>   (vente, comptant ou à terme)
//                   MAROUF:A:<n° bon d'arrivage>
(function () {
  function dessiner() {
    if (typeof qrcode === 'undefined') { return; }
    var els = document.querySelectorAll('.qr-bordereau');
    for (var i = 0; i < els.length; i++) {
      var code = els[i].getAttribute('data-code');
      if (!code) { continue; }
      var qr = qrcode(0, 'M');
      qr.addData(code);
      qr.make();
      els[i].innerHTML = qr.createSvgTag({ cellSize: 4, margin: 8, scalable: true });
      var svg = els[i].firstChild;
      if (svg && svg.style) { svg.style.width = '110px'; svg.style.height = '110px'; }
    }
  }
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', dessiner);
  } else {
    dessiner();
  }
})();
