<?php if (!$hasWorkspaces): ?>
  <div class="card"><?= component('empty_state', ['icon' => 'calendar', 'title' => 'Nothing to schedule yet', 'text' => 'Create a workspace and campaigns; launches, warm-ups, deadlines, reviews and billing-cycle ends appear here automatically.',
      'action' => can('workspace.create') ? '<a class="btn primary" href="' . e(url('/workspaces/create')) . '" data-panel data-panel-title="New workspace">' . icon('plus') . 'New workspace</a>' : '']) ?></div>
<?php else: ?>
<div class="card" id="calendar" data-workspace="<?= e((string)($selectedWs ?? '')) ?>" data-sprite="<?= e(base_path_prefix() . '/public/vendor/lucide/sprite.svg') ?>">
  <div class="table-toolbar cal-toolbar">
    <div class="row">
      <button type="button" class="btn sm" data-cal="prev" aria-label="Previous"><?= icon('chevron-left') ?></button>
      <button type="button" class="btn sm" data-cal="today">Today</button>
      <button type="button" class="btn sm" data-cal="next" aria-label="Next"><?= icon('chevron-right') ?></button>
      <strong id="cal-title" aria-live="polite"></strong>
    </div>
    <span class="grow"></span>
    <div class="tabs cal-views" role="tablist" style="margin:0;border:0">
      <?php foreach (['month' => 'Month', 'week' => 'Week', 'gantt' => 'Timeline', 'list' => 'List'] as $k => $v): ?>
        <button type="button" role="tab" data-view="<?= $k ?>"><?= $v ?></button>
      <?php endforeach; ?>
    </div>
  </div>
  <div class="table-toolbar">
    <select id="cal-campaign" aria-label="Campaign"><option value="">All campaigns</option><?php foreach ($campaigns as $id => $n): ?><option value="<?= (int)$id ?>"><?= e($n) ?></option><?php endforeach; ?></select>
    <select id="cal-manager" aria-label="Manager"><option value="">All managers</option><?php foreach ($managers as $id => $n): ?><option value="<?= (int)$id ?>"><?= e($n) ?></option><?php endforeach; ?></select>
    <div class="dropdown" data-dropdown>
      <button type="button" class="btn sm" data-toggle aria-haspopup="true" aria-expanded="false"><?= icon('list-checks') ?>Event types</button>
      <div class="dropdown-menu" style="min-width:240px"><div class="scroll" id="cal-types">
        <?php foreach ($types as $k => [$label, $color, $ic]): ?>
          <label class="check" style="padding:4px 8px;display:flex"><input type="checkbox" value="<?= e($k) ?>" checked> <span class="cal-ev ev-<?= e($color) ?>" style="margin:0"><?= icon($ic) ?><?= e($label) ?></span></label>
        <?php endforeach; ?>
      </div></div>
    </div>
    <span class="grow"></span>
    <?php if ($canManage): ?><a class="btn sm primary" href="<?= e(url('/calendar/events/create', ['workspace' => $selectedWs])) ?>" data-panel data-panel-title="Add calendar event"><?= icon('plus') ?>Add event</a><?php endif; ?>
  </div>
  <div class="card-body" id="cal-body"><span class="skeleton"></span></div>
  <div class="card-body legend" style="border-top:1px solid var(--border)">
    <?php foreach ($types as $k => [$label, $color, $ic]): if ($k === 'campaign_run') { continue; } ?>
      <span class="cal-ev ev-<?= e($color) ?>"><?= icon($ic) ?><?= e($label) ?></span>
    <?php endforeach; ?>
  </div>
</div>
<?php endif; ?>
