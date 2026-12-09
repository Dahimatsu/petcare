-- Clinique vétérinaire — schéma SQLite
CREATE TABLE role (
    id      INTEGER PRIMARY KEY AUTOINCREMENT,
    libelle TEXT NOT NULL UNIQUE
);

CREATE TABLE fonction (
    id      INTEGER PRIMARY KEY AUTOINCREMENT,
    libelle TEXT NOT NULL UNIQUE
);

CREATE TABLE utilisateur (
    id            INTEGER PRIMARY KEY AUTOINCREMENT,
    nom           TEXT NOT NULL,
    prenom        TEXT,
    email         TEXT NOT NULL UNIQUE,
    telephone     TEXT UNIQUE,
    hash_password TEXT NOT NULL,
    id_role       INTEGER NOT NULL REFERENCES role(id),
    id_fonction   INTEGER REFERENCES fonction(id),
    actif         INTEGER NOT NULL DEFAULT 1 CHECK (actif IN (0, 1)),
    created_at    TEXT NOT NULL DEFAULT (datetime('now'))
);

CREATE TABLE client (
    id         INTEGER PRIMARY KEY AUTOINCREMENT,
    nom        TEXT NOT NULL,
    prenom     TEXT,
    email      TEXT,
    telephone  TEXT,
    adresse    TEXT,
    created_at TEXT NOT NULL DEFAULT (datetime('now'))
);

CREATE TABLE type_animal (
    id      INTEGER PRIMARY KEY AUTOINCREMENT,
    libelle TEXT NOT NULL UNIQUE
);

CREATE TABLE patient (
    id             INTEGER PRIMARY KEY AUTOINCREMENT,
    nom            TEXT NOT NULL,
    id_type_animal INTEGER NOT NULL REFERENCES type_animal(id),
    race           TEXT,
    sexe           TEXT CHECK (sexe IN ('M', 'F')),
    date_naissance TEXT,
    id_client      INTEGER NOT NULL REFERENCES client(id),
    created_at     TEXT NOT NULL DEFAULT (datetime('now'))
);

CREATE TABLE consultation (
    id                INTEGER PRIMARY KEY AUTOINCREMENT,
    id_patient        INTEGER NOT NULL REFERENCES patient(id),
    id_veterinaire    INTEGER NOT NULL REFERENCES utilisateur(id),
    date_consultation TEXT NOT NULL DEFAULT (datetime('now')),
    motif             TEXT,
    poids             REAL CHECK (poids IS NULL OR poids > 0),
    observation       TEXT,
    diagnostic        TEXT,
    prix              NUMERIC NOT NULL CHECK (prix >= 0)
);

CREATE TABLE categorie_medicament (
    id      INTEGER PRIMARY KEY AUTOINCREMENT,
    libelle TEXT NOT NULL UNIQUE
);

CREATE TABLE medicament (
    id            INTEGER PRIMARY KEY AUTOINCREMENT,
    libelle       TEXT NOT NULL,
    id_categorie  INTEGER NOT NULL REFERENCES categorie_medicament(id),
    prix_unitaire NUMERIC NOT NULL CHECK (prix_unitaire >= 0),
    stock         INTEGER NOT NULL DEFAULT 0 CHECK (stock >= 0),
    unite         TEXT
);

CREATE TABLE commande (
    id              INTEGER PRIMARY KEY AUTOINCREMENT,
    id_client       INTEGER NOT NULL REFERENCES client(id),
    id_consultation INTEGER REFERENCES consultation(id),
    date_commande   TEXT NOT NULL DEFAULT (datetime('now'))
);

CREATE TABLE ligne_commande (
    id            INTEGER PRIMARY KEY AUTOINCREMENT,
    id_commande   INTEGER NOT NULL REFERENCES commande(id) ON DELETE CASCADE,
    id_medicament INTEGER NOT NULL REFERENCES medicament(id),
    quantite      INTEGER NOT NULL CHECK (quantite > 0),
    prix_unitaire NUMERIC NOT NULL CHECK (prix_unitaire >= 0),
    UNIQUE (id_commande, id_medicament)
);

CREATE TABLE facture (
    id            INTEGER PRIMARY KEY AUTOINCREMENT,
    numero        TEXT NOT NULL UNIQUE,
    id_client     INTEGER NOT NULL REFERENCES client(id),
    date_emission TEXT NOT NULL DEFAULT (datetime('now')),
    montant_total NUMERIC NOT NULL DEFAULT 0,
    statut        TEXT NOT NULL DEFAULT 'brouillon'
                  CHECK (statut IN ('brouillon', 'emise', 'payee', 'partiellement_payee', 'annulee'))
);

CREATE TABLE ligne_facture (
    id                INTEGER PRIMARY KEY AUTOINCREMENT,
    id_facture        INTEGER NOT NULL REFERENCES facture(id) ON DELETE CASCADE,
    type              TEXT NOT NULL CHECK (type IN ('consultation', 'medicament')),
    id_consultation   INTEGER UNIQUE REFERENCES consultation(id),
    id_ligne_commande INTEGER UNIQUE REFERENCES ligne_commande(id),
    libelle           TEXT NOT NULL,
    quantite          INTEGER NOT NULL DEFAULT 1 CHECK (quantite > 0),
    prix_unitaire     NUMERIC NOT NULL CHECK (prix_unitaire >= 0),
    CHECK (
        (type = 'consultation' AND id_consultation IS NOT NULL AND id_ligne_commande IS NULL)
     OR (type = 'medicament'   AND id_ligne_commande IS NOT NULL AND id_consultation IS NULL)
    )
);

CREATE TABLE paiement (
    id            INTEGER PRIMARY KEY AUTOINCREMENT,
    id_facture    INTEGER NOT NULL REFERENCES facture(id),
    montant       NUMERIC NOT NULL CHECK (montant > 0),
    date_paiement TEXT NOT NULL DEFAULT (datetime('now')),
    mode          TEXT NOT NULL CHECK (mode IN ('especes', 'mobile_money', 'carte', 'virement'))
);

CREATE INDEX idx_utilisateur_role        ON utilisateur(id_role);
CREATE INDEX idx_patient_client          ON patient(id_client);
CREATE INDEX idx_patient_type            ON patient(id_type_animal);
CREATE INDEX idx_consultation_patient    ON consultation(id_patient);
CREATE INDEX idx_consultation_veto       ON consultation(id_veterinaire);
CREATE INDEX idx_medicament_categorie    ON medicament(id_categorie);
CREATE INDEX idx_commande_client         ON commande(id_client);
CREATE INDEX idx_commande_consultation   ON commande(id_consultation);
CREATE INDEX idx_ligne_commande_medoc    ON ligne_commande(id_medicament);
CREATE INDEX idx_facture_client          ON facture(id_client);
CREATE INDEX idx_ligne_facture_facture   ON ligne_facture(id_facture);
CREATE INDEX idx_paiement_facture        ON paiement(id_facture);

CREATE TRIGGER trg_stock_vente
AFTER INSERT ON ligne_commande
BEGIN
    UPDATE medicament SET stock = stock - NEW.quantite WHERE id = NEW.id_medicament;
END;

CREATE TRIGGER trg_total_insert AFTER INSERT ON ligne_facture
BEGIN
    UPDATE facture SET montant_total =
        (SELECT COALESCE(SUM(quantite * prix_unitaire), 0) FROM ligne_facture WHERE id_facture = NEW.id_facture)
    WHERE id = NEW.id_facture;
END;

CREATE TRIGGER trg_total_delete AFTER DELETE ON ligne_facture
BEGIN
    UPDATE facture SET montant_total =
        (SELECT COALESCE(SUM(quantite * prix_unitaire), 0) FROM ligne_facture WHERE id_facture = OLD.id_facture)
    WHERE id = OLD.id_facture;
END;
