-- ---------------------------------------------------------------------------
-- 024 : connaissances officielles du programme de technologie
-- Reprises mot pour mot du BO n° 9 du 29/02/2024, rattachées au thème
-- (T1, T2, T3) et au sous-thème dont elles relèvent. Aucune interprétation.
-- Rejouable : la table est créée si elle manque, rien n est supprimé.
-- ---------------------------------------------------------------------------

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS ref_connaissance (
  id        INT UNSIGNED NOT NULL AUTO_INCREMENT,
  bloc_id   INT NOT NULL,
  groupe    VARCHAR(160) NOT NULL DEFAULT '',
  libelle   VARCHAR(512) NOT NULL,
  ordre     SMALLINT UNSIGNED NOT NULL DEFAULT 10,
  origine   ENUM('bo','saisie') NOT NULL DEFAULT 'bo',
  cree_le   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_connaissance (bloc_id, groupe, ordre)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SELECT COUNT(*) AS connaissances FROM ref_connaissance;
