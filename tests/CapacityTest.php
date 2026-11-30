<?php
declare(strict_types=1);

namespace Tests;

use App\Services\CapacityService;

final class CapacityTest extends TestCase
{
    private function batch(array $o = []): array
    {
        return $o + [
            'id' => 1, 'status' => 'ready_to_send', 'readiness_confirmed_at' => '2026-02-27 10:00:00', 'archived_at' => null,
            'warmup_start_date' => '2026-02-13', 'planned_warmup_end_date' => '2026-02-27', 'actual_warmup_end_date' => null,
            'accounts_count' => 20, 'active_count' => 20, 'disconnected_count' => 0, 'current_daily_limit' => 30, 'daily_limit_per_account' => 30,
            'sending_weekdays' => '[1,2,3,4,5]',
        ];
    }

    public function testWarmingBatchIsNotCapacity(): void
    {
        $b = $this->batch(['status' => 'warming_up', 'readiness_confirmed_at' => null]);
        $this->assertSame(0, CapacityService::usableCapacity($b, '2026-03-02'));
        $this->assertSame(0, CapacityService::usableCapacity($this->batch(), '2026-02-20'), 'before warm-up end');
        $this->assertSame(600, CapacityService::usableCapacity($this->batch(), '2026-03-02'));
        $this->assertSame(0, CapacityService::usableCapacity($this->batch(['status' => 'disconnected']), '2026-03-02'));
        $this->assertSame(0, CapacityService::usableCapacity($this->batch(['archived_at' => '2026-03-01 00:00:00']), '2026-03-02'));
    }

    public function testReadinessConfirmationRequired(): void
    {
        $b = $this->batch(['status' => 'warming_up', 'readiness_confirmed_at' => null]);
        [$key, $label, $color] = CapacityService::readinessState($b, '2026-03-01');
        $this->assertSame('confirmation_required', $key);
        $this->assertSame('Readiness Confirmation Required', $label);
        $this->assertSame('amber', $color);
        $this->assertSame(0, CapacityService::usableCapacity($b, '2026-03-02'), 'never assumed healthy');
        [$key] = CapacityService::readinessState($b, '2026-02-20');
        $this->assertSame('warming', $key);
    }

    public function testOverAllocationAcrossOverlappingDates(): void
    {
        $b = $this->batch();
        $existing = [
            ['campaign_id' => 1, 'start_date' => '2026-03-02', 'end_date' => '2026-03-13', 'daily_slots' => 400, 'is_backup_reservation' => 0, 'status' => 'active'],
        ];
        $ok = ['start_date' => '2026-03-02', 'end_date' => '2026-03-06', 'daily_slots' => 200, 'is_backup_reservation' => 0];
        $this->assertNull(CapacityService::checkAllocation($b, [], $existing, $ok, '2026-03-01'));
        $existing[] = ['campaign_id' => 2, 'start_date' => '2026-03-09', 'end_date' => '2026-03-20', 'daily_slots' => 150, 'is_backup_reservation' => 0, 'status' => 'planned'];
        $bad = ['start_date' => '2026-03-02', 'end_date' => '2026-03-20', 'daily_slots' => 100, 'is_backup_reservation' => 0];
        $conflict = CapacityService::checkAllocation($b, [], $existing, $bad, '2026-03-01');
        $this->assertSame('2026-03-09', $conflict['date'], 'first conflicting date');
        $this->assertSame(600, $conflict['capacity']);
        $this->assertSame(550, $conflict['allocated']);
        $this->assertSame(100, $conflict['requested']);
        // Released allocations do not count.
        $existing[1]['status'] = 'released';
        $this->assertNull(CapacityService::checkAllocation($b, [], $existing, $bad, '2026-03-01'));
    }

    public function testBackupReservationNotDoubleCounted(): void
    {
        $allocs = [
            ['campaign_id' => 1, 'start_date' => '2026-03-02', 'end_date' => '2026-03-31', 'daily_slots' => 400, 'is_backup_reservation' => 0, 'status' => 'active'],
            ['campaign_id' => 9, 'start_date' => '2026-03-02', 'end_date' => '2026-03-31', 'daily_slots' => 150, 'is_backup_reservation' => 1, 'status' => 'planned'],
        ];
        $on = CapacityService::allocatedOn($allocs, '2026-03-10');
        $this->assertSame(400, $on['allocated']);
        $this->assertSame(150, $on['reserved']);
        $this->assertSame(50, CapacityService::available(600, $on['allocated'], $on['reserved']));
        $after = CapacityService::convertReservation($allocs, 9);
        $on2 = CapacityService::allocatedOn($after, '2026-03-10');
        $this->assertSame(550, $on2['allocated']);
        $this->assertSame(0, $on2['reserved']);
        $this->assertSame($on['allocated'] + $on['reserved'], $on2['allocated'] + $on2['reserved'], 'total unchanged after activation');
        $this->assertSame(0, CapacityService::available(100, 400, 150), 'never negative');
        // Reservation overlapping primary capacity is rejected by the over-allocation check.
        $conflict = CapacityService::checkAllocation($this->batch(), [], $allocs, ['start_date' => '2026-03-02', 'end_date' => '2026-03-06', 'daily_slots' => 100, 'is_backup_reservation' => 1], '2026-03-01');
        $this->assertSame('2026-03-02', $conflict['date']);
    }

    public function testDisconnectedAccountsMidCampaign(): void
    {
        $b = $this->batch();
        $history = [
            ['id' => 1, 'effective_date' => '2026-02-27', 'snapshot' => json_encode(['active_count' => 20, 'current_daily_limit' => 30, 'status' => 'ready_to_send', 'readiness_confirmed_at' => '2026-02-27 10:00:00'])],
            ['id' => 2, 'effective_date' => '2026-03-11', 'snapshot' => json_encode(['active_count' => 12, 'disconnected_count' => 8, 'current_daily_limit' => 30, 'status' => 'active', 'readiness_confirmed_at' => '2026-02-27 10:00:00'])],
        ];
        $this->assertSame(600, CapacityService::usableCapacity($b, '2026-03-10', $history));
        $this->assertSame(360, CapacityService::usableCapacity($b, '2026-03-11', $history), 'capacity drops from that date');
        $existing = [['campaign_id' => 1, 'start_date' => '2026-03-02', 'end_date' => '2026-03-20', 'daily_slots' => 500, 'is_backup_reservation' => 0, 'status' => 'active']];
        $on = CapacityService::allocatedOn($existing, '2026-03-12');
        $this->assertTrue($on['allocated'] > CapacityService::usableCapacity($b, '2026-03-12', $history), 'allocation now exceeds capacity');
    }

    public function testSeriesCountsWeekdaysOnly(): void
    {
        $s = CapacityService::series([$this->batch()], [], [], '2026-03-06', 3); // Fri, Sat, Sun
        $this->assertSame(600, $s[0]['usable']);
        $this->assertSame(0, $s[1]['usable']);
        $this->assertSame(0, $s[2]['usable']);
    }
}
