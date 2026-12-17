-- Empreintes du complement XML : une fiche ou un bloc dont l empreinte n a pas
-- change n est plus reecrit. L installateur rejoue tous les scripts et ignore
-- les colonnes deja presentes (erreur 1060), donc le script est rejouable.

ALTER TABLE rncp_certification ADD COLUMN xml_hash CHAR(64) NULL;
ALTER TABLE rncp_bloc ADD COLUMN xml_hash CHAR(64) NULL;
