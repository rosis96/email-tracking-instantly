<div class="card" style="max-width:640px">
  <div class="empty">
    <?= icon($status === 403 ? 'lock' : ($status === 404 ? 'search' : 'triangle-alert')) ?>
    <h3><?= e($title) ?></h3>
    <p><?= e($message) ?></p>
    <div class="row" style="justify-content:center">
      <a class="btn" href="javascript:history.back()"><?= icon('chevron-left') ?>Go back</a>
      <a class="btn primary" href="<?= e(url('/')) ?>">Master Dashboard</a>
    </div>
  </div>
</div>
