-- ---------------------------------------------------------------------------
-- 012 : catalogue documentaire de l'onglet « Documents »
-- Range les PDF par source (rncp / education_nationale) puis par matière.
-- Un même PDF peut couvrir plusieurs matières (annexe 3 du BO du 30/07/2020).
-- Rejouable : install.php peut relancer le script sans doublon.
-- ---------------------------------------------------------------------------

SET NAMES utf8mb4;

-- 1. Un document peut être référencé avant d'être téléchargé -----------------
ALTER TABLE doc_document
  MODIFY COLUMN statut ENUM('annonce','brut','parse','partiel','erreur') NOT NULL DEFAULT 'annonce';

ALTER TABLE doc_document
  ADD COLUMN cycle VARCHAR(16) NULL AFTER titre,
  ADD COLUMN nature VARCHAR(32) NULL AFTER cycle;

-- 2. Table de correspondance document <-> matière ----------------------------
CREATE TABLE IF NOT EXISTS doc_matiere (
  document_id        INT NOT NULL,
  matiere            VARCHAR(64) NOT NULL,
  niveau_application VARCHAR(64) NULL,
  ordre              INT NOT NULL DEFAULT 0,
  PRIMARY KEY (document_id, matiere),
  KEY idx_dm_matiere (matiere),
  CONSTRAINT fk_dm_doc FOREIGN KEY (document_id) REFERENCES doc_document(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- 3. Programmes du cycle 4 : le socle commun 2020, partagé par 9 matières ----
INSERT INTO doc_document (source, code, titre, cycle, nature, organisme, reference, date_publication, url_officielle, millesime, statut)
SELECT 'education_nationale', 'EN-C4-2020',
       'Programme du cycle 4 — annexe 3 (toutes disciplines, hors français, mathématiques et technologie)',
       'cycle 4', 'programme',
       'Ministère de l''Éducation nationale',
       'BO n° 31 du 30 juillet 2020 — arrêté du 17-07-2020',
       DATE '2020-07-30',
       'https://cache.media.education.gouv.fr/file/31/89/1/ensel714_annexe3_1312891.pdf',
       '2020', 'annonce'
WHERE NOT EXISTS (SELECT 1 FROM doc_document WHERE code = 'EN-C4-2020');

-- Technologie : le programme 2024 remplace la partie technologie du texte 2020
UPDATE doc_document
   SET cycle = 'cycle 4', nature = 'programme'
 WHERE code = 'EN-TECH-C4' AND (cycle IS NULL OR nature IS NULL);

INSERT INTO doc_document (source, code, titre, cycle, nature, organisme, reference, date_publication, url_officielle, millesime, statut)
SELECT * FROM (
  SELECT 'education_nationale' AS source, 'EN-FR-C4-2026' AS code,
         'Programme de français du cycle 4' AS titre, 'cycle 4' AS cycle, 'programme' AS nature,
         'Ministère de l''Éducation nationale' AS organisme,
         'BO n° 10 du 5 mars 2026 — arrêté du 18-02-2026' AS reference,
         DATE '2026-03-05' AS date_publication,
         'https://www.education.gouv.fr/sites/default/files/document/Annexe%201%20%E2%80%93%20Programme%20de%20fran%C3%A7ais%20pour%20le%20cycle%204-480713.pdf' AS url_officielle,
         '2026' AS millesime, 'annonce' AS statut
  UNION ALL SELECT 'education_nationale', 'EN-MATH-C4-2026', 'Programme de mathématiques du cycle 4', 'cycle 4', 'programme',
         'Ministère de l''Éducation nationale', 'BO n° 10 du 5 mars 2026 — arrêté du 18-02-2026', DATE '2026-03-05',
         'https://www.education.gouv.fr/sites/default/files/document/Annexe%202%20%E2%80%93%20Programme%20de%20math%C3%A9matiques%20pour%20le%20cycle%204-480716.pdf', '2026', 'annonce'
  UNION ALL SELECT 'education_nationale', 'EN-EMC-C4-2024', 'Programme d''enseignement moral et civique — cycles 2, 3 et 4', 'cycle 4', 'programme',
         'Ministère de l''Éducation nationale', 'BO n° 24 du 13 juin 2024', DATE '2024-06-13',
         'https://www.education.gouv.fr/sites/default/files/ensel934_annexe_ok.pdf', '2024', 'annonce'
  UNION ALL SELECT 'education_nationale', 'EN-LVE-ANG-C4-2025', 'Programme de langues vivantes — anglais, collège', 'cycle 4', 'programme',
         'Ministère de l''Éducation nationale', 'BO n° 22 du 29 mai 2025', DATE '2025-05-29',
         'https://www.education.gouv.fr/sites/default/files/ensel621_annexe3.pdf', '2025', 'annonce'
) AS src
WHERE NOT EXISTS (SELECT 1 FROM doc_document d WHERE d.code = src.code);

-- 4. Rattachement matière par matière ---------------------------------------
INSERT IGNORE INTO doc_matiere (document_id, matiere, niveau_application, ordre)
SELECT d.id, v.matiere, v.niveau, v.ordre
FROM doc_document d
JOIN (
  SELECT 'EN-C4-2020' AS code, 'Histoire-géographie' AS matiere, '5e, 4e, 3e' AS niveau, 10 AS ordre
  UNION ALL SELECT 'EN-C4-2020', 'Sciences de la vie et de la Terre', '5e, 4e, 3e', 20
  UNION ALL SELECT 'EN-C4-2020', 'Physique-chimie', '5e, 4e, 3e', 30
  UNION ALL SELECT 'EN-C4-2020', 'Arts plastiques', '5e, 4e, 3e', 40
  UNION ALL SELECT 'EN-C4-2020', 'Éducation musicale', '5e, 4e, 3e', 50
  UNION ALL SELECT 'EN-C4-2020', 'Éducation physique et sportive', '5e, 4e, 3e', 60
  UNION ALL SELECT 'EN-C4-2020', 'Histoire des arts', '5e, 4e, 3e', 70
  UNION ALL SELECT 'EN-C4-2020', 'Langues et cultures de l''Antiquité', '5e, 4e, 3e', 80
  UNION ALL SELECT 'EN-C4-2020', 'Éducation aux médias et à l''information', '5e, 4e, 3e', 90
  UNION ALL SELECT 'EN-TECH-C4', 'Technologie', '5e, 4e, 3e', 10
  UNION ALL SELECT 'EN-FR-C4-2026', 'Français', '5e à partir de 2026', 10
  UNION ALL SELECT 'EN-MATH-C4-2026', 'Mathématiques', '5e à partir de 2026', 10
  UNION ALL SELECT 'EN-EMC-C4-2024', 'Enseignement moral et civique', '5e, 4e, 3e', 10
  UNION ALL SELECT 'EN-LVE-ANG-C4-2025', 'Langues vivantes', '5e à partir de 2026', 10
) AS v ON v.code = d.code;

-- 5. Vue alimentant l'onglet : une ligne = une matière pour un document ------
CREATE OR REPLACE VIEW doc_v_catalogue AS
SELECT d.source,
       m.matiere            AS groupe,
       m.ordre              AS ordre_groupe,
       d.code,
       d.titre,
       d.reference,
       d.date_publication,
       d.url_officielle,
       d.fichier,
       d.file_sha256,
       d.statut,
       m.niveau_application,
       d.id                 AS document_id,
       NULL                 AS numero_fiche
  FROM doc_document d
  JOIN doc_matiere m ON m.document_id = d.id
 WHERE d.source = 'education_nationale'
UNION ALL
SELECT 'rncp', c.numero_fiche, 0, d.code, d.titre, d.reference, d.date_publication,
       d.url_officielle, d.fichier, d.file_sha256, d.statut, dc.niveau, d.id, dc.numero_fiche
  FROM doc_document d
  JOIN doc_certification dc ON dc.document_id = d.id
  JOIN rncp_certification c ON c.numero_fiche = dc.numero_fiche
 WHERE d.source = 'rncp';

-- 6. Contrôle : ce que verra l'onglet
SELECT source, groupe, COUNT(*) AS documents, SUM(statut = 'brut' OR statut = 'parse') AS telecharges
FROM doc_v_catalogue
GROUP BY source, groupe
ORDER BY source DESC, ordre_groupe, groupe;
