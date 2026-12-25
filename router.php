<?php
// Router per il server built-in di PHP: php -S localhost:8000 -t public router.php
// (Apache usa invece public/.htaccess).
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

if (preg_match('#^/api/(.*)$#', $path, $m)) {
    $_GET['route'] = '/api/' . $m[1];
    require __DIR__ . '/public/api.php';
    return true;
}
if ($path === '/' || $path === '') { require __DIR__ . '/public/index.php'; return true; }
if ($path === '/docente') { require __DIR__ . '/public/docente.php'; return true; }
if ($path === '/admin') { require __DIR__ . '/public/admin.php'; return true; }
if ($path === '/tv' || $path === '/qr') { require __DIR__ . '/public/tv.php'; return true; }

// File statici (CSS, JS, qrcode.min.js).
$file = __DIR__ . '/public' . $path;
if (is_file($file)) return false;
http_response_code(404);
