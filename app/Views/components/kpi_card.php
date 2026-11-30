<?php
/**
 * @var string $label
 * @var string $value  pre-formatted value
 * @var string|null $sub  small text after the value
 * @var string|null $delta  delta text (▲/▼ handled by $dir)
 * @var string|null $dir  up|down|null
 * @var string|null $tip  tooltip definition
 * @var string|null $href link
 */
$tag = !empty($href) ? 'a' : 'div';
?>
<<?= $tag ?> class="kpi"<?= !empty($href) ? ' href="' . e($href) . '"' : '' ?>>
  <div class="label"><?= e($label) ?><?php if (!empty($tip)): ?> <span class="tip" tabindex="0" data-tip="<?= e($tip) ?>" aria-label="<?= e($tip) ?>"><?= icon('info') ?></span><?php endif; ?></div>
  <div class="value"><?= e($value) ?><?php if (!empty($sub)): ?> <small><?= e($sub) ?></small><?php endif; ?></div>
  <?php if (!empty($delta)): ?><div class="delta <?= e($dir ?? '') ?>"><?= ($dir ?? '') === 'up' ? '▲ ' : (($dir ?? '') === 'down' ? '▼ ' : '') ?><?= e($delta) ?></div><?php endif; ?>
</<?= $tag ?>>
