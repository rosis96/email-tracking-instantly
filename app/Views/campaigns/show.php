<?php
$cid = (int)$c['id'];
$wid = (int)$c['workspace_id'];
$s = $a['schedule'];
$expectedPartial = is_file(BASE_PATH . '/app/Views/components/expected_table.php');
$projPartial = is_file(BASE_PATH . '/app/Views/components/projection_cards.php');
?>
<?php if ($c['archived_at']): ?><div class="banner amber"><?= icon('archive') ?><div>This campaign is archived. It remains in reports.</div></div><?php endif; ?>
<?php if (!$a['plans']['approved'] && $a['plan']): ?><div class="banner amber"><?= icon('info') ?><div>The forecast is not approved yet, so expectations use the working draft (v<?= (int)$a['plan']['version'] ?>). <a href="<?= e(url('/planner/' . $cid)) ?>">Open planner</a></div></div><?php endif; ?>
<?php if (!$a['plan']): ?><div class="banner amber"><?= icon('calculator') ?><div>No forecast yet. Expected-by-today values and the meeting target need a plan. <?php if (can('forecast.edit', $wid)): ?><a href="<?= e(url('/planner/' . $cid)) ?>">Create the forecast</a><?php endif; ?></div></div><?php endif; ?>

<div class="card mb-16">
  <div class="card-body">
    <div class="row between">
      <div class="row">
        <?= status_pill($c['status']) ?> <?= health_pill($a['health'], $a['worst_reason']) ?>
        <?= $c['type'] === 'backup' ? pill('Backup campaign', 'purple', 'life-buoy') : '<span class="tag">' . e(humanize($c['type'])) . '</span>' ?>
        <span class="muted small">Owner: <?= user_display($c['manager_name'], $c['manager_active'] ?? 1) ?> · <?= e($c['workspace_name']) ?></span>
      </div>
      <div class="row">
        <?php if (can('campaign.status', $wid)): ?><a class="btn" href="<?= e(url('/campaigns/' . $cid . '/status')) ?>" data-panel data-panel-title="Change status"><?= icon('circle-dot') ?>Change status</a><?php endif; ?>
        <?php if (can('forecast.edit', $wid)): ?><a class="btn" href="<?= e(url('/planner/' . $cid)) ?>"><?= icon('calculator') ?>Planner</a><?php endif; ?>
        <?php if (can('daily.submit', $wid) && $c['status'] === 'active'): ?><a class="btn" href="<?= e(url('/daily', ['workspace' => $wid])) ?>"><?= icon('table') ?>Daily update</a><?php endif; ?>
        <?php if (can('campaign.manage', $wid)): ?><a class="btn" href="<?= e(url('/campaigns/' . $cid . '/edit')) ?>" data-panel data-panel-title="Edit campaign"><?= icon('pencil') ?>Edit</a><?php endif; ?>
      </div>
    </div>
    <div class="mt-16">
      <div class="row between small">
        <span><?= e($s['label']) ?> · <strong><?= (int)$s['completed_days'] ?></strong> of <?= (int)$s['total_days'] ?> sending days completed · <?= (int)$s['remaining_days'] ?> remaining</span>
        <span class="muted"><?= e(fmt_date($s['launch_date'])) ?> → <?= e(fmt_date($s['end_date'])) ?> · <?= e(App\Helpers\Dates::weekdayNames($s['weekdays'])) ?></span>
      </div>
      <div class="mt-8"><?= progress_bar($s['pct_complete'], null, 'blue', false, 'Schedule progress') ?></div>
    </div>
    <?php if ($a['target']): ?>
      <div class="mt-16">
        <div class="row between small"><span><strong><?= e(fmt_num($a['eligible_delivered'], 0, '0')) ?></strong> of <?= e(number_format($a['target'], 1)) ?> target <?= e($a['commitment_type']) ?> meetings</span>
          <span class="muted">Projected <?= $a['projected_eligible'] === null ? 'Insufficient data' : e(fmt_meetings($a['projected_eligible'])) ?> (<?= e(fmt_pct($a['score'], 0)) ?> of target)</span></div>
        <div class="mt-8"><?= progress_bar((float)($a['eligible_delivered'] ?? 0) / $a['target'], null, 'green', false, 'Meetings vs target') ?></div>
      </div>
    <?php endif; ?>
    <div class="mt-8"><?= last_updated('campaign', $cid) ?></div>
  </div>
</div>

<div class="card mb-16">
  <div class="card-head"><h2>Funnel</h2><span class="muted small"><?= e(App\Services\MetricsService::reportedText((int)($a['reported']['unique_leads_contacted'] ?? 0), (int)$s['completed_days'])) ?> · all-time actuals for this campaign</span></div>
  <?= component('funnel', ['a' => $a]) ?>
</div>

<div class="card mb-16" id="expected">
  <div class="card-head"><h2>Expected vs. actual</h2><span class="muted small">Mode: <?= e(humanize($a['mode'])) ?> · expectations use the original approved forecast</span></div>
  <?php if ($expectedPartial): ?>
    <?= component('expected_table', ['analysis' => $a]) ?>
  <?php else: ?>
    <div class="card-body tight"><div class="table-wrap"><table class="table"><thead><tr><th>Metric</th><th class="num">Full plan</th><th class="num">Expected by today</th><th class="num">Actual</th><th class="num">Variance</th><th class="num">Projected final</th></tr></thead><tbody>
      <?php foreach ($a['table'] as $r): ?><tr><td><?= e($r['label']) ?></td>
        <?php if ($r['kind'] === 'rate'): ?><td class="num"><?= e(fmt_pct($r['plan'])) ?></td><td class="num"><?= e(fmt_pct($r['expected'])) ?></td><td class="num"><?= e(fmt_pct($r['actual'])) ?></td><td class="num"><?= e($r['variance'] === null ? 'N/A' : fmt_signed($r['variance'], 1) . ' pp') ?></td><td class="num">—</td>
        <?php else: ?><td class="num"><?= e(fmt_num($r['plan'], 1, 'N/A')) ?></td><td class="num"><?= e(fmt_num($r['expected'], 1, 'N/A')) ?></td><td class="num"><?= e(fmt_num($r['actual'])) ?></td><td class="num"><?= e(fmt_signed($r['variance'], 1)) ?></td><td class="num"><?= e(fmt_num($r['projected'], 1, '—')) ?></td><?php endif; ?></tr><?php endforeach; ?>
    </tbody></table></div></div>
  <?php endif; ?>
</div>

<div class="grid mb-16">
  <div class="col-6">
    <div class="card"><div class="card-head"><h2>Projection</h2><span class="muted small">Estimate, not a guarantee</span></div>
      <div class="card-body">
        <?php if ($projPartial): ?>
          <?= component('projection_cards', ['analysis' => $a]) ?>
        <?php else: ?>
          <p><?= $a['method_b']['sufficient'] ? 'Remaining funnel: ' . e(fmt_meetings($a['method_b']['projected_booked'])) . ' booked' : e($a['sufficiency']['reason'] ?? 'Insufficient data for a reliable projection') ?></p>
        <?php endif; ?>
      </div>
    </div>
  </div>
  <div class="col-6">
    <div class="card"><div class="card-head"><h2>Health reasons</h2><?= health_pill($a['health']) ?></div>
      <div class="card-body"><?= component('health_checks', ['checks' => $a['checks']]) ?></div></div>
  </div>
</div>

<?php if ($backup): ?>
  <div class="card purple mb-16"><div class="card-head"><h2>Backup details</h2><?= pill(humanize($backup['backup_status']), 'purple', 'life-buoy') ?></div>
    <div class="card-body"><p>Readiness <?= e(fmt_pct(App\Services\BackupCampaignService::readinessFromRow($backup), 0)) ?>. Manage the checklist and activation on <a href="<?= e(url('/backups', ['workspace' => $wid])) ?>#backup-<?= $cid ?>">Backup Campaigns</a>.</p></div></div>
<?php endif; ?>

<div class="card mb-16" id="sequences">
  <div class="card-head"><h2>Sequences</h2><?php if (can('campaign.manage', $wid)): ?><a class="btn sm" href="<?= e(url('/campaigns/' . $cid . '/sequences/create')) ?>" data-panel data-panel-title="New sequence"><?= icon('plus') ?>Add sequence</a><?php endif; ?></div>
  <?php if (!$sequences): ?><div class="empty"><p>No sequences recorded. Add the Instantly sequences to track assigned, started and completed leads.</p></div><?php else: ?>
  <div class="table-wrap"><table class="table"><thead><tr><th class="first">Sequence</th><th>Status</th><th class="num">Steps</th><th class="num">Assigned</th><th class="num">Started</th><th class="num">Active</th><th class="num">Completed</th><th class="num">Stopped by reply</th><th>Start</th><th></th></tr></thead><tbody>
    <?php foreach ($sequences as $sq): ?>
      <tr><td class="first"><?= e($sq['name']) ?><?= $sq['external_ref'] ? ' <span class="muted small">' . e($sq['external_ref']) . '</span>' : '' ?></td><td><?= status_pill($sq['status']) ?></td><td class="num"><?= (int)$sq['steps_count'] ?></td>
        <?php foreach (['leads_assigned', 'leads_started', 'leads_active', 'leads_completed', 'leads_stopped_by_reply'] as $f): ?><td class="num"><?= e(fmt_num($sq[$f])) ?></td><?php endforeach; ?>
        <td><?= e(fmt_date($sq['actual_start_date'] ?: $sq['planned_start_date'])) ?></td>
        <td class="actions"><?php if (can('campaign.manage', $wid)): ?><a class="btn sm" href="<?= e(url('/campaigns/' . $cid . '/sequences/' . $sq['id'] . '/edit')) ?>" data-panel data-panel-title="Edit sequence">Edit / steps</a><?php endif; ?></td></tr>
      <?php foreach (array_filter($steps, fn($st) => (int)$st['sequence_id'] === (int)$sq['id']) as $st): ?>
        <tr class="muted small"><td class="first" style="padding-left:28px">Step <?= (int)$st['step_number'] ?> · <?= e($st['name'] ?? $st['type']) ?> (+<?= (int)$st['delay_days'] ?>d)</td><td colspan="2"></td><td class="num">planned <?= e(fmt_num($st['planned_volume'])) ?></td><td class="num">sent <?= e(fmt_num($st['actual_sent'])) ?></td><td class="num">replies <?= e(fmt_num($st['replies'])) ?></td><td class="num">positive <?= e(fmt_num($st['positive_replies'])) ?></td><td colspan="3"></td></tr>
      <?php endforeach; ?>
    <?php endforeach; ?>
  </tbody></table></div>
  <?php endif; ?>
</div>

<div class="grid mb-16">
  <div class="col-6 card">
    <div class="card-head"><h2>Sending allocations</h2><?php if (can('infra.manage', $wid)): ?><a class="btn sm" href="<?= e(url('/infrastructure/allocations/create', ['workspace' => $wid, 'campaign' => $cid])) ?>" data-panel data-panel-title="Allocate capacity"><?= icon('plus') ?>Allocate</a><?php endif; ?></div>
    <?php if (!$allocations): ?><div class="empty"><p>No sending capacity is allocated. The forecast falls back to planned accounts × emails per account.</p></div><?php else: ?>
    <div class="table-wrap"><table class="table"><thead><tr><th class="first">Batch</th><th class="num">Daily slots</th><th>Dates</th><th>Type</th><th>Status</th></tr></thead><tbody>
      <?php foreach ($allocations as $al): ?><tr><td class="first"><a href="<?= e(url('/infrastructure/batches/' . $al['batch_id'])) ?>"><?= e($al['batch_name']) ?></a></td><td class="num"><?= e(fmt_num($al['daily_slots'])) ?></td><td class="nowrap"><?= e(fmt_date($al['start_date'])) ?> – <?= e(fmt_date($al['end_date'])) ?></td>
        <td><?= (int)$al['is_backup_reservation'] ? pill('Reservation', 'purple', 'life-buoy') : 'Allocation' ?></td><td><?= status_pill($al['status']) ?></td></tr><?php endforeach; ?>
    </tbody></table></div>
    <?php endif; ?>
    <div class="card-body small muted">Capacity today: <?= e(fmt_num($a['capacity']['allocated_today'])) ?> allocated, <?= e(fmt_num($a['capacity']['usable_today'])) ?> usable on assigned batches.</div>
  </div>
  <div class="col-6 card">
    <div class="card-head"><h2>Lead batches</h2><?php if (can('leads.create', $wid)): ?><a class="btn sm" href="<?= e(url('/leads/create', ['workspace' => $wid, 'campaign' => $cid])) ?>" data-panel data-panel-title="New lead batch"><?= icon('plus') ?>Add</a><?php endif; ?></div>
    <?php if (!$leadBatches): ?><div class="empty"><p>No lead batches linked to this campaign.</p></div><?php else: ?>
    <div class="table-wrap"><table class="table"><thead><tr><th class="first">Batch</th><th>Status</th><th class="num">Approved</th><th class="num">Uploaded</th><th class="num">Started</th></tr></thead><tbody>
      <?php foreach ($leadBatches as $l): ?><tr><td class="first"><a href="<?= e(url('/leads/' . $l['id'])) ?>"><?= e($l['batch_name']) ?></a></td><td><?= status_pill($l['status']) ?></td><td class="num"><?= e(fmt_num($l['leads_approved'])) ?></td><td class="num"><?= e(fmt_num($l['leads_uploaded'])) ?></td><td class="num"><?= e(fmt_num($l['leads_started'])) ?></td></tr><?php endforeach; ?>
    </tbody></table></div>
    <?php endif; ?>
    <div class="card-body small muted">Available unstarted approved leads: <?= e(fmt_num($a['lead']['available_unstarted'])) ?> · runway <?= e(App\Services\LeadInventoryService::runwayLabel($a['lead']['runway_days'])) ?>.</div>
  </div>
</div>

<div class="card mb-16" id="daily">
  <div class="card-head"><h2>Daily history</h2><span class="muted small">Latest 60 days · blank = not reported</span></div>
  <?php if (!$daily): ?><div class="empty"><p>No daily data yet.</p></div><?php else: ?>
  <div class="table-wrap"><table class="table"><thead><tr><th class="first">Date</th><th class="num">Contacted</th><th class="num">Emails</th><th class="num">Bounced</th><th class="num">Replied</th><th class="num">Positive</th><th class="num">Booked</th><th class="num">Attended</th><th>Mode</th><th>By</th><th>Notes</th></tr></thead><tbody>
    <?php foreach ($daily as $d): ?>
      <tr><td class="first nowrap"><?= e(fmt_date($d['reporting_date'])) ?></td>
        <?php foreach (['unique_leads_contacted', 'total_emails_sent', 'unique_leads_bounced', 'unique_leads_replied', 'positive_replies', 'meetings_booked', 'meetings_attended'] as $f): ?>
          <td class="num"><?= $d[$f] === null ? '<span class="muted small">—</span>' : e(fmt_num($d[$f])) ?></td>
        <?php endforeach; ?>
        <td><?= e(humanize($d['entry_mode'])) ?><?= $d['correction_reason'] ? ' ' . pill('Corrected', 'amber', null, (string)$d['correction_reason']) : '' ?></td>
        <td><?= user_display($d['submitted_by_name'], $d['submitted_active'] ?? 1) ?></td>
        <td class="small"><?= e(mb_strimwidth(trim(implode(' · ', array_filter([$d['observations'], $d['actions_taken'], $d['next_actions']]))), 0, 80, '…')) ?></td></tr>
    <?php endforeach; ?>
  </tbody></table></div>
  <?php endif; ?>
</div>

<div class="grid mb-16" id="schedule">
  <div class="col-6 card">
    <div class="card-head"><h2>Pauses &amp; exclusions</h2></div>
    <div class="card-body">
      <?php if (!$exclusions): ?><p class="muted">No excluded days. Holidays and pauses here do not count as elapsed or remaining sending days.</p><?php endif; ?>
      <?php foreach ($exclusions as $x): ?>
        <div class="row between small"><span><?= e(fmt_date($x['exclusion_date'])) ?> · <?= e(humanize($x['type'])) ?><?= $x['reason'] ? ' — ' . e($x['reason']) : '' ?></span>
          <?php if (can('campaign.manage', $wid) && $x['exclusion_date'] >= $a['today']): ?><button class="btn sm ghost" data-post="/campaigns/<?= $cid ?>/exclusions/<?= (int)$x['id'] ?>/delete" aria-label="Remove exclusion">Remove</button><?php endif; ?></div>
      <?php endforeach; ?>
      <?php if (can('campaign.manage', $wid)): ?>
        <form method="post" action="<?= e(url('/campaigns/' . $cid . '/exclusions')) ?>" data-ajax class="mt-16">
          <?= csrf_field() ?>
          <div class="form-grid">
            <?= field('date', 'exclusion_from', 'From', '', ['required' => true]) ?>
            <?= field('date', 'exclusion_to', 'To', '') ?>
            <?= field('select', 'type', 'Type', 'pause', ['options' => ['pause' => 'Pause', 'holiday' => 'Holiday', 'other' => 'Other']]) ?>
            <?= field('text', 'reason', 'Reason', '') ?>
          </div>
          <div class="form-actions"><button class="btn" type="submit"><?= icon('pause') ?>Add exclusion</button></div>
        </form>
      <?php endif; ?>
    </div>
  </div>
  <div class="col-6 card">
    <div class="card-head"><h2>Review dates</h2></div>
    <div class="card-body">
      <?php if ($c['first_review_date']): ?><div class="small">First review: <?= e(fmt_date($c['first_review_date'])) ?></div><?php endif; ?>
      <?php if ($c['backup_decision_date']): ?><div class="small">Backup decision: <?= e(fmt_date($c['backup_decision_date'])) ?></div><?php endif; ?>
      <?php foreach ($reviews as $r): ?><div class="small"><?= e(fmt_date($r['review_date'])) ?><?= $r['note'] ? ' — ' . e($r['note']) : '' ?></div><?php endforeach; ?>
      <?php if (!$reviews && !$c['first_review_date']): ?><p class="muted">No review dates yet.</p><?php endif; ?>
      <?php if (can('campaign.manage', $wid)): ?>
        <form method="post" action="<?= e(url('/campaigns/' . $cid . '/reviews')) ?>" data-ajax class="mt-16">
          <?= csrf_field() ?>
          <div class="form-grid"><?= field('date', 'review_date', 'Review date', '', ['required' => true]) ?><?= field('text', 'note', 'Note', '') ?></div>
          <div class="form-actions"><button class="btn" type="submit"><?= icon('plus') ?>Add review</button></div>
        </form>
      <?php endif; ?>
    </div>
  </div>
</div>

<div class="grid">
  <div class="col-6 card">
    <div class="card-head"><h2>Status history</h2></div>
    <div class="card-body tight"><div class="table-wrap"><table class="table"><thead><tr><th class="first">When</th><th>Change</th><th>By</th><th>Reason</th></tr></thead><tbody>
      <?php foreach ($statusHistory as $h): ?><tr><td class="first nowrap"><?= e(fmt_dt($h['changed_at'])) ?></td><td><?= $h['from_status'] ? status_pill($h['from_status']) . ' → ' : '' ?><?= status_pill($h['to_status']) ?></td><td><?= user_display($h['user_name'], $h['user_active'] ?? 1) ?></td><td class="small"><?= e($h['reason'] ?? '') ?></td></tr><?php endforeach; ?>
    </tbody></table></div></div>
  </div>
  <div class="col-6 card">
    <div class="card-head"><h2>Audit trail</h2><a class="small" href="<?= e(url('/audit', ['record_type' => 'campaign', 'record_id' => $cid])) ?>">All</a></div>
    <div class="card-body tight"><div class="table-wrap"><table class="table"><thead><tr><th class="first">When</th><th>Action</th><th>By</th><th></th></tr></thead><tbody>
      <?php foreach ($audit as $h): ?><tr><td class="first nowrap"><?= e(fmt_dt($h['created_at'])) ?></td><td><code><?= e($h['action']) ?></code></td><td><?= user_display($h['user_name'] ?? 'System', $h['user_active'] ?? 1) ?></td><td class="actions"><a class="btn sm" href="<?= e(url('/audit/' . $h['id'])) ?>" data-panel data-panel-title="Change details">Diff</a></td></tr><?php endforeach; ?>
      <?php if (!$audit): ?><tr><td colspan="4" class="muted">No changes recorded.</td></tr><?php endif; ?>
    </tbody></table></div></div>
  </div>
</div>
