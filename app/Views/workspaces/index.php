<div class="page-head">
  <div class="desc">One workspace per client. Each has its own billing cycle, meeting commitment and source of truth for meetings.</div>
  <?php if (can('workspace.create')): ?><a class="btn primary" href="<?= e(url('/workspaces/create')) ?>" data-panel data-panel-title="New workspace"><?= icon('plus') ?>New workspace</a><?php endif; ?>
</div>
<div class="card">
  <form class="table-toolbar" method="get" data-table-filters="#ws-list">
    <input type="search" name="q" value="<?= e($request->query['q'] ?? '') ?>" placeholder="Search workspace or client" aria-label="Search workspaces">
    <select name="status" aria-label="Status"><option value="">Any status</option><?php foreach (App\Services\WorkspaceService::STATUSES as $s): ?><option value="<?= e($s) ?>" <?= ($request->query['status'] ?? '') === $s ? 'selected' : '' ?>><?= e(humanize($s)) ?></option><?php endforeach; ?></select>
    <select name="health" aria-label="Health"><option value="">Any health</option><?php foreach (App\Services\CampaignHealthService::LABELS as $k => $l): ?><option value="<?= e($k) ?>" <?= ($request->query['health'] ?? '') === $k ? 'selected' : '' ?>><?= e($l[0]) ?></option><?php endforeach; ?></select>
    <select name="manager" aria-label="Manager"><option value="">Any manager</option><?php foreach ($managers as $id => $n): ?><option value="<?= (int)$id ?>" <?= (string)($request->query['manager'] ?? '') === (string)$id ? 'selected' : '' ?>><?= e($n) ?></option><?php endforeach; ?></select>
    <select name="show" aria-label="Archived"><option value="current">Current</option><option value="archived" <?= ($request->query['show'] ?? '') === 'archived' ? 'selected' : '' ?>>Archived</option><option value="all" <?= ($request->query['show'] ?? '') === 'all' ? 'selected' : '' ?>>All</option></select>
    <span class="grow"></span>
    <a class="btn sm" href="<?= e(query_with(['export' => 'csv'])) ?>"><?= icon('download') ?>CSV</a>
  </form>
  <?php if (!$page['rows']): ?>
    <?= component('empty_state', ['icon' => 'briefcase', 'title' => 'No workspaces here', 'text' => 'Create a workspace for each client you run campaigns for. You can then set its meeting commitment, add inboxes, leads and campaigns.',
        'action' => can('workspace.create') ? '<a class="btn primary" href="' . e(url('/workspaces/create')) . '" data-panel data-panel-title="New workspace">' . icon('plus') . 'New workspace</a>' : '']) ?>
  <?php else: ?>
  <div class="table-wrap"><table class="table" id="ws-list">
    <thead><tr><th class="first"><?= sort_link('name', 'Workspace', $page) ?></th><th><?= sort_link('status', 'Status', $page) ?></th><th><?= sort_link('manager', 'Manager', $page) ?></th><th class="num">Active / total campaigns</th><th>Billing cycle</th><th>Meeting source</th><th class="num">Projected</th><th><?= sort_link('updated', 'Last data', $page) ?></th><th><?= sort_link('health', 'Health', $page) ?></th></tr></thead>
    <tbody>
    <?php foreach ($page['rows'] as $w): ?>
      <tr data-href="<?= e(url('/workspaces/' . $w['id'])) ?>">
        <td class="first"><a href="<?= e(url('/workspaces/' . $w['id'])) ?>"><?= e($w['name']) ?></a><?php if ($w['client_name']): ?><div class="muted small"><?= e($w['client_name']) ?></div><?php endif; ?></td>
        <td><?= $w['archived_at'] ? pill('Archived', 'gray', 'archive') : status_pill($w['status']) ?></td>
        <td><?= user_display($w['manager_name'], $w['manager_active'] ?? 1) ?></td>
        <td class="num"><?= (int)$w['active_campaigns'] ?> / <?= (int)$w['campaigns'] ?></td>
        <td><?= $w['billing_cycle_type'] === 'custom' ? 'Starts day ' . (int)$w['billing_cycle_anchor_day'] : 'Calendar month' ?></td>
        <td><?= e(humanize($w['meeting_source'])) ?></td>
        <td class="num"><?= $w['projected_meetings'] === null ? '<span class="muted">—</span>' : e(fmt_meetings($w['projected_meetings'])) ?></td>
        <td><?= $w['last_data_at'] ? e(fmt_date($w['last_data_at'])) : '<span class="muted">No data</span>' ?></td>
        <td><?= health_pill($w['health_status'], $w['health_reason']) ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?= component('pagination', ['page' => $page]) ?>
  <?php endif; ?>
</div>
