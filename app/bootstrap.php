<?php
declare(strict_types=1);

/**
 * Application bootstrap: autoloader, helpers, config, error handling.
 * Safe to include from the web front controller, CLI scripts and tests.
 */

if (!defined('BASE_PATH')) {
    define('BASE_PATH', dirname(__DIR__));
}

if (PHP_VERSION_ID < 80100) {
    http_response_code(500);
    echo 'RevCadence Campaign OS requires PHP 8.1 or newer. Current version: ' . PHP_VERSION;
    exit(1);
}

spl_autoload_register(static function (string $class): void {
    if (!str_starts_with($class, 'App\\')) {
        return;
    }
    $file = BASE_PATH . '/app/' . str_replace('\\', '/', substr($class, 4)) . '.php';
    if (is_file($file)) {
        require $file;
    }
});

require BASE_PATH . '/app/Helpers/functions.php';
require BASE_PATH . '/app/Helpers/ui.php';

// All DATETIME columns are stored in UTC. Business dates use the app/workspace timezone.
date_default_timezone_set('UTC');
mb_internal_encoding('UTF-8');

App\Core\Config::load();

if (PHP_SAPI !== 'cli') {
    ini_set('display_errors', App\Core\Config::get('app.debug') ? '1' : '0');
}
error_reporting(E_ALL);

set_error_handler(static function (int $severity, string $message, string $file = '', int $line = 0): bool {
    if (!(error_reporting() & $severity)) {
        return false;
    }
    throw new ErrorException($message, 0, $severity, $file, $line);
});
