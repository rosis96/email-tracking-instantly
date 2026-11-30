<?php
$w = $ws ?? [];
$tz = DateTimeZone::listIdentifiers();
$defaultTz = $w['timezone'] ?? app_timezone();
?>
<form method="post" action="<?= e(url($ws ? '/workspaces/' . $ws['id'] : '/workspaces')) ?>" data-ajax>
  <?= csrf_field() ?>
  <fieldset><legend>Client</legend>
    <?= field('text', 'name', 'Workspace name', $w['name'] ?? '', ['required' => true]) ?>
    <?= field('text', 'client_name', 'Client name', $w['client_name'] ?? '') ?>
    <?= field('url', 'company_website', 'Company website', $w['company_website'] ?? '', ['attrs' => 'placeholder="https://"']) ?>
    <?= field('email', 'client_contact_email', 'Client contact email', $w['client_contact_email'] ?? '') ?>
    <?= field('select', 'industry', 'Industry', $w['industry'] ?? '', ['options' => $industries, 'list' => true, 'placeholder' => '—']) ?>
    <?= field('textarea', 'description', 'Description', $w['description'] ?? '') ?>
  </fieldset>
  <fieldset><legend>Operations</legend>
    <?= field('select', 'status', 'Status', $w['status'] ?? 'onboarding', ['options' => enum_options(array_diff(App\Services\WorkspaceService::STATUSES, ['archived']))]) ?>
    <?php if (can('admin.users')): ?>
      <?= field('select', 'campaign_manager_id', 'Campaign manager', $w['campaign_manager_id'] ?? '', ['options' => $managers, 'placeholder' => 'Unassigned']) ?>
    <?php else: ?>
      <input type="hidden" name="campaign_manager_id" value="<?= e($w['campaign_manager_id'] ?? '') ?>">
    <?php endif; ?>
    <?= field('select', 'timezone', 'Timezone', $defaultTz, ['options' => array_combine($tz, $tz)]) ?>
    <div class="form-grid">
      <?= field('date', 'onboarding_date', 'Onboarding date', $w['onboarding_date'] ?? '') ?>
      <?= field('date', 'service_start_date', 'Service start date', $w['service_start_date'] ?? '', ['hint' => 'Reporting periods are generated from this date.']) ?>
    </div>
    <?= field('weekdays', 'default_sending_weekdays', 'Default sending weekdays', $w['default_sending_weekdays'] ?? App\Services\SettingsService::get('sending.weekdays')) ?>
  </fieldset>
  <fieldset><legend>Reporting</legend>
    <div class="form-grid">
      <?= field('select', 'billing_cycle_type', 'Reporting cycle', $w['billing_cycle_type'] ?? 'calendar_month', ['options' => ['calendar_month' => 'Calendar month', 'custom' => 'Custom (billing start day)']]) ?>
      <?= field('number', 'billing_cycle_anchor_day', 'Billing start day (1–28)', $w['billing_cycle_anchor_day'] ?? 1, ['attrs' => 'min="1" max="28" step="1"']) ?>
    </div>
    <?= field('select', 'meeting_source', 'Meeting source of truth', $w['meeting_source'] ?? 'aggregate', ['options' => ['aggregate' => 'Aggregate daily counts', 'individual' => 'Individual meeting records'],
        'hint' => 'Reports use only this source. The other source is ignored for this workspace (never added together).']) ?>
    <?= field('number', 'internal_meeting_target', 'Internal meeting target (optional)', $w['internal_meeting_target'] ?? '', ['attrs' => 'min="0" step="1"']) ?>
    <?= field('textarea', 'notes', 'Notes', $w['notes'] ?? '') ?>
  </fieldset>
  <div class="form-actions"><button type="button" class="btn" data-action="close-panel">Cancel</button><button class="btn primary" type="submit"><?= $ws ? 'Save workspace' : 'Create workspace' ?></button></div>
</form>
