<?php /** @var array $checks */
$icons = ['pass' => 'circle-check', 'fail' => 'circle-x', 'na' => 'circle-dashed', 'warn' => 'circle-alert'];
$labels = ['pass' => 'Pass', 'fail' => 'Fails', 'na' => 'Not applicable', 'warn' => 'Warning'];
?>
<ul class="checks">
  <?php foreach ($checks as $c): ?>
    <li>
      <span class="st <?= e($c['status']) ?>" title="<?= e($labels[$c['status']] ?? '') ?>"><?= icon($icons[$c['status']] ?? 'circle') ?><span class="sr-only"><?= e($labels[$c['status']] ?? '') ?></span></span>
      <div><strong><?= e($c['label']) ?></strong> <span class="muted small"><?= e($labels[$c['status']] ?? '') ?></span><div class="small"><?= e($c['reason']) ?></div></div>
    </li>
  <?php endforeach; ?>
</ul>
