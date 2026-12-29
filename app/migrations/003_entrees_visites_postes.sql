CREATE TABLE postes (id INT AUTO_INCREMENT PRIMARY KEY, nom VARCHAR(80) NOT NULL UNIQUE, mots VARCHAR(500) NOT NULL DEFAULT '', besoin INT NOT NULL DEFAULT 0);
INSERT INTO postes (nom, mots) VALUES
 ('Sécurité', 'milit, armée, soldat, gendarm, polic, vigile, agent de sécurité, sécurité privée, garde du corps'),
 ('Santé', 'médecin, docteur, infirm, aide-soign, sage-femme, pharmac, secouris, ambulanc, chirurg, dentist, kiné'),
 ('Laboratoire', 'biolog, laborant, laboratoire, chimi, microbio, génétiqu'),
 ('Cuisine', 'cuisin, boulang, pâtiss, bouch, traiteur, restaura'),
 ('Technique et énergie', 'électric, mécani, plomb, chauffag, maintenance, soud, automati, électrotech'),
 ('Construction', 'maçon, menuis, charpent, couvreur, bâtiment, architect, carrel'),
 ('Production alimentaire', 'agricul, maraîch, jardin, élev, paysan, pêch, éleveur, vétérin'),
 ('Informatique et transmissions', 'informat, développeur, réseau, télécom, programm, radio'),
 ('Stock et transport', 'logisti, magasin, chauffeur, routier, livreur, cariste, manuten'),
 ('Éducation et enfance', 'enseign, professeur, institut, éducat, animat, puéricult, crèche'),
 ('Accueil et administration', 'secrét, administrat, comptab, accueil, ressources humaines, juriste, interprèt, traduct');
ALTER TABLE people ADD COLUMN matricule VARCHAR(60) NOT NULL DEFAULT '', ADD COLUMN ancien_poste VARCHAR(190) NOT NULL DEFAULT '', ADD COLUMN etudes VARCHAR(190) NOT NULL DEFAULT '', ADD COLUMN competences VARCHAR(300) NOT NULL DEFAULT '',
 ADD COLUMN poste_id INT NULL, ADD COLUMN statut VARCHAR(20) NOT NULL DEFAULT 'admis', ADD COLUMN consigne VARCHAR(190) NOT NULL DEFAULT '', ADD COLUMN dehors DATETIME NULL, ADD COLUMN retour_prevu DATETIME NULL, ADD COLUMN dehors_ou VARCHAR(190) NOT NULL DEFAULT '',
 ADD INDEX people_statut (statut), ADD INDEX people_dehors (dehors), ADD CONSTRAINT people_poste FOREIGN KEY (poste_id) REFERENCES postes(id);
CREATE TABLE passages (
  id INT AUTO_INCREMENT PRIMARY KEY, person_id INT NOT NULL, type VARCHAR(20) NOT NULL, detail VARCHAR(300) NOT NULL DEFAULT '', user_id INT NULL,
  le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, INDEX(le), FOREIGN KEY (person_id) REFERENCES people(id), FOREIGN KEY (user_id) REFERENCES users(id));
INSERT INTO passages (person_id, type, detail, user_id, le) SELECT id, 'arrivee', 'Repris de la version précédente', cree_par, arrivee FROM people;
INSERT INTO passages (person_id, type, detail, le) SELECT id, 'depart', destination, sortie FROM people WHERE sortie IS NOT NULL;
UPDATE roles SET droits = CONCAT(droits, ',entrees') WHERE FIND_IN_SET('personnes.modifier', droits) > 0;
INSERT INTO roles (nom, droits) SELECT 'Contrôle des entrées', 'personnes.voir,personnes.modifier,entrees,bord.voir,bord.ecrire,missions.voir' FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM roles WHERE nom = 'Contrôle des entrées');
