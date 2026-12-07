<?php
/**
 * shared/rbac/roles.php, drawn by app/Http/Controllers/Shared/Rbac/RolesController.php.
 *
 * Values from the controller: $canManage, $roles.
 */
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Roles'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Roles & Permissions', 'rbac'); ?>

<div class="<?= $canManage ? 'hr-split hr-split-form' : '' ?>">
  <section class="hr-card">
    <div class="hr-card-title">Roles <small>A user can have several roles; they get the widest scope of each permission</small></div>
    <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Role</th><th>Description</th><th>Users</th><th>Permissions</th><th></th></tr></thead><tbody>
    <?php foreach ($roles as $r): ?>
      <tr>
        <td data-label="Role"><strong><?= hr_e($r['name']) ?></strong><?= in_array($r['name'], RBAC_BUILT_IN, true) ? ' <small class="hr-muted">built-in</small>' : '' ?></td>
        <td data-label="Description"><?php if ($canManage): ?><form method="post" class="hr-inline-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="describe"><input type="hidden" name="role_id" value="<?= hr_e($r['role_id']) ?>">
            <input class="hr-input" name="description" value="<?= hr_e($r['description']) ?>" style="width:280px"><button class="ui-action">Save</button></form><?php else: ?><?= hr_e($r['description']) ?><?php endif; ?></td>
        <td data-label="Users"><a class="hr-link" href="<?= hr_e(app_url('/shared/rbac/assignments.php?role=' . rawurlencode($r['role_id']))) ?>"><?= (int) $r['users'] ?></a></td>
        <td data-label="Permissions"><a class="hr-link" href="<?= hr_e(app_url('/shared/rbac/matrix.php')) ?>"><?= (int) $r['perms'] ?></a></td>
        <td data-label=""><?php if ($canManage && !in_array($r['name'], RBAC_BUILT_IN, true)): ?><form method="post" class="hr-inline-form"><?= hr_csrf_field() ?><input type="hidden" name="role_id" value="<?= hr_e($r['role_id']) ?>"><button data-step-up="delete a role" data-ui-confirm="Delete this role?" data-ui-confirm-message="The role and its permissions are removed. Roles that still have users cannot be deleted." data-ui-confirm-accept="Delete" class="ui-action ui-action-delete ui-action-icon" data-ui-action="delete" aria-label="Delete" title="Delete" name="action" value="delete">Delete</button></form><?php endif; ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody></table></div>
  </section>
  <?php if ($canManage): ?>
  <aside class="hr-card">
    <div class="hr-card-title">New role</div>
    <form method="post" class="hr-form" data-step-up="create a role"><?= hr_csrf_field() ?><input type="hidden" name="action" value="create">
      <label class="hr-field"><span>Name</span><input name="name" required maxlength="64" placeholder="Front Office Supervisor"></label>
      <label class="hr-field"><span>Description</span><input name="description" maxlength="255"></label>
      <button class="ui-button ui-button-primary" type="submit">Create role</button>
    </form>
    <p class="hr-muted">Only a Super Admin can create, rename the description of, or delete roles. A new role starts with no permissions. Built-in roles and roles that still have users cannot be deleted.</p>
    <p class="hr-muted">Old HR3 pages still check the role names Admin, Manager, Finance and Employee. New roles only affect the new HR1/HR2/HR4 modules and the sidebar.</p>
  </aside>
  <?php endif; ?>
</div>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
