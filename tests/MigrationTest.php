<?php
declare(strict_types=1);

namespace Tests;

use App\Core\Database;
use App\Services\DatabaseService;
use App\Services\InstallService;
use App\Services\MigrationService;

final class MigrationTest extends TestCase
{
    public function testDbMigrationsTwiceKeepData(): void
    {
        $admin = $this->makeUser('admin');
        $ws = $this->makeWorkspace();
        $this->makeCampaign($ws);
        $before = DatabaseService::rowCounts();
        $m = new MigrationService(Database::pdo());
        $this->assertSame([], $m->migrate(), 'no pending migrations');
        InstallService::seed();
        $this->assertSame([], $m->migrate());
        InstallService::seed();
        $after = DatabaseService::rowCounts();
        $this->assertSame($before, $after, 'row counts unchanged');
        $this->assertTrue($m->tableExists('alerts'));
        $this->assertTrue($m->columnExists('alerts', 'is_open'));
        $this->assertSame(3, (int)Database::value('SELECT COUNT(*) FROM roles'));
        unset($admin);
    }

    public function testDbAuditLogOnlyChangedFields(): void
    {
        $this->makeUser('admin');
        [$o, $n] = \App\Services\AuditLogService::diff(['a' => 1, 'b' => 'x', 'updated_at' => 'y'], ['a' => '1', 'b' => 'z', 'updated_at' => 'q']);
        $this->assertSame(['b' => 'x'], $o);
        $this->assertSame(['b' => 'z'], $n);
    }

    public function testDbLoginThrottle(): void
    {
        $u = $this->makeUser('team_member', 'throttle@example.test');
        for ($i = 0; $i < 5; $i++) {
            try {
                \App\Services\AuthenticationService::attempt('throttle@example.test', 'wrong-password', '10.0.0.1');
            } catch (\App\Core\ValidationException) {
            }
        }
        $e = $this->assertThrows(\App\Core\ValidationException::class, fn() => \App\Services\AuthenticationService::attempt('throttle@example.test', 'correct-horse-battery', '10.0.0.1'));
        $this->assertTrue(str_contains($e->getMessage(), 'locked'), '6th attempt is locked even with the right password');
        // Another IP is not locked.
        $ok = \App\Services\AuthenticationService::attempt('throttle@example.test', 'correct-horse-battery', '10.0.0.2');
        $this->assertSame($u['id'], $ok['id']);
        // Deactivated users cannot log in.
        Database::update('users', ['is_active' => 0], ['id' => $u['id']]);
        $this->assertThrows(\App\Core\ValidationException::class, fn() => \App\Services\AuthenticationService::attempt('throttle@example.test', 'correct-horse-battery', '10.0.0.3'));
    }
}
