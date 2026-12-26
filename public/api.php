<?php
// Unico router API: difese centralizzate e contratto dati del frontend.
require_once __DIR__ . '/../php/auth.php';

checkOrigin();
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$route = '/' . trim((string) ($_GET['route'] ?? ''), '/');

// Lunghezza in caratteri UTF-8 senza dipendere dall'estensione mbstring.
function textLength(string $s): int {
    return preg_match_all('/./u', $s) ?: strlen($s);
}

function publicTeacher(int $id): ?array {
    global $pdo;
    $st = $pdo->prepare('SELECT id,name,subject,room,active,status,colloqui_open FROM teachers WHERE id=?');
    $st->execute([$id]);
    $row = $st->fetch();
    if (!$row) return null;
    $row['colloquiOpen'] = (int) $row['colloqui_open'];
    return $row;
}

function avgMinutes(int $id): array {
    global $pdo;
    $st = $pdo->prepare("SELECT COUNT(*) AS c, AVG((strftime('%s',done_at)-strftime('%s',called_at))/60.0) AS av
                         FROM tickets WHERE teacher_id=? AND status='done' AND called_at IS NOT NULL AND done_at IS NOT NULL");
    $st->execute([$id]);
    $row = $st->fetch();
    $count = (int) $row['c'];
    return ['avgMinutes' => $count ? round((float) $row['av'], 1) : 0, 'avgSample' => $count];
}

// Stato pubblico completo richiesto dalle pagine famiglie/docente.
function publicStatus(int $id): array {
    global $pdo;
    $teacher = publicTeacher($id);
    if (!$teacher) badRequest('Docente non trovato', 404);
    $st = $pdo->prepare("SELECT id,number,status,created_at,called_at,done_at FROM tickets
                         WHERE teacher_id=? AND status IN ('waiting','current') ORDER BY number");
    $st->execute([$id]);
    $queue = $st->fetchAll();
    $current = null;
    $waiting = 0;
    foreach ($queue as $ticket) {
        if ($ticket['status'] === 'current') $current = $ticket;
        else $waiting++;
    }
    $max = $pdo->prepare('SELECT COALESCE(MAX(number),0) AS n FROM tickets WHERE teacher_id=?');
    $max->execute([$id]);
    $recall = json_decode(settingGet('recall_teacher_' . $id, '{}') ?: '{}', true);
    $fresh = (is_array($recall) && !empty($recall['number']) && (time() - (int)($recall['at'] ?? 0)) <= 90) ? $recall : null;
    return [
        'teacher' => $teacher,
        'queue' => $queue,
        'current' => $current,
        'waitingCount' => $waiting,
        'lastNumber' => (int) $max->fetch()['n'],
        'recall' => $fresh,
    ] + avgMinutes($id);
}

function ticketStatus(int $teacherId, int $ticketId): array {
    global $pdo;
    $st = $pdo->prepare('SELECT id,number,status,called_at,done_at FROM tickets WHERE id=? AND teacher_id=?');
    $st->execute([$ticketId, $teacherId]);
    $ticket = $st->fetch();
    if (!$ticket) badRequest('Turno non trovato', 404);
    $stAhead = $pdo->prepare("SELECT COUNT(*) FROM tickets WHERE teacher_id=? AND status='waiting' AND number < ?");
    $stAhead->execute([$teacherId, (int) $ticket['number']]);
    $ahead = (int) $stAhead->fetchColumn();
    return ['ticket' => $ticket, 'ahead' => $ahead, 'status' => publicStatus($teacherId)];
}

// Rotte pubbliche.
if ($method === 'GET' && $route === '/api/health') jsonResponse(['ok' => true]);
if ($method === 'GET' && $route === '/api/info') jsonResponse(['name' => APP_NAME]);
if ($method === 'GET' && $route === '/api/settings') {
    $open = (int) $pdo->query('SELECT COUNT(*) FROM teachers WHERE active=1 AND colloqui_open=1')->fetchColumn() > 0;
    jsonResponse([
        'colloquiAperti' => $open,
        'colloquiOpen' => $open,
        'publicUrl' => (string) settingGet('public_url', ''),
    ]);
}
if ($method === 'GET' && $route === '/api/session') {
    if (!empty($_SESSION['admin'])) {
        jsonResponse(['authenticated' => true, 'role' => 'admin', 'admin' => true, 'teacher' => null]);
    }
    $teacher = teacherSession();
    if ($teacher) {
        jsonResponse(['authenticated' => true, 'role' => 'teacher', 'teacherId' => (int) $teacher['id'], 'admin' => false, 'teacher' => $teacher]);
    }
    jsonResponse(['authenticated' => false, 'role' => null, 'admin' => false, 'teacher' => null]);
}
if ($method === 'POST' && $route === '/api/logout') {
    // Chi ha già usato la chiave riservata può tornare al login dopo "Esci".
    $gate = !empty($_SESSION['admin_gate']);
    $_SESSION = [];
    session_regenerate_id(true);
    if ($gate) $_SESSION['admin_gate'] = true;
    jsonResponse(['ok' => true]);
}
if ($method === 'GET' && $route === '/api/teachers') {
    $rows = $pdo->query('SELECT id,name,subject,room,active,status,colloqui_open FROM teachers WHERE active=1 ORDER BY name COLLATE NOCASE')->fetchAll();
    foreach ($rows as &$r) $r['colloquiOpen'] = (int) $r['colloqui_open'];
    unset($r);
    jsonResponse(['teachers' => $rows]);
}

// SSE non usato in PHP: il frontend passa al polling leggero.
if (preg_match('#^/api/teachers/(\d+)/stream$#', $route)) jsonResponse(['ok' => true]);

if (preg_match('#^/api/teachers/(\d+)/status$#', $route, $m) && $method === 'GET') {
    jsonResponse(publicStatus((int) $m[1]));
}

if (preg_match('#^/api/teachers/(\d+)/ticket$#', $route, $m) && $method === 'POST') {
    $id = (int) $m[1];
    if (!rateLimit('ticket_' . $id, 8, 60)) badRequest('Troppi ticket: riprova tra un minuto', 429);
    requireJson();
    // Il token arriva solo dal cookie HttpOnly, mai dal body della richiesta.
    $token = (string) ($_COOKIE['ctok'] ?? '');
    if (!preg_match('/^[a-f0-9]{32}$/', $token)) $token = bin2hex(random_bytes(16));
    try {
        $result = runTx(function ($pdo) use ($id, $token) {
            $teacher = $pdo->prepare('SELECT active,colloqui_open FROM teachers WHERE id=?');
            $teacher->execute([$id]);
            $row = $teacher->fetch();
            if (!$row) throw new Exception('Docente non trovato');
            if (!(int) $row['active'] || !(int) $row['colloqui_open']) throw new Exception('I colloqui di questo docente sono chiusi');
            $old = $pdo->prepare("SELECT id,number,status FROM tickets WHERE teacher_id=? AND client_token=? AND status IN ('waiting','current') LIMIT 1");
            $old->execute([$id, $token]);
            if ($ticket = $old->fetch()) return $ticket;
            $num = $pdo->prepare('SELECT COALESCE(MAX(number),0)+1 AS n FROM tickets WHERE teacher_id=?');
            $num->execute([$id]);
            $number = (int) $num->fetch()['n'];
            $pdo->prepare('INSERT INTO tickets(teacher_id,number,status,client_token) VALUES(?,?,?,?)')
                ->execute([$id, $number, 'waiting', $token]);
            return ['id' => (int) $pdo->lastInsertId(), 'number' => $number, 'status' => 'waiting'];
        });
    } catch (Throwable $e) { badRequest($e->getMessage(), 400); }
    setcookie('ctok', $token, [
        'httponly' => true, 'samesite' => 'Lax',
        'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
        'path' => '/',
    ]);
    jsonResponse(['ticket' => $result, 'ctok' => $token, 'status' => publicStatus($id)]);
}

if (preg_match('#^/api/teachers/(\d+)/ticket/(\d+)$#', $route, $m) && $method === 'GET') {
    jsonResponse(ticketStatus((int) $m[1], (int) $m[2]));
}

if (preg_match('#^/api/teachers/(\d+)/ticket/(\d+)/cancel$#', $route, $m) && $method === 'POST') {
    $id = (int) $m[1];
    requireJson();
    if (!rateLimit('cancel_' . $id, 10, 60)) badRequest('Troppi tentativi: riprova tra un minuto', 429);
    $st = $pdo->prepare("SELECT id,client_token FROM tickets WHERE id=? AND teacher_id=? AND status IN ('waiting','current')");
    $st->execute([(int) $m[2], $id]);
    $ticket = $st->fetch();
    if (!$ticket) badRequest('Turno non trovato o già concluso', 404);
    $token = (string) ($_COOKIE['ctok'] ?? '');
    $allowed = ($token !== '' && hash_equals((string) $ticket['client_token'], $token))
        || (teacherSession() && (int) teacherSession()['id'] === $id)
        || !empty($_SESSION['admin']);
    if (!$allowed) badRequest('Non puoi annullare questo turno', 403);
    $pdo->prepare("UPDATE tickets SET status='done',done_at=datetime('now','localtime') WHERE id=?")->execute([(int) $ticket['id']]);
    jsonResponse(['ok' => true, 'status' => publicStatus($id)]);
}

if (preg_match('#^/api/teachers/(\d+)/queue$#', $route, $m) && $method === 'GET') {
    $id = (int) $m[1];
    requireTeacher($id);
    jsonResponse(publicStatus($id));
}

if (preg_match('#^/api/teachers/(\d+)/(next|skip|recall)$#', $route, $m) && $method === 'POST') {
    $id = (int) $m[1]; $action = $m[2]; requireTeacher($id);
    runTx(function ($pdo) use ($id, $action) {
        if ($action === 'next') {
            $pdo->prepare("UPDATE tickets SET status='done',done_at=datetime('now','localtime') WHERE teacher_id=? AND status='current'")->execute([$id]);
            $st = $pdo->prepare("SELECT id,number FROM tickets WHERE teacher_id=? AND status='waiting' ORDER BY number LIMIT 1");
            $st->execute([$id]);
            if ($row = $st->fetch()) {
                $pdo->prepare("UPDATE tickets SET status='current',called_at=datetime('now','localtime') WHERE id=?")->execute([(int) $row['id']]);
                settingSet('recall_teacher_' . $id, json_encode(['number' => (int) $row['number'], 'at' => time()]));
            }
        } elseif ($action === 'skip') {
            $pdo->prepare("UPDATE tickets SET status='skipped' WHERE teacher_id=? AND status='current'")->execute([$id]);
        } else {
            // Richiamo: aggiorna solo il turno già in corso (non ne apre un secondo).
            $st = $pdo->prepare("SELECT id,number FROM tickets WHERE teacher_id=? AND status='current' ORDER BY called_at DESC,id DESC LIMIT 1");
            $st->execute([$id]);
            if ($row = $st->fetch()) {
                $pdo->prepare("UPDATE tickets SET called_at=datetime('now','localtime') WHERE id=?")->execute([(int) $row['id']]);
                settingSet('recall_teacher_' . $id, json_encode(['number' => (int) $row['number'], 'at' => time()]));
            }
        }
    });
    jsonResponse(['ok' => true, 'status' => publicStatus($id)]);
}

if (preg_match('#^/api/teachers/(\d+)/status$#', $route, $m) && $method === 'POST') {
    $id = (int) $m[1]; requireTeacher($id);
    $body = requireJson();
    $status = in_array($body['status'] ?? '', ['presente','assente','torna_subito'], true) ? $body['status'] : 'presente';
    $pdo->prepare('UPDATE teachers SET status=? WHERE id=?')->execute([$status, $id]);
    jsonResponse(['ok' => true, 'status' => publicStatus($id)]);
}

if (preg_match('#^/api/teachers/(\d+)/subject$#', $route, $m) && $method === 'POST') {
    $id = (int) $m[1]; requireTeacher($id);
    $body = requireJson();
    $subject = trim((string) ($body['subject'] ?? ''));
    if ($subject === '' || textLength($subject) > 120) badRequest('Inserisci la materia (massimo 120 caratteri)');
    $pdo->prepare('UPDATE teachers SET subject=? WHERE id=?')->execute([$subject, $id]);
    jsonResponse(['ok' => true, 'status' => publicStatus($id)]);
}

if (preg_match('#^/api/teachers/(\d+)/colloqui$#', $route, $m) && $method === 'POST') {
    $id = (int) $m[1]; requireTeacher($id);
    $body = requireJson();
    $pdo->prepare('UPDATE teachers SET colloqui_open=? WHERE id=?')->execute([!empty($body['open']) ? 1 : 0, $id]);
    jsonResponse(['ok' => true, 'status' => publicStatus($id)]);
}

if ($method === 'POST' && $route === '/api/teacher/login') {
    if (!rateLimit('teacher_login', 5, 60)) badRequest('Troppi tentativi: ricarica la pagina e riprova tra un minuto', 429);
    $body = requireJson();
    $st = $pdo->prepare('SELECT id,name,subject,room,pin,active,status,colloqui_open FROM teachers WHERE id=?');
    $st->execute([(int) ($body['teacherId'] ?? 0)]);
    $teacher = $st->fetch();
    if (!$teacher || !(int) $teacher['active'] || !verifySecret((string) ($body['password'] ?? ''), (string) $teacher['pin'])) badRequest('Password o docente errato', 401);
    unset($teacher['pin']);
    rateLimitReset('teacher_login');
    session_regenerate_id(true);
    $_SESSION['teacher'] = ['id' => (int) $teacher['id'], 'name' => $teacher['name']];
    jsonResponse(['teacher' => $teacher]);
}

// Gate ADMIN_KEY applicato a TUTTE le rotte /api/admin/*, incluso login.
if (str_starts_with($route, '/api/admin/')) {
    if (!adminGateValid()) badRequest('Non trovato', 404);
    if ($method !== 'GET' && !rateLimit('admin_write', 60, 300)) badRequest('Troppi tentativi', 429);
}

if ($method === 'POST' && $route === '/api/admin/login') {
    if (!rateLimit('admin_login', 5, 60)) badRequest('Troppi tentativi: ricarica la pagina e riprova tra un minuto', 429);
    $body = requireJson();
    $stored = settingGet('admin_pin', '');
    if (!verifySecret((string) ($body['pin'] ?? ''), $stored)) badRequest('PIN errato', 401);
    rateLimitReset('admin_login');
    session_regenerate_id(true);
    $_SESSION['admin'] = true;
    jsonResponse(['ok' => true]);
}

requireAdmin();

if ($method === 'GET' && $route === '/api/admin/teachers') {
    $rows = $pdo->query('SELECT id,name,subject,room,active,status,colloqui_open FROM teachers ORDER BY name COLLATE NOCASE')->fetchAll();
    foreach ($rows as &$r) $r['colloquiOpen'] = (int) $r['colloqui_open'];
    unset($r);
    jsonResponse(['teachers' => $rows]);
}

if ($method === 'POST' && $route === '/api/admin/teachers') {
    $body = requireJson();
    $name = trim((string) ($body['name'] ?? ''));
    $subject = trim((string) ($body['subject'] ?? ''));
    $room = trim((string) ($body['room'] ?? ''));
    $password = trim((string) ($body['password'] ?? ''));
    if ($name === '' || strlen($password) < 6) badRequest('Nome richiesto e password di almeno 6 caratteri');
    if (textLength($subject) > 120) badRequest('La materia è troppo lunga (massimo 120 caratteri)');
    $status = in_array($body['status'] ?? '', ['presente','assente','torna_subito'], true) ? $body['status'] : 'presente';
    $st = $pdo->prepare('INSERT INTO teachers(name,subject,room,pin,status,colloqui_open) VALUES(?,?,?,?,?,1)');
    $st->execute([$name, $subject, $room, hashSecret($password), $status]);
    jsonResponse(['id' => (int) $pdo->lastInsertId()]);
}

if (preg_match('#^/api/admin/teachers/(\d+)$#', $route, $m) && $method === 'PUT') {
    $id = (int) $m[1]; $body = requireJson();
    if (!publicTeacher($id)) badRequest('Docente non trovato', 404);
    $fields = []; $values = [];
    if (isset($body['name']) && trim((string) $body['name']) !== '') { $fields[] = 'name=?'; $values[] = trim((string) $body['name']); }
    if (array_key_exists('subject', $body)) {
        $subject = trim((string) $body['subject']);
        if (textLength($subject) > 120) badRequest('La materia è troppo lunga (massimo 120 caratteri)');
        $fields[] = 'subject=?'; $values[] = $subject;
    }
    if (array_key_exists('room', $body)) { $fields[] = 'room=?'; $values[] = trim((string) $body['room']); }
    if (array_key_exists('active', $body)) { $fields[] = 'active=?'; $values[] = !empty($body['active']) ? 1 : 0; }
    if (array_key_exists('colloqui_open', $body)) { $fields[] = 'colloqui_open=?'; $values[] = !empty($body['colloqui_open']) ? 1 : 0; }
    if (isset($body['status']) && in_array($body['status'], ['presente','assente','torna_subito'], true)) { $fields[] = 'status=?'; $values[] = $body['status']; }
    if (!empty($body['password'])) {
        $newPw = trim((string) $body['password']);
        if (strlen($newPw) < 6) badRequest('La password deve avere almeno 6 caratteri');
        $fields[] = 'pin=?'; $values[] = hashSecret($newPw);
    }
    if ($fields) { $values[] = $id; $pdo->prepare('UPDATE teachers SET ' . implode(',', $fields) . ' WHERE id=?')->execute($values); }
    jsonResponse(['ok' => true]);
}

if (preg_match('#^/api/admin/teachers/(\d+)$#', $route, $m) && $method === 'DELETE') {
    $pdo->prepare('DELETE FROM teachers WHERE id=?')->execute([(int) $m[1]]);
    jsonResponse(['ok' => true]);
}

if ($method === 'POST' && $route === '/api/admin/reset-all') {
    $pdo->exec('DELETE FROM tickets');
    $pdo->exec("DELETE FROM settings WHERE key LIKE 'recall_teacher_%'");
    $pdo->exec('VACUUM');
    jsonResponse(['ok' => true]);
}

if ($method === 'POST' && $route === '/api/admin/colloqui-open') {
    $body = requireJson();
    $pdo->prepare('UPDATE teachers SET colloqui_open=?')->execute([!empty($body['open']) ? 1 : 0]);
    jsonResponse(['ok' => true]);
}

if ($method === 'POST' && $route === '/api/admin/settings') {
    $body = requireJson();
    $url = trim((string) ($body['publicUrl'] ?? ''));
    if ($url !== '' && (!preg_match('#^https?://[a-z0-9.-]+(?::\d+)?/?$#i', $url) || strlen($url) > 200)) {
        badRequest('Inserisci un indirizzo valido, es. https://nome.duckdns.org');
    }
    if ($url === '') settingSet('public_url', '');
    else settingSet('public_url', rtrim($url, '/'));
    jsonResponse(['ok' => true, 'publicUrl' => (string) settingGet('public_url', '')]);
}

if ($method === 'GET' && $route === '/api/admin/auto-reset') {
    jsonResponse([
        'enabled' => settingGet('auto_reset_enabled', '0') === '1',
        'time' => settingGet('auto_reset_time', '22:00'),
        'lastRun' => settingGet('auto_reset_last_run', ''),
    ]);
}

if ($method === 'POST' && $route === '/api/admin/auto-reset') {
    $body = requireJson();
    $enabled = !empty($body['enabled']);
    $time = trim((string) ($body['time'] ?? ''));
    // Un orario vuoto o tipo "9:30" sballerebbe il confronto fatto da cron.php.
    if (($enabled || $time !== '') && !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time)) badRequest('Orario non valido: usa il formato HH:MM, es. 23:30');
    settingSet('auto_reset_enabled', $enabled ? '1' : '0');
    settingSet('auto_reset_time', $time);
    jsonResponse(['ok' => true]);
}

if ($method === 'POST' && $route === '/api/admin/change-pin') {
    $body = requireJson();
    if (!verifySecret((string) ($body['currentPin'] ?? ''), settingGet('admin_pin', ''))) badRequest('PIN attuale errato', 401);
    $new = trim((string) ($body['newPin'] ?? ''));
    if (!preg_match('/^\d{4,8}$/', $new)) badRequest('Il nuovo PIN deve avere da 4 a 8 cifre');
    settingSet('admin_pin', hashSecret($new));
    settingSet('admin_pin_changed', '1');
    session_regenerate_id(true);
    jsonResponse(['ok' => true]);
}

if ($method === 'GET' && $route === '/api/admin/stats') {
    jsonResponse([
        'waiting' => (int) $pdo->query("SELECT COUNT(*) FROM tickets WHERE status='waiting'")->fetchColumn(),
        'current' => (int) $pdo->query("SELECT COUNT(*) FROM tickets WHERE status='current'")->fetchColumn(),
        'teachers' => (int) $pdo->query('SELECT COUNT(*) FROM teachers')->fetchColumn(),
        'activeTeachers' => (int) $pdo->query('SELECT COUNT(*) FROM teachers WHERE active=1')->fetchColumn(),
        'done' => (int) $pdo->query("SELECT COUNT(*) FROM tickets WHERE status='done'")->fetchColumn(),
    ]);
}

if ($method === 'GET' && $route === '/api/admin/backup') {
    $file = __DIR__ . '/../data/backup-' . bin2hex(random_bytes(6)) . '.sqlite';
    $pdo->exec('VACUUM INTO ' . $pdo->quote($file));
    header('Content-Type: application/vnd.sqlite3');
    header('Content-Disposition: attachment; filename="colloqui-backup-' . date('Y-m-d-His') . '.sqlite"');
    header('Content-Length: ' . filesize($file));
    readfile($file);
    unlink($file);
    exit;
}

badRequest('Endpoint API sconosciuto', 404);
