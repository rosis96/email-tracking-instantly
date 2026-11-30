<?php
declare(strict_types=1);

/*
 * Demo data (off by default).
 *   php scripts/demo_data.php                      create the three fictional "DEMO —" workspaces (30 days of data)
 *   php scripts/demo_data.php --remove             delete every is_demo = 1 row (real data is never touched)
 *   php scripts/demo_data.php --large [--workspaces=100] [--years=2]
 *                                                  performance dataset (≥100 workspaces, ≥1,000 campaigns, 2 years), flagged is_demo
 *   --user=ID                                      administrator to own the data (default: first active admin)
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}
require dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Database;
use App\Services\DemoDataService;
use App\Services\SettingsService;

$opts = [];
foreach (array_slice($argv, 1) as $a) {
    if (preg_match('/^--([a-z]+)(?:=(.*))?$/', $a, $m)) {
        $opts[$m[1]] = $m[2] ?? true;
    }
}
$t = microtime(true);
try {
    if (isset($opts['remove'])) {
        $n = DemoDataService::remove();
        SettingsService::set('demo.enabled', false);
        printf("Removed %d demo rows in %.2fs.\n", $n, microtime(true) - $t);
        exit(0);
    }
    $userId = isset($opts['user']) ? (int)$opts['user']
        : (int)Database::value("SELECT u.id FROM users u JOIN roles r ON r.id = u.role_id WHERE r.slug = 'admin' AND u.is_active = 1 ORDER BY u.id LIMIT 1");
    if (!$userId) {
        fwrite(STDERR, "No active administrator found. Run the installer first.\n");
        exit(1);
    }
    if (isset($opts['large'])) {
        $stats = DemoDataService::generateLarge($userId, (int)($opts['workspaces'] ?? 100), (int)($opts['years'] ?? 2));
        foreach ($stats as $k => $v) {
            printf("  %-12s %s\n", $k, $v);
        }
        echo "Large dataset created (is_demo = 1). Remove it with: php scripts/demo_data.php --remove\n";
        exit(0);
    }
    $n = DemoDataService::generate($userId);
    if ($n === 0) {
        echo "Demo data already exists. Remove it first with --remove.\n";
        exit(0);
    }
    SettingsService::set('demo.enabled', true, $userId);
    printf("Created %d demo workspaces in %.2fs.\n", $n, microtime(true) - $t);
    foreach (Database::all('SELECT name, health_status, health_score, projected_meetings FROM workspaces WHERE is_demo = 1 ORDER BY id') as $w) {
        printf("  %-32s %-18s score=%s projected=%s\n", $w['name'], $w['health_status'], $w['health_score'] === null ? 'n/a' : number_format((float)$w['health_score'] * 100, 1) . '%', $w['projected_meetings'] ?? 'n/a');
    }
    exit(0);
} catch (Throwable $e) {
    fwrite(STDERR, 'Failed: ' . App\Core\Logger::scrub($e->getMessage()) . "\n");
    App\Core\Logger::exception($e);
    exit(1);
}
