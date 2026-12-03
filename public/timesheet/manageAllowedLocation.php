<?php
/**
 * HR3 Office locations (administrators): the places where employees may clock in, each a point and an allowed
 * radius in meters. Clock-in by location (timeCheck/geoLocation.php) checks the position against these (office_locations).
 */
require_once __DIR__ . '/../../bootstrap/app.php'; // sign-in, form token, permissions, audit trail and page access
require_once APP_ROOT . '/app/Support/hr.php';

if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');
    $id = (int) hr_in('id');
    if ($action === 'save') {
        $row = [
            'office_name' => mb_substr(hr_in('office_name'), 0, 100),
            'latitude' => (float) hr_in('latitude'),
            'longitude' => (float) hr_in('longitude'),
            'allowed_radius' => (int) hr_in('allowed_radius'),
        ];
        if ($row['office_name'] === '' || hr_in('latitude') === '' || hr_in('longitude') === '' || hr_in('allowed_radius') === '') {
            hr_flash('danger', 'Office name, latitude, longitude and radius are required.');
            hr_redirect(hr_self(['edit' => $id ?: 'new']));
        }
        if ($id) {
            $before = hr_one('SELECT office_name, latitude, longitude, allowed_radius FROM office_locations WHERE id = ?', [$id]);
            hr_exec('UPDATE office_locations SET office_name = ?, latitude = ?, longitude = ?, allowed_radius = ? WHERE id = ?', [...array_values($row), $id]);
            app_audit('attendance.office_location.update', ['description' => 'Changed the office location ' . $row['office_name'], 'details' => ['id' => $id],
                'before' => $before ?: [], 'after' => $row]);
            hr_flash('success', 'Office location updated.');
        } else {
            hr_exec('INSERT INTO office_locations (office_name, latitude, longitude, allowed_radius) VALUES (?, ?, ?, ?)', array_values($row));
            app_audit('attendance.office_location.create', ['description' => 'Added the office location ' . $row['office_name']]);
            hr_flash('success', 'Office location ' . $row['office_name'] . ' added.');
        }
    }
    if ($action === 'delete') {
        $location = hr_one('SELECT * FROM office_locations WHERE id = ?', [$id]);
        if ($location) {
            hr_exec('DELETE FROM office_locations WHERE id = ?', [$id]);
            app_audit('attendance.office_location.delete', ['description' => 'Deleted the office location ' . $location['office_name'], 'details' => ['id' => $id]]);
            hr_flash('success', 'Office location deleted.');
        } else {
            hr_flash('danger', 'Office location not found.');
        }
    }
    hr_redirect(hr_self());
}

$locations = hr_all('SELECT * FROM office_locations ORDER BY id DESC');
$edit = hr_get('edit');
$editing = $edit !== '' ? ($edit === 'new' ? [] : hr_one('SELECT * FROM office_locations WHERE id = ?', [(int) $edit])) : null;
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Office locations'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Time and attendance', 'attendance'); ?>

<div class="hr-split hr-split-form">
  <section class="hr-card">
    <div class="hr-card-title">Office locations <small>Click a name to change it</small></div>
    <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Office</th><th class="hr-num">Latitude</th><th class="hr-num">Longitude</th><th class="hr-num">Radius</th><th>Added</th><th></th></tr></thead><tbody>
    <?php foreach ($locations as $l): ?>
      <tr>
        <td data-label="Office"><a class="hr-link" href="<?= hr_e(hr_self(['edit' => $l['id']])) ?>"><strong><?= hr_e($l['office_name']) ?></strong></a></td>
        <td data-label="Latitude" class="hr-num"><?= hr_e((string) $l['latitude']) ?></td>
        <td data-label="Longitude" class="hr-num"><?= hr_e((string) $l['longitude']) ?></td>
        <td data-label="Radius" class="hr-num"><?= (int) $l['allowed_radius'] ?> m</td>
        <td data-label="Added"><?= hr_e(hr_datetime($l['created_at'])) ?></td>
        <td data-label="">
          <form method="post" class="hr-inline-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int) $l['id'] ?>">
            <button class="ui-action ui-action-delete" type="submit" data-ui-confirm="Delete <?= hr_e($l['office_name']) ?>?" data-ui-confirm-message="Clock-in checked by location is no longer accepted here." data-ui-confirm-accept="Delete">Delete</button></form>
        </td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$locations) echo hr_empty(6, 'No office locations yet.'); ?>
    </tbody></table></div>
  </section>

  <aside class="hr-card">
    <?php if ($editing !== null): $l = $editing ?: ['allowed_radius' => 100]; ?>
      <div class="hr-card-title"><?= $editing ? 'Edit ' . hr_e($editing['office_name']) : 'New office location' ?> <small><a class="hr-link" href="<?= hr_e(hr_self()) ?>">Close</a></small></div>
      <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= hr_e((string) ($l['id'] ?? '')) ?>">
        <label class="hr-field"><span>Office name</span><input name="office_name" required maxlength="100" value="<?= hr_e((string) ($l['office_name'] ?? '')) ?>"></label>
        <div class="hr-form-row">
          <label class="hr-field"><span>Latitude</span><input type="number" step="0.00000001" min="-90" max="90" name="latitude" required value="<?= hr_e((string) ($l['latitude'] ?? '')) ?>"></label>
          <label class="hr-field"><span>Longitude</span><input type="number" step="0.00000001" min="-180" max="180" name="longitude" required value="<?= hr_e((string) ($l['longitude'] ?? '')) ?>"></label>
        </div>
        <label class="hr-field"><span>Allowed radius (meters)</span><input type="number" min="1" name="allowed_radius" required value="<?= hr_e((string) ($l['allowed_radius'] ?? 100)) ?>"></label>
        <button class="ui-button ui-button-primary" type="submit"><?= $editing ? 'Update location' : 'Save location' ?></button>
      </form>
    <?php else: ?>
      <div class="hr-card-title">How office locations work</div>
      <ol class="hr-timeline">
        <li>Each location is a point (latitude and longitude) and a radius in meters.</li>
        <li>A clock-in checked by location is accepted inside the radius of a location (with a believable GPS accuracy).</li>
        <li>Deleting a location stops location-checked clock-in there right away.</li>
      </ol>
      <a class="ui-button ui-button-primary" href="<?= hr_e(hr_self(['edit' => 'new'])) ?>">+ New office location</a>
    <?php endif; ?>
  </aside>
</div>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
