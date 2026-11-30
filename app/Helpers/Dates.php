<?php
declare(strict_types=1);

namespace App\Helpers;

use DateTimeImmutable;
use DateTimeZone;

final class Dates
{
    /** Allows tests and the demo generator to pin "today". */
    public static ?string $fixedToday = null;

    public static function today(?string $tz = null): string
    {
        if (self::$fixedToday !== null) {
            return self::$fixedToday;
        }
        $tz = $tz ?: app_timezone();
        try {
            $zone = new DateTimeZone($tz);
        } catch (\Throwable) {
            $zone = new DateTimeZone('UTC');
        }
        return (new DateTimeImmutable('now', $zone))->format('Y-m-d');
    }

    public static function addDays(string $date, int $days): string
    {
        return (new DateTimeImmutable($date))->modify(($days >= 0 ? '+' : '') . $days . ' days')->format('Y-m-d');
    }

    public static function diffDays(string $from, string $to): int
    {
        return (int)(new DateTimeImmutable($from))->diff(new DateTimeImmutable($to))->format('%r%a');
    }

    public static function isoWeekday(string $date): int
    {
        return (int)(new DateTimeImmutable($date))->format('N');
    }

    public static function min(?string ...$dates): ?string
    {
        $d = array_filter($dates, static fn($x) => $x !== null && $x !== '');
        return $d ? min($d) : null;
    }

    public static function max(?string ...$dates): ?string
    {
        $d = array_filter($dates, static fn($x) => $x !== null && $x !== '');
        return $d ? max($d) : null;
    }

    public static function isValid(?string $date): bool
    {
        if ($date === null) {
            return false;
        }
        $d = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        return $d !== false && $d->format('Y-m-d') === $date;
    }

    /** Monday of the ISO week containing $date. */
    public static function weekStart(string $date): string
    {
        return self::addDays($date, 1 - self::isoWeekday($date));
    }

    /** Adds N business days (Mon–Fri) to a date. */
    public static function addBusinessDays(string $date, int $n): string
    {
        $d = $date;
        $added = 0;
        while ($added < $n) {
            $d = self::addDays($d, 1);
            if (self::isoWeekday($d) <= 5) {
                $added++;
            }
        }
        return $d;
    }

    /** Business days strictly after $from up to and including $to (Mon–Fri). */
    public static function businessDaysBetween(string $from, string $to): int
    {
        if ($to <= $from) {
            return 0;
        }
        $n = 0;
        $d = $from;
        while ($d < $to) {
            $d = self::addDays($d, 1);
            if (self::isoWeekday($d) <= 5) {
                $n++;
            }
        }
        return $n;
    }

    public static function weekdayNames(array $days): string
    {
        $names = [1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 7 => 'Sun'];
        if ($days === [1, 2, 3, 4, 5]) {
            return 'Mon–Fri';
        }
        return implode(', ', array_map(static fn($d) => $names[(int)$d] ?? '?', $days));
    }

    /** Parses a weekdays column (JSON array or comma list). */
    public static function parseWeekdays(mixed $value, array $default = [1, 2, 3, 4, 5]): array
    {
        if (is_array($value)) {
            $arr = $value;
        } elseif (is_string($value) && $value !== '') {
            $decoded = json_decode($value, true);
            $arr = is_array($decoded) ? $decoded : explode(',', $value);
        } else {
            return $default;
        }
        $out = [];
        foreach ($arr as $d) {
            if (is_numeric($d) && (int)$d >= 1 && (int)$d <= 7) {
                $out[] = (int)$d;
            }
        }
        $out = array_values(array_unique($out));
        sort($out);
        return $out ?: $default;
    }
}
