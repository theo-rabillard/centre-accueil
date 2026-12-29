#!/usr/bin/env python3
"""Essai complet du logiciel par ses vraies pages web (données inventées).
  essai.py installer URL            assistant, comptes, personne, stock, note médicale, accès
  essai.py verifier URL VERSION     la version est bonne et les données sont toujours là
  essai.py maj URL VERSION [echec]  clique sur « Mettre à jour » puis attend la nouvelle version (ou le retour arrière)
"""
import base64, html, http.cookiejar, json, re, ssl, sys, time, urllib.error, urllib.parse, urllib.request
sys.stdout.reconfigure(encoding='utf-8')
MDP = 'essai-motdepasse'

class Poste:
    def __init__(s, url): s.url = url.rstrip('/') + '/'; s.o = urllib.request.build_opener(urllib.request.ProxyHandler({}), urllib.request.HTTPSHandler(context=ssl._create_unverified_context()), urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
    def lire(s, q='', data=None):
        try: r = s.o.open(s.url + q, urllib.parse.urlencode(data, doseq=True).encode() if data else None, timeout=60); s.code = r.status
        except urllib.error.HTTPError as e: r = e; s.code = e.code
        s.page = r.read().decode(); return s.page
    def fichier(s, q, action, nom, contenu, **d): # envoi d'une image
        s.lire(q); d = dict(d, action=action, jeton=re.search(r'name="jeton" value="(\w+)"', s.page)[1]); b = '----essai'
        c = ''.join(f'--{b}\r\nContent-Disposition: form-data; name="{k}"\r\n\r\n{v}\r\n' for k, v in d.items()) + f'--{b}\r\nContent-Disposition: form-data; name="{nom}"; filename="a.png"\r\nContent-Type: image/png\r\n\r\n'
        r = s.o.open(urllib.request.Request(s.url + q, c.encode() + contenu + f'\r\n--{b}--\r\n'.encode(), {'Content-Type': 'multipart/form-data; boundary=' + b})); s.page = r.read().decode(); return s.page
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
def calme(url, a): # attend la fin du redémarrage du site
    for _ in range(40):
        time.sleep(1.5)
        try: a.lire('?p=securite')
        except OSError: continue
        if a.code == 200 and 'Changement en cours' not in a.page: return
    verif(False, 'le site redémarre', a)
def donnees(url, n=5):
    m = entrer(url, 'medecin1'); m.lire(f'?p=personne&id={n}')
    verif('Jeanne' in m.page and 'Pénicilline' in m.page, 'fiche et note médicale lisibles', m)
    s = entrer(url, 'stock1'); s.lire('?p=stock'); verif('7 pièces' in s.page, 'stock conservé', s)

mode, url = sys.argv[1:3]
if mode == 'installer':
    p = attendre(url); verif('Bienvenue' in p.page, "assistant d'installation", p)
    p.envoyer('', 'installer', centre='Centre d\'essai', places='50', prenom='Alex', nom='Admin', login='admin', mdp=MDP, mdp2=MDP); verif('Installation terminée' in p.message(), 'installation', p)
    p.lire('?p=comptes'); verif('enregistre d\'abord la personne' in html.unescape(p.page), 'pas de compte sans personne enregistrée', p)
    for i, (r, role) in enumerate((('accueil', 3), ('stock', 4), ('medecin', 5)), 2):
        p.envoyer('?p=arrivee', 'personne_ajout', type='equipe', fonction=r, prenom='Agent', nom=r); verif(f'n° {i}' in p.message(), f'personne {r} enregistrée', p)
        p.envoyer('?p=comptes', 'compte_ajout', person_id=i, login=r + '1', role_id=role, mdp=MDP); verif(p.message() == 'Compte créé.', 'compte ' + r, p)
        p.envoyer('?p=comptes', 'compte_ajout', person_id=i, login=r + '2', role_id=role, mdp=MDP); verif('déjà un compte' in p.message(), 'un seul compte par personne', p)
    a = entrer(url, 'accueil1'); a.envoyer('?p=arrivee', 'personne_ajout', nom='Test', prenom='Jeanne', naissance='1990-05-04', emplacement='Lit 12'); verif('dossier n° 5' in a.message(), 'personne enregistrée', a)
    a.lire('?p=personne&id=5'); verif('Dossier médical' not in a.page, "l'accueil ne voit pas le médical")
    a.lire('?p=comptes'); verif(a.code == 403, "l'accueil ne voit pas les comptes")
    s = entrer(url, 'stock1'); s.envoyer('?p=stock', 'stock_ajout', nom='Couvertures', unite='pièces', seuil='10', quantite='12')
    s.envoyer('?p=stock', 'stock_mouvement', id='1', nombre='5', sens='sortie'); s.envoyer('?p=stock', 'stock_mouvement', id='1', nombre='50', sens='sortie'); verif('pas assez' in s.message(), 'sortie de stock trop grande refusée', s)
    s.lire('?p=personnes'); verif(s.code == 403, 'le stock ne voit pas les personnes')
    s.envoyer('?p=stock', 'compte_ajout', nom='x', login='pirate', role_id=1, person_id=5, mdp=MDP); verif('ne permet pas' in s.message(), 'création de compte refusée au stock', s)
    m = entrer(url, 'medecin1'); m.envoyer('?p=personne&id=5', 'note_ajout', id='5', type='Allergie', contenu='Pénicilline'); verif('Note médicale ajoutée' in m.message(), 'note médicale', m)
    p.lire('?p=personne&id=5'); verif('Pénicilline' not in p.page, "l'admin ne voit pas le médical")
    # Rôles
    p.envoyer('?p=roles', 'role_ajout', nom='Chef des comptes', **{'droits[]': ['comptes', 'bord.ecrire']}); verif('Rôle enregistré' in p.message(), 'rôle créé', p)
    rid = re.findall(r'<option value="(\d+)">Chef des comptes', p.lire('?p=comptes') )[0]
    p.envoyer('?p=arrivee', 'personne_ajout', type='equipe', prenom='Agent', nom='comptes'); p.envoyer('?p=comptes', 'compte_ajout', person_id=6, login='comptes1', role_id=rid, mdp=MDP); verif(p.message() == 'Compte créé.', 'compte avec le nouveau rôle', p)
    k = entrer(url, 'comptes1'); k.envoyer('?p=comptes', 'compte_ajout', person_id=5, login='pirate', role_id=1, mdp=MDP); verif('ne peux pas donner' in k.message(), 'sans les droits, impossible de créer un administrateur', k)
    k.lire('?p=securite'); verif(k.code == 403, 'sécurité interdite sans le droit')
    # Scan
    s.envoyer('?p=stock', 'stock_modif', id='1', nom='Couvertures', code='3017620422003', unite='pièces', seuil='10')
    s.envoyer('?p=scan', 'scan', mode='entree', code='3017620422003', nombre='2'); verif('9 pièces' in s.page, 'scan entrée', s)
    s.envoyer('?p=scan', 'scan', mode='sortie', code='"à&è-éà\'ééàà"', nombre='2'); verif('7 pièces' in s.page, 'scan avec une douchette en mode anglais', s)
    s.envoyer('?p=scan', 'scan', mode='sortie', code='inconnu-1', nombre='1'); verif('Code inconnu' in s.page, 'code inconnu', s)
    s.envoyer('?p=stock', 'stock_ajout', nom='Eau', seuil='1', quantite='5'); s.envoyer('?p=etiquettes', 'stock_codes'); verif('data-qr="CA-000002"' in s.page, 'étiquettes', s)
    # Encyclopédie
    m.envoyer('?p=article-ecrire', 'article_enregistrer', id='0', version='0', titre='Fièvre', categorie='Médical', mots='température', contenu='## Que faire\n- Boire\n**Surveiller** <script>x</script>, voir [[Eau potable]]')
    verif('<b>Surveiller</b>' in m.page and '<script>x' not in m.page and 'class="manque"' in m.page, 'article écrit', m)
    m.envoyer('?p=article-ecrire&id=1', 'article_enregistrer', id='1', version='1', titre='Fièvre', categorie='Médical', mots='', contenu='Deuxième texte'); m.envoyer('?p=article-ecrire&id=1', 'article_enregistrer', id='1', version='1', titre='Fièvre', categorie='Médical', mots='', contenu='Texte en conflit')
    verif('en même temps' in html.unescape(m.message()) and 'Texte en conflit' in m.page, 'deux modifications en même temps : refus sans perdre le texte', m)
    m.envoyer('?p=article-historique&id=1&v=1', 'article_revenir', id='1', v='1'); verif('Surveiller' in m.page and 'Version 3' in m.page, 'retour à une ancienne version', m)
    m.fichier('?p=article&id=1', 'image_ajout', 'image', base64.b64decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='), id='1', legende='Essai'); verif('Image ajoutée' in m.message(), 'image ajoutée', m)
    m.fichier('?p=article&id=1', 'image_ajout', 'image', b'<?php echo 1;', id='1', legende=''); verif("pas une image" in m.message(), 'faux fichier image refusé', m)
    s.lire('?p=encyclopedie&q=surveiller'); verif('Fièvre' in s.page, 'recherche', s); s.lire('?p=article-ecrire'); verif(s.code == 403, 'le stock ne peut pas écrire dans l\'encyclopédie')
    # Journal de bord et missions
    a.envoyer('?p=bord', 'bord_ajout', titre='Orage', niveau='urgent', texte='Tentes à vérifier'); verif('Orage' in a.page, 'journal de bord', a)
    p.envoyer('?p=mission-ecrire', 'mission_enregistrer', id='0', titre='Chercher de l\'eau', lieu='Rivière', statut='encours', depart='2026-12-29T08:00', retour='2026-12-29T07:00', objectif='100 litres', deroule='', bilan='', **{'membres[]': ['1', '4']}); verif('avant le départ' in p.message() and '100 litres' in p.page, 'dates impossibles refusées sans perdre le texte', p)
    p.envoyer('?p=mission-ecrire', 'mission_enregistrer', id='0', titre='Chercher de l\'eau', lieu='Rivière', statut='encours', depart='2026-12-29T08:00', retour='', objectif='100 litres', deroule='', bilan='', **{'membres[]': ['1', '4']}); verif('Alex Admin' in p.page and '100 litres' in p.page, 'rapport de mission', p)
    # Contrôle des entrées : arrivée, attente, visite, décision, poste, sortie, retour, départ
    p.envoyer('?p=arrivee', 'personne_ajout', nom='Durand', prenom='Marc', naissance='1985-02-03', matricule='B-77', famille='Convoi 3', emplacement='Tente 4', telephone='0600000000', ancien_poste='Ancien militaire', etudes='Bac', visite='on')
    verif('en attente du médecin' in p.message() and 'n° 7' in p.message(), 'arrivée en attente du médecin', p)
    p.envoyer('?p=comptes', 'compte_ajout', person_id=7, login='marc', role_id=3, mdp=MDP); verif('médecin' in p.message(), 'pas de compte avant la visite', p)
    a.envoyer('?p=personne&id=7', 'dehors_sortie', id='7', ou='Forêt'); verif('ne peut pas sortir' in a.message(), 'pas de sortie avant la visite', a)
    m.lire('?p=visites'); verif('Marc Durand' in m.page, 'le médecin voit la file', m); a.lire('?p=visite&id=7'); verif(a.code == 403, "l'accueil n'ouvre pas la visite")
    m.envoyer('?p=visite&id=7', 'visite_enregistrer', id='7', symptomes='Toux secrète', douleur='4', temperature='38.5', decision='isolement', consigne='Tente à part')
    m.lire('?p=personne&id=7'); verif('Toux secrète' in m.page and '38.5' in m.page, 'visite dans le dossier médical', m)
    a.lire('?p=personne&id=7'); verif('En isolement' in a.page and 'Tente à part' in a.page and 'Toux' not in a.page and '38.5' not in a.page, "l'accueil voit la décision mais pas la maladie", a)
    m.envoyer('?p=visite&id=7', 'visite_enregistrer', id='7', observations='Guéri', decision='admis', consigne='')
    a.lire('?p=personne&id=7'); verif('Poste conseillé : <b>Sécurité' in a.page, 'ancien militaire : sécurité conseillée', a)
    a.envoyer('?p=personne&id=7', 'poste_donner', id='7', poste_id='1'); a.lire('?p=postes'); verif('Marc Durand' in a.page, 'poste donné', a)
    p.envoyer('?p=arrivee', 'personne_ajout', nom='Durand', prenom='Lou', naissance='2016-01-01', ancien_poste='militaire'); verif('Poste conseillé' not in p.page, 'pas de poste conseillé pour un enfant', p)
    a.envoyer('?p=personne&id=7', 'dehors_sortie', id='7', ou='Forêt', retour_prevu='2020-01-01T10:00'); verif('déjà passée' in a.message(), 'retour prévu dans le passé refusé', a)
    a.envoyer('?p=personne&id=7', 'dehors_sortie', id='7', ou='Forêt', retour_prevu='2099-01-01T10:00'); verif('Marc' in a.page and 'Forêt' in a.page, "sortie à l'extérieur", a)
    a.envoyer('?p=personne&id=7', 'dehors_retour', id='7', detail='RAS', visite='on'); verif('attente du médecin' in a.message(), 'retour avec visite', a)
    m.envoyer('?p=visite&id=7', 'visite_enregistrer', id='7', decision='refuse', consigne='Hôpital de secteur'); a.lire('?p=entrees&f=refus'); verif('Marc' in a.page, 'à faire partir', a)
    a.envoyer('?p=personne&id=7', 'personne_sortie', id='7', destination='Hôpital'); a.lire('?p=personne&id=7'); verif(all(t in a.page for t in ('Arrivée', 'Isolement', 'Forêt', 'Retour', 'Départ')), 'parcours complet', a)
    a.envoyer('?p=personne&id=6', 'personne_sortie', id='6', destination=''); verif('compte est désactivé' in a.message(), 'départ : compte désactivé', a); k.lire('?p=comptes'); verif('Se connecter' in k.page, 'la personne partie est déconnectée', k)
    s.lire('?p=entrees'); verif(s.code == 403, 'le stock ne gère pas les entrées')
    donnees(url)
elif mode == 'verifier':
    attendre(url); a = entrer(url, 'admin'); a.lire('?p=reglages'); verif(f'Version installée : <b>{sys.argv[3]}</b>' in a.page, 'version ' + sys.argv[3], a); donnees(url)
elif mode == 'ancien-compte': # après une mise à jour depuis la 1.0.1
    attendre(url); a = entrer(url, 'admin'); a.lire('?p=reglages'); verif(f'Version installée : <b>{sys.argv[3]}</b>' in a.page, 'version ' + sys.argv[3], a); donnees(url, 1)
    a.lire('?p=comptes'); verif('À relier à une personne' in a.page and 'Gestionnaire de stock' in a.page, 'anciens comptes repris', a)
    a.envoyer('?p=arrivee', 'personne_ajout', type='equipe', prenom='Alex', nom='Admin'); a.envoyer('?p=comptes', 'compte_modif', id='1', person_id='2'); verif('Alex Admin' in a.page and 'Compte modifié' in a.message(), 'ancien compte relié', a)
elif mode == 'reseau': # ouvre au réseau (Windows) ou utilise l'adresse donnée (Linux)
    attendre(url); a = entrer(url, 'admin')
    if len(sys.argv) > 3: lan = sys.argv[3]
    else:
        a.envoyer('?p=securite', 'secu_reseau', reseau='1'); verif('Changement en cours' in a.page, 'changement annoncé', a); calme(url, a); x = re.search(r'https://[\d.]+:\d+', a.page); verif(bool(x), 'ouvert au réseau', a); lan = x[0]
    print(lan); attendre(lan); n = entrer(lan, 'admin'); verif('Zone admin bloquée' in n.page, 'zone admin cachée depuis le réseau', n)
    n.lire('?p=comptes'); verif(n.code == 403 and 'bloquée' in n.page, 'zone admin refusée depuis le réseau', n)
    n.envoyer('?p=profil', 'secu_admin', niveau='reseau'); verif('bloquée' in n.message(), 'action admin refusée depuis le réseau', n)
    a = entrer(url, 'admin'); a.envoyer('?p=securite', 'secu_admin', niveau='reseau'); n.lire('?p=comptes'); verif(n.code == 200, 'zone admin ouverte au réseau quand on le choisit', n)
    a.envoyer('?p=securite', 'secu_admin', niveau='ferme'); a.lire('?p=comptes'); verif(a.code == 403 and 'fermée' in a.page, 'zone admin fermée partout', a)
    if len(sys.argv) <= 3: print('réseau laissé ouvert')
elif mode == 'admin-rouverte':
    attendre(url); a = entrer(url, 'admin'); a.lire('?p=comptes'); verif(a.code == 200, 'zone admin rouverte depuis l\'ordinateur', a)
    a.envoyer('?p=securite', 'secu_deconnecter'); verif('Tout le monde est déconnecté' in a.message(), 'déconnexion générale', a)
    if 'name="reseau"' in a.page: a.envoyer('?p=securite', 'secu_reseau', reseau='0'); calme(url, a); verif('https://' not in a.page, 'réseau refermé', a)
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
