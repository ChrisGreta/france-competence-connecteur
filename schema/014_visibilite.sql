-- ---------------------------------------------------------------------------
-- 014 : aucun document ne peut disparaître de l'onglet
-- - le programme de technologie est recréé s'il manque, et rattaché aux trois
--   certifications 5e/4e/3e ;
-- - toute matière absente est complétée (Technologie pour EN-TECH, sinon
--   « Non classé »), pour qu'une jointure ne puisse plus masquer un document ;
-- - la vue passe en LEFT JOIN.
-- Rejouable.
-- ---------------------------------------------------------------------------

SET NAMES utf8mb4;

INSERT INTO doc_document (source, code, titre, cycle, nature, organisme, reference, date_publication, url_officielle, millesime, statut)
SELECT 'education_nationale', 'EN-TECH-C4', 'Programme de technologie du cycle 4', 'cycle 4', 'programme',
       'Ministère de l''Éducation nationale', 'BO n° 9 du 29 février 2024', DATE '2024-02-29',
       'https://www.education.gouv.fr/sites/default/files/document/Annexe%20%E2%80%94%20Programme%20de%20technologie%20du%20cycle%204-368016.pdf',
       '2024', 'brut'
WHERE NOT EXISTS (SELECT 1 FROM doc_document WHERE code = 'EN-TECH-C4');

INSERT INTO doc_certification (document_id, numero_fiche, niveau)
SELECT d.id, c.numero_fiche, c.niveau_code
  FROM doc_document d
  JOIN rncp_certification c ON c.numero_fiche IN ('EN-TECH-5E', 'EN-TECH-4E', 'EN-TECH-3E')
 WHERE d.code = 'EN-TECH-C4'
ON DUPLICATE KEY UPDATE niveau = VALUES(niveau);

INSERT IGNORE INTO doc_matiere (document_id, matiere, niveau_application, ordre)
SELECT d.id,
       CASE WHEN d.code LIKE 'EN-TECH%' THEN 'Technologie' ELSE 'Non classé' END,
       'cycle 4',
       CASE WHEN d.code LIKE 'EN-TECH%' THEN 10 ELSE 900 END
  FROM doc_document d
 WHERE d.source = 'education_nationale'
   AND NOT EXISTS (SELECT 1 FROM doc_matiere m WHERE m.document_id = d.id);

CREATE OR REPLACE VIEW doc_v_catalogue AS
SELECT d.source                                 AS source,
       COALESCE(m.matiere, 'Non classé')        AS groupe,
       COALESCE(m.ordre, 900)                   AS ordre_groupe,
       d.code                                   AS code,
       d.titre                                  AS titre,
       d.reference                              AS reference,
       d.date_publication                       AS date_publication,
       d.url_officielle                         AS url_officielle,
       d.fichier                                AS fichier,
       d.file_sha256                            AS file_sha256,
       d.statut                                 AS statut,
       COALESCE(m.niveau_application, 'cycle 4') AS niveau_application,
       d.id                                     AS document_id,
       NULL                                     AS numero_fiche
  FROM doc_document d
  LEFT JOIN doc_matiere m ON m.document_id = d.id
 WHERE d.source = 'education_nationale'
UNION ALL
SELECT 'rncp',
       r.numero_fiche,
       0,
       CONCAT('REAC ', r.numero_fiche),
       CONCAT('REAC ', COALESCE(NULLIF(TRIM(c.intitule), ''), r.numero_fiche)),
       NULL, NULL, NULL,
       r.fichier, r.file_sha256, r.statut,
       NULL, r.id, r.numero_fiche
  FROM reac_document r
  LEFT JOIN rncp_certification c ON c.numero_fiche = r.numero_fiche;

SELECT source, groupe, code, statut FROM doc_v_catalogue ORDER BY source, ordre_groupe, code;
