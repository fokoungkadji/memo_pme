<?php

/**
 * Faux Ollama pour OllamaWarmupFilesTest (serveur `php -S`) : répond 200 à tout et ajoute chaque
 * requête (chemin et corps JSON) à la fin du fichier nommé par MEMO_RECORD_FILE.
 */
$record = getenv('MEMO_RECORD_FILE');

if (is_string($record) && $record !== '') {
    $line = json_encode(['path' => parse_url((string) $_SERVER['REQUEST_URI'], PHP_URL_PATH), 'body' => json_decode((string) file_get_contents('php://input'), true)]);
    file_put_contents($record, $line."\n", FILE_APPEND | LOCK_EX);
}

header('Content-Type: application/json');
echo '{}';
