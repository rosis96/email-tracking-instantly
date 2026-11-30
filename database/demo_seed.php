<?php
declare(strict_types=1);

/*
 * Optional demo data. Disabled by default: a fresh install has an empty operational database.
 *
 * Enable it from Settings › Demo data (admin), or from the CLI:
 *   php scripts/demo_data.php            three fictional "DEMO —" workspaces (healthy, at risk, critical)
 *   php scripts/demo_data.php --remove   remove every is_demo = 1 row
 *
 * This file returns a callable for programmatic use: (require 'database/demo_seed.php')($adminUserId).
 */
return static function (int $adminUserId): int {
    return App\Services\DemoDataService::generate($adminUserId);
};
