<?php
/**
 * ADM Facilities reservation: rooms, halls and equipment. Vehicles moved to LOG2 Fleet on 2026-11-28 (trip
 * requests with a driver); halls are shared with CORE2 banquets, whose bookings appear here as approved.
 *   facility.reserve: book a facility (pending until approved). A booking that overlaps an
 *                     approved one is refused; attendees cannot exceed the capacity.
 *   facility.manage:  approve or reject bookings (re-checked for clashes), manage the facility list.
 *                     Their own bookings are approved at once when there is no clash.
 */
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/hr.php';
hr_require_any('facility.reserve', 'facility.manage');

$me = hr_me();
$canManage = hr_can('facility.manage');

$formError = '';
$formValues = [];
$formFacilityId = '';
/** The approved booking that overlaps [start, end) on this facility, if any. */
function facility_clash(string $facilityId, string $start, string $end, string $exceptId = ''): ?array
{
    return hr_one("SELECT r.*, CONCAT(e.first_name, ' ', e.last_name) AS name FROM facility_reservations r JOIN employees e ON e.employee_id = r.employee_id
                    WHERE r.facility_id = ? AND r.status = 'Approved' AND r.start_at < ? AND r.end_at > ? AND r.reservation_id <> ? LIMIT 1",
        [$facilityId, $end, $start, $exceptId]);
}

function facility_span(array $r): string
{
    return hr_date($r['start_at'], 'D, M j') . ' · ' . date('g:i A', strtotime($r['start_at'])) . ' – ' . date('g:i A', strtotime($r['end_at']));
}

if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');
    if ($action === 'facility_save') {
        $formFacilityId = hr_in('facility_id');
        foreach (['name', 'type', 'location', 'capacity', 'description', 'is_active'] as $field) {
            $formValues[$field] = isset($_POST[$field]) && is_string($_POST[$field]) ? $_POST[$field] : '';
        }
    }

    if ($action === 'reserve') {
        hr_require('facility.reserve');
        $facility = hr_one('SELECT * FROM facilities WHERE facility_id = ? AND is_active = 1', [hr_in('facility_id')]);
        $date = hr_date_in('date');
        $start = $date && preg_match('/^\d{2}:\d{2}$/', hr_in('start_time')) ? "$date " . hr_in('start_time') . ':00' : null;
        $end = $date && preg_match('/^\d{2}:\d{2}$/', hr_in('end_time')) ? "$date " . hr_in('end_time') . ':00' : null;
        $attendees = hr_in('attendees') !== '' ? max(1, (int) hr_in('attendees')) : null;
        $purpose = mb_substr(hr_in('purpose'), 0, 255);
        $clash = $facility && $start && $end ? facility_clash($facility['facility_id'], $start, $end) : null;
        $error = null;
        if (empty($me['employee_id'])) {
            $error = 'Your account is not linked to an employee record. Please contact HR.';
        } elseif (!$facility) {
            $error = 'Choose a facility.';
        } elseif (!$start || !$end || $end <= $start) {
            $error = 'Enter the date and a start time before the end time.';
        } elseif (strtotime($start) < time()) {
            $error = 'Choose a time in the future.';
        } elseif ($purpose === '') {
            $error = 'Enter what the booking is for.';
        } elseif ($attendees && $facility['capacity'] && $attendees > (int) $facility['capacity']) {
            $error = $facility['name'] . ' holds up to ' . (int) $facility['capacity'] . ' people.';
        } elseif ($clash) {
            $error = $facility['name'] . ' is already booked ' . facility_span($clash) . ' for ' . $clash['purpose'] . '.';
        }
        if ($error) {
            hr_flash('danger', $error);
        } else {
            $id = hr_uuid();
            $auto = $canManage; // facility managers' own bookings need no second approval
            hr_exec('INSERT INTO facility_reservations (reservation_id, facility_id, employee_id, purpose, start_at, end_at, attendees, status, requested_by, reviewed_by, reviewed_at)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$id, $facility['facility_id'], $me['employee_id'], $purpose, $start, $end, $attendees, $auto ? 'Approved' : 'Pending', $me['user_id'],
                 $auto ? $me['user_id'] : null, $auto ? date('Y-m-d H:i:s') : null]);
            if (!$auto) {
                hr_notify_permission('facility.manage', null, 'facility_reservations', $id, 'Facility reservation',
                    $me['name'] . ' wants ' . $facility['name'] . ' on ' . hr_date($start, 'M j') . ' ' . date('g:i A', strtotime($start)) . '–' . date('g:i A', strtotime($end)) . ': ' . $purpose . '.');
            }
            hr_flash('success', $facility['name'] . ($auto ? ' booked.' : ' requested. You will be notified when it is approved.'));
        }
    }

    if ($action === 'cancel') {
        $r = hr_one('SELECT * FROM facility_reservations WHERE reservation_id = ?', [hr_in('reservation_id')]);
        if (!$r || !in_array($r['status'], ['Pending', 'Approved'], true) || ($r['employee_id'] !== $me['employee_id'] && !$canManage)) {
            hr_flash('warning', 'This booking cannot be cancelled.');
        } else {
            hr_exec("UPDATE facility_reservations SET status = 'Cancelled' WHERE reservation_id = ?", [$r['reservation_id']]);
            hr_flash('info', 'Booking cancelled.');
        }
    }

    if (in_array($action, ['approve', 'reject'], true)) {
        hr_require('facility.manage');
        $r = hr_one("SELECT r.*, f.name AS facility, e.user_id FROM facility_reservations r JOIN facilities f ON f.facility_id = r.facility_id
                       JOIN employees e ON e.employee_id = r.employee_id WHERE r.reservation_id = ?", [hr_in('reservation_id')]);
        $note = mb_substr(hr_in('review_note'), 0, 500);
        $clash = $r && $action === 'approve' ? facility_clash($r['facility_id'], $r['start_at'], $r['end_at'], $r['reservation_id']) : null;
        if (!$r || $r['status'] !== 'Pending') {
            hr_flash('warning', 'This booking is no longer pending.');
        } elseif ($clash) {
            hr_flash('danger', 'It clashes with ' . $clash['name'] . "'s approved booking (" . facility_span($clash) . '). Reject it or ask them to change the time.');
        } elseif ($action === 'reject' && $note === '') {
            hr_flash('danger', 'Add a short note so the requester knows why it was rejected.');
        } else {
            $status = $action === 'approve' ? 'Approved' : 'Rejected';
            hr_exec("UPDATE facility_reservations SET status = ?, reviewed_by = ?, reviewed_at = NOW(), review_note = ? WHERE reservation_id = ? AND status = 'Pending'",
                [$status, $me['user_id'], $note ?: null, $r['reservation_id']]);
            hr_audit('adm.facility.' . $action, ['reservation_id' => $r['reservation_id'], 'facility' => $r['facility']], $r['user_id']);
            if ($r['user_id']) {
                hr_notify('employee', $r['user_id'], null, 'facility_reservations', $r['reservation_id'], $r['facility'] . ' booking ' . strtolower($status),
                    facility_span($r) . ' was ' . strtolower($status) . ($note ? ": $note" : '.'));
            }
            hr_flash('success', 'Booking ' . strtolower($status) . '.');
        }
    }

    if ($action === 'facility_save') {
        hr_require('facility.manage');
        $name = mb_substr(hr_in('name'), 0, 128);
        $type = hr_in('type');
        $id = hr_in('facility_id');
        $old = $id !== '' ? hr_one('SELECT * FROM facilities WHERE facility_id = ?', [$id]) : null;
        if ($name === '') {
            $formError = 'Enter the facility name.';
        } elseif (!hr_configurable_type_is_active('facility_type', $type) && (!$old || $old['type'] !== $type)) {
            $formError = 'Choose an active facility type.';
        } elseif (hr_val('SELECT 1 FROM facilities WHERE name = ? AND facility_id <> ?', [$name, $id])) {
            $formError = 'A facility with that name already exists.';
        } else {
            $values = [$name, $type, hr_in('location') ?: null, hr_in('capacity') !== '' ? max(1, (int) hr_in('capacity')) : null, mb_substr(hr_in('description'), 0, 500) ?: null, hr_in('is_active') === '0' ? 0 : 1];
            if ($old) {
                hr_exec('UPDATE facilities SET name = ?, type = ?, location = ?, capacity = ?, description = ?, is_active = ? WHERE facility_id = ?', [...$values, $id]);
            } else {
                hr_exec('INSERT INTO facilities (facility_id, name, type, location, capacity, description, is_active) VALUES (?, ?, ?, ?, ?, ?, ?)', [hr_uuid(), ...$values]);
            }
            hr_flash('success', 'Facility saved.');
        }
    }
    if ($action !== 'facility_save' || $formError === '') hr_redirect(hr_self());
}

$facilities = hr_all('SELECT * FROM facilities ORDER BY is_active DESC, FIELD(type, "Hall", "Room", "Equipment", "Vehicle"), name');
$active = array_filter($facilities, static fn ($f) => (int) $f['is_active'] === 1);
$from = hr_date_in('from') ?: date('Y-m-d');
$schedule = hr_all("SELECT r.*, f.name AS facility, CONCAT(e.first_name, ' ', e.last_name) AS name
                      FROM facility_reservations r JOIN facilities f ON f.facility_id = r.facility_id JOIN employees e ON e.employee_id = r.employee_id
                     WHERE r.status IN ('Pending', 'Approved') AND r.start_at >= ? AND r.start_at < DATE_ADD(?, INTERVAL 7 DAY)
                     ORDER BY r.start_at", [$from, $from]);
$byDay = [];
foreach ($schedule as $r) {
    $byDay[substr($r['start_at'], 0, 10)][] = $r;
}
$mine = hr_all("SELECT r.*, f.name AS facility FROM facility_reservations r JOIN facilities f ON f.facility_id = r.facility_id
                 WHERE r.employee_id = ? ORDER BY r.start_at DESC", [$me['employee_id'] ?? '']);
$queue = $canManage ? hr_all("SELECT r.*, f.name AS facility, f.capacity, CONCAT(e.first_name, ' ', e.last_name) AS name, d.name AS department_name
                                FROM facility_reservations r JOIN facilities f ON f.facility_id = r.facility_id JOIN employees e ON e.employee_id = r.employee_id
                                LEFT JOIN departments d ON d.department_id = e.department_id
                               WHERE r.status = 'Pending' ORDER BY r.start_at") : [];
foreach ($queue as &$q) {
    $q['clash'] = facility_clash($q['facility_id'], $q['start_at'], $q['end_at'], $q['reservation_id']);
}
unset($q);
$editing = $canManage && $formFacilityId !== '' ? hr_one('SELECT * FROM facilities WHERE facility_id = ?', [$formFacilityId]) : ($canManage && !hr_is_post() && hr_get('edit') !== '' ? hr_one('SELECT * FROM facilities WHERE facility_id = ?', [hr_get('edit')]) : null);
$facilityForm = $formValues ?: ($editing ?? []);
$activeFacilityTypes = hr_configurable_type_values('facility_type');
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Facilities | Bookings'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Facilities | Bookings', 'adm_facilities'); ?>

<div class="hr-split hr-split-form">
  <div>
    <?php if ($canManage): ?>
    <section class="hr-card">
      <div class="hr-card-title">Bookings to approve <small><?= count($queue) ?> pending</small></div>
      <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Facility</th><th>When</th><th>Requested by</th><th>Purpose</th><th>Decision</th></tr></thead><tbody>
      <?php foreach ($queue as $r): ?>
        <tr>
          <td data-label="Facility"><strong><?= hr_e($r['facility']) ?></strong><?= $r['attendees'] ? '<br><small class="hr-muted">' . (int) $r['attendees'] . ' people' . ($r['capacity'] ? ' · holds ' . (int) $r['capacity'] : '') . '</small>' : '' ?></td>
          <td data-label="When"><?= hr_e(facility_span($r)) ?><?= $r['clash'] ? '<br>' . hr_badge('Conflict') . ' <small>' . hr_e($r['clash']['name']) . ' already has it</small>' : '' ?></td>
          <td data-label="Requested by"><?= hr_e($r['name']) ?><br><small class="hr-muted"><?= hr_e($r['department_name'] ?? '') ?></small></td>
          <td data-label="Purpose"><?= hr_e($r['purpose']) ?></td>
          <td data-label="Decision">
            <form method="post" class="hr-inline-form" style="flex-wrap:wrap"><?= hr_csrf_field() ?><input type="hidden" name="reservation_id" value="<?= hr_e($r['reservation_id']) ?>">
              <input class="hr-input" name="review_note" maxlength="500" placeholder="Note (needed to reject)" aria-label="Note">
              <button class="ui-action ui-action-approve" name="action" value="approve"<?= $r['clash'] ? ' disabled title="Clashes with an approved booking"' : '' ?>>Approve</button>
              <button class="ui-action ui-action-reject" name="action" value="reject">Reject</button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$queue) echo hr_empty(5, 'Nothing waiting for you.'); ?>
      </tbody></table></div>
    </section>
    <?php endif; ?>

    <section class="hr-card">
      <div class="hr-card-title"><span>Schedule</span>
        <form method="get" class="hr-inline-form"><label class="hr-muted">From <input class="hr-input" type="date" name="from" value="<?= hr_e($from) ?>" onchange="this.form.submit()"></label></form></div>
      <?php for ($i = 0; $i < 7; $i++): $day = date('Y-m-d', strtotime("$from +$i day")); ?>
        <div class="hr-section-title" style="margin-top:<?= $i ? 18 : 0 ?>px"><?= hr_date($day, 'l, M j') ?></div>
        <?php foreach ($byDay[$day] ?? [] as $r): ?>
          <div class="hr-tile"><strong><?= hr_e($r['facility']) ?> · <?= date('g:i A', strtotime($r['start_at'])) ?>–<?= date('g:i A', strtotime($r['end_at'])) ?></strong>
            <span><?= hr_e($r['purpose']) ?> · <?= hr_e($r['name']) ?> <?= $r['status'] === 'Pending' ? hr_badge('Pending') : '' ?></span></div>
        <?php endforeach; ?>
        <?php if (empty($byDay[$day])): ?><p class="hr-muted" style="margin:0">No bookings.</p><?php endif; ?>
      <?php endfor; ?>
    </section>

    <?php if (hr_can('facility.reserve')): ?>
    <section class="hr-card">
      <div class="hr-card-title">My bookings</div>
      <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Facility</th><th>When</th><th>Purpose</th><th>Status</th><th></th></tr></thead><tbody>
      <?php foreach ($mine as $r): ?>
        <tr><td data-label="Facility"><?= hr_e($r['facility']) ?></td><td data-label="When"><?= hr_e(facility_span($r)) ?></td>
          <td data-label="Purpose"><?= hr_e($r['purpose']) ?><?= $r['review_note'] ? '<br><small class="hr-muted">Admin: ' . hr_e($r['review_note']) . '</small>' : '' ?></td>
          <td data-label="Status"><?= hr_badge($r['status']) ?></td>
          <td data-label=""><?php if (in_array($r['status'], ['Pending', 'Approved'], true) && strtotime($r['end_at']) > time()): ?>
            <form method="post" class="hr-inline-form"><?= hr_csrf_field() ?><input type="hidden" name="reservation_id" value="<?= hr_e($r['reservation_id']) ?>">
              <button class="ui-action ui-action-delete" name="action" value="cancel" data-ui-confirm="Cancel this booking?" data-ui-confirm-accept="Cancel booking">Cancel</button></form>
          <?php endif; ?></td></tr>
      <?php endforeach; ?>
      <?php if (!$mine) echo hr_empty(5, 'No bookings yet.'); ?>
      </tbody></table></div>
    </section>
    <?php endif; ?>

    <?php if ($canManage): ?>
    <section class="hr-card">
      <div class="flex items-center justify-between gap-4"><div class="hr-card-title">Facilities <small><?= count($active) ?> active</small></div><button class="ui-button ui-button-primary" type="button" id="addFacilityButton">Add facility</button></div>
      <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Name</th><th>Type</th><th>Location</th><th class="hr-num">Capacity</th><th>Status</th><th></th></tr></thead><tbody>
      <?php foreach ($facilities as $f): ?>
        <tr><td data-label="Name"><?= hr_e($f['name']) ?><?= $f['description'] ? '<br><small class="hr-muted">' . hr_e($f['description']) . '</small>' : '' ?></td>
          <td data-label="Type"><?= hr_e($f['type']) ?></td><td data-label="Location"><?= hr_e($f['location'] ?? '—') ?></td>
          <td data-label="Capacity" class="hr-num"><?= $f['capacity'] ? (int) $f['capacity'] : '—' ?></td><td data-label="Status"><?= hr_badge($f['is_active'] ? 'Active' : 'Inactive') ?></td>
          <td data-label=""><button class="ui-action ui-action-edit ui-action-icon" data-ui-action="edit" type="button" aria-label="Edit <?= hr_e($f['name']) ?>" title="Edit <?= hr_e($f['name']) ?>" data-edit-facility="<?= hr_e(json_encode($f, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_HEX_TAG)) ?>"></button></td></tr>
      <?php endforeach; ?>
      </tbody></table></div>
    </section>
    <?php endif; ?>
  </div>

  <aside class="hr-card">
    <?php if (hr_can('facility.reserve')): ?>
      <div class="hr-card-title">Book a facility</div>
      <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="reserve">
        <label class="hr-field"><span>Facility</span><select name="facility_id" required><?= hr_options_map(array_column(array_map(static fn ($f) => ['id' => $f['facility_id'], 'label' => $f['name'] . ' · ' . $f['type'] . ($f['capacity'] ? ' · ' . $f['capacity'] . ' people' : '')], $active), 'label', 'id'), null, true) ?></select></label>
        <label class="hr-field"><span>Date</span><input type="date" name="date" required min="<?= date('Y-m-d') ?>" value="<?= date('Y-m-d', strtotime('+1 day')) ?>"></label>
        <label class="hr-field"><span>From</span><input type="time" name="start_time" required></label>
        <label class="hr-field"><span>To</span><input type="time" name="end_time" required></label>
        <label class="hr-field"><span>People (optional)</span><input type="number" name="attendees" min="1"></label>
        <label class="hr-field"><span>Purpose</span><input name="purpose" required maxlength="255" placeholder="For example: Food safety training"></label>
        <p class="hr-muted" style="margin:0"><?= $canManage ? 'Your bookings are approved at once when there is no clash.' : 'The Administrative office approves bookings. Clashes with approved bookings are refused.' ?>
          Need a vehicle? <a class="hr-link" href="<?= hr_e(app_url('/fleet/trips.php?new=1')) ?>">Request a trip in LOG2 Fleet</a>.</p>
        <button class="ui-button ui-button-primary" type="submit"><?= $canManage ? 'Book' : 'Request booking' ?></button>
      </form>
    <?php endif; ?>
  </aside>
</div>

<?php hr_shell_close(); ?>
</div>
<?php if ($canManage): ?>
<div id="facilityModal" class="ui-modal-form fixed inset-0 bg-black/50 <?= $formError !== '' || is_array($editing) ? '' : 'hidden' ?> items-center justify-center z-50" data-ui-modal aria-labelledby="facilityModalTitle" role="dialog" aria-modal="true" tabindex="-1">
  <div class="ui-modal-panel">
    <h2 class="ui-modal-header" id="facilityModalTitle"><?= $formFacilityId !== '' || ($editing && !empty($editing['facility_id'])) ? 'Edit facility: ' . hr_e($facilityForm['name'] ?? '') : 'Add facility' ?></h2>
    <?php if ($formError !== ''): ?><p class="hr-alert hr-alert-danger" role="alert"><?= hr_e($formError) ?></p><?php endif; ?>
    <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="facility_save"><input type="hidden" name="facility_id" id="facility_id" value="<?= hr_e($formFacilityId ?: ($editing['facility_id'] ?? '')) ?>">
      <label class="hr-field"><span>Name</span><input name="name" id="facility_name" required maxlength="128" value="<?= hr_e($facilityForm['name'] ?? '') ?>"></label>
      <label class="hr-field"><span>Type<?php if (hr_scope('facility.manage') === 'all'): ?> · <a class="hr-link" href="<?= hr_e(app_url('/settings/configurableTypes.php?group=facility_type')) ?>">Manage types</a><?php endif; ?></span><select name="type" id="facility_type"><?= hr_options(hr_configurable_type_values('facility_type', $facilityForm['type'] ?? null), $facilityForm['type'] ?? 'Room') ?></select></label>
      <label class="hr-field"><span>Location</span><input name="location" id="facility_location" maxlength="128" value="<?= hr_e($facilityForm['location'] ?? '') ?>"></label>
      <label class="hr-field"><span>Capacity (people)</span><input type="number" name="capacity" id="facility_capacity" min="1" value="<?= hr_e($facilityForm['capacity'] ?? '') ?>"></label>
      <label class="hr-field"><span>Description</span><input name="description" id="facility_description" maxlength="500" value="<?= hr_e($facilityForm['description'] ?? '') ?>"></label>
      <label class="hr-field"><span>Status</span><select name="is_active" id="facility_is_active"><?= hr_options_map(['1' => 'Active', '0' => 'Inactive (cannot be booked)'], (string) ($facilityForm['is_active'] ?? '1')) ?></select></label>
      <div class="ui-modal-footer"><button class="ui-button ui-button-secondary" type="button" data-ui-modal-close onclick="closeFacilityModal()">Cancel</button><button class="ui-button ui-button-primary" type="submit">Save facility</button></div>
    </form>
  </div>
</div>
<script>
const activeFacilityTypes = <?= json_encode($activeFacilityTypes, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_HEX_TAG) ?>;
function closeFacilityModal() { document.getElementById('facilityModal').classList.add('hidden'); }
document.getElementById('addFacilityButton').addEventListener('click', function () {
  const modal = document.getElementById('facilityModal');
  modal.querySelector('form').reset();
  modal.querySelector('[role="alert"]')?.remove();
  document.getElementById('facilityModalTitle').textContent = 'Add facility';
  document.getElementById('facility_id').value = '';
  document.getElementById('facility_name').value = '';
  const type = document.getElementById('facility_type');
  type.replaceChildren(...activeFacilityTypes.map(function (value) { return new Option(value, value); }));
  type.value = activeFacilityTypes.includes('Room') ? 'Room' : (activeFacilityTypes[0] || '');
  document.getElementById('facility_location').value = '';
  document.getElementById('facility_capacity').value = '';
  document.getElementById('facility_description').value = '';
  document.getElementById('facility_is_active').value = '1';
  modal.classList.remove('hidden');
});
document.querySelectorAll('[data-edit-facility]').forEach(function (button) {
  button.addEventListener('click', function () {
    const record = JSON.parse(button.dataset.editFacility);
    const modal = document.getElementById('facilityModal');
    modal.querySelector('[role="alert"]')?.remove();
    document.getElementById('facilityModalTitle').textContent = 'Edit facility: ' + record.name;
    document.getElementById('facility_id').value = record.facility_id;
    document.getElementById('facility_name').value = record.name;
    const type = document.getElementById('facility_type');
    if (!Array.from(type.options).some(function (option) { return option.value === record.type; })) {
      const option = new Option(record.type, record.type);
      option.dataset.recordOnly = 'true';
      type.add(option);
    }
    type.value = record.type;
    document.getElementById('facility_location').value = record.location || '';
    document.getElementById('facility_capacity').value = record.capacity || '';
    document.getElementById('facility_description').value = record.description || '';
    document.getElementById('facility_is_active').value = Number(record.is_active) ? '1' : '0';
    modal.classList.remove('hidden');
  });
});
</script>
<?php endif; ?>
</body>
</html>
