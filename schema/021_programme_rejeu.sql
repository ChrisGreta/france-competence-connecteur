-- ---------------------------------------------------------------------------
-- 021 : rejeu du découpage du programme de technologie
-- Le script 015 avait été marqué appliqué alors que son insertion avait échoué
-- (erreur 1062 sur uq_rcomp) : la base n a gardé qu une seule compétence.
-- Ce script reprend mot pour mot les trois thèmes et les neuf compétences de
-- fin de cycle du BO n° 9 du 29/02/2024, sans rien réécrire d existant.
-- La table ref_programme_rejeu sert de témoin : sa création force l exécution.
-- Rejouable.
-- ---------------------------------------------------------------------------

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS ref_programme_rejeu (
  id TINYINT UNSIGNED NOT NULL DEFAULT 1,
  joue_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


INSERT INTO rncp_bloc (numero_fiche, code, libelle, ordre)
SELECT f.fiche, t.code, t.libelle, t.ordre
  FROM (SELECT 'EN-TECH-5E' AS fiche UNION ALL SELECT 'EN-TECH-4E' UNION ALL SELECT 'EN-TECH-3E') f
  JOIN (
        SELECT 'T1' AS code, 'Les objets et les systèmes techniques : leurs usages et leurs interactions à découvrir et à analyser' AS libelle, 10 AS ordre
        UNION ALL
        SELECT 'T2' AS code, 'Structure, fonctionnement, comportement : des objets et des systèmes techniques à comprendre' AS libelle, 20 AS ordre
        UNION ALL
        SELECT 'T3' AS code, 'Création, conception, réalisation, innovations : des objets à concevoir et à réaliser' AS libelle, 30 AS ordre
  ) t
 WHERE NOT EXISTS (SELECT 1 FROM rncp_bloc b WHERE b.numero_fiche = f.fiche AND CONVERT(b.code USING utf8mb4) = t.code)
ON DUPLICATE KEY UPDATE libelle = VALUES(libelle);

INSERT INTO rncp_competence (numero_fiche, bloc_id, ordre, libelle)
SELECT b.numero_fiche, b.id, k.ordre, k.libelle
  FROM rncp_bloc b
  JOIN (
        SELECT 'T1' AS code, 1 AS ordre, 'Décrire les liens entre usages et évolutions technologiques des objets et des systèmes techniques' AS libelle
        UNION ALL
        SELECT 'T1' AS code, 2 AS ordre, 'Décrire les interactions entre un objet ou un système technique, son environnement et les utilisateurs' AS libelle
        UNION ALL
        SELECT 'T1' AS code, 3 AS ordre, 'Caractériser et choisir un objet ou un système technique selon différents critères' AS libelle
        UNION ALL
        SELECT 'T2' AS code, 1 AS ordre, 'Décrire et caractériser l’organisation interne d’un objet ou d’un système technique et ses échanges avec son environnement (énergies, données)' AS libelle
        UNION ALL
        SELECT 'T2' AS code, 2 AS ordre, 'Identifier un dysfonctionnement d’un objet technique et y remédier' AS libelle
        UNION ALL
        SELECT 'T2' AS code, 3 AS ordre, 'Comprendre et modifier un programme associé à une fonctionnalité d’un objet ou d’un système technique' AS libelle
        UNION ALL
        SELECT 'T3' AS code, 1 AS ordre, 'Imaginer, concevoir et réaliser une ou des solutions en réponse à un besoin, à des exigences (de développement durable, par exemple) ou à la nécessité d’améliorations dans une démarche de créativité' AS libelle
        UNION ALL
        SELECT 'T3' AS code, 2 AS ordre, 'Valider les solutions techniques par des simulations ou par des protocoles de tests' AS libelle
        UNION ALL
        SELECT 'T3' AS code, 3 AS ordre, 'Concevoir, écrire, tester et mettre au point un programme' AS libelle
  ) k ON CONVERT(b.code USING utf8mb4) = k.code
 WHERE b.numero_fiche IN ('EN-TECH-5E', 'EN-TECH-4E', 'EN-TECH-3E')
   AND NOT EXISTS (
       SELECT 1 FROM rncp_competence c
        WHERE c.numero_fiche = b.numero_fiche AND c.bloc_id = b.id AND CONVERT(c.libelle USING utf8mb4) = k.libelle
   )
ON DUPLICATE KEY UPDATE libelle = VALUES(libelle);

UPDATE doc_document SET statut = 'parse' WHERE code = 'EN-TECH-C4';

SELECT b.numero_fiche, COUNT(DISTINCT b.id) AS themes, COUNT(k.id) AS competences
  FROM rncp_bloc b
  LEFT JOIN rncp_competence k ON k.bloc_id = b.id
 WHERE b.numero_fiche IN ('EN-TECH-5E','EN-TECH-4E','EN-TECH-3E')
 GROUP BY b.numero_fiche;

REPLACE INTO ref_programme_rejeu (id, joue_le) VALUES (1, NOW());
