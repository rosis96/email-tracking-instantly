<form method="post" action="<?= e(url('/leads/allocations')) ?>" data-ajax>
  <?= csrf_field() ?>
  <input type="hidden" name="lead_batch_id" value="<?= (int)$l['id'] ?>">
  <p><?= e(fmt_num($l['leads_approved'])) ?> approved · <?= e(fmt_num($allocated)) ?> already allocated · <strong><?= e(fmt_num(max(0, (int)$l['leads_approved'] - $allocated))) ?> unallocated</strong></p>
  <?php if (!$campaigns): ?><div class="banner amber"><?= icon('info') ?><div>No open campaigns in this workspace.</div></div><?php endif; ?>
  <?= field('select', 'campaign_id', 'Campaign', '', ['options' => $campaigns, 'required' => true, 'placeholder' => 'Choose campaign']) ?>
  <?= field('number', 'leads_allocated', 'Leads to allocate', '', ['required' => true, 'attrs' => 'min="1" step="1"']) ?>
  <?php if (can('leads.reuse')): ?>
    <fieldset><legend>Intentional reuse (admin)</legend>
      <?= field('checkbox', 'is_intentional_reuse', 'Allow allocating more than the unallocated approved leads', 0) ?>
      <?= field('text', 'reuse_reason', 'Reuse reason', '') ?>
    </fieldset>
  <?php else: ?>
    <p class="muted small">Over-allocation is blocked. Only an administrator can mark intentional reuse.</p>
  <?php endif; ?>
  <div class="form-actions"><button type="button" class="btn" data-action="close-panel">Cancel</button><button class="btn primary" type="submit">Allocate</button></div>
</form>
