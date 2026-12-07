<?php
/**
 * HR3 Shift request statuses (schedule.manage, department scope). The shift request rules
 * (app/Support/hr3/shift_requests.php) look up pending, approved, rejected and cancelled by name, so those four are
 * built in: their description and active flag can change, never their name, and they are never deleted.
 * A status used by a shift request is kept for the record.
 */
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/hr.php';
if (!hr_scope_at_least('schedule.manage', 'department')) {
    hr_forbidden();
}
const SHIFT_SYSTEM_STATUSES = ['pending', 'approved', 'rejected', 'cancelled'];

if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');
    $id = hr_in('status_id');
    $before = $id !== '' ? hr_one('SELECT * FROM request_statuses WHERE status_id = ?', [$id]) : null;
    $system = $before && in_array(strtolower($before['status_name']), SHIFT_SYSTEM_STATUSES, true);
    if ($action === 'save') {
        $row = [
            'status_name' => $system ? $before['status_name'] : mb_substr(hr_in('status_name'), 0, 32),
            'description' => mb_substr(hr_in('description'), 0, 255),
            'is_active' => hr_in('is_active') !== '' ? 1 : 0,
        ];
        if ($row['status_name'] === '') {
            hr_flash('danger', 'Status name is required.');
            hr_redirect(hr_self(['edit' => $id !== '' ? $id : 'new']));
        } elseif (hr_val('SELECT 1 FROM request_statuses WHERE status_name = ? AND status_id <> ?', [$row['status_name'], $id])) {
            hr_flash('danger', 'A status with the same name already exists.');
            hr_redirect(hr_self(['edit' => $id !== '' ? $id : 'new']));
        } elseif ($before) {
            hr_exec('UPDATE request_statuses SET status_name = ?, description = ?, is_active = ?, updated_at = NOW() WHERE status_id = ?', [...array_values($row), $id]);
            app_audit('schedule.request_status.update', ['description' => 'Changed the shift request status ' . $row['status_name'], 'details' => ['status_id' => $id],
                'before' => array_intersect_key($before, $row), 'after' => $row]);
            hr_flash('success', 'Status updated.');
        } else {
            hr_exec('INSERT INTO request_statuses (status_id, status_name, description, is_active, created_at, updated_at) VALUES (UUID(), ?, ?, ?, NOW(), NOW())', array_values($row));
            app_audit('schedule.request_status.create', ['description' => 'Added the shift request status ' . $row['status_name']]);
            hr_flash('success', 'Status ' . $row['status_name'] . ' added.');
        }
    }
    if ($action === 'delete') {
        if (!$before) {
            hr_flash('danger', 'Status not found.');
        } elseif ($system) {
            hr_flash('danger', 'Pending, approved, rejected and cancelled are used by the shift request process and can\'t be deleted.');
        } elseif (hr_val('SELECT 1 FROM employee_shift_requests WHERE status_id = ? LIMIT 1', [$id])) {
            hr_flash('danger', 'This status is used by shift requests, so it is kept for the record. Make it inactive instead.');
        } else {
            hr_exec('DELETE FROM request_statuses WHERE status_id = ?', [$id]);
            app_audit('schedule.request_status.delete', ['description' => 'Deleted the shift request status ' . $before['status_name'], 'details' => ['status_id' => $id]]);
            hr_flash('success', 'Status deleted.');
        }
    }
    hr_redirect(hr_self());
}

$statuses = hr_all('SELECT s.*, (SELECT COUNT(*) FROM employee_shift_requests r WHERE r.status_id = s.status_id) AS used FROM request_statuses s ORDER BY s.created_at DESC');
$edit = hr_get('edit');
$editing = $edit !== '' ? ($edit === 'new' ? [] : hr_one('SELECT * FROM request_statuses WHERE status_id = ?', [$edit])) : null;
$isSystem = static fn (array $s): bool => in_array(strtolower($s['status_name']), SHIFT_SYSTEM_STATUSES, true);
// Values for the edit modal (hr_edit_attrs): built-in statuses keep their name.
$statusValues = static fn (array $s): array => ['status_id' => $s['status_id'] ?? '', 'status_name' => $s['status_name'], 'description' => $s['description'] ?? '',
    'is_active' => (int) $s['is_active'], '__lock' => isset($s['status_id']) && $isSystem($s) ? ['status_name'] : [], '__show' => isset($s['status_id']) && $isSystem($s) ? ['builtin'] : []];
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Shift request statuses'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Shift and schedule', 'shift'); ?>

<div class="hr-split hr-split-form">
  <section class="hr-card">
    <div class="flex items-center justify-between gap-4"><div class="hr-card-title">Shift request statuses</div>
      <a class="ui-button ui-button-primary" href="<?= hr_e(hr_self(['edit' => 'new'])) ?>"<?= hr_edit_attrs('statusModal', 'Add status', $statusValues(['is_active' => 1, 'status_name' => ''])) ?>>Add status</a></div>
    <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Status</th><th>Description</th><th>Active</th><th class="hr-num">Requests</th><th></th></tr></thead><tbody>
    <?php foreach ($statuses as $s): ?>
      <tr>
        <td data-label="Status"><a class="hr-link" href="<?= hr_e(hr_self(['edit' => $s['status_id']])) ?>"<?= hr_edit_attrs('statusModal', 'Edit status: ' . $s['status_name'], $statusValues($s)) ?>><?= hr_badge(ucfirst($s['status_name'])) ?></a>
          <?= $isSystem($s) ? '<small class="hr-muted">built in</small>' : '' ?></td>
        <td data-label="Description"><?= hr_e($s['description'] ?: '—') ?></td>
        <td data-label="Active"><?= hr_badge((int) $s['is_active'] ? 'Active' : 'Inactive') ?></td>
        <td data-label="Requests" class="hr-num"><?= (int) $s['used'] ?></td>
        <td data-label=""><div class="hr-actions"><a class="ui-action ui-action-edit ui-action-icon" data-ui-action="edit" aria-label="Edit <?= hr_e($s['status_name']) ?>" title="Edit <?= hr_e($s['status_name']) ?>" href="<?= hr_e(hr_self(['edit' => $s['status_id']])) ?>"<?= hr_edit_attrs('statusModal', 'Edit status: ' . $s['status_name'], $statusValues($s)) ?>></a><?php if (!$isSystem($s)): ?>
          <form method="post" class="hr-inline-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="status_id" value="<?= hr_e($s['status_id']) ?>">
            <button class="ui-action ui-action-delete ui-action-icon" data-ui-action="delete" aria-label="Delete <?= hr_e($s['status_name']) ?>" title="Delete" type="submit" data-ui-confirm="Delete <?= hr_e($s['status_name']) ?>?" data-ui-confirm-message="A status used by shift requests is kept for the record." data-ui-confirm-accept="Delete">Delete</button></form>
        <?php endif; ?></div></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$statuses) {
        echo hr_empty(5, 'No statuses yet.');
    } ?>
    </tbody></table></div>
  </section>

  <aside class="hr-card">
      <div class="hr-card-title">How statuses work</div>
      <ol class="hr-timeline">
        <li>A shift request starts <strong>pending</strong>.</li>
        <li>The manager <strong>approves</strong> or <strong>rejects</strong> it; the employee can <strong>cancel</strong> it while pending.</li>
        <li>These four are built in. Extra statuses are for reference only.</li>
      </ol>
  </aside>
</div>

<?php hr_shell_close(); ?>
</div>
<?php $s = $editing ?: ['is_active' => 1, 'status_name' => ''];
$locked = $editing && $isSystem($editing); ?>
<?php hr_edit_modal_open('statusModal', $editing ? 'Edit status: ' . $editing['status_name'] : 'Add status', $editing !== null); ?>
<form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="status_id" value="<?= hr_e($s['status_id'] ?? '') ?>">
  <label class="hr-field"><span>Status name<span data-edit-show="builtin"<?= $locked ? '' : ' hidden' ?>> (built in, can't be renamed)</span></span><input name="status_name" required maxlength="32" value="<?= hr_e($s['status_name']) ?>" <?= $locked ? 'readonly' : '' ?>></label>
  <label class="hr-field"><span>Description</span><input name="description" maxlength="255" value="<?= hr_e($s['description'] ?? '') ?>"></label>
  <label class="hr-check"><input type="checkbox" name="is_active" value="1" <?= (int) $s['is_active'] ? 'checked' : '' ?>> <span>Active</span></label>
  <?= hr_edit_modal_footer(hr_self(), 'Save status') ?>
</form>
<?php hr_edit_modal_close(); ?>
</body>
</html>
