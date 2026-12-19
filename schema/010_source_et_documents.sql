-- ---------------------------------------------------------------------------
-- 010 : provenance des référentiels
-- Ajoute la source sur les certifications et crée les trois certifications
-- du programme de technologie du cycle 4. Aucune autre table n'est modifiée.
-- La partie documentaire est traitée par le script 011.
-- Base : MariaDB 11.x, préfixes rncp_, reac_, audit_
-- Rejouable : une colonne déjà présente est ignorée par l'installateur.
-- ---------------------------------------------------------------------------

SET NAMES utf8mb4;

ALTER TABLE rncp_certification
  ADD COLUMN source ENUM('rncp','education_nationale') NOT NULL DEFAULT 'rncp' AFTER numero_fiche,
  ADD COLUMN famille VARCHAR(32) NULL AFTER source,
  ADD KEY idx_rc_source (source);

INSERT INTO rncp_certification (numero_fiche, source, famille, intitule, intitule_court, type_intitule, niveau_code, niveau_libelle, actif)
VALUES
  ('EN-TECH-5E', 'education_nationale', 'technologie', 'Technologie - cycle 4 - cinquième', 'Technologie 5e', 'Programme scolaire', '5E', 'Cinquième', 'ACTIVE'),
  ('EN-TECH-4E', 'education_nationale', 'technologie', 'Technologie - cycle 4 - quatrième', 'Technologie 4e', 'Programme scolaire', '4E', 'Quatrième', 'ACTIVE'),
  ('EN-TECH-3E', 'education_nationale', 'technologie', 'Technologie - cycle 4 - troisième', 'Technologie 3e', 'Programme scolaire', '3E', 'Troisième', 'ACTIVE')
ON DUPLICATE KEY UPDATE
  source = VALUES(source),
  famille = VALUES(famille),
  intitule = VALUES(intitule);

SELECT 'certifications' AS objet, source, COUNT(*) AS nb
FROM rncp_certification
GROUP BY source;
