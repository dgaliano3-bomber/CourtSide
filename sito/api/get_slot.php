<?php
/**
 * Endpoint JSON per caricare gli slot disponibili di un campo in una data specifica.
 * Percorso: sito/api/get_slot.php
 * Parametri GET: id_campo (int), data (YYYY-MM-DD)
 */

header('Content-Type: application/json; charset=UTF-8');

require_once __DIR__ . '/../includes/db_connect.php';
require_once __DIR__ . '/../includes/tariffe.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode(['errore' => 'Metodo non consentito.']);
    exit;
}

$idCampo = filter_input(INPUT_GET, 'id_campo', FILTER_VALIDATE_INT);
$data = trim((string) ($_GET['data'] ?? ''));

if (!$idCampo || $idCampo <= 0) {
    http_response_code(400);
    echo json_encode(['errore' => 'ID campo non valido.']);
    exit;
}

if (!dataValida($data)) {
    http_response_code(400);
    echo json_encode(['errore' => 'Formato data non valido (atteso YYYY-MM-DD).']);
    exit;
}

try {
    // 1. Recupero dati campo
    $stmtCampo = $pdo->prepare(
        'SELECT id, nome, sport, superficie, coperto, durata_slot_min,
                tariffa_oraria, supplemento_luci, supplemento_attrezzatura
         FROM campi
         WHERE id = :id'
    );
    $stmtCampo->execute([':id' => $idCampo]);
    $campo = $stmtCampo->fetch(PDO::FETCH_ASSOC);

    if (!$campo) {
        http_response_code(404);
        echo json_encode(['errore' => 'Campo non trovato.']);
        exit;
    }

    // 2. Controllo eventuale manutenzione attiva in quella data
    $stmtMan = $pdo->prepare(
        'SELECT nota
         FROM manutenzioni
         WHERE id_campo = :id_campo
           AND :data BETWEEN data_inizio AND data_fine
         ORDER BY id DESC
         LIMIT 1'
    );
    $stmtMan->execute([
        ':id_campo' => $idCampo,
        ':data'     => $data,
    ]);
    $manutenzione = $stmtMan->fetch(PDO::FETCH_ASSOC);
    $inManutenzione = ($manutenzione !== false);
    $notaManutenzione = $inManutenzione ? $manutenzione['nota'] : null;

    // 3. Prenotazioni attive nella data scelta (controllo sovrapposizione)
    $prenotazioniAttive = [];
    if (!$inManutenzione) {
        $stmtPren = $pdo->prepare(
            "SELECT ora_inizio, ora_fine
             FROM prenotazioni
             WHERE id_campo = :id_campo
               AND data_prenotazione = :data
               AND stato = 'attiva'"
        );
        $stmtPren->execute([
            ':id_campo' => $idCampo,
            ':data'     => $data,
        ]);
        $prenotazioniAttive = $stmtPren->fetchAll(PDO::FETCH_ASSOC);
    }

    // 4. Costruzione griglia slot
    $infoLuci = sogliaLuciPerData($data);
    $adesso = new DateTimeImmutable('now');
    $oggi = $adesso->format('Y-m-d');
    $dataPassata = ($data < $oggi);

    $slotBase = generaSlotCampo((int) $campo['durata_slot_min']);
    $rispostaSlot = [];

    foreach ($slotBase as $s) {
        $inizioSlot = $s['ora_inizio'];
        $fineSlot = $s['ora_fine'];
        $inizioSec = $inizioSlot . ':00';
        $fineSec = $fineSlot . ':00';

        $inizioDt = DateTimeImmutable::createFromFormat('Y-m-d H:i', $data . ' ' . $inizioSlot);
        $giaPassato = $dataPassata || ($inizioDt && $inizioDt <= $adesso);

        $occupato = false;
        if (!$inManutenzione) {
            foreach ($prenotazioniAttive as $p) {
                $pInizio = substr((string) $p['ora_inizio'], 0, 8);
                $pFine = substr((string) $p['ora_fine'], 0, 8);
                if ($inizioSec < $pFine && $fineSec > $pInizio) {
                    $occupato = true;
                    break;
                }
            }
        }

        if ($inManutenzione) {
            $stato = 'manutenzione';
        } elseif ($giaPassato) {
            $stato = 'passato';
        } elseif ($occupato) {
            $stato = 'occupato';
        } else {
            $stato = 'libero';
        }

        $prezzo = calcolaPrezzoSlot($campo, $data, $inizioSlot, 0);

        $rispostaSlot[] = [
            'ora_inizio'                => $inizioSlot,
            'ora_fine'                  => $fineSlot,
            'stato'                     => $stato,
            'luci_attive'               => $prezzo['luci_attive'],
            'supplemento_luci'          => $prezzo['supplemento_luci'],
            'prezzo_senza_attrezzatura' => $prezzo['totale'],
        ];
    }

    echo json_encode([
        'campo' => [
            'id'                       => (int) $campo['id'],
            'nome'                     => $campo['nome'],
            'sport'                    => strtolower($campo['sport']),
            'superficie'               => $campo['superficie'],
            'coperto'                  => boolPg($campo['coperto']),
            'durata_slot_min'          => (int) $campo['durata_slot_min'],
            'tariffa_slot'             => round((float) $campo['tariffa_oraria'], 2),
            'supplemento_luci'         => round((float) $campo['supplemento_luci'], 2),
            'supplemento_attrezzatura' => round((float) $campo['supplemento_attrezzatura'], 2),
        ],
        'data'              => $data,
        'stagione_luci'     => $infoLuci['stagione'],
        'soglia_luci'       => $infoLuci['ora'],
        'in_manutenzione'   => $inManutenzione,
        'nota_manutenzione' => $notaManutenzione,
        'slot'              => $rispostaSlot,
    ], JSON_UNESCAPED_UNICODE);
} catch (PDOException $e) {
    error_log('Errore api/get_slot.php CourtSide: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['errore' => 'Errore temporaneo nel caricamento degli slot.']);
}