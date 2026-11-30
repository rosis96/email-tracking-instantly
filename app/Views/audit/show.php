<?php
$old = json_decode((string)$a['old_values'], true) ?: [];
$new = json_decode((string)$a['new_values'], true) ?: [];
$keys = array_unique(array_merge(array_keys($old), array_keys($new)));
$fmt = static fn($v) => is_array($v) ? json_encode($v, JSON_UNESCAPED_UNICODE) : (string)($v ?? '∅');
?>
<dl class="dl mb-16">
  <dt>When</dt><dd><?= e(fmt_dt($a['created_at'])) ?> (<?= e($a['created_at']) ?> UTC)</dd>
  <dt>User</dt><dd><?= user_display($a['user_name'] ?? 'System', $a['user_active'] ?? 1) ?></dd>
  <dt>Action</dt><dd><code><?= e($a['action']) ?></code></dd>
  <dt>Record</dt><dd><?= e(humanize($a['record_type'])) ?> <?= $a['record_id'] ? '#' . (int)$a['record_id'] : '' ?></dd>
  <dt>Workspace</dt><dd><?= e($a['workspace_name'] ?? '—') ?></dd>
  <dt>Reason</dt><dd><?= e($a['reason'] ?? '—') ?></dd>
  <dt>IP</dt><dd class="mono"><?= e($a['ip'] ?? '—') ?></dd>
</dl>
<?php if (!$keys): ?>
  <p class="muted">No field values were recorded for this event.</p>
<?php else: ?>
<table class="diff">
  <thead><tr><th>Field</th><th>Old</th><th>New</th></tr></thead>
  <tbody>
    <?php foreach ($keys as $k): ?>
      <tr><td><code><?= e($k) ?></code></td><td class="old"><?= e($fmt($old[$k] ?? null)) ?></td><td class="new"><?= e($fmt($new[$k] ?? null)) ?></td></tr>
    <?php endforeach; ?>
  </tbody>
</table>
<?php endif; ?>
