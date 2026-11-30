<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\HttpException;
use App\Core\Response;
use App\Core\ValidationException;
use App\Core\Validator;
use App\Helpers\Dates;
use App\Services\AlertService;
use App\Services\CampaignService;
use App\Services\ForecastService;
use App\Services\PermissionService;
use App\Services\ReverseForecastService;
use App\Services\SettingsService;
use App\Services\WorkspaceService;

/**
 * Campaign Planner: three-scenario forward forecast with approval/versioning, milestones,
 * and the Target Planner (reverse forecast) with "Create campaign plan from this".
 */
final class PlannerController extends Controller
{
    public const FIELD_LABELS = [
        'volume' => [
            'target_companies' => ['Target companies', 'int'],
            'planned_unique_leads' => ['Planned unique leads', 'int'],
            'planned_accounts' => ['Planned sending accounts', 'int'],
            'daily_emails_per_account' => ['Emails per account per day', 'int'],
            'sending_days' => ['Sending days', 'int'],
            'sequences_count' => ['Sequences', 'int'],
            'steps_per_sequence' => ['Steps per sequence', 'int'],
            'avg_touches_per_lead' => ['Avg. email touches per lead', 'dec'],
            'planned_daily_new_starts' => ['Planned daily new starts', 'int'],
            'planned_daily_followups' => ['Planned daily follow-ups', 'int'],
            'utilisation' => ['Sending utilisation', 'pct'],
        ],
        'rates' => [
            'lead_bounce_rate' => ['Lead-level bounce rate', 'pct'],
            'email_bounce_rate' => ['Email-level bounce rate', 'pct'],
            'reply_rate' => ['Reply rate (per reachable lead)', 'pct'],
            'positive_ratio' => ['Positive reply ratio', 'pct'],
            'booking_rate' => ['Booking conversion (positive → booked)', 'pct'],
            'attendance_rate' => ['Attendance rate', 'pct'],
            'qualification_rate' => ['Qualification rate', 'pct'],
        ],
        'other' => [
            'manual_meeting_target' => ['Manual meeting target (optional)', 'dec'],
            'reply_delay_days' => ['Reply delay (days)', 'int'],
            'booking_delay_days' => ['Booking delay (days)', 'int'],
        ],
    ];

    public const OUTPUT_LABELS = [
        'theoretical_capacity' => ['Theoretical capacity (emails)', 'num', 'Σ allocated daily capacity over sending days (fallback: accounts × emails per account × sending days)'],
        'effective_capacity' => ['Effective capacity', 'num', 'Theoretical capacity × utilisation'],
        'email_demand' => ['Email demand', 'num', 'Planned unique leads × average touches per lead'],
        'emails_sent' => ['Emails sent', 'num', 'min(effective capacity, email demand)'],
        'leads_contacted' => ['Leads contacted', 'num', 'min(planned unique leads, emails sent ÷ touches per lead)'],
        'reachable_leads' => ['Reachable leads', 'num', 'Leads contacted × (1 − lead bounce rate)'],
        'replies' => ['Replies', 'dec', 'Reachable leads × reply rate'],
        'positive_replies' => ['Positive replies', 'dec', 'Replies × positive ratio'],
        'meetings_booked' => ['Meetings booked', 'meet', 'Positive replies × booking conversion'],
        'meetings_attended' => ['Meetings attended', 'meet', 'Booked × attendance rate'],
        'meetings_qualified' => ['Meetings qualified', 'meet', 'Attended × qualification rate'],
        'eligible_meetings' => ['Eligible meetings', 'meet', 'The meeting type that matches the workspace commitment'],
    ];

    // ---------------------------------------------------------------- index

    public function index(): Response
    {
        [$scope, $params] = PermissionService::scope($this->user, 'c.workspace_id');
        $where = "$scope AND c.archived_at IS NULL AND c.status NOT IN ('cancelled','archived')";
        if ($ws = $this->selectedWorkspaceId()) {
            $where .= ' AND c.workspace_id = ?';
            $params[] = $ws;
        }
        if (($q = $this->request->str('q')) !== '') {
            $where .= ' AND (c.name LIKE ? OR w.name LIKE ?)';
            $params[] = "%$q%";
            $params[] = "%$q%";
        }
        if (($fs = $this->request->str('forecast')) !== '') {
            $where .= $fs === 'none' ? ' AND f.id IS NULL' : ' AND f.status = ?';
            if ($fs !== 'none') {
                $params[] = $fs;
            }
        }
        $select = "SELECT c.id, c.name, c.status, c.type, c.planned_launch_date, c.planned_end_date, w.name AS workspace_name, c.workspace_id,
                f.id AS forecast_id, f.version, f.status AS forecast_status, f.baseline_scenario, f.commitment_type,
                s.eligible_meetings, s.capacity_limited, s.planned_unique_leads,
                (SELECT COUNT(*) FROM campaign_forecasts o WHERE o.campaign_id = c.id AND o.is_original = 1) AS has_original
            FROM campaigns c JOIN workspaces w ON w.id = c.workspace_id
            LEFT JOIN campaign_forecasts f ON f.id = (SELECT f2.id FROM campaign_forecasts f2 WHERE f2.campaign_id = c.id ORDER BY f2.version DESC LIMIT 1)
            LEFT JOIN campaign_forecast_scenarios s ON s.forecast_id = f.id AND s.scenario = f.baseline_scenario";
        $page = $this->paginate($select, $where, $params, ['name' => 'c.name', 'workspace' => 'w.name', 'launch' => 'c.planned_launch_date', 'status' => 'f.status'], 'workspace');

        $wsOptions = [];
        foreach (WorkspaceService::options($this->user) as $id => $name) {
            if (PermissionService::can($this->user, 'campaign.manage', $id)) {
                $wsOptions[$id] = $name;
            }
        }
        return $this->view('planner/index', [
            'pageTitle' => 'Campaign Planner',
            'page' => $page,
            'defaults' => SettingsService::planningDefaults(),
            'wsOptions' => $wsOptions,
            'tab' => ($this->request->query['tab'] ?? '') === 'target' ? 'target' : 'campaigns',
            'scripts' => ['planner'],
            'styles' => ['planner'],
        ]);
    }

    // ---------------------------------------------------------------- show

    public function show(int $id): Response
    {
        $c = CampaignService::find($id, $this->user, 'forecast.edit');
        $versions = ForecastService::versions($id);
        $plans = ForecastService::planFor($id);
        $selected = null;
        $vq = $this->request->intOrNull('version');
        foreach ($versions as $v) {
            if ($vq !== null && (int)$v['version'] === $vq) {
                $selected = $v;
            }
        }
        $selected ??= $versions[0] ?? null;
        $scenarios = $selected ? ForecastService::scenarios((int)$selected['id']) : [];
        $milestones = $selected ? ForecastService::milestones((int)$selected['id']) : [];
        $draftAfter = null;
        if ($selected && !ForecastService::isEditable($selected)) {
            foreach ($versions as $v) {
                if ((int)$v['version'] > (int)$selected['version'] && ForecastService::isEditable($v)) {
                    $draftAfter = $v;
                    break;
                }
            }
        }
        $allocatedDays = (int)Database::value("SELECT COUNT(*) FROM campaign_sending_allocations WHERE campaign_id = ? AND status <> 'released'", [$id]);
        return $this->view('planner/show', [
            'pageTitle' => 'Plan: ' . $c['name'],
            'breadcrumbs' => [['Campaign Planner', '/planner'], [$c['workspace_name'], '/workspaces/' . $c['workspace_id']], [$c['name'], '/campaigns/' . $id]],
            'c' => $c,
            'versions' => $versions,
            'selected' => $selected,
            'scenarios' => $scenarios,
            'milestones' => $milestones,
            'plans' => $plans,
            'draftAfter' => $draftAfter,
            'hasAllocations' => $allocatedDays > 0,
            'canApprove' => $this->can('forecast.approve', (int)$c['workspace_id']),
            'approvalRequired' => SettingsService::bool('workflow.forecast_approval_required'),
            'scripts' => ['planner'],
            'styles' => ['planner'],
        ]);
    }

    // ---------------------------------------------------------------- actions

    private function campaign(int $id): array
    {
        return CampaignService::find($id, $this->user, 'forecast.edit');
    }

    private function forecastOf(int $campaignId, int $forecastId): array
    {
        $f = Database::find('campaign_forecasts', $forecastId);
        if (!$f || (int)$f['campaign_id'] !== $campaignId) {
            throw new HttpException(404, 'Forecast version not found.');
        }
        return $f;
    }

    public function save(int $id): Response
    {
        $c = $this->campaign($id);
        $f = $this->forecastOf($id, (int)$this->request->input('forecast_id', 0));
        $raw = (array)($this->request->body['s'] ?? []);
        $scenarioInputs = [];
        foreach (ForecastService::SCENARIOS as $sc) {
            $scenarioInputs[$sc] = ApiController::scenarioInput((array)($raw[$sc] ?? []));
        }
        $milestones = null;
        if (($this->request->body['regenerate'] ?? '1') !== '1') {
            $milestones = [];
            foreach ((array)($this->request->body['ms'] ?? []) as $m) {
                if (!is_array($m) || !Dates::isValid($m['week_start'] ?? null)) {
                    continue;
                }
                foreach (['expected_emails', 'expected_replies', 'expected_positive', 'expected_meetings'] as $k) {
                    $v = str_replace(',', '', (string)($m[$k] ?? '0'));
                    if (!is_numeric($v) || (float)$v < 0) {
                        throw ValidationException::one('milestones', 'Milestone values must be numbers ≥ 0.');
                    }
                    $m[$k] = (float)$v;
                }
                $milestones[] = $m;
            }
        }
        $reason = trim((string)$this->request->input('change_reason', '')) ?: null;
        $wasFrozen = !ForecastService::isEditable($f);
        $newId = ForecastService::saveInputs($c, (int)$f['id'], $scenarioInputs, (string)$this->request->input('baseline_scenario', $f['baseline_scenario']), $this->user, $reason, $milestones);
        $newVersion = (int)Database::value('SELECT version FROM campaign_forecasts WHERE id = ?', [$newId]);
        AlertService::afterSave((int)$c['workspace_id']);
        $msg = $wasFrozen && $newId !== (int)$f['id']
            ? "Version {$f['version']} is approved and frozen, so your changes were saved as draft version $newVersion."
            : "Forecast version $newVersion saved and recalculated on the server.";
        return $this->done($msg, '/planner/' . $id . '?version=' . $newVersion);
    }

    public function submit(int $id): Response
    {
        $c = $this->campaign($id);
        $f = $this->forecastOf($id, (int)$this->request->input('forecast_id', 0));
        ForecastService::submit($c, (int)$f['id'], $this->user);
        AlertService::afterSave((int)$c['workspace_id']);
        $approved = Database::value('SELECT status FROM campaign_forecasts WHERE id = ?', [(int)$f['id']]) === 'approved';
        return $this->done($approved ? 'Submitted and approved automatically (approval is not required in Settings).' : 'Submitted for admin approval.', '/planner/' . $id . '?version=' . $f['version']);
    }

    public function approve(int $id): Response
    {
        $c = $this->campaign($id);
        $this->authorize('forecast.approve', (int)$c['workspace_id']);
        $f = $this->forecastOf($id, (int)$this->request->input('forecast_id', 0));
        ForecastService::approve($c, (int)$f['id'], $this->user);
        AlertService::afterSave((int)$c['workspace_id']);
        $orig = (int)Database::value('SELECT is_original FROM campaign_forecasts WHERE id = ?', [(int)$f['id']]) === 1;
        return $this->done("Version {$f['version']} approved" . ($orig ? ' and frozen as the original baseline.' : ' and frozen. The original stays the baseline for expected-by-today.'), '/planner/' . $id . '?version=' . $f['version']);
    }

    public function newVersion(int $id): Response
    {
        $c = $this->campaign($id);
        $draft = Database::one("SELECT * FROM campaign_forecasts WHERE campaign_id = ? AND status IN ('draft','submitted') ORDER BY version DESC LIMIT 1", [$id]);
        if ($draft) {
            return $this->done("Version {$draft['version']} is already an open draft.", '/planner/' . $id . '?version=' . $draft['version']);
        }
        $fid = ForecastService::createVersion($c, $this->user, trim((string)$this->request->input('reason', '')) ?: null);
        $v = (int)Database::value('SELECT version FROM campaign_forecasts WHERE id = ?', [$fid]);
        return $this->done($v === 1 ? 'Forecast created from the planning defaults. Adjust the inputs and save.' : "Draft version $v created from the latest version.", '/planner/' . $id . '?version=' . $v);
    }

    /** Reverse forecast → new campaign + draft forecast pre-filled from the target. */
    public function createFromReverse(): Response
    {
        $b = $this->request->body;
        $meta = Validator::validate($b, [
            'workspace_id' => 'required|int|min:1',
            'name' => 'required|string|max:190',
            'planned_launch_date' => 'required|date',
            'planned_end_date' => 'required|date|after_or_equal:planned_launch_date',
        ], ['planned_launch_date' => 'Planned launch date', 'planned_end_date' => 'Planned end date']);
        $this->authorize('campaign.manage', (int)$meta['workspace_id']);
        $this->authorize('forecast.edit', (int)$meta['workspace_id']);

        $in = self::reverseInput($b);
        $r = ReverseForecastService::calculate($in);
        if (!$r['ok']) {
            throw new ValidationException($r['errors'], 'Fix the target planner inputs first.');
        }
        $res = $r['result'];
        $ws = Database::find('workspaces', (int)$meta['workspace_id']);

        $id = CampaignService::create([
            'workspace_id' => $meta['workspace_id'],
            'name' => $meta['name'],
            'type' => 'primary',
            'priority' => 'medium',
            'status' => 'planning',
            'planned_launch_date' => $meta['planned_launch_date'],
            'planned_end_date' => $meta['planned_end_date'],
            'sending_weekdays' => Dates::parseWeekdays($ws['default_sending_weekdays'] ?? null),
            'objective' => sprintf('%s %s meetings (target planner)', rtrim(rtrim(number_format((float)$in['required_meetings'], 2, '.', ''), '0'), '.'), $in['target_type']),
        ], $this->user);
        $c = Database::find('campaigns', $id);
        $days = ForecastService::defaultsForCampaign($c)['sending_days'];

        $base = [
            'planned_unique_leads' => $res['required_unique_ceil'],
            'planned_accounts' => $res['required_accounts'],
            'daily_emails_per_account' => (int)$in['daily_emails_per_account'],
            'sending_days' => $days ?: (int)$in['available_sending_days'],
            'avg_touches_per_lead' => (float)$in['avg_touches'],
            'steps_per_sequence' => (int)max(1, round((float)$in['avg_touches'])),
            'utilisation' => (float)$in['utilisation'],
            'lead_bounce_rate' => (float)$in['lead_bounce_rate'],
            'reply_rate' => (float)$in['reply_rate'],
            'positive_ratio' => (float)$in['positive_ratio'],
            'booking_rate' => (float)$in['booking_rate'],
            'attendance_rate' => (float)($in['attendance_rate'] ?: SettingsService::float('forecast.attendance_rate')),
            'qualification_rate' => (float)($in['qualification_rate'] ?: SettingsService::float('forecast.qualification_rate')),
            'manual_meeting_target' => (float)$in['required_meetings'],
        ];
        $defaults = SettingsService::planningDefaults() + ['email_bounce_rate' => SettingsService::float('forecast.email_bounce_rate')];
        $scenarioInputs = [];
        foreach (ForecastService::SCENARIOS as $sc) {
            $scenarioInputs[$sc] = ForecastService::defaultInputs($sc, array_merge($defaults, $base));
        }
        ForecastService::createVersion($c, $this->user, 'Created from the target planner', $scenarioInputs);
        return $this->done('Campaign and draft forecast created from the target plan. Review the scenarios, then submit for approval.', '/planner/' . $id);
    }

    /** Same conversion as /api/forecast/reverse: rates arrive as percentages. */
    public static function reverseInput(array $b): array
    {
        $in = [];
        foreach (['required_meetings', 'avg_touches', 'daily_emails_per_account', 'available_sending_days', 'available_leads', 'available_accounts'] as $k) {
            $in[$k] = isset($b[$k]) && $b[$k] !== '' ? str_replace(',', '', (string)$b[$k]) : null;
        }
        foreach (['reply_rate', 'positive_ratio', 'booking_rate', 'attendance_rate', 'qualification_rate', 'lead_bounce_rate', 'utilisation'] as $k) {
            $in[$k] = isset($b[$k]) && is_numeric($b[$k]) ? (float)$b[$k] / 100 : (($b[$k] ?? '') === '' ? null : $b[$k]);
        }
        $in['target_type'] = $b['target_type'] ?? 'booked';
        $in['available_leads'] ??= 0;
        $in['available_accounts'] ??= 0;
        return $in;
    }
}
