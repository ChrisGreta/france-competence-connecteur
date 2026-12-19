-- ---------------------------------------------------------------------------
-- 013 : l'onglet Documents lit les REAC réellement déposés
-- La branche RNCP de la vue ne dépend plus de la recopie doc_document /
-- doc_certification : elle part de reac_document, seule source de vérité des
-- fichiers déjà téléchargés (tmp/CODE_RNCP/reac.pdf).
-- Rejouable : CREATE OR REPLACE VIEW.
-- ---------------------------------------------------------------------------

SET NAMES utf8mb4;

CREATE OR REPLACE VIEW doc_v_catalogue AS
SELECT 'education_nationale' AS source,
       m.matiere              AS groupe,
       m.ordre                AS ordre_groupe,
       d.code                 AS code,
       d.titre                AS titre,
       d.reference            AS reference,
       d.date_publication     AS date_publication,
       d.url_officielle       AS url_officielle,
       d.fichier              AS fichier,
       d.file_sha256          AS file_sha256,
       d.statut               AS statut,
       m.niveau_application   AS niveau_application,
       d.id                   AS document_id,
       NULL                   AS numero_fiche
  FROM doc_document d
  JOIN doc_matiere m ON m.document_id = d.id
 WHERE d.source = 'education_nationale'
UNION ALL
SELECT 'rncp' AS source,
       r.numero_fiche AS groupe,
       0 AS ordre_groupe,
       CONCAT('REAC ', r.numero_fiche) AS code,
       CONCAT('REAC ', COALESCE(NULLIF(TRIM(c.intitule), ''), r.numero_fiche)) AS titre,
       NULL AS reference,
       NULL AS date_publication,
       NULL AS url_officielle,
       r.fichier AS fichier,
       r.file_sha256 AS file_sha256,
       r.statut AS statut,
       NULL AS niveau_application,
       r.id AS document_id,
       r.numero_fiche AS numero_fiche
  FROM reac_document r
  LEFT JOIN rncp_certification c ON c.numero_fiche = r.numero_fiche;

-- Contrôle : ce que l'onglet doit maintenant afficher
SELECT source, COUNT(*) AS documents
FROM doc_v_catalogue
GROUP BY source
ORDER BY source;
