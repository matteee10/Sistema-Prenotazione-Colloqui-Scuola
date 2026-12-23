<?php
// Login sicuro con cookie di sessione HttpOnly.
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

function adminGateValid(): bool {
    $key = ADMIN_KEY;
    if (!$key) return true;
    if (!empty($_SESSION['admin_gate'])) return true;
    return isset($_GET['k']) && hash_equals($key, (string) $_GET['k']);
}
