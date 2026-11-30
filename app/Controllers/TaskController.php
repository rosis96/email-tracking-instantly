<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Response;
use App\Services\CampaignService;
use App\Services\PermissionService;
use App\Services\TaskService;
use App\Services\WorkspaceService;

final class TaskController extends Controller
{
    public function index(): Response
    {
        [$where, $params] = PermissionService::scope($this->user, 't.workspace_id');
        $q = $this->request->query;
        $mine = ($q['scope'] ?? 'mine') === 'mine';
        if ($mine) {
            $where .= ' AND t.assigned_to = ?';
            $params[] = $this->user['id'];
        }
        $status = (string)($q['status'] ?? 'active');
        if ($status === 'active') {
            $where .= " AND t.status IN ('open','in_progress')";
        } elseif (in_array($status, ['open', 'in_progress', 'done', 'cancelled'], true)) {
            $where .= ' AND t.status = ?';
            $params[] = $status;
        }
        if ($ws = $this->selectedWorkspaceId()) {
            $where .= ' AND t.workspace_id = ?';
            $params[] = $ws;
        }
        $select = 'SELECT t.*, w.name AS workspace_name, c.name AS campaign_name, u.name AS assignee, u.is_active AS assignee_active, a.title AS alert_title
            FROM tasks t JOIN workspaces w ON w.id = t.workspace_id LEFT JOIN campaigns c ON c.id = t.campaign_id
            LEFT JOIN users u ON u.id = t.assigned_to LEFT JOIN alerts a ON a.id = t.alert_id';
        $page = $this->paginate($select, $where, $params, [
            'due' => 't.due_date IS NULL, t.due_date', 'priority' => "FIELD(t.priority,'high','medium','low')", 'title' => 't.title', 'workspace' => 'w.name', 'created' => 't.id',
        ], 'due', 'asc', "SELECT COUNT(*) FROM tasks t WHERE $where");
        return $this->view('tasks/index', ['pageTitle' => 'Tasks', 'page' => $page, 'mine' => $mine, 'status' => $status, 'canCreate' => $this->can('task.manage', $ws)]);
    }

    public function create(): Response
    {
        $ws = array_filter(WorkspaceService::options($this->user), fn($n, $id) => $this->can('task.manage', (int)$id), ARRAY_FILTER_USE_BOTH);
        return $this->partial('tasks/form', [
            'task' => null, 'alert' => null, 'workspaces' => $ws, 'campaigns' => CampaignService::options($this->user),
            'users' => $this->users(), 'defaults' => ['workspace_id' => $this->selectedWorkspaceId(), 'priority' => 'medium', 'assigned_to' => $this->user['id']],
        ]);
    }

    public function store(): Response
    {
        TaskService::create($this->request->body, $this->user);
        return $this->done('Task created.', $this->request->body['alert_id'] ?? null ? null : '/tasks?scope=all');
    }

    public function update(int $id): Response
    {
        TaskService::update($id, $this->request->body, $this->user);
        return $this->done('Task updated.');
    }
}
