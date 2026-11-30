<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Helpers\Dates;
use DateTimeImmutable;

/**
 * Reporting periods per workspace (section 9.13).
 */
final class ReportingPeriodService
{
    /** Pure: the period containing $date. @return array{start:string, end:string, label:string} */
    public static function periodFor(string $date, string $type, int $anchor = 1): array
    {
        $d = new DateTimeImmutable($date);
        if ($type !== 'custom' || $anchor <= 1) {
            $start = $d->modify('first day of this month');
            $end = $d->modify('last day of this month');
            return ['start' => $start->format('Y-m-d'), 'end' => $end->format('Y-m-d'), 'label' => $start->format('M Y')];
        }
        $anchor = max(1, min(28, $anchor));
        $day = (int)$d->format('j');
        $monthStart = $d->modify('first day of this month');
        $start = $day >= $anchor ? $monthStart->modify('+' . ($anchor - 1) . ' days') : $monthStart->modify('-1 month')->modify('+' . ($anchor - 1) . ' days');
        $end = $start->modify('+1 month')->modify('-1 day');
        return ['start' => $start->format('Y-m-d'), 'end' => $end->format('Y-m-d'), 'label' => $start->format('j M Y') . ' – ' . $end->format('j M Y')];
    }

    /** Pure: consecutive periods from $from until $until (inclusive). */
    public static function generate(string $type, int $anchor, string $from, string $until): array
    {
        $out = [];
        $p = self::periodFor($from, $type, $anchor);
        $guard = 0;
        while ($p['start'] <= $until && $guard++ < 1000) {
            $out[] = $p;
            $p = self::periodFor(Dates::addDays($p['end'], 1), $type, $anchor);
        }
        return $out;
    }

    // ---------------------------------------------------------------- DB

    /** Generates missing periods for a workspace from service start (or onboarding) until 3 months ahead. */
    public static function ensureForWorkspace(array $ws, ?string $today = null): void
    {
        $today ??= Dates::today($ws['timezone'] ?? null);
        $from = $ws['service_start_date'] ?: ($ws['onboarding_date'] ?: $today);
        $from = min($from, $today);
        $until = (new DateTimeImmutable($today))->modify('+3 months')->format('Y-m-d');
        $existing = array_flip(Database::column('SELECT period_start FROM workspace_reporting_periods WHERE workspace_id = ?', [(int)$ws['id']]));
        foreach (self::generate($ws['billing_cycle_type'], (int)$ws['billing_cycle_anchor_day'], $from, $until) as $p) {
            if (isset($existing[$p['start']])) {
                continue;
            }
            // A period overlapping an existing one (after a cycle change) is skipped to keep history intact.
            $overlap = Database::value('SELECT id FROM workspace_reporting_periods WHERE workspace_id = ? AND period_start <= ? AND period_end >= ?', [(int)$ws['id'], $p['end'], $p['start']]);
            if ($overlap) {
                continue;
            }
            Database::run('INSERT IGNORE INTO workspace_reporting_periods (workspace_id, period_start, period_end, label, status) VALUES (?, ?, ?, ?, ?)',
                [(int)$ws['id'], $p['start'], $p['end'], $p['label'], $p['end'] < $today ? 'closed' : 'open']);
        }
    }

    public static function current(array $ws, ?string $today = null): ?array
    {
        $today ??= Dates::today($ws['timezone'] ?? null);
        $row = Database::one('SELECT * FROM workspace_reporting_periods WHERE workspace_id = ? AND period_start <= ? AND period_end >= ? ORDER BY period_start DESC LIMIT 1', [(int)$ws['id'], $today, $today]);
        if (!$row) {
            self::ensureForWorkspace($ws, $today);
            $row = Database::one('SELECT * FROM workspace_reporting_periods WHERE workspace_id = ? AND period_start <= ? AND period_end >= ? ORDER BY period_start DESC LIMIT 1', [(int)$ws['id'], $today, $today]);
        }
        return $row;
    }

    public static function forDate(int $workspaceId, string $date): ?array
    {
        return Database::one('SELECT * FROM workspace_reporting_periods WHERE workspace_id = ? AND period_start <= ? AND period_end >= ? ORDER BY period_start DESC LIMIT 1', [$workspaceId, $date, $date]);
    }

    /** Latest commitment row for a period (new rows supersede older ones; old rows are kept). */
    public static function commitment(int $periodId): ?array
    {
        return Database::one('SELECT t.*, u.name AS set_by_name FROM workspace_targets t LEFT JOIN users u ON u.id = t.set_by WHERE t.reporting_period_id = ? ORDER BY t.id DESC LIMIT 1', [$periodId]);
    }

    public static function all(int $workspaceId): array
    {
        return Database::all('SELECT * FROM workspace_reporting_periods WHERE workspace_id = ? ORDER BY period_start DESC', [$workspaceId]);
    }
}
