<form method="post" action="<?= e(url('/backups')) ?>" data-ajax>
  <?= csrf_field() ?>
  <?= field('select', 'workspace_id', 'Workspace', $selected ?? '', ['options' => $workspaces, 'required' => true, 'placeholder' => 'Choose workspace', 'hint' => 'Choose a workspace in the header first to pick related primary campaigns here.']) ?>
  <?= field('text', 'name', 'Backup campaign name', '', ['required' => true]) ?>
  <?php if ($primaries): ?>
    <fieldset><legend>Related primary campaigns</legend>
      <?php foreach ($primaries as $p): ?><label class="check"><input type="checkbox" name="related_primary_ids[]" value="<?= (int)$p['id'] ?>"> <?= e($p['name']) ?></label><br><?php endforeach; ?>
    </fieldset>
  <?php endif; ?>
  <?= field('textarea', 'backup_strategy', 'Backup strategy', '') ?>
  <div class="form-grid">
    <?= field('number', 'planned_daily_volume', 'Planned daily volume (emails)', '', ['attrs' => 'min="0" step="1"']) ?>
    <?= field('date', 'decision_date', 'Decision date', '') ?>
    <?= field('date', 'planned_launch_date', 'Earliest planned launch', '') ?>
    <?= field('date', 'planned_end_date', 'Planned end', '') ?>
  </div>
  <?= field('select', 'responsible_user_id', 'Responsible', current_user()['id'], ['options' => $users]) ?>
  <p class="muted small">The campaign is created with type Backup and status Planning. Reserve sending capacity for it on Sending Infrastructure (tick "backup reservation").</p>
  <div class="form-actions"><button type="button" class="btn" data-action="close-panel">Cancel</button><button class="btn purple" type="submit">Create backup</button></div>
</form>
