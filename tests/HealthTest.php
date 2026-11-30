<?php
declare(strict_types=1);

namespace Tests;

use App\Services\BackupCampaignService;
use App\Services\CampaignHealthService;

final class HealthTest extends TestCase
{
    private array $t = ['on_track' => 1.0, 'needs_attention' => 0.85, 'at_risk' => 0.65, 'min_sample' => 500, 'min_days' => 5, 'freshness_days' => 2,
        'performance_ratio' => 0.85, 'runway_warning_days' => 5, 'shortfall_threshold' => 0.15, 'readiness_threshold' => 0.8];

    public function testThresholdBoundaries(): void
    {
        $this->assertSame('on_track', CampaignHealthService::label(1.0, true, $this->t));
        $this->assertSame('needs_attention', CampaignHealthService::label(0.9999, true, $this->t));
        $this->assertSame('needs_attention', CampaignHealthService::label(0.85, true, $this->t));
        $this->assertSame('at_risk', CampaignHealthService::label(0.8499, true, $this->t));
        $this->assertSame('at_risk', CampaignHealthService::label(0.65, true, $this->t));
        $this->assertSame('critical', CampaignHealthService::label(0.6499, true, $this->t));
        $this->assertSame('insufficient_data', CampaignHealthService::label(1.2, false, $this->t));
        $this->assertSame('insufficient_data', CampaignHealthService::label(null, true, $this->t));
    }

    public function testSubCheckReasonsContainNumbers(): void
    {
        $checks = CampaignHealthService::subChecks([
            'sufficient' => true, 'reachable' => 1840, 'completed_days' => 8, 'actual_reply_rate' => 0.009, 'planned_reply_rate' => 0.02,
            'actual_positive_ratio' => 0.2, 'planned_positive_ratio' => 0.2, 'replies' => 17, 'positives' => 3, 'actual_booking_rate' => null, 'planned_booking_rate' => 0.35,
            'is_live' => true, 'allocated_today' => 700, 'usable_today' => 600, 'today' => '2026-03-11', 'last_data_date' => '2026-03-10', 'shortfall' => 0,
        ], $this->t);
        $by = [];
        foreach ($checks as $c) {
            $by[$c['key']] = $c;
        }
        $this->assertSame('fail', $by['reply']['status']);
        $this->assertSame('Reply rate 0.9% vs 2.0% planned after 1,840 reachable leads.', $by['reply']['reason']);
        $this->assertSame('pass', $by['positive']['status']);
        $this->assertSame('na', $by['conversion']['status']);
        $this->assertSame('fail', $by['capacity']['status']);
        $this->assertSame('pass', $by['freshness']['status']);
        $this->assertTrue(str_starts_with((string)CampaignHealthService::worstReason($checks), 'Sending capacity'));
    }

    public function testBackupReadinessAndRecommendation(): void
    {
        $this->assertEqualsDelta(0.8, BackupCampaignService::readiness(array_fill_keys(array_slice(array_keys(BackupCampaignService::CHECKLIST), 0, 8), 1)));
        $ctx = ['primary_sufficient' => true, 'commitment' => 20, 'projected' => 14, 'threshold_pct' => 0.15, 'remaining_days' => 15, 'reply_delay' => 3, 'booking_delay' => 4,
            'readiness' => 0.9, 'readiness_threshold' => 0.8, 'leads_ready_done' => true, 'capacity_available' => 300, 'planned_daily_volume' => 250, 'expected_meetings' => 2.1];
        $r = BackupCampaignService::evaluate($ctx);
        $this->assertTrue($r['recommended']);
        $this->assertSame(7, count($r['criteria']));
        $r = BackupCampaignService::evaluate(['projected' => 18] + $ctx); // shortfall 2 < 3
        $this->assertFalse($r['recommended']);
        $failed = array_values(array_filter($r['criteria'], static fn($c) => !$c['pass']));
        $this->assertSame('shortfall_threshold', $failed[0]['key'], 'recommendation lists which criteria fail');
        $r = BackupCampaignService::evaluate(['remaining_days' => 11] + $ctx);
        $this->assertFalse($r['recommended'], 'needs ≥ reply + booking + 5 days');
        $this->assertEqualsDelta(0.0, BackupCampaignService::expectedMeetingsWithin(7, 300, 3, 0.02, 0.02, 0.2, 0.35, 3, 4));
    }
}
