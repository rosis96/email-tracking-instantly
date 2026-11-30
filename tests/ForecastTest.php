<?php
declare(strict_types=1);

namespace Tests;

use App\Services\ForecastService;
use App\Services\MilestoneService;
use App\Services\ScheduleService;

final class ForecastTest extends TestCase
{
    private function base(): array
    {
        return [
            'planned_unique_leads' => 10000, 'avg_touches_per_lead' => 3, 'planned_accounts' => 100, 'daily_emails_per_account' => 30,
            'sending_days' => 20, 'utilisation' => 1.0, 'lead_bounce_rate' => 0.02, 'email_bounce_rate' => 0.02, 'reply_rate' => 0.02,
            'positive_ratio' => 0.20, 'booking_rate' => 0.35, 'attendance_rate' => 0.8, 'qualification_rate' => 0.8,
        ];
    }

    public function testWorkedExample(): void
    {
        $r = ForecastService::calculate($this->base());
        $this->assertFalse($r['capacity_limited'], 'enough capacity');
        $this->assertEqualsDelta(30000, $r['emails_sent']);
        $this->assertEqualsDelta(10000, $r['leads_contacted']);
        $this->assertEqualsDelta(9800, $r['reachable_leads']);
        $this->assertEqualsDelta(196, $r['replies']);
        $this->assertEqualsDelta(39.2, $r['positive_replies']);
        $this->assertEqualsDelta(13.72, $r['meetings_booked']);
        $this->assertSame('≈14', fmt_meetings($r['meetings_booked']));
        $this->assertEqualsDelta(13.72 * 0.8, $r['meetings_attended']);
        $this->assertEqualsDelta(13.72 * 0.8 * 0.8, $r['meetings_qualified']);
    }

    public function testCapacityLimited(): void
    {
        $in = ['planned_accounts' => 10, 'sending_days' => 20, 'utilisation' => 0.85] + $this->base();
        $r = ForecastService::calculate($in);
        // 10 × 30 × 20 × 0.85 = 5,100 emails < 30,000 demand
        $this->assertTrue($r['capacity_limited']);
        $this->assertEqualsDelta(5100, $r['emails_sent']);
        $this->assertEqualsDelta(1700, $r['leads_contacted']);
        $this->assertEqualsDelta(1700 * 0.98, $r['reachable_leads']);
    }

    public function testAllocatedCapacityOverridesAccounts(): void
    {
        $in = ['allocated_daily_capacity_by_date' => ['2026-03-02' => 1000, '2026-03-03' => 1000]] + $this->base();
        $r = ForecastService::calculate($in);
        $this->assertTrue($r['used_allocations']);
        $this->assertEqualsDelta(2000, $r['theoretical_capacity']);
        $this->assertEqualsDelta(2000, $r['emails_sent']);
    }

    public function testEveryScenarioAndEligibleType(): void
    {
        $defaults = $this->base();
        $results = [];
        foreach (ForecastService::SCENARIOS as $sc) {
            $results[$sc] = ForecastService::calculate(ForecastService::defaultInputs($sc, $defaults) + ['commitment_type' => 'qualified']);
            $this->assertEqualsDelta($results[$sc]['meetings_qualified'], $results[$sc]['eligible_meetings'], 1e-9, "$sc eligible = qualified");
        }
        $this->assertTrue($results['conservative']['meetings_booked'] < $results['realistic']['meetings_booked'], 'conservative < realistic');
        $this->assertTrue($results['realistic']['meetings_booked'] < $results['optimistic']['meetings_booked'], 'realistic < optimistic');
        $this->assertEqualsDelta(13.72, $results['realistic']['meetings_booked']);
    }

    public function testZeroAndInvalidInputsNoDivisionErrors(): void
    {
        $r = ForecastService::calculate(['planned_unique_leads' => 0] + $this->base());
        $this->assertEqualsDelta(0, $r['meetings_booked']);
        $r = ForecastService::calculate(['avg_touches_per_lead' => 0] + $this->base());
        $this->assertTrue(is_finite($r['leads_contacted']));
        $this->assertArrayHasKey('avg_touches_per_lead', ForecastService::validate(['avg_touches_per_lead' => 0] + $this->base()));
        $this->assertArrayHasKey('lead_bounce_rate', ForecastService::validate(['lead_bounce_rate' => 1] + $this->base()));
        $this->assertArrayHasKey('reply_rate', ForecastService::validate(['reply_rate' => 1.5] + $this->base()));
    }

    public function testMilestonesSumToPlan(): void
    {
        $out = ForecastService::calculate($this->base());
        $dates = ScheduleService::eligibleSendingDays('2026-03-02', '2026-03-27', [1, 2, 3, 4, 5]);
        $ms = MilestoneService::generate($out, $dates, 3, 4);
        $this->assertSame(4, count($ms));
        $this->assertEqualsDelta($out['emails_sent'], array_sum(array_column($ms, 'expected_emails')), 0.05);
        $this->assertEqualsDelta($out['meetings_booked'], array_sum(array_column($ms, 'expected_meetings')), 0.05);
        $this->assertTrue($ms[0]['expected_meetings'] < $ms[3]['expected_meetings'], 'meetings lag behind emails');
    }
}
