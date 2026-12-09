<?php
/**
 * adm/administrative/facilities.php, drawn by app/Http/Controllers/Adm/Administrative/FacilitiesController.php.
 *
 * Values from the controller: $active, $byDay, $canManage, $editing, $facilities, $facilityForm, $facilityValues, $formError, $formFacilityId, $from, $mine, $queue.
 */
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
      <?php if (!$queue) {
          echo hr_empty(5, 'Nothing waiting for you.');
      } ?>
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
      <?php if (!$mine) {
          echo hr_empty(5, 'No bookings yet.');
      } ?>
      </tbody></table></div>
    </section>
    <?php endif; ?>

    <?php if ($canManage): ?>
    <section class="hr-card">
      <div class="flex items-center justify-between gap-4"><div class="hr-card-title">Facilities <small><?= count($active) ?> active</small></div><button class="ui-button ui-button-primary" type="button" id="addFacilityButton"<?= hr_edit_attrs('facilityModal', 'Add facility', $facilityValues([])) ?>>Add facility</button></div>
      <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Name</th><th>Type</th><th>Location</th><th class="hr-num">Capacity</th><th>Status</th><th></th></tr></thead><tbody>
      <?php foreach ($facilities as $f): ?>
        <tr><td data-label="Name"><?= hr_e($f['name']) ?><?= $f['description'] ? '<br><small class="hr-muted">' . hr_e($f['description']) . '</small>' : '' ?></td>
          <td data-label="Type"><?= hr_e($f['type']) ?></td><td data-label="Location"><?= hr_e($f['location'] ?? '—') ?></td>
          <td data-label="Capacity" class="hr-num"><?= $f['capacity'] ? (int) $f['capacity'] : '—' ?></td><td data-label="Status"><?= hr_badge($f['is_active'] ? 'Active' : 'Inactive') ?></td>
          <td data-label=""><button class="ui-action ui-action-edit ui-action-icon" data-ui-action="edit" type="button" aria-label="Edit <?= hr_e($f['name']) ?>" title="Edit <?= hr_e($f['name']) ?>"<?= hr_edit_attrs('facilityModal', 'Edit facility: ' . $f['name'], $facilityValues($f)) ?>></button></td></tr>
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
          Need a vehicle? <a class="hr-link" href="<?= hr_e(app_url('/log2/fleet/trips.php?new=1')) ?>">Request a trip in LOG2 Fleet</a>.</p>
        <button class="ui-button ui-button-primary" type="submit"><?= $canManage ? 'Book' : 'Request booking' ?></button>
      </form>
    <?php endif; ?>
  </aside>
</div>

<?php hr_shell_close(); ?>
</div>
<?php if ($canManage): ?>
<?php hr_edit_modal_open('facilityModal', $formFacilityId !== '' || ($editing && !empty($editing['facility_id'])) ? 'Edit facility: ' . ($facilityForm['name'] ?? '') : 'Add facility', $formError !== '' || is_array($editing), $formError); ?>
<form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="facility_save"><input type="hidden" name="facility_id" id="facility_id" value="<?= hr_e($formFacilityId ?: ($editing['facility_id'] ?? '')) ?>">
  <label class="hr-field"><span>Name</span><input name="name" id="facility_name" required maxlength="128" value="<?= hr_e($facilityForm['name'] ?? '') ?>"></label>
  <label class="hr-field"><span>Type<?php if (hr_scope('facility.manage') === 'all'): ?> · <a class="hr-link" href="<?= hr_e(app_url('/shared/settings/configurable-types.php?group=facility_type')) ?>">Manage types</a><?php endif; ?></span><select name="type" id="facility_type"><?= hr_options(hr_configurable_type_values('facility_type', $facilityForm['type'] ?? null), $facilityForm['type'] ?? 'Room') ?></select></label>
  <label class="hr-field"><span>Location</span><input name="location" id="facility_location" maxlength="128" value="<?= hr_e($facilityForm['location'] ?? '') ?>"></label>
  <label class="hr-field"><span>Capacity (people)</span><input type="number" name="capacity" id="facility_capacity" min="1" value="<?= hr_e($facilityForm['capacity'] ?? '') ?>"></label>
  <label class="hr-field"><span>Description</span><input name="description" id="facility_description" maxlength="500" value="<?= hr_e($facilityForm['description'] ?? '') ?>"></label>
  <label class="hr-field"><span>Status</span><select name="is_active" id="facility_is_active"><?= hr_options_map(['1' => 'Active', '0' => 'Inactive (cannot be booked)'], (string) ($facilityForm['is_active'] ?? '1')) ?></select></label>
  <?= hr_edit_modal_footer(hr_self(), 'Save facility') ?>
</form>
<?php hr_edit_modal_close(); ?>
<?php endif; ?>
</body>
</html>
