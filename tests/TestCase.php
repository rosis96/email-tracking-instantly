<?php
declare(strict_types=1);

namespace Tests;

use App\Core\Database;
use App\Services\AuditLogService;
use App\Services\AuthenticationService;
use App\Services\SettingsService;

final class AssertionFailed extends \RuntimeException
{
}

abstract class TestCase
{
    public static string $testDbName = '';
    public static ?\PDO $serverPdo = null;

    protected function assertTrue(mixed $v, string $msg = ''): void
    {
        if ($v !== true) {
            throw new AssertionFailed(($msg ?: 'Expected true') . ', got ' . var_export($v, true));
        }
    }

    protected function assertFalse(mixed $v, string $msg = ''): void
    {
        if ($v !== false) {
            throw new AssertionFailed(($msg ?: 'Expected false') . ', got ' . var_export($v, true));
        }
    }

    protected function assertSame(mixed $expected, mixed $actual, string $msg = ''): void
    {
        if ($expected !== $actual) {
            throw new AssertionFailed(($msg ? "$msg: " : '') . 'expected ' . var_export($expected, true) . ', got ' . var_export($actual, true));
        }
    }

    protected function assertNull(mixed $v, string $msg = ''): void
    {
        $this->assertSame(null, $v, $msg);
    }

    protected function assertEqualsDelta(float $expected, ?float $actual, float $delta = 1e-6, string $msg = ''): void
    {
        if ($actual === null || abs($expected - $actual) > $delta) {
            throw new AssertionFailed(($msg ? "$msg: " : '') . "expected $expected ± $delta, got " . var_export($actual, true));
        }
    }

    protected function assertThrows(string $class, callable $fn, string $msg = ''): \Throwable
    {
        try {
            $fn();
        } catch (\Throwable $e) {
            if ($e instanceof $class) {
                return $e;
            }
            throw new AssertionFailed(($msg ? "$msg: " : '') . "expected $class, got " . get_class($e) . ': ' . $e->getMessage());
        }
        throw new AssertionFailed(($msg ? "$msg: " : '') . "expected $class to be thrown");
    }

    protected function assertArrayHasKey(string|int $key, array $arr, string $msg = ''): void
    {
        if (!array_key_exists($key, $arr)) {
            throw new AssertionFailed(($msg ? "$msg: " : '') . "missing key $key in " . json_encode(array_keys($arr)));
        }
    }

    // ---------------------------------------------------------------- DB fixtures

    /** Empties all tables (except roles/settings/lookups/migrations) between DB tests. */
    public function resetDb(): void
    {
        $pdo = Database::pdo();
        $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
        $keep = ['roles', 'app_settings', 'lookup_options', 'schema_migrations'];
        foreach ($pdo->query("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE='BASE TABLE'")->fetchAll(\PDO::FETCH_COLUMN) as $t) {
            if (!in_array($t, $keep, true)) {
                $pdo->exec("TRUNCATE TABLE `$t`");
            }
        }
        $pdo->exec('SET FOREIGN_KEY_CHECKS=1');
        SettingsService::flush();
        AuditLogService::$actorId = null;
    }

    protected function makeUser(string $role = 'admin', string $email = ''): array
    {
        $roleId = (int)Database::value('SELECT id FROM roles WHERE slug = ?', [$role]);
        $email = $email ?: $role . '_' . bin2hex(random_bytes(3)) . '@example.test';
        $id = Database::insert('users', ['name' => ucfirst($role) . ' User', 'email' => $email, 'password_hash' => password_hash('correct-horse-battery', PASSWORD_DEFAULT), 'role_id' => $roleId, 'is_active' => 1]);
        $u = AuthenticationService::loadUser($id);
        AuditLogService::$actorId = $id;
        return $u;
    }

    protected function assign(array $user, int $workspaceId): array
    {
        Database::run('INSERT IGNORE INTO workspace_users (workspace_id, user_id) VALUES (?, ?)', [$workspaceId, $user['id']]);
        return AuthenticationService::loadUser((int)$user['id']);
    }

    protected function makeWorkspace(array $overrides = []): int
    {
        return Database::insert('workspaces', $overrides + [
            'name' => 'Test Workspace ' . bin2hex(random_bytes(2)),
            'timezone' => 'UTC',
            'status' => 'active',
            'service_start_date' => '2026-01-01',
            'billing_cycle_type' => 'calendar_month',
            'billing_cycle_anchor_day' => 1,
            'meeting_source' => 'aggregate',
            'default_sending_weekdays' => '[1,2,3,4,5]',
        ]);
    }

    protected function makeCampaign(int $workspaceId, array $overrides = []): int
    {
        return Database::insert('campaigns', $overrides + [
            'workspace_id' => $workspaceId,
            'name' => 'Campaign ' . bin2hex(random_bytes(2)),
            'type' => 'primary',
            'status' => 'active',
            'priority' => 'medium',
            'planned_launch_date' => '2026-03-02',
            'actual_launch_date' => '2026-03-02',
            'planned_end_date' => '2026-03-27',
            'sending_weekdays' => '[1,2,3,4,5]',
            'timezone' => 'UTC',
        ]);
    }
}
