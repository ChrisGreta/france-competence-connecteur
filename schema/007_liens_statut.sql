-- Etat explicite des rapprochements RNCP / REAC. Un lien refuse n est plus
-- supprime : il reste consultable et peut etre retabli depuis l ecran Liens.
-- L installateur rejoue tous les scripts et ignore les colonnes et index deja
-- presents (erreurs 1060 et 1061), donc le script est rejouable.

ALTER TABLE reac_lien ADD COLUMN statut ENUM('attente','valide','refuse') NOT NULL DEFAULT 'attente';
ALTER TABLE reac_lien ADD KEY idx_lien_statut (statut);
UPDATE reac_lien SET statut = 'valide' WHERE valide = 1 AND statut <> 'valide';

CREATE OR REPLACE VIEW v_lien_a_valider AS
SELECT l.id, l.methode, l.score, l.cree_le,
       c.numero_fiche, c.libelle AS competence_rncp, b.code AS bloc_code,
       rc.numero AS numero_reac, rc.libelle AS competence_reac,
       d.millesime, d.date_maj
FROM reac_lien l
JOIN rncp_competence c ON c.id = l.competence_id
JOIN rncp_bloc b ON b.id = c.bloc_id
JOIN reac_competence rc ON rc.id = l.reac_competence_id
JOIN reac_document d ON d.id = rc.reac_document_id
WHERE l.statut = 'attente';
