#!/usr/bin/env python3
"""Fabrique dist/CentreAccueil-Installation.exe. Argument : dossier préparé par composants.py."""
import glob, os, shutil, subprocess, sys
ici = os.path.dirname(os.path.abspath(__file__)); src = os.path.dirname(ici); comp = os.path.abspath(sys.argv[1]); dist = src + '/dist'; os.makedirs(dist, exist_ok=True); sys.path.insert(0, ici)
from ferme import ferme
P = os.path.join(comp, 'paquet'); shutil.rmtree(P, ignore_errors=True)
fp, my, L = comp + '/fp', comp + '/my', comp + '/my/Library'
def mettre(fichiers, d): os.makedirs(d, exist_ok=True); [shutil.copy(f, d) for f in fichiers]
exts = [f'{fp}/ext/php_{e}.dll' for e in ('pdo_mysql', 'openssl', 'mbstring')]
dll, _ = ferme([fp + '/frankenphp.exe', fp + '/php.exe', *exts], [fp, my])
# PHP demande un runtime VC recent : on le fournit a cote.
mettre([f for f in dll if '/ext/' not in f] + [my + '/vcruntime140.dll', my + '/vcruntime140_1.dll'], P + '/php'); mettre(exts, P + '/php/ext')
mettre(ferme([L + '/bin/mysqld.exe'], [L + '/bin', my])[0], P + '/mysql/bin')
S = '/share/mysql/'
shutil.copytree(L + S + 'charsets', P + '/mysql' + S + 'charsets'); shutil.copytree(L + S + 'english', P + '/mysql' + S + 'english')
for f in glob.glob(L + S + 'messages_*'): shutil.copy(f, P + '/mysql' + S)
shutil.copytree(src + '/app', P + '/app')
lic = P + '/licences'; os.makedirs(lic); shutil.copy(fp + '/license.txt', lic + '/php.txt')
shutil.copytree(comp + '/licences', lic, dirs_exist_ok=True)
shutil.copy(src + '/LICENSE', lic + '/centre-accueil.txt')
shutil.copy(ici + '/composants.txt', lic + '/composants.txt')
v = open(src + '/app/VERSION').read().strip()
from PIL import Image
subprocess.run(['rsvg-convert', '-w', '256', '-o', comp + '/logo.png', src + '/app/public/logo.svg'], check=True)
Image.open(comp + '/logo.png').save(comp + '/logo.ico', sizes=[(s, s) for s in (16, 24, 32, 48, 64, 128, 256)])
go = {**os.environ, 'GOOS': 'windows', 'GOARCH': 'amd64', 'CGO_ENABLED': '0'}
open(comp + '/logo.rc', 'w').write(f'1 ICON "{comp}/logo.ico"\n')
subprocess.run(['x86_64-w64-mingw32-windres', '--preprocessor=cat', '-O', 'coff', '-o', ici + '/lanceur/icone_windows_amd64.syso', comp + '/logo.rc'], check=True)
subprocess.run(['go', 'vet', '-unsafeptr=false', '.'], cwd=ici + '/lanceur', env=go, check=True)
subprocess.run(['go', 'build', '-trimpath', '-ldflags', '-s -w -H windowsgui', '-o', P + '/CentreAccueil.exe', '.'], cwd=ici + '/lanceur', env=go, check=True)
subprocess.run(['makensis', '-V2', '-INPUTCHARSET', 'UTF8', *(['-DRAPIDE'] if os.environ.get('RAPIDE') else []), f'-DVERSION={v}', f'-DPAQUET={P}', f'-DICONE={comp}/logo.ico', f'-DSORTIE={dist}/CentreAccueil-Installation.exe', ici + '/installeur.nsi'], check=True)
