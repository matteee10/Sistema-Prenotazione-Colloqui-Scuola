<?php
// Configurazione semplice: nessun framework, nessuna dipendenza PHP esterna.
const APP_NAME = 'Colloqui Scuola-Famiglia';
const DB_PATH = __DIR__ . '/../data/colloqui.db';
define('ADMIN_KEY', trim((string) getenv('ADMIN_KEY')));

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_set_cookie_params([
        'httponly' => true,
        'samesite' => 'Lax',
        'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
    ]);
    session_start();
}

function jsonResponse(array $data, int $status = 200): never {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function badRequest(string $message, int $status = 400): never {
    jsonResponse(['error' => $message], $status);
}

function requireJson(): array {
    $body = json_decode(file_get_contents('php://input') ?: '{}', true);
    return is_array($body) ? $body : [];
}

function rateLimit(string $key, int $limit, int $seconds): bool {
    $now = time();
    $bucket = $_SESSION['rate_' . $key] ?? ['start' => $now, 'count' => 0];
    if ($now - $bucket['start'] >= $seconds) {
        $bucket = ['start' => $now, 'count' => 0];
    }
    $bucket['count']++;
    $_SESSION['rate_' . $key] = $bucket;
    return $bucket['count'] <= $limit;
}
