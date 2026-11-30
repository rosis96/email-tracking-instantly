<?php
declare(strict_types=1);

/*
 * Performance indexes found while load-testing with scripts/demo_data.php --large (see docs/PERFORMANCE.md).
 * Idempotent: each index is created only when information_schema says it is missing. Never drops anything.
 */
return [
    static function (PDO $pdo, App\Services\MigrationService $m): void {
        $indexes = [
            // "Current period" lookups (period_start <= today AND period_end >= today) can drive joins to daily metrics.
            ['workspace_reporting_periods', 'idx_wrp_current', '(period_end, period_start, workspace_id)'],
            // Period-scoped aggregates per workspace (dashboard KPIs, workspace rows, reports).
            ['daily_campaign_metrics', 'idx_dcm_ws_date_campaign', '(workspace_id, reporting_date, campaign_id)'],
            // Campaign lists filtered by workspace and status, ordered by launch.
            ['campaigns', 'idx_campaigns_ws_status_launch', '(workspace_id, status, planned_launch_date)'],
            // Open alert counts per workspace (sidebar badge on every page).
            ['alerts', 'idx_alerts_ws_status', '(workspace_id, status)'],
        ];
        foreach ($indexes as [$table, $name, $cols]) {
            if ($m->tableExists($table) && !$m->indexExists($table, $name)) {
                $pdo->exec("ALTER TABLE `$table` ADD INDEX `$name` $cols");
            }
        }
    },
];
