<?php
use App\Services\MeetingService;
$statusOpts = enum_options(MeetingService::STATUSES);
$periodOpts = [];
foreach ($periods as $p) { $periodOpts[$p['id']] = $p['label']; }
?>
<?php if (!$m && !$campaigns): ?>
  <p class="muted">You cannot record meetings for any campaign. Create a campaign first.</p>
<?php else: ?>
<form method="post" action="<?= e(url($m ? '/meetings/' . $m['id'] : '/meetings')) ?>" data-ajax>
  <?= csrf_field() ?>
  <?php if ($m): ?>
    <p class="muted small">Campaign: <strong><?= e($m['campaign_name']) ?></strong> · booked <?= e(fmt_date($m['booking_date'])) ?> · rescheduled <?= (int)$m['reschedule_count'] ?>×</p>
    <?php if ($m['meeting_source'] !== 'individual'): ?><div class="banner amber"><?= icon('info') ?><div>This workspace reports meetings from aggregate daily counts. Records are kept but ignored in reporting.</div></div><?php endif; ?>
  <?php else: ?>
    <?= field('select', 'campaign_id', 'Campaign', $campaignId, ['options' => $campaigns, 'required' => true, 'placeholder' => 'Choose a campaign', 'hint' => 'Attribution is kept even if the booking happens after the campaign ended.']) ?>
  <?php endif; ?>
  <div class="form-grid">
    <?= field('text', 'prospect_name', 'Prospect name', $m['prospect_name'] ?? '', ['required' => true]) ?>
    <?= field('text', 'prospect_company', 'Company', $m['prospect_company'] ?? '') ?>
    <?= field('text', 'prospect_title', 'Title', $m['prospect_title'] ?? '') ?>
    <?php if (!$m): ?><?= field('date', 'booking_date', 'Booking date', today(), ['required' => true, 'hint' => 'Counts as “booked” in the period of this date.']) ?><?php endif; ?>
    <?= field('date', 'scheduled_date', 'Scheduled date', $m['scheduled_date'] ?? '', ['hint' => $m ? 'Changing it is a reschedule (count +1), never a new booking.' : 'Attended / qualified count in the period of this date.']) ?>
    <?= field('select', 'status', 'Status', $m['status'] ?? 'booked', ['options' => $statusOpts, 'required' => true]) ?>
    <?= field('select', 'qualification', 'Qualification', $m['qualification'] ?? 'pending', ['options' => ['pending' => 'Pending', 'qualified' => 'Qualified', 'unqualified' => 'Unqualified']]) ?>
    <?= field('select', 'owner_id', 'Owner', $m['owner_id'] ?? current_user()['id'], ['options' => $users, 'placeholder' => 'Unassigned']) ?>
    <?php if ($m): ?><?= field('select', 'reporting_period_id', 'Reporting period (override)', $m['reporting_period_id'], ['options' => $periodOpts, 'placeholder' => 'Automatic', 'hint' => 'Overriding pins this meeting to one period for booked, attended and qualified.']) ?><?php endif; ?>
  </div>
  <?= field('textarea', 'notes', 'Notes', $m['notes'] ?? '') ?>
  <div class="form-actions"><button type="button" class="btn" data-action="close-panel">Cancel</button><button class="btn primary" type="submit"><?= $m ? 'Save meeting' : 'Record meeting' ?></button></div>
</form>
<?php if ($history): ?>
  <h3 class="mt-16 mb-8">Status history</h3>
  <ul class="checks">
    <?php foreach ($history as $h): ?>
      <li><span class="muted small nowrap"><?= e(fmt_dt($h['changed_at'])) ?></span>
        <span><?= e(humanize($h['from_status'] ?? 'new')) ?> → <?= e(humanize($h['to_status'])) ?><?= $h['to_scheduled_date'] ? ' · ' . e(fmt_date($h['to_scheduled_date'])) : '' ?> <span class="muted small">by <?= e($h['user_name'] ?? 'system') ?></span></span></li>
    <?php endforeach; ?>
  </ul>
<?php endif; ?>
<?php endif; ?>
