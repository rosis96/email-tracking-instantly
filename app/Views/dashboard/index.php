<?php
$k = $kpis;
$pctOf = static fn($a, $b) => ($a !== null && $b) ? fmt_pct($a / $b, 0) . ' of plan' : null;
$keep = array_filter(['workspace' => $request->query['workspace'] ?? null, 'range' => $request->query['range'] ?? null, 'from' => $request->query['from'] ?? null, 'to' => $request->query['to'] ?? null]);
?>
<div class="kpis" aria-label="Key metrics">
  <?= component('kpi_card', ['label' => 'Active workspaces', 'value' => fmt_num($k['active_workspaces']), 'sub' => 'of ' . fmt_num($k['total_workspaces']), 'tip' => 'Workspaces with at least one active campaign.', 'href' => url('/workspaces', $keep)]) ?>
  <?= component('kpi_card', ['label' => 'Active campaigns', 'value' => fmt_num($k['active_campaigns']), 'href' => url('/campaigns', $keep + ['status' => 'active'])]) ?>
  <?= component('kpi_card', ['label' => 'Available daily capacity', 'value' => fmt_num($k['capacity_free']), 'sub' => 'emails', 'delta' => fmt_num($k['capacity_usable']) . ' usable today', 'tip' => 'Usable capacity (confirmed, warmed batches: active accounts × current daily limit) minus allocated and reserved slots today.', 'href' => url('/infrastructure', $keep)]) ?>
  <?= component('kpi_card', ['label' => 'Emails sent vs planned', 'value' => fmt_num($k['emails_sent']), 'sub' => '/ ' . fmt_num($k['emails_planned'], 0, 'N/A'), 'delta' => $pctOf($k['emails_sent'], $k['emails_planned']), 'dir' => ($k['emails_sent'] !== null && $k['emails_planned']) ? ($k['emails_sent'] >= $k['emails_planned'] ? 'up' : 'down') : null, 'tip' => 'Current reporting period of each workspace. Planned = baseline forecast spread over sending days in the period.']) ?>
  <?= component('kpi_card', ['label' => 'Meetings booked vs commitment', 'value' => fmt_num($k['booked']), 'sub' => '/ ' . fmt_num($k['commitment'], 0, 'N/A'), 'tip' => 'Booked meetings in each workspace\'s current period vs the sum of commitments. Uses each workspace\'s meeting source of truth.', 'href' => url('/meetings', $keep)]) ?>
  <?= component('kpi_card', ['label' => 'Projected meetings', 'value' => $k['projected'] === null ? 'Insufficient data' : fmt_meetings($k['projected']), 'tip' => 'Σ workspace projections (remaining-funnel method). Estimate, not a guarantee.']) ?>
  <?= component('kpi_card', ['label' => 'Workspaces at risk', 'value' => fmt_num($k['at_risk']), 'tip' => 'Health At Risk or Critical.', 'href' => url('/alerts', $keep)]) ?>
  <?= component('kpi_card', ['label' => 'Backups ready', 'value' => fmt_num($k['backups_ready']), 'tip' => 'Workspaces whose best backup campaign is at least 80% ready, recommended or approved.', 'href' => url('/backups', $keep)]) ?>
</div>

<details class="mt-16" open>
  <summary class="muted small" style="cursor:pointer">More metrics</summary>
  <div class="kpis mt-8">
    <?= component('kpi_card', ['label' => 'Upcoming campaigns', 'value' => fmt_num($k['upcoming_campaigns']), 'tip' => 'Scheduled / ready to launch, or planned to launch in the next 14 days.']) ?>
    <?= component('kpi_card', ['label' => 'Active accounts', 'value' => fmt_num($k['active_accounts'])]) ?>
    <?= component('kpi_card', ['label' => 'Accounts warming', 'value' => fmt_num($k['warming_accounts']), 'href' => url('/warmup', $keep)]) ?>
    <?= component('kpi_card', ['label' => 'Unique leads contacted', 'value' => fmt_num($k['leads_contacted'])]) ?>
    <?= component('kpi_card', ['label' => 'Total replies', 'value' => fmt_num($k['replies']), 'delta' => 'Reply rate ' . fmt_pct($k['reply_rate']), 'tip' => 'Reply rate = Σ leads replied ÷ Σ reachable leads contacted (weighted).']) ?>
    <?= component('kpi_card', ['label' => 'Positive replies', 'value' => fmt_num($k['positive'])]) ?>
  </div>
</details>

<div class="card mt-16">
  <div class="card-head">
    <h2>Workspace performance <span class="muted small">— each workspace's current reporting period, sorted by health</span></h2>
    <a class="btn sm" href="<?= e(query_with(['export' => 'csv'])) ?>"><?= icon('download') ?>CSV</a>
  </div>
  <?php if (!$rows): ?>
    <?= component('empty_state', ['icon' => 'briefcase', 'title' => 'No workspaces yet', 'text' => 'Create a workspace for each client, then set its meeting commitment for the current cycle.',
        'action' => can('workspace.create') ? '<a class="btn primary" href="' . e(url('/workspaces/create')) . '" data-panel data-panel-title="New workspace">' . icon('plus') . 'New workspace</a>' : '']) ?>
  <?php else: ?>
  <div class="table-wrap">
    <table class="table" id="ws-table">
      <thead><tr>
        <th class="first">Workspace</th><th>Manager</th><th class="num">Active</th><th>Period</th><th class="num">Commitment</th>
        <th class="num">Emails planned</th><th class="num">Emails sent</th><th class="num">Leads contacted</th>
        <th class="num"><?= tip('Reply rate', 'Σ leads replied ÷ Σ reachable leads contacted in the period') ?></th>
        <th class="num"><?= tip('Positive rate', 'Σ positive replies ÷ Σ reachable leads contacted') ?></th>
        <th class="num">Booked</th><th class="num"><?= tip('Expected', 'Commitment × share of the period\'s sending days completed') ?></th>
        <th class="num"><?= tip('Projected', 'Eligible meetings delivered + projected from active campaigns (remaining funnel). Estimate, not a guarantee.') ?></th>
        <th class="num">Shortfall</th><th>Backup</th><th>Last updated</th><th>Health</th><th></th>
      </tr></thead>
      <tbody>
      <?php foreach ($rows as $r): ?>
        <tr data-href="<?= e(url('/workspaces/' . $r['id'], $keep)) ?>">
          <td class="first"><a href="<?= e(url('/workspaces/' . $r['id'], $keep)) ?>"><?= e($r['name']) ?></a></td>
          <td><?= user_display($r['manager_name'], $r['manager_active'] ?? 1) ?></td>
          <td class="num"><?= (int)$r['active_campaigns'] ?></td>
          <td class="nowrap"><?= $r['period'] ? e($r['period']['label']) : '<span class="muted">—</span>' ?></td>
          <td class="num"><?= $r['commitment'] === null ? '<span class="muted">Not set</span>' : e(fmt_num($r['commitment'])) . ' <span class="muted small">' . e($r['commitment_type']) . '</span>' ?></td>
          <td class="num"><?= e(fmt_num($r['emails_planned'], 0, 'N/A')) ?></td>
          <td class="num"><?= e(fmt_num($r['emails_sent'])) ?></td>
          <td class="num"><?= e(fmt_num($r['leads_contacted'])) ?></td>
          <td class="num"><?= e(fmt_pct($r['reply_rate'])) ?></td>
          <td class="num"><?= e(fmt_pct($r['positive_reply_rate'])) ?></td>
          <td class="num"><?= e(fmt_num($r['booked'])) ?></td>
          <td class="num"><?= e($r['expected_by_today'] === null ? 'N/A' : number_format($r['expected_by_today'], 1)) ?></td>
          <td class="num"><?= $r['projected'] === null ? '<span class="muted" title="Insufficient data for a reliable projection">Insufficient data</span>' : e(fmt_meetings($r['projected'])) ?></td>
          <td class="num"><?= $r['shortfall'] === null ? '—' : ($r['shortfall'] > 0 ? '<span style="color:var(--red-text)">' . e(number_format($r['shortfall'], 1)) . '</span>' : '0') ?></td>
          <td><?= $r['backup'] ? pill(humanize($r['backup']['status']) . ' · ' . fmt_pct($r['backup']['readiness'], 0), 'purple', 'life-buoy') : '<span class="muted">None</span>' ?></td>
          <td class="nowrap"><?= $r['last_data_at'] ? e(fmt_date($r['last_data_at'])) : '<span class="muted">No data</span>' ?></td>
          <td><?= health_pill($r['health'], $r['health_reason']) ?><?php if ($r['health_reason']): ?><div class="muted small" style="max-width:260px;white-space:normal"><?= e(mb_strimwidth($r['health_reason'], 0, 110, '…')) ?></div><?php endif; ?></td>
          <td class="actions">
            <div class="dropdown" data-dropdown>
              <button class="btn sm ghost icon-only" data-toggle aria-label="Actions for <?= e($r['name']) ?>"><?= icon('ellipsis') ?></button>
              <div class="dropdown-menu">
                <a href="<?= e(url('/workspaces/' . $r['id'])) ?>"><?= icon('eye') ?>Open workspace</a>
                <?php if (can('daily.submit', $r['id'])): ?><a href="<?= e(url('/daily', ['workspace' => $r['id']])) ?>"><?= icon('table') ?>Daily update</a><?php endif; ?>
                <a href="<?= e(url('/alerts', ['workspace' => $r['id']])) ?>"><?= icon('bell') ?>Alerts</a>
                <a href="<?= e(url('/reports/workspace/' . $r['id'])) ?>"><?= icon('file-text') ?>Report</a>
              </div>
            </div>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
</div>

<div class="grid mt-16" data-charts data-query="<?= e(http_build_query(array_filter(['workspace' => $request->query['workspace'] ?? null, 'range' => $request->query['range'] ?? null, 'from' => $request->query['from'] ?? null, 'to' => $request->query['to'] ?? null]))) ?>">
  <?php foreach ([
      'emails' => ['Planned vs. actual emails', 'No planned or actual emails in this range. Approve a forecast and enter daily updates.'],
      'meetings' => ['Planned vs. actual meetings (cumulative)', 'No meetings or planned meetings in this range.'],
      'meetings_by_workspace' => ['Meetings by workspace vs commitment', 'No workspaces with commitments yet.'],
      'reply_trend' => ['Reply rate trend (weekly, weighted)', 'No reply data yet.'],
      'positive_trend' => ['Positive reply rate trend (weekly)', 'No positive reply data yet.'],
      'capacity' => ['Capacity utilisation (next 30 days)', 'No sending batches yet. Add the inboxes you bought so the app can calculate capacity.'],
      'leads' => ['Lead preparation by workspace', 'No lead batches yet.'],
      'health' => ['Health distribution', 'No workspaces yet.'],
  ] as $key => [$title, $empty]): ?>
    <div class="col-6 card">
      <div class="card-head"><h3><?= e($title) ?></h3></div>
      <div class="card-body"><div class="chart-box" data-chart="<?= e($key) ?>"><canvas aria-label="<?= e($title) ?>" role="img"></canvas><div class="chart-empty"><?= e($empty) ?></div></div></div>
    </div>
  <?php endforeach; ?>
</div>
<p class="muted small mt-16">Projections are estimates, not guarantees. Rates are weighted: Σ numerators ÷ Σ denominators. Data as of <?= e(fmt_date($today)) ?>.</p>
