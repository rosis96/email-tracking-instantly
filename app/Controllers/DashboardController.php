<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Response;
use App\Helpers\Dates;
use App\Services\AlertService;
use App\Services\CampaignHealthService;
use App\Services\ExportService;
use App\Services\ReportingService;
use App\Services\WorkspaceService;

final class DashboardController extends Controller
{
    public function index(): Response
    {
        $ids = $this->selectedWorkspaceId() ? [$this->selectedWorkspaceId()] : WorkspaceService::visibleIds($this->user, false);
        // Keep caches fresh: stale health (> 15 min) and alerts (> 10 min) are recalculated, capped per request.
        CampaignHealthService::refreshStale($ids ?: [0], 10);
        AlertService::maybeEvaluate();
        $today = Dates::today();
        $rows = ReportingService::workspaceRows($ids, $today);
        $kpis = ReportingService::kpis($this->user, $rows, $today);
        if ($this->wantsCsv()) {
            return ExportService::csv('workspace_performance', [
                ['Workspace', 'name'], ['Manager', 'manager_name'], ['Active campaigns', 'active_campaigns'],
                ['Period', fn($r) => $r['period']['label'] ?? ''], ['Commitment', 'commitment'], ['Commitment type', 'commitment_type'],
                ['Emails planned', fn($r) => $r['emails_planned'] === null ? '' : round($r['emails_planned'])], ['Emails sent', 'emails_sent'],
                ['Leads contacted', 'leads_contacted'], ['Reply rate %', fn($r) => ExportService::pct($r['reply_rate'])],
                ['Positive reply rate %', fn($r) => ExportService::pct($r['positive_reply_rate'])], ['Booked', 'booked'],
                ['Eligible delivered', 'delivered'], ['Expected by today', fn($r) => $r['expected_by_today'] === null ? '' : round($r['expected_by_today'], 1)],
                ['Projected', fn($r) => $r['projected'] === null ? 'Insufficient data' : round($r['projected'], 1)],
                ['Shortfall', fn($r) => $r['shortfall'] === null ? '' : round($r['shortfall'], 1)],
                ['Backup', fn($r) => $r['backup'] ? $r['backup']['status'] . ' (' . round($r['backup']['readiness'] * 100) . '% ready)' : 'none'],
                ['Last data', 'last_data_at'], ['Health', fn($r) => CampaignHealthService::labelText($r['health'])], ['Health reason', 'health_reason'],
            ], $rows);
        }
        return $this->view('dashboard/index', [
            'pageTitle' => 'Master Dashboard',
            'rows' => $rows,
            'kpis' => $kpis,
            'today' => $today,
            'scripts' => ['charts'],
        ]);
    }
}
