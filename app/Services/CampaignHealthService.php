<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Helpers\Dates;
use App\Helpers\Num;

/**
 * Health scoring (section 9.10) plus the campaign / workspace analysis that feeds every screen.
 */
final class CampaignHealthService
{
    public const LABELS = [
        'on_track' => ['On Track', 'green', 'circle-check'],
        'needs_attention' => ['Needs Attention', 'amber', 'circle-alert'],
        'at_risk' => ['At Risk', 'red', 'triangle-alert'],
        'critical' => ['Critical', 'red', 'octagon-alert'],
        'insufficient_data' => ['Insufficient Data', 'gray', 'circle-dashed'],
        'not_started' => ['Not started', 'gray', 'clock'],
    ];

    public const SORT_ORDER = ['critical' => 0, 'at_risk' => 1, 'needs_attention' => 2, 'insufficient_data' => 3, 'not_started' => 4, 'on_track' => 5];

    /** Pure: label from score with thresholds. */
    public static function label(?float $score, bool $sufficient, array $t): string
    {
        if (!$sufficient || $score === null) {
            return 'insufficient_data';
        }
        if ($score >= (float)$t['on_track']) {
            return 'on_track';
        }
        if ($score >= (float)$t['needs_attention']) {
            return 'needs_attention';
        }
        if ($score >= (float)$t['at_risk']) {
            return 'at_risk';
        }
        return 'critical';
    }

    public static function labelText(?string $key): string
    {
        return self::LABELS[$key ?? 'insufficient_data'][0] ?? humanize($key);
    }

    /**
     * Pure: sub-checks with one-sentence reasons containing real numbers.
     * @return array<int, array{key:string, label:string, status:string, reason:string}>
     */
    public static function subChecks(array $x, array $t): array
    {
        $out = [];
        $perf = (float)($t['performance_ratio'] ?? 0.85);

        // Lead preparation
        $required = (float)($x['leads_required_now'] ?? 0);
        $approved = (float)($x['leads_approved'] ?? 0);
        $runway = $x['runway_days'] ?? null;
        $remaining = (int)($x['remaining_days'] ?? 0);
        if ($required <= 0 && $runway === null) {
            $out[] = ['key' => 'leads', 'label' => 'Lead preparation', 'status' => 'na', 'reason' => 'No lead requirement is due yet.'];
        } elseif ($required > 0 && $approved < $required) {
            $out[] = ['key' => 'leads', 'label' => 'Lead preparation', 'status' => 'fail', 'reason' => sprintf('%s leads approved vs %s required by now.', number_format($approved), number_format($required))];
        } elseif ($runway !== null && $runway < (float)$t['runway_warning_days'] && $remaining > $runway) {
            $out[] = ['key' => 'leads', 'label' => 'Lead preparation', 'status' => 'fail', 'reason' => sprintf('Lead runway is %.1f sending days (warning below %d) with %d sending days left.', $runway, (int)$t['runway_warning_days'], $remaining)];
        } else {
            $out[] = ['key' => 'leads', 'label' => 'Lead preparation', 'status' => 'pass', 'reason' => sprintf('%s leads approved%s.', number_format($approved), $runway !== null ? sprintf('; runway %.1f sending days', $runway) : '')];
        }

        // Sending capacity
        $alloc = (int)($x['allocated_today'] ?? 0);
        $usable = (int)($x['usable_today'] ?? 0);
        $needed = (float)($x['planned_daily_capacity'] ?? 0);
        if (empty($x['is_live'])) {
            $out[] = ['key' => 'capacity', 'label' => 'Sending capacity', 'status' => 'na', 'reason' => 'Campaign is not sending yet.'];
        } elseif ($alloc > $usable) {
            $out[] = ['key' => 'capacity', 'label' => 'Sending capacity', 'status' => 'fail', 'reason' => sprintf('Allocated %s emails/day but only %s are usable on the assigned batches.', number_format($alloc), number_format($usable))];
        } elseif ($needed > 0 && $usable < $needed) {
            $out[] = ['key' => 'capacity', 'label' => 'Sending capacity', 'status' => 'fail', 'reason' => sprintf('Usable capacity %s emails/day is below the planned %s.', number_format($usable), number_format($needed))];
        } else {
            $out[] = ['key' => 'capacity', 'label' => 'Sending capacity', 'status' => 'pass', 'reason' => sprintf('%s emails/day usable, %s allocated.', number_format($usable), number_format($alloc))];
        }

        // Launch
        $planned = $x['planned_launch_date'] ?? null;
        $status = $x['status'] ?? 'draft';
        $today = $x['today'] ?? Dates::today();
        if ($planned && $planned < $today && !in_array($status, ['active', 'paused', 'completed', 'cancelled', 'archived', 'under_review'], true) && empty($x['actual_launch_date'])) {
            $out[] = ['key' => 'launch', 'label' => 'Campaign launch', 'status' => 'fail', 'reason' => sprintf('Planned launch %s has passed and the campaign is still %s.', fmt_date($planned), humanize($status))];
        } else {
            $out[] = ['key' => 'launch', 'label' => 'Campaign launch', 'status' => $planned ? 'pass' : 'na', 'reason' => !empty($x['actual_launch_date']) ? 'Launched ' . fmt_date($x['actual_launch_date']) . '.' : ($planned ? 'Planned launch ' . fmt_date($planned) . '.' : 'No launch date set.')];
        }

        // Funnel performance
        $sample = (float)($x['reachable'] ?? 0);
        $sufficient = !empty($x['sufficient']);
        $checks = [
            ['reply', 'Reply performance', 'Reply rate', $x['actual_reply_rate'] ?? null, $x['planned_reply_rate'] ?? null, sprintf('after %s reachable leads', number_format($sample))],
            ['positive', 'Positive reply performance', 'Positive ratio', $x['actual_positive_ratio'] ?? null, $x['planned_positive_ratio'] ?? null, sprintf('from %s replies', number_format((float)($x['replies'] ?? 0)))],
            ['conversion', 'Meeting conversion', 'Booking rate', $x['actual_booking_rate'] ?? null, $x['planned_booking_rate'] ?? null, sprintf('from %s positive replies', number_format((float)($x['positives'] ?? 0)))],
        ];
        foreach ($checks as [$key, $label, $name, $actual, $plan, $context]) {
            if (!$sufficient) {
                $out[] = ['key' => $key, 'label' => $label, 'status' => 'na', 'reason' => sprintf('Waiting for a reliable sample (%s of %s reachable leads, %d of %d days).', number_format($sample), number_format((int)$t['min_sample']), (int)($x['completed_days'] ?? 0), (int)$t['min_days'])];
            } elseif ($actual === null || $plan === null) {
                $out[] = ['key' => $key, 'label' => $label, 'status' => 'na', 'reason' => "$name is N/A $context."];
            } elseif ($actual < $perf * $plan) {
                $out[] = ['key' => $key, 'label' => $label, 'status' => 'fail', 'reason' => sprintf('%s %s vs %s planned %s.', $name, fmt_pct($actual), fmt_pct($plan), $context)];
            } else {
                $out[] = ['key' => $key, 'label' => $label, 'status' => 'pass', 'reason' => sprintf('%s %s vs %s planned %s.', $name, fmt_pct($actual), fmt_pct($plan), $context)];
            }
        }

        // Backup readiness
        $shortfall = (float)($x['shortfall'] ?? 0);
        $ready = $x['best_backup_readiness'] ?? null;
        if ($shortfall <= 0) {
            $out[] = ['key' => 'backup', 'label' => 'Backup readiness', 'status' => 'pass', 'reason' => 'No shortfall projected.'];
        } elseif ($ready === null || $ready < (float)$t['readiness_threshold']) {
            $out[] = ['key' => 'backup', 'label' => 'Backup readiness', 'status' => 'fail', 'reason' => sprintf('Shortfall of %s meetings and %s.', number_format($shortfall, 1), $ready === null ? 'no backup campaign exists' : 'the best backup is only ' . fmt_pct($ready, 0) . ' ready')];
        } else {
            $out[] = ['key' => 'backup', 'label' => 'Backup readiness', 'status' => 'pass', 'reason' => sprintf('Shortfall of %s meetings; a backup is %s ready.', number_format($shortfall, 1), fmt_pct($ready, 0))];
        }

        // Data freshness
        if (empty($x['is_live'])) {
            $out[] = ['key' => 'freshness', 'label' => 'Data freshness', 'status' => 'na', 'reason' => 'Not an active campaign.'];
        } else {
            $last = $x['last_data_date'] ?? null;
            $lag = $last ? Dates::businessDaysBetween($last, Dates::addDays($today, -1)) : null;
            if ($last === null || $lag > (int)$t['freshness_days']) {
                $out[] = ['key' => 'freshness', 'label' => 'Data freshness', 'status' => 'fail', 'reason' => $last ? sprintf('Last daily update was %s (%d business days behind).', fmt_date($last), $lag) : 'No daily data has been entered yet.'];
            } else {
                $out[] = ['key' => 'freshness', 'label' => 'Data freshness', 'status' => 'pass', 'reason' => 'Last daily update ' . fmt_date($last) . '.'];
            }
        }
        return $out;
    }

    /** First failing reason (the one that bubbles up). */
    public static function worstReason(array $checks): ?string
    {
        foreach ($checks as $c) {
            if ($c['status'] === 'fail') {
                return $c['label'] . ': ' . $c['reason'];
            }
        }
        return null;
    }

    // ---------------------------------------------------------------- Analysis (DB)

    /**
     * Full analysis of one campaign. Used by campaign detail, expected-vs-actual, alerts and health caching.
     * @param array|null $period workspace period to compute the in-period projection for (defaults to current)
     */
    public static function analyzeCampaign(array $c, ?array $ws = null, ?array $period = null, ?array $backupReadiness = null): array
    {
        $ws ??= Database::find('workspaces', (int)$c['workspace_id']);
        $t = SettingsService::healthThresholds();
        $today = Dates::today($c['timezone'] ?: ($ws['timezone'] ?? null));
        $exclusions = ScheduleService::exclusionsFor((int)$c['id']);
        $sched = ScheduleService::progress($c, $today, $exclusions);
        $period ??= ReportingPeriodService::current($ws, $today);
        $commitment = $period ? ReportingPeriodService::commitment((int)$period['id']) : null;
        $ctype = $commitment['commitment_type'] ?? 'booked';

        $plans = ForecastService::planFor((int)$c['id']);
        $plan = $plans['plan'];
        $rev = $plans['revised'];

        // Actuals: the campaign's whole history (late replies/meetings after the end still count).
        $agg = MetricsService::sumsFor([(int)$c['id']]);
        $meet = MeetingService::counts($ws, [(int)$c['id']], null, null);
        $derived = MetricsService::derive($agg['sums'], $meet);
        $actual = $agg['sums'] + $derived;
        $lastDate = $agg['last_date'];

        // Lead inventory linked to the campaign.
        $lead = Database::one('SELECT COALESCE(SUM(leads_approved),0) AS approved, COALESCE(SUM(leads_started),0) AS started, COALESCE(SUM(leads_uploaded),0) AS uploaded, COALESCE(SUM(leads_enriched),0) AS enriched, COUNT(*) AS n FROM lead_batches WHERE campaign_id = ? AND archived_at IS NULL', [(int)$c['id']]);
        $alloc = Database::value("SELECT COALESCE(SUM(leads_allocated),0) FROM lead_batch_allocations WHERE campaign_id = ?", [(int)$c['id']]);
        $approvedLeads = max((int)$lead['approved'], (int)$alloc);
        $startedLeads = max((int)$lead['started'], (int)($actual['unique_leads_contacted'] ?? 0));
        $availableUnstarted = max(0, $approvedLeads - $startedLeads);
        $dailyStarts = $plan ? ($plan['planned_daily_new_starts'] ?: Num::safeDiv($plan['leads_contacted'] ?? 0, max(1, (int)$sched['total_days']))) : null;
        $runway = ($dailyStarts && $dailyStarts > 0 && ((int)$lead['n'] > 0 || $alloc > 0)) ? $availableUnstarted / $dailyStarts : null;
        $plannedLeads = (float)($plan['planned_unique_leads'] ?? 0);
        $deadlinePassed = $c['lead_prep_deadline'] && $c['lead_prep_deadline'] < $today;
        $leadsRequiredNow = 0.0;
        if ($plannedLeads > 0 && ($deadlinePassed || !$sched['not_started'])) {
            $leadsRequiredNow = $sched['not_started'] ? $plannedLeads : $plannedLeads * min(1, ExpectationService::fraction($sched['completed_days'], $sched['total_days']) + 0.0);
        }

        // Capacity today.
        $allocRows = Database::all("SELECT b.*, a.batch_id, a.daily_slots, a.start_date AS alloc_start, a.end_date AS alloc_end FROM campaign_sending_allocations a JOIN sending_batches b ON b.id = a.batch_id WHERE a.campaign_id = ? AND a.status <> 'released' AND a.is_backup_reservation = 0", [(int)$c['id']]);
        $allocatedToday = 0;
        $usableToday = 0;
        $dailyEffective = 0.0;
        $seenBatches = [];
        $histories = CapacityService::historyFor(array_map(static fn($r) => (int)$r['batch_id'], $allocRows));
        foreach ($allocRows as $r) {
            $a = ['start_date' => $r['alloc_start'], 'end_date' => $r['alloc_end'], 'status' => 'active', 'daily_slots' => $r['daily_slots'], 'is_backup_reservation' => 0];
            if (CapacityService::allocationCovers($a, $today)) {
                $allocatedToday += (int)$r['daily_slots'];
                if (!isset($seenBatches[$r['batch_id']])) {
                    $seenBatches[$r['batch_id']] = true;
                    $usableToday += CapacityService::usableCapacity($r, $today, $histories[(int)$r['batch_id']] ?? []);
                }
            }
        }
        $utilisation = (float)($plan['utilisation'] ?? SettingsService::float('sending.utilisation'));
        $plannedDailyCapacity = ($plan && (int)$plan['sending_days'] > 0) ? (float)$plan['theoretical_capacity'] / max(1, (int)$plan['sending_days']) : 0.0;
        $dailyCapacity = $allocatedToday > 0 ? min($allocatedToday, max($usableToday, 0)) : $plannedDailyCapacity;
        if ($allocatedToday === 0 && $plan && (int)$plan['planned_accounts'] > 0) {
            $dailyCapacity = (float)$plan['planned_accounts'] * (float)$plan['daily_emails_per_account'];
        }
        $dailyEffective = $dailyCapacity * $utilisation;

        // Projections.
        $suff = ProjectionService::sufficiency($derived['reachable_contacted'], $sched['completed_days'], (int)$t['min_sample'], (int)$t['min_days']);
        $booked = (float)($derived['booked'] ?? 0);
        $commonB = [
            'sufficient' => $suff['sufficient'],
            'booked_so_far' => $booked,
            'meetings_due_sample' => (int)($derived['meetings_due'] ?? 0),
            'planned_reachable' => $plan['reachable_leads'] ?? null,
            'reachable_contacted' => $derived['reachable_contacted'] ?? 0,
            'reply_delay' => (int)($plan['reply_delay_days'] ?? SettingsService::int('forecast.reply_delay_days')),
            'booking_delay' => (int)($plan['booking_delay_days'] ?? SettingsService::int('forecast.booking_delay_days')),
            'daily_effective_capacity' => $dailyEffective,
            'avg_touches' => (float)($plan['avg_touches_per_lead'] ?? SettingsService::float('forecast.avg_touches')),
            'lead_bounce' => (float)($plan['lead_bounce_rate'] ?? SettingsService::float('forecast.lead_bounce_rate')),
            'available_unstarted' => ((int)$lead['n'] > 0 || $alloc > 0) ? $availableUnstarted : null,
            'observed_reply_rate' => $derived['reply_rate'],
            'observed_positive_ratio' => $derived['positive_ratio'],
            'observed_booking_rate' => $derived['booking_conversion'],
            'observed_attendance_rate' => $derived['attendance_rate'],
            'observed_qualification_rate' => $derived['qualification_rate'],
            'planned_reply_rate' => $plan['reply_rate'] ?? SettingsService::float('forecast.reply_rate'),
            'planned_positive_ratio' => $plan['positive_ratio'] ?? SettingsService::float('forecast.positive_ratio'),
            'planned_booking_rate' => $plan['booking_rate'] ?? SettingsService::float('forecast.booking_rate'),
            'planned_attendance_rate' => $plan['attendance_rate'] ?? SettingsService::float('forecast.attendance_rate'),
            'planned_qualification_rate' => $plan['qualification_rate'] ?? SettingsService::float('forecast.qualification_rate'),
            'pipeline_positive' => (float)($agg['sums']['positive_awaiting_followup'] ?? 0),
            'commitment_type' => $ctype,
        ];
        $isLive = in_array($c['status'], ['active'], true);
        $remainingForProjection = $isLive || $c['status'] === 'paused' || $sched['not_started'] ? $sched['remaining_days'] : 0;
        $methodA = ProjectionService::methodA($booked, $sched['completed_days'], $sched['total_days'], $suff['sufficient']);
        $methodB = ProjectionService::methodB($commonB + ['remaining_days' => $remainingForProjection]);

        // In-period projection (for the workspace roll-up): remaining days limited to the period end.
        $periodAdditional = null;
        if ($period) {
            $endForPeriod = Dates::min($sched['end_date'], $period['period_end']);
            $remPeriod = ($isLive && $endForPeriod) ? count(ScheduleService::eligibleSendingDays(Dates::max($today, $sched['launch_date']), $endForPeriod, $sched['weekdays'], $exclusions)) : 0;
            $pb = ProjectionService::methodB($commonB + ['remaining_days' => $remPeriod, 'booked_so_far' => 0, 'pipeline_positive' => $isLive ? $commonB['pipeline_positive'] : 0]);
            $periodAdditional = $pb['sufficient'] ? $pb['projected_eligible'] : null;
        }

        $eligibleDelivered = MetricsService::eligible($derived, $ctype);
        $projectedEligible = $methodB['sufficient'] ? $methodB['projected_eligible'] : ($methodA['sufficient'] ? match ($ctype) {
            'attended' => $methodA['projected_booked'] * (float)$commonB['planned_attendance_rate'],
            'qualified' => $methodA['projected_booked'] * (float)$commonB['planned_attendance_rate'] * (float)$commonB['planned_qualification_rate'],
            default => $methodA['projected_booked'],
        } : null);
        // Target: the manual target, else the baseline forecast's eligible meetings.
        $target = ($c['manual_meeting_target'] !== null && (float)$c['manual_meeting_target'] > 0)
            ? (float)$c['manual_meeting_target']
            : ($plan ? (float)$plan['meeting_target'] : null);
        $score = ($projectedEligible !== null && $target) ? Num::safeDiv($projectedEligible, $target) : null;
        if ($sched['not_started'] && !$isLive) {
            $healthKey = 'not_started';
        } else {
            $healthKey = self::label($score, $suff['sufficient'], $t);
        }

        $shortfall = ($target && $projectedEligible !== null) ? max(0, $target - $projectedEligible) : 0;
        $checks = self::subChecks([
            'leads_required_now' => $leadsRequiredNow,
            'leads_approved' => $approvedLeads,
            'runway_days' => $isLive ? $runway : null,
            'remaining_days' => $sched['remaining_days'],
            'is_live' => $isLive,
            'allocated_today' => $allocatedToday,
            'usable_today' => $usableToday,
            'planned_daily_capacity' => $plannedDailyCapacity,
            'planned_launch_date' => $c['planned_launch_date'],
            'actual_launch_date' => $c['actual_launch_date'],
            'status' => $c['status'],
            'today' => $today,
            'sufficient' => $suff['sufficient'],
            'reachable' => $derived['reachable_contacted'] ?? 0,
            'completed_days' => $sched['completed_days'],
            'replies' => $agg['sums']['unique_leads_replied'] ?? 0,
            'positives' => $agg['sums']['positive_replies'] ?? 0,
            'actual_reply_rate' => $derived['reply_rate'],
            'planned_reply_rate' => $plan['reply_rate'] ?? null,
            'actual_positive_ratio' => $derived['positive_ratio'],
            'planned_positive_ratio' => $plan['positive_ratio'] ?? null,
            'actual_booking_rate' => $derived['booking_conversion'],
            'planned_booking_rate' => $plan['booking_rate'] ?? null,
            'shortfall' => $c['type'] === 'backup' ? 0 : $shortfall,
            'best_backup_readiness' => $backupReadiness[(int)$c['workspace_id']] ?? BackupCampaignService::bestReadiness((int)$c['workspace_id']),
            'last_data_date' => $lastDate,
        ], $t);

        // Expected vs actual table.
        $milestones = $plans['plan_forecast'] ? ForecastService::milestones((int)$plans['plan_forecast']['id']) : [];
        $mode = $c['expectation_mode'] !== 'default' ? $c['expectation_mode'] : (string)SettingsService::get('expectation.mode', 'linear');
        $eligibleDates = ScheduleService::eligibleSendingDays($sched['launch_date'], $sched['end_date'], $sched['weekdays'], $exclusions);
        $actualForTable = $actual;
        if (($actualForTable['sequences_started'] ?? null) === null) {
            $n = (int)Database::value('SELECT COUNT(*) FROM campaign_sequences WHERE campaign_id = ? AND actual_start_date IS NOT NULL', [(int)$c['id']]);
            $actualForTable['sequences_started'] = $n > 0 ? $n : null;
        }
        foreach (['contacts_sourced' => 'contacts_sourced', 'leads_enriched' => 'leads_enriched', 'leads_uploaded' => 'leads_uploaded'] as $k => $col) {
            if (($actualForTable[$k] ?? null) === null && (int)$lead['n'] > 0) {
                $actualForTable[$k] = (int)Database::value("SELECT COALESCE(SUM($col),0) FROM lead_batches WHERE campaign_id = ?", [(int)$c['id']]);
            }
        }
        $table = ExpectationService::table([
            'plan' => $plan, 'revised' => $rev, 'actual' => $actualForTable,
            'completed' => $sched['completed_days'], 'total' => $sched['total_days'],
            'mode' => $mode, 'reply_delay' => $commonB['reply_delay'], 'booking_delay' => $commonB['booking_delay'],
            'milestones' => $milestones, 'eligible_dates' => $eligibleDates, 'as_of' => Dates::addDays($today, -1),
            'projection' => $methodB['sufficient'] ? ['booked' => $methodB['projected_booked'], 'attended' => $methodB['projected_attended'], 'qualified' => $methodB['projected_qualified']] : [],
        ]);

        return [
            'campaign' => $c,
            'today' => $today,
            'schedule' => $sched,
            'plans' => $plans,
            'plan' => $plan,
            'actual' => $actual,
            'reported' => $agg['reported'],
            'rows' => $agg['rows'],
            'last_data_date' => $lastDate,
            'meetings' => $meet,
            'commitment_type' => $ctype,
            'sufficiency' => $suff,
            'method_a' => $methodA,
            'method_b' => $methodB,
            'projected_eligible' => $projectedEligible,
            'period_additional_eligible' => $periodAdditional,
            'eligible_delivered' => $eligibleDelivered,
            'target' => $target,
            'score' => $score,
            'health' => $healthKey,
            'checks' => $checks,
            'worst_reason' => self::worstReason($checks),
            'shortfall' => $shortfall,
            'table' => $table,
            'mode' => $mode,
            'lead' => ['approved' => $approvedLeads, 'started' => $startedLeads, 'available_unstarted' => $availableUnstarted, 'runway_days' => $runway, 'planned' => $plannedLeads],
            'capacity' => ['allocated_today' => $allocatedToday, 'usable_today' => $usableToday, 'daily_effective' => $dailyEffective, 'planned_daily' => $plannedDailyCapacity],
        ];
    }

    /** Recalculates and caches health on the campaign row. */
    public static function recalcCampaign(int $campaignId): ?array
    {
        $c = Database::find('campaigns', $campaignId);
        if (!$c) {
            return null;
        }
        $a = self::analyzeCampaign($c);
        Database::run('UPDATE campaigns SET health_status = ?, health_score = ?, health_reason = ?, projected_meetings = ?, health_calculated_at = UTC_TIMESTAMP() WHERE id = ?', [
            $a['health'], $a['score'], $a['worst_reason'] ? mb_substr($a['worst_reason'], 0, 500) : null, $a['projected_eligible'], $campaignId,
        ]);
        return $a;
    }

    /**
     * Workspace roll-up for its current (or given) period.
     * Projected = eligible delivered in the period (all campaigns) + Σ in-period additional from ACTIVE campaigns.
     * Backup campaigns count only once activated (status active).
     */
    public static function analyzeWorkspace(array $ws, ?array $period = null): array
    {
        $t = SettingsService::healthThresholds();
        $today = Dates::today($ws['timezone'] ?? null);
        $period ??= ReportingPeriodService::current($ws, $today);
        $commitment = $period ? ReportingPeriodService::commitment((int)$period['id']) : null;
        $ctype = $commitment['commitment_type'] ?? 'booked';
        $campaigns = Database::all("SELECT * FROM campaigns WHERE workspace_id = ? AND archived_at IS NULL AND status NOT IN ('cancelled','archived')", [(int)$ws['id']]);
        $allIds = array_map(static fn($c) => (int)$c['id'], Database::all('SELECT id FROM campaigns WHERE workspace_id = ?', [(int)$ws['id']]));
        $meet = $period ? MeetingService::counts($ws, $allIds, $period['period_start'], $period['period_end'], (int)$period['id']) : [];
        $delivered = $period ? (MeetingService::eligible($meet, $ctype) ?? 0.0) : 0.0;
        $sums = $period ? MetricsService::sumsFor($allIds, $period['period_start'], $period['period_end']) : ['sums' => [], 'last_date' => null];
        $derived = MetricsService::derive($sums['sums'], $meet ?: null);

        $readiness = [(int)$ws['id'] => BackupCampaignService::bestReadiness((int)$ws['id'])];
        $additional = 0.0;
        $anySufficient = false;
        $activeCount = 0;
        $analyses = [];
        $worst = null;
        $worstRank = 99;
        foreach ($campaigns as $c) {
            if ($c['status'] !== 'active') {
                continue;
            }
            $activeCount++;
            $a = self::analyzeCampaign($c, $ws, $period, $readiness);
            $analyses[(int)$c['id']] = $a;
            if ($a['sufficiency']['sufficient']) {
                $anySufficient = true;
                $additional += (float)($a['period_additional_eligible'] ?? 0);
            }
            $rank = self::SORT_ORDER[$a['health']] ?? 9;
            if ($a['worst_reason'] && $rank < $worstRank) {
                $worstRank = $rank;
                $worst = $c['name'] . ' — ' . $a['worst_reason'];
            }
        }
        $commit = $commitment ? (float)$commitment['meeting_commitment'] : null;
        $projected = $anySufficient ? $delivered + $additional : null;
        $score = ($commit && $projected !== null) ? Num::safeDiv($projected, $commit) : null;
        $health = ($commit === null || $commit <= 0) ? 'insufficient_data' : self::label($score, $anySufficient, $t);
        if ($commit && $delivered >= $commit) {
            $health = 'on_track';
            $score = Num::safeDiv($delivered, $commit);
        }
        $shortfall = ($commit && $projected !== null) ? max(0.0, $commit - $projected) : null;

        $periodDays = $period ? Dates::diffDays($today, $period['period_end']) : null;
        $elapsedShare = null;
        if ($period) {
            $totalDays = ScheduleService::countEligible($period['period_start'], $period['period_end'], Dates::parseWeekdays($ws['default_sending_weekdays']));
            $doneDays = ScheduleService::countEligible($period['period_start'], Dates::min(Dates::addDays($today, -1), $period['period_end']), Dates::parseWeekdays($ws['default_sending_weekdays']));
            $elapsedShare = $totalDays > 0 ? $doneDays / $totalDays : null;
        }

        return [
            'workspace' => $ws,
            'period' => $period,
            'commitment' => $commitment,
            'commitment_type' => $ctype,
            'commitment_value' => $commit,
            'delivered' => $delivered,
            'meetings' => $meet,
            'sums' => $sums['sums'],
            'derived' => $derived,
            'last_data_date' => $sums['last_date'] ?? null,
            'projected' => $projected,
            'score' => $score,
            'health' => $health,
            'shortfall' => $shortfall,
            'expected_by_today' => ($commit && $elapsedShare !== null) ? $commit * $elapsedShare : null,
            'elapsed_share' => $elapsedShare,
            'days_remaining' => $periodDays !== null ? max(0, $periodDays) : null,
            'active_campaigns' => $activeCount,
            'campaign_analyses' => $analyses,
            'worst_reason' => $worst,
            'backup_readiness' => $readiness[(int)$ws['id']],
            'sufficient' => $anySufficient,
        ];
    }

    public static function recalcWorkspace(int $workspaceId): ?array
    {
        $ws = Database::find('workspaces', $workspaceId);
        if (!$ws) {
            return null;
        }
        $a = self::analyzeWorkspace($ws);
        foreach ($a['campaign_analyses'] as $cid => $ca) {
            Database::run('UPDATE campaigns SET health_status = ?, health_score = ?, health_reason = ?, projected_meetings = ?, health_calculated_at = UTC_TIMESTAMP() WHERE id = ?', [
                $ca['health'], $ca['score'], $ca['worst_reason'] ? mb_substr($ca['worst_reason'], 0, 500) : null, $ca['projected_eligible'], $cid,
            ]);
        }
        Database::run('UPDATE workspaces SET health_status = ?, health_score = ?, health_reason = ?, projected_meetings = ?, last_data_at = ?, health_calculated_at = UTC_TIMESTAMP() WHERE id = ?', [
            $a['health'], $a['score'], $a['worst_reason'] ? mb_substr($a['worst_reason'], 0, 500) : null, $a['projected'], $a['last_data_date'], $workspaceId,
        ]);
        return $a;
    }

    /** Recalculates stale workspace caches (older than N minutes), capped per request. */
    public static function refreshStale(?array $workspaceIds = null, int $limit = 40): int
    {
        $mins = (int)\App\Core\Config::get('app.health_cache_minutes', 15);
        $where = "archived_at IS NULL AND (health_calculated_at IS NULL OR health_calculated_at < (UTC_TIMESTAMP() - INTERVAL $mins MINUTE))";
        $params = [];
        if ($workspaceIds !== null) {
            $where .= ' AND id IN ' . Database::in($workspaceIds);
            $params = $workspaceIds;
        }
        $ids = Database::column("SELECT id FROM workspaces WHERE $where ORDER BY health_calculated_at IS NULL DESC, health_calculated_at ASC LIMIT " . (int)$limit, $params);
        foreach ($ids as $id) {
            self::recalcWorkspace((int)$id);
        }
        return count($ids);
    }

    /** Recalculates the workspace (active campaigns) and every other non-archived campaign cache. Returns the analysis. */
    public static function touch(int $workspaceId): ?array
    {
        try {
            $a = self::recalcWorkspace($workspaceId);
            foreach (Database::column("SELECT id FROM campaigns WHERE workspace_id = ? AND status <> 'active' AND archived_at IS NULL", [$workspaceId]) as $cid) {
                self::recalcCampaign((int)$cid);
            }
            return $a;
        } catch (\Throwable $e) {
            \App\Core\Logger::exception($e);
            return null;
        }
    }
}
