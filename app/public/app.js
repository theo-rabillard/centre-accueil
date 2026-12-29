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
