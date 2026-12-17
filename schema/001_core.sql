-- ============================================================
-- Base tampon RNCP — séparation stricte des sources (v4)
-- rncp_*  : export France Compétences, jamais modifié
-- reac_*  : PDF du référentiel, reparsable sans toucher au RNCP
-- ref_*   : taxonomie (domaines, étiquettes)
-- carto_* : ce que l'apprenant doit maîtriser
-- audit_* : imports, changements, anomalies, corrections
-- Le seul pont entre rncp_* et reac_* est reac_lien.
-- ============================================================
CREATE DATABASE IF NOT EXISTS rncp_tampon CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE rncp_tampon;

-- ===================== 1. SOURCE RNCP =====================

CREATE TABLE IF NOT EXISTS rncp_certification (
  numero_fiche            VARCHAR(16)  NOT NULL PRIMARY KEY,
  id_fiche                INT NULL,
  intitule                VARCHAR(512) NOT NULL,
  intitule_court          VARCHAR(255) NULL,
  type_intitule           VARCHAR(64) NULL,
  niveau_code             VARCHAR(8) NULL,
  niveau_libelle          VARCHAR(64) NULL,
  type_enregistrement     VARCHAR(64) NULL,
  validation_partielle    VARCHAR(16) NULL,
  actif                   ENUM('ACTIVE','INACTIVE') NULL,
  date_decision           DATE NULL,
  date_effet              DATE NULL,
  date_fin_enregistrement DATE NULL,
  date_dernier_jo         DATE NULL,
  row_hash                CHAR(64) NULL,
  first_seen_run_id       INT NULL,
  last_seen_run_id        INT NULL,
  first_seen_at           DATETIME NULL,
  last_seen_at            DATETIME NULL,
  disparue                TINYINT(1) NOT NULL DEFAULT 0,
  KEY idx_rc_intitule (intitule),
  KEY idx_rc_actif (actif)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS rncp_certificateur (
  siret VARCHAR(32) NOT NULL PRIMARY KEY,
  nom   VARCHAR(512) NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS rncp_certification_certificateur (
  numero_fiche VARCHAR(16) NOT NULL,
  siret        VARCHAR(32) NOT NULL,
  PRIMARY KEY (numero_fiche, siret),
  CONSTRAINT fk_rcc_cert FOREIGN KEY (numero_fiche) REFERENCES rncp_certification(numero_fiche) ON DELETE CASCADE,
  CONSTRAINT fk_rcc_certif FOREIGN KEY (siret) REFERENCES rncp_certificateur(siret) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS rncp_bloc (
  id                   INT AUTO_INCREMENT PRIMARY KEY,
  numero_fiche         VARCHAR(16) NOT NULL,
  code                 VARCHAR(32) NOT NULL,
  ordre                INT NOT NULL DEFAULT 0,
  libelle              VARCHAR(1000) NOT NULL,
  modalites_evaluation MEDIUMTEXT NULL,
  duree_epreuve_min    INT NULL,
  UNIQUE KEY uq_rbloc (numero_fiche, code),
  CONSTRAINT fk_rbloc_cert FOREIGN KEY (numero_fiche) REFERENCES rncp_certification(numero_fiche) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS rncp_competence (
  id           INT AUTO_INCREMENT PRIMARY KEY,
  numero_fiche VARCHAR(16) NOT NULL,
  bloc_id      INT NOT NULL,
  ordre        INT NOT NULL DEFAULT 0,
  libelle      VARCHAR(1000) NOT NULL,
  disparue     TINYINT(1) NOT NULL DEFAULT 0,
  UNIQUE KEY uq_rcomp (numero_fiche, bloc_id, ordre),
  CONSTRAINT fk_rcomp_cert FOREIGN KEY (numero_fiche) REFERENCES rncp_certification(numero_fiche) ON DELETE CASCADE,
  CONSTRAINT fk_rcomp_bloc FOREIGN KEY (bloc_id) REFERENCES rncp_bloc(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS rncp_rome (
  numero_fiche VARCHAR(16) NOT NULL, code VARCHAR(16) NOT NULL, libelle VARCHAR(512) NULL,
  PRIMARY KEY (numero_fiche, code),
  CONSTRAINT fk_rrome FOREIGN KEY (numero_fiche) REFERENCES rncp_certification(numero_fiche) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS rncp_nsf (
  numero_fiche VARCHAR(16) NOT NULL, code VARCHAR(16) NOT NULL, intitule VARCHAR(512) NULL,
  PRIMARY KEY (numero_fiche, code),
  CONSTRAINT fk_rnsf FOREIGN KEY (numero_fiche) REFERENCES rncp_certification(numero_fiche) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS rncp_formacode (
  numero_fiche VARCHAR(16) NOT NULL, code VARCHAR(16) NOT NULL, libelle VARCHAR(512) NULL,
  PRIMARY KEY (numero_fiche, code),
  CONSTRAINT fk_rfc FOREIGN KEY (numero_fiche) REFERENCES rncp_certification(numero_fiche) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS rncp_voie_acces (
  id INT AUTO_INCREMENT PRIMARY KEY, numero_fiche VARCHAR(16) NOT NULL, libelle VARCHAR(255) NOT NULL,
  UNIQUE KEY uq_rvoie (numero_fiche, libelle),
  CONSTRAINT fk_rvoie FOREIGN KEY (numero_fiche) REFERENCES rncp_certification(numero_fiche) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS rncp_correspondance (
  numero_fiche VARCHAR(16) NOT NULL,
  ancienne_certif VARCHAR(16) NULL,
  nouvelle_certif VARCHAR(16) NULL,
  KEY idx_rcorr_a (ancienne_certif), KEY idx_rcorr_n (nouvelle_certif)
) ENGINE=InnoDB;

-- ===================== 2. SOURCE REAC =====================

CREATE TABLE IF NOT EXISTS reac_document (
  id             INT AUTO_INCREMENT PRIMARY KEY,
  numero_fiche   VARCHAR(16) NOT NULL,
  code_titre     VARCHAR(32) NULL,
  millesime      INT NULL,
  date_validation DATE NULL,
  date_maj       DATE NULL,
  source_kind    ENUM('upload','url','manuel') NOT NULL,
  source_url     VARCHAR(1024) NULL,
  fichier        VARCHAR(255) NULL,
  file_sha256    CHAR(64) NULL,
  nb_pages       INT NULL,
  parser_version VARCHAR(16) NULL,
  import_run_id  INT NULL,
  statut         ENUM('brut','parse','partiel','erreur') NOT NULL DEFAULT 'brut',
  message        TEXT NULL,
  created_at     DATETIME NOT NULL,
  UNIQUE KEY uq_rdoc (numero_fiche, file_sha256),
  KEY idx_rdoc_statut (statut)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS reac_activite (
  id               INT AUTO_INCREMENT PRIMARY KEY,
  reac_document_id INT NOT NULL,
  numero           INT NOT NULL,
  libelle          VARCHAR(1000) NOT NULL,
  definition       MEDIUMTEXT NULL,
  contexte         MEDIUMTEXT NULL,
  bloc_code        VARCHAR(32) NULL,
  UNIQUE KEY uq_ract (reac_document_id, numero),
  CONSTRAINT fk_ract_doc FOREIGN KEY (reac_document_id) REFERENCES reac_document(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS reac_competence (
  id               INT AUTO_INCREMENT PRIMARY KEY,
  reac_document_id INT NOT NULL,
  numero           INT NOT NULL,
  libelle          VARCHAR(1000) NOT NULL,
  description      MEDIUMTEXT NULL,
  contexte         MEDIUMTEXT NULL,
  activite_numero  INT NULL,
  UNIQUE KEY uq_rcomp_reac (reac_document_id, numero),
  CONSTRAINT fk_rcreac_doc FOREIGN KEY (reac_document_id) REFERENCES reac_document(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS reac_critere (
  id                INT AUTO_INCREMENT PRIMARY KEY,
  reac_competence_id INT NOT NULL,
  ordre             INT NOT NULL DEFAULT 0,
  libelle           VARCHAR(1000) NOT NULL,
  UNIQUE KEY uq_rcrit (reac_competence_id, ordre),
  CONSTRAINT fk_rcrit_comp FOREIGN KEY (reac_competence_id) REFERENCES reac_competence(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS reac_savoir_faire (
  id                INT AUTO_INCREMENT PRIMARY KEY,
  reac_competence_id INT NOT NULL,
  ordre             INT NOT NULL DEFAULT 0,
  libelle           VARCHAR(1000) NOT NULL,
  libelle_norm      VARCHAR(1000) NOT NULL,
  occurrence_cle    CHAR(40) NULL,
  nature_fine       ENUM('technique','organisationnel','relationnel','autre') NULL,
  UNIQUE KEY uq_rsf (reac_competence_id, ordre),
  KEY idx_rsf_cle (occurrence_cle),
  KEY idx_rsf_norm (libelle_norm),
  CONSTRAINT fk_rsf_comp FOREIGN KEY (reac_competence_id) REFERENCES reac_competence(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS reac_savoir (
  id                INT AUTO_INCREMENT PRIMARY KEY,
  reac_competence_id INT NOT NULL,
  ordre             INT NOT NULL DEFAULT 0,
  libelle           VARCHAR(1000) NOT NULL,
  libelle_norm      VARCHAR(1000) NOT NULL,
  occurrence_cle    CHAR(40) NULL,
  UNIQUE KEY uq_rsav (reac_competence_id, ordre),
  KEY idx_rsav_cle (occurrence_cle),
  CONSTRAINT fk_rsav_comp FOREIGN KEY (reac_competence_id) REFERENCES reac_competence(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Le pont, et le seul
CREATE TABLE IF NOT EXISTS reac_lien (
  id                INT AUTO_INCREMENT PRIMARY KEY,
  reac_competence_id INT NOT NULL,
  competence_id      INT NOT NULL,
  methode           ENUM('ordre','libelle','manuel') NOT NULL,
  score             DECIMAL(4,3) NULL,
  valide            TINYINT(1) NOT NULL DEFAULT 0,
  commentaire       VARCHAR(512) NULL,
  cree_le           DATETIME NOT NULL,
  UNIQUE KEY uq_lien (reac_competence_id, competence_id),
  KEY idx_lien_valide (valide),
  CONSTRAINT fk_lien_reac FOREIGN KEY (reac_competence_id) REFERENCES reac_competence(id) ON DELETE CASCADE,
  CONSTRAINT fk_lien_comp FOREIGN KEY (competence_id) REFERENCES rncp_competence(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ===================== 3. TAXONOMIE =====================

CREATE TABLE IF NOT EXISTS ref_domaine (
  id INT AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(32) NOT NULL UNIQUE,
  libelle VARCHAR(128) NOT NULL,
  ordre INT NOT NULL DEFAULT 0,
  couleur CHAR(7) NULL,
  actif TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS ref_etiquette (
  id INT AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(40) NOT NULL UNIQUE,
  libelle VARCHAR(128) NOT NULL,
  famille ENUM('domaine','transverse','vigilance') NOT NULL,
  couleur CHAR(7) NULL,
  actif TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS ref_version (
  id INT AUTO_INCREMENT PRIMARY KEY,
  famille VARCHAR(40) NOT NULL,
  version VARCHAR(16) NOT NULL,
  date_effet DATE NOT NULL,
  commentaire VARCHAR(512) NULL,
  UNIQUE KEY uq_refver (famille, version)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS ref_competence_domaine (
  competence_id INT NOT NULL,
  domaine_id    INT NOT NULL,
  poids         DECIMAL(3,2) NOT NULL DEFAULT 1.00,
  origine       ENUM('regle','manuel') NOT NULL DEFAULT 'regle',
  PRIMARY KEY (competence_id, domaine_id),
  CONSTRAINT fk_rcd_comp FOREIGN KEY (competence_id) REFERENCES rncp_competence(id) ON DELETE CASCADE,
  CONSTRAINT fk_rcd_dom FOREIGN KEY (domaine_id) REFERENCES ref_domaine(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS ref_competence_etiquette (
  competence_id INT NOT NULL,
  etiquette_id  INT NOT NULL,
  role          ENUM('principal','secondaire') NOT NULL DEFAULT 'principal',
  PRIMARY KEY (competence_id, etiquette_id),
  CONSTRAINT fk_rce_comp FOREIGN KEY (competence_id) REFERENCES rncp_competence(id) ON DELETE CASCADE,
  CONSTRAINT fk_rce_etiq FOREIGN KEY (etiquette_id) REFERENCES ref_etiquette(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS ref_savoir_faire_etiquette (
  savoir_faire_id INT NOT NULL,
  etiquette_id    INT NOT NULL,
  PRIMARY KEY (savoir_faire_id, etiquette_id),
  CONSTRAINT fk_rsfe_sf FOREIGN KEY (savoir_faire_id) REFERENCES reac_savoir_faire(id) ON DELETE CASCADE,
  CONSTRAINT fk_rsfe_etiq FOREIGN KEY (etiquette_id) REFERENCES ref_etiquette(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ===================== 4. CARTOGRAPHIE =====================

CREATE TABLE IF NOT EXISTS carto_parcours (
  id            INT AUTO_INCREMENT PRIMARY KEY,
  code          VARCHAR(32) NOT NULL UNIQUE,
  numero_fiche  VARCHAR(16) NOT NULL,
  intitule      VARCHAR(255) NOT NULL,
  groupe        VARCHAR(64) NULL,
  date_debut    DATE NULL,
  date_fin      DATE NULL,
  statut        ENUM('brouillon','actif','clos') NOT NULL DEFAULT 'brouillon',
  note          MEDIUMTEXT NULL,
  created_at    DATETIME NOT NULL,
  updated_at    DATETIME NOT NULL,
  CONSTRAINT fk_cparc_cert FOREIGN KEY (numero_fiche) REFERENCES rncp_certification(numero_fiche) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS carto_parcours_competence (
  parcours_id   INT NOT NULL,
  competence_id INT NOT NULL,
  obligatoire   TINYINT(1) NOT NULL DEFAULT 1,
  priorite      TINYINT NULL,
  ordre         INT NOT NULL DEFAULT 0,
  PRIMARY KEY (parcours_id, competence_id),
  CONSTRAINT fk_cpc_parc FOREIGN KEY (parcours_id) REFERENCES carto_parcours(id) ON DELETE CASCADE,
  CONSTRAINT fk_cpc_comp FOREIGN KEY (competence_id) REFERENCES rncp_competence(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS carto_parcours_savoir_faire (
  parcours_id    INT NOT NULL,
  savoir_faire_id INT NOT NULL,
  obligatoire    TINYINT(1) NOT NULL DEFAULT 1,
  ordre          INT NOT NULL DEFAULT 0,
  PRIMARY KEY (parcours_id, savoir_faire_id),
  CONSTRAINT fk_cpsf_parc FOREIGN KEY (parcours_id) REFERENCES carto_parcours(id) ON DELETE CASCADE,
  CONSTRAINT fk_cpsf_sf FOREIGN KEY (savoir_faire_id) REFERENCES reac_savoir_faire(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS carto_parcours_savoir (
  parcours_id    INT NOT NULL,
  savoir_id      INT NOT NULL,
  obligatoire    TINYINT(1) NOT NULL DEFAULT 1,
  ordre          INT NOT NULL DEFAULT 0,
  PRIMARY KEY (parcours_id, savoir_id),
  CONSTRAINT fk_cpsa_parc FOREIGN KEY (parcours_id) REFERENCES carto_parcours(id) ON DELETE CASCADE,
  CONSTRAINT fk_cpsa_sav FOREIGN KEY (savoir_id) REFERENCES reac_savoir(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ===================== 5. AUDIT =====================

CREATE TABLE IF NOT EXISTS audit_import (
  id            INT AUTO_INCREMENT PRIMARY KEY,
  source_kind   ENUM('rncp_csv','rncp_xml','reac_pdf','manuel') NOT NULL,
  source_url    VARCHAR(1024) NULL,
  source_date   DATE NULL,
  file_sha256   CHAR(64) NULL,
  started_at    DATETIME NOT NULL,
  finished_at   DATETIME NULL,
  status        ENUM('running','ok','partiel','erreur') NOT NULL DEFAULT 'running',
  rows_read     INT NULL,
  rows_written  INT NULL,
  rows_rejected INT NULL,
  nb_ajouts     INT NULL,
  nb_modifs     INT NULL,
  nb_disparues  INT NULL,
  message       TEXT NULL,
  KEY idx_ai_date (started_at),
  KEY idx_ai_kind (source_kind, status)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS audit_change (
  id            BIGINT AUTO_INCREMENT PRIMARY KEY,
  import_run_id INT NOT NULL,
  source        ENUM('rncp','reac','ref','carto','manuel') NOT NULL,
  entite        VARCHAR(64) NOT NULL,
  entite_id     VARCHAR(64) NOT NULL,
  numero_fiche  VARCHAR(16) NULL,
  action        ENUM('ajout','modification','disparition','restauration') NOT NULL,
  champ         VARCHAR(64) NULL,
  ancienne_valeur TEXT NULL,
  nouvelle_valeur TEXT NULL,
  detecte_le    DATETIME NOT NULL,
  KEY idx_ac_run (import_run_id),
  KEY idx_ac_entite (entite, entite_id),
  KEY idx_ac_fiche (numero_fiche, detecte_le),
  CONSTRAINT fk_ac_run FOREIGN KEY (import_run_id) REFERENCES audit_import(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS audit_anomalie (
  id            INT AUTO_INCREMENT PRIMARY KEY,
  import_run_id INT NULL,
  source        ENUM('rncp','reac','ref','carto') NOT NULL,
  gravite       ENUM('info','mineure','majeure','bloquante') NOT NULL DEFAULT 'mineure',
  type          VARCHAR(64) NOT NULL,
  entite        VARCHAR(64) NULL,
  entite_id     VARCHAR(64) NULL,
  numero_fiche  VARCHAR(16) NULL,
  message       VARCHAR(1024) NOT NULL,
  detectee_le   DATETIME NOT NULL,
  resolue_le    DATETIME NULL,
  KEY idx_aa_grav (gravite, resolue_le),
  KEY idx_aa_fiche (numero_fiche)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS audit_correction (
  id              INT AUTO_INCREMENT PRIMARY KEY,
  table_cible     VARCHAR(64) NOT NULL,
  ligne_id        VARCHAR(64) NOT NULL,
  champ           VARCHAR(64) NOT NULL,
  ancienne_valeur TEXT NULL,
  nouvelle_valeur TEXT NULL,
  auteur_id       INT NULL,
  motif           VARCHAR(512) NULL,
  cree_le         DATETIME NOT NULL,
  KEY idx_acor_cible (table_cible, ligne_id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS sec_utilisateur (
  id INT AUTO_INCREMENT PRIMARY KEY,
  nom VARCHAR(128) NOT NULL,
  email VARCHAR(255) NOT NULL UNIQUE,
  role ENUM('admin','formateur','lecteur') NOT NULL DEFAULT 'formateur',
  actif TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB;

-- ===================== VUES =====================

CREATE OR REPLACE VIEW v_competence_complete AS
SELECT c.id, c.numero_fiche, cert.intitule AS certification, b.code AS bloc_code, b.libelle AS bloc,
       c.ordre AS ordre_bloc, c.libelle AS competence_rncp,
       rc.id AS reac_competence_id, rc.numero AS numero_reac, rc.description, rc.contexte,
       l.valide AS lien_valide, l.methode AS lien_methode, l.score AS lien_score,
       (SELECT COUNT(*) FROM reac_critere k WHERE k.reac_competence_id = rc.id) AS nb_criteres,
       (SELECT COUNT(*) FROM reac_savoir_faire s WHERE s.reac_competence_id = rc.id) AS nb_sf,
       (SELECT COUNT(*) FROM reac_savoir s WHERE s.reac_competence_id = rc.id) AS nb_savoirs
FROM rncp_competence c
JOIN rncp_certification cert ON cert.numero_fiche = c.numero_fiche
JOIN rncp_bloc b ON b.id = c.bloc_id
LEFT JOIN reac_lien l ON l.competence_id = c.id AND l.valide = 1
LEFT JOIN reac_competence rc ON rc.id = l.reac_competence_id;

CREATE OR REPLACE VIEW v_lien_a_valider AS
SELECT l.id, l.methode, l.score, l.cree_le,
       c.numero_fiche, c.libelle AS competence_rncp, b.code AS bloc_code,
       rc.numero AS numero_reac, rc.libelle AS competence_reac,
       d.millesime, d.date_maj
FROM reac_lien l
JOIN rncp_competence c ON c.id = l.competence_id
JOIN rncp_bloc b ON b.id = c.bloc_id
JOIN reac_competence rc ON rc.id = l.reac_competence_id
JOIN reac_document d ON d.id = rc.reac_document_id
WHERE l.valide = 0;

CREATE OR REPLACE VIEW v_couverture_reac AS
SELECT cert.numero_fiche, cert.intitule, cert.actif,
       (SELECT COUNT(*) FROM rncp_bloc b WHERE b.numero_fiche = cert.numero_fiche) AS nb_blocs,
       (SELECT COUNT(*) FROM rncp_competence c WHERE c.numero_fiche = cert.numero_fiche) AS nb_competences,
       (SELECT COUNT(*) FROM rncp_competence c JOIN reac_lien l ON l.competence_id = c.id AND l.valide = 1
         WHERE c.numero_fiche = cert.numero_fiche) AS nb_liees,
       (SELECT COUNT(*) FROM reac_document d WHERE d.numero_fiche = cert.numero_fiche AND d.statut IN ('parse','partiel')) AS nb_reac,
       (SELECT MAX(d.date_maj) FROM reac_document d WHERE d.numero_fiche = cert.numero_fiche AND d.statut IN ('parse','partiel')) AS reac_maj
FROM rncp_certification cert;

CREATE OR REPLACE VIEW v_parcours_cible AS
SELECT p.id AS parcours_id, p.code, p.intitule AS formation, p.statut,
       c.numero_fiche, c.libelle AS competence, b.code AS bloc_code,
       (SELECT COUNT(*) FROM carto_parcours_savoir_faire ps
          JOIN reac_savoir_faire sf ON sf.id = ps.savoir_faire_id
         WHERE ps.parcours_id = p.id AND sf.reac_competence_id = rc.id) AS sf_cibles,
       (SELECT COUNT(*) FROM carto_parcours_savoir psa
          JOIN reac_savoir sa ON sa.id = psa.savoir_id
         WHERE psa.parcours_id = p.id AND sa.reac_competence_id = rc.id) AS savoirs_cibles,
       (SELECT COUNT(*) FROM reac_savoir_faire sf WHERE sf.reac_competence_id = rc.id) AS sf_disponibles
FROM carto_parcours p
JOIN carto_parcours_competence pc ON pc.parcours_id = p.id
JOIN rncp_competence c ON c.id = pc.competence_id
JOIN rncp_bloc b ON b.id = c.bloc_id
LEFT JOIN reac_lien l ON l.competence_id = c.id AND l.valide = 1
LEFT JOIN reac_competence rc ON rc.id = l.reac_competence_id;

CREATE OR REPLACE VIEW v_import_dernier AS
SELECT r.id, r.source_kind, r.source_date, r.status, r.started_at, r.finished_at,
       r.rows_read, r.rows_written, r.rows_rejected, r.nb_ajouts, r.nb_modifs, r.nb_disparues,
       (SELECT COUNT(*) FROM audit_anomalie a WHERE a.import_run_id = r.id) AS nb_anomalies
FROM audit_import r
ORDER BY r.started_at DESC
LIMIT 20;
