<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\HttpException;
use App\Core\Response;
use App\Services\AlertService;
use App\Services\CampaignService;
use App\Services\ExportService;
use App\Services\PermissionService;
use App\Services\WorkspaceService;

final class AlertController extends Controller
{
    public function index(): Response
    {
        AlertService::maybeEvaluate();
        [$where, $params] = PermissionService::scope($this->user, 'a.workspace_id');
        $q = $this->request->query;
        $status = (string)($q['status'] ?? 'open_all');
        if ($status === 'open_all') {
            $where .= " AND a.status IN ('open','acknowledged','in_progress')";
        } elseif (in_array($status, ['open', 'acknowledged', 'in_progress', 'resolved', 'dismissed'], true)) {
            $where .= ' AND a.status = ?';
            $params[] = $status;
        }
        if (in_array($q['severity'] ?? '', ['info', 'warning', 'critical'], true)) {
            $where .= ' AND a.severity = ?';
            $params[] = $q['severity'];
        }
        if (isset(AlertService::TYPES[$q['type'] ?? ''])) {
            $where .= ' AND a.alert_type = ?';
            $params[] = $q['type'];
        }
        if (($q['owner'] ?? '') === 'me') {
            $where .= ' AND a.owner_id = ?';
            $params[] = $this->user['id'];
        } elseif (is_numeric($q['owner'] ?? null)) {
            $where .= ' AND a.owner_id = ?';
            $params[] = (int)$q['owner'];
        }
        if ($ws = $this->selectedWorkspaceId()) {
            $where .= ' AND a.workspace_id = ?';
            $params[] = $ws;
        }
        $select = 'SELECT a.*, w.name AS workspace_name, c.name AS campaign_name, b.batch_name, u.name AS owner_name, u.is_active AS owner_active
            FROM alerts a LEFT JOIN workspaces w ON w.id = a.workspace_id LEFT JOIN campaigns c ON c.id = a.campaign_id
            LEFT JOIN sending_batches b ON b.id = a.batch_id LEFT JOIN users u ON u.id = a.owner_id';
        $sevOrder = "FIELD(a.severity,'critical','warning','info')";
        if ($this->wantsCsv()) {
            $this->authorize('export.csv', $ws);
            return ExportService::csv('alerts', [
                ['Severity', 'severity'], ['Type', fn($r) => AlertService::TYPES[$r['alert_type']] ?? $r['alert_type']], ['Title', 'title'], ['Description', 'description'],
                ['Workspace', 'workspace_name'], ['Campaign', 'campaign_name'], ['Batch', 'batch_name'], ['Owner', 'owner_name'], ['Status', 'status'],
                ['Deadline', 'resolution_deadline'], ['First detected (UTC)', 'first_detected_at'], ['Last detected (UTC)', 'last_detected_at'], ['Suggested action', 'suggested_action'], ['Resolution notes', 'resolution_notes'],
            ], $this->exportRows($select, $where, $params, "$sevOrder, a.id DESC"));
        }
        $page = $this->paginate($select, $where, $params, [
            'severity' => "$sevOrder", 'detected' => 'a.last_detected_at', 'deadline' => 'a.resolution_deadline', 'workspace' => 'w.name', 'type' => 'a.alert_type',
        ], 'severity', 'asc', "SELECT COUNT(*) FROM alerts a WHERE $where");
        $counts = ['critical' => 0, 'warning' => 0, 'info' => 0];
        [$s2, $p2] = PermissionService::scope($this->user, 'workspace_id');
        foreach (Database::all("SELECT severity, COUNT(*) n FROM alerts WHERE $s2 AND status IN ('open','acknowledged','in_progress') GROUP BY severity", $p2) as $r) {
            $counts[$r['severity']] = (int)$r['n'];
        }
        $last = \App\Services\SettingsService::get('system.alerts_last_run');
        return $this->view('alerts/index', [
            'pageTitle' => 'Alerts & Actions',
            'page' => $page,
            'counts' => $counts,
            'users' => $this->users(),
            'lastRun' => $last,
            'canEvaluate' => $this->can('alert.assign', $ws) || PermissionService::isAdmin($this->user) || ($this->user['role'] === 'campaign_manager'),
        ]);
    }

    public function show(int $id): Response
    {
        $a = AlertService::find($id, $this->user);
        $tasks = Database::all('SELECT t.*, u.name AS assignee FROM tasks t LEFT JOIN users u ON u.id = t.assigned_to WHERE t.alert_id = ? ORDER BY t.id DESC', [$id]);
        return $this->partial('alerts/show', ['a' => $a, 'tasks' => $tasks, 'users' => $this->users()]);
    }

    public function status(int $id): Response
    {
        $status = $this->request->str('status');
        $notes = $this->request->str('resolution_notes') ?: ($this->request->str('reason') ?: null);
        AlertService::setStatus($id, $status, $this->user, $notes);
        return $this->done('Alert ' . str_replace('_', ' ', $status) . '.');
    }

    public function assign(int $id): Response
    {
        $owner = $this->request->intOrNull('owner_id');
        if ($owner && !Database::value('SELECT id FROM users WHERE id = ? AND is_active = 1', [$owner])) {
            throw \App\Core\ValidationException::one('owner_id', 'Choose an active user.');
        }
        AlertService::assign($id, $owner, $this->user);
        return $this->done($owner ? 'Alert assigned.' : 'Owner cleared.');
    }

    public function bulk(): Response
    {
        $ids = array_values(array_unique(array_map('intval', (array)($this->request->body['ids'] ?? []))));
        if (!$ids) {
            throw \App\Core\ValidationException::one('ids', 'Select at least one alert.');
        }
        $ok = 0;
        $failed = 0;
        foreach ($ids as $id) {
            try {
                $a = AlertService::find($id, $this->user);
                if ($a['status'] === 'open') {
                    AlertService::setStatus($id, 'acknowledged', $this->user);
                    $ok++;
                }
            } catch (HttpException) {
                $failed++;
            }
        }
        return $this->done("$ok alert(s) acknowledged" . ($failed ? ", $failed skipped (no permission)" : '') . '.');
    }

    public function evaluate(): Response
    {
        $ws = $this->selectedWorkspaceId() ?? $this->request->intOrNull('workspace_id');
        if ($ws) {
            $this->authorize('alert.assign', $ws);
            $r = AlertService::evaluate($ws);
        } elseif (PermissionService::isAdmin($this->user)) {
            $r = AlertService::evaluate(null);
        } else {
            $this->authorize('alert.assign');
            $r = ['inserted' => 0, 'updated' => 0, 'resolved' => 0, 'workspaces' => 0];
            foreach (WorkspaceService::visibleIds($this->user, false) as $id) {
                foreach (AlertService::evaluate((int)$id) as $k => $v) {
                    $r[$k] += $v;
                }
            }
        }
        return $this->done(sprintf('Evaluated %d workspace(s): %d new, %d updated, %d auto-resolved.', $r['workspaces'], $r['inserted'], $r['updated'], $r['resolved']));
    }

    public function taskForm(int $id): Response
    {
        $a = AlertService::find($id, $this->user);
        $this->authorize('task.manage', (int)$a['workspace_id']);
        return $this->partial('tasks/form', [
            'task' => null,
            'alert' => $a,
            'workspaces' => [(int)$a['workspace_id'] => $a['workspace_name']],
            'campaigns' => CampaignService::options($this->user, (int)$a['workspace_id']),
            'users' => $this->users(),
            'defaults' => [
                'workspace_id' => $a['workspace_id'], 'campaign_id' => $a['campaign_id'], 'title' => 'Fix: ' . $a['title'],
                'description' => trim(($a['description'] ?? '') . "\n\nSuggested action: " . ($a['suggested_action'] ?? '')),
                'assigned_to' => $a['owner_id'], 'due_date' => $a['resolution_deadline'], 'priority' => $a['severity'] === 'critical' ? 'high' : ($a['severity'] === 'warning' ? 'medium' : 'low'),
            ],
        ]);
    }
}
