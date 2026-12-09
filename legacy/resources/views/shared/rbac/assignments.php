<?php
/**
 * shared/rbac/assignments.php, drawn by app/Http/Controllers/Shared/Rbac/AssignmentsController.php.
 *
 * Values from the controller: $canSeeAudit, $roleFilter, $roleNames, $roles, $search, $users.
 */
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
        <?php if ($canSeeAudit): ?><br><a class="hr-link" data-export-ignore href="<?= hr_e(app_url('/shared/rbac/audit-trail.php') . '?actor=' . rawurlencode($u['user_id'])) ?>"><small>Activity</small></a><?php endif; ?></td>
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
