<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\HttpException;
use App\Core\Response;
use App\Core\ValidationException;
use App\Helpers\Dates;
use App\Services\AlertService;
use App\Services\CampaignService;
use App\Services\DailyUpdateService;
use App\Services\MetricsService;
use App\Services\PermissionService;
use App\Services\ScheduleService;
use App\Services\SnapshotService;

/**
 * Daily Updates: spreadsheet-style bulk entry (daily mode) and cumulative snapshot mode with a delta review step.
 */
final class DailyController extends Controller
{
    /** Grid column groups (lead-prep and text fields live in the row side panel). */
    public const GROUPS = [
        'activity' => ['Activity', MetricsService::ACTIVITY_FIELDS],
        'responses' => ['Responses', MetricsService::RESPONSE_FIELDS],
        'meetings' => ['Meetings', MetricsService::MEETING_FIELDS],
    ];

    private function date(): string
    {
        $today = Dates::today();
        $d = (string)($this->request->input('date') ?? '');
        if (!Dates::isValid($d) || $d > $today) {
            return Dates::addDays($today, -1);
        }
        return $d;
    }

    public function index(): Response
    {
        $date = $this->date();
        $mode = ($this->request->query['mode'] ?? 'daily') === 'snapshot' ? 'snapshot' : 'daily';
        $includePaused = ($this->request->query['paused'] ?? '') === '1';
        [$scope, $params] = PermissionService::scope($this->user, 'c.workspace_id');
        $where = "$scope AND c.archived_at IS NULL AND w.archived_at IS NULL AND c.status IN " . ($includePaused ? "('active','paused')" : "('active')");
        if ($ws = $this->selectedWorkspaceId()) {
            $where .= ' AND c.workspace_id = ?';
            $params[] = $ws;
        }
        $campaigns = Database::all("SELECT c.id, c.name, c.workspace_id, c.status, c.actual_launch_date, c.planned_launch_date, c.planned_end_date, c.sending_weekdays,
            w.name AS workspace_name FROM campaigns c JOIN workspaces w ON w.id = c.workspace_id WHERE $where ORDER BY w.name, c.name LIMIT 500", $params);
        $ids = array_map(static fn($c) => (int)$c['id'], $campaigns);

        $existing = [];
        $stats = [];
        $baseline = [];
        if ($ids) {
            $in = Database::in($ids);
            foreach (Database::all("SELECT m.*, u.name AS submitted_name FROM daily_campaign_metrics m LEFT JOIN users u ON u.id = m.submitted_by WHERE m.reporting_date = ? AND m.campaign_id IN $in", [$date, ...$ids]) as $r) {
                $existing[(int)$r['campaign_id']] = $r;
            }
            foreach (Database::all("SELECT campaign_id, MAX(reporting_date) AS last_date, COUNT(*) AS n FROM daily_campaign_metrics WHERE campaign_id IN $in AND reporting_date <= ? GROUP BY campaign_id", [...$ids, $date]) as $r) {
                $stats[(int)$r['campaign_id']] = $r;
            }
            if ($mode === 'snapshot') {
                $cum = SnapshotService::cumulativeFields();
                $sel = implode(', ', array_map(static fn($f) => 'SUM(' . Database::ident($f) . ') AS ' . Database::ident($f), $cum));
                foreach (Database::all("SELECT campaign_id, $sel FROM daily_campaign_metrics WHERE campaign_id IN $in AND reporting_date <= ? GROUP BY campaign_id", [...$ids, $date]) as $r) {
                    $baseline[(int)$r['campaign_id']] = $r;
                }
            }
        }
        // "x of y days reported" since launch, up to the selected date.
        $exclusions = ScheduleService::exclusionsForMany($ids);
        foreach ($campaigns as &$c) {
            $launch = $c['actual_launch_date'];
            $c['eligible_days'] = $launch ? ScheduleService::countEligible($launch, Dates::min($date, $c['planned_end_date'] ?: $date), Dates::parseWeekdays($c['sending_weekdays']), $exclusions[(int)$c['id']] ?? []) : 0;
            $c['is_sending_day'] = in_array(Dates::isoWeekday($date), Dates::parseWeekdays($c['sending_weekdays']), true) && !in_array($date, $exclusions[(int)$c['id']] ?? [], true);
        }
        unset($c);

        $groups = self::GROUPS;
        if ($mode === 'snapshot') {
            $cum = SnapshotService::cumulativeFields();
            foreach ($groups as $k => $g) {
                $groups[$k][1] = array_values(array_filter($g[1], static fn($f) => in_array($f, $cum, true) || in_array($f, MetricsService::POINT_IN_TIME, true)));
            }
        }

        return $this->view('daily/index', [
            'pageTitle' => 'Daily Updates',
            'date' => $date,
            'today' => Dates::today(),
            'mode' => $mode,
            'includePaused' => $includePaused,
            'campaigns' => $campaigns,
            'existing' => $existing,
            'stats' => $stats,
            'baseline' => $baseline,
            'groups' => $groups,
            'scripts' => ['daily'],
            'styles' => ['daily'],
        ]);
    }

    /** Bulk save (daily mode): one request, validated per row. */
    public function save(): Response
    {
        $date = (string)($this->request->body['date'] ?? '');
        $rows = is_array($this->request->body['rows'] ?? null) ? $this->request->body['rows'] : [];
        if (!$rows) {
            return $this->json(['ok' => true, 'saved' => [], 'failed' => [], 'message' => 'Nothing to save.']);
        }
        if (count($rows) > 500) {
            throw ValidationException::one('rows', 'Save at most 500 rows at a time.');
        }
        $clean = [];
        foreach ($rows as $r) {
            if (!is_array($r) || empty($r['campaign_id'])) {
                continue;
            }
            $vals = array_intersect_key((array)($r['values'] ?? []), array_flip([...MetricsService::numericFields(), ...MetricsService::TEXT_FIELDS]));
            $clean[] = ['campaign_id' => (int)$r['campaign_id'], 'values' => $vals, 'reason' => isset($r['reason']) ? trim((string)$r['reason']) : null];
        }
        $res = DailyUpdateService::saveMany($date, $clean, $this->user);
        $n = count($res['saved']);
        $f = count($res['failed']);
        $msg = $f ? "Saved $n row(s); $f row(s) need attention." : "Saved $n row(s).";
        return $this->json(['ok' => true, 'saved' => $res['saved'], 'failed' => $res['failed'], 'message' => $msg]);
    }

    /** Snapshot review: previous / new / delta per campaign (no writes). */
    public function snapshotPreview(): Response
    {
        $date = (string)($this->request->body['date'] ?? '');
        if (!Dates::isValid($date) || $date > Dates::today()) {
            throw ValidationException::one('date', 'Choose a valid reporting date (not in the future).');
        }
        $out = [];
        foreach ((array)($this->request->body['rows'] ?? []) as $r) {
            $cid = (int)($r['campaign_id'] ?? 0);
            try {
                $c = CampaignService::find($cid, $this->user, 'daily.submit');
                $values = $this->numericValues((array)($r['values'] ?? []));
                $p = SnapshotService::preview($cid, $date, $values);
                $fields = [];
                foreach ($p['deltas'] as $f => $d) {
                    if ($d === null) {
                        continue;
                    }
                    $point = in_array($f, MetricsService::POINT_IN_TIME, true);
                    $fields[] = [
                        'field' => $f,
                        'label' => MetricsService::LABELS[$f] ?? $f,
                        'previous' => $point ? null : (int)($p['previous'][$f] ?? 0),
                        'new' => (int)$values[$f],
                        'delta' => $point ? null : $d,
                        'point_in_time' => $point,
                        'negative' => !$point && $d < 0,
                    ];
                }
                $out[] = ['campaign_id' => $cid, 'name' => $c['workspace_name'] . ' — ' . $c['name'], 'fields' => $fields,
                    'has_negative' => (bool)$p['negatives'], 'baseline_date' => $p['baseline_date'], 'baseline_source' => $p['baseline_source']];
            } catch (ValidationException $e) {
                $out[] = ['campaign_id' => $cid, 'error' => $e->getMessage() . ' ' . implode(' ', $e->errors)];
            } catch (HttpException $e) {
                $out[] = ['campaign_id' => $cid, 'error' => $e->getMessage()];
            }
        }
        return $this->json(['ok' => true, 'date' => $date, 'campaigns' => $out]);
    }

    public function snapshotSave(): Response
    {
        $date = (string)($this->request->body['date'] ?? '');
        if (!Dates::isValid($date) || $date > Dates::today()) {
            throw ValidationException::one('date', 'Choose a valid reporting date (not in the future).');
        }
        $saved = [];
        $failed = [];
        $touched = [];
        foreach ((array)($this->request->body['rows'] ?? []) as $r) {
            $cid = (int)($r['campaign_id'] ?? 0);
            try {
                $c = CampaignService::find($cid, $this->user, 'daily.submit');
                $res = SnapshotService::save($c, $date, $this->numericValues((array)($r['values'] ?? [])), isset($r['reason']) ? trim((string)$r['reason']) : null, (int)$this->user['id']);
                $saved[$cid] = ['snapshot_id' => $res['snapshot_id']];
                $touched[(int)$c['workspace_id']] = true;
            } catch (ValidationException $e) {
                $failed[$cid] = ['message' => $e->getMessage(), 'errors' => $e->errors];
            } catch (HttpException $e) {
                $failed[$cid] = ['message' => $e->getMessage(), 'errors' => []];
            }
        }
        foreach (array_keys($touched) as $wid) {
            AlertService::afterSave((int)$wid);
        }
        $msg = $failed ? sprintf('Saved %d snapshot(s); %d need attention.', count($saved), count($failed)) : sprintf('Saved %d snapshot(s).', count($saved));
        return $this->json(['ok' => true, 'saved' => $saved, 'failed' => $failed, 'message' => $msg]);
    }

    /** Lead-prep and notes for one campaign + date (side panel). */
    public function rowPanel(int $id): Response
    {
        $c = CampaignService::find($id, $this->user, 'daily.submit');
        $date = $this->date();
        $row = Database::one('SELECT m.*, u.name AS submitted_name FROM daily_campaign_metrics m LEFT JOIN users u ON u.id = m.submitted_by WHERE m.campaign_id = ? AND m.reporting_date = ?', [$id, $date]);
        return $this->partial('daily/row', ['c' => $c, 'date' => $date, 'row' => $row]);
    }

    public function rowSave(int $id): Response
    {
        $c = CampaignService::find($id, $this->user, 'daily.submit');
        $date = (string)($this->request->body['date'] ?? '');
        if (!Dates::isValid($date)) {
            throw ValidationException::one('date', 'Choose a valid reporting date.');
        }
        $values = array_intersect_key($this->request->body, array_flip([...MetricsService::LEAD_PREP_FIELDS, ...MetricsService::TEXT_FIELDS]));
        $r = DailyUpdateService::saveOne($id, $date, $values, trim((string)($this->request->body['reason'] ?? '')) ?: null, $this->user);
        AlertService::afterSave((int)$c['workspace_id']);
        $msg = ['created' => 'Daily record created.', 'corrected' => 'Correction saved.', 'unchanged' => 'No changes to save.'][$r['action']] ?? 'Saved.';
        return $this->done($msg, null);
    }

    /** Keeps numeric snapshot fields; blank stays null (not reported). */
    private function numericValues(array $raw): array
    {
        $out = [];
        $allowed = [...SnapshotService::cumulativeFields(), ...MetricsService::POINT_IN_TIME];
        $errors = [];
        foreach ($allowed as $f) {
            if (!array_key_exists($f, $raw)) {
                continue;
            }
            $v = is_string($raw[$f]) ? str_replace(',', '', trim($raw[$f])) : $raw[$f];
            if ($v === '' || $v === null) {
                $out[$f] = null;
                continue;
            }
            if (!is_numeric($v) || (float)$v < 0 || floor((float)$v) != (float)$v) {
                $errors[$f] = 'Whole number ≥ 0, or blank for not reported.';
                continue;
            }
            $out[$f] = (int)$v;
        }
        if ($errors) {
            throw new ValidationException($errors, 'Some totals need attention.');
        }
        return $out;
    }
}
