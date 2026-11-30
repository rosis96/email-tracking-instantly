<?php
declare(strict_types=1);

namespace App\Services;

use App\Helpers\Num;

/**
 * Forward forecast (section 9.3). calculate() is pure.
 */
final class ForecastService
{
    public const SCENARIOS = ['conservative', 'realistic', 'optimistic'];

    public const INPUT_FIELDS = [
        'target_companies', 'planned_unique_leads', 'planned_accounts', 'daily_emails_per_account', 'sending_days',
        'sequences_count', 'steps_per_sequence', 'avg_touches_per_lead', 'planned_daily_new_starts', 'planned_daily_followups',
        'utilisation', 'lead_bounce_rate', 'email_bounce_rate', 'reply_rate', 'positive_ratio', 'booking_rate',
        'attendance_rate', 'qualification_rate', 'manual_meeting_target', 'reply_delay_days', 'booking_delay_days',
    ];

    public const RATE_FIELDS = ['utilisation', 'lead_bounce_rate', 'email_bounce_rate', 'reply_rate', 'positive_ratio', 'booking_rate', 'attendance_rate', 'qualification_rate'];

    public const OUTPUT_FIELDS = [
        'theoretical_capacity', 'effective_capacity', 'email_demand', 'emails_sent', 'leads_contacted', 'reachable_leads',
        'replies', 'positive_replies', 'meetings_booked', 'meetings_attended', 'meetings_qualified', 'eligible_meetings',
    ];

    /** Scenario multipliers applied to the planning defaults when a new forecast is created. */
    public const SCENARIO_FACTORS = [
        'conservative' => ['reply_rate' => 0.75, 'positive_ratio' => 0.85, 'booking_rate' => 0.85],
        'realistic' => ['reply_rate' => 1.0, 'positive_ratio' => 1.0, 'booking_rate' => 1.0],
        'optimistic' => ['reply_rate' => 1.25, 'positive_ratio' => 1.1, 'booking_rate' => 1.1],
    ];

    /**
     * @param array $in inputs (see INPUT_FIELDS) plus optional:
     *   'allocated_daily_capacity_by_date' => [date => slots] (overrides accounts × emails when non-empty)
     *   'commitment_type' => booked|attended|qualified
     */
    public static function calculate(array $in): array
    {
        $f = static fn(string $k, float $d = 0.0): float => isset($in[$k]) && is_numeric($in[$k]) ? (float)$in[$k] : $d;

        $leads = max(0.0, $f('planned_unique_leads'));
        $touches = $f('avg_touches_per_lead', 1.0);
        $utilisation = $f('utilisation', 1.0);
        $byDate = $in['allocated_daily_capacity_by_date'] ?? [];
        $usedAllocations = is_array($byDate) && array_sum($byDate) > 0;

        $theoretical = $usedAllocations
            ? (float)array_sum($byDate)
            : $f('planned_accounts') * $f('daily_emails_per_account') * $f('sending_days');
        $effective = $theoretical * $utilisation;
        $demand = $leads * $touches;
        $sent = min($effective, $demand);
        $contacted = min($leads, Num::safeDiv($sent, $touches) ?? 0.0);
        $reachable = $contacted * (1 - $f('lead_bounce_rate'));
        $replies = $reachable * $f('reply_rate');
        $positive = $replies * $f('positive_ratio');
        $booked = $positive * $f('booking_rate');
        $attended = $booked * $f('attendance_rate');
        $qualified = $attended * $f('qualification_rate');

        $type = $in['commitment_type'] ?? 'booked';
        $eligible = match ($type) {
            'attended' => $attended,
            'qualified' => $qualified,
            default => $booked,
        };
        $manual = isset($in['manual_meeting_target']) && is_numeric($in['manual_meeting_target']) && (float)$in['manual_meeting_target'] > 0
            ? (float)$in['manual_meeting_target'] : null;
        $sendingDays = $usedAllocations ? count(array_filter($byDate, static fn($v) => $v > 0)) : (int)$f('sending_days');

        return [
            'theoretical_capacity' => $theoretical,
            'effective_capacity' => $effective,
            'email_demand' => $demand,
            'emails_sent' => $sent,
            'emails_bounced' => $sent * $f('email_bounce_rate'),
            'leads_contacted' => $contacted,
            'reachable_leads' => $reachable,
            'replies' => $replies,
            'positive_replies' => $positive,
            'meetings_booked' => $booked,
            'meetings_attended' => $attended,
            'meetings_qualified' => $qualified,
            'eligible_meetings' => $eligible,
            'commitment_type' => $type,
            'meeting_target' => $manual ?? $eligible,
            'capacity_limited' => $effective < $demand,
            'used_allocations' => $usedAllocations,
            'daily_new_starts_needed' => Num::safeDiv($contacted, $sendingDays),
            'daily_emails_needed' => Num::safeDiv($sent, $sendingDays),
            'capacity_shortfall_emails' => max(0.0, $demand - $effective),
        ];
    }

    /** Field-level validation of forecast inputs. Returns [field => message]. */
    public static function validate(array $in): array
    {
        $errors = [];
        foreach (['planned_unique_leads', 'planned_accounts', 'daily_emails_per_account', 'sending_days', 'sequences_count', 'steps_per_sequence', 'reply_delay_days', 'booking_delay_days'] as $k) {
            if (isset($in[$k]) && $in[$k] !== null && (!is_numeric($in[$k]) || (float)$in[$k] < 0 || floor((float)$in[$k]) != (float)$in[$k])) {
                $errors[$k] = 'Must be a whole number ≥ 0.';
            }
        }
        foreach (self::RATE_FIELDS as $k) {
            if (!isset($in[$k]) || !is_numeric($in[$k]) || (float)$in[$k] < 0 || (float)$in[$k] > 1) {
                $errors[$k] = 'Must be between 0% and 100%.';
            }
        }
        foreach (['lead_bounce_rate', 'email_bounce_rate'] as $k) {
            if (!isset($errors[$k]) && (float)$in[$k] >= 1) {
                $errors[$k] = 'Bounce rate must be below 100%.';
            }
        }
        if (!isset($in['avg_touches_per_lead']) || !is_numeric($in['avg_touches_per_lead']) || (float)$in['avg_touches_per_lead'] <= 0) {
            $errors['avg_touches_per_lead'] = 'Average touches must be greater than 0.';
        }
        return $errors;
    }

    /** Default inputs for a scenario from Settings planning defaults. */
    public static function defaultInputs(string $scenario, array $defaults, array $base = []): array
    {
        $in = array_merge([
            'target_companies' => null,
            'planned_unique_leads' => 0,
            'planned_accounts' => 0,
            'sending_days' => 0,
            'sequences_count' => 1,
            'steps_per_sequence' => (int)round($defaults['avg_touches_per_lead'] ?? 3),
            'planned_daily_new_starts' => null,
            'planned_daily_followups' => null,
            'manual_meeting_target' => null,
        ], $defaults, $base);
        foreach (self::SCENARIO_FACTORS[$scenario] ?? [] as $k => $factor) {
            $in[$k] = min(1.0, round((float)$in[$k] * $factor, 4));
        }
        return $in;
    }

    // ---------------------------------------------------------------- DB: versions and approval

    public static function versions(int $campaignId): array
    {
        return \App\Core\Database::all(
            'SELECT f.*, ua.name AS approved_by_name, uc.name AS created_by_name FROM campaign_forecasts f
             LEFT JOIN users ua ON ua.id = f.approved_by LEFT JOIN users uc ON uc.id = f.created_by
             WHERE f.campaign_id = ? ORDER BY f.version DESC',
            [$campaignId]
        );
    }

    public static function scenarios(int $forecastId): array
    {
        $out = [];
        foreach (\App\Core\Database::all('SELECT * FROM campaign_forecast_scenarios WHERE forecast_id = ?', [$forecastId]) as $r) {
            $out[$r['scenario']] = self::normaliseRow($r);
        }
        return $out;
    }

    private static function normaliseRow(array $r): array
    {
        foreach ($r as $k => $v) {
            if (is_string($v) && is_numeric($v) && !in_array($k, ['scenario'], true)) {
                $r[$k] = str_contains($v, '.') ? (float)$v : (int)$v;
            }
        }
        return $r;
    }

    public static function milestones(int $forecastId): array
    {
        return \App\Core\Database::all('SELECT * FROM campaign_forecast_milestones WHERE forecast_id = ? ORDER BY week_number', [$forecastId]);
    }

    /** Baseline scenario row for a forecast (inputs + outputs) or null. */
    public static function baselineRow(?array $forecast): ?array
    {
        if (!$forecast) {
            return null;
        }
        $s = self::scenarios((int)$forecast['id']);
        $row = $s[$forecast['baseline_scenario']] ?? ($s['realistic'] ?? null);
        if ($row) {
            $row['forecast_id'] = (int)$forecast['id'];
            $row['version'] = (int)$forecast['version'];
            $row['forecast_status'] = $forecast['status'];
            $row['meeting_target'] = ($row['manual_meeting_target'] ?? null) ?: $row['eligible_meetings'];
        }
        return $row;
    }

    /**
     * Plans used for expectations: original approved (v1), latest approved, and the working copy.
     * Expected values come from the original approved forecast; the revised one is the second column.
     */
    public static function planFor(int $campaignId): array
    {
        $versions = self::versions($campaignId);
        $original = null;
        $latestApproved = null;
        $working = $versions[0] ?? null;
        foreach ($versions as $v) {
            if ((int)$v['is_original'] === 1) {
                $original = $v;
            }
            if ($latestApproved === null && $v['status'] === 'approved') {
                $latestApproved = $v;
            }
        }
        if ($latestApproved === null && $original !== null) {
            $latestApproved = $original;
        }
        $planForecast = $original ?? $latestApproved ?? $working;
        return [
            'original' => $original,
            'latest_approved' => $latestApproved,
            'working' => $working,
            'plan' => self::baselineRow($planForecast),
            'revised' => ($latestApproved && $original && (int)$latestApproved['id'] !== (int)$original['id']) ? self::baselineRow($latestApproved) : null,
            'approved' => $original !== null || $latestApproved !== null,
            'plan_forecast' => $planForecast,
        ];
    }

    /** Planning inputs pre-filled from campaign + settings. */
    public static function defaultsForCampaign(array $campaign): array
    {
        $weekdays = \App\Helpers\Dates::parseWeekdays($campaign['sending_weekdays'] ?? null);
        $exclusions = ScheduleService::exclusionsFor((int)$campaign['id']);
        $launch = $campaign['actual_launch_date'] ?: $campaign['planned_launch_date'];
        $days = ScheduleService::countEligible($launch, $campaign['planned_end_date'], $weekdays, $exclusions);
        $defaults = SettingsService::planningDefaults();
        return ['sending_days' => $days, 'manual_meeting_target' => $campaign['manual_meeting_target'] ?? null] + $defaults;
    }

    public static function commitmentTypeFor(int $workspaceId): string
    {
        $ws = \App\Core\Database::find('workspaces', $workspaceId);
        if (!$ws) {
            return 'booked';
        }
        $period = ReportingPeriodService::current($ws);
        $t = $period ? ReportingPeriodService::commitment((int)$period['id']) : null;
        return $t['commitment_type'] ?? 'booked';
    }

    /** Creates version 1 (defaults) or version N+1 copied from the latest. Returns forecast id. */
    public static function createVersion(array $campaign, array $user, ?string $reason = null, ?array $scenarioInputs = null): int
    {
        return \App\Core\Database::transaction(function () use ($campaign, $user, $reason, $scenarioInputs) {
            $cid = (int)$campaign['id'];
            $latest = \App\Core\Database::one('SELECT * FROM campaign_forecasts WHERE campaign_id = ? ORDER BY version DESC LIMIT 1 FOR UPDATE', [$cid]);
            $version = $latest ? (int)$latest['version'] + 1 : 1;
            $fid = \App\Core\Database::insert('campaign_forecasts', [
                'campaign_id' => $cid,
                'version' => $version,
                'status' => 'draft',
                'baseline_scenario' => $latest['baseline_scenario'] ?? 'realistic',
                'commitment_type' => self::commitmentTypeFor((int)$campaign['workspace_id']),
                'is_original' => 0,
                'change_reason' => $reason,
                'is_demo' => (int)($campaign['is_demo'] ?? 0),
                'created_by' => $user['id'],
            ]);
            $prev = $latest ? self::scenarios((int)$latest['id']) : [];
            $base = self::defaultsForCampaign($campaign);
            foreach (self::SCENARIOS as $sc) {
                $inputs = $scenarioInputs[$sc] ?? (isset($prev[$sc]) ? array_intersect_key($prev[$sc], array_flip(self::INPUT_FIELDS)) : self::defaultInputs($sc, $base));
                self::writeScenario($fid, $sc, $inputs, $campaign);
            }
            if ($latest) {
                foreach (self::milestones((int)$latest['id']) as $m) {
                    \App\Core\Database::insert('campaign_forecast_milestones', [
                        'forecast_id' => $fid, 'week_number' => $m['week_number'], 'week_start' => $m['week_start'],
                        'expected_emails' => $m['expected_emails'], 'expected_replies' => $m['expected_replies'],
                        'expected_positive' => $m['expected_positive'], 'expected_meetings' => $m['expected_meetings'],
                    ]);
                }
            } else {
                self::regenerateMilestones($fid, $campaign);
            }
            AuditLogService::log($version === 1 ? 'forecast.create' : 'forecast.new_version', 'campaign_forecast', $fid, null, ['campaign_id' => $cid, 'version' => $version], $reason, (int)$campaign['workspace_id']);
            return $fid;
        });
    }

    /** Recalculates and stores one scenario (inputs + outputs). */
    public static function writeScenario(int $forecastId, string $scenario, array $inputs, array $campaign): array
    {
        $forecast = \App\Core\Database::find('campaign_forecasts', $forecastId);
        $calcIn = $inputs + ['commitment_type' => $forecast['commitment_type'] ?? 'booked'];
        // Use planned allocations when they exist.
        $weekdays = \App\Helpers\Dates::parseWeekdays($campaign['sending_weekdays'] ?? null);
        $launch = $campaign['actual_launch_date'] ?: $campaign['planned_launch_date'];
        $dates = ScheduleService::eligibleSendingDays($launch, $campaign['planned_end_date'], $weekdays, ScheduleService::exclusionsFor((int)$campaign['id']));
        $byDate = CapacityService::campaignAllocatedByDate((int)$campaign['id'], $dates);
        if ($byDate && array_sum($byDate) > 0) {
            $calcIn['allocated_daily_capacity_by_date'] = $byDate;
        }
        $out = self::calculate($calcIn);
        $row = ['forecast_id' => $forecastId, 'scenario' => $scenario];
        foreach (self::INPUT_FIELDS as $k) {
            $row[$k] = $inputs[$k] ?? null;
        }
        foreach (['planned_unique_leads', 'planned_accounts', 'daily_emails_per_account', 'sending_days', 'sequences_count', 'steps_per_sequence', 'reply_delay_days', 'booking_delay_days'] as $k) {
            $row[$k] = (int)($row[$k] ?? 0);
        }
        foreach (self::OUTPUT_FIELDS as $k) {
            $row[$k] = round((float)$out[$k], 4);
        }
        $row['capacity_limited'] = $out['capacity_limited'] ? 1 : 0;
        $row['used_allocations'] = $out['used_allocations'] ? 1 : 0;
        $row['outputs_snapshot'] = json_encode($out);
        $exists = \App\Core\Database::value('SELECT id FROM campaign_forecast_scenarios WHERE forecast_id = ? AND scenario = ?', [$forecastId, $scenario]);
        if ($exists) {
            unset($row['forecast_id'], $row['scenario']);
            \App\Core\Database::update('campaign_forecast_scenarios', $row, ['id' => (int)$exists]);
        } else {
            \App\Core\Database::insert('campaign_forecast_scenarios', $row);
        }
        return $out;
    }

    public static function regenerateMilestones(int $forecastId, array $campaign): void
    {
        $f = \App\Core\Database::find('campaign_forecasts', $forecastId);
        $row = self::baselineRow($f);
        \App\Core\Database::run('DELETE FROM campaign_forecast_milestones WHERE forecast_id = ?', [$forecastId]);
        if (!$row) {
            return;
        }
        $weekdays = \App\Helpers\Dates::parseWeekdays($campaign['sending_weekdays'] ?? null);
        $launch = $campaign['actual_launch_date'] ?: $campaign['planned_launch_date'];
        $dates = ScheduleService::eligibleSendingDays($launch, $campaign['planned_end_date'], $weekdays, ScheduleService::exclusionsFor((int)$campaign['id']));
        foreach (MilestoneService::generate($row, $dates, (int)$row['reply_delay_days'], (int)$row['booking_delay_days']) as $m) {
            \App\Core\Database::insert('campaign_forecast_milestones', ['forecast_id' => $forecastId] + $m);
        }
    }

    /** True when the forecast may still be edited in place. Approved/superseded versions are frozen. */
    public static function isEditable(array $forecast): bool
    {
        return in_array($forecast['status'], ['draft', 'submitted'], true);
    }

    /**
     * Saves scenario inputs. Editing a frozen version creates N+1 as a draft (copied) and saves there.
     * Returns the id of the forecast that was written.
     */
    public static function saveInputs(array $campaign, int $forecastId, array $scenarioInputs, string $baseline, array $user, ?string $reason = null, ?array $milestones = null): int
    {
        return \App\Core\Database::transaction(function () use ($campaign, $forecastId, $scenarioInputs, $baseline, $user, $reason, $milestones) {
            $f = \App\Core\Database::one('SELECT * FROM campaign_forecasts WHERE id = ? FOR UPDATE', [$forecastId]);
            if (!$f || (int)$f['campaign_id'] !== (int)$campaign['id']) {
                throw new \App\Core\HttpException(404);
            }
            $errors = [];
            foreach ($scenarioInputs as $sc => $in) {
                foreach (self::validate($in) as $field => $msg) {
                    $errors["$sc.$field"] = $msg;
                }
            }
            if ($errors) {
                throw new \App\Core\ValidationException($errors);
            }
            if (!self::isEditable($f)) {
                $draft = \App\Core\Database::one("SELECT * FROM campaign_forecasts WHERE campaign_id = ? AND version > ? AND status IN ('draft','submitted') ORDER BY version DESC LIMIT 1", [(int)$campaign['id'], (int)$f['version']]);
                $forecastId = $draft ? (int)$draft['id'] : self::createVersion($campaign, $user, $reason ?: 'Edited after approval');
                $f = \App\Core\Database::find('campaign_forecasts', $forecastId);
            }
            $old = self::scenarios($forecastId);
            if (!in_array($baseline, self::SCENARIOS, true)) {
                $baseline = 'realistic';
            }
            // Only admins may pick a non-realistic baseline.
            if ($baseline !== $f['baseline_scenario'] && !PermissionService::can($user, 'forecast.approve', (int)$campaign['workspace_id'])) {
                $baseline = $f['baseline_scenario'];
            }
            \App\Core\Database::update('campaign_forecasts', ['baseline_scenario' => $baseline, 'updated_by' => $user['id'], 'change_reason' => $reason ?? $f['change_reason']], ['id' => $forecastId]);
            foreach ($scenarioInputs as $sc => $in) {
                if (in_array($sc, self::SCENARIOS, true)) {
                    self::writeScenario($forecastId, $sc, $in, $campaign);
                }
            }
            if ($milestones !== null && $milestones !== []) {
                \App\Core\Database::run('DELETE FROM campaign_forecast_milestones WHERE forecast_id = ?', [$forecastId]);
                foreach (array_values($milestones) as $i => $m) {
                    \App\Core\Database::insert('campaign_forecast_milestones', [
                        'forecast_id' => $forecastId, 'week_number' => $i + 1, 'week_start' => $m['week_start'],
                        'expected_emails' => max(0, (float)$m['expected_emails']), 'expected_replies' => max(0, (float)$m['expected_replies']),
                        'expected_positive' => max(0, (float)$m['expected_positive']), 'expected_meetings' => max(0, (float)$m['expected_meetings']),
                    ]);
                }
            } else {
                self::regenerateMilestones($forecastId, $campaign);
            }
            $new = self::scenarios($forecastId);
            AuditLogService::log('forecast.edit', 'campaign_forecast', $forecastId,
                array_map(static fn($r) => array_intersect_key($r, array_flip(self::INPUT_FIELDS)), $old),
                array_map(static fn($r) => array_intersect_key($r, array_flip(self::INPUT_FIELDS)), $new),
                $reason, (int)$campaign['workspace_id']);
            return $forecastId;
        });
    }

    public static function submit(array $campaign, int $forecastId, array $user): void
    {
        \App\Core\Database::transaction(function () use ($campaign, $forecastId, $user) {
            $f = \App\Core\Database::one('SELECT * FROM campaign_forecasts WHERE id = ? FOR UPDATE', [$forecastId]);
            if (!$f || $f['status'] !== 'draft') {
                throw \App\Core\ValidationException::one('status', 'Only a draft can be submitted for approval.');
            }
            \App\Core\Database::update('campaign_forecasts', ['status' => 'submitted', 'submitted_by' => $user['id'], 'submitted_at' => \App\Core\Database::now()], ['id' => $forecastId]);
            AuditLogService::log('forecast.submit', 'campaign_forecast', $forecastId, ['status' => 'draft'], ['status' => 'submitted'], null, (int)$campaign['workspace_id']);
            if (!SettingsService::bool('workflow.forecast_approval_required')) {
                self::approve($campaign, $forecastId, $user, true);
            }
        });
    }

    /** Freezes a version. Version 1, once approved, is the original forever. */
    public static function approve(array $campaign, int $forecastId, array $user, bool $auto = false): void
    {
        if (!$auto) {
            PermissionService::authorize($user, 'forecast.approve', (int)$campaign['workspace_id']);
        }
        \App\Core\Database::transaction(function () use ($campaign, $forecastId, $user, $auto) {
            $f = \App\Core\Database::one('SELECT * FROM campaign_forecasts WHERE id = ? FOR UPDATE', [$forecastId]);
            if (!$f || !in_array($f['status'], ['draft', 'submitted'], true)) {
                throw \App\Core\ValidationException::one('status', 'This version is already approved or superseded.');
            }
            $hasOriginal = (int)\App\Core\Database::value('SELECT COUNT(*) FROM campaign_forecasts WHERE campaign_id = ? AND is_original = 1', [(int)$campaign['id']]) > 0;
            // Re-snapshot outputs at approval time.
            foreach (self::scenarios($forecastId) as $sc => $row) {
                self::writeScenario($forecastId, $sc, array_intersect_key($row, array_flip(self::INPUT_FIELDS)), $campaign);
            }
            \App\Core\Database::run("UPDATE campaign_forecasts SET status = 'superseded' WHERE campaign_id = ? AND status = 'approved' AND id <> ?", [(int)$campaign['id'], $forecastId]);
            \App\Core\Database::update('campaign_forecasts', [
                'status' => 'approved',
                'approved_by' => $user['id'],
                'approved_at' => \App\Core\Database::now(),
                'is_original' => $hasOriginal ? 0 : 1,
            ], ['id' => $forecastId]);
            AuditLogService::log('forecast.approve', 'campaign_forecast', $forecastId, ['status' => $f['status']], ['status' => 'approved', 'is_original' => $hasOriginal ? 0 : 1], $auto ? 'Approval not required (Settings)' : null, (int)$campaign['workspace_id']);
        });
    }
}
