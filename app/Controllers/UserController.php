<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\Response;
use App\Core\ValidationException;
use App\Core\Validator;
use App\Services\AuditLogService;
use App\Services\AuthenticationService;

final class UserController extends Controller
{
    public function index(): Response
    {
        $q = $this->request->str('q');
        $where = '1=1';
        $params = [];
        if ($q !== '') {
            $where .= ' AND (u.name LIKE ? OR u.email LIKE ?)';
            $params = ["%$q%", "%$q%"];
        }
        if (($role = $this->request->str('role')) !== '') {
            $where .= ' AND r.slug = ?';
            $params[] = $role;
        }
        if (($st = $this->request->str('status')) !== '') {
            $where .= ' AND u.is_active = ?';
            $params[] = $st === 'active' ? 1 : 0;
        }
        $select = 'SELECT u.*, r.slug AS role, r.name AS role_name, (SELECT COUNT(*) FROM workspace_users wu WHERE wu.user_id = u.id) AS ws_count FROM users u JOIN roles r ON r.id = u.role_id';
        $page = $this->paginate($select, $where, $params, ['name' => 'u.name', 'email' => 'u.email', 'role' => 'r.slug', 'last' => 'u.last_login_at'], 'name');
        return $this->view('users/index', ['pageTitle' => 'Team Members', 'page' => $page]);
    }

    public function form(?int $id = null): Response
    {
        $u = $id ? Database::one('SELECT u.*, r.slug AS role FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = ?', [$id]) : null;
        if ($id) {
            $this->notFoundUnless($u);
        }
        $assigned = $id ? array_map('intval', Database::column('SELECT workspace_id FROM workspace_users WHERE user_id = ?', [$id])) : [];
        $workspaces = Database::all('SELECT id, name, archived_at FROM workspaces ORDER BY name');
        return $this->partial('users/form', ['u' => $u, 'assigned' => $assigned, 'workspaces' => $workspaces]);
    }

    public function store(?int $id = null): Response
    {
        $rules = [
            'name' => 'required|string|max:120',
            'email' => 'required|email|max:190',
            'role' => 'required|in:admin,campaign_manager,team_member',
            'workspace_ids' => 'array',
            'password' => $id ? 'string' : 'required|string',
        ];
        $d = Validator::validate($this->request->body, $rules);
        if ($d['password'] !== null && $d['password'] !== '') {
            if ($e = AuthenticationService::validatePassword($d['password'], (string)$this->request->input('password_confirm', $d['password']))) {
                throw new ValidationException($e);
            }
        }
        $roleId = (int)Database::value('SELECT id FROM roles WHERE slug = ?', [$d['role']]);
        $wsIds = array_values(array_unique(array_map('intval', $d['workspace_ids'] ?? [])));
        $dup = Database::value('SELECT id FROM users WHERE email = ? AND id <> ?', [$d['email'], $id ?? 0]);
        if ($dup) {
            throw ValidationException::one('email', 'Another user already uses this email.');
        }
        if ($id && (int)$id === (int)$this->user['id'] && $d['role'] !== 'admin') {
            throw ValidationException::one('role', 'You cannot remove your own administrator role.');
        }
        Database::transaction(function () use ($id, $d, $roleId, $wsIds) {
            if ($id) {
                $old = Database::one('SELECT u.name, u.email, r.slug AS role FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = ?', [$id]);
                $upd = ['name' => $d['name'], 'email' => $d['email'], 'role_id' => $roleId, 'updated_by' => $this->user['id']];
                if ($d['password']) {
                    $upd['password_hash'] = password_hash($d['password'], PASSWORD_DEFAULT);
                    $upd['must_change_password'] = 1;
                }
                Database::update('users', $upd, ['id' => $id]);
                AuditLogService::log($old['role'] !== $d['role'] ? 'user.role_change' : 'user.edit', 'user', $id, $old, ['name' => $d['name'], 'email' => $d['email'], 'role' => $d['role']] + ($d['password'] ? ['password' => 'reset (temporary)'] : []));
            } else {
                $id = Database::insert('users', [
                    'name' => $d['name'], 'email' => $d['email'], 'password_hash' => password_hash($d['password'], PASSWORD_DEFAULT),
                    'role_id' => $roleId, 'is_active' => 1, 'must_change_password' => 1, 'created_by' => $this->user['id'],
                ]);
                Database::insert('user_preferences', ['user_id' => $id]);
                AuditLogService::log('user.create', 'user', $id, null, ['name' => $d['name'], 'email' => $d['email'], 'role' => $d['role']]);
            }
            $oldWs = array_map('intval', Database::column('SELECT workspace_id FROM workspace_users WHERE user_id = ?', [$id]));
            sort($oldWs);
            $newWs = $wsIds;
            sort($newWs);
            if ($oldWs !== $newWs) {
                Database::run('DELETE FROM workspace_users WHERE user_id = ?', [$id]);
                foreach ($newWs as $w) {
                    Database::run('INSERT IGNORE INTO workspace_users (workspace_id, user_id) VALUES (?, ?)', [$w, $id]);
                }
                AuditLogService::log('user.assignment_change', 'user', $id, ['workspace_ids' => $oldWs], ['workspace_ids' => $newWs]);
            }
        });
        return $this->done($id ? 'User saved.' : 'User invited. Share the temporary password securely; they must change it at first sign-in.', '/users');
    }

    public function deactivate(int $id): Response
    {
        if ($id === (int)$this->user['id']) {
            throw ValidationException::one('id', 'You cannot deactivate yourself.');
        }
        Database::transaction(function () use ($id) {
            Database::update('users', ['is_active' => 0, 'deactivated_at' => Database::now(), 'updated_by' => $this->user['id']], ['id' => $id]);
            AuditLogService::log('user.deactivate', 'user', $id, ['is_active' => 1], ['is_active' => 0], $this->request->str('reason') ?: null);
        });
        return $this->done('User deactivated. Their history keeps their name with a “(deactivated)” tag.', '/users');
    }

    public function reactivate(int $id): Response
    {
        Database::transaction(function () use ($id) {
            Database::update('users', ['is_active' => 1, 'deactivated_at' => null, 'updated_by' => $this->user['id']], ['id' => $id]);
            AuditLogService::log('user.reactivate', 'user', $id, ['is_active' => 0], ['is_active' => 1]);
        });
        return $this->done('User reactivated.', '/users');
    }
}
