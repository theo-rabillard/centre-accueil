#!/usr/bin/env python3
"""Télécharge et vérifie les composants Windows listés dans composants.txt. Argument : dossier de travail."""
import hashlib, os, shutil, subprocess, sys, tempfile, urllib.request, zipfile
ici, comp = os.path.dirname(os.path.abspath(__file__)), os.path.abspath(sys.argv[1])
for l in open(ici + '/composants.txt', encoding='utf-8'):
    if l.startswith('#') or not l.strip(): continue
    somme, dossier, url = l.split(); nom = url.rsplit('/', 1)[1]; cache = f'{comp}/cache/{nom}'
    os.makedirs(comp + '/cache', exist_ok=True)
    if not os.path.exists(cache):
        print('Téléchargement', nom, flush=True)
        with urllib.request.urlopen(url) as r, open(cache + '.tmp', 'wb') as f: shutil.copyfileobj(r, f)
        os.rename(cache + '.tmp', cache)
    if hashlib.sha256(open(cache, 'rb').read()).hexdigest() != somme: sys.exit(f'Empreinte incorrecte : {nom}')
    d = f'{comp}/{dossier}'; os.makedirs(d, exist_ok=True)
    if not nom.endswith('.conda'): zipfile.ZipFile(cache).extractall(d); continue
    with tempfile.TemporaryDirectory() as t:
        zipfile.ZipFile(cache).extractall(t)
        for f in os.listdir(t):
            if f.startswith('pkg-'): subprocess.run(['tar', '--zstd', '-xf', f'{t}/{f}', '-C', d], check=True)
            if f.startswith('info-'):
                os.makedirs(t + '/i'); subprocess.run(['tar', '--zstd', '-xf', f'{t}/{f}', '-C', t + '/i'], check=True)
                if os.path.isdir(t + '/i/info/licenses'): shutil.copytree(t + '/i/info/licenses', f'{comp}/licences/{nom[:-6]}', dirs_exist_ok=True)
