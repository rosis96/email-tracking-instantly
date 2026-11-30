<?php
/** @var string $content */
$u = current_user();
$theme = $u['prefs']['theme'] ?? 'system';
$collapsed = (int)($u['prefs']['sidebar_collapsed'] ?? 0) === 1;
$path = $request->path ?? '/';
$active = static function (string $prefix) use ($path): string {
    if ($prefix === '/') {
        return $path === '/' || $path === '/dashboard' ? ' active' : '';
    }
    return ($path === $prefix || str_starts_with($path, $prefix . '/')) ? ' active' : '';
};
$keep = array_filter(['workspace' => $selectedWorkspace ?? null, 'range' => ($range['key'] ?? null) !== 'this_month' ? ($range['key'] ?? null) : null,
    'from' => ($range['key'] ?? '') === 'custom' ? $range['from'] : null, 'to' => ($range['key'] ?? '') === 'custom' ? $range['to'] : null]);
$nav = [
    'Overview' => [
        ['/', 'layout-dashboard', 'Master Dashboard', 'workspace.view'],
        ['/calendar', 'calendar', 'Campaign Calendar', 'workspace.view'],
        ['/alerts', 'bell', 'Alerts & Actions', 'workspace.view', $navAlerts ?? 0],
        ['/tasks', 'list-checks', 'Tasks', 'workspace.view'],
    ],
    'Campaign Operations' => [
        ['/workspaces', 'briefcase', 'Workspaces', 'workspace.view'],
        ['/campaigns', 'send', 'All Campaigns', 'workspace.view'],
        ['/planner', 'calculator', 'Campaign Planner', 'forecast.edit'],
        ['/backups', 'life-buoy', 'Backup Campaigns', 'workspace.view'],
        ['/daily', 'table', 'Daily Updates', 'daily.submit'],
    ],
    'Infrastructure & Preparation' => [
        ['/infrastructure', 'server', 'Sending Infrastructure', 'workspace.view'],
        ['/warmup', 'flame', 'Warm-up Tracker', 'workspace.view'],
        ['/leads', 'users', 'Lead Inventory', 'workspace.view'],
    ],
    'Analytics' => [
        ['/analytics/expected', 'gauge', 'Expected vs. Actual', 'report.view'],
        ['/meetings', 'calendar-check', 'Meeting Performance', 'report.view'],
        ['/reports', 'chart-column', 'Historical Reports', 'report.view'],
    ],
    'Administration' => [
        ['/users', 'user-cog', 'Team Members', 'admin.users'],
        ['/audit', 'scroll-text', 'Activity Log', 'audit.view'],
        ['/settings', 'settings', 'Settings', 'admin.settings'],
    ],
];
$titleText = $pageTitle ?? 'RevCadence';
?><!doctype html>
<html lang="en" data-theme-pref="<?= e($theme) ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="<?= e(csrf_token()) ?>">
<meta name="base-url" content="<?= e(base_path_prefix()) ?>">
<title><?= e($titleText) ?> · RevCadence Campaign OS</title>
<script>
(function () {
  var p = document.documentElement.getAttribute('data-theme-pref');
  var dark = p === 'dark' || (p === 'system' && window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches);
  document.documentElement.setAttribute('data-theme', dark ? 'dark' : 'light');
})();
</script>
<link rel="preload" href="<?= e(asset('vendor/inter/inter-latin-400-normal.woff2')) ?>" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
<?php foreach (($styles ?? []) as $st): ?><link rel="stylesheet" href="<?= e(asset('css/' . $st . '.css')) ?>">
<?php endforeach; ?>
<link rel="icon" href="<?= e(asset('images/favicon.svg')) ?>" type="image/svg+xml">
</head>
<body>
<a class="skip-link" href="#main">Skip to content</a>
<div class="shell<?= $collapsed ? ' collapsed' : '' ?>" id="shell">
  <aside class="sidebar" aria-label="Main navigation">
    <a class="brand" href="<?= e(url('/', $keep)) ?>"><span class="logo" aria-hidden="true">R</span><span class="label">RevCadence</span></a>
    <nav class="nav">
      <?php foreach ($nav as $group => $items):
          $visible = array_filter($items, static fn($i) => can($i[3]));
          if (!$visible) { continue; } ?>
        <div class="nav-group"><?= e($group) ?></div>
        <?php foreach ($visible as $i): ?>
          <a href="<?= e(url($i[0], $keep)) ?>" class="<?= $active($i[0]) ?>" title="<?= e($i[2]) ?>"<?= $active($i[0]) ? ' aria-current="page"' : '' ?>>
            <?= icon($i[1]) ?><span class="label"><?= e($i[2]) ?></span>
            <?php if (!empty($i[4])): ?><span class="count" aria-label="<?= (int)$i[4] ?> open"><?= (int)$i[4] ?></span><?php endif; ?>
          </a>
        <?php endforeach; ?>
      <?php endforeach; ?>
    </nav>
    <div class="sidebar-foot">
      <button type="button" class="btn ghost sm" data-action="toggle-sidebar" aria-label="Collapse sidebar" title="Collapse sidebar"><?= icon('panel-left') ?><span class="label">Collapse</span></button>
    </div>
  </aside>
  <div class="main">
    <header class="header">
      <button type="button" class="btn ghost icon-only menu-toggle" data-action="open-drawer" aria-label="Open navigation"><?= icon('menu') ?></button>
      <div class="titles">
        <?php if (!empty($breadcrumbs)): ?>
          <div class="breadcrumb"><?php foreach ($breadcrumbs as $i => $b): ?><?= $i ? ' / ' : '' ?><?php if (!empty($b[1])): ?><a href="<?= e(url($b[1], $keep)) ?>"><?= e($b[0]) ?></a><?php else: ?><?= e($b[0]) ?><?php endif; ?><?php endforeach; ?></div>
        <?php endif; ?>
        <h1><?= e($titleText) ?></h1>
      </div>
      <div class="header-tools">
        <div class="dropdown hide-sm" data-dropdown>
          <button type="button" class="btn" data-toggle aria-haspopup="true" aria-expanded="false"><?= icon('briefcase') ?><span><?= e(isset($selectedWorkspace, $navWorkspaces[$selectedWorkspace]) ? $navWorkspaces[$selectedWorkspace] : 'All workspaces') ?></span><?= icon('chevron-down') ?></button>
          <div class="dropdown-menu" style="min-width:260px">
            <input type="search" placeholder="Search workspaces" aria-label="Search workspaces" data-filter-list>
            <div class="scroll" data-list>
              <a href="<?= e(query_with(['workspace' => null, 'page' => null])) ?>">All workspaces</a>
              <?php foreach (($navWorkspaces ?? []) as $wid => $wname): ?>
                <a href="<?= e(query_with(['workspace' => $wid, 'page' => null])) ?>" data-text="<?= e(strtolower($wname)) ?>"><?= e($wname) ?></a>
              <?php endforeach; ?>
            </div>
          </div>
        </div>
        <div class="dropdown hide-sm" data-dropdown>
          <button type="button" class="btn" data-toggle aria-haspopup="true" aria-expanded="false"><?= icon('calendar') ?><span><?= e($range['label'] ?? 'This month') ?></span><?= icon('chevron-down') ?></button>
          <div class="dropdown-menu" style="min-width:240px">
            <?php foreach (['today' => 'Today', 'yesterday' => 'Yesterday', 'this_week' => 'This week', 'last_week' => 'Last week', 'this_month' => 'This month', 'last_month' => 'Last month', 'billing_cycle' => 'Client billing cycle'] as $k => $l): ?>
              <a href="<?= e(query_with(['range' => $k, 'from' => null, 'to' => null, 'page' => null])) ?>"><?= e($l) ?></a>
            <?php endforeach; ?>
            <div class="sep"></div>
            <form method="get" action="<?= e(url($path)) ?>" class="stack-sm" style="padding:6px 10px">
              <?php foreach ($request->query as $qk => $qv): if (in_array($qk, ['range', 'from', 'to', 'page'], true) || is_array($qv)) { continue; } ?>
                <input type="hidden" name="<?= e($qk) ?>" value="<?= e($qv) ?>">
              <?php endforeach; ?>
              <input type="hidden" name="range" value="custom">
              <label>Custom range</label>
              <input type="date" name="from" value="<?= e($range['from'] ?? '') ?>" aria-label="From date">
              <input type="date" name="to" value="<?= e($range['to'] ?? '') ?>" aria-label="To date">
              <button class="btn sm primary" type="submit">Apply</button>
            </form>
          </div>
        </div>
        <div class="dropdown" data-dropdown data-notifications>
          <button type="button" class="btn ghost icon-only" data-toggle aria-haspopup="true" aria-expanded="false" aria-label="Notifications (<?= (int)($navUnread ?? 0) ?> unread)">
            <?= icon('bell') ?><?php if (($navUnread ?? 0) > 0): ?><span class="pill red" style="position:absolute;top:-2px;right:-4px;padding:0 5px;font-size:10px;line-height:14px"><?= (int)$navUnread ?></span><?php endif; ?>
          </button>
          <div class="dropdown-menu" style="width:340px">
            <div class="row between" style="padding:4px 8px"><strong>Notifications</strong><button type="button" class="btn ghost sm" data-action="mark-all-read">Mark all read</button></div>
            <div class="scroll" data-notification-list><div class="muted small" style="padding:8px">Loading…</div></div>
          </div>
        </div>
        <button type="button" class="btn ghost icon-only" data-action="toggle-theme" aria-label="Toggle theme" title="Theme: <?= e($theme) ?>"><?= icon($theme === 'dark' ? 'moon' : ($theme === 'light' ? 'sun' : 'monitor')) ?></button>
        <div class="dropdown" data-dropdown>
          <button type="button" class="btn ghost" data-toggle aria-haspopup="true" aria-expanded="false"><?= icon('user') ?><span class="hide-sm"><?= e($u['name'] ?? '') ?></span></button>
          <div class="dropdown-menu">
            <div class="muted small" style="padding:6px 10px"><?= e($u['email'] ?? '') ?><br><?= e($u['role_name'] ?? '') ?></div>
            <div class="sep"></div>
            <a href="<?= e(url('/account')) ?>"><?= icon('settings') ?>Preferences</a>
            <form method="post" action="<?= e(url('/logout')) ?>"><?= csrf_field() ?><button type="submit"><?= icon('log-out') ?>Log out</button></form>
          </div>
        </div>
      </div>
    </header>
    <main class="content" id="main" tabindex="-1">
      <?php foreach (($flash ?? []) as $type => $msg): ?>
        <div class="flash <?= e($type === 'success' ? '' : $type) ?>" role="status"><?= e($msg) ?></div>
      <?php endforeach; ?>
      <?= $content ?>
    </main>
  </div>
</div>
<div class="overlay" id="overlay"></div>
<aside class="side-panel" id="side-panel" role="dialog" aria-modal="true" aria-labelledby="panel-title">
  <div class="panel-head"><h2 id="panel-title">Details</h2><button type="button" class="btn ghost icon-only" data-action="close-panel" aria-label="Close panel"><?= icon('x') ?></button></div>
  <div class="panel-body" id="panel-body"></div>
</aside>
<div class="modal" id="modal" role="dialog" aria-modal="true" aria-labelledby="modal-title">
  <div class="modal-body"><h2 id="modal-title">Confirm</h2><p id="modal-text" class="muted mt-8"></p><div id="modal-extra"></div></div>
  <div class="modal-foot"><button type="button" class="btn" data-action="modal-cancel">Cancel</button><button type="button" class="btn primary" data-action="modal-ok">Confirm</button></div>
</div>
<div class="toasts" id="toasts" aria-live="polite"></div>
<script src="<?= e(asset('vendor/chartjs/chart.umd.js')) ?>" defer></script>
<script type="module" src="<?= e(asset('js/app.js')) ?>"></script>
<?php foreach (($scripts ?? []) as $s): ?>
<script type="module" src="<?= e(asset('js/' . $s . '.js')) ?>"></script>
<?php endforeach; ?>
</body>
</html>
