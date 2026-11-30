<?php
declare(strict_types=1);

/*
 * Router for PHP's built-in development server:
 *   php -S localhost:8000 router.php
 * Serves files under /public directly, blocks private folders, and sends everything else to index.php.
 */
$path = rawurldecode(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/');

if (preg_match('#^/(app|config|database|storage|scripts|tests|routes|docs)(/|$)#i', $path)
    || preg_match('#/\.#', $path)
    || preg_match('#^/(router\.php|README\.md|\.htaccess|\.gitignore)$#i', $path)) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=UTF-8');
    echo 'Forbidden';
    return true;
}

if (str_starts_with($path, '/public/')) {
    $file = realpath(__DIR__ . $path);
    $publicRoot = realpath(__DIR__ . '/public');
    if ($file !== false && $publicRoot !== false && str_starts_with($file, $publicRoot) && is_file($file)) {
        return false; // let the built-in server serve the static file
    }
    http_response_code(404);
    echo 'Not found';
    return true;
}

define('RC_BASE_PREFIX', '');
$_SERVER['SCRIPT_NAME'] = '/index.php';
require __DIR__ . '/index.php';
return true;
