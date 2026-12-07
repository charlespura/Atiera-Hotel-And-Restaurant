<?php
/**
 * core2/restaurant/tables.php, drawn by app/Http/Controllers/Core2/Restaurant/TablesController.php.
 *
 * Values from the controller: $day, $outletId, $tab, $tableOptions, $tables, $tabs.
 */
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
