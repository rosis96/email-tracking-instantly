<?php
declare(strict_types=1);

namespace Tests;

use App\Services\LeadInventoryService;

final class LeadInventoryTest extends TestCase
{
    public function testClampsNeverNegative(): void
    {
        $m = LeadInventoryService::metrics(['leads_approved' => 100, 'leads_uploaded' => 300, 'leads_started' => 500, 'leads_enriched' => 900, 'required_enriched' => 500], 1000, 80);
        $this->assertSame(0, $m['ready_not_uploaded']);
        $this->assertSame(0, $m['uploaded_not_started']);
        $this->assertSame(0, $m['remaining_enrichment']);
        $this->assertSame(0, $m['remaining_lead_requirement']);
        $this->assertSame(0, $m['available_unstarted']);
        $this->assertEqualsDelta(10.0, $m['prep_completion_pct']);
    }

    public function testRunwayZeroStartsIsNA(): void
    {
        $m = LeadInventoryService::metrics(['leads_approved' => 1000, 'leads_started' => 200], 1000, 1000, 0);
        $this->assertNull($m['lead_runway_days']);
        $this->assertSame('N/A', LeadInventoryService::runwayLabel($m['lead_runway_days']));
        $m = LeadInventoryService::metrics(['leads_approved' => 1000, 'leads_started' => 200], 1000, 1000, 100);
        $this->assertEqualsDelta(8.0, $m['lead_runway_days']);
    }

    public function testRequiredZeroIsNAAndOverTarget(): void
    {
        $this->assertNull(LeadInventoryService::metrics(['leads_approved' => 50], 0)['prep_completion_pct']);
        $m = LeadInventoryService::metrics(['leads_approved' => 1200], 1000);
        $this->assertEqualsDelta(120.0, $m['prep_completion_pct']);
        $this->assertTrue($m['over_target'], 'over target label');
    }

    public function testStageOrderValidation(): void
    {
        $v = LeadInventoryService::validateStages(['leads_approved' => 100, 'leads_uploaded' => 150]);
        $this->assertSame('leads_uploaded', $v[0]['field']);
        $v = LeadInventoryService::validateStages(['leads_approved' => 100, 'leads_uploaded' => 100, 'leads_started' => 120]);
        $this->assertSame('leads_started', $v[0]['field']);
        $this->assertSame([], LeadInventoryService::validateStages(['contacts_sourced' => 0, 'leads_approved' => 100, 'leads_uploaded' => 100]), 'untracked earlier stage is skipped');
        $v = LeadInventoryService::validateStages(['leads_verified' => 100, 'leads_valid' => 80, 'leads_invalid' => 30]);
        $this->assertTrue(count($v) === 1 && $v[0]['earlier'] === 'leads_verified');
    }

    public function testBottleneck(): void
    {
        $b = LeadInventoryService::bottleneck(['contacts_sourced' => 1000, 'emails_found' => 750, 'leads_verified' => 720, 'leads_valid' => 600, 'leads_enriched' => 100, 'leads_approved' => 90, 'leads_uploaded' => 90]);
        $this->assertSame('leads_enriched', $b['stage']);
        $this->assertNull(LeadInventoryService::bottleneck(['contacts_sourced' => 1000, 'emails_found' => 760, 'leads_verified' => 730, 'leads_valid' => 590, 'leads_enriched' => 540, 'leads_approved' => 490, 'leads_uploaded' => 490]));
    }

    public function testAllocationGuard(): void
    {
        $this->assertTrue(LeadInventoryService::allocationExceeds(1000, 800, 300));
        $this->assertFalse(LeadInventoryService::allocationExceeds(1000, 700, 300));
    }
}
