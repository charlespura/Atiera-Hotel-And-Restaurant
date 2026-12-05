<?php
/**
 * CORE1 Rooms and rates.
 *   room.view:   room status board (occupancy from reservations, cleaning status from housekeeping).
 *   room.manage: room types and base rates (VAT included), rooms, seasonal rates, the department that
 *                earns room revenue in FIN, and each room type's photos on the guest website (/booking/).
 */
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/site.php'; // CORE1 helpers + website photos
hr_require_any('room.view', 'room.manage');

$canManage = hr_can('room.manage');
const ROOM_STATUSES = ['Inspected', 'Clean', 'Dirty', 'Out of order'];
$formError = '';
$formValues = [];
$formRoomId = '';

if (hr_is_post()) {
    hr_csrf_check();
    hr_require('room.manage');
    $action = hr_in('action');
    $back = ['tab' => hr_in('tab') ?: 'board'];
    if ($action === 'room_save') {
        $formRoomId = hr_in('room_id');
        foreach (['room_no', 'floor', 'type_id', 'is_active'] as $field) {
            $formValues[$field] = isset($_POST[$field]) && is_string($_POST[$field]) ? $_POST[$field] : '';
        }
    }
    try {
        if (str_starts_with($action, 'photo_')) {
            $photoType = hr_one('SELECT type_id FROM hotel_room_types WHERE type_id = ?', [hr_in('type_id')]);
            if (!$photoType) {
                throw new RuntimeException('Room type not found.');
            }
            $back = ['tab' => 'types', 'type' => $photoType['type_id']];
            site_photo_action('room_type', $photoType['type_id']);
        }
        if ($action === 'type_save') {
            $id = hr_in('type_id');
            $name = mb_substr(hr_in('name'), 0, 80);
            $code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', hr_in('code')));
            if ($name === '' || $code === '' || erp_number(hr_in('base_rate')) <= 0) {
                throw new RuntimeException('Enter the code, name and base rate per night.');
            }
            if (hr_val('SELECT 1 FROM hotel_room_types WHERE (code = ? OR name = ?) AND type_id <> ?', [$code, $name, $id])) {
                throw new RuntimeException('Another room type already uses that code or name.');
            }
            $values = [$code, $name, mb_substr(hr_in('description'), 0, 500) ?: null, max(1, min(12, (int) hr_in('max_guests', '2'))), fin_round(erp_number(hr_in('base_rate'))),
                fin_round(max(0, hr_num('extra_person_rate'))), mb_substr(hr_in('amenities'), 0, 255) ?: null, (int) hr_in('sort_order', '0'), hr_in('is_active') === '0' ? 0 : 1];
            if ($id !== '' && hr_val('SELECT 1 FROM hotel_room_types WHERE type_id = ?', [$id])) {
                hr_exec('UPDATE hotel_room_types SET code = ?, name = ?, description = ?, max_guests = ?, base_rate = ?, extra_person_rate = ?, amenities = ?, sort_order = ?, is_active = ? WHERE type_id = ?', [...$values, $id]);
            } else {
                hr_exec('INSERT INTO hotel_room_types (code, name, description, max_guests, base_rate, extra_person_rate, amenities, sort_order, is_active, type_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', [...$values, hr_uuid()]);
            }
            hr_audit('core1.room_type.save', ['code' => $code, 'base_rate' => $values[4]]);
            hr_flash('success', "Room type $name saved.");
            $back = ['tab' => 'types'];
        }
        if ($action === 'room_save') {
            $id = hr_in('room_id');
            $no = strtoupper(preg_replace('/[^A-Za-z0-9-]/', '', hr_in('room_no')));
            if ($no === '' || !hr_val('SELECT 1 FROM hotel_room_types WHERE type_id = ?', [hr_in('type_id')])) {
                throw new RuntimeException('Enter the room number and choose its type.');
            }
            if (hr_val('SELECT 1 FROM hotel_rooms WHERE room_no = ? AND room_id <> ?', [$no, $id])) {
                throw new RuntimeException("Room $no already exists.");
            }
            $values = [$no, hr_in('type_id'), max(0, (int) hr_in('floor', '1')), hr_in('is_active') === '0' ? 0 : 1];
            if ($id !== '' && hr_val('SELECT 1 FROM hotel_rooms WHERE room_id = ?', [$id])) {
                hr_exec('UPDATE hotel_rooms SET room_no = ?, type_id = ?, floor = ?, is_active = ? WHERE room_id = ?', [...$values, $id]);
            } else {
                hr_exec('INSERT INTO hotel_rooms (room_no, type_id, floor, is_active, room_id) VALUES (?, ?, ?, ?, ?)', [...$values, hr_uuid()]);
            }
            hr_flash('success', "Room $no saved.");
            $back = ['tab' => 'types'];
        }
        if ($action === 'rate_save') {
            $start = hr_date_in('start_date');
            $end = hr_date_in('end_date');
            $rate = fin_round(erp_number(hr_in('rate')));
            $name = mb_substr(hr_in('name'), 0, 80);
            if (!hr_val('SELECT 1 FROM hotel_room_types WHERE type_id = ?', [hr_in('type_id')]) || !$start || !$end || $end < $start || $rate <= 0 || $name === '') {
                throw new RuntimeException('Choose the room type, a name (for example Holy Week), the dates and the rate.');
            }
            hr_exec('INSERT INTO hotel_rates (rate_id, type_id, name, start_date, end_date, rate) VALUES (?, ?, ?, ?, ?, ?)', [hr_uuid(), hr_in('type_id'), $name, $start, $end, $rate]);
            hr_audit('core1.rate.create', ['name' => $name, 'rate' => $rate, 'from' => $start, 'to' => $end]);
            hr_flash('success', "Seasonal rate $name saved.");
            $back = ['tab' => 'rates'];
        }
        if ($action === 'rate_delete') {
            hr_exec('DELETE FROM hotel_rates WHERE rate_id = ?', [hr_in('rate_id')]);
            hr_flash('info', 'Seasonal rate removed. Reservations already made keep their agreed rate.');
            $back = ['tab' => 'rates'];
        }
        if ($action === 'department') {
            $dept = hr_in('department_id');
            if ($dept !== '' && !hr_val('SELECT 1 FROM departments WHERE department_id = ?', [$dept])) {
                throw new RuntimeException('Choose a department.');
            }
            hr_exec('INSERT INTO erp_settings (setting_key, value, description) VALUES (\'hotel_department_id\', ?, \'Department that earns room revenue\') ON DUPLICATE KEY UPDATE value = VALUES(value)', [$dept]);
            hr_flash('success', 'Room revenue now goes to the chosen department in FIN.');
            $back = ['tab' => 'types'];
        }
    } catch (RuntimeException $error) {
        if ($action === 'room_save') $formError = $error->getMessage();
        else hr_flash('danger', $error->getMessage());
    }
    if ($action !== 'room_save' || $formError === '') hr_redirect(hr_self($back));
}

$tabs = ['board' => ['Room status', null]];
if ($canManage) {
    $tabs['types'] = ['Room types and rooms', null];
    $tabs['rates'] = ['Seasonal rates', null];
}
$tab = erp_current_tab($tabs);
$today = date('Y-m-d');
$types = hr_all('SELECT * FROM hotel_room_types ORDER BY is_active DESC, sort_order, name');
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Rooms & Rates | ' . $tabs[$tab][0]); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Rooms & Rates | ' . $tabs[$tab][0], 'core1_rooms'); ?>

<?php if ($tab === 'board'):
    $rooms = hr_all("SELECT rm.*, t.name AS type_name, t.code,
                            (SELECT CONCAT(r.reservation_id, '|', g.first_name, ' ', g.last_name, '|', r.departure) FROM hotel_reservations r JOIN hotel_guests g ON g.guest_id = r.guest_id
                              WHERE r.room_id = rm.room_id AND r.status = 'Checked in' LIMIT 1) AS stay,
                            (SELECT CONCAT(g.first_name, ' ', g.last_name) FROM hotel_reservations r JOIN hotel_guests g ON g.guest_id = r.guest_id
                              WHERE r.room_id = rm.room_id AND r.status = 'Confirmed' AND r.arrival = ? LIMIT 1) AS arriving
                       FROM hotel_rooms rm JOIN hotel_room_types t ON t.type_id = rm.type_id WHERE rm.is_active = 1 ORDER BY rm.floor, rm.room_no", [$today]);
    $floors = [];
    $counts = ['Occupied' => 0, 'Vacant ready' => 0, 'Dirty' => 0, 'Out of order' => 0];
    foreach ($rooms as $room) {
        $floors[$room['floor']][] = $room;
        $counts[$room['stay'] ? 'Occupied' : ($room['housekeeping_status'] === 'Out of order' ? 'Out of order' : ($room['housekeeping_status'] === 'Dirty' ? 'Dirty' : 'Vacant ready'))]++;
    }
    $forecast = hotel_forecast(7); ?>
  <div class="hr-grid hr-grid-4">
    <?= erp_stat('Occupied', (string) $counts['Occupied'], count($rooms) ? round($counts['Occupied'] / count($rooms) * 100) . '% of ' . count($rooms) . ' rooms' : '') ?>
    <?= erp_stat('Vacant and ready', (string) $counts['Vacant ready']) ?>
    <?= erp_stat('Dirty', (string) $counts['Dirty'], 'Waiting for housekeeping') ?>
    <?= erp_stat('Out of order', (string) $counts['Out of order']) ?>
  </div>
  <section class="hr-card">
    <div class="hr-card-title"><span>Room status</span><small>Occupancy from the front desk · cleaning status from housekeeping</small></div>
    <?php foreach ($floors as $floor => $list): ?>
      <div class="hr-section-title" style="margin-top:12px">Floor <?= (int) $floor ?></div>
      <div class="hr-grid hr-grid-4">
      <?php foreach ($list as $room): [$resId, $guest, $departs] = $room['stay'] ? explode('|', $room['stay']) + [null, null, null] : [null, null, null];
          $state = $room['stay'] ? 'Occupied' : ($room['housekeeping_status'] === 'Out of order' ? 'Out of order' : ($room['housekeeping_status'] === 'Dirty' ? 'Vacant dirty' : 'Vacant ready'));
          $tone = ['Occupied' => 'info', 'Vacant ready' => 'success', 'Vacant dirty' => 'warning', 'Out of order' => 'danger'][$state]; ?>
        <div class="hr-tile" style="border-left:4px solid var(--<?= $tone === 'info' ? 'accent' : $tone ?>, #64748b)">
          <strong><?= hr_e($room['room_no']) ?> · <?= hr_e($room['code']) ?> <span class="hr-badge hr-badge-<?= $tone ?>"><?= hr_e($state) ?></span></strong>
          <span><?= $guest ? hr_e($guest) . ' · leaves ' . hr_date($departs, 'M j') . ($departs === $today ? ' (today)' : '') : hr_e($room['type_name']) ?>
            <?= $room['arriving'] ? '<br>Arriving today: ' . hr_e($room['arriving']) : '' ?>
            <?= !$room['stay'] ? '<br><small class="hr-muted">Cleaning: ' . hr_e($room['housekeeping_status']) . ($room['status_note'] ? ' · ' . hr_e($room['status_note']) : '') . '</small>' : '' ?></span>
          <?php if ($resId && hr_can('frontdesk.manage')): ?><a class="hr-link" href="<?= hr_e(app_url('/hotel/frontdesk.php?id=' . rawurlencode($resId))) ?>">Folio</a><?php endif; ?>
        </div>
      <?php endforeach; ?>
      </div>
    <?php endforeach; ?>
    <?php if (!$rooms): ?><p class="hr-muted">No rooms yet.<?= $canManage ? ' Add room types and rooms on the next tab.' : '' ?></p><?php endif; ?>
  </section>
  <section class="hr-card">
    <div class="hr-card-title">Next 7 days</div>
    <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Night</th><th class="hr-num">Arrivals</th><th class="hr-num">Rooms sold</th><th>Occupancy</th></tr></thead><tbody>
    <?php foreach ($forecast as $date => $f): ?>
      <tr><td data-label="Night"><?= hr_date($date, 'D, M j') ?></td><td data-label="Arrivals" class="hr-num"><?= $f['arrivals'] ?></td><td data-label="Rooms sold" class="hr-num"><?= $f['sold'] ?> / <?= $f['rooms'] ?></td>
        <td data-label="Occupancy"><div class="hr-progress"><span style="width:<?= min(100, $f['pct']) ?>%"></span></div><small class="hr-muted"><?= $f['pct'] ?>%</small></td></tr>
    <?php endforeach; ?>
    </tbody></table></div>
  </section>

<?php elseif ($tab === 'types'):
    $rooms = hr_all('SELECT rm.*, t.name AS type_name FROM hotel_rooms rm JOIN hotel_room_types t ON t.type_id = rm.type_id ORDER BY rm.floor, rm.room_no');
    $editType = hr_get('type') !== '' ? (hr_one('SELECT * FROM hotel_room_types WHERE type_id = ?', [hr_get('type')]) ?: []) : [];
    $editRoom = $formRoomId !== '' ? hr_one('SELECT * FROM hotel_rooms WHERE room_id = ?', [$formRoomId]) : (!hr_is_post() && hr_get('room') !== '' ? (hr_one('SELECT * FROM hotel_rooms WHERE room_id = ?', [hr_get('room')]) ?: []) : []);
    $roomForm = $formValues ?: ($editRoom ?? []); ?>
  <div class="hr-split hr-split-form">
    <div>
      <section class="hr-card">
        <div class="hr-card-title">Room types <small>Rates are per night and include VAT</small></div>
        <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Type</th><th>Guests</th><th class="hr-num">Base rate</th><th class="hr-num">Extra person</th><th class="hr-num">Rooms</th><th></th></tr></thead><tbody>
        <?php foreach ($types as $t): ?>
          <?php $typePhotos = site_room_photos($t); ?>
          <tr><td data-label="Type"><div class="site-photo-row"><img class="site-photo-thumb" src="<?= hr_e($typePhotos[0]['url']) ?>" alt="" loading="lazy"><div><strong><?= hr_e($t['code'] . ' · ' . $t['name']) ?></strong> <?= $t['is_active'] ? '' : hr_badge('Inactive') ?><br><small class="hr-muted"><?= hr_e($t['amenities'] ?? '') ?><?= !empty($typePhotos[0]['sample']) ? ' · sample photo on the website' : ' · ' . count($typePhotos) . ' photo(s)' ?></small></div></div></td>
            <td data-label="Guests">Up to <?= (int) $t['max_guests'] ?></td><td data-label="Base rate" class="hr-num"><?= hr_money($t['base_rate']) ?></td>
            <td data-label="Extra person" class="hr-num"><?= hr_money($t['extra_person_rate']) ?></td>
            <td data-label="Rooms" class="hr-num"><?= count(array_filter($rooms, static fn ($r) => $r['type_id'] === $t['type_id'])) ?></td>
            <td data-label=""><a class="ui-action ui-action-edit" href="<?= hr_e(hr_self(['tab' => 'types', 'type' => $t['type_id']])) ?>">Edit</a></td></tr>
        <?php endforeach; ?>
        <?php if (!$types) echo hr_empty(6, 'No room types yet.'); ?>
        </tbody></table></div>
      </section>
      <section class="hr-card">
        <div class="flex items-center justify-between gap-4"><div class="hr-card-title">Rooms</div><button class="ui-button ui-button-primary" type="button" id="addRoomButton">Add room</button></div>
        <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Room</th><th>Type</th><th>Floor</th><th>Cleaning</th><th></th></tr></thead><tbody>
        <?php foreach ($rooms as $r): ?>
          <tr><td data-label="Room"><strong><?= hr_e($r['room_no']) ?></strong> <?= $r['is_active'] ? '' : hr_badge('Inactive') ?></td><td data-label="Type"><?= hr_e($r['type_name']) ?></td>
            <td data-label="Floor"><?= (int) $r['floor'] ?></td><td data-label="Cleaning"><?= hr_badge($r['housekeeping_status']) ?></td>
            <td data-label=""><button class="ui-action ui-action-edit ui-action-icon" data-ui-action="edit" type="button" aria-label="Edit room <?= hr_e($r['room_no']) ?>" title="Edit room <?= hr_e($r['room_no']) ?>" data-edit-room="<?= hr_e(json_encode($r, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_HEX_TAG)) ?>"></button></td></tr>
        <?php endforeach; ?>
        <?php if (!$rooms) echo hr_empty(5, 'No rooms yet.'); ?>
        </tbody></table></div>
      </section>
    </div>
    <aside class="hr-card">
      <div class="hr-card-title"><?= $editType ? 'Edit room type' : 'New room type' ?></div>
      <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="type_save"><input type="hidden" name="tab" value="types"><input type="hidden" name="type_id" value="<?= hr_e($editType['type_id'] ?? '') ?>">
        <div class="hr-form-row">
          <label class="hr-field"><span>Code</span><input name="code" required maxlength="12" value="<?= hr_e($editType['code'] ?? '') ?>" placeholder="DLX"></label>
          <label class="hr-field"><span>Name</span><input name="name" required maxlength="80" value="<?= hr_e($editType['name'] ?? '') ?>" placeholder="Deluxe Room"></label>
        </div>
        <div class="hr-form-row">
          <label class="hr-field"><span>Base rate / night</span><input type="number" name="base_rate" min="1" step="0.01" required value="<?= hr_e($editType['base_rate'] ?? '') ?>"></label>
          <label class="hr-field"><span>Extra person / night</span><input type="number" name="extra_person_rate" min="0" step="0.01" value="<?= hr_e($editType['extra_person_rate'] ?? '0') ?>"></label>
        </div>
        <div class="hr-form-row">
          <label class="hr-field"><span>Max guests</span><input type="number" name="max_guests" min="1" max="12" value="<?= hr_e($editType['max_guests'] ?? '2') ?>"></label>
          <label class="hr-field"><span>Order</span><input type="number" name="sort_order" value="<?= hr_e($editType['sort_order'] ?? '0') ?>"></label>
        </div>
        <label class="hr-field"><span>Amenities</span><input name="amenities" maxlength="255" value="<?= hr_e($editType['amenities'] ?? '') ?>" placeholder="Queen bed, city view, breakfast for 2"></label>
        <label class="hr-field"><span>Description (shown on the booking page)</span><textarea name="description" rows="2" maxlength="500"><?= hr_e($editType['description'] ?? '') ?></textarea></label>
        <label class="hr-field"><span>Status</span><select name="is_active"><?= hr_options_map(['1' => 'Active', '0' => 'Inactive (not sold)'], (string) ($editType['is_active'] ?? '1')) ?></select></label>
        <button class="ui-button ui-button-primary" type="submit">Save room type</button>
      </form>
      <?php if ($editType): ?>
        <div class="hr-card-title" style="margin-top:20px">Photos on the website <small><a class="hr-link" href="<?= hr_e(app_url('/booking/index.php#stay')) ?>" target="_blank" rel="noopener">View</a></small></div>
        <?= site_photo_manager('room_type', $editType['type_id'], ['type_id' => $editType['type_id'], 'tab' => 'types'], 'No photos yet. The website shows a sample photo until you upload your own.') ?>
      <?php endif; ?>
      <div class="hr-card-title" style="margin-top:20px">Revenue department</div>
      <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="department"><input type="hidden" name="tab" value="types">
        <label class="hr-field"><span>Room revenue is earned by</span><select name="department_id"><?= hr_department_options(hotel_department()) ?></select></label>
        <button class="ui-button ui-button-secondary" type="submit">Save</button>
      </form>
    </aside>
  </div>

<?php else:
    $rates = hr_all('SELECT r.*, t.name AS type_name, t.base_rate FROM hotel_rates r JOIN hotel_room_types t ON t.type_id = r.type_id ORDER BY r.end_date < CURDATE(), r.start_date'); ?>
  <div class="hr-split hr-split-form">
    <section class="hr-card">
      <div class="hr-card-title">Seasonal rates <small>Override the base rate for the nights they cover</small></div>
      <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Season</th><th>Room type</th><th>Dates</th><th class="hr-num">Rate</th><th></th></tr></thead><tbody>
      <?php foreach ($rates as $r): $past = $r['end_date'] < $today; ?>
        <tr><td data-label="Season"><?= hr_e($r['name']) ?> <?= $past ? hr_badge('Closed') : '' ?></td><td data-label="Room type"><?= hr_e($r['type_name']) ?></td>
          <td data-label="Dates"><?= hr_date($r['start_date']) ?> – <?= hr_date($r['end_date']) ?></td>
          <td data-label="Rate" class="hr-num"><?= hr_money($r['rate']) ?><br><small class="hr-muted">base <?= hr_money($r['base_rate']) ?></small></td>
          <td data-label=""><form method="post" class="hr-inline-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="rate_delete"><input type="hidden" name="tab" value="rates"><input type="hidden" name="rate_id" value="<?= hr_e($r['rate_id']) ?>">
            <button class="ui-action ui-action-delete" type="submit" data-ui-confirm="Remove this seasonal rate?" data-ui-confirm-accept="Remove">Remove</button></form></td></tr>
      <?php endforeach; ?>
      <?php if (!$rates) echo hr_empty(5, 'No seasonal rates. The base rate applies every night.'); ?>
      </tbody></table></div>
    </section>
    <aside class="hr-card">
      <div class="hr-card-title">New seasonal rate</div>
      <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="rate_save"><input type="hidden" name="tab" value="rates">
        <label class="hr-field"><span>Name</span><input name="name" required maxlength="80" placeholder="Christmas season, Holy Week, Summer"></label>
        <label class="hr-field"><span>Room type</span><select name="type_id" required><?= hotel_type_options() ?></select></label>
        <div class="hr-form-row">
          <label class="hr-field"><span>From</span><input type="date" name="start_date" required></label>
          <label class="hr-field"><span>To</span><input type="date" name="end_date" required></label>
        </div>
        <label class="hr-field"><span>Rate per night (VAT included)</span><input type="number" name="rate" min="1" step="0.01" required></label>
        <button class="ui-button ui-button-primary" type="submit">Save rate</button>
      </form>
    </aside>
  </div>
<?php endif; ?>

<?php hr_shell_close(); ?>
</div>
<?php if ($tab === 'types' && $canManage): ?>
<div id="roomModal" class="ui-modal-form fixed inset-0 bg-black/50 <?= $formError !== '' || (!hr_is_post() && hr_get('room') !== '') ? '' : 'hidden' ?> items-center justify-center z-50" data-ui-modal aria-labelledby="roomModalTitle" role="dialog" aria-modal="true" tabindex="-1">
  <div class="ui-modal-panel">
    <h2 class="ui-modal-header" id="roomModalTitle"><?= $formRoomId !== '' || !empty($editRoom['room_id']) ? 'Edit room: ' . hr_e($roomForm['room_no'] ?? '') : 'Add room' ?></h2>
    <?php if ($formError !== ''): ?><p class="hr-alert hr-alert-danger" role="alert"><?= hr_e($formError) ?></p><?php endif; ?>
    <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="room_save"><input type="hidden" name="tab" value="types"><input type="hidden" name="room_id" id="room_id" value="<?= hr_e($formRoomId ?: ($editRoom['room_id'] ?? '')) ?>">
      <div class="hr-form-row">
        <label class="hr-field"><span>Room no.</span><input name="room_no" id="room_no" required maxlength="10" value="<?= hr_e($roomForm['room_no'] ?? '') ?>"></label>
        <label class="hr-field"><span>Floor</span><input type="number" name="floor" id="room_floor" min="0" max="99" value="<?= hr_e($roomForm['floor'] ?? '1') ?>"></label>
      </div>
      <label class="hr-field"><span>Type</span><select name="type_id" id="room_type_id" required><?= hotel_type_options($roomForm['type_id'] ?? null) ?></select></label>
      <label class="hr-field"><span>Status</span><select name="is_active" id="room_is_active"><?= hr_options_map(['1' => 'Active', '0' => 'Inactive'], (string) ($roomForm['is_active'] ?? '1')) ?></select></label>
      <div class="ui-modal-footer"><button class="ui-button ui-button-secondary" type="button" data-ui-modal-close onclick="closeRoomModal()">Cancel</button><button class="ui-button ui-button-primary" type="submit">Save room</button></div>
    </form>
  </div>
</div>
<script>
function closeRoomModal() { document.getElementById('roomModal').classList.add('hidden'); }
document.getElementById('addRoomButton').addEventListener('click', function () {
  const modal = document.getElementById('roomModal');
  modal.querySelector('form').reset();
  modal.querySelector('[role="alert"]')?.remove();
  document.getElementById('roomModalTitle').textContent = 'Add room';
  document.getElementById('room_id').value = '';
  document.getElementById('room_no').value = '';
  document.getElementById('room_floor').value = '1';
  document.getElementById('room_type_id').selectedIndex = 0;
  document.getElementById('room_is_active').value = '1';
  modal.classList.remove('hidden');
});
document.querySelectorAll('[data-edit-room]').forEach(function (button) {
  button.addEventListener('click', function () {
    const record = JSON.parse(button.dataset.editRoom);
    const modal = document.getElementById('roomModal');
    modal.querySelector('[role="alert"]')?.remove();
    document.getElementById('roomModalTitle').textContent = 'Edit room: ' + record.room_no;
    document.getElementById('room_id').value = record.room_id;
    document.getElementById('room_no').value = record.room_no;
    document.getElementById('room_floor').value = record.floor;
    document.getElementById('room_type_id').value = record.type_id;
    document.getElementById('room_is_active').value = Number(record.is_active) ? '1' : '0';
    modal.classList.remove('hidden');
  });
});
</script>
<?php endif; ?>
</body>
</html>
