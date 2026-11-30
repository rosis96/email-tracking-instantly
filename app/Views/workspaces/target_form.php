<form method="post" action="<?= e(url('/workspaces/' . $ws['id'] . '/targets')) ?>" data-ajax>
  <?= csrf_field() ?>
  <p class="muted">Each change creates a new commitment row. Earlier commitments are never overwritten and stay visible in Activity History.</p>
  <?php
  $opts = [];
  foreach ($periods as $p) { $opts[$p['id']] = $p['label'] . ' (' . fmt_date($p['period_start']) . ' – ' . fmt_date($p['period_end']) . ')'; }
  ?>
  <?= field('select', 'reporting_period_id', 'Reporting period', $selected, ['options' => $opts, 'required' => true]) ?>
  <?php if ($existing): ?>
    <div class="banner amber"><?= icon('info') ?><div>Current commitment for this period: <strong><?= e(fmt_num($existing['meeting_commitment'])) ?> <?= e($existing['commitment_type']) ?></strong>, set <?= e(rel_time($existing['created_at'])) ?> by <?= e($existing['set_by_name'] ?? 'unknown') ?>. A reason is required to change it.</div></div>
  <?php endif; ?>
  <div class="form-grid">
    <?= field('number', 'meeting_commitment', 'Meeting commitment', $existing['meeting_commitment'] ?? '', ['required' => true, 'attrs' => 'min="0" step="1"']) ?>
    <?= field('select', 'commitment_type', 'Commitment type', $existing['commitment_type'] ?? 'booked', ['options' => ['booked' => 'Booked', 'attended' => 'Attended', 'qualified' => 'Qualified']]) ?>
    <?= field('number', 'internal_target', 'Internal target (optional)', $existing['internal_target'] ?? '', ['attrs' => 'min="0" step="1"']) ?>
    <?= field('date', 'effective_from', 'Effective from', '', ['hint' => 'Defaults to the period start.']) ?>
  </div>
  <?= field('textarea', 'reason', 'Reason' . ($existing ? ' (required)' : ''), '', ['required' => (bool)$existing]) ?>
  <div class="form-actions"><button type="button" class="btn" data-action="close-panel">Cancel</button><button class="btn primary" type="submit">Save commitment</button></div>
</form>
