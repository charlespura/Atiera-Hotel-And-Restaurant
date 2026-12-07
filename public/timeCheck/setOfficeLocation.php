<?php
/**
 * HR3 Office location and kiosks (administrators): where clock-in may happen.
 *   - Office locations: a point and an allowed radius in meters. Clock-in checked by location (geoLocation.php)
 *     is accepted inside one of them (office_locations).
 *   - Kiosk devices: once one browser is registered, clock-in works only on registered kiosks (app/Support/kiosk.php).
 *   - Office network: clock-in only from these IP addresses or CIDR ranges (empty = any network).
 */
require_once __DIR__ . '/../../bootstrap/app.php'; // sign-in, form token, permissions, audit trail and page access
require_once APP_ROOT . '/app/Support/hr.php';
require_once APP_ROOT . '/app/Support/kiosk.php';

if (hr_is_post()) {
    hr_csrf_check();
    try {
        hr_step_up_require('change office locations, kiosks or clock-in network settings');
    } catch (RuntimeException $error) {
        hr_flash('danger', $error->getMessage());
        hr_redirect(hr_self());
    }
    $action = hr_in('action');
    $id = (int) hr_in('id');
    if ($action === 'save') {
        $row = [
            'office_name' => mb_substr(hr_in('office_name'), 0, 100),
            'latitude' => (float) hr_in('latitude'),
            'longitude' => (float) hr_in('longitude'),
            'allowed_radius' => (int) hr_in('allowed_radius'),
        ];
        $error = match (true) {
            $row['office_name'] === '' || hr_in('latitude') === '' || hr_in('longitude') === '' || hr_in('allowed_radius') === '' => 'Office name, latitude, longitude and radius are required.',
            $row['latitude'] == 0 || $row['longitude'] == 0 || abs($row['latitude']) > 90 || abs($row['longitude']) > 180 => 'Invalid GPS coordinates.',
            $row['allowed_radius'] < 1 => 'The radius must be at least 1 meter.',
            default => null,
        };
        if ($error) {
            hr_flash('danger', $error);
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
            app_audit('attendance.office_location.create', ['description' => 'Added the office location ' . $row['office_name'], 'after' => $row]);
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
    if ($action === 'register_kiosk') {
        $officeId = (int) hr_in('kiosk_office_id');
        kiosk_register(hr_in('kiosk_name') ?: 'Kiosk', $officeId > 0 ? $officeId : null);
        hr_flash('success', 'This browser is now a registered kiosk. From now on, clock-in works only on registered kiosks.');
    }
    if ($action === 'revoke_kiosk') {
        kiosk_revoke(hr_in('device_id')) ? hr_flash('success', 'Kiosk removed: it can no longer clock anyone in.') : hr_flash('danger', 'Kiosk not found.');
    }
    if ($action === 'save_office_ips') {
        $ips = trim(preg_replace('/[^0-9a-fA-F:.\/,\s]/', '', hr_in('office_ips')));
        hr_exec("INSERT INTO erp_settings (setting_key, value, description) VALUES ('attendance_office_ips', ?, 'Clock-in only from these IP addresses or CIDR ranges (empty = any network)')
                 ON DUPLICATE KEY UPDATE value = VALUES(value)", [$ips]);
        app_audit('attendance.kiosk.network', ['description' => 'Office network for clock-in: ' . ($ips !== '' ? $ips : 'any'), 'details' => ['ips' => $ips]]);
        hr_flash('success', 'Office network saved.');
    }
    hr_redirect(hr_self());
}

$locations = hr_all('SELECT * FROM office_locations ORDER BY created_at DESC');
$kioskDevices = hr_all('SELECT k.*, o.office_name FROM kiosk_devices k LEFT JOIN office_locations o ON o.id = k.office_location_id ORDER BY k.revoked_at IS NOT NULL, k.created_at DESC');
$thisKiosk = kiosk_current();
$edit = hr_get('edit');
$editing = $edit !== '' ? ($edit === 'new' ? [] : hr_one('SELECT * FROM office_locations WHERE id = ?', [(int) $edit])) : null;
$mapPoint = $editing ?: ($locations[0] ?? ['latitude' => 14.5995, 'longitude' => 120.9842, 'allowed_radius' => 100]);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<?php hr_head('Office location and kiosks'); ?>
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
</head>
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
            <button class="ui-action ui-action-delete" type="submit" data-step-up data-ui-confirm="Delete <?= hr_e($l['office_name']) ?>?" data-ui-confirm-message="Clock-in checked by location is no longer accepted here." data-ui-confirm-accept="Delete">Delete</button></form>
        </td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$locations) {
        echo hr_empty(6, 'No office locations yet.');
    } ?>
    </tbody></table></div>
  </section>

  <aside class="hr-card">
    <?php if ($editing !== null): $l = $editing ?: ['allowed_radius' => 100]; ?>
      <div class="hr-card-title"><?= $editing ? 'Edit ' . hr_e($editing['office_name']) : 'New office location' ?> <small><a class="hr-link" href="<?= hr_e(hr_self()) ?>">Close</a></small></div>
      <form method="post" class="hr-form" id="locationForm"><?= hr_csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= hr_e((string) ($l['id'] ?? '')) ?>">
        <label class="hr-field"><span>Office name</span><input name="office_name" required maxlength="100" value="<?= hr_e((string) ($l['office_name'] ?? '')) ?>"></label>
        <div class="hr-form-row">
          <label class="hr-field"><span>Latitude</span><input type="number" step="0.00000001" min="-90" max="90" name="latitude" id="lat" required value="<?= hr_e((string) ($l['latitude'] ?? '')) ?>"></label>
          <label class="hr-field"><span>Longitude</span><input type="number" step="0.00000001" min="-180" max="180" name="longitude" id="lng" required value="<?= hr_e((string) ($l['longitude'] ?? '')) ?>"></label>
        </div>
        <label class="hr-field"><span>Allowed radius (meters)</span><input type="number" min="1" name="allowed_radius" id="radius" required value="<?= hr_e((string) ($l['allowed_radius'] ?? 100)) ?>"></label>
        <div class="hr-actions">
          <button class="ui-button ui-button-secondary" type="button" id="locationBtn">Use my current location</button>
          <button class="ui-button ui-button-primary" type="submit" data-step-up><?= $editing ? 'Update location' : 'Save location' ?></button>
        </div>
        <p class="hr-muted" id="locationStatus" role="status" aria-live="polite">Stand in the office and press "Use my current location", or type the coordinates. Click the map to move the point.</p>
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
    <div id="mapPreview" style="height:260px;border-radius:12px;margin-top:16px;border:1px solid var(--border)" aria-label="Map of the office location"></div>
  </aside>
</div>

<div class="hr-split">
  <section class="hr-card">
    <div class="hr-card-title">Kiosk devices <small><?= $thisKiosk ? 'This browser is the kiosk ' . hr_e($thisKiosk['name']) : 'This browser is not a kiosk' ?></small></div>
    <p class="hr-muted">With no kiosk registered, clock-in works on any device. Once one is registered, only registered kiosks can clock people in.</p>
    <form method="post" class="hr-filters" style="margin-bottom:14px"><?= hr_csrf_field() ?><input type="hidden" name="action" value="register_kiosk">
      <label class="hr-field"><span>Kiosk name</span><input name="kiosk_name" required maxlength="100" placeholder="e.g. Lobby kiosk"></label>
      <label class="hr-field"><span>Office</span><select name="kiosk_office_id"><?= hr_options_map(array_column($locations, 'office_name', 'id'), null, true, 'Any office') ?></select></label>
      <button class="ui-button ui-button-primary" type="submit" data-step-up>Register this browser as a kiosk</button>
    </form>
    <div class="ui-table-scroll"><table class="ui-table" data-no-datatable><thead><tr><th>Kiosk</th><th>Office</th><th>Last used</th><th>Status</th><th></th></tr></thead><tbody>
    <?php foreach ($kioskDevices as $k): ?>
      <tr>
        <td data-label="Kiosk"><strong><?= hr_e($k['name']) ?></strong><?= $thisKiosk && $thisKiosk['device_id'] === $k['device_id'] ? ' <span class="hr-badge hr-badge-info">This browser</span>' : '' ?></td>
        <td data-label="Office"><?= hr_e($k['office_name'] ?? 'Any office') ?></td>
        <td data-label="Last used"><?= $k['last_used_at'] ? hr_e(hr_datetime($k['last_used_at'])) : '<span class="hr-muted">Never</span>' ?></td>
        <td data-label="Status"><?= $k['revoked_at'] ? '<span class="hr-badge hr-badge-danger">Removed</span>' : hr_badge('Active') ?></td>
        <td data-label=""><?php if (!$k['revoked_at']): ?>
          <form method="post" class="hr-inline-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="revoke_kiosk"><input type="hidden" name="device_id" value="<?= hr_e($k['device_id']) ?>">
            <button class="ui-action ui-action-delete" type="submit" data-step-up data-ui-confirm="Remove the kiosk <?= hr_e($k['name']) ?>?" data-ui-confirm-message="It can no longer clock anyone in." data-ui-confirm-accept="Remove">Remove</button></form>
        <?php endif; ?></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$kioskDevices) {
        echo hr_empty(5, 'No kiosks registered: clock-in works on any device.');
    } ?>
    </tbody></table></div>
  </section>

  <aside class="hr-card">
    <div class="hr-card-title">Office network</div>
    <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="save_office_ips">
      <label class="hr-field"><span>Allowed IP addresses or ranges</span><input name="office_ips" id="office_ips" value="<?= hr_e(kiosk_office_ips()) ?>" placeholder="e.g. 203.0.113.10, 192.168.1.0/24"></label>
      <p class="hr-muted">Your address now: <?= hr_e(kiosk_client_ip()) ?>. Leave empty to allow any network.</p>
      <button class="ui-button ui-button-primary" type="submit" data-step-up>Save network</button>
    </form>
  </aside>
</div>

<script>
(() => {
  if (typeof L === 'undefined') return;
  const start = [<?= (float) $mapPoint['latitude'] ?>, <?= (float) $mapPoint['longitude'] ?>];
  const map = L.map('mapPreview').setView(start, 16);
  L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '&copy; OpenStreetMap contributors' }).addTo(map);
  const marker = L.marker(start).addTo(map);
  const circle = L.circle(start, { radius: <?= (int) ($mapPoint['allowed_radius'] ?? 100) ?> }).addTo(map);
  <?php foreach ($locations as $l): if ($editing && (int) $editing['id'] === (int) $l['id']) {
      continue;
  } ?>
  L.circle([<?= (float) $l['latitude'] ?>, <?= (float) $l['longitude'] ?>], { radius: <?= (int) $l['allowed_radius'] ?>, color: '#94a3b8' }).addTo(map).bindTooltip(<?= json_encode((string) $l['office_name']) ?>);
  <?php endforeach; ?>
  const lat = document.getElementById('lat'), lng = document.getElementById('lng'), radius = document.getElementById('radius');
  const status = document.getElementById('locationStatus');
  if (!lat) return;
  const move = (y, x) => { marker.setLatLng([y, x]); circle.setLatLng([y, x]); map.setView([y, x]); };
  const fromInputs = () => { if (lat.value && lng.value) move(+lat.value, +lng.value); circle.setRadius(+radius.value || 1); };
  [lat, lng, radius].forEach(input => input.addEventListener('input', fromInputs));
  map.on('click', e => { lat.value = e.latlng.lat.toFixed(8); lng.value = e.latlng.lng.toFixed(8); fromInputs(); });
  document.getElementById('locationBtn').addEventListener('click', () => {
    if (!navigator.geolocation) { status.textContent = 'This browser cannot share its location. Type the coordinates instead.'; return; }
    status.textContent = 'Finding your location...';
    navigator.geolocation.getCurrentPosition(position => {
      lat.value = position.coords.latitude.toFixed(8); lng.value = position.coords.longitude.toFixed(8); fromInputs();
      status.textContent = 'Location found (accuracy about ' + Math.round(position.coords.accuracy) + ' m). Check the point on the map, then save.';
    }, error => { status.textContent = 'Could not get your location: ' + error.message + '. Type the coordinates instead.'; }, { enableHighAccuracy: true, timeout: 15000, maximumAge: 0 });
  });
})();
</script>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
