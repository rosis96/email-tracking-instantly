<?php
declare(strict_types=1);

/*
 * View helpers: pills, fields, sort links. Loaded by bootstrap after functions.php.
 */

/** Status pill: tinted background, coloured text, icon, always a text label. */
function pill(string $label, string $color = 'gray', ?string $iconName = null, string $title = ''): string
{
    $icons = ['green' => 'circle-check', 'amber' => 'circle-alert', 'red' => 'triangle-alert', 'blue' => 'circle-dot', 'gray' => 'circle-dashed', 'purple' => 'life-buoy'];
    $i = $iconName ?? ($icons[$color] ?? 'circle');
    return '<span class="pill ' . e($color) . '"' . ($title !== '' ? ' title="' . e($title) . '"' : '') . '>' . icon($i) . e($label) . '</span>';
}

function status_color(?string $status): string
{
    return match ($status) {
        'on_track', 'ready', 'ready_to_send', 'completed', 'resolved', 'approved', 'done', 'qualified', 'attended', 'pass', 'uploaded', 'warmup_completed' => 'green',
        'needs_attention', 'acknowledged', 'confirmation_required', 'submitted', 'warning', 'pending', 'rescheduled', 'under_review', 'qc' => 'amber',
        'at_risk', 'critical', 'overdue', 'disconnected', 'fail', 'no_show', 'unqualified', 'over_allocated' => 'red',
        'active', 'warming_up', 'warming', 'scheduled', 'in_progress', 'in_use', 'booked', 'open', 'sourcing', 'verifying', 'enriching', 'lead_sourcing',
        'verification', 'enrichment', 'copy_preparation', 'ready_to_launch', 'info', 'connecting', 'purchased' => 'blue',
        'activation_recommended', 'activated', 'backup' => 'purple',
        default => 'gray',
    };
}

function status_pill(?string $status, ?string $label = null): string
{
    return pill($label ?? humanize($status), status_color($status));
}

function health_pill(?string $key, ?string $reason = null): string
{
    $labels = App\Services\CampaignHealthService::LABELS;
    $meta = $labels[$key ?? 'insufficient_data'] ?? $labels['insufficient_data'];
    return pill($meta[0], $meta[1], $meta[2], (string)$reason);
}

function severity_pill(string $severity): string
{
    $color = ['critical' => 'red', 'warning' => 'amber', 'info' => 'blue'][$severity] ?? 'gray';
    $ic = ['critical' => 'octagon-alert', 'warning' => 'triangle-alert', 'info' => 'info'][$severity] ?? null;
    return pill(ucfirst($severity), $color, $ic);
}

/** Rate with formula tooltip. */
function rate_cell(?float $rate, string $formula = '', int $decimals = 1): string
{
    $text = fmt_pct($rate, $decimals);
    return $formula !== '' ? '<span class="tip" tabindex="0" data-tip="' . e($formula) . '">' . e($text) . '</span>' : e($text);
}

/** Text with a tooltip definition. */
function tip(string $text, string $definition): string
{
    return '<span class="tip" tabindex="0" data-tip="' . e($definition) . '">' . e($text) . '</span>';
}

/** "Last updated {relative} by {user}" line. */
function last_updated(string $recordType, int $recordId): string
{
    $c = App\Services\AuditLogService::lastChange($recordType, $recordId);
    if (!$c) {
        return '<span class="muted small">No recorded changes yet</span>';
    }
    return '<span class="muted small">Last updated ' . e(rel_time($c['created_at'])) . ' by ' . user_display($c['user_name'] ?? 'system', $c['is_active'] ?? 1) . '</span>';
}

/**
 * Generic form field renderer.
 * $opts: required, options (for select), placeholder, hint (HTML), attrs, class, list (options are a plain list)
 */
function field(string $type, string $name, string $label, mixed $value = null, array $opts = []): string
{
    static $n = 0;
    $n++;
    $id = 'f_' . preg_replace('/[^a-z0-9_]/i', '_', $name) . '_' . $n;
    $errors = App\Core\View::$shared['_errors'] ?? [];
    $old = App\Core\View::$shared['_old'] ?? [];
    if (array_key_exists($name, $old) && $type !== 'pct') {
        $value = $old[$name];
    }
    $err = $errors[$name] ?? null;
    $cls = $err ? 'has-error' : '';
    $req = !empty($opts['required']) ? ' required' : '';
    $attrs = $opts['attrs'] ?? '';
    $hint = isset($opts['hint']) ? '<div class="hint">' . $opts['hint'] . '</div>' : '';
    $errHtml = $err ? '<div class="field-error" role="alert">' . e($err) . '</div>' : '';
    $wrap = 'field' . (isset($opts['class']) ? ' ' . $opts['class'] : '');
    $star = !empty($opts['required']) ? ' <span aria-hidden="true">*</span>' : '';
    $lbl = '<label for="' . $id . '">' . e($label) . $star . '</label>';
    switch ($type) {
        case 'textarea':
            $input = '<textarea id="' . $id . '" name="' . e($name) . '" class="' . $cls . '"' . $req . ' ' . $attrs . '>' . e($value) . '</textarea>';
            break;
        case 'select':
            $input = '<select id="' . $id . '" name="' . e($name) . '" class="' . $cls . '"' . $req . ' ' . $attrs . '>';
            if (array_key_exists('placeholder', $opts)) {
                $input .= '<option value="">' . e($opts['placeholder']) . '</option>';
            }
            foreach ($opts['options'] ?? [] as $k => $v) {
                $k = !empty($opts['list']) ? $v : $k;
                $input .= '<option value="' . e($k) . '"' . ((string)$k === (string)$value ? ' selected' : '') . '>' . e($v) . '</option>';
            }
            $input .= '</select>';
            break;
        case 'checkbox':
            return '<div class="' . $wrap . '"><label class="check"><input type="hidden" name="' . e($name) . '" value="0"><input type="checkbox" name="' . e($name) . '" value="1"'
                . ((int)$value ? ' checked' : '') . ' ' . $attrs . '> ' . e($label) . '</label>' . $hint . $errHtml . '</div>';
        case 'weekdays':
            $sel = App\Helpers\Dates::parseWeekdays($value);
            $input = '<div class="weekdays" role="group" aria-label="' . e($label) . '">';
            foreach ([1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 7 => 'Sun'] as $d => $dn) {
                $input .= '<label><input type="checkbox" name="' . e($name) . '[]" value="' . $d . '"' . (in_array($d, $sel, true) ? ' checked' : '') . '> ' . $dn . '</label>';
            }
            $input .= '</div>';
            return '<div class="' . $wrap . '"><label>' . e($label) . '</label>' . $input . $hint . $errHtml . '</div>';
        case 'pct':
            if (array_key_exists($name, $old)) {
                $v = $old[$name];
            } else {
                $v = ($value === null || $value === '') ? '' : rtrim(rtrim(number_format((float)$value * 100, 2, '.', ''), '0'), '.');
            }
            $input = '<input type="number" step="0.01" min="0" max="100" id="' . $id . '" name="' . e($name) . '" value="' . e($v) . '" class="' . $cls . '"' . $req . ' ' . $attrs . '>';
            $lbl = '<label for="' . $id . '">' . e($label) . ' (%)' . $star . '</label>';
            break;
        default:
            $step = $type === 'number' ? ' step="any"' : '';
            $input = '<input type="' . e($type) . '"' . $step . ' id="' . $id . '" name="' . e($name) . '" value="' . e($value) . '" class="' . $cls . '"' . $req . ' ' . $attrs . '>';
    }
    return '<div class="' . $wrap . '">' . $lbl . $input . $hint . $errHtml . '</div>';
}

function enum_options(array $values): array
{
    $o = [];
    foreach ($values as $v) {
        $o[$v] = humanize($v);
    }
    return $o;
}

function sort_link(string $key, string $label, array $page): string
{
    $active = ($page['sort'] ?? '') === $key;
    $dir = $active && ($page['dir'] ?? 'asc') === 'asc' ? 'desc' : 'asc';
    $arrow = $active ? (($page['dir'] ?? 'asc') === 'asc' ? icon('arrow-up') : icon('arrow-down')) : '';
    $aria = $active ? ' aria-sort="' . (($page['dir'] ?? 'asc') === 'asc' ? 'ascending' : 'descending') . '"' : '';
    return '<a href="' . e(query_with(['sort' => $key, 'dir' => $dir, 'page' => null])) . '"' . $aria . '>' . e($label) . $arrow . '</a>';
}

/** Progress bar with optional expected-by-today marker (fractions 0–1). */
function progress_bar(?float $value, ?float $marker = null, string $color = '', bool $large = false, string $label = ''): string
{
    $v = $value === null ? 0 : max(0, min(1, $value));
    $html = '<div class="progress' . ($large ? ' lg' : '') . '" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="' . (int)round($v * 100) . '"'
        . ($label !== '' ? ' aria-label="' . e($label) . '"' : '') . '><div class="bar ' . e($color) . '" style="width:' . round($v * 100, 2) . '%"></div>';
    if ($marker !== null) {
        $m = max(0, min(1, $marker));
        $html .= '<span class="marker" style="left:calc(' . round($m * 100, 2) . '% - 1px)" title="Expected by today"></span>';
    }
    return $html . '</div>';
}
