<form method="post" action="<?= e(url('/backups/' . $c['id'])) ?>" data-ajax>
  <?= csrf_field() ?>
  <?= field('select', 'backup_status', 'Preparation status', in_array($d['backup_status'], ['activation_recommended', 'approved', 'activated'], true) ? 'ready_to_launch' : $d['backup_status'],
      ['options' => enum_options(['planned', 'sourcing', 'verification', 'enrichment', 'copy_preparation', 'awaiting_infrastructure', 'ready_to_launch', 'completed', 'cancelled']),
       'hint' => 'Recommended / Approved / Activated are set by the activation flow, not here.' . (in_array($d['backup_status'], ['activation_recommended', 'approved', 'activated'], true) ? ' Current: ' . humanize($d['backup_status']) . ' (unchanged unless you pick another preparation status).' : '')]) ?>
  <?php if ($primaries): ?>
    <fieldset><legend>Related primary campaigns</legend>
      <?php foreach ($primaries as $p): ?><label class="check"><input type="checkbox" name="related_primary_ids[]" value="<?= (int)$p['id'] ?>" <?= in_array((int)$p['id'], array_map('intval', $related), true) ? 'checked' : '' ?>> <?= e($p['name']) ?></label><br><?php endforeach; ?>
    </fieldset>
  <?php endif; ?>
  <?= field('textarea', 'backup_strategy', 'Backup strategy', $d['backup_strategy']) ?>
  <fieldset><legend>Leads &amp; copy</legend><div class="form-grid">
    <?php foreach (['unique_leads_required' => 'Unique leads required', 'leads_sourced' => 'Sourced', 'leads_verified' => 'Verified', 'leads_enriched' => 'Enriched', 'leads_ready_for_upload' => 'Ready for upload'] as $k => $l): ?>
      <?= field('number', $k, $l, $d[$k], ['attrs' => 'min="0" step="1"']) ?>
    <?php endforeach; ?>
    <?= field('select', 'copy_status', 'Copy status', $d['copy_status'], ['options' => enum_options(['not_started', 'drafted', 'reviewed', 'approved'])]) ?>
  </div></fieldset>
  <fieldset><legend>Capacity</legend><div class="form-grid">
    <?= field('number', 'reserved_accounts', 'Reserved accounts', $d['reserved_accounts'], ['attrs' => 'min="0" step="1"']) ?>
    <?= field('number', 'reserved_daily_capacity', 'Reserved daily capacity', $d['reserved_daily_capacity'], ['attrs' => 'min="0" step="1"', 'hint' => 'Record the actual reservation as an allocation on Sending Infrastructure.']) ?>
    <?= field('number', 'planned_daily_volume', 'Planned daily volume', $d['planned_daily_volume'], ['attrs' => 'min="0" step="1"']) ?>
  </div></fieldset>
  <fieldset><legend>Expected performance</legend><?= placeholder_note() ?><div class="form-grid mt-8">
    <?= field('pct', 'expected_reply_rate', 'Reply rate', $d['expected_reply_rate']) ?>
    <?= field('pct', 'expected_positive_ratio', 'Positive ratio', $d['expected_positive_ratio']) ?>
    <?= field('pct', 'expected_meeting_conversion', 'Booking conversion', $d['expected_meeting_conversion']) ?>
    <?= field('number', 'expected_meetings', 'Expected meetings', $d['expected_meetings'], ['attrs' => 'min="0" step="0.1"']) ?>
    <?= field('number', 'reply_delay_days', 'Reply delay (days)', $d['reply_delay_days'], ['attrs' => 'min="0" step="1"']) ?>
    <?= field('number', 'booking_delay_days', 'Booking delay (days)', $d['booking_delay_days'], ['attrs' => 'min="0" step="1"']) ?>
  </div></fieldset>
  <fieldset><legend>Dates &amp; ownership</legend><div class="form-grid">
    <?= field('date', 'preparation_deadline', 'Preparation deadline', $d['preparation_deadline']) ?>
    <?= field('date', 'decision_date', 'Decision date', $d['decision_date']) ?>
    <?= field('date', 'earliest_launch_date', 'Earliest launch', $d['earliest_launch_date']) ?>
    <?= field('number', 'planned_duration_days', 'Planned duration (days)', $d['planned_duration_days'], ['attrs' => 'min="0" step="1"']) ?>
    <?= field('select', 'responsible_user_id', 'Responsible', $d['responsible_user_id'], ['options' => $users, 'placeholder' => '—']) ?>
  </div>
  <?= field('textarea', 'activation_criteria', 'Activation criteria (notes)', $d['activation_criteria']) ?></fieldset>
  <div class="form-actions"><button type="button" class="btn" data-action="close-panel">Cancel</button><button class="btn purple" type="submit">Save details</button></div>
</form>
