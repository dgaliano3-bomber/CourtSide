
/**
 * Author:  Damiano
 * Created: 1-dic-2026
 */
CREATE TABLE utenti (
    id SERIAL PRIMARY KEY,
    nome VARCHAR(50) NOT NULL,
    cognome VARCHAR(50) NOT NULL,
    email VARCHAR(100) UNIQUE NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    sport_preferito VARCHAR(20) CHECK (sport_preferito IN ('calcetto', 'tennis', 'padel')),
    ruolo VARCHAR(10) NOT NULL DEFAULT 'utente' CHECK (ruolo IN ('utente', 'admin'))
);

CREATE TABLE campi (
    id SERIAL PRIMARY KEY,
    nome VARCHAR(60) NOT NULL,
    sport VARCHAR(20) NOT NULL CHECK (sport IN ('calcetto', 'tennis', 'padel')),
    superficie VARCHAR(30) NOT NULL,
    coperto BOOLEAN NOT NULL DEFAULT FALSE,
    durata_slot_min INT NOT NULL CHECK (durata_slot_min IN (60, 90)),
    tariffa_oraria NUMERIC(6,2) NOT NULL,
    supplemento_luci NUMERIC(6,2) NOT NULL DEFAULT 0.00,
    supplemento_attrezzatura NUMERIC(6,2) NOT NULL DEFAULT 0.00,
    immagine VARCHAR(100)
);

CREATE TABLE impostazioni (
    chiave VARCHAR(50) PRIMARY KEY,
    valore NUMERIC(6,2) NOT NULL
);

CREATE TABLE prenotazioni (
    id SERIAL PRIMARY KEY,
    id_utente INT NOT NULL REFERENCES utenti(id) ON DELETE CASCADE,
    id_campo INT NOT NULL REFERENCES campi(id) ON DELETE CASCADE,
    data_prenotazione DATE NOT NULL,
    ora_inizio TIME NOT NULL,
    ora_fine TIME NOT NULL,
    num_giocatori_attuali INT NOT NULL,
    max_giocatori INT NOT NULL,
    noleggio_attrezzatura BOOLEAN NOT NULL DEFAULT FALSE,
    partita_aperta BOOLEAN NOT NULL DEFAULT FALSE,
    prezzo_totale NUMERIC(7,2) NOT NULL,
    stato VARCHAR(15) NOT NULL DEFAULT 'attiva' CHECK (stato IN ('attiva', 'annullata')),
    importo_penale NUMERIC(6,2) NOT NULL DEFAULT 0.00
);

CREATE TABLE partecipanti_partite (
    id_prenotazione INT NOT NULL REFERENCES prenotazioni(id) ON DELETE CASCADE,
    id_utente INT NOT NULL REFERENCES utenti(id) ON DELETE CASCADE,
    PRIMARY KEY (id_prenotazione, id_utente)
);

CREATE TABLE manutenzioni (
    id SERIAL PRIMARY KEY,
    id_campo INT NOT NULL REFERENCES campi(id) ON DELETE CASCADE,
    data_inizio DATE NOT NULL,
    data_fine DATE NOT NULL,
    nota TEXT NOT NULL,
    CHECK (data_fine >= data_inizio)
);
