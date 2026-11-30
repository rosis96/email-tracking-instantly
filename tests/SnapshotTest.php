<?php
declare(strict_types=1);

namespace Tests;

use App\Core\Database;
use App\Core\ValidationException;
use App\Services\MetricsService;
use App\Services\SnapshotService;

final class SnapshotTest extends TestCase
{
    public function testDeltaComputation(): void
    {
        $r = SnapshotService::computeDeltas(['total_emails_sent' => 1000, 'unique_leads_replied' => 10], ['total_emails_sent' => 1500, 'unique_leads_replied' => 12, 'meetings_booked' => '']);
        $this->assertSame(500, $r['deltas']['total_emails_sent']);
        $this->assertSame(2, $r['deltas']['unique_leads_replied']);
        $this->assertNull($r['deltas']['meetings_booked'], 'blank stays not reported');
        $this->assertSame([], $r['negatives']);
    }

    public function testDuplicateGivesZero(): void
    {
        $prev = ['total_emails_sent' => 1500];
        $r = SnapshotService::computeDeltas($prev, ['total_emails_sent' => 1500]);
        $this->assertSame(0, $r['deltas']['total_emails_sent']);
        $row = SnapshotService::applyDeltas(['total_emails_sent' => 500], $r['deltas']);
        $this->assertSame(500, $row['total_emails_sent'], 'adding 0 changes nothing');
    }

    public function testNegativeDetected(): void
    {
        $r = SnapshotService::computeDeltas(['unique_leads_replied' => 12], ['unique_leads_replied' => 10]);
        $this->assertSame(['unique_leads_replied'], $r['negatives']);
        $this->assertSame(-2, $r['deltas']['unique_leads_replied']);
    }

    public function testDbSnapshotFlow(): void
    {
        $admin = $this->makeUser('admin');
        $ws = $this->makeWorkspace();
        $cid = $this->makeCampaign($ws);
        $c = Database::find('campaigns', $cid);
        // Existing daily rows: 300 emails.
        Database::insert('daily_campaign_metrics', ['campaign_id' => $cid, 'workspace_id' => $ws, 'reporting_date' => '2026-03-02', 'total_emails_sent' => 300]);
        $r = SnapshotService::save($c, '2026-03-03', ['total_emails_sent' => 1000, 'unique_leads_replied' => 5], null, $admin['id']);
        $this->assertSame(700, $r['deltas']['total_emails_sent'], 'baseline = Σ daily rows when no snapshot');
        // Re-submit identical totals: delta 0, no double count.
        $r2 = SnapshotService::save($c, '2026-03-03', ['total_emails_sent' => 1000, 'unique_leads_replied' => 5], null, $admin['id']);
        $this->assertSame(0, $r2['deltas']['total_emails_sent']);
        $this->assertSame(1000, MetricsService::sumsFor([$cid])['sums']['total_emails_sent']);
        $this->assertSame(1, (int)Database::value('SELECT COUNT(*) FROM daily_metric_snapshots WHERE campaign_id = ? AND previous_snapshot_id IS NOT NULL', [$cid]));
        // Next day.
        SnapshotService::save($c, '2026-03-04', ['total_emails_sent' => 1600, 'unique_leads_replied' => 9], null, $admin['id']);
        $this->assertSame(600, (int)Database::value("SELECT total_emails_sent FROM daily_campaign_metrics WHERE campaign_id = ? AND reporting_date = '2026-03-04'", [$cid]));
        // Negative delta requires a reason.
        $this->assertThrows(ValidationException::class, fn() => SnapshotService::save($c, '2026-03-05', ['total_emails_sent' => 1700, 'unique_leads_replied' => 8], null, $admin['id']));
        SnapshotService::save($c, '2026-03-05', ['total_emails_sent' => 1700, 'unique_leads_replied' => 8], 'Instantly re-categorised a reply', $admin['id']);
        $this->assertSame(8, MetricsService::sumsFor([$cid])['sums']['unique_leads_replied']);
        $this->assertSame(1, (int)Database::value("SELECT COUNT(*) FROM audit_logs WHERE action = 'snapshot.negative_correction'"));
        // Earlier date than latest snapshot is refused.
        $this->assertThrows(ValidationException::class, fn() => SnapshotService::save($c, '2026-03-02', ['total_emails_sent' => 10], 'x', $admin['id']));
        $this->assertSame(4, (int)Database::value('SELECT COUNT(*) FROM daily_metric_snapshots WHERE campaign_id = ?', [$cid]), 'snapshots are never deleted');
    }
}
