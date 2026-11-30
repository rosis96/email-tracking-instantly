<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Helpers\Dates;
use App\Helpers\Num;

/**
 * Dashboard and report queries. Aggregates are always weighted (Σ numerators ÷ Σ denominators).
 * Uses SUM/GROUP BY in SQL; never loads full daily history into PHP.
 */
final class ReportingService
{
    public const SUM_COLS = ['total_emails_sent', 'unique_leads_contacted', 'unique_leads_bounced', 'bounced_emails', 'unique_leads_replied', 'positive_replies', 'meetings_booked', 'meetings_attended', 'meetings_qualified', 'no_shows', 'contacts_sourced', 'leads_enriched', 'leads_uploaded', 'sequences_started'];

    /** Resolves the header date range. @return array{from:string,to:string,label:string,key:string} */
    public static function range(array $query, ?array $workspace = null, ?string $today = null): array
    {
        $today ??= Dates::today();
        $key = (string)($query['range'] ?? 'this_month');
        $d = new \DateTimeImmutable($today);
        switch ($key) {
            case 'today':
                return ['from' => $today, 'to' => $today, 'label' => 'Today', 'key' => $key];
            case 'yesterday':
                $y = Dates::addDays($today, -1);
                return ['from' => $y, 'to' => $y, 'label' => 'Yesterday', 'key' => $key];
            case 'this_week':
                return ['from' => Dates::weekStart($today), 'to' => $today, 'label' => 'This week', 'key' => $key];
            case 'last_week':
                $s = Dates::addDays(Dates::weekStart($today), -7);
                return ['from' => $s, 'to' => Dates::addDays($s, 6), 'label' => 'Last week', 'key' => $key];
            case 'last_month':
                $s = $d->modify('first day of last month');
                return ['from' => $s->format('Y-m-d'), 'to' => $s->modify('last day of this month')->format('Y-m-d'), 'label' => 'Last month', 'key' => $key];
            case 'billing_cycle':
                if ($workspace) {
                    $p = ReportingPeriodService::current($workspace, $today);
                    if ($p) {
                        return ['from' => $p['period_start'], 'to' => $p['period_end'], 'label' => 'Client billing cycle (' . $p['label'] . ')', 'key' => $key];
                    }
                }
                return ['from' => $d->modify('first day of this month')->format('Y-m-d'), 'to' => $d->modify('last day of this month')->format('Y-m-d'), 'label' => 'Client billing cycle (each workspace uses its own period)', 'key' => $key, 'per_workspace' => true];
            case 'custom':
                $f = (string)($query['from'] ?? '');
                $t = (string)($query['to'] ?? '');
                if (Dates::isValid($f) && Dates::isValid($t) && $t >= $f) {
                    return ['from' => $f, 'to' => $t, 'label' => fmt_date($f) . ' – ' . fmt_date($t), 'key' => $key];
                }
                // invalid range falls back to this month
            default:
                return ['from' => $d->modify('first day of this month')->format('Y-m-d'), 'to' => $d->modify('last day of this month')->format('Y-m-d'), 'label' => 'This month', 'key' => 'this_month'];
        }
    }

    /**
     * Workspace performance rows (dashboard hero table) for each workspace's current period.
     * @param int[] $workspaceIds
     */
    public static function workspaceRows(array $workspaceIds, string $today): array
    {
        if (!$workspaceIds) {
            return [];
        }
        $in = Database::in($workspaceIds);
        $ws = Database::all("SELECT w.*, u.name AS manager_name, u.is_active AS manager_active FROM workspaces w LEFT JOIN users u ON u.id = w.campaign_manager_id WHERE w.id IN $in AND w.archived_at IS NULL", $workspaceIds);
        if (!$ws) {
            return [];
        }
        $ids = array_map(static fn($w) => (int)$w['id'], $ws);
        $in = Database::in($ids);
        $periods = [];
        foreach (Database::all("SELECT * FROM workspace_reporting_periods WHERE workspace_id IN $in AND period_start <= ? AND period_end >= ?", [...$ids, $today, $today]) as $p) {
            $periods[(int)$p['workspace_id']] = $p;
        }
        $commit = [];
        if ($periods) {
            $pids = array_values(array_map(static fn($p) => (int)$p['id'], $periods));
            foreach (Database::all('SELECT t.* FROM workspace_targets t JOIN (SELECT reporting_period_id, MAX(id) AS mid FROM workspace_targets WHERE reporting_period_id IN ' . Database::in($pids) . ' GROUP BY reporting_period_id) x ON x.mid = t.id', $pids) as $t) {
                $commit[(int)$t['workspace_id']] = $t;
            }
        }
        $sel = implode(', ', array_map(static fn($c) => "SUM(m.$c) AS $c", self::SUM_COLS));
        $sums = [];
        foreach (Database::all("SELECT m.workspace_id, $sel FROM daily_campaign_metrics m JOIN workspace_reporting_periods p ON p.workspace_id = m.workspace_id AND p.period_start <= ? AND p.period_end >= ?
            WHERE m.workspace_id IN $in AND m.reporting_date BETWEEN p.period_start AND p.period_end GROUP BY m.workspace_id", [$today, $today, ...$ids]) as $r) {
            $sums[(int)$r['workspace_id']] = $r;
        }
        $records = [];
        foreach (Database::all("SELECT mt.workspace_id,
                SUM(mt.booking_date BETWEEN p.period_start AND p.period_end) AS booked,
                SUM(mt.status = 'attended' AND mt.scheduled_date BETWEEN p.period_start AND p.period_end) AS attended,
                SUM(mt.status = 'attended' AND mt.qualification = 'qualified' AND mt.scheduled_date BETWEEN p.period_start AND p.period_end) AS qualified
            FROM meetings mt JOIN workspace_reporting_periods p ON p.workspace_id = mt.workspace_id AND p.period_start <= ? AND p.period_end >= ?
            WHERE mt.workspace_id IN $in GROUP BY mt.workspace_id", [$today, $today, ...$ids]) as $r) {
            $records[(int)$r['workspace_id']] = $r;
        }
        $active = [];
        foreach (Database::all("SELECT workspace_id, COUNT(*) n FROM campaigns WHERE workspace_id IN $in AND status = 'active' GROUP BY workspace_id", $ids) as $r) {
            $active[(int)$r['workspace_id']] = (int)$r['n'];
        }
        $backup = [];
        foreach (Database::all("SELECT c.workspace_id, d.backup_status, (SELECT COALESCE(SUM(is_done),0) FROM backup_campaign_checklists k WHERE k.backup_detail_id = d.id) AS done
            FROM backup_campaign_details d JOIN campaigns c ON c.id = d.campaign_id WHERE c.workspace_id IN $in AND c.archived_at IS NULL AND d.backup_status NOT IN ('completed','cancelled')", $ids) as $r) {
            $w = (int)$r['workspace_id'];
            $readiness = (int)$r['done'] / 10;
            $rank = ['activated' => 5, 'approved' => 4, 'activation_recommended' => 3][$r['backup_status']] ?? ($readiness >= 0.8 ? 2 : 1);
            if (!isset($backup[$w]) || $rank > $backup[$w]['rank'] || ($rank === $backup[$w]['rank'] && $readiness > $backup[$w]['readiness'])) {
                $backup[$w] = ['status' => $r['backup_status'], 'readiness' => $readiness, 'rank' => $rank];
            }
        }
        $planned = self::plannedEmailsByWorkspace($ids, $periods);

        $rows = [];
        foreach ($ws as $w) {
            $id = (int)$w['id'];
            $p = $periods[$id] ?? null;
            $t = $commit[$id] ?? null;
            $s = $sums[$id] ?? [];
            $ctype = $t['commitment_type'] ?? 'booked';
            $individual = $w['meeting_source'] === 'individual';
            $rec = $records[$id] ?? ['booked' => 0, 'attended' => 0, 'qualified' => 0];
            $booked = $individual ? (int)$rec['booked'] : ($s['meetings_booked'] ?? null);
            $eligibleDelivered = $individual ? (int)$rec[$ctype === 'booked' ? 'booked' : $ctype] : ($s[$ctype === 'booked' ? 'meetings_booked' : ($ctype === 'attended' ? 'meetings_attended' : 'meetings_qualified')] ?? null);
            $contacted = isset($s['unique_leads_contacted']) ? (float)$s['unique_leads_contacted'] : null;
            $reachable = $contacted === null ? null : max(0, $contacted - (float)($s['unique_leads_bounced'] ?? 0));
            $commitV = $t ? (int)$t['meeting_commitment'] : null;
            $share = null;
            if ($p) {
                $wd = Dates::parseWeekdays($w['default_sending_weekdays']);
                $total = ScheduleService::countEligible($p['period_start'], $p['period_end'], $wd);
                $done = ScheduleService::countEligible($p['period_start'], Dates::min(Dates::addDays($today, -1), $p['period_end']), $wd);
                $share = $total > 0 ? $done / $total : null;
            }
            $projected = $w['projected_meetings'] !== null ? (float)$w['projected_meetings'] : null;
            $rows[] = [
                'id' => $id,
                'name' => $w['name'],
                'is_demo' => (int)$w['is_demo'],
                'manager_name' => $w['manager_name'],
                'manager_active' => $w['manager_active'],
                'active_campaigns' => $active[$id] ?? 0,
                'period' => $p,
                'commitment' => $commitV,
                'commitment_type' => $ctype,
                'emails_planned' => $planned[$id] ?? null,
                'emails_sent' => isset($s['total_emails_sent']) ? (int)$s['total_emails_sent'] : null,
                'leads_contacted' => $contacted,
                'reply_rate' => Num::safeDiv($s['unique_leads_replied'] ?? null, $reachable),
                'positive_reply_rate' => Num::safeDiv($s['positive_replies'] ?? null, $reachable),
                'booked' => $booked,
                'delivered' => $eligibleDelivered,
                'expected_by_today' => ($commitV !== null && $share !== null) ? $commitV * $share : null,
                'projected' => $projected,
                'shortfall' => ($commitV !== null && $projected !== null) ? max(0, $commitV - $projected) : null,
                'backup' => $backup[$id] ?? null,
                'last_data_at' => $w['last_data_at'],
                'updated_at' => $w['health_calculated_at'],
                'health' => $w['health_status'] ?: 'insufficient_data',
                'health_reason' => $w['health_reason'],
                'meeting_source' => $w['meeting_source'],
            ];
        }
        usort($rows, static fn($a, $b) => [(CampaignHealthService::SORT_ORDER[$a['health']] ?? 9), $a['name']] <=> [(CampaignHealthService::SORT_ORDER[$b['health']] ?? 9), $b['name']]);
        return $rows;
    }

    /**
     * Planned emails per workspace in its current period: Σ campaign plan emails × (campaign sending days inside the period ÷ total).
     */
    public static function plannedEmailsByWorkspace(array $ids, array $periods): array
    {
        if (!$ids || !$periods) {
            return [];
        }
        $rows = Database::all("SELECT c.id, c.workspace_id, c.planned_launch_date, c.actual_launch_date, c.planned_end_date, c.sending_weekdays, s.emails_sent
            FROM campaigns c
            JOIN campaign_forecasts f ON f.id = (SELECT f2.id FROM campaign_forecasts f2 WHERE f2.campaign_id = c.id ORDER BY f2.is_original DESC, (f2.status = 'approved') DESC, f2.version DESC LIMIT 1)
            JOIN campaign_forecast_scenarios s ON s.forecast_id = f.id AND s.scenario = f.baseline_scenario
            WHERE c.workspace_id IN " . Database::in($ids) . " AND c.status IN ('active','paused','completed','scheduled','ready_to_launch') AND (c.type <> 'backup' OR c.status = 'active' OR c.status = 'completed')", $ids);
        $ex = ScheduleService::exclusionsForMany(array_map(static fn($r) => (int)$r['id'], $rows));
        $out = [];
        foreach ($rows as $r) {
            $p = $periods[(int)$r['workspace_id']] ?? null;
            if (!$p) {
                continue;
            }
            $wd = Dates::parseWeekdays($r['sending_weekdays']);
            $launch = $r['actual_launch_date'] ?: $r['planned_launch_date'];
            $total = ScheduleService::countEligible($launch, $r['planned_end_date'], $wd, $ex[(int)$r['id']] ?? []);
            if ($total <= 0) {
                continue;
            }
            $inPeriod = ScheduleService::countEligible(Dates::max($launch, $p['period_start']), Dates::min($r['planned_end_date'], $p['period_end']), $wd, $ex[(int)$r['id']] ?? []);
            $out[(int)$r['workspace_id']] = ($out[(int)$r['workspace_id']] ?? 0) + (float)$r['emails_sent'] * $inPeriod / $total;
        }
        return $out;
    }

    /** KPI values for the dashboard. */
    public static function kpis(array $user, array $rows, string $today): array
    {
        $ids = WorkspaceService::visibleIds($user, false);
        [$scope, $params] = PermissionService::scope($user, 'c.workspace_id');
        $c = Database::one("SELECT
            SUM(c.status = 'active') AS active_campaigns,
            SUM(c.status IN ('scheduled','ready_to_launch') OR (c.actual_launch_date IS NULL AND c.planned_launch_date BETWEEN ? AND ? AND c.status NOT IN ('cancelled','archived','completed'))) AS upcoming
            FROM campaigns c WHERE $scope AND c.archived_at IS NULL", [$today, Dates::addDays($today, 14), ...$params]);
        $cap = CapacityService::summaryOn($today, $ids);
        $sum = static fn(string $k) => array_sum(array_map(static fn($r) => (float)($r[$k] ?? 0), $rows));
        $has = static fn(string $k) => count(array_filter($rows, static fn($r) => $r[$k] !== null)) > 0;
        $contacted = $sum('leads_contacted');
        $agg = $ids ? Database::one('SELECT SUM(m.unique_leads_replied) AS replied, SUM(m.positive_replies) AS positive, SUM(m.unique_leads_bounced) AS bounced
            FROM daily_campaign_metrics m JOIN workspace_reporting_periods p ON p.workspace_id = m.workspace_id AND p.period_start <= ? AND p.period_end >= ?
            WHERE m.workspace_id IN ' . Database::in($ids) . ' AND m.reporting_date BETWEEN p.period_start AND p.period_end', [$today, $today, ...$ids]) : [];
        $backupsReady = 0;
        foreach ($rows as $r) {
            if ($r['backup'] && ($r['backup']['readiness'] >= 0.8 || in_array($r['backup']['status'], ['ready_to_launch', 'activation_recommended', 'approved'], true))) {
                $backupsReady++;
            }
        }
        return [
            'active_workspaces' => count(array_filter($rows, static fn($r) => $r['active_campaigns'] > 0)),
            'total_workspaces' => count($rows),
            'active_campaigns' => (int)($c['active_campaigns'] ?? 0),
            'upcoming_campaigns' => (int)($c['upcoming'] ?? 0),
            'capacity_free' => $cap['free'],
            'capacity_usable' => $cap['usable'],
            'active_accounts' => $cap['active_accounts'],
            'warming_accounts' => $cap['warming_accounts'],
            'emails_sent' => $has('emails_sent') ? $sum('emails_sent') : null,
            'emails_planned' => $has('emails_planned') ? $sum('emails_planned') : null,
            'booked' => $has('booked') ? $sum('booked') : null,
            'commitment' => $has('commitment') ? $sum('commitment') : null,
            'projected' => $has('projected') ? $sum('projected') : null,
            'at_risk' => count(array_filter($rows, static fn($r) => in_array($r['health'], ['at_risk', 'critical'], true))),
            'backups_ready' => $backupsReady,
            'leads_contacted' => $has('leads_contacted') ? $contacted : null,
            'replies' => isset($agg['replied']) ? (int)$agg['replied'] : null,
            'positive' => isset($agg['positive']) ? (int)$agg['positive'] : null,
            'reply_rate' => Num::safeDiv($agg['replied'] ?? null, $contacted - (float)($agg['bounced'] ?? 0)),
        ];
    }

    /** Chart series for the dashboard. Each returns only what the chart needs. */
    public static function chart(string $name, array $user, array $range, ?int $workspaceId): array
    {
        $ids = $workspaceId ? [$workspaceId] : WorkspaceService::visibleIds($user, false);
        if (!$ids) {
            return ['empty' => true];
        }
        $in = Database::in($ids);
        $from = $range['from'];
        $to = $range['to'];
        $today = Dates::today();
        switch ($name) {
            case 'emails': {
                $rows = Database::all("SELECT reporting_date AS d, SUM(total_emails_sent) AS v FROM daily_campaign_metrics WHERE workspace_id IN $in AND reporting_date BETWEEN ? AND ? GROUP BY reporting_date", [...$ids, $from, $to]);
                $actual = [];
                foreach ($rows as $r) {
                    $actual[$r['d']] = $r['v'] === null ? null : (int)$r['v'];
                }
                $plan = self::plannedDaily($ids, $from, $to);
                $labels = [];
                $a = [];
                $p = [];
                for ($d = $from; $d <= $to; $d = Dates::addDays($d, 1)) {
                    $labels[] = $d;
                    $a[] = $d < $today ? ($actual[$d] ?? null) : null;
                    $p[] = round($plan[$d] ?? 0, 1);
                }
                return ['labels' => $labels, 'planned' => $p, 'actual' => $a, 'empty' => !$rows && !array_sum($p)];
            }
            case 'meetings': {
                $rows = Database::all("SELECT reporting_date AS d, SUM(meetings_booked) AS v FROM daily_campaign_metrics m JOIN workspaces w ON w.id = m.workspace_id AND w.meeting_source = 'aggregate'
                    WHERE m.workspace_id IN $in AND reporting_date BETWEEN ? AND ? GROUP BY reporting_date", [...$ids, $from, $to]);
                $rec = Database::all("SELECT booking_date AS d, COUNT(*) AS v FROM meetings mt JOIN workspaces w ON w.id = mt.workspace_id AND w.meeting_source = 'individual'
                    WHERE mt.workspace_id IN $in AND booking_date BETWEEN ? AND ? GROUP BY booking_date", [...$ids, $from, $to]);
                $daily = [];
                foreach ([...$rows, ...$rec] as $r) {
                    $daily[$r['d']] = ($daily[$r['d']] ?? 0) + (int)$r['v'];
                }
                $plan = self::plannedDaily($ids, $from, $to, 'meetings_booked');
                $labels = [];
                $a = [];
                $p = [];
                $ca = 0;
                $cp = 0.0;
                for ($d = $from; $d <= $to; $d = Dates::addDays($d, 1)) {
                    $labels[] = $d;
                    $ca += $daily[$d] ?? 0;
                    $cp += $plan[$d] ?? 0;
                    $a[] = $d < $today ? $ca : null;
                    $p[] = round($cp, 2);
                }
                return ['labels' => $labels, 'planned' => $p, 'actual' => $a, 'empty' => !$daily && $cp == 0.0];
            }
            case 'meetings_by_workspace': {
                $rows = self::workspaceRows($ids, $today);
                usort($rows, static fn($x, $y) => strcmp($x['name'], $y['name']));
                $rows = array_slice($rows, 0, 30);
                return ['labels' => array_column($rows, 'name'), 'delivered' => array_map(static fn($r) => (float)($r['delivered'] ?? 0), $rows),
                    'commitment' => array_map(static fn($r) => $r['commitment'], $rows), 'empty' => !$rows];
            }
            case 'reply_trend':
            case 'positive_trend': {
                $rows = Database::all("SELECT YEARWEEK(reporting_date, 3) AS wk, MIN(reporting_date) AS d, SUM(unique_leads_contacted) AS c, SUM(unique_leads_bounced) AS b, SUM(unique_leads_replied) AS r, SUM(positive_replies) AS p
                    FROM daily_campaign_metrics WHERE workspace_id IN $in AND reporting_date BETWEEN ? AND ? GROUP BY YEARWEEK(reporting_date, 3) ORDER BY wk", [...$ids, Dates::addDays($from, -56), $to]);
                $labels = [];
                $vals = [];
                foreach ($rows as $r) {
                    $reach = $r['c'] === null ? null : (float)$r['c'] - (float)($r['b'] ?? 0);
                    $labels[] = 'Wk of ' . Dates::weekStart($r['d']);
                    $v = $name === 'reply_trend' ? Num::safeDiv($r['r'], $reach) : Num::safeDiv($r['p'], $reach);
                    $vals[] = $v === null ? null : round($v * 100, 2);
                }
                return ['labels' => $labels, 'values' => $vals, 'empty' => !$rows];
            }
            case 'capacity': {
                $batches = Database::all("SELECT * FROM sending_batches WHERE workspace_id IN $in AND archived_at IS NULL AND status <> 'archived'", $ids);
                if (!$batches) {
                    return ['empty' => true];
                }
                $bids = array_map(static fn($b) => (int)$b['id'], $batches);
                $allocs = Database::all("SELECT * FROM campaign_sending_allocations WHERE status <> 'released' AND batch_id IN " . Database::in($bids), $bids);
                $series = CapacityService::series($batches, CapacityService::historyFor($bids), $allocs, $today, 30);
                return ['labels' => array_column($series, 'date'), 'allocated' => array_column($series, 'allocated'), 'reserved' => array_column($series, 'reserved'), 'free' => array_column($series, 'free'), 'empty' => false];
            }
            case 'leads': {
                $rows = Database::all("SELECT w.name, COALESCE(SUM(l.leads_approved),0) AS approved, COALESCE(SUM(l.required_leads),0) AS required, COALESCE(SUM(l.leads_uploaded),0) AS uploaded
                    FROM lead_batches l JOIN workspaces w ON w.id = l.workspace_id WHERE l.workspace_id IN $in AND l.archived_at IS NULL GROUP BY w.id, w.name ORDER BY w.name LIMIT 30", $ids);
                return ['labels' => array_column($rows, 'name'), 'approved' => array_map('intval', array_column($rows, 'approved')), 'required' => array_map('intval', array_column($rows, 'required')),
                    'uploaded' => array_map('intval', array_column($rows, 'uploaded')), 'empty' => !$rows];
            }
            case 'health': {
                $rows = Database::all("SELECT COALESCE(health_status,'insufficient_data') AS h, COUNT(*) AS n FROM workspaces WHERE id IN $in AND archived_at IS NULL GROUP BY h", $ids);
                $counts = array_fill_keys(['on_track', 'needs_attention', 'at_risk', 'critical', 'insufficient_data'], 0);
                foreach ($rows as $r) {
                    $counts[$r['h']] = (int)$r['n'];
                }
                return ['labels' => array_map([CampaignHealthService::class, 'labelText'], array_keys($counts)), 'keys' => array_keys($counts), 'values' => array_values($counts), 'empty' => !$rows];
            }
        }
        return ['empty' => true];
    }

    /** Planned daily values from baseline forecasts spread evenly over each campaign's sending days. */
    public static function plannedDaily(array $ids, string $from, string $to, string $col = 'emails_sent'): array
    {
        $col = in_array($col, ['emails_sent', 'meetings_booked', 'replies'], true) ? $col : 'emails_sent';
        $rows = Database::all("SELECT c.id, c.planned_launch_date, c.actual_launch_date, c.planned_end_date, c.sending_weekdays, s.$col AS v
            FROM campaigns c
            JOIN campaign_forecasts f ON f.id = (SELECT f2.id FROM campaign_forecasts f2 WHERE f2.campaign_id = c.id ORDER BY f2.is_original DESC, (f2.status = 'approved') DESC, f2.version DESC LIMIT 1)
            JOIN campaign_forecast_scenarios s ON s.forecast_id = f.id AND s.scenario = f.baseline_scenario
            WHERE c.workspace_id IN " . Database::in($ids) . " AND c.status IN ('active','paused','completed','scheduled','ready_to_launch') AND c.planned_end_date >= ? AND COALESCE(c.actual_launch_date, c.planned_launch_date) <= ?", [...$ids, $from, $to]);
        $ex = ScheduleService::exclusionsForMany(array_map(static fn($r) => (int)$r['id'], $rows));
        $out = [];
        foreach ($rows as $r) {
            $launch = $r['actual_launch_date'] ?: $r['planned_launch_date'];
            $dates = ScheduleService::eligibleSendingDays($launch, $r['planned_end_date'], Dates::parseWeekdays($r['sending_weekdays']), $ex[(int)$r['id']] ?? []);
            if (!$dates) {
                continue;
            }
            $per = (float)$r['v'] / count($dates);
            foreach ($dates as $d) {
                if ($d >= $from && $d <= $to) {
                    $out[$d] = ($out[$d] ?? 0) + $per;
                }
            }
        }
        return $out;
    }

    public const DIMENSIONS = [
        'month' => ['Month', "DATE_FORMAT(m.reporting_date, '%Y-%m')"],
        'campaign' => ['Campaign', "CONCAT(w.name, ' — ', c.name)"],
        'workspace' => ['Workspace', 'w.name'],
        'industry' => ['Industry', "COALESCE(NULLIF(c.target_industry,''), '(not set)')"],
        'segment' => ['Segment', "COALESCE(NULLIF(c.target_segment,''), '(not set)')"],
        'geography' => ['Geography', "COALESCE(NULLIF(c.target_geography,''), '(not set)')"],
        'messaging' => ['Messaging', "COALESCE(NULLIF(c.messaging_strategy,''), '(not set)')"],
        'provider' => ['Provider', "COALESCE(pv.provider, '(no allocation)')"],
        'type' => ['Primary vs backup', 'c.type'],
        'manager' => ['Manager', "COALESCE(u.name, '(unassigned)')"],
    ];

    /**
     * Grouped comparison with weighted rates. Archived workspaces and campaigns are included.
     */
    public static function compare(array $user, string $dimension, string $from, string $to, ?int $workspaceId = null, int $limit = 500): array
    {
        $dim = self::DIMENSIONS[$dimension] ?? self::DIMENSIONS['month'];
        [$scope, $params] = PermissionService::scope($user, 'm.workspace_id');
        $where = "$scope AND m.reporting_date BETWEEN ? AND ?";
        $params = [...$params, $from, $to];
        if ($workspaceId) {
            $where .= ' AND m.workspace_id = ?';
            $params[] = $workspaceId;
        }
        $sel = implode(', ', array_map(static fn($c) => "SUM(m.$c) AS $c", self::SUM_COLS));
        $join = $dimension === 'provider'
            ? 'LEFT JOIN (SELECT a.campaign_id, MIN(b.infrastructure_provider) AS provider FROM campaign_sending_allocations a JOIN sending_batches b ON b.id = a.batch_id GROUP BY a.campaign_id) pv ON pv.campaign_id = c.id'
            : '';
        $rows = Database::all("SELECT {$dim[1]} AS dim, COUNT(DISTINCT m.campaign_id) AS campaigns, COUNT(*) AS day_rows, $sel
            FROM daily_campaign_metrics m JOIN campaigns c ON c.id = m.campaign_id JOIN workspaces w ON w.id = m.workspace_id LEFT JOIN users u ON u.id = c.manager_id $join
            WHERE $where GROUP BY dim ORDER BY dim LIMIT " . (int)$limit, $params);
        $out = [];
        $all = [];
        foreach ($rows as $r) {
            $s = array_map(static fn($v) => $v === null ? null : (int)$v, array_intersect_key($r, array_flip(self::SUM_COLS)));
            $all[] = $s;
            $out[] = ['dim' => $r['dim'], 'campaigns' => (int)$r['campaigns'], 'day_rows' => (int)$r['day_rows']] + $s + MetricsService::derive($s);
        }
        $total = MetricsService::weighted($all);
        return ['rows' => $out, 'total' => $total['sums'] + $total, 'label' => $dim[0]];
    }

    /** Full workspace report for a period. */
    public static function workspaceReport(array $ws, array $period): array
    {
        $analysis = CampaignHealthService::analyzeWorkspace($ws, $period);
        $campaigns = Database::all('SELECT c.*, u.name AS manager_name FROM campaigns c LEFT JOIN users u ON u.id = c.manager_id WHERE c.workspace_id = ? ORDER BY c.type, c.name', [(int)$ws['id']]);
        $perCampaign = [];
        foreach ($campaigns as $c) {
            $s = MetricsService::sumsFor([(int)$c['id']], $period['period_start'], $period['period_end']);
            if ($s['rows'] === 0 && $c['status'] !== 'active') {
                continue;
            }
            $m = MeetingService::counts($ws, [(int)$c['id']], $period['period_start'], $period['period_end'], (int)$period['id']);
            $perCampaign[] = ['campaign' => $c, 'sums' => $s['sums'], 'reported' => $s['reported'], 'rows' => $s['rows'], 'derived' => MetricsService::derive($s['sums'], $m), 'meetings' => $m];
        }
        $notes = Database::all("SELECT m.reporting_date, c.name AS campaign_name, m.deliverability_issues, m.infrastructure_issues, m.lead_quality_issues, m.messaging_issues, m.observations, m.actions_taken, m.next_actions
            FROM daily_campaign_metrics m JOIN campaigns c ON c.id = m.campaign_id WHERE m.workspace_id = ? AND m.reporting_date BETWEEN ? AND ?
            AND CONCAT_WS('', m.deliverability_issues, m.infrastructure_issues, m.lead_quality_issues, m.messaging_issues, m.observations, m.actions_taken, m.next_actions) <> ''
            ORDER BY m.reporting_date DESC LIMIT 60", [(int)$ws['id'], $period['period_start'], $period['period_end']]);
        $leads = Database::one('SELECT COUNT(*) AS batches, COALESCE(SUM(required_leads),0) AS required, COALESCE(SUM(leads_approved),0) AS approved, COALESCE(SUM(leads_uploaded),0) AS uploaded, COALESCE(SUM(leads_started),0) AS started, COALESCE(SUM(leads_enriched),0) AS enriched FROM lead_batches WHERE workspace_id = ? AND archived_at IS NULL', [(int)$ws['id']]);
        $capacity = CapacityService::summaryOn(Dates::today($ws['timezone']), [(int)$ws['id']]);
        $alerts = Database::all("SELECT * FROM alerts WHERE workspace_id = ? AND (first_detected_at <= ? AND (resolved_at IS NULL OR resolved_at >= ?)) ORDER BY FIELD(severity,'critical','warning','info'), id DESC LIMIT 30", [(int)$ws['id'], $period['period_end'] . ' 23:59:59', $period['period_start'] . ' 00:00:00']);
        $targets = Database::all('SELECT t.*, u.name AS set_by_name FROM workspace_targets t LEFT JOIN users u ON u.id = t.set_by WHERE t.reporting_period_id = ? ORDER BY t.id', [(int)$period['id']]);
        $backups = Database::all("SELECT c.name, c.status, d.* FROM backup_campaign_details d JOIN campaigns c ON c.id = d.campaign_id WHERE c.workspace_id = ?", [(int)$ws['id']]);
        foreach ($backups as &$b) {
            $b['readiness'] = BackupCampaignService::readiness(BackupCampaignService::checklistFor((int)$b['id']));
        }
        unset($b);
        return compact('analysis', 'perCampaign', 'notes', 'leads', 'capacity', 'alerts', 'targets', 'backups');
    }
}
