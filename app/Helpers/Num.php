<?php
declare(strict_types=1);

namespace App\Helpers;

/**
 * Number helpers. Calculations keep full precision; rounding happens only in views.
 */
final class Num
{
    /** Returns null when the denominator is 0/null or the result is not finite. */
    public static function safeDiv(int|float|string|null $a, int|float|string|null $b): ?float
    {
        if ($a === null || $b === null || !is_numeric($a) || !is_numeric($b)) {
            return null;
        }
        $b = (float)$b;
        if ($b == 0.0) {
            return null;
        }
        $r = (float)$a / $b;
        return is_finite($r) ? $r : null;
    }

    public static function clampMin0(int|float|null $v): int|float
    {
        if ($v === null || !is_finite((float)$v)) {
            return 0;
        }
        return $v < 0 ? (is_int($v) ? 0 : 0.0) : $v;
    }

    /** Display helper: fraction → "12.3%" or "N/A". */
    public static function pct(?float $fraction, int $decimals = 1): string
    {
        if ($fraction === null || !is_finite($fraction)) {
            return 'N/A';
        }
        return number_format($fraction * 100, $decimals) . '%';
    }

    /** Sum that treats null as "not reported" and returns null only when every value is null. */
    public static function sumNullable(array $values): int|float|null
    {
        $sum = null;
        foreach ($values as $v) {
            if ($v === null || $v === '') {
                continue;
            }
            $sum = ($sum ?? 0) + (is_numeric($v) ? $v + 0 : 0);
        }
        return $sum;
    }

    public static function toFloat(mixed $v): ?float
    {
        return $v === null || $v === '' || !is_numeric($v) ? null : (float)$v;
    }

    public static function toInt(mixed $v): ?int
    {
        return $v === null || $v === '' || !is_numeric($v) ? null : (int)$v;
    }
}
