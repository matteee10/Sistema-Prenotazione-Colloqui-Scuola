<?php
// Configurazione, sessione sicura e difese di base per sito pubblico.
define('APP_NAME', 'Colloqui Scuola-Famiglia');
define('DB_PATH', getenv('DB_PATH') ?: __DIR__ . '/../data/colloqui.db');
define('ADMIN_KEY', trim((string) getenv('ADMIN_KEY')));
define('TRUST_PROXY', strtolower((string) getenv('TRUST_PROXY')) === '1');
define('PUBLIC_MODE', strtolower((string) getenv('PUBLIC_MODE')) === '1');

// Cookie di sessione protetti: HttpOnly, SameSite=Lax, Secure su HTTPS.
$https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (TRUST_PROXY && strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https');
if ($https) $_SERVER['HTTPS'] = 'on';
session_set_cookie_params([
    'httponly' => true,
    'samesite' => 'Lax',
    'secure' => $https,
]);
session_name('colloqui_sess');
if (session_status() !== PHP_SESSION_ACTIVE) session_start();

// Header di difesa per tutte le pagine e risposte API.
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');
header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
header("Content-Security-Policy: default-src 'self'; script-src 'self' 'unsafe-inline'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; frame-ancestors 'none'; base-uri 'self'; form-action 'self'");

function jsonResponse(array $data, int $status = 200): never {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, private');
    header('X-Content-Type-Options: nosniff');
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

// Solo richieste dallo stesso sito: blocca CSRF via browser.
function checkOrigin(): void {
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    if (!in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], true)) return;
    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
    if ($origin === '') {
        // Richieste non browser: richiedi Content-Type JSON (non form cross-site).
        $ct = strtolower((string) ($_SERVER['CONTENT_TYPE'] ?? ''));
        if ($method !== 'DELETE' && !str_starts_with($ct, 'application/json')) badRequest('Richiesta non consentita', 403);
        return;
    }
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? '';
    if ($origin !== $scheme . '://' . $host) badRequest('Origine non consentita', 403);
}

// IP non salvato in chiaro: solo hash giornaliero per limitare abusi.
function clientKey(): string {
    $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown');
    return hash('sha256', $ip . '|' . date('Ymd') . '|colloqui');
}
