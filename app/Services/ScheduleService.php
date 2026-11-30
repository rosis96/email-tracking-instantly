<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Helpers\Dates;
use App\Helpers\Num;

/**
 * Sending-day calendar maths (section 9.1). Pure functions + small DB loaders.
 */
final class ScheduleService
{
    /**
     * Eligible sending dates between start and end (inclusive), excluding non-sending weekdays and exclusion dates.
     * @param int[] $weekdays ISO weekdays (1 = Mon … 7 = Sun)
     * @param string[] $exclusions Y-m-d dates
     * @return string[]
     */
    public static function eligibleSendingDays(?string $start, ?string $end, array $weekdays, array $exclusions = []): array
    {
        if (!Dates::isValid($start) || !Dates::isValid($end) || $end < $start) {
            return [];
        }
        $wd = array_flip(array_map('intval', $weekdays));
        $ex = array_flip($exclusions);
        $out = [];
        $d = new \DateTimeImmutable($start);
        $last = new \DateTimeImmutable($end);
        while ($d <= $last) {
            $s = $d->format('Y-m-d');
            if (isset($wd[(int)$d->format('N')]) && !isset($ex[$s])) {
                $out[] = $s;
            }
            $d = $d->modify('+1 day');
        }
        return $out;
    }

    public static function countEligible(?string $start, ?string $end, array $weekdays, array $exclusions = []): int
    {
        return count(self::eligibleSendingDays($start, $end, $weekdays, $exclusions));
    }

    /**
     * Schedule progress for a campaign.
     * @param array $c campaign row (planned_launch_date, actual_launch_date, planned_end_date, actual_end_date, sending_weekdays)
     */
    public static function progress(array $c, string $today, array $exclusions = []): array
    {
        $weekdays = Dates::parseWeekdays($c['sending_weekdays'] ?? null);
        $launch = $c['actual_launch_date'] ?: ($c['planned_launch_date'] ?? null);
        $end = $c['planned_end_date'] ?? null;
        $total = self::countEligible($launch, $end, $weekdays, $exclusions);

        $completed = 0;
        $actualLaunch = $c['actual_launch_date'] ?? null;
        $yesterday = Dates::addDays($today, -1);
        if ($actualLaunch) {
            $stop = Dates::min($yesterday, $c['actual_end_date'] ?: $end ?: $yesterday);
            $completed = self::countEligible($actualLaunch, $stop, $weekdays, $exclusions);
        }
        if ($total > 0) {
            $completed = min($completed, $total);
        }
        $remaining = max(0, $total - $completed);
        $notStarted = !$actualLaunch || $actualLaunch > $yesterday;
        $remainingDates = $end ? self::eligibleSendingDays(Dates::max($today, $launch), $end, $weekdays, $exclusions) : [];

        return [
            'launch_date' => $launch,
            'end_date' => $end,
            'total_days' => $total,
            'completed_days' => $completed,
            'remaining_days' => $remaining,
            'pct_complete' => Num::safeDiv($completed, $total),
            'not_started' => $notStarted && $completed === 0,
            'label' => $notStarted && $completed === 0 ? 'Not started' : ($remaining === 0 && $total > 0 ? 'Schedule complete' : 'In progress'),
            'remaining_dates' => $remainingDates,
            'weekdays' => $weekdays,
        ];
    }

    /** @return string[] */
    public static function exclusionsFor(int $campaignId): array
    {
        return Database::column('SELECT exclusion_date FROM campaign_sending_exclusions WHERE campaign_id = ? ORDER BY exclusion_date', [$campaignId]);
    }

    /** Exclusions for many campaigns at once: [campaign_id => [dates]]. */
    public static function exclusionsForMany(array $campaignIds): array
    {
        if (!$campaignIds) {
            return [];
        }
        $out = [];
        foreach (Database::all('SELECT campaign_id, exclusion_date FROM campaign_sending_exclusions WHERE campaign_id IN ' . Database::in($campaignIds), array_values($campaignIds)) as $r) {
            $out[(int)$r['campaign_id']][] = $r['exclusion_date'];
        }
        return $out;
    }

    public static function campaignToday(array $campaign): string
    {
        return Dates::today($campaign['timezone'] ?? null);
    }
}
