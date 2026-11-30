<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\Response;
use App\Helpers\Dates;
use App\Services\AuditLogService;
use App\Services\BackupCampaignService;
use App\Services\CampaignHealthService;
use App\Services\CapacityService;
use App\Services\ExportService;
use App\Services\LeadInventoryService;
use App\Services\PermissionService;
use App\Services\ReportingPeriodService;
use App\Services\WorkspaceService;

final class WorkspaceController extends Controller
{
    public function index(): Response
    {
        [$where, $params] = PermissionService::scope($this->user, 'w.id');
        $q = $this->request->query;
        $show = (string)($q['show'] ?? 'current');
        if ($show === 'archived') {
            $where .= ' AND w.archived_at IS NOT NULL';
        } elseif ($show !== 'all') {
            $where .= ' AND w.archived_at IS NULL';
        }
        if (($s = trim((string)($q['q'] ?? ''))) !== '') {
            $where .= ' AND (w.name LIKE ? OR w.client_name LIKE ?)';
            $params[] = "%$s%";
            $params[] = "%$s%";
        }
        if (($st = (string)($q['status'] ?? '')) !== '') {
            $where .= ' AND w.status = ?';
            $params[] = $st;
        }
        if (($h = (string)($q['health'] ?? '')) !== '') {
            $where .= ' AND COALESCE(w.health_status, \'insufficient_data\') = ?';
            $params[] = $h;
        }
        if (($m = (int)($q['manager'] ?? 0)) > 0) {
            $where .= ' AND w.campaign_manager_id = ?';
            $params[] = $m;
        }
        $select = "SELECT w.*, u.name AS manager_name, u.is_active AS manager_active,
            (SELECT COUNT(*) FROM campaigns c WHERE c.workspace_id = w.id AND c.status = 'active') AS active_campaigns,
            (SELECT COUNT(*) FROM campaigns c WHERE c.workspace_id = w.id AND c.archived_at IS NULL) AS campaigns
            FROM workspaces w LEFT JOIN users u ON u.id = w.campaign_manager_id";
        $sort = ['name' => 'w.name', 'status' => 'w.status', 'health' => "FIELD(COALESCE(w.health_status,'insufficient_data'),'critical','at_risk','needs_attention','insufficient_data','not_started','on_track')", 'manager' => 'u.name', 'updated' => 'w.last_data_at'];
        if ($this->wantsCsv()) {
            $rows = $this->exportRows($select, $where, $params, 'w.name');
            return ExportService::csv('workspaces', [['Workspace', 'name'], ['Client', 'client_name'], ['Status', 'status'], ['Manager', 'manager_name'], ['Active campaigns', 'active_campaigns'],
                ['Billing cycle', fn($r) => $r['billing_cycle_type'] === 'custom' ? 'Custom (day ' . $r['billing_cycle_anchor_day'] . ')' : 'Calendar month'],
                ['Meeting source', 'meeting_source'], ['Health', fn($r) => CampaignHealthService::labelText($r['health_status'])], ['Projected', 'projected_meetings'], ['Last data', 'last_data_at'], ['Archived', 'archived_at']], $rows);
        }
        $page = $this->paginate($select, $where, $params, $sort, 'health');
        return $this->view('workspaces/index', ['pageTitle' => 'Workspaces', 'page' => $page, 'managers' => $this->users()]);
    }

    public function create(): Response
    {
        return $this->partial('workspaces/form', ['ws' => null, 'managers' => $this->users(), 'industries' => $this->lookups('industry')]);
    }

    public function store(): Response
    {
        $id = WorkspaceService::create($this->request->body, $this->user);
        return $this->done('Workspace created. Next: set the meeting commitment for the current cycle.', '/workspaces/' . $id);
    }

    public function edit(int $id): Response
    {
        $ws = WorkspaceService::find($id, $this->user, 'workspace.edit');
        return $this->partial('workspaces/form', ['ws' => $ws, 'managers' => $this->users(), 'industries' => $this->lookups('industry')]);
    }

    public function update(int $id): Response
    {
        WorkspaceService::update($id, $this->request->body, $this->user);
        return $this->done('Workspace saved.', '/workspaces/' . $id);
    }

    public function archive(int $id): Response
    {
        WorkspaceService::archive($id, $this->user);
        return $this->done('Workspace archived. It stays in reports and can be restored.', '/workspaces');
    }

    public function restore(int $id): Response
    {
        WorkspaceService::archive($id, $this->user, true);
        return $this->done('Workspace restored.', '/workspaces/' . $id);
    }

    public function targetForm(int $id): Response
    {
        $ws = WorkspaceService::find($id, $this->user, 'target.manage');
        ReportingPeriodService::ensureForWorkspace($ws);
        $current = ReportingPeriodService::current($ws);
        $periods = Database::all('SELECT * FROM workspace_reporting_periods WHERE workspace_id = ? ORDER BY period_start DESC LIMIT 18', [$id]);
        $sel = (int)($this->request->query['period'] ?? ($current['id'] ?? 0));
        return $this->partial('workspaces/target_form', ['ws' => $ws, 'periods' => $periods, 'selected' => $sel, 'existing' => $sel ? ReportingPeriodService::commitment($sel) : null]);
    }

    public function targetStore(int $id): Response
    {
        WorkspaceService::setTarget($id, $this->request->body, $this->user);
        return $this->done('Commitment saved. Earlier commitments are kept in history.', '/workspaces/' . $id);
    }

    public function usersUpdate(int $id): Response
    {
        WorkspaceService::setUsers($id, (array)($this->request->body['user_ids'] ?? []), $this->user);
        return $this->done('Workspace assignments saved.', '/workspaces/' . $id . '?tab=settings');
    }

    public function show(int $id): Response
    {
        $ws = WorkspaceService::find($id, $this->user);
        ReportingPeriodService::ensureForWorkspace($ws);
        $tab = (string)($this->request->query['tab'] ?? 'overview');
        $periodId = $this->request->intOrNull('period');
        $period = $periodId ? Database::one('SELECT * FROM workspace_reporting_periods WHERE id = ? AND workspace_id = ?', [$periodId, $id]) : null;
        $analysis = CampaignHealthService::analyzeWorkspace($ws, $period);
        // Keep the cache in sync when looking at the current period.
        if (!$period) {
            Database::run('UPDATE workspaces SET health_status = ?, health_score = ?, health_reason = ?, projected_meetings = ?, last_data_at = ?, health_calculated_at = UTC_TIMESTAMP() WHERE id = ?',
                [$analysis['health'], $analysis['score'], $analysis['worst_reason'] ? mb_substr($analysis['worst_reason'], 0, 500) : null, $analysis['projected'], $analysis['last_data_date'], $id]);
        }
        $today = Dates::today($ws['timezone']);
        $data = ['pageTitle' => $ws['name'], 'breadcrumbs' => [['Workspaces', '/workspaces'], [$ws['name'], null]], 'ws' => $ws, 'a' => $analysis, 'tab' => $tab, 'today' => $today,
            'periods' => ReportingPeriodService::all($id)];

        switch ($tab) {
            case 'campaigns':
                $data['campaigns'] = Database::all('SELECT c.*, u.name AS manager_name, u.is_active AS manager_active FROM campaigns c LEFT JOIN users u ON u.id = c.manager_id WHERE c.workspace_id = ? ORDER BY c.archived_at IS NOT NULL, FIELD(c.status,\'active\',\'paused\',\'scheduled\',\'ready_to_launch\') DESC, c.planned_launch_date DESC', [$id]);
                break;
            case 'leads':
                $data['leadBatches'] = Database::all('SELECT l.*, c.name AS campaign_name FROM lead_batches l LEFT JOIN campaigns c ON c.id = l.campaign_id WHERE l.workspace_id = ? ORDER BY l.archived_at IS NOT NULL, l.id DESC', [$id]);
                break;
            case 'infrastructure':
                $data['batches'] = Database::all('SELECT * FROM sending_batches WHERE workspace_id = ? ORDER BY archived_at IS NOT NULL, id DESC', [$id]);
                $data['allocations'] = Database::all("SELECT a.*, c.name AS campaign_name, b.batch_name FROM campaign_sending_allocations a JOIN campaigns c ON c.id = a.campaign_id JOIN sending_batches b ON b.id = a.batch_id WHERE b.workspace_id = ? ORDER BY a.status = 'released', a.start_date DESC", [$id]);
                break;
            case 'forecasts':
                $data['forecasts'] = Database::all('SELECT f.*, c.name AS campaign_name, s.meetings_booked, s.eligible_meetings, s.emails_sent, u.name AS approved_by_name FROM campaign_forecasts f JOIN campaigns c ON c.id = f.campaign_id
                    LEFT JOIN campaign_forecast_scenarios s ON s.forecast_id = f.id AND s.scenario = f.baseline_scenario LEFT JOIN users u ON u.id = f.approved_by WHERE c.workspace_id = ? ORDER BY c.name, f.version DESC', [$id]);
                break;
            case 'daily':
                $data['daily'] = Database::all('SELECT m.reporting_date, c.name AS campaign_name, m.campaign_id, m.total_emails_sent, m.unique_leads_contacted, m.unique_leads_replied, m.positive_replies, m.meetings_booked, m.entry_mode, u.name AS submitted_by_name, u.is_active AS submitted_active
                    FROM daily_campaign_metrics m JOIN campaigns c ON c.id = m.campaign_id LEFT JOIN users u ON u.id = m.submitted_by WHERE m.workspace_id = ? ORDER BY m.reporting_date DESC, c.name LIMIT 120', [$id]);
                break;
            case 'backups':
                $data['backups'] = Database::all("SELECT c.*, d.backup_status, d.id AS detail_id, d.planned_daily_volume, d.reserved_daily_capacity FROM campaigns c LEFT JOIN backup_campaign_details d ON d.campaign_id = c.id WHERE c.workspace_id = ? AND c.type = 'backup' ORDER BY c.id DESC", [$id]);
                foreach ($data['backups'] as &$b) {
                    $b['readiness'] = $b['detail_id'] ? BackupCampaignService::readiness(BackupCampaignService::checklistFor((int)$b['detail_id'])) : 0.0;
                }
                unset($b);
                break;
            case 'meetings':
                $data['meetingRows'] = Database::all('SELECT m.*, c.name AS campaign_name FROM meetings m JOIN campaigns c ON c.id = m.campaign_id WHERE m.workspace_id = ? ORDER BY m.booking_date DESC LIMIT 100', [$id]);
                break;
            case 'history':
                $data['history'] = Database::all('SELECT a.*, u.name AS user_name, u.is_active AS user_active FROM audit_logs a LEFT JOIN users u ON u.id = a.user_id WHERE a.workspace_id = ? ORDER BY a.id DESC LIMIT 100', [$id]);
                $data['targets'] = Database::all('SELECT t.*, p.label, u.name AS set_by_name, u.is_active AS set_by_active FROM workspace_targets t JOIN workspace_reporting_periods p ON p.id = t.reporting_period_id LEFT JOIN users u ON u.id = t.set_by WHERE t.workspace_id = ? ORDER BY t.id DESC', [$id]);
                break;
            case 'settings':
                $data['assigned'] = Database::all('SELECT u.id, u.name, u.is_active, r.name AS role_name FROM workspace_users wu JOIN users u ON u.id = wu.user_id JOIN roles r ON r.id = u.role_id WHERE wu.workspace_id = ? ORDER BY u.name', [$id]);
                $data['allUsers'] = Database::all("SELECT u.id, u.name, u.is_active, r.slug FROM users u JOIN roles r ON r.id = u.role_id WHERE r.slug <> 'admin' ORDER BY u.name");
                break;
            default:
                $data['capacity'] = CapacityService::summaryOn($today, [$id]);
                $data['lead'] = Database::one('SELECT COUNT(*) AS n, COALESCE(SUM(required_leads),0) AS required, COALESCE(SUM(leads_approved),0) AS approved, COALESCE(SUM(leads_uploaded),0) AS uploaded, COALESCE(SUM(leads_started),0) AS started FROM lead_batches WHERE workspace_id = ? AND archived_at IS NULL', [$id]);
                $data['openAlerts'] = Database::all("SELECT * FROM alerts WHERE workspace_id = ? AND status IN ('open','acknowledged','in_progress') ORDER BY FIELD(severity,'critical','warning','info'), id DESC LIMIT 8", [$id]);
        }
        return $this->view('workspaces/show', $data);
    }
}
