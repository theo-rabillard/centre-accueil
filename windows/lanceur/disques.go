//go:build windows

// Sauvegardes automatiques, et liste des endroits où les copier (clés USB, OneDrive, Google Drive).
package main

import (
	"encoding/json"
	"log"
	"os"
	"strings"
	"syscall"
	"time"
	"unsafe"
)

var (
	getDriveType = k32.NewProc("GetDriveTypeW")
	getVolume    = k32.NewProc("GetVolumeInformationW")
	setErrorMode = k32.NewProc("SetErrorMode")
)

type disque struct {
	Chemin string `json:"chemin"`
	Nom    string `json:"nom"`
}

func lister() []disque {
	l := []disque{}
	for _, v := range []string{"OneDrive", "OneDriveConsumer", "OneDriveCommercial"} {
		d := os.Getenv(v)
		if i, e := os.Stat(d); d == "" || e != nil || !i.IsDir() || (len(l) > 0 && l[len(l)-1].Chemin == d) {
			continue
		}
		l = append(l, disque{d, "OneDrive (" + d + ")"})
	}
	for c := 'D'; c <= 'Z'; c++ {
		r := string(c) + `:\`
		t, _, _ := getDriveType.Call(u16(r))
		if t != 2 && t != 3 && t != 4 { // clé USB, disque, réseau
			continue
		}
		var b [261]uint16
		if ok, _, _ := getVolume.Call(u16(r), uintptr(unsafe.Pointer(&b[0])), uintptr(len(b)), 0, 0, 0, 0, 0); ok == 0 {
			continue
		}
		nom := syscall.UTF16ToString(b[:])
		// Google Drive pour ordinateur crée un disque dont la racine n'est pas modifiable.
		if strings.HasPrefix(nom, "Google Drive") {
			trouve := false
			for _, s := range []string{"Mon Drive", "My Drive"} {
				if i, e := os.Stat(r + s); e == nil && i.IsDir() {
					l, trouve = append(l, disque{r + s, "Google Drive (" + r + s + ")"}), true
					break
				}
			}
			if trouve {
				continue
			}
		}
		genre := map[uintptr]string{2: "Clé USB", 3: "Disque", 4: "Disque réseau"}[t]
		if nom != "" {
			genre += " « " + nom + " »"
		}
		l = append(l, disque{r, genre + " (" + r + ")"})
	}
	return l
}

func surveillerDisques() {
	setErrorMode.Call(1) // pas de fenêtre Windows si un lecteur est vide
	avant := ""
	for {
		if b, e := json.Marshal(lister()); e == nil && string(b) != avant {
			t := chemin("maj", "disques.json.tmp")
			if os.WriteFile(t, b, 0o600) == nil && os.Rename(t, chemin("maj", "disques.json")) == nil {
				avant = string(b)
			}
		}
		time.Sleep(5 * time.Second)
	}
}

// Le script PHP décide lui-même s'il est temps (une fois par jour).
func sauvegardesAuto(env []string) {
	time.Sleep(time.Minute)
	for {
		if err := attendre(php(env, "sauvegarde.php"), "sauvegardes.log", 2*time.Hour); err != nil {
			log.Print("Sauvegarde automatique : ", err)
		}
		time.Sleep(time.Hour)
	}
}
