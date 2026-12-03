<?php
/**
 * HR3 Claim event types (claims.approve, department scope): what a claim is for (e.g. a training or a business
 * trip). Only active types are offered when filing a claim. A type used by a claim is kept for the record.
 */
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/hr.php';

if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');
    $id = hr_in('event_type_id');
    if ($action === 'save') {
        $row = [
            'event_name' => mb_substr(hr_in('event_name'), 0, 100),
            'description' => mb_substr(hr_in('description'), 0, 255),
            'is_active' => hr_in('is_active') !== '' ? 1 : 0,
        ];
        $before = $id !== '' ? hr_one('SELECT event_name, description, is_active FROM claim_event_types WHERE event_type_id = ?', [$id]) : null;
        if ($row['event_name'] === '') {
            hr_flash('danger', 'Event name is required.');
            hr_redirect(hr_self(['edit' => $id !== '' ? $id : 'new']));
        } elseif (hr_val('SELECT 1 FROM claim_event_types WHERE event_name = ? AND event_type_id <> ?', [$row['event_name'], $id])) {
            hr_flash('danger', 'An event type with the same name already exists.');
            hr_redirect(hr_self(['edit' => $id !== '' ? $id : 'new']));
        } elseif ($before) {
            hr_exec('UPDATE claim_event_types SET event_name = ?, description = ?, is_active = ? WHERE event_type_id = ?', [...array_values($row), $id]);
            app_audit('claims.event_type.update', ['description' => 'Changed the claim event type ' . $row['event_name'], 'details' => ['event_type_id' => $id], 'before' => $before, 'after' => $row]);
            hr_flash('success', 'Event type updated.');
        } else {
            hr_exec('INSERT INTO claim_event_types (event_type_id, event_name, description, is_active, created_at) VALUES (?, ?, ?, ?, NOW())', [uniqid(), ...array_values($row)]);
            app_audit('claims.event_type.create', ['description' => 'Added the claim event type ' . $row['event_name']]);
            hr_flash('success', 'Event type ' . $row['event_name'] . ' added.');
        }
    }
    if ($action === 'delete') {
        $type = hr_one('SELECT * FROM claim_event_types WHERE event_type_id = ?', [$id]);
        if (!$type) {
            hr_flash('danger', 'Event type not found.');
        } elseif (hr_val('SELECT 1 FROM claims WHERE event_type_id = ? LIMIT 1', [$id])) {
            hr_flash('danger', 'This event type is used by claims, so it is kept for the record. Make it inactive instead.');
        } else {
            hr_exec('DELETE FROM claim_event_types WHERE event_type_id = ?', [$id]);
            app_audit('claims.event_type.delete', ['description' => 'Deleted the claim event type ' . $type['event_name'], 'details' => ['event_type_id' => $id]]);
            hr_flash('success', 'Event type deleted.');
        }
    }
    hr_redirect(hr_self());
}

$events = hr_all('SELECT t.*, (SELECT COUNT(*) FROM claims c WHERE c.event_type_id = t.event_type_id) AS used FROM claim_event_types t ORDER BY t.created_at DESC');
$edit = hr_get('edit');
$editing = $edit !== '' ? ($edit === 'new' ? [] : hr_one('SELECT * FROM claim_event_types WHERE event_type_id = ?', [$edit])) : null;
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Claim event types'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Claims and reimbursement', 'claims'); ?>

<div class="hr-split hr-split-form">
  <section class="hr-card">
    <div class="hr-card-title">Event types <small>Click a name to change it</small></div>
    <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Event</th><th>Description</th><th>Status</th><th class="hr-num">Claims</th><th>Added</th><th></th></tr></thead><tbody>
    <?php foreach ($events as $t): ?>
      <tr>
        <td data-label="Event"><a class="hr-link" href="<?= hr_e(hr_self(['edit' => $t['event_type_id']])) ?>"><strong><?= hr_e($t['event_name']) ?></strong></a></td>
        <td data-label="Description"><?= hr_e($t['description'] ?: '—') ?></td>
        <td data-label="Status"><?= hr_badge((int) $t['is_active'] ? 'Active' : 'Inactive') ?></td>
        <td data-label="Claims" class="hr-num"><?= (int) $t['used'] ?></td>
        <td data-label="Added"><?= hr_e(hr_datetime($t['created_at'])) ?></td>
        <td data-label="">
          <form method="post" class="hr-inline-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="event_type_id" value="<?= hr_e($t['event_type_id']) ?>">
            <button class="ui-action ui-action-delete" type="submit" data-ui-confirm="Delete <?= hr_e($t['event_name']) ?>?" data-ui-confirm-message="A type used by claims is kept for the record." data-ui-confirm-accept="Delete">Delete</button></form>
        </td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$events) echo hr_empty(6, 'No event types yet.'); ?>
    </tbody></table></div>
  </section>

  <aside class="hr-card">
    <?php if ($editing !== null): $t = $editing ?: ['is_active' => 1]; ?>
      <div class="hr-card-title"><?= $editing ? 'Edit ' . hr_e($editing['event_name']) : 'New event type' ?> <small><a class="hr-link" href="<?= hr_e(hr_self()) ?>">Close</a></small></div>
      <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="event_type_id" value="<?= hr_e($t['event_type_id'] ?? '') ?>">
        <label class="hr-field"><span>Event name</span><input name="event_name" required maxlength="100" value="<?= hr_e($t['event_name'] ?? '') ?>"></label>
        <label class="hr-field"><span>Description</span><input name="description" maxlength="255" value="<?= hr_e($t['description'] ?? '') ?>"></label>
        <label class="hr-check"><input type="checkbox" name="is_active" value="1" <?= (int) $t['is_active'] ? 'checked' : '' ?>> <span>Active (offered when filing a claim)</span></label>
        <button class="ui-button ui-button-primary" type="submit">Save event type</button>
      </form>
    <?php else: ?>
      <div class="hr-card-title">How event types work</div>
      <ol class="hr-timeline">
        <li>Employees choose an <strong>active</strong> event type when they file a claim.</li>
        <li>Make a type <strong>inactive</strong> to stop offering it; old claims keep it.</li>
        <li>A type used by a claim can't be deleted.</li>
      </ol>
      <a class="ui-button ui-button-primary" href="<?= hr_e(hr_self(['edit' => 'new'])) ?>">+ New event type</a>
    <?php endif; ?>
  </aside>
</div>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
