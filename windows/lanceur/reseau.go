//go:build windows

// Accès depuis le réseau local, choisi par l'administrateur dans « Sécurité ».
package main

import (
	"crypto/ecdsa"
	"crypto/elliptic"
	"crypto/rand"
	"crypto/tls"
	"crypto/x509"
	"crypto/x509/pkix"
	"encoding/json"
	"encoding/pem"
	"fmt"
	"math/big"
	"net"
	"os"
	"path/filepath"
	"strconv"
	"strings"
	"time"
)

type etatReseau struct {
	Actif    bool     `json:"actif"`
	Chiffre  bool     `json:"chiffre"`
	Adresses []string `json:"adresses"`
	Erreur   string   `json:"erreur"`
}

func (e etatReseau) ecrire() {
	b, _ := json.Marshal(e)
	t := chemin("maj", "reseau-etat.json.tmp")
	if os.WriteFile(t, b, 0o600) == nil {
		_ = os.Rename(t, chemin("maj", "reseau-etat.json"))
	}
}

type choixReseau struct {
	Actif   bool `json:"actif"`
	Chiffre bool `json:"chiffre"`
}

func reseauVoulu() choixReseau {
	v := choixReseau{Chiffre: true} // chiffré, sauf si l'administrateur l'a coupé
	b, err := os.ReadFile(chemin("maj", "reseau.json"))
	if err != nil || json.Unmarshal(b, &v) != nil {
		return choixReseau{Chiffre: true}
	}
	return v
}

// Adresses IPv4 privées de l'ordinateur ; celle qui sert à sortir sur le réseau en premier.
func adressesLocales() []string {
	premiere := ""
	if c, err := net.Dial("udp4", "192.0.2.1:9"); err == nil { // n'envoie rien, demande juste la route
		premiere = c.LocalAddr().(*net.UDPAddr).IP.String()
		c.Close()
	}
	var l []string
	addrs, _ := net.InterfaceAddrs()
	for _, a := range addrs {
		n, ok := a.(*net.IPNet)
		if !ok || n.IP.To4() == nil || !n.IP.IsPrivate() {
			continue
		}
		if ip := n.IP.String(); ip == premiere {
			l = append([]string{ip}, l...)
		} else {
			l = append(l, ip)
		}
	}
	return l
}

// Certificat créé par cet ordinateur, valable pour toutes ses adresses.
func certificat(ips []string) (cert, cle string, err error) {
	cert, cle = chemin("maj", "certificat.pem"), chemin("maj", "certificat-cle.pem")
	if p, e := tls.LoadX509KeyPair(cert, cle); e == nil {
		if c, e := x509.ParseCertificate(p.Certificate[0]); e == nil && time.Until(c.NotAfter) > 30*24*time.Hour {
			bon := true
			for _, ip := range ips {
				bon = bon && c.VerifyHostname(ip) == nil
			}
			if bon {
				return cert, cle, nil
			}
		}
	}
	k, err := ecdsa.GenerateKey(elliptic.P256(), rand.Reader)
	if err != nil {
		return
	}
	num, err := rand.Int(rand.Reader, new(big.Int).Lsh(big.NewInt(1), 120))
	if err != nil {
		return
	}
	m := &x509.Certificate{SerialNumber: num, Subject: pkix.Name{CommonName: nom}, NotBefore: time.Now().Add(-24 * time.Hour), NotAfter: time.Now().Add(800 * 24 * time.Hour),
		KeyUsage: x509.KeyUsageDigitalSignature, ExtKeyUsage: []x509.ExtKeyUsage{x509.ExtKeyUsageServerAuth}, BasicConstraintsValid: true}
	for _, ip := range ips {
		m.IPAddresses = append(m.IPAddresses, net.ParseIP(ip))
	}
	d, err := x509.CreateCertificate(rand.Reader, m, m, &k.PublicKey, k)
	if err != nil {
		return
	}
	kb, err := x509.MarshalPKCS8PrivateKey(k)
	if err != nil {
		return
	}
	if err = os.WriteFile(cle, pem.EncodeToMemory(&pem.Block{Type: "PRIVATE KEY", Bytes: kb}), 0o600); err != nil {
		return
	}
	err = os.WriteFile(cert, pem.EncodeToMemory(&pem.Block{Type: "CERTIFICATE", Bytes: d}), 0o600)
	return
}

func portReseau(ips []string) (int, error) {
	for p := 8443; p < 8543; p++ {
		libre := true
		for _, ip := range ips {
			l, e := net.Listen("tcp4", net.JoinHostPort(ip, strconv.Itoa(p)))
			if e != nil {
				libre = false
				break
			}
			l.Close()
		}
		if libre {
			return p, nil
		}
	}
	return 0, fmt.Errorf("aucun port libre")
}

// Écrit la configuration du serveur web. CENTRE_ZONE dit au logiciel d'où vient chaque visite.
func ecrireCaddyfile(port int, ips []string, chiffre bool) ([]string, error) {
	racineSite := filepath.ToSlash(filepath.Join(prog, "app", "public"))
	s := fmt.Sprintf("{\n\tadmin off\n\tauto_https off\n\tpersist_config off\n\tstorage file_system %q\n\tfrankenphp\n}\n", filepath.ToSlash(chemin("journaux", "caddy")))
	s += fmt.Sprintf("http://localhost:%d, http://127.0.0.1:%d {\n\tbind 127.0.0.1 ::1\n\troot * %q\n\tphp_server {\n\t\tenv CENTRE_ZONE local\n\t}\n}\n", port, port, racineSite)
	var urls []string
	if len(ips) > 0 {
		p, err := portReseau(ips)
		if err != nil {
			return nil, err
		}
		schema, tls := "http", ""
		if chiffre {
			cert, cle, err := certificat(ips)
			if err != nil {
				return nil, err
			}
			schema, tls = "https", fmt.Sprintf("\ttls %q %q\n", filepath.ToSlash(cert), filepath.ToSlash(cle))
		}
		for _, ip := range ips {
			urls = append(urls, fmt.Sprintf("%s://%s:%d", schema, ip, p))
		}
		s += fmt.Sprintf("%s {\n\tbind %s\n%s\troot * %q\n\tphp_server {\n\t\tenv CENTRE_ZONE reseau\n\t}\n}\n", strings.Join(urls, ", "), strings.Join(ips, " "), tls, racineSite)
	}
	return urls, os.WriteFile(chemin("journaux", "Caddyfile"), []byte(s), 0o600)
}
