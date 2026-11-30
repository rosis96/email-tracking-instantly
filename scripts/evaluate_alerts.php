<?php
declare(strict_types=1);

/*
 * Evaluates alerts (and refreshes cached health) for every workspace, or one.
 *   php scripts/evaluate_alerts.php [--workspace=ID]
 * Optional cron (every 15 minutes):
  *   0,15,30,45 * * * * php /path/to/revcadence-campaign-os/scripts/evaluate_alerts.php >> /path/to/storage/logs/cron.log 2>&1
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}
require dirname(__DIR__) . '/app/bootstrap.php';

use App\Services\AlertService;

$workspace = null;
foreach (array_slice($argv, 1) as $a) {
    if (preg_match('/^--workspace=(\d+)$/', $a, $m)) {
        $workspace = (int)$m[1];
    }
}
$t = microtime(true);
try {
    $r = AlertService::evaluate($workspace);
    printf("[%s UTC] Evaluated %d workspace(s): %d new, %d updated, %d auto-resolved alerts in %.2fs.\n",
        gmdate('Y-m-d H:i:s'), $r['workspaces'], $r['inserted'], $r['updated'], $r['resolved'], microtime(true) - $t);
    exit(0);
} catch (Throwable $e) {
    fwrite(STDERR, 'Alert evaluation failed: ' . App\Core\Logger::scrub($e->getMessage()) . "\n");
    App\Core\Logger::exception($e);
    exit(1);
}
