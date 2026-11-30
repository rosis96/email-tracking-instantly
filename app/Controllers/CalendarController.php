<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\Response;
use App\Services\CalendarService;
use App\Services\CampaignService;
use App\Services\PermissionService;
use App\Services\WorkspaceService;

final class CalendarController extends Controller
{
    public function index(): Response
    {
        $ids = WorkspaceService::visibleIds($this->user, false);
        // Cheap guard: build automatic events once if none exist yet for visible workspaces.
        if ($ids && !(int)Database::value('SELECT COUNT(*) FROM calendar_events WHERE workspace_id IN ' . Database::in($ids), $ids)) {
            foreach ($ids as $id) {
                CalendarService::regenerate((int)$id);
            }
        }
        $ws = $this->selectedWorkspaceId();
        return $this->view('calendar/index', [
            'pageTitle' => 'Campaign Calendar',
            'campaigns' => CampaignService::options($this->user, $ws),
            'managers' => $this->users(false),
            'types' => CalendarService::TYPES,
            'selectedWs' => $ws,
            'canManage' => $ids && ($ws ? $this->can('calendar.manage', $ws) : PermissionService::can($this->user, 'calendar.manage', $ids[0] ?? null)),
            'hasWorkspaces' => (bool)$ids,
            'scripts' => ['calendar'],
            'styles' => ['calendar'],
        ]);
    }

    public function create(): Response
    {
        $ws = array_filter(WorkspaceService::options($this->user), fn($n, $id) => $this->can('calendar.manage', (int)$id), ARRAY_FILTER_USE_BOTH);
        return $this->partial('calendar/form', [
            'workspaces' => $ws,
            'campaigns' => CampaignService::options($this->user),
            'selectedWs' => $this->selectedWorkspaceId(),
            'date' => (string)($this->request->query['date'] ?? ''),
        ]);
    }

    public function store(): Response
    {
        CalendarService::addManual($this->request->body, $this->user);
        return $this->done('Event added to the calendar.');
    }
}
