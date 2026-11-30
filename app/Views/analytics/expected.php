<?php $q = $request->query; ?>
<div class="page-head">
  <div class="desc">Compare what the original approved forecast expected by today with what actually happened, then see where the campaign is heading. Pick a workspace in the header to narrow the campaign list.</div>
</div>
<div class="card mb-16">
  <form class="table-toolbar" method="get">
    <?php foreach (['workspace', 'range', 'from', 'to'] as $k): if (!empty($q[$k])): ?><input type="hidden" name="<?= $k ?>" value="<?= e($q[$k]) ?>"><?php endif; endforeach; ?>
    <label for="campaign-pick" class="sr-only">Campaign</label>
    <select id="campaign-pick" name="campaign" data-autosubmit style="max-width:480px">
      <option value="">Choose a campaign…</option>
      <?php foreach ($options as $id => $name): ?><option value="<?= (int)$id ?>" <?= (int)$cid === (int)$id ? 'selected' : '' ?>><?= e($name) ?></option><?php endforeach; ?>
    </select>
    <noscript><button class="btn sm" type="submit">Show</button></noscript>
  </form>
</div>

<?php if (!$options): ?>
  <div class="card"><?= component('empty_state', ['icon' => 'gauge', 'title' => 'No campaigns yet', 'text' => 'Create a campaign and approve its forecast; this page then compares expected-by-today with actual daily data.']) ?></div>
<?php elseif (!$analysis): ?>
  <div class="card"><?= component('empty_state', ['icon' => 'gauge', 'title' => 'Choose a campaign', 'text' => 'Select a campaign above to see the full Expected vs. Actual table and its projections.']) ?></div>
<?php else:
  $a = $analysis; $c = $campaign; $s = $a['schedule']; ?>
  <div class="card mb-16"><div class="card-body">
    <div class="row between">
      <div>
        <h2><a href="<?= e(url('/campaigns/' . $c['id'])) ?>"><?= e($c['name']) ?></a> <span class="muted small">· <?= e($c['workspace_name']) ?></span></h2>
        <div class="row mt-8"><?= status_pill($c['status']) ?> <?= health_pill($a['health'], $a['worst_reason']) ?> <?= $c['type'] === 'backup' ? pill('Backup', 'purple') : '' ?></div>
      </div>
      <dl class="dl">
        <dt>Schedule</dt><dd><?= e(fmt_date($s['launch_date'])) ?> → <?= e(fmt_date($s['end_date'])) ?> · <?= e($s['label']) ?></dd>
        <dt>Sending days</dt><dd><?= (int)$s['completed_days'] ?> of <?= (int)$s['total_days'] ?> completed (<?= e(fmt_pct($s['pct_complete'], 0)) ?>)</dd>
        <dt>Daily data</dt><dd><?= e(\App\Services\MetricsService::reportedText((int)$a['rows'], max((int)$s['completed_days'], (int)$a['rows']))) ?><?= $a['last_data_date'] ? ' · last ' . e(fmt_date($a['last_data_date'])) : '' ?></dd>
        <dt>Mode</dt><dd><?= e(ucfirst($a['mode'])) ?></dd>
      </dl>
    </div>
    <?php if ($s['total_days'] > 0): ?><div class="mt-8"><?= progress_bar($s['pct_complete'], null, '', false, 'Schedule progress') ?></div><?php endif; ?>
  </div></div>

  <div class="card mb-16">
    <div class="card-head"><h2>Expected vs. Actual</h2><span class="muted small"><?= $a['plans']['revised'] ? 'Original and revised forecasts shown' : 'Original forecast' ?></span></div>
    <div class="card-body tight"><?= component('expected_table', ['analysis' => $a]) ?></div>
  </div>
  <h2 class="mb-8">Projections</h2>
  <?= component('projection_cards', ['analysis' => $a]) ?>
  <p class="muted small mt-16">Cohort view (replies attributed to the day the lead was first contacted) is not available: daily updates record totals per day, not per contact cohort, so any cohort split would be invented.</p>
<?php endif; ?>
