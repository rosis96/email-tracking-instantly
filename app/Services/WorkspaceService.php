<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\HttpException;
use App\Core\ValidationException;
use App\Core\Validator;
use App\Helpers\Dates;

final class WorkspaceService
{
    public const STATUSES = ['onboarding', 'preparing', 'warming_up', 'active', 'paused', 'completed', 'archived'];

    public static function rules(): array
    {
        return [
            'name' => 'required|string|max:190',
            'client_name' => 'string|max:190',
            'company_website' => 'url|max:255',
            'client_contact_email' => 'email|max:190',
            'description' => 'string|max:5000',
            'industry' => 'string|max:120',
            'timezone' => 'required|string|max:64',
            'status' => 'required|in:' . implode(',', array_diff(self::STATUSES, ['archived'])),
            'campaign_manager_id' => 'int|min:1',
            'onboarding_date' => 'date',
            'service_start_date' => 'date',
            'billing_cycle_type' => 'required|in:calendar_month,custom',
            'billing_cycle_anchor_day' => 'int|min:1|maxval:28',
            'internal_meeting_target' => 'int|min:0',
            'meeting_source' => 'required|in:aggregate,individual',
            'default_sending_weekdays' => 'weekdays',
            'notes' => 'string|max:5000',
        ];
    }

    public static function find(int $id, array $user, string $ability = 'workspace.view'): array
    {
        $ws = Database::one('SELECT w.*, u.name AS manager_name, u.is_active AS manager_active FROM workspaces w LEFT JOIN users u ON u.id = w.campaign_manager_id WHERE w.id = ?', [$id]);
        if (!$ws) {
            throw new HttpException(404);
        }
        PermissionService::authorize($user, $ability, $id);
        return $ws;
    }

    private static function normalise(array $data): array
    {
        if (!in_array($data['timezone'] ?? '', \DateTimeZone::listIdentifiers(), true)) {
            throw ValidationException::one('timezone', 'Choose a valid timezone.');
        }
        $data['default_sending_weekdays'] = json_encode($data['default_sending_weekdays'] ?: [1, 2, 3, 4, 5]);
        $data['billing_cycle_anchor_day'] = $data['billing_cycle_type'] === 'custom' ? (int)($data['billing_cycle_anchor_day'] ?: 1) : 1;
        if ($data['campaign_manager_id'] && !Database::value('SELECT id FROM users WHERE id = ? AND is_active = 1', [$data['campaign_manager_id']])) {
            throw ValidationException::one('campaign_manager_id', 'Choose an active user.');
        }
        return $data;
    }

    public static function create(array $input, array $user): int
    {
        PermissionService::authorize($user, 'workspace.create');
        $data = self::normalise(Validator::validate($input, self::rules()));
        return Database::transaction(function () use ($data, $user) {
            $data['created_by'] = $user['id'];
            $id = Database::insert('workspaces', $data);
            if ($data['campaign_manager_id']) {
                Database::run('INSERT IGNORE INTO workspace_users (workspace_id, user_id) VALUES (?, ?)', [$id, $data['campaign_manager_id']]);
            }
            ReportingPeriodService::ensureForWorkspace(Database::find('workspaces', $id));
            AuditLogService::log('workspace.create', 'workspace', $id, null, $data, null, $id);
            CalendarService::regenerate($id);
            return $id;
        });
    }

    public static function update(int $id, array $input, array $user): void
    {
        $ws = self::find($id, $user, 'workspace.edit');
        $data = self::normalise(Validator::validate($input, self::rules()));
        if (!PermissionService::isAdmin($user)) {
            unset($data['campaign_manager_id']); // managers cannot reassign ownership
        }
        Database::transaction(function () use ($id, $ws, $data, $user) {
            $cycleChanged = $ws['billing_cycle_type'] !== $data['billing_cycle_type'] || (int)$ws['billing_cycle_anchor_day'] !== (int)$data['billing_cycle_anchor_day'];
            Database::update('workspaces', $data + ['updated_by' => $user['id']], ['id' => $id]);
            if (!empty($data['campaign_manager_id'])) {
                Database::run('INSERT IGNORE INTO workspace_users (workspace_id, user_id) VALUES (?, ?)', [$id, $data['campaign_manager_id']]);
            }
            AuditLogService::log('workspace.edit', 'workspace', $id, $ws, $data, null, $id);
            if ($cycleChanged || $ws['service_start_date'] !== $data['service_start_date']) {
                ReportingPeriodService::ensureForWorkspace(Database::find('workspaces', $id));
            }
        });
        CalendarService::regenerate($id);
        CampaignHealthService::touch($id);
    }

    public static function archive(int $id, array $user, bool $restore = false): void
    {
        $ws = self::find($id, $user, 'workspace.archive');
        Database::transaction(function () use ($id, $ws, $restore, $user) {
            $upd = $restore
                ? ['archived_at' => null, 'status' => 'paused', 'updated_by' => $user['id']]
                : ['archived_at' => Database::now(), 'status' => 'archived', 'updated_by' => $user['id']];
            Database::update('workspaces', $upd, ['id' => $id]);
            AuditLogService::log($restore ? 'workspace.restore' : 'workspace.archive', 'workspace', $id, ['status' => $ws['status']], $upd, null, $id);
        });
    }

    /** New commitment = new row. Earlier rows are never updated. */
    public static function setTarget(int $workspaceId, array $input, array $user): int
    {
        $ws = self::find($workspaceId, $user, 'target.manage');
        $data = Validator::validate($input, [
            'reporting_period_id' => 'required|int|min:1',
            'meeting_commitment' => 'required|int|min:0',
            'commitment_type' => 'required|in:booked,attended,qualified',
            'internal_target' => 'int|min:0',
            'effective_from' => 'date',
            'reason' => 'string|max:2000',
        ]);
        $period = Database::one('SELECT * FROM workspace_reporting_periods WHERE id = ? AND workspace_id = ?', [$data['reporting_period_id'], $workspaceId]);
        if (!$period) {
            throw ValidationException::one('reporting_period_id', 'Choose a reporting period of this workspace.');
        }
        $prev = ReportingPeriodService::commitment((int)$period['id']);
        if ($prev && trim((string)$data['reason']) === '') {
            throw ValidationException::one('reason', 'A reason is required when changing an existing commitment.');
        }
        $id = Database::transaction(function () use ($data, $workspaceId, $period, $user, $prev) {
            $row = [
                'workspace_id' => $workspaceId,
                'reporting_period_id' => (int)$period['id'],
                'meeting_commitment' => $data['meeting_commitment'],
                'commitment_type' => $data['commitment_type'],
                'internal_target' => $data['internal_target'],
                'effective_from' => $data['effective_from'] ?: $period['period_start'],
                'set_by' => $user['id'],
                'reason' => $data['reason'],
            ];
            $id = Database::insert('workspace_targets', $row);
            AuditLogService::log('target.change', 'workspace_target', $id,
                $prev ? array_intersect_key($prev, $row) : null, $row, $data['reason'], $workspaceId);
            return $id;
        });
        AlertService::afterSave($workspaceId);
        return $id;
    }

    public static function setUsers(int $workspaceId, array $userIds, array $user): void
    {
        PermissionService::authorize($user, 'admin.users');
        $userIds = array_values(array_unique(array_map('intval', $userIds)));
        Database::transaction(function () use ($workspaceId, $userIds) {
            $old = array_map('intval', Database::column('SELECT user_id FROM workspace_users WHERE workspace_id = ?', [$workspaceId]));
            Database::run('DELETE FROM workspace_users WHERE workspace_id = ?', [$workspaceId]);
            foreach ($userIds as $uid) {
                Database::insert('workspace_users', ['workspace_id' => $workspaceId, 'user_id' => $uid]);
            }
            AuditLogService::log('user.assignment_change', 'workspace', $workspaceId, ['user_ids' => $old], ['user_ids' => $userIds], null, $workspaceId);
        });
    }

    /** Workspaces visible to the user (id => name). */
    public static function options(array $user, bool $includeArchived = false): array
    {
        [$scope, $params] = PermissionService::scope($user, 'id');
        $where = $scope . ($includeArchived ? '' : ' AND archived_at IS NULL');
        $out = [];
        foreach (Database::all("SELECT id, name FROM workspaces WHERE $where ORDER BY name", $params) as $r) {
            $out[(int)$r['id']] = $r['name'];
        }
        return $out;
    }

    public static function visibleIds(array $user, bool $includeArchived = true): array
    {
        return array_keys(self::options($user, $includeArchived));
    }

    public static function today(array $ws): string
    {
        return Dates::today($ws['timezone'] ?? null);
    }
}
