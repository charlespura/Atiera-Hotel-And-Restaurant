<?php
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/hr.php';
hr_require_any('role.assign', 'rbac.manage');

const RBAC_BUILT_IN = ['Super Admin', 'Admin', 'Manager', 'Employee', 'Recruiter', 'Interviewer', 'Training Officer', 'HR3 Admin', 'Payroll Officer', 'Finance'];
$canManage = hr_can('rbac.manage');

if (hr_is_post()) {
    hr_csrf_check();
    hr_require('rbac.manage');
    $action = hr_in('action');
    try {
        if (in_array($action, ['create', 'delete'], true)) {
            hr_step_up_require($action === 'create' ? 'create a role' : 'delete a role');
        }
        if ($action === 'create') {
            $name = trim(preg_replace('/\s+/', ' ', hr_in('name')));
            if ($name === '' || strlen($name) > 64) {
                throw new RuntimeException('Enter a role name (up to 64 characters).');
            }
            $newId = hr_uuid();
            hr_exec("INSERT INTO roles (role_id, name, description) VALUES (?, ?, ?)", [$newId, $name, hr_in('description') ?: null]);
            hr_audit('rbac.role.create', ['name' => $name]);
            // A new role starts with no permissions: open it in the matrix to give it some.
            hr_flash('success', "Role \"$name\" created with no permissions. Choose what it can do below.");
            hr_redirect(app_url('/rbac/matrix.php?role=' . rawurlencode($newId)));
        }
        if ($action === 'describe') {
            $role = hr_one("SELECT name FROM roles WHERE role_id = ?", [hr_in('role_id')]);
            if (!$role) {
                throw new RuntimeException('Role not found.');
            }
            hr_exec("UPDATE roles SET description = ? WHERE role_id = ?", [hr_in('description') ?: null, hr_in('role_id')]);
            hr_audit('rbac.role.describe', ['name' => $role['name']]);
            hr_flash('success', 'Description saved.');
        }
        if ($action === 'delete') {
            $role = hr_one("SELECT * FROM roles WHERE role_id = ?", [hr_in('role_id')]);
            if (!$role || in_array($role['name'], RBAC_BUILT_IN, true)) {
                throw new RuntimeException('Built-in roles cannot be deleted.');
            }
            $holders = (int) hr_val("SELECT COUNT(*) FROM user_roles WHERE role_id = ?", [$role['role_id']]);
            if ($holders > 0) {
                throw new RuntimeException("\"{$role['name']}\" still has $holders user(s). Remove it from them in User roles first.");
            }
            hr_exec("DELETE FROM roles WHERE role_id = ?", [$role['role_id']]);
            hr_audit('rbac.role.delete', ['name' => $role['name']]);
            hr_flash('info', "Role \"{$role['name']}\" deleted.");
        }
    } catch (mysqli_sql_exception $error) {
        hr_flash('danger', 'A role with that name already exists.');
    } catch (RuntimeException $error) {
        hr_flash('danger', $error->getMessage());
    }
    hr_redirect(hr_self());
}

$roles = hr_all("SELECT r.*, (SELECT COUNT(*) FROM user_roles ur WHERE ur.role_id = r.role_id) AS users,
                        (SELECT COUNT(*) FROM role_permissions rp JOIN permissions p ON p.permission_id = rp.permission_id WHERE rp.role_id = r.role_id AND p.name LIKE '%.%') AS perms
                   FROM roles r ORDER BY FIELD(r.name, 'Super Admin', 'Admin', 'Manager', 'Employee') DESC, r.name");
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
        <td data-label="Users"><a class="hr-link" href="<?= hr_e(app_url('/rbac/assignments.php?role=' . rawurlencode($r['role_id']))) ?>"><?= (int) $r['users'] ?></a></td>
        <td data-label="Permissions"><a class="hr-link" href="<?= hr_e(app_url('/rbac/matrix.php')) ?>"><?= (int) $r['perms'] ?></a></td>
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
