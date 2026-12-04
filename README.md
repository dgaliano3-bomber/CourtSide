# CourtSide — Piattaforma di Prenotazione Campi Sportivi

Progetto realizzato per l'esame di *Tecnologie Web* (A.A. 2026-2027) — Dipartimento di Ingegneria dell'Informazione ed Elettrica e Matematica Applicata (DIEM), Università degli Studi di Salerno.

## Gruppo e Componenti

* *Nome Gruppo:* `CourtSide`

| Nome | Cognome | Matricola |
| `Davide` | `Galiano` | `0612710714` |
| `Simone` | `Giordano` | `0612710943` |
| `Damiano` | `Calabrese` | `0612711478` |
| `Livio` | `Del Giudice` | `0612711093` |

---

## Struttura del Repository

CourtSide/
├── sito/                  # Applicazione web (HTML5, CSS3, JS nativo, PHP)
│   ├── index.php          # Homepage adattiva con Geolocalizzazione HTML5
│   ├── accesso.php        # Login e Registrazione (sticky form)
│   ├── prenota.php        # Catalogo campi, calendario slot e calcolo preventivo
│   ├── area_utente.php    # Bacheca Partite Aperte / Cercasi Quarto e Profilo
│   ├── admin.php          # Backoffice tariffe, manutenzioni e grafici Canvas
│   ├── api/               # Endpoint JSON per griglia oraria asincrona
│   ├── css/               # Foglio di stile globale (style.css)
│   ├── includes/          # Connessione DB, header e footer condivisi
│   └── js/                # Script nativi per validazione, fetch e Canvas
├── db/                    # Script SQL e backup PostgreSQL
│   ├── schema.sql         # Definizione delle tabelle e dei vincoli
│   ├── seed.sql           # Popolamento iniziale di test
│   └── backup.sql         # Dump completo del database popolato
├── docs/                  # Documentazione di progetto
│   └── relazione.pdf      # Relazione tecnica finale
└── README.md              # Istruzioni di installazione e avvio
