# Nouveautés

## 1.5.2 (29/12/2026)

- **Validation des appareils désactivée** : le mot de passe et le code du téléphone suffisent, sur n'importe quel appareil. Elle peut être réactivée dans **Admin → Appareils**
- Quand elle est activée, un administrateur système n'attend plus jamais sur l'ordinateur du logiciel, même en changeant de navigateur

## 1.5.1 (29/12/2026)

- **Administrer depuis un autre PC** : un administrateur système garde l'ordinateur du logiciel et un autre appareil en même temps
- **Admin → Appareils → Autoriser un autre PC** : un seul bouton ouvre tout ce qu'il faut et affiche l'adresse à taper

## 1.5.0 (29/12/2026)

- **Appareils à valider** : un administrateur ou un médecin qui se connecte sur un nouvel appareil attend qu'un administrateur l'accepte dans **Admin → Appareils**, où s'affichent son identifiant, son adresse IP, son appareil et un code à comparer. Un seul appareil par compte
- **Adresse IP** : si elle change, il faut valider de nouveau (réglable)
- **Double vérification obligatoire** pour les administrateurs et les médecins ; le code déverrouille la zone admin et les dossiers médicaux
- **Relier un compte à une personne** : bouton dans Comptes, avec création de la fiche si elle n'existe pas
- **Identifiants prenom.nom** pour tous les comptes reliés, créés tout seuls
- **Accès de secours admin** sur l'ordinateur du logiciel, si le téléphone ou l'appareil est perdu

Après la mise à jour : les comptes reliés à une personne passent en prenom.nom (l'ancien identifiant marche encore). Fais la mise à jour **sur l'ordinateur où le logiciel est installé**, avec ton téléphone à côté : tu devras activer la double vérification tout de suite.

## 1.4.0 (29/12/2026)

- **Plan d'urgence** : un bouton affiche l'alerte et la consigne sur tous les écrans, et lance l'appel de toute la base en direct (présents, absents qui devraient être là, personnes à l'extérieur)
- **Fiches d'appel** par équipe, groupe, emplacement ou créneau du planning : présent, absent, retard, excusé, et absences à justifier
- **Traçabilité du stock** : chaque entrée ou sortie dit obligatoirement pour qui ou d'où ça vient ; historique complet, filtrable et téléchargeable
- **Scan avec téléphone et tablette** : en continu, avec bip et lampe ; ou en photo quand la connexion chiffrée est coupée
- **Nouveau produit** enregistré directement quand un code est inconnu
- **Inventaire** : comptage par scan ou à la main, écarts, puis correction du stock
- **Flux du stock** : entrées, sorties et date de fin prévue
- QR code dans Sécurité pour ouvrir le logiciel sur un téléphone

## 1.3.0 (29/12/2026)

- **Menu horizontal** en haut de l'écran
- **Double vérification** avec une appli de téléphone et des codes de secours ; elle peut être rendue obligatoire pour les administrateurs et les médecins
- **Sauvegardes** : une par jour, dans un fichier chiffré, avec copie sur clé USB, OneDrive, Google Drive ou un autre dossier, téléchargement et restauration (aussi sur un nouvel ordinateur)
- **Dossier médical complet** : allergies, antécédents, courbes, traitements à donner, rendez-vous, et alerte quand plusieurs personnes ont les mêmes signes
- **Apports des arrivants** : ce qu'ils amènent passe à l'équipe du stock, qui contrôle avant de le faire entrer
- **Stock** : dates de péremption (ce qui périme en premier part en premier) et jours restants selon le nombre de personnes
- **Planning** des équipes à la semaine, **badges** avec QR code et **appel général**
- **Sécurité** : bouton pour couper la connexion chiffrée sur le réseau local pendant des essais

Après la mise à jour, va dans **Admin → Sauvegardes** pour choisir ton mot de passe de sauvegarde.

## 1.2.0 (29/12/2026)

- **Contrôle des entrées** : nouveau rôle et nouvel écran pour les arrivées, les gens à l'extérieur, les retours et les départs, avec signalement des retards
- **Fiche d'arrivée** : numéro, groupe, emplacement, ancien métier, études et compétences
- **Visite du médecin** : la personne est « En attente du médecin », il remplit la visite et décide (peut rester, isolement, ne reste pas). L'accueil voit la décision et la consigne, jamais la maladie
- **Parcours** : l'historique complet de chaque personne, avec l'heure et qui l'a noté
- **Postes** : poste conseillé d'après l'ancien métier ou les études, et liste de qui fait quoi
- Quand une personne part pour de bon, son compte est désactivé

## 1.1.0 (29/12/2026)

- **Comptes liés aux personnes** : on enregistre d'abord la personne dans le camp, puis on la choisit pour créer son compte
- **Rôles** : Administrateur système, Chef de camp, Accueil, Gestionnaire de stock, Médecin, et rôles à créer soi-même droit par droit
- **Sécurité** : logiciel ouvert à cet ordinateur seulement ou au réseau local (connexion chiffrée) ; zone admin limitée à cet ordinateur, ouverte au réseau ou fermée partout ; mot de passe redemandé ; règles de connexion ; déconnexion générale
- **Stock par scan** : codes-barres et QR codes, avec une douchette USB ou la caméra, et étiquettes à imprimer
- **Encyclopédie** : articles par catégorie, recherche, liens entre articles, images, historique et retour en arrière
- **Journal de bord** et **rapports de mission** à imprimer

Tes anciens comptes continuent de marcher. Dans Comptes, ils sont marqués « À relier à une personne » : enregistre la personne, puis choisis-la avec « Modifier ».

## 1.0.1 (29/12/2026)

- **Mise à jour depuis le logiciel** (Windows) : l'administrateur clique sur « Mettre à jour maintenant » dans Réglages
- Sous Linux, mise à jour avec `update.sh`
- Sauvegarde avant chaque mise à jour, et retour automatique à la version d'avant si elle échoue
- Base de données plus fiable au démarrage et à l'arrêt sous Windows

Tu as la 1.0.0 ? Lance une dernière fois l'installateur ci-dessous : tes données sont conservées. Ensuite, tout se fait depuis le logiciel.

## 1.0.0 (29/12/2026)

- Première version de test : accueil, stock, médecin, administration, journal
- Installateurs Windows et Linux
