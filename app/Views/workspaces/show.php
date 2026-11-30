<?php
$wid = (int)$ws['id'];
$p = $a['period'];
$commit = $a['commitment_value'];
$delivered = (float)$a['delivered'];
$tabs = ['overview' => 'Overview', 'campaigns' => 'Campaigns', 'leads' => 'Lead Inventory', 'infrastructure' => 'Sending Infrastructure', 'forecasts' => 'Forecasts',
    'daily' => 'Daily Updates', 'backups' => 'Backup Campaigns', 'meetings' => 'Meeting Performance', 'history' => 'Activity History', 'settings' => 'Settings'];
$m = $a['meetings'] ?: [];
$periodQ = isset($request->query['period']) ? ['period' => $request->query['period']] : [];
?>
<?php if ($ws['archived_at']): ?>
  <div class="banner amber"><?= icon('archive') ?><div>This workspace is archived. It stays in reports. <?php if (can('workspace.archive', $wid)): ?><button class="btn sm" data-post="/workspaces/<?= $wid ?>/restore">Restore</button><?php endif; ?></div></div>
<?php endif; ?>

<div class="card mb-16">
  <div class="card-body">
    <div class="row between">
      <div class="row">
        <strong><?= e($ws['client_name'] ?: $ws['name']) ?></strong>
        <?= status_pill($ws['status']) ?> <?= health_pill($a['health'], $a['worst_reason']) ?>
        <?php if ($p): ?><span class="muted small"><?= e($p['label']) ?> · <?= e(fmt_date($p['period_start'])) ?> – <?= e(fmt_date($p['period_end'])) ?> · <?= (int)$a['days_remaining'] ?> days remaining</span><?php endif; ?>
      </div>
      <div class="row">
        <?php if (count($periods) > 1): ?>
          <form method="get" class="row"><input type="hidden" name="tab" value="<?= e($tab) ?>">
            <select name="period" aria-label="Reporting period" data-autosubmit style="width:auto">
              <option value="">Current period</option>
              <?php foreach ($periods as $pp): ?><option value="<?= (int)$pp['id'] ?>" <?= (string)($request->query['period'] ?? '') === (string)$pp['id'] ? 'selected' : '' ?>><?= e($pp['label']) ?></option><?php endforeach; ?>
            </select></form>
        <?php endif; ?>
        <?php if (can('target.manage', $wid)): ?><a class="btn" href="<?= e(url('/workspaces/' . $wid . '/targets/create', $p ? ['period' => $p['id']] : [])) ?>" data-panel data-panel-title="Meeting commitment"><?= icon('target') ?>Set commitment</a><?php endif; ?>
        <?php if (can('workspace.edit', $wid)): ?><a class="btn" href="<?= e(url('/workspaces/' . $wid . '/edit')) ?>" data-panel data-panel-title="Edit workspace"><?= icon('pencil') ?>Edit</a><?php endif; ?>
        <a class="btn" href="<?= e(url('/reports/workspace/' . $wid)) ?>"><?= icon('file-text') ?>Report</a>
      </div>
    </div>
    <div class="mt-16">
      <?php if ($commit): ?>
        <div class="row between small"><span><strong><?= e(number_format($delivered)) ?></strong> of <?= e(fmt_num($commit)) ?> <?= e($a['commitment_type']) ?> meetings delivered</span>
          <span class="muted">Expected by today <?= e($a['expected_by_today'] === null ? 'N/A' : number_format($a['expected_by_today'], 1)) ?> · Projected final <?= $a['projected'] === null ? 'Insufficient data' : e(fmt_meetings($a['projected'])) ?></span></div>
        <div class="mt-8"><?= progress_bar($delivered / $commit, $a['expected_by_today'] !== null ? $a['expected_by_today'] / $commit : null, $a['health'] === 'on_track' ? 'green' : (in_array($a['health'], ['at_risk', 'critical'], true) ? 'red' : 'amber'), true, 'Meetings delivered vs commitment') ?></div>
      <?php else: ?>
        <div class="banner amber"><?= icon('target') ?><div>No meeting commitment is set for this period. <?= can('target.manage', $wid) ? 'Set one so the app can calculate health, shortfall and backup recommendations.' : 'Ask an administrator to set one.' ?></div></div>
      <?php endif; ?>
    </div>
  </div>
</div>

<nav class="tabs" aria-label="Workspace sections">
  <?php foreach ($tabs as $k => $l): ?><a href="<?= e(url('/workspaces/' . $wid, ['tab' => $k] + $periodQ)) ?>" class="<?= $tab === $k ? 'active' : '' ?>"><?= e($l) ?></a><?php endforeach; ?>
</nav>

<?php if ($tab === 'overview'): ?>
  <div class="kpis">
    <?= component('kpi_card', ['label' => 'Commitment', 'value' => $commit ? fmt_num($commit) : 'Not set', 'sub' => $commit ? $a['commitment_type'] : null]) ?>
    <?= component('kpi_card', ['label' => 'Booked', 'value' => fmt_num($m['booked'] ?? null), 'tip' => 'Source: ' . ($ws['meeting_source'] === 'individual' ? 'individual meeting records (booking date in period)' : 'aggregate daily counts')]) ?>
    <?= component('kpi_card', ['label' => 'Attended', 'value' => fmt_num($m['attended'] ?? null), 'delta' => 'Attendance ' . fmt_pct($a['derived']['attendance_rate'] ?? null), 'tip' => App\Services\MetricsService::FORMULAS['attendance_rate']]) ?>
    <?= component('kpi_card', ['label' => 'Qualified', 'value' => fmt_num($m['qualified'] ?? null), 'delta' => 'Qualification ' . fmt_pct($a['derived']['qualification_rate'] ?? null)]) ?>
    <?= component('kpi_card', ['label' => 'Projected', 'value' => $a['projected'] === null ? 'Insufficient data' : fmt_meetings($a['projected']), 'tip' => 'Delivered + projected additional meetings from active campaigns before the period ends. Estimate, not a guarantee.']) ?>
    <?= component('kpi_card', ['label' => 'Remaining requirement', 'value' => $commit ? fmt_num(max(0, $commit - $delivered), 0) : 'N/A', 'delta' => $a['shortfall'] !== null ? 'Projected shortfall ' . number_format($a['shortfall'], 1) : null, 'dir' => ($a['shortfall'] ?? 0) > 0 ? 'down' : null]) ?>
    <?= component('kpi_card', ['label' => 'Capacity today', 'value' => fmt_num($capacity['usable']), 'sub' => 'usable', 'delta' => fmt_num($capacity['free']) . ' free · ' . fmt_num($capacity['reserved']) . ' reserved', 'href' => url('/workspaces/' . $wid, ['tab' => 'infrastructure'])]) ?>
    <?= component('kpi_card', ['label' => 'Lead availability', 'value' => fmt_num(max(0, (int)$lead['approved'] - (int)$lead['started'])), 'sub' => 'approved, unstarted', 'delta' => fmt_num($lead['approved']) . ' approved of ' . fmt_num($lead['required']) . ' required', 'href' => url('/workspaces/' . $wid, ['tab' => 'leads'])]) ?>
  </div>
  <div class="grid mt-16">
    <div class="col-8 card">
      <div class="card-head"><h2>Health sub-checks</h2><span class="muted small">Active campaigns only. Worst reason bubbles up to the workspace.</span></div>
      <div class="card-body">
        <?php if (!$a['campaign_analyses']): ?>
          <p class="muted">No active campaigns. <?= $a['commitment_value'] ? 'With a commitment set and nothing sending, the workspace cannot deliver meetings this period.' : '' ?></p>
        <?php endif; ?>
        <?php foreach ($a['campaign_analyses'] as $ca): ?>
          <div class="row between mb-8"><a href="<?= e(url('/campaigns/' . $ca['campaign']['id'])) ?>"><strong><?= e($ca['campaign']['name']) ?></strong></a><?= health_pill($ca['health']) ?></div>
          <?= component('health_checks', ['checks' => $ca['checks']]) ?>
          <hr>
        <?php endforeach; ?>
      </div>
    </div>
    <div class="col-4 stack">
      <div class="card purple">
        <div class="card-head"><h2>Backup readiness</h2></div>
        <div class="card-body">
          <?php if ($a['backup_readiness'] === null): ?>
            <p class="muted">No backup campaign is being prepared.</p>
            <?php if (can('backup.prepare', $wid)): ?><a class="btn purple" href="<?= e(url('/backups/create', ['workspace' => $wid])) ?>" data-panel data-panel-title="New backup campaign"><?= icon('life-buoy') ?>Prepare a backup</a><?php endif; ?>
          <?php else: ?>
            <div class="row between"><span>Best backup</span><strong><?= e(fmt_pct($a['backup_readiness'], 0)) ?> ready</strong></div>
            <div class="mt-8"><?= progress_bar($a['backup_readiness'], 0.8, 'purple', false, 'Backup readiness') ?></div>
            <p class="muted small mt-8">Marker = 80% readiness needed for a recommendation.</p>
            <a class="btn sm mt-8" href="<?= e(url('/backups', ['workspace' => $wid])) ?>">Open backups</a>
          <?php endif; ?>
        </div>
      </div>
      <div class="card">
        <div class="card-head"><h2>Open alerts</h2><a class="small" href="<?= e(url('/alerts', ['workspace' => $wid])) ?>">All</a></div>
        <div class="card-body">
          <?php if (!$openAlerts): ?><p class="muted">No open alerts.</p><?php endif; ?>
          <?php foreach ($openAlerts as $al): ?>
            <div class="mb-8"><?= severity_pill($al['severity']) ?> <a href="<?= e(url('/alerts/' . $al['id'])) ?>" data-panel data-panel-title="Alert"><?= e($al['title']) ?></a></div>
          <?php endforeach; ?>
        </div>
      </div>
      <div class="card"><div class="card-body small">
        <dl class="dl">
          <dt>Manager</dt><dd><?= user_display($ws['manager_name'], $ws['manager_active'] ?? 1) ?></dd>
          <dt>Cycle</dt><dd><?= $ws['billing_cycle_type'] === 'custom' ? 'Custom, starts day ' . (int)$ws['billing_cycle_anchor_day'] : 'Calendar month' ?></dd>
          <dt>Meetings source</dt><dd><?= e(humanize($ws['meeting_source'])) ?></dd>
          <dt>Timezone</dt><dd><?= e($ws['timezone']) ?></dd>
          <dt>Last data</dt><dd><?= e(fmt_date($a['last_data_date'], 'No data yet')) ?></dd>
        </dl>
        <div class="mt-8"><?= last_updated('workspace', $wid) ?></div>
      </div></div>
    </div>
  </div>

<?php elseif ($tab === 'campaigns'): ?>
  <div class="card">
    <div class="card-head"><h2>Campaigns</h2><?php if (can('campaign.manage', $wid)): ?><a class="btn primary sm" href="<?= e(url('/campaigns/create', ['workspace' => $wid])) ?>" data-panel data-panel-title="New campaign"><?= icon('plus') ?>New campaign</a><?php endif; ?></div>
    <?php if (!$campaigns): ?>
      <?= component('empty_state', ['icon' => 'send', 'title' => 'No campaigns yet', 'text' => 'Create the primary campaign for this client, then plan its forecast in the Campaign Planner.']) ?>
    <?php else: ?>
    <div class="table-wrap"><table class="table">
      <thead><tr><th class="first">Campaign</th><th>Type</th><th>Status</th><th>Manager</th><th>Launch</th><th>End</th><th class="num">Projected</th><th>Health</th></tr></thead>
      <tbody><?php foreach ($campaigns as $c): ?>
        <tr data-href="<?= e(url('/campaigns/' . $c['id'])) ?>">
          <td class="first"><a href="<?= e(url('/campaigns/' . $c['id'])) ?>"><?= e($c['name']) ?></a></td>
          <td><?= $c['type'] === 'backup' ? pill('Backup', 'purple', 'life-buoy') : e(humanize($c['type'])) ?></td>
          <td><?= status_pill($c['status']) ?></td>
          <td><?= user_display($c['manager_name'], $c['manager_active'] ?? 1) ?></td>
          <td><?= e(fmt_date($c['actual_launch_date'] ?: $c['planned_launch_date'])) ?><?= $c['actual_launch_date'] ? '' : ' <span class="muted small">planned</span>' ?></td>
          <td><?= e(fmt_date($c['actual_end_date'] ?: $c['planned_end_date'])) ?></td>
          <td class="num"><?= $c['projected_meetings'] === null ? '—' : e(fmt_meetings($c['projected_meetings'])) ?></td>
          <td><?= health_pill($c['health_status'] ?: 'insufficient_data', $c['health_reason']) ?></td>
        </tr><?php endforeach; ?></tbody>
    </table></div>
    <?php endif; ?>
  </div>

<?php elseif ($tab === 'leads'): ?>
  <div class="card">
    <div class="card-head"><h2>Lead batches</h2><?php if (can('leads.create', $wid)): ?><a class="btn primary sm" href="<?= e(url('/leads/create', ['workspace' => $wid])) ?>" data-panel data-panel-title="New lead batch"><?= icon('plus') ?>New lead batch</a><?php endif; ?></div>
    <?php if (!$leadBatches): ?>
      <?= component('empty_state', ['icon' => 'users', 'title' => 'No lead batches yet', 'text' => 'Add the leads being sourced for this client so the app can track preparation, bottlenecks and runway.']) ?>
    <?php else: ?>
    <div class="table-wrap"><table class="table"><thead><tr><th class="first">Batch</th><th>Campaign</th><th>Status</th><th class="num">Required</th><th class="num">Approved</th><th class="num">Uploaded</th><th class="num">Started</th><th>Prep</th><th>Bottleneck</th></tr></thead><tbody>
      <?php foreach ($leadBatches as $l): $lm = App\Services\LeadInventoryService::metrics($l); ?>
        <tr data-href="<?= e(url('/leads/' . $l['id'])) ?>">
          <td class="first"><a href="<?= e(url('/leads/' . $l['id'])) ?>"><?= e($l['batch_name']) ?></a></td><td><?= e($l['campaign_name'] ?? '—') ?></td><td><?= status_pill($l['status']) ?></td>
          <td class="num"><?= e(fmt_num($l['required_leads'])) ?></td><td class="num"><?= e(fmt_num($l['leads_approved'])) ?></td><td class="num"><?= e(fmt_num($l['leads_uploaded'])) ?></td><td class="num"><?= e(fmt_num($l['leads_started'])) ?></td>
          <td style="min-width:120px"><?= progress_bar($lm['prep_completion_pct'] === null ? null : $lm['prep_completion_pct'] / 100, null, 'green') ?><div class="muted small"><?= e(App\Services\LeadInventoryService::pct($lm['prep_completion_pct'])) ?><?= $lm['over_target'] ? ' (over target)' : '' ?></div></td>
          <td><?= $lm['bottleneck'] ? pill($lm['bottleneck']['label'], 'amber') : '<span class="muted">—</span>' ?></td>
        </tr>
      <?php endforeach; ?>
    </tbody></table></div>
    <?php endif; ?>
  </div>

<?php elseif ($tab === 'infrastructure'): ?>
  <div class="card">
    <div class="card-head"><h2>Sending batches</h2><?php if (can('infra.manage', $wid)): ?><a class="btn primary sm" href="<?= e(url('/infrastructure/batches/create', ['workspace' => $wid])) ?>" data-panel data-panel-title="New sending batch"><?= icon('plus') ?>Add batch</a><?php endif; ?></div>
    <?php if (!$batches): ?>
      <?= component('empty_state', ['icon' => 'server', 'title' => 'No sending batches yet', 'text' => 'Add the inboxes you bought for this client so the app can calculate capacity.']) ?>
    <?php else: ?>
    <div class="table-wrap"><table class="table"><thead><tr><th class="first">Batch</th><th>Provider</th><th class="num">Accounts</th><th class="num">Active</th><th class="num">Limit</th><th>Warm-up end</th><th>Readiness</th><th class="num">Usable today</th></tr></thead><tbody>
      <?php foreach ($batches as $b): [$rk, $rl, $rc] = App\Services\CapacityService::readinessState($b, $today); ?>
        <tr data-href="<?= e(url('/infrastructure/batches/' . $b['id'])) ?>"><td class="first"><a href="<?= e(url('/infrastructure/batches/' . $b['id'])) ?>"><?= e($b['batch_name']) ?></a></td><td><?= e($b['infrastructure_provider'] ?? '—') ?></td>
          <td class="num"><?= (int)$b['accounts_count'] ?></td><td class="num"><?= (int)$b['active_count'] ?></td><td class="num"><?= (int)$b['current_daily_limit'] ?></td>
          <td><?= e(fmt_date(App\Services\CapacityService::warmupEndDate($b))) ?></td><td><?= pill($rl, $rc) ?></td><td class="num"><?= e(fmt_num(App\Services\CapacityService::usableCapacity($b, $today))) ?></td></tr>
      <?php endforeach; ?>
    </tbody></table></div>
    <?php endif; ?>
  </div>
  <div class="card mt-16">
    <div class="card-head"><h2>Allocations</h2><?php if (can('infra.manage', $wid)): ?><a class="btn sm" href="<?= e(url('/infrastructure/allocations/create', ['workspace' => $wid])) ?>" data-panel data-panel-title="New allocation"><?= icon('plus') ?>Allocate capacity</a><?php endif; ?></div>
    <?php if (!$allocations): ?><div class="empty"><p>No capacity allocated to campaigns yet.</p></div><?php else: ?>
    <div class="table-wrap"><table class="table"><thead><tr><th class="first">Campaign</th><th>Batch</th><th class="num">Accounts</th><th class="num">Daily slots</th><th>From</th><th>To</th><th>Type</th><th>Status</th><th></th></tr></thead><tbody>
      <?php foreach ($allocations as $al): ?>
        <tr><td class="first"><?= e($al['campaign_name']) ?></td><td><?= e($al['batch_name']) ?></td><td class="num"><?= (int)$al['accounts_allocated'] ?></td><td class="num"><?= e(fmt_num($al['daily_slots'])) ?></td>
          <td><?= e(fmt_date($al['start_date'])) ?></td><td><?= e(fmt_date($al['end_date'])) ?></td><td><?= (int)$al['is_backup_reservation'] ? pill('Backup reservation', 'purple', 'life-buoy') : 'Allocation' ?></td><td><?= status_pill($al['status']) ?></td>
          <td class="actions"><?php if (can('infra.manage', $wid)): ?><a class="btn sm" href="<?= e(url('/infrastructure/allocations/' . $al['id'] . '/edit')) ?>" data-panel data-panel-title="Edit allocation">Edit</a><?php endif; ?></td></tr>
      <?php endforeach; ?>
    </tbody></table></div>
    <?php endif; ?>
  </div>

<?php elseif ($tab === 'forecasts'): ?>
  <div class="card">
    <div class="card-head"><h2>Forecast versions</h2></div>
    <?php if (!$forecasts): ?>
      <?= component('empty_state', ['icon' => 'calculator', 'title' => 'No forecasts yet', 'text' => 'Open a campaign in the Campaign Planner to create its three-scenario forecast.', 'action' => can('forecast.edit', $wid) ? '<a class="btn primary" href="' . e(url('/planner')) . '">Open planner</a>' : '']) ?>
    <?php else: ?>
    <div class="table-wrap"><table class="table"><thead><tr><th class="first">Campaign</th><th class="num">Version</th><th>Status</th><th>Baseline</th><th class="num">Emails</th><th class="num">Booked</th><th class="num">Eligible</th><th>Approved</th><th></th></tr></thead><tbody>
      <?php foreach ($forecasts as $f): ?>
        <tr><td class="first"><?= e($f['campaign_name']) ?></td><td class="num">v<?= (int)$f['version'] ?><?= (int)$f['is_original'] ? ' ' . pill('Original', 'blue') : '' ?></td><td><?= status_pill($f['status']) ?></td><td><?= e(humanize($f['baseline_scenario'])) ?></td>
          <td class="num"><?= e(fmt_num($f['emails_sent'], 0, '—')) ?></td><td class="num"><?= e(fmt_meetings($f['meetings_booked'], false)) ?></td><td class="num"><?= e(fmt_meetings($f['eligible_meetings'], false)) ?></td>
          <td><?= $f['approved_at'] ? e(fmt_dt($f['approved_at'])) . ' · ' . e($f['approved_by_name'] ?? '') : '—' ?></td>
          <td class="actions"><a class="btn sm" href="<?= e(url('/planner/' . $f['campaign_id'], ['version' => $f['version']])) ?>">Open</a></td></tr>
      <?php endforeach; ?>
    </tbody></table></div>
    <?php endif; ?>
  </div>

<?php elseif ($tab === 'daily'): ?>
  <div class="card">
    <div class="card-head"><h2>Recent daily updates</h2><?php if (can('daily.submit', $wid)): ?><a class="btn primary sm" href="<?= e(url('/daily', ['workspace' => $wid])) ?>"><?= icon('table') ?>Enter daily update</a><?php endif; ?></div>
    <?php if (!$daily): ?>
      <?= component('empty_state', ['icon' => 'table', 'title' => 'No daily data yet', 'text' => 'Enter yesterday\'s new activity from Instantly each morning so the app can compare actuals with the plan.']) ?>
    <?php else: ?>
    <div class="table-wrap"><table class="table"><thead><tr><th class="first">Date</th><th>Campaign</th><th class="num">Emails</th><th class="num">Contacted</th><th class="num">Replied</th><th class="num">Positive</th><th class="num">Booked</th><th>Mode</th><th>By</th></tr></thead><tbody>
      <?php foreach ($daily as $d): ?>
        <tr><td class="first"><?= e(fmt_date($d['reporting_date'])) ?></td><td><a href="<?= e(url('/campaigns/' . $d['campaign_id'])) ?>"><?= e($d['campaign_name']) ?></a></td>
          <?php foreach (['total_emails_sent', 'unique_leads_contacted', 'unique_leads_replied', 'positive_replies', 'meetings_booked'] as $f): ?><td class="num"><?= $d[$f] === null ? '<span class="muted small">Not reported</span>' : e(fmt_num($d[$f])) ?></td><?php endforeach; ?>
          <td><?= e(humanize($d['entry_mode'])) ?></td><td><?= user_display($d['submitted_by_name'], $d['submitted_active'] ?? 1) ?></td></tr>
      <?php endforeach; ?>
    </tbody></table></div>
    <?php endif; ?>
  </div>

<?php elseif ($tab === 'backups'): ?>
  <div class="card purple">
    <div class="card-head"><h2>Backup campaigns</h2><?php if (can('backup.prepare', $wid)): ?><a class="btn purple sm" href="<?= e(url('/backups/create', ['workspace' => $wid])) ?>" data-panel data-panel-title="New backup campaign"><?= icon('plus') ?>New backup</a><?php endif; ?></div>
    <?php if (!$backups): ?>
      <?= component('empty_state', ['icon' => 'life-buoy', 'title' => 'No backup campaigns', 'text' => 'Prepare a contingency campaign so you can react quickly if the primary falls short.']) ?>
    <?php else: ?>
    <div class="table-wrap"><table class="table"><thead><tr><th class="first">Backup</th><th>Backup status</th><th>Campaign status</th><th>Readiness</th><th class="num">Planned daily volume</th></tr></thead><tbody>
      <?php foreach ($backups as $b): ?>
        <tr data-href="<?= e(url('/backups', ['workspace' => $wid])) ?>"><td class="first"><a href="<?= e(url('/campaigns/' . $b['id'])) ?>"><?= e($b['name']) ?></a></td><td><?= pill(humanize($b['backup_status'] ?? 'planned'), 'purple', 'life-buoy') ?></td><td><?= status_pill($b['status']) ?></td>
          <td style="min-width:140px"><?= progress_bar($b['readiness'], 0.8, 'purple') ?><div class="muted small"><?= e(fmt_pct($b['readiness'], 0)) ?> ready</div></td><td class="num"><?= e(fmt_num($b['planned_daily_volume'] ?? 0)) ?></td></tr>
      <?php endforeach; ?>
    </tbody></table></div>
    <?php endif; ?>
  </div>

<?php elseif ($tab === 'meetings'): ?>
  <div class="banner blue"><?= icon('info') ?><div>Source of truth for this workspace: <strong><?= $ws['meeting_source'] === 'individual' ? 'individual meeting records' : 'aggregate daily counts' ?></strong>. The other source is ignored in reporting for this workspace.</div></div>
  <div class="kpis mb-16">
    <?php foreach (['booked' => 'Booked', 'upcoming' => 'Upcoming', 'attended' => 'Attended', 'no_shows' => 'No-shows', 'cancelled' => 'Cancelled', 'qualified' => 'Qualified'] as $k => $l): ?>
      <?= component('kpi_card', ['label' => $l, 'value' => fmt_num($m[$k] ?? null, 0, $k === 'upcoming' ? 'N/A' : 'Not reported')]) ?>
    <?php endforeach; ?>
  </div>
  <div class="card">
    <div class="card-head"><h2>Meeting records</h2><?php if (can('meeting.manage', $wid)): ?><a class="btn sm" href="<?= e(url('/meetings/create', ['workspace' => $wid])) ?>" data-panel data-panel-title="New meeting"><?= icon('plus') ?>Add meeting</a><?php endif; ?></div>
    <?php if (!$meetingRows): ?><div class="empty"><p><?= $ws['meeting_source'] === 'individual' ? 'No meetings recorded yet.' : 'This workspace reports meetings as aggregate daily counts.' ?></p></div><?php else: ?>
    <div class="table-wrap"><table class="table"><thead><tr><th class="first">Prospect</th><th>Campaign</th><th>Booked</th><th>Scheduled</th><th>Status</th><th>Qualification</th><th class="num">Reschedules</th></tr></thead><tbody>
      <?php foreach ($meetingRows as $mr): ?>
        <tr><td class="first"><?= e($mr['prospect_name']) ?><?= $mr['prospect_company'] ? ' <span class="muted small">' . e($mr['prospect_company']) . '</span>' : '' ?></td><td><?= e($mr['campaign_name']) ?></td><td><?= e(fmt_date($mr['booking_date'])) ?></td><td><?= e(fmt_date($mr['scheduled_date'])) ?></td>
          <td><?= status_pill($mr['status']) ?></td><td><?= status_pill($mr['qualification']) ?></td><td class="num"><?= (int)$mr['reschedule_count'] ?></td></tr>
      <?php endforeach; ?>
    </tbody></table></div>
    <?php endif; ?>
  </div>

<?php elseif ($tab === 'history'): ?>
  <div class="grid">
    <div class="col-12 card">
      <div class="card-head"><h2>Commitment history</h2></div>
      <?php if (!$targets): ?><div class="empty"><p>No commitments set yet.</p></div><?php else: ?>
      <div class="table-wrap"><table class="table"><thead><tr><th class="first">Set</th><th>Period</th><th class="num">Commitment</th><th>Type</th><th class="num">Internal</th><th>By</th><th>Reason</th></tr></thead><tbody>
        <?php foreach ($targets as $t): ?><tr><td class="first"><?= e(fmt_dt($t['created_at'])) ?></td><td><?= e($t['label']) ?></td><td class="num"><?= e(fmt_num($t['meeting_commitment'])) ?></td><td><?= e($t['commitment_type']) ?></td><td class="num"><?= e(fmt_num($t['internal_target'], 0, '—')) ?></td><td><?= user_display($t['set_by_name'], $t['set_by_active'] ?? 1) ?></td><td><?= e($t['reason'] ?? '—') ?></td></tr><?php endforeach; ?>
      </tbody></table></div>
      <?php endif; ?>
    </div>
    <div class="col-12 card">
      <div class="card-head"><h2>Activity history</h2><a class="small" href="<?= e(url('/audit', ['workspace' => $wid])) ?>">Open in Activity Log</a></div>
      <?php if (!$history): ?><div class="empty"><p>No activity yet.</p></div><?php else: ?>
      <div class="table-wrap"><table class="table"><thead><tr><th class="first">When</th><th>User</th><th>Action</th><th>Record</th><th>Reason</th><th></th></tr></thead><tbody>
        <?php foreach ($history as $h): ?><tr><td class="first nowrap"><?= e(fmt_dt($h['created_at'])) ?></td><td><?= user_display($h['user_name'] ?? 'System', $h['user_active'] ?? 1) ?></td><td><code><?= e($h['action']) ?></code></td><td><?= e(humanize($h['record_type'])) ?> #<?= (int)$h['record_id'] ?></td><td><?= e(mb_strimwidth((string)$h['reason'], 0, 60, '…')) ?></td>
          <td class="actions"><a class="btn sm" href="<?= e(url('/audit/' . $h['id'])) ?>" data-panel data-panel-title="Change details">Diff</a></td></tr><?php endforeach; ?>
      </tbody></table></div>
      <?php endif; ?>
    </div>
  </div>

<?php elseif ($tab === 'settings'): ?>
  <div class="grid">
    <div class="col-6 card">
      <div class="card-head"><h2>Workspace settings</h2></div>
      <div class="card-body">
        <dl class="dl">
          <dt>Reporting cycle</dt><dd><?= $ws['billing_cycle_type'] === 'custom' ? 'Custom (starts day ' . (int)$ws['billing_cycle_anchor_day'] . ')' : 'Calendar month' ?></dd>
          <dt>Meeting source</dt><dd><?= e(humanize($ws['meeting_source'])) ?></dd>
          <dt>Sending weekdays</dt><dd><?= e(App\Helpers\Dates::weekdayNames(App\Helpers\Dates::parseWeekdays($ws['default_sending_weekdays']))) ?></dd>
          <dt>Service start</dt><dd><?= e(fmt_date($ws['service_start_date'])) ?></dd>
          <dt>Website</dt><dd><?= $ws['company_website'] ? '<a href="' . e($ws['company_website']) . '" rel="noopener noreferrer" target="_blank">' . e($ws['company_website']) . '</a>' : '—' ?></dd>
          <dt>Client contact</dt><dd><?= e($ws['client_contact_email'] ?? '—') ?></dd>
          <dt>Notes</dt><dd><?= nl2br(e($ws['notes'] ?? '—')) ?></dd>
        </dl>
        <div class="row mt-16">
          <?php if (can('workspace.edit', $wid)): ?><a class="btn" href="<?= e(url('/workspaces/' . $wid . '/edit')) ?>" data-panel data-panel-title="Edit workspace"><?= icon('pencil') ?>Edit</a><?php endif; ?>
          <?php if (can('workspace.archive', $wid) && !$ws['archived_at']): ?><button class="btn danger" data-post="/workspaces/<?= $wid ?>/archive" data-confirm="Archive <?= e($ws['name']) ?>? It disappears from day-to-day lists but stays in reports. You can restore it at any time." data-confirm-ok="Archive"><?= icon('archive') ?>Archive</button><?php endif; ?>
        </div>
      </div>
    </div>
    <div class="col-6 card">
      <div class="card-head"><h2>Assigned team</h2></div>
      <div class="card-body">
        <?php if (can('admin.users')): ?>
          <form method="post" action="<?= e(url('/workspaces/' . $wid . '/users')) ?>" data-ajax>
            <?= csrf_field() ?>
            <?php $assignedIds = array_map(fn($x) => (int)$x['id'], $assigned); ?>
            <?php if (!$allUsers): ?><p class="muted">No managers or team members exist yet. Invite them on Team Members.</p><?php endif; ?>
            <?php foreach ($allUsers as $u): ?>
              <label class="check"><input type="checkbox" name="user_ids[]" value="<?= (int)$u['id'] ?>" <?= in_array((int)$u['id'], $assignedIds, true) ? 'checked' : '' ?>> <?= user_display($u['name'], $u['is_active']) ?> <span class="muted small"><?= e(humanize($u['slug'])) ?></span></label><br>
            <?php endforeach; ?>
            <div class="form-actions"><button class="btn primary" type="submit">Save assignments</button></div>
          </form>
        <?php else: ?>
          <?php foreach ($assigned as $u): ?><div><?= user_display($u['name'], $u['is_active']) ?> <span class="muted small"><?= e($u['role_name']) ?></span></div><?php endforeach; ?>
        <?php endif; ?>
        <p class="muted small mt-8">Administrators see every workspace.</p>
      </div>
    </div>
  </div>
<?php endif; ?>
