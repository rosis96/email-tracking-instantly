<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Helpers\Num;

/**
 * Actuals from daily_campaign_metrics (section 9.6).
 * Blank (NULL) values are excluded from sums; a metric whose rows are all NULL is "Not reported".
 */
final class MetricsService
{
    public const LEAD_PREP_FIELDS = ['companies_sourced', 'contacts_sourced', 'leads_verified', 'valid_leads', 'leads_icp_qualified', 'leads_enriched', 'leads_quality_checked', 'leads_uploaded'];
    public const ACTIVITY_FIELDS = ['unique_leads_contacted', 'sequences_started', 'leads_completed_sequence', 'first_touch_emails', 'follow_up_emails', 'total_emails_sent', 'bounced_emails', 'unique_leads_bounced'];
    public const RESPONSE_FIELDS = ['unique_leads_replied', 'positive_replies', 'neutral_replies', 'negative_replies', 'ooo_replies', 'unsubscribes', 'positive_awaiting_followup'];
    public const MEETING_FIELDS = ['meetings_booked', 'meetings_attended', 'no_shows', 'meetings_cancelled', 'meetings_rescheduled', 'meetings_qualified', 'meetings_unqualified'];
    public const TEXT_FIELDS = ['deliverability_issues', 'infrastructure_issues', 'lead_quality_issues', 'messaging_issues', 'observations', 'actions_taken', 'next_actions'];
    /** Point-in-time values: the latest reported value is used, never summed. */
    public const POINT_IN_TIME = ['positive_awaiting_followup'];

    public const LABELS = [
        'companies_sourced' => 'Companies sourced', 'contacts_sourced' => 'Contacts sourced', 'leads_verified' => 'Leads verified',
        'valid_leads' => 'Valid leads', 'leads_icp_qualified' => 'ICP-qualified', 'leads_enriched' => 'Enriched',
        'leads_quality_checked' => 'Quality-checked', 'leads_uploaded' => 'Uploaded',
        'unique_leads_contacted' => 'Leads contacted', 'sequences_started' => 'Sequences started', 'leads_completed_sequence' => 'Completed sequence',
        'first_touch_emails' => 'First-touch emails', 'follow_up_emails' => 'Follow-up emails', 'total_emails_sent' => 'Emails sent',
        'bounced_emails' => 'Bounced emails', 'unique_leads_bounced' => 'Leads bounced',
        'unique_leads_replied' => 'Leads replied', 'positive_replies' => 'Positive', 'neutral_replies' => 'Neutral', 'negative_replies' => 'Negative',
        'ooo_replies' => 'Out of office', 'unsubscribes' => 'Unsubscribes', 'positive_awaiting_followup' => 'Positive awaiting follow-up',
        'meetings_booked' => 'Booked', 'meetings_attended' => 'Attended', 'no_shows' => 'No-shows', 'meetings_cancelled' => 'Cancelled',
        'meetings_rescheduled' => 'Rescheduled', 'meetings_qualified' => 'Qualified', 'meetings_unqualified' => 'Unqualified',
    ];

    /** Formula tooltips; same wording as the forecast. */
    public const FORMULAS = [
        'reply_rate' => 'Reply rate = leads replied ÷ reachable leads contacted (contacted − bounced)',
        'positive_ratio' => 'Positive ratio = positive replies ÷ leads replied',
        'positive_reply_rate' => 'Positive reply rate = positive replies ÷ reachable leads contacted',
        'booking_conversion' => 'Booking conversion = meetings booked ÷ positive replies',
        'email_bounce_rate' => 'Email bounce rate = bounced emails ÷ emails sent',
        'attendance_rate' => 'Attendance rate = meetings attended ÷ meetings due to have occurred',
        'qualification_rate' => 'Qualification rate = qualified meetings ÷ attended meetings',
        'target_completion' => 'Target completion = eligible meetings delivered ÷ commitment',
    ];

    /** @return string[] all numeric fields */
    public static function numericFields(): array
    {
        return [...self::LEAD_PREP_FIELDS, ...self::ACTIVITY_FIELDS, ...self::RESPONSE_FIELDS, ...self::MEETING_FIELDS];
    }

    /** @return string[] summable numeric fields */
    public static function summableFields(): array
    {
        return array_values(array_diff(self::numericFields(), self::POINT_IN_TIME));
    }

    /**
     * Aggregates rows in PHP (pure; the DB path does the same with SUM/COUNT).
     * @return array{sums: array<string,int|null>, reported: array<string,int>, rows: int, latest: array}
     */
    public static function aggregateRows(array $rows): array
    {
        usort($rows, static fn($a, $b) => strcmp((string)($a['reporting_date'] ?? ''), (string)($b['reporting_date'] ?? '')));
        $sums = [];
        $reported = [];
        foreach (self::summableFields() as $f) {
            $vals = array_column($rows, $f);
            $sums[$f] = Num::sumNullable($vals);
            $reported[$f] = count(array_filter($vals, static fn($v) => $v !== null && $v !== ''));
        }
        $latest = [];
        foreach (self::POINT_IN_TIME as $f) {
            $latest[$f] = null;
            foreach ($rows as $r) {
                if (isset($r[$f]) && $r[$f] !== null && $r[$f] !== '') {
                    $latest[$f] = (int)$r[$f];
                }
            }
            $sums[$f] = $latest[$f];
            $reported[$f] = count(array_filter(array_column($rows, $f), static fn($v) => $v !== null && $v !== ''));
        }
        return ['sums' => $sums, 'reported' => $reported, 'rows' => count($rows), 'latest' => $latest];
    }

    /**
     * Derived actual rates from sums. Pure.
     * @param array|null $meetings optional meeting counts from MeetingService (booked, attended, qualified, due)
     */
    public static function derive(array $s, ?array $meetings = null): array
    {
        $g = static fn(string $k) => isset($s[$k]) && $s[$k] !== null ? (float)$s[$k] : null;
        $contacted = $g('unique_leads_contacted');
        $bounced = $g('unique_leads_bounced');
        $reachable = $contacted === null ? null : max(0.0, $contacted - ($bounced ?? 0.0));
        $replied = $g('unique_leads_replied');
        $positive = $g('positive_replies');

        $booked = $meetings['booked'] ?? $g('meetings_booked');
        $attended = $meetings['attended'] ?? $g('meetings_attended');
        $qualified = $meetings['qualified'] ?? $g('meetings_qualified');
        $due = $meetings['due'] ?? (($attended === null && $g('no_shows') === null) ? null : ($attended ?? 0) + ($g('no_shows') ?? 0));

        return [
            'reachable_contacted' => $reachable,
            'reply_rate' => Num::safeDiv($replied, $reachable),
            'positive_ratio' => Num::safeDiv($positive, $replied),
            'positive_reply_rate' => Num::safeDiv($positive, $reachable),
            'booking_conversion' => Num::safeDiv($booked, $positive),
            'email_bounce_rate' => Num::safeDiv($g('bounced_emails'), $g('total_emails_sent')),
            'attendance_rate' => Num::safeDiv($attended, $due),
            'qualification_rate' => Num::safeDiv($qualified, $attended),
            'booked' => $booked,
            'attended' => $attended,
            'qualified' => $qualified,
            'meetings_due' => $due,
        ];
    }

    /** Weighted aggregate across campaigns/workspaces: Σ numerators ÷ Σ denominators. Pure. */
    public static function weighted(array $listOfSums): array
    {
        $total = [];
        foreach (self::numericFields() as $f) {
            $vals = array_map(static fn($s) => $s[$f] ?? null, $listOfSums);
            $total[$f] = Num::sumNullable($vals);
        }
        return self::derive($total) + ['sums' => $total];
    }

    /** Simple mean of per-item reply rates (only used to prove weighted ≠ averaged). Pure. */
    public static function averagedReplyRate(array $listOfSums): ?float
    {
        $rates = [];
        foreach ($listOfSums as $s) {
            $r = self::derive($s)['reply_rate'];
            if ($r !== null) {
                $rates[] = $r;
            }
        }
        return $rates ? array_sum($rates) / count($rates) : null;
    }

    public static function eligible(array $derived, string $commitmentType): ?float
    {
        $v = match ($commitmentType) {
            'attended' => $derived['attended'] ?? null,
            'qualified' => $derived['qualified'] ?? null,
            default => $derived['booked'] ?? null,
        };
        return $v === null ? null : (float)$v;
    }

    // ---------------------------------------------------------------- DB loaders

    /**
     * SUM/COUNT aggregate for campaign(s) and date range in SQL.
     * @param int[] $campaignIds
     */
    public static function sumsFor(array $campaignIds, ?string $from = null, ?string $to = null): array
    {
        if (!$campaignIds) {
            return ['sums' => array_fill_keys(self::numericFields(), null), 'reported' => array_fill_keys(self::numericFields(), 0), 'rows' => 0, 'last_date' => null];
        }
        $parts = [];
        foreach (self::summableFields() as $f) {
            $parts[] = "SUM($f) AS `s_$f`, COUNT($f) AS `c_$f`";
        }
        $where = 'campaign_id IN ' . Database::in($campaignIds);
        $params = array_values($campaignIds);
        if ($from) {
            $where .= ' AND reporting_date >= ?';
            $params[] = $from;
        }
        if ($to) {
            $where .= ' AND reporting_date <= ?';
            $params[] = $to;
        }
        $row = Database::one('SELECT COUNT(*) AS n, MAX(reporting_date) AS last_date, ' . implode(', ', $parts) . " FROM daily_campaign_metrics WHERE $where", $params) ?? [];
        $sums = [];
        $reported = [];
        foreach (self::summableFields() as $f) {
            $sums[$f] = $row["s_$f"] === null ? null : (int)$row["s_$f"];
            $reported[$f] = (int)$row["c_$f"];
        }
        // Point-in-time: latest non-null value per campaign, summed across campaigns.
        foreach (self::POINT_IN_TIME as $f) {
            $latest = Database::all(
                "SELECT m.campaign_id, m.$f FROM daily_campaign_metrics m
                 JOIN (SELECT campaign_id, MAX(reporting_date) AS d FROM daily_campaign_metrics WHERE $where AND $f IS NOT NULL GROUP BY campaign_id) x
                   ON x.campaign_id = m.campaign_id AND x.d = m.reporting_date",
                $params
            );
            $sums[$f] = $latest ? array_sum(array_map(static fn($r) => (int)$r[$f], $latest)) : null;
            $reported[$f] = count($latest);
        }
        return ['sums' => $sums, 'reported' => $reported, 'rows' => (int)($row['n'] ?? 0), 'last_date' => $row['last_date'] ?? null];
    }

    /** Daily series for charts (one query, grouped by date). */
    public static function dailySeries(array $campaignIds, string $from, string $to, array $fields): array
    {
        if (!$campaignIds) {
            return [];
        }
        $sel = implode(', ', array_map(static fn($f) => 'SUM(' . Database::ident($f) . ') AS ' . Database::ident($f), $fields));
        return Database::all(
            "SELECT reporting_date, $sel FROM daily_campaign_metrics WHERE campaign_id IN " . Database::in($campaignIds) . ' AND reporting_date BETWEEN ? AND ? GROUP BY reporting_date ORDER BY reporting_date',
            [...array_values($campaignIds), $from, $to]
        );
    }

    public static function lastDataDate(int $campaignId): ?string
    {
        return Database::value('SELECT MAX(reporting_date) FROM daily_campaign_metrics WHERE campaign_id = ?', [$campaignId]);
    }

    /** "x of y days reported" text. */
    public static function reportedText(int $reported, int $days): string
    {
        return sprintf('%d of %d day%s reported', $reported, $days, $days === 1 ? '' : 's');
    }
}
