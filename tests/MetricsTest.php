<?php
declare(strict_types=1);

namespace Tests;

use App\Core\Database;
use App\Services\DailyUpdateService;
use App\Services\MetricsService;

final class MetricsTest extends TestCase
{
    public function testBlankIsNotZero(): void
    {
        $rows = [
            ['reporting_date' => '2026-03-02', 'unique_leads_contacted' => 100, 'meetings_booked' => null, 'positive_awaiting_followup' => 3],
            ['reporting_date' => '2026-03-03', 'unique_leads_contacted' => null, 'meetings_booked' => null, 'positive_awaiting_followup' => null],
            ['reporting_date' => '2026-03-04', 'unique_leads_contacted' => 0, 'meetings_booked' => null, 'positive_awaiting_followup' => 1],
        ];
        $a = MetricsService::aggregateRows($rows);
        $this->assertSame(100, $a['sums']['unique_leads_contacted']);
        $this->assertSame(2, $a['reported']['unique_leads_contacted'], 'explicit 0 counts as reported');
        $this->assertNull($a['sums']['meetings_booked'], 'all blank → Not reported');
        $this->assertSame('Not reported', fmt_num($a['sums']['meetings_booked']));
        $this->assertSame(1, $a['sums']['positive_awaiting_followup'], 'point-in-time uses latest, not sum');
        $this->assertSame('2 of 3 days reported', MetricsService::reportedText($a['reported']['unique_leads_contacted'], 3));
    }

    public function testDerivedRatesHandleZeroDenominators(): void
    {
        $d = MetricsService::derive(['unique_leads_contacted' => 0, 'unique_leads_bounced' => 0, 'unique_leads_replied' => 0, 'positive_replies' => 0, 'meetings_booked' => 0]);
        $this->assertNull($d['reply_rate']);
        $this->assertNull($d['positive_ratio']);
        $this->assertNull($d['booking_conversion']);
        $this->assertSame('N/A', fmt_pct($d['reply_rate']));
        $d = MetricsService::derive(['unique_leads_contacted' => 1000, 'unique_leads_bounced' => 20, 'unique_leads_replied' => 20, 'positive_replies' => 4, 'meetings_booked' => 1, 'bounced_emails' => 30, 'total_emails_sent' => 1500]);
        $this->assertEqualsDelta(980, $d['reachable_contacted']);
        $this->assertEqualsDelta(20 / 980, $d['reply_rate']);
        $this->assertEqualsDelta(0.2, $d['positive_ratio']);
        $this->assertEqualsDelta(0.25, $d['booking_conversion']);
        $this->assertEqualsDelta(0.02, $d['email_bounce_rate']);
    }

    public function testWeightedDiffersFromAverage(): void
    {
        $a = ['unique_leads_contacted' => 10000, 'unique_leads_bounced' => 0, 'unique_leads_replied' => 100];  // 1%
        $b = ['unique_leads_contacted' => 100, 'unique_leads_bounced' => 0, 'unique_leads_replied' => 10];     // 10%
        $weighted = MetricsService::weighted([$a, $b])['reply_rate'];
        $avg = MetricsService::averagedReplyRate([$a, $b]);
        $this->assertEqualsDelta(110 / 10100, $weighted, 1e-9, 'Σ replies ÷ Σ reachable');
        $this->assertEqualsDelta(0.055, $avg, 1e-9);
        $this->assertTrue(abs($weighted - $avg) > 0.04, 'weighted and averaged rates differ');
    }

    public function testAttendanceUsesMeetingsDue(): void
    {
        $d = MetricsService::derive(['meetings_attended' => 8, 'no_shows' => 2, 'meetings_qualified' => 6]);
        $this->assertEqualsDelta(0.8, $d['attendance_rate']);
        $this->assertEqualsDelta(0.75, $d['qualification_rate']);
    }

    public function testDailyCleanBlankVsZeroAndValidation(): void
    {
        [$v, $e] = DailyUpdateService::clean(['unique_leads_contacted' => '', 'total_emails_sent' => '0', 'unique_leads_replied' => '1,200']);
        $this->assertNull($v['unique_leads_contacted']);
        $this->assertSame(0, $v['total_emails_sent']);
        $this->assertSame(1200, $v['unique_leads_replied']);
        $this->assertSame([], $e);
        [, $e] = DailyUpdateService::clean(['positive_replies' => 5, 'unique_leads_replied' => 3, 'total_emails_sent' => '-1']);
        $this->assertArrayHasKey('positive_replies', $e);
        $this->assertArrayHasKey('total_emails_sent', $e);
    }

    public function testDbDuplicateSubmitUpserts(): void
    {
        $admin = $this->makeUser('admin');
        $ws = $this->makeWorkspace();
        $cid = $this->makeCampaign($ws);
        \App\Helpers\Dates::$fixedToday = '2026-03-10';
        $r1 = DailyUpdateService::saveOne($cid, '2026-03-09', ['total_emails_sent' => 500, 'unique_leads_contacted' => 200], null, $admin);
        $this->assertSame('created', $r1['action']);
        $r2 = DailyUpdateService::saveOne($cid, '2026-03-09', ['total_emails_sent' => 500, 'unique_leads_contacted' => 200], null, $admin);
        $this->assertSame('unchanged', $r2['action']);
        $this->assertSame(1, (int)Database::value('SELECT COUNT(*) FROM daily_campaign_metrics WHERE campaign_id = ?', [$cid]), 'never a second row');
        $this->assertThrows(\App\Core\ValidationException::class, fn() => DailyUpdateService::saveOne($cid, '2026-03-09', ['total_emails_sent' => 600], null, $admin), 'correction needs reason');
        $r3 = DailyUpdateService::saveOne($cid, '2026-03-09', ['total_emails_sent' => 600], 'Instantly recount', $admin);
        $this->assertSame('corrected', $r3['action']);
        $this->assertSame(600, (int)Database::value('SELECT total_emails_sent FROM daily_campaign_metrics WHERE campaign_id = ?', [$cid]));
        $this->assertSame(1, (int)Database::value("SELECT COUNT(*) FROM audit_logs WHERE action = 'daily.correct' AND reason = 'Instantly recount'"));
        $sums = MetricsService::sumsFor([$cid]);
        $this->assertNull($sums['sums']['meetings_booked'], 'blank stays Not reported in DB aggregate');
        $this->assertSame(600, $sums['sums']['total_emails_sent']);
    }

    public function testDbTeamMemberCorrectsOwnRecordsWithin3Days(): void
    {
        $ws = $this->makeWorkspace();
        $cid = $this->makeCampaign($ws);
        $tm = $this->assign($this->makeUser('team_member'), $ws);
        $other = $this->assign($this->makeUser('team_member'), $ws);
        \App\Helpers\Dates::$fixedToday = '2026-03-10';
        DailyUpdateService::saveOne($cid, '2026-03-09', ['total_emails_sent' => 100], null, $tm);
        DailyUpdateService::saveOne($cid, '2026-03-09', ['total_emails_sent' => 110], 'typo', $tm);
        $this->assertThrows(\App\Core\HttpException::class, fn() => DailyUpdateService::saveOne($cid, '2026-03-09', ['total_emails_sent' => 120], 'x', $other), 'not own record');
        DailyUpdateService::saveOne($cid, '2026-03-02', ['total_emails_sent' => 100], null, $tm);
        $this->assertThrows(\App\Core\HttpException::class, fn() => DailyUpdateService::saveOne($cid, '2026-03-02', ['total_emails_sent' => 90], 'late fix', $tm), 'older than 3 days');
    }
}
