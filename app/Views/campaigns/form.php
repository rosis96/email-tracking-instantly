<?php
$x = $c ?? [];
$tz = DateTimeZone::listIdentifiers();
?>
<form method="post" action="<?= e(url($c ? '/campaigns/' . $c['id'] : '/campaigns')) ?>" data-ajax>
  <?= csrf_field() ?>
  <fieldset><legend>Identity</legend>
    <?= field('select', 'workspace_id', 'Workspace', $selected ?? '', ['options' => $workspaces, 'required' => true, 'placeholder' => 'Choose workspace', 'attrs' => $c ? 'disabled' : '']) ?>
    <?php if ($c): ?><input type="hidden" name="workspace_id" value="<?= (int)$c['workspace_id'] ?>"><?php endif; ?>
    <?= field('text', 'name', 'Campaign name', $x['name'] ?? '', ['required' => true]) ?>
    <div class="form-grid">
      <?= field('select', 'type', 'Type', $x['type'] ?? $type, ['options' => enum_options(App\Services\CampaignService::TYPES), 'hint' => 'Backup campaigns count toward the workspace only after activation.']) ?>
      <?= field('select', 'priority', 'Priority', $x['priority'] ?? 'medium', ['options' => ['low' => 'Low', 'medium' => 'Medium', 'high' => 'High']]) ?>
    </div>
    <?= field('text', 'external_campaign_name', 'Instantly campaign name', $x['external_campaign_name'] ?? '') ?>
    <?= field('url', 'external_url', 'Instantly campaign URL', $x['external_url'] ?? '', ['attrs' => 'placeholder="https://"']) ?>
    <?= field('select', 'manager_id', 'Campaign manager', $x['manager_id'] ?? current_user()['id'], ['options' => $managers]) ?>
  </fieldset>
  <fieldset><legend>Targeting &amp; messaging</legend>
    <?= field('text', 'objective', 'Objective', $x['objective'] ?? '') ?>
    <div class="form-grid">
      <?= field('select', 'target_industry', 'Industry', $x['target_industry'] ?? '', ['options' => $industries, 'list' => true, 'placeholder' => '—']) ?>
      <?= field('text', 'target_segment', 'Segment', $x['target_segment'] ?? '') ?>
      <?= field('text', 'target_geography', 'Geography', $x['target_geography'] ?? '') ?>
      <?= field('text', 'messaging_strategy', 'Messaging strategy', $x['messaging_strategy'] ?? '') ?>
    </div>
    <?= field('text', 'target_decision_makers', 'Decision makers', $x['target_decision_makers'] ?? '') ?>
    <?= field('textarea', 'icp_description', 'ICP description', $x['icp_description'] ?? '') ?>
    <?= field('textarea', 'offer', 'Offer', $x['offer'] ?? '') ?>
  </fieldset>
  <fieldset><legend>Schedule</legend>
    <div class="form-grid">
      <?= field('date', 'preparation_start_date', 'Preparation start', $x['preparation_start_date'] ?? '') ?>
      <?= field('date', 'lead_prep_deadline', 'Lead preparation deadline', $x['lead_prep_deadline'] ?? '') ?>
      <?= field('date', 'planned_launch_date', 'Planned launch', $x['planned_launch_date'] ?? '') ?>
      <?= field('date', 'planned_end_date', 'Planned end', $x['planned_end_date'] ?? '') ?>
      <?php if ($c): ?><?= field('date', 'actual_end_date', 'Actual end', $x['actual_end_date'] ?? '') ?><?php endif; ?>
      <?= field('date', 'first_review_date', 'First review', $x['first_review_date'] ?? '') ?>
      <?= field('date', 'backup_decision_date', 'Backup decision date', $x['backup_decision_date'] ?? '') ?>
    </div>
    <p class="muted small">The actual launch date is set when someone confirms the launch (status → Active) after launching in Instantly.</p>
    <?= field('weekdays', 'sending_weekdays', 'Sending weekdays', $x['sending_weekdays'] ?? null, ['hint' => 'Defaults to the workspace weekdays.']) ?>
    <?= field('select', 'timezone', 'Timezone', $x['timezone'] ?? '', ['options' => array_combine($tz, $tz), 'placeholder' => 'Workspace timezone']) ?>
  </fieldset>
  <fieldset><legend>Targets &amp; expectations</legend>
    <?= field('number', 'manual_meeting_target', 'Manual meeting target (optional)', $x['manual_meeting_target'] ?? '', ['attrs' => 'min="0" step="0.1"', 'hint' => 'Health uses this target; otherwise the baseline forecast\'s eligible meetings.']) ?>
    <?= field('select', 'expectation_mode', 'Expected-by-today mode', $x['expectation_mode'] ?? 'default', ['options' => ['default' => 'Use the Settings default', 'linear' => 'Linear', 'lag' => 'Lag (reply + booking delays)']]) ?>
    <?= field('textarea', 'notes', 'Notes', $x['notes'] ?? '') ?>
  </fieldset>
  <div class="form-actions"><button type="button" class="btn" data-action="close-panel">Cancel</button><button class="btn primary" type="submit"><?= $c ? 'Save campaign' : 'Create campaign' ?></button></div>
</form>
