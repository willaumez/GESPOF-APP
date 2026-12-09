-- GESPOF SOF · Méta-modèle des référentiels à colonnes variables (PostgreSQL)
-- Proposition de schéma : à transformer en entités Doctrine + migration.

CREATE TABLE sof_referentiel (
    id              SERIAL PRIMARY KEY,
    code            VARCHAR(64)  NOT NULL UNIQUE,          -- ex. REGLEMENTS, COMPTES_EXTRACTION, NOMENCLATURE_RECETTES
    libelle         VARCHAR(255) NOT NULL,
    nature          VARCHAR(20)  NOT NULL CHECK (nature IN ('LISTE', 'TABLE_DECISION', 'MODELE_GRILLE')),
    colonnes_cle    JSONB        NOT NULL DEFAULT '[]',     -- codes des colonnes qui forment la clé
    par_exercice    BOOLEAN      NOT NULL DEFAULT FALSE,
    role_modification VARCHAR(32) NOT NULL DEFAULT 'CHEF_SOF',
    source_origine  VARCHAR(255),                           -- macro ou feuille Excel d'origine
    cree_le         TIMESTAMP    NOT NULL DEFAULT now()
);

CREATE TABLE sof_referentiel_colonne (
    id              SERIAL PRIMARY KEY,
    referentiel_id  INT          NOT NULL REFERENCES sof_referentiel(id),
    code            VARCHAR(64)  NOT NULL,
    libelle         VARCHAR(255) NOT NULL,
    type            VARCHAR(16)  NOT NULL CHECK (type IN ('texte', 'entier', 'decimal', 'montant', 'date', 'booleen', 'liste', 'reference')),
    role            VARCHAR(12)  NOT NULL CHECK (role IN ('CLE', 'ATTRIBUT', 'ENTREE', 'DERIVEE', 'SORTIE')),
    obligatoire     BOOLEAN      NOT NULL DEFAULT FALSE,
    valeurs_autorisees JSONB,                               -- pour type liste
    referentiel_cible_id INT REFERENCES sof_referentiel(id), -- pour type reference
    expression      VARCHAR(255),                           -- pour role DERIVEE : ent(NAT/1000), droite(C_IT,2)…
    unite           VARCHAR(16),                            -- FCFA, millions, %
    ordre           SMALLINT     NOT NULL DEFAULT 0,
    systeme         BOOLEAN      NOT NULL DEFAULT FALSE,     -- non supprimable, non renommable
    valide_du       DATE,
    valide_au       DATE,
    UNIQUE (referentiel_id, code)
);

CREATE TABLE sof_referentiel_version (
    id              SERIAL PRIMARY KEY,
    referentiel_id  INT          NOT NULL REFERENCES sof_referentiel(id),
    exercice_annee  SMALLINT,
    date_effet      DATE         NOT NULL,
    statut          VARCHAR(10)  NOT NULL CHECK (statut IN ('BROUILLON', 'PUBLIEE', 'ARCHIVEE')),
    auteur_id       INT,
    motif           TEXT,
    empreinte       CHAR(64),                               -- SHA-256 du contenu publié
    publie_le       TIMESTAMP
);
CREATE INDEX idx_sof_ref_version ON sof_referentiel_version (referentiel_id, statut, date_effet);

CREATE TABLE sof_referentiel_ligne (
    id              BIGSERIAL PRIMARY KEY,
    version_id      INT          NOT NULL REFERENCES sof_referentiel_version(id),
    cle             VARCHAR(255) NOT NULL,                  -- valeurs des colonnes clés, normalisées
    libelle         VARCHAR(255),
    valeurs         JSONB        NOT NULL DEFAULT '{}',     -- {"compte":"4783-51","nature":"1","type":"RMP"}
    priorite        INT,                                    -- tables de décision : première règle vraie
    variante        VARCHAR(10)  NOT NULL DEFAULT 'TOUTES' CHECK (variante IN ('TOUTES', 'COMPAT', 'CORRIGEE')),
    ordre           INT          NOT NULL DEFAULT 0,
    actif           BOOLEAN      NOT NULL DEFAULT TRUE,
    motif           TEXT,
    UNIQUE (version_id, cle)
);
CREATE INDEX idx_sof_ref_ligne_valeurs ON sof_referentiel_ligne USING GIN (valeurs);

-- Une condition de règle est stockée sous forme structurée, par exemple :
-- {"CATEG": {"op": "hors", "valeurs": ["REG","TPG"]}, "MDR": {"op": ">=", "valeur": 700}, "CODE": {"sortie": ""}}

CREATE TABLE sof_referentiel_cas_test (
    id              BIGSERIAL PRIMARY KEY,
    referentiel_id  INT          NOT NULL REFERENCES sof_referentiel(id),
    entrees         JSONB        NOT NULL,
    sortie_attendue JSONB        NOT NULL,
    origine         VARCHAR(16)  NOT NULL CHECK (origine IN ('CLASSEUR_2025', 'GENERE', 'SAISI')),
    motif           TEXT
);

CREATE TABLE sof_chaine_flechage (
    id              SERIAL PRIMARY KEY,
    chaine          VARCHAR(64)  NOT NULL,                  -- AVANCES_BUDGET, CREDITS_DELEGUES…
    etape           SMALLINT     NOT NULL,
    referentiel_id  INT          NOT NULL REFERENCES sof_referentiel(id),
    mapping_entrees JSONB        NOT NULL,                  -- {"NAT":"C_NAT","CDEL":false}
    condition       VARCHAR(255),                           -- C_NAT < 100
    sortie          VARCHAR(64)  NOT NULL,
    UNIQUE (chaine, etape)
);

CREATE TABLE sof_import_mapping (
    id              SERIAL PRIMARY KEY,
    cible           VARCHAR(64)  NOT NULL,                  -- code du référentiel ou du format d'import
    entete_source   VARCHAR(255) NOT NULL,
    alias           JSONB        NOT NULL DEFAULT '[]',     -- ["MINISTERE"]
    colonne_cible   VARCHAR(64)  NOT NULL,
    transformation  VARCHAR(64),                            -- millions_vers_fcfa, texte_majuscule…
    UNIQUE (cible, entete_source)
);
