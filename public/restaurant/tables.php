<?php
/**
 * CORE2 Tables and table reservations.
 *   table.manage: book tables for a date and time, seat the party (opens the order in the POS), cancel or
 *   mark no-show; set up each outlet's tables and seats. A table cannot be booked twice within 2 hours.
 *   Online requests from the guest website (/booking/) wait here: confirm them (optionally on a table) or decline
 *   them with a note; the guest is emailed either way.
 */
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/core2.php';
hr_require('table.manage');

$me = hr_me();
$day = hr_date_in('day') ?: date('Y-m-d');
$outlets = hr_all('SELECT * FROM rest_outlets WHERE is_active = 1 ORDER BY name');
$outletId = hr_in('outlet') ?: ($outlets[0]['outlet_id'] ?? '');

if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');
    $back = ['outlet' => $outletId, 'day' => $day, 'tab' => hr_in('tab') ?: 'bookings'];
    try {
        if ($action === 'book') {
            $at = $day && preg_match('/^\d{2}:\d{2}$/', hr_in('time')) ? $day . ' ' . hr_in('time') . ':00' : null;
            $name = mb_substr(hr_in('guest_name'), 0, 120);
            $party = max(1, min(60, (int) hr_in('party_size', '2')));
            $table = hr_in('table_id') !== '' ? hr_one('SELECT * FROM rest_tables WHERE table_id = ? AND outlet_id = ?', [hr_in('table_id'), $outletId]) : null;
            if (!$at || $name === '' || strtotime($at) < time() - 3600) {
                throw new RuntimeException('Enter the guest name and a time from now on.');
            }
            if ($table && $party > (int) $table['seats']) {
                throw new RuntimeException('Table ' . $table['name'] . ' seats ' . (int) $table['seats'] . '.');
            }
            if ($table && hr_val("SELECT 1 FROM rest_table_bookings WHERE table_id = ? AND status = 'Booked' AND ABS(TIMESTAMPDIFF(MINUTE, reserved_at, ?)) < 120", [$table['table_id'], $at])) {
                throw new RuntimeException('Table ' . $table['name'] . ' is already booked within 2 hours of that time.');
            }
            hr_exec(
                'INSERT INTO rest_table_bookings (booking_id, booking_no, outlet_id, table_id, guest_name, phone, party_size, reserved_at, notes, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [hr_uuid(), erp_next_no('TBL'), $outletId, $table['table_id'] ?? null, $name, mb_substr(hr_in('phone'), 0, 40) ?: null, $party, $at, mb_substr(hr_in('notes'), 0, 255) ?: null, $me['user_id']]
            );
            hr_flash('success', "Table booked for $name at " . date('g:i A', strtotime($at)) . '.');
        }
        if (in_array($action, ['confirm', 'decline'], true)) {
            $b = hr_one("SELECT b.*, o.name AS outlet_name FROM rest_table_bookings b JOIN rest_outlets o ON o.outlet_id = b.outlet_id WHERE b.booking_id = ? AND b.status = 'Requested'", [hr_in('booking_id')]);
            $back['tab'] = 'requests';
            if (!$b) {
                throw new RuntimeException('This request was already handled.');
            }
            $when = date('l, F j \a\t g:i A', strtotime($b['reserved_at']));
            if ($action === 'confirm') {
                if (strtotime($b['reserved_at']) < time()) {
                    throw new RuntimeException('That time has passed. Decline the request with a note instead.');
                }
                $table = hr_in('table_id') !== '' ? hr_one('SELECT * FROM rest_tables WHERE table_id = ? AND outlet_id = ? AND is_active = 1', [hr_in('table_id'), $b['outlet_id']]) : null;
                if ($table && (int) $b['party_size'] > (int) $table['seats']) {
                    throw new RuntimeException('Table ' . $table['name'] . ' seats ' . (int) $table['seats'] . '.');
                }
                if ($table && hr_val("SELECT 1 FROM rest_table_bookings WHERE table_id = ? AND status = 'Booked' AND ABS(TIMESTAMPDIFF(MINUTE, reserved_at, ?)) < 120", [$table['table_id'], $b['reserved_at']])) {
                    throw new RuntimeException('Table ' . $table['name'] . ' is already booked within 2 hours of that time.');
                }
                hr_exec("UPDATE rest_table_bookings SET status = 'Booked', table_id = ?, created_by = COALESCE(created_by, ?) WHERE booking_id = ?", [$table['table_id'] ?? null, $me['user_id'], $b['booking_id']]);
                $subject = 'Your table is confirmed: ' . $b['booking_no'];
                $body = '<p>Dear ' . hr_e($b['guest_name']) . ',</p><p>Your table for ' . (int) $b['party_size'] . ' at ' . hr_e($b['outlet_name']) . ' on ' . $when . ' is confirmed. See you then!</p>';
                hr_flash('success', $b['booking_no'] . ' confirmed' . ($table ? ' on table ' . $table['name'] : '') . '. The guest is emailed.');
            } else {
                $note = mb_substr(trim(hr_in('note')), 0, 255);
                if ($note === '') {
                    throw new RuntimeException('Write a short note for the guest, for example another time that is free.');
                }
                hr_exec("UPDATE rest_table_bookings SET status = 'Cancelled', review_note = ?, created_by = COALESCE(created_by, ?) WHERE booking_id = ?", [$note, $me['user_id'], $b['booking_id']]);
                $subject = 'About your table request ' . $b['booking_no'];
                $body = '<p>Dear ' . hr_e($b['guest_name']) . ',</p><p>Sorry, we cannot take your table request for ' . $when . ' at ' . hr_e($b['outlet_name']) . '.</p><p>' . hr_e($note) . '</p>';
                hr_flash('info', $b['booking_no'] . ' declined. The guest is emailed with your note.');
            }
            hr_audit('core2.table_request.' . $action, ['booking_no' => $b['booking_no']]);
            if ($b['email'] && !hr_is_local()) {
                hr_send_mail($b['email'], $subject, $body . '<p>Reference: <strong>' . hr_e($b['booking_no']) . '</strong></p><p>ATIERA Hotel &amp; Restaurant</p>');
            }
        }
        if (in_array($action, ['seat', 'cancel', 'no_show'], true)) {
            $b = hr_one("SELECT * FROM rest_table_bookings WHERE booking_id = ? AND status = 'Booked'", [hr_in('booking_id')]);
            if (!$b) {
                throw new RuntimeException('This booking is no longer open.');
            }
            if ($action === 'seat') {
                $tableId = hr_in('table_id') ?: $b['table_id'];
                if (!$tableId || hr_val("SELECT 1 FROM rest_orders WHERE table_id = ? AND status = 'Open'", [$tableId])) {
                    throw new RuntimeException('Choose a free table.');
                }
                $orderId = hr_uuid();
                erp_tx(static function () use ($b, $tableId, $orderId, $me) {
                    hr_exec("UPDATE rest_table_bookings SET status = 'Seated', table_id = ? WHERE booking_id = ?", [$tableId, $b['booking_id']]);
                    hr_exec(
                        "INSERT INTO rest_orders (order_id, order_no, outlet_id, order_type, table_id, guest_name, covers, server_id, opened_by) VALUES (?, ?, ?, 'Dine-in', ?, ?, ?, ?, ?)",
                        [$orderId, erp_next_no('ORD'), $b['outlet_id'], $tableId, $b['guest_name'], $b['party_size'], $me['employee_id'], $me['user_id']]
                    );
                });
                hr_redirect(app_url('/restaurant/pos.php?outlet=' . rawurlencode($b['outlet_id']) . '&order=' . rawurlencode($orderId)));
            }
            hr_exec('UPDATE rest_table_bookings SET status = ? WHERE booking_id = ?', [$action === 'cancel' ? 'Cancelled' : 'No-show', $b['booking_id']]);
            hr_flash('info', 'Booking ' . ($action === 'cancel' ? 'cancelled.' : 'marked no-show.'));
        }
        if ($action === 'table_save') {
            $name = mb_substr(hr_in('name'), 0, 20);
            $id = hr_in('table_id');
            if ($name === '' || !hr_val('SELECT 1 FROM rest_outlets WHERE outlet_id = ?', [$outletId])) {
                throw new RuntimeException('Enter the table name.');
            }
            if (hr_val('SELECT 1 FROM rest_tables WHERE outlet_id = ? AND name = ? AND table_id <> ?', [$outletId, $name, $id])) {
                throw new RuntimeException("Table $name already exists in this outlet.");
            }
            $values = [$name, max(1, min(30, (int) hr_in('seats', '4'))), hr_in('is_active') === '0' ? 0 : 1];
            if ($id !== '' && hr_val('SELECT 1 FROM rest_tables WHERE table_id = ?', [$id])) {
                hr_exec('UPDATE rest_tables SET name = ?, seats = ?, is_active = ? WHERE table_id = ?', [...$values, $id]);
            } else {
                hr_exec('INSERT INTO rest_tables (name, seats, is_active, table_id, outlet_id) VALUES (?, ?, ?, ?, ?)', [...$values, hr_uuid(), $outletId]);
            }
            hr_flash('success', "Table $name saved.");
            $back['tab'] = 'setup';
        }
    } catch (RuntimeException $error) {
        hr_flash('danger', $error->getMessage());
    }
    hr_redirect(hr_self($back));
}

$waiting = (int) hr_val("SELECT COUNT(*) FROM rest_table_bookings WHERE status = 'Requested'");
$tabs = ['bookings' => ['Bookings', null], 'requests' => ['Online requests', $waiting], 'setup' => ['Tables', null], 'new' => ['New booking', null]];
$tab = hr_get('tab') === '' && $waiting ? 'requests' : erp_current_tab($tabs);
$tables = hr_all('SELECT * FROM rest_tables WHERE outlet_id = ? ORDER BY is_active DESC, name', [$outletId]);
$tableOptions = hr_options_map(array_column(array_map(static fn ($t) => ['id' => $t['table_id'], 'label' => $t['name'] . ' · ' . $t['seats'] . ' seats'], array_filter($tables, static fn ($t) => $t['is_active'])), 'label', 'id'), null, true, 'Any table');
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Tables | ' . $tabs[$tab][0]); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Tables | ' . $tabs[$tab][0], 'core2_tables'); ?>

<form method="get" class="hr-filters"><input type="hidden" name="tab" value="<?= hr_e($tab) ?>">
  <label class="hr-muted">Outlet <select class="hr-input" name="outlet" onchange="this.form.submit()"><?= rest_outlet_options($outletId) ?></select></label>
  <label class="hr-muted">Day <input class="hr-input" type="date" name="day" value="<?= hr_e($day) ?>" onchange="this.form.submit()"></label></form>

<div class="<?= $tab === 'new' ? '' : 'hr-split hr-split-form' ?>">
  <section class="hr-card">
    <div class="hr-card-title"><?= $tab === 'new' ? 'Book a table for ' . hr_date($day, 'M j') : 'Tables' ?></div>
    <?php if ($tab === 'requests'):
        $requests = hr_all("SELECT b.*, o.name AS outlet_name FROM rest_table_bookings b JOIN rest_outlets o ON o.outlet_id = b.outlet_id WHERE b.status = 'Requested' ORDER BY b.reserved_at");
        $tablesByOutlet = [];
        foreach (hr_all('SELECT * FROM rest_tables WHERE is_active = 1 ORDER BY name') as $t) {
            $tablesByOutlet[$t['outlet_id']][$t['table_id']] = $t['name'] . ' · ' . $t['seats'] . ' seats';
        } ?>
      <p class="hr-muted">Requests from the guest website, all outlets. Confirm on a table now or later (seat them on arrival); decline with a note the guest will read.</p>
      <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>When</th><th>Guest</th><th>Requests</th><th></th></tr></thead><tbody>
      <?php foreach ($requests as $b): $past = strtotime($b['reserved_at']) < time(); ?>
        <tr><td data-label="When"><strong><?= date('D, M j · g:i A', strtotime($b['reserved_at'])) ?></strong><br><small class="hr-muted"><?= hr_e($b['outlet_name']) ?> · <?= hr_e($b['booking_no']) ?></small><?= $past ? '<br>' . hr_badge('Time passed') : '' ?></td>
          <td data-label="Guest"><?= hr_e($b['guest_name']) ?> · <?= (int) $b['party_size'] ?> pax<br><small class="hr-muted"><?= hr_e(trim(($b['phone'] ?? '') . ' · ' . ($b['email'] ?? ''), ' ·')) ?></small></td>
          <td data-label="Requests"><?= hr_e($b['notes'] ?? '—') ?><br><small class="hr-muted">Sent <?= hr_datetime($b['created_at']) ?></small></td>
          <td data-label="">
            <?php if (!$past): ?><form method="post" class="hr-inline-form" style="flex-wrap:wrap"><?= hr_csrf_field() ?><input type="hidden" name="action" value="confirm"><input type="hidden" name="tab" value="requests"><input type="hidden" name="booking_id" value="<?= hr_e($b['booking_id']) ?>">
              <select class="hr-input" name="table_id" aria-label="Table"><?= hr_options_map($tablesByOutlet[$b['outlet_id']] ?? [], null, true, 'Any table') ?></select>
              <button class="ui-action ui-action-approve" type="submit">Confirm</button></form><?php endif; ?>
            <form method="post" class="hr-inline-form" style="flex-wrap:wrap;margin-top:6px"><?= hr_csrf_field() ?><input type="hidden" name="action" value="decline"><input type="hidden" name="tab" value="requests"><input type="hidden" name="booking_id" value="<?= hr_e($b['booking_id']) ?>">
              <input class="hr-input" name="note" maxlength="255" required placeholder="Note for the guest, e.g. 8:30 PM is free" aria-label="Note for the guest">
              <button class="ui-action ui-action-delete" type="submit">Decline</button></form></td></tr>
      <?php endforeach; ?>
      <?php if (!$requests) {
          echo hr_empty(4, 'No online requests waiting.');
      } ?>
      </tbody></table></div>
    <?php elseif ($tab === 'setup'): ?>
      <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Table</th><th class="hr-num">Seats</th><th>Status</th></tr></thead><tbody>
      <?php foreach ($tables as $t): ?><tr><td data-label="Table"><?= hr_e($t['name']) ?></td><td data-label="Seats" class="hr-num"><?= (int) $t['seats'] ?></td><td data-label="Status"><?= hr_badge($t['is_active'] ? 'Active' : 'Inactive') ?></td></tr><?php endforeach; ?>
      <?php if (!$tables) {
          echo hr_empty(3, 'No tables yet.');
      } ?></tbody></table></div>
    <?php elseif ($tab === 'new'): ?>
      <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="book"><input type="hidden" name="tab" value="new"><input type="hidden" name="outlet" value="<?= hr_e($outletId) ?>"><input type="hidden" name="day" value="<?= hr_e($day) ?>">
        <label class="hr-field"><span>Guest name</span><input name="guest_name" required maxlength="120"></label>
        <div class="hr-form-row">
          <label class="hr-field"><span>Time</span><input type="time" name="time" required value="19:00"></label>
          <label class="hr-field"><span>Party size</span><input type="number" name="party_size" min="1" max="60" value="2"></label>
        </div>
        <label class="hr-field"><span>Phone</span><input name="phone" maxlength="40"></label>
        <label class="hr-field"><span>Table</span><select name="table_id"><?= $tableOptions ?></select></label>
        <label class="hr-field"><span>Notes</span><input name="notes" maxlength="255" placeholder="Birthday, window seat, high chair"></label>
        <button class="ui-button ui-button-primary" type="submit">Book table</button></form>
    <?php else:
        $bookings = hr_all("SELECT b.*, t.name AS table_name FROM rest_table_bookings b LEFT JOIN rest_tables t ON t.table_id = b.table_id WHERE b.outlet_id = ? AND DATE(b.reserved_at) = ? ORDER BY b.reserved_at", [$outletId, $day]); ?>
      <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Time</th><th>Guest</th><th>Table</th><th>Status</th><th></th></tr></thead><tbody>
      <?php foreach ($bookings as $b): ?>
        <tr><td data-label="Time"><strong><?= date('g:i A', strtotime($b['reserved_at'])) ?></strong><br><small class="hr-muted"><?= hr_e($b['booking_no']) ?></small></td>
          <td data-label="Guest"><?= hr_e($b['guest_name']) ?> · <?= (int) $b['party_size'] ?> pax<?= $b['source'] === 'Online' ? ' ' . hr_badge('Online') : '' ?><br><small class="hr-muted"><?= hr_e(trim(($b['phone'] ?? '') . ' ' . ($b['notes'] ?? ''))) ?></small></td>
          <td data-label="Table"><?= hr_e($b['table_name'] ?? 'Any') ?></td><td data-label="Status"><?= hr_badge($b['status']) ?></td>
          <td data-label=""><?php if ($b['status'] === 'Booked'): ?><form method="post" class="hr-inline-form" style="flex-wrap:wrap"><?= hr_csrf_field() ?><input type="hidden" name="outlet" value="<?= hr_e($outletId) ?>"><input type="hidden" name="booking_id" value="<?= hr_e($b['booking_id']) ?>">
            <?php if (!$b['table_id']): ?><select class="hr-input" name="table_id" aria-label="Table"><?= $tableOptions ?></select><?php endif; ?>
            <button class="ui-action ui-action-approve" name="action" value="seat">Seat</button><button class="ui-action" name="action" value="no_show">No-show</button><button class="ui-action ui-action-delete" name="action" value="cancel">Cancel</button></form><?php endif; ?></td></tr>
      <?php endforeach; ?>
      <?php if (!$bookings) {
          echo hr_empty(5, 'No table bookings for this day.');
      } ?>
      </tbody></table></div>
    <?php endif; ?>
  </section>
  <?php if ($tab === 'setup'): ?>
  <aside class="hr-card">
    <div class="hr-card-title">Add a table</div>
    <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="table_save"><input type="hidden" name="outlet" value="<?= hr_e($outletId) ?>"><input type="hidden" name="tab" value="setup">
      <div class="hr-form-row">
        <label class="hr-field"><span>Name</span><input name="name" required maxlength="20" placeholder="T7"></label>
        <label class="hr-field"><span>Seats</span><input type="number" name="seats" min="1" max="30" value="4"></label>
      </div>
      <button class="ui-button ui-button-primary" type="submit">Save table</button></form>
  </aside>
  <?php endif; ?>
</div>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
