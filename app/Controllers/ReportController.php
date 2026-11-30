<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\HttpException;
use App\Core\Response;
use App\Services\ExportService;
use App\Services\PermissionService;
use App\Services\ReportingPeriodService;
use App\Services\ReportingService;

/** Historical reports. Weighted aggregates; archived workspaces and campaigns stay reportable. */
final class ReportController extends Controller
{
    public function index(): Response
    {
        $wsId = $this->selectedWorkspaceId();
        $ws = $wsId ? Database::find('workspaces', $wsId) : null;
        $range = ReportingService::range($this->request->query, $ws);
        $dim = (string)($this->request->query['dimension'] ?? 'month');
        if (!isset(ReportingService::DIMENSIONS[$dim])) {
            $dim = 'month';
        }
        $result = ReportingService::compare($this->user, $dim, $range['from'], $range['to'], $wsId);
        if ($this->wantsCsv()) {
            $this->authorize('export.csv', $wsId);
            $rows = $result['rows'];
            $rows[] = ['dim' => 'TOTAL (weighted)', 'campaigns' => '', 'day_rows' => ''] + $result['total'];
            return ExportService::csv('report_' . $dim . '_' . $range['from'] . '_' . $range['to'], [
                [$result['label'], 'dim'], ['Campaigns', 'campaigns'], ['Day rows', 'day_rows'], ['Emails sent', 'total_emails_sent'],
                ['Leads contacted', 'unique_leads_contacted'], ['Reachable', fn($r) => $r['reachable_contacted'] === null ? '' : round($r['reachable_contacted'])],
                ['Replies', 'unique_leads_replied'], ['Positive', 'positive_replies'], ['Booked', 'meetings_booked'], ['Attended', 'meetings_attended'], ['Qualified', 'meetings_qualified'],
                ['Reply rate %', fn($r) => ExportService::pct($r['reply_rate'])], ['Positive ratio %', fn($r) => ExportService::pct($r['positive_ratio'])],
                ['Positive reply rate %', fn($r) => ExportService::pct($r['positive_reply_rate'])], ['Booking conversion %', fn($r) => ExportService::pct($r['booking_conversion'])],
                ['Email bounce rate %', fn($r) => ExportService::pct($r['email_bounce_rate'])],
            ], $rows);
        }
        [$scope, $params] = PermissionService::scope($this->user, 'id');
        $workspaces = Database::all("SELECT id, name, archived_at, status FROM workspaces WHERE $scope ORDER BY archived_at IS NOT NULL, name", $params);
        return $this->view('reports/index', [
            'pageTitle' => 'Historical Reports', 'range' => $range, 'dim' => $dim, 'result' => $result, 'workspaces' => $workspaces, 'styles' => ['reports'],
        ]);
    }

    private function load(int $id): array
    {
        $ws = Database::one('SELECT w.*, u.name AS manager_name FROM workspaces w LEFT JOIN users u ON u.id = w.campaign_manager_id WHERE w.id = ?', [$id]);
        if (!$ws) {
            throw new HttpException(404);
        }
        $this->authorize('report.view', $id);
        ReportingPeriodService::ensureForWorkspace($ws);
        $periods = ReportingPeriodService::all($id);
        $pid = $this->request->intOrNull('period');
        $period = null;
        foreach ($periods as $p) {
            if ($pid && (int)$p['id'] === $pid) {
                $period = $p;
            }
        }
        $period ??= ReportingPeriodService::current($ws) ?? ($periods[0] ?? null);
        if (!$period) {
            throw new HttpException(404, 'This workspace has no reporting periods yet. Set a service start date.');
        }
        $report = ReportingService::workspaceReport($ws, $period);
        $planned = array_sum(ReportingService::plannedDaily(array_map('intval', [$id]), $period['period_start'], $period['period_end']));
        $plannedMeetings = array_sum(ReportingService::plannedDaily([$id], $period['period_start'], $period['period_end'], 'meetings_booked'));
        return ['ws' => $ws, 'periods' => $periods, 'period' => $period, 'r' => $report, 'plannedEmails' => $planned, 'plannedMeetings' => $plannedMeetings,
            'pageTitle' => 'Report: ' . $ws['name'], 'breadcrumbs' => [['Historical Reports', '/reports'], [$ws['name'], '/workspaces/' . $id]], 'styles' => ['reports']];
    }

    public function workspace(int $id): Response
    {
        return $this->view('reports/workspace', $this->load($id) + ['print' => false]);
    }

    public function printWorkspace(int $id): Response
    {
        return $this->view('reports/workspace', $this->load($id) + ['print' => true], 'print');
    }
}
