<div class="card">
  <div class="card-body">
    <h2 class="mb-16">Sign in</h2>
    <form method="post" action="<?= e(url('/login')) ?>">
      <?= csrf_field() ?>
      <?= field('email', 'email', 'Email', old('email'), ['required' => true, 'attrs' => 'autocomplete="username" autofocus']) ?>
      <?= field('password', 'password', 'Password', '', ['required' => true, 'attrs' => 'autocomplete="current-password"']) ?>
      <button class="btn primary" type="submit" style="width:100%">Sign in</button>
    </form>
    <p class="muted small mt-16">After 5 failed attempts from the same address, sign-in is locked for 15 minutes. Ask an administrator if you forgot your password.</p>
  </div>
</div>
