<?php
declare(strict_types=1);

namespace App\Services;

use App\Helpers\Num;

/**
 * Expected-by-today and variance (section 9.8). Pure functions.
 */
final class ExpectationService
{
    /**
     * Share of the plan expected after $completed of $total eligible days.
     * With $lag > 0 the curve starts $lag days later and still reaches 100% at the end of the period.
     */
    public static function fraction(int $completed, int $total, int $lag = 0): float
    {
        if ($total <= 0 || $completed <= 0) {
            return 0.0;
        }
        if ($lag <= 0) {
            return min(1.0, $completed / $total);
        }
        $denom = max(1, $total - $lag);
        return min(1.0, max(0, $completed - $lag) / $denom);
    }

    public static function expected(?float $plan, int $completed, int $total, int $lag = 0): ?float
    {
        if ($plan === null) {
            return null;
        }
        return max(0.0, $plan * self::fraction($completed, $total, $lag));
    }

    /**
     * Milestone-based expectation: full weeks elapsed plus the current week interpolated by eligible days.
     * @param array $milestones rows with week_start and the metric column (per-week values)
     * @param string[] $eligibleDates all campaign sending dates (exclusions removed)
     * @param string $asOf last completed date (today − 1)
     */
    public static function fromMilestones(array $milestones, string $column, array $eligibleDates, string $asOf): ?float
    {
        if (!$milestones) {
            return null;
        }
        $byWeek = [];
        foreach ($eligibleDates as $d) {
            $byWeek[\App\Helpers\Dates::weekStart($d)][] = $d;
        }
        $sum = 0.0;
        foreach ($milestones as $m) {
            $days = $byWeek[$m['week_start']] ?? [];
            $value = (float)($m[$column] ?? 0);
            if (!$days) {
                if ($m['week_start'] <= $asOf) {
                    $sum += $value;
                }
                continue;
            }
            $done = count(array_filter($days, static fn($d) => $d <= $asOf));
            $sum += $value * ($done / count($days));
        }
        return $sum;
    }

    /** @return array{abs: ?float, pct: ?float} */
    public static function variance(?float $actual, ?float $expected): array
    {
        if ($actual === null || $expected === null) {
            return ['abs' => null, 'pct' => null];
        }
        return ['abs' => $actual - $expected, 'pct' => Num::safeDiv($actual - $expected, $expected)];
    }

    /** Percentage-point difference for rates. */
    public static function ppDiff(?float $actual, ?float $planned): ?float
    {
        return ($actual === null || $planned === null) ? null : ($actual - $planned) * 100;
    }

    /**
     * Builds the Expected vs. Actual table.
     * @param array $ctx keys:
     *   plan (forecast outputs + inputs of the ORIGINAL approved baseline), revised (latest approved, optional),
     *   actual (sums + derived), completed, total, mode (linear|lag), reply_delay, booking_delay,
     *   milestones (optional), eligible_dates, as_of, projection (optional: booked/attended/qualified, emails)
     */
    public static function table(array $ctx): array
    {
        $plan = $ctx['plan'] ?? [];
        $rev = $ctx['revised'] ?? null;
        $act = $ctx['actual'] ?? [];
        $c = (int)($ctx['completed'] ?? 0);
        $t = (int)($ctx['total'] ?? 0);
        $lagMode = ($ctx['mode'] ?? 'linear') === 'lag';
        $rd = (int)($ctx['reply_delay'] ?? 0);
        $bd = (int)($ctx['booking_delay'] ?? 0);
        $ms = $ctx['milestones'] ?? [];
        $proj = $ctx['projection'] ?? [];
        $elig = $ctx['eligible_dates'] ?? [];
        $asOf = $ctx['as_of'] ?? null;
        $leads = isset($plan['planned_unique_leads']) ? (float)$plan['planned_unique_leads'] : null;

        $pv = static fn(?array $p, string $k) => ($p !== null && isset($p[$k]) && $p[$k] !== null) ? (float)$p[$k] : null;
        $av = static fn(string $k) => isset($act[$k]) && $act[$k] !== null ? (float)$act[$k] : null;

        $count = static function (string $key, string $label, ?float $planV, ?float $revV, ?float $actual, int $lag, ?string $milestoneCol, ?float $projected) use ($c, $t, $ms, $elig, $asOf): array {
            $expected = null;
            $source = 'linear';
            if ($milestoneCol && $ms && $asOf) {
                $expected = self::fromMilestones($ms, $milestoneCol, $elig, $asOf);
                $source = 'milestones';
            }
            if ($expected === null) {
                $expected = self::expected($planV, $c, $t, $lag);
                $source = $lag > 0 ? 'lag' : 'linear';
            }
            $var = self::variance($actual, $expected);
            return ['key' => $key, 'label' => $label, 'kind' => 'count', 'plan' => $planV, 'revised' => $revV, 'expected' => $expected,
                'actual' => $actual, 'variance' => $var['abs'], 'variance_pct' => $var['pct'], 'projected' => $projected, 'source' => $source];
        };
        $rate = static function (string $key, string $label, ?float $planV, ?float $revV, ?float $actual): array {
            return ['key' => $key, 'label' => $label, 'kind' => 'rate', 'plan' => $planV, 'revised' => $revV, 'expected' => $planV,
                'actual' => $actual, 'variance' => self::ppDiff($actual, $planV), 'variance_pct' => null, 'projected' => null, 'source' => 'plan',
                'formula' => MetricsService::FORMULAS[$key === 'meeting_conversion' ? 'booking_conversion' : $key] ?? null];
        };

        $replyLag = $lagMode ? $rd : 0;
        $meetLag = $lagMode ? $rd + $bd : 0;

        return [
            $count('leads_sourced', 'Leads sourced', $leads, $rev ? $pv($rev, 'planned_unique_leads') : null, $av('contacts_sourced'), 0, null, null),
            $count('leads_enriched', 'Leads enriched', $leads, $rev ? $pv($rev, 'planned_unique_leads') : null, $av('leads_enriched'), 0, null, null),
            $count('leads_uploaded', 'Leads uploaded', $leads, $rev ? $pv($rev, 'planned_unique_leads') : null, $av('leads_uploaded'), 0, null, null),
            $count('leads_started', 'Unique leads started', $pv($plan, 'leads_contacted'), $pv($rev, 'leads_contacted'), $av('unique_leads_contacted'), 0, null, $proj['leads_contacted'] ?? null),
            $count('sequences_launched', 'Sequences launched', $pv($plan, 'sequences_count'), $pv($rev, 'sequences_count'), $av('sequences_started'), 0, null, null),
            $count('emails_sent', 'Emails sent', $pv($plan, 'emails_sent'), $pv($rev, 'emails_sent'), $av('total_emails_sent'), 0, 'expected_emails', $proj['emails_sent'] ?? null),
            $rate('reply_rate', 'Reply rate', $pv($plan, 'reply_rate'), $pv($rev, 'reply_rate'), $av('reply_rate')),
            $count('replies', 'Replies', $pv($plan, 'replies'), $pv($rev, 'replies'), $av('unique_leads_replied'), $replyLag, 'expected_replies', $proj['replies'] ?? null),
            $rate('positive_ratio', 'Positive ratio', $pv($plan, 'positive_ratio'), $pv($rev, 'positive_ratio'), $av('positive_ratio')),
            $count('positive_replies', 'Positive replies', $pv($plan, 'positive_replies'), $pv($rev, 'positive_replies'), $av('positive_replies'), $replyLag, 'expected_positive', $proj['positive_replies'] ?? null),
            $rate('meeting_conversion', 'Meeting conversion', $pv($plan, 'booking_rate'), $pv($rev, 'booking_rate'), $av('booking_conversion')),
            $count('booked', 'Booked', $pv($plan, 'meetings_booked'), $pv($rev, 'meetings_booked'), $av('booked'), $meetLag, 'expected_meetings', $proj['booked'] ?? null),
            $count('attended', 'Attended', $pv($plan, 'meetings_attended'), $pv($rev, 'meetings_attended'), $av('attended'), $meetLag, null, $proj['attended'] ?? null),
            $count('qualified', 'Qualified', $pv($plan, 'meetings_qualified'), $pv($rev, 'meetings_qualified'), $av('qualified'), $meetLag, null, $proj['qualified'] ?? null),
        ];
    }
}
