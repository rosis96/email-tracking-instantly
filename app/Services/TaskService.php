<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\HttpException;
use App\Core\Validator;

final class TaskService
{
    public static function create(array $input, array $user): int
    {
        $d = Validator::validate($input, [
            'workspace_id' => 'required|int|min:1', 'campaign_id' => 'int|min:1', 'alert_id' => 'int|min:1',
            'title' => 'required|string|max:255', 'description' => 'string|max:5000', 'assigned_to' => 'int|min:1',
            'due_date' => 'date', 'priority' => 'required|in:low,medium,high',
        ]);
        PermissionService::authorize($user, 'task.manage', (int)$d['workspace_id']);
        return Database::transaction(function () use ($d, $user) {
            $d['status'] = 'open';
            $d['created_by'] = $user['id'];
            $d['is_demo'] = (int)Database::value('SELECT is_demo FROM workspaces WHERE id = ?', [$d['workspace_id']]);
            $id = Database::insert('tasks', $d);
            AuditLogService::log('task.create', 'task', $id, null, $d, null, (int)$d['workspace_id']);
            if ($d['alert_id']) {
                Database::run("UPDATE alerts SET status = 'in_progress' WHERE id = ? AND status IN ('open','acknowledged')", [$d['alert_id']]);
            }
            if ($d['assigned_to'] && (int)$d['assigned_to'] !== (int)$user['id']) {
                NotificationService::notify((int)$d['assigned_to'], 'task', 'New task: ' . $d['title'], $d['description'], '/tasks');
            }
            return $id;
        });
    }

    public static function update(int $id, array $input, array $user): void
    {
        $t = Database::find('tasks', $id);
        if (!$t) {
            throw new HttpException(404);
        }
        $manage = PermissionService::can($user, 'task.manage', (int)$t['workspace_id']);
        $own = (int)$t['assigned_to'] === (int)$user['id'] && PermissionService::can($user, 'task.update_own', (int)$t['workspace_id']);
        if (!$manage && !$own) {
            throw new HttpException(403);
        }
        $rules = ['status' => 'required|in:open,in_progress,done,cancelled'];
        if ($manage) {
            $rules += ['title' => 'string|max:255', 'description' => 'string|max:5000', 'assigned_to' => 'int|min:1', 'due_date' => 'date', 'priority' => 'in:low,medium,high'];
        }
        $d = array_filter(Validator::validate($input, $rules), static fn($v) => $v !== null);
        Database::transaction(function () use ($id, $t, $d, $user) {
            Database::update('tasks', $d + ['updated_by' => $user['id']], ['id' => $id]);
            AuditLogService::log('task.update', 'task', $id, $t, $d, null, (int)$t['workspace_id']);
        });
    }
}
