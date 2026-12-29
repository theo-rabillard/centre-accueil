# Centre d'accueil

Logiciel libre pour gérer un centre d'accueil d'urgence : personnes, stock, suivi médical, encyclopédie, journal de bord et missions, avec un rôle pour chacun. Il s'installe sur ton ordinateur et s'ouvre dans le navigateur.

> [!WARNING]
> **Version de test.** N'entre que des données inventées. Pour de vraies personnes, il faut d'abord l'accord de la structure responsable et le respect du RGPD, surtout pour les données de santé.

![Le tableau de bord](docs/apercu.png)

## Installer

**Windows 10 ou 11 (64 bits)**

1. Télécharge [CentreAccueil-Installation.exe](https://github.com/theo-rabillard/centre-accueil/releases/latest/download/CentreAccueil-Installation.exe).
2. Double-clique dessus. Le fichier n'est pas signé : si Windows affiche un avertissement, clique sur *Informations complémentaires* puis *Exécuter quand même*.
3. Le logiciel s'ouvre dans le navigateur. Choisis le nom du centre et ton compte administrateur.

**Linux (avec Docker)**

```bash
curl -fLO https://github.com/theo-rabillard/centre-accueil/releases/latest/download/centre-accueil-installer.sh
bash centre-accueil-installer.sh
```

## Mettre à jour

- **Windows** : connecte-toi en administrateur, ouvre **Réglages**, puis **Mettre à jour maintenant**.
- **Linux** : `bash ~/centre-accueil/update.sh`

Les données sont sauvegardées avant chaque mise à jour.

## Ce qu'il fait

- **Contrôle des entrées** : arrivées, sorties à l'extérieur, retours, départs, et parcours complet de chaque personne
- **Visite médicale à l'arrivée** : le médecin décide, l'accueil voit la décision mais pas la maladie
- **Santé** : dossier, courbes, traitements à donner, rendez-vous, alerte de signes communs
- **Apports** des arrivants, contrôlés par le stock ; péremption et jours restants
- **Planning**, **badges** à QR code et **appel général**
- **Sauvegardes** chiffrées chaque jour, sur clé USB ou Drive, et **double vérification**
- **Plan d'urgence** avec alerte sur tous les écrans et appel en direct ; **fiches d'appel** par groupe
- **Traçabilité du stock**, **inventaire** et **flux** ; scan avec téléphone, tablette ou douchette USB
- **Postes** : conseil d'après l'ancien métier, et qui fait quoi
- **Dossiers médicaux** chiffrés, réservés au rôle Médecin (l'administrateur ne les voit pas)
- **Stock** : scan de codes-barres et QR codes (douchette USB ou caméra), étiquettes, alertes
- **Encyclopédie** du camp : articles, recherche, liens `[[Titre]]`, images, historique
- **Journal de bord** et **rapports de mission**
- **Zone admin** : comptes liés aux personnes (identifiants prenom.nom), appareils acceptés, rôles, sécurité, journal d'activité, mises à jour

Chaque compte a un rôle. Les rôles se créent et se modifient droit par droit.

## Ouvrir aux autres appareils du camp

Au départ, le logiciel s'ouvre seulement sur l'ordinateur où il est installé. Pour l'ouvrir au réseau local, en connexion chiffrée :

- **Windows** : **Sécurité → Tout le réseau local**
- **Linux** : `bash ~/centre-accueil/reseau.sh oui`

La zone admin reste bloquée depuis le réseau, sauf si tu choisis le contraire. Si tu l'as fermée partout, rouvre-la depuis l'ordinateur : raccourci **Rouvrir la zone admin** (Windows) ou `rouvrir-admin.sh` (Linux).

**Administrateurs et médecins** : la double vérification est obligatoire, et chacun n'entre que depuis un seul appareil, accepté dans **Admin → Appareils**. Un administrateur système garde en plus l'ordinateur du logiciel : le bouton **Autoriser un autre PC** ouvre l'accès et affiche l'adresse. Le premier administrateur est accepté directement sur l'ordinateur du logiciel. Téléphone ou appareil perdu, et aucun autre administrateur ? Utilise le raccourci **Accès de secours admin** (Windows) ou `secours-admin.sh` (Linux), puis connecte-toi sur cet ordinateur.

## Où sont mes données ?

Sur ton ordinateur, jamais sur GitHub.

- Windows : `C:\ProgramData\CentreAccueil` (données, `config.json`, sauvegardes, journaux)
- Linux : volume Docker `centre-accueil_donnees`, et `~/centre-accueil` pour `.env` et les sauvegardes

Active les sauvegardes dans **Admin → Sauvegardes**. Le fichier contient tout, y compris la clé des dossiers médicaux, et il est chiffré avec ton mot de passe de sauvegarde. Sans ce mot de passe, il est perdu. Pour changer d'ordinateur : installe le logiciel, puis « J'ai déjà une sauvegarde ».

Sans sauvegarde, garde au moins une copie de `config.json` (Windows) ou `.env` (Linux) : sans la clé qu'il contient, les notes médicales sont illisibles.

## Publier une nouvelle version

1. Modifie le code.
2. Change le numéro dans `app/VERSION` et ajoute les nouveautés dans `CHANGELOG.md`.
3. Envoie sur `main`. GitHub fabrique les installateurs, les essaie sous Windows et Linux, puis publie la version si tout est bon.

Un changement de tables se fait dans un nouveau fichier `app/migrations/006_nom.sql`. Ne modifie jamais un fichier déjà publié.

## Organisation

| Dossier | Contenu |
|---|---|
| `app/` | Le logiciel (PHP) |
| `docker/`, `linux/` | Installation et mise à jour sous Linux |
| `windows/` | Lanceur, installateur et composants Windows |
| `tests/` | Essais automatiques |

## Licence

[GPL v3](LICENSE). Les composants inclus dans la version Windows (PHP, FrankenPHP, MySQL…) gardent leur propre licence ; la liste est dans `windows/composants.txt`.
