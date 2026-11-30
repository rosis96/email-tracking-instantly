<?php $x = $b ?? []; ?>
<form method="post" action="<?= e(url($b ? '/infrastructure/batches/' . $b['id'] : '/infrastructure/batches')) ?>" data-ajax>
  <?= csrf_field() ?>
  <fieldset><legend>Identity</legend>
    <?php if ($b): ?><input type="hidden" name="workspace_id" value="<?= (int)$b['workspace_id'] ?>"><?php else: ?>
      <?= field('select', 'workspace_id', 'Workspace', $selected ?? '', ['options' => $workspaces, 'required' => true, 'placeholder' => 'Choose workspace']) ?>
    <?php endif; ?>
    <?= field('text', 'batch_name', 'Batch name', $x['batch_name'] ?? '', ['required' => true]) ?>
    <div class="form-grid">
      <?= field('select', 'infrastructure_provider', 'Infrastructure provider', $x['infrastructure_provider'] ?? '', ['options' => $providers, 'list' => true, 'placeholder' => '—']) ?>
      <?= field('select', 'email_provider', 'Email provider', $x['email_provider'] ?? '', ['options' => $emailProviders, 'list' => true, 'placeholder' => '—']) ?>
      <?= field('select', 'status', 'Status', $x['status'] ?? 'planned', ['options' => enum_options(array_diff(App\Services\CapacityService::BATCH_STATUSES, ['archived'])),
          'hint' => 'Ready to send / Active only count after a person confirms readiness.']) ?>
      <?= field('select', 'responsible_user_id', 'Responsible', $x['responsible_user_id'] ?? '', ['options' => $users, 'placeholder' => '—']) ?>
    </div>
  </fieldset>
  <fieldset><legend>Counts</legend>
    <div class="form-grid">
      <?php foreach (['domains_count' => 'Domains', 'accounts_count' => 'Accounts', 'connected_count' => 'Connected', 'disconnected_count' => 'Disconnected', 'active_count' => 'Active', 'warming_count' => 'Warming', 'paused_count' => 'Paused', 'attention_count' => 'Need attention'] as $f => $l): ?>
        <?= field('number', $f, $l, $x[$f] ?? 0, ['attrs' => 'min="0" step="1"']) ?>
      <?php endforeach; ?>
    </div>
  </fieldset>
  <fieldset><legend>Warm-up &amp; sending plan</legend>
    <div class="form-grid">
      <?= field('date', 'warmup_start_date', 'Warm-up start', $x['warmup_start_date'] ?? '') ?>
      <?= field('date', 'planned_warmup_end_date', 'Planned warm-up end', $x['planned_warmup_end_date'] ?? '', ['hint' => 'Blank = start + ' . (int)App\Services\SettingsService::get('sending.warmup_days') . ' days (Settings).']) ?>
      <?= field('date', 'actual_warmup_end_date', 'Actual warm-up end', $x['actual_warmup_end_date'] ?? '') ?>
      <?= field('date', 'planned_campaign_start_date', 'Planned campaign start', $x['planned_campaign_start_date'] ?? '') ?>
      <?= field('number', 'daily_limit_per_account', 'Planned daily limit per account', $x['daily_limit_per_account'] ?? App\Services\SettingsService::get('sending.emails_per_account'), ['attrs' => 'min="0" max="500" step="1"']) ?>
      <?= field('number', 'current_daily_limit', 'Current daily limit per account', $x['current_daily_limit'] ?? 0, ['attrs' => 'min="0" max="500" step="1"']) ?>
    </div>
    <?= field('weekdays', 'sending_weekdays', 'Sending weekdays', $x['sending_weekdays'] ?? App\Services\SettingsService::get('sending.weekdays')) ?>
  </fieldset>
  <?php if ($b): ?>
  <fieldset><legend>Change record</legend>
    <div class="form-grid">
      <?= field('date', 'effective_date', 'Effective from', App\Helpers\Dates::today(), ['hint' => 'Capacity changes (e.g. disconnected accounts) apply from this date.']) ?>
      <?= field('text', 'change_reason', 'Reason', '') ?>
    </div>
  </fieldset>
  <?php endif; ?>
  <?= field('textarea', 'notes', 'Notes', $x['notes'] ?? '') ?>
  <div class="form-actions"><button type="button" class="btn" data-action="close-panel">Cancel</button><button class="btn primary" type="submit"><?= $b ? 'Save batch' : 'Add batch' ?></button></div>
</form>
