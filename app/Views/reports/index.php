<?php
use App\Services\MetricsService;
use App\Services\ReportingService;
$q = $request->query;
$rows = $result['rows'];
$tot = $result['total'];
$cell = static fn($v) => e(fmt_num($v));
?>
<div class="page-head">
  <div class="desc">Compare performance across months, campaigns, industries, segments, geographies, messaging, providers, primary vs backup and managers for <strong><?= e($range['label']) ?></strong> (<?= e(fmt_date($range['from'])) ?> – <?= e(fmt_date($range['to'])) ?>; change it in the header). Every aggregate is weighted (Σ numerators ÷ Σ denominators). Archived workspaces and campaigns are included.</div>
</div>

<div class="card">
  <form class="table-toolbar" method="get">
    <?php foreach (['workspace', 'range', 'from', 'to'] as $k): if (!empty($q[$k])): ?><input type="hidden" name="<?= $k ?>" value="<?= e($q[$k]) ?>"><?php endif; endforeach; ?>
    <label for="dim" class="muted small">Compare by</label>
    <select id="dim" name="dimension" data-autosubmit style="width:auto">
      <?php foreach (ReportingService::DIMENSIONS as $k => [$label]): ?><option value="<?= e($k) ?>" <?= $dim === $k ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
    </select>
    <span class="grow"></span>
    <a class="btn sm" href="<?= e(query_with(['export' => 'csv'])) ?>"><?= icon('download') ?>CSV</a>
  </form>
  <?php if (!$rows): ?>
    <?= component('empty_state', ['icon' => 'chart-column', 'title' => 'No daily data in this range', 'text' => 'Reports are built from daily updates. Pick a wider date range in the header or enter daily performance first.']) ?>
  <?php else: ?>
  <div class="table-wrap"><table class="table report-table">
    <thead><tr>
      <th class="first"><?= e($result['label']) ?></th><th class="num">Campaigns</th><th class="num">Emails sent</th><th class="num">Leads contacted</th><th class="num">Replies</th><th class="num">Positive</th>
      <th class="num">Booked</th><th class="num">Attended</th><th class="num">Qualified</th>
      <th class="num"><?= tip('Reply rate', MetricsService::FORMULAS['reply_rate'] . '. Period activity ratio: replies in the range may come from leads contacted before it.') ?></th>
      <th class="num"><?= tip('Positive ratio', MetricsService::FORMULAS['positive_ratio']) ?></th>
      <th class="num"><?= tip('Booking conv.', MetricsService::FORMULAS['booking_conversion']) ?></th>
      <th class="num"><?= tip('Bounce', MetricsService::FORMULAS['email_bounce_rate']) ?></th>
    </tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
      <tr>
        <td class="first"><?= e($dim === 'type' ? humanize($r['dim']) : $r['dim']) ?></td>
        <td class="num"><?= (int)$r['campaigns'] ?></td>
        <td class="num"><?= $cell($r['total_emails_sent']) ?></td>
        <td class="num"><?= $cell($r['unique_leads_contacted']) ?></td>
        <td class="num"><?= $cell($r['unique_leads_replied']) ?></td>
        <td class="num"><?= $cell($r['positive_replies']) ?></td>
        <td class="num"><?= $cell($r['meetings_booked']) ?></td>
        <td class="num"><?= $cell($r['meetings_attended']) ?></td>
        <td class="num"><?= $cell($r['meetings_qualified']) ?></td>
        <td class="num"><?= e(fmt_pct($r['reply_rate'])) ?></td>
        <td class="num"><?= e(fmt_pct($r['positive_ratio'])) ?></td>
        <td class="num"><?= e(fmt_pct($r['booking_conversion'])) ?></td>
        <td class="num"><?= e(fmt_pct($r['email_bounce_rate'])) ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
    <tfoot><tr>
      <td class="first">Total (weighted)</td><td class="num"></td>
      <td class="num"><?= $cell($tot['total_emails_sent']) ?></td><td class="num"><?= $cell($tot['unique_leads_contacted']) ?></td><td class="num"><?= $cell($tot['unique_leads_replied']) ?></td>
      <td class="num"><?= $cell($tot['positive_replies']) ?></td><td class="num"><?= $cell($tot['meetings_booked']) ?></td><td class="num"><?= $cell($tot['meetings_attended']) ?></td><td class="num"><?= $cell($tot['meetings_qualified']) ?></td>
      <td class="num"><?= e(fmt_pct($tot['reply_rate'])) ?></td><td class="num"><?= e(fmt_pct($tot['positive_ratio'])) ?></td><td class="num"><?= e(fmt_pct($tot['booking_conversion'])) ?></td><td class="num"><?= e(fmt_pct($tot['email_bounce_rate'])) ?></td>
    </tr></tfoot>
  </table></div>
  <p class="muted small" style="padding:8px 16px">Meeting columns here use aggregate daily counts for every workspace (the only source that can be grouped by these dimensions). Workspace reports below use each workspace's source of truth.</p>
  <?php endif; ?>
</div>

<div class="card mt-16">
  <div class="card-head"><h2>Workspace reports</h2></div>
  <?php if (!$workspaces): ?>
    <?= component('empty_state', ['icon' => 'briefcase', 'title' => 'No workspaces', 'text' => 'Workspace reports appear once you have workspaces.']) ?>
  <?php else: ?>
  <div class="table-wrap"><table class="table">
    <thead><tr><th class="first">Workspace</th><th>Status</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($workspaces as $w): ?>
      <tr>
        <td class="first"><a href="<?= e(url('/reports/workspace/' . $w['id'])) ?>"><?= e($w['name']) ?></a></td>
        <td><?= $w['archived_at'] ? pill('Archived', 'gray') : status_pill($w['status']) ?></td>
        <td class="actions"><a class="btn sm" href="<?= e(url('/reports/workspace/' . $w['id'])) ?>"><?= icon('file-text') ?>Report</a> <a class="btn sm ghost" href="<?= e(url('/reports/workspace/' . $w['id'] . '/print')) ?>"><?= icon('printer') ?>Print</a></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</div>
