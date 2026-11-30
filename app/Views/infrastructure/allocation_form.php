<?php $x = $a ?? []; ?>
<form method="post" action="<?= e(url($a ? '/infrastructure/allocations/' . $a['id'] : '/infrastructure/allocations')) ?>" data-ajax data-allocation-form>
  <?= csrf_field() ?>
  <?php if ($a): ?><input type="hidden" name="id" value="<?= (int)$a['id'] ?>"><?php endif; ?>
  <?php if (!$campaigns || !$batches): ?>
    <div class="banner amber"><?= icon('info') ?><div>You need at least one open campaign and one sending batch in the same workspace. Choose a workspace in the header to narrow the lists.</div></div>
  <?php endif; ?>
  <?= field('select', 'campaign_id', 'Campaign', $x['campaign_id'] ?? ($campaign ?? ''), ['options' => $campaigns, 'required' => true, 'placeholder' => 'Choose campaign']) ?>
  <?= field('select', 'batch_id', 'Sending batch', $x['batch_id'] ?? '', ['options' => $batches, 'required' => true, 'placeholder' => 'Choose batch']) ?>
  <div class="form-grid">
    <?= field('number', 'accounts_allocated', 'Accounts allocated', $x['accounts_allocated'] ?? 0, ['attrs' => 'min="0" step="1"']) ?>
    <?= field('number', 'daily_slots', 'Daily slots (emails/day)', $x['daily_slots'] ?? '', ['required' => true, 'attrs' => 'min="1" step="1"']) ?>
    <?= field('date', 'start_date', 'Start date', $x['start_date'] ?? '', ['required' => true]) ?>
    <?= field('date', 'end_date', 'End date', $x['end_date'] ?? '', ['required' => true]) ?>
    <?= field('select', 'status', 'Status', $x['status'] ?? 'planned', ['options' => ['planned' => 'Planned', 'active' => 'Active', 'released' => 'Released']]) ?>
  </div>
  <?= field('checkbox', 'is_backup_reservation', 'This is a backup reservation (held for a contingency campaign)', $x['is_backup_reservation'] ?? 0) ?>
  <?= field('text', 'notes', 'Notes', $x['notes'] ?? '') ?>
  <div class="banner blue" data-check-result aria-live="polite"><?= icon('info') ?><div>The over-allocation check runs as you type.</div></div>
  <?php if (can('admin.override')): ?>
    <fieldset><legend>Administrator override</legend>
      <?= field('checkbox', 'override', 'Save even if it over-allocates the batch (audit-logged)', 0) ?>
      <?= field('text', 'override_reason', 'Override reason', '') ?>
    </fieldset>
  <?php endif; ?>
  <div class="form-actions"><button type="button" class="btn" data-action="close-panel">Cancel</button><button class="btn primary" type="submit">Save allocation</button></div>
</form>
