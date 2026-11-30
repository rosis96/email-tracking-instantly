<?php /** @var string $title @var string $text @var string|null $icon @var string|null $action HTML for the call-to-action */ ?>
<div class="empty">
  <?= icon($icon ?? 'inbox') ?>
  <h3><?= e($title) ?></h3>
  <p><?= e($text) ?></p>
  <?= $action ?? '' ?>
</div>
