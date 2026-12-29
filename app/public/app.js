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
