ALTER TABLE users ADD COLUMN totp TEXT NULL, ADD COLUMN totp_dernier BIGINT NOT NULL DEFAULT 0, ADD COLUMN totp_secours TEXT NULL;
ALTER TABLE stock_items ADD COLUMN conso DECIMAL(10,3) NOT NULL DEFAULT 0;
CREATE TABLE stock_lots (id INT AUTO_INCREMENT PRIMARY KEY, item_id INT NOT NULL, quantite INT NOT NULL, peremption DATE NULL, INDEX(peremption), FOREIGN KEY (item_id) REFERENCES stock_items(id));
INSERT INTO stock_lots (item_id, quantite) SELECT id, quantite FROM stock_items WHERE quantite > 0;
CREATE TABLE apports (id INT AUTO_INCREMENT PRIMARY KEY, person_id INT NOT NULL, note VARCHAR(500) NOT NULL DEFAULT '', user_id INT NOT NULL, le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (person_id) REFERENCES people(id), FOREIGN KEY (user_id) REFERENCES users(id));
CREATE TABLE apport_lignes (id INT AUTO_INCREMENT PRIMARY KEY, apport_id INT NOT NULL, nom VARCHAR(120) NOT NULL, quantite INT NOT NULL, unite VARCHAR(30) NOT NULL DEFAULT '',
  statut VARCHAR(20) NOT NULL DEFAULT 'attente', recu INT NULL, item_id INT NULL, motif VARCHAR(190) NOT NULL DEFAULT '', traite_par INT NULL, traite_le DATETIME NULL, INDEX(statut),
  FOREIGN KEY (apport_id) REFERENCES apports(id), FOREIGN KEY (item_id) REFERENCES stock_items(id), FOREIGN KEY (traite_par) REFERENCES users(id));
CREATE TABLE creneaux (id INT AUTO_INCREMENT PRIMARY KEY, person_id INT NOT NULL, poste_id INT NOT NULL, debut DATETIME NOT NULL, fin DATETIME NOT NULL, note VARCHAR(190) NOT NULL DEFAULT '', INDEX(debut), INDEX(person_id, debut),
  FOREIGN KEY (person_id) REFERENCES people(id), FOREIGN KEY (poste_id) REFERENCES postes(id));
CREATE TABLE medical_dossiers (person_id INT PRIMARY KEY, contenu_chiffre TEXT NOT NULL, user_id INT NOT NULL, le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (person_id) REFERENCES people(id), FOREIGN KEY (user_id) REFERENCES users(id));
CREATE TABLE constantes (id INT AUTO_INCREMENT PRIMARY KEY, person_id INT NOT NULL, contenu_chiffre TEXT NOT NULL, user_id INT NOT NULL, le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, INDEX(person_id, le), FOREIGN KEY (person_id) REFERENCES people(id), FOREIGN KEY (user_id) REFERENCES users(id));
CREATE TABLE traitements (id INT AUTO_INCREMENT PRIMARY KEY, person_id INT NOT NULL, contenu_chiffre TEXT NOT NULL, heures VARCHAR(120) NOT NULL DEFAULT '', debut DATE NOT NULL, fin DATE NULL, arrete TINYINT(1) NOT NULL DEFAULT 0, user_id INT NOT NULL,
  le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (person_id) REFERENCES people(id), FOREIGN KEY (user_id) REFERENCES users(id));
CREATE TABLE prises (id INT AUTO_INCREMENT PRIMARY KEY, traitement_id INT NOT NULL, prevu DATETIME NOT NULL, donne TINYINT(1) NOT NULL, user_id INT NOT NULL, le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, UNIQUE KEY prise_unique (traitement_id, prevu),
  FOREIGN KEY (traitement_id) REFERENCES traitements(id), FOREIGN KEY (user_id) REFERENCES users(id));
CREATE TABLE rendez_vous (id INT AUTO_INCREMENT PRIMARY KEY, person_id INT NOT NULL, quand DATETIME NOT NULL, contenu_chiffre TEXT NOT NULL, fait TINYINT(1) NOT NULL DEFAULT 0, user_id INT NOT NULL, INDEX(quand), FOREIGN KEY (person_id) REFERENCES people(id), FOREIGN KEY (user_id) REFERENCES users(id));
CREATE TABLE appels (id INT AUTO_INCREMENT PRIMARY KEY, motif VARCHAR(190) NOT NULL, user_id INT NOT NULL, le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, fini DATETIME NULL, FOREIGN KEY (user_id) REFERENCES users(id));
CREATE TABLE appel_personnes (appel_id INT NOT NULL, person_id INT NOT NULL, dehors TINYINT(1) NOT NULL DEFAULT 0, vu DATETIME NULL, user_id INT NULL, PRIMARY KEY (appel_id, person_id), FOREIGN KEY (appel_id) REFERENCES appels(id), FOREIGN KEY (person_id) REFERENCES people(id));
UPDATE roles SET droits = CONCAT(droits, ',planning.voir');
UPDATE roles SET droits = CONCAT(droits, ',planning.modifier') WHERE id = 1 OR nom = 'Chef de camp';
