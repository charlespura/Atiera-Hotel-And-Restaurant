<?php
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/hr.php';
hr_require_any('role.assign', 'rbac.manage');

$canManage = hr_can('rbac.manage');
$roles = hr_all("SELECT role_id, name FROM roles ORDER BY FIELD(name, 'Employee', 'Manager', 'Interviewer', 'Recruiter', 'Training Officer', 'HR3 Admin', 'Payroll Officer', 'Finance', 'Administrative Officer', 'Admin', 'Super Admin'), name");
$permissions = hr_all("SELECT permission_id, name, module, description FROM permissions WHERE name LIKE '%.%' ORDER BY FIELD(module, 'HR1', 'HR2', 'HR3', 'HR4', 'ADM', 'CORE1', 'CORE2', 'LOG1', 'LOG2', 'FIN', 'SYS'), name");

if (hr_is_post()) {
    hr_csrf_check();
    hr_require('rbac.manage');
    $roleId = hr_in('role_id');
    try {
        hr_step_up_require('change role permissions');
    } catch (RuntimeException $error) {
        hr_flash('danger', $error->getMessage());
        hr_redirect(hr_self(['role' => $roleId]));
    }
    $role = null;
    foreach ($roles as $r) {
        if ($r['role_id'] === $roleId) {
            $role = $r;
        }
    }
    if (!$role || $role['name'] === 'Super Admin') {
        hr_flash('danger', $role ? 'Super Admin always has every permission.' : 'Choose a role.');
        hr_redirect(hr_self(['role' => $roleId]));
    }
    $changes = 0;
    hr_tx(function () use ($permissions, $roleId, &$changes) {
        foreach ($permissions as $perm) {
            $scope = $_POST['scope'][$perm['permission_id']] ?? '';
            if ($perm['name'] === 'rbac.manage') {
                $scope = ''; // managing roles stays with Super Admin only
            }
            if (in_array($scope, ['own', 'department', 'all'], true)) {
                $changes += hr_exec("INSERT INTO role_permissions (role_id, permission_id, scope) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE scope = VALUES(scope)", [$roleId, $perm['permission_id'], $scope]) > 0 ? 1 : 0;
            } else {
                $changes += hr_exec("DELETE FROM role_permissions WHERE role_id = ? AND permission_id = ?", [$roleId, $perm['permission_id']]);
            }
        }
    });
    hr_audit('rbac.matrix.update', ['role' => $role['name'], 'changes' => $changes]);
    hr_flash('success', "Saved $changes change(s) for {$role['name']}. They apply on the users' next click.");
    hr_redirect(hr_self(['role' => $roleId]));
}

$grants = [];
foreach (hr_all("SELECT role_id, permission_id, scope FROM role_permissions") as $row) {
    $grants[$row['role_id']][$row['permission_id']] = $row['scope'];
}
$editRole = hr_get('role');
$short = ['own' => 'O', 'department' => 'D', 'all' => 'A'];
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Permission matrix'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Roles & Permissions', 'rbac'); ?>

<?php if ($canManage): ?>
<section class="hr-card">
  <form method="get" class="hr-filters"><label class="hr-field"><span>Edit one role</span><select name="role" onchange="this.form.submit()">
    <?= hr_options_map(array_column(array_filter($roles, static fn ($r) => $r['name'] !== 'Super Admin'), 'name', 'role_id'), $editRole, true, 'Choose a role…') ?></select></label>
    <span class="hr-muted">O = own records · D = own department · A = all</span></form>
</section>
<?php endif; ?>

<?php if ($canManage && $editRole !== ''): $roleName = array_column($roles, 'name', 'role_id')[$editRole] ?? ''; ?>
<form method="post" class="hr-card" data-step-up="change role permissions"><?= hr_csrf_field() ?><input type="hidden" name="role_id" value="<?= hr_e($editRole) ?>">
  <div class="hr-card-title">Permissions of <?= hr_e($roleName) ?> <button class="ui-button ui-button-primary" type="submit">Save</button></div>
  <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Module</th><th>Permission</th><th>Scope</th></tr></thead><tbody>
  <?php foreach ($permissions as $perm): ?>
    <tr><td><?= hr_e($perm['module']) ?></td><td><code><?= hr_e($perm['name']) ?></code><br><small class="hr-muted"><?= hr_e($perm['description']) ?></small></td>
      <td><?php if ($perm['name'] === 'rbac.manage'): ?><span class="hr-muted">Super Admin only</span><?php else: ?><select class="hr-input" name="scope[<?= hr_e($perm['permission_id']) ?>]"><?= hr_options_map(['' => '— none', 'own' => 'Own', 'department' => 'Department', 'all' => 'All'], $grants[$editRole][$perm['permission_id']] ?? '') ?></select><?php endif; ?></td></tr>
  <?php endforeach; ?>
  </tbody></table></div>
  <button class="ui-button ui-button-primary" type="submit" style="margin-top:12px">Save</button>
</form>
<?php else: ?>
<section class="hr-card">
  <div class="hr-card-title">Permission matrix <small>Every staff user also has Employee, so self-service is granted once</small></div>
  <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Permission</th><?php foreach ($roles as $r): ?><th style="text-align:center"><?= hr_e($r['name']) ?></th><?php endforeach; ?></tr></thead><tbody>
  <?php $module = null;
    foreach ($permissions as $perm): if ($perm['module'] !== $module): $module = $perm['module']; ?>
    <tr><td colspan="<?= count($roles) + 1 ?>" class="hr-section-title" style="margin:0;padding-top:16px"><?= hr_e($module) ?></td></tr>
  <?php endif; ?>
    <tr><td title="<?= hr_e($perm['description']) ?>"><code><?= hr_e($perm['name']) ?></code></td>
      <?php foreach ($roles as $r): $scope = $grants[$r['role_id']][$perm['permission_id']] ?? null; ?>
        <td style="text-align:center"><?= $scope ? '<span class="hr-badge hr-badge-' . ($scope === 'all' ? 'success' : ($scope === 'department' ? 'info' : 'neutral')) . '" title="' . hr_e($scope) . '">' . $short[$scope] . '</span>' : '<span class="hr-muted">·</span>' ?></td>
      <?php endforeach; ?></tr>
  <?php endforeach; ?>
  </tbody></table></div>
</section>
<?php endif; ?>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
