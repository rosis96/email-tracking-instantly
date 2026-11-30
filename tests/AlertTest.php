<?php
declare(strict_types=1);

namespace Tests;

use App\Core\Database;
use App\Services\AlertService;

final class AlertTest extends TestCase
{
    private function cond(string $sev = 'warning'): array
    {
        return ['alert_type' => 'reply_rate_low', 'severity' => $sev, 'title' => 'T', 'description' => 'D', 'trigger_condition' => 'x', 'suggested_action' => 'y',
            'workspace_id' => 1, 'campaign_id' => 2, 'batch_id' => null, 'owner_id' => null];
    }

    public function testReconcileDedupesAndAutoResolves(): void
    {
        $key = 'reply_rate_low:campaign:2';
        $plan = AlertService::reconcile([], [], [$key => $this->cond()], '2026-03-10 08:00:00');
        $this->assertSame(1, count($plan['insert']));
        $plan = AlertService::reconcile([$key => ['id' => 7, 'severity' => 'warning']], [], [$key => $this->cond()], '2026-03-10 09:00:00');
        $this->assertSame(0, count($plan['insert']), 'no duplicate');
        $this->assertSame(7, $plan['update'][0]['id']);
        $plan = AlertService::reconcile([$key => ['id' => 7, 'severity' => 'warning']], [], [], '2026-03-10 10:00:00');
        $this->assertSame([7], $plan['resolve']);
    }

    public function testDismissedStaysDismissedUnlessSeverityRises(): void
    {
        $key = 'k';
        $dismissed = [$key => ['severity' => 'warning', 'dismissed_at' => '2026-03-08 10:00:00']];
        $this->assertSame(0, count(AlertService::reconcile([], $dismissed, [$key => $this->cond('warning')], '2026-03-10 10:00:00')['insert']));
        $this->assertSame(1, count(AlertService::reconcile([], $dismissed, [$key => $this->cond('critical')], '2026-03-10 10:00:00')['insert']), 'severity increased');
        $this->assertSame(1, count(AlertService::reconcile([], $dismissed, [$key => $this->cond('warning')], '2026-03-16 10:00:00')['insert']), 'after 7 days');
    }

    public function testDeadlines(): void
    {
        $this->assertSame('2026-03-09', AlertService::deadline('critical', '2026-03-06')); // Fri → Mon
        $this->assertSame('2026-03-11', AlertService::deadline('warning', '2026-03-06'));
        $this->assertSame('2026-03-17', AlertService::deadline('info', '2026-03-06'));
    }

    public function testDbAlertsNotDuplicatedAndAutoResolve(): void
    {
        $admin = $this->makeUser('admin');
        $ws = $this->makeWorkspace(['campaign_manager_id' => $admin['id']]);
        \App\Helpers\Dates::$fixedToday = '2026-03-20';
        $cid = $this->makeCampaign($ws, ['status' => 'ready_to_launch', 'actual_launch_date' => null, 'planned_launch_date' => '2026-03-10', 'manager_id' => $admin['id']]);
        AlertService::evaluate($ws);
        AlertService::evaluate($ws);
        $this->assertSame(1, (int)Database::value("SELECT COUNT(*) FROM alerts WHERE dedupe_key = ?", ["launch_overdue:campaign:$cid"]), 'evaluated twice, one alert');
        $this->assertSame('critical', Database::value("SELECT severity FROM alerts WHERE dedupe_key = ?", ["launch_overdue:campaign:$cid"]));
        $this->assertSame(1, (int)Database::value('SELECT COUNT(*) FROM notifications WHERE user_id = ?', [$admin['id']]), 'critical alert notifies its owner');
        // The unique (dedupe_key, is_open) index blocks a second open row.
        $this->assertThrows(\PDOException::class, fn() => Database::insert('alerts', ['alert_type' => 'launch_overdue', 'workspace_id' => $ws, 'dedupe_key' => "launch_overdue:campaign:$cid", 'title' => 'dup', 'status' => 'open', 'first_detected_at' => Database::now(), 'last_detected_at' => Database::now()]));
        Database::update('campaigns', ['status' => 'active', 'actual_launch_date' => '2026-03-19'], ['id' => $cid]);
        AlertService::evaluate($ws);
        $a = Database::one("SELECT * FROM alerts WHERE dedupe_key = ?", ["launch_overdue:campaign:$cid"]);
        $this->assertSame('resolved', $a['status']);
        $this->assertSame(1, (int)$a['auto_resolved']);
    }
}
