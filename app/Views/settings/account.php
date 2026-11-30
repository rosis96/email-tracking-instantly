<div class="grid">
  <div class="col-6">
    <div class="card">
      <div class="card-head"><h2>Preferences</h2></div>
      <div class="card-body">
        <form method="post" action="<?= e(url('/account')) ?>" data-ajax>
          <?= csrf_field() ?>
          <?= field('select', 'theme', 'Theme', $prefs['theme'], ['options' => ['system' => 'System', 'light' => 'Light', 'dark' => 'Dark']]) ?>
          <?= field('select', 'default_date_range', 'Default date range', $prefs['default_date_range'], ['options' => ['today' => 'Today', 'yesterday' => 'Yesterday', 'this_week' => 'This week', 'last_week' => 'Last week', 'this_month' => 'This month', 'last_month' => 'Last month', 'billing_cycle' => 'Client billing cycle']]) ?>
          <?= field('select', 'table_page_size', 'Rows per table page', (string)$prefs['table_page_size'], ['options' => ['25' => '25', '50' => '50', '100' => '100']]) ?>
          <?= field('checkbox', 'sidebar_collapsed', 'Collapse the sidebar to icons', $prefs['sidebar_collapsed']) ?>
          <div class="form-actions"><button class="btn primary" type="submit">Save preferences</button></div>
        </form>
      </div>
    </div>
  </div>
  <div class="col-6">
    <div class="card">
      <div class="card-head"><h2>Account</h2></div>
      <div class="card-body">
        <dl class="dl">
          <dt>Name</dt><dd><?= e(current_user()['name']) ?></dd>
          <dt>Email</dt><dd><?= e(current_user()['email']) ?></dd>
          <dt>Role</dt><dd><?= e(current_user()['role_name']) ?></dd>
          <dt>Last sign-in</dt><dd><?= e(fmt_dt(current_user()['last_login_at'])) ?></dd>
        </dl>
        <a class="btn mt-16" href="<?= e(url('/account/password')) ?>"><?= icon('lock') ?>Change password</a>
      </div>
    </div>
  </div>
</div>
