-- ---------------------------------------------------------------------------
-- 020 : distinguer l officiel de la saisie
-- Le buffer ne stocke que des textes officiels ; une check-list saisie à la
-- main reste possible mais doit être identifiable comme telle.
-- Rejouable.
-- ---------------------------------------------------------------------------

SET NAMES utf8mb4;

SET @col := (SELECT COUNT(*) FROM information_schema.COLUMNS
              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ref_checklist' AND COLUMN_NAME = 'origine');
SET @q := IF(@col = 0,
  "ALTER TABLE ref_checklist ADD COLUMN origine ENUM('bo','saisie') NOT NULL DEFAULT 'saisie' AFTER type",
  'DO 0');
PREPARE s FROM @q; EXECUTE s; DEALLOCATE PREPARE s;

SET @col2 := (SELECT COUNT(*) FROM information_schema.COLUMNS
              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ref_checklist' AND COLUMN_NAME = 'source');
SET @q2 := IF(@col2 = 0,
  'ALTER TABLE ref_checklist ADD COLUMN source VARCHAR(255) NULL AFTER libelle',
  'DO 0');
PREPARE s2 FROM @q2; EXECUTE s2; DEALLOCATE PREPARE s2;

SELECT origine, COUNT(*) AS lignes FROM ref_checklist GROUP BY origine;
