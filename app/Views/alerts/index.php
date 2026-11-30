<?php
use App\Services\AlertService;
$q = $request->query;
$status = $q['status'] ?? 'open_all';
?>
<div class="page-head">
  <div class="desc">Detected problems with real numbers, an owner and a deadline. Alerts are re-evaluated after related saves and when this page loads (every 10 minutes at most); conditions that no longer hold resolve automatically.
    <span class="muted small">Last evaluation: <?= e($lastRun ? rel_time((string)$lastRun) : 'never') ?>.</span></div>
  <?php if ($canEvaluate): ?><button class="btn" data-post="/alerts/evaluate<?= !empty($q['workspace']) ? '?workspace=' . (int)$q['workspace'] : '' ?>"><?= icon('rotate-ccw') ?>Run evaluation now</button><?php endif; ?>
</div>
<div class="kpis mb-16">
  <?= component('kpi_card', ['label' => 'Critical open', 'value' => (string)$counts['critical'], 'href' => query_with(['severity' => 'critical', 'status' => 'open_all', 'page' => null])]) ?>
  <?= component('kpi_card', ['label' => 'Warnings open', 'value' => (string)$counts['warning'], 'href' => query_with(['severity' => 'warning', 'status' => 'open_all', 'page' => null])]) ?>
  <?= component('kpi_card', ['label' => 'Info open', 'value' => (string)$counts['info'], 'href' => query_with(['severity' => 'info', 'status' => 'open_all', 'page' => null])]) ?>
</div>
<div class="card">
  <form class="table-toolbar" method="get" data-table-filters="#alerts-table">
    <?php foreach (['workspace', 'range', 'from', 'to'] as $k): if (!empty($q[$k])): ?><input type="hidden" name="<?= $k ?>" value="<?= e($q[$k]) ?>"><?php endif; endforeach; ?>
    <select name="status" aria-label="Status">
      <?php foreach (['open_all' => 'Open (all)', 'open' => 'Open', 'acknowledged' => 'Acknowledged', 'in_progress' => 'In progress', 'resolved' => 'Resolved', 'dismissed' => 'Dismissed', 'any' => 'Any status'] as $k => $v): ?>
        <option value="<?= $k ?>" <?= $status === $k ? 'selected' : '' ?>><?= $v ?></option>
      <?php endforeach; ?>
    </select>
    <select name="severity" aria-label="Severity"><option value="">Any severity</option><?php foreach (['critical', 'warning', 'info'] as $s): ?><option value="<?= $s ?>" <?= ($q['severity'] ?? '') === $s ? 'selected' : '' ?>><?= ucfirst($s) ?></option><?php endforeach; ?></select>
    <select name="type" aria-label="Type"><option value="">Any type</option><?php foreach (AlertService::TYPES as $k => $v): ?><option value="<?= e($k) ?>" <?= ($q['type'] ?? '') === $k ? 'selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?></select>
    <select name="owner" aria-label="Owner"><option value="">Any owner</option><option value="me" <?= ($q['owner'] ?? '') === 'me' ? 'selected' : '' ?>>Assigned to me</option><?php foreach ($users as $id => $n): ?><option value="<?= (int)$id ?>" <?= (string)($q['owner'] ?? '') === (string)$id ? 'selected' : '' ?>><?= e($n) ?></option><?php endforeach; ?></select>
    <span class="grow"></span>
    <a class="btn sm" href="<?= e(query_with(['export' => 'csv'])) ?>"><?= icon('download') ?>CSV</a>
  </form>
  <?php if (!$page['rows']): ?>
    <?= component('empty_state', ['icon' => 'circle-check', 'title' => $status === 'open_all' ? 'No open alerts' : 'No alerts match these filters', 'text' => 'Alerts appear when launches slip, capacity or leads run short, performance falls below plan, data goes stale or a backup should be activated.']) ?>
  <?php else: ?>
  <form id="bulk-form" method="post" action="<?= e(url('/alerts/bulk')) ?>" data-ajax>
    <?= csrf_field() ?>
    <div class="table-toolbar">
      <button type="submit" class="btn sm"><?= icon('check') ?>Acknowledge selected</button>
      <span class="muted small">Select open alerts to acknowledge them in one step.</span>
    </div>
  </form>
  <div class="table-wrap"><table class="table" id="alerts-table">
    <thead><tr>
      <th><input type="checkbox" aria-label="Select all" onclick="document.querySelectorAll('.alert-check').forEach(c=>c.checked=this.checked)"></th>
      <th class="first"><?= sort_link('severity', 'Severity', $page) ?></th><th>Alert</th><th><?= sort_link('workspace', 'Workspace', $page) ?></th><th>Owner</th><th>Status</th>
      <th><?= sort_link('deadline', 'Deadline', $page) ?></th><th><?= sort_link('detected', 'Last detected', $page) ?></th><th></th>
    </tr></thead>
    <tbody>
    <?php foreach ($page['rows'] as $a):
        $overdue = $a['resolution_deadline'] && in_array($a['status'], AlertService::OPEN_STATUSES, true) && $a['resolution_deadline'] < today(); ?>
      <tr>
        <td><?php if ($a['status'] === 'open'): ?><input type="checkbox" class="alert-check" name="ids[]" value="<?= (int)$a['id'] ?>" form="bulk-form" aria-label="Select alert <?= (int)$a['id'] ?>"><?php endif; ?></td>
        <td class="first"><?= severity_pill($a['severity']) ?></td>
        <td style="min-width:280px;white-space:normal">
          <a href="<?= e(url('/alerts/' . $a['id'])) ?>" data-panel data-panel-title="Alert details"><strong><?= e($a['title']) ?></strong></a>
          <div class="muted small"><?= e(mb_strimwidth((string)$a['description'], 0, 180, '…')) ?></div>
          <span class="tag"><?= e(AlertService::TYPES[$a['alert_type']] ?? $a['alert_type']) ?></span>
        </td>
        <td><?= e($a['workspace_name'] ?? '—') ?><?php if ($a['campaign_name']): ?><div class="muted small"><?= e($a['campaign_name']) ?></div><?php elseif ($a['batch_name']): ?><div class="muted small"><?= e($a['batch_name']) ?></div><?php endif; ?></td>
        <td><?= $a['owner_name'] ? user_display($a['owner_name'], $a['owner_active']) : '<span class="muted">Unassigned</span>' ?></td>
        <td><?= status_pill($a['status']) ?><?= (int)$a['auto_resolved'] ? ' <span class="muted small">auto</span>' : '' ?></td>
        <td class="nowrap"><?= e(fmt_date($a['resolution_deadline'])) ?><?= $overdue ? ' ' . pill('Overdue', 'red') : '' ?></td>
        <td class="nowrap"><?= e(rel_time($a['last_detected_at'])) ?></td>
        <td class="actions">
          <div class="dropdown" data-dropdown>
            <button class="btn sm ghost icon-only" type="button" data-toggle aria-label="Actions"><?= icon('ellipsis') ?></button>
            <div class="dropdown-menu">
              <a href="<?= e(url('/alerts/' . $a['id'])) ?>" data-panel data-panel-title="Alert details"><?= icon('eye') ?>Details</a>
              <?php if (in_array($a['status'], AlertService::OPEN_STATUSES, true)): ?>
                <?php if ($a['status'] === 'open'): ?><button type="button" data-post="/alerts/<?= (int)$a['id'] ?>/status" data-body='{"status":"acknowledged"}'><?= icon('check') ?>Acknowledge</button><?php endif; ?>
                <button type="button" data-post="/alerts/<?= (int)$a['id'] ?>/status" data-body='{"status":"resolved"}' data-confirm="Resolve this alert? Describe what was done." data-confirm-reason="1" data-confirm-reason-label="Resolution notes" data-confirm-ok="Resolve"><?= icon('circle-check') ?>Resolve…</button>
                <?php if (can('task.manage', (int)$a['workspace_id'])): ?><a href="<?= e(url('/alerts/' . $a['id'] . '/task')) ?>" data-panel data-panel-title="Create task from alert"><?= icon('list-checks') ?>Create task</a><?php endif; ?>
                <?php if (can('alert.dismiss', (int)$a['workspace_id'])): ?><button type="button" data-post="/alerts/<?= (int)$a['id'] ?>/status" data-body='{"status":"dismissed"}' data-confirm="Dismiss this alert? It stays dismissed for 7 days unless its severity increases." data-confirm-reason="1" data-confirm-ok="Dismiss"><?= icon('x') ?>Dismiss…</button><?php endif; ?>
              <?php endif; ?>
            </div>
          </div>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?= component('pagination', ['page' => $page]) ?>
  <?php endif; ?>
</div>
