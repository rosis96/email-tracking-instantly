<?php $q = $request->query; ?>
<div class="page-head">
  <div class="desc">Follow-ups created from alerts or by managers. Everyone can update the status of tasks assigned to them.</div>
  <?php if ($canCreate): ?><a class="btn primary" href="<?= e(url('/tasks/create', ['workspace' => $q['workspace'] ?? null])) ?>" data-panel data-panel-title="New task"><?= icon('plus') ?>New task</a><?php endif; ?>
</div>
<nav class="tabs">
  <a href="<?= e(query_with(['scope' => 'mine', 'page' => null])) ?>" class="<?= $mine ? 'active' : '' ?>">My tasks</a>
  <a href="<?= e(query_with(['scope' => 'all', 'page' => null])) ?>" class="<?= !$mine ? 'active' : '' ?>">All tasks</a>
</nav>
<div class="card">
  <form class="table-toolbar" method="get" data-table-filters="#tasks-table">
    <?php foreach (['workspace', 'scope'] as $k): if (!empty($q[$k])): ?><input type="hidden" name="<?= $k ?>" value="<?= e($q[$k]) ?>"><?php endif; endforeach; ?>
    <select name="status" aria-label="Status">
      <?php foreach (['active' => 'Open + in progress', 'open' => 'Open', 'in_progress' => 'In progress', 'done' => 'Done', 'cancelled' => 'Cancelled', 'any' => 'Any status'] as $k => $v): ?>
        <option value="<?= $k ?>" <?= $status === $k ? 'selected' : '' ?>><?= $v ?></option>
      <?php endforeach; ?>
    </select>
  </form>
  <?php if (!$page['rows']): ?>
    <?= component('empty_state', ['icon' => 'list-checks', 'title' => $mine ? 'No tasks assigned to you' : 'No tasks match', 'text' => 'Create tasks from alerts so every fix has an owner and a due date.']) ?>
  <?php else: ?>
  <div class="table-wrap"><table class="table" id="tasks-table">
    <thead><tr><th class="first"><?= sort_link('title', 'Task', $page) ?></th><th><?= sort_link('workspace', 'Workspace', $page) ?></th><th>Assignee</th><th><?= sort_link('priority', 'Priority', $page) ?></th><th><?= sort_link('due', 'Due', $page) ?></th><th>Status</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($page['rows'] as $t):
        $canEdit = can('task.manage', (int)$t['workspace_id']) || (int)$t['assigned_to'] === (int)current_user()['id'];
        $overdue = $t['due_date'] && $t['due_date'] < today() && in_array($t['status'], ['open', 'in_progress'], true); ?>
      <tr>
        <td class="first" style="white-space:normal;min-width:240px"><strong><?= e($t['title']) ?></strong>
          <?php if ($t['description']): ?><div class="muted small"><?= e(mb_strimwidth($t['description'], 0, 160, '…')) ?></div><?php endif; ?>
          <?php if ($t['alert_id']): ?><a class="small" href="<?= e(url('/alerts/' . $t['alert_id'])) ?>" data-panel data-panel-title="Alert details"><?= icon('bell') ?> <?= e($t['alert_title'] ?? 'Alert') ?></a><?php endif; ?></td>
        <td><?= e($t['workspace_name']) ?><?php if ($t['campaign_name']): ?><div class="muted small"><?= e($t['campaign_name']) ?></div><?php endif; ?></td>
        <td><?= $t['assignee'] ? user_display($t['assignee'], $t['assignee_active']) : '<span class="muted">Unassigned</span>' ?></td>
        <td><?= pill(ucfirst($t['priority']), ['high' => 'red', 'medium' => 'amber', 'low' => 'gray'][$t['priority']] ?? 'gray') ?></td>
        <td class="nowrap"><?= e(fmt_date($t['due_date'])) ?><?= $overdue ? ' ' . pill('Overdue', 'red') : '' ?></td>
        <td><?= status_pill($t['status']) ?></td>
        <td class="actions">
          <?php if ($canEdit): ?>
            <?php if ($t['status'] === 'open'): ?><button class="btn sm" data-post="/tasks/<?= (int)$t['id'] ?>" data-body='{"status":"in_progress"}'>Start</button><?php endif; ?>
            <?php if (in_array($t['status'], ['open', 'in_progress'], true)): ?>
              <button class="btn sm primary" data-post="/tasks/<?= (int)$t['id'] ?>" data-body='{"status":"done"}'><?= icon('check') ?>Done</button>
              <button class="btn sm ghost" data-post="/tasks/<?= (int)$t['id'] ?>" data-body='{"status":"cancelled"}' data-confirm="Cancel this task?">Cancel</button>
            <?php else: ?>
              <button class="btn sm ghost" data-post="/tasks/<?= (int)$t['id'] ?>" data-body='{"status":"open"}'>Reopen</button>
            <?php endif; ?>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?= component('pagination', ['page' => $page]) ?>
  <?php endif; ?>
</div>
