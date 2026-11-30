<?php
/**
 * Projection cards (section 9.9).
 * @var array $analysis CampaignHealthService::analyzeCampaign() output
 */
$a = $analysis;
$A = $a['method_a'];
$B = $a['method_b'];
$s = $a['sufficiency'];
$type = $a['commitment_type'] ?? 'booked';
$asOf = $a['last_data_date'] ? fmt_date($a['last_data_date']) : 'no data yet';
$sample = sprintf('%s reachable leads contacted · %d of %d sending days', number_format((float)$s['sample']), (int)$s['completed_days'], (int)($a['schedule']['total_days'] ?? 0));
?>
<div class="grid">
  <div class="col-6 card">
    <div class="card-head"><h3>Method B — Remaining funnel <span class="tag">Preferred</span></h3></div>
    <div class="card-body">
      <?php if (!$B['sufficient']): ?>
        <p><strong><?= e(\App\Services\ProjectionService::INSUFFICIENT) ?></strong></p>
        <p class="muted small"><?= e($s['reason'] ?? $sample) ?></p>
      <?php else: ?>
        <div class="kpi" style="border:0;padding:0"><div class="label">Projected booked</div><div class="value"><?= e(fmt_meetings($B['projected_booked'])) ?> <small><?= e(number_format($B['projected_booked'], 1)) ?></small></div></div>
        <dl class="dl mt-8">
          <dt>Projected attended</dt><dd><?= e(number_format($B['projected_attended'], 1)) ?></dd>
          <dt>Projected qualified</dt><dd><?= e(number_format($B['projected_qualified'], 1)) ?></dd>
          <dt>Eligible (<?= e($type) ?>)</dt><dd><strong><?= e(number_format($B['projected_eligible'], 1)) ?></strong></dd>
          <dt>Remaining reachable leads</dt><dd><?= e(number_format($B['remaining_reachable'])) ?></dd>
          <dt>Usable days after cut-off</dt><dd><?= (int)$B['usable_days'] ?> <span class="muted small">(last <?= (int)$B['cutoff_days'] ?> days excluded for reply + booking delay)</span></dd>
          <dt>Pipeline positives</dt><dd><?= e(number_format($B['pipeline_positive'])) ?></dd>
          <dt>Sample</dt><dd><?= e($sample) ?></dd>
          <dt>As of</dt><dd><?= e($asOf) ?></dd>
        </dl>
        <?php foreach ($B['flags'] as $f): ?><div class="mt-8"><?= pill($f, 'amber', 'info') ?></div><?php endforeach; ?>
      <?php endif; ?>
      <p class="muted small mt-8">Estimate, not a guarantee.</p>
    </div>
  </div>
  <div class="col-6 card">
    <div class="card-head"><h3>Method A — Simple pace estimate</h3></div>
    <div class="card-body">
      <?php if (!$A['sufficient']): ?>
        <p><strong><?= e(\App\Services\ProjectionService::INSUFFICIENT) ?></strong></p>
        <p class="muted small"><?= e($sample) ?></p>
      <?php else: ?>
        <div class="kpi" style="border:0;padding:0"><div class="label">Projected booked</div><div class="value"><?= e(fmt_meetings($A['projected_booked'])) ?> <small><?= e(number_format($A['projected_booked'], 1)) ?></small></div></div>
        <dl class="dl mt-8">
          <dt>Formula</dt><dd>booked so far ÷ completed days × total days</dd>
          <dt>Sample</dt><dd><?= e($sample) ?></dd>
          <dt>As of</dt><dd><?= e($asOf) ?></dd>
        </dl>
      <?php endif; ?>
      <p class="muted small mt-8">Estimate, not a guarantee.</p>
    </div>
  </div>
</div>
