#!/usr/bin/env python3
"""Essai complet du logiciel par ses vraies pages web (données inventées).
  essai.py installer URL            assistant, comptes, personne, stock, note médicale, accès
  essai.py verifier URL VERSION     la version est bonne et les données sont toujours là
  essai.py maj URL VERSION [echec]  clique sur « Mettre à jour » puis attend la nouvelle version (ou le retour arrière)
"""
import base64, hashlib, hmac, html, http.client, http.cookiejar, json, os, re, ssl, sys, tempfile, time, urllib.error, urllib.parse, urllib.request
sys.stdout.reconfigure(encoding='utf-8')
MDP = 'essai-motdepasse'

class Poste:
    def __init__(s, url): s.url = url.rstrip('/') + '/'; s.pot = http.cookiejar.CookieJar(); s.o = urllib.request.build_opener(urllib.request.ProxyHandler({}), urllib.request.HTTPSHandler(context=ssl._create_unverified_context()), urllib.request.HTTPCookieProcessor(s.pot))
    def lire(s, q='', data=None):
        try: r = s.o.open(s.url + q, urllib.parse.urlencode(data, doseq=True).encode() if data else None, timeout=60); s.code = r.status
        except urllib.error.HTTPError as e: r = e; s.code = e.code
        s.page = r.read().decode(); return s.page
    def fichier(s, q, action, champ, contenu, **d): # envoi d'un fichier
        s.lire(q); d = dict(d, action=action, jeton=re.search(r'name="jeton" value="(\w+)"', s.page)[1]); b = '----essai'
        c = ''.join(f'--{b}\r\nContent-Disposition: form-data; name="{k}"\r\n\r\n{v}\r\n' for k, v in d.items()) + f'--{b}\r\nContent-Disposition: form-data; name="{champ}"; filename="a.png"\r\nContent-Type: image/png\r\n\r\n'
        r = s.o.open(urllib.request.Request(s.url + q, c.encode() + contenu + f'\r\n--{b}--\r\n'.encode(), {'Content-Type': 'multipart/form-data; boundary=' + b})); s.page = r.read().decode(); return s.page
    def envoyer(s, q, action, **d):
        s.lire(q); j = re.search(r'name="jeton" value="(\w+)"', s.page); assert j, 'pas de formulaire : ' + s.page[:600]
        return s.lire(q, dict(d, action=action, jeton=j[1]))
    def message(s): m = re.search(r'class="message[^"]*" role="status">([^<]*)', s.page); return html.unescape(m[1]) if m else ''
def verif(ok, quoi, p=None):
    print(('OK    ' if ok else 'ECHEC ') + quoi, flush=True)
    if not ok: sys.exit((p.page[-2500:] if p else '') + '\nEssai arrêté.')
def totp(cle, decalage=0): # code de l'appli du téléphone
    h = hmac.new(base64.b32decode(cle), (int(time.time()) // 30 + decalage).to_bytes(8, 'big'), hashlib.sha1).digest(); o = h[19] & 15
    return str((int.from_bytes(h[o:o + 4], 'big') & 0x7fffffff) % 10**6).zfill(6)
# Téléphones et appareils des comptes d'essai, gardés d'un lancement à l'autre.
FICHIER = os.path.join(tempfile.gettempdir(), 'essai-centre.json')
ETAT = json.load(open(FICHIER)) if os.path.exists(FICHIER) and sys.argv[1] != 'installer' else {'totp': {}, 'dernier': {}, 'appareil': {}, 'neuf': sys.argv[1] == 'installer'}
NOMS = {'admin': 'alex.admin', 'accueil1': 'agent.accueil', 'stock1': 'agent.stock', 'medecin1': 'agent.medecin', 'comptes1': 'agent.comptes'}
OUVERTS = {}
def garder(): json.dump(ETAT, open(FICHIER, 'w'))
def code(login): # un code ne sert qu'une fois : attend le suivant si besoin
    while True:
        n = int(time.time()) // 30; d = ETAT['dernier'].get(login, 0)
        for k in (0, 1):
            if n + k > d: ETAT['dernier'][login] = n + k; garder(); return totp(ETAT['totp'][login], k)
        time.sleep(1)
def hote(url): return url.rstrip('/') # avec http ou https : ce sont deux connexions différentes
def cookie(p, nom, valeur):
    h = urllib.parse.urlsplit(p.url).hostname; h = h if '.' in h else h + '.local'
    p.pot.set_cookie(http.cookiejar.Cookie(0, nom, valeur, None, False, h, False, False, '/', True, p.url.startswith('https'), None, False, None, None, {}))
def activer_2fa(p, login):
    p.envoyer('?p=profil', 'a2f_preparer'); ETAT['totp'][login] = re.search(r'secret=([A-Z2-7]+)', p.page)[1]; ETAT['dernier'][login] = 0
    p.envoyer('?p=profil', 'a2f_activer', code=code(login)); sec = re.findall(r'<li>([A-Z2-7]{5}-[A-Z2-7]{5})</li>', p.page); verif(len(sec) == 8, 'double vérification activée : ' + login, p); return sec
def entrer(url, login, neuf=False, attente=False):
    c = (hote(url), login); p = OUVERTS.get(c)
    if p and not neuf:
        p.lire('?p=tableau')
        if 'Mon compte' in p.page and 'oblige à activer' not in p.page and 'data-appareil=' not in p.page: return p
    p = Poste(url); a = ETAT['appareil'].get('|'.join(c))
    if a and not neuf: cookie(p, 'centre_appareil' + '_s' * p.url.startswith('https'), a)
    p.envoyer('', 'connexion', login=NOMS.get(login, login) if ETAT['neuf'] else login, mdp=MDP)
    if 'Double vérification</h1>' in p.page: p.envoyer('', 'code', code=code(login))
    verif('Mon compte' in p.page, 'connexion ' + login, p); p.lire('?p=tableau')
    if 'oblige à activer' in p.page: activer_2fa(p, login); p.lire('?p=tableau')
    if attente: return p
    if 'data-appareil="attente"' in p.page:
        n = re.search(r'class="gros">(\d{4})', p.page)[1]; ad = entrer(sys.argv[2], 'admin'); ad.lire('?p=appareils')
        x = [i for i in re.findall(r'<li>.*?</li>', ad.page, re.S) if f'code <b>{n}</b>' in i]; verif(len(x) == 1, f"demande visible par l'admin (code {n})", ad)
        ad.envoyer('?p=appareils', 'appareil_valider', id=re.search(r'"appareil_valider".*?name="id" value="(\d+)"', x[0], re.S)[1]); verif('accepté' in ad.message(), 'appareil validé : ' + login, ad); p.lire('?p=tableau')
    verif('data-appareil=' not in p.page, 'entrée : ' + login, p)
    for k in p.pot:
        if k.name == 'centre_appareil' + '_s' * p.url.startswith('https'): ETAT['appareil']['|'.join(c)] = k.value
    garder(); OUVERTS[c] = p; return p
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
    p.envoyer('', 'installer', centre='Centre d\'essai', places='50', prenom='Alex', nom='Admin', mdp=MDP, mdp2=MDP); verif('Installation terminée' in p.message() and 'alex.admin' in p.message(), 'installation, identifiant prenom.nom', p)
    p.lire('?p=comptes'); verif('oblige à activer' in p.page, 'rien sans double vérification', p); p.envoyer('?p=profil', 'personne_ajout', nom='x', prenom='y'); verif('ne permet pas' in p.message(), 'aucune action sans double vérification', p); p.envoyer('?p=profil', 'a2f_preparer'); p.envoyer('?p=profil', 'a2f_activer', code='000000'); verif("n&#039;est pas bon" in p.page, 'mauvais code refusé', p); sec = activer_2fa(p, 'admin')
    p.lire('?p=appareils'); verif('Appareils acceptés' not in p.page, 'validation des appareils désactivée par défaut', p); p.envoyer('?p=appareils', 'appareil_regle', actif='1', ip_fixe='1'); verif('Cet appareil' in p.page, "premier administrateur accepté sur l'ordinateur", p); OUVERTS[(hote(url), 'admin')] = p
    for k in p.pot:
        if k.name == 'centre_appareil': ETAT['appareil'][hote(url) + '|admin'] = k.value
    garder()
    p.lire('?p=comptes'); verif('enregistre d\'abord la personne' in html.unescape(p.page), 'pas de compte sans personne enregistrée', p)
    for i, (r, role) in enumerate((('accueil', 3), ('stock', 4), ('medecin', 5)), 2):
        p.envoyer('?p=arrivee', 'personne_ajout', type='equipe', fonction=r, prenom='Agent', nom=r); verif(f'n° {i}' in p.message(), f'personne {r} enregistrée', p)
        p.envoyer('?p=comptes', 'compte_ajout', person_id=i, role_id=role, mdp=MDP); verif(p.message() == f'Compte créé. Identifiant : agent.{r}', 'compte ' + r, p)
        p.envoyer('?p=comptes', 'compte_ajout', person_id=i, role_id=role, mdp=MDP); verif('déjà un compte' in p.message(), 'un seul compte par personne', p)
    a = entrer(url, 'accueil1'); a.envoyer('?p=arrivee', 'personne_ajout', nom='Test', prenom='Jeanne', naissance='1990-05-04', emplacement='Lit 12'); verif('dossier n° 5' in a.message(), 'personne enregistrée', a)
    a.lire('?p=personne&id=5'); verif('Dossier médical' not in a.page, "l'accueil ne voit pas le médical")
    a.lire('?p=comptes'); verif(a.code == 403, "l'accueil ne voit pas les comptes")
    s = entrer(url, 'stock1'); s.envoyer('?p=stock', 'stock_ajout', nom='Couvertures', unite='pièces', seuil='10', quantite='12')
    s.envoyer('?p=stock', 'stock_mouvement', id='1', nombre='5', sens='sortie', tiers='Cuisine'); s.envoyer('?p=stock', 'stock_mouvement', id='1', nombre='50', sens='sortie', tiers='Cuisine'); verif('pas assez' in s.message(), 'sortie de stock trop grande refusée', s)
    s.lire('?p=personnes'); verif(s.code == 403, 'le stock ne voit pas les personnes')
    s.envoyer('?p=stock', 'compte_ajout', nom='x', role_id=1, person_id=5, mdp=MDP); verif('ne permet pas' in s.message(), 'création de compte refusée au stock', s)
    # Appareil à valider : le médecin ne voit rien avant
    m = entrer(url, 'medecin1', attente=True); verif('En attente de validation' in m.page, 'médecin : appareil en attente', m); m.lire('?p=personne&id=5'); verif('Jeanne' not in m.page, 'aucun patient visible avant validation', m); m.envoyer('?p=profil', 'note_ajout', id='5', contenu='x'); verif('ne permet pas' in m.message(), 'aucune action avant validation', m); verif(json.loads(m.lire('?p=direct'))['appareil'] == 'attente' and json.loads(p.lire('?p=direct'))['attente'] == 1, 'demande signalée en direct')
    p.lire('?p=appareils'); verif('agent.medecin' in p.page and 'Cet ordinateur' in p.page, 'demande avec adresse et appareil', p); i = re.search(r'"appareil_refuser".*?name="id" value="(\d+)"', p.page, re.S)[1]; p.envoyer('?p=appareils', 'appareil_refuser', id=i); m.lire('?p=soins'); verif('Appareil refusé' in m.page, 'refus', m); p.envoyer('?p=appareils', 'appareil_valider', id=i); m.lire('?p=soins'); verif('À donner' in m.page, 'accepté ensuite : entrée', m); OUVERTS[(hote(url), 'medecin1')] = m
    m2 = entrer(url, 'medecin1', neuf=True); verif('remplac' not in m2.page, 'deuxième appareil accepté', m2); m.lire('?p=soins'); verif('En attente de validation' in m.page, "un seul appareil : l'ancien est coupé", m); m = m2
    m.envoyer('?p=personne&id=5', 'note_ajout', id='5', type='Allergie', contenu='Pénicilline'); verif('Note médicale ajoutée' in m.message(), 'note médicale', m)
    p.lire('?p=personne&id=5'); verif('Pénicilline' not in p.page, "l'admin ne voit pas le médical")
    # Rôles
    p.envoyer('?p=roles', 'role_ajout', nom='Chef des comptes', **{'droits[]': ['comptes', 'bord.ecrire']}); verif('Rôle enregistré' in p.message(), 'rôle créé', p)
    rid = re.findall(r'<option value="(\d+)">Chef des comptes', p.lire('?p=comptes') )[0]
    p.envoyer('?p=arrivee', 'personne_ajout', type='equipe', prenom='Agent', nom='comptes'); p.envoyer('?p=comptes', 'compte_ajout', person_id=6, role_id=rid, mdp=MDP); verif('agent.comptes' in p.message(), 'compte avec le nouveau rôle', p)
    k = entrer(url, 'comptes1'); k.envoyer('?p=comptes', 'compte_ajout', person_id=5, role_id=1, mdp=MDP); verif('ne peux pas donner' in k.message(), 'sans les droits, impossible de créer un administrateur', k)
    k.lire('?p=securite'); verif(k.code == 403, 'sécurité interdite sans le droit')
    # Scan
    s.envoyer('?p=stock', 'stock_modif', id='1', nom='Couvertures', code='3017620422003', unite='pièces', seuil='10')
    s.envoyer('?p=scan', 'scan', tiers='Cuisine', mode='entree', code='3017620422003', nombre='2'); verif('9 pièces' in s.page, 'scan entrée', s)
    s.envoyer('?p=scan', 'scan', tiers='Cuisine', mode='sortie', code='"à&è-éà\'ééàà"', nombre='2'); verif('7 pièces' in s.page, 'scan avec une douchette en mode anglais', s)
    s.envoyer('?p=scan', 'scan', tiers='Cuisine', mode='sortie', code='inconnu-1', nombre='1'); verif('Code inconnu' in s.page, 'code inconnu', s)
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
    p.envoyer('?p=comptes', 'compte_ajout', person_id=7, role_id=3, mdp=MDP); verif('médecin' in p.message(), 'pas de compte avant la visite', p)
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
    # Apports d'un arrivant, contrôle par le stock, péremption et jours restants
    a.envoyer('?p=arrivee', 'personne_ajout', nom='Petit', prenom='Anna', ancien_poste='Biologiste', **{'a_nom[]': ["Bouteille d'eau 5 L", 'Conserves', ''], 'a_qte[]': ['20', '6', ''], 'a_unite[]': ['bouteilles', '', '']}); verif('transmis au stock' in a.message() and 'À contrôler' in a.page, 'apports notés', a)
    s.lire('?p=apports'); verif('Conserves' in s.page and 'Anna' not in s.page, 'le stock voit les apports sans le nom', s)
    s.envoyer('?p=apports', 'apport_accepter', id='1', recu='18', item_id='0', nom='Eau 5 L', categorie='Eau', peremption='2099-01-01', motif='2 percées'); verif('Entré dans le stock' in s.message() and '18 sur 20' in s.page, 'apport contrôlé', s)
    s.envoyer('?p=apports', 'apport_accepter', id='1', recu='18', item_id='0', nom='Eau bis'); verif('déjà contrôlée' in s.message(), 'pas deux fois le même apport', s)
    s.envoyer('?p=apports', 'apport_refuser', id='2', motif='Rouillées'); a.lire('?p=personne&id=9'); verif('Refusé' in a.page and 'Dans le stock (18)' in a.page, 'suivi des apports sur la fiche', a)
    s.envoyer('?p=stock', 'stock_modif', id='3', nom='Eau 5 L', unite='bouteilles', seuil='0', conso='0.5'); verif(re.search(r'data-t="Reste"><span class="puce[^>]*>\d+ jour', s.page), 'jours restants', s)
    s.envoyer('?p=stock', 'stock_mouvement', id='3', nombre='4', sens='entree', tiers='Cuisine', peremption='2020-01-01'); verif('Périmé le' in s.page, 'produit périmé signalé', s)
    s.envoyer('?p=stock', 'stock_mouvement', id='3', nombre='5', sens='sortie', tiers='Cuisine'); verif('Périmé le' not in s.page and '17 bouteilles' in s.page, 'ce qui périme part en premier', s)
    # Soins
    m.envoyer('?p=dossier&id=5', 'dossier_enregistrer', id='5', groupe='O+', allergies='Arachide'); m.envoyer('?p=dossier&id=5', 'constantes_ajout', id='5', temperature='37,2', tension='12/8'); m.envoyer('?p=dossier&id=5', 'constantes_ajout', id='5', temperature='38.4', pouls='88'); verif('Arachide' in m.page and '<polyline' in m.page and '38,4' in m.page, 'dossier et courbes', m)
    m.envoyer('?p=dossier&id=5', 'constantes_ajout', id='5', temperature='384'); verif('incorrecte' in m.message(), 'mesure impossible refusée', m)
    # L'heure du logiciel (Paris), lue dans la page : l'ordinateur d'essai peut être dans un autre fuseau
    m.lire('?p=dossier&id=5'); ici = time.mktime(time.strptime(re.search(r'12/8 le (\d\d/\d\d/\d{4} \d\d:\d\d)', m.page)[1], '%d/%m/%Y %H:%M')); h = time.strftime('%H:%M', time.localtime(ici + 1500)); m.envoyer('?p=dossier&id=5', 'traitement_ajout', id='5', nom='Paracétamol', dose='selon le médecin', heures=h, debut=time.strftime('%Y-%m-%d', time.localtime(ici))); m.lire('?p=soins')
    x = re.search(r'name="id" value="(\d+)"><input type="hidden" name="prevu" value="([^"]+)"', m.page)
    if x: m.envoyer('?p=soins', 'prise', id=x[1], prevu=x[2], donne='1', retour='soins'); verif('donnée' in m.message() and 'Paracétamol' not in m.page, 'prise notée', m)
    else: verif(h < '00:25', 'prise prévue', m)
    m.envoyer('?p=dossier&id=5', 'rdv_ajout', id='5', quand='2099-01-01T10:00', motif='Contrôle'); m.lire('?p=soins'); verif('Contrôle' in m.page, 'rendez-vous', m)
    for i in (2, 3, 4): m.envoyer(f'?p=visite&id={i}', 'visite_enregistrer', id=i, decision='admis', **{'signes[]': ['Toux', 'Fièvre']})
    m.lire('?p=soins'); verif('Toux' in m.page and '3 personnes' in m.page, 'alerte : mêmes signes chez 3 personnes', m); a.lire('?p=soins'); verif(a.code == 403, "l'accueil ne voit pas les soins"); a.lire('?p=tableau'); verif('Toux' not in a.page, "l'accueil ne voit pas l'alerte", a)
    # Planning et appel général
    p.envoyer('?p=planning', 'creneau_ajout', person_id='2', poste_id='1', jour='2099-01-05', de='22:00', a='06:00', repete='jour', fois='3'); verif('3 créneaux' in p.message() and 'lendemain' in p.page, 'planning de nuit répété', p)
    p.envoyer('?p=planning', 'creneau_ajout', person_id='2', poste_id='1', jour='2099-01-06', de='05:00', a='09:00', repete='0', fois='1'); verif('déjà un créneau' in p.message(), 'deux créneaux en même temps refusés', p); a.lire('?p=tableau'); verif('Mes prochains créneaux' in a.page, 'mes créneaux', a)
    a.envoyer('?p=appel', 'appel_lancer', motif='Exercice'); a.envoyer('?p=appel', 'appel_badge', id='1', code='CA-P-000005'); verif('Jeanne' in a.message() and 'présent' in a.message(), 'appel : badge scanné', a); a.envoyer('?p=appel', 'appel_finir', id='1'); verif('pas vue' in a.message(), 'appel terminé', a)
    a.lire('?p=entrees&q=CA-P-000005'); verif('<h1>Jeanne' in a.page, 'badge : ouvre la fiche', a)
    # Plan d'urgence
    s.lire('?p=urgence'); verif(s.code == 403, 'le stock ne déclenche pas le plan'); a.envoyer('?p=urgence', 'urgence_lancer', id='1', precision='Feu cuisine', lieu='Parking nord'); verif('devraient être dans la base' in a.page and 'ÉVACUATION' in a.page, 'plan déclenché', a)
    s.lire('?p=stock'); verif('ÉVACUATION' in s.page and 'Parking nord' in s.page, 'alerte sur les autres écrans', s); verif(json.loads(s.lire('?p=direct'))['urgence'] > 0, 'alerte en direct')
    a.envoyer('?p=appel', 'appel_vu', id='2', person_id='5'); verif('Présents (1)' in a.page, 'présent coché', a); a.envoyer('?p=appel', 'appel_finir', id='2'); s.lire('?p=stock'); verif('ÉVACUATION' not in s.page, 'fin de l\'alerte', s); a.lire('?p=bord'); verif('Plan d&#039;urgence déclenché' in a.page, 'noté dans le journal de bord', a)
    # Fiche d'appel
    a.envoyer('?p=feuilles', 'appel2_creer', groupe='equipe:', quand='2026-12-29T08:00'); ids = re.findall(r'name="etat\[(\d+)\]" value="present"', a.page); verif(len(ids) >= 4, 'fiche ouverte', a); et = {f'etat[{i}]': 'present' for i in ids}; et['etat[4]'] = 'absent'; et['etat[3]'] = 'retard'; et['minutes[3]'] = '15'
    a.envoyer('?p=feuille&id=1', 'appel2_valider', id='1', **et); verif('1 absent(s), 1 en retard' in a.message(), 'appel validé', a); a.lire('?p=personne&id=3'); verif('Retard 15 min' in a.page, 'retard sur la fiche', a)
    a.envoyer('?p=feuilles', 'appel2_justifier', id='1', person_id='4', motif='Malade'); verif('Absences à justifier' not in a.page, 'absence justifiée', a); s.lire('?p=feuilles'); verif(s.code == 403, "le stock ne fait pas l'appel")
    # Traçabilité
    s.envoyer('?p=stock', 'stock_mouvement', id='1', nombre='1', sens='sortie'); verif('obligatoire' in s.message(), 'sortie refusée sans dire pour qui', s); s.envoyer('?p=scan', 'scan', mode='sortie', code='3017620422003', nombre='1'); verif('obligatoire' in s.message(), 'scan refusé sans dire pour qui', s)
    s.envoyer('?p=scan', 'scan', mode='sortie', code='CA-P-000005', nombre='1'); verif('Pour : Jeanne' in s.message(), 'badge scanné : pour Jeanne', s); s.envoyer('?p=scan', 'scan', mode='sortie', code='3017620422003', nombre='1', tiers='5'); s.lire('?p=historique-stock&article=1'); verif('Jeanne Test (n° 5)' in s.page and 'Agent stock' in s.page, 'historique : qui et pour qui', s)
    def scanner(poste, q, action, **d): # comme le téléphone : reste sur la page
        poste.lire(q); d = dict(d, action=action, jeton=re.search(r'name="jeton" value="(\w+)"', poste.page)[1]); return json.loads(poste.o.open(urllib.request.Request(poste.url + q, urllib.parse.urlencode(d).encode(), {'Accept': 'application/json'})).read())
    r = scanner(s, '?p=scan', 'scan', mode='entree', code='3017620422003', nombre='1', tiers='=Retour'); verif(r['ok'] and '+1 Couvertures' in r['article'] and '7 pièces' in r['detail'], 'scan en continu : ' + str(r)); r = scanner(s, '?p=scan', 'scan', mode='entree', code='999', nombre='1', tiers='Don'); verif(not r['ok'] and r['inconnu'] == '999', 'scan en continu : code inconnu')
    c = s.o.open(s.url + '?p=historique-stock-csv').read().decode('utf-8-sig'); verif('Jeanne Test (n° 5)' in c and "'=Retour" in c, 'historique téléchargé'); s.lire('?p=flux'); verif('Fin prévue' in s.page and 'Couvertures' in s.page, 'flux', s)
    # Inventaire
    s.envoyer('?p=inventaires', 'inv_creer', nom='Inventaire essai', categorie=''); s.envoyer('?p=inventaire&id=1', 'inv_scan', id='1', code='3017620422003', nombre='5'); r = scanner(s, '?p=inventaire&id=1', 'inv_scan', id='1', code='3017620422003', nombre='1'); verif('Compté : 6' in r['detail'], 'inventaire : scans additionnés'); r = scanner(s, '?p=inventaire&id=1', 'inv_scan', id='1', code='NEUF-1', nombre='1'); verif(r.get('inconnu') == 'NEUF-1', 'inventaire : produit inconnu')
    s.envoyer('?p=stock&code=NEUF-1', 'stock_ajout', nom='Savon', code='NEUF-1', seuil='0', quantite='0', retour='1'); verif('Inventaire essai' in s.page, 'produit créé puis retour à l\'inventaire', s); s.envoyer('?p=inventaire&id=1', 'inv_scan', id='1', code='NEUF-1', nombre='3'); s.envoyer('?p=inventaire&id=1', 'inv_compter', id='1', item_id='2', compte='5')
    s.envoyer('?p=inventaire&id=1', 'inv_finir', id='1'); verif('2 correction(s)' in s.message(), 'inventaire terminé', s); s.lire('?p=stock'); verif('6 pièces' in s.page and 'Savon' in s.page, 'stock corrigé', s); s.lire('?p=historique-stock&type=inventaire'); verif('Correction d&#039;inventaire' in s.page and '−1' in s.page, 'corrections gardées dans l\'historique', s)
    s.envoyer('?p=stock', 'stock_mouvement', id='1', nombre='1', sens='entree', tiers='Don')
    # Double vérification
    m.envoyer('?p=profil', 'a2f_retirer', mdp=MDP); verif('obligatoire' in m.message(), 'le médecin ne peut pas la retirer', m); p.envoyer('?p=securite', 'secu_regles', inactivite='30', essais='5', mdp_min='10'); verif('Règles enregistrées' in p.message(), 'règles', p)
    n = Poste(url); n.envoyer('', 'connexion', login='alex.admin', mdp=MDP); verif('Double vérification' in n.page and 'Mon compte' not in n.page, 'code demandé après le mot de passe', n); n.lire('?p=comptes'); verif('Double vérification' in n.page, 'rien de visible sans le code', n)
    c0 = code('admin'); n.envoyer('', 'code', code=c0); verif('Bonjour' in n.page, "l'admin n'attend pas sur l'ordinateur du logiciel, même avec un autre navigateur", n); n = Poste(url); n.envoyer('', 'connexion', login='alex.admin', mdp=MDP); n.envoyer('', 'code', code=c0); verif('déjà utilisé' in n.message(), 'le même code ne marche pas deux fois', n); n.envoyer('', 'code', code=sec[0].lower()); verif('Mon compte' in n.page, 'code de secours', n)
    n = Poste(url); n.envoyer('', 'connexion', login='alex.admin', mdp=MDP); n.envoyer('', 'code', code=sec[0]); verif('incorrect' in n.message(), 'code de secours utilisable une seule fois', n); p.lire('?p=comptes'); verif('agent.stock' in p.page, "l'appareil accepté marche toujours", p)
    p.envoyer('?p=appareils', 'appareil_regle', ip_fixe='1'); m = entrer(url, 'medecin1', neuf=True); m.lire('?p=soins'); verif('À donner' in m.page, 'validation coupée : le médecin entre directement', m)
    # Identifiants prenom.nom, homonyme et compte relié à une nouvelle fiche
    p.envoyer('?p=arrivee', 'personne_ajout', type='equipe', prenom='Agent', nom='Stock'); i = re.search(r'dossier n° (\d+)', p.message())[1]; p.envoyer('?p=comptes', 'compte_ajout', person_id=i, role_id='4', mdp=MDP); verif('agent.stock2' in p.message(), 'homonyme : numéro ajouté', p); u = re.search(r'agent\.stock2 ».*?name="id" value="(\d+)"', p.page, re.S)[1]
    p.envoyer('?p=comptes', 'compte_relier', id=u, person_id='', prenom='Zoé', nom="D'Ampère Léa"); verif('zoe.d-ampere-lea' in p.message(), 'relié à une nouvelle fiche', p); n = Poste(url); n.envoyer('', 'connexion', login='agent.stock2', mdp=MDP); verif('Mon compte' in n.page and 'zoe.d-ampere-lea' in n.message(), 'ancien identifiant accepté', n)
    # Sauvegarde et restauration
    SM = 'sauvegarde-essai'; p.envoyer('?p=sauvegardes', 'sauve_regler', mdp=SM, mdp2=SM, dest=''); verif('La première est faite' in p.message(), 'sauvegarde faite', p); nom = re.search(r'f=(centre-manuel-[\d_-]+\.centre)', p.page)[1]
    brut = p.o.open(p.url + '?p=sauvegarde-fichier&f=' + nom).read(); verif(brut[:17] == b'CENTRESAUVEGARDE1' and b'Jeanne' not in brut and b'Durand' not in brut, 'fichier illisible sans mot de passe'); a.lire('?p=sauvegarde-fichier&f=' + nom); verif(a.code == 403, "l'accueil ne télécharge pas les sauvegardes")
    a.envoyer('?p=arrivee', 'personne_ajout', nom='Après', prenom='Sauvegarde'); p.fichier('?p=sauvegardes', 'sauve_restaurer', 'fichier', brut, mdp='mauvais-mot-de-passe', sur='RESTAURER', nom=''); verif('incorrect' in p.message(), 'mauvais mot de passe de sauvegarde', p)
    p.fichier('?p=sauvegardes', 'sauve_restaurer', 'fichier', brut[:-200] + bytes(200), mdp=SM, sur='RESTAURER', nom=''); verif('abîmée' in p.message() or 'incorrect' in p.message(), 'fichier abîmé refusé', p); a.lire('?p=personnes&q=Sauvegarde'); verif('Après' in a.page, 'rien de perdu après un refus', a)
    p.fichier('?p=sauvegardes', 'sauve_restaurer', 'fichier', brut, mdp=SM, sur='RESTAURER', nom=''); verif('Restauration terminée' in p.message(), 'restauration', p)
    a = entrer(url, 'accueil1'); a.lire('?p=personnes&q=Sauvegarde'); verif('Après' not in a.page, 'données revenues à la sauvegarde', a); m = entrer(url, 'medecin1'); m.lire('?p=dossier&id=5'); verif('Arachide' in m.page and '38,4' in m.page, 'dossier médical relu après restauration', m); m.lire('?p=article&id=1'); verif(m.o.open(m.url + '?p=image&id=1').read()[:4] == b'\x89PNG', 'images restaurées')
    donnees(url)
elif mode == 'verifier':
    attendre(url); a = entrer(url, 'admin'); a.lire('?p=reglages'); verif(f'Version installée : <b>{sys.argv[3]}</b>' in a.page, 'version ' + sys.argv[3], a); donnees(url)
elif mode == 'ancien-compte': # après une mise à jour depuis la 1.0.1
    attendre(url); a = entrer(url, 'admin'); a.lire('?p=reglages'); verif(f'Version installée : <b>{sys.argv[3]}</b>' in a.page, 'version ' + sys.argv[3], a); donnees(url, 1)
    a.lire('?p=comptes'); verif('À relier à une personne' in a.page and 'Gestionnaire de stock' in a.page, 'anciens comptes repris', a)
    a.envoyer('?p=arrivee', 'personne_ajout', type='equipe', prenom='Alex', nom='Admin'); a.envoyer('?p=comptes', 'compte_relier', id='1', person_id='2'); verif('Alex Admin' in a.page and 'alex.admin' in a.message(), 'ancien compte relié', a)
elif mode == 'reseau': # ouvre au réseau (Windows) ou utilise l'adresse donnée (Linux)
    attendre(url); a = entrer(url, 'admin')
    if len(sys.argv) > 3: lan = sys.argv[3]
    else:
        a.envoyer('?p=securite', 'secu_reseau', reseau='1'); verif('Changement en cours' in a.page, 'changement annoncé', a); calme(url, a); x = re.search(r'https://[\d.]+:\d+', a.page); verif(bool(x), 'ouvert au réseau', a); lan = x[0]
    a.envoyer('?p=comptes', 'compte_ajout', person_id=re.search(r'dossier n° (\d+)', html.unescape(a.envoyer('?p=arrivee', 'personne_ajout', type='equipe', prenom='Bob', nom='Reseau')))[1], role_id='1', mdp=MDP); verif('bob.reseau' in a.message(), 'deuxième administrateur', a)
    print(lan); attendre(lan); n = entrer(lan, 'bob.reseau'); verif('Zone admin bloquée' in n.page, 'zone admin cachée depuis le réseau', n)
    n.lire('?p=comptes'); verif(n.code == 403 and 'bloquée' in n.page, 'zone admin refusée depuis le réseau', n)
    n.envoyer('?p=profil', 'secu_admin', niveau='reseau'); verif('bloquée' in n.message(), 'action admin refusée depuis le réseau', n)
    a = entrer(url, 'admin'); a.envoyer('?p=securite', 'secu_admin', niveau='reseau'); n.lire('?p=comptes'); verif(n.code == 200, 'zone admin ouverte au réseau quand on le choisit', n)
    if len(sys.argv) <= 3:
        a.envoyer('?p=securite', 'secu_reseau', reseau='1', chiffre='0'); calme(url, a); x = re.search(r'http://(?!localhost)[\d.]+:\d+', a.page); verif(bool(x) and 'Connexion chiffrée désactivée' in a.page, 'HTTPS coupé', a); attendre(x[0]); n = entrer(x[0], 'bob.reseau'); n.lire('?p=comptes'); verif(n.code == 403, 'sans HTTPS, zone admin bloquée depuis le réseau', n)
        a.envoyer('?p=appareils', 'appareil_ouvrir'); verif('Changement en cours' in a.page, 'un seul bouton pour autoriser un autre PC', a); calme(url, a); verif('https://' in a.page, 'HTTPS remis', a)
    else: a.envoyer('?p=appareils', 'appareil_ouvrir')
    a.lire('?p=appareils'); verif('Entrer depuis un autre PC' in a.page and 'https' in a.page, "adresse pour l'autre PC", a)
    attendre(lan); n = entrer(lan, 'admin'); n.lire('?p=comptes'); verif(n.code == 200 and 'agent.stock' in n.page, "l'administrateur entre depuis son autre PC", n); a.lire('?p=comptes'); verif(a.code == 200 and 'agent.stock' in a.page, "et garde l'ordinateur du logiciel", a)
    a.envoyer('?p=securite', 'secu_admin', niveau='ferme'); a.lire('?p=comptes'); verif(a.code == 403 and 'fermée' in a.page, 'zone admin fermée partout', a)
    if len(sys.argv) <= 3: print('réseau laissé ouvert')
elif mode == 'admin-rouverte':
    attendre(url); a = entrer(url, 'admin'); a.lire('?p=comptes'); verif(a.code == 200, 'zone admin rouverte depuis l\'ordinateur', a)
    a.envoyer('?p=securite', 'secu_deconnecter'); verif('Tout le monde est déconnecté' in a.message(), 'déconnexion générale', a)
    if 'name="reseau"' in a.page: a.envoyer('?p=securite', 'secu_reseau', reseau='0'); calme(url, a); verif('https://' not in a.page, 'réseau refermé', a)
elif mode == 'secours': # après « Accès de secours admin » : tout est à refaire sur l'ordinateur
    attendre(url); a = Poste(url); a.envoyer('', 'connexion', login='alex.admin', mdp=MDP); a.lire('?p=comptes'); verif('oblige à activer' in a.page, 'double vérification remise à zéro', a); a = entrer(url, 'admin', neuf=True); a.lire('?p=appareils'); verif('Validation des appareils' in a.page, "l'administrateur retrouve son accès", a)
elif mode == 'maj':
    voulue, echec = sys.argv[3], 'echec' in sys.argv; attendre(url); a = entrer(url, 'admin')
    a.lire('?p=reglages'); avant = re.search(r'Version installée : <b>([\d.]+)', a.page)[1]
    a.envoyer('?p=reglages', 'maj_verifier'); verif(f'La version {voulue} est disponible' in a.message(), 'nouvelle version trouvée', a)
    try: a.envoyer('?p=reglages', 'maj_installer'); verif('Mise à jour en cours' in a.page, 'mise à jour lancée', a)
    except (OSError, http.client.HTTPException): print('Page coupée par la mise à jour (téléchargement instantané pendant les essais)') # versions 1.0.1 à 1.2.0
    t = time.time(); e = {}
    while time.time() - t < 420:
        time.sleep(2)
        try: e = json.loads(a.lire('?p=maj-etat'))
        except (OSError, ValueError, http.client.HTTPException): continue
        if e['version'] == voulue or e['erreur']: break
    print(e, round(time.time() - t), 's')
    if echec: verif(e.get('version') == avant and 'remises en place' in e.get('erreur', ''), 'mise à jour ratée : retour à la version ' + avant, a)
    else: verif(e.get('version') == voulue and not e['erreur'], 'mis à jour en ' + voulue, a)
    donnees(url, 1 if avant == '1.0.1' else 5)
