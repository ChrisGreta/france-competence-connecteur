-- Correctif de structure : cle metier sur les correspondances.
ALTER TABLE rncp_correspondance
    MODIFY ancienne_certif VARCHAR(16) NOT NULL DEFAULT '',
    MODIFY nouvelle_certif VARCHAR(16) NOT NULL DEFAULT '',
    ADD PRIMARY KEY (numero_fiche, ancienne_certif, nouvelle_certif);
