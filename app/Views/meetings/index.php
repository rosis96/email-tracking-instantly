<?php
use App\Services\MeetingService;
$t = $totals;
$q = $request->query;
$n = static fn(string $k) => !empty($reportedAny[$k]) ? fmt_num($t[$k]) : 'Not reported';
?>
<div class="page-head">
  <div class="desc">Meetings for <?= $selected ? 'this workspace\'s' : 'each workspace\'s' ?> current reporting period. “Booked” counts in the period of the booking date; attended and qualified in the period of the scheduled date.</div>
  <?php if ($canCreate): ?><a class="btn primary" href="<?= e(url('/meetings/create', ['workspace' => $q['workspace'] ?? null])) ?>" data-panel data-panel-title="Record meeting"><?= icon('plus') ?>Record meeting</a><?php endif; ?>
</div>

<?php foreach (['individual' => 'Individual meeting records are the source of truth', 'aggregate' => 'Aggregate daily counts are the source of truth'] as $src => $label): if (!empty($sources[$src])): ?>
  <div class="banner <?= $src === 'individual' ? 'blue' : 'amber' ?>"><?= icon('info') ?><div><strong><?= e($label) ?></strong> for <?= e(implode(', ', array_slice($sources[$src], 0, 8))) ?><?= count($sources[$src]) > 8 ? ' and ' . (count($sources[$src]) - 8) . ' more' : '' ?>.
    <?= $src === 'individual' ? 'Daily meeting counts entered for these workspaces are ignored in reporting.' : 'Individual meeting records for these workspaces are kept but ignored in reporting.' ?></div></div>
<?php endif; endforeach; ?>

<div class="kpis">
  <?= component('kpi_card', ['label' => 'Booked', 'value' => $n('booked')]) ?>
  <?= component('kpi_card', ['label' => 'Upcoming', 'value' => !empty($reportedAny['upcoming']) ? fmt_num($t['upcoming']) : 'N/A', 'tip' => 'Scheduled today or later. Only known from individual meeting records.']) ?>
  <?= component('kpi_card', ['label' => 'Attended', 'value' => $n('attended')]) ?>
  <?= component('kpi_card', ['label' => 'No-shows', 'value' => $n('no_shows')]) ?>
  <?= component('kpi_card', ['label' => 'Cancelled', 'value' => $n('cancelled')]) ?>
  <?= component('kpi_card', ['label' => 'Qualified', 'value' => $n('qualified')]) ?>
  <?= component('kpi_card', ['label' => 'Unqualified', 'value' => $n('unqualified')]) ?>
  <?= component('kpi_card', ['label' => 'Attendance rate', 'value' => fmt_pct($t['attendance_rate']), 'tip' => \App\Services\MetricsService::FORMULAS['attendance_rate'] . '. Weighted across workspaces.']) ?>
  <?= component('kpi_card', ['label' => 'Qualification rate', 'value' => fmt_pct($t['qualification_rate']), 'tip' => \App\Services\MetricsService::FORMULAS['qualification_rate']]) ?>
  <?= component('kpi_card', ['label' => 'Remaining vs commitment', 'value' => $t['commitment'] ? number_format($t['remaining'], 0) : 'No commitment', 'sub' => $t['commitment'] ? 'of ' . number_format($t['commitment']) : null, 'tip' => 'Σ commitments − Σ eligible meetings delivered (each workspace uses its commitment type).']) ?>
</div>

<?php if (count($perWs) > 1): ?>
<div class="card mt-16">
  <div class="card-head"><h2>By workspace</h2></div>
  <div class="table-wrap"><table class="table">
    <thead><tr><th class="first">Workspace</th><th>Period</th><th>Source</th><th class="num">Commitment</th><th class="num">Booked</th><th class="num">Attended</th><th class="num">Qualified</th><th class="num">Eligible delivered</th><th class="num">Attendance</th></tr></thead>
    <tbody>
    <?php foreach ($perWs as $r): $c = $r['counts']; ?>
      <tr data-href="<?= e(url('/meetings', ['workspace' => $r['ws']['id']])) ?>">
        <td class="first"><?= e($r['ws']['name']) ?></td>
        <td class="nowrap"><?= e($r['period']['label'] ?? '—') ?></td>
        <td><?= pill(ucfirst($r['ws']['meeting_source']), $r['ws']['meeting_source'] === 'individual' ? 'blue' : 'gray') ?></td>
        <td class="num"><?= $r['commitment'] ? e(number_format((int)$r['commitment']['meeting_commitment'])) . ' <span class="muted small">' . e($r['commitment']['commitment_type']) . '</span>' : '<span class="muted">Not set</span>' ?></td>
        <td class="num"><?= e(fmt_num($c['booked'])) ?></td>
        <td class="num"><?= e(fmt_num($c['attended'])) ?></td>
        <td class="num"><?= e(fmt_num($c['qualified'])) ?></td>
        <td class="num"><?= e(fmt_num($r['eligible'])) ?></td>
        <td class="num"><?= e(fmt_pct(\App\Helpers\Num::safeDiv($c['attended'], $c['due']))) ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
</div>
<?php endif; ?>

<div class="card mt-16">
  <div class="card-head"><h2>Meeting records</h2></div>
  <form class="table-toolbar" method="get" data-table-filters="#meetings-table">
    <?php foreach (['workspace', 'range', 'from', 'to'] as $k): if (!empty($q[$k])): ?><input type="hidden" name="<?= $k ?>" value="<?= e($q[$k]) ?>"><?php endif; endforeach; ?>
    <input type="search" name="q" value="<?= e($q['q'] ?? '') ?>" placeholder="Search prospect or company" aria-label="Search meetings">
    <select name="campaign" aria-label="Campaign"><option value="">All campaigns</option><?php foreach ($campaigns as $id => $name): ?><option value="<?= (int)$id ?>" <?= (string)($q['campaign'] ?? '') === (string)$id ? 'selected' : '' ?>><?= e($name) ?></option><?php endforeach; ?></select>
    <select name="status" aria-label="Status"><option value="">Any status</option><?php foreach (MeetingService::STATUSES as $s): ?><option value="<?= $s ?>" <?= ($q['status'] ?? '') === $s ? 'selected' : '' ?>><?= e(humanize($s)) ?></option><?php endforeach; ?></select>
    <span class="grow"></span>
    <a class="btn sm" href="<?= e(query_with(['export' => 'csv'])) ?>"><?= icon('download') ?>CSV</a>
  </form>
  <?php if (!$page['rows']): ?>
    <?= component('empty_state', ['icon' => 'calendar-check', 'title' => 'No meeting records', 'text' => empty($sources['individual']) ? 'Workspaces shown here use aggregate daily counts, so individual records are optional. Switch a workspace to individual records in its settings to track each meeting.' : 'Record each booked meeting so attendance, reschedules and qualification are tracked.']) ?>
  <?php else: ?>
  <div class="table-wrap"><table class="table" id="meetings-table">
    <thead><tr><th class="first"><?= sort_link('prospect', 'Prospect', $page) ?></th><th>Campaign</th><th><?= sort_link('booking', 'Booked on', $page) ?></th><th><?= sort_link('scheduled', 'Scheduled', $page) ?></th><th><?= sort_link('status', 'Status', $page) ?></th><th>Qualification</th><th>Owner</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($page['rows'] as $m): $manage = can('meeting.manage', (int)$m['workspace_id']); $indiv = $m['meeting_source'] === 'individual'; ?>
      <tr>
        <td class="first"><strong><?= e($m['prospect_name']) ?></strong><div class="muted small"><?= e(trim(($m['prospect_title'] ?? '') . ($m['prospect_company'] ? ' · ' . $m['prospect_company'] : ''), ' ·')) ?></div></td>
        <td><?= e($m['campaign_name']) ?><div class="muted small"><?= e($m['workspace_name']) ?><?= $indiv ? '' : ' · ignored (aggregate source)' ?></div></td>
        <td class="nowrap"><?= e(fmt_date($m['booking_date'])) ?></td>
        <td class="nowrap"><?= e(fmt_date($m['scheduled_date'])) ?><?= (int)$m['reschedule_count'] ? ' <span class="tag">↻ ' . (int)$m['reschedule_count'] . '</span>' : '' ?></td>
        <td><?= status_pill($m['status']) ?></td>
        <td><?= status_pill($m['qualification']) ?></td>
        <td><?= $m['owner_name'] ? user_display($m['owner_name'], $m['owner_active']) : '—' ?></td>
        <td class="actions">
          <?php if ($manage): ?>
            <?php if ($indiv && in_array($m['status'], ['booked', 'scheduled', 'rescheduled'], true)): ?>
              <button class="btn sm" data-post="/meetings/<?= (int)$m['id'] ?>" data-body='{"quick":"1","status":"attended"}'>Attended</button>
              <button class="btn sm" data-post="/meetings/<?= (int)$m['id'] ?>" data-body='{"quick":"1","status":"no_show"}'>No-show</button>
            <?php elseif ($indiv && $m['status'] === 'attended' && $m['qualification'] === 'pending'): ?>
              <button class="btn sm" data-post="/meetings/<?= (int)$m['id'] ?>" data-body='{"quick":"1","qualification":"qualified"}'>Qualified</button>
              <button class="btn sm" data-post="/meetings/<?= (int)$m['id'] ?>" data-body='{"quick":"1","qualification":"unqualified"}'>Unqualified</button>
            <?php endif; ?>
            <a class="btn sm ghost" href="<?= e(url('/meetings/' . $m['id'] . '/edit')) ?>" data-panel data-panel-title="Edit meeting"><?= icon('pencil') ?>Edit</a>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?= component('pagination', ['page' => $page]) ?>
  <?php endif; ?>
</div>
