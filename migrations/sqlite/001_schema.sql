-- Schema bazei de date "Muzeu virtual" pentru SQLite (dezvoltare locală și teste).
-- Este varianta echivalentă a schemei MySQL din migrations/mysql/001_schema.sql.

CREATE TABLE utilizatori (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    nume VARCHAR(80) NOT NULL,
    email VARCHAR(190) NOT NULL,
    parola_hash VARCHAR(255) NOT NULL,
    rol VARCHAR(16) NOT NULL DEFAULT 'vizitator',
    creat_la DATETIME NOT NULL,
    CONSTRAINT uq_utilizatori_email UNIQUE (email),
    CONSTRAINT ck_utilizatori_rol CHECK (rol IN ('vizitator', 'curator', 'admin'))
);

CREATE TABLE epoci (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    nume VARCHAR(80) NOT NULL,
    slug VARCHAR(80) NOT NULL,
    an_start INT NOT NULL,
    an_sfarsit INT NOT NULL,
    descriere TEXT NULL,
    CONSTRAINT uq_epoci_nume UNIQUE (nume),
    CONSTRAINT uq_epoci_slug UNIQUE (slug),
    CONSTRAINT ck_epoci_interval CHECK (an_start <= an_sfarsit)
);

CREATE TABLE localitati (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    nume VARCHAR(100) NOT NULL,
    regiune VARCHAR(100) NULL,
    tara VARCHAR(80) NOT NULL DEFAULT 'Republica Moldova',
    latitudine DECIMAL(9,6) NULL,
    longitudine DECIMAL(9,6) NULL,
    titlu_wikipedia VARCHAR(150) NULL,
    CONSTRAINT uq_localitati_nume UNIQUE (nume)
);

CREATE TABLE exponate (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    titlu VARCHAR(200) NOT NULL,
    descriere TEXT NOT NULL,
    data_text VARCHAR(80) NOT NULL,
    an_start INT NOT NULL,
    an_sfarsit INT NOT NULL,
    data_precizie VARCHAR(12) NOT NULL,
    data_circa INTEGER NOT NULL DEFAULT 0,
    epoca_id INTEGER NOT NULL,
    localitate_id INTEGER NULL,
    curator_id INTEGER NOT NULL,
    stare VARCHAR(10) NOT NULL DEFAULT 'draft',
    vizualizari INTEGER NOT NULL DEFAULT 0,
    creat_la DATETIME NOT NULL,
    actualizat_la DATETIME NOT NULL,
    CONSTRAINT fk_exponate_epoca FOREIGN KEY (epoca_id) REFERENCES epoci (id) ON DELETE RESTRICT,
    CONSTRAINT fk_exponate_localitate FOREIGN KEY (localitate_id) REFERENCES localitati (id) ON DELETE RESTRICT,
    CONSTRAINT fk_exponate_curator FOREIGN KEY (curator_id) REFERENCES utilizatori (id) ON DELETE RESTRICT,
    CONSTRAINT ck_exponate_stare CHECK (stare IN ('draft', 'publicat')),
    CONSTRAINT ck_exponate_interval CHECK (an_start <= an_sfarsit),
    CONSTRAINT ck_exponate_precizie CHECK (data_precizie IN ('an', 'deceniu', 'secol', 'mileniu', 'interval'))
);

CREATE INDEX ix_exponate_cronologie ON exponate (stare, an_start, an_sfarsit);
CREATE INDEX ix_exponate_epoca ON exponate (epoca_id);
CREATE INDEX ix_exponate_localitate ON exponate (localitate_id);
CREATE INDEX ix_exponate_curator ON exponate (curator_id);

CREATE TABLE imagini (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    exponat_id INTEGER NOT NULL,
    fisier VARCHAR(64) NOT NULL,
    nume_original VARCHAR(255) NOT NULL,
    mime VARCHAR(40) NOT NULL,
    dimensiune INTEGER NOT NULL,
    latime INTEGER NOT NULL,
    inaltime INTEGER NOT NULL,
    text_alternativ VARCHAR(255) NOT NULL,
    principala INTEGER NOT NULL DEFAULT 0,
    creat_la DATETIME NOT NULL,
    CONSTRAINT uq_imagini_fisier UNIQUE (fisier),
    CONSTRAINT fk_imagini_exponat FOREIGN KEY (exponat_id) REFERENCES exponate (id) ON DELETE CASCADE
);

CREATE INDEX ix_imagini_exponat ON imagini (exponat_id);

CREATE TABLE metadate (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    exponat_id INTEGER NOT NULL,
    element VARCHAR(16) NOT NULL,
    valoare VARCHAR(1000) NOT NULL,
    limba VARCHAR(12) NULL,
    CONSTRAINT fk_metadate_exponat FOREIGN KEY (exponat_id) REFERENCES exponate (id) ON DELETE CASCADE,
    CONSTRAINT ck_metadate_element CHECK (element IN ('title', 'creator', 'subject', 'description', 'publisher', 'contributor', 'date', 'type', 'format', 'identifier', 'source', 'language', 'relation', 'coverage', 'rights'))
);

CREATE INDEX ix_metadate_exponat ON metadate (exponat_id, element);

CREATE TABLE comentarii (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    exponat_id INTEGER NOT NULL,
    utilizator_id INTEGER NOT NULL,
    text VARCHAR(1000) NOT NULL,
    creat_la DATETIME NOT NULL,
    CONSTRAINT fk_comentarii_exponat FOREIGN KEY (exponat_id) REFERENCES exponate (id) ON DELETE CASCADE,
    CONSTRAINT fk_comentarii_utilizator FOREIGN KEY (utilizator_id) REFERENCES utilizatori (id) ON DELETE CASCADE
);

CREATE INDEX ix_comentarii_exponat ON comentarii (exponat_id, creat_la);
CREATE INDEX ix_comentarii_utilizator ON comentarii (utilizator_id, creat_la);

CREATE TABLE etichete (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    nume VARCHAR(60) NOT NULL,
    CONSTRAINT uq_etichete_nume UNIQUE (nume)
);

-- Relația many-to-many dintre exponate și etichete (elementul dc:subject).
CREATE TABLE exponat_eticheta (
    exponat_id INTEGER NOT NULL,
    eticheta_id INTEGER NOT NULL,
    PRIMARY KEY (exponat_id, eticheta_id),
    CONSTRAINT fk_ee_exponat FOREIGN KEY (exponat_id) REFERENCES exponate (id) ON DELETE CASCADE,
    CONSTRAINT fk_ee_eticheta FOREIGN KEY (eticheta_id) REFERENCES etichete (id) ON DELETE CASCADE
);

CREATE INDEX ix_ee_eticheta ON exponat_eticheta (eticheta_id);

-- Tokenuri pentru API: în baza de date se păstrează doar hash-ul SHA-256.
CREATE TABLE tokenuri_api (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    utilizator_id INTEGER NOT NULL,
    nume VARCHAR(80) NOT NULL,
    token_hash CHAR(64) NOT NULL,
    creat_la DATETIME NOT NULL,
    expira_la DATETIME NOT NULL,
    ultima_folosire DATETIME NULL,
    CONSTRAINT uq_tokenuri_hash UNIQUE (token_hash),
    CONSTRAINT fk_tokenuri_utilizator FOREIGN KEY (utilizator_id) REFERENCES utilizatori (id) ON DELETE CASCADE
);

-- „Ține-mă minte”: selector (public) + validator (doar hash în baza de date).
CREATE TABLE sesiuni_persistente (
    selector CHAR(24) NOT NULL PRIMARY KEY,
    validator_hash CHAR(64) NOT NULL,
    utilizator_id INTEGER NOT NULL,
    expira_la DATETIME NOT NULL,
    CONSTRAINT fk_sesiuni_utilizator FOREIGN KEY (utilizator_id) REFERENCES utilizatori (id) ON DELETE CASCADE
);

-- Limitarea încercărilor de autentificare (OWASP A07).
CREATE TABLE incercari_login (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    cheie CHAR(64) NOT NULL,
    creat_la DATETIME NOT NULL
);

CREATE INDEX ix_incercari_cheie ON incercari_login (cheie, creat_la);

-- Memoria cache a răspunsurilor API-ului extern (Wikipedia).
CREATE TABLE cache_api (
    cheie VARCHAR(190) NOT NULL PRIMARY KEY,
    continut MEDIUMTEXT NOT NULL,
    expira_la DATETIME NOT NULL
);
