-- 009 : volume de formation et parts par competence
-- Aucune valeur n est ecrite a l installation : volume_heures reste NULL tant que
-- l operateur ne saisit rien, et l ecran affiche 600 h comme simple defaut de calcul.
-- Mode principal : volume total saisi, reparti au prorata.
-- Modes secondaires : 'reac' (savoir-faire + savoirs) et 'epreuve' (durees d epreuve des blocs).

ALTER TABLE rncp_certification
  ADD COLUMN volume_heures DECIMAL(6,1) NULL DEFAULT NULL,
  ADD COLUMN volume_mode   ENUM('heures','reac','epreuve') NOT NULL DEFAULT 'heures';

ALTER TABLE rncp_competence
  ADD COLUMN poids_manuel DECIMAL(6,2) NULL DEFAULT NULL;

ALTER TABLE ref_competence_etiquette
  ADD COLUMN part_manuel DECIMAL(5,2) NULL DEFAULT NULL;

