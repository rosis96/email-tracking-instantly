<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Validator;
use App\Helpers\Dates;

/**
 * Calendar events. Automatic events are regenerated from their source records; manual events are kept.
 */
final class CalendarService
{
    /** type => [label, colour token, icon] */
    public const TYPES = [
        'onboarding' => ['Onboarding', 'gray', 'user-plus'],
        'warmup_start' => ['Warm-up start', 'blue', 'flame'],
        'warmup_end' => ['Warm-up end', 'blue', 'flag'],
        'lead_deadline' => ['Lead deadline', 'amber', 'users'],
        'enrichment_deadline' => ['Enrichment deadline', 'amber', 'sparkles'],
        'preparation' => ['Preparation start', 'gray', 'clipboard-list'],
        'launch' => ['Launch', 'green', 'rocket'],
        'review' => ['Review', 'blue', 'search'],
        'pause' => ['Pause', 'gray', 'pause'],
        'backup_decision' => ['Backup decision', 'purple', 'git-branch'],
        'backup_activation' => ['Backup activation', 'purple', 'zap'],
        'completion' => ['Completion', 'green', 'circle-check'],
        'client_reporting' => ['Client reporting', 'red', 'file-text'],
        'billing_cycle_end' => ['Billing-cycle end', 'red', 'calendar-check'],
        'campaign_run' => ['Campaign run', 'blue', 'send'],
        'manual' => ['Note', 'gray', 'sticky-note'],
    ];

    /** Rebuilds automatic events for one workspace (or all when null). */
    public static function regenerate(?int $workspaceId = null): int
    {
        try {
            return Database::transaction(function () use ($workspaceId) {
                $where = $workspaceId ? 'WHERE id = ?' : '';
                $wsList = Database::all("SELECT * FROM workspaces $where", $workspaceId ? [$workspaceId] : []);
                $n = 0;
                foreach ($wsList as $ws) {
                    $events = self::buildForWorkspace($ws);
                    $keys = array_keys($events);
                    $params = [(int)$ws['id']];
                    $sql = "DELETE FROM calendar_events WHERE workspace_id = ? AND source = 'auto'";
                    if ($keys) {
                        $sql .= ' AND source_key NOT IN ' . Database::in($keys);
                        $params = [...$params, ...$keys];
                    }
                    Database::run($sql, $params);
                    foreach ($events as $key => $e) {
                        Database::run('INSERT INTO calendar_events (workspace_id, campaign_id, batch_id, event_type, title, event_date, end_date, source, source_key, link, is_demo)
                            VALUES (?, ?, ?, ?, ?, ?, ?, \'auto\', ?, ?, ?) ON DUPLICATE KEY UPDATE event_type = VALUES(event_type), title = VALUES(title), event_date = VALUES(event_date),
                            end_date = VALUES(end_date), link = VALUES(link), campaign_id = VALUES(campaign_id), batch_id = VALUES(batch_id)',
                            [(int)$ws['id'], $e['campaign_id'] ?? null, $e['batch_id'] ?? null, $e['type'], mb_substr($e['title'], 0, 255), $e['date'], $e['end'] ?? null, $key, $e['link'], (int)$ws['is_demo']]);
                        $n++;
                    }
                }
                return $n;
            });
        } catch (\Throwable $e) {
            \App\Core\Logger::exception($e);
            return 0;
        }
    }

    private static function buildForWorkspace(array $ws): array
    {
        $wid = (int)$ws['id'];
        $ev = [];
        $add = static function (string $key, string $type, ?string $date, string $title, string $link, array $extra = []) use (&$ev): void {
            if ($date && Dates::isValid($date)) {
                $ev[$key] = ['type' => $type, 'date' => $date, 'title' => $title, 'link' => $link] + $extra;
            }
        };
        $add("ws:$wid:onboarding", 'onboarding', $ws['onboarding_date'], 'Onboarding: ' . $ws['name'], "/workspaces/$wid");
        foreach (Database::all("SELECT * FROM campaigns WHERE workspace_id = ? AND status NOT IN ('cancelled')", [$wid]) as $c) {
            $cid = (int)$c['id'];
            $link = "/campaigns/$cid";
            $x = ['campaign_id' => $cid];
            $add("c:$cid:prep", 'preparation', $c['preparation_start_date'], 'Preparation: ' . $c['name'], $link, $x);
            $add("c:$cid:lead", 'lead_deadline', $c['lead_prep_deadline'], 'Lead deadline: ' . $c['name'], $link, $x);
            $launch = $c['actual_launch_date'] ?: $c['planned_launch_date'];
            $add("c:$cid:launch", $c['type'] === 'backup' && $c['actual_launch_date'] ? 'backup_activation' : 'launch', $launch, ($c['actual_launch_date'] ? 'Launched: ' : 'Launch: ') . $c['name'], $link, $x);
            $end = $c['actual_end_date'] ?: $c['planned_end_date'];
            $add("c:$cid:end", 'completion', $end, 'End: ' . $c['name'], $link, $x);
            if ($launch && $end && $end >= $launch) {
                $add("c:$cid:run", 'campaign_run', $launch, $c['name'], $link, $x + ['end' => $end]);
            }
            $add("c:$cid:review1", 'review', $c['first_review_date'], 'First review: ' . $c['name'], $link, $x);
            $add("c:$cid:backupdecision", 'backup_decision', $c['backup_decision_date'], 'Backup decision: ' . $c['name'], $link, $x);
            foreach (Database::all('SELECT * FROM campaign_review_dates WHERE campaign_id = ?', [$cid]) as $r) {
                $add('crd:' . $r['id'], 'review', $r['review_date'], 'Review: ' . $c['name'] . ($r['note'] ? ' — ' . $r['note'] : ''), $link, $x);
            }
            // Pauses: group consecutive exclusion dates into ranges.
            $range = null;
            foreach (Database::all("SELECT exclusion_date, type FROM campaign_sending_exclusions WHERE campaign_id = ? ORDER BY exclusion_date", [$cid]) as $p) {
                if ($range && Dates::addDays($range['end'], 1) === $p['exclusion_date']) {
                    $range['end'] = $p['exclusion_date'];
                    continue;
                }
                if ($range) {
                    $add("cse:$cid:" . $range['start'], 'pause', $range['start'], 'Paused: ' . $c['name'], $link, $x + ['end' => $range['end']]);
                }
                $range = ['start' => $p['exclusion_date'], 'end' => $p['exclusion_date']];
            }
            if ($range) {
                $add("cse:$cid:" . $range['start'], 'pause', $range['start'], 'Paused: ' . $c['name'], $link, $x + ['end' => $range['end']]);
            }
            if ($c['type'] === 'backup') {
                $d = Database::one('SELECT * FROM backup_campaign_details WHERE campaign_id = ?', [$cid]);
                if ($d) {
                    $add("bcd:$cid:decision", 'backup_decision', $d['decision_date'], 'Backup decision: ' . $c['name'], '/backups#backup-' . $cid, $x);
                    $add("bcd:$cid:activated", 'backup_activation', $d['activated_at'], 'Backup activated: ' . $c['name'], '/backups#backup-' . $cid, $x);
                }
            }
        }
        foreach (Database::all("SELECT * FROM sending_batches WHERE workspace_id = ? AND status <> 'archived'", [$wid]) as $b) {
            $bid = (int)$b['id'];
            $x = ['batch_id' => $bid];
            $add("b:$bid:wstart", 'warmup_start', $b['warmup_start_date'], 'Warm-up start: ' . $b['batch_name'], "/infrastructure/batches/$bid", $x);
            $add("b:$bid:wend", 'warmup_end', $b['actual_warmup_end_date'] ?: $b['planned_warmup_end_date'], 'Warm-up end: ' . $b['batch_name'], "/infrastructure/batches/$bid", $x);
        }
        foreach (Database::all("SELECT * FROM lead_batches WHERE workspace_id = ? AND archived_at IS NULL AND preparation_deadline IS NOT NULL", [$wid]) as $l) {
            $add('lb:' . $l['id'], 'enrichment_deadline', $l['preparation_deadline'], 'Lead batch deadline: ' . $l['batch_name'], '/leads/' . $l['id'], ['campaign_id' => $l['campaign_id'] ? (int)$l['campaign_id'] : null]);
        }
        foreach (Database::all('SELECT * FROM workspace_reporting_periods WHERE workspace_id = ?', [$wid]) as $p) {
            $add('wrp:' . $p['id'] . ':end', 'billing_cycle_end', $p['period_end'], 'Billing-cycle end: ' . $ws['name'], "/workspaces/$wid");
            $add('wrp:' . $p['id'] . ':report', 'client_reporting', Dates::addBusinessDays($p['period_end'], 1), 'Client report due: ' . $ws['name'], "/reports?workspace=$wid");
        }
        return $ev;
    }

    public static function events(array $user, string $from, string $to, array $filters = []): array
    {
        [$scope, $params] = PermissionService::scope($user, 'e.workspace_id');
        $where = "$scope AND e.event_date <= ? AND COALESCE(e.end_date, e.event_date) >= ?";
        $params = [...$params, $to, $from];
        if (!empty($filters['workspace'])) {
            $where .= ' AND e.workspace_id = ?';
            $params[] = (int)$filters['workspace'];
        }
        if (!empty($filters['campaign'])) {
            $where .= ' AND e.campaign_id = ?';
            $params[] = (int)$filters['campaign'];
        }
        if (!empty($filters['type'])) {
            $types = array_values(array_intersect((array)$filters['type'], array_keys(self::TYPES)));
            if ($types) {
                $where .= ' AND e.event_type IN ' . Database::in($types);
                $params = [...$params, ...$types];
            }
        }
        if (!empty($filters['manager'])) {
            $where .= ' AND (c.manager_id = ? OR (e.campaign_id IS NULL AND w.campaign_manager_id = ?))';
            $params[] = (int)$filters['manager'];
            $params[] = (int)$filters['manager'];
        }
        return Database::all("SELECT e.*, w.name AS workspace_name, c.name AS campaign_name FROM calendar_events e
            LEFT JOIN workspaces w ON w.id = e.workspace_id LEFT JOIN campaigns c ON c.id = e.campaign_id
            WHERE $where ORDER BY e.event_date, e.id LIMIT 3000", $params);
    }

    public static function addManual(array $input, array $user): int
    {
        $d = Validator::validate($input, ['workspace_id' => 'required|int|min:1', 'campaign_id' => 'int|min:1', 'title' => 'required|string|max:255',
            'event_date' => 'required|date', 'end_date' => 'date|after_or_equal:event_date', 'event_type' => 'in:' . implode(',', array_keys(self::TYPES))]);
        PermissionService::authorize($user, 'calendar.manage', (int)$d['workspace_id']);
        $d['event_type'] = $d['event_type'] ?: 'manual';
        $d['source'] = 'manual';
        $d['created_by'] = $user['id'];
        $d['link'] = $d['campaign_id'] ? '/campaigns/' . $d['campaign_id'] : '/workspaces/' . $d['workspace_id'];
        $id = Database::insert('calendar_events', $d);
        AuditLogService::log('calendar.manual_create', 'calendar_event', $id, null, $d, null, (int)$d['workspace_id']);
        return $id;
    }
}
