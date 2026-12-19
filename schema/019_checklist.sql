-- ---------------------------------------------------------------------------
-- 019 : check-lists des compétences du programme
-- Le bulletin officiel ne publie ni critères ni savoir-faire ni savoirs pour la
-- technologie : ces listes sont donc saisies par l équipe, compétence par
-- compétence, et propre à chaque niveau (5e, 4e, 3e).
-- Aucune table RNCP n est modifiée. Rejouable.
-- ---------------------------------------------------------------------------

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS ref_checklist (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  competence_id  INT NOT NULL,
  niveau_code    VARCHAR(32) NOT NULL,
  type           ENUM('critere','savoir_faire','savoir') NOT NULL,
  libelle        VARCHAR(512) NOT NULL,
  ordre          SMALLINT UNSIGNED NOT NULL DEFAULT 10,
  cree_le        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_checklist (competence_id, niveau_code, type, libelle),
  KEY idx_checklist (competence_id, niveau_code, type, ordre)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SELECT COUNT(*) AS entrees FROM ref_checklist;
