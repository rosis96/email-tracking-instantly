<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\HttpException;
use App\Core\Response;
use App\Helpers\Dates;
use App\Services\AuditLogService;
use App\Services\CapacityService;
use App\Services\ExportService;
use App\Services\PermissionService;
use App\Services\WorkspaceService;

final class InfrastructureController extends Controller
{
    private function scopedBatches(string $extraWhere = '1=1', array $extraParams = []): array
    {
        [$where, $params] = PermissionService::scope($this->user, 'b.workspace_id');
        if ($ws = $this->selectedWorkspaceId()) {
            $where .= ' AND b.workspace_id = ?';
            $params[] = $ws;
        }
        return Database::all("SELECT b.*, w.name AS workspace_name, u.name AS responsible_name, u.is_active AS responsible_active,
            (SELECT COALESCE(SUM(a.daily_slots),0) FROM campaign_sending_allocations a WHERE a.batch_id = b.id AND a.status <> 'released' AND a.is_backup_reservation = 0 AND a.start_date <= ? AND a.end_date >= ?) AS allocated_today,
            (SELECT COALESCE(SUM(a.daily_slots),0) FROM campaign_sending_allocations a WHERE a.batch_id = b.id AND a.status <> 'released' AND a.is_backup_reservation = 1 AND a.start_date <= ? AND a.end_date >= ?) AS reserved_today
            FROM sending_batches b JOIN workspaces w ON w.id = b.workspace_id LEFT JOIN users u ON u.id = b.responsible_user_id
            WHERE $where AND $extraWhere ORDER BY b.archived_at IS NOT NULL, w.name, b.batch_name", array_merge([Dates::today(), Dates::today(), Dates::today(), Dates::today()], $params, $extraParams));
    }

    public function index(): Response
    {
        $today = Dates::today();
        $show = (string)($this->request->query['show'] ?? 'current');
        $batches = $this->scopedBatches($show === 'all' ? '1=1' : "b.status <> 'archived' AND b.archived_at IS NULL");
        $hist = CapacityService::historyFor(array_map(static fn($b) => (int)$b['id'], $batches));
        foreach ($batches as &$b) {
            $b['_state'] = CapacityService::readinessState($b, $today);
            $b['_usable'] = CapacityService::isSendingDay($b, $today) ? CapacityService::usableCapacity($b, $today, $hist[(int)$b['id']] ?? []) : 0;
            $b['_planned'] = CapacityService::plannedCapacity($b, $today);
        }
        unset($b);
        if ($this->wantsCsv()) {
            return ExportService::csv('sending_batches', [['Workspace', 'workspace_name'], ['Batch', 'batch_name'], ['Infrastructure provider', 'infrastructure_provider'], ['Email provider', 'email_provider'],
                ['Domains', 'domains_count'], ['Accounts', 'accounts_count'], ['Active', 'active_count'], ['Warming', 'warming_count'], ['Disconnected', 'disconnected_count'],
                ['Current daily limit', 'current_daily_limit'], ['Warm-up end', fn($r) => CapacityService::warmupEndDate($r)], ['Status', 'status'], ['Readiness', fn($r) => $r['_state'][1]],
                ['Usable today', '_usable'], ['Allocated today', 'allocated_today'], ['Reserved today', 'reserved_today']], $batches);
        }
        [$scope, $params] = PermissionService::scope($this->user, 'b.workspace_id');
        if ($ws = $this->selectedWorkspaceId()) {
            $scope .= ' AND b.workspace_id = ?';
            $params[] = $ws;
        }
        $allocations = Database::all("SELECT a.*, c.name AS campaign_name, c.status AS campaign_status, b.batch_name, w.name AS workspace_name, b.workspace_id FROM campaign_sending_allocations a
            JOIN campaigns c ON c.id = a.campaign_id JOIN sending_batches b ON b.id = a.batch_id JOIN workspaces w ON w.id = b.workspace_id
            WHERE $scope AND (a.status <> 'released' OR a.end_date >= ?) ORDER BY a.status = 'released', a.start_date DESC LIMIT 300", array_merge($params, [Dates::addDays($today, -30)]));
        $ids = $this->selectedWorkspaceId() ? [$this->selectedWorkspaceId()] : WorkspaceService::visibleIds($this->user, false);
        return $this->view('infrastructure/index', ['pageTitle' => 'Sending Infrastructure', 'batches' => $batches, 'allocations' => $allocations, 'today' => $today,
            'summary' => CapacityService::summaryOn($today, $ids), 'scripts' => ['charts', 'infrastructure']]);
    }

    public function batchShow(int $id): Response
    {
        $b = Database::one('SELECT b.*, w.name AS workspace_name, u.name AS confirmed_by_name, r.name AS responsible_name FROM sending_batches b JOIN workspaces w ON w.id = b.workspace_id
            LEFT JOIN users u ON u.id = b.readiness_confirmed_by LEFT JOIN users r ON r.id = b.responsible_user_id WHERE b.id = ?', [$id]);
        $this->notFoundUnless($b);
        $this->authorize('workspace.view', (int)$b['workspace_id']);
        $today = Dates::today();
        $hist = Database::all('SELECT h.*, u.name AS user_name, u.is_active AS user_active FROM sending_batch_history h LEFT JOIN users u ON u.id = h.changed_by WHERE h.batch_id = ? ORDER BY h.effective_date DESC, h.id DESC', [$id]);
        $allocs = Database::all('SELECT a.*, c.name AS campaign_name FROM campaign_sending_allocations a JOIN campaigns c ON c.id = a.campaign_id WHERE a.batch_id = ? ORDER BY a.start_date DESC', [$id]);
        $series = CapacityService::series([$b], [$id => $hist], $allocs, $today, 60);
        return $this->view('infrastructure/batch', [
            'pageTitle' => $b['batch_name'], 'breadcrumbs' => [['Sending Infrastructure', '/infrastructure'], [$b['workspace_name'], '/workspaces/' . $b['workspace_id'] . '?tab=infrastructure'], [$b['batch_name'], null]],
            'b' => $b, 'history' => $hist, 'allocations' => $allocs, 'series' => $series, 'today' => $today, 'state' => CapacityService::readinessState($b, $today),
            'warm' => CapacityService::warmupProgress($b, $today), 'scripts' => ['charts', 'infrastructure'],
        ]);
    }

    public function batchForm(?int $id = null): Response
    {
        $b = $id ? Database::find('sending_batches', $id) : null;
        if ($id) {
            $this->notFoundUnless($b);
            $this->authorize('infra.manage', (int)$b['workspace_id']);
        }
        $ws = [];
        foreach (WorkspaceService::options($this->user) as $wid => $name) {
            if ($this->can('infra.manage', $wid)) {
                $ws[$wid] = $name;
            }
        }
        if (!$ws && !$b) {
            throw new HttpException(403);
        }
        return $this->partial('infrastructure/batch_form', ['b' => $b, 'workspaces' => $ws, 'selected' => $b['workspace_id'] ?? $this->selectedWorkspaceId(),
            'providers' => $this->lookups('infrastructure_provider'), 'emailProviders' => $this->lookups('email_provider'), 'users' => $this->users()]);
    }

    public function batchStore(?int $id = null): Response
    {
        $body = $this->request->body;
        if ($id) {
            $body['workspace_id'] = Database::value('SELECT workspace_id FROM sending_batches WHERE id = ?', [$id]);
        }
        $newId = CapacityService::saveBatch($id, $body, $this->user);
        return $this->done($id ? 'Batch saved. A history snapshot records the change from its effective date.' : 'Batch added. Confirm readiness after warm-up to count its capacity.', '/infrastructure/batches/' . $newId);
    }

    public function confirm(int $id): Response
    {
        CapacityService::confirmReadiness($id, $this->user, $this->request->str('reason') ?: null);
        return $this->done('Readiness confirmed. The batch now counts as usable capacity.', '/infrastructure/batches/' . $id);
    }

    public function allocationForm(?int $id = null): Response
    {
        $a = $id ? Database::find('campaign_sending_allocations', $id) : null;
        if ($id) {
            $this->notFoundUnless($a);
        }
        $wsId = $a ? (int)Database::value('SELECT workspace_id FROM sending_batches WHERE id = ?', [$a['batch_id']]) : $this->selectedWorkspaceId();
        if ($wsId) {
            $this->authorize('infra.manage', $wsId);
        }
        if ($wsId) {
            $cond = 'workspace_id = ?';
            $condParams = [$wsId];
        } else {
            [$cond, $condParams] = PermissionService::scope($this->user, 'workspace_id');
        }
        $campaigns = Database::all("SELECT c.id, c.name, c.type, w.name AS ws FROM campaigns c JOIN workspaces w ON w.id = c.workspace_id WHERE c.archived_at IS NULL AND c.status NOT IN ('completed','cancelled','archived') AND " . str_replace('workspace_id', 'c.workspace_id', $cond) . ' ORDER BY w.name, c.name LIMIT 1000', $condParams);
        $batches = Database::all("SELECT b.id, b.batch_name, b.status, w.name AS ws FROM sending_batches b JOIN workspaces w ON w.id = b.workspace_id WHERE b.archived_at IS NULL AND b.status NOT IN ('archived','disconnected') AND " . str_replace('workspace_id', 'b.workspace_id', $cond) . ' ORDER BY w.name, b.batch_name LIMIT 1000', $condParams);
        $cOpts = [];
        foreach ($campaigns as $c) {
            $cOpts[$c['id']] = $c['ws'] . ' — ' . $c['name'] . ($c['type'] === 'backup' ? ' (backup)' : '');
        }
        $bOpts = [];
        foreach ($batches as $b) {
            $bOpts[$b['id']] = $b['ws'] . ' — ' . $b['batch_name'] . ' (' . humanize($b['status']) . ')';
        }
        return $this->partial('infrastructure/allocation_form', ['a' => $a, 'campaigns' => $cOpts, 'batches' => $bOpts, 'campaign' => $this->request->intOrNull('campaign')]);
    }

    public function allocationStore(?int $id = null): Response
    {
        $r = CapacityService::saveAllocation($id, $this->request->body, $this->user);
        $wid = (int)Database::value('SELECT b.workspace_id FROM campaign_sending_allocations a JOIN sending_batches b ON b.id = a.batch_id WHERE a.id = ?', [$r['id']]);
        \App\Services\AlertService::afterSave($wid);
        return $this->done($r['conflict'] ? 'Saved with an administrator override (audit-logged).' : 'Allocation saved.', '/infrastructure');
    }

    public function warmup(): Response
    {
        $today = Dates::today();
        $batches = $this->scopedBatches("b.status <> 'archived' AND b.archived_at IS NULL");
        $filter = (string)($this->request->query['filter'] ?? 'all');
        $weekEnd = Dates::addDays(Dates::weekStart($today), 6);
        $rows = [];
        foreach ($batches as $b) {
            [$key, $label, $color] = CapacityService::readinessState($b, $today);
            $prog = CapacityService::warmupProgress($b, $today);
            $end = CapacityService::warmupEndDate($b);
            $cat = [
                'warming' => $key === 'warming',
                'ready_week' => $key === 'warming' && $end !== null && $end <= $weekEnd,
                'overdue' => $prog['overdue_days'] > 0 && $key !== 'confirmation_required',
                'confirmation' => $key === 'confirmation_required',
                'ready' => $key === 'ready',
                'active' => $key === 'active',
            ];
            if ($filter !== 'all' && empty($cat[$filter])) {
                continue;
            }
            $rows[] = $b + ['_state' => [$key, $label, $color], '_prog' => $prog, '_end' => $end];
        }
        // Launches at risk: campaigns with a planned launch that depend on a batch that is not ready by then.
        [$scope, $params] = PermissionService::scope($this->user, 'c.workspace_id');
        $atRisk = Database::all("SELECT c.id, c.name, c.planned_launch_date, w.name AS workspace_name, b.id AS batch_id, b.batch_name, b.status AS batch_status, b.readiness_confirmed_at,
                COALESCE(b.actual_warmup_end_date, b.planned_warmup_end_date) AS warm_end
            FROM campaigns c JOIN workspaces w ON w.id = c.workspace_id JOIN campaign_sending_allocations a ON a.campaign_id = c.id AND a.status <> 'released'
            JOIN sending_batches b ON b.id = a.batch_id
            WHERE $scope AND c.actual_launch_date IS NULL AND c.status NOT IN ('cancelled','archived','completed') AND c.planned_launch_date IS NOT NULL
              AND (b.readiness_confirmed_at IS NULL OR b.status NOT IN ('ready_to_send','active'))
              AND (COALESCE(b.actual_warmup_end_date, b.planned_warmup_end_date) IS NULL OR COALESCE(b.actual_warmup_end_date, b.planned_warmup_end_date) >= ? OR b.readiness_confirmed_at IS NULL)
            ORDER BY c.planned_launch_date LIMIT 100", array_merge($params, [Dates::addDays($today, -365)]));
        return $this->view('warmup/index', ['pageTitle' => 'Warm-up Tracker', 'rows' => $rows, 'filter' => $filter, 'today' => $today, 'atRisk' => $atRisk]);
    }
}
