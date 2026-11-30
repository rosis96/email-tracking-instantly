<div class="page-head">
  <div class="desc">Contingency campaigns. A backup's forecast never counts toward the workspace until someone launches it in Instantly and confirms it here.
    Readiness = completed checklist items ÷ 10. <?= $approvalRequired ? 'Activation needs administrator approval.' : 'Administrator approval is turned off in Settings.' ?></div>
  <?php if (can('backup.prepare')): ?><a class="btn purple" href="<?= e(url('/backups/create', array_filter(['workspace' => $request->query['workspace'] ?? null]))) ?>" data-panel data-panel-title="New backup campaign"><?= icon('plus') ?>New backup</a><?php endif; ?>
</div>
<nav class="tabs"><a href="<?= e(query_with(['show' => 'open'])) ?>" class="<?= $show === 'open' ? 'active' : '' ?>">Open</a><a href="<?= e(query_with(['show' => 'all'])) ?>" class="<?= $show === 'all' ? 'active' : '' ?>">All</a></nav>

<?php if (!$rows): ?>
  <div class="card purple"><?= component('empty_state', ['icon' => 'life-buoy', 'title' => 'No backup campaigns', 'text' => 'Prepare a contingency campaign for each client so you can react quickly when a primary campaign falls short.',
      'action' => can('backup.prepare') ? '<a class="btn purple" href="' . e(url('/backups/create')) . '" data-panel data-panel-title="New backup campaign">' . icon('plus') . 'New backup</a>' : '']) ?></div>
<?php endif; ?>

<div class="grid">
<?php foreach ($rows as $r): $cid = (int)$r['id']; $wid = (int)$r['workspace_id']; $st = $r['backup_status'] ?? 'planned'; ?>
  <div class="col-6 card backup-card" id="backup-<?= $cid ?>">
    <div class="card-head">
      <div><h2><a href="<?= e(url('/campaigns/' . $cid)) ?>"><?= e($r['name']) ?></a></h2><div class="muted small"><?= e($r['workspace_name']) ?></div></div>
      <div class="row"><?= pill(humanize($st), 'purple', 'life-buoy') ?> <?= status_pill($r['status']) ?></div>
    </div>
    <div class="card-body">
      <div class="row between small"><span><strong><?= e(fmt_pct($r['_readiness'], 0)) ?></strong> ready</span><span class="muted">80% needed for a recommendation</span></div>
      <div class="mt-8"><?= progress_bar($r['_readiness'], 0.8, 'purple', false, 'Readiness') ?></div>

      <h3 class="mt-16 mb-8">Checklist</h3>
      <div class="checklist-items" data-checklist="<?= $cid ?>">
        <?php foreach (App\Services\BackupCampaignService::CHECKLIST as $k => $label): ?>
          <label class="check"><input type="checkbox" data-item="<?= e($k) ?>" <?= !empty($r['_check'][$k]) ? 'checked' : '' ?> <?= can('backup.checklist', $wid) && !in_array($st, ['activated', 'completed', 'cancelled'], true) ? '' : 'disabled' ?>> <?= e($label) ?></label>
        <?php endforeach; ?>
      </div>

      <dl class="dl mt-16 small">
        <dt>Related primaries</dt><dd><?php if (!$r['_primaries']): ?>—<?php endif; ?><?php foreach ($r['_primaries'] as $p): ?><a href="<?= e(url('/campaigns/' . $p['id'])) ?>"><?= e($p['name']) ?></a> <?= health_pill($p['health_status'] ?: 'insufficient_data') ?> <?php endforeach; ?></dd>
        <dt>Planned daily volume</dt><dd><?= e(fmt_num($r['planned_daily_volume'] ?? 0)) ?> emails · reserved <?= e(fmt_num($r['reserved_daily_capacity'] ?? 0)) ?></dd>
        <dt>Leads ready</dt><dd><?= e(fmt_num($r['leads_ready_for_upload'] ?? 0)) ?> of <?= e(fmt_num($r['unique_leads_required'] ?? 0)) ?> required · copy <?= e(humanize($r['copy_status'] ?? 'not_started')) ?></dd>
        <dt>Decision date</dt><dd><?= e(fmt_date($r['decision_date'])) ?> · earliest launch <?= e(fmt_date($r['earliest_launch_date'])) ?></dd>
        <dt>Responsible</dt><dd><?= e($r['responsible_name'] ?? '—') ?></dd>
        <?php if ($r['activation_approved_at']): ?><dt>Approved</dt><dd><?= e(fmt_dt($r['activation_approved_at'])) ?> by <?= e($r['approved_by_name'] ?? '') ?></dd><?php endif; ?>
        <?php if ($r['activated_at']): ?><dt>Launched</dt><dd><?= e(fmt_date($r['activated_at'])) ?> (confirmed by <?= e($r['launched_by_name'] ?? '') ?>)</dd><?php endif; ?>
      </dl>
      <?php if ($r['backup_strategy']): ?><p class="small mt-8"><?= nl2br(e($r['backup_strategy'])) ?></p><?php endif; ?>

      <?php if ($r['_rec']): ?>
        <h3 class="mt-16 mb-8">Recommendation <span class="muted small">evaluated <?= e(rel_time($r['_rec']['evaluated_at'] ?? null)) ?></span></h3>
        <?= $r['_rec']['recommended'] ? pill('Activation recommended', 'purple', 'zap') : pill('Not recommended yet', 'gray') ?>
        <ul class="checks mt-8">
          <?php foreach ($r['_rec']['criteria'] as $cr): ?>
            <li><span class="st <?= $cr['pass'] ? 'pass' : 'fail' ?>"><?= icon($cr['pass'] ? 'circle-check' : 'circle-x') ?><span class="sr-only"><?= $cr['pass'] ? 'Pass' : 'Fail' ?></span></span><div><strong class="small"><?= e($cr['label']) ?></strong><div class="small muted"><?= e($cr['detail']) ?></div></div></li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>

      <div class="row mt-16">
        <?php if (can('backup.prepare', $wid) && in_array($st, App\Services\BackupCampaignService::PREP_STATUSES, true)): ?>
          <button class="btn" data-post="/backups/<?= $cid ?>/recommend"><?= icon('search') ?>Evaluate criteria</button>
        <?php endif; ?>
        <?php if (can('backup.approve', $wid) && in_array($st, ['activation_recommended', 'ready_to_launch'], true)): ?>
          <button class="btn purple" data-post="/backups/<?= $cid ?>/approve" data-confirm="Approve activation of <?= e($r['name']) ?>? Someone must still launch it in Instantly and confirm the date here." data-confirm-ok="Approve activation"><?= icon('circle-check') ?>Approve activation</button>
        <?php endif; ?>
        <?php if (can('backup.activate', $wid) && ($st === 'approved' || (!$approvalRequired && in_array($st, ['activation_recommended', 'ready_to_launch'], true)))): ?>
          <a class="btn purple" href="<?= e(url('/backups/' . $cid . '/launch')) ?>" data-panel data-panel-title="Confirm launch"><?= icon('rocket') ?>Launched in Instantly</a>
        <?php endif; ?>
        <?php if (can('backup.prepare', $wid)): ?><a class="btn" href="<?= e(url('/backups/' . $cid . '/edit')) ?>" data-panel data-panel-title="Backup details"><?= icon('pencil') ?>Details</a><?php endif; ?>
      </div>
    </div>
  </div>
<?php endforeach; ?>
</div>
<script type="module">
import { post } from '<?= e(asset('js/api.js')) ?>';
import { toast } from '<?= e(asset('js/modal.js')) ?>';
document.querySelectorAll('[data-checklist]').forEach((box) => {
  box.addEventListener('change', async (e) => {
    const cb = e.target.closest('input[data-item]');
    if (!cb) return;
    cb.disabled = true;
    const res = await post('/backups/' + box.dataset.checklist + '/checklist', { item: cb.dataset.item, done: cb.checked ? 1 : 0 });
    cb.disabled = false;
    if (!res.ok) { cb.checked = !cb.checked; toast(res.data.error || 'Could not update the checklist.', 'error'); return; }
    toast(res.data.message);
    const card = box.closest('.card');
    const bar = card.querySelector('.progress .bar');
    if (bar) bar.style.width = (res.data.readiness * 100) + '%';
    const strong = card.querySelector('.card-body > .row strong');
    if (strong) strong.textContent = Math.round(res.data.readiness * 100) + '%';
  });
});
</script>
