import pefile,os,sys,shutil
def ferme(roots,dirs):
    idx={}
    for d in dirs:
        for f in os.listdir(d): idx.setdefault(f.lower(),os.path.join(d,f))
    vu={};todo=list(roots);ext=set()
    while todo:
        p=todo.pop()
        if p in vu: continue
        vu[p]=1; pe=pefile.PE(p,fast_load=True); pe.parse_data_directories(directories=[1,13])
        for a in ('DIRECTORY_ENTRY_IMPORT','DIRECTORY_ENTRY_DELAY_IMPORT'):
            for i in getattr(pe,a,[]):
                n=i.dll.decode().lower()
                if n.startswith('api-ms') or n=='ucrtbase.dll': continue
                if n in idx: todo.append(idx[n])
                else: ext.add(n)
    return list(vu),ext
if __name__=='__main__':
    L='my/Library/bin'
    a,e=ferme([L+'/mysqld.exe'],[L,'my']); print('MYSQL',[os.path.basename(x) for x in a],e)
    a,e=ferme(['fp/frankenphp.exe','fp/ext/php_pdo_mysql.dll','fp/ext/php_openssl.dll','fp/ext/php_mbstring.dll'],['fp','my']); print('PHP',[os.path.basename(x) for x in a],e)
