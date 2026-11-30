<?php $q = http_build_query(array_filter(['workspace' => $request->query['workspace'] ?? null])); ?>
<div class="page-head">
  <div class="desc">A batch counts as capacity only when it is ready or active, readiness has been confirmed by a person, and warm-up has ended. Usable capacity = active accounts × current daily limit.</div>
  <div class="row">
    <?php if (can('infra.manage')): ?>
      <a class="btn" href="<?= e(url('/infrastructure/allocations/create', array_filter(['workspace' => $request->query['workspace'] ?? null]))) ?>" data-panel data-panel-title="Allocate capacity"><?= icon('git-branch') ?>Allocate capacity</a>
      <a class="btn primary" href="<?= e(url('/infrastructure/batches/create', array_filter(['workspace' => $request->query['workspace'] ?? null]))) ?>" data-panel data-panel-title="New sending batch"><?= icon('plus') ?>Add batch</a>
    <?php endif; ?>
  </div>
</div>

<div class="kpis mb-16">
  <?= component('kpi_card', ['label' => 'Usable today', 'value' => fmt_num($summary['usable']), 'sub' => 'emails/day', 'tip' => 'Σ active accounts × current daily limit on confirmed, warmed batches (sending day only).']) ?>
  <?= component('kpi_card', ['label' => 'Allocated today', 'value' => fmt_num($summary['allocated'])]) ?>
  <?= component('kpi_card', ['label' => 'Reserved for backups', 'value' => fmt_num($summary['reserved'])]) ?>
  <?= component('kpi_card', ['label' => 'Available unallocated', 'value' => fmt_num($summary['free']), 'tip' => 'max(0, usable − allocated − reserved). Reserved backup capacity is never counted twice.']) ?>
  <?= component('kpi_card', ['label' => 'Active accounts', 'value' => fmt_num($summary['active_accounts'])]) ?>
  <?= component('kpi_card', ['label' => 'Warming accounts', 'value' => fmt_num($summary['warming_accounts']), 'href' => url('/warmup')]) ?>
</div>

<div class="card mb-16">
  <div class="card-head"><h2>Capacity by date — next 60 days</h2><span class="muted small">Stacked: allocated / reserved / free; lines: usable and planned</span></div>
  <div class="card-body"><div class="chart-box" style="height:260px" data-capacity-chart data-query="<?= e($q) ?>"><canvas role="img" aria-label="Capacity by date"></canvas><div class="chart-empty">No sending batches yet. Add the inboxes you bought for this client so the app can calculate capacity.</div></div></div>
</div>

<div class="card mb-16">
  <div class="card-head"><h2>Sending batches</h2>
    <div class="row">
      <form method="get" class="row"><?php if (!empty($request->query['workspace'])): ?><input type="hidden" name="workspace" value="<?= e($request->query['workspace']) ?>"><?php endif; ?>
        <select name="show" data-autosubmit aria-label="Show"><option value="current">Current</option><option value="all" <?= ($request->query['show'] ?? '') === 'all' ? 'selected' : '' ?>>Including archived</option></select></form>
      <a class="btn sm" href="<?= e(query_with(['export' => 'csv'])) ?>"><?= icon('download') ?>CSV</a>
    </div>
  </div>
  <?php if (!$batches): ?>
    <?= component('empty_state', ['icon' => 'server', 'title' => 'No sending batches yet', 'text' => 'Add the inboxes you bought for this client so the app can calculate capacity.',
        'action' => can('infra.manage') ? '<a class="btn primary" href="' . e(url('/infrastructure/batches/create')) . '" data-panel data-panel-title="New sending batch">' . icon('plus') . 'Add batch</a>' : '']) ?>
  <?php else: ?>
  <div class="table-wrap"><table class="table">
    <thead><tr><th class="first">Batch</th><th>Workspace</th><th>Provider</th><th class="num">Accounts</th><th class="num">Active</th><th class="num">Disconn.</th><th class="num">Limit</th><th>Warm-up end</th><th>Readiness</th><th class="num">Usable</th><th class="num">Allocated</th><th class="num">Reserved</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($batches as $b): [$k, $l, $col] = $b['_state']; $over = ($b['allocated_today'] + $b['reserved_today']) > $b['_usable'] && $b['_usable'] > 0; ?>
      <tr data-href="<?= e(url('/infrastructure/batches/' . $b['id'])) ?>">
        <td class="first"><a href="<?= e(url('/infrastructure/batches/' . $b['id'])) ?>"><?= e($b['batch_name']) ?></a></td>
        <td><?= e($b['workspace_name']) ?></td>
        <td><?= e($b['infrastructure_provider'] ?? '—') ?><div class="muted small"><?= e($b['email_provider'] ?? '') ?></div></td>
        <td class="num"><?= (int)$b['accounts_count'] ?></td><td class="num"><?= (int)$b['active_count'] ?></td><td class="num"><?= (int)$b['disconnected_count'] ?></td><td class="num"><?= (int)$b['current_daily_limit'] ?></td>
        <td class="nowrap"><?= e(fmt_date(App\Services\CapacityService::warmupEndDate($b))) ?></td>
        <td><?= pill($l, $col) ?></td>
        <td class="num"><?= e(fmt_num($b['_usable'])) ?></td>
        <td class="num"><?= e(fmt_num($b['allocated_today'])) ?><?= $over ? ' ' . pill('Over-allocated', 'red') : '' ?></td>
        <td class="num"><?= e(fmt_num($b['reserved_today'])) ?></td>
        <td class="actions">
          <?php if (can('infra.confirm', (int)$b['workspace_id']) && $k === 'confirmation_required'): ?>
            <button class="btn sm primary" data-post="/infrastructure/batches/<?= (int)$b['id'] ?>/confirm" data-confirm="Confirm that <?= e($b['batch_name']) ?> finished warm-up and its inboxes are healthy in Instantly? Its capacity will start counting." data-confirm-ok="Confirm readiness">Confirm readiness</button>
          <?php endif; ?>
          <?php if (can('infra.manage', (int)$b['workspace_id'])): ?><a class="btn sm" href="<?= e(url('/infrastructure/batches/' . $b['id'] . '/edit')) ?>" data-panel data-panel-title="Edit batch">Edit</a><?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</div>

<div class="card">
  <div class="card-head"><h2>Allocations</h2><span class="muted small">Over-allocation is checked on every eligible date when you save.</span></div>
  <?php if (!$allocations): ?><div class="empty"><p>No allocations yet. Allocate daily slots from a ready batch to a campaign so its forecast uses real capacity.</p></div><?php else: ?>
  <div class="table-wrap"><table class="table">
    <thead><tr><th class="first">Campaign</th><th>Workspace</th><th>Batch</th><th class="num">Accounts</th><th class="num">Daily slots</th><th>From</th><th>To</th><th>Type</th><th>Status</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($allocations as $al): ?>
      <tr>
        <td class="first"><a href="<?= e(url('/campaigns/' . $al['campaign_id'])) ?>"><?= e($al['campaign_name']) ?></a></td><td><?= e($al['workspace_name']) ?></td><td><?= e($al['batch_name']) ?></td>
        <td class="num"><?= (int)$al['accounts_allocated'] ?></td><td class="num"><?= e(fmt_num($al['daily_slots'])) ?></td><td class="nowrap"><?= e(fmt_date($al['start_date'])) ?></td><td class="nowrap"><?= e(fmt_date($al['end_date'])) ?></td>
        <td><?= (int)$al['is_backup_reservation'] ? pill('Backup reservation', 'purple', 'life-buoy') : 'Allocation' ?><?= $al['override_reason'] ? ' ' . pill('Override', 'amber', null, (string)$al['override_reason']) : '' ?></td>
        <td><?= status_pill($al['status']) ?></td>
        <td class="actions"><?php if (can('infra.manage', (int)$al['workspace_id'])): ?><a class="btn sm" href="<?= e(url('/infrastructure/allocations/' . $al['id'] . '/edit')) ?>" data-panel data-panel-title="Edit allocation">Edit</a><?php endif; ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</div>
