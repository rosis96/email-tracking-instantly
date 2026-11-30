<?php
$filters = ['all' => 'All', 'warming' => 'Currently warming', 'ready_week' => 'Ready this week', 'overdue' => 'Overdue', 'confirmation' => 'Confirmation required', 'ready' => 'Ready to launch', 'active' => 'Already active'];
?>
<div class="page-head"><div class="desc">Warm-up progress for every batch. A batch past its warm-up end date is not counted until a person confirms readiness.</div></div>
<nav class="tabs" aria-label="Warm-up filters">
  <?php foreach ($filters as $k => $l): ?><a href="<?= e(query_with(['filter' => $k])) ?>" class="<?= $filter === $k ? 'active' : '' ?>"><?= e($l) ?></a><?php endforeach; ?>
</nav>
<div class="grid">
  <div class="col-8">
    <div class="card">
      <?php if (!$rows): ?>
        <?= component('empty_state', ['icon' => 'flame', 'title' => 'No batches in this view', 'text' => 'Add sending batches with warm-up dates on Sending Infrastructure to track them here.']) ?>
      <?php else: ?>
      <div class="table-wrap"><table class="table">
        <thead><tr><th class="first">Batch</th><th>Workspace</th><th>Warm-up</th><th style="min-width:180px">Progress</th><th>State</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($rows as $b): [$k, $l, $c] = $b['_state']; $p = $b['_prog']; ?>
          <tr data-href="<?= e(url('/infrastructure/batches/' . $b['id'])) ?>">
            <td class="first"><a href="<?= e(url('/infrastructure/batches/' . $b['id'])) ?>"><?= e($b['batch_name']) ?></a><div class="muted small"><?= (int)$b['accounts_count'] ?> accounts</div></td>
            <td><?= e($b['workspace_name']) ?></td>
            <td class="nowrap small"><?= e(fmt_date($b['warmup_start_date'])) ?> → <?= e(fmt_date($b['_end'])) ?></td>
            <td><?= progress_bar($p['pct'], null, $p['overdue_days'] ? 'amber' : 'blue') ?><div class="muted small"><?= (int)$p['done'] ?> / <?= (int)$p['total'] ?> days<?= $p['overdue_days'] ? ' · ' . (int)$p['overdue_days'] . ' overdue' : '' ?></div></td>
            <td><?= pill($l, $c) ?></td>
            <td class="actions"><?php if ($k === 'confirmation_required' && can('infra.confirm', (int)$b['workspace_id'])): ?><button class="btn sm primary" data-post="/infrastructure/batches/<?= (int)$b['id'] ?>/confirm" data-confirm="Confirm readiness for <?= e($b['batch_name']) ?>? Its capacity will start counting." data-confirm-ok="Confirm readiness">Confirm</button><?php endif; ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table></div>
      <?php endif; ?>
    </div>
  </div>
  <div class="col-4">
    <div class="card">
      <div class="card-head"><h2>Launches at risk</h2></div>
      <div class="card-body">
        <?php if (!$atRisk): ?><p class="muted">No planned launches depend on an unfinished batch.</p><?php endif; ?>
        <?php foreach ($atRisk as $r): $late = $r['warm_end'] && $r['warm_end'] > $r['planned_launch_date']; ?>
          <div class="mb-16">
            <a href="<?= e(url('/campaigns/' . $r['id'])) ?>"><strong><?= e($r['name']) ?></strong></a> <span class="muted small"><?= e($r['workspace_name']) ?></span>
            <div class="small">Planned launch <?= e(fmt_date($r['planned_launch_date'])) ?> depends on <a href="<?= e(url('/infrastructure/batches/' . $r['batch_id'])) ?>"><?= e($r['batch_name']) ?></a>
              (<?= e(humanize($r['batch_status'])) ?>, warm-up end <?= e(fmt_date($r['warm_end'])) ?>).</div>
            <?= $late ? pill('Warm-up ends after launch', 'red') : pill('Readiness not confirmed', 'amber') ?>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  </div>
</div>
