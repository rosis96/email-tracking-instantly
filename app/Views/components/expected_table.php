<?php
/**
 * Expected vs. Actual table (section 9.8).
 * @var array $analysis CampaignHealthService::analyzeCampaign() output
 */
$a = $analysis;
$rows = $a['table'] ?? [];
$hasRevised = !empty($a['plans']['revised']);
$completed = (int)($a['schedule']['completed_days'] ?? 0);
$reported = $a['reported'] ?? [];
$individual = ($a['meetings']['source'] ?? 'aggregate') === 'individual';
$fieldFor = [
    'leads_sourced' => 'contacts_sourced', 'leads_enriched' => 'leads_enriched', 'leads_uploaded' => 'leads_uploaded',
    'leads_started' => 'unique_leads_contacted', 'sequences_launched' => 'sequences_started', 'emails_sent' => 'total_emails_sent',
    'replies' => 'unique_leads_replied', 'positive_replies' => 'positive_replies', 'booked' => 'meetings_booked',
    'attended' => 'meetings_attended', 'qualified' => 'meetings_qualified',
];
$sourceLabel = ['linear' => 'Linear: plan × completed ÷ total eligible days', 'lag' => 'Lag mode: shifted by reply / booking delay', 'milestones' => 'Weekly milestones (interpolated within the current week)', 'plan' => 'Planned rate'];
$planNote = !$a['plans']['approved'] ? ' (not yet approved)' : '';
?>
<?php if (!$a['plan']): ?>
  <?= component('empty_state', ['icon' => 'calculator', 'title' => 'No forecast yet', 'text' => 'Create and approve a forecast in the Campaign Planner so expected-by-today values can be calculated.',
      'action' => can('forecast.edit', (int)$a['campaign']['workspace_id']) ? '<a class="btn primary" href="' . e(url('/planner/' . (int)$a['campaign']['id'])) . '">' . icon('calculator') . 'Open planner</a>' : '']) ?>
<?php else: ?>
<div class="table-wrap">
  <table class="table expected-table">
    <thead>
      <tr>
        <th class="first">Metric</th>
        <th class="num"><?= tip('Full plan', 'Original approved forecast' . $planNote . ', baseline scenario (v' . (int)($a['plan']['version'] ?? 1) . ')') ?></th>
        <?php if ($hasRevised): ?><th class="num"><?= tip('Revised plan', 'Latest approved forecast (v' . (int)$a['plans']['revised']['version'] . '), shown for comparison only') ?></th><?php endif; ?>
        <th class="num"><?= tip('Expected by today', 'Based on the original approved forecast. Mode: ' . ($a['mode'] ?? 'linear') . '. Pause days do not count as elapsed.') ?></th>
        <th class="num">Actual</th>
        <th class="num"><?= tip('Variance', 'Counts: actual − expected (and %). Rates: percentage-point difference vs plan.') ?></th>
        <th class="num"><?= tip('Projected final', 'Remaining-funnel projection (Method B). Estimate, not a guarantee.') ?></th>
        <th>Reported</th>
      </tr>
    </thead>
    <tbody>
    <?php foreach ($rows as $r):
        $isRate = $r['kind'] === 'rate';
        $field = $fieldFor[$r['key']] ?? null;
        $fromRecords = $individual && in_array($r['key'], ['booked', 'attended', 'qualified'], true);
        $var = $r['variance'] === null ? null : round((float)$r['variance'], 1);
        if ($var !== null && abs($var) < 0.05) {
            $var = 0.0;
        }
        $varCls = $var === null ? '' : ($var > 0 ? 'up' : ($var < 0 ? 'down' : ''));
    ?>
      <tr>
        <td class="first"><?= $isRate && !empty($r['formula']) ? tip($r['label'], $r['formula']) : e($r['label']) ?></td>
        <?php if ($isRate): ?>
          <td class="num"><?= e(fmt_pct($r['plan'])) ?></td>
          <?php if ($hasRevised): ?><td class="num"><?= e(fmt_pct($r['revised'])) ?></td><?php endif; ?>
          <td class="num"><?= e(fmt_pct($r['expected'])) ?></td>
          <td class="num"><?= rate_cell($r['actual'], (string)($r['formula'] ?? '')) ?></td>
          <td class="num"><span class="delta <?= $varCls ?>"><?= e($var === null ? 'N/A' : (($var > 0 ? '+' : ($var < 0 ? '−' : '')) . number_format(abs($var), 1) . ' pp')) ?></span></td>
          <td class="num muted">—</td>
          <td class="muted small">Weighted</td>
        <?php else:
            $isMeet = in_array($r['key'], ['booked', 'attended', 'qualified'], true);
            $fmt = static fn($v) => $v === null ? 'N/A' : ($isMeet ? number_format((float)$v, 1) : number_format((float)$v));
        ?>
          <td class="num"><?= e($fmt($r['plan'])) ?></td>
          <?php if ($hasRevised): ?><td class="num"><?= e($fmt($r['revised'])) ?></td><?php endif; ?>
          <td class="num"><span class="tip" tabindex="0" data-tip="<?= e($sourceLabel[$r['source']] ?? '') ?>"><?= e($fmt($r['expected'])) ?></span></td>
          <td class="num"><?= e($r['actual'] === null ? 'Not reported' : number_format((float)$r['actual'])) ?></td>
          <td class="num"><span class="delta <?= $varCls ?>"><?= e($var === null ? 'N/A' : fmt_signed($var, $isMeet ? 1 : 0)) ?><?= $r['variance_pct'] !== null ? ' (' . e(fmt_signed($r['variance_pct'] * 100, 1)) . '%)' : '' ?></span></td>
          <td class="num"><?= e($r['projected'] === null ? '—' : ($isMeet ? fmt_meetings($r['projected'], false) : number_format((float)$r['projected']))) ?></td>
          <td class="small muted nowrap"><?php if ($fromRecords): ?>Meeting records<?php elseif ($field): ?><?= e(\App\Services\MetricsService::reportedText((int)($reported[$field] ?? 0), max($completed, (int)($reported[$field] ?? 0)))) ?><?php else: ?>—<?php endif; ?></td>
        <?php endif; ?>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
<p class="muted small mt-8">
  Expected values use the original approved forecast<?= $planNote ? ' — <strong>this forecast is not approved yet</strong>' : '' ?>.
  <?= tip('Rates', 'Rates are cumulative activity ratios: replies counted in the period may come from leads contacted earlier (period activity ratio).') ?> are weighted (Σ numerators ÷ Σ denominators).
  <?= $individual ? 'Meetings come from individual meeting records (workspace source of truth); aggregate daily meeting counts are ignored.' : 'Meetings come from aggregate daily counts (workspace source of truth); individual meeting records are ignored.' ?>
</p>
<?php endif; ?>
