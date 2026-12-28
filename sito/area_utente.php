<?php
/**
 * Area utente: prenotazioni attive e storico, bacheca partite aperte
 * (con opzione noleggio racchetta individuale proporzionale), gestione profilo e cambio password.
 * Percorso: sito/area_utente.php
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/includes/db_connect.php';
require_once __DIR__ . '/includes/tariffe.php';

if (empty($_SESSION['user_id'])) {
    header('Location: accesso.php?tab=login');
    exit;
}

function lunghezzaTesto(string $testo): int {
    return function_exists('mb_strlen') ? mb_strlen($testo, 'UTF-8') : strlen($testo);
}

function dataOraPrenotazione(string $data, string $ora): ?DateTimeImmutable {
    $oraShort = substr(trim($ora), 0, 5);
    $dt = DateTimeImmutable::createFromFormat('!Y-m-d H:i', trim($data) . ' ' . $oraShort);
    return $dt ?: null;
}

function formatEuro(float $valore): string {
    return '€ ' . number_format($valore, 2, ',', '.');
}

// Token CSRF dedicato all'area utente
if (empty($_SESSION['csrf_area_utente'])) {
    $_SESSION['csrf_area_utente'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['csrf_area_utente'];

// Messaggi flash PRG
$messaggioOk = $_SESSION['flash_area_ok'] ?? null;
$errori = $_SESSION['flash_area_err'] ?? [];
unset($_SESSION['flash_area_ok'], $_SESSION['flash_area_err']);

if (!is_array($errori)) {
    $errori = [];
}

$uid = (int) $_SESSION['user_id'];
$adesso = new DateTimeImmutable('now');
$adessoSql = $adesso->format('Y-m-d H:i:s');
$limiteGratis = $adesso->modify('+24 hours');

// Filtro sport opzionale per la bacheca partite aperte
$sportAmmessi = ['calcetto', 'tennis', 'padel'];
$filtroSport = strtolower(trim((string) ($_GET['sport'] ?? '')));
if (!in_array($filtroSport, $sportAmmessi, true)) {
    $filtroSport = '';
}
$querySport = ($filtroSport !== '') ? '?sport=' . urlencode($filtroSport) : '';

// Caricamento penale fissa da impostazioni
$penaleDisdetta = 25.00;
$erroreDb = false;

try {
    $stmtPenale = $pdo->prepare("SELECT valore FROM impostazioni WHERE chiave = 'penale_disdetta' LIMIT 1");
    $stmtPenale->execute();
    $valPenale = $stmtPenale->fetchColumn();
    if ($valPenale !== false) {
        $penaleDisdetta = round((float) $valPenale, 2);
    } else {
        error_log('Impostazione penale_disdetta mancante in CourtSide: uso fallback 25.00');
    }
} catch (PDOException $e) {
    error_log('Errore lettura penale_disdetta area_utente.php: ' . $e->getMessage());
    $erroreDb = true;
}

// ---------------------------------------------------------------------------
// Gestione azioni POST (PRG)
// ---------------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $azione = (string) ($_POST['azione'] ?? '');
    $tokenPost = (string) ($_POST['csrf_token'] ?? '');
    $anchorRedirect = '';
    $usaFiltroSport = false;

    if (!hash_equals($csrfToken, $tokenPost)) {
        $_SESSION['flash_area_err'] = ['Sessione del modulo non valida. Riprova.'];
        header('Location: area_utente.php' . $querySport);
        exit;
    }

    if ($azione === 'unisciti') {
        $anchorRedirect = '#partite-aperte';
        $usaFiltroSport = true;
        $idPren = filter_input(INPUT_POST, 'id_prenotazione', FILTER_VALIDATE_INT);
        $richiedeRacchettaPost = isset($_POST['noleggio_racchetta']) && $_POST['noleggio_racchetta'] === '1';

        if (!$idPren || $idPren <= 0) {
            $_SESSION['flash_area_err'] = ['Partita selezionata non valida.'];
        } else {
            try {
                $pdo->beginTransaction();

                $stmtPren = $pdo->prepare(
                    "SELECT p.id, p.id_utente, p.data_prenotazione, p.ora_inizio, p.ora_fine,
                            p.num_giocatori_attuali, p.max_giocatori, p.noleggio_attrezzatura,
                            p.partita_aperta, p.stato,
                            c.nome AS nome_campo, c.supplemento_attrezzatura
                     FROM prenotazioni p
                     JOIN campi c ON p.id_campo = c.id
                     WHERE p.id = :id
                     FOR UPDATE OF p"
                );
                $stmtPren->bindValue(':id', $idPren, PDO::PARAM_INT);
                $stmtPren->execute();
                $p = $stmtPren->fetch(PDO::FETCH_ASSOC);

                if (!$p || $p['stato'] !== 'attiva' || !boolPg($p['partita_aperta'])) {
                    $pdo->rollBack();
                    $_SESSION['flash_area_err'] = ['Questa partita non è più disponibile in bacheca.'];
                } else {
                    $inizioDt = dataOraPrenotazione($p['data_prenotazione'], $p['ora_inizio']);
                    if (!$inizioDt || $inizioDt <= $adesso) {
                        $pdo->rollBack();
                        $_SESSION['flash_area_err'] = ['Questa partita è già iniziata o trascorsa.'];
                    } elseif ((int) $p['id_utente'] === $uid) {
                        $pdo->rollBack();
                        $_SESSION['flash_area_err'] = ['Non puoi unirti a una partita prenotata da te.'];
                    } elseif ((int) $p['num_giocatori_attuali'] >= (int) $p['max_giocatori']) {
                        $pdo->rollBack();
                        $_SESSION['flash_area_err'] = ['Spiacenti, l\'ultimo posto disponibile è appena stato occupato.'];
                    } else {
                        $costoRacchetta = costoUnitarioRacchetta(
                            (float) $p['supplemento_attrezzatura'],
                            (int) $p['max_giocatori']
                        );
                        $conRacchetta = ($richiedeRacchettaPost && $costoRacchetta > 0.0);
                        $nuovoNoleggio = boolPg($p['noleggio_attrezzatura']) || $conRacchetta;
                        $deltaPrezzo = $conRacchetta ? $costoRacchetta : 0.00;

                        $stmtIns = $pdo->prepare(
                            'INSERT INTO partecipanti_partite (id_prenotazione, id_utente)
                             VALUES (:idp, :uid)'
                        );
                        $stmtIns->bindValue(':idp', $idPren, PDO::PARAM_INT);
                        $stmtIns->bindValue(':uid', $uid, PDO::PARAM_INT);
                        $stmtIns->execute();

                        $stmtUpd = $pdo->prepare(
                            'UPDATE prenotazioni
                             SET num_giocatori_attuali = num_giocatori_attuali + 1,
                                 noleggio_attrezzatura = :noleggio,
                                 prezzo_totale = prezzo_totale + CAST(:delta_prezzo AS NUMERIC(7,2))
                             WHERE id = :id'
                        );
                        $stmtUpd->bindValue(':noleggio', $nuovoNoleggio, PDO::PARAM_BOOL);
                        $stmtUpd->bindValue(':delta_prezzo', number_format($deltaPrezzo, 2, '.', ''), PDO::PARAM_STR);
                        $stmtUpd->bindValue(':id', $idPren, PDO::PARAM_INT);
                        $stmtUpd->execute();

                        $pdo->commit();

                        $nuovi = (int) $p['num_giocatori_attuali'] + 1;
                        $max = (int) $p['max_giocatori'];
                        $notaRacc = $conRacchetta
                            ? sprintf(' (con 1 racchetta a noleggio, +%s)', formatEuro($costoRacchetta))
                            : '';
                        $_SESSION['flash_area_ok'] = sprintf(
                            'Ti sei unito alla partita sul campo %s del %s alle %s%s (%d/%d giocatori).',
                            $p['nome_campo'],
                            date('d/m/Y', strtotime($p['data_prenotazione'])),
                            substr((string) $p['ora_inizio'], 0, 5),
                            $notaRacc,
                            $nuovi,
                            $max
                        );
                    }
                }
            } catch (PDOException $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                if ((string) $e->getCode() === '23505') {
                    $_SESSION['flash_area_err'] = ['Risulti già iscritto a questa partita.'];
                } else {
                    error_log('Errore unisciti area_utente.php: ' . $e->getMessage());
                    $_SESSION['flash_area_err'] = ['Errore temporaneo durante l\'iscrizione. Riprova tra poco.'];
                }
            }
        }
    } elseif ($azione === 'lascia') {
        $anchorRedirect = '#le-tue-prenotazioni';
        $idPren = filter_input(INPUT_POST, 'id_prenotazione', FILTER_VALIDATE_INT);

        if (!$idPren || $idPren <= 0) {
            $_SESSION['flash_area_err'] = ['Partita selezionata non valida.'];
        } else {
            try {
                $pdo->beginTransaction();

                $stmtPren = $pdo->prepare(
                    "SELECT p.id, p.data_prenotazione, p.ora_inizio, p.stato, p.noleggio_attrezzatura,
                            c.nome AS nome_campo
                     FROM prenotazioni p
                     JOIN campi c ON p.id_campo = c.id
                     WHERE p.id = :id
                     FOR UPDATE OF p"
                );
                $stmtPren->bindValue(':id', $idPren, PDO::PARAM_INT);
                $stmtPren->execute();
                $p = $stmtPren->fetch(PDO::FETCH_ASSOC);

                if (!$p || $p['stato'] !== 'attiva') {
                    $pdo->rollBack();
                    $_SESSION['flash_area_err'] = ['Questa prenotazione non risulta più attiva.'];
                } else {
                    $inizioDt = dataOraPrenotazione($p['data_prenotazione'], $p['ora_inizio']);
                    if (!$inizioDt || $inizioDt <= $adesso) {
                        $pdo->rollBack();
                        $_SESSION['flash_area_err'] = ['Non puoi lasciare una partita già iniziata o trascorsa.'];
                    } else {
                        $stmtDel = $pdo->prepare(
                            'DELETE FROM partecipanti_partite
                             WHERE id_prenotazione = :idp AND id_utente = :uid'
                        );
                        $stmtDel->bindValue(':idp', $idPren, PDO::PARAM_INT);
                        $stmtDel->bindValue(':uid', $uid, PDO::PARAM_INT);
                        $stmtDel->execute();

                        if ($stmtDel->rowCount() === 0) {
                            $pdo->rollBack();
                            $_SESSION['flash_area_err'] = ['Non risulti iscritto a questa partita.'];
                        } else {
                            $stmtUpd = $pdo->prepare(
                                'UPDATE prenotazioni
                                 SET num_giocatori_attuali = GREATEST(num_giocatori_attuali - 1, 1)
                                 WHERE id = :id'
                            );
                            $stmtUpd->bindValue(':id', $idPren, PDO::PARAM_INT);
                            $stmtUpd->execute();

                            $pdo->commit();
                            $notaRacc = boolPg($p['noleggio_attrezzatura'])
                                ? ' Se avevi richiesto una racchetta a noleggio, l\'adeguamento dell\'attrezzatura va comunicato al centro.'
                                : '';
                            $_SESSION['flash_area_ok'] = sprintf(
                                'Hai lasciato la partita sul campo %s del %s alle %s. Il posto è tornato disponibile in bacheca.%s',
                                $p['nome_campo'],
                                date('d/m/Y', strtotime($p['data_prenotazione'])),
                                substr((string) $p['ora_inizio'], 0, 5),
                                $notaRacc
                            );
                        }
                    }
                }
            } catch (PDOException $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('Errore lascia partita area_utente.php: ' . $e->getMessage());
                $_SESSION['flash_area_err'] = ['Errore temporaneo durante l\'operazione. Riprova tra poco.'];
            }
        }
    } elseif ($azione === 'disdici') {
        $anchorRedirect = '#le-tue-prenotazioni';
        $idPren = filter_input(INPUT_POST, 'id_prenotazione', FILTER_VALIDATE_INT);

        if (!$idPren || $idPren <= 0) {
            $_SESSION['flash_area_err'] = ['Prenotazione selezionata non valida.'];
        } else {
            try {
                $pdo->beginTransaction();

                $stmtPren = $pdo->prepare(
                    "SELECT p.id, p.id_utente, p.data_prenotazione, p.ora_inizio, p.stato,
                            c.nome AS nome_campo
                     FROM prenotazioni p
                     JOIN campi c ON p.id_campo = c.id
                     WHERE p.id = :id
                     FOR UPDATE OF p"
                );
                $stmtPren->bindValue(':id', $idPren, PDO::PARAM_INT);
                $stmtPren->execute();
                $p = $stmtPren->fetch(PDO::FETCH_ASSOC);

                if (!$p || (int) $p['id_utente'] !== $uid) {
                    $pdo->rollBack();
                    $_SESSION['flash_area_err'] = ['Non hai i permessi per annullare questa prenotazione.'];
                } elseif ($p['stato'] !== 'attiva') {
                    $pdo->rollBack();
                    $_SESSION['flash_area_err'] = ['Questa prenotazione risulta già annullata.'];
                } else {
                    $inizioDt = dataOraPrenotazione($p['data_prenotazione'], $p['ora_inizio']);
                    if (!$inizioDt || $inizioDt <= $adesso) {
                        $pdo->rollBack();
                        $_SESSION['flash_area_err'] = ['Non è possibile annullare una prenotazione già iniziata o trascorsa.'];
                    } else {
                        $conPenale = ($inizioDt < $limiteGratis);
                        $penaleApplicata = $conPenale ? $penaleDisdetta : 0.00;

                        $stmtUpd = $pdo->prepare(
                            "UPDATE prenotazioni
                             SET stato = 'annullata',
                                 partita_aperta = FALSE,
                                 importo_penale = :penale
                             WHERE id = :id"
                        );
                        $stmtUpd->bindValue(':penale', number_format($penaleApplicata, 2, '.', ''), PDO::PARAM_STR);
                        $stmtUpd->bindValue(':id', $idPren, PDO::PARAM_INT);
                        $stmtUpd->execute();

                        $pdo->commit();

                        if ($conPenale) {
                            $_SESSION['flash_area_ok'] = sprintf(
                                'Prenotazione #%d (%s, %s alle %s) annullata. Poiché mancavano meno di 24 ore è stata registrata una penale di %s.',
                                $idPren,
                                $p['nome_campo'],
                                date('d/m/Y', strtotime($p['data_prenotazione'])),
                                substr((string) $p['ora_inizio'], 0, 5),
                                formatEuro($penaleApplicata)
                            );
                        } else {
                            $_SESSION['flash_area_ok'] = sprintf(
                                'Prenotazione #%d (%s, %s alle %s) annullata gratuitamente.',
                                $idPren,
                                $p['nome_campo'],
                                date('d/m/Y', strtotime($p['data_prenotazione'])),
                                substr((string) $p['ora_inizio'], 0, 5)
                            );
                        }
                    }
                }
            } catch (PDOException $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('Errore disdetta area_utente.php: ' . $e->getMessage());
                $_SESSION['flash_area_err'] = ['Errore temporaneo durante la disdetta. Riprova tra poco.'];
            }
        }
    } elseif ($azione === 'aggiorna_profilo') {
        $anchorRedirect = '#profilo';
        $nome = trim((string) ($_POST['nome'] ?? ''));
        $cognome = trim((string) ($_POST['cognome'] ?? ''));
        $sport = strtolower(trim((string) ($_POST['sport_preferito'] ?? '')));

        $errProfilo = [];
        if (lunghezzaTesto($nome) < 2 || lunghezzaTesto($nome) > 50) {
            $errProfilo[] = 'Il nome deve avere tra 2 e 50 caratteri.';
        }
        if (lunghezzaTesto($cognome) < 2 || lunghezzaTesto($cognome) > 50) {
            $errProfilo[] = 'Il cognome deve avere tra 2 e 50 caratteri.';
        }
        if (!in_array($sport, $sportAmmessi, true)) {
            $errProfilo[] = 'Seleziona uno sport preferito valido.';
        }

        if (!empty($errProfilo)) {
            $_SESSION['flash_area_err'] = $errProfilo;
        } else {
            try {
                $stmtUpd = $pdo->prepare(
                    'UPDATE utenti
                     SET nome = :nome, cognome = :cognome, sport_preferito = :sport
                     WHERE id = :uid'
                );
                $stmtUpd->execute([
                    ':nome'    => $nome,
                    ':cognome' => $cognome,
                    ':sport'   => $sport,
                    ':uid'     => $uid,
                ]);
                $_SESSION['nome'] = $nome;
                $_SESSION['cognome'] = $cognome;
                $_SESSION['flash_area_ok'] = 'Profilo aggiornato correttamente.';
            } catch (PDOException $e) {
                error_log('Errore aggiornamento profilo area_utente.php: ' . $e->getMessage());
                $_SESSION['flash_area_err'] = ['Errore temporaneo durante l\'aggiornamento del profilo.'];
            }
        }
    } elseif ($azione === 'cambia_password') {
        $anchorRedirect = '#profilo';
        $pwAttuale = (string) ($_POST['password_attuale'] ?? '');
        $pwNuova = (string) ($_POST['nuova_password'] ?? '');
        $pwConferma = (string) ($_POST['conferma_password'] ?? '');

        $errPw = [];
        if ($pwAttuale === '') {
            $errPw[] = 'Inserisci la password attuale.';
        }
        if (lunghezzaTesto($pwNuova) < 6) {
            $errPw[] = 'La nuova password deve contenere almeno 6 caratteri.';
        }
        if ($pwNuova !== $pwConferma) {
            $errPw[] = 'La nuova password e la conferma non coincidono.';
        }

        if (!empty($errPw)) {
            $_SESSION['flash_area_err'] = $errPw;
        } else {
            try {
                $stmtHash = $pdo->prepare('SELECT password_hash FROM utenti WHERE id = :uid');
                $stmtHash->bindValue(':uid', $uid, PDO::PARAM_INT);
                $stmtHash->execute();
                $hashCorrente = $stmtHash->fetchColumn();

                if (!$hashCorrente || !password_verify($pwAttuale, (string) $hashCorrente)) {
                    $_SESSION['flash_area_err'] = ['La password attuale inserita non è corretta.'];
                } else {
                    $nuovoHash = password_hash($pwNuova, PASSWORD_DEFAULT);
                    $stmtUpd = $pdo->prepare('UPDATE utenti SET password_hash = :hash WHERE id = :uid');
                    $stmtUpd->bindValue(':hash', $nuovoHash, PDO::PARAM_STR);
                    $stmtUpd->bindValue(':uid', $uid, PDO::PARAM_INT);
                    $stmtUpd->execute();
                    $_SESSION['flash_area_ok'] = 'Password aggiornata correttamente.';
                }
            } catch (PDOException $e) {
                error_log('Errore cambio password area_utente.php: ' . $e->getMessage());
                $_SESSION['flash_area_err'] = ['Errore temporaneo durante il cambio password.'];
            }
        }
    } else {
        $_SESSION['flash_area_err'] = ['Azione non riconosciuta.'];
    }

    $destinazione = 'area_utente.php' . ($usaFiltroSport ? $querySport : '') . $anchorRedirect;
    header('Location: ' . $destinazione);
    exit;
}

// ---------------------------------------------------------------------------
// Caricamento dati per la pagina (GET)
// ---------------------------------------------------------------------------
$profilo = null;
$mieAttive = [];
$mieStorico = [];
$partecipantiPerPrenotazione = [];
$partecipazioniAttive = [];
$partecipazioniStorico = [];
$partiteAperte = [];

try {
    // 1. Profilo utente
    $stmtProfilo = $pdo->prepare(
        'SELECT id, nome, cognome, email, sport_preferito, ruolo
         FROM utenti
         WHERE id = :uid'
    );
    $stmtProfilo->bindValue(':uid', $uid, PDO::PARAM_INT);
    $stmtProfilo->execute();
    $profilo = $stmtProfilo->fetch(PDO::FETCH_ASSOC);

    if ($profilo === false) {
        $_SESSION = [];
        session_destroy();
        header('Location: accesso.php?tab=login');
        exit;
    }

    // 2. Prenotazioni create dall'utente
    $stmtMie = $pdo->prepare(
        'SELECT p.id, p.data_prenotazione, p.ora_inizio, p.ora_fine,
                p.num_giocatori_attuali, p.max_giocatori, p.noleggio_attrezzatura,
                p.partita_aperta, p.prezzo_totale, p.stato, p.importo_penale,
                c.nome AS nome_campo, c.sport, c.superficie, c.coperto
         FROM prenotazioni p
         JOIN campi c ON p.id_campo = c.id
         WHERE p.id_utente = :uid
         ORDER BY p.data_prenotazione DESC, p.ora_inizio DESC'
    );
    $stmtMie->bindValue(':uid', $uid, PDO::PARAM_INT);
    $stmtMie->execute();
    $tutteMie = $stmtMie->fetchAll(PDO::FETCH_ASSOC);

    $idsMieAttive = [];
    foreach ($tutteMie as $riga) {
        $inizioDt = dataOraPrenotazione($riga['data_prenotazione'], $riga['ora_inizio']);
        if ($riga['stato'] === 'attiva' && $inizioDt && $inizioDt >= $adesso) {
            $mieAttive[] = $riga;
            $idsMieAttive[] = (int) $riga['id'];
        } else {
            $mieStorico[] = $riga;
        }
    }

    usort($mieAttive, static function (array $a, array $b): int {
        return strcmp(
            $a['data_prenotazione'] . ' ' . $a['ora_inizio'],
            $b['data_prenotazione'] . ' ' . $b['ora_inizio']
        );
    });

    // Batch fetch dei partecipanti uniti alle mie prenotazioni attive
    if (!empty($idsMieAttive)) {
        $placeholders = [];
        $paramsPart = [];
        foreach ($idsMieAttive as $idx => $idP) {
            $ph = ':p' . $idx;
            $placeholders[] = $ph;
            $paramsPart[$ph] = $idP;
        }
        $stmtPart = $pdo->prepare(
            'SELECT pp.id_prenotazione, u.nome, u.cognome
             FROM partecipanti_partite pp
             JOIN utenti u ON pp.id_utente = u.id
             WHERE pp.id_prenotazione IN (' . implode(', ', $placeholders) . ')
             ORDER BY u.cognome ASC, u.nome ASC'
        );
        $stmtPart->execute($paramsPart);
        foreach ($stmtPart->fetchAll(PDO::FETCH_ASSOC) as $rowPart) {
            $idP = (int) $rowPart['id_prenotazione'];
            $partecipantiPerPrenotazione[$idP][] = trim($rowPart['nome'] . ' ' . $rowPart['cognome']);
        }
    }

    // 3. Partite a cui l'utente si è unito come partecipante
    $stmtUnite = $pdo->prepare(
        'SELECT p.id, p.data_prenotazione, p.ora_inizio, p.ora_fine,
                p.num_giocatori_attuali, p.max_giocatori, p.noleggio_attrezzatura,
                p.prezzo_totale, p.stato,
                c.nome AS nome_campo, c.sport, c.superficie, c.coperto,
                org.nome AS org_nome, org.cognome AS org_cognome
         FROM partecipanti_partite pp
         JOIN prenotazioni p ON pp.id_prenotazione = p.id
         JOIN campi c ON p.id_campo = c.id
         JOIN utenti org ON p.id_utente = org.id
         WHERE pp.id_utente = :uid
         ORDER BY p.data_prenotazione DESC, p.ora_inizio DESC'
    );
    $stmtUnite->bindValue(':uid', $uid, PDO::PARAM_INT);
    $stmtUnite->execute();
    foreach ($stmtUnite->fetchAll(PDO::FETCH_ASSOC) as $riga) {
        $inizioDt = dataOraPrenotazione($riga['data_prenotazione'], $riga['ora_inizio']);
        if ($riga['stato'] === 'attiva' && $inizioDt && $inizioDt >= $adesso) {
            $partecipazioniAttive[] = $riga;
        } else {
            $partecipazioniStorico[] = $riga;
        }
    }

    usort($partecipazioniAttive, static function (array $a, array $b): int {
        return strcmp(
            $a['data_prenotazione'] . ' ' . $a['ora_inizio'],
            $b['data_prenotazione'] . ' ' . $b['ora_inizio']
        );
    });

    // 4. Bacheca partite aperte future con posti disponibili
    $sqlAperte = "SELECT p.id, p.id_utente, p.data_prenotazione, p.ora_inizio, p.ora_fine,
                         p.num_giocatori_attuali, p.max_giocatori, p.noleggio_attrezzatura,
                         p.prezzo_totale,
                         c.nome AS nome_campo, c.sport, c.superficie, c.coperto,
                         c.tariffa_oraria, c.supplemento_luci, c.supplemento_attrezzatura,
                         u.nome AS org_nome, u.cognome AS org_cognome,
                         EXISTS (
                             SELECT 1
                             FROM partecipanti_partite pp
                             WHERE pp.id_prenotazione = p.id
                               AND pp.id_utente = :uid_check
                         ) AS gia_iscritto
                  FROM prenotazioni p
                  JOIN campi c ON p.id_campo = c.id
                  JOIN utenti u ON p.id_utente = u.id
                  WHERE p.stato = 'attiva'
                    AND p.partita_aperta = TRUE
                    AND p.num_giocatori_attuali < p.max_giocatori
                    AND (p.data_prenotazione + p.ora_inizio) >= CAST(:adesso AS TIMESTAMP)";

    $paramsAperte = [
        ':uid_check' => $uid,
        ':adesso'    => $adessoSql,
    ];
    if ($filtroSport !== '') {
        $sqlAperte .= ' AND LOWER(c.sport) = :sport';
        $paramsAperte[':sport'] = $filtroSport;
    }
    $sqlAperte .= ' ORDER BY p.data_prenotazione ASC, p.ora_inizio ASC';

    $stmtAperte = $pdo->prepare($sqlAperte);
    $stmtAperte->execute($paramsAperte);
    $partiteAperte = $stmtAperte->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log('Errore caricamento area_utente.php: ' . $e->getMessage());
    $erroreDb = true;
}

$titoloPagina = 'CourtSide — Partite Aperte e Profilo';
require_once __DIR__ . '/includes/header.php';
?>

<section class="sezione">
    <h1>Partite Aperte e Profilo</h1>
    <p>
        Gestisci le tue prenotazioni attive, unisciti a una partita aperta per completare la squadra
        oppure aggiorna i dati del tuo account. La disdetta è gratuita fino a 24 ore prima dell'inizio;
        oltre la soglia si applica una penale di <strong><?= formatEuro($penaleDisdetta) ?></strong>.
    </p>

    <?php if ($erroreDb): ?>
        <div class="alert alert-error" role="alert">
            Al momento non è possibile caricare tutti i dati della tua area personale. Riprova tra poco.
        </div>
    <?php endif; ?>

    <?php if ($messaggioOk !== null): ?>
        <div class="alert alert-success" role="status">
            <?= htmlspecialchars($messaggioOk, ENT_QUOTES, 'UTF-8') ?>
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
</section>

<!-- LE TUE PRENOTAZIONI E PARTECIPAZIONI -->
<section class="sezione" id="le-tue-prenotazioni">
    <h2>Le tue prenotazioni attive</h2>

    <?php if (!empty($mieAttive)): ?>
        <div class="card-grid">
            <?php foreach ($mieAttive as $p): ?>
                <?php
                $idP = (int) $p['id'];
                $inizioDt = dataOraPrenotazione($p['data_prenotazione'], $p['ora_inizio']);
                $annullabile = ($inizioDt !== null && $inizioDt > $adesso);
                $conPenale = ($inizioDt !== null && $inizioDt < $limiteGratis);
                $aperta = boolPg($p['partita_aperta']);
                $numG = (int) $p['num_giocatori_attuali'];
                $maxG = (int) $p['max_giocatori'];
                $uniti = $partecipantiPerPrenotazione[$idP] ?? [];
                ?>
                <article class="card">
                    <h3><?= htmlspecialchars($p['nome_campo'], ENT_QUOTES, 'UTF-8') ?></h3>
                    <p>
                        <span class="badge"><?= htmlspecialchars(ucfirst($p['sport']), ENT_QUOTES, 'UTF-8') ?></span>
                        <span class="badge"><?= boolPg($p['coperto']) ? 'Indoor' : 'Outdoor' ?></span>
                        <?php if ($aperta && $numG < $maxG): ?>
                            <span class="badge">Aperta in bacheca</span>
                        <?php elseif ($aperta): ?>
                            <span class="badge">Completa</span>
                        <?php else: ?>
                            <span class="badge">Privata</span>
                        <?php endif; ?>
                    </p>
                    <p>
                        <strong>Data:</strong> <?= htmlspecialchars(date('d/m/Y', strtotime($p['data_prenotazione'])), ENT_QUOTES, 'UTF-8') ?><br>
                        <strong>Orario:</strong> <?= htmlspecialchars(substr((string) $p['ora_inizio'], 0, 5), ENT_QUOTES, 'UTF-8') ?>–<?= htmlspecialchars(substr((string) $p['ora_fine'], 0, 5), ENT_QUOTES, 'UTF-8') ?><br>
                        <strong>Giocatori:</strong> <?= $numG ?> / <?= $maxG ?><br>
                        <strong>Totale prenotazione:</strong> <?= formatEuro((float) $p['prezzo_totale']) ?>
                        <?php if (boolPg($p['noleggio_attrezzatura'])): ?>
                            <small>(noleggio racchette incluso)</small>
                        <?php endif; ?>
                    </p>

                    <?php if (!empty($uniti)): ?>
                        <p>
                            <small><strong>Uniti dalla bacheca:</strong>
                                <?= htmlspecialchars(implode(', ', $uniti), ENT_QUOTES, 'UTF-8') ?>
                            </small>
                        </p>
                    <?php endif; ?>

                    <?php if ($annullabile): ?>
                        <form method="POST" action="area_utente.php" class="azioni-card">
                            <input type="hidden" name="azione" value="disdici">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                            <input type="hidden" name="id_prenotazione" value="<?= $idP ?>">
                            <?php if ($conPenale): ?>
                                <p><small>Meno di 24 ore all'inizio: penale prevista <strong><?= formatEuro($penaleDisdetta) ?></strong>.</small></p>
                                <button type="submit" class="btn btn-secondary btn-block">
                                    Disdici (penale <?= formatEuro($penaleDisdetta) ?>)
                                </button>
                            <?php else: ?>
                                <p><small>Disdetta gratuita disponibile.</small></p>
                                <button type="submit" class="btn btn-secondary btn-block">
                                    Disdici gratuitamente
                                </button>
                            <?php endif; ?>
                        </form>
                    <?php else: ?>
                        <p><small>Partita in corso: disdetta non più disponibile.</small></p>
                    <?php endif; ?>
                </article>
            <?php endforeach; ?>
        </div>
    <?php else: ?>
        <div class="card">
            <p>Non hai prenotazioni attive in programma.</p>
            <a href="prenota.php" class="btn btn-primary">Prenota un campo</a>
        </div>
    <?php endif; ?>

    <!-- PARTITE A CUI TI SEI UNITO -->
    <?php if (!empty($partecipazioniAttive)): ?>
        <h3 class="sottotitolo-sezione">Partite a cui ti sei unito</h3>
        <div class="card-grid">
            <?php foreach ($partecipazioniAttive as $p): ?>
                <?php
                $idP = (int) $p['id'];
                $inizioDt = dataOraPrenotazione($p['data_prenotazione'], $p['ora_inizio']);
                $puoLasciare = ($inizioDt !== null && $inizioDt > $adesso);
                ?>
                <article class="card">
                    <h3><?= htmlspecialchars($p['nome_campo'], ENT_QUOTES, 'UTF-8') ?></h3>
                    <p>
                        <span class="badge"><?= htmlspecialchars(ucfirst($p['sport']), ENT_QUOTES, 'UTF-8') ?></span>
                        <span class="badge">Partecipante</span>
                    </p>
                    <p>
                        <strong>Organizzatore:</strong> <?= htmlspecialchars(trim($p['org_nome'] . ' ' . $p['org_cognome']), ENT_QUOTES, 'UTF-8') ?><br>
                        <strong>Data:</strong> <?= htmlspecialchars(date('d/m/Y', strtotime($p['data_prenotazione'])), ENT_QUOTES, 'UTF-8') ?><br>
                        <strong>Orario:</strong> <?= htmlspecialchars(substr((string) $p['ora_inizio'], 0, 5), ENT_QUOTES, 'UTF-8') ?>–<?= htmlspecialchars(substr((string) $p['ora_fine'], 0, 5), ENT_QUOTES, 'UTF-8') ?><br>
                        <strong>Giocatori:</strong> <?= (int) $p['num_giocatori_attuali'] ?> / <?= (int) $p['max_giocatori'] ?>
                        <?php if (boolPg($p['noleggio_attrezzatura'])): ?>
                            <br><small>Noleggio racchette attivo su questa prenotazione.</small>
                        <?php endif; ?>
                    </p>
                    <?php if ($puoLasciare): ?>
                        <form method="POST" action="area_utente.php" class="azioni-card">
                            <input type="hidden" name="azione" value="lascia">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                            <input type="hidden" name="id_prenotazione" value="<?= $idP ?>">
                            <button type="submit" class="btn btn-secondary btn-block">Lascia la partita</button>
                        </form>
                    <?php else: ?>
                        <p><small>Partita in corso.</small></p>
                    <?php endif; ?>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <!-- STORICO PRENOTAZIONI E PARTECIPAZIONI -->
    <?php if (!empty($mieStorico) || !empty($partecipazioniStorico)): ?>
        <h3 class="sottotitolo-sezione">Storico prenotazioni</h3>
        <div class="table-responsive">
            <table>
                <thead>
                    <tr>
                        <th>Data</th>
                        <th>Orario</th>
                        <th>Campo</th>
                        <th>Ruolo</th>
                        <th>Giocatori</th>
                        <th>Importo</th>
                        <th>Stato</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($mieStorico as $p): ?>
                        <tr>
                            <td><?= htmlspecialchars(date('d/m/Y', strtotime($p['data_prenotazione'])), ENT_QUOTES, 'UTF-8') ?></td>
                            <td><?= htmlspecialchars(substr((string) $p['ora_inizio'], 0, 5), ENT_QUOTES, 'UTF-8') ?>–<?= htmlspecialchars(substr((string) $p['ora_fine'], 0, 5), ENT_QUOTES, 'UTF-8') ?></td>
                            <td><?= htmlspecialchars($p['nome_campo'], ENT_QUOTES, 'UTF-8') ?> (<?= htmlspecialchars(ucfirst($p['sport']), ENT_QUOTES, 'UTF-8') ?>)</td>
                            <td>Organizzatore</td>
                            <td><?= (int) $p['num_giocatori_attuali'] ?> / <?= (int) $p['max_giocatori'] ?></td>
                            <td><?= formatEuro((float) $p['prezzo_totale']) ?></td>
                            <td>
                                <?php if ($p['stato'] === 'annullata'): ?>
                                    Annullata
                                    <?php if ((float) $p['importo_penale'] > 0): ?>
                                        (penale <?= formatEuro((float) $p['importo_penale']) ?>)
                                    <?php else: ?>
                                        (gratuita)
                                    <?php endif; ?>
                                <?php else: ?>
                                    Conclusa
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <?php foreach ($partecipazioniStorico as $p): ?>
                        <tr>
                            <td><?= htmlspecialchars(date('d/m/Y', strtotime($p['data_prenotazione'])), ENT_QUOTES, 'UTF-8') ?></td>
                            <td><?= htmlspecialchars(substr((string) $p['ora_inizio'], 0, 5), ENT_QUOTES, 'UTF-8') ?>–<?= htmlspecialchars(substr((string) $p['ora_fine'], 0, 5), ENT_QUOTES, 'UTF-8') ?></td>
                            <td><?= htmlspecialchars($p['nome_campo'], ENT_QUOTES, 'UTF-8') ?> (<?= htmlspecialchars(ucfirst($p['sport']), ENT_QUOTES, 'UTF-8') ?>)</td>
                            <td>Partecipante</td>
                            <td><?= (int) $p['num_giocatori_attuali'] ?> / <?= (int) $p['max_giocatori'] ?></td>
                            <td>—</td>
                            <td><?= $p['stato'] === 'annullata' ? 'Annullata dall\'organizzatore' : 'Conclusa' ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<!-- BACHECA PARTITE APERTE -->
<section class="sezione" id="partite-aperte">
    <h2>Bacheca Partite Aperte</h2>
    <p>Unisciti a una partita già prenotata a cui mancano giocatori per completare il campo.</p>

    <div class="filtri-sport" role="navigation" aria-label="Filtra partite aperte per sport">
        <a href="area_utente.php#partite-aperte" class="btn <?= $filtroSport === '' ? 'btn-primary' : 'btn-secondary' ?>">Tutti</a>
        <a href="area_utente.php?sport=calcetto#partite-aperte" class="btn <?= $filtroSport === 'calcetto' ? 'btn-primary' : 'btn-secondary' ?>">Calcetto</a>
        <a href="area_utente.php?sport=tennis#partite-aperte" class="btn <?= $filtroSport === 'tennis' ? 'btn-primary' : 'btn-secondary' ?>">Tennis</a>
        <a href="area_utente.php?sport=padel#partite-aperte" class="btn <?= $filtroSport === 'padel' ? 'btn-primary' : 'btn-secondary' ?>">Padel</a>
    </div>

    <?php if (!empty($partiteAperte)): ?>
        <div class="card-grid">
            <?php foreach ($partiteAperte as $p): ?>
                <?php
                $idP = (int) $p['id'];
                $numG = (int) $p['num_giocatori_attuali'];
                $maxG = (int) $p['max_giocatori'];
                $mancanti = $maxG - $numG;
                $isOwner = ((int) $p['id_utente'] === $uid);
                $giaIscritto = boolPg($p['gia_iscritto']);
                $soloCampo = calcolaPrezzoSlot($p, $p['data_prenotazione'], $p['ora_inizio'], 0, $maxG);
                $quotaCampo = $maxG > 0 ? ($soloCampo['totale'] / $maxG) : 0.0;
                $costoRacchetta = costoUnitarioRacchetta((float) $p['supplemento_attrezzatura'], $maxG);
                $inizioDt = dataOraPrenotazione($p['data_prenotazione'], $p['ora_inizio']);
                $unibile = ($inizioDt !== null && $inizioDt > $adesso);
                ?>
                <article class="card">
                    <h3><?= htmlspecialchars($p['nome_campo'], ENT_QUOTES, 'UTF-8') ?></h3>
                    <p>
                        <span class="badge"><?= htmlspecialchars(ucfirst($p['sport']), ENT_QUOTES, 'UTF-8') ?></span>
                        <span class="badge"><?= boolPg($p['coperto']) ? 'Indoor' : 'Outdoor' ?></span>
                        <span class="badge">
                            <?= $mancanti === 1 ? 'Cercasi ultimo giocatore' : 'Mancano ' . $mancanti . ' giocatori' ?>
                        </span>
                    </p>
                    <p>
                        <strong>Data:</strong> <?= htmlspecialchars(date('d/m/Y', strtotime($p['data_prenotazione'])), ENT_QUOTES, 'UTF-8') ?><br>
                        <strong>Orario:</strong> <?= htmlspecialchars(substr((string) $p['ora_inizio'], 0, 5), ENT_QUOTES, 'UTF-8') ?>–<?= htmlspecialchars(substr((string) $p['ora_fine'], 0, 5), ENT_QUOTES, 'UTF-8') ?><br>
                        <strong>Superficie:</strong> <?= htmlspecialchars(ucfirst($p['superficie']), ENT_QUOTES, 'UTF-8') ?><br>
                        <strong>Organizzatore:</strong> <?= htmlspecialchars(trim($p['org_nome'] . ' ' . $p['org_cognome']), ENT_QUOTES, 'UTF-8') ?><br>
                        <strong>Posti:</strong> <?= $numG ?> / <?= $maxG ?><br>
                        <strong>Quota campo a testa:</strong> ~<?= formatEuro($quotaCampo) ?>
                        <?php if (boolPg($p['noleggio_attrezzatura'])): ?>
                            <br><small>Noleggio racchette attivo (escluso dalla quota campo)</small>
                        <?php endif; ?>
                    </p>

                    <?php if ($isOwner): ?>
                        <p><small><em>Questa è una tua partita aperta.</em></small></p>
                    <?php elseif ($giaIscritto): ?>
                        <p><small><em>Sei già iscritto a questa partita.</em></small></p>
                    <?php elseif ($unibile): ?>
                        <form method="POST" action="area_utente.php<?= htmlspecialchars($querySport, ENT_QUOTES, 'UTF-8') ?>" class="azioni-card">
                            <input type="hidden" name="azione" value="unisciti">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                            <input type="hidden" name="id_prenotazione" value="<?= $idP ?>">
                            <?php if ($costoRacchetta > 0): ?>
                                <label class="checkbox-label noleggio-join">
                                    <input type="checkbox" name="noleggio_racchetta" value="1">
                                    <span>Aggiungi noleggio racchetta (+<?= formatEuro($costoRacchetta) ?>)</span>
                                </label>
                            <?php endif; ?>
                            <button type="submit" class="btn btn-accent btn-block">Unisciti (+1 posto)</button>
                        </form>
                    <?php else: ?>
                        <p><small>Partita già iniziata.</small></p>
                    <?php endif; ?>
                </article>
            <?php endforeach; ?>
        </div>
    <?php else: ?>
        <div class="card">
            <p>
                Al momento non ci sono partite aperte<?= $filtroSport !== '' ? ' per ' . htmlspecialchars(ucfirst($filtroSport), ENT_QUOTES, 'UTF-8') : '' ?> con posti disponibili.
            </p>
            <a href="prenota.php" class="btn btn-primary">Apri tu una nuova partita</a>
        </div>
    <?php endif; ?>
</section>

<!-- PROFILO UTENTE -->
<?php if (is_array($profilo)): ?>
<section class="sezione" id="profilo">
    <h2>Il tuo profilo</h2>
    <div class="card-grid">
        <article class="card">
            <h3>Dati personali</h3>
            <p>
                <strong>Email:</strong> <?= htmlspecialchars($profilo['email'], ENT_QUOTES, 'UTF-8') ?><br>
                <strong>Ruolo:</strong>
                <span class="badge <?= $profilo['ruolo'] === 'admin' ? 'badge-admin' : '' ?>">
                    <?= htmlspecialchars(ucfirst($profilo['ruolo']), ENT_QUOTES, 'UTF-8') ?>
                </span>
            </p>
            <form method="POST" action="area_utente.php">
                <input type="hidden" name="azione" value="aggiorna_profilo">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">

                <div class="form-group">
                    <label for="prof-nome">Nome</label>
                    <input type="text" id="prof-nome" name="nome"
                           value="<?= htmlspecialchars($profilo['nome'], ENT_QUOTES, 'UTF-8') ?>"
                           minlength="2" maxlength="50" required>
                </div>

                <div class="form-group">
                    <label for="prof-cognome">Cognome</label>
                    <input type="text" id="prof-cognome" name="cognome"
                           value="<?= htmlspecialchars($profilo['cognome'], ENT_QUOTES, 'UTF-8') ?>"
                           minlength="2" maxlength="50" required>
                </div>

                <div class="form-group">
                    <label for="prof-sport">Sport preferito</label>
                    <select id="prof-sport" name="sport_preferito" required>
                        <option value="calcetto" <?= $profilo['sport_preferito'] === 'calcetto' ? 'selected' : '' ?>>Calcetto</option>
                        <option value="tennis" <?= $profilo['sport_preferito'] === 'tennis' ? 'selected' : '' ?>>Tennis</option>
                        <option value="padel" <?= $profilo['sport_preferito'] === 'padel' ? 'selected' : '' ?>>Padel</option>
                    </select>
                </div>

                <button type="submit" class="btn btn-primary btn-block">Salva modifiche</button>
            </form>
        </article>

        <article class="card">
            <h3>Sicurezza account</h3>
            <p><small>Cambia la password del tuo account (minimo 6 caratteri).</small></p>
            <form method="POST" action="area_utente.php">
                <input type="hidden" name="azione" value="cambia_password">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">

                <div class="form-group">
                    <label for="pw-attuale">Password attuale</label>
                    <input type="password" id="pw-attuale" name="password_attuale"
                           autocomplete="current-password" required>
                </div>

                <div class="form-group">
                    <label for="pw-nuova">Nuova password</label>
                    <input type="password" id="pw-nuova" name="nuova_password"
                           autocomplete="new-password" minlength="6" required>
                </div>

                <div class="form-group">
                    <label for="pw-conferma">Conferma nuova password</label>
                    <input type="password" id="pw-conferma" name="conferma_password"
                           autocomplete="new-password" minlength="6" required>
                </div>

                <button type="submit" class="btn btn-primary btn-block">Aggiorna password</button>
            </form>
        </article>
    </div>
</section>
<?php endif; ?>

<?php require_once __DIR__ . '/includes/footer.php'; ?>