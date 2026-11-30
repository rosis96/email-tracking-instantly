<div class="page-head">
  <div class="desc">Invite people, set roles and assign workspaces. Deactivated users cannot sign in; their history keeps their name.</div>
  <a class="btn primary" href="<?= e(url('/users/create')) ?>" data-panel data-panel-title="Invite team member"><?= icon('user-plus') ?>Invite team member</a>
</div>
<div class="card">
  <form class="table-toolbar" method="get" data-table-filters="#users-table">
    <input type="search" name="q" value="<?= e($request->query['q'] ?? '') ?>" placeholder="Search name or email" aria-label="Search users">
    <select name="role" aria-label="Role"><option value="">All roles</option><?php foreach (['admin' => 'Administrator', 'campaign_manager' => 'Campaign Manager', 'team_member' => 'Team Member'] as $k => $v): ?><option value="<?= $k ?>" <?= ($request->query['role'] ?? '') === $k ? 'selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select>
    <select name="status" aria-label="Status"><option value="">Any status</option><option value="active" <?= ($request->query['status'] ?? '') === 'active' ? 'selected' : '' ?>>Active</option><option value="inactive" <?= ($request->query['status'] ?? '') === 'inactive' ? 'selected' : '' ?>>Deactivated</option></select>
  </form>
  <?php if (!$page['rows']): ?>
    <div class="empty"><?= icon('users') ?><h3>No users match</h3><p>Invite a campaign manager or team member to get started.</p></div>
  <?php else: ?>
  <div class="table-wrap"><table class="table" id="users-table">
    <thead><tr><th class="first"><?= sort_link('name', 'Name', $page) ?></th><th><?= sort_link('email', 'Email', $page) ?></th><th><?= sort_link('role', 'Role', $page) ?></th><th class="num">Workspaces</th><th>Status</th><th><?= sort_link('last', 'Last sign-in', $page) ?></th><th></th></tr></thead>
    <tbody>
    <?php foreach ($page['rows'] as $u): ?>
      <tr>
        <td class="first"><?= user_display($u['name'], $u['is_active']) ?><?= (int)$u['must_change_password'] ? ' ' . pill('Temp password', 'amber') : '' ?></td>
        <td><?= e($u['email']) ?></td>
        <td><?= e($u['role_name']) ?></td>
        <td class="num"><?= $u['role'] === 'admin' ? 'All' : (int)$u['ws_count'] ?></td>
        <td><?= (int)$u['is_active'] ? pill('Active', 'green') : pill('Deactivated', 'gray') ?></td>
        <td><?= e(rel_time($u['last_login_at'])) ?></td>
        <td class="actions">
          <a class="btn sm" href="<?= e(url('/users/' . $u['id'] . '/edit')) ?>" data-panel data-panel-title="Edit team member"><?= icon('pencil') ?>Edit</a>
          <?php if ((int)$u['id'] !== (int)current_user()['id']): ?>
            <?php if ((int)$u['is_active']): ?>
              <button class="btn sm danger" data-post="/users/<?= (int)$u['id'] ?>/deactivate" data-confirm="Deactivate <?= e($u['name']) ?>? They will not be able to sign in. You can reactivate them later." data-confirm-ok="Deactivate">Deactivate</button>
            <?php else: ?>
              <button class="btn sm" data-post="/users/<?= (int)$u['id'] ?>/reactivate">Reactivate</button>
            <?php endif; ?>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?= component('pagination', ['page' => $page]) ?>
  <?php endif; ?>
</div>
