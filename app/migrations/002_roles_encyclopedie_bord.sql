CREATE TABLE roles (id INT AUTO_INCREMENT PRIMARY KEY, nom VARCHAR(60) NOT NULL UNIQUE, droits TEXT NOT NULL, protege TINYINT(1) NOT NULL DEFAULT 0);
INSERT INTO roles (id, nom, droits, protege) VALUES
 (1, 'Administrateur système', 'personnes.voir,personnes.modifier,stock.voir,stock.modifier,encyclo.voir,encyclo.modifier,bord.voir,bord.ecrire,missions.voir,missions.modifier,comptes,roles,audit,systeme', 1),
 (2, 'Chef de camp', 'personnes.voir,personnes.modifier,stock.voir,encyclo.voir,encyclo.modifier,bord.voir,bord.ecrire,missions.voir,missions.modifier', 0),
 (3, 'Accueil', 'personnes.voir,personnes.modifier,encyclo.voir,bord.voir,bord.ecrire,missions.voir', 0),
 (4, 'Gestionnaire de stock', 'stock.voir,stock.modifier,encyclo.voir,bord.voir,bord.ecrire', 0),
 (5, 'Médecin', 'personnes.voir,medical,encyclo.voir,encyclo.modifier,bord.voir,bord.ecrire,missions.voir', 0);
ALTER TABLE users ADD COLUMN role_id INT NULL, ADD COLUMN person_id INT NULL;
UPDATE users SET role_id = CASE role WHEN 'admin' THEN 1 WHEN 'accueil' THEN 3 WHEN 'stock' THEN 4 ELSE 5 END;
ALTER TABLE users MODIFY role_id INT NOT NULL, DROP COLUMN role;
ALTER TABLE users ADD CONSTRAINT users_role FOREIGN KEY (role_id) REFERENCES roles(id), ADD CONSTRAINT users_personne FOREIGN KEY (person_id) REFERENCES people(id), ADD UNIQUE KEY users_personne_unique (person_id);
ALTER TABLE people ADD COLUMN type VARCHAR(20) NOT NULL DEFAULT 'accueilli', ADD COLUMN fonction VARCHAR(80) NOT NULL DEFAULT '';
ALTER TABLE stock_items ADD COLUMN code VARCHAR(100) NULL, ADD UNIQUE KEY stock_code (code);
CREATE TABLE articles (
  id INT AUTO_INCREMENT PRIMARY KEY, titre VARCHAR(160) NOT NULL UNIQUE, categorie VARCHAR(60) NOT NULL, mots VARCHAR(190) NOT NULL DEFAULT '',
  contenu MEDIUMTEXT NOT NULL, version INT NOT NULL DEFAULT 1, archive TINYINT(1) NOT NULL DEFAULT 0, user_id INT NOT NULL,
  le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, INDEX(categorie), FOREIGN KEY (user_id) REFERENCES users(id));
CREATE TABLE article_versions (
  id INT AUTO_INCREMENT PRIMARY KEY, article_id INT NOT NULL, version INT NOT NULL, titre VARCHAR(160) NOT NULL, categorie VARCHAR(60) NOT NULL,
  mots VARCHAR(190) NOT NULL DEFAULT '', contenu MEDIUMTEXT NOT NULL, user_id INT NOT NULL, le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX(article_id, version), FOREIGN KEY (article_id) REFERENCES articles(id), FOREIGN KEY (user_id) REFERENCES users(id));
CREATE TABLE article_images (
  id INT AUTO_INCREMENT PRIMARY KEY, article_id INT NOT NULL, legende VARCHAR(190) NOT NULL DEFAULT '', type VARCHAR(30) NOT NULL,
  donnees MEDIUMBLOB NOT NULL, user_id INT NOT NULL, le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (article_id) REFERENCES articles(id), FOREIGN KEY (user_id) REFERENCES users(id));
CREATE TABLE bord (
  id INT AUTO_INCREMENT PRIMARY KEY, niveau VARCHAR(20) NOT NULL DEFAULT 'info', titre VARCHAR(160) NOT NULL, texte TEXT NOT NULL,
  user_id INT NOT NULL, le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, INDEX(le), FOREIGN KEY (user_id) REFERENCES users(id));
CREATE TABLE missions (
  id INT AUTO_INCREMENT PRIMARY KEY, titre VARCHAR(160) NOT NULL, lieu VARCHAR(190) NOT NULL DEFAULT '', statut VARCHAR(20) NOT NULL DEFAULT 'preparation',
  depart DATETIME NULL, retour DATETIME NULL, objectif TEXT NOT NULL, deroule TEXT NOT NULL, bilan TEXT NOT NULL,
  user_id INT NOT NULL, le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (user_id) REFERENCES users(id));
CREATE TABLE mission_membres (mission_id INT NOT NULL, person_id INT NOT NULL, PRIMARY KEY (mission_id, person_id),
  FOREIGN KEY (mission_id) REFERENCES missions(id) ON DELETE CASCADE, FOREIGN KEY (person_id) REFERENCES people(id));
