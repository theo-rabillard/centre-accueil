// Étiquettes : dessine les QR codes dans le navigateur (rien n'est envoyé sur Internet).
document.querySelectorAll('[data-qr]').forEach(function (el) {
  var q = qrcode(0, 'M'); qrcode.stringToBytes = qrcode.stringToBytesFuncs['UTF-8'] || qrcode.stringToBytes;
  q.addData(el.dataset.qr); q.make();
  var n = q.getModuleCount(), d = '', ns = 'http://www.w3.org/2000/svg';
  for (var y = 0; y < n; y++) for (var x = 0; x < n; x++) if (q.isDark(y, x)) d += 'M' + (x + 4) + ' ' + (y + 4) + 'h1v1h-1z';
  var s = document.createElementNS(ns, 'svg'), p = document.createElementNS(ns, 'path');
  s.setAttribute('viewBox', '0 0 ' + (n + 8) + ' ' + (n + 8)); p.setAttribute('d', d); s.appendChild(p); el.appendChild(s);
});

// Scan avec la caméra du téléphone, de la tablette ou de l'ordinateur.
// En continu quand la connexion est sûre (HTTPS ou cet ordinateur) ; sinon on prend le code en photo.
(function () {
  if (!document.querySelector('[data-camera]')) return;
  var FORMATS = ['QR_CODE', 'EAN_13', 'EAN_8', 'UPC_A', 'UPC_E', 'CODE_128', 'CODE_39', 'ITF', 'DATA_MATRIX'];
  var fen, video, etat, champ, form, une, arret = null, piste = null, dernier = '', quand = 0, occupe = false, son;
  function lecteur() { var h = new Map(); h.set(2, FORMATS.map(function (f) { return ZXingBrowser.BarcodeFormat[f]; })); h.set(3, true); return new ZXingBrowser.BrowserMultiFormatReader(h, { delayBetweenScanAttempts: 120, delayBetweenScanSuccess: 300 }); }
  function el(t, c, x) { var e = document.createElement(t); if (c) e.className = c; if (x) e.textContent = x; return e; }
  function bip(ok) {
    if (navigator.vibrate) navigator.vibrate(ok ? 80 : [80, 60, 160]);
    try { son = son || new (window.AudioContext || window.webkitAudioContext)(); var o = son.createOscillator(), g = son.createGain(); o.frequency.value = ok ? 1200 : 300; g.gain.value = 0.15; o.connect(g); g.connect(son.destination); o.start(); o.stop(son.currentTime + (ok ? 0.09 : 0.3)); } catch (e) {}
  }
  function dire(t, detail, c) { etat.className = 'etat ' + (c || ''); etat.textContent = ''; etat.appendChild(el('b', '', t)); if (detail) etat.appendChild(el('span', '', detail)); }
  function creer() {
    fen = el('dialog', 'scanner'); fen.setAttribute('aria-label', 'Scanner'); video = el('video'); video.muted = true; video.setAttribute('playsinline', ''); etat = el('div', 'etat'); etat.setAttribute('role', 'status');
    var cadre = el('div', 'cadre'); cadre.appendChild(video); cadre.appendChild(el('i', 'viseur')); var pied = el('div', 'pied'), lampe = el('button', 'ton', 'Lampe'), photo = el('label', 'bouton ton', 'Prendre en photo'), f = el('input'), fin = el('button', 'plein', 'Fermer');
    lampe.type = fin.type = 'button'; lampe.hidden = true; lampe.id = 'lampe'; f.type = 'file'; f.accept = 'image/*'; f.setAttribute('capture', 'environment'); f.className = 'cache'; photo.appendChild(f); [lampe, photo, fin].forEach(function (x) { pied.appendChild(x); });
    [cadre, etat, pied].forEach(function (x) { fen.appendChild(x); }); document.body.appendChild(fen);
    fin.addEventListener('click', function () { fen.close(); }); fen.addEventListener('close', function () { eteindre(); if (!une && fen.dataset.fait) location.reload(); });
    var allumee = false; lampe.addEventListener('click', function () { allumee = !allumee; piste.applyConstraints({ advanced: [{ torch: allumee }] }).catch(function () {}); });
    f.addEventListener('change', function () {
      if (!f.files[0]) return; var u = URL.createObjectURL(f.files[0]); dire('Lecture de la photo…');
      lirePhoto(u).then(function (c) { dernier = ''; recu(c); }, function () { bip(false); dire('Code pas trouvé sur la photo.', 'Approche-toi, évite les reflets et recommence.', 'non'); }).then(function () { URL.revokeObjectURL(u); f.value = ''; });
    });
  }
  // Les photos de téléphone sont énormes : on essaie plusieurs tailles, puis tournée d'un quart de tour.
  function lirePhoto(u) {
    return new Promise(function (ok, non) { var i = new Image(); i.onload = function () { ok(i); }; i.onerror = non; i.src = u; }).then(function (i) {
      var tailles = [1000, 1600, 700, 2400];
      for (var r = 0; r < 2; r++) for (var k = 0; k < tailles.length; k++) {
        var z = Math.min(1, tailles[k] / Math.max(i.width, i.height)), w = Math.round(i.width * z), h = Math.round(i.height * z), c = document.createElement('canvas'), x = c.getContext('2d');
        c.width = r ? h : w; c.height = r ? w : h; if (r) { x.translate(h, 0); x.rotate(Math.PI / 2); } x.drawImage(i, 0, 0, w, h);
        try { return lecteur().decodeFromCanvas(c).getText(); } catch (e) {}
      }
      throw new Error('rien');
    });
  }
  function eteindre() { if (arret) arret.stop(); arret = null; piste = null; if (video.srcObject) { video.srcObject.getTracks().forEach(function (t) { t.stop(); }); video.srcObject = null; } }
  function ouvrir(b) {
    if (!fen) creer(); une = b.dataset.camera === 'une'; form = b.closest('form'); champ = b.parentElement.querySelector('[name=code]'); dernier = ''; delete fen.dataset.fait; fen.showModal(); document.getElementById('lampe').hidden = true;
    if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) { fen.classList.add('photo'); dire('Appuie sur « Prendre en photo ».', 'Le scan en continu demande la connexion chiffrée (HTTPS).'); return; }
    fen.classList.remove('photo'); dire('Montre le code à la caméra.');
    lecteur().decodeFromConstraints({ video: { facingMode: { ideal: 'environment' }, width: { ideal: 1280 }, height: { ideal: 720 } } }, video, function (r, err, c) { if (!fen.open) { c.stop(); return; } arret = c; if (r) recu(r.getText()); }).then(function (c) {
      arret = c; if (!fen.open) { eteindre(); return; } piste = video.srcObject && video.srcObject.getVideoTracks()[0]; var cap = piste && piste.getCapabilities ? piste.getCapabilities() : {}; document.getElementById('lampe').hidden = !cap.torch; if (cap.focusMode && cap.focusMode.indexOf('continuous') >= 0) piste.applyConstraints({ advanced: [{ focusMode: 'continuous' }] }).catch(function () {});
    }).catch(function (e) { fen.classList.add('photo'); dire(e.name === 'NotAllowedError' ? 'La caméra est refusée.' : 'Pas de caméra utilisable.', 'Autorise-la dans le navigateur, ou prends le code en photo.', 'non'); });
  }
  function recu(code) {
    if (occupe || (code === dernier && Date.now() - quand < 2500)) { if (code === dernier) quand = Date.now(); return; } // même produit encore devant la caméra
    dernier = code; quand = Date.now(); champ.value = code;
    if (une) { bip(true); fen.close(); champ.dispatchEvent(new Event('change', { bubbles: true })); return; }
    occupe = true; dire('Code lu…');
    fetch(location.href, { method: 'POST', body: new FormData(form), headers: { Accept: 'application/json' } }).then(function (r) { if (!r.ok || !(r.headers.get('Content-Type') || '').includes('json')) throw new Error(); return r.json(); }).then(function (r) {
      bip(r.ok); fen.dataset.fait = '1'; champ.value = ''; if (r.tiers) { var t = form.querySelector('[data-tiers]'); if (t) t.value = r.tiers; }
      if (r.inconnu) { dire('Produit inconnu : ' + r.inconnu, '', 'non'); var a = el('a', 'bouton plein', 'Enregistrer ce produit'); a.href = '?p=stock&code=' + encodeURIComponent(r.inconnu); etat.appendChild(a); }
      else if (!r.ok) dire(r.message, '', 'non'); else dire(r.article || r.message, r.detail, 'oui');
    }).catch(function () { bip(false); dire('Pas de réponse du logiciel.', 'Vérifie la connexion, puis scanne à nouveau.', 'non'); dernier = ''; }).then(function () { occupe = false; quand = Date.now(); });
  }
  document.addEventListener('click', function (ev) { var b = ev.target.closest('[data-camera]'); if (b) ouvrir(b); });
})();
