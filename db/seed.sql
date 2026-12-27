TRUNCATE TABLE partecipanti_partite, prenotazioni, manutenzioni, campi, utenti, impostazioni
RESTART IDENTITY CASCADE;

-- 1. IMPOSTAZIONI GLOBALI (Penale fissa per disdetta < 24h)
INSERT INTO impostazioni (chiave, valore) VALUES
('penale_disdetta', 25.00);

-- 2. UTENTI DI TEST (Password per tutti: CourtSide2026!)
INSERT INTO utenti (nome, cognome, email, password_hash, sport_preferito, ruolo) VALUES
('Admin', 'CourtSide', 'admin@courtside.it', '$2y$12$gTYBvB/fkF0YZ4pS7nbqIeYi7pL1lShvjllK.qZ2xgwpMzSdMqbe6', 'padel', 'admin'),
('Davide', 'Galiano', 'davide@courtside.it', '$2y$12$gTYBvB/fkF0YZ4pS7nbqIeYi7pL1lShvjllK.qZ2xgwpMzSdMqbe6', 'calcetto', 'utente'),
('Livio', 'Del Giudice', 'livio@courtside.it', '$2y$12$gTYBvB/fkF0YZ4pS7nbqIeYi7pL1lShvjllK.qZ2xgwpMzSdMqbe6', 'padel', 'utente'),
('Damiano', 'Calabrese', 'damiano@courtside.it', '$2y$12$gTYBvB/fkF0YZ4pS7nbqIeYi7pL1lShvjllK.qZ2xgwpMzSdMqbe6', 'tennis', 'utente'),
('Simone', 'Giordano', 'simone@courtside.it', '$2y$12$gTYBvB/fkF0YZ4pS7nbqIeYi7pL1lShvjllK.qZ2xgwpMzSdMqbe6', 'calcetto', 'utente');

-- 3. CAMPI SPORTIVI (tariffa_oraria = prezzo dell'intero slot; Calcetto/Tennis 60 min, Padel 90 min)
INSERT INTO campi (nome, sport, superficie, coperto, durata_slot_min, tariffa_oraria, supplemento_luci, supplemento_attrezzatura, immagine) VALUES
('Calcetto Arena A', 'calcetto', 'erba sintetica', FALSE, 60, 50.00, 10.00, 0.00, 'campo_calcetto_outdoor_1.jpeg'),
('Calcetto Arena B', 'calcetto', 'erba sintetica', FALSE, 60, 50.00, 10.00, 0.00, 'campo_calcetto_outdoor_2.jpeg'),
('Calcetto Indoor', 'calcetto', 'parquet', TRUE, 60, 60.00, 5.00, 0.00, 'campo_calcetto_indoor.jpeg'),
('Tennis Terra Rossa', 'tennis', 'terra rossa', FALSE, 60, 20.00, 4.00, 4.00, 'campo_tennis_terra.jpeg'),
('Tennis Erba', 'tennis', 'erba', FALSE, 60, 20.00, 4.00, 4.00, 'campo_tennis_erba.jpeg'),
('Tennis Indoor', 'tennis', 'cemento', TRUE, 60, 24.00, 2.00, 4.00, 'campo_tennis_indoor.jpeg'),
('Padel Outdoor', 'padel', 'cemento', FALSE, 90, 32.00, 4.00, 8.00, 'campo_padel_outdoor.jpeg'),
('Padel Panoramic Pro', 'padel', 'erba sintetica', TRUE, 90, 40.00, 4.00, 8.00, 'campo_padel_indoor.jpeg');

-- 4. PRENOTAZIONI DI TEST
-- ID 1: Prenotazione passata (Calcetto Arena A, inverno 18:00 -> 50 + 10 luci = 60.00)
INSERT INTO prenotazioni (id_utente, id_campo, data_prenotazione, ora_inizio, ora_fine, num_giocatori_attuali, max_giocatori, noleggio_attrezzatura, partita_aperta, prezzo_totale, stato, importo_penale) VALUES
(2, 1, CURRENT_DATE - INTERVAL '3 days', '18:00:00', '19:00:00', 10, 10, FALSE, FALSE, 60.00, 'attiva', 0.00);

-- ID 2: Partita Aperta Calcetto (7 giocatori su 10 -> visibile in bacheca; 50 + 10 luci = 60.00)
INSERT INTO prenotazioni (id_utente, id_campo, data_prenotazione, ora_inizio, ora_fine, num_giocatori_attuali, max_giocatori, noleggio_attrezzatura, partita_aperta, prezzo_totale, stato, importo_penale) VALUES
(2, 1, CURRENT_DATE + INTERVAL '3 days', '20:00:00', '21:00:00', 7, 10, FALSE, TRUE, 60.00, 'attiva', 0.00);

-- ID 3: Cercasi Quarto Padel (Padel Outdoor, 3/4 con racchette; 32 + 4 luci + 8 racchette = 44.00)
INSERT INTO prenotazioni (id_utente, id_campo, data_prenotazione, ora_inizio, ora_fine, num_giocatori_attuali, max_giocatori, noleggio_attrezzatura, partita_aperta, prezzo_totale, stato, importo_penale) VALUES
(3, 7, CURRENT_DATE + INTERVAL '2 days', '19:00:00', '20:30:00', 3, 4, TRUE, TRUE, 44.00, 'attiva', 0.00);

-- ID 4: Prenotazione privata Tennis (Tennis Terra Rossa, 10:00 -> senza luci = 20.00)
INSERT INTO prenotazioni (id_utente, id_campo, data_prenotazione, ora_inizio, ora_fine, num_giocatori_attuali, max_giocatori, noleggio_attrezzatura, partita_aperta, prezzo_totale, stato, importo_penale) VALUES
(4, 4, CURRENT_DATE + INTERVAL '4 days', '10:00:00', '11:00:00', 2, 2, FALSE, FALSE, 20.00, 'attiva', 0.00);

-- 5. PARTECIPANTI UNITI ALLE PARTITE APERTE
-- Livio (id 3) si è unito alla partita di calcetto (id 2) creata da Davide (id 2)
INSERT INTO partecipanti_partite (id_prenotazione, id_utente) VALUES
(2, 3);

-- 6. MANUTENZIONI PROGRAMMATE (Blocco giorni interi su Tennis Terra Rossa)
INSERT INTO manutenzioni (id_campo, data_inizio, data_fine, nota) VALUES
(4, CURRENT_DATE + INTERVAL '5 days', CURRENT_DATE + INTERVAL '6 days', 'Rifacimento linee e rullatura terra rossa');