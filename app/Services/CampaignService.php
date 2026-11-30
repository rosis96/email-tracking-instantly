<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\HttpException;
use App\Core\ValidationException;
use App\Core\Validator;
use App\Helpers\Dates;

final class CampaignService
{
    public const STATUSES = ['draft', 'planning', 'lead_sourcing', 'verification', 'enrichment', 'copy_preparation', 'ready_to_launch', 'scheduled', 'active', 'paused', 'under_review', 'completed', 'cancelled', 'archived'];
    public const TYPES = ['primary', 'backup', 'test', 'follow_up', 'reactivation'];
    public const DATE_FIELDS = ['preparation_start_date', 'lead_prep_deadline', 'planned_launch_date', 'actual_launch_date', 'planned_end_date', 'actual_end_date', 'first_review_date', 'backup_decision_date'];

    public static function rules(): array
    {
        return [
            'workspace_id' => 'required|int|min:1',
            'name' => 'required|string|max:190',
            'external_campaign_name' => 'string|max:190',
            'external_url' => 'url|max:500',
            'type' => 'required|in:' . implode(',', self::TYPES),
            'objective' => 'string|max:255',
            'target_industry' => 'string|max:120',
            'target_segment' => 'string|max:120',
            'target_geography' => 'string|max:120',
            'target_decision_makers' => 'string|max:255',
            'icp_description' => 'string|max:5000',
            'offer' => 'string|max:5000',
            'messaging_strategy' => 'string|max:255',
            'manager_id' => 'int|min:1',
            'priority' => 'required|in:low,medium,high',
            'preparation_start_date' => 'date',
            'lead_prep_deadline' => 'date',
            'planned_launch_date' => 'date',
            'planned_end_date' => 'date|after_or_equal:planned_launch_date',
            'actual_end_date' => 'date|after_or_equal:actual_launch_date',
            'sending_weekdays' => 'weekdays',
            'timezone' => 'string|max:64',
            'expectation_mode' => 'in:default,linear,lag',
            'manual_meeting_target' => 'number|min:0',
            'first_review_date' => 'date',
            'backup_decision_date' => 'date',
            'notes' => 'string|max:5000',
        ];
    }

    public static function find(int $id, array $user, string $ability = 'workspace.view'): array
    {
        $c = Database::one('SELECT c.*, w.name AS workspace_name, w.timezone AS workspace_timezone, w.meeting_source, w.campaign_manager_id AS ws_manager_id,
            u.name AS manager_name, u.is_active AS manager_active FROM campaigns c JOIN workspaces w ON w.id = c.workspace_id LEFT JOIN users u ON u.id = c.manager_id WHERE c.id = ?', [$id]);
        if (!$c) {
            throw new HttpException(404);
        }
        PermissionService::authorize($user, $ability, (int)$c['workspace_id']);
        return $c;
    }

    private static function normalise(array $data, ?array $ws = null): array
    {
        $ws ??= Database::find('workspaces', (int)$data['workspace_id']);
        if (!$ws) {
            throw ValidationException::one('workspace_id', 'Choose a workspace.');
        }
        if (!empty($data['timezone']) && !in_array($data['timezone'], \DateTimeZone::listIdentifiers(), true)) {
            throw ValidationException::one('timezone', 'Choose a valid timezone.');
        }
        $data['timezone'] = $data['timezone'] ?: $ws['timezone'];
        $data['sending_weekdays'] = json_encode($data['sending_weekdays'] ?: Dates::parseWeekdays($ws['default_sending_weekdays']));
        $data['expectation_mode'] = $data['expectation_mode'] ?: 'default';
        if ($data['planned_launch_date'] && $data['lead_prep_deadline'] && $data['lead_prep_deadline'] > $data['planned_launch_date']) {
            throw ValidationException::one('lead_prep_deadline', 'Lead preparation deadline cannot be after the planned launch date.');
        }
        return $data;
    }

    public static function create(array $input, array $user): int
    {
        $data = Validator::validate($input, self::rules());
        PermissionService::authorize($user, 'campaign.manage', (int)$data['workspace_id']);
        $data = self::normalise($data);
        $id = Database::transaction(function () use ($data, $user, $input) {
            $data['status'] = in_array($input['status'] ?? '', ['draft', 'planning'], true) ? $input['status'] : 'draft';
            $data['manager_id'] = $data['manager_id'] ?: $user['id'];
            $data['created_by'] = $user['id'];
            $id = Database::insert('campaigns', $data);
            Database::run('INSERT IGNORE INTO campaign_users (campaign_id, user_id) VALUES (?, ?)', [$id, $data['manager_id']]);
            Database::insert('campaign_status_history', ['campaign_id' => $id, 'from_status' => null, 'to_status' => $data['status'], 'changed_by' => $user['id'], 'reason' => 'Created', 'changed_at' => Database::now()]);
            AuditLogService::log('campaign.create', 'campaign', $id, null, $data, null, (int)$data['workspace_id']);
            $c = Database::find('campaigns', $id);
            if ($data['type'] === 'backup') {
                BackupCampaignService::ensureDetail($c, $user);
            }
            return $id;
        });
        CalendarService::regenerate((int)$data['workspace_id']);
        return $id;
    }

    public static function update(int $id, array $input, array $user): void
    {
        $c = self::find($id, $user, 'campaign.manage');
        $input['workspace_id'] = $c['workspace_id']; // moving campaigns between workspaces is not allowed
        $data = self::normalise(Validator::validate($input, self::rules()));
        unset($data['workspace_id']);
        Database::transaction(function () use ($id, $c, $data, $user) {
            Database::update('campaigns', $data + ['updated_by' => $user['id']], ['id' => $id]);
            [$o, $n] = AuditLogService::diff($c, $data);
            $dateChanges = array_intersect_key($n, array_flip(self::DATE_FIELDS));
            if ($dateChanges) {
                AuditLogService::log('campaign.date_change', 'campaign', $id, array_intersect_key($o, $dateChanges), $dateChanges, null, (int)$c['workspace_id']);
            }
            AuditLogService::log('campaign.edit', 'campaign', $id, $c, $data, null, (int)$c['workspace_id']);
            if ($data['type'] === 'backup') {
                BackupCampaignService::ensureDetail(Database::find('campaigns', $id), $user);
            }
        });
        CalendarService::regenerate((int)$c['workspace_id']);
        CampaignHealthService::touch((int)$c['workspace_id']);
    }

    /**
     * Status change with history and audit. Team members may only switch Active ↔ Paused with a reason.
     * Moving to active sets actual_launch_date (launch confirmed in the app after launching in Instantly).
     */
    public static function changeStatus(array $c, string $to, ?string $reason, array $user, array $extra = [], bool $skipPermission = false): void
    {
        if (!in_array($to, self::STATUSES, true)) {
            throw ValidationException::one('status', 'Unknown status.');
        }
        $from = $c['status'];
        if ($from === $to && !$extra) {
            return;
        }
        if (!$skipPermission && !PermissionService::canChangeCampaignStatus($user, (int)$c['workspace_id'], $from, $to, $reason)) {
            throw new HttpException(403, PermissionService::can($user, 'campaign.status', (int)$c['workspace_id'])
                ? 'Team members can only switch between Active and Paused, and must give a reason.' : '');
        }
        if ($to === 'active' && $c['type'] === 'backup' && !$skipPermission) {
            $d = BackupCampaignService::detailFor((int)$c['id']);
            if ($d && $d['backup_status'] !== 'activated') {
                throw ValidationException::one('status', 'Backup campaigns are activated through the backup flow (recommend → approve → confirm launch).');
            }
        }
        $upd = ['status' => $to, 'updated_by' => $user['id']] + $extra;
        $today = Dates::today($c['timezone'] ?? null);
        if ($to === 'active' && empty($c['actual_launch_date']) && empty($extra['actual_launch_date'])) {
            $upd['actual_launch_date'] = $today;
        }
        if (in_array($to, ['completed', 'cancelled'], true) && empty($c['actual_end_date'])) {
            $upd['actual_end_date'] = Dates::addDays($today, -1) >= ($c['actual_launch_date'] ?? '0000') ? Dates::addDays($today, -1) : $today;
        }
        if ($to === 'archived') {
            $upd['archived_at'] = Database::now();
        } elseif ($from === 'archived') {
            $upd['archived_at'] = null;
        }
        if (isset($upd['actual_launch_date']) && !Dates::isValid($upd['actual_launch_date'])) {
            throw ValidationException::one('actual_launch_date', 'Enter a valid launch date.');
        }
        Database::transaction(function () use ($c, $upd, $from, $to, $reason, $user) {
            Database::update('campaigns', $upd, ['id' => (int)$c['id']]);
            Database::insert('campaign_status_history', ['campaign_id' => (int)$c['id'], 'from_status' => $from, 'to_status' => $to, 'changed_by' => $user['id'], 'reason' => $reason, 'changed_at' => Database::now()]);
            AuditLogService::log('campaign.status_change', 'campaign', (int)$c['id'], ['status' => $from] + array_intersect_key($c, $upd), $upd, $reason, (int)$c['workspace_id']);
        });
        CalendarService::regenerate((int)$c['workspace_id']);
        AlertService::afterSave((int)$c['workspace_id']);
    }

    public static function addExclusions(array $c, string $from, string $to, string $type, ?string $reason, array $user): int
    {
        PermissionService::authorize($user, 'campaign.manage', (int)$c['workspace_id']);
        if (!Dates::isValid($from) || !Dates::isValid($to) || $to < $from) {
            throw ValidationException::one('exclusion_to', 'The end date cannot be before the start date.');
        }
        if (Dates::diffDays($from, $to) > 120) {
            throw ValidationException::one('exclusion_to', 'Add at most 120 days at a time.');
        }
        $n = 0;
        Database::transaction(function () use ($c, $from, $to, $type, $reason, $user, &$n) {
            for ($d = $from; $d <= $to; $d = Dates::addDays($d, 1)) {
                $n += Database::run('INSERT IGNORE INTO campaign_sending_exclusions (campaign_id, exclusion_date, reason, type, created_by) VALUES (?, ?, ?, ?, ?)',
                    [(int)$c['id'], $d, $reason, in_array($type, ['holiday', 'pause', 'other'], true) ? $type : 'other', $user['id']])->rowCount();
            }
            AuditLogService::log('campaign.exclusion_add', 'campaign', (int)$c['id'], null, ['from' => $from, 'to' => $to, 'type' => $type], $reason, (int)$c['workspace_id']);
        });
        CalendarService::regenerate((int)$c['workspace_id']);
        CampaignHealthService::touch((int)$c['workspace_id']);
        return $n;
    }

    public static function removeExclusion(array $c, int $exclusionId, array $user): void
    {
        PermissionService::authorize($user, 'campaign.manage', (int)$c['workspace_id']);
        $ex = Database::one('SELECT * FROM campaign_sending_exclusions WHERE id = ? AND campaign_id = ?', [$exclusionId, (int)$c['id']]);
        if (!$ex) {
            throw new HttpException(404);
        }
        if ($ex['exclusion_date'] < Dates::today($c['timezone'] ?? null)) {
            throw ValidationException::one('exclusion', 'Past exclusions are part of history and cannot be removed.');
        }
        Database::transaction(function () use ($ex, $c) {
            Database::run('DELETE FROM campaign_sending_exclusions WHERE id = ?', [(int)$ex['id']]);
            AuditLogService::log('campaign.exclusion_remove', 'campaign', (int)$c['id'], $ex, null, null, (int)$c['workspace_id']);
        });
        CalendarService::regenerate((int)$c['workspace_id']);
    }

    public static function addReviewDate(array $c, string $date, ?string $note, array $user): void
    {
        PermissionService::authorize($user, 'campaign.manage', (int)$c['workspace_id']);
        if (!Dates::isValid($date)) {
            throw ValidationException::one('review_date', 'Enter a valid date.');
        }
        Database::insert('campaign_review_dates', ['campaign_id' => (int)$c['id'], 'review_date' => $date, 'note' => $note, 'created_by' => $user['id']]);
        CalendarService::regenerate((int)$c['workspace_id']);
    }

    public static function saveSequence(array $c, ?int $sequenceId, array $input, array $user): int
    {
        PermissionService::authorize($user, 'campaign.manage', (int)$c['workspace_id']);
        $data = Validator::validate($input, [
            'name' => 'required|string|max:190', 'external_ref' => 'string|max:190', 'steps_count' => 'int|min:0',
            'leads_assigned' => 'int|min:0', 'leads_started' => 'int|min:0', 'leads_awaiting' => 'int|min:0', 'leads_active' => 'int|min:0',
            'leads_completed' => 'int|min:0', 'leads_stopped_by_reply' => 'int|min:0',
            'planned_start_date' => 'date', 'actual_start_date' => 'date', 'planned_end_date' => 'date|after_or_equal:planned_start_date',
            'status' => 'required|in:draft,ready,active,paused,completed',
        ]);
        foreach (['steps_count', 'leads_assigned', 'leads_started', 'leads_awaiting', 'leads_active', 'leads_completed', 'leads_stopped_by_reply'] as $k) {
            $data[$k] = (int)($data[$k] ?? 0);
        }
        if ($data['leads_started'] > $data['leads_assigned'] && $data['leads_assigned'] > 0) {
            throw ValidationException::one('leads_started', 'Started cannot exceed assigned.');
        }
        return Database::transaction(function () use ($c, $sequenceId, $data, $user) {
            if ($sequenceId) {
                $old = Database::one('SELECT * FROM campaign_sequences WHERE id = ? AND campaign_id = ?', [$sequenceId, (int)$c['id']]);
                if (!$old) {
                    throw new HttpException(404);
                }
                Database::update('campaign_sequences', $data + ['updated_by' => $user['id']], ['id' => $sequenceId]);
                AuditLogService::log('sequence.edit', 'campaign_sequence', $sequenceId, $old, $data, null, (int)$c['workspace_id']);
                return $sequenceId;
            }
            $id = Database::insert('campaign_sequences', $data + ['campaign_id' => (int)$c['id'], 'created_by' => $user['id'], 'is_demo' => (int)$c['is_demo']]);
            AuditLogService::log('sequence.create', 'campaign_sequence', $id, null, $data, null, (int)$c['workspace_id']);
            return $id;
        });
    }

    public static function saveStep(array $c, int $sequenceId, array $input, array $user): void
    {
        PermissionService::authorize($user, 'campaign.manage', (int)$c['workspace_id']);
        if (!Database::value('SELECT id FROM campaign_sequences WHERE id = ? AND campaign_id = ?', [$sequenceId, (int)$c['id']])) {
            throw new HttpException(404);
        }
        $d = Validator::validate($input, [
            'step_number' => 'required|int|min:1', 'name' => 'string|max:190', 'type' => 'required|in:email,manual,other', 'delay_days' => 'int|min:0',
            'planned_volume' => 'int|min:0', 'actual_sent' => 'int|min:0', 'replies' => 'int|min:0', 'positive_replies' => 'int|min:0',
        ]);
        foreach (['delay_days', 'planned_volume', 'actual_sent', 'replies', 'positive_replies'] as $k) {
            $d[$k] = (int)($d[$k] ?? 0);
        }
        if ($d['positive_replies'] > $d['replies']) {
            throw ValidationException::one('positive_replies', 'Positive replies cannot exceed replies.');
        }
        Database::run('INSERT INTO campaign_sequence_steps (sequence_id, step_number, name, type, delay_days, planned_volume, actual_sent, replies, positive_replies)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE name = VALUES(name), type = VALUES(type), delay_days = VALUES(delay_days),
            planned_volume = VALUES(planned_volume), actual_sent = VALUES(actual_sent), replies = VALUES(replies), positive_replies = VALUES(positive_replies)',
            [$sequenceId, $d['step_number'], $d['name'], $d['type'], $d['delay_days'], $d['planned_volume'], $d['actual_sent'], $d['replies'], $d['positive_replies']]);
        AuditLogService::log('sequence.step_save', 'campaign_sequence', $sequenceId, null, $d, null, (int)$c['workspace_id']);
    }

    /** Campaigns visible to the user, id => "Workspace — Campaign". */
    public static function options(array $user, ?int $workspaceId = null, array $statuses = []): array
    {
        [$scope, $params] = PermissionService::scope($user, 'c.workspace_id');
        $where = "$scope AND c.archived_at IS NULL";
        if ($workspaceId) {
            $where .= ' AND c.workspace_id = ?';
            $params[] = $workspaceId;
        }
        if ($statuses) {
            $where .= ' AND c.status IN ' . Database::in($statuses);
            $params = [...$params, ...$statuses];
        }
        $out = [];
        foreach (Database::all("SELECT c.id, c.name, w.name AS ws FROM campaigns c JOIN workspaces w ON w.id = c.workspace_id WHERE $where ORDER BY w.name, c.name", $params) as $r) {
            $out[(int)$r['id']] = $r['ws'] . ' — ' . $r['name'];
        }
        return $out;
    }
}
