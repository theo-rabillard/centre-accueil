#!/usr/bin/env python3
"""Essai complet du logiciel par ses vraies pages web (données inventées).
  essai.py installer URL            assistant, comptes, personne, stock, note médicale, accès
  essai.py verifier URL VERSION     la version est bonne et les données sont toujours là
  essai.py maj URL VERSION [echec]  clique sur « Mettre à jour » puis attend la nouvelle version (ou le retour arrière)
"""
import html, http.cookiejar, json, re, sys, time, urllib.error, urllib.parse, urllib.request
sys.stdout.reconfigure(encoding='utf-8')
MDP = 'essai-motdepasse'

class Poste:
    def __init__(s, url): s.url = url.rstrip('/') + '/'; s.o = urllib.request.build_opener(urllib.request.ProxyHandler({}), urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
    def lire(s, q='', data=None):
        try: r = s.o.open(s.url + q, urllib.parse.urlencode(data).encode() if data else None, timeout=60); s.code = r.status
        except urllib.error.HTTPError as e: r = e; s.code = e.code
        s.page = r.read().decode(); return s.page
    def envoyer(s, q, action, **d):
        s.lire(q); j = re.search(r'name="jeton" value="(\w+)"', s.page); assert j, 'pas de formulaire : ' + s.page[:600]
        return s.lire(q, dict(d, action=action, jeton=j[1]))
    def message(s): m = re.search(r'class="message[^"]*" role="status">([^<]*)', s.page); return html.unescape(m[1]) if m else ''
def verif(ok, quoi, p=None):
    print(('OK    ' if ok else 'ECHEC ') + quoi, flush=True)
    if not ok: sys.exit((p.page[-2500:] if p else '') + '\nEssai arrêté.')
def entrer(url, login): p = Poste(url); p.envoyer('', 'connexion', login=login, mdp=MDP); verif('Mon compte' in p.page, 'connexion ' + login, p); return p
def attendre(url, n=90):
    for _ in range(n):
        try:
            p = Poste(url); p.lire()
            if p.code == 200: return p
        except OSError: pass
        time.sleep(1)
    sys.exit('Le site ne répond pas.')
def donnees(url):
    m = entrer(url, 'medecin1'); m.lire('?p=personne&id=1')
    verif('Jeanne' in m.page and 'Pénicilline' in m.page, 'fiche et note médicale lisibles', m)
    s = entrer(url, 'stock1'); s.lire('?p=stock'); verif('7 pièces' in s.page, 'stock conservé', s)

mode, url = sys.argv[1:3]
if mode == 'installer':
    p = attendre(url); verif('Bienvenue' in p.page, "assistant d'installation", p)
    p.envoyer('', 'installer', centre='Centre d\'essai', places='50', nom='Admin', login='admin', mdp=MDP, mdp2=MDP); verif('Installation terminée' in p.message(), 'installation', p)
    for r in ('accueil', 'stock', 'medecin'): p.envoyer('?p=comptes', 'compte_ajout', nom=r, login=r + '1', role=r, mdp=MDP); verif(p.message() == 'Compte créé.', 'compte ' + r, p)
    a = entrer(url, 'accueil1'); a.envoyer('?p=personnes', 'personne_ajout', nom='Test', prenom='Jeanne', naissance='1990-05-04', emplacement='Lit 12'); verif('dossier n° 1' in a.message(), 'personne enregistrée', a)
    a.lire('?p=personne&id=1'); verif('Dossier médical' not in a.page, "l'accueil ne voit pas le médical")
    a.lire('?p=comptes'); verif(a.code == 403, "l'accueil ne voit pas les comptes")
    s = entrer(url, 'stock1'); s.envoyer('?p=stock', 'stock_ajout', nom='Couvertures', unite='pièces', seuil='10', quantite='12')
    s.envoyer('?p=stock', 'stock_mouvement', id='1', nombre='5', sens='sortie'); s.envoyer('?p=stock', 'stock_mouvement', id='1', nombre='50', sens='sortie'); verif('pas assez' in s.message(), 'sortie de stock trop grande refusée', s)
    s.lire('?p=personnes'); verif(s.code == 403, 'le stock ne voit pas les personnes')
    s.envoyer('?p=stock', 'compte_ajout', nom='x', login='pirate', role='admin', mdp=MDP); verif('ne permet pas' in s.message(), 'création de compte refusée au stock', s)
    m = entrer(url, 'medecin1'); m.envoyer('?p=personne&id=1', 'note_ajout', id='1', type='Allergie', contenu='Pénicilline'); verif('Note médicale ajoutée' in m.message(), 'note médicale', m)
    p.lire('?p=personne&id=1'); verif('Pénicilline' not in p.page, "l'admin ne voit pas le médical"); donnees(url)
elif mode == 'verifier':
    attendre(url); a = entrer(url, 'admin'); a.lire('?p=reglages'); verif(f'Version installée : <b>{sys.argv[3]}</b>' in a.page, 'version ' + sys.argv[3], a); donnees(url)
elif mode == 'maj':
    voulue, echec = sys.argv[3], 'echec' in sys.argv; attendre(url); a = entrer(url, 'admin')
    a.lire('?p=reglages'); avant = re.search(r'Version installée : <b>([\d.]+)', a.page)[1]
    a.envoyer('?p=reglages', 'maj_verifier'); verif(f'La version {voulue} est disponible' in a.message(), 'nouvelle version trouvée', a)
    a.envoyer('?p=reglages', 'maj_installer'); verif('Mise à jour en cours' in a.page, 'mise à jour lancée', a)
    t = time.time(); e = {}
    while time.time() - t < 420:
        time.sleep(2)
        try: e = json.loads(a.lire('?p=maj-etat'))
        except (OSError, ValueError): continue
        if e['version'] == voulue or e['erreur']: break
    print(e, round(time.time() - t), 's')
    if echec: verif(e.get('version') == avant and 'remises en place' in e.get('erreur', ''), 'mise à jour ratée : retour à la version ' + avant, a)
    else: verif(e.get('version') == voulue and not e['erreur'], 'mis à jour en ' + voulue, a)
    donnees(url)
