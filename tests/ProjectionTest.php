<?php
declare(strict_types=1);

namespace Tests;

use App\Services\ExpectationService;
use App\Services\ProjectionService;
use App\Services\ScheduleService;

final class ProjectionTest extends TestCase
{
    public function testExpectedByTodayLinearWithPauses(): void
    {
        $c = ['planned_launch_date' => '2026-03-02', 'actual_launch_date' => '2026-03-02', 'planned_end_date' => '2026-03-27', 'actual_end_date' => null, 'sending_weekdays' => '[1,2,3,4,5]'];
        $p = ScheduleService::progress($c, '2026-03-11', ['2026-03-04', '2026-03-05']);
        // 5 of 18 eligible days completed; pauses do not count as elapsed.
        $this->assertEqualsDelta(30000 * 5 / 18, ExpectationService::expected(30000, $p['completed_days'], $p['total_days']));
        $noPause = ScheduleService::progress($c, '2026-03-11');
        $this->assertEqualsDelta(30000 * 7 / 20, ExpectationService::expected(30000, $noPause['completed_days'], $noPause['total_days']));
    }

    public function testLagMode(): void
    {
        $this->assertEqualsDelta(0.0, ExpectationService::expected(196, 3, 20, 3), 1e-9, 'replies shifted by 3 days');
        $this->assertEqualsDelta(196 * 2 / 17, ExpectationService::expected(196, 5, 20, 3));
        $this->assertEqualsDelta(0.0, ExpectationService::expected(13.72, 6, 20, 7), 1e-9, 'meetings shifted by 3 + 4, floored at 0');
        $this->assertEqualsDelta(13.72, ExpectationService::expected(13.72, 20, 20, 7), 1e-9, 'full plan at the end');
    }

    public function testMilestoneInterpolation(): void
    {
        $dates = ScheduleService::eligibleSendingDays('2026-03-02', '2026-03-13', [1, 2, 3, 4, 5]);
        $ms = [['week_start' => '2026-03-02', 'expected_emails' => 1000], ['week_start' => '2026-03-09', 'expected_emails' => 2000]];
        // As of Wed 11 March: week 1 complete + 3/5 of week 2.
        $this->assertEqualsDelta(1000 + 2000 * 3 / 5, ExpectationService::fromMilestones($ms, 'expected_emails', $dates, '2026-03-11'));
    }

    public function testVariance(): void
    {
        $v = ExpectationService::variance(80.0, 100.0);
        $this->assertEqualsDelta(-20, $v['abs']);
        $this->assertEqualsDelta(-0.2, $v['pct']);
        $this->assertNull(ExpectationService::variance(5.0, 0.0)['pct'], 'N/A when expected is 0');
        $this->assertSame('−0.8 pp', fmt_pp(0.012, 0.02));
    }

    public function testInsufficientData(): void
    {
        $s = ProjectionService::sufficiency(320, 3, 500, 5);
        $this->assertFalse($s['sufficient']);
        $this->assertTrue(str_contains((string)$s['reason'], 'Insufficient data for a reliable projection'));
        $a = ProjectionService::methodA(2, 3, 20, false);
        $this->assertNull($a['projected_booked']);
        $b = ProjectionService::methodB(['sufficient' => false]);
        $this->assertNull($b['projected_booked']);
        $this->assertSame(ProjectionService::INSUFFICIENT, $b['message']);
    }

    public function testMethodA(): void
    {
        $a = ProjectionService::methodA(6, 10, 20, true);
        $this->assertEqualsDelta(12, $a['projected_booked']);
        $this->assertSame('Simple pace estimate', $a['label']);
    }

    private function bParams(array $o = []): array
    {
        return $o + [
            'sufficient' => true, 'booked_so_far' => 5, 'meetings_due_sample' => 4, 'planned_reachable' => 9800, 'reachable_contacted' => 4900,
            'remaining_days' => 10, 'reply_delay' => 3, 'booking_delay' => 4, 'daily_effective_capacity' => 1500, 'avg_touches' => 3,
            'lead_bounce' => 0.02, 'available_unstarted' => 10000,
            'observed_reply_rate' => 0.02, 'observed_positive_ratio' => 0.2, 'observed_booking_rate' => 0.35,
            'observed_attendance_rate' => null, 'observed_qualification_rate' => null,
            'planned_reply_rate' => 0.02, 'planned_positive_ratio' => 0.2, 'planned_booking_rate' => 0.35, 'planned_attendance_rate' => 0.8, 'planned_qualification_rate' => 0.8,
            'pipeline_positive' => 2, 'commitment_type' => 'booked',
        ];
    }

    public function testMethodBLatePeriodCutoff(): void
    {
        $b = ProjectionService::methodB($this->bParams());
        // Only 10 − (3 + 4) = 3 usable days: 3 × 1500 / 3 × 0.98 = 1470 reachable.
        $this->assertSame(3, $b['usable_days']);
        $this->assertEqualsDelta(1470, $b['remaining_reachable']);
        $expectedAdditional = (1470 * 0.02 * 0.2 + 2) * 0.35;
        $this->assertEqualsDelta(5 + $expectedAdditional, $b['projected_booked']);
        $this->assertEqualsDelta((5 + $expectedAdditional) * 0.8, $b['projected_attended'], 1e-9, 'planned attendance when < 10 meetings');
        $none = ProjectionService::methodB($this->bParams(['remaining_days' => 6]));
        $this->assertEqualsDelta(0, $none['remaining_reachable'], 1e-9, 'everything after the cut-off is excluded');
    }

    public function testMethodBLimitedByLeadsAndPlan(): void
    {
        $b = ProjectionService::methodB($this->bParams(['remaining_days' => 30, 'available_unstarted' => 500]));
        $this->assertEqualsDelta(490, $b['remaining_reachable']);
        $b = ProjectionService::methodB($this->bParams(['remaining_days' => 30, 'reachable_contacted' => 9700]));
        $this->assertEqualsDelta(100, $b['remaining_reachable']);
        $b = ProjectionService::methodB($this->bParams(['reachable_contacted' => 12000]));
        $this->assertEqualsDelta(0, $b['remaining_reachable'], 1e-9, 'never negative');
    }

    public function testMethodBZeroPositivesUsesPlannedRate(): void
    {
        $b = ProjectionService::methodB($this->bParams(['observed_positive_ratio' => null, 'observed_booking_rate' => null, 'booked_so_far' => 0, 'pipeline_positive' => 0]));
        $this->assertTrue(in_array('Using planned rate for positive ratio', $b['flags'], true));
        $this->assertTrue(in_array('Using planned rate for booking rate', $b['flags'], true));
        $this->assertTrue($b['projected_booked'] > 0);
    }
}
