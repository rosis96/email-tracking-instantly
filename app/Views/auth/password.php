<div class="card">
  <div class="card-body">
    <h2 class="mb-8">Change password</h2>
    <?php if ($forced): ?><p class="muted mb-16">You signed in with a temporary password. Choose a new one to continue.</p><?php endif; ?>
    <form method="post" action="<?= e(url('/account/password')) ?>">
      <?= csrf_field() ?>
      <?= field('password', 'current_password', 'Current password', '', ['required' => true, 'attrs' => 'autocomplete="current-password"']) ?>
      <?= field('password', 'password', 'New password (min. 10 characters)', '', ['required' => true, 'attrs' => 'minlength="10" autocomplete="new-password"']) ?>
      <?= field('password', 'password_confirm', 'Confirm new password', '', ['required' => true, 'attrs' => 'minlength="10" autocomplete="new-password"']) ?>
      <div class="row between">
        <?php if (!$forced): ?><a href="<?= e(url('/account')) ?>">Cancel</a><?php else: ?><span></span><?php endif; ?>
        <button class="btn primary" type="submit">Change password</button>
      </div>
    </form>
    <form method="post" action="<?= e(url('/logout')) ?>" class="mt-16"><?= csrf_field() ?><button class="btn ghost sm" type="submit"><?= icon('log-out') ?>Sign out</button></form>
  </div>
</div>
