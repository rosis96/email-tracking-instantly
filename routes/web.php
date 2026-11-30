<?php
declare(strict_types=1);

use App\Controllers\AccountController;
use App\Controllers\AlertController;
use App\Controllers\AnalyticsController;
use App\Controllers\AuditController;
use App\Controllers\AuthController;
use App\Controllers\BackupController;
use App\Controllers\CalendarController;
use App\Controllers\CampaignController;
use App\Controllers\DailyController;
use App\Controllers\DashboardController;
use App\Controllers\InfrastructureController;
use App\Controllers\InstallController;
use App\Controllers\LeadController;
use App\Controllers\MeetingController;
use App\Controllers\PlannerController;
use App\Controllers\ReportController;
use App\Controllers\SettingsController;
use App\Controllers\TaskController;
use App\Controllers\UserController;
use App\Controllers\WorkspaceController;
use App\Core\Router;

return static function (Router $r): void {
    $open = ['auth' => false];

    // Installer (only before installed.lock exists; InstallMiddleware enforces this)
    $r->get('/install', [InstallController::class, 'index'], $open);
    $r->post('/install/run', [InstallController::class, 'run'], $open);
    $r->get('/install/admin', [InstallController::class, 'adminForm'], $open);
    $r->post('/install/admin', [InstallController::class, 'adminStore'], $open);

    // Authentication
    $r->get('/login', [AuthController::class, 'loginForm'], $open);
    $r->post('/login', [AuthController::class, 'login'], $open);
    $r->post('/logout', [AuthController::class, 'logout']);
    $r->get('/account/password', [AuthController::class, 'passwordForm']);
    $r->post('/account/password', [AuthController::class, 'passwordUpdate']);
    $r->get('/account', [AccountController::class, 'index']);
    $r->post('/account', [AccountController::class, 'update']);

    // Overview
    $r->get('/', [DashboardController::class, 'index']);
    $r->get('/dashboard', [DashboardController::class, 'index']);
    $r->get('/calendar', [CalendarController::class, 'index']);
    $r->get('/calendar/events/create', [CalendarController::class, 'create']);
    $r->post('/calendar/events', [CalendarController::class, 'store']);
    $r->get('/alerts', [AlertController::class, 'index']);
    $r->post('/alerts/bulk', [AlertController::class, 'bulk']);
    $r->post('/alerts/evaluate', [AlertController::class, 'evaluate']);
    $r->get('/alerts/{id}', [AlertController::class, 'show']);
    $r->post('/alerts/{id}/status', [AlertController::class, 'status']);
    $r->post('/alerts/{id}/assign', [AlertController::class, 'assign']);
    $r->get('/alerts/{id}/task', [AlertController::class, 'taskForm']);
    $r->get('/tasks', [TaskController::class, 'index']);
    $r->get('/tasks/create', [TaskController::class, 'create']);
    $r->post('/tasks', [TaskController::class, 'store']);
    $r->post('/tasks/{id}', [TaskController::class, 'update']);

    // Workspaces
    $r->get('/workspaces', [WorkspaceController::class, 'index']);
    $r->get('/workspaces/create', [WorkspaceController::class, 'create'], ['ability' => 'workspace.create']);
    $r->post('/workspaces', [WorkspaceController::class, 'store'], ['ability' => 'workspace.create']);
    $r->get('/workspaces/{id}', [WorkspaceController::class, 'show']);
    $r->get('/workspaces/{id}/edit', [WorkspaceController::class, 'edit']);
    $r->post('/workspaces/{id}', [WorkspaceController::class, 'update']);
    $r->post('/workspaces/{id}/archive', [WorkspaceController::class, 'archive']);
    $r->post('/workspaces/{id}/restore', [WorkspaceController::class, 'restore']);
    $r->get('/workspaces/{id}/targets/create', [WorkspaceController::class, 'targetForm']);
    $r->post('/workspaces/{id}/targets', [WorkspaceController::class, 'targetStore']);
    $r->post('/workspaces/{id}/users', [WorkspaceController::class, 'usersUpdate'], ['ability' => 'admin.users']);

    // Campaigns
    $r->get('/campaigns', [CampaignController::class, 'index']);
    $r->get('/campaigns/create', [CampaignController::class, 'create']);
    $r->post('/campaigns', [CampaignController::class, 'store']);
    $r->get('/campaigns/{id}', [CampaignController::class, 'show']);
    $r->get('/campaigns/{id}/edit', [CampaignController::class, 'edit']);
    $r->post('/campaigns/{id}', [CampaignController::class, 'update']);
    $r->get('/campaigns/{id}/status', [CampaignController::class, 'statusForm']);
    $r->post('/campaigns/{id}/status', [CampaignController::class, 'status']);
    $r->post('/campaigns/{id}/exclusions', [CampaignController::class, 'exclusionStore']);
    $r->post('/campaigns/{id}/exclusions/{eid}/delete', [CampaignController::class, 'exclusionDelete']);
    $r->post('/campaigns/{id}/reviews', [CampaignController::class, 'reviewStore']);
    $r->get('/campaigns/{id}/sequences/create', [CampaignController::class, 'sequenceForm']);
    $r->get('/campaigns/{id}/sequences/{sid}/edit', [CampaignController::class, 'sequenceForm']);
    $r->post('/campaigns/{id}/sequences', [CampaignController::class, 'sequenceStore']);
    $r->post('/campaigns/{id}/sequences/{sid}', [CampaignController::class, 'sequenceStore']);
    $r->post('/campaigns/{id}/sequences/{sid}/steps', [CampaignController::class, 'stepStore']);

    // Planner
    $r->get('/planner', [PlannerController::class, 'index'], ['ability' => 'forecast.edit']);
    $r->post('/planner/reverse/create', [PlannerController::class, 'createFromReverse']);
    $r->get('/planner/{id}', [PlannerController::class, 'show']);
    $r->post('/planner/{id}/save', [PlannerController::class, 'save']);
    $r->post('/planner/{id}/submit', [PlannerController::class, 'submit']);
    $r->post('/planner/{id}/approve', [PlannerController::class, 'approve']);
    $r->post('/planner/{id}/new-version', [PlannerController::class, 'newVersion']);

    // Backups
    $r->get('/backups', [BackupController::class, 'index']);
    $r->get('/backups/create', [BackupController::class, 'create']);
    $r->post('/backups', [BackupController::class, 'store']);
    $r->get('/backups/{id}/edit', [BackupController::class, 'edit']);
    $r->post('/backups/{id}', [BackupController::class, 'update']);
    $r->post('/backups/{id}/checklist', [BackupController::class, 'checklist']);
    $r->post('/backups/{id}/recommend', [BackupController::class, 'recommend']);
    $r->post('/backups/{id}/approve', [BackupController::class, 'approve']);
    $r->get('/backups/{id}/launch', [BackupController::class, 'launchForm']);
    $r->post('/backups/{id}/launch', [BackupController::class, 'launch']);

    // Daily updates
    $r->get('/daily', [DailyController::class, 'index'], ['ability' => 'daily.submit']);
    $r->post('/daily/save', [DailyController::class, 'save'], ['ability' => 'daily.submit']);
    $r->post('/daily/snapshot/preview', [DailyController::class, 'snapshotPreview'], ['ability' => 'daily.submit']);
    $r->post('/daily/snapshot/save', [DailyController::class, 'snapshotSave'], ['ability' => 'daily.submit']);
    $r->get('/daily/row/{id}', [DailyController::class, 'rowPanel'], ['ability' => 'daily.submit']);
    $r->post('/daily/row/{id}', [DailyController::class, 'rowSave'], ['ability' => 'daily.submit']);

    // Infrastructure
    $r->get('/infrastructure', [InfrastructureController::class, 'index']);
    $r->get('/infrastructure/batches/create', [InfrastructureController::class, 'batchForm']);
    $r->post('/infrastructure/batches', [InfrastructureController::class, 'batchStore']);
    $r->get('/infrastructure/batches/{id}', [InfrastructureController::class, 'batchShow']);
    $r->get('/infrastructure/batches/{id}/edit', [InfrastructureController::class, 'batchForm']);
    $r->post('/infrastructure/batches/{id}', [InfrastructureController::class, 'batchStore']);
    $r->post('/infrastructure/batches/{id}/confirm', [InfrastructureController::class, 'confirm']);
    $r->get('/infrastructure/allocations/create', [InfrastructureController::class, 'allocationForm']);
    $r->get('/infrastructure/allocations/{id}/edit', [InfrastructureController::class, 'allocationForm']);
    $r->post('/infrastructure/allocations', [InfrastructureController::class, 'allocationStore']);
    $r->post('/infrastructure/allocations/{id}', [InfrastructureController::class, 'allocationStore']);
    $r->get('/warmup', [InfrastructureController::class, 'warmup']);

    // Leads
    $r->get('/leads', [LeadController::class, 'index']);
    $r->get('/leads/create', [LeadController::class, 'form']);
    $r->post('/leads', [LeadController::class, 'store']);
    $r->post('/leads/allocations', [LeadController::class, 'allocate']);
    $r->get('/leads/{id}', [LeadController::class, 'show']);
    $r->get('/leads/{id}/edit', [LeadController::class, 'form']);
    $r->get('/leads/{id}/allocate', [LeadController::class, 'allocateForm']);
    $r->post('/leads/{id}', [LeadController::class, 'store']);

    // Analytics & meetings & reports
    $r->get('/analytics/expected', [AnalyticsController::class, 'expected'], ['ability' => 'report.view']);
    $r->get('/meetings', [MeetingController::class, 'index'], ['ability' => 'report.view']);
    $r->get('/meetings/create', [MeetingController::class, 'form']);
    $r->post('/meetings', [MeetingController::class, 'store']);
    $r->get('/meetings/{id}/edit', [MeetingController::class, 'form']);
    $r->post('/meetings/{id}', [MeetingController::class, 'store']);
    $r->get('/reports', [ReportController::class, 'index'], ['ability' => 'report.view']);
    $r->get('/reports/workspace/{id}', [ReportController::class, 'workspace'], ['ability' => 'report.view']);
    $r->get('/reports/workspace/{id}/print', [ReportController::class, 'printWorkspace'], ['ability' => 'report.view']);

    // Administration
    $r->get('/users', [UserController::class, 'index'], ['ability' => 'admin.users']);
    $r->get('/users/create', [UserController::class, 'form'], ['ability' => 'admin.users']);
    $r->post('/users', [UserController::class, 'store'], ['ability' => 'admin.users']);
    $r->get('/users/{id}/edit', [UserController::class, 'form'], ['ability' => 'admin.users']);
    $r->post('/users/{id}', [UserController::class, 'store'], ['ability' => 'admin.users']);
    $r->post('/users/{id}/deactivate', [UserController::class, 'deactivate'], ['ability' => 'admin.users']);
    $r->post('/users/{id}/reactivate', [UserController::class, 'reactivate'], ['ability' => 'admin.users']);
    $r->get('/audit', [AuditController::class, 'index'], ['ability' => 'audit.view']);
    $r->get('/audit/{id}', [AuditController::class, 'show'], ['ability' => 'audit.view']);
    $r->get('/settings', [SettingsController::class, 'index'], ['ability' => 'admin.settings']);
    $r->post('/settings', [SettingsController::class, 'update'], ['ability' => 'admin.settings']);
    $r->post('/settings/lookups', [SettingsController::class, 'lookupStore'], ['ability' => 'admin.settings']);
    $r->post('/settings/lookups/{id}', [SettingsController::class, 'lookupToggle'], ['ability' => 'admin.settings']);
    $r->post('/settings/backup', [SettingsController::class, 'backupCreate'], ['ability' => 'admin.backups']);
    $r->get('/settings/backup/{name}', [SettingsController::class, 'backupDownload'], ['ability' => 'admin.backups']);
    $r->post('/settings/demo/enable', [SettingsController::class, 'demoEnable'], ['ability' => 'admin.settings']);
    $r->post('/settings/demo/remove', [SettingsController::class, 'demoRemove'], ['ability' => 'admin.settings']);
};
