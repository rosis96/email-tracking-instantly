<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\HttpException;
use App\Core\Response;
use App\Services\ExportService;
use App\Services\LeadInventoryService;
use App\Services\PermissionService;
use App\Services\WorkspaceService;

final class LeadController extends Controller
{
    public function index(): Response
    {
        [$where, $params] = PermissionService::scope($this->user, 'l.workspace_id');
        if ($ws = $this->selectedWorkspaceId()) {
            $where .= ' AND l.workspace_id = ?';
            $params[] = $ws;
        }
        $q = $this->request->query;
        if (($q['show'] ?? 'current') !== 'all') {
            $where .= " AND l.archived_at IS NULL AND l.status <> 'archived'";
        }
        if (($st = (string)($q['status'] ?? '')) !== '') {
            $where .= ' AND l.status = ?';
            $params[] = $st;
        }
        if (($s = trim((string)($q['q'] ?? ''))) !== '') {
            $where .= ' AND (l.batch_name LIKE ? OR l.lead_source LIKE ? OR l.industry LIKE ?)';
            array_push($params, "%$s%", "%$s%", "%$s%");
        }
        $select = 'SELECT l.*, w.name AS workspace_name, c.name AS campaign_name, u.name AS assigned_name, u.is_active AS assigned_active,
            (SELECT COALESCE(SUM(x.leads_allocated),0) FROM lead_batch_allocations x WHERE x.lead_batch_id = l.id) AS allocated
            FROM lead_batches l JOIN workspaces w ON w.id = l.workspace_id LEFT JOIN campaigns c ON c.id = l.campaign_id LEFT JOIN users u ON u.id = l.assigned_user_id';
        if ($this->wantsCsv()) {
            $rows = $this->exportRows($select, $where, $params, 'w.name, l.batch_name');
            $cols = [['Workspace', 'workspace_name'], ['Batch', 'batch_name'], ['Campaign', 'campaign_name'], ['Status', 'status'], ['Source', 'lead_source'], ['Deadline', 'preparation_deadline'], ['Required', 'required_leads']];
            foreach (LeadInventoryService::STAGES as $k => $l) {
                $cols[] = [$l, $k];
            }
            return ExportService::csv('lead_batches', $cols, $rows);
        }
        $page = $this->paginate($select, $where, $params, ['name' => 'l.batch_name', 'workspace' => 'w.name', 'deadline' => 'l.preparation_deadline', 'status' => 'l.status', 'approved' => 'l.leads_approved'], 'deadline');
        foreach ($page['rows'] as &$r) {
            $r['_m'] = LeadInventoryService::metrics($r);
        }
        unset($r);
        [$s2, $p2] = PermissionService::scope($this->user, 'workspace_id');
        $totals = Database::one("SELECT COUNT(*) AS n, COALESCE(SUM(required_leads),0) AS required, COALESCE(SUM(leads_approved),0) AS approved, COALESCE(SUM(leads_uploaded),0) AS uploaded,
            COALESCE(SUM(leads_started),0) AS started, COALESCE(SUM(leads_enriched),0) AS enriched FROM lead_batches WHERE $s2 AND archived_at IS NULL" . ($this->selectedWorkspaceId() ? ' AND workspace_id = ' . (int)$this->selectedWorkspaceId() : ''), $p2);
        return $this->view('leads/index', ['pageTitle' => 'Lead Inventory', 'page' => $page, 'totals' => $totals]);
    }

    public function show(int $id): Response
    {
        $l = Database::one('SELECT l.*, w.name AS workspace_name, c.name AS campaign_name, u.name AS assigned_name FROM lead_batches l JOIN workspaces w ON w.id = l.workspace_id LEFT JOIN campaigns c ON c.id = l.campaign_id LEFT JOIN users u ON u.id = l.assigned_user_id WHERE l.id = ?', [$id]);
        $this->notFoundUnless($l);
        $this->authorize('workspace.view', (int)$l['workspace_id']);
        return $this->view('leads/show', [
            'pageTitle' => $l['batch_name'], 'breadcrumbs' => [['Lead Inventory', '/leads'], [$l['workspace_name'], '/workspaces/' . $l['workspace_id'] . '?tab=leads'], [$l['batch_name'], null]],
            'l' => $l, 'm' => LeadInventoryService::metrics($l),
            'allocations' => Database::all('SELECT a.*, c.name AS campaign_name, u.name AS approved_by_name FROM lead_batch_allocations a JOIN campaigns c ON c.id = a.campaign_id LEFT JOIN users u ON u.id = a.approved_by WHERE a.lead_batch_id = ? ORDER BY a.id DESC', [$id]),
            'updates' => Database::all('SELECT p.*, u.name AS user_name, u.is_active AS user_active FROM lead_preparation_updates p LEFT JOIN users u ON u.id = p.submitted_by WHERE p.lead_batch_id = ? ORDER BY p.id DESC LIMIT 50', [$id]),
        ]);
    }

    public function form(?int $id = null): Response
    {
        $l = $id ? Database::find('lead_batches', $id) : null;
        if ($id) {
            $this->notFoundUnless($l);
            $this->authorize('leads.update', (int)$l['workspace_id']);
        }
        $wsOpts = [];
        foreach (WorkspaceService::options($this->user) as $wid => $n) {
            if ($this->can('leads.create', $wid)) {
                $wsOpts[$wid] = $n;
            }
        }
        if (!$l && !$wsOpts) {
            throw new HttpException(403);
        }
        $wsId = $l ? (int)$l['workspace_id'] : $this->selectedWorkspaceId();
        $campaigns = [];
        $rows = $wsId ? Database::all('SELECT id, name FROM campaigns WHERE workspace_id = ? AND archived_at IS NULL ORDER BY name', [$wsId])
            : Database::all('SELECT c.id, CONCAT(w.name, \' — \', c.name) AS name FROM campaigns c JOIN workspaces w ON w.id = c.workspace_id WHERE c.archived_at IS NULL AND c.workspace_id IN ' . Database::in(array_keys($wsOpts)) . ' ORDER BY w.name, c.name', array_keys($wsOpts));
        foreach ($rows as $r) {
            $campaigns[$r['id']] = $r['name'];
        }
        $countsOnly = $l && !$this->can('leads.create', (int)$l['workspace_id']);
        return $this->partial('leads/form', ['l' => $l, 'workspaces' => $wsOpts, 'selected' => $wsId, 'campaigns' => $campaigns, 'campaign' => $this->request->intOrNull('campaign'),
            'sources' => $this->lookups('lead_source'), 'industries' => $this->lookups('industry'), 'users' => $this->users(), 'countsOnly' => $countsOnly]);
    }

    public function store(?int $id = null): Response
    {
        $body = $this->request->body;
        if ($id) {
            $existing = Database::find('lead_batches', $id);
            $this->notFoundUnless($existing);
            $body['workspace_id'] = $existing['workspace_id'];
            if (!$this->can('leads.create', (int)$existing['workspace_id'])) {
                // Team members: counts only — keep the non-count fields as they are.
                foreach (['campaign_id', 'batch_name', 'industry', 'geography', 'lead_source', 'assigned_user_id', 'preparation_deadline', 'required_leads', 'required_enriched', 'planned_daily_new_starts'] as $k) {
                    $body[$k] = $existing[$k];
                }
            }
        }
        $newId = LeadInventoryService::saveBatch($id, $body, $this->user);
        return $this->done($id ? 'Lead counts saved.' : 'Lead batch created.', '/leads/' . $newId);
    }

    public function allocateForm(int $id): Response
    {
        $l = Database::find('lead_batches', $id);
        $this->notFoundUnless($l);
        $this->authorize('leads.create', (int)$l['workspace_id']);
        $campaigns = [];
        foreach (Database::all("SELECT id, name FROM campaigns WHERE workspace_id = ? AND archived_at IS NULL AND status NOT IN ('completed','cancelled') ORDER BY name", [$l['workspace_id']]) as $c) {
            $campaigns[$c['id']] = $c['name'];
        }
        $allocated = (int)Database::value('SELECT COALESCE(SUM(leads_allocated),0) FROM lead_batch_allocations WHERE lead_batch_id = ?', [$id]);
        return $this->partial('leads/allocate_form', ['l' => $l, 'campaigns' => $campaigns, 'allocated' => $allocated]);
    }

    public function allocate(): Response
    {
        $id = LeadInventoryService::allocate($this->request->body, $this->user);
        $batchId = (int)Database::value('SELECT lead_batch_id FROM lead_batch_allocations WHERE id = ?', [$id]);
        return $this->done('Leads allocated to the campaign.', '/leads/' . $batchId);
    }
}
