<form method="post" action="<?= e(url('/backups/' . $c['id'] . '/launch')) ?>" data-ajax>
  <?= csrf_field() ?>
  <div class="banner purple"><?= icon('rocket') ?><div>This app never launches anything. Launch <strong><?= e($c['name']) ?></strong> in Instantly first, then confirm the date it went live.</div></div>
  <?= field('date', 'activated_at', 'Launched in Instantly on', $today, ['required' => true]) ?>
  <p class="muted small">On confirmation: the campaign becomes Active, its backup reservation becomes a normal allocation (capacity is not counted twice) and its forecast starts counting toward the workspace.</p>
  <div class="form-actions"><button type="button" class="btn" data-action="close-panel">Cancel</button><button class="btn purple" type="submit">Confirm launch</button></div>
</form>
