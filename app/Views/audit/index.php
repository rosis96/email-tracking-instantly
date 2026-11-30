<div class="page-head"><div class="desc">Every important change, insert-only. <?= can('admin.audit_full') ? 'You see all records.' : 'You see records in your workspaces.' ?></div></div>
<div class="card">
  <form class="table-toolbar" method="get" data-table-filters="#audit-table">
    <?php if (!empty($request->query['workspace'])): ?><input type="hidden" name="workspace" value="<?= e($request->query['workspace']) ?>"><?php endif; ?>
    <input type="search" name="action" value="<?= e($request->query['action'] ?? '') ?>" placeholder="Action starts with… (e.g. campaign.)" aria-label="Filter by action">
    <select name="record_type" aria-label="Record type"><option value="">All record types</option><?php foreach ($types as $t): ?><option value="<?= e($t) ?>" <?= ($request->query['record_type'] ?? '') === $t ? 'selected' : '' ?>><?= e(humanize($t)) ?></option><?php endforeach; ?></select>
    <select name="user" aria-label="User"><option value="">All users</option><?php foreach ($users as $id => $n): ?><option value="<?= (int)$id ?>" <?= (string)($request->query['user'] ?? '') === (string)$id ? 'selected' : '' ?>><?= e($n) ?></option><?php endforeach; ?></select>
    <input type="date" name="from" value="<?= e($request->query['from'] ?? '') ?>" aria-label="From">
    <input type="date" name="to" value="<?= e($request->query['to'] ?? '') ?>" aria-label="To">
    <span class="grow"></span>
    <a class="btn sm" href="<?= e(query_with(['export' => 'csv'])) ?>"><?= icon('download') ?>CSV</a>
  </form>
  <?php if (!$page['rows']): ?>
    <div class="empty"><?= icon('scroll-text') ?><h3>No activity matches</h3><p>Changes appear here as people create and edit records.</p></div>
  <?php else: ?>
  <div class="table-wrap"><table class="table" id="audit-table">
    <thead><tr><th class="first"><?= sort_link('when', 'When', $page) ?></th><th><?= sort_link('user', 'User', $page) ?></th><th><?= sort_link('action', 'Action', $page) ?></th><th>Record</th><th>Workspace</th><th>Reason</th><th></th></tr></thead>
    <tbody>
      <?php foreach ($page['rows'] as $a): ?>
        <tr>
          <td class="first nowrap" title="<?= e($a['created_at']) ?> UTC"><?= e(fmt_dt($a['created_at'])) ?></td>
          <td><?= user_display($a['user_name'] ?? 'System', $a['user_active'] ?? 1) ?></td>
          <td><code><?= e($a['action']) ?></code></td>
          <td><?= e(humanize($a['record_type'])) ?><?= $a['record_id'] ? ' #' . (int)$a['record_id'] : '' ?></td>
          <td><?= e($a['workspace_name'] ?? '—') ?></td>
          <td><?= e(mb_strimwidth((string)$a['reason'], 0, 60, '…')) ?></td>
          <td class="actions"><a class="btn sm" href="<?= e(url('/audit/' . $a['id'])) ?>" data-panel data-panel-title="Change details"><?= icon('eye') ?>Diff</a></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table></div>
  <?= component('pagination', ['page' => $page]) ?>
  <?php endif; ?>
</div>
