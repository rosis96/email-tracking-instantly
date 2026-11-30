<?php
use App\Services\AlertService;
$open = in_array($a['status'], AlertService::OPEN_STATUSES, true);
$wid = (int)$a['workspace_id'];
?>
<div class="row mb-8"><?= severity_pill($a['severity']) ?> <?= status_pill($a['status']) ?> <span class="tag"><?= e(AlertService::TYPES[$a['alert_type']] ?? $a['alert_type']) ?></span></div>
<h3 class="mb-8"><?= e($a['title']) ?></h3>
<p><?= e($a['description']) ?></p>
<dl class="dl mt-16">
  <dt>Trigger</dt><dd><?= e($a['trigger_condition'] ?? '—') ?></dd>
  <dt>Suggested action</dt><dd><?= e($a['suggested_action'] ?? '—') ?></dd>
  <dt>Workspace</dt><dd><?= $a['workspace_id'] ? '<a href="' . e(url('/workspaces/' . $wid)) . '">' . e($a['workspace_name']) . '</a>' : '—' ?></dd>
  <?php if ($a['campaign_id']): ?><dt>Campaign</dt><dd><a href="<?= e(url('/campaigns/' . (int)$a['campaign_id'])) ?>"><?= e($a['campaign_name']) ?></a></dd><?php endif; ?>
  <?php if ($a['batch_id']): ?><dt>Sending batch</dt><dd><a href="<?= e(url('/infrastructure/batches/' . (int)$a['batch_id'])) ?>"><?= e($a['batch_name']) ?></a></dd><?php endif; ?>
  <dt>Owner</dt><dd><?= e($a['owner_name'] ?? 'Unassigned') ?></dd>
  <dt>Resolution deadline</dt><dd><?= e(fmt_date($a['resolution_deadline'])) ?></dd>
  <dt>First detected</dt><dd><?= e(fmt_dt($a['first_detected_at'])) ?></dd>
  <dt>Last detected</dt><dd><?= e(fmt_dt($a['last_detected_at'])) ?></dd>
  <?php if ($a['resolved_at']): ?><dt>Resolved</dt><dd><?= e(fmt_dt($a['resolved_at'])) ?><?= (int)$a['auto_resolved'] ? ' (automatically — condition no longer detected)' : '' ?></dd><?php endif; ?>
  <?php if ($a['resolution_notes']): ?><dt>Notes</dt><dd><?= e($a['resolution_notes']) ?></dd><?php endif; ?>
</dl>

<?php if ($tasks): ?>
  <h3 class="mt-16 mb-8">Tasks from this alert</h3>
  <ul class="checks"><?php foreach ($tasks as $t): ?><li><?= status_pill($t['status']) ?> <span><?= e($t['title']) ?> <span class="muted small">— <?= e($t['assignee'] ?? 'Unassigned') ?>, due <?= e(fmt_date($t['due_date'])) ?></span></span></li><?php endforeach; ?></ul>
<?php endif; ?>

<?php if ($open): ?>
  <hr>
  <?php if (can('alert.assign', $wid)): ?>
  <form method="post" action="<?= e(url('/alerts/' . $a['id'] . '/assign')) ?>" data-ajax class="row">
    <?= csrf_field() ?>
    <div style="flex:1"><?= field('select', 'owner_id', 'Owner', $a['owner_id'], ['options' => $users, 'placeholder' => 'Unassigned']) ?></div>
    <button class="btn" type="submit">Assign</button>
  </form>
  <?php endif; ?>
  <form method="post" action="<?= e(url('/alerts/' . $a['id'] . '/status')) ?>" data-ajax class="mt-8">
    <?= csrf_field() ?>
    <?= field('textarea', 'resolution_notes', 'Resolution notes', '', ['hint' => 'Required to resolve or dismiss.']) ?>
    <div class="form-actions" style="justify-content:flex-start;flex-wrap:wrap">
      <?php if ($a['status'] === 'open'): ?><button class="btn" type="submit" name="status" value="acknowledged">Acknowledge</button><?php endif; ?>
      <?php if ($a['status'] !== 'in_progress'): ?><button class="btn" type="submit" name="status" value="in_progress">Mark in progress</button><?php endif; ?>
      <button class="btn primary" type="submit" name="status" value="resolved">Resolve</button>
      <?php if (can('alert.dismiss', $wid)): ?><button class="btn danger" type="submit" name="status" value="dismissed">Dismiss</button><?php endif; ?>
      <?php if (can('task.manage', $wid)): ?><a class="btn" href="<?= e(url('/alerts/' . $a['id'] . '/task')) ?>" data-panel data-panel-title="Create task from alert"><?= icon('list-checks') ?>Create task</a><?php endif; ?>
    </div>
  </form>
<?php endif; ?>
