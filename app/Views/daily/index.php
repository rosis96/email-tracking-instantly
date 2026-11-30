<?php
use App\Services\MetricsService;

$labels = MetricsService::LABELS;
$isSnap = $mode === 'snapshot';
$baseQuery = array_filter(['workspace' => $request->query['workspace'] ?? null, 'paused' => $includePaused ? '1' : null]);
?>
<div class="page-head">
  <div class="desc">
    <?php if ($isSnap): ?>
      <strong>Snapshot mode.</strong> Enter the cumulative totals shown in Instantly for <?= e(fmt_date($date)) ?>. The app works out each day's new activity (previous total → new total → delta) and shows it for review before saving. Re-entering the same totals adds 0.
    <?php else: ?>
      Enter <strong>yesterday's new activity</strong> per campaign. Leave a cell blank when it was not reported — blank is not zero. Type <code>0</code> for a real zero. Tab and Enter move between cells.
    <?php endif; ?>
  </div>
</div>

<form class="card mb-16" method="get" action="<?= e(url('/daily')) ?>" id="daily-filters">
  <div class="table-toolbar" style="border-bottom:0">
    <?php if (!empty($request->query['workspace'])): ?><input type="hidden" name="workspace" value="<?= e($request->query['workspace']) ?>"><?php endif; ?>
    <label class="sr-only" for="daily-date">Reporting date</label>
    <input type="date" id="daily-date" name="date" value="<?= e($date) ?>" max="<?= e($today) ?>" style="width:auto" data-autosubmit>
    <div class="tabs" style="margin:0;border:0" role="group" aria-label="Entry mode">
      <a href="<?= e(url('/daily', $baseQuery + ['date' => $date])) ?>" class="<?= $isSnap ? '' : 'active' ?>">New activity per day</a>
      <a href="<?= e(url('/daily', $baseQuery + ['date' => $date, 'mode' => 'snapshot'])) ?>" class="<?= $isSnap ? 'active' : '' ?>">Snapshot (cumulative)</a>
    </div>
    <?php if ($isSnap): ?><input type="hidden" name="mode" value="snapshot"><?php endif; ?>
    <label class="check"><input type="checkbox" name="paused" value="1" <?= $includePaused ? 'checked' : '' ?> data-autosubmit> Include paused campaigns</label>
    <span class="grow"></span>
    <span class="muted small" data-dirty-count>No unsaved changes</span>
    <button type="button" class="btn primary" data-daily-save><?= icon('check') ?><?= $isSnap ? 'Review deltas' : 'Save all' ?></button>
  </div>
</form>

<?php if (!$campaigns): ?>
  <div class="card"><?= component('empty_state', ['icon' => 'table', 'title' => 'No active campaigns to update',
      'text' => 'Daily updates are entered for active campaigns in your workspaces. Launch a campaign (and confirm the launch date) to see it here.',
      'action' => '<a class="btn" href="' . e(url('/campaigns')) . '">' . icon('send') . 'All campaigns</a>']) ?></div>
<?php else: ?>
<div class="card">
  <div class="table-wrap">
    <table class="table grid-table" id="daily-grid" data-date="<?= e($date) ?>" data-mode="<?= e($mode) ?>">
      <thead>
        <tr>
          <th class="first" rowspan="2">Campaign</th>
          <?php foreach ($groups as $gk => [$glabel, $fields]): ?>
            <th class="group" colspan="<?= count($fields) ?>" data-group-head="<?= e($gk) ?>">
              <button type="button" class="btn ghost sm" data-collapse="<?= e($gk) ?>" aria-expanded="true"><?= icon('chevron-down') ?><?= e($glabel) ?></button>
            </th>
          <?php endforeach; ?>
          <th rowspan="2">Prep &amp; notes</th>
          <th rowspan="2" style="min-width:200px">Correction reason</th>
        </tr>
        <tr>
          <?php foreach ($groups as $gk => [$glabel, $fields]): foreach ($fields as $fi => $f): ?>
            <th class="num" data-group="<?= e($gk) ?>"<?= $fi === 0 ? ' data-gfirst="1"' : '' ?>><?= e($labels[$f] ?? $f) ?></th>
          <?php endforeach; endforeach; ?>
        </tr>
      </thead>
      <tbody>
      <?php foreach ($campaigns as $c):
          $cid = (int)$c['id'];
          $ex = $existing[$cid] ?? null;
          $st = $stats[$cid] ?? null;
          $base = $baseline[$cid] ?? [];
      ?>
        <tr data-cid="<?= $cid ?>" data-existing="<?= $ex ? '1' : '0' ?>">
          <td class="first" style="min-width:220px">
            <a href="<?= e(url('/campaigns/' . $cid)) ?>"><?= e($c['name']) ?></a>
            <div class="muted small"><?= e($c['workspace_name']) ?><?= $c['status'] !== 'active' ? ' · ' . e(humanize($c['status'])) : '' ?></div>
            <div class="small" data-row-status>
              <?php if ($ex): ?><?= pill('Recorded', 'blue', 'circle-check', 'Saved by ' . ($ex['submitted_name'] ?? 'unknown') . ' (' . $ex['entry_mode'] . ' mode). Changes need a correction reason.') ?><?php endif; ?>
              <?php if (!$c['is_sending_day']): ?><?= pill('Not a sending day', 'gray', 'pause') ?><?php endif; ?>
            </div>
            <div class="muted small"><?= e(MetricsService::reportedText((int)($st['n'] ?? 0), (int)$c['eligible_days'])) ?><?= $st ? ' · last ' . e(fmt_date($st['last_date'])) : '' ?></div>
          </td>
          <?php foreach ($groups as $gk => [$glabel, $fields]): foreach ($fields as $fi => $f):
              $val = $isSnap ? '' : ($ex[$f] ?? null);
              $prev = $isSnap && isset($base[$f]) && $base[$f] !== null ? (int)$base[$f] : null;
              $ph = $isSnap ? ($prev !== null ? 'was ' . number_format($prev) : 'total') : 'not reported';
          ?>
            <td data-group="<?= e($gk) ?>"<?= $fi === 0 ? ' data-gfirst="1"' : '' ?>>
              <input type="text" inputmode="numeric" autocomplete="off" class="<?= $val === null || $val === '' ? 'blank' : '' ?>"
                name="v[<?= $cid ?>][<?= e($f) ?>]" data-field="<?= e($f) ?>" data-orig="<?= e($val === null ? '' : (string)$val) ?>"
                value="<?= e($val === null ? '' : (string)$val) ?>" placeholder="<?= e($ph) ?>"
                aria-label="<?= e($c['name'] . ' — ' . ($labels[$f] ?? $f)) ?>">
            </td>
          <?php endforeach; endforeach; ?>
          <td class="nowrap">
            <?php if (!$isSnap): ?><a class="btn sm" href="<?= e(url('/daily/row/' . $cid, ['date' => $date])) ?>" data-panel data-panel-title="<?= e($c['name']) ?> — prep &amp; notes"><?= icon('clipboard-list') ?>Open</a><?php else: ?><span class="muted small">Daily mode only</span><?php endif; ?>
          </td>
          <td>
            <input type="text" data-reason placeholder="<?= $isSnap ? 'Needed if a total went down' : ($ex ? 'Required to change this record' : 'Not needed for new records') ?>" aria-label="Correction reason for <?= e($c['name']) ?>" <?= (!$ex && !$isSnap) ? 'disabled' : '' ?>>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <div class="pagination"><div><?= count($campaigns) ?> campaign(s) · <?= e(fmt_date($date)) ?><?= count($campaigns) >= 500 ? ' · showing the first 500; choose a workspace to narrow' : '' ?></div><div class="muted">Blank = not reported · dashed cells are empty</div></div>
</div>

<?php if ($isSnap): ?>
<div class="card mt-16" id="snapshot-review" hidden>
  <div class="card-head"><h2>Review deltas before saving</h2><div class="row"><button type="button" class="btn" data-snapshot-cancel>Back to editing</button><button type="button" class="btn primary" data-snapshot-confirm><?= icon('check') ?>Confirm and save</button></div></div>
  <div class="card-body" data-snapshot-body></div>
</div>
<?php endif; ?>
<?php endif; ?>
