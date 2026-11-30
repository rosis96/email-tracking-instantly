<?php
declare(strict_types=1);

namespace Tests;

use App\Core\Database;
use App\Helpers\Dates;
use App\Services\BackupCampaignService;
use App\Services\CalendarService;
use App\Services\CampaignHealthService;
use App\Services\ForecastService;
use App\Services\ReportingPeriodService;
use App\Services\ReportingService;

final class ContingencyTest extends TestCase
{
    /** Builds a workspace with a commitment, an active primary with 10 days of data, and a planned backup with its own forecast. */
    private function scenario(array $admin): array
    {
        Dates::$fixedToday = '2026-03-16';
        $ws = $this->makeWorkspace(['service_start_date' => '2026-03-01']);
        ReportingPeriodService::ensureForWorkspace(Database::find('workspaces', $ws), '2026-03-16');
        $period = ReportingPeriodService::forDate($ws, '2026-03-16');
        Database::insert('workspace_targets', ['workspace_id' => $ws, 'reporting_period_id' => $period['id'], 'meeting_commitment' => 20, 'commitment_type' => 'booked', 'effective_from' => '2026-03-01', 'set_by' => $admin['id']]);
        $primary = $this->makeCampaign($ws, ['planned_launch_date' => '2026-03-02', 'actual_launch_date' => '2026-03-02', 'planned_end_date' => '2026-03-31']);
        $fid = ForecastService::createVersion(Database::find('campaigns', $primary), $admin);
        ForecastService::saveInputs(Database::find('campaigns', $primary), $fid, ['realistic' => ForecastService::defaultInputs('realistic', \App\Services\SettingsService::planningDefaults(),
            ['planned_unique_leads' => 6000, 'planned_accounts' => 30, 'sending_days' => 22])], 'realistic', $admin);
        ForecastService::approve(Database::find('campaigns', $primary), $fid, $admin);
        foreach (\App\Services\ScheduleService::eligibleSendingDays('2026-03-02', '2026-03-13', [1, 2, 3, 4, 5]) as $d) {
            Database::insert('daily_campaign_metrics', ['campaign_id' => $primary, 'workspace_id' => $ws, 'reporting_date' => $d, 'unique_leads_contacted' => 200, 'unique_leads_bounced' => 4,
                'total_emails_sent' => 600, 'unique_leads_replied' => 3, 'positive_replies' => 1, 'meetings_booked' => 0]);
        }
        $backup = $this->makeCampaign($ws, ['type' => 'backup', 'status' => 'planning', 'actual_launch_date' => null, 'planned_launch_date' => '2026-03-17', 'planned_end_date' => '2026-03-31']);
        $bfid = ForecastService::createVersion(Database::find('campaigns', $backup), $admin);
        ForecastService::saveInputs(Database::find('campaigns', $backup), $bfid, ['realistic' => ForecastService::defaultInputs('realistic', \App\Services\SettingsService::planningDefaults(),
            ['planned_unique_leads' => 3000, 'planned_accounts' => 10, 'sending_days' => 11])], 'realistic', $admin);
        BackupCampaignService::ensureDetail(Database::find('campaigns', $backup), $admin);
        return [$ws, $primary, $backup, $period];
    }

    public function testDbInactiveBackupForecastDoesNotCount(): void
    {
        $admin = $this->makeUser('admin');
        [$ws, $primary, $backup] = $this->scenario($admin);
        $a = CampaignHealthService::analyzeWorkspace(Database::find('workspaces', $ws));
        $this->assertSame(1, $a['active_campaigns'], 'only the active primary is projected');
        $this->assertTrue(!isset($a['campaign_analyses'][$backup]), 'backup not in the projection');
        $before = $a['projected'];
        $this->assertTrue($before !== null && $before < 20, 'primary alone falls short');
        // Approve + confirm launch → it starts counting.
        Database::update('backup_campaign_details', ['backup_status' => 'approved'], ['campaign_id' => $backup]);
        BackupCampaignService::confirmLaunch($backup, '2026-03-16', $admin);
        $c = Database::find('campaigns', $backup);
        $this->assertSame('active', $c['status']);
        $this->assertSame('2026-03-16', $c['actual_launch_date']);
        $a2 = CampaignHealthService::analyzeWorkspace(Database::find('workspaces', $ws));
        $this->assertSame(2, $a2['active_campaigns'], 'activated backup now counts');
    }

    public function testDbRecommendationListsCriteria(): void
    {
        $admin = $this->makeUser('admin');
        [, , $backup] = $this->scenario($admin);
        $eval = BackupCampaignService::recommend($backup, $admin);
        $this->assertSame(7, count($eval['criteria']));
        $keys = array_column($eval['criteria'], 'key');
        $this->assertSame(['primary_data', 'below_commitment', 'shortfall_threshold', 'time_left', 'readiness', 'capacity', 'expected_meetings'], $keys);
        $this->assertFalse($eval['recommended'], 'readiness 0% fails');
        $stored = json_decode((string)Database::value('SELECT recommendation FROM backup_campaign_details WHERE campaign_id = ?', [$backup]), true);
        $this->assertSame(7, count($stored['criteria']), 'criteria stored for the card');
    }

    public function testDbCalendarEventsLinkToRecords(): void
    {
        $admin = $this->makeUser('admin');
        [$ws, $primary] = $this->scenario($admin);
        CalendarService::regenerate($ws);
        $launch = Database::one("SELECT * FROM calendar_events WHERE source_key = ?", ["c:$primary:launch"]);
        $this->assertSame("/campaigns/$primary", $launch['link']);
        $this->assertSame('auto', $launch['source']);
        $n = (int)Database::value('SELECT COUNT(*) FROM calendar_events WHERE workspace_id = ?', [$ws]);
        CalendarService::regenerate($ws);
        $this->assertSame($n, (int)Database::value('SELECT COUNT(*) FROM calendar_events WHERE workspace_id = ?', [$ws]), 'regeneration does not duplicate');
        $manual = CalendarService::addManual(['workspace_id' => $ws, 'title' => 'Client QBR', 'event_date' => '2026-03-20'], $admin);
        CalendarService::regenerate($ws);
        $this->assertTrue((bool)Database::find('calendar_events', $manual), 'manual events are kept');
    }

    public function testDbArchivedWorkspaceStillInReportsAndWeighted(): void
    {
        $admin = $this->makeUser('admin');
        [$ws] = $this->scenario($admin);
        $other = $this->makeWorkspace(['archived_at' => '2026-03-15 00:00:00', 'status' => 'archived']);
        $oc = $this->makeCampaign($other, ['status' => 'archived', 'archived_at' => '2026-03-15 00:00:00']);
        Database::insert('daily_campaign_metrics', ['campaign_id' => $oc, 'workspace_id' => $other, 'reporting_date' => '2026-03-03', 'unique_leads_contacted' => 100, 'unique_leads_bounced' => 0, 'unique_leads_replied' => 10]);
        $r = ReportingService::compare($admin, 'workspace', '2026-03-01', '2026-03-31');
        $this->assertSame(2, count($r['rows']), 'archived workspace still reported');
        // Weighted: (10 × 3 + 10) ÷ (10 × 196 + 100) = 40 ÷ 2060, not the mean of 30/1960 and 10/100.
        $this->assertEqualsDelta(40 / 2060, $r['total']['reply_rate'], 1e-9);
        $mean = ((30 / 1960) + (10 / 100)) / 2;
        $this->assertTrue(abs($r['total']['reply_rate'] - $mean) > 0.01, 'weighted ≠ averaged');
    }
}
