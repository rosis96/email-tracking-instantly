<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\ValidationException;

/**
 * Snapshot mode (section 9.7): cumulative totals from Instantly are turned into daily deltas.
 *
 * Invariant: after saving, Σ daily rows up to the snapshot date equals the cumulative values entered.
 * The baseline is the latest snapshot on or before the date (or, when none exists, the sum of daily rows up to
 * and including that date). Re-submitting identical totals produces a delta of 0, so nothing is double counted.
 */
final class SnapshotService
{
    /** Fields captured cumulatively. Point-in-time fields are copied, not differenced. */
    public static function cumulativeFields(): array
    {
        return array_values(array_diff(
            [...MetricsService::ACTIVITY_FIELDS, ...MetricsService::RESPONSE_FIELDS, ...MetricsService::MEETING_FIELDS],
            MetricsService::POINT_IN_TIME
        ));
    }

    /**
     * Pure: deltas between baseline and new cumulative values.
     * @return array{deltas: array<string,int|null>, negatives: string[], previous: array, new: array}
     */
    public static function computeDeltas(array $previous, array $new): array
    {
        $deltas = [];
        $negatives = [];
        foreach (self::cumulativeFields() as $f) {
            $n = $new[$f] ?? null;
            if ($n === null || $n === '') {
                $deltas[$f] = null;
                continue;
            }
            $p = isset($previous[$f]) && $previous[$f] !== null ? (int)$previous[$f] : 0;
            $d = (int)$n - $p;
            $deltas[$f] = $d;
            if ($d < 0) {
                $negatives[] = $f;
            }
        }
        foreach (MetricsService::POINT_IN_TIME as $f) {
            $deltas[$f] = isset($new[$f]) && $new[$f] !== '' && $new[$f] !== null ? (int)$new[$f] : null;
        }
        return ['deltas' => $deltas, 'negatives' => $negatives, 'previous' => $previous, 'new' => $new];
    }

    /**
     * Pure: adds deltas into an existing daily row (null + delta → delta). Point-in-time values are replaced.
     * A negative result is clamped to 0 here; the remainder is returned in $carry so it can be taken from earlier days.
     */
    public static function applyDeltas(?array $row, array $deltas, ?array &$carry = null): array
    {
        $row ??= [];
        $carry = [];
        foreach ($deltas as $f => $d) {
            if ($d === null) {
                continue;
            }
            if (in_array($f, MetricsService::POINT_IN_TIME, true)) {
                $row[$f] = $d;
                continue;
            }
            $existing = isset($row[$f]) && $row[$f] !== null ? (int)$row[$f] : 0;
            $v = $existing + $d;
            if ($v < 0) {
                $carry[$f] = $v; // still to subtract from earlier days
                $v = 0;
            }
            $row[$f] = $v;
        }
        return $row;
    }

    /**
     * Pure: takes a negative remainder from earlier days (latest first) so Σ rows still equals the cumulative total.
     * @param array<string,int|null> $earlier [date => value] sorted latest first
     * @return array<string,int> [date => new value] for rows that change
     */
    public static function absorbNegative(array $earlier, int $remainder): array
    {
        $changes = [];
        $need = -$remainder;
        foreach ($earlier as $date => $value) {
            if ($need <= 0) {
                break;
            }
            $v = (int)($value ?? 0);
            if ($v <= 0) {
                continue;
            }
            $take = min($v, $need);
            $changes[$date] = $v - $take;
            $need -= $take;
        }
        return $changes;
    }

    // ---------------------------------------------------------------- DB

    /**
     * Baseline cumulative values for a campaign on a date.
     * The previous snapshot is linked for history, but the numbers always come from Σ daily rows ≤ date: that equals
     * the previous snapshot when nothing else changed, and stays correct when daily-mode rows were added in between.
     */
    public static function baseline(int $campaignId, string $date): array
    {
        $snap = Database::one('SELECT id, snapshot_date FROM daily_metric_snapshots WHERE campaign_id = ? AND snapshot_date <= ? ORDER BY snapshot_date DESC, id DESC LIMIT 1', [$campaignId, $date]);
        $sums = MetricsService::sumsFor([$campaignId], null, $date)['sums'];
        return [
            'source' => $snap ? 'snapshot' : 'daily_rows',
            'snapshot_id' => $snap ? (int)$snap['id'] : null,
            'snapshot_date' => $snap['snapshot_date'] ?? null,
            'values' => array_intersect_key($sums, array_flip(self::cumulativeFields())),
        ];
    }

    /** Review step: previous / new / delta per field (no writes). */
    public static function preview(int $campaignId, string $date, array $cumulative): array
    {
        self::assertNoLaterSnapshot($campaignId, $date);
        $base = self::baseline($campaignId, $date);
        $calc = self::computeDeltas($base['values'], $cumulative);
        return $calc + ['baseline_source' => $base['source'], 'baseline_date' => $base['snapshot_date']];
    }

    private static function assertNoLaterSnapshot(int $campaignId, string $date): void
    {
        $later = Database::value('SELECT MAX(snapshot_date) FROM daily_metric_snapshots WHERE campaign_id = ? AND snapshot_date > ?', [$campaignId, $date]);
        if ($later) {
            throw ValidationException::one('snapshot_date', "A later snapshot already exists ($later). Enter this correction in daily mode instead.");
        }
    }

    /** Saves a snapshot and upserts the canonical daily row. Returns the result. */
    public static function save(array $campaign, string $date, array $cumulative, ?string $reason, int $userId): array
    {
        return Database::transaction(function () use ($campaign, $date, $cumulative, $reason, $userId) {
            $cid = (int)$campaign['id'];
            self::assertNoLaterSnapshot($cid, $date);
            $base = self::baseline($cid, $date);
            $calc = self::computeDeltas($base['values'], $cumulative);
            if ($calc['negatives'] && trim((string)$reason) === '') {
                throw new ValidationException(
                    array_fill_keys($calc['negatives'], 'Lower than the previous total. Give a correction reason.'),
                    'Some totals are lower than before. A correction reason is required.'
                );
            }
            $mergedCumulative = $base['values'];
            foreach ($cumulative as $k => $v) {
                if ($v !== null && $v !== '') {
                    $mergedCumulative[$k] = (int)$v;
                }
            }
            $snapId = Database::insert('daily_metric_snapshots', [
                'campaign_id' => $cid,
                'snapshot_date' => $date,
                'cumulative_values' => json_encode($mergedCumulative),
                'derived_delta' => json_encode($calc['deltas']),
                'previous_snapshot_id' => $base['snapshot_id'],
                'negative_correction_reason' => $calc['negatives'] ? $reason : null,
                'submitted_by' => $userId,
            ]);
            $existing = Database::one('SELECT * FROM daily_campaign_metrics WHERE campaign_id = ? AND reporting_date = ?', [$cid, $date]);
            $carry = [];
            $row = self::applyDeltas($existing ? array_intersect_key($existing, array_flip(MetricsService::numericFields())) : null, $calc['deltas'], $carry);
            foreach ($carry as $field => $remainder) {
                $col = Database::ident($field);
                $earlier = [];
                foreach (Database::all("SELECT reporting_date, $col AS v FROM daily_campaign_metrics WHERE campaign_id = ? AND reporting_date < ? AND $col > 0 ORDER BY reporting_date DESC", [$cid, $date]) as $r) {
                    $earlier[$r['reporting_date']] = (int)$r['v'];
                }
                foreach (self::absorbNegative($earlier, $remainder) as $d => $newValue) {
                    Database::run("UPDATE daily_campaign_metrics SET $col = ?, updated_by = ?, correction_reason = ? WHERE campaign_id = ? AND reporting_date = ?", [$newValue, $userId, 'Snapshot negative correction: ' . $reason, $cid, $d]);
                }
            }
            if ($existing) {
                Database::update('daily_campaign_metrics', $row + ['entry_mode' => 'snapshot', 'updated_by' => $userId], ['id' => $existing['id']]);
                $rowId = (int)$existing['id'];
            } else {
                $rowId = Database::insert('daily_campaign_metrics', $row + [
                    'campaign_id' => $cid,
                    'workspace_id' => (int)$campaign['workspace_id'],
                    'reporting_date' => $date,
                    'entry_mode' => 'snapshot',
                    'submitted_by' => $userId,
                ]);
            }
            if ($calc['negatives']) {
                AuditLogService::log('snapshot.negative_correction', 'daily_metric_snapshot', $snapId, $base['values'], $mergedCumulative, $reason, (int)$campaign['workspace_id']);
            }
            AuditLogService::log($existing ? 'daily.correct' : 'daily.create', 'daily_campaign_metrics', $rowId,
                $existing ? array_intersect_key($existing, $row) : null, $row, $existing ? ($reason ?: 'Snapshot update') : null, (int)$campaign['workspace_id']);
            return ['snapshot_id' => $snapId, 'daily_row_id' => $rowId] + $calc;
        });
    }
}
