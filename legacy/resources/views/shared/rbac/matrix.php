<?php
/**
 * shared/rbac/matrix.php, drawn by app/Http/Controllers/Shared/Rbac/MatrixController.php.
 *
 * Values from the controller: $canManage, $editRole, $grants, $permissions, $roles, $short.
 */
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
