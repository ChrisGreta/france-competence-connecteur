-- ---------------------------------------------------------------------------
-- 011 : le document devient une pièce autonome, partagée par plusieurs certifications
-- Remplace la partie documentaire de la migration 010.
-- Cas d'usage : un seul PDF « programme de technologie cycle 4 » alimente
-- EN-TECH-5E, EN-TECH-4E et EN-TECH-3E.
-- ---------------------------------------------------------------------------

SET NAMES utf8mb4;

-- 1. Bibliothèque documentaire, indépendante des certifications ----------------------
CREATE TABLE IF NOT EXISTS doc_document (
  id              INT AUTO_INCREMENT PRIMARY KEY,
  source          ENUM('rncp','education_nationale') NOT NULL DEFAULT 'rncp',
  code            VARCHAR(32) NOT NULL,
  titre           VARCHAR(255) NOT NULL,
  organisme       VARCHAR(160) NULL,
  reference       VARCHAR(160) NULL,
  date_publication DATE NULL,
  url_officielle  VARCHAR(1024) NULL,
  millesime       VARCHAR(16) NULL,
  fichier         VARCHAR(255) NULL,
  file_sha256     CHAR(64) NULL,
  nb_pages        INT NULL,
  parser_version  VARCHAR(16) NULL,
  statut          ENUM('brut','parse','partiel','erreur') NOT NULL DEFAULT 'brut',
  message         TEXT NULL,
  created_at      DATETIME NOT NULL,
  UNIQUE KEY uq_doc_sha (file_sha256),
  KEY idx_doc_code (code),
  KEY idx_doc_source (source)
) ENGINE=InnoDB;

-- Un document peut servir une ou plusieurs certifications, et chaque lien porte son niveau.
CREATE TABLE IF NOT EXISTS doc_certification (
  document_id  INT NOT NULL,
  numero_fiche VARCHAR(16) NOT NULL,
  niveau       VARCHAR(8) NULL,
  PRIMARY KEY (document_id, numero_fiche),
  KEY idx_dc_cert (numero_fiche),
  CONSTRAINT fk_dc_doc  FOREIGN KEY (document_id)  REFERENCES doc_document(id) ON DELETE CASCADE,
  CONSTRAINT fk_dc_cert FOREIGN KEY (numero_fiche) REFERENCES rncp_certification(numero_fiche) ON DELETE CASCADE
) ENGINE=InnoDB;

-- 2. Le niveau descend jusqu'aux lignes de contrôle -------------------------------
ALTER TABLE reac_competence
  ADD COLUMN code VARCHAR(16) NULL AFTER numero;

ALTER TABLE reac_critere
  ADD COLUMN niveau VARCHAR(8) NULL AFTER ordre;

ALTER TABLE reac_savoir_faire
  ADD COLUMN niveau VARCHAR(8) NULL AFTER ordre;

ALTER TABLE reac_savoir
  ADD COLUMN niveau VARCHAR(8) NULL AFTER ordre;

-- 3. Reprise de l'existant : chaque document déjà connu devient une pièce de la bibliothèque
INSERT INTO doc_document (id, source, code, titre, fichier, file_sha256, nb_pages, parser_version, statut, message, created_at)
SELECT id, 'rncp', numero_fiche, CONCAT('REAC ', numero_fiche), fichier, file_sha256, nb_pages, parser_version, statut, message, created_at
FROM reac_document
WHERE NOT EXISTS (SELECT 1 FROM doc_document d WHERE d.id = reac_document.id);

INSERT INTO doc_certification (document_id, numero_fiche)
SELECT id, numero_fiche FROM reac_document
WHERE NOT EXISTS (
  SELECT 1 FROM doc_certification dc WHERE dc.document_id = reac_document.id AND dc.numero_fiche = reac_document.numero_fiche
);

-- 4. Le programme de collège : un document, trois certifications
INSERT INTO doc_document (source, code, titre, organisme, reference, date_publication, url_officielle, millesime, statut)
SELECT 'education_nationale', 'EN-TECH-C4',
       'Programme de technologie du cycle 4',
       'Ministère de l''Éducation nationale',
       'BO n° 9 du 29 février 2024',
       DATE '2024-02-29',
       'https://www.education.gouv.fr/sites/default/files/document/Annexe%20%E2%80%94%20Programme%20de%20technologie%20du%20cycle%204-368016.pdf',
       '2024', 'brut'
WHERE NOT EXISTS (SELECT 1 FROM doc_document WHERE code = 'EN-TECH-C4');

INSERT INTO doc_certification (document_id, numero_fiche, niveau)
SELECT d.id, c.numero_fiche, c.niveau_code
FROM doc_document d
JOIN rncp_certification c ON c.numero_fiche IN ('EN-TECH-5E','EN-TECH-4E','EN-TECH-3E')
WHERE d.code = 'EN-TECH-C4'
ON DUPLICATE KEY UPDATE niveau = VALUES(niveau);

-- 5. Contrôle
SELECT d.code, d.statut, COUNT(dc.numero_fiche) AS certifications
FROM doc_document d
LEFT JOIN doc_certification dc ON dc.document_id = d.id
GROUP BY d.id, d.code, d.statut;
