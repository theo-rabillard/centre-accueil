//go:build windows

// Lanceur Windows : démarre la base et le site, ouvre le navigateur, arrête tout proprement.
//
//	(sans option) démarre et ouvre le navigateur    --arreter  arrête
//	--preparer    prépare ou met à jour la base (utilisé par l'installateur)
package main

import (
	"crypto/rand"
	"encoding/base64"
	"encoding/hex"
	"encoding/json"
	"errors"
	"fmt"
	"io"
	"log"
	"net"
	"net/http"
	"os"
	"os/exec"
	"path/filepath"
	"strconv"
	"strings"
	"syscall"
	"time"
	"unsafe"
)

const nom = "Centre d'accueil"

var (
	k32          = syscall.NewLazyDLL("kernel32.dll")
	createMutex  = k32.NewProc("CreateMutexW")
	createEvent  = k32.NewProc("CreateEventW")
	openEvent    = k32.NewProc("OpenEventW")
	setEvent     = k32.NewProc("SetEvent")
	createJob    = k32.NewProc("CreateJobObjectW")
	setJobInfo   = k32.NewProc("SetInformationJobObject")
	assignJob    = k32.NewProc("AssignProcessToJobObject")
	openProcess  = k32.NewProc("OpenProcess")
	messageBox   = syscall.NewLazyDLL("user32.dll").NewProc("MessageBoxW")
	shellExecute = syscall.NewLazyDLL("shell32.dll").NewProc("ShellExecuteW")
	racine, prog string // racine = données, prog = dossier du programme
	job          uintptr
	cfg          config
)

type config struct {
	DBPass  string `json:"db_pass"`
	DBRoot  string `json:"db_root"`
	AppKey  string `json:"app_key"`
	Version string `json:"version"` // version des tables ; vide = base pas encore prête
	Port    int    `json:"port"`
}

func u16(s string) uintptr      { p, _ := syscall.UTF16PtrFromString(s); return uintptr(unsafe.Pointer(p)) }
func chemin(p ...string) string { return filepath.Join(append([]string{racine}, p...)...) }

func ouvrir(url string) { shellExecute.Call(0, u16("open"), u16(url), 0, 0, 1) }
func alerte(m string)   { messageBox.Call(0, u16(m), u16(nom), 0x10|0x10000) }

// Fenêtre Oui / Non, « Non » par défaut.
func confirme(m string) bool {
	r, _, _ := messageBox.Call(0, u16(m), u16(nom), 0x4|0x30|0x100|0x10000)
	return r == 6
}

func main() {
	exe, err := os.Executable()
	if err != nil {
		return
	}
	prog = filepath.Dir(exe)
	racine = filepath.Dir(prog)
	mode := ""
	if len(os.Args) > 1 {
		mode = os.Args[1]
	}
	if mode == "--arreter" {
		arreter()
		return
	}
	if mode == "--ouvrir-admin" { // lu par le logiciel à la prochaine page ouverte
		if err := os.WriteFile(chemin("maj", "ouvrir-admin"), []byte("1"), 0o600); err != nil {
			alerte("La zone admin n'a pas pu être rouverte.\n\n" + err.Error())
			return
		}
		mode = ""
	}
	if mode == "--secours-admin" {
		if !confirme("Remettre à zéro l'accès des administrateurs système ?\n\nIls devront refaire leur double vérification et leur appareil, sur cet ordinateur. Leurs mots de passe ne changent pas.") {
			return
		}
		if err := os.WriteFile(chemin("maj", "secours-admin"), []byte("1"), 0o600); err != nil {
			alerte("L'accès de secours n'a pas marché.\n\n" + err.Error())
			return
		}
		mode = ""
	}
	_ = os.MkdirAll(chemin("journaux", "sessions"), 0o700)
	_ = os.MkdirAll(chemin("maj"), 0o700)
	_ = os.MkdirAll(chemin("sauvegardes"), 0o700)
	if f, e := journal("lanceur.log"); e == nil {
		log.SetOutput(f)
	}
	if !verrou() {
		if mode == "" { // déjà lancé : on ouvre juste la page
			if b, e := os.ReadFile(chemin("journaux", "adresse.txt")); e == nil {
				ouvrir(string(b))
			}
			return
		}
		os.Exit(2)
	}
	if err := lancer(mode); err != nil {
		log.Print("ERREUR : ", err)
		if mode != "--preparer" { // l'installateur affiche son propre message
			alerte("Le logiciel n'a pas pu démarrer.\n\n" + err.Error() + "\n\nDétails dans le dossier :\n" + chemin("journaux"))
		}
		os.Exit(1)
	}
}

// Un seul lancement à la fois. Le verrou disparaît tout seul à la fin du programme.
func verrou() bool {
	h, _, e := createMutex.Call(0, 0, u16(`Local\CentreAccueilVerrou`))
	return h != 0 && !errors.Is(e, syscall.ERROR_ALREADY_EXISTS)
}
func arreter() {
	for i := 0; i < 120; i++ {
		h, _, _ := openEvent.Call(0x0002, 0, u16(`Local\CentreAccueilArret`))
		if h == 0 {
			return
		}
		setEvent.Call(h)
		syscall.CloseHandle(syscall.Handle(h))
		time.Sleep(500 * time.Millisecond)
	}
	os.Exit(1)
}

func lancer(mode string) error {
	arret, _, _ := createEvent.Call(0, 1, 0, u16(`Local\CentreAccueilArret`))
	if arret == 0 {
		return errors.New("Windows a refusé de créer le signal d'arrêt.")
	}
	preparerJob()
	v, err := os.ReadFile(filepath.Join(prog, "app", "VERSION"))
	if err != nil {
		return errors.New("Des fichiers du logiciel manquent. Relance l'installateur.")
	}
	version := strings.TrimSpace(string(v))
	if err := lireConfig(); err != nil {
		return err
	}
	if cfg.Version != "" && comparer(cfg.Version, version) > 0 {
		return fmt.Errorf("Tes données viennent de la version %s, plus récente que %s. Installe la version la plus récente.", cfg.Version, version)
	}
	sauvegarde := ""
	if cfg.Version != "" && cfg.Version != version {
		d := chemin("sauvegardes", time.Now().Format("2006-01-02_15-04-05")+"_v"+cfg.Version)
		log.Print("Sauvegarde dans ", d)
		if err := copier(chemin("donnees"), d+"_en-cours"); err != nil {
			os.RemoveAll(d + "_en-cours")
			return fmt.Errorf("La sauvegarde a échoué, rien n'a été modifié : %w", err)
		}
		if err := os.Rename(d+"_en-cours", d); err != nil {
			return err
		}
		sauvegarde = d
	}

	// Base de données
	if cfg.Version == "" {
		_ = os.RemoveAll(chemin("donnees")) // reste d'une première installation interrompue
		if err := os.MkdirAll(chemin("donnees"), 0o700); err != nil {
			return err
		}
		init := mysqld("--initialize-insecure")
		debut := tailleJournal()
		fin, err := demarrer(init, "mysql.log")
		if err == nil {
			err = finBaseOuFermee(init, fin, debut, 5*time.Minute)
		}
		if err != nil {
			return fmt.Errorf("La base de données n'a pas pu être créée : %w", err)
		}
	}
	pdb, err := portLibre(33070)
	if err != nil {
		return err
	}
	env := append(os.Environ(), "DB_HOST=127.0.0.1", "DB_PORT="+strconv.Itoa(pdb), "DB_NAME=centre", "DB_USER=centre",
		"DB_PASS="+cfg.DBPass, "APP_KEY="+cfg.AppKey, "TZ=Europe/Paris", "DB_CA="+chemin("donnees", "ca.pem"), "PHPRC="+chemin("journaux"), "CENTRE_MAJ="+chemin("maj"), "CENTRE_SAUVEGARDES="+chemin("sauvegardes"))
	envRoot := append(append([]string{}, env...), "DB_ROOT="+cfg.DBRoot)
	if err := ecrirePHPIni(); err != nil {
		return err
	}
	base := mysqld("--port="+strconv.Itoa(pdb), "--bind-address=127.0.0.1")
	finBase, err := demarrer(base, "mysql.log")
	if err != nil {
		return fmt.Errorf("La base de données ne démarre pas : %w", err)
	}
	tablesOK := false
	defer func() {
		if tablesOK || sauvegarde == "" {
			return
		}
		// Mise à jour ratée : on remet les données d'avant.
		rate := sauvegarde + "_echec"
		if e := os.Rename(chemin("donnees"), rate); e != nil {
			log.Print("Retour arriere impossible : ", e)
			return
		}
		if e := copier(sauvegarde, chemin("donnees")); e != nil {
			log.Print("Retour arriere incomplet : ", e)
			return
		}
		log.Print("Donnees d'avant la mise a jour remises en place")
	}()
	defer func() {
		debut := tailleJournal()
		_ = attendre(php(envRoot, "preparer-windows.php", "arret"), "php.log", 20*time.Second)
		if e := finBaseOuFermee(base, finBase, debut, 60*time.Second); e != nil {
			log.Print("Arret de la base : ", e)
		}
	}()
	if err := attendre(php(envRoot, "preparer-windows.php"), "php.log", 3*time.Minute); err != nil {
		return fmt.Errorf("La base de données ne répond pas : %w", err)
	}
	if err := attendre(php(env, "migrer.php"), "php.log", 5*time.Minute); err != nil {
		return fmt.Errorf("Les tables n'ont pas pu être mises à jour. Les données d'avant sont conservées. (%w)", err)
	}
	cfg.Version = version
	if err := ecrireConfig(); err != nil {
		return err
	}
	tablesOK = true
	if mode == "--preparer" {
		return nil
	}

	// Site
	port, err := portLibre(cfg.Port)
	if err != nil {
		return err
	}
	var site *exec.Cmd
	var finSite chan error
	var ipsActuelles []string
	fermerSite := func() {
		if site != nil {
			site.Process.Kill()
			<-finSite
			site = nil
		}
	}
	defer fermerSite()
	// (Re)démarre le site. S'il ne marche pas sur le réseau, il reste au moins sur cet ordinateur.
	demarrerSite := func(v choixReseau) error {
		fermerSite()
		var ips []string
		etat := etatReseau{Adresses: []string{}, Chiffre: v.Chiffre}
		if v.Actif {
			if ips = adressesLocales(); len(ips) == 0 {
				etat.Erreur = "Cet ordinateur n'est relié à aucun réseau local pour le moment."
			}
		}
		ipsActuelles = ips
		for {
			urls, err := ecrireCaddyfile(port, ips, v.Chiffre)
			if err == nil {
				site = exec.Command(filepath.Join(prog, "php", "frankenphp.exe"), "run", "--adapter", "caddyfile", "--config", chemin("journaux", "Caddyfile"))
				site.Env = env
				if finSite, err = demarrer(site, "site.log"); err != nil {
					site = nil
				} else if err = sitePret(port); err == nil {
					etat.Actif = v.Actif && etat.Erreur == ""
					etat.Adresses = append(etat.Adresses, urls...)
					etat.ecrire()
					return nil
				}
				fermerSite()
			}
			if len(ips) == 0 {
				return fmt.Errorf("Le site ne démarre pas : %w", err)
			}
			log.Print("Reseau local : ", err)
			etat.Erreur = "Le logiciel n'a pas pu s'ouvrir sur le réseau local. Il reste ouvert sur cet ordinateur."
			ips = nil
		}
	}
	reseau := reseauVoulu()
	if err := demarrerSite(reseau); err != nil {
		return err
	}
	url := fmt.Sprintf("http://localhost:%d/", port)
	_ = os.WriteFile(chemin("journaux", "adresse.txt"), []byte(url), 0o600)
	log.Print("Pret : ", url)
	if mode != "--apres-maj" {
		ouvrir(url)
	}
	go surveillerMaj(version)
	go surveillerDisques()
	go sauvegardesAuto(env)

	stop := make(chan struct{})
	go func() { syscall.WaitForSingleObject(syscall.Handle(arret), syscall.INFINITE); close(stop) }()
	tour := time.NewTicker(time.Second)
	defer tour.Stop()
	for n := 1; ; n++ {
		select {
		case <-stop:
			log.Print("Arret demande")
			return nil
		case <-finSite:
			site = nil
			return errors.New("Le site s'est arrêté. Relance le logiciel.")
		case <-finBase:
			return errors.New("La base de données s'est arrêtée. Relance le logiciel.")
		case <-tour.C:
			v := reseauVoulu()
			// L'adresse de l'ordinateur peut changer (autre Wi-Fi, box redémarrée).
			if v != reseau || (v.Actif && n%30 == 0 && strings.Join(adressesLocales(), " ") != strings.Join(ipsActuelles, " ")) {
				time.Sleep(1500 * time.Millisecond) // laisse finir la page qui a demandé le changement
				reseau = v
				log.Printf("Reseau local : %+v", v)
				if err := demarrerSite(v); err != nil {
					return err
				}
			}
		}
	}
}

func sitePret(port int) error {
	c := &http.Client{Timeout: 5 * time.Second, Transport: &http.Transport{Proxy: nil, DisableKeepAlives: true}}
	for i := 0; i < 60; i++ {
		if r, e := c.Get(fmt.Sprintf("http://127.0.0.1:%d/", port)); e == nil {
			r.Body.Close()
			if r.StatusCode == 200 {
				return nil
			}
		}
		time.Sleep(500 * time.Millisecond)
	}
	return errors.New("le site ne répond pas")
}

func mysqld(args ...string) *exec.Cmd {
	m := filepath.Join(prog, "mysql")
	a := []string{"--no-defaults", "--basedir=" + m, "--datadir=" + chemin("donnees"), "--lc-messages-dir=" + filepath.Join(m, "share", "mysql"),
		"--character-sets-dir=" + filepath.Join(m, "share", "mysql", "charsets"), "--console", "--log-error-verbosity=3", "--mysqlx=OFF", "--disable-log-bin", "--performance-schema=OFF", "--innodb-use-native-aio=OFF",
		"--innodb-buffer-pool-size=64M", "--innodb-redo-log-capacity=32M", "--max-connections=60", "--character-set-server=utf8mb4", "--secure-file-priv=NULL", "--local-infile=OFF"}
	return exec.Command(filepath.Join(m, "bin", "mysqld.exe"), append(a, args...)...)
}

func tailleJournal() int64 {
	if i, e := os.Stat(chemin("journaux", "mysql.log")); e == nil && i.Size() <= 5<<20 {
		return i.Size()
	}
	return 0
}

// Attend la fin de la base. Si elle a tout écrit sur le disque (« Shutdown completed »)
// mais que le programme reste ouvert, on le ferme : il n'y a plus rien à perdre.
func finBaseOuFermee(c *exec.Cmd, fin chan error, debut int64, max time.Duration) error {
	limite, ecrit := time.Now().Add(max), 0
	for {
		select {
		case e := <-fin:
			return e
		case <-time.After(time.Second):
		}
		if b, e := os.ReadFile(chemin("journaux", "mysql.log")); e == nil && int64(len(b)) >= debut && strings.Contains(string(b[debut:]), "Shutdown completed; log sequence number") {
			ecrit++
		}
		if ecrit >= 10 {
			c.Process.Kill()
			<-fin
			return nil
		}
		if time.Now().After(limite) {
			c.Process.Kill()
			<-fin
			return errors.New("délai dépassé")
		}
	}
}
func php(env []string, script string, args ...string) *exec.Cmd {
	c := exec.Command(filepath.Join(prog, "php", "php.exe"), append([]string{"-c", chemin("journaux", "php.ini"), filepath.Join(prog, "app", "bin", script)}, args...)...)
	c.Env = env
	return c
}
func ecrirePHPIni() error {
	s := func(p string) string { return `"` + filepath.ToSlash(p) + `"` }
	return os.WriteFile(chemin("journaux", "php.ini"), []byte("extension_dir="+s(filepath.Join(prog, "php", "ext"))+
		"\nextension=mbstring\nextension=openssl\nextension=pdo_mysql\ndisplay_errors=Off\nlog_errors=On\nerror_log="+s(chemin("journaux", "php.log"))+
		"\nexpose_php=Off\nupload_max_filesize=512M\npost_max_size=520M\nsession.save_path="+s(chemin("journaux", "sessions"))+"\n"), 0o600)
}

func journal(n string) (*os.File, error) {
	p := chemin("journaux", n)
	if i, e := os.Stat(p); e == nil && i.Size() > 5<<20 {
		_ = os.Remove(p + ".ancien")
		_ = os.Rename(p, p+".ancien")
	}
	return os.OpenFile(p, os.O_CREATE|os.O_APPEND|os.O_WRONLY, 0o600)
}
func demarrer(c *exec.Cmd, n string) (chan error, error) {
	f, err := journal(n)
	if err != nil {
		return nil, err
	}
	c.Stdout, c.Stderr, c.Dir = f, f, prog
	c.SysProcAttr = &syscall.SysProcAttr{HideWindow: true, CreationFlags: 0x08000000}
	if err := c.Start(); err != nil {
		f.Close()
		return nil, err
	}
	if h, _, _ := openProcess.Call(0x0101, 0, uintptr(c.Process.Pid)); h != 0 {
		assignJob.Call(job, h)
		syscall.CloseHandle(syscall.Handle(h))
	}
	fin := make(chan error, 1)
	go func() { fin <- c.Wait(); close(fin); f.Close() }()
	return fin, nil
}
func attendre(c *exec.Cmd, n string, max time.Duration) error {
	fin, err := demarrer(c, n)
	if err != nil {
		return err
	}
	select {
	case e := <-fin:
		return e
	case <-time.After(max):
		c.Process.Kill()
		return errors.New("délai dépassé")
	}
}

// Si le lanceur est tué, Windows ferme aussi la base et le site.
func preparerJob() {
	job, _, _ = createJob.Call(0, 0)
	var info [144]byte // JOBOBJECT_EXTENDED_LIMIT_INFORMATION (64 bits)
	*(*uint32)(unsafe.Pointer(&info[16])) = 0x2000
	setJobInfo.Call(job, 9, uintptr(unsafe.Pointer(&info[0])), uintptr(len(info)))
}

func portLibre(debut int) (int, error) {
	for p := debut; p < debut+200; p++ {
		if l, e := net.Listen("tcp4", "127.0.0.1:"+strconv.Itoa(p)); e == nil {
			l.Close()
			return p, nil
		}
	}
	return 0, errors.New("Aucun port libre trouvé.")
}

func lireConfig() error {
	b, err := os.ReadFile(chemin("config.json"))
	if err == nil {
		if json.Unmarshal(b, &cfg) != nil || cfg.AppKey == "" {
			return errors.New("Le fichier config.json est abîmé.")
		}
		return nil
	}
	if !os.IsNotExist(err) {
		return err
	}
	if _, e := os.Stat(chemin("donnees")); e == nil {
		return errors.New("Des données existent mais le fichier config.json a disparu. Remets-le avant de continuer.")
	}
	h := func() string { b := make([]byte, 24); must(rand.Read(b)); return hex.EncodeToString(b) }
	k := make([]byte, 32)
	must(rand.Read(k))
	cfg = config{DBPass: h(), DBRoot: h(), AppKey: base64.StdEncoding.EncodeToString(k), Port: 8080}
	return ecrireConfig()
}
func must(_ int, e error) {
	if e != nil {
		panic(e)
	}
}
func ecrireConfig() error {
	b, _ := json.MarshalIndent(cfg, "", "  ")
	t := chemin("config.json.tmp")
	if err := os.WriteFile(t, b, 0o600); err != nil {
		return err
	}
	return os.Rename(t, chemin("config.json"))
}
func comparer(a, b string) int {
	x, y := strings.Split(a, "."), strings.Split(b, ".")
	for i := 0; i < len(x) || i < len(y); i++ {
		m, n := 0, 0
		if i < len(x) {
			m, _ = strconv.Atoi(x[i])
		}
		if i < len(y) {
			n, _ = strconv.Atoi(y[i])
		}
		if m != n {
			return m - n
		}
	}
	return 0
}
func copier(de, vers string) error {
	return filepath.Walk(de, func(p string, i os.FileInfo, err error) error {
		if err != nil {
			return err
		}
		r, _ := filepath.Rel(de, p)
		c := filepath.Join(vers, r)
		if i.IsDir() {
			return os.MkdirAll(c, 0o700)
		}
		s, err := os.Open(p)
		if err != nil {
			return err
		}
		defer s.Close()
		d, err := os.Create(c)
		if err != nil {
			return err
		}
		if _, err = io.Copy(d, s); err != nil {
			d.Close()
			return err
		}
		return d.Close()
	})
}
