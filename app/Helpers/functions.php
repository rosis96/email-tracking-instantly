<?php
declare(strict_types=1);

use App\Core\Config;
use App\Core\Csrf;
use App\Core\View;
use App\Helpers\Dates;
use App\Services\PermissionService;
use App\Services\SettingsService;

/** Path prefix of the app (e.g. "/revcadence-campaign-os" or ""). Derived at runtime, never hard-coded. */
function base_path_prefix(): string
{
    static $base = null;
    if ($base !== null) {
        return $base;
    }
    $configured = Config::get('app.base_url');
    if (is_string($configured) && $configured !== '') {
        $p = parse_url($configured, PHP_URL_PATH) ?: '';
        return $base = rtrim($p, '/');
    }
    if (defined('RC_BASE_PREFIX')) {
        return $base = (string)RC_BASE_PREFIX;
    }
    $script = str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? ''));
    $dir = rtrim(str_replace('\\', '/', dirname($script)), '/.');
    return $base = ($dir === '/' ? '' : $dir);
}

function is_https(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['SERVER_PORT'] ?? null) == 443)
        || strtolower($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
}

function url(string $path = '/', array $query = []): string
{
    $path = '/' . ltrim($path, '/');
    $u = base_path_prefix() . ($path === '/' ? '/' : $path);
    $query = array_filter($query, static fn($v) => $v !== null && $v !== '');
    return $u . ($query ? '?' . http_build_query($query) : '');
}

function asset(string $path): string
{
    $file = BASE_PATH . '/public/' . ltrim($path, '/');
    $v = is_file($file) ? (string)filemtime($file) : '1';
    return base_path_prefix() . '/public/' . ltrim($path, '/') . '?v=' . $v;
}

function e(mixed $value): string
{
    if ($value === null) {
        return '';
    }
    if (is_bool($value)) {
        $value = $value ? '1' : '0';
    }
    if (is_float($value) && !is_finite($value)) {
        return 'N/A';
    }
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** JSON safe to embed in HTML <script> blocks and attributes. */
function json_attr(mixed $data): string
{
    return htmlspecialchars((string)json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_PARTIAL_OUTPUT_ON_ERROR), ENT_QUOTES, 'UTF-8');
}

function icon(string $name, string $class = ''): string
{
    $href = base_path_prefix() . '/public/vendor/lucide/sprite.svg#' . rawurlencode($name);
    return '<svg class="icon ' . e($class) . '" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><use href="' . e($href) . '"></use></svg>';
}

function csrf_token(): string
{
    return Csrf::token();
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(Csrf::token()) . '">';
}

function method_field(string $method): string
{
    return '<input type="hidden" name="_method" value="' . e(strtoupper($method)) . '">';
}

function app_timezone(): string
{
    try {
        return (string)(SettingsService::get('general.timezone') ?: 'Asia/Kathmandu');
    } catch (\Throwable) {
        return 'Asia/Kathmandu';
    }
}

function today(?string $tz = null): string
{
    return Dates::today($tz);
}

/** Whole numbers with thousands separators; null → "Not reported" (or a custom placeholder). */
function fmt_num(int|float|string|null $n, int $decimals = 0, string $null = 'Not reported'): string
{
    if ($n === null || $n === '' || !is_numeric($n) || !is_finite((float)$n)) {
        return $null;
    }
    return number_format((float)$n, $decimals);
}

/** Fraction → percentage with 1 decimal; null → N/A. */
function fmt_pct(int|float|string|null $fraction, int $decimals = 1): string
{
    if ($fraction === null || $fraction === '' || !is_numeric($fraction) || !is_finite((float)$fraction)) {
        return 'N/A';
    }
    return number_format((float)$fraction * 100, $decimals) . '%';
}

/** Percentage-point difference of two fractions, e.g. "−0.8 pp". */
function fmt_pp(?float $actual, ?float $expected): string
{
    if ($actual === null || $expected === null) {
        return 'N/A';
    }
    $d = ($actual - $expected) * 100;
    return ($d > 0 ? '+' : ($d < 0 ? '−' : '')) . number_format(abs($d), 1) . ' pp';
}

/** Signed number for variances. */
function fmt_signed(int|float|null $n, int $decimals = 0): string
{
    if ($n === null || !is_finite((float)$n)) {
        return 'N/A';
    }
    $s = number_format(abs((float)$n), $decimals);
    return ($n > 0 ? '+' : ($n < 0 ? '−' : '')) . $s;
}

/** Forecast meetings: one decimal, with "≈" prefix on whole-number display. */
function fmt_meetings(int|float|string|null $n, bool $whole = true): string
{
    if ($n === null || $n === '' || !is_numeric($n) || !is_finite((float)$n)) {
        return 'N/A';
    }
    return $whole ? '≈' . number_format(round((float)$n)) : number_format((float)$n, 1);
}

function fmt_money(int|float|string|null $n): string
{
    return fmt_num($n, 2, 'N/A');
}

function date_format_setting(): string
{
    try {
        return (string)(SettingsService::get('general.date_format') ?: 'd M Y');
    } catch (\Throwable) {
        return 'd M Y';
    }
}

/** Business date (Y-m-d) → display format. */
function fmt_date(?string $date, string $empty = '—'): string
{
    if ($date === null || $date === '' || $date === '0000-00-00') {
        return $empty;
    }
    try {
        return (new DateTimeImmutable(substr($date, 0, 10)))->format(date_format_setting());
    } catch (\Throwable) {
        return e($date);
    }
}

/** UTC DATETIME → display in app timezone. */
function fmt_dt(?string $utc, string $empty = '—'): string
{
    if ($utc === null || $utc === '') {
        return $empty;
    }
    try {
        $d = new DateTimeImmutable($utc, new DateTimeZone('UTC'));
        return $d->setTimezone(new DateTimeZone(app_timezone()))->format(date_format_setting() . ' H:i');
    } catch (\Throwable) {
        return $utc;
    }
}

function rel_time(?string $utc): string
{
    if ($utc === null || $utc === '') {
        return 'never';
    }
    try {
        $then = new DateTimeImmutable($utc, new DateTimeZone('UTC'));
    } catch (\Throwable) {
        return $utc;
    }
    $diff = time() - $then->getTimestamp();
    if ($diff < 60) {
        return 'just now';
    }
    if ($diff < 3600) {
        return floor($diff / 60) . ' min ago';
    }
    if ($diff < 86400) {
        $h = (int)floor($diff / 3600);
        return $h . ' hour' . ($h === 1 ? '' : 's') . ' ago';
    }
    $d = (int)floor($diff / 86400);
    if ($d < 30) {
        return $d . ' day' . ($d === 1 ? '' : 's') . ' ago';
    }
    return fmt_dt($utc);
}

function current_user(): ?array
{
    return View::$shared['currentUser'] ?? null;
}

function can(string $ability, ?int $workspaceId = null): bool
{
    return PermissionService::can(current_user(), $ability, $workspaceId);
}

function old(string $key, mixed $default = ''): mixed
{
    $old = View::$shared['_old'] ?? [];
    return $old[$key] ?? $default;
}

function field_error(string $key): string
{
    $errors = View::$shared['_errors'] ?? [];
    return isset($errors[$key]) ? '<div class="field-error" role="alert">' . e($errors[$key]) . '</div>' : '';
}

function component(string $name, array $data = []): string
{
    return View::component($name, $data);
}

/** Current URL query merged with overrides (used for filters, sorting, pagination links). */
function query_with(array $overrides = [], ?string $path = null): string
{
    $req = View::$shared['request'] ?? null;
    $query = $req ? $req->query : $_GET;
    foreach ($overrides as $k => $v) {
        if ($v === null) {
            unset($query[$k]);
        } else {
            $query[$k] = $v;
        }
    }
    return url($path ?? ($req ? $req->path : '/'), $query);
}

function user_display(?string $name, mixed $isActive = 1): string
{
    if ($name === null || $name === '') {
        return '—';
    }
    return e($name) . ((int)$isActive === 1 ? '' : ' <span class="muted">(deactivated)</span>');
}

function humanize(?string $slug): string
{
    if ($slug === null || $slug === '') {
        return '—';
    }
    return ucfirst(str_replace('_', ' ', $slug));
}

/** Planning-default label required next to placeholders. */
function placeholder_note(): string
{
    return '<span class="placeholder-note" title="These defaults are planning placeholders. Replace them with client data as soon as you have it.">' . icon('info') . ' Planning placeholders, not industry benchmarks</span>';
}
