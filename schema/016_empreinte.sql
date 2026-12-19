-- ---------------------------------------------------------------------------
-- 016 : deux certifications peuvent partager le même fichier PDF
-- L empreinte SHA-256 était déclarée UNIQUE sur doc_document, ce qui faisait
-- échouer la reprise des REAC déjà déposés dès que deux fiches pointaient vers
-- le même fichier (même REAC importé deux fois). L empreinte redevient un
-- simple index : elle sert à repérer les doublons, pas à les interdire.
-- Rejouable : chaque modification est conditionnée à l état du schéma.
-- ---------------------------------------------------------------------------

SET NAMES utf8mb4;

SET @a_retirer := (
  SELECT COUNT(*) FROM information_schema.statistics
   WHERE table_schema = DATABASE() AND table_name = 'doc_document'
     AND index_name = 'uq_doc_sha' AND non_unique = 0
);
SET @q := IF(@a_retirer > 0, 'ALTER TABLE doc_document DROP INDEX uq_doc_sha', 'DO 0');
PREPARE s FROM @q; EXECUTE s; DEALLOCATE PREPARE s;

SET @a_ajouter := (
  SELECT COUNT(*) FROM information_schema.statistics
   WHERE table_schema = DATABASE() AND table_name = 'doc_document'
     AND index_name = 'idx_doc_sha'
);
SET @q := IF(@a_ajouter = 0, 'ALTER TABLE doc_document ADD INDEX idx_doc_sha (file_sha256)', 'DO 0');
PREPARE s FROM @q; EXECUTE s; DEALLOCATE PREPARE s;

-- Reprise des REAC encore absents de la bibliothèque, sans blocage sur l empreinte
INSERT INTO doc_document (id, source, code, titre, fichier, file_sha256, nb_pages, parser_version, statut, message, created_at)
SELECT id, 'rncp', numero_fiche, CONCAT('REAC ', numero_fiche), fichier, file_sha256, nb_pages, parser_version, statut, message, created_at
  FROM reac_document r
 WHERE NOT EXISTS (SELECT 1 FROM doc_document d WHERE d.id = r.id);

INSERT INTO doc_certification (document_id, numero_fiche)
SELECT id, numero_fiche FROM reac_document r
 WHERE NOT EXISTS (
   SELECT 1 FROM doc_certification dc WHERE dc.document_id = r.id AND dc.numero_fiche = r.numero_fiche
 );

SELECT COUNT(*) AS documents, COUNT(DISTINCT file_sha256) AS empreintes FROM doc_document;
