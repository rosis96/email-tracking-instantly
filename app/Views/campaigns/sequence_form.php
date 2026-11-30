<?php $x = $s ?? []; ?>
<form method="post" action="<?= e(url('/campaigns/' . $c['id'] . '/sequences' . ($s ? '/' . $s['id'] : ''))) ?>" data-ajax>
  <?= csrf_field() ?>
  <?= field('text', 'name', 'Sequence name', $x['name'] ?? '', ['required' => true]) ?>
  <div class="form-grid">
    <?= field('text', 'external_ref', 'Instantly reference', $x['external_ref'] ?? '') ?>
    <?= field('select', 'status', 'Status', $x['status'] ?? 'draft', ['options' => enum_options(['draft', 'ready', 'active', 'paused', 'completed'])]) ?>
    <?= field('number', 'steps_count', 'Steps', $x['steps_count'] ?? 3, ['attrs' => 'min="0" step="1"']) ?>
    <?= field('number', 'leads_assigned', 'Leads assigned', $x['leads_assigned'] ?? 0, ['attrs' => 'min="0" step="1"']) ?>
    <?= field('number', 'leads_started', 'Leads started', $x['leads_started'] ?? 0, ['attrs' => 'min="0" step="1"']) ?>
    <?= field('number', 'leads_awaiting', 'Leads awaiting', $x['leads_awaiting'] ?? 0, ['attrs' => 'min="0" step="1"']) ?>
    <?= field('number', 'leads_active', 'Leads active', $x['leads_active'] ?? 0, ['attrs' => 'min="0" step="1"']) ?>
    <?= field('number', 'leads_completed', 'Leads completed', $x['leads_completed'] ?? 0, ['attrs' => 'min="0" step="1"']) ?>
    <?= field('number', 'leads_stopped_by_reply', 'Stopped by reply', $x['leads_stopped_by_reply'] ?? 0, ['attrs' => 'min="0" step="1"']) ?>
    <?= field('date', 'planned_start_date', 'Planned start', $x['planned_start_date'] ?? '') ?>
    <?= field('date', 'actual_start_date', 'Actual start', $x['actual_start_date'] ?? '') ?>
    <?= field('date', 'planned_end_date', 'Planned end', $x['planned_end_date'] ?? '') ?>
  </div>
  <div class="form-actions"><button type="button" class="btn" data-action="close-panel">Cancel</button><button class="btn primary" type="submit">Save sequence</button></div>
</form>
<?php if ($s): ?>
  <hr>
  <h3 class="mb-8">Steps (optional)</h3>
  <?php if ($steps): ?>
    <div class="table-wrap"><table class="table"><thead><tr><th>#</th><th>Name</th><th class="num">Delay</th><th class="num">Planned</th><th class="num">Sent</th><th class="num">Replies</th><th class="num">Positive</th></tr></thead><tbody>
      <?php foreach ($steps as $st): ?><tr><td><?= (int)$st['step_number'] ?></td><td><?= e($st['name'] ?? '') ?> <span class="muted small"><?= e($st['type']) ?></span></td><td class="num"><?= (int)$st['delay_days'] ?>d</td><td class="num"><?= e(fmt_num($st['planned_volume'])) ?></td><td class="num"><?= e(fmt_num($st['actual_sent'])) ?></td><td class="num"><?= e(fmt_num($st['replies'])) ?></td><td class="num"><?= e(fmt_num($st['positive_replies'])) ?></td></tr><?php endforeach; ?>
    </tbody></table></div>
  <?php endif; ?>
  <form method="post" action="<?= e(url('/campaigns/' . $c['id'] . '/sequences/' . $s['id'] . '/steps')) ?>" data-ajax class="mt-8">
    <?= csrf_field() ?>
    <p class="muted small">Saving an existing step number updates it.</p>
    <div class="form-grid">
      <?= field('number', 'step_number', 'Step number', count($steps) + 1, ['required' => true, 'attrs' => 'min="1" step="1"']) ?>
      <?= field('text', 'name', 'Name', '') ?>
      <?= field('select', 'type', 'Type', 'email', ['options' => ['email' => 'Email', 'manual' => 'Manual', 'other' => 'Other']]) ?>
      <?= field('number', 'delay_days', 'Delay (days)', 0, ['attrs' => 'min="0" step="1"']) ?>
      <?= field('number', 'planned_volume', 'Planned volume', 0, ['attrs' => 'min="0" step="1"']) ?>
      <?= field('number', 'actual_sent', 'Actual sent', 0, ['attrs' => 'min="0" step="1"']) ?>
      <?= field('number', 'replies', 'Replies', 0, ['attrs' => 'min="0" step="1"']) ?>
      <?= field('number', 'positive_replies', 'Positive replies', 0, ['attrs' => 'min="0" step="1"']) ?>
    </div>
    <div class="form-actions"><button class="btn" type="submit"><?= icon('plus') ?>Save step</button></div>
  </form>
<?php endif; ?>
