<?php
$d = $defaults;
$pctv = static fn($v) => rtrim(rtrim(number_format((float)$v * 100, 2, '.', ''), '0'), '.');
?>
<div class="page-head">
  <div class="desc">Plan each campaign with three scenarios, then submit the forecast for approval. The approved original is the baseline for expected-by-today. Use the Target Planner to work backwards from a meeting commitment.</div>
</div>
<nav class="tabs" data-tabs="planner" aria-label="Planner sections">
  <button type="button" data-tab="campaigns" class="<?= $tab === 'campaigns' ? 'active' : '' ?>">Campaign forecasts</button>
  <button type="button" data-tab="target" class="<?= $tab === 'target' ? 'active' : '' ?>">Target Planner (reverse forecast)</button>
</nav>

<section data-tab-panel="campaigns" data-group="planner" <?= $tab === 'campaigns' ? '' : 'hidden' ?>>
  <div class="card">
    <form class="table-toolbar" method="get" data-table-filters="#planner-table">
      <?php if (!empty($request->query['workspace'])): ?><input type="hidden" name="workspace" value="<?= e($request->query['workspace']) ?>"><?php endif; ?>
      <input type="search" name="q" value="<?= e($request->query['q'] ?? '') ?>" placeholder="Search campaign or workspace" aria-label="Search campaigns">
      <select name="forecast" aria-label="Forecast status">
        <option value="">Any forecast status</option>
        <?php foreach (['none' => 'No forecast yet', 'draft' => 'Draft', 'submitted' => 'Submitted', 'approved' => 'Approved'] as $k => $v): ?>
          <option value="<?= e($k) ?>" <?= ($request->query['forecast'] ?? '') === $k ? 'selected' : '' ?>><?= e($v) ?></option>
        <?php endforeach; ?>
      </select>
    </form>
    <?php if (!$page['rows']): ?>
      <?= component('empty_state', ['icon' => 'calculator', 'title' => 'No campaigns to plan', 'text' => 'Create a campaign first, or use the Target Planner to create a campaign plan from a meeting commitment.',
          'action' => '<a class="btn primary" href="' . e(url('/planner', ['tab' => 'target'])) . '">' . icon('target') . 'Open Target Planner</a>']) ?>
    <?php else: ?>
    <div class="table-wrap"><table class="table" id="planner-table">
      <thead><tr>
        <th class="first"><?= sort_link('name', 'Campaign', $page) ?></th><th><?= sort_link('workspace', 'Workspace', $page) ?></th><th>Campaign status</th>
        <th><?= sort_link('launch', 'Planned launch', $page) ?></th><th><?= sort_link('status', 'Forecast', $page) ?></th>
        <th class="num">Planned leads</th><th class="num"><?= tip('Eligible meetings', 'Baseline scenario of the latest version, for the workspace commitment type') ?></th><th></th>
      </tr></thead>
      <tbody>
      <?php foreach ($page['rows'] as $r): ?>
        <tr data-href="<?= e(url('/planner/' . $r['id'])) ?>">
          <td class="first"><a href="<?= e(url('/planner/' . $r['id'])) ?>"><?= e($r['name']) ?></a><?= $r['type'] === 'backup' ? ' ' . pill('Backup', 'purple', 'life-buoy') : '' ?></td>
          <td><?= e($r['workspace_name']) ?></td>
          <td><?= status_pill($r['status']) ?></td>
          <td class="nowrap"><?= e(fmt_date($r['planned_launch_date'])) ?></td>
          <td class="nowrap">
            <?php if (!$r['forecast_id']): ?><span class="muted">No forecast</span>
            <?php else: ?>v<?= (int)$r['version'] ?> <?= status_pill($r['forecast_status']) ?><?= (int)$r['has_original'] ? '' : ' <span class="muted small">no approved original</span>' ?><?php endif; ?>
          </td>
          <td class="num"><?= $r['forecast_id'] ? e(fmt_num($r['planned_unique_leads'])) : '—' ?></td>
          <td class="num"><?= $r['forecast_id'] ? e(fmt_meetings($r['eligible_meetings'])) . ' <span class="muted small">' . e($r['commitment_type']) . '</span>' . ((int)$r['capacity_limited'] ? ' ' . pill('Capacity-limited', 'amber') : '') : '—' ?></td>
          <td class="actions"><a class="btn sm" href="<?= e(url('/planner/' . $r['id'])) ?>"><?= icon('calculator') ?><?= $r['forecast_id'] ? 'Open plan' : 'Create forecast' ?></a></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
    <?= component('pagination', ['page' => $page]) ?>
    <?php endif; ?>
  </div>
</section>

<section data-tab-panel="target" data-group="planner" <?= $tab === 'target' ? '' : 'hidden' ?>>
  <form method="post" action="<?= e(url('/planner/reverse/create')) ?>" id="reverse-form" data-ajax class="grid">
    <?= csrf_field() ?>
    <div class="col-6 card">
      <div class="card-head"><h2>What do we need?</h2><?= placeholder_note() ?></div>
      <div class="card-body">
        <div class="form-grid">
          <?= field('number', 'required_meetings', 'Required meetings', '', ['required' => true, 'attrs' => 'min="0" step="0.1" placeholder="e.g. 10"']) ?>
          <?= field('select', 'target_type', 'Commitment type', 'booked', ['options' => ['booked' => 'Booked', 'attended' => 'Attended', 'qualified' => 'Qualified']]) ?>
          <?= field('pct', 'reply_rate', 'Reply rate', $d['reply_rate']) ?>
          <?= field('pct', 'positive_ratio', 'Positive ratio', $d['positive_ratio']) ?>
          <?= field('pct', 'booking_rate', 'Booking conversion', $d['booking_rate']) ?>
          <?= field('pct', 'attendance_rate', 'Attendance rate', $d['attendance_rate']) ?>
          <?= field('pct', 'qualification_rate', 'Qualification rate', $d['qualification_rate']) ?>
          <?= field('pct', 'lead_bounce_rate', 'Lead bounce rate', $d['lead_bounce_rate']) ?>
          <?= field('number', 'avg_touches', 'Avg. touches per lead', $d['avg_touches_per_lead'], ['attrs' => 'min="0" step="0.1"']) ?>
          <?= field('number', 'daily_emails_per_account', 'Emails per account per day', $d['daily_emails_per_account'], ['attrs' => 'min="0" step="1"']) ?>
          <?= field('number', 'available_sending_days', 'Available sending days', 20, ['attrs' => 'min="0" step="1"']) ?>
          <?= field('pct', 'utilisation', 'Utilisation', $d['utilisation']) ?>
          <?= field('number', 'available_leads', 'Available approved leads', 0, ['attrs' => 'min="0" step="1"']) ?>
          <?= field('number', 'available_accounts', 'Available accounts', 0, ['attrs' => 'min="0" step="1"']) ?>
        </div>
      </div>
    </div>
    <div class="col-6 card">
      <div class="card-head"><h2>What it takes</h2><span class="muted small">Leads, accounts and emails round up</span></div>
      <div class="card-body">
        <p class="muted" data-r-message>Enter the required meetings to see the plan.</p>
        <dl class="dl reverse-results" data-r-results hidden>
          <dt><?= tip('Booked meetings needed', 'Booked = required (booked), ÷ attendance (attended), ÷ attendance × qualification (qualified)') ?></dt><dd data-r="required_booked"></dd>
          <dt><?= tip('Positive replies needed', 'Booked ÷ booking conversion') ?></dt><dd data-r="required_positive"></dd>
          <dt><?= tip('Replies needed', 'Positive ÷ positive ratio') ?></dt><dd data-r="required_replies"></dd>
          <dt><?= tip('Reachable leads', 'Replies ÷ reply rate') ?></dt><dd data-r="required_reachable_ceil"></dd>
          <dt><?= tip('Unique leads to contact', 'Reachable ÷ (1 − lead bounce rate)') ?></dt><dd data-r="required_unique_ceil"></dd>
          <dt><?= tip('Emails', 'Unique leads × average touches') ?></dt><dd data-r="required_emails_ceil"></dd>
          <dt><?= tip('Daily capacity needed', 'Emails ÷ (available sending days × utilisation)') ?></dt><dd data-r="required_daily_capacity_ceil"></dd>
          <dt>Accounts needed</dt><dd data-r="required_accounts"></dd>
          <dt>Account shortfall</dt><dd data-r="account_shortfall"></dd>
          <dt>Lead shortfall</dt><dd data-r="lead_shortfall"></dd>
          <dt><?= tip('Duration with available accounts', 'Emails ÷ (available accounts × emails per account × utilisation)') ?></dt><dd data-r="est_duration_days"></dd>
        </dl>
      </div>
    </div>
    <div class="col-12 card">
      <div class="card-head"><h2>Create campaign plan from this</h2></div>
      <div class="card-body">
        <?php if (!$wsOptions): ?>
          <p class="muted">You need permission to create campaigns in at least one workspace.</p>
        <?php else: ?>
        <p class="muted small mb-8">Creates a new campaign (status Planning) and a draft forecast whose realistic scenario uses these leads, accounts and rates. Conservative and optimistic scenarios are derived from it.</p>
        <div class="form-grid">
          <?= field('select', 'workspace_id', 'Workspace', $request->query['workspace'] ?? '', ['options' => $wsOptions, 'placeholder' => 'Choose…', 'required' => true]) ?>
          <?= field('text', 'name', 'Campaign name', '', ['required' => true]) ?>
          <?= field('date', 'planned_launch_date', 'Planned launch', '', ['required' => true]) ?>
          <?= field('date', 'planned_end_date', 'Planned end', '', ['required' => true]) ?>
        </div>
        <div class="form-actions"><button class="btn primary" type="submit"><?= icon('rocket') ?>Create campaign plan from this</button></div>
        <?php endif; ?>
      </div>
    </div>
  </form>
</section>
