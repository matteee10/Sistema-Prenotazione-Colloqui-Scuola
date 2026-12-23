<?php
// Unico punto API: il JavaScript esistente resta quasi invariato.
require_once __DIR__ . '/../php/auth.php';

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$route = '/' . trim((string) ($_GET['route'] ?? ''), '/');

function teacherJson(int $id): array {
    global $pdo;
    $st = $pdo->prepare('SELECT id,name,room,active,status,colloqui_open FROM teachers WHERE id=?');
    $st->execute([$id]);
    $row = $st->fetch();
    if (!$row) badRequest('Docente non trovato', 404);
    return $row;
}

function avgMinutes(int $teacherId): array {
    global $pdo;
    $st = $pdo->prepare("SELECT COUNT(*) AS c, AVG((strftime('%s',done_at)-strftime('%s',called_at))/60.0) AS av
                         FROM tickets WHERE teacher_id=? AND status='done' AND called_at IS NOT NULL AND done_at IS NOT NULL");
    $st->execute([$teacherId]);
    $row = $st->fetch();
    $count = (int) $row['c'];
    return ['avgMinutes' => $count ? round((float) $row['av'], 1) : 0, 'avgSample' => $count];
}

if ($method === 'GET' && $route === '/api/health') jsonResponse(['ok' => true]);
if ($method === 'GET' && $route === '/api/info') jsonResponse(['name' => APP_NAME]);
if ($method === 'GET' && $route === '/api/settings') jsonResponse(['colloquiOpen' => true]);
if ($method === 'GET' && $route === '/api/session') jsonResponse(['admin' => !empty($_SESSION['admin']), 'teacher' => teacherSession()]);

if ($method === 'POST' && $route === '/api/logout') {
    $_SESSION = [];
    jsonResponse(['ok' => true]);
}

if ($method === 'GET' && $route === '/api/teachers') {
    $rows = $pdo->query("SELECT id,name,room,active,status,colloqui_open FROM teachers WHERE active=1 ORDER BY name COLLATE NOCASE")->fetchAll();
    jsonResponse(['teachers' => $rows]);
}

if (preg_match('#^/api/teachers/(\d+)/stream$#', $route) && $method === 'GET') {
    // SSE non è attivo: il browser usa il polling fallback già presente nel frontend.
    badRequest('Streaming non disponibile; usare polling', 404);
}

if (preg_match('#^/api/teachers/(\d+)/status$#', $route, $m) && $method === 'GET') {
    $id = (int) $m[1];
    $teacher = teacherJson($id);
    $st = $pdo->prepare("SELECT id,number,status,created_at,called_at,done_at FROM tickets WHERE teacher_id=? AND status IN ('waiting','current') ORDER BY number LIMIT 30");
    $st->execute([$id]);
    $queue = $st->fetchAll();
    $current = null;
    foreach ($queue as $ticket) if ($ticket['status'] === 'current') $current = $ticket;
    jsonResponse(['teacher' => $teacher, 'queue' => $queue, 'current' => $current] + avgMinutes($id));
}

if (preg_match('#^/api/teachers/(\d+)/ticket$#', $route, $m) && $method === 'POST') {
    if (!rateLimit('ticket_' . $m[1], 8, 60)) badRequest('Troppi ticket: riprova tra un minuto', 429);
    $id = (int) $m[1];
    $body = requireJson();
    $token = trim((string) ($body['ctok'] ?? ($_COOKIE['ctok'] ?? '')));
    if ($token === '') $token = bin2hex(random_bytes(16));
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
            $ins = $pdo->prepare('INSERT INTO tickets(teacher_id,number,status,client_token) VALUES(?,?,?,?)');
            $ins->execute([$id, $number, 'waiting', $token]);
            return ['id' => (int) $pdo->lastInsertId(), 'number' => $number, 'status' => 'waiting'];
        });
    } catch (Throwable $e) { badRequest($e->getMessage(), 400); }
    setcookie('ctok', $token, ['httponly' => true, 'samesite' => 'Lax', 'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')]);
    jsonResponse(['ticket' => $result, 'ctok' => $token]);
}

if (preg_match('#^/api/teachers/(\d+)/ticket/(\d+)$#', $route, $m) && $method === 'GET') {
    $st = $pdo->prepare('SELECT id,teacher_id,number,status,called_at,done_at FROM tickets WHERE id=? AND teacher_id=?');
    $st->execute([(int) $m[2], (int) $m[1]]);
    $ticket = $st->fetch();
    if (!$ticket) badRequest('Turno non trovato', 404);
    jsonResponse(['ticket' => $ticket]);
}

if (preg_match('#^/api/teachers/(\d+)/ticket/(\d+)/cancel$#', $route, $m) && $method === 'POST') {
    requireJson();
    $st = $pdo->prepare("UPDATE tickets SET status='done',done_at=datetime('now','localtime') WHERE id=? AND teacher_id=? AND status IN ('waiting','current')");
    $st->execute([(int) $m[2], (int) $m[1]]);
    jsonResponse(['ok' => true]);
}

if (preg_match('#^/api/teachers/(\d+)/queue$#', $route, $m) && $method === 'GET') {
    $id = (int) $m[1];
    requireTeacher($id);
    $st = $pdo->prepare("SELECT id,number,status,called_at,done_at FROM tickets WHERE teacher_id=? AND status IN ('waiting','current') ORDER BY number");
    $st->execute([$id]);
    jsonResponse(['queue' => $st->fetchAll()] + avgMinutes($id));
}

if (preg_match('#^/api/teachers/(\d+)/(next|skip|recall)$#', $route, $m) && $method === 'POST') {
    $id = (int) $m[1]; $action = $m[2]; requireTeacher($id);
    runTx(function ($pdo) use ($id, $action) {
        if ($action === 'next') {
            $pdo->prepare("UPDATE tickets SET status='done',done_at=datetime('now','localtime') WHERE teacher_id=? AND status='current'")->execute([$id]);
            $st = $pdo->prepare("SELECT id FROM tickets WHERE teacher_id=? AND status='waiting' ORDER BY number LIMIT 1");
            $st->execute([$id]);
            if ($row = $st->fetch()) $pdo->prepare("UPDATE tickets SET status='current',called_at=datetime('now','localtime') WHERE id=?")->execute([(int) $row['id']]);
        } elseif ($action === 'skip') {
            $pdo->prepare("UPDATE tickets SET status='skipped' WHERE teacher_id=? AND status='current'")->execute([$id]);
        } else {
            $st = $pdo->prepare("SELECT id FROM tickets WHERE teacher_id=? AND status='waiting' ORDER BY number LIMIT 1");
            $st->execute([$id]);
            if ($row = $st->fetch()) $pdo->prepare("UPDATE tickets SET status='current',called_at=datetime('now','localtime') WHERE id=?")->execute([(int) $row['id']]);
        }
    });
    jsonResponse(['ok' => true]);
}

if (preg_match('#^/api/teachers/(\d+)/status$#', $route, $m) && $method === 'POST') {
    $id = (int) $m[1]; requireTeacher($id);
    $body = requireJson();
    $status = in_array($body['status'] ?? '', ['presente','assente','torna_subito'], true) ? $body['status'] : 'presente';
    $pdo->prepare('UPDATE teachers SET status=? WHERE id=?')->execute([$status, $id]);
    jsonResponse(['ok' => true]);
}

if (preg_match('#^/api/teachers/(\d+)/colloqui$#', $route, $m) && $method === 'POST') {
    $id = (int) $m[1]; requireTeacher($id);
    $body = requireJson();
    $pdo->prepare('UPDATE teachers SET colloqui_open=? WHERE id=?')->execute([!empty($body['open']) ? 1 : 0, $id]);
    jsonResponse(['ok' => true]);
}

if ($method === 'POST' && $route === '/api/teacher/login') {
    if (!rateLimit('teacher_login', 8, 300)) badRequest('Troppi tentativi', 429);
    $body = requireJson();
    $st = $pdo->prepare('SELECT id,name,room,pin,active,status,colloqui_open FROM teachers WHERE id=?');
    $st->execute([(int) ($body['teacherId'] ?? 0)]);
    $teacher = $st->fetch();
    if (!$teacher || !(int) $teacher['active'] || !verifySecret((string) ($body['password'] ?? ''), (string) $teacher['pin'])) badRequest('Password o docente errato', 401);
    unset($teacher['pin']);
    $_SESSION['teacher'] = ['id' => (int) $teacher['id'], 'name' => $teacher['name']];
    jsonResponse(['teacher' => $teacher]);
}

if ($method === 'POST' && $route === '/api/admin/login') {
    if (!rateLimit('admin_login', 8, 300)) badRequest('Troppi tentativi', 429);
    $body = requireJson();
    $stored = settingGet('admin_pin', '');
    if (!verifySecret((string) ($body['pin'] ?? ''), $stored)) badRequest('PIN errato', 401);
    $_SESSION['admin'] = true;
    jsonResponse(['ok' => true]);
}

if (str_starts_with($route, '/api/admin/')) {
    if (!adminGateValid()) badRequest('Non trovato', 404);
    requireAdmin();
}

if ($method === 'GET' && $route === '/api/admin/teachers') {
    jsonResponse(['teachers' => $pdo->query('SELECT id,name,room,active,status,colloqui_open FROM teachers ORDER BY name COLLATE NOCASE')->fetchAll()]);
}

if ($method === 'POST' && $route === '/api/admin/teachers') {
    $body = requireJson();
    $name = trim((string) ($body['name'] ?? '')); $room = trim((string) ($body['room'] ?? ''));
    $password = trim((string) ($body['password'] ?? ''));
    if (!$name || !$password) badRequest('Nome e password richiesti');
    $st = $pdo->prepare('INSERT INTO teachers(name,room,pin,status,colloqui_open) VALUES(?,?,?,?,1)');
    $st->execute([$name,$room,hashSecret($password),(string) ($body['status'] ?? 'presente')]);
    jsonResponse(['id' => (int) $pdo->lastInsertId()]);
}

if (preg_match('#^/api/admin/teachers/(\d+)$#', $route, $m) && $method === 'PUT') {
    $id = (int) $m[1]; $body = requireJson();
    $teacher = teacherJson($id); $fields = [];$values=[];
    foreach (['name','room','active','status','colloqui_open'] as $field) {
        if (array_key_exists($field,$body)) { $fields[]="$field=?"; $values[]=$body[$field]; }
    }
    if (!empty($body['password'])) { $fields[]='pin=?'; $values[] = hashSecret(trim((string)$body['password'])); }
    if ($fields) { $values[]=$id; $pdo->prepare('UPDATE teachers SET '.implode(',',$fields).' WHERE id=?')->execute($values); }
    jsonResponse(['ok'=>true]);
}

if (preg_match('#^/api/admin/teachers/(\d+)$#', $route, $m) && $method === 'DELETE') {
    $pdo->prepare('DELETE FROM teachers WHERE id=?')->execute([(int)$m[1]]); jsonResponse(['ok'=>true]);
}

if ($method === 'POST' && $route === '/api/admin/reset-all') {
    $pdo->exec('DELETE FROM tickets');
    $pdo->exec('VACUUM');
    jsonResponse(['ok'=>true]);
}

if ($method === 'POST' && $route === '/api/admin/colloqui-open') {
    $body=requireJson(); $pdo->prepare('UPDATE teachers SET colloqui_open=?')->execute([!empty($body['open'])?1:0]);
    jsonResponse(['ok'=>true]);
}

if ($method === 'GET' && $route === '/api/admin/auto-reset') {
    jsonResponse([
        'enabled' => settingGet('auto_reset_enabled','0') === '1',
        'time' => settingGet('auto_reset_time','22:00'),
        'lastRun' => settingGet('auto_reset_last_run',''),
    ]);
}

if ($method === 'POST' && $route === '/api/admin/auto-reset') {
    $body = requireJson();
    settingSet('auto_reset_enabled', !empty($body['enabled']) ? '1' : '0');
    settingSet('auto_reset_time', trim((string)($body['time'] ?? '22:00')));
    jsonResponse(['ok'=>true]);
}

if ($method === 'POST' && $route === '/api/admin/change-pin') {
    $body=requireJson(); $stored=settingGet('admin_pin','');
    if (!verifySecret((string)($body['currentPin']??''),$stored)) badRequest('PIN attuale errato',401);
    $new=trim((string)($body['newPin']??'')); if (strlen($new)<4) badRequest('Il nuovo PIN deve avere almeno 4 caratteri');
    settingSet('admin_pin',hashSecret($new)); jsonResponse(['ok'=>true]);
}

if ($method === 'GET' && $route === '/api/admin/stats') {
    $waiting=(int)$pdo->query("SELECT COUNT(*) FROM tickets WHERE status='waiting'")->fetchColumn();
    $current=(int)$pdo->query("SELECT COUNT(*) FROM tickets WHERE status='current'")->fetchColumn();
    jsonResponse(['waiting'=>$waiting,'current'=>$current,'teachers'=>$pdo->query('SELECT COUNT(*) FROM teachers')->fetchColumn()]);
}

if ($method === 'GET' && $route === '/api/admin/backup') {
    $file=__DIR__.'/../data/backup-'.date('Y-m-d-His').'.sqlite';
    $pdo->exec("VACUUM INTO " . $pdo->quote($file));
    header('Content-Type: application/vnd.sqlite3');
    header('Content-Disposition: attachment; filename="colloqui-backup-'.date('Y-m-d-His').'.sqlite"');
    header('Content-Length: '.filesize($file));
    readfile($file); unlink($file); exit;
}

badRequest('Endpoint API sconosciuto',404);
