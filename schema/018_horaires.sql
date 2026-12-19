-- ---------------------------------------------------------------------------
-- 018 : horaires officiels par matière et par niveau
-- Source : arrêté du 19 mai 2015 modifié par l arrêté du 10 mars 2026,
-- volumes horaires hebdomadaires du cycle 4, 36 semaines de classe.
-- Sert uniquement de valeur prévisionnelle aux certifications dont la source
-- est « education_nationale ». Aucun effet sur le calcul RNCP.
-- Rejouable.
-- ---------------------------------------------------------------------------

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS ref_horaire (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  source         ENUM('rncp','education_nationale') NOT NULL DEFAULT 'education_nationale',
  niveau_code    VARCHAR(32) NOT NULL,
  matiere        VARCHAR(96) NOT NULL,
  heures_hebdo   DECIMAL(4,2) NOT NULL,
  semaines       SMALLINT UNSIGNED NOT NULL DEFAULT 36,
  heures_annuelles DECIMAL(6,1) GENERATED ALWAYS AS (heures_hebdo * semaines) STORED,
  reference      VARCHAR(255) NULL,
  millesime      VARCHAR(8) NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_horaire (niveau_code, matiere)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO ref_horaire (niveau_code, matiere, heures_hebdo, semaines, reference, millesime)
SELECT v.niveau, v.matiere, v.heures, 36,
       'Arrêté du 19 mai 2015 modifié — arrêté du 10 mars 2026, annexe 2', '2026'
  FROM (
  SELECT 'EN-TECH-5E' AS niveau, 'Technologie' AS matiere, 1.5 AS heures
  UNION ALL SELECT 'EN-TECH-4E', 'Technologie', 1.5
  UNION ALL SELECT 'EN-TECH-3E', 'Technologie', 1.5
  UNION ALL SELECT 'EN-TECH-5E', 'Français', 4.5
  UNION ALL SELECT 'EN-TECH-4E', 'Français', 4.5
  UNION ALL SELECT 'EN-TECH-3E', 'Français', 4.0
  UNION ALL SELECT 'EN-TECH-5E', 'Mathématiques', 3.5
  UNION ALL SELECT 'EN-TECH-4E', 'Mathématiques', 3.5
  UNION ALL SELECT 'EN-TECH-3E', 'Mathématiques', 3.5
  UNION ALL SELECT 'EN-TECH-5E', 'Histoire-géographie-EMC', 3.0
  UNION ALL SELECT 'EN-TECH-4E', 'Histoire-géographie-EMC', 3.0
  UNION ALL SELECT 'EN-TECH-3E', 'Histoire-géographie-EMC', 3.5
  UNION ALL SELECT 'EN-TECH-5E', 'Sciences de la vie et de la Terre', 1.5
  UNION ALL SELECT 'EN-TECH-4E', 'Sciences de la vie et de la Terre', 1.5
  UNION ALL SELECT 'EN-TECH-3E', 'Sciences de la vie et de la Terre', 1.5
  UNION ALL SELECT 'EN-TECH-5E', 'Physique-chimie', 1.5
  UNION ALL SELECT 'EN-TECH-4E', 'Physique-chimie', 1.5
  UNION ALL SELECT 'EN-TECH-3E', 'Physique-chimie', 1.5
  ) v
 WHERE NOT EXISTS (
   SELECT 1 FROM ref_horaire h WHERE h.niveau_code = v.niveau AND h.matiere = v.matiere
 );

SELECT niveau_code, matiere, heures_hebdo, heures_annuelles FROM ref_horaire ORDER BY niveau_code, matiere;
