document.addEventListener('click', function (ev) {
  var o = ev.target.closest('[data-ouvre]');
  if (o) document.getElementById(o.dataset.ouvre).showModal();
  if (ev.target.closest('[data-ferme]')) ev.target.closest('dialog').close();
});
// Évite d'enregistrer deux fois si on clique vite.
document.addEventListener('submit', function (ev) {
  if (ev.target.method === 'post') ev.target.querySelectorAll('button:not([type=button])').forEach(function (b) { b.disabled = true; });
});
window.addEventListener('pageshow', function () {
  document.querySelectorAll('button:disabled').forEach(function (b) { b.disabled = false; });
});

// Pendant une mise à jour : attend le retour du logiciel puis recharge la page.
var maj = document.querySelector('[data-suivi]');
if (maj) {
  var debut = Date.now();
  setInterval(function () {
    fetch('?p=maj-etat', { cache: 'no-store' }).then(function (r) { return r.json(); }).then(function (e) {
      if (e.version !== maj.dataset.suivi || e.erreur || !e.phase) location.href = '?p=reglages';
    }).catch(function () {
      if (Date.now() - debut > 600000) document.getElementById('maj-texte').textContent = "C'est plus long que prévu. Relance le logiciel avec l'icône du bureau.";
    });
  }, 2000);
}

document.querySelectorAll('dialog[data-auto]').forEach(function (d) { d.showModal(); });
document.querySelectorAll('[data-imprime]').forEach(function (b) { b.addEventListener('click', function () { print(); }); });
// Pendant qu'on écrit un long texte, garde la session ouverte et prévient avant de quitter la page.
var ecrit = 0, envoye = false;
document.addEventListener('input', function (ev) { if (ev.target.tagName === 'TEXTAREA') ecrit = Date.now(); });
document.addEventListener('submit', function () { envoye = true; });
window.addEventListener('beforeunload', function (ev) { if (ecrit && !envoye) ev.preventDefault(); });
setInterval(function () { if (ecrit && Date.now() - ecrit < 240000) fetch('?p=vivant').catch(function () {}); }, 120000);

// Le site redémarre (ouverture au réseau local) : recharge la page quand il répond de nouveau.
if (document.querySelector('[data-recharge]')) setTimeout(function essai() {
  fetch('?p=vivant', { cache: 'no-store' }).then(function () { location.href = '?p=securite'; }).catch(function () { setTimeout(essai, 1000); });
}, 4000);

// Menus déroulants du haut : un seul ouvert, et ils se ferment quand on clique ailleurs ou avec Échap.
document.addEventListener('click', function (ev) { document.querySelectorAll('nav.haut details[open]').forEach(function (d) { if (!d.contains(ev.target)) d.open = false; }); });
document.addEventListener('keydown', function (ev) { if (ev.key === 'Escape') document.querySelectorAll('nav.haut details[open]').forEach(function (d) { d.open = false; d.querySelector('summary').focus(); }); });
document.querySelectorAll('[data-ligne]').forEach(function (b) { b.addEventListener('click', function () {
  var z = b.parentElement.querySelector('[data-lignes]'), n = z.lastElementChild.cloneNode(true); n.querySelectorAll('input').forEach(function (i) { i.value = ''; }); z.appendChild(n); n.querySelector('input').focus();
}); });

// Fiche d'appel : compte en direct.
var fa = document.querySelector('form.feuille');
if (fa) { var compter = function () { var n = { present: 0, absent: 0, retard: 0, excuse: 0 }; fa.querySelectorAll('.appel li').forEach(function (l) { var r = l.querySelector('input[type=radio]:checked'); if (r) { n[r.value]++; l.dataset.etat = r.value; } }); fa.querySelector('[data-compte]').textContent = n.present + ' présents · ' + n.absent + ' absents · ' + n.retard + ' retards · ' + n.excuse + ' excusés'; }; fa.addEventListener('change', compter); compter(); }
// Filtre de nom dans l'appel général.
document.querySelectorAll('[data-filtre]').forEach(function (f) { f.addEventListener('input', function () { var v = f.value.toLowerCase(); document.querySelectorAll('[data-nom]').forEach(function (l) { l.hidden = !l.dataset.nom.includes(v); }); }); });
// Alerte d'urgence : tous les écrans ouverts la voient en quelques secondes, et l'appel se met à jour tout seul.
var urg = document.querySelector('[data-urgence]'), dir = document.querySelector('[data-direct]');
if (urg) setInterval(function () {
  if (document.hidden || document.querySelector('dialog[open]')) return;
  fetch('?p=direct', { cache: 'no-store' }).then(function (r) { return r.json(); }).then(function (e) {
    var att = document.querySelector('[data-appareil]'), val = document.querySelector('[data-attente]');
    if ((att && e.appareil !== att.dataset.appareil) || (val && String(e.attente) !== val.dataset.attente)) { location.href = att ? '?p=tableau' : '?p=appareils'; return; }
    var a = document.activeElement, tape = a && /INPUT|TEXTAREA|SELECT/.test(a.tagName) && a.value && !a.dataset.camera;
    if (String(e.urgence) !== urg.dataset.urgence) { if (!ecrit && !tape) location.reload(); else if (e.urgence && !document.querySelector('.urgence')) { var d = document.createElement('div'); d.className = 'urgence'; d.setAttribute('role', 'alert'); d.textContent = "PLAN D'URGENCE DÉCLENCHÉ. Enregistre ton travail et recharge la page."; document.querySelector('main').prepend(d); } }
    else if (dir && String(e.vus) !== dir.dataset.direct && !tape) location.reload();
  }).catch(function () {});
}, dir || document.querySelector('[data-appareil],[data-attente]') ? 4000 : 8000);
