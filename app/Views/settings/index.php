<?php
$tabs = array_merge(array_keys($schema), ['Lookups', 'Backup & data', 'Demo data']);
if (!in_array($tab, $tabs, true)) { $tab = 'General'; }
$tz = DateTimeZone::listIdentifiers();
$planningGroups = ['Sending', 'Forecast defaults', 'Health and thresholds'];
?>
<div class="page-head"><div class="desc">Application-wide defaults. Changes are audit-logged and apply to new calculations immediately.</div></div>
<nav class="tabs" aria-label="Settings sections">
  <?php foreach ($tabs as $t): ?><a href="<?= e(url('/settings', ['tab' => $t])) ?>" class="<?= $t === $tab ? 'active' : '' ?>"><?= e($t) ?></a><?php endforeach; ?>
</nav>

<?php if (isset($schema[$tab])): ?>
  <div class="card" style="max-width:860px">
    <div class="card-head"><h2><?= e($tab) ?></h2><?= in_array($tab, $planningGroups, true) ? placeholder_note() : '' ?></div>
    <div class="card-body">
      <form method="post" action="<?= e(url('/settings')) ?>" data-ajax>
        <?= csrf_field() ?>
        <input type="hidden" name="_group" value="<?= e($tab) ?>">
        <div class="form-grid">
        <?php foreach ($schema[$tab] as $key => $def):
            $name = str_replace('.', '__', $key);
            $v = $values[$key] ?? null;
            [$label, $type] = $def;
            switch ($type) {
                case 'rate': echo field('pct', $name, $label, $v, ['required' => true]); break;
                case 'int': echo field('number', $name, $label, $v, ['required' => true, 'attrs' => 'min="0" step="1"']); break;
                case 'number': echo field('number', $name, $label, $v, ['required' => true, 'attrs' => 'min="0" step="0.1"']); break;
                case 'bool': echo field('checkbox', $name, $label, $v ? 1 : 0, ['class' => 'full']); break;
                case 'weekdays': echo field('weekdays', $name, $label, $v, ['class' => 'full']); break;
                case 'timezone': echo field('select', $name, $label, $v, ['options' => array_combine($tz, $tz)]); break;
                case 'select': echo field('select', $name, $label, $v, ['options' => $def[2]]); break;
                default: echo field('text', $name, $label, $v);
            }
        endforeach; ?>
        </div>
        <div class="form-actions"><button class="btn primary" type="submit">Save <?= e(strtolower($tab)) ?></button></div>
      </form>
    </div>
  </div>
<?php elseif ($tab === 'Lookups'): ?>
  <div class="grid">
    <?php foreach (['infrastructure_provider' => 'Infrastructure providers', 'email_provider' => 'Email providers', 'lead_source' => 'Lead sources', 'industry' => 'Industries'] as $g => $label): ?>
      <div class="col-6"><div class="card">
        <div class="card-head"><h2><?= e($label) ?></h2></div>
        <div class="card-body">
          <ul class="checks">
            <?php foreach ($lookups[$g] ?? [] as $l): ?>
              <li><span style="flex:1"><?= e($l['value']) ?> <?= (int)$l['is_active'] ? '' : pill('Hidden', 'gray') ?></span>
                <button class="btn sm ghost" data-post="/settings/lookups/<?= (int)$l['id'] ?>"><?= (int)$l['is_active'] ? 'Hide' : 'Restore' ?></button></li>
            <?php endforeach; ?>
          </ul>
          <form method="post" action="<?= e(url('/settings/lookups')) ?>" data-ajax class="row mt-8">
            <?= csrf_field() ?><input type="hidden" name="group" value="<?= e($g) ?>">
            <input type="text" name="value" placeholder="New option" aria-label="New <?= e(strtolower($label)) ?> option" required style="flex:1">
            <button class="btn" type="submit"><?= icon('plus') ?>Add</button>
          </form>
        </div>
      </div></div>
    <?php endforeach; ?>
  </div>
<?php elseif ($tab === 'Backup & data'): ?>
  <div class="card" style="max-width:860px">
    <div class="card-head"><h2>Database backups</h2>
      <?php if (can('admin.backups')): ?><button class="btn primary" data-post="/settings/backup" data-confirm="Create a full SQL backup of the database in storage/backups now?"><?= icon('download') ?>Create backup now</button><?php endif; ?>
    </div>
    <div class="card-body tight">
      <?php if (!$backups): ?>
        <div class="empty"><?= icon('archive') ?><h3>No backups yet</h3><p>Create one now, or schedule <code>php scripts/backup_database.php</code> with cron. The app never restores automatically; see the README for manual restore steps.</p></div>
      <?php else: ?>
        <div class="table-wrap"><table class="table"><thead><tr><th>File</th><th class="num">Size</th><th>Created (UTC)</th><th></th></tr></thead><tbody>
          <?php foreach ($backups as $b): ?>
            <tr><td class="mono"><?= e($b['name']) ?></td><td class="num"><?= e(number_format($b['size'] / 1024, 1)) ?> KB</td><td><?= e($b['modified']) ?></td>
              <td class="actions"><a class="btn sm" href="<?= e(url('/settings/backup/' . $b['name'])) ?>"><?= icon('download') ?>Download</a></td></tr>
          <?php endforeach; ?>
        </tbody></table></div>
      <?php endif; ?>
    </div>
  </div>
<?php else: ?>
  <div class="card" style="max-width:860px">
    <div class="card-head"><h2>Demo data</h2></div>
    <div class="card-body">
      <p>Demo data is off by default. It creates three clearly fictional workspaces prefixed <strong>“DEMO —”</strong> (healthy, at risk and critical) with 30 days of daily data, all flagged <code>is_demo = 1</code>.</p>
      <p class="muted">Removing demo data deletes only rows flagged as demo, in foreign-key order. Real data is never touched.</p>
      <div class="row mt-16">
        <button class="btn primary" data-post="/settings/demo/enable" data-confirm="Create three fictional DEMO workspaces with 30 days of data?" <?= $demoCount ? 'disabled' : '' ?>><?= icon('sparkles') ?>Enable demo data</button>
        <button class="btn danger" data-post="/settings/demo/remove" data-confirm="Delete every demo row (is_demo = 1)? Real data is not affected." data-confirm-danger="1" <?= $demoCount ? '' : 'disabled' ?>><?= icon('x') ?>Remove demo data</button>
        <span class="muted small"><?= (int)$demoCount ?> demo workspace(s) present.</span>
      </div>
    </div>
  </div>
<?php endif; ?>
