<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

/**
 * Application settings stored in app_settings (JSON-encoded values).
 */
final class SettingsService
{
    private static ?array $cache = null;

    /** Default values. Installer inserts only the keys that are missing. */
    public static function defaults(): array
    {
        return [
            'general.timezone' => 'Asia/Kathmandu',
            'general.date_format' => 'd M Y',
            'general.company_name' => 'RevCadence',
            'sending.weekdays' => [1, 2, 3, 4, 5],
            'sending.emails_per_account' => 30,
            'sending.warmup_days' => 14,
            'sending.utilisation' => 0.85,
            'forecast.avg_touches' => 3,
            'forecast.lead_bounce_rate' => 0.02,
            'forecast.email_bounce_rate' => 0.02,
            'forecast.reply_rate' => 0.02,
            'forecast.positive_ratio' => 0.20,
            'forecast.booking_rate' => 0.35,
            'forecast.attendance_rate' => 0.80,
            'forecast.qualification_rate' => 0.80,
            'forecast.reply_delay_days' => 3,
            'forecast.booking_delay_days' => 4,
            'health.on_track' => 1.00,
            'health.needs_attention' => 0.85,
            'health.at_risk' => 0.65,
            'health.min_sample' => 500,
            'health.min_days' => 5,
            'health.freshness_days' => 2,
            'health.performance_ratio' => 0.85,
            'backup.shortfall_threshold' => 0.15,
            'backup.readiness_threshold' => 0.80,
            'leads.runway_warning_days' => 5,
            'workflow.forecast_approval_required' => true,
            'workflow.backup_approval_required' => true,
            'expectation.mode' => 'linear',
            'alerts.reporting_deadline_days' => 3,
            'alerts.ending_soon_days' => 5,
            'demo.enabled' => false,
            'system.alerts_last_run' => null,
        ];
    }

    /** Human labels and groups for the Settings screen. type: int|rate|bool|string|weekdays|select|timezone */
    public static function schema(): array
    {
        return [
            'General' => [
                'general.company_name' => ['Company name', 'string'],
                'general.timezone' => ['Default timezone', 'timezone'],
                'general.date_format' => ['Date format', 'select', ['d M Y' => '30 Nov 2026', 'Y-m-d' => '2026-11-30', 'd/m/Y' => '30/11/2026', 'm/d/Y' => '11/30/2026']],
            ],
            'Sending' => [
                'sending.weekdays' => ['Sending weekdays', 'weekdays'],
                'sending.emails_per_account' => ['Emails per account per day', 'int'],
                'sending.warmup_days' => ['Warm-up duration (days)', 'int'],
                'sending.utilisation' => ['Sending utilisation', 'rate'],
            ],
            'Forecast defaults' => [
                'forecast.avg_touches' => ['Average email touches per lead', 'number'],
                'forecast.lead_bounce_rate' => ['Lead-level bounce rate', 'rate'],
                'forecast.email_bounce_rate' => ['Email-level bounce rate', 'rate'],
                'forecast.reply_rate' => ['Reply rate (per reachable lead)', 'rate'],
                'forecast.positive_ratio' => ['Positive reply ratio', 'rate'],
                'forecast.booking_rate' => ['Booking conversion (positive → booked)', 'rate'],
                'forecast.attendance_rate' => ['Attendance rate', 'rate'],
                'forecast.qualification_rate' => ['Qualification rate', 'rate'],
                'forecast.reply_delay_days' => ['Reply delay (days)', 'int'],
                'forecast.booking_delay_days' => ['Booking delay (days)', 'int'],
                'expectation.mode' => ['Expected-by-today mode', 'select', ['linear' => 'Linear (default)', 'lag' => 'Lag (reply and booking delays)']],
                'workflow.forecast_approval_required' => ['Admin must approve every forecast', 'bool'],
            ],
            'Health and thresholds' => [
                'health.on_track' => ['On Track at or above', 'rate'],
                'health.needs_attention' => ['Needs Attention at or above', 'rate'],
                'health.at_risk' => ['At Risk at or above (below is Critical)', 'rate'],
                'health.min_sample' => ['Minimum sample (reachable leads contacted)', 'int'],
                'health.min_days' => ['Minimum active sending days', 'int'],
                'health.freshness_days' => ['Data freshness threshold (business days)', 'int'],
                'health.performance_ratio' => ['Performance sub-check: fail below this share of plan', 'rate'],
                'leads.runway_warning_days' => ['Lead runway warning (sending days)', 'int'],
            ],
            'Alerts' => [
                'alerts.ending_soon_days' => ['Campaign ending warning (days)', 'int'],
                'alerts.reporting_deadline_days' => ['Client reporting deadline warning (days)', 'int'],
            ],
            'Backup & data' => [
                'backup.shortfall_threshold' => ['Backup activation shortfall threshold (share of commitment)', 'rate'],
                'backup.readiness_threshold' => ['Backup readiness required', 'rate'],
                'workflow.backup_approval_required' => ['Admin approval required for backup activation', 'bool'],
            ],
        ];
    }

    public static function all(): array
    {
        if (self::$cache === null) {
            $values = self::defaults();
            try {
                foreach (Database::all('SELECT setting_key, setting_value FROM app_settings') as $row) {
                    $decoded = json_decode((string)$row['setting_value'], true);
                    $values[$row['setting_key']] = json_last_error() === JSON_ERROR_NONE ? $decoded : $row['setting_value'];
                }
            } catch (\Throwable) {
                // Database not ready (installer). Defaults apply.
            }
            self::$cache = $values;
        }
        return self::$cache;
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        $all = self::all();
        return array_key_exists($key, $all) ? $all[$key] : $default;
    }

    public static function float(string $key): float
    {
        return (float)self::get($key, 0);
    }

    public static function int(string $key): int
    {
        return (int)self::get($key, 0);
    }

    public static function bool(string $key): bool
    {
        return (bool)self::get($key, false);
    }

    public static function set(string $key, mixed $value, ?int $userId = null): void
    {
        $type = match (true) {
            is_bool($value) => 'bool',
            is_int($value) => 'int',
            is_float($value) => 'float',
            is_array($value) => 'json',
            default => 'string',
        };
        Database::run(
            'INSERT INTO app_settings (setting_key, setting_value, type, updated_by) VALUES (?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), type = VALUES(type), updated_by = VALUES(updated_by)',
            [$key, json_encode($value), $type, $userId]
        );
        self::$cache = null;
    }

    /** Inserts only missing default keys (installer / migrations). Returns count inserted. */
    public static function seedDefaults(): int
    {
        $n = 0;
        foreach (self::defaults() as $key => $value) {
            $exists = Database::value('SELECT COUNT(*) FROM app_settings WHERE setting_key = ?', [$key]);
            if ((int)$exists === 0) {
                Database::run('INSERT INTO app_settings (setting_key, setting_value, type) VALUES (?, ?, ?)', [$key, json_encode($value), gettype($value)]);
                $n++;
            }
        }
        self::$cache = null;
        return $n;
    }

    public static function flush(): void
    {
        self::$cache = null;
    }

    /** Planning defaults used to pre-fill forecasts. */
    public static function planningDefaults(): array
    {
        return [
            'daily_emails_per_account' => self::int('sending.emails_per_account'),
            'utilisation' => self::float('sending.utilisation'),
            'avg_touches_per_lead' => self::float('forecast.avg_touches'),
            'lead_bounce_rate' => self::float('forecast.lead_bounce_rate'),
            'email_bounce_rate' => self::float('forecast.email_bounce_rate'),
            'reply_rate' => self::float('forecast.reply_rate'),
            'positive_ratio' => self::float('forecast.positive_ratio'),
            'booking_rate' => self::float('forecast.booking_rate'),
            'attendance_rate' => self::float('forecast.attendance_rate'),
            'qualification_rate' => self::float('forecast.qualification_rate'),
            'reply_delay_days' => self::int('forecast.reply_delay_days'),
            'booking_delay_days' => self::int('forecast.booking_delay_days'),
        ];
    }

    public static function healthThresholds(): array
    {
        return [
            'on_track' => self::float('health.on_track'),
            'needs_attention' => self::float('health.needs_attention'),
            'at_risk' => self::float('health.at_risk'),
            'min_sample' => self::int('health.min_sample'),
            'min_days' => self::int('health.min_days'),
            'freshness_days' => self::int('health.freshness_days'),
            'performance_ratio' => self::float('health.performance_ratio') ?: 0.85,
            'runway_warning_days' => self::int('leads.runway_warning_days'),
            'shortfall_threshold' => self::float('backup.shortfall_threshold'),
            'readiness_threshold' => self::float('backup.readiness_threshold') ?: 0.8,
        ];
    }
}
