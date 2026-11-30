<?php
declare(strict_types=1);

namespace Tests;

use App\Services\ReverseForecastService;

final class ReverseForecastTest extends TestCase
{
    private function base(array $o = []): array
    {
        return $o + [
            'required_meetings' => 10, 'target_type' => 'booked', 'reply_rate' => 0.02, 'positive_ratio' => 0.20, 'booking_rate' => 0.35,
            'attendance_rate' => 0.8, 'qualification_rate' => 0.8, 'lead_bounce_rate' => 0, 'avg_touches' => 3, 'daily_emails_per_account' => 30,
            'available_sending_days' => 20, 'utilisation' => 0.85, 'available_leads' => 5000, 'available_accounts' => 20,
        ];
    }

    public function testWorkedExample(): void
    {
        $r = ReverseForecastService::calculate($this->base());
        $this->assertTrue($r['ok']);
        $this->assertSame(7143, $r['result']['required_reachable_ceil']);
        $this->assertEqualsDelta(7142.857142857, $r['result']['required_reachable'], 1e-6);
        $this->assertSame(7143, $r['result']['required_unique_ceil'], 'no bounce → unique = reachable');
        $this->assertSame(2143, $r['result']['lead_shortfall']);
        // 7142.857 × 3 = 21428.57 emails ÷ (20 × 0.85) = 1260.5/day ÷ 30 = 42.02 → 43 accounts
        $this->assertSame(43, $r['result']['required_accounts']);
        $this->assertSame(23, $r['result']['account_shortfall']);
    }

    public function testAttendedAndQualifiedTargets(): void
    {
        $a = ReverseForecastService::calculate($this->base(['target_type' => 'attended']));
        $this->assertEqualsDelta(12.5, $a['result']['required_booked']);
        $q = ReverseForecastService::calculate($this->base(['target_type' => 'qualified']));
        $this->assertEqualsDelta(15.625, $q['result']['required_booked']);
        $this->assertTrue($q['result']['required_reachable'] > $a['result']['required_reachable']);
    }

    public function testBounceIncreasesRequiredUnique(): void
    {
        $r = ReverseForecastService::calculate($this->base(['lead_bounce_rate' => 0.02]));
        $this->assertEqualsDelta(7142.857142857 / 0.98, $r['result']['required_unique'], 1e-4);
    }

    public function testInvalidRatesGiveFieldErrors(): void
    {
        foreach (['reply_rate' => 0, 'positive_ratio' => -0.1, 'booking_rate' => 0, 'utilisation' => 0] as $field => $bad) {
            $r = ReverseForecastService::calculate($this->base([$field => $bad]));
            $this->assertFalse($r['ok'], "$field invalid");
            $this->assertArrayHasKey($field, $r['errors']);
            $this->assertNull($r['result']);
        }
        $r = ReverseForecastService::calculate($this->base(['lead_bounce_rate' => 1]));
        $this->assertArrayHasKey('lead_bounce_rate', $r['errors']);
        $r = ReverseForecastService::calculate($this->base(['lead_bounce_rate' => 1.5]));
        $this->assertArrayHasKey('lead_bounce_rate', $r['errors']);
        $r = ReverseForecastService::calculate($this->base(['lead_bounce_rate' => -0.1]));
        $this->assertArrayHasKey('lead_bounce_rate', $r['errors']);
        $r = ReverseForecastService::calculate($this->base(['target_type' => 'qualified', 'qualification_rate' => 0]));
        $this->assertArrayHasKey('qualification_rate', $r['errors']);
        $r = ReverseForecastService::calculate($this->base(['target_type' => 'attended', 'attendance_rate' => 0]));
        $this->assertArrayHasKey('attendance_rate', $r['errors']);
        $r = ReverseForecastService::calculate($this->base(['reply_rate' => 1.2]));
        $this->assertArrayHasKey('reply_rate', $r['errors']);
        $r = ReverseForecastService::calculate($this->base(['available_sending_days' => 0]));
        $this->assertArrayHasKey('available_sending_days', $r['errors']);
    }

    public function testNoAccountsGivesNullDuration(): void
    {
        $r = ReverseForecastService::calculate($this->base(['available_accounts' => 0]));
        $this->assertNull($r['result']['est_duration_days']);
    }
}
