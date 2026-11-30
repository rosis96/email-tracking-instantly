<?php
declare(strict_types=1);

/*
 * Database backup to storage/backups/revcadence_YYYYmmdd_HHMMSS.sql.
 * Uses mysqldump when available (credentials via a temporary 0600 option file, deleted afterwards),
 * otherwise a PDO-based SQL export. Credentials are never printed.
 *   php scripts/backup_database.php
 * Optional nightly cron:
 *   15 2 * * * php /path/to/revcadence-campaign-os/scripts/backup_database.php >> /path/to/storage/logs/cron.log 2>&1
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}
require dirname(__DIR__) . '/app/bootstrap.php';

use App\Services\BackupService;

$t = microtime(true);
try {
    $r = BackupService::create();
    printf("Backup written: storage/backups/%s (%s, %s KB) in %.2fs.\n", $r['file'], $r['method'], number_format($r['bytes'] / 1024, 1), microtime(true) - $t);
    exit(0);
} catch (Throwable $e) {
    fwrite(STDERR, 'Backup failed: ' . App\Core\Logger::scrub($e->getMessage()) . "\n");
    App\Core\Logger::exception($e);
    exit(1);
}
