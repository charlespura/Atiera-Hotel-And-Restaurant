<?php
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/hr.php';
hr_require_any('role.assign', 'rbac.manage');

const RBAC_PROTECTED = ['Admin', 'Super Admin'];
$me = hr_me();
$roles = hr_all("SELECT role_id, name FROM roles ORDER BY name");
$roleNames = array_column($roles, 'name', 'role_id');

if (hr_is_post()) {
    hr_csrf_check();
    $userId = hr_in('user_id');
    $roleId = hr_in('role_id');
    $action = hr_in('action');
    $roleName = $roleNames[$roleId] ?? null;
    $user = hr_one("SELECT user_id, username FROM users WHERE user_id = ?", [$userId]);
    try {
        if (!$user || !$roleName || !in_array($action, ['add', 'remove'], true)) {
            throw new RuntimeException('Choose a user and a role.');
        }
        hr_step_up_require($action === 'add' ? 'add this role' : 'remove this role');
        if (in_array($roleName, RBAC_PROTECTED, true) && !hr_can('rbac.manage')) {
            throw new RuntimeException("Only a Super Admin can grant or remove $roleName.");
        }
        if ($userId === $me['user_id']) {
            throw new RuntimeException('You cannot change your own roles. Ask another administrator.');
        }
        if ($action === 'remove' && $roleName === 'Super Admin' && (int) hr_val("SELECT COUNT(*) FROM user_roles WHERE role_id = ?", [$roleId]) <= 1) {
            throw new RuntimeException('At least one Super Admin must remain.');
        }
        if ($action === 'add') {
            hr_exec("INSERT IGNORE INTO user_roles (user_id, role_id, assigned_by) VALUES (?, ?, ?)", [$userId, $roleId, $me['user_id']]);
        } else {
            hr_exec("DELETE FROM user_roles WHERE user_id = ? AND role_id = ?", [$userId, $roleId]);
        }
        hr_audit('rbac.role.' . $action, ['role' => $roleName, 'username' => $user['username']], $userId);
        hr_flash('success', ($action === 'add' ? 'Added ' : 'Removed ') . "$roleName " . ($action === 'add' ? 'to ' : 'from ') . $user['username'] . '. It applies on their next click.');
    } catch (RuntimeException $error) {
        hr_flash('danger', $error->getMessage());
    }
    hr_redirect(hr_self(['q' => hr_get('q'), 'role' => hr_get('role')]));
}

$search = hr_get('q');
$roleFilter = hr_get('role');
$where = ['1 = 1'];
$params = [];
if ($search !== '') {
    $where[] = "(u.username LIKE ? OR u.email LIKE ? OR CONCAT(e.first_name, ' ', e.last_name) LIKE ?)";
    array_push($params, "%$search%", "%$search%", "%$search%");
}
if ($roleFilter !== '') {
    $where[] = "EXISTS (SELECT 1 FROM user_roles x WHERE x.user_id = u.user_id AND x.role_id = ?)";
    $params[] = $roleFilter;
}
$users = hr_all(
    "SELECT u.user_id, u.username, u.email, u.is_active, CONCAT(e.first_name, ' ', e.last_name) AS name, d.name AS department_name,
            (SELECT GROUP_CONCAT(r.role_id ORDER BY r.name) FROM user_roles ur JOIN roles r ON r.role_id = ur.role_id WHERE ur.user_id = u.user_id) AS role_ids
       FROM users u LEFT JOIN employees e ON e.user_id = u.user_id LEFT JOIN departments d ON d.department_id = e.department_id
      WHERE " . implode(' AND ', $where) . ' ORDER BY u.username',
    $params
);
$canSeeAudit = hr_can('audit.view');
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('User roles'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Roles & Permissions', 'rbac'); ?>

<section class="hr-card">
  <form method="get" class="hr-filters">
    <label class="hr-field"><span>Search</span><input name="q" value="<?= hr_e($search) ?>" placeholder="Username, email or name"></label>
    <label class="hr-field"><span>Role</span><select name="role"><?= hr_options_map($roleNames, $roleFilter, true, 'Any role') ?></select></label>
    <button class="ui-button ui-button-primary" type="submit">Filter</button>
  </form>
</section>

<section class="hr-card">
  <div class="hr-card-title">User roles <small>Give each person every role they need; Employee covers self-service</small></div>
  <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>User</th><th>Employee</th><th>Roles</th><th>Add role</th></tr></thead><tbody>
  <?php foreach ($users as $u): $userRoles = array_filter(explode(',', (string) $u['role_ids'])); ?>
    <tr>
      <td data-label="User"><strong><?= hr_e($u['username']) ?></strong> <?= $u['is_active'] ? '' : hr_badge('Terminated') ?><br><small class="hr-muted"><?= hr_e($u['email']) ?></small>
        <?php if ($canSeeAudit): ?><br><a class="hr-link" data-export-ignore href="<?= hr_e(app_url('/rbac/auditTrail.php') . '?actor=' . rawurlencode($u['user_id'])) ?>"><small>Activity</small></a><?php endif; ?></td>
      <td data-label="Employee"><?= hr_e($u['name'] ?: '—') ?><br><small class="hr-muted"><?= hr_e($u['department_name']) ?></small></td>
      <td data-label="Roles"><div class="hr-actions">
        <?php foreach ($userRoles as $roleId): $name = $roleNames[$roleId] ?? '?'; ?>
          <form method="post" class="hr-inline-form" data-step-up="change user roles"><?= hr_csrf_field() ?><input type="hidden" name="user_id" value="<?= hr_e($u['user_id']) ?>"><input type="hidden" name="role_id" value="<?= hr_e($roleId) ?>">
            <span class="hr-badge hr-badge-info"><?= hr_e($name) ?>
              <?php if (!in_array($name, RBAC_PROTECTED, true) || hr_can('rbac.manage')): ?><button name="action" value="remove" title="Remove <?= hr_e($name) ?>" aria-label="Remove <?= hr_e($name) ?>" style="border:0;background:none;color:inherit;cursor:pointer;padding:0 0 0 4px">×</button><?php endif; ?></span></form>
        <?php endforeach; ?>
        <?php if (!$userRoles): ?><span class="hr-muted">No role (cannot use HR modules)</span><?php endif; ?></div></td>
      <td data-label="Add role"><form method="post" class="hr-inline-form" data-step-up="change user roles"><?= hr_csrf_field() ?><input type="hidden" name="user_id" value="<?= hr_e($u['user_id']) ?>"><input type="hidden" name="action" value="add">
        <select class="hr-input" name="role_id" required><option value="">Role…</option>
          <?php foreach ($roles as $r): if (in_array($r['role_id'], $userRoles, true) || (in_array($r['name'], RBAC_PROTECTED, true) && !hr_can('rbac.manage'))) {
              continue;
          } ?>
            <option value="<?= hr_e($r['role_id']) ?>"><?= hr_e($r['name']) ?></option><?php endforeach; ?></select>
        <button class="ui-action">Add</button></form></td>
    </tr>
  <?php endforeach; ?>
  <?php if (!$users) {
      echo hr_empty(4, 'No users match.');
  } ?>
  </tbody></table></div>
</section>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
