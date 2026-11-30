<?php
declare(strict_types=1);

/*
 * Plain PHP test runner (no Composer).
 *   php tests/run.php              run everything
 *   php tests/run.php Forecast     run test files whose name contains "Forecast"
 *   php tests/run.php --unit       skip integration tests (no database needed)
 *
 * Integration tests use a temporary database `<configured name>_test` (default revcadence_campaign_os_test),
 * created and dropped by this runner only.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}
require dirname(__DIR__) . '/app/bootstrap.php';
require __DIR__ . '/TestCase.php';

use App\Core\Config;
use App\Core\Database;
use Tests\TestCase;

$filter = null;
$unitOnly = false;
foreach (array_slice($argv, 1) as $a) {
    if ($a === '--unit') {
        $unitOnly = true;
    } else {
        $filter = $a;
    }
}

$files = glob(__DIR__ . '/*Test.php') ?: [];
sort($files);
$passed = 0;
$failed = 0;
$skipped = 0;
$failures = [];
$dbReady = null;

$setupDb = static function () use (&$dbReady): bool {
    if ($dbReady !== null) {
        return $dbReady;
    }
    $cfg = Config::database() ?? require BASE_PATH . '/config/database.example.php';
    $testName = preg_replace('/[^A-Za-z0-9_]/', '', ($cfg['database'] ?? 'revcadence_campaign_os')) . '_test';
    try {
        $server = Database::connect($cfg, false);
        $server->exec("DROP DATABASE IF EXISTS `$testName`");
        $server->exec("CREATE DATABASE `$testName` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        $cfg['database'] = $testName;
        Config::overrideDatabase($cfg);
        Database::setPdo(Database::connect($cfg));
        (new App\Services\MigrationService(Database::pdo()))->migrate();
        App\Services\InstallService::seed();
        TestCase::$testDbName = $testName;
        TestCase::$serverPdo = $server;
        return $dbReady = true;
    } catch (Throwable $e) {
        fwrite(STDOUT, "  ! Database unavailable, integration tests skipped: " . App\Core\Logger::scrub($e->getMessage()) . "\n");
        return $dbReady = false;
    }
};

$start = microtime(true);
foreach ($files as $file) {
    $class = 'Tests\\' . basename($file, '.php');
    if ($filter && stripos($class, $filter) === false) {
        continue;
    }
    require_once $file;
    $ref = new ReflectionClass($class);
    $needsDb = $ref->getConstant('NEEDS_DB') === true;
    echo basename($file, '.php') . "\n";
    foreach ($ref->getMethods(ReflectionMethod::IS_PUBLIC) as $m) {
        if (!str_starts_with($m->name, 'test')) {
            continue;
        }
        $methodNeedsDb = $needsDb || str_starts_with($m->name, 'testDb');
        if ($methodNeedsDb && ($unitOnly || !$setupDb())) {
            $skipped++;
            echo "  - {$m->name} (skipped: needs database)\n";
            continue;
        }
        $obj = new $class();
        try {
            if ($methodNeedsDb) {
                $obj->resetDb();
            }
            $obj->{$m->name}();
            $passed++;
            echo "  ✔ {$m->name}\n";
        } catch (Throwable $e) {
            $failed++;
            $msg = $e instanceof Tests\AssertionFailed ? $e->getMessage() : get_class($e) . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine();
            $failures[] = "$class::{$m->name} — $msg";
            echo "  ✘ {$m->name}: $msg\n";
        } finally {
            App\Helpers\Dates::$fixedToday = null;
        }
    }
}

if ($dbReady && TestCase::$serverPdo) {
    TestCase::$serverPdo->exec('DROP DATABASE IF EXISTS `' . TestCase::$testDbName . '`');
}

printf("\n%d passed, %d failed, %d skipped in %.2fs\n", $passed, $failed, $skipped, microtime(true) - $start);
if ($failures) {
    echo "\nFailures:\n - " . implode("\n - ", $failures) . "\n";
}
exit($failed > 0 ? 1 : 0);
