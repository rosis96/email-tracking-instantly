<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Server-side input validation.
 *
 * Rules (pipe separated): required, string, max:N, minlen:N, int, min:N, maxval:N, number, rate (0–1 fraction),
 * pct (0–100 entered by the user, stored as a 0–1 fraction), email, date, in:a,b,c, bool,
 * after_or_equal:otherField, weekdays (array of ISO weekday numbers 1–7), array.
 * Missing / empty values become null unless "required" is present.
 */
final class Validator
{
    /**
     * @param array<string,string> $rules
     * @return array{0: array<string,mixed>, 1: array<string,string>}
     */
    public static function make(array $input, array $rules, array $labels = []): array
    {
        $data = [];
        $errors = [];
        foreach ($rules as $field => $ruleString) {
            $label = $labels[$field] ?? ucfirst(str_replace('_', ' ', $field));
            $list = array_filter(explode('|', $ruleString));
            $raw = $input[$field] ?? null;
            if (is_string($raw)) {
                $raw = trim($raw);
            }
            $isEmpty = $raw === null || $raw === '' || (is_array($raw) && $raw === []);
            $ruleNames = array_map(static fn($r) => explode(':', $r, 2)[0], $list);

            if (in_array('bool', $ruleNames, true)) {
                $data[$field] = in_array($raw, [true, 1, '1', 'on', 'yes', 'true'], true) ? 1 : 0;
                continue;
            }
            if ($isEmpty) {
                if (in_array('required', $ruleNames, true)) {
                    $errors[$field] = "$label is required.";
                }
                $data[$field] = in_array('weekdays', $ruleNames, true) || in_array('array', $ruleNames, true) ? [] : null;
                continue;
            }

            $value = $raw;
            foreach ($list as $rule) {
                [$name, $arg] = array_pad(explode(':', $rule, 2), 2, null);
                $err = null;
                switch ($name) {
                    case 'required':
                    case 'nullable':
                        break;
                    case 'string':
                        if (!is_scalar($value)) {
                            $err = "$label must be text.";
                        } else {
                            $value = (string)$value;
                        }
                        break;
                    case 'max':
                        if (is_string($value) && mb_strlen($value) > (int)$arg) {
                            $err = "$label must be at most $arg characters.";
                        }
                        break;
                    case 'minlen':
                        if (is_string($value) && mb_strlen($value) < (int)$arg) {
                            $err = "$label must be at least $arg characters.";
                        }
                        break;
                    case 'int':
                        $s = is_string($value) ? str_replace(',', '', $value) : $value;
                        if (is_int($s) || (is_string($s) && preg_match('/^-?\d+$/', $s))) {
                            $value = (int)$s;
                        } elseif (is_float($s) && floor($s) === $s) {
                            $value = (int)$s;
                        } else {
                            $err = "$label must be a whole number.";
                        }
                        break;
                    case 'number':
                        $s = is_string($value) ? str_replace(',', '', $value) : $value;
                        if (is_numeric($s) && is_finite((float)$s)) {
                            $value = (float)$s;
                        } else {
                            $err = "$label must be a number.";
                        }
                        break;
                    case 'min':
                        if (is_numeric($value) && $value < (float)$arg) {
                            $err = "$label must be at least $arg.";
                        }
                        break;
                    case 'maxval':
                        if (is_numeric($value) && $value > (float)$arg) {
                            $err = "$label must be at most $arg.";
                        }
                        break;
                    case 'rate':
                        if (!is_numeric($value) || (float)$value < 0 || (float)$value > 1) {
                            $err = "$label must be a fraction between 0 and 1.";
                        } else {
                            $value = (float)$value;
                        }
                        break;
                    case 'pct':
                        $s = is_string($value) ? rtrim(str_replace(',', '', $value), '%') : $value;
                        if (!is_numeric($s) || (float)$s < 0 || (float)$s > 100) {
                            $err = "$label must be a percentage between 0 and 100.";
                        } else {
                            $value = round((float)$s / 100, 6);
                        }
                        break;
                    case 'email':
                        if (!filter_var($value, FILTER_VALIDATE_EMAIL)) {
                            $err = "$label must be a valid email address.";
                        } else {
                            $value = strtolower((string)$value);
                        }
                        break;
                    case 'url':
                        if (!filter_var($value, FILTER_VALIDATE_URL) || !preg_match('#^https?://#i', (string)$value)) {
                            $err = "$label must be a valid http(s) URL.";
                        }
                        break;
                    case 'date':
                        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', (string)$value);
                        if (!$d || $d->format('Y-m-d') !== $value) {
                            $err = "$label must be a valid date (YYYY-MM-DD).";
                        }
                        break;
                    case 'in':
                        $allowed = explode(',', (string)$arg);
                        if (!in_array((string)$value, $allowed, true)) {
                            $err = "$label has an invalid value.";
                        }
                        break;
                    case 'after_or_equal':
                        $other = $input[$arg] ?? null;
                        if (is_string($other) && $other !== '' && is_string($value) && $value < $other) {
                            $otherLabel = $labels[$arg] ?? str_replace('_', ' ', (string)$arg);
                            $err = "$label cannot be before $otherLabel.";
                        }
                        break;
                    case 'weekdays':
                        $arr = is_array($value) ? $value : explode(',', (string)$value);
                        $clean = [];
                        foreach ($arr as $d) {
                            if (is_numeric($d) && (int)$d >= 1 && (int)$d <= 7) {
                                $clean[] = (int)$d;
                            } else {
                                $err = "$label must be weekdays 1–7.";
                            }
                        }
                        $clean = array_values(array_unique($clean));
                        sort($clean);
                        $value = $clean;
                        break;
                    case 'array':
                        if (!is_array($value)) {
                            $err = "$label must be a list.";
                        }
                        break;
                }
                if ($err !== null) {
                    $errors[$field] = $err;
                    break;
                }
            }
            $data[$field] = $value;
        }
        return [$data, $errors];
    }

    /** Validates and throws ValidationException on failure. */
    public static function validate(array $input, array $rules, array $labels = []): array
    {
        [$data, $errors] = self::make($input, $rules, $labels);
        if ($errors) {
            throw new ValidationException($errors);
        }
        return $data;
    }
}
