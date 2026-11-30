<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\HttpException;
use App\Core\Response;
use App\Core\Validator;
use App\Helpers\Dates;
use App\Services\BackupCampaignService;
use App\Services\CampaignHealthService;
use App\Services\CampaignService;
use App\Services\PermissionService;
use App\Services\SettingsService;
use App\Services\WorkspaceService;

final class BackupController extends Controller
{
    public function index(): Response
    {
        [$where, $params] = PermissionService::scope($this->user, 'c.workspace_id');
        if ($ws = $this->selectedWorkspaceId()) {
            $where .= ' AND c.workspace_id = ?';
            $params[] = $ws;
        }
        $show = (string)($this->request->query['show'] ?? 'open');
        if ($show === 'open') {
            $where .= " AND c.archived_at IS NULL AND COALESCE(d.backup_status,'planned') NOT IN ('completed','cancelled')";
        }
        $rows = Database::all("SELECT c.*, w.name AS workspace_name, w.timezone AS ws_timezone, d.id AS detail_id, d.backup_status, d.related_primary_ids, d.backup_strategy, d.unique_leads_required, d.leads_ready_for_upload,
                d.copy_status, d.reserved_daily_capacity, d.planned_daily_volume, d.expected_meetings, d.decision_date, d.earliest_launch_date, d.recommendation, d.recommended_at,
                d.activation_approved_at, d.activated_at, ua.name AS approved_by_name, ul.name AS launched_by_name, ur.name AS responsible_name
            FROM campaigns c JOIN workspaces w ON w.id = c.workspace_id LEFT JOIN backup_campaign_details d ON d.campaign_id = c.id
            LEFT JOIN users ua ON ua.id = d.activation_approved_by LEFT JOIN users ul ON ul.id = d.activated_confirmed_by LEFT JOIN users ur ON ur.id = d.responsible_user_id
            WHERE c.type = 'backup' AND $where ORDER BY FIELD(COALESCE(d.backup_status,'planned'),'activation_recommended','approved','ready_to_launch') DESC, w.name, c.name LIMIT 200", $params);
        $primaryNames = [];
        foreach ($rows as &$r) {
            $r['_check'] = $r['detail_id'] ? BackupCampaignService::checklistFor((int)$r['detail_id']) : array_fill_keys(array_keys(BackupCampaignService::CHECKLIST), 0);
            $r['_readiness'] = BackupCampaignService::readiness($r['_check']);
            $r['_rec'] = $r['recommendation'] ? json_decode((string)$r['recommendation'], true) : null;
            $ids = json_decode((string)$r['related_primary_ids'], true) ?: [];
            $r['_primaries'] = $ids ? Database::all('SELECT id, name, health_status FROM campaigns WHERE id IN ' . Database::in($ids), $ids) : [];
        }
        unset($r);
        return $this->view('backups/index', ['pageTitle' => 'Backup Campaigns', 'rows' => $rows, 'show' => $show,
            'approvalRequired' => SettingsService::bool('workflow.backup_approval_required')]);
    }

    public function create(): Response
    {
        $ws = [];
        foreach (WorkspaceService::options($this->user) as $id => $name) {
            if ($this->can('backup.prepare', $id)) {
                $ws[$id] = $name;
            }
        }
        if (!$ws) {
            throw new HttpException(403);
        }
        $sel = $this->selectedWorkspaceId();
        $primaries = $sel ? Database::all("SELECT id, name FROM campaigns WHERE workspace_id = ? AND type <> 'backup' AND archived_at IS NULL ORDER BY name", [$sel]) : [];
        return $this->partial('backups/create', ['workspaces' => $ws, 'selected' => $sel, 'primaries' => $primaries, 'users' => $this->users()]);
    }

    public function store(): Response
    {
        $b = $this->request->body;
        $d = Validator::validate($b, ['workspace_id' => 'required|int|min:1', 'name' => 'required|string|max:190', 'planned_launch_date' => 'date', 'planned_end_date' => 'date|after_or_equal:planned_launch_date',
            'backup_strategy' => 'string|max:5000', 'planned_daily_volume' => 'int|min:0', 'decision_date' => 'date', 'responsible_user_id' => 'int|min:1', 'related_primary_ids' => 'array']);
        $this->authorize('backup.prepare', (int)$d['workspace_id']);
        $id = CampaignService::create(['workspace_id' => $d['workspace_id'], 'name' => $d['name'], 'type' => 'backup', 'priority' => 'high', 'status' => 'planning',
            'planned_launch_date' => $d['planned_launch_date'], 'planned_end_date' => $d['planned_end_date'], 'backup_decision_date' => $d['decision_date']], $this->user);
        BackupCampaignService::updateDetail($id, [
            'backup_strategy' => $d['backup_strategy'], 'planned_daily_volume' => (int)($d['planned_daily_volume'] ?? 0), 'decision_date' => $d['decision_date'],
            'responsible_user_id' => $d['responsible_user_id'], 'related_primary_ids' => $d['related_primary_ids'] ?? [],
        ], $this->user);
        return $this->done('Backup campaign created. Work through the checklist to make it ready.', '/backups?workspace=' . (int)$d['workspace_id'] . '#backup-' . $id);
    }

    private function backup(int $id, string $ability): array
    {
        $c = Database::find('campaigns', $id);
        if (!$c || $c['type'] !== 'backup') {
            throw new HttpException(404);
        }
        $this->authorize($ability, (int)$c['workspace_id']);
        return $c;
    }

    public function edit(int $id): Response
    {
        $c = $this->backup($id, 'backup.prepare');
        BackupCampaignService::ensureDetail($c, $this->user);
        $d = BackupCampaignService::detailFor($id);
        $primaries = Database::all("SELECT id, name FROM campaigns WHERE workspace_id = ? AND type <> 'backup' AND archived_at IS NULL ORDER BY name", [$c['workspace_id']]);
        return $this->partial('backups/edit', ['c' => $c, 'd' => $d, 'primaries' => $primaries, 'users' => $this->users(), 'related' => json_decode((string)$d['related_primary_ids'], true) ?: []]);
    }

    public function update(int $id): Response
    {
        $this->backup($id, 'backup.prepare');
        $d = Validator::validate($this->request->body, [
            'backup_strategy' => 'string|max:5000', 'unique_leads_required' => 'int|min:0', 'leads_sourced' => 'int|min:0', 'leads_verified' => 'int|min:0', 'leads_enriched' => 'int|min:0',
            'leads_ready_for_upload' => 'int|min:0', 'copy_status' => 'required|in:not_started,drafted,reviewed,approved', 'reserved_accounts' => 'int|min:0', 'reserved_daily_capacity' => 'int|min:0',
            'planned_daily_volume' => 'int|min:0', 'expected_reply_rate' => 'pct', 'expected_positive_ratio' => 'pct', 'expected_meeting_conversion' => 'pct', 'expected_meetings' => 'number|min:0',
            'reply_delay_days' => 'int|min:0', 'booking_delay_days' => 'int|min:0', 'preparation_deadline' => 'date', 'decision_date' => 'date', 'earliest_launch_date' => 'date',
            'planned_duration_days' => 'int|min:0', 'activation_criteria' => 'string|max:5000', 'responsible_user_id' => 'int|min:1',
            'backup_status' => 'required|in:planned,sourcing,verification,enrichment,copy_preparation,awaiting_infrastructure,ready_to_launch,completed,cancelled', 'related_primary_ids' => 'array',
        ]);
        foreach (['unique_leads_required', 'leads_sourced', 'leads_verified', 'leads_enriched', 'leads_ready_for_upload', 'reserved_accounts', 'reserved_daily_capacity', 'planned_daily_volume', 'reply_delay_days', 'booking_delay_days'] as $k) {
            $d[$k] = (int)($d[$k] ?? 0);
        }
        $d['related_primary_ids'] = $d['related_primary_ids'] ?? [];
        BackupCampaignService::updateDetail($id, $d, $this->user);
        return $this->done('Backup details saved.', '/backups#backup-' . $id);
    }

    public function checklist(int $id): Response
    {
        $this->backup($id, 'backup.checklist');
        $item = $this->request->str('item');
        $done = in_array($this->request->input('done'), [1, '1', true, 'true', 'on'], true);
        $readiness = BackupCampaignService::setChecklistItem($id, $item, $done, $this->user);
        return $this->json(['ok' => true, 'message' => 'Checklist updated. Readiness ' . fmt_pct($readiness, 0) . '.', 'readiness' => $readiness]);
    }

    public function recommend(int $id): Response
    {
        $c = $this->backup($id, 'backup.prepare');
        $eval = BackupCampaignService::recommend($id, $this->user);
        \App\Services\AlertService::afterSave((int)$c['workspace_id']);
        $failed = array_filter($eval['criteria'], static fn($x) => !$x['pass']);
        return $this->done($eval['recommended'] ? 'All criteria pass: activation recommended. An administrator can now approve it.' : count($failed) . ' criteria do not pass yet. See the list on the card.', '/backups#backup-' . $id);
    }

    public function approve(int $id): Response
    {
        $this->backup($id, 'backup.approve');
        BackupCampaignService::approve($id, $this->user);
        return $this->done('Activation approved. Launch it in Instantly, then confirm the launch date here.', '/backups#backup-' . $id);
    }

    public function launchForm(int $id): Response
    {
        $c = $this->backup($id, 'backup.activate');
        return $this->partial('backups/launch', ['c' => $c, 'd' => BackupCampaignService::detailFor($id), 'today' => Dates::today($c['timezone'])]);
    }

    public function launch(int $id): Response
    {
        $c = $this->backup($id, 'backup.activate');
        $date = $this->request->str('activated_at');
        if (Dates::isValid($date) && $date > Dates::today($c['timezone'])) {
            throw \App\Core\ValidationException::one('activated_at', 'The launch date cannot be in the future.');
        }
        BackupCampaignService::confirmLaunch($id, $date, $this->user);
        return $this->done('Launch confirmed. The campaign is active, its reservation became an allocation and its forecast now counts toward the workspace.', '/campaigns/' . $id);
    }
}
