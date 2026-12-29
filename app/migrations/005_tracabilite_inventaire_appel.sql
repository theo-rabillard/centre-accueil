ALTER TABLE stock_moves ADD COLUMN type VARCHAR(20) NOT NULL DEFAULT 'entree', ADD COLUMN tiers VARCHAR(190) NOT NULL DEFAULT '', ADD COLUMN person_id INT NULL, ADD COLUMN apres INT NULL, ADD INDEX moves_le (le), ADD INDEX moves_article (item_id, le), ADD CONSTRAINT moves_personne FOREIGN KEY (person_id) REFERENCES people(id);
UPDATE stock_moves SET type = IF(delta < 0, 'sortie', 'entree');
CREATE TABLE inventaires (id INT AUTO_INCREMENT PRIMARY KEY, nom VARCHAR(120) NOT NULL, categorie VARCHAR(60) NOT NULL DEFAULT '', user_id INT NOT NULL, le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, fini DATETIME NULL, annule TINYINT(1) NOT NULL DEFAULT 0, fini_par INT NULL,
  FOREIGN KEY (user_id) REFERENCES users(id), FOREIGN KEY (fini_par) REFERENCES users(id));
CREATE TABLE inventaire_lignes (inventaire_id INT NOT NULL, item_id INT NOT NULL, attendu INT NOT NULL, compte INT NULL, user_id INT NULL, le DATETIME NULL, PRIMARY KEY (inventaire_id, item_id),
  FOREIGN KEY (inventaire_id) REFERENCES inventaires(id), FOREIGN KEY (item_id) REFERENCES stock_items(id), FOREIGN KEY (user_id) REFERENCES users(id));
CREATE TABLE feuilles (id INT AUTO_INCREMENT PRIMARY KEY, titre VARCHAR(190) NOT NULL, quand DATETIME NOT NULL, user_id INT NOT NULL, le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, validee DATETIME NULL, INDEX(quand), FOREIGN KEY (user_id) REFERENCES users(id));
CREATE TABLE feuille_lignes (feuille_id INT NOT NULL, person_id INT NOT NULL, etat VARCHAR(10) NOT NULL DEFAULT 'present', minutes INT NOT NULL DEFAULT 0, motif VARCHAR(190) NOT NULL DEFAULT '', PRIMARY KEY (feuille_id, person_id), INDEX(person_id, etat),
  FOREIGN KEY (feuille_id) REFERENCES feuilles(id), FOREIGN KEY (person_id) REFERENCES people(id));
UPDATE roles SET droits = CONCAT(droits, ',appel') WHERE FIND_IN_SET('entrees', droits) > 0 OR FIND_IN_SET('planning.modifier', droits) > 0;
CREATE TABLE plans (id INT AUTO_INCREMENT PRIMARY KEY, nom VARCHAR(80) NOT NULL UNIQUE, consigne VARCHAR(1000) NOT NULL DEFAULT '', lieu VARCHAR(190) NOT NULL DEFAULT '');
INSERT INTO plans (nom, consigne) VALUES
 ('Évacuation', 'Sortez dans le calme et allez au point de rassemblement. Ne revenez pas en arrière. Aidez les personnes qui ont du mal à se déplacer.'),
 ('Incendie', 'Prévenez les secours. Sortez dans le calme, fermez les portes derrière vous et allez au point de rassemblement.'),
 ('Confinement', 'Rentrez, fermez portes et fenêtres et restez à l''abri jusqu''à nouvel ordre.'),
 ('Personne disparue', 'Dites tout de suite à l''accueil quand vous avez vu la personne pour la dernière fois.');
ALTER TABLE appels ADD COLUMN urgence VARCHAR(80) NOT NULL DEFAULT '', ADD COLUMN consigne VARCHAR(1000) NOT NULL DEFAULT '', ADD COLUMN lieu VARCHAR(190) NOT NULL DEFAULT '';
