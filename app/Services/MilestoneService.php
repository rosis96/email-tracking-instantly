<?php
declare(strict_types=1);

namespace App\Services;

use App\Helpers\Dates;

/**
 * Weekly forecast milestones. Pure functions.
 */
final class MilestoneService
{
    /**
     * Spreads forecast outputs over weeks in proportion to sending days.
     * Replies/positives shift by reply delay; meetings by reply + booking delay (in sending days).
     * @param string[] $eligibleDates campaign sending dates
     * @return array<int, array{week_number:int, week_start:string, expected_emails:float, expected_replies:float, expected_positive:float, expected_meetings:float}>
     */
    public static function generate(array $outputs, array $eligibleDates, int $replyDelay, int $bookingDelay): array
    {
        if (!$eligibleDates) {
            return [];
        }
        sort($eligibleDates);
        $total = count($eligibleDates);
        $weeks = [];
        foreach ($eligibleDates as $i => $d) {
            $ws = Dates::weekStart($d);
            $weeks[$ws][] = $i + 1; // cumulative day index
        }
        $rows = [];
        $n = 0;
        $prev = ['e' => 0.0, 'r' => 0.0, 'p' => 0.0, 'm' => 0.0];
        foreach ($weeks as $ws => $indices) {
            $n++;
            $cumDays = max($indices);
            $fe = $cumDays / $total;
            $fr = ExpectationService::fraction($cumDays, $total, $replyDelay);
            $fm = ExpectationService::fraction($cumDays, $total, $replyDelay + $bookingDelay);
            if ($n === count($weeks)) {
                $fe = $fr = $fm = 1.0;
            }
            $cum = [
                'e' => (float)($outputs['emails_sent'] ?? 0) * $fe,
                'r' => (float)($outputs['replies'] ?? 0) * $fr,
                'p' => (float)($outputs['positive_replies'] ?? 0) * $fr,
                'm' => (float)($outputs['meetings_booked'] ?? 0) * $fm,
            ];
            $rows[] = [
                'week_number' => $n,
                'week_start' => $ws,
                'expected_emails' => round($cum['e'] - $prev['e'], 2),
                'expected_replies' => round($cum['r'] - $prev['r'], 2),
                'expected_positive' => round($cum['p'] - $prev['p'], 2),
                'expected_meetings' => round($cum['m'] - $prev['m'], 2),
            ];
            $prev = $cum;
        }
        return $rows;
    }
}
