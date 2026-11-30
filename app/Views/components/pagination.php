<?php /** @var array $page */
$p = $page['page']; $pages = $page['pages']; $total = $page['total']; $per = $page['per'];
$from = $total ? ($p - 1) * $per + 1 : 0; $to = min($total, $p * $per);
?>
<div class="pagination">
  <div><?= e(number_format($from)) ?>–<?= e(number_format($to)) ?> of <?= e(number_format($total)) ?></div>
  <div class="row">
    <label class="sr-only" for="per-page">Rows per page</label>
    <select id="per-page" onchange="location.href=this.value" style="width:auto;height:26px">
      <?php foreach ([25, 50, 100] as $n): ?><option value="<?= e(query_with(['per' => $n, 'page' => null])) ?>" <?= $n === $per ? 'selected' : '' ?>><?= $n ?> / page</option><?php endforeach; ?>
    </select>
    <?php if (!empty($exportable)): ?><a class="btn sm" href="<?= e(query_with(['export' => 'csv'])) ?>"><?= icon('download') ?>CSV</a><?php endif; ?>
    <div class="pages">
      <a class="btn sm<?= $p <= 1 ? ' disabled' : '' ?>" href="<?= e(query_with(['page' => max(1, $p - 1)])) ?>" aria-label="Previous page" <?= $p <= 1 ? 'aria-disabled="true" tabindex="-1"' : '' ?>><?= icon('chevron-left') ?></a>
      <span class="btn sm ghost">Page <?= (int)$p ?> of <?= (int)$pages ?></span>
      <a class="btn sm<?= $p >= $pages ? ' disabled' : '' ?>" href="<?= e(query_with(['page' => min($pages, $p + 1)])) ?>" aria-label="Next page" <?= $p >= $pages ? 'aria-disabled="true" tabindex="-1"' : '' ?>><?= icon('chevron-right') ?></a>
    </div>
  </div>
</div>
