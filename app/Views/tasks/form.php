<?php $d = $defaults ?? []; ?>
<?php if (!$workspaces): ?>
  <p class="muted">You cannot create tasks in any workspace.</p>
<?php else: ?>
<form method="post" action="<?= e(url('/tasks')) ?>" data-ajax>
  <?= csrf_field() ?>
  <?php if ($alert): ?>
    <input type="hidden" name="alert_id" value="<?= (int)$alert['id'] ?>">
    <div class="banner amber"><?= icon('bell') ?><div>From alert: <strong><?= e($alert['title']) ?></strong>. The alert moves to “In progress”.</div></div>
  <?php endif; ?>
  <?= field('select', 'workspace_id', 'Workspace', $d['workspace_id'] ?? null, ['options' => $workspaces, 'required' => true]) ?>
  <?= field('select', 'campaign_id', 'Campaign (optional)', $d['campaign_id'] ?? null, ['options' => $campaigns, 'placeholder' => 'None']) ?>
  <?= field('text', 'title', 'Title', $d['title'] ?? '', ['required' => true]) ?>
  <?= field('textarea', 'description', 'Description', $d['description'] ?? '') ?>
  <div class="form-grid">
    <?= field('select', 'assigned_to', 'Assign to', $d['assigned_to'] ?? null, ['options' => $users, 'placeholder' => 'Unassigned']) ?>
    <?= field('date', 'due_date', 'Due date', $d['due_date'] ?? '') ?>
    <?= field('select', 'priority', 'Priority', $d['priority'] ?? 'medium', ['options' => ['high' => 'High', 'medium' => 'Medium', 'low' => 'Low']]) ?>
  </div>
  <div class="form-actions"><button type="button" class="btn" data-action="close-panel">Cancel</button><button class="btn primary" type="submit">Create task</button></div>
</form>
<?php endif; ?>
