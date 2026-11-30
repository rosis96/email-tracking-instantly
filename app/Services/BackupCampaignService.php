<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\HttpException;
use App\Core\ValidationException;
use App\Helpers\Dates;
use App\Helpers\Num;

/**
 * Backup / contingency campaigns (section 9.11).
 * Nothing is ever launched externally: a person launches in Instantly and confirms here.
 */
final class BackupCampaignService
{
    public const CHECKLIST = [
        'segment_finalized' => 'Segment finalised',
        'leads_sourced' => 'Leads sourced',
        'leads_verified' => 'Leads verified',
        'leads_enriched' => 'Leads enriched',
        'copy_prepared' => 'Copy prepared',
        'copy_reviewed' => 'Copy reviewed',
        'leads_ready_for_upload' => 'Leads ready for upload',
        'infrastructure_available' => 'Infrastructure available',
        'forecast_completed' => 'Forecast completed',
        'campaign_approved' => 'Campaign approved',
    ];

    public const PREP_STATUSES = ['planned', 'sourcing', 'verification', 'enrichment', 'copy_preparation', 'awaiting_infrastructure', 'ready_to_launch'];

    /** Pure: readiness = done items ÷ 10. @param array<string,bool|int> $checklist */
    public static function readiness(array $checklist): float
    {
        $done = 0;
        foreach (array_keys(self::CHECKLIST) as $k) {
            if (!empty($checklist[$k])) {
                $done++;
            }
        }
        return $done / count(self::CHECKLIST);
    }

    /** Pure. */
    public static function shortfall(?float $commitment, ?float $projected): float
    {
        if ($commitment === null) {
            return 0.0;
        }
        return max(0.0, $commitment - (float)($projected ?? 0));
    }

    /** Pure: meetings a backup can deliver within the remaining days (after the reply + booking delay). */
    public static function expectedMeetingsWithin(int $remainingDays, float $dailyVolume, float $touches, float $bounce, float $reply, float $positive, float $booking, int $replyDelay, int $bookingDelay, float $utilisation = 1.0): float
    {
        $days = max(0, $remainingDays - $replyDelay - $bookingDelay);
        if ($days === 0 || $touches <= 0) {
            return 0.0;
        }
        $reachable = $days * $dailyVolume * $utilisation / $touches * (1 - $bounce);
        return $reachable * $reply * $positive * $booking;
    }

    /**
     * Pure: evaluates the activation criteria. Each criterion: key, label, pass, detail.
     * @return array{recommended: bool, criteria: array}
     */
    public static function evaluate(array $c): array
    {
        $commit = (float)($c['commitment'] ?? 0);
        $projected = $c['projected'] ?? null;
        $shortfall = self::shortfall($commit ?: null, $projected === null ? null : (float)$projected);
        $thresholdPct = (float)($c['threshold_pct'] ?? 0.15);
        $neededDays = (int)($c['reply_delay'] ?? 0) + (int)($c['booking_delay'] ?? 0) + 5;
        $crit = [
            ['key' => 'primary_data', 'label' => 'A primary campaign has sufficient data', 'pass' => !empty($c['primary_sufficient']),
                'detail' => !empty($c['primary_sufficient']) ? 'Yes' : 'No primary campaign has reached the minimum sample yet.'],
            ['key' => 'below_commitment', 'label' => 'Workspace projected below its commitment', 'pass' => $projected !== null && $commit > 0 && (float)$projected < $commit,
                'detail' => $projected === null ? 'No projection yet.' : sprintf('Projected %s vs commitment %s.', number_format((float)$projected, 1), number_format($commit))],
            ['key' => 'shortfall_threshold', 'label' => sprintf('Shortfall ≥ %s of commitment', fmt_pct($thresholdPct, 0)), 'pass' => $commit > 0 && $shortfall >= $thresholdPct * $commit,
                'detail' => sprintf('Shortfall %s vs threshold %s.', number_format($shortfall, 1), number_format($thresholdPct * $commit, 1))],
            ['key' => 'time_left', 'label' => "Enough time left (≥ $neededDays sending days)", 'pass' => (int)($c['remaining_days'] ?? 0) >= $neededDays,
                'detail' => sprintf('%d eligible sending days remain in the period.', (int)($c['remaining_days'] ?? 0))],
            ['key' => 'readiness', 'label' => 'Readiness ≥ 80% and leads ready for upload', 'pass' => (float)($c['readiness'] ?? 0) >= (float)($c['readiness_threshold'] ?? 0.8) && !empty($c['leads_ready_done']),
                'detail' => sprintf('Readiness %s; leads ready item %s.', fmt_pct((float)($c['readiness'] ?? 0), 0), !empty($c['leads_ready_done']) ? 'done' : 'not done')],
            ['key' => 'capacity', 'label' => 'Reserved or available capacity covers planned daily volume', 'pass' => (int)($c['capacity_available'] ?? 0) >= (int)($c['planned_daily_volume'] ?? 0) && (int)($c['planned_daily_volume'] ?? 0) > 0,
                'detail' => sprintf('%s emails/day available vs %s planned.', number_format((int)($c['capacity_available'] ?? 0)), number_format((int)($c['planned_daily_volume'] ?? 0)))],
            ['key' => 'expected_meetings', 'label' => 'Expected meetings in the remaining days > 0', 'pass' => (float)($c['expected_meetings'] ?? 0) > 0,
                'detail' => sprintf('≈%s meetings expected.', number_format((float)($c['expected_meetings'] ?? 0), 1))],
        ];
        $all = true;
        foreach ($crit as $x) {
            $all = $all && $x['pass'];
        }
        return ['recommended' => $all, 'criteria' => $crit, 'shortfall' => $shortfall];
    }

    // ---------------------------------------------------------------- DB

    public static function checklistFor(int $detailId): array
    {
        $out = array_fill_keys(array_keys(self::CHECKLIST), 0);
        foreach (Database::all('SELECT item_key, is_done FROM backup_campaign_checklists WHERE backup_detail_id = ?', [$detailId]) as $r) {
            $out[$r['item_key']] = (int)$r['is_done'];
        }
        return $out;
    }

    /** Best readiness among backups still in preparation in the workspace, or null when none exist. */
    public static function bestReadiness(int $workspaceId): ?float
    {
        $rows = Database::all(
            "SELECT d.id, SUM(COALESCE(k.is_done,0)) AS done FROM backup_campaign_details d JOIN campaigns c ON c.id = d.campaign_id
             LEFT JOIN backup_campaign_checklists k ON k.backup_detail_id = d.id
             WHERE c.workspace_id = ? AND c.archived_at IS NULL AND d.backup_status NOT IN ('activated','completed','cancelled') GROUP BY d.id",
            [$workspaceId]
        );
        if (!$rows) {
            return null;
        }
        return max(array_map(static fn($r) => (int)$r['done'] / count(self::CHECKLIST), $rows));
    }

    public static function detailFor(int $campaignId): ?array
    {
        return Database::one('SELECT * FROM backup_campaign_details WHERE campaign_id = ?', [$campaignId]);
    }

    /** Ensures a detail + checklist exist for a backup-type campaign. */
    public static function ensureDetail(array $campaign, array $user): int
    {
        $d = self::detailFor((int)$campaign['id']);
        if ($d) {
            return (int)$d['id'];
        }
        $id = Database::insert('backup_campaign_details', [
            'campaign_id' => (int)$campaign['id'],
            'related_primary_ids' => json_encode([]),
            'reply_delay_days' => SettingsService::int('forecast.reply_delay_days'),
            'booking_delay_days' => SettingsService::int('forecast.booking_delay_days'),
            'expected_reply_rate' => SettingsService::float('forecast.reply_rate'),
            'expected_positive_ratio' => SettingsService::float('forecast.positive_ratio'),
            'expected_meeting_conversion' => SettingsService::float('forecast.booking_rate'),
            'is_demo' => (int)($campaign['is_demo'] ?? 0),
            'created_by' => $user['id'],
        ]);
        foreach (array_keys(self::CHECKLIST) as $k) {
            Database::insert('backup_campaign_checklists', ['backup_detail_id' => $id, 'item_key' => $k, 'is_done' => 0]);
        }
        return $id;
    }

    public static function updateDetail(int $campaignId, array $data, array $user): void
    {
        Database::transaction(function () use ($campaignId, $data, $user) {
            $c = Database::find('campaigns', $campaignId);
            PermissionService::authorize($user, 'backup.prepare', (int)$c['workspace_id']);
            $this_id = self::ensureDetail($c, $user);
            $old = Database::find('backup_campaign_details', $this_id);
            $allowed = ['backup_strategy', 'unique_leads_required', 'leads_sourced', 'leads_verified', 'leads_enriched', 'leads_ready_for_upload', 'copy_status',
                'reserved_accounts', 'reserved_daily_capacity', 'planned_daily_volume', 'expected_reply_rate', 'expected_positive_ratio', 'expected_meeting_conversion',
                'expected_meetings', 'reply_delay_days', 'booking_delay_days', 'preparation_deadline', 'decision_date', 'earliest_launch_date', 'planned_duration_days',
                'activation_criteria', 'responsible_user_id', 'backup_status'];
            $upd = array_intersect_key($data, array_flip($allowed));
            if (isset($data['related_primary_ids'])) {
                $upd['related_primary_ids'] = json_encode(array_values(array_map('intval', (array)$data['related_primary_ids'])));
            }
            if (isset($upd['backup_status']) && in_array($upd['backup_status'], ['approved', 'activated', 'activation_recommended'], true) && $upd['backup_status'] !== $old['backup_status']) {
                unset($upd['backup_status']); // these only change through the activation flow
            }
            // Once recommended/approved/activated, the details form may only complete or cancel, never step back silently.
            if (isset($upd['backup_status']) && in_array($old['backup_status'], ['activation_recommended', 'approved', 'activated'], true)
                && !in_array($upd['backup_status'], ['completed', 'cancelled'], true)) {
                unset($upd['backup_status']);
            }
            $upd['updated_by'] = $user['id'];
            Database::update('backup_campaign_details', $upd, ['id' => $this_id]);
            AuditLogService::log('backup.update', 'backup_campaign', $campaignId, $old, $upd, null, (int)$c['workspace_id']);
        });
    }

    public static function setChecklistItem(int $campaignId, string $item, bool $done, array $user): float
    {
        if (!isset(self::CHECKLIST[$item])) {
            throw ValidationException::one('item', 'Unknown checklist item.');
        }
        return Database::transaction(function () use ($campaignId, $item, $done, $user) {
            $c = Database::find('campaigns', $campaignId);
            PermissionService::authorize($user, 'backup.checklist', (int)$c['workspace_id']);
            $detailId = self::ensureDetail($c, $user);
            Database::run('INSERT INTO backup_campaign_checklists (backup_detail_id, item_key, is_done, done_by, done_at) VALUES (?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE is_done = VALUES(is_done), done_by = VALUES(done_by), done_at = VALUES(done_at)',
                [$detailId, $item, $done ? 1 : 0, $done ? $user['id'] : null, $done ? Database::now() : null]);
            AuditLogService::log('backup.checklist', 'backup_campaign', $campaignId, [$item => !$done], [$item => $done], null, (int)$c['workspace_id']);
            return self::readiness(self::checklistFor($detailId));
        });
    }

    /** Builds the criteria context for one backup from live data. */
    public static function criteriaFor(array $backupCampaign, ?array $wsAnalysis = null): array
    {
        $ws = Database::find('workspaces', (int)$backupCampaign['workspace_id']);
        $wsAnalysis ??= CampaignHealthService::analyzeWorkspace($ws);
        $detail = self::detailFor((int)$backupCampaign['id']) ?? [];
        $check = $detail ? self::checklistFor((int)$detail['id']) : [];
        $today = Dates::today($ws['timezone']);
        $period = $wsAnalysis['period'];
        $weekdays = Dates::parseWeekdays($backupCampaign['sending_weekdays'] ?: $ws['default_sending_weekdays']);
        $remaining = $period ? ScheduleService::countEligible($today, $period['period_end'], $weekdays) : 0;
        $primarySufficient = false;
        foreach ($wsAnalysis['campaign_analyses'] as $a) {
            if ($a['campaign']['type'] === 'primary' && $a['sufficiency']['sufficient']) {
                $primarySufficient = true;
            }
        }
        $reserved = (int)Database::value("SELECT COALESCE(SUM(daily_slots),0) FROM campaign_sending_allocations WHERE campaign_id = ? AND is_backup_reservation = 1 AND status <> 'released' AND end_date >= ?", [(int)$backupCampaign['id'], $today]);
        $free = CapacityService::summaryOn($today, [(int)$ws['id']])['free'];
        $volume = (int)($detail['planned_daily_volume'] ?? 0) ?: (int)($detail['reserved_daily_capacity'] ?? 0);
        $expected = self::expectedMeetingsWithin(
            $remaining, (float)$volume, SettingsService::float('forecast.avg_touches'), SettingsService::float('forecast.lead_bounce_rate'),
            (float)($detail['expected_reply_rate'] ?? SettingsService::float('forecast.reply_rate')),
            (float)($detail['expected_positive_ratio'] ?? SettingsService::float('forecast.positive_ratio')),
            (float)($detail['expected_meeting_conversion'] ?? SettingsService::float('forecast.booking_rate')),
            (int)($detail['reply_delay_days'] ?? 3), (int)($detail['booking_delay_days'] ?? 4), SettingsService::float('sending.utilisation')
        );
        return [
            'primary_sufficient' => $primarySufficient,
            'commitment' => $wsAnalysis['commitment_value'],
            'projected' => $wsAnalysis['projected'],
            'threshold_pct' => SettingsService::float('backup.shortfall_threshold'),
            'remaining_days' => $remaining,
            'reply_delay' => (int)($detail['reply_delay_days'] ?? 3),
            'booking_delay' => (int)($detail['booking_delay_days'] ?? 4),
            'readiness' => self::readiness($check),
            'readiness_threshold' => SettingsService::float('backup.readiness_threshold') ?: 0.8,
            'leads_ready_done' => !empty($check['leads_ready_for_upload']),
            'capacity_available' => max($reserved, $free),
            'planned_daily_volume' => $volume,
            'expected_meetings' => $expected,
        ];
    }

    /** Evaluates and stores the recommendation. Moves status to activation_recommended when all criteria pass. */
    public static function recommend(int $campaignId, ?array $user, ?array $wsAnalysis = null, bool $manual = true): array
    {
        $c = Database::find('campaigns', $campaignId);
        if (!$c || $c['type'] !== 'backup') {
            throw new HttpException(404);
        }
        if ($user && $manual) {
            PermissionService::authorize($user, 'backup.prepare', (int)$c['workspace_id']);
        }
        $detailId = self::ensureDetail($c, $user ?? ['id' => null]);
        $detail = Database::find('backup_campaign_details', $detailId);
        $eval = self::evaluate(self::criteriaFor($c, $wsAnalysis));
        $upd = ['recommendation' => json_encode($eval + ['evaluated_at' => Database::now()])];
        if ($eval['recommended'] && in_array($detail['backup_status'], self::PREP_STATUSES, true)) {
            $upd['backup_status'] = 'activation_recommended';
            $upd['recommended_at'] = Database::now();
            $upd['recommended_by'] = $user['id'] ?? null;
        }
        Database::update('backup_campaign_details', $upd, ['id' => $detailId]);
        if (isset($upd['backup_status'])) {
            AuditLogService::log('backup.recommend', 'backup_campaign', $campaignId, ['backup_status' => $detail['backup_status']], ['backup_status' => 'activation_recommended'], $manual ? 'Recommended by user' : 'All activation criteria passed', (int)$c['workspace_id']);
        }
        return $eval;
    }

    public static function approve(int $campaignId, array $user): void
    {
        Database::transaction(function () use ($campaignId, $user) {
            $c = Database::find('campaigns', $campaignId);
            PermissionService::authorize($user, 'backup.approve', (int)$c['workspace_id']);
            $d = Database::one('SELECT * FROM backup_campaign_details WHERE campaign_id = ? FOR UPDATE', [$campaignId]);
            if (!$d || !in_array($d['backup_status'], ['activation_recommended', ...self::PREP_STATUSES], true)) {
                throw ValidationException::one('backup_status', 'Only a recommended (or ready) backup can be approved.');
            }
            Database::update('backup_campaign_details', ['backup_status' => 'approved', 'activation_approved_by' => $user['id'], 'activation_approved_at' => Database::now()], ['id' => $d['id']]);
            AuditLogService::log('backup.approve', 'backup_campaign', $campaignId, ['backup_status' => $d['backup_status']], ['backup_status' => 'approved'], null, (int)$c['workspace_id']);
        });
    }

    /**
     * A person confirms "Launched in Instantly" on a date. The campaign becomes active, the reservation becomes an
     * allocation and the campaign's forecast starts counting toward the workspace.
     */
    public static function confirmLaunch(int $campaignId, string $date, array $user): void
    {
        Database::transaction(function () use ($campaignId, $date, $user) {
            $c = Database::find('campaigns', $campaignId);
            PermissionService::authorize($user, 'backup.activate', (int)$c['workspace_id']);
            $d = Database::one('SELECT * FROM backup_campaign_details WHERE campaign_id = ? FOR UPDATE', [$campaignId]);
            $approvalRequired = SettingsService::bool('workflow.backup_approval_required');
            $okStatuses = $approvalRequired ? ['approved'] : ['approved', 'activation_recommended', 'ready_to_launch'];
            if (!$d || !in_array($d['backup_status'], $okStatuses, true)) {
                throw ValidationException::one('backup_status', $approvalRequired ? 'An administrator must approve activation first.' : 'The backup is not ready to launch.');
            }
            if (!Dates::isValid($date)) {
                throw ValidationException::one('activated_at', 'Enter the launch date.');
            }
            Database::update('backup_campaign_details', ['backup_status' => 'activated', 'activated_confirmed_by' => $user['id'], 'activated_at' => $date], ['id' => $d['id']]);
            Database::run("UPDATE campaign_sending_allocations SET is_backup_reservation = 0, status = 'active', updated_by = ? WHERE campaign_id = ? AND is_backup_reservation = 1 AND status <> 'released'", [$user['id'], $campaignId]);
            CampaignService::changeStatus($c, 'active', 'Backup launched in Instantly (confirmed in app)', $user, ['actual_launch_date' => $date], true);
            AuditLogService::log('backup.activate', 'backup_campaign', $campaignId, ['backup_status' => $d['backup_status']], ['backup_status' => 'activated', 'activated_at' => $date], 'Launched in Instantly', (int)$c['workspace_id']);
        });
        CampaignHealthService::touch((int)Database::value('SELECT workspace_id FROM campaigns WHERE id = ?', [$campaignId]));
    }

    public static function readinessLabel(float $r): string
    {
        return fmt_pct($r, 0) . ' ready';
    }

    public static function readinessFromRow(?array $detail): float
    {
        return $detail ? self::readiness(self::checklistFor((int)$detail['id'])) : 0.0;
    }

    public static function pct(?float $v): ?float
    {
        return $v === null ? null : Num::clampMin0($v);
    }
}
