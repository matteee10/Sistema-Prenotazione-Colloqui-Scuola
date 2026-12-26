<?php
// Avvio consigliato dalla cartella del progetto:
// php -S localhost:8000 router.php
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '/';
$normalized = $path === '/' ? '/' : rtrim($path, '/');

if (preg_match('#^/api/(.*)$#', $path, $m)) {
    $_GET['route'] = '/api/' . $m[1];
    require __DIR__ . '/public/api.php';
    return true;
}
if ($normalized === '/') { require __DIR__ . '/public/index.php'; return true; }
if ($normalized === '/login') { require __DIR__ . '/public/login.php'; return true; }
if ($normalized === '/login_docente') { require __DIR__ . '/public/login_docente.php'; return true; }
if ($normalized === '/login_admin') { require __DIR__ . '/public/login_admin.php'; return true; }
if ($normalized === '/docente') { require __DIR__ . '/public/docente.php'; return true; }
if ($normalized === '/admin') { require __DIR__ . '/public/admin.php'; return true; }
if ($normalized === '/tv' || $normalized === '/qr') { require __DIR__ . '/public/tv.php'; return true; }

$publicDir = realpath(__DIR__ . '/public');
$candidate = realpath($publicDir . $path);
if ($publicDir && $candidate && str_starts_with($candidate, $publicDir . DIRECTORY_SEPARATOR) && is_file($candidate)) {
    $ext = strtolower(pathinfo($candidate, PATHINFO_EXTENSION));
    // Esegue i file PHP della cartella public senza dipendere dalla document root
    // del server built-in (funziona sia con 'php -S ... router.php' sia con '-t public').
    if ($ext === 'php') { require $candidate; return true; }
    if (str_starts_with(basename($candidate), '.') || in_array($ext, ['db','db-wal','db-shm','sqlite','ini','log','bak'], true)) {
        http_response_code(403);
        echo 'Accesso negato';
        return true;
    }
    $mimes = [
        'css'  => 'text/css; charset=utf-8',
        'js'   => 'application/javascript; charset=utf-8',
        'png'  => 'image/png',
        'jpg'  => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'svg'  => 'image/svg+xml',
        'ico'  => 'image/x-icon',
        'json' => 'application/json; charset=utf-8',
    ];
    if (isset($mimes[$ext])) {
        header('Content-Type: ' . $mimes[$ext]);
    }
    readfile($candidate);
    return true;
}

http_response_code(404);
echo 'Pagina non trovata';