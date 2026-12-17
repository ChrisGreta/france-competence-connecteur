-- ============================================================
-- Complément v4.1 — ce que le backoffice exige en plus
-- Favoris, vues enregistrées, propositions d'étiquettes, alertes
-- À appliquer après schema_base_tampon_rncp_v4.sql
-- ============================================================
USE rncp_tampon;

-- Recherche par nom insensible aux accents et à la casse, indexable
ALTER TABLE rncp_certification
  ADD COLUMN intitule_norm VARCHAR(512) NULL AFTER intitule,
  ADD KEY idx_rc_norm (intitule_norm);

-- Favoris d'un utilisateur
CREATE TABLE IF NOT EXISTS bo_favori (
  utilisateur_id INT NOT NULL,
  numero_fiche   VARCHAR(16) NOT NULL,
  note           VARCHAR(255) NULL,
  cree_le        DATETIME NOT NULL,
  PRIMARY KEY (utilisateur_id, numero_fiche),
  KEY idx_fav_fiche (numero_fiche),
  CONSTRAINT fk_fav_user FOREIGN KEY (utilisateur_id) REFERENCES sec_utilisateur(id) ON DELETE CASCADE,
  CONSTRAINT fk_fav_cert FOREIGN KEY (numero_fiche) REFERENCES rncp_certification(numero_fiche) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Filtres enregistrés : « niveau 5 actives », « mes titres de l'année »
CREATE TABLE IF NOT EXISTS bo_vue (
  id             INT AUTO_INCREMENT PRIMARY KEY,
  utilisateur_id INT NOT NULL,
  nom            VARCHAR(128) NOT NULL,
  filtres_json   JSON NOT NULL,
  partagee       TINYINT(1) NOT NULL DEFAULT 0,
  cree_le        DATETIME NOT NULL,
  UNIQUE KEY uq_vue (utilisateur_id, nom),
  CONSTRAINT fk_vue_user FOREIGN KEY (utilisateur_id) REFERENCES sec_utilisateur(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- File d'attente des étiquettes proposées par les règles
CREATE TABLE IF NOT EXISTS ref_proposition (
  id             INT AUTO_INCREMENT PRIMARY KEY,
  competence_id  INT NULL,
  savoir_faire_id INT NULL,
  etiquette_code VARCHAR(40) NOT NULL,
  methode        ENUM('mot_cle','libelle','manuel') NOT NULL,
  score          DECIMAL(4,3) NULL,
  extrait        VARCHAR(255) NULL,
  statut         ENUM('proposee','acceptee','refusee','auto') NOT NULL DEFAULT 'proposee',
  proposee_le    DATETIME NOT NULL,
  traitee_par    INT NULL,
  traitee_le     DATETIME NULL,
  KEY idx_prop_statut (statut, proposee_le),
  KEY idx_prop_comp (competence_id),
  CONSTRAINT fk_prop_comp FOREIGN KEY (competence_id) REFERENCES rncp_competence(id) ON DELETE CASCADE,
  CONSTRAINT fk_prop_sf FOREIGN KEY (savoir_faire_id) REFERENCES reac_savoir_faire(id) ON DELETE CASCADE,
  CONSTRAINT fk_prop_user FOREIGN KEY (traitee_par) REFERENCES sec_utilisateur(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- Alertes du backoffice : nouvelle étiquette, import douteux, lien à valider
CREATE TABLE IF NOT EXISTS bo_alerte (
  id           INT AUTO_INCREMENT PRIMARY KEY,
  type         VARCHAR(64) NOT NULL,
  gravite      ENUM('info','mineure','majeure','bloquante') NOT NULL DEFAULT 'mineure',
  message      VARCHAR(1024) NOT NULL,
  cible_table  VARCHAR(64) NULL,
  cible_id     VARCHAR(64) NULL,
  numero_fiche VARCHAR(16) NULL,
  cree_le      DATETIME NOT NULL,
  lue_le       DATETIME NULL,
  traitee_le   DATETIME NULL,
  KEY idx_al_type (type, traitee_le),
  KEY idx_al_fiche (numero_fiche)
) ENGINE=InnoDB;

-- Vue : ce qu'un import a apporté de douteux, par certification
CREATE OR REPLACE VIEW v_import_douteux AS
SELECT a.numero_fiche, cert.intitule, a.type, a.gravite,
       COUNT(*) AS nb,
       MIN(a.detectee_le) AS premiere, MAX(a.detectee_le) AS derniere
FROM audit_anomalie a
JOIN rncp_certification cert ON cert.numero_fiche = a.numero_fiche
WHERE a.resolue_le IS NULL
GROUP BY a.numero_fiche, cert.intitule, a.type, a.gravite;

-- Vue : étiquettes à arbitrer, avec le texte qui a déclenché la proposition
CREATE OR REPLACE VIEW v_etiquettes_a_traiter AS
SELECT p.id, p.etiquette_code, p.methode, p.score, p.extrait, p.proposee_le,
       c.numero_fiche, c.libelle AS competence,
       sf.libelle AS savoir_faire
FROM ref_proposition p
LEFT JOIN rncp_competence c ON c.id = p.competence_id
LEFT JOIN reac_savoir_faire sf ON sf.id = p.savoir_faire_id
WHERE p.statut = 'proposee'
ORDER BY p.score DESC, p.proposee_le;
