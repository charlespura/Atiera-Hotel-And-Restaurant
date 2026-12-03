<?php
/**
 * HR3 Shift request types (schedule.manage, department scope): the kinds of shift request employees file in
 * Shift requests (reqShift.php), e.g. shift change or day off. Only active types are offered when filing.
 * A type already used by a shift request is kept for the record.
 */
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/hr.php';
if (!hr_scope_at_least('schedule.manage', 'department')) {
    hr_forbidden();
}

if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');
    $id = hr_in('type_id');
    if ($action === 'save') {
        $row = [
            'type_name' => mb_substr(hr_in('type_name'), 0, 32),
            'description' => mb_substr(hr_in('description'), 0, 255),
            'is_active' => hr_in('is_active') !== '' ? 1 : 0,
        ];
        $before = $id !== '' ? hr_one('SELECT * FROM request_types WHERE type_id = ?', [$id]) : null;
        if ($row['type_name'] === '') {
            hr_flash('danger', 'Type name is required.');
        } elseif (hr_val('SELECT 1 FROM request_types WHERE type_name = ? AND type_id <> ?', [$row['type_name'], $id])) {
            hr_flash('danger', 'A request type with the same name already exists.');
            hr_redirect(hr_self(['edit' => $id !== '' ? $id : 'new']));
        } elseif ($before) {
            hr_exec('UPDATE request_types SET type_name = ?, description = ?, is_active = ?, updated_at = NOW() WHERE type_id = ?', [...array_values($row), $id]);
            app_audit('schedule.request_type.update', ['description' => 'Changed the shift request type ' . $row['type_name'], 'details' => ['type_id' => $id],
                'before' => array_intersect_key($before, $row), 'after' => $row]);
            hr_flash('success', 'Request type updated.');
        } else {
            hr_exec('INSERT INTO request_types (type_id, type_name, description, is_active, created_at, updated_at) VALUES (UUID(), ?, ?, ?, NOW(), NOW())', array_values($row));
            app_audit('schedule.request_type.create', ['description' => 'Added the shift request type ' . $row['type_name']]);
            hr_flash('success', 'Request type ' . $row['type_name'] . ' added.');
        }
    }
    if ($action === 'delete') {
        $type = hr_one('SELECT * FROM request_types WHERE type_id = ?', [$id]);
        if (!$type) {
            hr_flash('danger', 'Request type not found.');
        } elseif (hr_val('SELECT 1 FROM employee_shift_requests WHERE request_type_id = ? LIMIT 1', [$id])) {
            hr_flash('danger', 'This request type is used by shift requests, so it is kept for the record. Make it inactive instead.');
        } else {
            hr_exec('DELETE FROM request_types WHERE type_id = ?', [$id]);
            app_audit('schedule.request_type.delete', ['description' => 'Deleted the shift request type ' . $type['type_name'], 'details' => ['type_id' => $id]]);
            hr_flash('success', 'Request type deleted.');
        }
    }
    hr_redirect(hr_self());
}

$types = hr_all('SELECT t.*, (SELECT COUNT(*) FROM employee_shift_requests r WHERE r.request_type_id = t.type_id) AS used FROM request_types t ORDER BY t.created_at DESC');
$edit = hr_get('edit');
$editing = $edit !== '' ? ($edit === 'new' ? [] : hr_one('SELECT * FROM request_types WHERE type_id = ?', [$edit])) : null;
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Shift request types'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Shift and schedule', 'shift'); ?>

<div class="hr-split hr-split-form">
  <section class="hr-card">
    <div class="hr-card-title">Shift request types <small>Click a name to change it</small></div>
    <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Type</th><th>Description</th><th>Status</th><th class="hr-num">Requests</th><th>Updated</th><th></th></tr></thead><tbody>
    <?php foreach ($types as $t): ?>
      <tr>
        <td data-label="Type"><a class="hr-link" href="<?= hr_e(hr_self(['edit' => $t['type_id']])) ?>"><strong><?= hr_e($t['type_name']) ?></strong></a></td>
        <td data-label="Description"><?= hr_e($t['description'] ?: '—') ?></td>
        <td data-label="Status"><?= hr_badge((int) $t['is_active'] ? 'Active' : 'Inactive') ?></td>
        <td data-label="Requests" class="hr-num"><?= (int) $t['used'] ?></td>
        <td data-label="Updated"><?= hr_e(hr_datetime($t['updated_at'])) ?></td>
        <td data-label="">
          <form method="post" class="hr-inline-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="type_id" value="<?= hr_e($t['type_id']) ?>">
            <button class="ui-action ui-action-delete" type="submit" data-ui-confirm="Delete <?= hr_e($t['type_name']) ?>?" data-ui-confirm-message="A type used by shift requests is kept for the record." data-ui-confirm-accept="Delete">Delete</button></form>
        </td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$types) echo hr_empty(6, 'No request types yet.'); ?>
    </tbody></table></div>
  </section>

  <aside class="hr-card">
    <?php if ($editing !== null): $t = $editing ?: ['is_active' => 1]; ?>
      <div class="hr-card-title"><?= $editing ? 'Edit ' . hr_e($editing['type_name']) : 'New request type' ?> <small><a class="hr-link" href="<?= hr_e(hr_self()) ?>">Close</a></small></div>
      <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="type_id" value="<?= hr_e($t['type_id'] ?? '') ?>">
        <label class="hr-field"><span>Type name</span><input name="type_name" required maxlength="32" value="<?= hr_e($t['type_name'] ?? '') ?>"></label>
        <label class="hr-field"><span>Description</span><input name="description" maxlength="255" value="<?= hr_e($t['description'] ?? '') ?>"></label>
        <label class="hr-check"><input type="checkbox" name="is_active" value="1" <?= (int) $t['is_active'] ? 'checked' : '' ?>> <span>Active (offered when filing a shift request)</span></label>
        <button class="ui-button ui-button-primary" type="submit">Save request type</button>
      </form>
    <?php else: ?>
      <div class="hr-card-title">How request types work</div>
      <ol class="hr-timeline">
        <li>Employees choose an <strong>active</strong> type when they file a shift request.</li>
        <li>Make a type <strong>inactive</strong> to stop offering it; old requests keep it.</li>
        <li>A type used by a request can't be deleted.</li>
      </ol>
      <a class="ui-button ui-button-primary" href="<?= hr_e(hr_self(['edit' => 'new'])) ?>">+ New request type</a>
    <?php endif; ?>
  </aside>
</div>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
