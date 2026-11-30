<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\HttpException;
use App\Core\Response;
use App\Core\ValidationException;
use App\Helpers\Dates;
use App\Services\AuditLogService;
use App\Services\BackupCampaignService;
use App\Services\CampaignHealthService;
use App\Services\CampaignService;
use App\Services\ExportService;
use App\Services\PermissionService;
use App\Services\WorkspaceService;

final class CampaignController extends Controller
{
    public function index(): Response
    {
        [$where, $params] = PermissionService::scope($this->user, 'c.workspace_id');
        $q = $this->request->query;
        if ($ws = $this->selectedWorkspaceId()) {
            $where .= ' AND c.workspace_id = ?';
            $params[] = $ws;
        }
        $show = (string)($q['show'] ?? 'current');
        if ($show === 'archived') {
            $where .= ' AND c.archived_at IS NOT NULL';
        } elseif ($show !== 'all') {
            $where .= ' AND c.archived_at IS NULL';
        }
        foreach (['status' => 'c.status', 'type' => 'c.type', 'health' => "COALESCE(c.health_status,'insufficient_data')"] as $k => $col) {
            if (($v = (string)($q[$k] ?? '')) !== '') {
                $where .= " AND $col = ?";
                $params[] = $v;
            }
        }
        if (($m = (int)($q['manager'] ?? 0)) > 0) {
            $where .= ' AND c.manager_id = ?';
            $params[] = $m;
        }
        if (($s = trim((string)($q['q'] ?? ''))) !== '') {
            $where .= ' AND (c.name LIKE ? OR c.external_campaign_name LIKE ? OR w.name LIKE ?)';
            array_push($params, "%$s%", "%$s%", "%$s%");
        }
        $select = 'SELECT c.*, w.name AS workspace_name, u.name AS manager_name, u.is_active AS manager_active FROM campaigns c JOIN workspaces w ON w.id = c.workspace_id LEFT JOIN users u ON u.id = c.manager_id';
        $sort = ['name' => 'c.name', 'workspace' => 'w.name', 'status' => 'c.status', 'launch' => 'COALESCE(c.actual_launch_date, c.planned_launch_date)', 'end' => 'c.planned_end_date',
            'health' => "FIELD(COALESCE(c.health_status,'insufficient_data'),'critical','at_risk','needs_attention','insufficient_data','not_started','on_track')", 'projected' => 'c.projected_meetings'];
        if ($this->wantsCsv()) {
            $rows = $this->exportRows($select, $where, $params, 'w.name, c.name');
            return ExportService::csv('campaigns', [['Workspace', 'workspace_name'], ['Campaign', 'name'], ['Type', 'type'], ['Status', 'status'], ['Manager', 'manager_name'],
                ['Planned launch', 'planned_launch_date'], ['Actual launch', 'actual_launch_date'], ['Planned end', 'planned_end_date'], ['Industry', 'target_industry'], ['Segment', 'target_segment'],
                ['Geography', 'target_geography'], ['Projected eligible meetings', 'projected_meetings'], ['Health', fn($r) => CampaignHealthService::labelText($r['health_status'] ?: 'insufficient_data')], ['Health reason', 'health_reason']], $rows);
        }
        $page = $this->paginate($select, $where, $params, $sort, 'health');
        return $this->view('campaigns/index', ['pageTitle' => 'All Campaigns', 'page' => $page, 'managers' => $this->users()]);
    }

    public function create(): Response
    {
        $wsOpts = [];
        foreach (WorkspaceService::options($this->user) as $id => $name) {
            if ($this->can('campaign.manage', $id)) {
                $wsOpts[$id] = $name;
            }
        }
        if (!$wsOpts) {
            throw new HttpException(403, 'You cannot create campaigns in any workspace.');
        }
        return $this->partial('campaigns/form', ['c' => null, 'workspaces' => $wsOpts, 'selected' => $this->selectedWorkspaceId(), 'managers' => $this->users(),
            'industries' => $this->lookups('industry'), 'type' => (string)($this->request->query['type'] ?? 'primary')]);
    }

    public function store(): Response
    {
        $id = CampaignService::create($this->request->body, $this->user);
        return $this->done('Campaign created. Next: plan its forecast.', '/campaigns/' . $id);
    }

    public function edit(int $id): Response
    {
        $c = CampaignService::find($id, $this->user, 'campaign.manage');
        return $this->partial('campaigns/form', ['c' => $c, 'workspaces' => [(int)$c['workspace_id'] => $c['workspace_name']], 'selected' => (int)$c['workspace_id'],
            'managers' => $this->users(), 'industries' => $this->lookups('industry'), 'type' => $c['type']]);
    }

    public function update(int $id): Response
    {
        CampaignService::update($id, $this->request->body, $this->user);
        return $this->done('Campaign saved.', '/campaigns/' . $id);
    }

    public function statusForm(int $id): Response
    {
        $c = CampaignService::find($id, $this->user, 'campaign.status');
        $statuses = $this->can('campaign.status.any', (int)$c['workspace_id']) ? CampaignService::STATUSES : array_values(array_intersect(['active', 'paused'], array_diff(['active', 'paused'], [$c['status']])));
        if ($c['type'] === 'backup') {
            $statuses = array_values(array_diff($statuses, ['active']));
        }
        return $this->partial('campaigns/status_form', ['c' => $c, 'statuses' => $statuses]);
    }

    public function status(int $id): Response
    {
        $c = CampaignService::find($id, $this->user, 'campaign.status');
        $to = $this->request->str('status');
        $reason = $this->request->str('reason') ?: null;
        $extra = [];
        $launch = $this->request->str('actual_launch_date');
        if ($to === 'active' && $launch !== '') {
            if (!Dates::isValid($launch)) {
                throw ValidationException::one('actual_launch_date', 'Enter a valid launch date.');
            }
            if ($launch > Dates::today($c['timezone'])) {
                throw ValidationException::one('actual_launch_date', 'The launch date cannot be in the future. Confirm the launch after it happens in Instantly.');
            }
            if (!$c['actual_launch_date']) {
                $extra['actual_launch_date'] = $launch;
            }
        }
        CampaignService::changeStatus($c, $to, $reason, $this->user, $extra);
        return $this->done('Status changed to ' . humanize($to) . '.', '/campaigns/' . $id);
    }

    public function exclusionStore(int $id): Response
    {
        $c = CampaignService::find($id, $this->user, 'campaign.manage');
        $n = CampaignService::addExclusions($c, $this->request->str('exclusion_from'), $this->request->str('exclusion_to') ?: $this->request->str('exclusion_from'), $this->request->str('type') ?: 'pause', $this->request->str('reason') ?: null, $this->user);
        return $this->done("$n sending day(s) excluded. They no longer count as elapsed or remaining days.", '/campaigns/' . $id . '#schedule');
    }

    public function exclusionDelete(int $id, int $eid): Response
    {
        $c = CampaignService::find($id, $this->user, 'campaign.manage');
        CampaignService::removeExclusion($c, $eid, $this->user);
        return $this->done('Exclusion removed.', '/campaigns/' . $id . '#schedule');
    }

    public function reviewStore(int $id): Response
    {
        $c = CampaignService::find($id, $this->user, 'campaign.manage');
        CampaignService::addReviewDate($c, $this->request->str('review_date'), $this->request->str('note') ?: null, $this->user);
        return $this->done('Review date added to the calendar.', '/campaigns/' . $id . '#schedule');
    }

    public function sequenceForm(int $id, ?int $sid = null): Response
    {
        $c = CampaignService::find($id, $this->user, 'campaign.manage');
        $s = $sid ? Database::one('SELECT * FROM campaign_sequences WHERE id = ? AND campaign_id = ?', [$sid, $id]) : null;
        $steps = $s ? Database::all('SELECT * FROM campaign_sequence_steps WHERE sequence_id = ? ORDER BY step_number', [$sid]) : [];
        return $this->partial('campaigns/sequence_form', ['c' => $c, 's' => $s, 'steps' => $steps]);
    }

    public function sequenceStore(int $id, ?int $sid = null): Response
    {
        $c = CampaignService::find($id, $this->user, 'campaign.manage');
        CampaignService::saveSequence($c, $sid, $this->request->body, $this->user);
        return $this->done('Sequence saved.', '/campaigns/' . $id . '#sequences');
    }

    public function stepStore(int $id, int $sid): Response
    {
        $c = CampaignService::find($id, $this->user, 'campaign.manage');
        CampaignService::saveStep($c, $sid, $this->request->body, $this->user);
        return $this->done('Step saved.', '/campaigns/' . $id . '#sequences');
    }

    public function show(int $id): Response
    {
        $c = CampaignService::find($id, $this->user);
        $a = CampaignHealthService::analyzeCampaign($c);
        Database::run('UPDATE campaigns SET health_status = ?, health_score = ?, health_reason = ?, projected_meetings = ?, health_calculated_at = UTC_TIMESTAMP() WHERE id = ?',
            [$a['health'], $a['score'], $a['worst_reason'] ? mb_substr($a['worst_reason'], 0, 500) : null, $a['projected_eligible'], $id]);
        $ws = Database::find('workspaces', (int)$c['workspace_id']);
        return $this->view('campaigns/show', [
            'pageTitle' => $c['name'],
            'breadcrumbs' => [['Workspaces', '/workspaces'], [$c['workspace_name'], '/workspaces/' . $c['workspace_id']], ['Campaigns', '/workspaces/' . $c['workspace_id'] . '?tab=campaigns'], [$c['name'], null]],
            'c' => $c, 'a' => $a, 'ws' => $ws,
            'sequences' => Database::all('SELECT * FROM campaign_sequences WHERE campaign_id = ? ORDER BY id', [$id]),
            'steps' => Database::all('SELECT st.* FROM campaign_sequence_steps st JOIN campaign_sequences s ON s.id = st.sequence_id WHERE s.campaign_id = ? ORDER BY st.sequence_id, st.step_number', [$id]),
            'allocations' => Database::all('SELECT a.*, b.batch_name, b.status AS batch_status FROM campaign_sending_allocations a JOIN sending_batches b ON b.id = a.batch_id WHERE a.campaign_id = ? ORDER BY a.start_date', [$id]),
            'leadBatches' => Database::all('SELECT l.*, (SELECT COALESCE(SUM(x.leads_allocated),0) FROM lead_batch_allocations x WHERE x.lead_batch_id = l.id AND x.campaign_id = ?) AS allocated_here FROM lead_batches l
                WHERE l.campaign_id = ? OR l.id IN (SELECT lead_batch_id FROM lead_batch_allocations WHERE campaign_id = ?) ORDER BY l.id', [$id, $id, $id]),
            'daily' => Database::all('SELECT m.*, u.name AS submitted_by_name, u.is_active AS submitted_active FROM daily_campaign_metrics m LEFT JOIN users u ON u.id = m.submitted_by WHERE m.campaign_id = ? ORDER BY m.reporting_date DESC LIMIT 60', [$id]),
            'statusHistory' => Database::all('SELECT h.*, u.name AS user_name, u.is_active AS user_active FROM campaign_status_history h LEFT JOIN users u ON u.id = h.changed_by WHERE h.campaign_id = ? ORDER BY h.id DESC', [$id]),
            'exclusions' => Database::all('SELECT * FROM campaign_sending_exclusions WHERE campaign_id = ? ORDER BY exclusion_date', [$id]),
            'reviews' => Database::all('SELECT * FROM campaign_review_dates WHERE campaign_id = ? ORDER BY review_date', [$id]),
            'audit' => AuditLogService::historyFor('campaign', $id, 40),
            'backup' => $c['type'] === 'backup' ? BackupCampaignService::detailFor($id) : null,
        ]);
    }
}
