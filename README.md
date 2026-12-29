# Centre d'accueil

Logiciel libre pour gérer un centre d'accueil d'urgence : personnes accueillies, stock et suivi médical, avec un accès séparé pour chacun. Il s'installe sur ton ordinateur et s'ouvre dans le navigateur.

> [!WARNING]
> **Version de test.** N'entre que des données inventées. Pour de vraies personnes, il faut d'abord l'accord de la structure responsable et le respect du RGPD, surtout pour les données de santé.

![L'écran des personnes](docs/apercu.png)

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

## Les accès

| Accès | Personnes | Stock | Médical | Comptes et journal |
|---|---|---|---|---|
| Accueil | oui | non | non | non |
| Gestionnaire de stock | non | oui | non | non |
| Médecin | lecture | non | oui | non |
| Administrateur | oui | oui | non | oui |

Les notes médicales sont chiffrées dans la base, et chaque ouverture d'un dossier médical est notée dans le journal.

## Où sont mes données ?

Sur ton ordinateur, jamais sur GitHub.

- Windows : `C:\ProgramData\CentreAccueil` (données, `config.json`, sauvegardes, journaux)
- Linux : volume Docker `centre-accueil_donnees`, et `~/centre-accueil` pour `.env` et les sauvegardes

Garde une copie de `config.json` (Windows) ou `.env` (Linux) : sans la clé qu'il contient, les notes médicales sont illisibles.

## Publier une nouvelle version

1. Modifie le code.
2. Change le numéro dans `app/VERSION` et ajoute les nouveautés dans `CHANGELOG.md`.
3. Envoie sur `main`. GitHub fabrique les installateurs, les essaie sous Windows et Linux, puis publie la version si tout est bon.

Un changement de tables se fait dans un nouveau fichier `app/migrations/002_nom.sql`. Ne modifie jamais un fichier déjà publié.

## Organisation

| Dossier | Contenu |
|---|---|
| `app/` | Le logiciel (PHP) |
| `docker/`, `linux/` | Installation et mise à jour sous Linux |
| `windows/` | Lanceur, installateur et composants Windows |
| `tests/` | Essais automatiques |

## Licence

[GPL v3](LICENSE). Les composants inclus dans la version Windows (PHP, FrankenPHP, MySQL…) gardent leur propre licence ; la liste est dans `windows/composants.txt`.
