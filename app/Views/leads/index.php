<div class="page-head">
  <div class="desc">Stages overlap, so they are never added into an "inventory total". Bottleneck = the stage with the biggest drop against the expected funnel flow.</div>
  <?php if (can('leads.create')): ?><a class="btn primary" href="<?= e(url('/leads/create', array_filter(['workspace' => $request->query['workspace'] ?? null]))) ?>" data-panel data-panel-title="New lead batch"><?= icon('plus') ?>New lead batch</a><?php endif; ?>
</div>
<div class="kpis mb-16">
  <?= component('kpi_card', ['label' => 'Lead batches', 'value' => fmt_num($totals['n'])]) ?>
  <?= component('kpi_card', ['label' => 'Required', 'value' => fmt_num($totals['required'])]) ?>
  <?= component('kpi_card', ['label' => 'Approved', 'value' => fmt_num($totals['approved']), 'delta' => $totals['required'] > 0 ? fmt_pct($totals['approved'] / $totals['required'], 0) . ' of required' : null]) ?>
  <?= component('kpi_card', ['label' => 'Enriched', 'value' => fmt_num($totals['enriched'])]) ?>
  <?= component('kpi_card', ['label' => 'Uploaded', 'value' => fmt_num($totals['uploaded'])]) ?>
  <?= component('kpi_card', ['label' => 'Available unstarted', 'value' => fmt_num(max(0, (int)$totals['approved'] - (int)$totals['started'])), 'tip' => 'max(0, approved − started)']) ?>
</div>
<div class="card">
  <form class="table-toolbar" method="get" data-table-filters="#lead-list">
    <?php if (!empty($request->query['workspace'])): ?><input type="hidden" name="workspace" value="<?= e($request->query['workspace']) ?>"><?php endif; ?>
    <input type="search" name="q" value="<?= e($request->query['q'] ?? '') ?>" placeholder="Search batch, source, industry" aria-label="Search lead batches">
    <select name="status" aria-label="Status"><option value="">Any status</option><?php foreach (App\Services\LeadInventoryService::STATUSES as $s): ?><option value="<?= e($s) ?>" <?= ($request->query['status'] ?? '') === $s ? 'selected' : '' ?>><?= e(humanize($s)) ?></option><?php endforeach; ?></select>
    <select name="show" aria-label="Archived"><option value="current">Current</option><option value="all" <?= ($request->query['show'] ?? '') === 'all' ? 'selected' : '' ?>>Including archived</option></select>
    <span class="grow"></span>
    <a class="btn sm" href="<?= e(query_with(['export' => 'csv'])) ?>"><?= icon('download') ?>CSV</a>
  </form>
  <?php if (!$page['rows']): ?>
    <?= component('empty_state', ['icon' => 'users', 'title' => 'No lead batches yet', 'text' => 'Add each batch of leads being sourced, verified and enriched so the app can track preparation and runway.',
        'action' => can('leads.create') ? '<a class="btn primary" href="' . e(url('/leads/create')) . '" data-panel data-panel-title="New lead batch">' . icon('plus') . 'New lead batch</a>' : '']) ?>
  <?php else: ?>
  <div class="table-wrap"><table class="table" id="lead-list">
    <thead><tr><th class="first"><?= sort_link('name', 'Batch', $page) ?></th><th><?= sort_link('workspace', 'Workspace', $page) ?></th><th>Campaign</th><th><?= sort_link('status', 'Status', $page) ?></th><th><?= sort_link('deadline', 'Deadline', $page) ?></th>
      <th style="min-width:220px">Funnel</th><th class="num"><?= sort_link('approved', 'Approved', $page) ?></th><th class="num">Allocated</th><th>Prep</th><th>Runway</th><th>Bottleneck</th></tr></thead>
    <tbody>
    <?php foreach ($page['rows'] as $l): $m = $l['_m']; $max = max(1, (int)$l['contacts_sourced'], (int)$l['leads_approved'], (int)$l['required_leads']); ?>
      <tr data-href="<?= e(url('/leads/' . $l['id'])) ?>">
        <td class="first"><a href="<?= e(url('/leads/' . $l['id'])) ?>"><?= e($l['batch_name']) ?></a><div class="muted small"><?= e($l['lead_source'] ?? '') ?></div></td>
        <td><?= e($l['workspace_name']) ?></td><td><?= e($l['campaign_name'] ?? '—') ?></td><td><?= status_pill($l['status']) ?></td>
        <td class="nowrap"><?= e(fmt_date($l['preparation_deadline'])) ?></td>
        <td>
          <?php foreach (['contacts_sourced' => 'Sourced', 'leads_valid' => 'Valid', 'leads_enriched' => 'Enriched', 'leads_approved' => 'Approved', 'leads_uploaded' => 'Uploaded'] as $f => $lab): ?>
            <div class="row small" style="gap:6px;flex-wrap:nowrap"><span style="width:62px" class="muted"><?= e($lab) ?></span><span style="flex:1"><?= progress_bar((int)$l[$f] / $max, null, $m['bottleneck'] && $m['bottleneck']['stage'] === $f ? 'amber' : '') ?></span><span class="num" style="width:52px"><?= e(fmt_num($l[$f])) ?></span></div>
          <?php endforeach; ?>
        </td>
        <td class="num"><?= e(fmt_num($l['leads_approved'])) ?></td>
        <td class="num"><?= e(fmt_num($l['allocated'])) ?></td>
        <td class="nowrap"><?= e(App\Services\LeadInventoryService::pct($m['prep_completion_pct'])) ?><?= $m['over_target'] ? ' <span class="muted small">over target</span>' : '' ?></td>
        <td class="nowrap"><?= e(App\Services\LeadInventoryService::runwayLabel($m['lead_runway_days'])) ?></td>
        <td><?= $m['bottleneck'] ? pill($m['bottleneck']['label'], 'amber', 'triangle-alert', sprintf('%s of the previous stage vs %s expected', fmt_pct($m['bottleneck']['ratio'], 0), fmt_pct($m['bottleneck']['expected'], 0))) : '<span class="muted">—</span>' ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?= component('pagination', ['page' => $page]) ?>
  <?php endif; ?>
</div>
