<?php
// Database SQLite e tutte le operazioni sulle code.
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
CREATE INDEX IF NOT EXISTS idx_tickets_teacher_status ON tickets(teacher_id,status,number);
CREATE INDEX IF NOT EXISTS idx_tickets_teacher_number ON tickets(teacher_id,number);
CREATE INDEX IF NOT EXISTS idx_tickets_teacher_client ON tickets(teacher_id,client_token,status);");

// Corregge il typo se il database è stato creato da una precedente bozza.

function runTx(callable $fn) {
    global $pdo;
    $pdo->beginTransaction();
    try {
        $result = $fn($pdo);
        $pdo->commit();
        return $result;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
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

if (!settingGet('admin_pin')) settingSet('admin_pin', hashSecret(getenv('ADMIN_PIN') ?: '1234'));
