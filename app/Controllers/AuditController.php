<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\HttpException;
use App\Core\Response;
use App\Services\ExportService;
use App\Services\PermissionService;

/** Activity Log: admins see everything; others see records in their own workspaces. */
final class AuditController extends Controller
{
    private function scope(): array
    {
        if (PermissionService::can($this->user, 'admin.audit_full')) {
            return ['1=1', []];
        }
        $ids = array_map('intval', $this->user['workspace_ids']);
        return $ids ? ['a.workspace_id IN ' . Database::in($ids), $ids] : ['1=0', []];
    }

    public function index(): Response
    {
        [$where, $params] = $this->scope();
        $q = $this->request->query;
        foreach (['action' => 'a.action LIKE ?', 'record_type' => 'a.record_type = ?', 'user' => 'a.user_id = ?', 'record_id' => 'a.record_id = ?'] as $k => $sql) {
            if (($q[$k] ?? '') !== '') {
                $where .= " AND $sql";
                $params[] = $k === 'action' ? $q[$k] . '%' : $q[$k];
            }
        }
        if ($ws = $this->selectedWorkspaceId()) {
            $where .= ' AND a.workspace_id = ?';
            $params[] = $ws;
        }
        if (\App\Helpers\Dates::isValid($q['from'] ?? null)) {
            $where .= ' AND a.created_at >= ?';
            $params[] = $q['from'] . ' 00:00:00';
        }
        if (\App\Helpers\Dates::isValid($q['to'] ?? null)) {
            $where .= ' AND a.created_at <= ?';
            $params[] = $q['to'] . ' 23:59:59';
        }
        $select = 'SELECT a.*, u.name AS user_name, u.is_active AS user_active, w.name AS workspace_name FROM audit_logs a LEFT JOIN users u ON u.id = a.user_id LEFT JOIN workspaces w ON w.id = a.workspace_id';
        if ($this->wantsCsv()) {
            $rows = $this->exportRows($select, $where, $params, 'a.id DESC');
            return ExportService::csv('activity_log', [
                ['When (UTC)', 'created_at'], ['User', 'user_name'], ['Action', 'action'], ['Record type', 'record_type'], ['Record ID', 'record_id'],
                ['Workspace', 'workspace_name'], ['Reason', 'reason'], ['Old values', 'old_values'], ['New values', 'new_values'], ['IP', 'ip'],
            ], $rows);
        }
        $page = $this->paginate($select, $where, $params, ['when' => 'a.id', 'action' => 'a.action', 'user' => 'u.name'], 'when', 'desc',
            'SELECT COUNT(*) FROM audit_logs a WHERE ' . $where);
        $types = Database::column('SELECT DISTINCT record_type FROM audit_logs ORDER BY record_type');
        return $this->view('audit/index', ['pageTitle' => 'Activity Log', 'page' => $page, 'types' => $types, 'users' => $this->users(false)]);
    }

    public function show(int $id): Response
    {
        $a = Database::one('SELECT a.*, u.name AS user_name, u.is_active AS user_active, w.name AS workspace_name FROM audit_logs a LEFT JOIN users u ON u.id = a.user_id LEFT JOIN workspaces w ON w.id = a.workspace_id WHERE a.id = ?', [$id]);
        $this->notFoundUnless($a);
        if (!PermissionService::can($this->user, 'admin.audit_full') && (!$a['workspace_id'] || !in_array((int)$a['workspace_id'], $this->user['workspace_ids'], true))) {
            throw new HttpException(403);
        }
        return $this->partial('audit/show', ['a' => $a]);
    }
}
