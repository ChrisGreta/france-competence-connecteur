-- Enrichissement issu de l export XML v4.1 (champs absents du CSV).
-- Tous les champs sont nullables : l import CSV reste la reference, l XML complete.

ALTER TABLE rncp_certification
    ADD COLUMN etat_fiche VARCHAR(64) NULL AFTER actif,
    ADD COLUMN objectifs_contexte MEDIUMTEXT NULL,
    ADD COLUMN activites_visees MEDIUMTEXT NULL,
    ADD COLUMN capacites_attestees MEDIUMTEXT NULL,
    ADD COLUMN secteurs_activite MEDIUMTEXT NULL,
    ADD COLUMN type_emploi_accessibles MEDIUMTEXT NULL,
    ADD COLUMN reglementations_activites MEDIUMTEXT NULL,
    ADD COLUMN niveau_maitrise VARCHAR(255) NULL,
    ADD COLUMN duree_enregistrement_mois INT NULL,
    ADD COLUMN duree_validite_mois INT NULL,
    ADD COLUMN modalites_renouvellement MEDIUMTEXT NULL,
    ADD COLUMN validation_partielle_perimetre TEXT NULL,
    ADD COLUMN prerequis_entree TEXT NULL,
    ADD COLUMN prerequis_validation TEXT NULL,
    ADD COLUMN date_publication DATE NULL,
    ADD COLUMN date_limite_delivrance DATE NULL,
    ADD COLUMN lien_url_description VARCHAR(1024) NULL;

ALTER TABLE rncp_bloc
    ADD COLUMN activites_visees MEDIUMTEXT NULL AFTER libelle,
    ADD COLUMN liste_competences MEDIUMTEXT NULL AFTER activites_visees,
    ADD COLUMN prerequis_entree TEXT NULL,
    ADD COLUMN prerequis_validation TEXT NULL;

CREATE TABLE IF NOT EXISTS rncp_idcc (
    numero_fiche VARCHAR(16) NOT NULL,
    code VARCHAR(32) NOT NULL,
    libelle VARCHAR(512) NULL,
    PRIMARY KEY (numero_fiche, code),
    CONSTRAINT fk_ridcc_cert FOREIGN KEY (numero_fiche) REFERENCES rncp_certification(numero_fiche) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS rncp_partenaire (
    numero_fiche VARCHAR(16) NOT NULL,
    nom VARCHAR(512) NOT NULL,
    siret VARCHAR(32) NULL,
    PRIMARY KEY (numero_fiche, nom),
    CONSTRAINT fk_rpart_cert FOREIGN KEY (numero_fiche) REFERENCES rncp_certification(numero_fiche) ON DELETE CASCADE
) ENGINE=InnoDB;
