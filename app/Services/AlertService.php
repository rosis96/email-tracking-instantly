<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\HttpException;
use App\Helpers\Dates;

/**
 * Alert engine (section 10). Detectors return conditions with a dedupe_key; reconcile() decides inserts/updates/auto-resolves.
 */
final class AlertService
{
    public const SEVERITY_RANK = ['info' => 0, 'warning' => 1, 'critical' => 2];
    public const OPEN_STATUSES = ['open', 'acknowledged', 'in_progress'];

    public const TYPES = [
        'launch_overdue' => 'Campaign launch overdue',
        'warmup_overdue' => 'Warm-up completion overdue',
        'readiness_required' => 'Warm-up readiness confirmation required',
        'capacity_insufficient' => 'Insufficient sending capacity',
        'capacity_over_allocated' => 'Sending capacity over-allocated',
        'leads_insufficient' => 'Insufficient lead inventory',
        'enrichment_behind' => 'Lead enrichment behind schedule',
        'runway_low' => 'Lead runway below threshold',
        'reply_rate_low' => 'Reply rate below expectations',
        'positive_ratio_low' => 'Positive reply ratio below expectations',
        'conversion_low' => 'Meeting conversion below expectations',
        'target_at_risk' => 'Monthly meeting target at risk',
        'primary_underperforming' => 'Primary campaign underperforming',
        'backup_not_ready' => 'Backup campaign not ready',
        'backup_recommended' => 'Backup activation recommended',
        'campaign_ending' => 'Campaign ending soon',
        'daily_missing' => 'Daily performance data missing',
        'data_stale' => 'Data not updated within freshness threshold',
        'reporting_deadline' => 'Client reporting deadline approaching',
    ];

    /**
     * Pure reconciliation.
     * @param array $open open alerts keyed by dedupe_key (id, severity, ...)
     * @param array $dismissed latest dismissed alert per dedupe_key (severity, dismissed_at)
     * @param array $conditions detected conditions keyed by dedupe_key
     * @return array{insert: array, update: array, resolve: int[]}
     */
    public static function reconcile(array $open, array $dismissed, array $conditions, string $now): array
    {
        $insert = [];
        $update = [];
        foreach ($conditions as $key => $cond) {
            if (isset($open[$key])) {
                $update[] = ['id' => (int)$open[$key]['id'], 'severity_raised' => self::SEVERITY_RANK[$cond['severity']] > self::SEVERITY_RANK[$open[$key]['severity']]] + $cond;
                continue;
            }
            if (isset($dismissed[$key])) {
                $d = $dismissed[$key];
                $within7 = strtotime((string)$d['dismissed_at']) > strtotime($now) - 7 * 86400;
                $raised = self::SEVERITY_RANK[$cond['severity']] > self::SEVERITY_RANK[$d['severity']];
                if ($within7 && !$raised) {
                    continue;
                }
            }
            $insert[] = $cond + ['dedupe_key' => $key];
        }
        $resolve = [];
        foreach ($open as $key => $a) {
            if (!isset($conditions[$key])) {
                $resolve[] = (int)$a['id'];
            }
        }
        return ['insert' => $insert, 'update' => $update, 'resolve' => $resolve];
    }

    /** Resolution deadline: critical = 1 business day, warning = 3, info = 7. */
    public static function deadline(string $severity, string $today): string
    {
        return Dates::addBusinessDays($today, ['critical' => 1, 'warning' => 3, 'info' => 7][$severity] ?? 3);
    }

    private static function cond(string $type, string $key, string $severity, string $title, string $desc, string $trigger, string $action, array $ids): array
    {
        return ['alert_type' => $type, 'dedupe_key' => $key, 'severity' => $severity, 'title' => $title, 'description' => $desc,
            'trigger_condition' => $trigger, 'suggested_action' => $action] + $ids;
    }

    /** Detectors for one workspace. Returns conditions keyed by dedupe_key. */
    public static function detect(array $ws, array $analysis): array
    {
        $t = SettingsService::healthThresholds();
        $today = Dates::today($ws['timezone']);
        $wid = (int)$ws['id'];
        $out = [];
        $add = static function (array $c) use (&$out): void {
            $out[$c['dedupe_key']] = $c;
        };

        $campaigns = Database::all("SELECT * FROM campaigns WHERE workspace_id = ? AND archived_at IS NULL AND status NOT IN ('cancelled','archived','completed')", [$wid]);
        foreach ($campaigns as $c) {
            $cid = (int)$c['id'];
            $ids = ['workspace_id' => $wid, 'campaign_id' => $cid, 'batch_id' => null, 'owner_id' => $c['manager_id'] ?: $ws['campaign_manager_id']];
            $name = $c['name'];
            // Launch overdue
            if ($c['planned_launch_date'] && $c['planned_launch_date'] < $today && !$c['actual_launch_date'] && !in_array($c['status'], ['active', 'paused', 'under_review'], true)) {
                $late = Dates::diffDays($c['planned_launch_date'], $today);
                $add(self::cond('launch_overdue', "launch_overdue:campaign:$cid", $late > 3 ? 'critical' : 'warning', "Launch overdue: $name",
                    sprintf('%s was planned to launch on %s (%d days ago) and is still %s.', $name, fmt_date($c['planned_launch_date']), $late, humanize($c['status'])),
                    'planned_launch_date < today and not launched', 'Launch the campaign in Instantly and confirm the launch date here, or move the planned date.', $ids));
            }
            if ($c['status'] === 'active' && $c['planned_end_date'] && $c['planned_end_date'] >= $today && Dates::diffDays($today, $c['planned_end_date']) <= SettingsService::int('alerts.ending_soon_days')) {
                $add(self::cond('campaign_ending', "campaign_ending:campaign:$cid", 'info', "Campaign ending soon: $name",
                    sprintf('%s ends on %s (%d days left).', $name, fmt_date($c['planned_end_date']), Dates::diffDays($today, $c['planned_end_date'])),
                    'planned_end_date within threshold', 'Decide whether to extend, follow up or replace the campaign.', $ids));
            }
            $a = $analysis['campaign_analyses'][$cid] ?? null;
            if ($c['status'] === 'active' && $a) {
                $checks = [];
                foreach ($a['checks'] as $ch) {
                    $checks[$ch['key']] = $ch;
                }
                $map = ['reply' => ['reply_rate_low', 'Reply rate below expectations', 'Review deliverability, targeting and the first-touch copy.'],
                    'positive' => ['positive_ratio_low', 'Positive reply ratio below expectations', 'Review the offer and messaging; check reply categorisation.'],
                    'conversion' => ['conversion_low', 'Meeting conversion below expectations', 'Speed up follow-up on positive replies and review the booking flow.']];
                foreach ($map as $k => [$type, $title, $action]) {
                    if (($checks[$k]['status'] ?? '') === 'fail') {
                        $add(self::cond($type, "$type:campaign:$cid", 'warning', "$title: $name", $checks[$k]['reason'], "$k sub-check failed", $action, $ids));
                    }
                }
                if (($checks['capacity']['status'] ?? '') === 'fail') {
                    $add(self::cond('capacity_insufficient', "capacity_insufficient:campaign:$cid", 'warning', "Insufficient sending capacity: $name", $checks['capacity']['reason'], 'capacity sub-check failed', 'Add or reallocate inboxes, or reduce the planned daily volume.', $ids));
                }
                if ($a['lead']['runway_days'] !== null && $a['lead']['runway_days'] < (float)$t['runway_warning_days'] && $a['schedule']['remaining_days'] > $a['lead']['runway_days']) {
                    $add(self::cond('runway_low', "runway_low:campaign:$cid", $a['lead']['runway_days'] < 2 ? 'critical' : 'warning', "Lead runway low: $name",
                        sprintf('%s unstarted approved leads cover %.1f sending days (warning below %d); %d sending days remain.', number_format($a['lead']['available_unstarted']), $a['lead']['runway_days'], (int)$t['runway_warning_days'], $a['schedule']['remaining_days']),
                        'lead_runway_days < threshold', 'Approve and upload the next lead batch.', $ids));
                }
                if (in_array($a['health'], ['at_risk', 'critical'], true) && $c['type'] === 'primary') {
                    $add(self::cond('primary_underperforming', "primary_underperforming:campaign:$cid", 'warning', "Primary campaign underperforming: $name",
                        sprintf('Projected %s eligible meetings vs target %s (%s). %s', fmt_meetings($a['projected_eligible']), number_format((float)$a['target'], 1), fmt_pct($a['score'], 0), $a['worst_reason'] ?? ''),
                        'campaign health at risk or critical', 'Fix the failing sub-check and review backup readiness.', $ids));
                }
                // Data freshness
                $last = $a['last_data_date'];
                $yesterday = Dates::addDays($today, -1);
                $weekdays = Dates::parseWeekdays($c['sending_weekdays']);
                $isSendingDay = in_array(Dates::isoWeekday($yesterday), $weekdays, true) && ($c['actual_launch_date'] && $c['actual_launch_date'] <= $yesterday);
                if ($isSendingDay && $last !== $yesterday && !Database::value('SELECT 1 FROM daily_campaign_metrics WHERE campaign_id = ? AND reporting_date = ?', [$cid, $yesterday])) {
                    $add(self::cond('daily_missing', "daily_missing:campaign:$cid", 'warning', "Daily data missing: $name",
                        sprintf('No daily update for %s (%s) yet.', fmt_date($yesterday), $name), 'no daily row for yesterday', 'Enter yesterday\'s activity on the Daily Updates screen.', $ids));
                }
                $lag = $last ? Dates::businessDaysBetween($last, $yesterday) : null;
                if ($c['actual_launch_date'] && ($last === null ? Dates::businessDaysBetween($c['actual_launch_date'], $yesterday) > (int)$t['freshness_days'] : $lag > (int)$t['freshness_days'])) {
                    $add(self::cond('data_stale', "data_stale:campaign:$cid", 'critical', "Data stale: $name",
                        $last ? sprintf('Last update %s is %d business days old (threshold %d).', fmt_date($last), $lag, (int)$t['freshness_days']) : 'No daily data has been entered since launch.',
                        'last daily row older than freshness threshold', 'Enter the missing daily updates so health and projections stay reliable.', $ids));
                }
            }
            // Lead inventory before launch
            if (!$c['actual_launch_date'] && $c['lead_prep_deadline'] && Dates::diffDays($today, $c['lead_prep_deadline']) <= 3 && $a === null) {
                $plan = ForecastService::planFor($cid)['plan'];
                $needed = (int)($plan['planned_unique_leads'] ?? 0);
                $approved = (int)Database::value('SELECT GREATEST(COALESCE((SELECT SUM(leads_approved) FROM lead_batches WHERE campaign_id = ? AND archived_at IS NULL),0), COALESCE((SELECT SUM(leads_allocated) FROM lead_batch_allocations WHERE campaign_id = ?),0))', [$cid, $cid]);
                if ($needed > 0 && $approved < $needed) {
                    $add(self::cond('leads_insufficient', "leads_insufficient:campaign:$cid", $c['lead_prep_deadline'] < $today ? 'critical' : 'warning', "Insufficient lead inventory: $name",
                        sprintf('%s approved of %s planned leads; lead preparation deadline %s.', number_format($approved), number_format($needed), fmt_date($c['lead_prep_deadline'])),
                        'approved < planned near deadline', 'Prioritise sourcing, verification and approval for this campaign.', $ids));
                }
            }
            // Backup recommendation
            if ($c['type'] === 'backup') {
                $d = BackupCampaignService::detailFor($cid);
                if ($d && $d['backup_status'] === 'activation_recommended') {
                    $add(self::cond('backup_recommended', "backup_recommended:campaign:$cid", 'warning', "Backup activation recommended: $name",
                        'All activation criteria pass. An administrator should approve, then launch in Instantly and confirm here.', 'all backup criteria pass',
                        'Approve activation, launch in Instantly and confirm the launch date.', $ids));
                }
            }
        }

        // Lead batches: enrichment behind schedule
        foreach (Database::all("SELECT * FROM lead_batches WHERE workspace_id = ? AND archived_at IS NULL AND status IN ('sourcing','verifying','enriching','qc') AND preparation_deadline IS NOT NULL", [$wid]) as $lb) {
            $req = (int)$lb['required_enriched'] ?: (int)$lb['required_leads'];
            if ($req > 0 && (int)$lb['leads_enriched'] < $req && Dates::diffDays($today, $lb['preparation_deadline']) <= 3) {
                $add(self::cond('enrichment_behind', 'enrichment_behind:lead_batch:' . $lb['id'], $lb['preparation_deadline'] < $today ? 'critical' : 'warning', 'Lead enrichment behind: ' . $lb['batch_name'],
                    sprintf('%s of %s leads enriched; deadline %s.', number_format((int)$lb['leads_enriched']), number_format($req), fmt_date($lb['preparation_deadline'])),
                    'enriched < required near deadline', 'Add enrichment capacity or move the deadline.',
                    ['workspace_id' => $wid, 'campaign_id' => $lb['campaign_id'] ? (int)$lb['campaign_id'] : null, 'batch_id' => null, 'owner_id' => $lb['assigned_user_id'] ?: $ws['campaign_manager_id']]));
            }
        }

        // Sending batches
        $batches = Database::all("SELECT * FROM sending_batches WHERE workspace_id = ? AND archived_at IS NULL AND status <> 'archived'", [$wid]);
        $hist = CapacityService::historyFor(array_map(static fn($b) => (int)$b['id'], $batches));
        foreach ($batches as $b) {
            $bid = (int)$b['id'];
            $ids = ['workspace_id' => $wid, 'campaign_id' => null, 'batch_id' => $bid, 'owner_id' => $b['responsible_user_id'] ?: $ws['campaign_manager_id']];
            [$state] = CapacityService::readinessState($b, $today);
            if ($state === 'confirmation_required') {
                $add(self::cond('readiness_required', "readiness_required:batch:$bid", 'warning', 'Readiness confirmation required: ' . $b['batch_name'],
                    sprintf('Warm-up for %s ended on %s but readiness has not been confirmed, so its capacity is not counted.', $b['batch_name'], fmt_date(CapacityService::warmupEndDate($b))),
                    'warm-up end passed without confirmation', 'Check inbox health in Instantly and confirm readiness.', $ids));
            }
            if (in_array($b['status'], ['purchased', 'connecting', 'warming_up'], true) && $b['planned_warmup_end_date'] && $b['planned_warmup_end_date'] < $today && !$b['actual_warmup_end_date']) {
                $add(self::cond('warmup_overdue', "warmup_overdue:batch:$bid", 'warning', 'Warm-up overdue: ' . $b['batch_name'],
                    sprintf('Planned warm-up end was %s (%d days ago); status is still %s.', fmt_date($b['planned_warmup_end_date']), Dates::diffDays($b['planned_warmup_end_date'], $today), humanize($b['status'])),
                    'planned_warmup_end_date passed', 'Update the warm-up status or set a new planned end date.', $ids));
            }
            // Over-allocation today and over the next 14 days
            $allocs = Database::all("SELECT * FROM campaign_sending_allocations WHERE batch_id = ? AND status <> 'released' AND end_date >= ?", [$bid, $today]);
            if ($allocs) {
                for ($i = 0; $i < 14; $i++) {
                    $d = Dates::addDays($today, $i);
                    if (!CapacityService::isSendingDay($b, $d)) {
                        continue;
                    }
                    $on = CapacityService::allocatedOn($allocs, $d);
                    $cap = CapacityService::capacityForAllocation($b, $d, $hist[$bid] ?? [], $today);
                    if ($on['allocated'] + $on['reserved'] > $cap) {
                        $add(self::cond('capacity_over_allocated', "capacity_over_allocated:batch:$bid", 'critical', 'Over-allocated: ' . $b['batch_name'],
                            sprintf('On %s, %s slots are allocated and %s reserved but capacity is %s.', fmt_date($d), number_format($on['allocated']), number_format($on['reserved']), number_format($cap)),
                            'allocated + reserved > capacity', 'Reduce allocations, reconnect accounts or move campaigns to another batch.', $ids));
                        break;
                    }
                }
            }
        }

        // Workspace level
        $ids = ['workspace_id' => $wid, 'campaign_id' => null, 'batch_id' => null, 'owner_id' => $ws['campaign_manager_id']];
        if (in_array($analysis['health'], ['at_risk', 'critical'], true) && $analysis['commitment_value']) {
            $add(self::cond('target_at_risk', "target_at_risk:workspace:$wid", $analysis['health'] === 'critical' ? 'critical' : 'warning', 'Meeting target at risk: ' . $ws['name'],
                sprintf('Projected %s eligible meetings vs commitment %s (%s). %s', fmt_meetings($analysis['projected']), number_format((float)$analysis['commitment_value']), fmt_pct($analysis['score'], 0), $analysis['worst_reason'] ?? ''),
                'workspace health at risk or critical', 'Fix the worst campaign issue and prepare or activate a backup.', $ids));
        }
        if (($analysis['shortfall'] ?? 0) > 0 && ($analysis['backup_readiness'] === null || $analysis['backup_readiness'] < (float)$t['readiness_threshold'])) {
            $add(self::cond('backup_not_ready', "backup_not_ready:workspace:$wid", ($analysis['health'] === 'critical') ? 'critical' : 'warning', 'Backup not ready: ' . $ws['name'],
                sprintf('Projected shortfall of %s meetings; %s.', number_format((float)$analysis['shortfall'], 1), $analysis['backup_readiness'] === null ? 'no backup campaign exists' : 'best backup is ' . fmt_pct($analysis['backup_readiness'], 0) . ' ready'),
                'shortfall > 0 and no backup ≥ 80% ready', 'Create or prepare a backup campaign and complete its checklist.', $ids));
        }
        if ($analysis['period'] && Dates::diffDays($today, $analysis['period']['period_end']) >= 0 && Dates::diffDays($today, $analysis['period']['period_end']) <= SettingsService::int('alerts.reporting_deadline_days') && $analysis['commitment_value']) {
            $add(self::cond('reporting_deadline', "reporting_deadline:workspace:$wid:" . $analysis['period']['period_end'], 'info', 'Client reporting deadline: ' . $ws['name'],
                sprintf('The reporting period ends %s. Delivered %s of %s.', fmt_date($analysis['period']['period_end']), number_format((float)$analysis['delivered']), number_format((float)$analysis['commitment_value'])),
                'period end within threshold', 'Prepare the client report and confirm all meetings are recorded.', $ids));
        }
        return $out;
    }

    /** Evaluates one workspace or all. Returns counts. */
    public static function evaluate(?int $workspaceId = null, ?int $limit = null): array
    {
        $where = 'archived_at IS NULL';
        $params = [];
        if ($workspaceId !== null) {
            $where .= ' AND id = ?';
            $params[] = $workspaceId;
        }
        $order = $limit ? ' ORDER BY health_calculated_at IS NULL DESC, health_calculated_at ASC LIMIT ' . (int)$limit : ' ORDER BY id';
        $totals = ['inserted' => 0, 'updated' => 0, 'resolved' => 0, 'workspaces' => 0];
        foreach (Database::all("SELECT * FROM workspaces WHERE $where$order", $params) as $ws) {
            $analysis = CampaignHealthService::touch((int)$ws['id']) ?? CampaignHealthService::analyzeWorkspace($ws);
            // Automatic backup recommendation.
            foreach (Database::all("SELECT c.id FROM campaigns c JOIN backup_campaign_details d ON d.campaign_id = c.id WHERE c.workspace_id = ? AND c.archived_at IS NULL AND d.backup_status IN ('" . implode("','", BackupCampaignService::PREP_STATUSES) . "')", [(int)$ws['id']]) as $b) {
                BackupCampaignService::recommend((int)$b['id'], null, $analysis, false);
            }
            $r = self::apply((int)$ws['id'], self::detect($ws, $analysis), Dates::today($ws['timezone']));
            foreach ($r as $k => $v) {
                $totals[$k] += $v;
            }
            $totals['workspaces']++;
        }
        if ($workspaceId === null || $limit !== null) {
            SettingsService::set('system.alerts_last_run', Database::now());
        }
        return $totals;
    }

    /** Applies reconciliation to the database for a workspace. */
    public static function apply(int $workspaceId, array $conditions, string $today): array
    {
        $now = Database::now();
        $open = [];
        foreach (Database::all("SELECT * FROM alerts WHERE workspace_id = ? AND status IN ('open','acknowledged','in_progress')", [$workspaceId]) as $a) {
            $open[$a['dedupe_key']] = $a;
        }
        $dismissed = [];
        foreach (Database::all("SELECT dedupe_key, severity, dismissed_at FROM alerts WHERE workspace_id = ? AND status = 'dismissed' AND dismissed_at > (UTC_TIMESTAMP() - INTERVAL 7 DAY) ORDER BY id", [$workspaceId]) as $d) {
            $dismissed[$d['dedupe_key']] = $d;
        }
        $plan = self::reconcile($open, $dismissed, $conditions, $now);
        foreach ($plan['update'] as $u) {
            $set = ['last_detected_at' => $now, 'description' => $u['description'], 'title' => $u['title']];
            if ($u['severity_raised']) {
                $set['severity'] = $u['severity'];
                $set['resolution_deadline'] = self::deadline($u['severity'], $today);
            }
            Database::update('alerts', $set, ['id' => $u['id']]);
        }
        foreach ($plan['insert'] as $c) {
            try {
                $id = Database::insert('alerts', [
                    'alert_type' => $c['alert_type'], 'workspace_id' => $c['workspace_id'], 'campaign_id' => $c['campaign_id'], 'batch_id' => $c['batch_id'],
                    'dedupe_key' => $c['dedupe_key'], 'title' => mb_substr($c['title'], 0, 255), 'description' => $c['description'], 'severity' => $c['severity'],
                    'trigger_condition' => $c['trigger_condition'], 'suggested_action' => $c['suggested_action'], 'owner_id' => $c['owner_id'] ?: null,
                    'resolution_deadline' => self::deadline($c['severity'], $today), 'status' => 'open',
                    'first_detected_at' => $now, 'last_detected_at' => $now,
                    'is_demo' => (int)Database::value('SELECT is_demo FROM workspaces WHERE id = ?', [$workspaceId]),
                ]);
            } catch (\PDOException $e) {
                if ((int)($e->errorInfo[1] ?? 0) === 1062) {
                    continue; // another process already opened this alert (unique open dedupe_key)
                }
                throw $e;
            }
            if ($c['severity'] === 'critical' && $c['owner_id']) {
                NotificationService::notify((int)$c['owner_id'], 'alert', $c['title'], $c['description'], '/alerts/' . $id);
            }
        }
        foreach ($plan['resolve'] as $id) {
            Database::update('alerts', ['status' => 'resolved', 'auto_resolved' => 1, 'resolved_at' => $now, 'resolution_notes' => 'Condition no longer detected.'], ['id' => $id]);
        }
        return ['inserted' => count($plan['insert']), 'updated' => count($plan['update']), 'resolved' => count($plan['resolve'])];
    }

    /** Runs on dashboard / alerts page load when the last run is older than 10 minutes (capped). */
    public static function maybeEvaluate(): void
    {
        $last = SettingsService::get('system.alerts_last_run');
        $mins = (int)\App\Core\Config::get('app.alerts_rerun_minutes', 10);
        if ($last && strtotime((string)$last . ' UTC') > time() - $mins * 60) {
            return;
        }
        try {
            self::evaluate(null, 8);
        } catch (\Throwable $e) {
            \App\Core\Logger::exception($e);
        }
    }

    /** Evaluates a workspace after a related save (never throws). */
    public static function afterSave(int $workspaceId): void
    {
        try {
            self::evaluate($workspaceId);
        } catch (\Throwable $e) {
            \App\Core\Logger::exception($e);
        }
    }

    // ---------------------------------------------------------------- actions

    public static function find(int $id, array $user): array
    {
        $a = Database::one('SELECT a.*, w.name AS workspace_name, c.name AS campaign_name, b.batch_name, u.name AS owner_name FROM alerts a
            LEFT JOIN workspaces w ON w.id = a.workspace_id LEFT JOIN campaigns c ON c.id = a.campaign_id LEFT JOIN sending_batches b ON b.id = a.batch_id
            LEFT JOIN users u ON u.id = a.owner_id WHERE a.id = ?', [$id]);
        if (!$a) {
            throw new HttpException(404);
        }
        PermissionService::authorize($user, 'workspace.view', $a['workspace_id'] ? (int)$a['workspace_id'] : null);
        return $a;
    }

    public static function setStatus(int $id, string $status, array $user, ?string $notes = null): void
    {
        $a = self::find($id, $user);
        $wid = $a['workspace_id'] ? (int)$a['workspace_id'] : null;
        $own = (int)$a['owner_id'] === (int)$user['id'];
        if ($status === 'dismissed') {
            PermissionService::authorize($user, 'alert.dismiss', $wid);
        } elseif (in_array($status, ['acknowledged', 'in_progress', 'resolved'], true)) {
            if (!PermissionService::can($user, 'alert.assign', $wid) && !($own && PermissionService::can($user, 'alert.ack', $wid))) {
                // Team members may acknowledge any alert in their workspaces but only resolve their own.
                if (!($status === 'acknowledged' && PermissionService::can($user, 'alert.ack', $wid))) {
                    throw new HttpException(403);
                }
            }
        } else {
            throw new HttpException(422, 'Unknown status.');
        }
        if ($status === 'resolved' && trim((string)$notes) === '') {
            throw \App\Core\ValidationException::one('resolution_notes', 'Add resolution notes.');
        }
        $upd = ['status' => $status];
        if ($status === 'resolved') {
            $upd += ['resolution_notes' => $notes, 'resolved_by' => $user['id'], 'resolved_at' => Database::now(), 'auto_resolved' => 0];
        }
        if ($status === 'dismissed') {
            $upd += ['dismissed_at' => Database::now(), 'resolution_notes' => $notes, 'resolved_by' => $user['id']];
        }
        Database::transaction(function () use ($id, $upd, $a, $status, $notes, $wid) {
            Database::update('alerts', $upd, ['id' => $id]);
            if (in_array($status, ['resolved', 'dismissed'], true)) {
                AuditLogService::log('alert.' . ($status === 'resolved' ? 'resolve' : 'dismiss'), 'alert', $id, ['status' => $a['status']], ['status' => $status], $notes, $wid);
            }
        });
    }

    public static function assign(int $id, ?int $ownerId, array $user): void
    {
        $a = self::find($id, $user);
        PermissionService::authorize($user, 'alert.assign', $a['workspace_id'] ? (int)$a['workspace_id'] : null);
        Database::update('alerts', ['owner_id' => $ownerId], ['id' => $id]);
        AuditLogService::log('alert.assign', 'alert', $id, ['owner_id' => $a['owner_id']], ['owner_id' => $ownerId], null, $a['workspace_id'] ? (int)$a['workspace_id'] : null);
        if ($ownerId) {
            NotificationService::notify($ownerId, 'alert_assigned', 'Alert assigned to you: ' . $a['title'], $a['description'], '/alerts/' . $id);
        }
    }

    public static function openCount(array $user): int
    {
        [$scope, $params] = PermissionService::scope($user, 'workspace_id');
        return (int)Database::value("SELECT COUNT(*) FROM alerts WHERE status IN ('open','acknowledged','in_progress') AND $scope", $params);
    }
}
