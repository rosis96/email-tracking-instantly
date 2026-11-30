<form method="post" action="<?= e(url($u ? '/users/' . $u['id'] : '/users')) ?>" data-ajax>
  <?= csrf_field() ?>
  <?= field('text', 'name', 'Name', $u['name'] ?? '', ['required' => true]) ?>
  <?= field('email', 'email', 'Email', $u['email'] ?? '', ['required' => true]) ?>
  <?= field('select', 'role', 'Role', $u['role'] ?? 'team_member', ['options' => ['admin' => 'Administrator', 'campaign_manager' => 'Campaign Manager', 'team_member' => 'Team Member']]) ?>
  <?= field('password', 'password', $u ? 'Reset to a temporary password (optional)' : 'Temporary password', '', ['required' => !$u, 'attrs' => 'minlength="10" autocomplete="new-password"', 'hint' => 'At least 10 characters. The user must change it at first sign-in.']) ?>
  <fieldset>
    <legend>Workspace assignments</legend>
    <p class="muted small">Administrators see every workspace regardless of assignment.</p>
    <?php if (!$workspaces): ?><p class="muted small">No workspaces yet.</p><?php endif; ?>
    <?php foreach ($workspaces as $w): ?>
      <label class="check"><input type="checkbox" name="workspace_ids[]" value="<?= (int)$w['id'] ?>" <?= in_array((int)$w['id'], $assigned, true) ? 'checked' : '' ?>> <?= e($w['name']) ?><?= $w['archived_at'] ? ' <span class="muted">(archived)</span>' : '' ?></label><br>
    <?php endforeach; ?>
  </fieldset>
  <div class="form-actions"><button type="button" class="btn" data-action="close-panel">Cancel</button><button class="btn primary" type="submit"><?= $u ? 'Save user' : 'Invite user' ?></button></div>
</form>
