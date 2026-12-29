// Étiquettes : dessine les QR codes dans le navigateur (rien n'est envoyé sur Internet).
document.querySelectorAll('[data-qr]').forEach(function (el) {
  var q = qrcode(0, 'M'); qrcode.stringToBytes = qrcode.stringToBytesFuncs['UTF-8'] || qrcode.stringToBytes;
  q.addData(el.dataset.qr); q.make();
  var n = q.getModuleCount(), d = '', ns = 'http://www.w3.org/2000/svg';
  for (var y = 0; y < n; y++) for (var x = 0; x < n; x++) if (q.isDark(y, x)) d += 'M' + (x + 4) + ' ' + (y + 4) + 'h1v1h-1z';
  var s = document.createElementNS(ns, 'svg'), p = document.createElementNS(ns, 'path');
  s.setAttribute('viewBox', '0 0 ' + (n + 8) + ' ' + (n + 8)); p.setAttribute('d', d); s.appendChild(p); el.appendChild(s);
});

// Scan par caméra : remplit le champ puis valide. La caméra se rallume après chaque scan.
var bouton = document.getElementById('camera');
if (bouton) {
  var form = document.getElementById('scan'), video = document.getElementById('video'), texte = document.getElementById('camera-texte'), arret = null;
  var memoire = { lire: function (k) { try { return sessionStorage.getItem(k) || ''; } catch (e) { return ''; } }, ecrire: function (k, v) { try { sessionStorage.setItem(k, v); } catch (e) {} } };
  var dire = function (t) { texte.textContent = t; };
  var eteindre = function () { if (arret) arret.stop(); arret = null; video.hidden = true; bouton.textContent = 'Utiliser la caméra'; dire(''); };
  var allumer = function () {
    if (!navigator.mediaDevices) { dire('La caméra ne marche pas ici. Utilise une douchette USB ou tape le code.'); return; }
    video.hidden = false; bouton.textContent = 'Arrêter la caméra'; dire('Montre le code à la caméra.');
    var fini = false;
    new ZXingBrowser.BrowserMultiFormatReader().decodeFromConstraints({ video: { facingMode: 'environment' } }, video, function (r, err, c) {
      arret = c;
      if (!r || fini) return;
      var code = r.getText(), dernier = memoire.lire('code'), quand = Number(memoire.lire('quand'));
      if (code === dernier && Date.now() - quand < 3000) return; // même produit encore devant la caméra
      fini = true; memoire.ecrire('code', code); memoire.ecrire('quand', String(Date.now()));
      form.elements.code.value = code; c.stop(); form.requestSubmit();
    }).catch(function (e) {
      eteindre(); memoire.ecrire('camera', '');
      dire(e.name === 'NotAllowedError' ? "Autorise la caméra dans le navigateur puis réessaie." : 'Aucune caméra utilisable. Utilise une douchette USB ou tape le code.');
    });
  };
  bouton.addEventListener('click', function () { if (video.hidden) { memoire.ecrire('camera', '1'); allumer(); } else { memoire.ecrire('camera', ''); eteindre(); } });
  if (memoire.lire('camera') === '1') allumer();
}
