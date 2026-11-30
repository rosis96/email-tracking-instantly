<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\ValidationException;
use App\Helpers\Dates;

/**
 * Meetings (section 9.12).
 * - A reschedule changes scheduled_date and increments reschedule_count; it never creates a new booking.
 * - "Booked" counts in the period of booking_date; "attended"/"qualified" in the period of scheduled_date (unless overridden).
 * - The workspace meeting_source decides between records and aggregate daily counts. They are never added together.
 */
final class MeetingService
{
    public const STATUSES = ['booked', 'scheduled', 'attended', 'no_show', 'cancelled', 'rescheduled'];
    public const DUE_STATUSES = ['booked', 'scheduled', 'attended', 'no_show'];

    /**
     * Pure: counts from meeting records for a date window (or a period id when the meeting period is overridden).
     */
    public static function countsFromRecords(array $meetings, ?string $from, ?string $to, string $today, ?int $periodId = null): array
    {
        $in = static fn(?string $d) => $d !== null && ($from === null || $d >= $from) && ($to === null || $d <= $to);
        $c = ['booked' => 0, 'attended' => 0, 'qualified' => 0, 'unqualified' => 0, 'no_shows' => 0, 'cancelled' => 0, 'upcoming' => 0, 'due' => 0, 'rescheduled' => 0, 'records' => 0];
        foreach ($meetings as $m) {
            $overridden = (int)($m['period_overridden'] ?? 0) === 1 && $periodId !== null;
            $inBooking = $overridden ? (int)$m['reporting_period_id'] === $periodId : $in($m['booking_date']);
            $inScheduled = $overridden ? (int)$m['reporting_period_id'] === $periodId : $in($m['scheduled_date'] ?? null);
            $status = $m['status'];
            if ($inBooking) {
                $c['records']++;
                $c['booked']++; // every booking counts once, whatever happened later
                if ((int)($m['reschedule_count'] ?? 0) > 0) {
                    $c['rescheduled']++;
                }
                if ($status === 'cancelled') {
                    $c['cancelled']++;
                }
            }
            if ($inScheduled) {
                if ($status === 'attended') {
                    $c['attended']++;
                    if (($m['qualification'] ?? 'pending') === 'qualified') {
                        $c['qualified']++;
                    } elseif (($m['qualification'] ?? 'pending') === 'unqualified') {
                        $c['unqualified']++;
                    }
                }
                if ($status === 'no_show') {
                    $c['no_shows']++;
                }
                if (($m['scheduled_date'] ?? null) !== null && $m['scheduled_date'] < $today && in_array($status, self::DUE_STATUSES, true)) {
                    $c['due']++;
                }
            }
            if (($m['scheduled_date'] ?? null) !== null && $m['scheduled_date'] >= $today && in_array($status, ['booked', 'scheduled', 'rescheduled'], true)) {
                $c['upcoming']++;
            }
        }
        return $c;
    }

    /** Pure: counts from aggregate daily sums. Meetings due = attended + no-shows. */
    public static function countsFromAggregate(array $sums): array
    {
        $g = static fn(string $k) => isset($sums[$k]) && $sums[$k] !== null ? (int)$sums[$k] : null;
        $attended = $g('meetings_attended');
        $noShows = $g('no_shows');
        return [
            'booked' => $g('meetings_booked'),
            'attended' => $attended,
            'qualified' => $g('meetings_qualified'),
            'unqualified' => $g('meetings_unqualified'),
            'no_shows' => $noShows,
            'cancelled' => $g('meetings_cancelled'),
            'rescheduled' => $g('meetings_rescheduled'),
            'upcoming' => null,
            'due' => ($attended === null && $noShows === null) ? null : (int)$attended + (int)$noShows,
        ];
    }

    public static function eligible(array $counts, string $type): ?float
    {
        $v = $counts[$type === 'attended' ? 'attended' : ($type === 'qualified' ? 'qualified' : 'booked')] ?? null;
        return $v === null ? null : (float)$v;
    }

    /** Pure: applies a reschedule. */
    public static function reschedule(array $meeting, string $newDate): array
    {
        $meeting['scheduled_date'] = $newDate;
        $meeting['reschedule_count'] = (int)($meeting['reschedule_count'] ?? 0) + 1;
        $meeting['status'] = 'rescheduled';
        return $meeting;
    }

    // ---------------------------------------------------------------- DB

    /** Meeting counts for campaigns in a window, honouring the workspace meeting source. */
    public static function counts(array $workspace, array $campaignIds, ?string $from, ?string $to, ?int $periodId = null): array
    {
        $today = Dates::today($workspace['timezone'] ?? null);
        if (($workspace['meeting_source'] ?? 'aggregate') === 'individual') {
            if (!$campaignIds) {
                return self::countsFromRecords([], $from, $to, $today) + ['source' => 'individual'];
            }
            $rows = Database::all('SELECT booking_date, scheduled_date, status, qualification, reschedule_count, period_overridden, reporting_period_id FROM meetings WHERE campaign_id IN ' . Database::in($campaignIds), array_values($campaignIds));
            return self::countsFromRecords($rows, $from, $to, $today, $periodId) + ['source' => 'individual'];
        }
        $sums = MetricsService::sumsFor($campaignIds, $from, $to)['sums'];
        return self::countsFromAggregate($sums) + ['source' => 'aggregate'];
    }

    public static function create(array $data, array $user): int
    {
        return Database::transaction(function () use ($data, $user) {
            $campaign = Database::find('campaigns', (int)$data['campaign_id']);
            if (!$campaign) {
                throw ValidationException::one('campaign_id', 'Choose a campaign.');
            }
            PermissionService::authorize($user, 'meeting.manage', (int)$campaign['workspace_id']);
            $period = ReportingPeriodService::forDate((int)$campaign['workspace_id'], $data['booking_date']);
            if (!$period) {
                ReportingPeriodService::ensureForWorkspace(Database::find('workspaces', (int)$campaign['workspace_id']));
                $period = ReportingPeriodService::forDate((int)$campaign['workspace_id'], $data['booking_date']);
            }
            $row = [
                'workspace_id' => (int)$campaign['workspace_id'],
                'campaign_id' => (int)$campaign['id'],
                'prospect_name' => $data['prospect_name'],
                'prospect_company' => $data['prospect_company'] ?? null,
                'prospect_title' => $data['prospect_title'] ?? null,
                'booking_date' => $data['booking_date'],
                'scheduled_date' => $data['scheduled_date'] ?? null,
                'status' => $data['status'] ?? 'booked',
                'qualification' => $data['qualification'] ?? 'pending',
                'reporting_period_id' => $period['id'] ?? null,
                'owner_id' => $data['owner_id'] ?? $user['id'],
                'notes' => $data['notes'] ?? null,
                'is_demo' => (int)($campaign['is_demo'] ?? 0),
                'created_by' => $user['id'],
            ];
            $id = Database::insert('meetings', $row);
            Database::insert('meeting_status_history', ['meeting_id' => $id, 'from_status' => null, 'to_status' => $row['status'], 'to_scheduled_date' => $row['scheduled_date'], 'changed_by' => $user['id'], 'changed_at' => Database::now()]);
            AuditLogService::log('meeting.create', 'meeting', $id, null, $row, null, (int)$campaign['workspace_id']);
            return $id;
        });
    }

    public static function update(int $id, array $data, array $user): void
    {
        Database::transaction(function () use ($id, $data, $user) {
            $m = Database::one('SELECT * FROM meetings WHERE id = ? FOR UPDATE', [$id]);
            if (!$m) {
                throw new \App\Core\HttpException(404);
            }
            PermissionService::authorize($user, 'meeting.manage', (int)$m['workspace_id']);
            $new = $m;
            foreach (['prospect_name', 'prospect_company', 'prospect_title', 'status', 'qualification', 'notes', 'owner_id'] as $k) {
                if (array_key_exists($k, $data)) {
                    $new[$k] = $data[$k];
                }
            }
            if (!empty($data['reporting_period_id']) && (int)$data['reporting_period_id'] !== (int)$m['reporting_period_id']) {
                $new['reporting_period_id'] = (int)$data['reporting_period_id'];
                $new['period_overridden'] = 1;
            }
            // Reschedule: new date, count +1, same booking.
            if (!empty($data['scheduled_date']) && $data['scheduled_date'] !== $m['scheduled_date']) {
                if ($m['scheduled_date'] !== null && ($data['status'] ?? $m['status']) !== 'attended') {
                    $new = self::reschedule($new, $data['scheduled_date']);
                    if (isset($data['status']) && $data['status'] !== 'rescheduled' && $data['status'] !== $m['status']) {
                        $new['status'] = $data['status'];
                    }
                } else {
                    $new['scheduled_date'] = $data['scheduled_date'];
                }
            }
            $changes = array_intersect_key($new, array_flip(['prospect_name', 'prospect_company', 'prospect_title', 'status', 'qualification', 'notes', 'owner_id', 'scheduled_date', 'reschedule_count', 'reporting_period_id', 'period_overridden']));
            $changes['updated_by'] = $user['id'];
            Database::update('meetings', $changes, ['id' => $id]);
            if ($new['status'] !== $m['status'] || $new['scheduled_date'] !== $m['scheduled_date']) {
                Database::insert('meeting_status_history', [
                    'meeting_id' => $id, 'from_status' => $m['status'], 'to_status' => $new['status'],
                    'from_scheduled_date' => $m['scheduled_date'], 'to_scheduled_date' => $new['scheduled_date'],
                    'changed_by' => $user['id'], 'changed_at' => Database::now(),
                ]);
                AuditLogService::log('meeting.status_change', 'meeting', $id, ['status' => $m['status'], 'scheduled_date' => $m['scheduled_date']], ['status' => $new['status'], 'scheduled_date' => $new['scheduled_date']], $data['reason'] ?? null, (int)$m['workspace_id']);
            } else {
                AuditLogService::log('meeting.update', 'meeting', $id, $m, $changes, null, (int)$m['workspace_id']);
            }
        });
    }
}
