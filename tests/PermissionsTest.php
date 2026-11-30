<?php
declare(strict_types=1);

namespace Tests;

use App\Services\PermissionService as P;

final class PermissionsTest extends TestCase
{
    private function u(string $role, array $ws = [5]): array
    {
        return ['id' => 1, 'role' => $role, 'is_active' => 1, 'workspace_ids' => $ws];
    }

    /** Expected matrix from section 4: ability => [admin, campaign_manager, team_member] on an ASSIGNED workspace. */
    private const MATRIX = [
        'workspace.view' => [1, 1, 1],
        'workspace.create' => [1, 0, 0],
        'workspace.edit' => [1, 1, 0],
        'workspace.archive' => [1, 0, 0],
        'target.manage' => [1, 0, 0],
        'campaign.manage' => [1, 1, 0],
        'campaign.status' => [1, 1, 1],
        'forecast.edit' => [1, 1, 0],
        'forecast.approve' => [1, 0, 0],
        'infra.manage' => [1, 1, 0],
        'infra.confirm' => [1, 1, 0],
        'leads.create' => [1, 1, 0],
        'leads.update' => [1, 1, 1],
        'daily.submit' => [1, 1, 1],
        'daily.correct' => [1, 1, 1],
        'meeting.manage' => [1, 1, 1],
        'backup.prepare' => [1, 1, 0],
        'backup.checklist' => [1, 1, 1],
        'backup.approve' => [1, 0, 0],
        'alert.ack' => [1, 1, 1],
        'alert.assign' => [1, 1, 0],
        'alert.dismiss' => [1, 1, 0],
        'task.manage' => [1, 1, 0],
        'task.update_own' => [1, 1, 1],
        'report.view' => [1, 1, 1],
        'export.csv' => [1, 1, 1],
        'history.view' => [1, 1, 1],
        'admin.users' => [1, 0, 0],
        'admin.settings' => [1, 0, 0],
        'admin.audit_full' => [1, 0, 0],
        'admin.backups' => [1, 0, 0],
    ];

    public function testMatrixAssignedWorkspace(): void
    {
        $roles = ['admin', 'campaign_manager', 'team_member'];
        foreach (self::MATRIX as $ability => $expect) {
            foreach ($roles as $i => $role) {
                $ws = in_array($ability, P::GLOBAL, true) ? null : 5;
                $this->assertSame((bool)$expect[$i], P::can($this->u($role), $ability, $ws), "$role $ability");
            }
        }
    }

    public function testUnassignedWorkspaceDenied(): void
    {
        foreach (self::MATRIX as $ability => $expect) {
            if (in_array($ability, P::GLOBAL, true)) {
                continue;
            }
            $this->assertSame((bool)$expect[0], P::can($this->u('admin', []), $ability, 99), "admin bypasses assignment: $ability");
            $this->assertFalse(P::can($this->u('campaign_manager', [5]), $ability, 99), "manager unassigned: $ability");
            $this->assertFalse(P::can($this->u('team_member', [5]), $ability, 99), "team member unassigned: $ability");
        }
    }

    public function testInactiveAndGuestDenied(): void
    {
        $this->assertFalse(P::can(null, 'workspace.view', 5));
        $this->assertFalse(P::can(['role' => 'admin', 'is_active' => 0, 'workspace_ids' => []], 'admin.settings'));
        $this->assertFalse(P::can($this->u('admin'), 'unknown.ability'));
    }

    public function testTeamMemberStatusRule(): void
    {
        $tm = $this->u('team_member');
        $this->assertTrue(P::canChangeCampaignStatus($tm, 5, 'active', 'paused', 'Client asked to pause'));
        $this->assertTrue(P::canChangeCampaignStatus($tm, 5, 'paused', 'active', 'Resuming'));
        $this->assertFalse(P::canChangeCampaignStatus($tm, 5, 'active', 'paused', ''), 'reason required');
        $this->assertFalse(P::canChangeCampaignStatus($tm, 5, 'draft', 'active', 'x'));
        $this->assertFalse(P::canChangeCampaignStatus($tm, 99, 'active', 'paused', 'x'), 'unassigned');
        $this->assertTrue(P::canChangeCampaignStatus($this->u('campaign_manager'), 5, 'draft', 'planning', null));
    }

    public function testTeamMemberCorrectionWindow(): void
    {
        $tm = $this->u('team_member');
        $this->assertTrue(P::canCorrectDaily($tm, 5, 1, '2026-03-07', '2026-03-10'));
        $this->assertFalse(P::canCorrectDaily($tm, 5, 1, '2026-03-06', '2026-03-10'), 'older than 3 days');
        $this->assertFalse(P::canCorrectDaily($tm, 5, 2, '2026-03-09', '2026-03-10'), 'not own record');
        $this->assertTrue(P::canCorrectDaily($this->u('campaign_manager'), 5, 2, '2026-01-01', '2026-03-10'));
    }

    public function testScopeSql(): void
    {
        [$sql, $params] = P::scope($this->u('team_member', [3, 7]));
        $this->assertSame('workspace_id IN (?,?)', $sql);
        $this->assertSame([3, 7], $params);
        $this->assertSame(['1=0', []], P::scope($this->u('team_member', [])));
        $this->assertSame(['1=1', []], P::scope($this->u('admin', [])));
    }
}
