<?php
/**
 * Pagina campi e prenotazioni interattive con slot dinamici, tariffe stagionali
 * e noleggio racchette con stepper proporzionale al numero massimo di giocatori.
 * Percorso: sito/prenota.php
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/includes/db_connect.php';
require_once __DIR__ . '/includes/tariffe.php';

$utenteLoggato = !empty($_SESSION['user_id']);
$oggi = date('Y-m-d');

// Token CSRF leggero per il form di prenotazione
if (empty($_SESSION['csrf_prenota'])) {
    $_SESSION['csrf_prenota'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['csrf_prenota'];

// Messaggio di conferma passato via PRG (evita doppie prenotazioni con F5)
$messaggioSuccesso = $_SESSION['flash_prenota_ok'] ?? null;
unset($_SESSION['flash_prenota_ok']);

$errori = [];
$erroreDb = false;

// Sport consentiti per filtro catalogo
$sportAmmessi = ['calcetto', 'tennis', 'padel'];
$filtroSport = strtolower(trim((string) ($_GET['sport'] ?? '')));
if (!in_array($filtroSport, $sportAmmessi, true)) {
    $filtroSport = '';
}

// Recupero campi dal DB
$campi = [];
$campiPerId = [];
try {
    $stmtCampi = $pdo->query(
        'SELECT id, nome, sport, superficie, coperto, durata_slot_min,
                tariffa_oraria, supplemento_luci, supplemento_attrezzatura, immagine
         FROM campi
         ORDER BY CASE sport
             WHEN \'calcetto\' THEN 1
             WHEN \'tennis\' THEN 2
             WHEN \'padel\' THEN 3
             ELSE 4
         END, id ASC'
    );
    $campi = $stmtCampi->fetchAll(PDO::FETCH_ASSOC);
    foreach ($campi as $c) {
        $campiPerId[(int) $c['id']] = $c;
    }
} catch (PDOException $e) {
    error_log('Errore caricamento campi prenota.php: ' . $e->getMessage());
    $erroreDb = true;
}

// Campi filtrati per la vista griglia
$campiVisibili = ($filtroSport === '')
    ? $campi
    : array_values(array_filter($campi, static function (array $c) use ($filtroSport): bool {
        return strtolower($c['sport']) === $filtroSport;
    }));

// Valori selezionati di default nel pannello prenotazione
$idCampoSelezionato = filter_input(INPUT_GET, 'campo', FILTER_VALIDATE_INT);
if (!$idCampoSelezionato || !isset($campiPerId[$idCampoSelezionato])) {
    $idCampoSelezionato = !empty($campiVisibili)
        ? (int) $campiVisibili[0]['id']
        : (!empty($campi) ? (int) $campi[0]['id'] : 0);
}
$dataSelezionata = trim((string) ($_GET['data'] ?? $oggi));
if (!dataValida($dataSelezionata) || $dataSelezionata < $oggi) {
    $dataSelezionata = $oggi;
}
$oraSelezionata = '';
$numGiocatoriSelezionato = 0;
$noleggioSelezionato = false;
$numRacchetteSelezionato = 1;

// ---------------------------------------------------------------------------
// Gestione invio prenotazione (POST)
// ---------------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['azione'] ?? '') === 'prenota') {
    $idCampoPost = filter_input(INPUT_POST, 'id_campo', FILTER_VALIDATE_INT);
    $dataPost = trim((string) ($_POST['data_prenotazione'] ?? ''));
    $oraPost = substr(trim((string) ($_POST['ora_inizio'] ?? '')), 0, 5);
    $numGiocatoriPost = filter_input(INPUT_POST, 'num_giocatori', FILTER_VALIDATE_INT);
    $noleggioPost = isset($_POST['noleggio_attrezzatura']) && $_POST['noleggio_attrezzatura'] === '1';
    $numRacchettePost = filter_input(INPUT_POST, 'num_racchette', FILTER_VALIDATE_INT);
    $tokenPost = (string) ($_POST['csrf_token'] ?? '');

    if ($idCampoPost && isset($campiPerId[$idCampoPost])) {
        $idCampoSelezionato = $idCampoPost;
    }
    if (dataValida($dataPost) && $dataPost >= $oggi) {
        $dataSelezionata = $dataPost;
    }
    $oraSelezionata = $oraPost;
    $numGiocatoriSelezionato = $numGiocatoriPost ?: 0;
    $noleggioSelezionato = $noleggioPost;
    $numRacchetteSelezionato = ($noleggioPost && $numRacchettePost && $numRacchettePost > 0)
        ? (int) $numRacchettePost
        : 1;

    if (!$utenteLoggato) {
        $errori[] = 'Devi accedere con il tuo account per confermare una prenotazione.';
    } elseif (!hash_equals($csrfToken, $tokenPost)) {
        $errori[] = 'Sessione del modulo non valida. Riprova ad inviare la prenotazione.';
    } elseif (!$idCampoPost || !isset($campiPerId[$idCampoPost])) {
        $errori[] = 'Seleziona un campo valido.';
    } elseif (!dataValida($dataPost) || $dataPost < $oggi) {
        $errori[] = 'Seleziona una data valida (oggi o successiva).';
    } else {
        $campoScelto = $campiPerId[$idCampoPost];
        $slotValidi = generaSlotCampo((int) $campoScelto['durata_slot_min']);
        $slotMatch = null;
        foreach ($slotValidi as $sv) {
            if ($sv['ora_inizio'] === $oraPost) {
                $slotMatch = $sv;
                break;
            }
        }

        if ($slotMatch === null) {
            $errori[] = 'Seleziona un orario valido dalla griglia degli slot.';
        } else {
            $inizioDt = DateTimeImmutable::createFromFormat('Y-m-d H:i', $dataPost . ' ' . $slotMatch['ora_inizio']);
            if (!$inizioDt || $inizioDt <= new DateTimeImmutable('now')) {
                $errori[] = 'Lo slot selezionato è già trascorso. Scegli un altro orario o una data futura.';
            }
        }

        $valGiocatori = ($numGiocatoriPost !== false && $numGiocatoriPost !== null)
            ? valutaGiocatoriSport($campoScelto['sport'], $numGiocatoriPost)
            : null;
        if ($valGiocatori === null) {
            $errori[] = 'Numero di giocatori non valido per lo sport selezionato.';
        }

        // Validazione numero racchette (da 1 al numero di giocatori selezionato)
        $numRacchetteFinali = 0;
        if ($noleggioPost && $valGiocatori !== null) {
            if ((float) $campoScelto['supplemento_attrezzatura'] <= 0.0) {
                $numRacchetteFinali = 0;
            } elseif (
                $numRacchettePost === false ||
                $numRacchettePost === null ||
                $numRacchettePost < 1 ||
                $numRacchettePost > (int) $numGiocatoriPost
            ) {
                $errori[] = 'Il numero di racchette deve essere compreso tra 1 e il numero di giocatori selezionato (' . (int) $numGiocatoriPost . ').';
            } else {
                $numRacchetteFinali = (int) $numRacchettePost;
            }
        }

        if (empty($errori)) {
            $oraInizioDb = $slotMatch['ora_inizio'] . ':00';
            $oraFineDb = $slotMatch['ora_fine'] . ':00';
            $calcolo = calcolaPrezzoSlot(
                $campoScelto,
                $dataPost,
                $slotMatch['ora_inizio'],
                $numRacchetteFinali,
                (int) $valGiocatori['max_giocatori']
            );

            try {
                $pdo->beginTransaction();

                // Advisory lock transazionale sul campo (non richiede privilegio UPDATE su campi)
                $stmtLock = $pdo->prepare('SELECT pg_advisory_xact_lock(:id)');
                $stmtLock->bindValue(':id', $idCampoPost, PDO::PARAM_INT);
                $stmtLock->execute();

                // Controllo manutenzione (allineato a api/get_slot.php: ultima nota inserita)
                $stmtMan = $pdo->prepare(
                    'SELECT nota
                     FROM manutenzioni
                     WHERE id_campo = :id_campo
                       AND :data BETWEEN data_inizio AND data_fine
                     ORDER BY id DESC
                     LIMIT 1'
                );
                $stmtMan->bindValue(':id_campo', $idCampoPost, PDO::PARAM_INT);
                $stmtMan->bindValue(':data', $dataPost, PDO::PARAM_STR);
                $stmtMan->execute();
                $man = $stmtMan->fetch(PDO::FETCH_ASSOC);

                if ($man) {
                    $pdo->rollBack();
                    $errori[] = 'Il campo è chiuso per manutenzione in questa data: ' . $man['nota'];
                } else {
                    // Controllo sovrapposizione con prenotazioni attive
                    $stmtCheck = $pdo->prepare(
                        "SELECT id
                         FROM prenotazioni
                         WHERE id_campo = :id_campo
                           AND data_prenotazione = :data
                           AND stato = 'attiva'
                           AND ora_inizio < :ora_fine
                           AND ora_fine > :ora_inizio
                         LIMIT 1"
                    );
                    $stmtCheck->bindValue(':id_campo', $idCampoPost, PDO::PARAM_INT);
                    $stmtCheck->bindValue(':data', $dataPost, PDO::PARAM_STR);
                    $stmtCheck->bindValue(':ora_fine', $oraFineDb, PDO::PARAM_STR);
                    $stmtCheck->bindValue(':ora_inizio', $oraInizioDb, PDO::PARAM_STR);
                    $stmtCheck->execute();

                    if ($stmtCheck->fetch()) {
                        $pdo->rollBack();
                        $errori[] = 'Spiacenti, questo slot è stato appena prenotato da un altro utente. Scegli un altro orario.';
                    } else {
                        $stmtIns = $pdo->prepare(
                            "INSERT INTO prenotazioni (
                                id_utente, id_campo, data_prenotazione, ora_inizio, ora_fine,
                                num_giocatori_attuali, max_giocatori, noleggio_attrezzatura,
                                partita_aperta, prezzo_totale, stato, importo_penale
                             ) VALUES (
                                :id_utente, :id_campo, :data_pren, :ora_inizio, :ora_fine,
                                :num_gioc, :max_gioc, :noleggio,
                                :partita_aperta, :prezzo_totale, 'attiva', 0.00
                             )
                             RETURNING id"
                        );
                        $stmtIns->bindValue(':id_utente', (int) $_SESSION['user_id'], PDO::PARAM_INT);
                        $stmtIns->bindValue(':id_campo', $idCampoPost, PDO::PARAM_INT);
                        $stmtIns->bindValue(':data_pren', $dataPost, PDO::PARAM_STR);
                        $stmtIns->bindValue(':ora_inizio', $oraInizioDb, PDO::PARAM_STR);
                        $stmtIns->bindValue(':ora_fine', $oraFineDb, PDO::PARAM_STR);
                        $stmtIns->bindValue(':num_gioc', (int) $numGiocatoriPost, PDO::PARAM_INT);
                        $stmtIns->bindValue(':max_gioc', (int) $valGiocatori['max_giocatori'], PDO::PARAM_INT);
                        $stmtIns->bindValue(':noleggio', $calcolo['noleggio_applicato'], PDO::PARAM_BOOL);
                        $stmtIns->bindValue(':partita_aperta', $valGiocatori['partita_aperta'], PDO::PARAM_BOOL);
                        $stmtIns->bindValue(':prezzo_totale', number_format($calcolo['totale'], 2, '.', ''), PDO::PARAM_STR);
                        $stmtIns->execute();

                        $idNuova = (int) $stmtIns->fetchColumn();
                        $pdo->commit();

                        $_SESSION['flash_prenota_ok'] = [
                            'id'             => $idNuova,
                            'campo'          => $campoScelto['nome'],
                            'data'           => date('d/m/Y', strtotime($dataPost)),
                            'orario'         => $slotMatch['ora_inizio'] . '–' . $slotMatch['ora_fine'],
                            'totale'         => number_format($calcolo['totale'], 2, ',', '.'),
                            'num_racchette'  => (int) $calcolo['num_racchette'],
                            'partita_aperta' => $valGiocatori['partita_aperta'],
                            'mancanti'       => (int) $valGiocatori['max_giocatori'] - (int) $numGiocatoriPost,
                        ];

                        $queryRedirect = ($filtroSport !== '') ? '?sport=' . urlencode($filtroSport) : '';
                        header('Location: prenota.php' . $queryRedirect);
                        exit;
                    }
                }
            } catch (PDOException $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                if ((string) $e->getCode() === '23505') {
                    $errori[] = 'Questo slot risulta già occupato. Scegli un altro orario.';
                } else {
                    error_log('Errore INSERT prenotazione CourtSide: ' . $e->getMessage());
                    $errori[] = 'Errore temporaneo durante il salvataggio della prenotazione. Riprova tra poco.';
                }
            }
        }
    }
}

$infoLuciOggi = sogliaLuciPerData($dataSelezionata);
$campoAttivo = $campiPerId[$idCampoSelezionato] ?? null;

$titoloPagina = 'CourtSide — Campi e Prenotazioni';
$scriptPagina = ['js/prenota.js'];

require_once __DIR__ . '/includes/header.php';
?>

<section class="sezione">
    <h1>Campi e Prenotazioni</h1>
    <p>
        Scegli il campo, la data e lo slot disponibile. Le tariffe si riferiscono all'<strong>intero slot</strong>
        (60 min per calcetto e tennis, 90 min per il padel).
        Il supplemento luci serali si applica in base alla stagione (inverno dalle 16:00, primavera/autunno dalle 18:00, estate dalle 20:00).
    </p>

    <?php if ($erroreDb): ?>
        <div class="alert alert-error" role="alert">
            Al momento non è possibile caricare l'elenco dei campi. Riprova tra poco.
        </div>
    <?php endif; ?>

    <?php if ($messaggioSuccesso): ?>
        <div class="alert alert-success" role="status">
            <strong>Prenotazione confermata (#<?= (int) $messaggioSuccesso['id'] ?>)!</strong>
            Campo <strong><?= htmlspecialchars($messaggioSuccesso['campo'], ENT_QUOTES, 'UTF-8') ?></strong>
            il <?= htmlspecialchars($messaggioSuccesso['data'], ENT_QUOTES, 'UTF-8') ?>
            alle <?= htmlspecialchars($messaggioSuccesso['orario'], ENT_QUOTES, 'UTF-8') ?>
            — Totale: <strong>€ <?= htmlspecialchars($messaggioSuccesso['totale'], ENT_QUOTES, 'UTF-8') ?></strong>
            <?php if (!empty($messaggioSuccesso['num_racchette'])): ?>
                (<?= (int) $messaggioSuccesso['num_racchette'] ?> racchett<?= (int) $messaggioSuccesso['num_racchette'] === 1 ? 'a inclusa' : 'e incluse' ?>)
            <?php endif; ?>.
            <?php if (!empty($messaggioSuccesso['partita_aperta'])): ?>
                <br>La partita è stata pubblicata automaticamente in bacheca (mancano <?= (int) $messaggioSuccesso['mancanti'] ?> giocator<?= (int) $messaggioSuccesso['mancanti'] === 1 ? 'e' : 'i' ?>).
            <?php endif; ?>
            <br><a href="area_utente.php">Vai alle tue prenotazioni →</a>
        </div>
    <?php endif; ?>

    <?php if (!empty($errori)): ?>
        <div class="alert alert-error" role="alert">
            <ul>
                <?php foreach ($errori as $err): ?>
                    <li><?= htmlspecialchars($err, ENT_QUOTES, 'UTF-8') ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <!-- FILTRI SPORT -->
    <div class="filtri-sport" role="navigation" aria-label="Filtra campi per sport">
        <a href="prenota.php" class="btn <?= $filtroSport === '' ? 'btn-primary' : 'btn-secondary' ?>">Tutti</a>
        <a href="prenota.php?sport=calcetto" class="btn <?= $filtroSport === 'calcetto' ? 'btn-primary' : 'btn-secondary' ?>">Calcetto</a>
        <a href="prenota.php?sport=tennis" class="btn <?= $filtroSport === 'tennis' ? 'btn-primary' : 'btn-secondary' ?>">Tennis</a>
        <a href="prenota.php?sport=padel" class="btn <?= $filtroSport === 'padel' ? 'btn-primary' : 'btn-secondary' ?>">Padel</a>
    </div>

    <!-- GRIGLIA CAMPI -->
    <?php if (!empty($campiVisibili)): ?>
        <div class="card-grid">
            <?php foreach ($campiVisibili as $campo): ?>
                <?php
                $idC = (int) $campo['id'];
                $imgPath = percorsoImmagineCampo($campo['immagine'] ?? null, __DIR__ . '/img');
                $isCoperto = boolPg($campo['coperto']);
                $isAttivo = ($idC === $idCampoSelezionato);
                $suppAttrTot = (float) $campo['supplemento_attrezzatura'];
                $sportLower = strtolower($campo['sport']);
                ?>
                <article class="card card-campo <?= $isAttivo ? 'campo-selezionato' : '' ?>" data-campo-card="<?= $idC ?>">
                    <figure>
                        <?php if ($imgPath !== null): ?>
                            <img src="<?= htmlspecialchars($imgPath, ENT_QUOTES, 'UTF-8') ?>"
                                 alt="<?= htmlspecialchars($campo['nome'], ENT_QUOTES, 'UTF-8') ?>">
                        <?php else: ?>
                            <div class="campo-placeholder">
                                <span><?= htmlspecialchars(ucfirst($campo['sport']), ENT_QUOTES, 'UTF-8') ?></span>
                            </div>
                        <?php endif; ?>
                        <figcaption>
                            <?= htmlspecialchars(ucfirst($campo['sport']), ENT_QUOTES, 'UTF-8') ?>
                            — <?= htmlspecialchars(ucfirst($campo['superficie']), ENT_QUOTES, 'UTF-8') ?>
                        </figcaption>
                    </figure>

                    <h3><?= htmlspecialchars($campo['nome'], ENT_QUOTES, 'UTF-8') ?></h3>
                    <p>
                        <span class="badge"><?= $isCoperto ? 'Indoor' : 'Outdoor' ?></span>
                        Slot da <?= (int) $campo['durata_slot_min'] ?> min
                    </p>
                    <p class="dettagli-tariffe">
                        <strong>€ <?= number_format((float) $campo['tariffa_oraria'], 2, ',', '.') ?> / slot</strong><br>
                        <small>
                            Luci serali: +€ <?= number_format((float) $campo['supplemento_luci'], 2, ',', '.') ?>
                            <?php if ($suppAttrTot > 0): ?>
                                <?php if ($sportLower === 'tennis'): ?>
                                    <?php
                                    $rSing = costoUnitarioRacchetta($suppAttrTot, 2);
                                    $rDoppio = costoUnitarioRacchetta($suppAttrTot, 4);
                                    ?>
                                    <br>Racchette: +€ <?= number_format($rSing, 2, ',', '.') ?>/cad. (sing.) · +€ <?= number_format($rDoppio, 2, ',', '.') ?>/cad. (doppio)
                                <?php else: ?>
                                    <?php $rUnit = costoUnitarioRacchetta($suppAttrTot, 4); ?>
                                    &nbsp;|&nbsp; Racchette: +€ <?= number_format($rUnit, 2, ',', '.') ?>/cad.
                                <?php endif; ?>
                            <?php endif; ?>
                        </small>
                    </p>
                    <button type="button"
                            class="btn btn-primary btn-block btn-scegli-campo"
                            data-id-campo="<?= $idC ?>">
                        Scegli data e orario
                    </button>
                </article>
            <?php endforeach; ?>
        </div>
    <?php elseif (!$erroreDb): ?>
        <p>Nessun campo disponibile per il filtro selezionato.</p>
    <?php endif; ?>
</section>

<!-- PANNELLO PRENOTAZIONE -->
<?php if (!empty($campi)): ?>
<section class="sezione" id="pannello-prenotazione">
    <h2>Prenota il tuo slot</h2>
    <div class="card prenota-box">
        <form id="form-prenotazione"
              method="POST"
              action="prenota.php<?= $filtroSport !== '' ? '?sport=' . htmlspecialchars(urlencode($filtroSport), ENT_QUOTES, 'UTF-8') : '' ?>"
              data-loggato="<?= $utenteLoggato ? '1' : '0' ?>"
              data-ora-iniziale="<?= htmlspecialchars($oraSelezionata, ENT_QUOTES, 'UTF-8') ?>"
              data-giocatori-iniziali="<?= (int) $numGiocatoriSelezionato ?>"
              data-racchette-iniziali="<?= $noleggioSelezionato ? (int) $numRacchetteSelezionato : 0 ?>"
              novalidate>
            <input type="hidden" name="azione" value="prenota">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" id="input-ora-inizio" name="ora_inizio" value="<?= htmlspecialchars($oraSelezionata, ENT_QUOTES, 'UTF-8') ?>">

            <div class="prenota-controlli">
                <div class="form-group">
                    <label for="select-campo">Campo</label>
                    <select id="select-campo" name="id_campo" required>
                        <?php foreach ($campi as $c): ?>
                            <option value="<?= (int) $c['id'] ?>"
                                    data-sport="<?= htmlspecialchars(strtolower($c['sport']), ENT_QUOTES, 'UTF-8') ?>"
                                    data-durata="<?= (int) $c['durata_slot_min'] ?>"
                                    data-tariffa="<?= htmlspecialchars(number_format((float) $c['tariffa_oraria'], 2, '.', ''), ENT_QUOTES, 'UTF-8') ?>"
                                    data-luci="<?= htmlspecialchars(number_format((float) $c['supplemento_luci'], 2, '.', ''), ENT_QUOTES, 'UTF-8') ?>"
                                    data-attrezzatura="<?= htmlspecialchars(number_format((float) $c['supplemento_attrezzatura'], 2, '.', ''), ENT_QUOTES, 'UTF-8') ?>"
                                    <?= ((int) $c['id'] === $idCampoSelezionato) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($c['nome'], ENT_QUOTES, 'UTF-8') ?>
                                (<?= htmlspecialchars(ucfirst($c['sport']), ENT_QUOTES, 'UTF-8') ?>, € <?= number_format((float) $c['tariffa_oraria'], 2, ',', '.') ?>/slot)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="input-data">Data</label>
                    <input type="date"
                           id="input-data"
                           name="data_prenotazione"
                           min="<?= htmlspecialchars($oggi, ENT_QUOTES, 'UTF-8') ?>"
                           value="<?= htmlspecialchars($dataSelezionata, ENT_QUOTES, 'UTF-8') ?>"
                           required>
                </div>
            </div>

            <p id="info-luci-stagione" class="info-stagione">
                Fascia illuminazione serale per la data scelta:
                <strong><?= htmlspecialchars($infoLuciOggi['stagione'], ENT_QUOTES, 'UTF-8') ?> (dalle <?= htmlspecialchars($infoLuciOggi['ora'], ENT_QUOTES, 'UTF-8') ?>)</strong>.
            </p>

            <!-- GRIGLIA SLOT CARICATA VIA FETCH -->
            <div class="form-group">
                <label>Orari disponibili</label>
                <div id="stato-slot" class="alert alert-info" hidden></div>
                <div id="griglia-slot" class="griglia-slot" role="radiogroup" aria-label="Selezione orario">
                    <p>Seleziona un campo e una data per visualizzare gli slot.</p>
                </div>
                <div class="legenda-slot">
                    <span><i class="dot dot-libero"></i> Libero</span>
                    <span><i class="dot dot-selezionato"></i> Selezionato</span>
                    <span><i class="dot dot-occupato"></i> Occupato</span>
                    <span><i class="dot dot-passato"></i> Passato / Chiuso</span>
                    <span><small>* = supplemento luci serali incluso</small></span>
                </div>
                <span id="errore-slot" class="errore-campo" role="alert"></span>
            </div>

            <div class="prenota-controlli prenota-controlli-giocatori">
                <div class="form-group">
                    <label for="select-giocatori">Numero giocatori</label>
                    <select id="select-giocatori" name="num_giocatori" required>
                        <?php if ($campoAttivo): ?>
                            <?php foreach (opzioniGiocatoriSport($campoAttivo['sport']) as $opz): ?>
                                <option value="<?= (int) $opz['valore'] ?>"
                                        <?= ($numGiocatoriSelezionato === (int) $opz['valore']) ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($opz['label'], ENT_QUOTES, 'UTF-8') ?>
                                </option>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </select>
                </div>

                <div class="form-group" id="box-noleggio">
                    <span class="label-gruppo">Attrezzatura</span>
                    <div class="noleggio-riga">
                        <label class="checkbox-label" for="check-noleggio">
                            <input type="checkbox"
                                   id="check-noleggio"
                                   name="noleggio_attrezzatura"
                                   value="1"
                                   <?= $noleggioSelezionato ? 'checked' : '' ?>>
                            <span>Noleggio racchette</span>
                        </label>
                        <div class="stepper-racchette disabilitato" id="stepper-racchette" aria-label="Numero racchette">
                            <button type="button" id="btn-racchette-meno" class="stepper-btn" aria-label="Riduci numero racchette" disabled>−</button>
                            <input type="number"
                                   id="input-num-racchette"
                                   name="num_racchette"
                                   class="stepper-input"
                                   min="1"
                                   max="4"
                                   step="1"
                                   value="<?= (int) $numRacchetteSelezionato ?>"
                                   aria-label="Numero di racchette da noleggiare"
                                   disabled>
                            <button type="button" id="btn-racchette-piu" class="stepper-btn" aria-label="Aumenta numero racchette" disabled>+</button>
                        </div>
                    </div>
                    <p class="noleggio-prezzo" id="noleggio-prezzo-live" aria-live="polite">
                        <strong id="noleggio-prezzo-valore">€ 0,00</strong>
                        <small id="noleggio-prezzo-dettaglio"></small>
                    </p>
                </div>
            </div>

            <div id="avviso-partita-aperta" class="alert alert-info" hidden></div>

            <!-- RIEPILOGO PREVENTIVO -->
            <div class="riepilogo-prezzo" id="riepilogo-prezzo" aria-live="polite">
                <h3>Riepilogo preventivo</h3>
                <ul class="lista-riepilogo">
                    <li><span>Slot selezionato</span><strong id="rep-slot">—</strong></li>
                    <li><span>Quota campo (slot)</span><span id="rep-base">€ 0,00</span></li>
                    <li><span>Supplemento luci serali</span><span id="rep-luci">€ 0,00</span></li>
                    <li id="riga-rep-attr"><span id="rep-attr-label">Noleggio racchette</span><span id="rep-attr">€ 0,00</span></li>
                    <li class="riga-totale"><span>Totale stimato</span><strong id="rep-totale">€ 0,00</strong></li>
                </ul>
            </div>

            <?php if ($utenteLoggato): ?>
                <button type="submit" id="btn-conferma-prenotazione" class="btn btn-primary btn-block" disabled>
                    Conferma prenotazione
                </button>
            <?php else: ?>
                <div class="alert alert-info">
                    Per completare la prenotazione devi avere un account attivo.
                    <a href="accesso.php?tab=login"><strong>Accedi</strong></a> oppure
                    <a href="accesso.php?tab=registrazione"><strong>Registrati</strong></a>.
                </div>
            <?php endif; ?>
        </form>
    </div>
</section>
<?php endif; ?>

<?php require_once __DIR__ . '/includes/footer.php'; ?>