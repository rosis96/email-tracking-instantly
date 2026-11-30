<div class="page-head">
  <div class="desc">Every campaign across your workspaces. Health is projected eligible meetings ÷ the campaign target, cached and recalculated when data changes.</div>
  <a class="btn primary" href="<?= e(url('/campaigns/create', array_filter(['workspace' => $request->query['workspace'] ?? null]))) ?>" data-panel data-panel-title="New campaign"><?= icon('plus') ?>New campaign</a>
</div>
<div class="card">
  <form class="table-toolbar" method="get" data-table-filters="#c-list">
    <?php if (!empty($request->query['workspace'])): ?><input type="hidden" name="workspace" value="<?= e($request->query['workspace']) ?>"><?php endif; ?>
    <input type="search" name="q" value="<?= e($request->query['q'] ?? '') ?>" placeholder="Search campaign or workspace" aria-label="Search campaigns">
    <select name="status" aria-label="Status"><option value="">Any status</option><?php foreach (App\Services\CampaignService::STATUSES as $s): ?><option value="<?= e($s) ?>" <?= ($request->query['status'] ?? '') === $s ? 'selected' : '' ?>><?= e(humanize($s)) ?></option><?php endforeach; ?></select>
    <select name="type" aria-label="Type"><option value="">Any type</option><?php foreach (App\Services\CampaignService::TYPES as $s): ?><option value="<?= e($s) ?>" <?= ($request->query['type'] ?? '') === $s ? 'selected' : '' ?>><?= e(humanize($s)) ?></option><?php endforeach; ?></select>
    <select name="health" aria-label="Health"><option value="">Any health</option><?php foreach (App\Services\CampaignHealthService::LABELS as $k => $l): ?><option value="<?= e($k) ?>" <?= ($request->query['health'] ?? '') === $k ? 'selected' : '' ?>><?= e($l[0]) ?></option><?php endforeach; ?></select>
    <select name="manager" aria-label="Manager"><option value="">Any manager</option><?php foreach ($managers as $id => $n): ?><option value="<?= (int)$id ?>" <?= (string)($request->query['manager'] ?? '') === (string)$id ? 'selected' : '' ?>><?= e($n) ?></option><?php endforeach; ?></select>
    <select name="show" aria-label="Archived"><option value="current">Current</option><option value="archived" <?= ($request->query['show'] ?? '') === 'archived' ? 'selected' : '' ?>>Archived</option><option value="all" <?= ($request->query['show'] ?? '') === 'all' ? 'selected' : '' ?>>All</option></select>
    <span class="grow"></span>
    <a class="btn sm" href="<?= e(query_with(['export' => 'csv'])) ?>"><?= icon('download') ?>CSV</a>
  </form>
  <?php if (!$page['rows']): ?>
    <?= component('empty_state', ['icon' => 'send', 'title' => 'No campaigns match', 'text' => 'Create a campaign inside a workspace, then plan its forecast and allocate sending capacity.',
        'action' => '<a class="btn primary" href="' . e(url('/campaigns/create')) . '" data-panel data-panel-title="New campaign">' . icon('plus') . 'New campaign</a>']) ?>
  <?php else: ?>
  <div class="table-wrap"><table class="table" id="c-list">
    <thead><tr><th class="first"><?= sort_link('name', 'Campaign', $page) ?></th><th><?= sort_link('workspace', 'Workspace', $page) ?></th><th>Type</th><th><?= sort_link('status', 'Status', $page) ?></th><th>Manager</th><th><?= sort_link('launch', 'Launch', $page) ?></th><th><?= sort_link('end', 'End', $page) ?></th><th class="num"><?= sort_link('projected', 'Projected', $page) ?></th><th><?= sort_link('health', 'Health', $page) ?></th></tr></thead>
    <tbody>
    <?php foreach ($page['rows'] as $c): ?>
      <tr data-href="<?= e(url('/campaigns/' . $c['id'])) ?>">
        <td class="first"><a href="<?= e(url('/campaigns/' . $c['id'])) ?>"><?= e($c['name']) ?></a><?= $c['archived_at'] ? ' ' . pill('Archived', 'gray', 'archive') : '' ?></td>
        <td><?= e($c['workspace_name']) ?></td>
        <td><?= $c['type'] === 'backup' ? pill('Backup', 'purple', 'life-buoy') : e(humanize($c['type'])) ?></td>
        <td><?= status_pill($c['status']) ?></td>
        <td><?= user_display($c['manager_name'], $c['manager_active'] ?? 1) ?></td>
        <td class="nowrap"><?= e(fmt_date($c['actual_launch_date'] ?: $c['planned_launch_date'])) ?><?= $c['actual_launch_date'] || !$c['planned_launch_date'] ? '' : ' <span class="muted small">planned</span>' ?></td>
        <td class="nowrap"><?= e(fmt_date($c['actual_end_date'] ?: $c['planned_end_date'])) ?></td>
        <td class="num"><?= $c['projected_meetings'] === null ? '<span class="muted">—</span>' : e(fmt_meetings($c['projected_meetings'])) ?></td>
        <td><?= health_pill($c['health_status'] ?: 'insufficient_data', $c['health_reason']) ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?= component('pagination', ['page' => $page]) ?>
  <?php endif; ?>
</div>
