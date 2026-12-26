<?php
// Sessioni docenti/admin e gate segreto dell'amministrazione.
require_once __DIR__ . '/db.php';

function teacherSession(): ?array {
    return $_SESSION['teacher'] ?? null;
}

function requireTeacher(int $teacherId): void {
    $session = teacherSession();
    if (!$session || (int) $session['id'] !== $teacherId) badRequest('Autorizzazione docente richiesta', 401);
}

function requireAdmin(): void {
    if (empty($_SESSION['admin'])) badRequest('Autorizzazione amministratore richiesta', 401);
}

function unlockAdminGate(string $key): bool {
    if (ADMIN_KEY === '' || !hash_equals(ADMIN_KEY, $key)) return false;
    session_regenerate_id(true);
    $_SESSION['admin_gate'] = true;
    return true;
}

function adminGateValid(): bool {
    if (ADMIN_KEY === '') return true;
    if (!empty($_SESSION['admin_gate'])) return true;
    if (!isset($_GET['k'])) return false;
    // Limita i tentativi di indovinare la chiave: risposta identica (404).
    if (!rateLimit('admin_gate', 10, 300)) return false;
    return unlockAdminGate((string) $_GET['k']);
}
