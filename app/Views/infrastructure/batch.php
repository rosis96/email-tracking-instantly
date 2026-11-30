<?php
[$sk, $sl, $sc] = $state;
$wid = (int)$b['workspace_id'];
$seriesPayload = ['labels' => array_column($series, 'date'), 'usable' => array_column($series, 'usable'), 'planned' => array_column($series, 'planned'),
    'allocated' => array_column($series, 'allocated'), 'reserved' => array_column($series, 'reserved'), 'free' => array_column($series, 'free'), 'empty' => false];
?>
<div class="card mb-16"><div class="card-body">
  <div class="row between">
    <div class="row"><?= pill($sl, $sc) ?> <?= status_pill($b['status']) ?> <span class="muted small"><?= e($b['workspace_name']) ?> · <?= e($b['infrastructure_provider'] ?? 'No provider') ?> / <?= e($b['email_provider'] ?? '—') ?></span></div>
    <div class="row">
      <?php if (can('infra.confirm', $wid) && !in_array($b['status'], ['archived', 'disconnected'], true) && empty($b['readiness_confirmed_at'])): ?>
        <button class="btn primary" data-post="/infrastructure/batches/<?= (int)$b['id'] ?>/confirm" data-confirm="Confirm that this batch finished warm-up and its inboxes are healthy in Instantly? Its capacity will start counting from the warm-up end date." data-confirm-ok="Confirm readiness"><?= icon('circle-check') ?>Confirm readiness</button>
      <?php endif; ?>
      <?php if (can('infra.manage', $wid)): ?><a class="btn" href="<?= e(url('/infrastructure/batches/' . $b['id'] . '/edit')) ?>" data-panel data-panel-title="Edit batch"><?= icon('pencil') ?>Edit counts / status</a><?php endif; ?>
    </div>
  </div>
  <?php if ($sk === 'confirmation_required'): ?>
    <div class="banner amber mt-16"><?= icon('circle-alert') ?><div><strong>Readiness Confirmation Required.</strong> Warm-up ended <?= e(fmt_date(App\Services\CapacityService::warmupEndDate($b))) ?>. The batch is never assumed healthy, so its capacity is not counted until someone confirms it.</div></div>
  <?php endif; ?>
  <div class="kpis mt-16">
    <?= component('kpi_card', ['label' => 'Accounts', 'value' => fmt_num($b['accounts_count']), 'delta' => (int)$b['domains_count'] . ' domains']) ?>
    <?= component('kpi_card', ['label' => 'Active', 'value' => fmt_num($b['active_count']), 'delta' => (int)$b['warming_count'] . ' warming · ' . (int)$b['paused_count'] . ' paused']) ?>
    <?= component('kpi_card', ['label' => 'Disconnected', 'value' => fmt_num($b['disconnected_count']), 'delta' => (int)$b['attention_count'] . ' need attention']) ?>
    <?= component('kpi_card', ['label' => 'Usable today', 'value' => fmt_num($series[0]['usable'] ?? 0), 'sub' => 'emails/day', 'tip' => 'active accounts × current daily limit (' . (int)$b['current_daily_limit'] . ')']) ?>
    <?= component('kpi_card', ['label' => 'Planned capacity', 'value' => fmt_num(App\Services\CapacityService::plannedCapacity($b, App\Helpers\Dates::max($today, App\Services\CapacityService::warmupEndDate($b)) ?? $today)), 'sub' => 'emails/day', 'tip' => '(accounts − disconnected) × planned daily limit per account, from the warm-up end date']) ?>
  </div>
  <div class="mt-16">
    <div class="row between small"><span>Warm-up <?= e(fmt_date($b['warmup_start_date'])) ?> → <?= e(fmt_date(App\Services\CapacityService::warmupEndDate($b))) ?></span><span class="muted"><?= (int)$warm['done'] ?> of <?= (int)$warm['total'] ?> days<?= $warm['overdue_days'] ? ' · ' . (int)$warm['overdue_days'] . ' days overdue' : '' ?></span></div>
    <div class="mt-8"><?= progress_bar($warm['pct'], null, $warm['overdue_days'] ? 'amber' : 'blue') ?></div>
  </div>
  <p class="small muted mt-8"><?= $b['readiness_confirmed_at'] ? 'Readiness confirmed ' . e(fmt_dt($b['readiness_confirmed_at'])) . ' by ' . e($b['confirmed_by_name'] ?? 'unknown') . '.' : 'Readiness not confirmed.' ?> Responsible: <?= e($b['responsible_name'] ?? '—') ?>. <?= last_updated('sending_batch', (int)$b['id']) ?></p>
</div></div>

<div class="card mb-16">
  <div class="card-head"><h2>Capacity by date — next 60 days</h2></div>
  <div class="card-body"><div class="chart-box" style="height:240px" data-capacity-chart data-series="<?= json_attr($seriesPayload) ?>"><canvas role="img" aria-label="Batch capacity by date"></canvas><div class="chart-empty">No capacity data.</div></div></div>
</div>

<div class="grid">
  <div class="col-6 card">
    <div class="card-head"><h2>Allocations</h2><?php if (can('infra.manage', $wid)): ?><a class="btn sm" href="<?= e(url('/infrastructure/allocations/create', ['workspace' => $wid])) ?>" data-panel data-panel-title="Allocate capacity"><?= icon('plus') ?>Allocate</a><?php endif; ?></div>
    <?php if (!$allocations): ?><div class="empty"><p>No campaigns use this batch yet.</p></div><?php else: ?>
    <div class="table-wrap"><table class="table"><thead><tr><th class="first">Campaign</th><th class="num">Slots</th><th>Dates</th><th>Type</th><th>Status</th></tr></thead><tbody>
      <?php foreach ($allocations as $al): ?><tr><td class="first"><a href="<?= e(url('/campaigns/' . $al['campaign_id'])) ?>"><?= e($al['campaign_name']) ?></a></td><td class="num"><?= e(fmt_num($al['daily_slots'])) ?></td><td class="nowrap"><?= e(fmt_date($al['start_date'])) ?> – <?= e(fmt_date($al['end_date'])) ?></td><td><?= (int)$al['is_backup_reservation'] ? pill('Reservation', 'purple', 'life-buoy') : 'Allocation' ?></td><td><?= status_pill($al['status']) ?></td></tr><?php endforeach; ?>
    </tbody></table></div>
    <?php endif; ?>
  </div>
  <div class="col-6 card">
    <div class="card-head"><h2>History</h2><span class="muted small">Each change is effective from its date</span></div>
    <div class="table-wrap"><table class="table"><thead><tr><th class="first">Effective</th><th>Status</th><th class="num">Active</th><th class="num">Limit</th><th>By</th><th>Reason</th></tr></thead><tbody>
      <?php foreach ($history as $h): $sn = json_decode((string)$h['snapshot'], true) ?: []; ?>
        <tr><td class="first nowrap"><?= e(fmt_date($h['effective_date'])) ?></td><td><?= status_pill($sn['status'] ?? null) ?></td><td class="num"><?= e(fmt_num($sn['active_count'] ?? null, 0, '—')) ?></td><td class="num"><?= e(fmt_num($sn['current_daily_limit'] ?? null, 0, '—')) ?></td><td><?= user_display($h['user_name'], $h['user_active'] ?? 1) ?></td><td class="small"><?= e($h['reason'] ?? '') ?></td></tr>
      <?php endforeach; ?>
    </tbody></table></div>
  </div>
</div>
