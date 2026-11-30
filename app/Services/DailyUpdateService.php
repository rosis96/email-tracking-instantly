<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\HttpException;
use App\Core\ValidationException;
use App\Helpers\Dates;

/**
 * Daily performance entry (daily mode). One canonical row per campaign + date: submits are upserts.
 * Blank stays NULL ("not reported"); an explicit 0 is stored as 0.
 */
final class DailyUpdateService
{
    /** Pure: cleans one submitted row. Returns [values, errors]. */
    public static function clean(array $row): array
    {
        $values = [];
        $errors = [];
        foreach (MetricsService::numericFields() as $f) {
            if (!array_key_exists($f, $row)) {
                continue;
            }
            $v = $row[$f];
            if ($v === null || (is_string($v) && trim($v) === '')) {
                $values[$f] = null;
                continue;
            }
            $s = is_string($v) ? str_replace(',', '', trim($v)) : $v;
            if (!is_numeric($s) || (float)$s < 0 || floor((float)$s) != (float)$s) {
                $errors[$f] = 'Whole number ≥ 0, or blank for not reported.';
                continue;
            }
            $values[$f] = (int)$s;
        }
        foreach (MetricsService::TEXT_FIELDS as $f) {
            if (array_key_exists($f, $row)) {
                $t = trim((string)($row[$f] ?? ''));
                $values[$f] = $t === '' ? null : mb_substr($t, 0, 5000);
            }
        }
        // Logical consistency checks (same day).
        $pairs = [
            ['unique_leads_bounced', 'unique_leads_contacted', 'Bounced leads cannot exceed leads contacted.'],
            ['bounced_emails', 'total_emails_sent', 'Bounced emails cannot exceed emails sent.'],
            ['positive_replies', 'unique_leads_replied', 'Positive replies cannot exceed replies.'],
            ['meetings_qualified', 'meetings_attended', 'Qualified cannot exceed attended.'],
        ];
        foreach ($pairs as [$a, $b, $msg]) {
            if (isset($values[$a], $values[$b]) && $values[$a] > $values[$b]) {
                $errors[$a] = $msg;
            }
        }
        if (isset($values['first_touch_emails'], $values['follow_up_emails'], $values['total_emails_sent'])
            && $values['first_touch_emails'] + $values['follow_up_emails'] > $values['total_emails_sent']) {
            $errors['total_emails_sent'] = 'Total emails must be at least first-touch + follow-up.';
        }
        return [$values, $errors];
    }

    /**
     * Bulk save. $rows: [ ['campaign_id' => .., 'values' => [...], 'reason' => ..], ... ].
     * Validated per row; valid rows are saved, failures are returned per cell.
     */
    public static function saveMany(string $date, array $rows, array $user): array
    {
        if (!Dates::isValid($date)) {
            throw ValidationException::one('date', 'Choose a valid reporting date.');
        }
        $saved = [];
        $failed = [];
        $touched = [];
        foreach ($rows as $i => $r) {
            $cid = (int)($r['campaign_id'] ?? 0);
            try {
                $res = self::saveOne($cid, $date, (array)($r['values'] ?? []), $r['reason'] ?? null, $user);
                $saved[$cid] = $res;
                $touched[$res['workspace_id']] = true;
            } catch (ValidationException $e) {
                $failed[$cid] = ['message' => $e->getMessage(), 'errors' => $e->errors];
            } catch (HttpException $e) {
                $failed[$cid] = ['message' => $e->getMessage(), 'errors' => []];
            }
        }
        foreach (array_keys($touched) as $wid) {
            AlertService::afterSave((int)$wid);
        }
        return ['saved' => $saved, 'failed' => $failed];
    }

    public static function saveOne(int $campaignId, string $date, array $input, ?string $reason, array $user): array
    {
        $c = Database::find('campaigns', $campaignId);
        if (!$c) {
            throw new HttpException(404, 'Campaign not found.');
        }
        PermissionService::authorize($user, 'daily.submit', (int)$c['workspace_id']);
        $today = Dates::today($c['timezone'] ?? null);
        if ($date > $today) {
            throw ValidationException::one('date', 'You cannot report a future date.');
        }
        [$values, $errors] = self::clean($input);
        if ($errors) {
            throw new ValidationException($errors, 'Some cells need attention.');
        }
        return Database::transaction(function () use ($c, $date, $values, $reason, $user, $today) {
            $existing = Database::one('SELECT * FROM daily_campaign_metrics WHERE campaign_id = ? AND reporting_date = ? FOR UPDATE', [(int)$c['id'], $date]);
            if ($existing) {
                if (!PermissionService::canCorrectDaily($user, (int)$c['workspace_id'], $existing['submitted_by'] !== null ? (int)$existing['submitted_by'] : null, $date, $today)) {
                    throw new HttpException(403, 'You can only correct your own records within 3 days.');
                }
                $changes = [];
                foreach ($values as $k => $v) {
                    if ((string)($existing[$k] ?? '') !== (string)($v ?? '')) {
                        $changes[$k] = $v;
                    }
                }
                if (!$changes) {
                    return ['id' => (int)$existing['id'], 'workspace_id' => (int)$c['workspace_id'], 'action' => 'unchanged'];
                }
                if (trim((string)$reason) === '') {
                    throw ValidationException::one('reason', 'This day already has a record. Give a correction reason.');
                }
                Database::update('daily_campaign_metrics', $changes + ['updated_by' => $user['id'], 'correction_reason' => $reason], ['id' => (int)$existing['id']]);
                AuditLogService::log('daily.correct', 'daily_campaign_metrics', (int)$existing['id'], array_intersect_key($existing, $changes), $changes, $reason, (int)$c['workspace_id']);
                return ['id' => (int)$existing['id'], 'workspace_id' => (int)$c['workspace_id'], 'action' => 'corrected'];
            }
            $row = $values + [
                'campaign_id' => (int)$c['id'], 'workspace_id' => (int)$c['workspace_id'], 'reporting_date' => $date,
                'entry_mode' => 'daily', 'submitted_by' => $user['id'], 'is_demo' => (int)$c['is_demo'],
            ];
            // Upsert guards against a concurrent duplicate submit.
            $cols = array_keys($row);
            $updates = implode(', ', array_map(static fn($k) => "`$k` = VALUES(`$k`)", array_diff($cols, ['campaign_id', 'reporting_date', 'submitted_by', 'workspace_id'])));
            Database::run('INSERT INTO daily_campaign_metrics (`' . implode('`,`', $cols) . '`) VALUES (' . implode(',', array_fill(0, count($cols), '?')) . ") ON DUPLICATE KEY UPDATE $updates", array_values($row));
            $id = (int)Database::value('SELECT id FROM daily_campaign_metrics WHERE campaign_id = ? AND reporting_date = ?', [(int)$c['id'], $date]);
            AuditLogService::log('daily.create', 'daily_campaign_metrics', $id, null, $values, null, (int)$c['workspace_id']);
            return ['id' => $id, 'workspace_id' => (int)$c['workspace_id'], 'action' => 'created'];
        });
    }
}
