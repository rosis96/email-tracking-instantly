<?php
declare(strict_types=1);

namespace Tests;

use App\Services\ReportingPeriodService;
use App\Services\ScheduleService;

final class ReportingPeriodTest extends TestCase
{
    public function testCalendarMonth(): void
    {
        $p = ReportingPeriodService::periodFor('2026-02-14', 'calendar_month');
        $this->assertSame('2026-02-01', $p['start']);
        $this->assertSame('2026-02-28', $p['end']);
    }

    public function testAnchor15AcrossYearBoundary(): void
    {
        $p = ReportingPeriodService::periodFor('2026-01-03', 'custom', 15);
        $this->assertSame('2025-12-15', $p['start']);
        $this->assertSame('2026-01-14', $p['end']);
        $p = ReportingPeriodService::periodFor('2025-12-15', 'custom', 15);
        $this->assertSame('2025-12-15', $p['start']);
        $periods = ReportingPeriodService::generate('custom', 15, '2025-11-20', '2026-02-20');
        $this->assertSame(['2025-11-15', '2025-12-15', '2026-01-15', '2026-02-15'], array_column($periods, 'start'));
        $this->assertSame(['2025-12-14', '2026-01-14', '2026-02-14', '2026-03-14'], array_column($periods, 'end'));
        // Consecutive, no gaps or overlaps.
        for ($i = 1; $i < count($periods); $i++) {
            $this->assertSame(\App\Helpers\Dates::addDays($periods[$i - 1]['end'], 1), $periods[$i]['start']);
        }
    }

    public function testAnchor28InFebruary(): void
    {
        $p = ReportingPeriodService::periodFor('2026-03-10', 'custom', 28);
        $this->assertSame('2026-02-28', $p['start']);
        $this->assertSame('2026-03-27', $p['end']);
    }

    public function testEligibleDaysAndProgress(): void
    {
        $days = ScheduleService::eligibleSendingDays('2026-03-02', '2026-03-13', [1, 2, 3, 4, 5], ['2026-03-04', '2026-03-05']);
        $this->assertSame(8, count($days), '10 weekdays minus 2 pause days');
        $this->assertSame([], ScheduleService::eligibleSendingDays('2026-03-13', '2026-03-02', [1, 2, 3, 4, 5]), 'end before start');
        $c = ['planned_launch_date' => '2026-03-02', 'actual_launch_date' => '2026-03-02', 'planned_end_date' => '2026-03-27', 'actual_end_date' => null, 'sending_weekdays' => '[1,2,3,4,5]'];
        $p = ScheduleService::progress($c, '2026-03-11', ['2026-03-04', '2026-03-05']);
        $this->assertSame(18, $p['total_days']);
        $this->assertSame(5, $p['completed_days'], 'Mon 2, Tue 3, Fri 6, Mon 9, Tue 10 (pauses excluded)');
        $this->assertSame(13, $p['remaining_days']);
        $future = ['planned_launch_date' => '2026-04-06', 'actual_launch_date' => null, 'planned_end_date' => '2026-04-30', 'actual_end_date' => null, 'sending_weekdays' => '[1,2,3,4,5]'];
        $f = ScheduleService::progress($future, '2026-03-11');
        $this->assertSame(0, $f['completed_days']);
        $this->assertSame('Not started', $f['label']);
        // Campaign crossing months.
        $x = ['planned_launch_date' => '2026-03-23', 'actual_launch_date' => '2026-03-23', 'planned_end_date' => '2026-04-10', 'actual_end_date' => null, 'sending_weekdays' => '[1,2,3,4,5]'];
        $this->assertSame(15, ScheduleService::progress($x, '2026-04-01')['total_days']);
    }
}
