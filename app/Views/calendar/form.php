<?php if (!$workspaces): ?>
  <p class="muted">You cannot add events to any workspace.</p>
<?php else: ?>
<form method="post" action="<?= e(url('/calendar/events')) ?>" data-ajax>
  <?= csrf_field() ?>
  <?= field('select', 'workspace_id', 'Workspace', $selectedWs, ['options' => $workspaces, 'required' => true]) ?>
  <?= field('select', 'campaign_id', 'Campaign (optional)', '', ['options' => $campaigns, 'placeholder' => 'None']) ?>
  <?= field('text', 'title', 'Title', '', ['required' => true]) ?>
  <?= field('select', 'event_type', 'Type', 'manual', ['options' => array_map(static fn($t) => $t[0], \App\Services\CalendarService::TYPES)]) ?>
  <div class="form-grid">
    <?= field('date', 'event_date', 'Date', $date, ['required' => true]) ?>
    <?= field('date', 'end_date', 'End date (optional)', '') ?>
  </div>
  <p class="muted small">Manual events are kept when automatic events are regenerated from their source records.</p>
  <div class="form-actions"><button type="button" class="btn" data-action="close-panel">Cancel</button><button class="btn primary" type="submit">Add event</button></div>
</form>
<?php endif; ?>
