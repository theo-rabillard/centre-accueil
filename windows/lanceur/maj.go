//go:build windows

// Mises à jour : cherche la dernière version sur GitHub, la télécharge, vérifie son empreinte et l'installe.
package main

import (
	"crypto/sha256"
	"encoding/hex"
	"encoding/json"
	"errors"
	"fmt"
	"io"
	"log"
	"net/http"
	"os"
	"os/exec"
	"path/filepath"
	"regexp"
	"strings"
	"time"
)

const installateur = "CentreAccueil-Installation.exe"

type etatMaj struct {
	Version string `json:"version"`
	Erreur  string `json:"erreur"`
	Phase   string `json:"phase"` // "", telechargement, installation
	Quand   int64  `json:"quand"`
}

func (e etatMaj) ecrire() {
	b, _ := json.Marshal(e)
	t := chemin("maj", "etat.json.tmp")
	if os.WriteFile(t, b, 0o600) == nil {
		_ = os.Rename(t, chemin("maj", "etat.json"))
	}
}

// Adresse des fichiers de la dernière version publiée (modifiable pour les tests).
func adresseMaj() string {
	if u := os.Getenv("CENTRE_ACCUEIL_MAJ"); u != "" {
		return u
	}
	b, _ := os.ReadFile(filepath.Join(prog, "app", "DEPOT"))
	return "https://github.com/" + strings.TrimSpace(string(b)) + "/releases/latest/download"
}

func surveillerMaj(version string) {
	e := etatMaj{}
	_ = os.Remove(chemin("maj", "installer"))
	_ = os.Remove(chemin("maj", installateur))
	verifier := func() {
		v, err := lireTexte("VERSION")
		v = strings.TrimSpace(v)
		if err == nil && !regexp.MustCompile(`^\d+\.\d+\.\d+$`).MatchString(v) {
			err = errors.New("numéro de version inattendu")
		}
		e.Quand, e.Erreur = time.Now().UnixNano()/1e9, ""
		if err != nil {
			log.Print("Verification des mises a jour : ", err)
			e.Erreur = "Impossible de vérifier les mises à jour. Vérifie ta connexion Internet."
		} else {
			e.Version = v
		}
	}
	verifier()
	if b, err := os.ReadFile(chemin("maj", "echec.txt")); err == nil { // laissé par l'installateur
		_ = os.Remove(chemin("maj", "echec.txt"))
		log.Print("Mise a jour ratee : ", strings.TrimSpace(string(b)))
		e.Erreur = "La dernière mise à jour a échoué. La version d'avant et tes données ont été remises en place."
	}
	e.ecrire()
	prochaine := time.Now().Add(6 * time.Hour)
	for range time.Tick(500 * time.Millisecond) {
		if os.Remove(chemin("maj", "verifier")) == nil || time.Now().After(prochaine) {
			verifier()
			e.ecrire()
			prochaine = time.Now().Add(6 * time.Hour)
		}
		if os.Remove(chemin("maj", "installer")) == nil && e.Version != "" && comparer(e.Version, version) > 0 {
			e.Phase, e.Erreur = "telechargement", ""
			e.ecrire()
			err := installer(func() { e.Phase = "installation"; e.ecrire() })
			if err != nil {
				log.Print("Mise a jour : ", err)
				e.Phase, e.Erreur = "", "La mise à jour n'a pas pu être installée ("+err.Error()+"). Rien n'a été modifié."
				e.ecrire()
			}
		}
	}
}

// L'installateur arrête ce lanceur, sauvegarde, remplace les fichiers puis relance le logiciel.
func installer(pret func()) error {
	sommes, err := lireTexte("SHA256SUMS")
	if err != nil {
		return err
	}
	attendue := ""
	for _, l := range strings.Split(sommes, "\n") {
		if c := strings.Fields(l); len(c) == 2 && strings.TrimPrefix(c[1], "*") == installateur {
			attendue = strings.ToLower(c[0])
		}
	}
	if len(attendue) != 64 {
		return errors.New("empreinte absente")
	}
	p := chemin("maj", installateur)
	r, err := (&http.Client{Timeout: 30 * time.Minute}).Get(adresseMaj() + "/" + installateur)
	if err != nil {
		return errors.New("téléchargement interrompu")
	}
	defer r.Body.Close()
	if r.StatusCode != 200 {
		return fmt.Errorf("téléchargement refusé, code %d", r.StatusCode)
	}
	f, err := os.OpenFile(p, os.O_CREATE|os.O_TRUNC|os.O_WRONLY, 0o700)
	if err != nil {
		return err
	}
	h := sha256.New()
	_, err = io.Copy(io.MultiWriter(f, h), io.LimitReader(r.Body, 500<<20))
	if e := f.Close(); err == nil {
		err = e
	}
	if err != nil {
		return errors.New("téléchargement interrompu")
	}
	if hex.EncodeToString(h.Sum(nil)) != attendue {
		_ = os.Remove(p)
		return errors.New("le fichier téléchargé est abîmé")
	}
	pret()
	time.Sleep(2 * time.Second) // laisse s'afficher la page « Mise à jour en cours »
	c := exec.Command(p, "/S", "/MAJ")
	c.Dir = chemin("maj")
	if err := c.Start(); err != nil {
		return err
	}
	if err := c.Wait(); err != nil { // normalement, ce lanceur est arrêté avant
		return errors.New("l'installateur s'est arrêté")
	}
	return nil
}

func lireTexte(nom string) (string, error) {
	r, err := (&http.Client{Timeout: 15 * time.Second}).Get(adresseMaj() + "/" + nom)
	if err != nil {
		return "", err
	}
	defer r.Body.Close()
	if r.StatusCode != 200 {
		return "", fmt.Errorf("code %d", r.StatusCode)
	}
	b, err := io.ReadAll(io.LimitReader(r.Body, 1<<20))
	return string(b), err
}
