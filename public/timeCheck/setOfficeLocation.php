<?php
require_once __DIR__ . '/../../bootstrap/app.php';

include __DIR__ . '/../../config/database/main.php';
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Handle Add / Edit
if (isset($_POST['save'])) {
    $id = $_POST['id'] ?? null;
    $office_name = $_POST['office_name'];
    $latitude = $_POST['latitude'];
    $longitude = $_POST['longitude'];
    $allowed_radius = $_POST['allowed_radius'];

    if ($id) {
        // EDIT
        $stmt = $conn->prepare("
            UPDATE office_locations 
            SET office_name=?, latitude=?, longitude=?, allowed_radius=?
            WHERE id=?
        ");
        $stmt->bind_param("sddii", $office_name, $latitude, $longitude, $allowed_radius, $id);
        $stmt->execute();
        $_SESSION['flash_message'] = "✅ Office location updated successfully!";
    } else {
        // ADD NEW
        $stmt = $conn->prepare("
            INSERT INTO office_locations (office_name, latitude, longitude, allowed_radius)
            VALUES (?, ?, ?, ?)
        ");
        $stmt->bind_param("sddi", $office_name, $latitude, $longitude, $allowed_radius);
        $stmt->execute();
        $_SESSION['flash_message'] = "✅ Office location added successfully!";
    }

    header("Location: " . $_SERVER['PHP_SELF']);
    exit;
}

// Handle Delete
// A POST with the form token (app/Support/csrf_guard.php): a link can no longer delete.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete'])) {
    $id = $_POST['delete'];
    $stmt = $conn->prepare("DELETE FROM office_locations WHERE id=?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $_SESSION['flash_message'] = "✅ Office location deleted successfully!";
    header("Location: " . $_SERVER['PHP_SELF']);
    exit;
}

// Kiosk devices and the office network (app/Support/kiosk.php): where clock-in may happen.
require_once __DIR__ . '/../../app/Support/kiosk.php';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && (isset($_POST['register_kiosk']) || isset($_POST['revoke_kiosk']) || isset($_POST['save_office_ips']))) {
    if (isset($_POST['register_kiosk'])) {
        $officeId = (int) ($_POST['kiosk_office_id'] ?? 0);
        kiosk_register((string) ($_POST['kiosk_name'] ?? 'Kiosk'), $officeId > 0 ? $officeId : null);
        $_SESSION['flash_message'] = "✅ This browser is now a registered kiosk. From now on, clock-in works only on registered kiosks.";
    } elseif (isset($_POST['revoke_kiosk'])) {
        $_SESSION['flash_message'] = kiosk_revoke((string) $_POST['revoke_kiosk']) ? "✅ Kiosk removed: it can no longer clock anyone in." : "❌ Kiosk not found.";
    } else {
        $ips = trim(preg_replace('/[^0-9a-fA-F:.\/,\s]/', '', (string) ($_POST['office_ips'] ?? '')));
        hr_exec("INSERT INTO erp_settings (setting_key, value, description) VALUES ('attendance_office_ips', ?, 'Clock-in only from these IP addresses or CIDR ranges (empty = any network)')
                 ON DUPLICATE KEY UPDATE value = VALUES(value)", [$ips]);
        hr_audit('attendance.kiosk.network', ['description' => 'Office network for clock-in: ' . ($ips !== '' ? $ips : 'any'), 'details' => ['ips' => $ips]]);
        $_SESSION['flash_message'] = "✅ Office network saved.";
    }
    header("Location: " . $_SERVER['PHP_SELF']);
    exit;
}
$kioskDevices = hr_all('SELECT k.*, o.office_name FROM kiosk_devices k LEFT JOIN office_locations o ON o.id = k.office_location_id ORDER BY k.revoked_at IS NOT NULL, k.created_at DESC');
$thisKiosk = kiosk_current();

// Fetch all locations for table
$locations = $conn->query("SELECT * FROM office_locations ORDER BY created_at DESC");
?>



<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Time and Attendance | Set Office Location</title>
  <script src="https://unpkg.com/lucide@latest"></script>
  <!-- Leaflet CSS -->
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
<!-- Leaflet JS -->
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>

  <link rel="icon" type="image/png" href="../picture/logo2.png" />
  <script>
    document.addEventListener("DOMContentLoaded", function () {
      lucide.createIcons();
    });
  </script>
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<?php include __DIR__ . '/../../resources/views/partials/assets.php'; ?>
</head>
<body class="h-screen overflow-hidden">
  <div class="flex h-full">
    <!-- Sidebar -->
    <?php include __DIR__ . '/../../resources/views/layouts/sidebar.php'; ?>

    <!-- Main Content -->
    <div class="flex-1 flex flex-col overflow-y-auto">
      <main class="p-6 space-y-4">
        <div class="flex items-center justify-between border-b">
              <h2 class="text-xl font-semibold text-gray-800 mt-4" id="main-content-title">Time and Attendance | Set Office Location</h2>
          <?php include __DIR__ . '/../../resources/views/layouts/header.php'; ?>
        </div>
        <?php include __DIR__ . '/../timeAndattendance/timenavbar.php'; ?>
       
   

  <style>
    .location-status {
      transition: all 0.3s ease;
    }
    .location-pulse {
      animation: pulse 2s infinite;
    }
    @keyframes pulse {
      0%, 100% { opacity: 1; }
      50% { opacity: 0.5; }
    }
  </style>
  <script>
    document.addEventListener("DOMContentLoaded", function () {
      lucide.createIcons();
    });
  </script>


        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
            
          <!-- Left Column - Form -->
          <div class="lg:col-span-2">
            <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-6">
                
<?php if (!empty($_SESSION['flash_message'])): ?>
<div class="mb-4 p-3 rounded-lg 
<?= strpos($_SESSION['flash_message'], '✅') !== false ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800'; ?>">
<?= htmlspecialchars($_SESSION['flash_message']); unset($_SESSION['flash_message']); ?>
</div>
<?php endif; ?>
              <div class="mb-8">
                <h3 class="text-lg font-semibold text-gray-800 mb-2">📍 Office Location Details</h3>
                <p class="text-gray-600">Set up your office geolocation for attendance tracking</p>
              </div>

              <form method="POST" action="addGeolocation.php" class="space-y-6">
                <!-- Office Name -->
                <div>
                  <label class="block text-sm font-medium text-gray-700 mb-2">
                    <div class="flex items-center gap-2">
                      <i data-lucide="building" class="w-4 h-4"></i>
                      Office Name
                    </div>
                  </label>
                  <div class="relative">
                    <input 
                      type="text" 
                      name="office_name" 
                      required
                      placeholder="Enter office name (e.g., Main Office, Branch Office)"
                      class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition-all outline-none"
                    >
                  </div>
                </div>

                <!-- Location Coordinates -->
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                  <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">
                      <div class="flex items-center gap-2">
                        <i data-lucide="map" class="w-4 h-4"></i>
                        Latitude
                      </div>
                    </label>
                    <input 
                      type="text" 
                      name="latitude" 
                      id="lat" 
                      readonly 
                      required
                      placeholder="Click 'Get Location' to populate"
                      class="w-full px-4 py-3 bg-gray-50 border border-gray-300 rounded-lg text-gray-600 cursor-not-allowed"
                    >
                  </div>
                  
                  <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">
                      <div class="flex items-center gap-2">
                        <i data-lucide="map" class="w-4 h-4"></i>
                        Longitude
                      </div>
                    </label>
                    <input 
                      type="text" 
                      name="longitude" 
                      id="lng" 
                      readonly 
                      required
                      placeholder="Click 'Get Location' to populate"
                      class="w-full px-4 py-3 bg-gray-50 border border-gray-300 rounded-lg text-gray-600 cursor-not-allowed"
                    >
                  </div>
                </div>

                <!-- Radius Setting -->
                <div>
                  <label class="block text-sm font-medium text-gray-700 mb-2">
                    <div class="flex items-center gap-2">
                      <i data-lucide="radius" class="w-4 h-4"></i>
                      Allowed Radius
                    </div>
                  </label>
                  <div class="flex items-center gap-4">
                    <input 
                      type="range" 
                      name="radius" 
                      id="radiusSlider"
                      min="50" 
                      max="500" 
                      value="100" 
                      step="50"
                      class="flex-1 h-2 bg-gray-200 rounded-lg appearance-none cursor-pointer"
                      oninput="updateRadiusValue(this.value)"
                    >
                    <div class="flex items-center gap-2">
                      <input 
                        type="number" 
                        id="radiusValue"
                        name="radius" 
                        value="100" 
                        required
                        min="50" 
                        max="500"
                        class="w-24 px-3 py-2 border border-gray-300 rounded-lg text-center"
                        onchange="updateRadiusSlider(this.value)"
                      >
                      <span class="text-gray-600">meters</span>
                    </div>
                  </div>
                  <div class="flex justify-between text-xs text-gray-500 mt-2">
                    <span>50m (Strict)</span>
                    <span>300m (Standard)</span>
                    <span>500m (Flexible)</span>
                  </div>
                </div>

                <!-- Action Buttons -->
                <div class="flex flex-col sm:flex-row gap-3 pt-4">
                  <button 
                    type="button" 
                    onclick="getLocation()"
                    id="locationBtn"
                    class="flex items-center justify-center gap-2 px-6 py-3 bg-blue-600 text-white rounded-lg hover:bg-blue-700 transition-colors focus:ring-2 focus:ring-blue-500 focus:ring-offset-2"
                  >
                    <i data-lucide="map-pin" class="w-5 h-5"></i>
                    Get Current Location
                  </button>
                  
                  <button 
                    type="submit" 
                    id="saveBtn"
                    disabled
                    class="flex items-center justify-center gap-2 px-6 py-3 bg-green-600 text-white rounded-lg hover:bg-green-700 transition-colors focus:ring-2 focus:ring-green-500 focus:ring-offset-2 disabled:opacity-50 disabled:cursor-not-allowed"
                  >
                    <i data-lucide="save" class="w-5 h-5"></i>
                    Save Location
                  </button>
                </div>
             
</div>

              </form>
                 <!-- Office Locations Table -->
<div class="mt-8 border-t pt-6">
  <h3 class="text-lg font-semibold text-gray-800 mb-4 flex items-center gap-2">
    <i data-lucide="map-pin" class="w-5 h-5"></i>
    Saved Office Locations
  </h3>

  <div class="overflow-x-auto rounded-lg border border-gray-200">
    <table class="ui-table min-w-full text-sm text-left">
      <thead class="bg-gray-100 text-gray-700">
        <tr>
          <th class="px-4 py-3">Office</th>
          <th class="px-4 py-3">Latitude</th>
          <th class="px-4 py-3">Longitude</th>
          <th class="px-4 py-3">Radius</th>
          <th class="px-4 py-3 text-center">Actions</th>
        </tr>
      </thead>
      <tbody class="divide-y">
        <?php if ($locations->num_rows > 0): ?>
          <?php while ($row = $locations->fetch_assoc()): ?>
          <tr class="hover:bg-gray-50 transition">
            <td class="px-4 py-3 font-medium text-gray-800">
              <?= htmlspecialchars($row['office_name']) ?>
            </td>
            <td class="px-4 py-3"><?= $row['latitude'] ?></td>
            <td class="px-4 py-3"><?= $row['longitude'] ?></td>
            <td class="px-4 py-3">
              <span class="px-2 py-1 rounded-full bg-blue-100 text-blue-700 text-xs">
                <?= $row['allowed_radius'] ?> m
              </span>
            </td>
<td class="px-3 py-3 text-center"><div class="ui-actions">
  <!-- Edit Button -->
  <button type="button"
    onclick="openEditModal(
      <?= $row['id'] ?>,
      '<?= htmlspecialchars(addslashes($row['office_name'])) ?>',
      <?= $row['latitude'] ?>,
      <?= $row['longitude'] ?>,
      <?= $row['allowed_radius'] ?>
    )"
    class="ui-action-icon ui-action ui-action-edit p-2 bg-gray-800 hover:bg-gray-900 text-white rounded flex items-center justify-center"
    title="Edit" data-ui-action="edit" aria-label="Edit office location">
    <i data-lucide="pencil" aria-hidden="true"></i>
  </button>

  <!-- Delete Button -->
  <button type="button"
    onclick="openDeleteModal(
      <?= $row['id'] ?>,
      '<?= htmlspecialchars(addslashes($row['office_name'])) ?>'
    )"
    class="ui-action-icon ui-action ui-action-delete p-2 bg-red-500 hover:bg-red-600 text-white rounded flex items-center justify-center"
    title="Delete" data-ui-action="delete" aria-label="Delete office location">
    <i data-lucide="trash-2" aria-hidden="true"></i>
  </button>
</div></td>


          </tr>
          <?php endwhile; ?>
        <?php else: ?>
          <tr>
            <td colspan="5" class="px-4 py-6 text-center text-gray-500">
              No office locations saved yet.
            </td>
          </tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
            </div>
          </div>

          <!-- Right Column - Instructions & Status -->
          <div class="lg:col-span-1 space-y-6">
            <!-- Instructions Card -->
            <div class="bg-blue-50 border border-blue-100 rounded-xl p-5">
              <div class="flex items-start gap-3 mb-4">
                <i data-lucide="info" class="w-5 h-5 text-blue-600 mt-0.5"></i>
                <h4 class="font-semibold text-blue-800">How to set location:</h4>
              </div>
              <ul class="space-y-3 text-sm text-blue-700">
                <li class="flex items-start gap-2">
                  <div class="w-5 h-5 rounded-full bg-blue-100 text-blue-600 flex items-center justify-center text-xs">1</div>
                  <span>Enter your office name</span>
                </li>
                <li class="flex items-start gap-2">
                  <div class="w-5 h-5 rounded-full bg-blue-100 text-blue-600 flex items-center justify-center text-xs">2</div>
                  <span>Click "Get Current Location", or click the map to place the pin</span>
                </li>
                <li class="flex items-start gap-2">
                  <div class="w-5 h-5 rounded-full bg-blue-100 text-blue-600 flex items-center justify-center text-xs">3</div>
                  <span>Adjust the radius as needed</span>
                </li>
                <li class="flex items-start gap-2">
                  <div class="w-5 h-5 rounded-full bg-blue-100 text-blue-600 flex items-center justify-center text-xs">4</div>
                  <span>Save the location settings</span>
                </li>
              </ul>
            </div>

            <!-- Location Status Card -->
            <div class="bg-white border border-gray-200 rounded-xl p-5">
              <h4 class="font-semibold text-gray-800 mb-4">📍 Location Status</h4>
              <div id="locationStatus" class="space-y-4">
                <div class="flex items-center justify-between">
                  <span class="text-sm text-gray-600">Coordinates:</span>
                  <span id="coordStatus" class="text-sm font-medium text-gray-400">Not set</span>
                </div>
                <div class="flex items-center justify-between">
                  <span class="text-sm text-gray-600">Accuracy:</span>
                  <span id="accuracyStatus" class="text-sm font-medium text-gray-400">--</span>
                </div>
                <div class="h-2 bg-gray-200 rounded-full overflow-hidden">
                  <div id="accuracyBar" class="h-full bg-green-500 w-0 transition-all"></div>
                </div>
                <div class="text-xs text-gray-500 text-center" id="lastUpdate">Last updated: --</div>
              </div>
            </div>

            <!-- Kiosk devices: a location alone can be faked, so clock-in needs a registered kiosk -->
<div class="bg-white border border-gray-200 rounded-xl p-5 mb-6">
  <h4 class="font-semibold text-gray-800 mb-2">Kiosk devices</h4>
  <p class="text-sm text-gray-600 mb-3">Open this page on the kiosk computer or tablet and register it. Once one kiosk is registered, clock-in works only on registered kiosks
    (a phone at home cannot pretend to be at the office). <?= $thisKiosk ? '<strong>This browser is the kiosk "' . htmlspecialchars($thisKiosk['name']) . '".</strong>' : 'This browser is not a kiosk.' ?></p>
  <?php if (!$thisKiosk): ?>
  <form method="POST" class="flex flex-wrap gap-2 mb-4">
    <input type="text" name="kiosk_name" required maxlength="100" placeholder="Name, e.g. Lobby kiosk" class="border rounded px-2 py-1">
    <select name="kiosk_office_id" class="border rounded px-2 py-1" aria-label="Office of this kiosk">
      <option value="">Any office</option>
      <?php foreach (hr_all('SELECT id, office_name FROM office_locations ORDER BY office_name') as $o): ?>
        <option value="<?= (int) $o['id'] ?>"><?= htmlspecialchars($o['office_name']) ?></option>
      <?php endforeach; ?>
    </select>
    <button type="submit" name="register_kiosk" value="1" class="bg-gray-800 text-white px-3 py-1 rounded">Register this browser as a kiosk</button>
  </form>
  <?php endif; ?>
  <?php if ($kioskDevices): ?>
  <table class="ui-table w-full text-sm mb-4">
    <thead><tr><th class="text-left">Kiosk</th><th class="text-left">Office</th><th class="text-left">Last used</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($kioskDevices as $k): ?>
      <tr>
        <td><?= htmlspecialchars($k['name']) ?><?= $k['revoked_at'] ? ' <small class="text-gray-500">(removed)</small>' : '' ?></td>
        <td><?= htmlspecialchars($k['office_name'] ?? 'Any office') ?></td>
        <td><?= $k['last_used_at'] ? htmlspecialchars($k['last_used_at'] . ' · ' . $k['last_ip']) : 'never' ?></td>
        <td><?php if (!$k['revoked_at']): ?>
          <form method="POST" onsubmit="return confirm('Remove this kiosk? It can no longer clock anyone in.');">
            <button type="submit" name="revoke_kiosk" value="<?= htmlspecialchars($k['device_id']) ?>" class="text-red-600">Remove</button>
          </form>
        <?php endif; ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>
  <form method="POST" class="flex flex-wrap gap-2 items-center">
    <label for="office_ips" class="text-sm">Office network (optional): IP addresses or ranges, comma separated</label>
    <input type="text" id="office_ips" name="office_ips" value="<?= htmlspecialchars(kiosk_office_ips()) ?>" placeholder="e.g. 203.0.113.10, 192.168.1.0/24" class="border rounded px-2 py-1 flex-1">
    <button type="submit" name="save_office_ips" value="1" class="border border-gray-800 px-3 py-1 rounded">Save</button>
  </form>
  <p class="text-xs text-gray-500 mt-1">Your address now: <?= htmlspecialchars(kiosk_client_ip()) ?>. Leave empty to allow any network.</p>
</div>

            <!-- Map Preview (Placeholder) -->
<div class="bg-gray-50 border border-gray-200 rounded-xl p-5">
  <div class="flex items-center gap-2 mb-3">
    <i data-lucide="map" class="w-5 h-5 text-gray-600"></i>
    <h4 class="font-semibold text-gray-800">Map Preview</h4>
  </div>
  <div id="mapPreview" class="h-48 rounded-lg border border-gray-300"></div>
  <p class="text-xs text-gray-500 mt-2 text-center">
    Coordinates: <span id="previewCoords">14.659371, 121.03218</span>
  </p>
</div>

          </div>
        </div>
      </main>
    </div>
  </div>
   </main>
   <!-- Delete Confirmation Modal -->
<div id="deleteModal" 
     class="ui-modal fixed inset-0 flex items-center justify-center bg-black/50 hidden z-50 transition-opacity duration-300" data-ui-modal="" role="dialog" aria-modal="true" aria-labelledby="setOfficeLocation-deleteModal-title">
  <div id="deleteModalContent" 
       class="ui-modal-panel bg-white rounded-lg shadow-lg w-96 p-6 transform scale-95 opacity-0 transition-all duration-300">
    <h2 class="ui-modal-title text-lg font-bold mb-4 text-gray-800" id="setOfficeLocation-deleteModal-title">Are you sure?</h2>
    <p id="deleteMessage" class="mb-6 text-gray-600">
      The selected record will be permanently deleted. Are you sure you want to continue?
    </p>

    <div class="ui-modal-footer flex justify-end space-x-3">
      <button onclick="closeDeleteModal()" 
              class="ui-button ui-button-secondary px-4 py-2 rounded bg-gray-300 hover:bg-gray-400 text-gray-700" data-ui-modal-close="" aria-label="No, Cancel" type="button">
        No, Cancel
      </button>
      <a id="confirmDeleteBtn" href="#" data-hr-post 
         class="ui-button ui-button-danger px-4 py-2 rounded bg-red-600 hover:bg-red-700 text-white">
        Yes, Delete
      </a>
    </div>
  </div>
</div>

<script>
  function openDeleteModal(id, name) {
    const modal = document.getElementById('deleteModal');
    const modalContent = document.getElementById('deleteModalContent');
    const message = document.getElementById('deleteMessage');
    const confirmBtn = document.getElementById('confirmDeleteBtn');

    // Update message and link
    message.textContent = `Are you sure you want to delete "${name}"? This action cannot be undone.`;
    confirmBtn.href = `?delete=${id}`;

    // Show modal with animation
    modal.classList.remove('hidden');
    requestAnimationFrame(() => {
      modal.style.opacity = '1';
      modalContent.style.opacity = '1';
      modalContent.style.transform = 'scale(1) translateY(0)';
    });
  }

  function closeDeleteModal() {
    const modal = document.getElementById('deleteModal');
    const modalContent = document.getElementById('deleteModalContent');

    modal.style.opacity = '0';
    modalContent.style.opacity = '0';
    modalContent.style.transform = 'scale(0.95) translateY(10px)';
    modal.classList.add('hidden');
  }
</script>
<!-- Edit Modal -->
<div id="editModal"
     class="ui-modal fixed inset-0 flex items-center justify-center bg-black/50 hidden z-50" data-ui-modal="" role="dialog" aria-modal="true" aria-labelledby="setOfficeLocation-editModal-title">
  <div class="ui-modal-panel bg-white rounded-xl shadow-lg w-full max-w-lg p-6 transform transition-all">

    <h2 class="ui-modal-title text-lg font-bold mb-4 text-gray-800 flex items-center gap-2" id="setOfficeLocation-editModal-title">
      <i data-lucide="pencil"></i> Edit Office Location
    </h2>

    <form method="POST" class="space-y-4">
      <input type="hidden" name="id" id="edit_id">

      <div>
        <label class="text-sm font-medium">Office Name</label>
        <input type="text" name="office_name" id="edit_office"
               class="w-full px-4 py-2 border rounded-lg" required>
      </div>

      <div class="grid grid-cols-2 gap-3">
        <div>
          <label class="text-sm font-medium">Latitude</label>
          <input type="text" name="latitude" id="edit_lat"
                 class="w-full px-4 py-2 border rounded-lg" required>
        </div>
        <div>
          <label class="text-sm font-medium">Longitude</label>
          <input type="text" name="longitude" id="edit_lng"
                 class="w-full px-4 py-2 border rounded-lg" required>
        </div>
      </div>

      <div>
        <label class="text-sm font-medium">Allowed Radius (meters)</label>
        <input type="number" name="allowed_radius" id="edit_radius"
               class="w-full px-4 py-2 border rounded-lg" required>
      </div>

      <div class="ui-modal-footer flex justify-end gap-3 pt-4">
        <button type="button" onclick="closeEditModal()"
                class="ui-button ui-button-secondary px-4 py-2 bg-gray-200 rounded-lg" data-ui-modal-close="" aria-label="Cancel">
          Cancel
        </button>
        <button type="submit" name="save"
                class="ui-button ui-button-primary px-4 py-2 bg-blue-600 text-white rounded-lg">
          Save Changes
        </button>
      </div>
    </form>
  </div>
</div>

<script>
function openEditModal(id, office, lat, lng, radius) {
  document.getElementById('edit_id').value = id;
  document.getElementById('edit_office').value = office;
  document.getElementById('edit_lat').value = lat;
  document.getElementById('edit_lng').value = lng;
  document.getElementById('edit_radius').value = radius;

  document.getElementById('editModal').classList.remove('hidden');
  lucide.createIcons();
}

function closeEditModal() {
  document.getElementById('editModal').classList.add('hidden');
}
</script>

  <script>
// Initialize Leaflet map with default coordinates (example: Makati Office)
const defaultLat = 14.659371;
const defaultLng = 121.03218;

const map = L.map('mapPreview').setView([defaultLat, defaultLng], 15);

// Add OpenStreetMap tiles
L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
  maxZoom: 19,
}).addTo(map);

// Add initial marker
let marker = L.marker([defaultLat, defaultLng]).addTo(map)
  .bindPopup("Office Location")
  .openPopup();

// Reference UI elements
const coordStatus = document.getElementById('coordStatus');
const accuracyStatus = document.getElementById('accuracyStatus');
const accuracyBar = document.getElementById('accuracyBar');
const lastUpdate = document.getElementById('lastUpdate');
const previewCoords = document.getElementById('previewCoords');
const locationBtn = document.getElementById('locationBtn');
const saveBtn = document.getElementById('saveBtn');
const latInput = document.getElementById('lat');
const lngInput = document.getElementById('lng');

// Radius slider and input
function updateRadiusValue(value) {
  document.getElementById('radiusValue').value = value;
}
function updateRadiusSlider(value) {
  if (value >= 50 && value <= 500) {
    document.getElementById('radiusSlider').value = value;
  }
}

// Update location UI & map marker
function updateLocationStatus(lat, lng, accuracy = null) {
  coordStatus.textContent = `${lat.toFixed(6)}, ${lng.toFixed(6)}`;
  coordStatus.className = 'text-sm font-medium text-green-600';

  previewCoords.textContent = `${lat.toFixed(6)}, ${lng.toFixed(6)}`;

  // Move marker & map view
  marker.setLatLng([lat, lng])
        .bindPopup("Office Location")
        .openPopup();
  map.setView([lat, lng], 17);

  // Accuracy bar
  if (accuracy) {
    const accuracyPercent = Math.min(100, Math.max(0, 100 - (accuracy / 50 * 100)));
    accuracyStatus.textContent = `±${Math.round(accuracy)} meters`;
    accuracyBar.style.width = `${accuracyPercent}%`;
    accuracyBar.className = `h-full ${accuracy < 20 ? 'bg-green-500' : accuracy < 50 ? 'bg-yellow-500' : 'bg-red-500'} transition-all`;
  }

  // Timestamp
  const now = new Date();
  lastUpdate.textContent = `Last updated: ${now.toLocaleTimeString([], {hour: '2-digit', minute:'2-digit'})}`;

  // Enable save button
  saveBtn.disabled = false;
}

// Get user location
function getLocation() {
  if (!navigator.geolocation) {
    showAlert("Geolocation not supported by your browser", "error");
    return;
  }

  // Button loading state
  locationBtn.innerHTML = `
    <div class="flex items-center gap-2">
      <div class="w-5 h-5 border-2 border-white border-t-transparent rounded-full animate-spin"></div>
      <span>Getting Location...</span>
    </div>`;
  locationBtn.disabled = true;

  const onSuccess = position => {
      const lat = position.coords.latitude;
      const lng = position.coords.longitude;

      // Update inputs
      latInput.value = lat;
      lngInput.value = lng;

      // Update UI & map
      updateLocationStatus(lat, lng, position.coords.accuracy);

      // Success button state
      locationBtn.innerHTML = `
        <i data-lucide="check-circle" class="w-5 h-5"></i>
        <span>Location Captured</span>`;
      locationBtn.className = "flex items-center justify-center gap-2 px-6 py-3 bg-green-600 text-white rounded-lg transition-colors";

      setTimeout(() => {
        locationBtn.innerHTML = `
          <i data-lucide="map-pin" class="w-5 h-5"></i>
          <span>Get Current Location</span>`;
        locationBtn.className = "flex items-center justify-center gap-2 px-6 py-3 bg-blue-600 text-white rounded-lg hover:bg-blue-700 transition-colors focus:ring-2 focus:ring-blue-500 focus:ring-offset-2";
        locationBtn.disabled = false;
      }, 3000);

      showAlert("Location successfully captured!", "success");
  };

  const onFinalError = error => {
      locationBtn.innerHTML = `
        <i data-lucide="map-pin" class="w-5 h-5"></i>
        <span>Get Current Location</span>`;
      locationBtn.disabled = false;
      lucide.createIcons();

      let msg = "Please allow location access to continue.";
      switch(error.code) {
        case error.PERMISSION_DENIED:
          msg = "Location access denied. Enable location in your browser.";
          break;
        case error.POSITION_UNAVAILABLE:
          msg = "Location unavailable. Turn on Wi-Fi and Location Services, or click the map to place the office pin.";
          break;
        case error.TIMEOUT:
          msg = "Location request timed out. Try again, or click the map to place the office pin.";
          break;
      }
      showAlert(msg, "error");
  };

  // Desktop browsers (Chrome on macOS especially) often fail the high-accuracy
  // request. Retry once in normal mode and accept a position up to 5 minutes old.
  navigator.geolocation.getCurrentPosition(
    onSuccess,
    error => {
      if (error.code === error.PERMISSION_DENIED) {
        onFinalError(error);
        return;
      }
      navigator.geolocation.getCurrentPosition(
        onSuccess,
        onFinalError,
        { enableHighAccuracy: false, timeout: 20000, maximumAge: 300000 }
      );
    },
    { enableHighAccuracy: true, timeout: 10000, maximumAge: 0 }
  );
}

// Backup: click the map to place the office pin by hand
map.on('click', e => {
  const lat = Number(e.latlng.lat.toFixed(8));
  const lng = Number(e.latlng.lng.toFixed(8));
  latInput.value = lat;
  lngInput.value = lng;
  updateLocationStatus(lat, lng);
  accuracyStatus.textContent = 'Placed on map';
  accuracyBar.style.width = '0%';
});

// Alert notifications
function showAlert(message, type) {
  const existingAlert = document.querySelector('.custom-alert');
  if (existingAlert) existingAlert.remove();

  const alert = document.createElement('div');
  alert.className = `custom-alert fixed top-4 right-4 z-50 px-6 py-4 rounded-lg shadow-lg flex items-center gap-3 animate-slide-in ${
    type === 'error' ? 'bg-red-50 border-l-4 border-red-500' : 'bg-green-50 border-l-4 border-green-500'
  }`;
  alert.innerHTML = `
    <i data-lucide="${type === 'error' ? 'alert-circle' : 'check-circle'}" class="w-5 h-5 ${
    type === 'error' ? 'text-red-600' : 'text-green-600'
  }"></i>
    <div>
      <p class="font-medium ${type === 'error' ? 'text-red-800' : 'text-green-800'}">${
    type === 'error' ? 'Error' : 'Success'
  }</p>
      <p class="text-sm ${type === 'error' ? 'text-red-700' : 'text-green-700'}">${message}</p>
    </div>
    <button onclick="this.parentElement.remove()" class="ml-4 ${
      type === 'error' ? 'text-red-500 hover:text-red-700' : 'text-green-500 hover:text-green-700'
    }">
      <i data-lucide="x" class="w-4 h-4"></i>
    </button>`;
  document.body.appendChild(alert);
  lucide.createIcons();
  setTimeout(() => alert.remove(), 5000);
}

// Form validation
document.querySelector('form').addEventListener('submit', function(e) {
  if (!latInput.value || !lngInput.value) {
    e.preventDefault();
    showAlert("Please get your location before saving", "error");
  }
});

// Initialize icons
document.addEventListener('DOMContentLoaded', function() {
  lucide.createIcons();
});

  </script>
</body>
</html>

