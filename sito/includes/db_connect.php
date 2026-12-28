<?php
$host = 'localhost';
$port = '5432';
$dbname = 'courtside';
$user = 'www';
$password = 'www';

try {
    $dsn = "pgsql:host=$host;port=$port;dbname=$dbname";
    $pdo = new PDO($dsn, $user, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
} catch (PDOException $e) {
    error_log('Errore di connessione al database CourtSide: ' . $e->getMessage());
    http_response_code(500);

    $isApi = false;
    foreach (headers_list() as $header) {
        if (stripos($header, 'Content-Type:') === 0 && stripos($header, 'application/json') !== false) {
            $isApi = true;
            break;
        }
    }
    if (!$isApi) {
        $scriptPath = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
        $accept = $_SERVER['HTTP_ACCEPT'] ?? '';
        $isApi = (strpos($scriptPath, '/api/') !== false) || (stripos($accept, 'application/json') !== false);
    }

    if ($isApi) {
        if (!headers_sent()) {
            header('Content-Type: application/json; charset=UTF-8');
        }
        echo json_encode(
            ['errore' => 'Errore temporaneo di connessione al database. Riprova più tardi.'],
            JSON_UNESCAPED_UNICODE
        );
        exit;
    }

    die('Errore temporaneo di connessione al database. Riprova più tardi.');
}