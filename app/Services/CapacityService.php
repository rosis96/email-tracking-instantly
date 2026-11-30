<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Helpers\Dates;

/**
 * Sending capacity (section 9.2). Pure functions take batch / allocation arrays.
 */
final class CapacityService
{
    public const USABLE_STATUSES = ['ready_to_send', 'active'];

    public static function warmupEndDate(array $b): ?string
    {
        return ($b['actual_warmup_end_date'] ?? null) ?: ($b['planned_warmup_end_date'] ?? null);
    }

    /**
     * Applies the history snapshot in effect on $date (latest effective_date ≤ date) over the batch row.
     * History rows: ['effective_date' => 'Y-m-d', 'snapshot' => array|json].
     */
    public static function stateOn(array $b, array $history, string $date): array
    {
        if (!$history) {
            return $b;
        }
        usort($history, static fn($x, $y) => [$x['effective_date'], $x['id'] ?? 0] <=> [$y['effective_date'], $y['id'] ?? 0]);
        $chosen = null;
        foreach ($history as $h) {
            if ($h['effective_date'] <= $date) {
                $chosen = $h;
            }
        }
        if ($chosen === null) {
            $chosen = $history[0];
        }
        $snap = is_array($chosen['snapshot']) ? $chosen['snapshot'] : (json_decode((string)$chosen['snapshot'], true) ?: []);
        return array_merge($b, $snap);
    }

    /** A batch is usable on D only when status is ready/active, readiness confirmed, D ≥ warm-up end, not archived/disconnected. */
    public static function isUsableOn(array $b, string $date): bool
    {
        if (!in_array($b['status'] ?? '', self::USABLE_STATUSES, true)) {
            return false;
        }
        if (empty($b['readiness_confirmed_at'])) {
            return false;
        }
        if (!empty($b['archived_at'])) {
            return false;
        }
        $end = self::warmupEndDate($b);
        if ($end !== null && $date < $end) {
            return false;
        }
        return true;
    }

    public static function isSendingDay(array $b, string $date): bool
    {
        return in_array(Dates::isoWeekday($date), Dates::parseWeekdays($b['sending_weekdays'] ?? null), true);
    }

    /** Usable daily capacity = active_count × current_daily_limit (0 when not usable). */
    public static function usableCapacity(array $b, string $date, array $history = []): int
    {
        $s = self::stateOn($b, $history, $date);
        if (!self::isUsableOn($s, $date)) {
            return 0;
        }
        return (int)$s['active_count'] * (int)$s['current_daily_limit'];
    }

    /** Planned (future) capacity: planned warm-up end + daily_limit_per_account. */
    public static function plannedCapacity(array $b, string $date): int
    {
        if (in_array($b['status'] ?? '', ['archived', 'disconnected'], true) || !empty($b['archived_at'])) {
            return 0;
        }
        $end = self::warmupEndDate($b);
        if ($end === null || $date < $end) {
            return 0;
        }
        $accounts = max(0, (int)($b['accounts_count'] ?? 0) - (int)($b['disconnected_count'] ?? 0));
        return $accounts * (int)($b['daily_limit_per_account'] ?? 0);
    }

    /** Capacity used for allocation checks: usable when usable, otherwise the planned capacity (future batches). */
    public static function capacityForAllocation(array $b, string $date, array $history, string $today): int
    {
        $usable = self::usableCapacity($b, $date, $history);
        if ($usable > 0) {
            return $usable;
        }
        // Past/current dates must be really usable; only future dates may rely on the plan.
        if ($date >= $today && !in_array($b['status'] ?? '', ['archived', 'disconnected'], true)) {
            $s = self::stateOn($b, $history, $date);
            if (in_array($s['status'] ?? '', self::USABLE_STATUSES, true) && !empty($s['readiness_confirmed_at'])) {
                return (int)$s['active_count'] * (int)$s['current_daily_limit'];
            }
            return self::plannedCapacity($b, $date);
        }
        return 0;
    }

    /** Readiness state for display: [key, label, color]. */
    public static function readinessState(array $b, string $today): array
    {
        $status = $b['status'] ?? 'planned';
        if ($status === 'archived' || !empty($b['archived_at'])) {
            return ['archived', 'Archived', 'gray'];
        }
        if ($status === 'disconnected') {
            return ['disconnected', 'Disconnected', 'red'];
        }
        if ($status === 'paused') {
            return ['paused', 'Paused', 'gray'];
        }
        $end = self::warmupEndDate($b);
        $confirmed = !empty($b['readiness_confirmed_at']);
        if ($confirmed && in_array($status, self::USABLE_STATUSES, true)) {
            if ($end !== null && $today < $end) {
                return ['warming', 'Warming Up', 'blue'];
            }
            return $status === 'active' ? ['active', 'Active', 'blue'] : ['ready', 'Ready', 'green'];
        }
        if ($end !== null && $today >= $end && !$confirmed && !in_array($status, ['planned', 'purchased'], true)) {
            return ['confirmation_required', 'Readiness Confirmation Required', 'amber'];
        }
        if ($status === 'warmup_completed' && !$confirmed) {
            return ['confirmation_required', 'Readiness Confirmation Required', 'amber'];
        }
        if ($status === 'warming_up' || (!empty($b['warmup_start_date']) && $end !== null && $today >= $b['warmup_start_date'] && $today < $end)) {
            return ['warming', 'Warming Up', 'blue'];
        }
        return ['not_ready', humanize($status), 'gray'];
    }

    /** Warm-up progress: days done ÷ total. */
    public static function warmupProgress(array $b, string $today): array
    {
        $start = $b['warmup_start_date'] ?? null;
        $end = self::warmupEndDate($b);
        if (!$start || !$end || $end <= $start) {
            return ['done' => 0, 'total' => 0, 'pct' => null, 'overdue_days' => 0];
        }
        $total = Dates::diffDays($start, $end);
        $done = max(0, min($total, Dates::diffDays($start, $today)));
        $overdue = (!empty($b['readiness_confirmed_at']) || in_array($b['status'] ?? '', ['active', 'ready_to_send'], true)) ? 0 : max(0, Dates::diffDays($end, $today));
        return ['done' => $done, 'total' => $total, 'pct' => $total > 0 ? $done / $total : null, 'overdue_days' => $overdue];
    }

    public static function allocationCovers(array $a, string $date): bool
    {
        return ($a['status'] ?? 'planned') !== 'released' && $a['start_date'] <= $date && $a['end_date'] >= $date;
    }

    /** @return array{allocated:int, reserved:int} non-backup allocated slots and backup reservations on $date */
    public static function allocatedOn(array $allocations, string $date): array
    {
        $alloc = 0;
        $res = 0;
        foreach ($allocations as $a) {
            if (!self::allocationCovers($a, $date)) {
                continue;
            }
            if ((int)($a['is_backup_reservation'] ?? 0) === 1) {
                $res += (int)$a['daily_slots'];
            } else {
                $alloc += (int)$a['daily_slots'];
            }
        }
        return ['allocated' => $alloc, 'reserved' => $res];
    }

    public static function available(int $usable, int $allocatedNonBackup, int $reservedBackup): int
    {
        return max(0, $usable - $allocatedNonBackup - $reservedBackup);
    }

    /**
     * Over-allocation check for a new/edited allocation against one batch.
     * $existing must exclude the allocation being edited. Returns null when OK, otherwise the first conflict.
     */
    public static function checkAllocation(array $batch, array $history, array $existing, array $new, string $today): ?array
    {
        $dates = ScheduleService::eligibleSendingDays($new['start_date'], $new['end_date'], Dates::parseWeekdays($batch['sending_weekdays'] ?? null));
        foreach ($dates as $d) {
            $cap = self::capacityForAllocation($batch, $d, $history, $today);
            $on = self::allocatedOn($existing, $d);
            $requested = (int)$new['daily_slots'];
            $isRes = (int)($new['is_backup_reservation'] ?? 0) === 1;
            $total = $on['allocated'] + $on['reserved'] + $requested;
            if ($total > $cap) {
                return [
                    'date' => $d,
                    'capacity' => $cap,
                    'allocated' => $on['allocated'],
                    'reserved' => $on['reserved'],
                    'requested' => $requested,
                    'is_reservation' => $isRes,
                    'message' => sprintf(
                        'Over-allocated on %s: capacity %s, already allocated %s + reserved %s, requested %s (total %s).',
                        $d, number_format($cap), number_format($on['allocated']), number_format($on['reserved']), number_format($requested), number_format($total)
                    ),
                ];
            }
        }
        return null;
    }

    /**
     * Converts a backup reservation into a normal allocation (on activation). Pure: returns updated allocations.
     * Capacity is never counted twice because the same row changes type.
     */
    public static function convertReservation(array $allocations, int $campaignId): array
    {
        foreach ($allocations as &$a) {
            if ((int)$a['campaign_id'] === $campaignId && (int)($a['is_backup_reservation'] ?? 0) === 1) {
                $a['is_backup_reservation'] = 0;
                $a['status'] = 'active';
            }
        }
        unset($a);
        return $allocations;
    }

    /**
     * Capacity series per date across batches.
     * @param array $batches rows keyed by id; $histories [batch_id => rows]; $allocations rows (with batch_id)
     */
    public static function series(array $batches, array $histories, array $allocations, string $start, int $days): array
    {
        $out = [];
        $byBatch = [];
        foreach ($allocations as $a) {
            $byBatch[(int)$a['batch_id']][] = $a;
        }
        for ($i = 0; $i < $days; $i++) {
            $d = Dates::addDays($start, $i);
            $usable = 0;
            $planned = 0;
            $alloc = 0;
            $res = 0;
            foreach ($batches as $b) {
                if (!self::isSendingDay($b, $d)) {
                    continue;
                }
                $usable += self::usableCapacity($b, $d, $histories[(int)$b['id']] ?? []);
                $planned += self::plannedCapacity($b, $d);
                $on = self::allocatedOn($byBatch[(int)$b['id']] ?? [], $d);
                $alloc += $on['allocated'];
                $res += $on['reserved'];
            }
            $out[] = [
                'date' => $d,
                'usable' => $usable,
                'planned' => $planned,
                'allocated' => $alloc,
                'reserved' => $res,
                'free' => self::available($usable, $alloc, $res),
            ];
        }
        return $out;
    }

    // ---------------------------------------------------------------- DB loaders

    public static function historyFor(array $batchIds): array
    {
        if (!$batchIds) {
            return [];
        }
        $out = [];
        foreach (Database::all('SELECT id, batch_id, effective_date, snapshot FROM sending_batch_history WHERE batch_id IN ' . Database::in($batchIds) . ' ORDER BY effective_date, id', array_values($batchIds)) as $h) {
            $out[(int)$h['batch_id']][] = $h;
        }
        return $out;
    }

    /** Usable / allocated / reserved / free for a workspace (or all, scoped) on a date. */
    public static function summaryOn(string $date, ?array $workspaceIds = null): array
    {
        $where = "b.status NOT IN ('archived') AND b.archived_at IS NULL";
        $params = [];
        if ($workspaceIds !== null) {
            $where .= ' AND b.workspace_id IN ' . Database::in($workspaceIds);
            $params = array_values($workspaceIds);
        }
        $batches = Database::all("SELECT b.* FROM sending_batches b WHERE $where", $params);
        if (!$batches) {
            return ['usable' => 0, 'allocated' => 0, 'reserved' => 0, 'free' => 0, 'active_accounts' => 0, 'warming_accounts' => 0];
        }
        $ids = array_map(static fn($b) => (int)$b['id'], $batches);
        $hist = self::historyFor($ids);
        $allocs = Database::all("SELECT * FROM campaign_sending_allocations WHERE status <> 'released' AND batch_id IN " . Database::in($ids) . ' AND start_date <= ? AND end_date >= ?', [...$ids, $date, $date]);
        $byBatch = [];
        foreach ($allocs as $a) {
            $byBatch[(int)$a['batch_id']][] = $a;
        }
        $usable = $alloc = $res = $active = $warming = 0;
        foreach ($batches as $b) {
            $active += (int)$b['active_count'];
            $warming += (int)$b['warming_count'];
            if (!self::isSendingDay($b, $date)) {
                continue;
            }
            $usable += self::usableCapacity($b, $date, $hist[(int)$b['id']] ?? []);
            $on = self::allocatedOn($byBatch[(int)$b['id']] ?? [], $date);
            $alloc += $on['allocated'];
            $res += $on['reserved'];
        }
        return ['usable' => $usable, 'allocated' => $alloc, 'reserved' => $res, 'free' => self::available($usable, $alloc, $res), 'active_accounts' => $active, 'warming_accounts' => $warming];
    }

    // ---------------------------------------------------------------- DB: batches and allocations

    public const BATCH_STATUSES = ['planned', 'purchased', 'connecting', 'warming_up', 'warmup_completed', 'ready_to_send', 'active', 'paused', 'disconnected', 'archived'];
    public const COUNT_FIELDS = ['domains_count', 'accounts_count', 'connected_count', 'disconnected_count', 'active_count', 'warming_count', 'paused_count', 'attention_count'];

    public static function batchRules(): array
    {
        $r = [
            'workspace_id' => 'required|int|min:1',
            'batch_name' => 'required|string|max:190',
            'email_provider' => 'string|max:120',
            'infrastructure_provider' => 'string|max:120',
            'warmup_start_date' => 'date',
            'planned_warmup_end_date' => 'date|after_or_equal:warmup_start_date',
            'actual_warmup_end_date' => 'date|after_or_equal:warmup_start_date',
            'planned_campaign_start_date' => 'date',
            'daily_limit_per_account' => 'int|min:0|maxval:500',
            'current_daily_limit' => 'int|min:0|maxval:500',
            'sending_weekdays' => 'weekdays',
            'status' => 'required|in:' . implode(',', array_diff(self::BATCH_STATUSES, ['archived'])),
            'responsible_user_id' => 'int|min:1',
            'notes' => 'string|max:5000',
            'effective_date' => 'date',
            'change_reason' => 'string|max:1000',
        ];
        foreach (self::COUNT_FIELDS as $f) {
            $r[$f] = 'int|min:0';
        }
        return $r;
    }

    private static function snapshot(array $b): array
    {
        return array_intersect_key($b, array_flip([...self::COUNT_FIELDS, 'current_daily_limit', 'daily_limit_per_account', 'status', 'readiness_confirmed_at', 'planned_warmup_end_date', 'actual_warmup_end_date', 'archived_at']));
    }

    public static function saveBatch(?int $id, array $input, array $user): int
    {
        $data = \App\Core\Validator::validate($input, self::batchRules());
        PermissionService::authorize($user, 'infra.manage', (int)$data['workspace_id']);
        $effective = $data['effective_date'] ?: Dates::today();
        $reason = $data['change_reason'];
        unset($data['effective_date'], $data['change_reason']);
        foreach (self::COUNT_FIELDS as $f) {
            $data[$f] = (int)($data[$f] ?? 0);
        }
        if ($data['active_count'] + $data['warming_count'] + $data['paused_count'] > max($data['accounts_count'], 0) && $data['accounts_count'] > 0) {
            throw \App\Core\ValidationException::one('active_count', 'Active + warming + paused accounts cannot exceed total accounts.');
        }
        if ($data['connected_count'] + $data['disconnected_count'] > $data['accounts_count'] && $data['accounts_count'] > 0) {
            throw \App\Core\ValidationException::one('disconnected_count', 'Connected + disconnected cannot exceed total accounts.');
        }
        $data['sending_weekdays'] = json_encode($data['sending_weekdays'] ?: SettingsService::get('sending.weekdays', [1, 2, 3, 4, 5]));
        $data['daily_limit_per_account'] = (int)($data['daily_limit_per_account'] ?? SettingsService::int('sending.emails_per_account'));
        $data['current_daily_limit'] = (int)($data['current_daily_limit'] ?? 0);
        if (!$data['planned_warmup_end_date'] && $data['warmup_start_date']) {
            $data['planned_warmup_end_date'] = Dates::addDays($data['warmup_start_date'], SettingsService::int('sending.warmup_days'));
        }
        $id = \App\Core\Database::transaction(function () use ($id, $data, $user, $effective, $reason) {
            if ($id) {
                $old = \App\Core\Database::one('SELECT * FROM sending_batches WHERE id = ? FOR UPDATE', [$id]);
                if (!$old) {
                    throw new \App\Core\HttpException(404);
                }
                PermissionService::authorize($user, 'infra.manage', (int)$old['workspace_id']);
                unset($data['workspace_id']);
                // Readiness must be re-confirmed if the batch leaves a sending status.
                if (!in_array($data['status'], self::USABLE_STATUSES, true) && in_array($old['status'], self::USABLE_STATUSES, true)) {
                    $data['readiness_confirmed_at'] = $data['status'] === 'paused' ? $old['readiness_confirmed_at'] : null;
                }
                \App\Core\Database::update('sending_batches', $data + ['updated_by' => $user['id']], ['id' => $id]);
                $new = \App\Core\Database::find('sending_batches', $id);
                \App\Core\Database::insert('sending_batch_history', ['batch_id' => $id, 'effective_date' => $effective, 'snapshot' => json_encode(self::snapshot($new)), 'changed_by' => $user['id'], 'reason' => $reason]);
                AuditLogService::log('batch.edit', 'sending_batch', $id, $old, $data, $reason, (int)$old['workspace_id']);
                return $id;
            }
            $data['created_by'] = $user['id'];
            $data['is_demo'] = (int)\App\Core\Database::value('SELECT is_demo FROM workspaces WHERE id = ?', [$data['workspace_id']]);
            $newId = \App\Core\Database::insert('sending_batches', $data);
            $new = \App\Core\Database::find('sending_batches', $newId);
            \App\Core\Database::insert('sending_batch_history', ['batch_id' => $newId, 'effective_date' => $new['warmup_start_date'] ?: $effective, 'snapshot' => json_encode(self::snapshot($new)), 'changed_by' => $user['id'], 'reason' => 'Created']);
            AuditLogService::log('batch.create', 'sending_batch', $newId, null, $data, null, (int)$data['workspace_id']);
            return $newId;
        });
        $wid = (int)\App\Core\Database::value('SELECT workspace_id FROM sending_batches WHERE id = ?', [$id]);
        CalendarService::regenerate($wid);
        AlertService::afterSave($wid);
        return $id;
    }

    /** Manual readiness confirmation: the batch is never assumed healthy. */
    public static function confirmReadiness(int $batchId, array $user, ?string $note = null): void
    {
        \App\Core\Database::transaction(function () use ($batchId, $user, $note) {
            $b = \App\Core\Database::one('SELECT * FROM sending_batches WHERE id = ? FOR UPDATE', [$batchId]);
            if (!$b) {
                throw new \App\Core\HttpException(404);
            }
            PermissionService::authorize($user, 'infra.confirm', (int)$b['workspace_id']);
            if (in_array($b['status'], ['archived', 'disconnected'], true)) {
                throw \App\Core\ValidationException::one('status', 'Archived or disconnected batches cannot be confirmed.');
            }
            $today = Dates::today();
            $upd = [
                'readiness_confirmed_at' => \App\Core\Database::now(),
                'readiness_confirmed_by' => $user['id'],
                'status' => $b['status'] === 'active' ? 'active' : 'ready_to_send',
                'actual_warmup_end_date' => $b['actual_warmup_end_date'] ?: min($today, $b['planned_warmup_end_date'] ?: $today),
                'current_daily_limit' => (int)$b['current_daily_limit'] ?: (int)$b['daily_limit_per_account'],
                'active_count' => (int)$b['active_count'] ?: max(0, (int)$b['accounts_count'] - (int)$b['disconnected_count'] - (int)$b['paused_count']),
                'warming_count' => 0,
                'updated_by' => $user['id'],
            ];
            \App\Core\Database::update('sending_batches', $upd, ['id' => $batchId]);
            $new = \App\Core\Database::find('sending_batches', $batchId);
            \App\Core\Database::insert('sending_batch_history', ['batch_id' => $batchId, 'effective_date' => $upd['actual_warmup_end_date'], 'snapshot' => json_encode(self::snapshot($new)), 'changed_by' => $user['id'], 'reason' => 'Readiness confirmed']);
            AuditLogService::log('batch.readiness_confirm', 'sending_batch', $batchId, ['readiness_confirmed_at' => null, 'status' => $b['status']], $upd, $note, (int)$b['workspace_id']);
        });
        $wid = (int)\App\Core\Database::value('SELECT workspace_id FROM sending_batches WHERE id = ?', [$batchId]);
        CalendarService::regenerate($wid);
        AlertService::afterSave($wid);
    }

    /**
     * Creates/updates an allocation after the over-allocation check. Admins may override with a reason (audited).
     * @return array{id:int, conflict:?array}
     */
    public static function saveAllocation(?int $id, array $input, array $user): array
    {
        $data = \App\Core\Validator::validate($input, [
            'campaign_id' => 'required|int|min:1',
            'batch_id' => 'required|int|min:1',
            'accounts_allocated' => 'int|min:0',
            'daily_slots' => 'required|int|min:1',
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
            'is_backup_reservation' => 'bool',
            'status' => 'in:planned,active,released',
            'notes' => 'string|max:255',
            'override' => 'bool',
            'override_reason' => 'string|max:1000',
        ]);
        $batch = \App\Core\Database::find('sending_batches', (int)$data['batch_id']);
        $campaign = \App\Core\Database::find('campaigns', (int)$data['campaign_id']);
        if (!$batch || !$campaign) {
            throw \App\Core\ValidationException::one('batch_id', 'Choose a campaign and a batch.');
        }
        if ((int)$batch['workspace_id'] !== (int)$campaign['workspace_id']) {
            throw \App\Core\ValidationException::one('batch_id', 'The batch belongs to a different workspace.');
        }
        PermissionService::authorize($user, 'infra.manage', (int)$batch['workspace_id']);
        $data['status'] = $data['status'] ?: 'planned';
        $data['accounts_allocated'] = (int)($data['accounts_allocated'] ?? 0);
        $override = (bool)$data['override'];
        $overrideReason = $data['override_reason'];
        unset($data['override'], $data['override_reason']);

        return \App\Core\Database::transaction(function () use ($id, $data, $batch, $user, $override, $overrideReason, $campaign) {
            $existing = \App\Core\Database::all("SELECT * FROM campaign_sending_allocations WHERE batch_id = ? AND status <> 'released'" . ($id ? ' AND id <> ' . (int)$id : '') . ' FOR UPDATE', [(int)$batch['id']]);
            $history = self::historyFor([(int)$batch['id']])[(int)$batch['id']] ?? [];
            $conflict = $data['status'] === 'released' ? null : self::checkAllocation($batch, $history, $existing, $data, Dates::today());
            if ($conflict) {
                if (!$override) {
                    throw new \App\Core\ValidationException(['daily_slots' => $conflict['message']], $conflict['message']);
                }
                PermissionService::authorize($user, 'admin.override');
                if (trim((string)$overrideReason) === '') {
                    throw \App\Core\ValidationException::one('override_reason', 'An override reason is required.');
                }
                $data['override_reason'] = $overrideReason;
            }
            if ($id) {
                $old = \App\Core\Database::find('campaign_sending_allocations', $id);
                \App\Core\Database::update('campaign_sending_allocations', $data + ['updated_by' => $user['id']], ['id' => $id]);
                AuditLogService::log($conflict ? 'allocation.override' : 'allocation.change', 'campaign_sending_allocation', $id, $old, $data, $conflict ? $overrideReason : null, (int)$batch['workspace_id']);
            } else {
                $id = \App\Core\Database::insert('campaign_sending_allocations', $data + ['created_by' => $user['id'], 'is_demo' => (int)$campaign['is_demo']]);
                AuditLogService::log($conflict ? 'allocation.override' : 'allocation.change', 'campaign_sending_allocation', $id, null, $data, $conflict ? $overrideReason : null, (int)$batch['workspace_id']);
            }
            return ['id' => $id, 'conflict' => $conflict];
        });
    }

    /** Allocated daily capacity by date for a campaign (used by forecasts). [date => slots] */
    public static function campaignAllocatedByDate(int $campaignId, array $dates, bool $includeReservations = true): array
    {
        $allocs = Database::all("SELECT * FROM campaign_sending_allocations WHERE campaign_id = ? AND status <> 'released'", [$campaignId]);
        if (!$allocs) {
            return [];
        }
        $out = [];
        foreach ($dates as $d) {
            $sum = 0;
            foreach ($allocs as $a) {
                if (!$includeReservations && (int)$a['is_backup_reservation'] === 1) {
                    continue;
                }
                if (self::allocationCovers($a, $d)) {
                    $sum += (int)$a['daily_slots'];
                }
            }
            $out[$d] = $sum;
        }
        return $out;
    }
}
