<?php
declare(strict_types=1);

/*
 * Runs pending migrations from the CLI.
 *   php scripts/migrate.php            apply pending migrations and seed missing defaults
 *   php scripts/migrate.php --status   list applied / pending
 *   php scripts/migrate.php --dump     also regenerate database/schema.sql
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}
require dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Config;
use App\Core\Database;
use App\Services\InstallService;
use App\Services\MigrationService;

$cfg = Config::database();
if ($cfg === null) {
    InstallService::ensureConfig();
    $cfg = Config::database();
    echo "Created config/database.php from the example. Edit it if your MySQL credentials differ.\n";
}
try {
    if (in_array('--status', $argv, true)) {
        $m = new MigrationService(Database::pdo());
        echo "Applied:\n  " . implode("\n  ", $m->applied() ?: ['(none)']) . "\nPending:\n  " . implode("\n  ", $m->pending() ?: ['(none)']) . "\n";
        exit(0);
    }
    foreach (InstallService::installDatabase($cfg) as $line) {
        echo $line . "\n";
    }
    if (in_array('--dump', $argv, true)) {
        $n = (new MigrationService(Database::pdo()))->dumpSchema(BASE_PATH . '/database/schema.sql');
        echo "Wrote database/schema.sql ($n tables).\n";
    }
    exit(0);
} catch (Throwable $e) {
    // Never print credentials.
    fwrite(STDERR, 'Migration failed: ' . App\Core\Logger::scrub($e->getMessage()) . "\n");
    App\Core\Logger::exception($e);
    exit(1);
}
