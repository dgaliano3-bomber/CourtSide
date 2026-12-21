<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/includes/db_connect.php';

$titoloPagina = 'CourtSide - Home';
<<<<<<< Updated upstream
=======
$scriptPagina = ['js/geo.js'];

>>>>>>> Stashed changes
$utenteLoggato = !empty($_SESSION['user_id']);
$nomeUtente = $utenteLoggato ? ($_SESSION['nome'] ?? 'Utente') : '';

$erroreDb = false;
$campiVetrina = [];
$tariffePerSport = [];
$prossimaPrenotazione = null;
$partiteAperteCount = 0;

try {
    $stmtCampi = $pdo->query(
        'SELECT id, nome, sport, superficie, coperto, durata_slot_min, tariffa_oraria
         FROM campi
         ORDER BY id DESC
         LIMIT 3'
    );
    $campiVetrina = $stmtCampi->fetchAll(PDO::FETCH_ASSOC);

    // Tariffe indicative aggregate per sport
    $stmtTariffe = $pdo->query(
        'SELECT sport,
                MIN(tariffa_oraria) AS prezzo_min,
                MAX(tariffa_oraria) AS prezzo_max,
                MIN(durata_slot_min) AS durata_slot_min
         FROM campi
         GROUP BY sport
         ORDER BY sport ASC'
    );
    $tariffePerSport = $stmtTariffe->fetchAll(PDO::FETCH_ASSOC);

    // Dati aggiuntivi visibili solo se l'utente è autenticato
    if ($utenteLoggato) {
        // Prossima prenotazione futura dell'utente (PostgreSQL: date + time = timestamp without time zone)
        $stmtNext = $pdo->prepare(
            "SELECT p.id, p.data_prenotazione, p.ora_inizio, p.ora_fine,
                    p.num_giocatori, p.modalita_aperta,
                    c.nome AS nome_campo, c.sport
             FROM prenotazioni p
             JOIN campi c ON p.campo_id = c.id
             WHERE p.utente_id = :uid
               AND p.stato = 'confermata'
               AND (p.data_prenotazione + p.ora_inizio) >= LOCALTIMESTAMP
             ORDER BY p.data_prenotazione ASC, p.ora_inizio ASC
             LIMIT 1"
        );
        $stmtNext->execute([':uid' => (int) $_SESSION['user_id']]);
        $prossimaPrenotazione = $stmtNext->fetch(PDO::FETCH_ASSOC) ?: null;

        // Conteggio partite aperte future con posti ancora disponibili (calcetto < 10, tennis/padel < 4)
        $stmtAperte = $pdo->query(
            "SELECT COUNT(*)
             FROM prenotazioni p
             JOIN campi c ON p.campo_id = c.id
             WHERE p.stato = 'confermata'
               AND p.modalita_aperta = TRUE
               AND (p.data_prenotazione + p.ora_inizio) >= LOCALTIMESTAMP
               AND (
                   (LOWER(c.sport) = 'calcetto' AND p.num_giocatori < 10)
                   OR (LOWER(c.sport) IN ('tennis', 'padel') AND p.num_giocatori < 4)
               )"
        );
        $partiteAperteCount = (int) $stmtAperte->fetchColumn();
    }
} catch (PDOException $e) {
    error_log('Errore query homepage CourtSide: ' . $e->getMessage());
    $erroreDb = true;
}

require_once __DIR__ . '/includes/header.php';
?>

<<<<<<< Updated upstream
    <?php if ($erroreDb): ?>
        <div class="alert alert-error" role="alert">
            Al momento non è possibile caricare tutti i dati del centro sportivo. Riprova tra poco.
=======
<?php if ($erroreDb): ?>
    <div class="alert alert-error" role="alert">
        Al momento non è possibile caricare tutti i dati del centro sportivo. Riprova tra poco.
    </div>
<?php endif; ?>

<!-- HERO ADATTIVA -->
<section class="hero">
    <?php if (!$utenteLoggato): ?>
        <h1>Benvenuto su CourtSide</h1>
        <p>
            Prenota online i nostri campi di calcetto, tennis e padel, noleggia le racchette
            e trova compagni di gioco con le partite aperte automatiche.
        </p>
        <div class="azioni-hero">
            <a href="accesso.php?tab=registrazione" class="btn btn-accent">Registrati ora</a>
            <a href="prenota.php" class="btn btn-secondary">Esplora i campi</a>
        </div>
    <?php else: ?>
        <h1>Ciao, <?= htmlspecialchars($nomeUtente, ENT_QUOTES, 'UTF-8') ?></h1>
        <p>
            Controlla la tua prossima partita, prenota un nuovo slot o unisciti a una
            partita aperta con posti disponibili.
        </p>
        <div class="azioni-hero">
            <a href="prenota.php" class="btn btn-accent">Prenota un campo</a>
            <a href="area_utente.php#partite-aperte" class="btn btn-secondary">
                Partite aperte (<?= $partiteAperteCount ?>)
            </a>
>>>>>>> Stashed changes
        </div>
    <?php endif; ?>
</section>

<!-- BLOCCO ADATTIVO: RIEPILOGO LOGGATO vs REGOLAMENTI ANONIMO -->
<?php if ($utenteLoggato): ?>
    <section class="sezione">
        <h2>La tua prossima prenotazione</h2>
        <article class="card pannello-utente">
            <?php if ($prossimaPrenotazione): ?>
                <h3><?= htmlspecialchars($prossimaPrenotazione['nome_campo'], ENT_QUOTES, 'UTF-8') ?></h3>
                <p>
                    <span class="badge"><?= htmlspecialchars(ucfirst($prossimaPrenotazione['sport']), ENT_QUOTES, 'UTF-8') ?></span>
                </p>
                <p>
                    <strong>Data:</strong>
                    <?= htmlspecialchars(date('d/m/Y', strtotime($prossimaPrenotazione['data_prenotazione'])), ENT_QUOTES, 'UTF-8') ?>
                    &nbsp;|&nbsp;
                    <strong>Orario:</strong>
                    <?= htmlspecialchars(substr((string) $prossimaPrenotazione['ora_inizio'], 0, 5), ENT_QUOTES, 'UTF-8') ?>
                    -
                    <?= htmlspecialchars(substr((string) $prossimaPrenotazione['ora_fine'], 0, 5), ENT_QUOTES, 'UTF-8') ?>
                </p>
                <p>
                    <strong>Giocatori attuali:</strong>
                    <?= (int) $prossimaPrenotazione['num_giocatori'] ?>
                    <?php if (!empty($prossimaPrenotazione['modalita_aperta'])): ?>
                        — <em>Partita aperta pubblicata in bacheca</em>
                    <?php endif; ?>
                </p>
                <a href="area_utente.php" class="btn btn-primary">Gestisci prenotazione</a>
            <?php else: ?>
                <h3>Nessuna prenotazione attiva in programma</h3>
                <p>Non hai ancora partite prenotate per i prossimi giorni.</p>
                <a href="prenota.php" class="btn btn-primary">Prenota il tuo prossimo match</a>
            <?php endif; ?>
        </article>
    </section>
<?php else: ?>
    <section class="sezione">
        <h2>Come funziona CourtSide</h2>
        <div class="card-grid">
            <article class="card">
                <h3>Sport e durata slot</h3>
                <ul class="lista-semplice">
                    <li><strong>Calcetto:</strong> slot da 60 minuti con illuminazione serale.</li>
                    <li><strong>Tennis:</strong> slot da 60 minuti (erba, terra, cemento).</li>
                    <li><strong>Padel:</strong> slot da 90 minuti outdoor e indoor climatizzato.</li>
                </ul>
            </article>
            <article class="card">
                <h3>Partite Aperte e Cercasi Quarto</h3>
                <p>
                    Prenotando per 5–9 giocatori a calcetto o per 3 a tennis e padel,
                    la partita entra automaticamente in bacheca per completare la squadra.
                </p>
            </article>
            <article class="card">
                <h3>Disdette e noleggio</h3>
                <p>
                    Disdetta gratuita fino a 24 ore prima dell'inizio; oltre la soglia si applica
                    una penale fissa. Per tennis e padel è disponibile il noleggio racchette.
                </p>
                <a href="accesso.php?tab=registrazione" class="btn btn-primary">Crea un account</a>
            </article>
        </div>
    </section>
<?php endif; ?>

<!-- TARIFFE INDICATIVE -->
<section class="sezione">
    <h2>Tariffe indicative</h2>
    <?php if (!empty($tariffePerSport)): ?>
        <div class="table-responsive">
            <table>
                <thead>
                    <tr>
                        <th>Sport</th>
                        <th>Durata slot</th>
                        <th>Tariffa oraria</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($tariffePerSport as $riga): ?>
                        <tr>
                            <td><?= htmlspecialchars(ucfirst($riga['sport']), ENT_QUOTES, 'UTF-8') ?></td>
                            <td><?= (int) $riga['durata_slot_min'] ?> min</td>
                            <td>
                                <?php if ((float) $riga['prezzo_min'] === (float) $riga['prezzo_max']): ?>
                                    € <?= number_format((float) $riga['prezzo_min'], 2, ',', '.') ?> / ora
                                <?php else: ?>
                                    da € <?= number_format((float) $riga['prezzo_min'], 2, ',', '.') ?>
                                    a € <?= number_format((float) $riga['prezzo_max'], 2, ',', '.') ?> / ora
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <p><small>Tariffe riferite all'ora di gioco; eventuali adeguamenti per durata slot (es. 90 min per il padel), illuminazione serale e noleggio racchette sono calcolati durante la prenotazione.</small></p>
    <?php else: ?>
        <p>Tariffario in aggiornamento.</p>
    <?php endif; ?>
</section>

<!-- VETRINA ULTIMI CAMPI -->
<section class="sezione">
    <h2>I nostri ultimi campi</h2>
    <?php if (!empty($campiVetrina)): ?>
        <div class="card-grid">
            <?php foreach ($campiVetrina as $campo): ?>
                <article class="card">
                    <figure>
                        <!-- Sostituire con immagini reali salvate in sito/img/ -->
                        <img src="img/<?= htmlspecialchars(strtolower($campo['sport']), ENT_QUOTES, 'UTF-8') ?>.jpg"
                             alt="Campo <?= htmlspecialchars($campo['nome'], ENT_QUOTES, 'UTF-8') ?>">
                        <figcaption>
                            <?= htmlspecialchars(ucfirst($campo['sport']), ENT_QUOTES, 'UTF-8') ?>
                            — <?= htmlspecialchars(ucfirst($campo['superficie']), ENT_QUOTES, 'UTF-8') ?>
                        </figcaption>
                    </figure>
                    <h3><?= htmlspecialchars($campo['nome'], ENT_QUOTES, 'UTF-8') ?></h3>
                    <p>
                        <span class="badge"><?= !empty($campo['coperto']) ? 'Indoor' : 'Outdoor' ?></span>
                        Slot da <?= (int) $campo['durata_slot_min'] ?> min
                    </p>
                    <p>
                        <a href="prenota.php?sport=<?= htmlspecialchars(urlencode($campo['sport']), ENT_QUOTES, 'UTF-8') ?>" class="btn btn-secondary">
                            Vedi disponibilità
                        </a>
                    </p>
                </article>
            <?php endforeach; ?>
        </div>
    <?php else: ?>
        <p>Nessun campo disponibile al momento.</p>
    <?php endif; ?>
</section>

<!-- GEOLOCALIZZAZIONE HTML5 -->
<section class="sezione">
    <h2>Quanto disti da CourtSide?</h2>
    <div class="card box-geo">
        <div>
            <p>
                Consenti al browser di rilevare la tua posizione per calcolare la distanza
                in linea d'aria dal centro sportivo.
            </p>
            <p id="geo-risultato" aria-live="polite"></p>
        </div>
        <button type="button" id="btn-calcola-distanza" class="btn btn-primary">
            Calcola distanza
        </button>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
