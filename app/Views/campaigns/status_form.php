<form method="post" action="<?= e(url('/campaigns/' . $c['id'] . '/status')) ?>" data-ajax>
  <?= csrf_field() ?>
  <p>Current status: <?= status_pill($c['status']) ?></p>
  <?php if (!$statuses): ?>
    <p class="muted">You can only switch this campaign between Active and Paused.</p>
  <?php else: ?>
    <?= field('select', 'status', 'New status', '', ['options' => enum_options(array_values(array_diff($statuses, [$c['status']]))), 'required' => true]) ?>
    <?php if (!$c['actual_launch_date'] && $c['type'] !== 'backup'): ?>
      <?= field('date', 'actual_launch_date', 'Launched in Instantly on (when activating)', App\Helpers\Dates::today($c['timezone']), ['hint' => 'Confirm the launch only after it happened in Instantly. Nothing is launched from this app.']) ?>
    <?php endif; ?>
    <?php if ($c['type'] === 'backup'): ?><p class="muted small">Backup campaigns become active through the backup flow: recommend → approve → confirm launch.</p><?php endif; ?>
    <?= field('textarea', 'reason', 'Reason' . (can('campaign.status.any', (int)$c['workspace_id']) ? ' (optional)' : ' (required)'), '', ['required' => !can('campaign.status.any', (int)$c['workspace_id'])]) ?>
    <div class="form-actions"><button type="button" class="btn" data-action="close-panel">Cancel</button><button class="btn primary" type="submit">Change status</button></div>
  <?php endif; ?>
</form>
