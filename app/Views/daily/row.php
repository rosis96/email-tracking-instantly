<?php
use App\Services\MetricsService;

$textLabels = [
    'deliverability_issues' => 'Deliverability issues', 'infrastructure_issues' => 'Infrastructure issues', 'lead_quality_issues' => 'Lead quality issues',
    'messaging_issues' => 'Messaging issues', 'observations' => 'Observations', 'actions_taken' => 'Actions taken', 'next_actions' => 'Next actions',
];
?>
<p class="muted small mb-8"><?= e($c['workspace_name']) ?> · <?= e(fmt_date($date)) ?></p>
<?php if ($row): ?>
  <div class="banner blue"><?= icon('info') ?><div>A record already exists for this day (saved by <?= e($row['submitted_name'] ?? 'unknown') ?>). Changes are corrections and need a reason; the old values are kept in the activity log.</div></div>
<?php endif; ?>
<form method="post" action="<?= e(url('/daily/row/' . (int)$c['id'])) ?>" data-ajax data-reload="false">
  <?= csrf_field() ?>
  <input type="hidden" name="date" value="<?= e($date) ?>">
  <fieldset>
    <legend>Lead preparation (new today)</legend>
    <p class="muted small">Leave blank when not reported.</p>
    <div class="form-grid">
      <?php foreach (MetricsService::LEAD_PREP_FIELDS as $f): ?>
        <?= field('number', $f, MetricsService::LABELS[$f] ?? $f, $row[$f] ?? '', ['attrs' => 'min="0" step="1" placeholder="not reported"']) ?>
      <?php endforeach; ?>
    </div>
  </fieldset>
  <fieldset>
    <legend>Notes</legend>
    <?php foreach (MetricsService::TEXT_FIELDS as $f): ?>
      <?= field('textarea', $f, $textLabels[$f] ?? humanize($f), $row[$f] ?? '', ['attrs' => 'rows="2"']) ?>
    <?php endforeach; ?>
  </fieldset>
  <?php if ($row): ?>
    <?= field('text', 'reason', 'Correction reason', '', ['hint' => 'Required when changing an existing record.']) ?>
  <?php endif; ?>
  <div class="form-actions"><button type="button" class="btn" data-action="close-panel">Cancel</button><button class="btn primary" type="submit">Save</button></div>
</form>
