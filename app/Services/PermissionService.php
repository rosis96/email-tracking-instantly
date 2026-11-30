<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\HttpException;

/**
 * Role + workspace-assignment permission gate (section 4).
 *
 * A user array must contain: id, role (admin|campaign_manager|team_member), workspace_ids (int[]).
 * Admins bypass workspace assignment. Abilities flagged "global" never take a workspace.
 */
final class PermissionService
{
    public const ROLES = ['admin', 'campaign_manager', 'team_member'];

    /** ability => roles allowed. Workspace-scoped unless listed in GLOBAL. */
    public const MATRIX = [
        'workspace.view' => ['admin', 'campaign_manager', 'team_member'],
        'workspace.create' => ['admin'],
        'workspace.edit' => ['admin', 'campaign_manager'],
        'workspace.archive' => ['admin'],
        'target.manage' => ['admin'],
        'campaign.manage' => ['admin', 'campaign_manager'],
        'campaign.status' => ['admin', 'campaign_manager', 'team_member'], // team member: Active <-> Paused only (CampaignService)
        'campaign.status.any' => ['admin', 'campaign_manager'],
        'forecast.edit' => ['admin', 'campaign_manager'],
        'forecast.approve' => ['admin'],
        'infra.manage' => ['admin', 'campaign_manager'],
        'infra.confirm' => ['admin', 'campaign_manager'],
        'leads.create' => ['admin', 'campaign_manager'],
        'leads.update' => ['admin', 'campaign_manager', 'team_member'],
        'leads.reuse' => ['admin'],
        'daily.submit' => ['admin', 'campaign_manager', 'team_member'],
        'daily.correct' => ['admin', 'campaign_manager', 'team_member'], // team member: own records within 3 days
        'daily.correct.any' => ['admin', 'campaign_manager'],
        'meeting.manage' => ['admin', 'campaign_manager', 'team_member'],
        'backup.prepare' => ['admin', 'campaign_manager'],
        'backup.checklist' => ['admin', 'campaign_manager', 'team_member'],
        'backup.approve' => ['admin'],
        'backup.activate' => ['admin', 'campaign_manager'],
        'alert.ack' => ['admin', 'campaign_manager', 'team_member'],
        'alert.assign' => ['admin', 'campaign_manager'],
        'alert.dismiss' => ['admin', 'campaign_manager'],
        'task.manage' => ['admin', 'campaign_manager'],
        'task.update_own' => ['admin', 'campaign_manager', 'team_member'],
        'report.view' => ['admin', 'campaign_manager', 'team_member'],
        'export.csv' => ['admin', 'campaign_manager', 'team_member'],
        'history.view' => ['admin', 'campaign_manager', 'team_member'],
        'audit.view' => ['admin', 'campaign_manager', 'team_member'], // scoped to own workspaces for non-admins
        'admin.users' => ['admin'],
        'admin.settings' => ['admin'],
        'admin.audit_full' => ['admin'],
        'admin.backups' => ['admin'],
        'admin.override' => ['admin'],
        'calendar.manage' => ['admin', 'campaign_manager'],
    ];

    /** Abilities that are not tied to a workspace. */
    public const GLOBAL = ['workspace.create', 'admin.users', 'admin.settings', 'admin.audit_full', 'admin.backups', 'admin.override', 'leads.reuse'];

    public static function can(?array $user, string $ability, ?int $workspaceId = null): bool
    {
        if ($user === null || empty($user['is_active'] ?? 1)) {
            return false;
        }
        $role = $user['role'] ?? '';
        $allowed = self::MATRIX[$ability] ?? null;
        if ($allowed === null || !in_array($role, $allowed, true)) {
            return false;
        }
        if ($role === 'admin') {
            return true;
        }
        if ($workspaceId === null || in_array($ability, self::GLOBAL, true)) {
            return true;
        }
        return in_array($workspaceId, array_map('intval', $user['workspace_ids'] ?? []), true);
    }

    public static function authorize(?array $user, string $ability, ?int $workspaceId = null): void
    {
        if (!self::can($user, $ability, $workspaceId)) {
            throw new HttpException(403);
        }
    }

    public static function isAdmin(?array $user): bool
    {
        return ($user['role'] ?? '') === 'admin';
    }

    /**
     * SQL fragment restricting a workspace_id column to the user's workspaces.
     * Returns ["1=1", []] for admins.
     */
    public static function scope(array $user, string $column = 'workspace_id'): array
    {
        if (self::isAdmin($user)) {
            return ['1=1', []];
        }
        $ids = array_map('intval', $user['workspace_ids'] ?? []);
        if (!$ids) {
            return ['1=0', []];
        }
        return [$column . ' IN ' . Database::in($ids), $ids];
    }

    /** Team member may change a campaign only between Active and Paused, with a reason. */
    public static function canChangeCampaignStatus(array $user, int $workspaceId, string $from, string $to, ?string $reason): bool
    {
        if (self::can($user, 'campaign.status.any', $workspaceId)) {
            return true;
        }
        if (!self::can($user, 'campaign.status', $workspaceId)) {
            return false;
        }
        $pair = [$from, $to];
        return ($pair === ['active', 'paused'] || $pair === ['paused', 'active']) && trim((string)$reason) !== '';
    }

    /** Team member may correct own daily records within 3 days. */
    public static function canCorrectDaily(array $user, int $workspaceId, ?int $submittedBy, string $reportingDate, string $today): bool
    {
        if (self::can($user, 'daily.correct.any', $workspaceId)) {
            return true;
        }
        if (!self::can($user, 'daily.correct', $workspaceId)) {
            return false;
        }
        $age = (int)((strtotime($today) - strtotime($reportingDate)) / 86400);
        return $submittedBy !== null && (int)$submittedBy === (int)$user['id'] && $age <= 3;
    }
}
