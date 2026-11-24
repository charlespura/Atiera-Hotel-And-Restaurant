<?php
require_once __DIR__ . '/../../bootstrap/app.php';
require_once HR3_ROOT . '/app/Support/hr.php';
hr_require_any('role.assign', 'rbac.manage');

const RBAC_BUILT_IN = ['Super Admin', 'Admin', 'Manager', 'Employee', 'Recruiter', 'Interviewer', 'Training Officer', 'HR3 Admin', 'Payroll Officer', 'Finance'];
$main = hr_main();
$canManage = hr_can('rbac.manage');

if (hr_is_post()) {
    hr_csrf_check();
    hr_require('rbac.manage');
    $action = hr_in('action');
    try {
        if ($action === 'create') {
            $name = trim(preg_replace('/\s+/', ' ', hr_in('name')));
            if ($name === '' || strlen($name) > 64) {
                throw new RuntimeException('Enter a role name (up to 64 characters).');
            }
            hr_exec("INSERT INTO $main.roles (role_id, name, description) VALUES (?, ?, ?)", [hr_uuid(), $name, hr_in('description') ?: null]);
            hr_audit('rbac.role.create', ['name' => $name]);
            hr_flash('success', "Role \"$name\" created. Give it permissions in the matrix.");
        }
        if ($action === 'describe') {
            hr_exec("UPDATE $main.roles SET description = ? WHERE role_id = ?", [hr_in('description') ?: null, hr_in('role_id')]);
            hr_flash('success', 'Description saved.');
        }
        if ($action === 'delete') {
            $role = hr_one("SELECT * FROM $main.roles WHERE role_id = ?", [hr_in('role_id')]);
            if (!$role || in_array($role['name'], RBAC_BUILT_IN, true)) {
                throw new RuntimeException('Built-in roles cannot be deleted.');
            }
            hr_exec("DELETE FROM $main.roles WHERE role_id = ?", [$role['role_id']]);
            hr_audit('rbac.role.delete', ['name' => $role['name']]);
            hr_flash('info', 'Role deleted. Users who had it lost its permissions.');
        }
    } catch (mysqli_sql_exception $error) {
        hr_flash('danger', 'A role with that name already exists.');
    } catch (RuntimeException $error) {
        hr_flash('danger', $error->getMessage());
    }
    hr_redirect(hr_self());
}

$roles = hr_all("SELECT r.*, (SELECT COUNT(*) FROM $main.user_roles ur WHERE ur.role_id = r.role_id) AS users,
                        (SELECT COUNT(*) FROM $main.role_permissions rp JOIN $main.permissions p ON p.permission_id = rp.permission_id WHERE rp.role_id = r.role_id AND p.name LIKE '%.%') AS perms
                   FROM $main.roles r ORDER BY FIELD(r.name, 'Super Admin', 'Admin', 'Manager', 'Employee') DESC, r.name");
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
        <td data-label="Users"><a class="hr-link" href="<?= hr_e(hr3_url('/rbac/assignments.php?role=' . rawurlencode($r['role_id']))) ?>"><?= (int) $r['users'] ?></a></td>
        <td data-label="Permissions"><a class="hr-link" href="<?= hr_e(hr3_url('/rbac/matrix.php')) ?>"><?= (int) $r['perms'] ?></a></td>
        <td data-label=""><?php if ($canManage && !in_array($r['name'], RBAC_BUILT_IN, true)): ?><form method="post" class="hr-inline-form"><?= hr_csrf_field() ?><input type="hidden" name="role_id" value="<?= hr_e($r['role_id']) ?>"><button data-ui-confirm="Delete this role?" data-ui-confirm-message="Users who have this role lose its permissions immediately." data-ui-confirm-accept="Delete" class="ui-action ui-action-delete ui-action-icon" data-ui-action="delete" aria-label="Delete" title="Delete" name="action" value="delete">Delete</button></form><?php endif; ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody></table></div>
  </section>
  <?php if ($canManage): ?>
  <aside class="hr-card">
    <div class="hr-card-title">New role</div>
    <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="create">
      <label class="hr-field"><span>Name</span><input name="name" required maxlength="64" placeholder="Front Office Supervisor"></label>
      <label class="hr-field"><span>Description</span><input name="description" maxlength="255"></label>
      <button class="ui-button ui-button-primary" type="submit">Create role</button>
    </form>
    <p class="hr-muted">Old HR3 pages still check the role names Admin, Manager, Finance and Employee. New roles only affect the new HR1/HR2/HR4 modules and the sidebar.</p>
  </aside>
  <?php endif; ?>
</div>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
