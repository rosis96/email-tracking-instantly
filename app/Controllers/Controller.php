<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Services\AlertService;
use App\Services\NotificationService;
use App\Services\PermissionService;
use App\Services\ReportingService;
use App\Services\WorkspaceService;

abstract class Controller
{
    public function __construct(protected Request $request, protected ?array $user)
    {
    }

    protected function view(string $template, array $data = [], string $layout = 'app'): Response
    {
        $flash = Session::pullFlash();
        $old = Session::pullOld();
        View::$shared['_old'] = $old['old'];
        View::$shared['_errors'] = $old['errors'];
        $shell = [];
        if ($this->user && $layout === 'app') {
            $shell = [
                'navAlerts' => AlertService::openCount($this->user),
                'navUnread' => NotificationService::unreadCount((int)$this->user['id']),
                'navWorkspaces' => WorkspaceService::options($this->user),
                'selectedWorkspace' => $this->selectedWorkspaceId(),
                'range' => ReportingService::range($this->request->query),
            ];
        }
        $html = View::render($template, array_merge($shell, ['flash' => $flash], $data), $layout);
        return Response::html($html);
    }

    /** Partial for side panels (no layout). */
    protected function partial(string $template, array $data = []): Response
    {
        View::$shared['_old'] = [];
        View::$shared['_errors'] = [];
        return Response::html(View::render($template, $data + ['inPanel' => true], null));
    }

    protected function json(mixed $data, int $status = 200): Response
    {
        return Response::json($data, $status);
    }

    /** Success response for forms: JSON for AJAX, otherwise flash + redirect. */
    protected function done(string $message, ?string $redirect = null, array $extra = []): Response
    {
        if ($this->request->isAjax()) {
            return Response::json(['ok' => true, 'message' => $message, 'redirect' => $redirect ? url($redirect) : null] + $extra);
        }
        Session::flash('success', $message);
        return $redirect ? Response::redirect($redirect) : Response::back('/');
    }

    protected function authorize(string $ability, ?int $workspaceId = null): void
    {
        PermissionService::authorize($this->user, $ability, $workspaceId);
    }

    protected function can(string $ability, ?int $workspaceId = null): bool
    {
        return PermissionService::can($this->user, $ability, $workspaceId);
    }

    /** Workspace chosen in the header selector, if visible to the user. */
    protected function selectedWorkspaceId(): ?int
    {
        $id = $this->request->intOrNull('workspace');
        if ($id === null) {
            return null;
        }
        return PermissionService::can($this->user, 'workspace.view', $id) ? $id : null;
    }

    protected function selectedWorkspace(): ?array
    {
        $id = $this->selectedWorkspaceId();
        return $id ? Database::find('workspaces', $id) : null;
    }

    protected function notFoundUnless(mixed $v): void
    {
        if (!$v) {
            throw new HttpException(404);
        }
    }

    /**
     * Server-side pagination/sort/search.
     * @param string $select "SELECT ... FROM ... " (without WHERE)
     * @param array $sortMap key => SQL expression
     */
    protected function paginate(string $select, string $where, array $params, array $sortMap, string $defaultSort, string $defaultDir = 'asc', ?string $countSql = null): array
    {
        $per = (int)($this->request->query['per'] ?? ($this->user['prefs']['table_page_size'] ?? 25));
        if (!in_array($per, [25, 50, 100], true)) {
            $per = 25;
        }
        $page = max(1, (int)($this->request->query['page'] ?? 1));
        $sort = (string)($this->request->query['sort'] ?? $defaultSort);
        if (!isset($sortMap[$sort])) {
            $sort = $defaultSort;
        }
        $dir = strtolower((string)($this->request->query['dir'] ?? $defaultDir)) === 'desc' ? 'DESC' : 'ASC';
        $total = (int)Database::value($countSql ?? ('SELECT COUNT(*) FROM (' . $select . ' WHERE ' . $where . ') x'), $params);
        $pages = max(1, (int)ceil($total / $per));
        $page = min($page, $pages);
        $rows = Database::all($select . ' WHERE ' . $where . ' ORDER BY ' . $sortMap[$sort] . ' ' . $dir . ' LIMIT ' . $per . ' OFFSET ' . (($page - 1) * $per), $params);
        return ['rows' => $rows, 'total' => $total, 'page' => $page, 'pages' => $pages, 'per' => $per, 'sort' => $sort, 'dir' => strtolower($dir)];
    }

    /** All rows for a CSV export of the current filter (capped). */
    protected function exportRows(string $select, string $where, array $params, string $order, int $cap = 50000): array
    {
        return Database::all($select . ' WHERE ' . $where . ' ORDER BY ' . $order . ' LIMIT ' . $cap, $params);
    }

    protected function wantsCsv(): bool
    {
        return ($this->request->query['export'] ?? '') === 'csv';
    }

    protected function users(bool $activeOnly = true): array
    {
        $out = [];
        foreach (Database::all('SELECT id, name, is_active FROM users ' . ($activeOnly ? 'WHERE is_active = 1 ' : '') . 'ORDER BY name') as $u) {
            $out[(int)$u['id']] = $u['name'] . ((int)$u['is_active'] ? '' : ' (deactivated)');
        }
        return $out;
    }

    protected function lookups(string $group): array
    {
        return Database::column('SELECT value FROM lookup_options WHERE `group` = ? AND is_active = 1 ORDER BY sort_order, value', [$group]);
    }
}
