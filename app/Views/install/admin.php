<?php if ($log): ?>
<div class="card mb-16"><div class="card-body">
  <?php foreach ($log as $line): ?><div class="row"><?= pill('Done', 'green') ?> <?= e($line) ?></div><?php endforeach; ?>
</div></div>
<?php endif; ?>
<div class="card">
  <div class="card-head"><h2>3. Create administrator</h2></div>
  <div class="card-body">
    <?php if ($adminExists): ?>
      <p>This database already has an administrator. Finish the installation to lock the installer, then sign in with that account.</p>
      <form method="post" action="<?= e(url('/install/admin')) ?>"><?= csrf_field() ?><button class="btn primary" type="submit">Finish installation</button></form>
    <?php else: ?>
      <p class="muted">There are no default credentials. This account has full access. Passwords must be at least 10 characters.</p>
      <form method="post" action="<?= e(url('/install/admin')) ?>" autocomplete="off">
        <?= csrf_field() ?>
        <div class="form-grid">
          <?= field('text', 'name', 'Name', old('name'), ['required' => true]) ?>
          <?= field('email', 'email', 'Email', old('email'), ['required' => true]) ?>
          <?= field('password', 'password', 'Password', '', ['required' => true, 'attrs' => 'minlength="10" autocomplete="new-password"']) ?>
          <?= field('password', 'password_confirm', 'Confirm password', '', ['required' => true, 'attrs' => 'minlength="10" autocomplete="new-password"']) ?>
        </div>
        <div class="form-actions"><button class="btn primary" type="submit">Create administrator and finish</button></div>
      </form>
    <?php endif; ?>
  </div>
</div>
