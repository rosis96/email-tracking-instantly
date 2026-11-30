<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\HttpException;
use App\Core\Response;
use App\Core\Validator;
use App\Helpers\Dates;
use App\Services\CalendarService;
use App\Services\CapacityService;
use App\Services\ForecastService;
use App\Services\NotificationService;
use App\Services\ReportingService;
use App\Services\ReverseForecastService;
use App\Services\WorkspaceService;

/** JSON endpoints. Every response is JSON; JS only previews — the server recalculates on save. */
final class ApiController extends Controller
{
    public function notifications(): Response
    {
        $items = array_map(static fn($n) => [
            'id' => (int)$n['id'], 'title' => $n['title'], 'link' => $n['link'], 'read_at' => $n['read_at'], 'when' => rel_time($n['created_at']),
        ], NotificationService::latest((int)$this->user['id']));
        return $this->json(['items' => $items]);
    }

    public function notificationsRead(): Response
    {
        $id = $this->request->intOrNull('id');
        NotificationService::markRead((int)$this->user['id'], $id);
        return $this->json(['ok' => true]);
    }

    public function preferences(): Response
    {
        $d = Validator::validate($this->request->body, ['theme' => 'in:light,dark,system', 'sidebar_collapsed' => 'in:0,1', 'table_page_size' => 'in:25,50,100']);
        $set = array_filter($d, static fn($v) => $v !== null);
        if (!$set) {
            return $this->json(['ok' => true]);
        }
        Database::run('INSERT IGNORE INTO user_preferences (user_id) VALUES (?)', [$this->user['id']]);
        foreach ($set as $k => &$v) {
            if ($k !== 'theme') {
                $v = (int)$v;
            }
        }
        unset($v);
        Database::update('user_preferences', $set, ['user_id' => $this->user['id']]);
        return $this->json(['ok' => true]);
    }

    public function chart(string $name): Response
    {
        $ws = $this->selectedWorkspace();
        $range = ReportingService::range($this->request->query, $ws);
        if (!in_array($name, ['emails', 'meetings', 'meetings_by_workspace', 'reply_trend', 'positive_trend', 'capacity', 'leads', 'health'], true)) {
            throw new HttpException(404);
        }
        return $this->json(ReportingService::chart($name, $this->user, $range, $ws ? (int)$ws['id'] : null));
    }

    /** Capacity-by-date series for the next 60 days (Sending Infrastructure chart). */
    public function capacity(): Response
    {
        $ids = $this->selectedWorkspaceId() ? [$this->selectedWorkspaceId()] : WorkspaceService::visibleIds($this->user, false);
        if (!$ids) {
            return $this->json(['empty' => true]);
        }
        $batches = Database::all("SELECT * FROM sending_batches WHERE workspace_id IN " . Database::in($ids) . " AND archived_at IS NULL AND status <> 'archived'", $ids);
        if (!$batches) {
            return $this->json(['empty' => true]);
        }
        $bids = array_map(static fn($b) => (int)$b['id'], $batches);
        $allocs = Database::all("SELECT * FROM campaign_sending_allocations WHERE status <> 'released' AND batch_id IN " . Database::in($bids), $bids);
        $series = CapacityService::series($batches, CapacityService::historyFor($bids), $allocs, Dates::today(), 60);
        return $this->json([
            'labels' => array_column($series, 'date'), 'usable' => array_column($series, 'usable'), 'planned' => array_column($series, 'planned'),
            'allocated' => array_column($series, 'allocated'), 'reserved' => array_column($series, 'reserved'), 'free' => array_column($series, 'free'), 'empty' => false,
        ]);
    }

    /** Live over-allocation check for the allocation editor. */
    public function allocationCheck(): Response
    {
        $b = $this->request->body;
        $batch = Database::find('sending_batches', (int)($b['batch_id'] ?? 0));
        if (!$batch) {
            return $this->json(['ok' => true, 'conflict' => null, 'message' => 'Choose a batch.']);
        }
        $this->authorize('infra.manage', (int)$batch['workspace_id']);
        if (!Dates::isValid($b['start_date'] ?? null) || !Dates::isValid($b['end_date'] ?? null) || $b['end_date'] < $b['start_date']) {
            return $this->json(['ok' => true, 'conflict' => null, 'message' => 'Enter a valid date range (end on or after start).']);
        }
        $excludeId = (int)($b['id'] ?? 0);
        $existing = Database::all("SELECT * FROM campaign_sending_allocations WHERE batch_id = ? AND status <> 'released' AND id <> ?", [(int)$batch['id'], $excludeId]);
        $hist = CapacityService::historyFor([(int)$batch['id']])[(int)$batch['id']] ?? [];
        $conflict = CapacityService::checkAllocation($batch, $hist, $existing, [
            'start_date' => $b['start_date'], 'end_date' => $b['end_date'], 'daily_slots' => (int)($b['daily_slots'] ?? 0), 'is_backup_reservation' => (int)($b['is_backup_reservation'] ?? 0),
        ], Dates::today());
        return $this->json(['ok' => true, 'conflict' => $conflict, 'message' => $conflict ? $conflict['message'] : 'Fits within capacity on every sending day.']);
    }

    /** Live preview of the three scenarios (no writes). */
    public function forecastPreview(): Response
    {
        $out = [];
        $errors = [];
        $type = in_array($this->request->body['commitment_type'] ?? 'booked', ['booked', 'attended', 'qualified'], true) ? $this->request->body['commitment_type'] : 'booked';
        foreach (ForecastService::SCENARIOS as $sc) {
            $in = self::scenarioInput((array)($this->request->body['scenarios'][$sc] ?? []));
            $e = ForecastService::validate($in);
            if ($e) {
                $errors[$sc] = $e;
                continue;
            }
            $out[$sc] = ForecastService::calculate($in + ['commitment_type' => $type]);
        }
        return $this->json(['ok' => true, 'results' => $out, 'errors' => $errors]);
    }

    /** Converts percentage inputs (0–100) to fractions. */
    public static function scenarioInput(array $raw): array
    {
        $in = [];
        foreach (ForecastService::INPUT_FIELDS as $f) {
            $v = $raw[$f] ?? null;
            if ($v === '' || $v === null) {
                $in[$f] = null;
                continue;
            }
            $v = is_string($v) ? str_replace(',', '', $v) : $v;
            if (!is_numeric($v)) {
                $in[$f] = $v; // validation reports it
                continue;
            }
            $in[$f] = in_array($f, ForecastService::RATE_FIELDS, true) ? (float)$v / 100 : $v + 0;
        }
        return $in;
    }

    public function reverse(): Response
    {
        $b = $this->request->body;
        $in = [];
        foreach (['required_meetings', 'avg_touches', 'daily_emails_per_account', 'available_sending_days', 'available_leads', 'available_accounts'] as $k) {
            $in[$k] = isset($b[$k]) && $b[$k] !== '' ? str_replace(',', '', (string)$b[$k]) : null;
        }
        foreach (['reply_rate', 'positive_ratio', 'booking_rate', 'attendance_rate', 'qualification_rate', 'lead_bounce_rate', 'utilisation'] as $k) {
            $in[$k] = isset($b[$k]) && is_numeric($b[$k]) ? (float)$b[$k] / 100 : ($b[$k] ?? null);
        }
        $in['target_type'] = $b['target_type'] ?? 'booked';
        $in['available_leads'] ??= 0;
        $in['available_accounts'] ??= 0;
        $r = ReverseForecastService::calculate($in);
        return $this->json(['ok' => true, 'valid' => $r['ok'], 'errors' => $r['errors'], 'result' => $r['result']]);
    }

    public function calendar(): Response
    {
        $from = (string)($this->request->query['from'] ?? '');
        $to = (string)($this->request->query['to'] ?? '');
        if (!Dates::isValid($from) || !Dates::isValid($to) || $to < $from || Dates::diffDays($from, $to) > 400) {
            return $this->json(['error' => 'Invalid date range.'], 422);
        }
        $events = CalendarService::events($this->user, $from, $to, [
            'workspace' => $this->selectedWorkspaceId(), 'campaign' => $this->request->intOrNull('campaign'),
            'manager' => $this->request->intOrNull('manager'), 'type' => array_filter(explode(',', (string)($this->request->query['types'] ?? ''))),
        ]);
        $types = CalendarService::TYPES;
        return $this->json(['events' => array_map(static fn($e) => [
            'id' => (int)$e['id'], 'type' => $e['event_type'], 'title' => $e['title'], 'date' => $e['event_date'], 'end' => $e['end_date'],
            'workspace' => $e['workspace_name'], 'workspace_id' => (int)$e['workspace_id'], 'campaign' => $e['campaign_name'], 'campaign_id' => $e['campaign_id'] ? (int)$e['campaign_id'] : null,
            'link' => $e['link'] ? url($e['link']) : null, 'color' => $types[$e['event_type']][1] ?? 'gray', 'icon' => $types[$e['event_type']][2] ?? 'circle',
            'label' => $types[$e['event_type']][0] ?? $e['event_type'], 'source' => $e['source'],
        ], $events)]);
    }
}
