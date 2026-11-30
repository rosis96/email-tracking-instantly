<?php
declare(strict_types=1);

namespace Tests;

use App\Core\Database;
use App\Services\MeetingService;

final class MeetingTest extends TestCase
{
    public function testRescheduleIsNotDoubleCounted(): void
    {
        $m = ['booking_date' => '2026-03-05', 'scheduled_date' => '2026-03-10', 'status' => 'booked', 'qualification' => 'pending', 'reschedule_count' => 0];
        $r = MeetingService::reschedule($m, '2026-04-02');
        $this->assertSame(1, $r['reschedule_count']);
        $this->assertSame('2026-04-02', $r['scheduled_date']);
        $march = MeetingService::countsFromRecords([$r], '2026-03-01', '2026-03-31', '2026-03-20');
        $this->assertSame(1, $march['booked'], 'booked once, in the period of booking_date');
        $april = MeetingService::countsFromRecords([$r], '2026-04-01', '2026-04-30', '2026-03-20');
        $this->assertSame(0, $april['booked']);
        $r['status'] = 'attended';
        $r['qualification'] = 'qualified';
        $april = MeetingService::countsFromRecords([$r], '2026-04-01', '2026-04-30', '2026-04-10');
        $this->assertSame(1, $april['attended'], 'attended counts in the scheduled period');
        $this->assertSame(1, $april['qualified']);
        $this->assertSame(0, MeetingService::countsFromRecords([$r], '2026-03-01', '2026-03-31', '2026-04-10')['attended']);
    }

    public function testDueExcludesCancelledAndPendingReschedules(): void
    {
        $rows = [
            ['booking_date' => '2026-03-02', 'scheduled_date' => '2026-03-05', 'status' => 'attended', 'qualification' => 'qualified'],
            ['booking_date' => '2026-03-02', 'scheduled_date' => '2026-03-06', 'status' => 'no_show', 'qualification' => 'pending'],
            ['booking_date' => '2026-03-02', 'scheduled_date' => '2026-03-06', 'status' => 'cancelled', 'qualification' => 'pending'],
            ['booking_date' => '2026-03-02', 'scheduled_date' => '2026-03-09', 'status' => 'rescheduled', 'qualification' => 'pending', 'reschedule_count' => 1],
            ['booking_date' => '2026-03-03', 'scheduled_date' => '2026-03-25', 'status' => 'scheduled', 'qualification' => 'pending'],
        ];
        $c = MeetingService::countsFromRecords($rows, '2026-03-01', '2026-03-31', '2026-03-20');
        $this->assertSame(5, $c['booked']);
        $this->assertSame(2, $c['due']);
        $this->assertSame(1, $c['upcoming']);
        $this->assertSame(1, $c['cancelled']);
    }

    public function testAggregateSource(): void
    {
        $c = MeetingService::countsFromAggregate(['meetings_booked' => 10, 'meetings_attended' => 6, 'no_shows' => 2, 'meetings_qualified' => 5]);
        $this->assertSame(8, $c['due']);
        $this->assertEqualsDelta(5.0, MeetingService::eligible($c, 'qualified'));
        $none = MeetingService::countsFromAggregate([]);
        $this->assertNull($none['booked'], 'not reported');
    }

    public function testDbSourceOfTruthAndLateAttribution(): void
    {
        $admin = $this->makeUser('admin');
        $ws = $this->makeWorkspace(['meeting_source' => 'individual']);
        $cid = $this->makeCampaign($ws, ['actual_end_date' => '2026-03-27', 'status' => 'completed']);
        \App\Services\ReportingPeriodService::ensureForWorkspace(Database::find('workspaces', $ws), '2026-04-15');
        // Aggregate daily counts exist but the workspace uses individual records: they must not be added.
        Database::insert('daily_campaign_metrics', ['campaign_id' => $cid, 'workspace_id' => $ws, 'reporting_date' => '2026-03-10', 'meetings_booked' => 4]);
        $id = MeetingService::create(['campaign_id' => $cid, 'prospect_name' => 'A. Prospect', 'booking_date' => '2026-04-03', 'scheduled_date' => '2026-04-08', 'status' => 'scheduled'], $admin);
        $wsRow = Database::find('workspaces', $ws);
        $april = MeetingService::counts($wsRow, [$cid], '2026-04-01', '2026-04-30');
        $this->assertSame('individual', $april['source']);
        $this->assertSame(1, $april['booked'], 'booked after the campaign ended is still attributed to it');
        $all = MeetingService::counts($wsRow, [$cid], null, null);
        $this->assertSame(1, $all['booked'], 'aggregate rows ignored for an individual-source workspace');
        MeetingService::update($id, ['scheduled_date' => '2026-04-15'], $admin);
        $m = Database::find('meetings', $id);
        $this->assertSame(1, (int)$m['reschedule_count']);
        $this->assertSame(1, (int)Database::value('SELECT COUNT(*) FROM meetings WHERE campaign_id = ?', [$cid]), 'reschedule never creates a booking');
        $wsRow['meeting_source'] = 'aggregate';
        $this->assertSame(4, MeetingService::counts($wsRow, [$cid], null, null)['booked']);
    }
}
