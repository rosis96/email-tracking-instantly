<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\HttpException;
use App\Core\Response;
use App\Core\Validator;
use App\Helpers\Num;
use App\Services\CampaignService;
use App\Services\ExportService;
use App\Services\MeetingService;
use App\Services\PermissionService;
use App\Services\ReportingPeriodService;
use App\Services\WorkspaceService;

/** Meeting Performance. The workspace meeting_source decides records vs aggregate counts; never both. */
final class MeetingController extends Controller
{
    public function index(): Response
    {
        $selected = $this->selectedWorkspaceId();
        $ids = $selected ? [$selected] : WorkspaceService::visibleIds($this->user, false);
        $totals = ['booked' => 0, 'upcoming' => 0, 'attended' => 0, 'no_shows' => 0, 'cancelled' => 0, 'qualified' => 0, 'unqualified' => 0, 'due' => 0, 'commitment' => 0, 'eligible' => 0];
        $reportedAny = ['booked' => false];
        $sources = [];
        $perWs = [];
        foreach (array_slice($ids, 0, 200) as $wid) {
            $ws = Database::find('workspaces', (int)$wid);
            if (!$ws) {
                continue;
            }
            $period = ReportingPeriodService::current($ws);
            $cids = array_map('intval', Database::column('SELECT id FROM campaigns WHERE workspace_id = ?', [(int)$wid]));
            $c = $period ? MeetingService::counts($ws, $cids, $period['period_start'], $period['period_end'], (int)$period['id']) : MeetingService::counts($ws, $cids, null, null);
            if ($ws['meeting_source'] === 'aggregate') {
                // Upcoming is only known from records; aggregate mode has no scheduled dates.
                $c['upcoming'] = null;
            }
            $t = $period ? ReportingPeriodService::commitment((int)$period['id']) : null;
            $type = $t['commitment_type'] ?? 'booked';
            $eligible = MeetingService::eligible($c, $type);
            foreach (['booked', 'upcoming', 'attended', 'no_shows', 'cancelled', 'qualified', 'unqualified', 'due'] as $k) {
                if (($c[$k] ?? null) !== null) {
                    $totals[$k] += (int)$c[$k];
                    $reportedAny[$k] = true;
                }
            }
            if ($t) {
                $totals['commitment'] += (int)$t['meeting_commitment'];
                $totals['eligible'] += (float)($eligible ?? 0);
            }
            $sources[$ws['meeting_source']][] = $ws['name'];
            $perWs[] = ['ws' => $ws, 'period' => $period, 'counts' => $c, 'commitment' => $t, 'eligible' => $eligible];
        }
        $totals['attendance_rate'] = Num::safeDiv($totals['attended'], $totals['due']);
        $totals['qualification_rate'] = Num::safeDiv($totals['qualified'], $totals['attended']);
        $totals['remaining'] = max(0, $totals['commitment'] - $totals['eligible']);

        // Meeting records table (scoped).
        [$where, $params] = PermissionService::scope($this->user, 'm.workspace_id');
        if ($selected) {
            $where .= ' AND m.workspace_id = ?';
            $params[] = $selected;
        }
        $q = $this->request->query;
        if (in_array($q['status'] ?? '', MeetingService::STATUSES, true)) {
            $where .= ' AND m.status = ?';
            $params[] = $q['status'];
        }
        if (is_numeric($q['campaign'] ?? null)) {
            $where .= ' AND m.campaign_id = ?';
            $params[] = (int)$q['campaign'];
        }
        if (($s = trim((string)($q['q'] ?? ''))) !== '') {
            $where .= ' AND (m.prospect_name LIKE ? OR m.prospect_company LIKE ?)';
            $params[] = "%$s%";
            $params[] = "%$s%";
        }
        $select = 'SELECT m.*, w.name AS workspace_name, w.meeting_source, c.name AS campaign_name, c.status AS campaign_status, u.name AS owner_name, u.is_active AS owner_active
            FROM meetings m JOIN workspaces w ON w.id = m.workspace_id JOIN campaigns c ON c.id = m.campaign_id LEFT JOIN users u ON u.id = m.owner_id';
        if ($this->wantsCsv()) {
            $this->authorize('export.csv', $selected);
            return ExportService::csv('meetings', [
                ['Workspace', 'workspace_name'], ['Campaign', 'campaign_name'], ['Prospect', 'prospect_name'], ['Company', 'prospect_company'], ['Title', 'prospect_title'],
                ['Booking date', 'booking_date'], ['Scheduled date', 'scheduled_date'], ['Status', 'status'], ['Qualification', 'qualification'],
                ['Reschedules', 'reschedule_count'], ['Owner', 'owner_name'], ['Notes', 'notes'],
            ], $this->exportRows($select, $where, $params, 'm.booking_date DESC'));
        }
        $page = $this->paginate($select, $where, $params, ['booking' => 'm.booking_date', 'scheduled' => 'm.scheduled_date', 'prospect' => 'm.prospect_name', 'status' => 'm.status'], 'booking', 'desc',
            "SELECT COUNT(*) FROM meetings m WHERE $where");
        return $this->view('meetings/index', [
            'pageTitle' => 'Meeting Performance', 'totals' => $totals, 'reportedAny' => $reportedAny, 'sources' => $sources, 'perWs' => $perWs,
            'page' => $page, 'campaigns' => CampaignService::options($this->user, $selected), 'selected' => $selected,
            'canCreate' => $selected ? $this->can('meeting.manage', $selected) : (bool)$ids,
        ]);
    }

    public function form(?int $id = null): Response
    {
        $m = null;
        if ($id) {
            $m = Database::one('SELECT m.*, w.meeting_source, c.name AS campaign_name FROM meetings m JOIN workspaces w ON w.id = m.workspace_id JOIN campaigns c ON c.id = m.campaign_id WHERE m.id = ?', [$id]);
            $this->notFoundUnless($m);
            $this->authorize('meeting.manage', (int)$m['workspace_id']);
        }
        $campaigns = array_filter(CampaignService::options($this->user, $this->selectedWorkspaceId()), fn($n, $cid) => $this->can('meeting.manage', (int)Database::value('SELECT workspace_id FROM campaigns WHERE id = ?', [$cid])), ARRAY_FILTER_USE_BOTH);
        $periods = $m ? ReportingPeriodService::all((int)$m['workspace_id']) : [];
        $history = $m ? Database::all('SELECT h.*, u.name AS user_name FROM meeting_status_history h LEFT JOIN users u ON u.id = h.changed_by WHERE h.meeting_id = ? ORDER BY h.id DESC', [$id]) : [];
        return $this->partial('meetings/form', ['m' => $m, 'campaigns' => $campaigns, 'users' => $this->users(), 'periods' => $periods, 'history' => $history,
            'campaignId' => $this->request->intOrNull('campaign')]);
    }

    public function store(?int $id = null): Response
    {
        $quick = (string)($this->request->body['quick'] ?? '') === '1';
        $rules = [
            'prospect_name' => ($quick ? '' : 'required|') . 'string|max:190', 'prospect_company' => 'string|max:190', 'prospect_title' => 'string|max:190',
            'scheduled_date' => 'date', 'status' => ($quick ? '' : 'required|') . 'in:' . implode(',', MeetingService::STATUSES),
            'qualification' => 'in:pending,qualified,unqualified', 'owner_id' => 'int|min:1', 'notes' => 'string|max:5000',
            'reporting_period_id' => 'int|min:1', 'reason' => 'string|max:1000',
        ];
        if (!$id) {
            $rules += ['campaign_id' => 'required|int|min:1', 'booking_date' => 'required|date'];
        }
        $d = Validator::validate($this->request->body, $rules);
        if (!$id) {
            if ($d['scheduled_date'] && $d['scheduled_date'] < $d['booking_date']) {
                throw \App\Core\ValidationException::one('scheduled_date', 'The meeting cannot be scheduled before it was booked.');
            }
            MeetingService::create(array_filter($d, static fn($v) => $v !== null), $this->user);
            $wid = (int)Database::value('SELECT workspace_id FROM campaigns WHERE id = ?', [$d['campaign_id']]);
            \App\Services\AlertService::afterSave($wid);
            return $this->done('Meeting recorded.');
        }
        $m = Database::find('meetings', $id);
        if (!$m) {
            throw new HttpException(404);
        }
        if ($d['scheduled_date'] && $d['scheduled_date'] < $m['booking_date']) {
            throw \App\Core\ValidationException::one('scheduled_date', 'The meeting cannot be scheduled before it was booked.');
        }
        if ($d['reporting_period_id'] && !Database::value('SELECT id FROM workspace_reporting_periods WHERE id = ? AND workspace_id = ?', [$d['reporting_period_id'], (int)$m['workspace_id']])) {
            throw \App\Core\ValidationException::one('reporting_period_id', 'Choose a period of this workspace.');
        }
        MeetingService::update($id, array_filter($d, static fn($v) => $v !== null), $this->user);
        \App\Services\AlertService::afterSave((int)$m['workspace_id']);
        return $this->done('Meeting updated.');
    }
}
