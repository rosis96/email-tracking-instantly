<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

/**
 * Insert-only audit trail. Call inside the same transaction as the change.
 * Only changed fields are stored.
 */
final class AuditLogService
{
    public static ?int $actorId = null;
    public static ?string $ip = null;

    public static function log(string $action, string $recordType, ?int $recordId, ?array $old, ?array $new, ?string $reason = null, ?int $workspaceId = null): int
    {
        [$oldDiff, $newDiff] = self::diff($old, $new);
        if ($old !== null && $new !== null && !$oldDiff && !$newDiff && $reason === null) {
            return 0; // nothing changed
        }
        return Database::insert('audit_logs', [
            'user_id' => self::$actorId ?? (current_user()['id'] ?? null),
            'action' => $action,
            'record_type' => $recordType,
            'record_id' => $recordId,
            'workspace_id' => $workspaceId,
            'old_values' => $oldDiff !== null ? json_encode($oldDiff, JSON_UNESCAPED_UNICODE) : null,
            'new_values' => $newDiff !== null ? json_encode($newDiff, JSON_UNESCAPED_UNICODE) : null,
            'reason' => $reason,
            'ip' => self::$ip ?? substr((string)($_SERVER['REMOTE_ADDR'] ?? 'cli'), 0, 45),
        ]);
    }

    /** Returns only changed keys. Pure function. */
    public static function diff(?array $old, ?array $new): array
    {
        $ignore = ['updated_at', 'created_at', 'password_hash', 'health_calculated_at'];
        if ($old === null || $new === null) {
            $clean = static function (?array $a) use ($ignore): ?array {
                if ($a === null) {
                    return null;
                }
                return array_diff_key($a, array_flip($ignore));
            };
            return [$clean($old), $clean($new)];
        }
        $o = [];
        $n = [];
        foreach ($new as $k => $v) {
            if (in_array($k, $ignore, true)) {
                continue;
            }
            $before = $old[$k] ?? null;
            if (self::normalise($before) !== self::normalise($v)) {
                $o[$k] = $before;
                $n[$k] = $v;
            }
        }
        return [$o, $n];
    }

    private static function normalise(mixed $v): string
    {
        if (is_array($v)) {
            return json_encode($v);
        }
        if (is_numeric($v)) {
            return (string)(0 + $v);
        }
        if (is_bool($v)) {
            return $v ? '1' : '0';
        }
        return (string)$v;
    }

    /** Last "updated by" for a record. */
    public static function lastChange(string $recordType, int $recordId): ?array
    {
        return Database::one(
            'SELECT a.created_at, u.name AS user_name, u.is_active FROM audit_logs a LEFT JOIN users u ON u.id = a.user_id
             WHERE a.record_type = ? AND a.record_id = ? ORDER BY a.id DESC LIMIT 1',
            [$recordType, $recordId]
        );
    }

    public static function historyFor(string $recordType, int $recordId, int $limit = 50): array
    {
        return Database::all(
            'SELECT a.*, u.name AS user_name, u.is_active AS user_active FROM audit_logs a LEFT JOIN users u ON u.id = a.user_id
             WHERE a.record_type = ? AND a.record_id = ? ORDER BY a.id DESC LIMIT ' . (int)$limit,
            [$recordType, $recordId]
        );
    }
}
