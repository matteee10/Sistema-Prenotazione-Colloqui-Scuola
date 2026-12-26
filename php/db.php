<?php
// Database SQLite: connessione, schema, transazioni e rate limit condiviso.
require_once __DIR__ . '/config.php';

if (!is_dir(dirname(DB_PATH))) mkdir(dirname(DB_PATH), 0775, true);
$pdo = new PDO('sqlite:' . DB_PATH, null, null, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);
$pdo->exec('PRAGMA journal_mode = WAL');
$pdo->exec('PRAGMA synchronous = NORMAL');
$pdo->exec('PRAGMA busy_timeout = 5000');
$pdo->exec('PRAGMA foreign_keys = ON');

$pdo->exec("CREATE TABLE IF NOT EXISTS teachers (
 id INTEGER PRIMARY KEY AUTOINCREMENT,
 name TEXT NOT NULL,
 subject TEXT NOT NULL DEFAULT '',
 room TEXT NOT NULL DEFAULT '',
 pin TEXT NOT NULL,
 active INTEGER NOT NULL DEFAULT 1,
 status TEXT NOT NULL DEFAULT 'presente',
 colloqui_open INTEGER NOT NULL DEFAULT 1,
 created_at TEXT NOT NULL DEFAULT (datetime('now','localtime'))
);
CREATE TABLE IF NOT EXISTS tickets (
 id INTEGER PRIMARY KEY AUTOINCREMENT,
 teacher_id INTEGER NOT NULL REFERENCES teachers(id) ON DELETE CASCADE,
 number INTEGER NOT NULL,
 status TEXT NOT NULL DEFAULT 'waiting',
 client_token TEXT,
 created_at TEXT NOT NULL DEFAULT (datetime('now','localtime')),
 called_at TEXT,
 done_at TEXT
);
CREATE TABLE IF NOT EXISTS settings (key TEXT PRIMARY KEY, value TEXT NOT NULL);
CREATE TABLE IF NOT EXISTS rate_limits (
 key TEXT PRIMARY KEY,
 window_start INTEGER NOT NULL,
 count INTEGER NOT NULL DEFAULT 0
);
CREATE INDEX IF NOT EXISTS idx_tickets_teacher_status ON tickets(teacher_id,status,number);
CREATE INDEX IF NOT EXISTS idx_tickets_teacher_number ON tickets(teacher_id,number);
CREATE INDEX IF NOT EXISTS idx_tickets_teacher_client ON tickets(teacher_id,client_token,status);");

// Migrazione per database già esistenti: aggiunge la materia ai docenti.
$cols = $pdo->query('PRAGMA table_info(teachers)')->fetchAll(PDO::FETCH_COLUMN, 1);
if (!in_array('subject', $cols, true)) {
    $pdo->exec("ALTER TABLE teachers ADD COLUMN subject TEXT NOT NULL DEFAULT ''");
}

// Transazione atomica per numerazione e cambi di coda.
function runTx(callable $fn) {
    global $pdo;
    $pdo->exec('BEGIN IMMEDIATE');
    try {
        $result = $fn($pdo);
        $pdo->exec('COMMIT');
        return $result;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->exec('ROLLBACK');
        throw $e;
    }
}

function settingGet(string $key, ?string $default = null): ?string {
    global $pdo;
    $st = $pdo->prepare('SELECT value FROM settings WHERE key=?');
    $st->execute([$key]);
    $row = $st->fetch();
    return $row ? (string) $row['value'] : $default;
}

function settingSet(string $key, string $value): void {
    global $pdo;
    $st = $pdo->prepare('INSERT INTO settings(key,value) VALUES(?,?) ON CONFLICT(key) DO UPDATE SET value=excluded.value');
    $st->execute([$key, $value]);
}

function hashSecret(string $secret): string {
    return password_hash($secret, PASSWORD_DEFAULT);
}

function verifySecret(string $secret, string $stored): bool {
    return password_verify($secret, $stored);
}

// Rate limit per IP (hash) + azione, condiviso tra tutti i worker Apache.
function rateLimit(string $key, int $limit, int $seconds): bool {
    global $pdo;
    $full = $key . ':' . clientKey();
    $now = time();
    return runTx(function ($pdo) use ($full, $limit, $seconds, $now) {
        $st = $pdo->prepare('SELECT window_start,count FROM rate_limits WHERE key=?');
        $st->execute([$full]);
        $row = $st->fetch();
        if (!$row || $now - (int) $row['window_start'] >= $seconds) {
            $pdo->prepare('INSERT INTO rate_limits(key,window_start,count) VALUES(?,?,1)
                           ON CONFLICT(key) DO UPDATE SET window_start=excluded.window_start,count=1')->execute([$full,$now]);
            return true;
        }
        $count = (int) $row['count'] + 1;
        $pdo->prepare('UPDATE rate_limits SET count=? WHERE key=?')->execute([$count,$full]);
        return $count <= $limit;
    });
}

// Azzera i tentativi errati dopo un accesso riuscito (i login validi non consumano il budget).
function rateLimitReset(string $key): void {
    global $pdo;
    $pdo->prepare('DELETE FROM rate_limits WHERE key=?')->execute([$key . ':' . clientKey()]);
}

// Pulizia periodica della tabella rate limit (una volta ogni ~10 minuti).
if (mt_rand(1, 300) === 1) {
    $pdo->prepare('DELETE FROM rate_limits WHERE window_start < ?')->execute([time() - 3600]);
}

// PIN admin iniziale solo al primo avvio.
if (!settingGet('admin_pin')) {
    $initialPin = (string) (getenv('ADMIN_PIN') ?: '1234');
    settingSet('admin_pin', hashSecret($initialPin));
    if ($initialPin !== '1234') settingSet('admin_pin_changed', '1');
}

// Modalità pubblica: non partire mai con gate disattivato o PIN di default.
if (PUBLIC_MODE && (ADMIN_KEY === '' || settingGet('admin_pin_changed', '0') !== '1')) {
    http_response_code(503);
    header('Content-Type: text/plain; charset=utf-8');
    exit('Configurazione di sicurezza incompleta: imposta ADMIN_KEY e cambia il PIN amministratore.');
}
