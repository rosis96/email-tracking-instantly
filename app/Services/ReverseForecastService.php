<?php
declare(strict_types=1);

namespace App\Services;

/**
 * Reverse forecast / target planner (section 9.4). Pure.
 */
final class ReverseForecastService
{
    /**
     * @return array{ok:bool, errors:array<string,string>, result:?array}
     */
    public static function calculate(array $in): array
    {
        $errors = self::validate($in);
        if ($errors) {
            return ['ok' => false, 'errors' => $errors, 'result' => null];
        }
        $required = (float)$in['required_meetings'];
        $type = $in['target_type'] ?? 'booked';
        $att = (float)($in['attendance_rate'] ?? 0);
        $qual = (float)($in['qualification_rate'] ?? 0);

        $requiredBooked = match ($type) {
            'attended' => $required / $att,
            'qualified' => $required / ($att * $qual),
            default => $required,
        };
        $requiredPositive = $requiredBooked / (float)$in['booking_rate'];
        $requiredReplies = $requiredPositive / (float)$in['positive_ratio'];
        $requiredReachable = $requiredReplies / (float)$in['reply_rate'];
        $requiredUnique = $requiredReachable / (1 - (float)($in['lead_bounce_rate'] ?? 0));
        $requiredEmails = $requiredUnique * (float)$in['avg_touches'];
        $days = (float)$in['available_sending_days'];
        $util = (float)$in['utilisation'];
        $requiredDailyCap = $requiredEmails / ($days * $util);
        $perAccount = (float)$in['daily_emails_per_account'];
        $requiredAccounts = (int)ceil(self::fix($requiredDailyCap / $perAccount));
        $availableAccounts = (int)($in['available_accounts'] ?? 0);
        $availableLeads = (int)($in['available_leads'] ?? 0);
        $uniqueCeil = (int)ceil(self::fix($requiredUnique));

        $duration = null;
        if ($availableAccounts > 0) {
            $duration = (int)ceil(self::fix($requiredEmails / ($availableAccounts * $perAccount * $util)));
        }

        return ['ok' => true, 'errors' => [], 'result' => [
            'required_booked' => $requiredBooked,
            'required_positive' => $requiredPositive,
            'required_replies' => $requiredReplies,
            'required_reachable' => $requiredReachable,
            'required_reachable_ceil' => (int)ceil(self::fix($requiredReachable)),
            'required_unique' => $requiredUnique,
            'required_unique_ceil' => $uniqueCeil,
            'required_emails' => $requiredEmails,
            'required_emails_ceil' => (int)ceil(self::fix($requiredEmails)),
            'required_daily_capacity' => $requiredDailyCap,
            'required_daily_capacity_ceil' => (int)ceil(self::fix($requiredDailyCap)),
            'required_accounts' => $requiredAccounts,
            'account_shortfall' => max(0, $requiredAccounts - $availableAccounts),
            'lead_shortfall' => max(0, $uniqueCeil - $availableLeads),
            'est_duration_days' => $duration,
            'fits_in_available_days' => $duration !== null && $duration <= (int)$days,
        ]];
    }

    /** Removes floating noise (e.g. 7142.999999 → 7143) before ceil. */
    private static function fix(float $v): float
    {
        return round($v, 6);
    }

    /** Zero / invalid rates and bounce ≥ 1 produce field-level errors, never a division error. */
    public static function validate(array $in): array
    {
        $e = [];
        if (!isset($in['required_meetings']) || !is_numeric($in['required_meetings']) || (float)$in['required_meetings'] <= 0) {
            $e['required_meetings'] = 'Enter the number of meetings required (greater than 0).';
        }
        $type = $in['target_type'] ?? 'booked';
        if (!in_array($type, ['booked', 'attended', 'qualified'], true)) {
            $e['target_type'] = 'Choose booked, attended or qualified.';
        }
        $positiveRates = ['reply_rate' => 'Reply rate', 'positive_ratio' => 'Positive ratio', 'booking_rate' => 'Booking rate', 'utilisation' => 'Utilisation'];
        if ($type === 'attended' || $type === 'qualified') {
            $positiveRates['attendance_rate'] = 'Attendance rate';
        }
        if ($type === 'qualified') {
            $positiveRates['qualification_rate'] = 'Qualification rate';
        }
        foreach ($positiveRates as $k => $label) {
            $v = $in[$k] ?? null;
            if (!is_numeric($v) || (float)$v <= 0 || (float)$v > 1) {
                $e[$k] = "$label must be greater than 0% and at most 100%.";
            }
        }
        $b = $in['lead_bounce_rate'] ?? 0;
        if (!is_numeric($b) || (float)$b < 0 || (float)$b >= 1) {
            $e['lead_bounce_rate'] = 'Lead bounce rate must be at least 0% and below 100%.';
        }
        foreach (['avg_touches' => 'Average touches', 'daily_emails_per_account' => 'Emails per account per day', 'available_sending_days' => 'Available sending days'] as $k => $label) {
            $v = $in[$k] ?? null;
            if (!is_numeric($v) || (float)$v <= 0) {
                $e[$k] = "$label must be greater than 0.";
            }
        }
        foreach (['available_leads', 'available_accounts'] as $k) {
            $v = $in[$k] ?? 0;
            if ($v !== null && $v !== '' && (!is_numeric($v) || (float)$v < 0)) {
                $e[$k] = 'Must be 0 or more.';
            }
        }
        return $e;
    }
}
