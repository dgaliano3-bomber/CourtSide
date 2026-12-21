<?php
$host = 'localhost';
$port = '5432';
$dbname = 'CourtSide';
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
    die('Errore temporaneo di connessione al database. Riprova piÃ¹ tardi.');
}