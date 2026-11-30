<div class="card">
  <div class="card-head"><h2>1. Environment check</h2></div>
  <div class="card-body">
    <ul class="checklist">
      <?php foreach ($checks as $c): ?>
        <li>
          <?= $c['pass'] ? pill('Pass', 'green') : pill('Fail', 'red') ?>
          <div><?= e($c['label']) ?><?php if (!$c['pass']): ?><div class="muted small"><?= e($c['hint']) ?></div><?php endif; ?></div>
        </li>
      <?php endforeach; ?>
    </ul>
  </div>
</div>

<div class="card mt-16">
  <div class="card-head"><h2>2. Database</h2></div>
  <div class="card-body">
    <?php if (!$envOk): ?>
      <p class="muted">Fix the failed checks above, then reload this page.</p>
    <?php elseif (!$cfg): ?>
      <div class="banner red"><?= icon('triangle-alert') ?><div>config/database.php could not be created. Copy <code>config/database.example.php</code> to <code>config/database.php</code> and edit it.</div></div>
    <?php elseif ($connectError): ?>
      <div class="banner red"><?= icon('triangle-alert') ?><div>
        <strong>Could not connect to the database server.</strong>
        <p class="mt-8">Edit <code>config/database.php</code> and check these keys: <code>host</code> (<?= e($cfg['host'] ?? '') ?>), <code>port</code> (<?= e((string)($cfg['port'] ?? '')) ?>), <code>username</code> (<?= e($cfg['username'] ?? '') ?>) and <code>password</code> (not shown). Make sure MySQL/MariaDB is running, then reload.</p>
        <p class="muted small">Server message: <?= e($connectError) ?></p>
      </div></div>
    <?php else: ?>
      <?php if ($createdConfig): ?><div class="flash info">Created config/database.php with the default local settings.</div><?php endif; ?>
      <dl class="dl mb-16">
        <dt>Server</dt><dd><?= e($cfg['host']) ?>:<?= e((string)$cfg['port']) ?></dd>
        <dt>Database</dt><dd><?= e($cfg['database']) ?> <?= $dbExists ? pill('Exists — only new migrations will be applied', 'blue') : pill('Will be created', 'gray') ?></dd>
        <dt>User</dt><dd><?= e($cfg['username']) ?></dd>
      </dl>
      <form method="post" action="<?= e(url('/install/run')) ?>">
        <?= csrf_field() ?>
        <p class="muted">This creates the database if needed, runs every pending migration and inserts missing default settings, roles and lookup options. Existing data is never changed.</p>
        <button class="btn primary" type="submit"><?= icon('server') ?>Install database</button>
      </form>
    <?php endif; ?>
  </div>
</div>
