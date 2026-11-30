<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\Database;

/** Database health helpers used by the installer, settings and scripts. */
final class DatabaseService
{
    public static function ping(): bool
    {
        try {
            return (int)Database::value('SELECT 1') === 1;
        } catch (\Throwable) {
            return false;
        }
    }

    public static function serverVersion(): string
    {
        return (string)Database::value('SELECT VERSION()');
    }

    public static function databaseName(): string
    {
        return (string)(Config::database()['database'] ?? '');
    }

    /** Row counts per table (used by the migration idempotency test). */
    public static function rowCounts(): array
    {
        $tables = Database::column("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE='BASE TABLE' ORDER BY TABLE_NAME");
        $out = [];
        foreach ($tables as $t) {
            $out[$t] = (int)Database::value('SELECT COUNT(*) FROM ' . Database::ident($t));
        }
        return $out;
    }
}
