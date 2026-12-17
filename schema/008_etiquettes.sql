-- 008 : etiquettes en CRUD, rattachement a plusieurs secteurs, et lexique de
-- propositions. Une etiquette peut appartenir a plusieurs secteurs : la table de
-- liaison porte la relation plusieurs-a-plusieurs. L installateur rejoue le script
-- et ignore les objets deja presents.

CREATE TABLE IF NOT EXISTS ref_secteur (
  id INT AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(32) NOT NULL UNIQUE,
  libelle VARCHAR(128) NOT NULL,
  ordre INT NOT NULL DEFAULT 0,
  couleur CHAR(7) NULL,
  actif TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ref_etiquette_secteur (
  etiquette_id INT NOT NULL,
  secteur_id INT NOT NULL,
  PRIMARY KEY (etiquette_id, secteur_id),
  KEY idx_res_secteur (secteur_id),
  CONSTRAINT fk_res_etiq FOREIGN KEY (etiquette_id) REFERENCES ref_etiquette(id) ON DELETE CASCADE,
  CONSTRAINT fk_res_sect FOREIGN KEY (secteur_id) REFERENCES ref_secteur(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ref_lexique (
  id INT AUTO_INCREMENT PRIMARY KEY,
  etiquette_id INT NOT NULL,
  motif VARCHAR(128) NOT NULL,
  UNIQUE KEY uq_lexique (etiquette_id, motif),
  CONSTRAINT fk_lex_etiq FOREIGN KEY (etiquette_id) REFERENCES ref_etiquette(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO ref_secteur (code, libelle, ordre) VALUES ('industrie','Industrie',10),('btp','Batiment et travaux publics',20),('tertiaire','Tertiaire et services',30),('numerique','Numerique',40),('commerce','Commerce et distribution',50),('sante','Sante et social',60),('transport','Transport et logistique',70),('agriculture','Agriculture et agroalimentaire',80),('tourisme','Tourisme et hotellerie',90),('energie','Energie et environnement',100),('education','Education et formation',110);

INSERT IGNORE INTO ref_etiquette (code, libelle, famille) VALUES ('OUTILS_NUM','Outils numeriques et donnees','domaine'),('GESTION_PROJET','Gestion de projet','domaine'),('ORGANISATION','Organisation et procedures','domaine'),('COMMUNICATION','Communication professionnelle','domaine'),('VEILLE','Veille et information','domaine'),('ANGLAIS','Anglais','transverse'),('SECURITE','Securite et prevention','vigilance'),('RGPD','Donnees personnelles et RGPD','vigilance');

INSERT IGNORE INTO ref_etiquette_secteur (etiquette_id, secteur_id) SELECT e.id, s.id FROM ref_etiquette e JOIN ref_secteur s ON s.code IN ('tertiaire','numerique') WHERE e.code = 'OUTILS_NUM';
INSERT IGNORE INTO ref_etiquette_secteur (etiquette_id, secteur_id) SELECT e.id, s.id FROM ref_etiquette e JOIN ref_secteur s ON s.code = 'tertiaire' WHERE e.code IN ('GESTION_PROJET','ORGANISATION','COMMUNICATION','VEILLE');
INSERT IGNORE INTO ref_etiquette_secteur (etiquette_id, secteur_id) SELECT e.id, s.id FROM ref_etiquette e JOIN ref_secteur s ON s.code = 'education' WHERE e.code = 'ANGLAIS';
INSERT IGNORE INTO ref_etiquette_secteur (etiquette_id, secteur_id) SELECT e.id, s.id FROM ref_etiquette e JOIN ref_secteur s ON s.code IN ('btp','industrie') WHERE e.code = 'SECURITE';

INSERT IGNORE INTO ref_lexique (etiquette_id, motif) SELECT id, 'tableur' FROM ref_etiquette WHERE code = 'OUTILS_NUM';
INSERT IGNORE INTO ref_lexique (etiquette_id, motif) SELECT id, 'erp' FROM ref_etiquette WHERE code = 'OUTILS_NUM';
INSERT IGNORE INTO ref_lexique (etiquette_id, motif) SELECT id, 'crm' FROM ref_etiquette WHERE code = 'OUTILS_NUM';
INSERT IGNORE INTO ref_lexique (etiquette_id, motif) SELECT id, 'logiciel' FROM ref_etiquette WHERE code = 'OUTILS_NUM';
INSERT IGNORE INTO ref_lexique (etiquette_id, motif) SELECT id, 'informatique' FROM ref_etiquette WHERE code = 'OUTILS_NUM';
INSERT IGNORE INTO ref_lexique (etiquette_id, motif) SELECT id, 'numerique' FROM ref_etiquette WHERE code = 'OUTILS_NUM';
INSERT IGNORE INTO ref_lexique (etiquette_id, motif) SELECT id, 'digital' FROM ref_etiquette WHERE code = 'OUTILS_NUM';
INSERT IGNORE INTO ref_lexique (etiquette_id, motif) SELECT id, 'base de donnees' FROM ref_etiquette WHERE code = 'OUTILS_NUM';
INSERT IGNORE INTO ref_lexique (etiquette_id, motif) SELECT id, 'reseau' FROM ref_etiquette WHERE code = 'OUTILS_NUM';
INSERT IGNORE INTO ref_lexique (etiquette_id, motif) SELECT id, 'projet' FROM ref_etiquette WHERE code = 'GESTION_PROJET';
INSERT IGNORE INTO ref_lexique (etiquette_id, motif) SELECT id, 'planning' FROM ref_etiquette WHERE code = 'GESTION_PROJET';
INSERT IGNORE INTO ref_lexique (etiquette_id, motif) SELECT id, 'budget' FROM ref_etiquette WHERE code = 'GESTION_PROJET';
INSERT IGNORE INTO ref_lexique (etiquette_id, motif) SELECT id, 'coordination' FROM ref_etiquette WHERE code = 'GESTION_PROJET';
INSERT IGNORE INTO ref_lexique (etiquette_id, motif) SELECT id, 'procedure' FROM ref_etiquette WHERE code = 'ORGANISATION';
INSERT IGNORE INTO ref_lexique (etiquette_id, motif) SELECT id, 'processus' FROM ref_etiquette WHERE code = 'ORGANISATION';
INSERT IGNORE INTO ref_lexique (etiquette_id, motif) SELECT id, 'organisation' FROM ref_etiquette WHERE code = 'ORGANISATION';
INSERT IGNORE INTO ref_lexique (etiquette_id, motif) SELECT id, 'qualite' FROM ref_etiquette WHERE code = 'ORGANISATION';
INSERT IGNORE INTO ref_lexique (etiquette_id, motif) SELECT id, 'archivage' FROM ref_etiquette WHERE code = 'ORGANISATION';
INSERT IGNORE INTO ref_lexique (etiquette_id, motif) SELECT id, 'communication' FROM ref_etiquette WHERE code = 'COMMUNICATION';
INSERT IGNORE INTO ref_lexique (etiquette_id, motif) SELECT id, 'redaction' FROM ref_etiquette WHERE code = 'COMMUNICATION';
INSERT IGNORE INTO ref_lexique (etiquette_id, motif) SELECT id, 'oral' FROM ref_etiquette WHERE code = 'COMMUNICATION';
INSERT IGNORE INTO ref_lexique (etiquette_id, motif) SELECT id, 'presentation' FROM ref_etiquette WHERE code = 'COMMUNICATION';
INSERT IGNORE INTO ref_lexique (etiquette_id, motif) SELECT id, 'ecrit' FROM ref_etiquette WHERE code = 'COMMUNICATION';
INSERT IGNORE INTO ref_lexique (etiquette_id, motif) SELECT id, 'support' FROM ref_etiquette WHERE code = 'COMMUNICATION';
INSERT IGNORE INTO ref_lexique (etiquette_id, motif) SELECT id, 'veille' FROM ref_etiquette WHERE code = 'VEILLE';
INSERT IGNORE INTO ref_lexique (etiquette_id, motif) SELECT id, 'information' FROM ref_etiquette WHERE code = 'VEILLE';
INSERT IGNORE INTO ref_lexique (etiquette_id, motif) SELECT id, 'sources' FROM ref_etiquette WHERE code = 'VEILLE';
INSERT IGNORE INTO ref_lexique (etiquette_id, motif) SELECT id, 'documentation' FROM ref_etiquette WHERE code = 'VEILLE';
INSERT IGNORE INTO ref_lexique (etiquette_id, motif) SELECT id, 'anglais' FROM ref_etiquette WHERE code = 'ANGLAIS';
INSERT IGNORE INTO ref_lexique (etiquette_id, motif) SELECT id, 'english' FROM ref_etiquette WHERE code = 'ANGLAIS';
INSERT IGNORE INTO ref_lexique (etiquette_id, motif) SELECT id, 'securite' FROM ref_etiquette WHERE code = 'SECURITE';
INSERT IGNORE INTO ref_lexique (etiquette_id, motif) SELECT id, 'prevention' FROM ref_etiquette WHERE code = 'SECURITE';
INSERT IGNORE INTO ref_lexique (etiquette_id, motif) SELECT id, 'risque' FROM ref_etiquette WHERE code = 'SECURITE';
INSERT IGNORE INTO ref_lexique (etiquette_id, motif) SELECT id, 'hygiene' FROM ref_etiquette WHERE code = 'SECURITE';
INSERT IGNORE INTO ref_lexique (etiquette_id, motif) SELECT id, 'rgpd' FROM ref_etiquette WHERE code = 'RGPD';
INSERT IGNORE INTO ref_lexique (etiquette_id, motif) SELECT id, 'donnees personnelles' FROM ref_etiquette WHERE code = 'RGPD';
INSERT IGNORE INTO ref_lexique (etiquette_id, motif) SELECT id, 'confidentialite' FROM ref_etiquette WHERE code = 'RGPD';
