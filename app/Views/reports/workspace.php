<?php
use App\Services\MetricsService;
$a = $r['analysis'];
$s = $a['sums'] ?? [];
$d = $a['derived'] ?? [];
$m = $a['meetings'] ?? [];
$n = static fn($v) => e(fmt_num($v));
$periodOpts = [];
foreach ($periods as $p) { $periodOpts[$p['id']] = $p['label']; }
$commit = $a['commitment_value'];
?>
<?php if ($print): ?>
  <link rel="stylesheet" href="<?= e(asset('css/reports.css')) ?>">
  <h1><?= e($ws['name']) ?> — client report</h1>
  <p class="muted"><?= e($period['label']) ?> (<?= e(fmt_date($period['period_start'])) ?> – <?= e(fmt_date($period['period_end'])) ?>)</p>
<?php else: ?>
  <div class="page-head">
    <div class="desc">Everything tracked for <?= e($ws['name']) ?> in one reporting period. The original specification's report field list (section 25) wasn't available, so this report covers every field the app tracks.</div>
    <form method="get" class="row no-print">
      <label for="period" class="sr-only">Period</label>
      <select id="period" name="period" data-autosubmit style="width:auto"><?php foreach ($periodOpts as $id => $l): ?><option value="<?= (int)$id ?>" <?= (int)$id === (int)$period['id'] ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select>
      <a class="btn" href="<?= e(url('/reports/workspace/' . $ws['id'] . '/print', ['period' => $period['id']])) ?>"><?= icon('printer') ?>Print</a>
    </form>
  </div>
<?php endif; ?>

<div class="card report-section">
  <div class="card-head"><h2>Summary</h2><?= health_pill($a['health'], $a['worst_reason']) ?></div>
  <div class="card-body">
    <dl class="dl report-dl">
      <dt>Client</dt><dd><?= e($ws['client_name'] ?: $ws['name']) ?><?= $ws['archived_at'] ? ' ' . pill('Archived', 'gray') : '' ?></dd>
      <dt>Campaign manager</dt><dd><?= e($ws['manager_name'] ?? '—') ?></dd>
      <dt>Period</dt><dd><?= e(fmt_date($period['period_start'])) ?> – <?= e(fmt_date($period['period_end'])) ?> (<?= e($ws['billing_cycle_type'] === 'custom' ? 'custom cycle, day ' . (int)$ws['billing_cycle_anchor_day'] : 'calendar month') ?>)</dd>
      <dt>Commitment</dt><dd><?= $commit !== null ? e(number_format($commit)) . ' ' . e($a['commitment_type']) . ' meetings' : 'Not set' ?><?= $a['commitment']['internal_target'] ?? null ? ' · internal target ' . e(number_format((int)$a['commitment']['internal_target'])) : '' ?></dd>
      <dt>Delivered (<?= e($a['commitment_type']) ?>)</dt><dd><strong><?= e(number_format((float)$a['delivered'])) ?></strong><?= $commit ? ' (' . e(fmt_pct($a['delivered'] / $commit, 0)) . ' of commitment)' : '' ?></dd>
      <dt>Projected</dt><dd><?= $a['projected'] === null ? 'Insufficient data for a reliable projection' : e(fmt_meetings($a['projected'])) . ' · estimate, not a guarantee' ?></dd>
      <dt>Shortfall</dt><dd><?= $a['shortfall'] === null ? '—' : e(number_format($a['shortfall'], 1)) ?></dd>
      <dt>Meeting source</dt><dd><?= $ws['meeting_source'] === 'individual' ? 'Individual meeting records (aggregate daily counts ignored)' : 'Aggregate daily counts (individual records ignored)' ?></dd>
      <dt>Last daily data</dt><dd><?= e(fmt_date($a['last_data_date'], 'No data')) ?></dd>
    </dl>
    <?php if ($a['worst_reason']): ?><p class="mt-8 muted"><?= e($a['worst_reason']) ?></p><?php endif; ?>
    <?php if ($commit): ?><div class="mt-8"><?= progress_bar($a['delivered'] / $commit, $a['elapsed_share'], 'green', true, 'Delivered vs commitment') ?></div>
      <div class="progress-meta"><span>Delivered <?= e(number_format((float)$a['delivered'])) ?></span><span>Expected by today <?= e($a['expected_by_today'] === null ? 'N/A' : number_format($a['expected_by_today'], 1)) ?></span><span>Commitment <?= e(number_format($commit)) ?></span></div><?php endif; ?>
  </div>
</div>

<div class="grid mt-16">
  <div class="col-6 card report-section">
    <div class="card-head"><h3>Plan vs. actual</h3></div>
    <div class="card-body tight"><table class="table">
      <thead><tr><th class="first">Metric</th><th class="num">Planned</th><th class="num">Actual</th></tr></thead>
      <tbody>
        <tr><td class="first">Emails sent</td><td class="num"><?= e(number_format($plannedEmails)) ?></td><td class="num"><?= $n($s['total_emails_sent'] ?? null) ?></td></tr>
        <tr><td class="first">Meetings booked</td><td class="num"><?= e(number_format($plannedMeetings, 1)) ?></td><td class="num"><?= $n($m['booked'] ?? null) ?></td></tr>
        <tr><td class="first">Leads contacted</td><td class="num">—</td><td class="num"><?= $n($s['unique_leads_contacted'] ?? null) ?></td></tr>
        <tr><td class="first">Reachable leads</td><td class="num">—</td><td class="num"><?= e(fmt_num($d['reachable_contacted'] ?? null)) ?></td></tr>
      </tbody></table>
      <p class="muted small" style="padding:8px 12px">Planned = baseline forecasts spread over each campaign's sending days inside the period.</p></div>
  </div>
  <div class="col-6 card report-section">
    <div class="card-head"><h3>Funnel (weighted)</h3></div>
    <div class="card-body"><dl class="dl">
      <dt>Replies</dt><dd><?= $n($s['unique_leads_replied'] ?? null) ?></dd>
      <dt>Positive replies</dt><dd><?= $n($s['positive_replies'] ?? null) ?></dd>
      <dt><?= tip('Reply rate', MetricsService::FORMULAS['reply_rate'] . ' (period activity ratio)') ?></dt><dd><?= e(fmt_pct($d['reply_rate'] ?? null)) ?></dd>
      <dt><?= tip('Positive ratio', MetricsService::FORMULAS['positive_ratio']) ?></dt><dd><?= e(fmt_pct($d['positive_ratio'] ?? null)) ?></dd>
      <dt><?= tip('Positive reply rate', MetricsService::FORMULAS['positive_reply_rate']) ?></dt><dd><?= e(fmt_pct($d['positive_reply_rate'] ?? null)) ?></dd>
      <dt><?= tip('Booking conversion', MetricsService::FORMULAS['booking_conversion']) ?></dt><dd><?= e(fmt_pct($d['booking_conversion'] ?? null)) ?></dd>
      <dt><?= tip('Email bounce rate', MetricsService::FORMULAS['email_bounce_rate']) ?></dt><dd><?= e(fmt_pct($d['email_bounce_rate'] ?? null)) ?></dd>
      <dt>Booked / attended / qualified</dt><dd><?= $n($m['booked'] ?? null) ?> / <?= $n($m['attended'] ?? null) ?> / <?= $n($m['qualified'] ?? null) ?></dd>
      <dt>No-shows / cancelled</dt><dd><?= $n($m['no_shows'] ?? null) ?> / <?= $n($m['cancelled'] ?? null) ?></dd>
      <dt><?= tip('Attendance rate', MetricsService::FORMULAS['attendance_rate']) ?></dt><dd><?= e(fmt_pct($d['attendance_rate'] ?? null)) ?></dd>
      <dt><?= tip('Qualification rate', MetricsService::FORMULAS['qualification_rate']) ?></dt><dd><?= e(fmt_pct($d['qualification_rate'] ?? null)) ?></dd>
    </dl></div>
  </div>
</div>

<div class="card mt-16 report-section">
  <div class="card-head"><h3>Campaigns in this period</h3></div>
  <?php if (!$r['perCampaign']): ?>
    <?= component('empty_state', ['icon' => 'send', 'title' => 'No campaign activity', 'text' => 'No campaign had daily data or was active in this period.']) ?>
  <?php else: ?>
  <div class="table-wrap"><table class="table">
    <thead><tr><th class="first">Campaign</th><th>Type</th><th>Status</th><th class="num">Emails</th><th class="num">Contacted</th><th class="num">Replies</th><th class="num">Reply rate</th><th class="num">Positive</th><th class="num">Booked</th><th class="num">Attended</th><th class="num">Qualified</th><th>Reported</th></tr></thead>
    <tbody>
    <?php foreach ($r['perCampaign'] as $pc): $c = $pc['campaign']; $ps = $pc['sums']; ?>
      <tr>
        <td class="first"><?= $print ? e($c['name']) : '<a href="' . e(url('/campaigns/' . $c['id'])) . '">' . e($c['name']) . '</a>' ?></td>
        <td><?= $c['type'] === 'backup' ? pill('Backup', 'purple') : e(humanize($c['type'])) ?></td>
        <td><?= status_pill($c['status']) ?></td>
        <td class="num"><?= $n($ps['total_emails_sent']) ?></td>
        <td class="num"><?= $n($ps['unique_leads_contacted']) ?></td>
        <td class="num"><?= $n($ps['unique_leads_replied']) ?></td>
        <td class="num"><?= e(fmt_pct($pc['derived']['reply_rate'])) ?></td>
        <td class="num"><?= $n($ps['positive_replies']) ?></td>
        <td class="num"><?= $n($pc['meetings']['booked']) ?></td>
        <td class="num"><?= $n($pc['meetings']['attended']) ?></td>
        <td class="num"><?= $n($pc['meetings']['qualified']) ?></td>
        <td class="small muted nowrap"><?= (int)$pc['rows'] ?> day rows</td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</div>

<div class="grid mt-16">
  <div class="col-6 card report-section">
    <div class="card-head"><h3>Capacity today &amp; lead inventory</h3></div>
    <div class="card-body"><dl class="dl">
      <dt>Usable daily capacity</dt><dd><?= e(number_format($r['capacity']['usable'])) ?> emails</dd>
      <dt>Allocated / reserved / free</dt><dd><?= e(number_format($r['capacity']['allocated'])) ?> / <?= e(number_format($r['capacity']['reserved'])) ?> / <?= e(number_format($r['capacity']['free'])) ?></dd>
      <dt>Active / warming accounts</dt><dd><?= e(number_format($r['capacity']['active_accounts'])) ?> / <?= e(number_format($r['capacity']['warming_accounts'])) ?></dd>
      <dt>Lead batches</dt><dd><?= (int)$r['leads']['batches'] ?></dd>
      <dt>Required / approved</dt><dd><?= e(number_format((int)$r['leads']['required'])) ?> / <?= e(number_format((int)$r['leads']['approved'])) ?></dd>
      <dt>Enriched / uploaded / started</dt><dd><?= e(number_format((int)$r['leads']['enriched'])) ?> / <?= e(number_format((int)$r['leads']['uploaded'])) ?> / <?= e(number_format((int)$r['leads']['started'])) ?></dd>
    </dl><p class="muted small mt-8">Stages overlap and are never summed.</p></div>
  </div>
  <div class="col-6 card report-section">
    <div class="card-head"><h3>Commitment history</h3></div>
    <div class="card-body">
      <?php if (!$r['targets']): ?><p class="muted">No commitment set for this period.</p><?php else: ?>
      <ul class="checks">
        <?php foreach ($r['targets'] as $t): ?><li><span><strong><?= e(number_format((int)$t['meeting_commitment'])) ?> <?= e($t['commitment_type']) ?></strong> from <?= e(fmt_date($t['effective_from'])) ?> <span class="muted small">— set by <?= e($t['set_by_name'] ?? '—') ?> <?= e(fmt_dt($t['created_at'])) ?><?= $t['reason'] ? ': ' . e($t['reason']) : '' ?></span></span></li><?php endforeach; ?>
      </ul><?php endif; ?>
    </div>
  </div>
</div>

<div class="grid mt-16">
  <div class="col-6 card report-section">
    <div class="card-head"><h3>Backup campaigns</h3></div>
    <div class="card-body">
      <?php if (!$r['backups']): ?><p class="muted">No backup campaigns.</p><?php else: ?>
      <ul class="checks"><?php foreach ($r['backups'] as $b): ?><li><?= pill(humanize($b['backup_status']), 'purple', 'life-buoy') ?> <span><?= e($b['name']) ?> · <?= e(fmt_pct($b['readiness'], 0)) ?> ready<?= $b['activated_at'] ? ' · activated ' . e(fmt_date($b['activated_at'])) : '' ?></span></li><?php endforeach; ?></ul>
      <?php endif; ?>
    </div>
  </div>
  <div class="col-6 card report-section">
    <div class="card-head"><h3>Alerts during the period</h3></div>
    <div class="card-body">
      <?php if (!$r['alerts']): ?><p class="muted">No alerts in this period.</p><?php else: ?>
      <ul class="checks"><?php foreach ($r['alerts'] as $al): ?><li><?= severity_pill($al['severity']) ?> <span><?= e($al['title']) ?> <span class="muted small">— <?= e(humanize($al['status'])) ?></span></span></li><?php endforeach; ?></ul>
      <?php endif; ?>
    </div>
  </div>
</div>

<div class="card mt-16 report-section">
  <div class="card-head"><h3>Issues, observations and actions</h3></div>
  <div class="card-body">
    <?php if (!$r['notes']): ?><p class="muted">No notes were recorded with daily updates in this period.</p><?php else: ?>
    <?php foreach ($r['notes'] as $nt): ?>
      <div class="report-note">
        <div class="muted small"><?= e(fmt_date($nt['reporting_date'])) ?> · <?= e($nt['campaign_name']) ?></div>
        <?php foreach (['deliverability_issues' => 'Deliverability', 'infrastructure_issues' => 'Infrastructure', 'lead_quality_issues' => 'Lead quality', 'messaging_issues' => 'Messaging', 'observations' => 'Observations', 'actions_taken' => 'Actions taken', 'next_actions' => 'Next actions'] as $k => $l): if (!empty($nt[$k])): ?>
          <div><strong><?= e($l) ?>:</strong> <?= e($nt[$k]) ?></div>
        <?php endif; endforeach; ?>
      </div>
    <?php endforeach; ?>
    <?php endif; ?>
  </div>
</div>
