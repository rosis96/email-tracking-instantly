<?php $x = $l ?? []; $stages = App\Services\LeadInventoryService::STAGES; ?>
<form method="post" action="<?= e(url($l ? '/leads/' . $l['id'] : '/leads')) ?>" data-ajax>
  <?= csrf_field() ?>
  <?php if ($countsOnly): ?>
    <div class="banner blue"><?= icon('info') ?><div>You can update stage counts and status. Other fields are managed by campaign managers.</div></div>
  <?php else: ?>
  <fieldset><legend>Batch</legend>
    <?php if ($l): ?><input type="hidden" name="workspace_id" value="<?= (int)$l['workspace_id'] ?>"><?php else: ?>
      <?= field('select', 'workspace_id', 'Workspace', $selected ?? '', ['options' => $workspaces, 'required' => true, 'placeholder' => 'Choose workspace']) ?>
    <?php endif; ?>
    <?= field('text', 'batch_name', 'Batch name', $x['batch_name'] ?? '', ['required' => true]) ?>
    <?= field('select', 'campaign_id', 'Campaign (optional)', $x['campaign_id'] ?? ($campaign ?? ''), ['options' => $campaigns, 'placeholder' => 'Not linked yet']) ?>
    <div class="form-grid">
      <?= field('select', 'lead_source', 'Lead source', $x['lead_source'] ?? '', ['options' => $sources, 'list' => true, 'placeholder' => '—']) ?>
      <?= field('select', 'industry', 'Industry', $x['industry'] ?? '', ['options' => $industries, 'list' => true, 'placeholder' => '—']) ?>
      <?= field('text', 'geography', 'Geography', $x['geography'] ?? '') ?>
      <?= field('select', 'assigned_user_id', 'Assigned to', $x['assigned_user_id'] ?? '', ['options' => $users, 'placeholder' => '—']) ?>
      <?= field('date', 'preparation_deadline', 'Preparation deadline', $x['preparation_deadline'] ?? '') ?>
      <?= field('number', 'required_leads', 'Required approved leads', $x['required_leads'] ?? 0, ['attrs' => 'min="0" step="1"']) ?>
      <?= field('number', 'required_enriched', 'Required enriched', $x['required_enriched'] ?? 0, ['attrs' => 'min="0" step="1"']) ?>
      <?= field('number', 'planned_daily_new_starts', 'Planned daily new starts', $x['planned_daily_new_starts'] ?? '', ['attrs' => 'min="0" step="1"', 'hint' => 'Used for the runway (N/A when 0).']) ?>
    </div>
  </fieldset>
  <?php endif; ?>
  <?= field('select', 'status', 'Status', $x['status'] ?? 'sourcing', ['options' => enum_options(App\Services\LeadInventoryService::STATUSES)]) ?>
  <fieldset><legend>Stage counts</legend>
    <div class="form-grid">
      <?php foreach ($stages as $k => $label): ?><?= field('number', $k, $label, $x[$k] ?? 0, ['attrs' => 'min="0" step="1"']) ?><?php endforeach; ?>
    </div>
  </fieldset>
  <fieldset><legend>Correction</legend>
    <?= field('checkbox', 'is_correction', 'This is a correction — allow a later stage to exceed an earlier one', 0) ?>
    <?= field('text', 'correction_reason', 'Correction reason', '') ?>
  </fieldset>
  <?= field('textarea', 'notes', 'Notes', $x['notes'] ?? '') ?>
  <div class="form-actions"><button type="button" class="btn" data-action="close-panel">Cancel</button><button class="btn primary" type="submit"><?= $l ? 'Save counts' : 'Create batch' ?></button></div>
</form>
