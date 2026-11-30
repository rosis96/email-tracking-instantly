<?php
use App\Controllers\PlannerController;
use App\Services\ForecastService;

$S = ForecastService::SCENARIOS;
$editable = $selected && ForecastService::isEditable($selected);
$ctype = $selected['commitment_type'] ?? 'booked';
$inVal = static function (array $row, string $field, string $kind) {
    $v = $row[$field] ?? null;
    if ($v === null || $v === '') {
        return '';
    }
    if ($kind === 'pct') {
        return rtrim(rtrim(number_format((float)$v * 100, 2, '.', ''), '0'), '.');
    }
    if ($kind === 'dec') {
        return rtrim(rtrim(number_format((float)$v, 2, '.', ''), '0'), '.');
    }
    return (string)(int)$v;
};
$outFmt = static function ($v, string $kind): string {
    if ($v === null) {
        return 'N/A';
    }
    return match ($kind) {
        'meet' => fmt_meetings($v) . ' (' . number_format((float)$v, 1) . ')',
        'dec' => number_format((float)$v, 1),
        default => fmt_num($v),
    };
};
$versionLabel = static fn(array $v) => 'v' . $v['version'] . ' · ' . humanize($v['status']) . ((int)$v['is_original'] ? ' · Original' : '');
?>
<div class="page-head">
  <div>
    <div class="row"><?= status_pill($c['status']) ?><?= $c['type'] === 'backup' ? pill('Backup', 'purple', 'life-buoy') : '' ?>
      <span class="muted small"><?= e(fmt_date($c['planned_launch_date'])) ?> → <?= e(fmt_date($c['planned_end_date'])) ?> · commitment type <strong><?= e($ctype) ?></strong></span></div>
    <?php if ($selected): ?><div class="mt-8"><?= last_updated('campaign_forecast', (int)$selected['id']) ?></div><?php endif; ?>
  </div>
  <?php if ($versions): ?>
  <form method="get" class="row">
    <label for="version-switch" class="sr-only">Forecast version</label>
    <select id="version-switch" name="version" data-autosubmit style="width:auto">
      <?php foreach ($versions as $v): ?><option value="<?= (int)$v['version'] ?>" <?= (int)$v['version'] === (int)$selected['version'] ? 'selected' : '' ?>><?= e($versionLabel($v)) ?></option><?php endforeach; ?>
    </select>
    <?php if (!$draftAfter && !$editable): ?><button type="button" class="btn" data-post="/planner/<?= (int)$c['id'] ?>/new-version" data-confirm="Create a new draft version copied from the latest version?" data-confirm-reason="1" data-confirm-reason-label="Why is the plan changing?"><?= icon('plus') ?>New version</button><?php endif; ?>
  </form>
  <?php endif; ?>
</div>

<?php if (!$selected): ?>
  <div class="card"><?= component('empty_state', ['icon' => 'calculator', 'title' => 'No forecast yet',
      'text' => 'Create a forecast to plan conservative, realistic and optimistic scenarios. Inputs start from the planning defaults in Settings and the campaign\'s sending days.',
      'action' => '<button class="btn primary" data-post="/planner/' . (int)$c['id'] . '/new-version">' . icon('plus') . 'Create forecast</button>']) ?></div>
<?php else: ?>

<?php if (!$editable): ?>
  <div class="banner amber"><?= icon('lock') ?><div>Version <?= (int)$selected['version'] ?> is <strong><?= e($selected['status']) ?></strong> and frozen<?= $selected['approved_by_name'] ? ' (approved by ' . e($selected['approved_by_name']) . ', ' . e(fmt_dt($selected['approved_at'])) . ')' : '' ?>.
    <?= $draftAfter ? 'Draft version ' . (int)$draftAfter['version'] . ' already exists — <a href="' . e(url('/planner/' . $c['id'], ['version' => $draftAfter['version']])) . '">open it</a>. Saving here also writes to that draft.' : 'Saving changes creates version ' . ((int)$versions[0]['version'] + 1) . ' as a draft.' ?></div></div>
<?php elseif ($selected['status'] === 'submitted'): ?>
  <div class="banner blue"><?= icon('clock') ?><div>Submitted for approval<?= $selected['submitted_at'] ? ' ' . e(rel_time($selected['submitted_at'])) : '' ?>. It becomes the baseline only after an administrator approves it.</div></div>
<?php endif; ?>
<?php if ($hasAllocations): ?>
  <div class="banner blue"><?= icon('server') ?><div>This campaign has sending allocations, so theoretical capacity is the sum of allocated daily slots over its sending days (planned accounts × emails is ignored). The live preview uses accounts × emails; the saved result uses allocations.</div></div>
<?php endif; ?>

<form method="post" action="<?= e(url('/planner/' . $c['id'] . '/save')) ?>" id="forecast-form" data-ajax data-commitment-type="<?= e($ctype) ?>">
  <?= csrf_field() ?>
  <input type="hidden" name="forecast_id" value="<?= (int)$selected['id'] ?>">
  <div class="grid">
    <div class="col-6 card">
      <div class="card-head"><h2>Inputs</h2><div class="row"><?= placeholder_note() ?><button type="button" class="btn sm" data-copy-volume title="Copy the realistic volume inputs to the other scenarios"><?= icon('layers') ?>Copy realistic volume</button></div></div>
      <div class="card-body tight">
        <div class="table-wrap"><table class="table planner-inputs">
          <thead><tr><th class="first">Input</th><?php foreach ($S as $sc): ?><th class="num"><?= e(ucfirst($sc)) ?></th><?php endforeach; ?></tr></thead>
          <?php foreach (PlannerController::FIELD_LABELS as $group => $fields): ?>
            <tbody>
              <tr class="group-row"><td colspan="4"><?= e(['volume' => 'Volume and capacity', 'rates' => 'Funnel rates (%)', 'other' => 'Target and delays'][$group]) ?></td></tr>
              <?php foreach ($fields as $f => [$label, $kind]): ?>
                <tr>
                  <td class="first"><?= e($label) ?><?= $kind === 'pct' ? ' <span class="muted">%</span>' : '' ?></td>
                  <?php foreach ($S as $sc): ?>
                    <td><input type="number" name="s[<?= e($sc) ?>][<?= e($f) ?>]" data-sc="<?= e($sc) ?>" data-f="<?= e($f) ?>" data-group="<?= e($group) ?>"
                      value="<?= e($inVal($scenarios[$sc] ?? [], $f, $kind)) ?>" step="<?= $kind === 'int' ? '1' : 'any' ?>" min="0" <?= $kind === 'pct' ? 'max="100"' : '' ?>
                      aria-label="<?= e(ucfirst($sc) . ' — ' . $label) ?>"></td>
                  <?php endforeach; ?>
                </tr>
              <?php endforeach; ?>
            </tbody>
          <?php endforeach; ?>
        </table></div>
      </div>
    </div>

    <div class="col-6">
      <div class="card">
        <div class="card-head"><h2>Scenario results</h2><span class="muted small" data-preview-state>Saved values</span></div>
        <div class="card-body tight">
          <div class="table-wrap"><table class="table planner-outputs">
            <thead><tr><th class="first">Output</th><?php foreach ($S as $sc): ?><th class="num"><?= e(ucfirst($sc)) ?><?= $selected['baseline_scenario'] === $sc ? ' <span class="pill blue">Baseline</span>' : '' ?></th><?php endforeach; ?></tr></thead>
            <tbody>
              <?php foreach (PlannerController::OUTPUT_LABELS as $f => [$label, $kind, $formula]): ?>
                <tr class="<?= $f === 'eligible_meetings' ? 'emph' : '' ?>">
                  <td class="first"><?= tip($label, $formula) ?></td>
                  <?php foreach ($S as $sc): ?><td class="num" data-out="<?= e($sc . '.' . $f) ?>" data-kind="<?= e($kind) ?>"><?= e($outFmt($scenarios[$sc][$f] ?? null, $kind)) ?></td><?php endforeach; ?>
                </tr>
              <?php endforeach; ?>
              <tr><td class="first">Capacity check</td>
                <?php foreach ($S as $sc): ?><td class="num" data-cap="<?= e($sc) ?>"><?= !empty($scenarios[$sc]['capacity_limited']) ? pill('Capacity-limited', 'amber') : pill('Enough capacity', 'green') ?></td><?php endforeach; ?>
              </tr>
            </tbody>
          </table></div>
          <div class="banner amber" data-cap-warning style="margin:12px" <?= array_filter(array_column($scenarios, 'capacity_limited')) ? '' : 'hidden' ?>><?= icon('triangle-alert') ?><div>At least one scenario is <strong>capacity-limited</strong>: effective sending capacity is below the email demand, so not every planned lead can be contacted. Add accounts or sending days, or lower the planned leads.</div></div>
          <p class="muted small" style="padding:0 16px 12px">Meetings show as ≈ whole number with one decimal in brackets. Estimates, not guarantees. The server recalculates everything on save.</p>
        </div>
      </div>

      <div class="card mt-16">
        <div class="card-head"><h2>Save</h2></div>
        <div class="card-body">
          <div class="form-grid">
            <?= field('select', 'baseline_scenario', 'Baseline scenario', $selected['baseline_scenario'], ['options' => array_combine($S, array_map('ucfirst', $S)), 'attrs' => $canApprove ? '' : 'disabled', 'hint' => $canApprove ? 'Realistic unless an administrator picks another.' : 'Only an administrator can change the baseline.']) ?>
            <?= field('text', 'change_reason', 'Change reason', '', ['hint' => !$editable ? 'Recommended: explain why the plan is changing.' : 'Optional.']) ?>
          </div>
          <div class="row mt-8">
            <button class="btn primary" type="submit"><?= icon('check') ?><?= $editable ? 'Save forecast' : 'Save as new version' ?></button>
            <?php if ($selected['status'] === 'draft'): ?>
              <button type="button" class="btn" data-post="/planner/<?= (int)$c['id'] ?>/submit" data-body='<?= e(json_encode(['forecast_id' => (int)$selected['id']])) ?>' data-confirm="Submit version <?= (int)$selected['version'] ?> for approval? Save any unsaved changes first."><?= icon('send') ?>Submit for approval</button>
            <?php endif; ?>
            <?php if ($canApprove && in_array($selected['status'], ['draft', 'submitted'], true)): ?>
              <button type="button" class="btn" data-post="/planner/<?= (int)$c['id'] ?>/approve" data-body='<?= e(json_encode(['forecast_id' => (int)$selected['id']])) ?>' data-confirm="Approve and freeze version <?= (int)$selected['version'] ?>? Its inputs, outputs and milestones are snapshotted. Save any unsaved changes first."><?= icon('circle-check') ?>Approve</button>
            <?php endif; ?>
          </div>
          <?php if (!$approvalRequired): ?><p class="muted small mt-8">Approval is not required in Settings: submitting approves automatically.</p><?php endif; ?>
        </div>
      </div>
    </div>
  </div>

  <div class="card mt-16">
    <div class="card-head"><h2>Weekly milestones</h2>
      <label class="check"><input type="hidden" name="regenerate" value="0"><input type="checkbox" name="regenerate" value="1" checked data-regenerate> Regenerate from the baseline scenario on save</label>
    </div>
    <div class="card-body tight">
      <?php if (!$milestones): ?>
        <div class="empty"><?= icon('calendar') ?><h3>No milestones</h3><p>Milestones are generated from the baseline scenario across the campaign's sending weeks once it has launch and end dates.</p></div>
      <?php else: ?>
      <p class="muted small" style="padding:12px 16px 0">Milestones override linear and lag expectations for the metrics they cover. Editing a value switches off regeneration so your numbers are kept.</p>
      <div class="table-wrap"><table class="table milestone-table">
        <thead><tr><th class="first">Week</th><th>Starts</th><th class="num">Emails</th><th class="num">Replies</th><th class="num">Positive</th><th class="num">Meetings</th></tr></thead>
        <tbody>
        <?php $tot = ['expected_emails' => 0, 'expected_replies' => 0, 'expected_positive' => 0, 'expected_meetings' => 0];
        foreach ($milestones as $i => $m): ?>
          <tr>
            <td class="first">Week <?= (int)$m['week_number'] ?></td>
            <td><?= e(fmt_date($m['week_start'])) ?><input type="hidden" name="ms[<?= $i ?>][week_start]" value="<?= e($m['week_start']) ?>"></td>
            <?php foreach (array_keys($tot) as $k): $tot[$k] += (float)$m[$k]; ?>
              <td><input type="number" step="any" min="0" name="ms[<?= $i ?>][<?= $k ?>]" value="<?= e(rtrim(rtrim(number_format((float)$m[$k], 2, '.', ''), '0'), '.') ?: '0') ?>" data-milestone aria-label="Week <?= (int)$m['week_number'] ?> <?= e(str_replace('expected_', '', $k)) ?>"></td>
            <?php endforeach; ?>
          </tr>
        <?php endforeach; ?>
        </tbody>
        <tfoot><tr><td class="first">Total</td><td></td>
          <td class="num"><?= e(fmt_num($tot['expected_emails'])) ?></td><td class="num"><?= e(number_format($tot['expected_replies'], 1)) ?></td>
          <td class="num"><?= e(number_format($tot['expected_positive'], 1)) ?></td><td class="num"><?= e(fmt_meetings($tot['expected_meetings'])) ?></td></tr></tfoot>
      </table></div>
      <?php endif; ?>
    </div>
  </div>
</form>

<?php
$orig = $plans['original'] ? ForecastService::baselineRow($plans['original']) : null;
$latest = $plans['latest_approved'] ? ForecastService::baselineRow($plans['latest_approved']) : null;
?>
<div class="card mt-16">
  <div class="card-head"><h2>Original vs. latest approved</h2><span class="muted small">Expected-by-today uses the original; the revision is shown alongside</span></div>
  <div class="card-body tight">
    <?php if (!$orig && !$latest): ?>
      <div class="empty"><?= icon('circle-dashed') ?><h3>Nothing approved yet</h3><p>Once an administrator approves a version it is frozen here as the original baseline.</p></div>
    <?php else: ?>
    <div class="table-wrap"><table class="table">
      <thead><tr><th class="first">Baseline output</th>
        <th class="num">Original<?= $orig ? ' (v' . (int)$orig['version'] . ', ' . e($orig['scenario']) . ')' : '' ?></th>
        <th class="num">Latest approved<?= $latest ? ' (v' . (int)$latest['version'] . ', ' . e($latest['scenario']) . ')' : '' ?></th>
        <th class="num">Change</th></tr></thead>
      <tbody>
      <?php foreach (['planned_unique_leads' => ['Planned unique leads', 'num'], 'emails_sent' => ['Emails sent', 'num'], 'reachable_leads' => ['Reachable leads', 'num'], 'replies' => ['Replies', 'dec'], 'positive_replies' => ['Positive replies', 'dec'], 'meetings_booked' => ['Meetings booked', 'meet'], 'eligible_meetings' => ['Eligible meetings', 'meet'], 'meeting_target' => ['Meeting target', 'dec']] as $k => [$label, $kind]):
          $a = $orig[$k] ?? null; $b = $latest[$k] ?? null; ?>
        <tr><td class="first"><?= e($label) ?></td><td class="num"><?= e($outFmt($a, $kind)) ?></td><td class="num"><?= e($outFmt($b, $kind)) ?></td>
          <td class="num"><?= ($a !== null && $b !== null) ? e(fmt_signed((float)$b - (float)$a, $kind === 'num' ? 0 : 1)) : '—' ?></td></tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
    <?php endif; ?>
  </div>
</div>

<div class="card mt-16">
  <div class="card-head"><h2>Version history</h2></div>
  <div class="card-body tight"><div class="table-wrap"><table class="table">
    <thead><tr><th class="first">Version</th><th>Status</th><th>Baseline</th><th>Created</th><th>Approved</th><th>Change reason</th></tr></thead>
    <tbody>
    <?php foreach ($versions as $v): ?>
      <tr>
        <td class="first"><a href="<?= e(url('/planner/' . $c['id'], ['version' => $v['version']])) ?>">v<?= (int)$v['version'] ?></a><?= (int)$v['is_original'] ? ' ' . pill('Original', 'green') : '' ?></td>
        <td><?= status_pill($v['status']) ?></td>
        <td><?= e(ucfirst($v['baseline_scenario'])) ?></td>
        <td class="nowrap"><?= e(fmt_dt($v['created_at'])) ?><?= $v['created_by_name'] ? ' · ' . e($v['created_by_name']) : '' ?></td>
        <td class="nowrap"><?= $v['approved_at'] ? e(fmt_dt($v['approved_at'])) . ' · ' . e($v['approved_by_name'] ?? '') : '—' ?></td>
        <td><?= e($v['change_reason'] ?? '—') ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div></div>
</div>
<?php endif; ?>
