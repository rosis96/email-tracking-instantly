<?php
declare(strict_types=1);

namespace App\Services;

use App\Helpers\Num;

/**
 * Month-end projections (section 9.9). Pure functions.
 */
final class ProjectionService
{
    public const INSUFFICIENT = 'Insufficient data for a reliable projection';
    public const DISCLAIMER = 'Estimate, not a guarantee';

    public static function sufficiency(?float $reachableContacted, int $completedDays, int $minSample, int $minDays): array
    {
        $r = (float)($reachableContacted ?? 0);
        $ok = $r >= $minSample && $completedDays >= $minDays;
        return [
            'sufficient' => $ok,
            'sample' => $r,
            'completed_days' => $completedDays,
            'reason' => $ok ? null : sprintf('%s: %s reachable leads contacted (minimum %s) after %d sending day%s (minimum %d).',
                self::INSUFFICIENT, number_format($r), number_format($minSample), $completedDays, $completedDays === 1 ? '' : 's', $minDays),
        ];
    }

    /** Method A — simple pace estimate. */
    public static function methodA(?float $bookedSoFar, int $completedDays, int $totalDays, bool $sufficient = true): array
    {
        if (!$sufficient || $completedDays <= 0) {
            return ['method' => 'A', 'label' => 'Simple pace estimate', 'sufficient' => false, 'projected_booked' => null, 'message' => self::INSUFFICIENT];
        }
        $p = (float)($bookedSoFar ?? 0) / $completedDays * $totalDays;
        return ['method' => 'A', 'label' => 'Simple pace estimate', 'sufficient' => true, 'projected_booked' => $p, 'message' => null];
    }

    /**
     * Method B — remaining funnel (preferred).
     * @param array $p keys: sufficient, booked_so_far, attended_so_far, qualified_so_far, meetings_due_sample,
     *   planned_reachable, reachable_contacted, remaining_days, reply_delay, booking_delay,
     *   daily_effective_capacity, avg_touches, lead_bounce, available_unstarted,
     *   observed_reply_rate, observed_positive_ratio, observed_booking_rate, observed_attendance_rate, observed_qualification_rate,
     *   planned_reply_rate, planned_positive_ratio, planned_booking_rate, planned_attendance_rate, planned_qualification_rate,
     *   pipeline_positive, commitment_type
     */
    public static function methodB(array $p): array
    {
        $base = ['method' => 'B', 'label' => 'Remaining funnel'];
        if (empty($p['sufficient'])) {
            return $base + ['flags' => [], 'sufficient' => false, 'projected_booked' => null, 'projected_attended' => null, 'projected_qualified' => null, 'projected_eligible' => null, 'message' => self::INSUFFICIENT];
        }
        $flags = [];
        $rate = static function (string $name, ?float $observed, ?float $planned) use (&$flags): float {
            if ($observed === null) {
                $flags[] = "Using planned rate for $name";
                return (float)($planned ?? 0);
            }
            return $observed;
        };
        $touches = max(0.0001, (float)($p['avg_touches'] ?? 1));
        $bounce = (float)($p['lead_bounce'] ?? 0);
        $cutoff = (int)($p['reply_delay'] ?? 0) + (int)($p['booking_delay'] ?? 0);
        $usableDays = max(0, (int)($p['remaining_days'] ?? 0) - $cutoff);

        $limits = [];
        if (isset($p['planned_reachable']) && $p['planned_reachable'] !== null) {
            $limits[] = (float)$p['planned_reachable'] - (float)($p['reachable_contacted'] ?? 0);
        }
        $limits[] = $usableDays * (float)($p['daily_effective_capacity'] ?? 0) / $touches * (1 - $bounce);
        if (isset($p['available_unstarted']) && $p['available_unstarted'] !== null) {
            $limits[] = (float)$p['available_unstarted'] * (1 - $bounce);
        }
        $remainingReachable = max(0.0, min($limits));

        $reply = $rate('reply rate', Num::toFloat($p['observed_reply_rate'] ?? null), Num::toFloat($p['planned_reply_rate'] ?? null));
        $positive = $rate('positive ratio', Num::toFloat($p['observed_positive_ratio'] ?? null), Num::toFloat($p['planned_positive_ratio'] ?? null));
        $booking = $rate('booking rate', Num::toFloat($p['observed_booking_rate'] ?? null), Num::toFloat($p['planned_booking_rate'] ?? null));

        $futureReplies = $remainingReachable * $reply;
        $futurePositive = $futureReplies * $positive;
        $pipeline = (float)($p['pipeline_positive'] ?? 0);
        $additional = ($futurePositive + $pipeline) * $booking;
        $booked = (float)($p['booked_so_far'] ?? 0) + $additional;

        $sample = (int)($p['meetings_due_sample'] ?? 0);
        if ($sample >= 10 && ($p['observed_attendance_rate'] ?? null) !== null) {
            $att = (float)$p['observed_attendance_rate'];
        } else {
            $att = (float)($p['planned_attendance_rate'] ?? 0);
            $flags[] = 'Using planned rate for attendance (fewer than 10 meetings due)';
        }
        if ($sample >= 10 && ($p['observed_qualification_rate'] ?? null) !== null) {
            $qual = (float)$p['observed_qualification_rate'];
        } else {
            $qual = (float)($p['planned_qualification_rate'] ?? 0);
            $flags[] = 'Using planned rate for qualification (fewer than 10 meetings due)';
        }
        $attended = $booked * $att;
        $qualified = $attended * $qual;
        $eligible = match ($p['commitment_type'] ?? 'booked') {
            'attended' => $attended,
            'qualified' => $qualified,
            default => $booked,
        };

        return $base + [
            'sufficient' => true,
            'remaining_reachable' => $remainingReachable,
            'usable_days' => $usableDays,
            'cutoff_days' => $cutoff,
            'future_replies' => $futureReplies,
            'future_positive' => $futurePositive,
            'pipeline_positive' => $pipeline,
            'additional_booked' => $additional,
            'projected_booked' => $booked,
            'projected_attended' => $attended,
            'projected_qualified' => $qualified,
            'projected_eligible' => $eligible,
            'rates_used' => ['reply' => $reply, 'positive' => $positive, 'booking' => $booking, 'attendance' => $att, 'qualification' => $qual],
            'flags' => $flags,
            'message' => null,
        ];
    }
}
