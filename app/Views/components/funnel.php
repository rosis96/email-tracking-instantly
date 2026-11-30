<?php
/** @var array $a CampaignHealthService::analyzeCampaign() output */
$act = $a['actual'];
$plan = $a['plan'] ?? [];
$steps = [
    ['Reachable contacted', $act['reachable_contacted'] ?? null, $plan['reachable_leads'] ?? null, null],
    ['Replied', $act['unique_leads_replied'] ?? null, $plan['replies'] ?? null, 'reply_rate'],
    ['Positive', $act['positive_replies'] ?? null, $plan['positive_replies'] ?? null, 'positive_ratio'],
    ['Booked', $act['booked'] ?? null, $plan['meetings_booked'] ?? null, 'booking_conversion'],
];
$planRates = ['reply_rate' => $plan['reply_rate'] ?? null, 'positive_ratio' => $plan['positive_ratio'] ?? null, 'booking_conversion' => $plan['booking_rate'] ?? null];
?>
<div class="funnel" role="list" aria-label="Funnel: contacted, replied, positive, booked">
  <?php foreach ($steps as $i => [$label, $actual, $planned, $rateKey]): ?>
    <div class="step" role="listitem">
      <div class="muted small"><?= e($label) ?></div>
      <div class="v"><?= e(fmt_num($actual)) ?></div>
      <div class="muted small">Plan <?= e($planned === null ? 'N/A' : (in_array($label, ['Booked', 'Positive'], true) ? number_format((float)$planned, 1) : fmt_num($planned))) ?></div>
      <?php if ($rateKey): ?>
        <div class="small"><?= rate_cell($act[$rateKey] ?? null, App\Services\MetricsService::FORMULAS[$rateKey] ?? '') ?> <span class="muted">vs <?= e(fmt_pct($planRates[$rateKey])) ?> plan</span></div>
      <?php endif; ?>
      <?php if ($i < count($steps) - 1 && $steps[$i + 1][3]): $r = $act[$steps[$i + 1][3]] ?? null; ?>
        <span class="drop" title="Conversion to the next step"><?= e(fmt_pct($r)) ?> →</span>
      <?php endif; ?>
    </div>
  <?php endforeach; ?>
</div>
