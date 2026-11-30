<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($pageTitle ?? 'Sign in') ?> · RevCadence Campaign OS</title>
<script>
(function () {
  var dark = window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches;
  document.documentElement.setAttribute('data-theme', dark ? 'dark' : 'light');
})();
</script>
<link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
<link rel="icon" href="<?= e(asset('images/favicon.svg')) ?>" type="image/svg+xml">
</head>
<body>
<main class="auth-wrap" id="main">
  <div class="auth-card<?= !empty($wide) ? ' wide' : '' ?>">
    <div class="auth-brand"><span class="logo" style="width:28px;height:28px;border-radius:6px;background:var(--accent);color:#fff;display:grid;place-items:center">R</span> RevCadence Campaign OS</div>
    <?php foreach (($flash ?? []) as $type => $msg): ?>
      <div class="flash <?= e($type === 'success' ? '' : $type) ?>" role="status"><?= e($msg) ?></div>
    <?php endforeach; ?>
    <?= $content ?>
  </div>
</main>
</body>
</html>
