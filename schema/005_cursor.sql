-- Curseur de reprise pour les imports longs (complement XML par tranches).
-- Une seule ligne par source ; l empreinte SHA-256 de l archive invalide le curseur
-- quand un nouvel export parait.

CREATE TABLE IF NOT EXISTS audit_curseur (
    source VARCHAR(40) NOT NULL,
    empreinte CHAR(64) NOT NULL,
    position INT UNSIGNED NOT NULL DEFAULT 0,
    total INT UNSIGNED NULL,
    fini TINYINT(1) NOT NULL DEFAULT 0,
    maj DATETIME NOT NULL,
    PRIMARY KEY (source)
) ENGINE=InnoDB;
