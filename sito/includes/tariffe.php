<?php
/**
 * Funzioni condivise per slot orari, tariffe a slot, illuminazione stagionale,
 * noleggio racchette proporzionale e regole giocatori (api/get_slot.php, prenota.php, area_utente.php).
 * Percorso: sito/includes/tariffe.php
 */

date_default_timezone_set('Europe/Rome');

/**
 * Converte in bool in modo sicuro i valori restituiti da PostgreSQL via PDO.
 */
function boolPg($valore): bool {
    return $valore === true || $valore === 1 || $valore === '1' || $valore === 't' || $valore === 'true';
}

/**
 * Restituisce ora di attivazione luci e nome stagione in base alla data prenotata.
 * - Inverno (Nov–Feb): dalle 16:00
 * - Primavera/Autunno (Mar–Apr, Set–Ott): dalle 18:00
 * - Estate (Mag–Ago): dalle 20:00
 */
function sogliaLuciPerData(string $data): array {
    $dt = DateTimeImmutable::createFromFormat('!Y-m-d', $data);
    $mese = ($dt && $dt->format('Y-m-d') === $data) ? (int) $dt->format('n') : (int) date('n');

    if (in_array($mese, [11, 12, 1, 2], true)) {
        return ['ora' => '16:00', 'stagione' => 'Inverno'];
    }
    if (in_array($mese, [5, 6, 7, 8], true)) {
        return ['ora' => '20:00', 'stagione' => 'Estate'];
    }
    return ['ora' => '18:00', 'stagione' => 'Primavera/Autunno'];
}

/**
 * Verifica che una stringa sia una data di calendario reale in formato YYYY-MM-DD.
 */
function dataValida(string $data): bool {
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $data)) {
        return false;
    }
    $parti = explode('-', $data);
    return checkdate((int) $parti[1], (int) $parti[2], (int) $parti[0]);
}

/**
 * Genera gli slot giornalieri del campo.
 * - Slot da 60 min (calcetto, tennis): 09:00–23:00 (14 slot)
 * - Slot da 90 min (padel): 08:30–22:00 (9 slot, allineati a 19:00–20:30)
 */
function generaSlotCampo(int $durataSlotMin): array {
    $durata = ($durataSlotMin === 90) ? 90 : 60;
    $inizioMin = ($durata === 90) ? (8 * 60 + 30) : (9 * 60);
    $fineGiornataMin = ($durata === 90) ? (22 * 60) : (23 * 60);

    $slot = [];
    for ($m = $inizioMin; $m + $durata <= $fineGiornataMin; $m += $durata) {
        $fine = $m + $durata;
        $slot[] = [
            'ora_inizio' => sprintf('%02d:%02d', intdiv($m, 60), $m % 60),
            'ora_fine'   => sprintf('%02d:%02d', intdiv($fine, 60), $fine % 60),
        ];
    }
    return $slot;
}

/**
 * Calcola il costo unitario per singola racchetta dividendo supplemento_attrezzatura
 * per max_giocatori (2 nel singolo tennis, 4 nel doppio tennis e nel padel anche se cercasi quarto).
 */
function costoUnitarioRacchetta(float $suppAttrTotale, int $maxGiocatori): float {
    $totale = round($suppAttrTotale, 2);
    if ($totale <= 0.0 || $maxGiocatori <= 0) {
        return 0.0;
    }
    return round($totale / $maxGiocatori, 2);
}

/**
 * Calcola il prezzo dello slot:
 * - tariffa_oraria = prezzo fisso per intero slot
 * - supplemento_attrezzatura = totale noleggio per campo pieno, diviso per max_giocatori
 */
function calcolaPrezzoSlot(
    array $campo,
    string $data,
    string $oraInizio,
    int $numRacchette = 0,
    int $maxGiocatori = 0
): array {
    $oraShort = substr($oraInizio, 0, 5);
    $infoLuci = sogliaLuciPerData($data);

    $base = round((float) $campo['tariffa_oraria'], 2);
    $suppLuciCampo = round((float) $campo['supplemento_luci'], 2);
    $suppAttrTotale = round((float) $campo['supplemento_attrezzatura'], 2);

    if ($maxGiocatori <= 0) {
        $sport = strtolower((string) ($campo['sport'] ?? ''));
        $maxGiocatori = ($sport === 'calcetto') ? 10 : 4;
    }

    $luciAttive = ($suppLuciCampo > 0.0 && $oraShort >= $infoLuci['ora']);
    $costoLuci = $luciAttive ? $suppLuciCampo : 0.0;

    $costoUnitarioAttr = costoUnitarioRacchetta($suppAttrTotale, $maxGiocatori);
    $numRacchetteApplicato = ($costoUnitarioAttr > 0.0 && $numRacchette > 0)
        ? min($numRacchette, $maxGiocatori)
        : 0;
    $costoAttrezzatura = round($numRacchetteApplicato * $costoUnitarioAttr, 2);

    return [
        'base'                     => $base,
        'luci_attive'              => $luciAttive,
        'stagione_luci'            => $infoLuci['stagione'],
        'soglia_luci'              => $infoLuci['ora'],
        'supplemento_luci'         => $costoLuci,
        'noleggio_applicato'       => ($numRacchetteApplicato > 0),
        'num_racchette'            => $numRacchetteApplicato,
        'costo_unitario_racchetta' => $costoUnitarioAttr,
        'supplemento_attrezzatura' => $costoAttrezzatura,
        'totale'                   => round($base + $costoLuci + $costoAttrezzatura, 2),
    ];
}

/**
 * Opzioni numero giocatori consentite per ciascuno sport.
 */
function opzioniGiocatoriSport(string $sport): array {
    $sport = strtolower($sport);
    if ($sport === 'calcetto') {
        $opzioni = [];
        for ($i = 5; $i <= 10; $i++) {
            $opzioni[] = [
                'valore' => $i,
                'label'  => ($i < 10)
                    ? "$i giocatori (partita aperta, mancano " . (10 - $i) . ")"
                    : "10 giocatori (squadre complete)",
            ];
        }
        return $opzioni;
    }
    if ($sport === 'tennis') {
        return [
            ['valore' => 2, 'label' => '2 giocatori (singolo completo)'],
            ['valore' => 3, 'label' => '3 giocatori (doppio — cercasi quarto)'],
            ['valore' => 4, 'label' => '4 giocatori (doppio completo)'],
        ];
    }
    // Padel
    return [
        ['valore' => 3, 'label' => '3 giocatori (cercasi quarto)'],
        ['valore' => 4, 'label' => '4 giocatori (campo completo)'],
    ];
}

/**
 * Valida il numero di giocatori lato server e calcola max_giocatori e partita_aperta.
 * Ritorna null se il numero non è ammesso per lo sport.
 */
function valutaGiocatoriSport(string $sport, int $numGiocatori): ?array {
    $sport = strtolower($sport);
    if ($sport === 'calcetto') {
        if ($numGiocatori < 5 || $numGiocatori > 10) {
            return null;
        }
        return [
            'max_giocatori'  => 10,
            'partita_aperta' => ($numGiocatori < 10),
        ];
    }
    if ($sport === 'tennis') {
        if ($numGiocatori < 2 || $numGiocatori > 4) {
            return null;
        }
        return [
            'max_giocatori'  => ($numGiocatori === 2) ? 2 : 4,
            'partita_aperta' => ($numGiocatori === 3),
        ];
    }
    if ($sport === 'padel') {
        if ($numGiocatori < 3 || $numGiocatori > 4) {
            return null;
        }
        return [
            'max_giocatori'  => 4,
            'partita_aperta' => ($numGiocatori === 3),
        ];
    }
    return null;
}

/**
 * Verifica che il nome file immagine sia sicuro e presente in sito/img/.
 * Ritorna il percorso relativo (es. "img/campo_calcetto_outdoor_1.jpeg") oppure null.
 */
function percorsoImmagineCampo(?string $nomeFile, string $cartellaImg): ?string {
    if ($nomeFile === null || trim($nomeFile) === '') {
        return null;
    }
    $sicuro = basename(trim($nomeFile));
    if (!preg_match('/^[a-zA-Z0-9._-]+$/', $sicuro)) {
        return null;
    }
    $percorsoAssoluto = rtrim($cartellaImg, '/\\') . DIRECTORY_SEPARATOR . $sicuro;
    if (is_file($percorsoAssoluto)) {
        return 'img/' . $sicuro;
    }
    return null;
}