<?php $wid = (int)$l['workspace_id']; $stages = App\Services\LeadInventoryService::STAGES; $max = max(1, (int)$l['required_leads'], ...array_map(fn($k) => (int)$l[$k], array_keys($stages))); ?>
<div class="card mb-16"><div class="card-body">
  <div class="row between">
    <div class="row"><?= status_pill($l['status']) ?> <span class="muted small"><?= e($l['workspace_name']) ?><?= $l['campaign_name'] ? ' · ' . e($l['campaign_name']) : '' ?> · <?= e($l['lead_source'] ?? 'No source') ?> · deadline <?= e(fmt_date($l['preparation_deadline'])) ?> · assigned <?= e($l['assigned_name'] ?? '—') ?></span></div>
    <div class="row">
      <?php if (can('leads.create', $wid)): ?><a class="btn" href="<?= e(url('/leads/' . $l['id'] . '/allocate')) ?>" data-panel data-panel-title="Allocate leads"><?= icon('git-branch') ?>Allocate to campaign</a><?php endif; ?>
      <?php if (can('leads.update', $wid)): ?><a class="btn primary" href="<?= e(url('/leads/' . $l['id'] . '/edit')) ?>" data-panel data-panel-title="Update lead counts"><?= icon('pencil') ?>Update counts</a><?php endif; ?>
    </div>
  </div>
  <div class="kpis mt-16">
    <?= component('kpi_card', ['label' => 'Prep completion', 'value' => App\Services\LeadInventoryService::pct($m['prep_completion_pct']), 'delta' => $m['over_target'] ? 'Over target' : 'approved ÷ required', 'tip' => 'approved ÷ required × 100 (N/A if required = 0)']) ?>
    <?= component('kpi_card', ['label' => 'Ready, not uploaded', 'value' => fmt_num($m['ready_not_uploaded']), 'tip' => 'max(0, approved − uploaded)']) ?>
    <?= component('kpi_card', ['label' => 'Uploaded, not started', 'value' => fmt_num($m['uploaded_not_started']), 'tip' => 'max(0, uploaded − started)']) ?>
    <?= component('kpi_card', ['label' => 'Remaining enrichment', 'value' => fmt_num($m['remaining_enrichment']), 'tip' => 'max(0, required enriched − enriched)']) ?>
    <?= component('kpi_card', ['label' => 'Remaining requirement', 'value' => fmt_num($m['remaining_lead_requirement']), 'tip' => 'max(0, planned − approved)']) ?>
    <?= component('kpi_card', ['label' => 'Lead runway', 'value' => App\Services\LeadInventoryService::runwayLabel($m['lead_runway_days']), 'tip' => 'available unstarted ÷ planned daily new starts (N/A if 0)']) ?>
  </div>
  <?php if ($m['bottleneck']): ?>
    <div class="banner amber mt-16"><?= icon('triangle-alert') ?><div><strong>Bottleneck: <?= e($m['bottleneck']['label']) ?>.</strong> Only <?= e(fmt_pct($m['bottleneck']['ratio'], 0)) ?> of <?= e($stages[$m['bottleneck']['from']]) ?> reached this stage (expected about <?= e(fmt_pct($m['bottleneck']['expected'], 0)) ?>).</div></div>
  <?php endif; ?>
  <div class="mt-8"><?= last_updated('lead_batch', (int)$l['id']) ?></div>
</div></div>

<div class="grid">
  <div class="col-6 card">
    <div class="card-head"><h2>Stage counts</h2><span class="muted small">Stages overlap — never summed</span></div>
    <div class="card-body">
      <?php foreach ($stages as $k => $label): ?>
        <div class="row small mb-8" style="flex-wrap:nowrap"><span style="width:160px"><?= e($label) ?></span><span style="flex:1"><?= progress_bar((int)$l[$k] / $max, null, $m['bottleneck'] && $m['bottleneck']['stage'] === $k ? 'amber' : '') ?></span><span class="num" style="width:70px"><?= e(fmt_num($l[$k])) ?></span></div>
      <?php endforeach; ?>
    </div>
  </div>
  <div class="col-6 stack">
    <div class="card">
      <div class="card-head"><h2>Allocations</h2></div>
      <?php if (!$allocations): ?><div class="empty"><p>Not allocated to any campaign yet.</p></div><?php else: ?>
      <div class="table-wrap"><table class="table"><thead><tr><th class="first">Campaign</th><th class="num">Leads</th><th>Reuse</th><th>When</th></tr></thead><tbody>
        <?php foreach ($allocations as $a): ?><tr><td class="first"><a href="<?= e(url('/campaigns/' . $a['campaign_id'])) ?>"><?= e($a['campaign_name']) ?></a></td><td class="num"><?= e(fmt_num($a['leads_allocated'])) ?></td><td><?= (int)$a['is_intentional_reuse'] ? pill('Intentional reuse', 'amber', null, (string)$a['reuse_reason']) . ' <span class="muted small">by ' . e($a['approved_by_name'] ?? '') . '</span>' : '—' ?></td><td><?= e(fmt_dt($a['created_at'])) ?></td></tr><?php endforeach; ?>
      </tbody></table></div>
      <?php endif; ?>
    </div>
    <div class="card">
      <div class="card-head"><h2>Preparation updates</h2></div>
      <?php if (!$updates): ?><div class="empty"><p>No count changes recorded yet.</p></div><?php else: ?>
      <div class="table-wrap"><table class="table"><thead><tr><th class="first">Date</th><th>Changes</th><th>By</th></tr></thead><tbody>
        <?php foreach ($updates as $u): $d = json_decode((string)$u['field_deltas'], true) ?: []; ?>
          <tr><td class="first nowrap"><?= e(fmt_date($u['update_date'])) ?></td><td class="small"><?php foreach ($d as $k => $v): ?><span class="tag"><?= e($stages[$k] ?? $k) ?> <?= e(fmt_signed((float)$v)) ?></span> <?php endforeach; ?><?= (int)$u['is_correction'] ? pill('Correction', 'amber', null, (string)$u['reason']) : '' ?></td><td><?= user_display($u['user_name'], $u['user_active'] ?? 1) ?></td></tr>
        <?php endforeach; ?>
      </tbody></table></div>
      <?php endif; ?>
    </div>
  </div>
</div>
