-- Anexă: scriptul SQL complet (MySQL / MariaDB). Se aplică automat cu `php bin/migrate.php`.

-- Schema bazei de date "Muzeu virtual" (MySQL 8 / MariaDB 10.6+, InnoDB, utf8mb4).

CREATE TABLE utilizatori (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nume VARCHAR(80) NOT NULL,
    email VARCHAR(190) NOT NULL,
    parola_hash VARCHAR(255) NOT NULL,
    rol VARCHAR(16) NOT NULL DEFAULT 'vizitator',
    creat_la DATETIME NOT NULL,
    CONSTRAINT uq_utilizatori_email UNIQUE (email),
    CONSTRAINT ck_utilizatori_rol CHECK (rol IN ('vizitator', 'curator', 'admin'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE epoci (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nume VARCHAR(80) NOT NULL,
    slug VARCHAR(80) NOT NULL,
    an_start INT NOT NULL,
    an_sfarsit INT NOT NULL,
    descriere TEXT NULL,
    CONSTRAINT uq_epoci_nume UNIQUE (nume),
    CONSTRAINT uq_epoci_slug UNIQUE (slug),
    CONSTRAINT ck_epoci_interval CHECK (an_start <= an_sfarsit)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE localitati (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nume VARCHAR(100) NOT NULL,
    regiune VARCHAR(100) NULL,
    tara VARCHAR(80) NOT NULL DEFAULT 'Republica Moldova',
    latitudine DECIMAL(9,6) NULL,
    longitudine DECIMAL(9,6) NULL,
    titlu_wikipedia VARCHAR(150) NULL,
    CONSTRAINT uq_localitati_nume UNIQUE (nume)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE exponate (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    titlu VARCHAR(200) NOT NULL,
    descriere TEXT NOT NULL,
    data_text VARCHAR(80) NOT NULL,
    an_start INT NOT NULL,
    an_sfarsit INT NOT NULL,
    data_precizie VARCHAR(12) NOT NULL,
    data_circa TINYINT(1) NOT NULL DEFAULT 0,
    epoca_id INT UNSIGNED NOT NULL,
    localitate_id INT UNSIGNED NULL,
    curator_id INT UNSIGNED NOT NULL,
    stare VARCHAR(10) NOT NULL DEFAULT 'draft',
    vizualizari INT UNSIGNED NOT NULL DEFAULT 0,
    creat_la DATETIME NOT NULL,
    actualizat_la DATETIME NOT NULL,
    CONSTRAINT fk_exponate_epoca FOREIGN KEY (epoca_id) REFERENCES epoci (id) ON DELETE RESTRICT,
    CONSTRAINT fk_exponate_localitate FOREIGN KEY (localitate_id) REFERENCES localitati (id) ON DELETE RESTRICT,
    CONSTRAINT fk_exponate_curator FOREIGN KEY (curator_id) REFERENCES utilizatori (id) ON DELETE RESTRICT,
    CONSTRAINT ck_exponate_stare CHECK (stare IN ('draft', 'publicat')),
    CONSTRAINT ck_exponate_interval CHECK (an_start <= an_sfarsit),
    CONSTRAINT ck_exponate_precizie CHECK (data_precizie IN ('an', 'deceniu', 'secol', 'mileniu', 'interval'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE INDEX ix_exponate_cronologie ON exponate (stare, an_start, an_sfarsit);
CREATE INDEX ix_exponate_epoca ON exponate (epoca_id);
CREATE INDEX ix_exponate_localitate ON exponate (localitate_id);
CREATE INDEX ix_exponate_curator ON exponate (curator_id);

CREATE TABLE imagini (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    exponat_id INT UNSIGNED NOT NULL,
    fisier VARCHAR(64) NOT NULL,
    nume_original VARCHAR(255) NOT NULL,
    mime VARCHAR(40) NOT NULL,
    dimensiune INT UNSIGNED NOT NULL,
    latime INT UNSIGNED NOT NULL,
    inaltime INT UNSIGNED NOT NULL,
    text_alternativ VARCHAR(255) NOT NULL,
    principala TINYINT(1) NOT NULL DEFAULT 0,
    creat_la DATETIME NOT NULL,
    CONSTRAINT uq_imagini_fisier UNIQUE (fisier),
    CONSTRAINT fk_imagini_exponat FOREIGN KEY (exponat_id) REFERENCES exponate (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE INDEX ix_imagini_exponat ON imagini (exponat_id);

CREATE TABLE metadate (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    exponat_id INT UNSIGNED NOT NULL,
    element VARCHAR(16) NOT NULL,
    valoare VARCHAR(1000) NOT NULL,
    limba VARCHAR(12) NULL,
    CONSTRAINT fk_metadate_exponat FOREIGN KEY (exponat_id) REFERENCES exponate (id) ON DELETE CASCADE,
    CONSTRAINT ck_metadate_element CHECK (element IN ('title', 'creator', 'subject', 'description', 'publisher', 'contributor', 'date', 'type', 'format', 'identifier', 'source', 'language', 'relation', 'coverage', 'rights'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE INDEX ix_metadate_exponat ON metadate (exponat_id, element);

CREATE TABLE comentarii (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    exponat_id INT UNSIGNED NOT NULL,
    utilizator_id INT UNSIGNED NOT NULL,
    text VARCHAR(1000) NOT NULL,
    creat_la DATETIME NOT NULL,
    CONSTRAINT fk_comentarii_exponat FOREIGN KEY (exponat_id) REFERENCES exponate (id) ON DELETE CASCADE,
    CONSTRAINT fk_comentarii_utilizator FOREIGN KEY (utilizator_id) REFERENCES utilizatori (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE INDEX ix_comentarii_exponat ON comentarii (exponat_id, creat_la);
CREATE INDEX ix_comentarii_utilizator ON comentarii (utilizator_id, creat_la);

CREATE TABLE etichete (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nume VARCHAR(60) NOT NULL,
    CONSTRAINT uq_etichete_nume UNIQUE (nume)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Relația many-to-many dintre exponate și etichete (elementul dc:subject).
CREATE TABLE exponat_eticheta (
    exponat_id INT UNSIGNED NOT NULL,
    eticheta_id INT UNSIGNED NOT NULL,
    PRIMARY KEY (exponat_id, eticheta_id),
    CONSTRAINT fk_ee_exponat FOREIGN KEY (exponat_id) REFERENCES exponate (id) ON DELETE CASCADE,
    CONSTRAINT fk_ee_eticheta FOREIGN KEY (eticheta_id) REFERENCES etichete (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE INDEX ix_ee_eticheta ON exponat_eticheta (eticheta_id);

-- Tokenuri pentru API: în baza de date se păstrează doar hash-ul SHA-256.
CREATE TABLE tokenuri_api (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    utilizator_id INT UNSIGNED NOT NULL,
    nume VARCHAR(80) NOT NULL,
    token_hash CHAR(64) NOT NULL,
    creat_la DATETIME NOT NULL,
    expira_la DATETIME NOT NULL,
    ultima_folosire DATETIME NULL,
    CONSTRAINT uq_tokenuri_hash UNIQUE (token_hash),
    CONSTRAINT fk_tokenuri_utilizator FOREIGN KEY (utilizator_id) REFERENCES utilizatori (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- „Ține-mă minte”: selector (public) + validator (doar hash în baza de date).
CREATE TABLE sesiuni_persistente (
    selector CHAR(24) NOT NULL PRIMARY KEY,
    validator_hash CHAR(64) NOT NULL,
    utilizator_id INT UNSIGNED NOT NULL,
    expira_la DATETIME NOT NULL,
    CONSTRAINT fk_sesiuni_utilizator FOREIGN KEY (utilizator_id) REFERENCES utilizatori (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Limitarea încercărilor de autentificare (OWASP A07).
CREATE TABLE incercari_login (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    cheie CHAR(64) NOT NULL,
    creat_la DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE INDEX ix_incercari_cheie ON incercari_login (cheie, creat_la);

-- Memoria cache a răspunsurilor API-ului extern (Wikipedia).
CREATE TABLE cache_api (
    cheie VARCHAR(190) NOT NULL PRIMARY KEY,
    continut MEDIUMTEXT NOT NULL,
    expira_la DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- Epocile istorice de bază (periodizare didactică, adaptată istoriografiei românești; administratorul o poate modifica din aplicație). Intervalele sunt exprimate în ani (anii î.Hr. sunt negativi) și acoperă
-- toată axa timpului, deci orice dată de exponat poate fi încadrată automat.

INSERT INTO epoci (nume, slug, an_start, an_sfarsit, descriere) VALUES
('Preistorie', 'preistorie', -1000000, -3001, 'De la primele urme de locuire până la apariția scrisului și a primelor state.');

INSERT INTO epoci (nume, slug, an_start, an_sfarsit, descriere) VALUES
('Antichitate', 'antichitate', -3000, 475, 'De la primele civilizații scrise până la căderea Imperiului Roman de Apus.');

INSERT INTO epoci (nume, slug, an_start, an_sfarsit, descriere) VALUES
('Evul Mediu', 'evul-mediu', 476, 1600, 'De la căderea Imperiului Roman de Apus până spre sfârșitul secolului al XVI-lea, perioada statelor medievale și a cetăților (în spațiul românesc, evul mediu se prelungește până aproape de 1600).');

INSERT INTO epoci (nume, slug, an_start, an_sfarsit, descriere) VALUES
('Epoca modernă', 'epoca-moderna', 1601, 1917, 'De la începutul secolului al XVII-lea până la Primul Război Mondial, inclusiv perioada Basarabiei în cadrul Imperiului Rus (1812–1917).');

INSERT INTO epoci (nume, slug, an_start, an_sfarsit, descriere) VALUES
('Epoca contemporană', 'epoca-contemporana', 1918, 9999, 'De la Marea Unire și perioada interbelică până în prezent.');
