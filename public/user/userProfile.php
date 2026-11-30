<?php
require_once __DIR__ . '/../../app/Support/navigation.php';

require_once __DIR__ . '/../../bootstrap/app.php';

error_reporting(E_ALL);
require_once __DIR__ . '/../../config/heartbeat.php';

// Update heartbeat for Time & Attendance module
updateModuleHeartbeat('User Management');

?>

<?php
// ================== DB Connections ==================
include __DIR__ . '/../../config/database/employee.php';
$empConn = $conn;
include __DIR__ . '/../../config/database/main.php';
$shiftConn = $conn;

// Deleting or editing user accounts needs the RBAC permission user.manage (all scope).
// Others who may open this page (department managers) can only view it.
$canManageUsers = !empty($_SESSION['rbac_loaded']) ? hr_scope('user.manage') === 'all' : (($_SESSION['roles'] ?? '') === 'Admin');
if (!$canManageUsers && (($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete'])) || ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_user'])))) {
    http_response_code(403);
    exit('You do not have permission to change user accounts.');
}

// ================== Handle Delete ==================
// A POST with the form token (app/Support/csrf_guard.php): a link can no longer delete.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete'])) {
    $deleteId = $_POST['delete'];

    // 1. Unlink employee
    $stmt = $empConn->prepare("UPDATE employees SET user_id = NULL WHERE user_id = ?");
    $stmt->bind_param("s", $deleteId);
    $stmt->execute();
    $stmt->close();

    // 2. Delete user roles
    $stmt = $shiftConn->prepare("DELETE FROM user_roles WHERE user_id = ?");
    $stmt->bind_param("s", $deleteId);
    $stmt->execute();
    $stmt->close();

    // 3. Delete user profile
    $stmt = $shiftConn->prepare("DELETE FROM user_profiles WHERE user_id = ?");
    $stmt->bind_param("s", $deleteId);
    $stmt->execute();
    $stmt->close();

    // 4. Delete user
    $stmt = $shiftConn->prepare("DELETE FROM users WHERE user_id = ?");
    $stmt->bind_param("s", $deleteId);
    $stmt->execute();
    $stmt->close();

    header("Location: " . $_SERVER['PHP_SELF']);
    exit;
}

// ================== Handle Update ==================
$imageUploadError = "";

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_user'])) {
    $user_id    = $_POST['user_id'];
    $first_name = $_POST['first_name'];
    $last_name  = $_POST['last_name'];
    $phone      = $_POST['phone'];
    $address    = $_POST['address'];
    $timezone   = $_POST['timezone'];
    $locale     = $_POST['locale'];

    // Face reference photo for the clock-in kiosk: stored privately in the Python face service's folder
    // (storage/private/hr/faces, app/Support/hr3_files.php); the old photo is removed.
    if (isset($_FILES['reference_image']) && $_FILES['reference_image']['error'] !== UPLOAD_ERR_NO_FILE) {
        require_once __DIR__ . '/../../app/Support/hr3_files.php';
        try {
            $reference_image = hr3_store_face($_FILES['reference_image']);
            $old = $shiftConn->prepare("SELECT reference_image FROM users WHERE user_id = ?");
            $old->bind_param("s", $user_id);
            $old->execute();
            $previous = $old->get_result()->fetch_assoc()['reference_image'] ?? null;
            $old->close();
            $stmt = $shiftConn->prepare("UPDATE users SET reference_image=? WHERE user_id=?");
            $stmt->bind_param("ss", $reference_image, $user_id);
            $stmt->execute();
            $stmt->close();
            hr3_delete_stored($previous, 'faces');
        } catch (Throwable $error) {
            $imageUploadError = $error->getMessage();
        }
    }

    // Update user profile details
    $stmt = $shiftConn->prepare("
        UPDATE user_profiles
        SET first_name=?, last_name=?, phone=?, address=?, timezone=?, locale=?
        WHERE user_id=?
    ");
    $stmt->bind_param("sssssss", $first_name, $last_name, $phone, $address, $timezone, $locale, $user_id);
    $stmt->execute();
    $stmt->close();

    // Redirect back to the same page
    header("Location: " . $_SERVER['PHP_SELF']);
    exit;
}

// ================== Fetch Records ==================
$res = $shiftConn->query("
    SELECT u.user_id, u.reference_image, u.username, u.email, u.is_verified,
           p.first_name, p.last_name, p.phone, p.address, p.timezone, p.locale
    FROM users u
    LEFT JOIN user_profiles p ON u.user_id = p.user_id
");
?>

<?php if (session_status() === PHP_SESSION_NONE) { session_start(); } ?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>User Management | Profile</title>
  <script src="https://unpkg.com/lucide@latest"></script>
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

  <!-- FLEX LAYOUT: Sidebar + Main -->
  <div class="flex h-full">

    <!-- Sidebar -->
    <?php include __DIR__ . '/../../resources/views/layouts/sidebar.php'; ?>

    <!-- Main Content -->
    <div class="flex-1 flex flex-col overflow-y-auto">

      <!-- Main Top Header (inside content) -->
      <main class="p-6 space-y-4">
        <!-- Header -->
        <div class="flex items-center justify-between border-b">
          <!-- Left: Title -->
          <h2 class="text-xl font-semibold text-gray-800 mt-4" id="main-content-title">User Management | Profile</h2>

          <!-- Profile -->
          <?php include __DIR__ . '/../../resources/views/layouts/header.php'; ?>
        </div>
        <!-- Second Header: Submodules -->
        <?php include __DIR__ . '/userNavbar.php'; ?>
      </main>

      <?php
      // ================== DASHBOARD METRICS ==================

      // 1. Total Employees
      $totalEmployeesRes = $empConn->query("SELECT COUNT(*) AS total FROM employees");
      $totalEmployees = $totalEmployeesRes->fetch_assoc()['total'] ?? 0;

      // 2. Total Users
      $totalUsersRes = $shiftConn->query("SELECT COUNT(*) AS total FROM users");
      $totalUsers = $totalUsersRes->fetch_assoc()['total'] ?? 0;

      // 3. Recently Added Users (last 30 days)
      $recentUsersRes = $shiftConn->query("
          SELECT COUNT(*) AS total
          FROM users
          WHERE created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
      ");
      $recentUsers = $recentUsersRes->fetch_assoc()['total'] ?? 0;

      // 4. Total Active Users (last login in past 30 days)
      $activeUsersRes = $shiftConn->query("
          SELECT COUNT(*) AS total
          FROM users
          WHERE last_login >= DATE_SUB(NOW(), INTERVAL 30 DAY)
      ");
      $activeUsers = $activeUsersRes->fetch_assoc()['total'] ?? 0;

      // 5. Email Verified Users
      $verifiedUsersRes = $shiftConn->query("
          SELECT COUNT(*) AS total
          FROM users
          WHERE is_verified = 1
      ");
      $verifiedUsers = $verifiedUsersRes->fetch_assoc()['total'] ?? 0;

      // 6. Pending Email Verification Users
      $pendingVerificationRes = $shiftConn->query("
          SELECT COUNT(*) AS total
          FROM users
          WHERE is_verified = 0
          AND verification_token IS NOT NULL
          AND verification_expires > NOW()
      ");
      $pendingVerification = $pendingVerificationRes->fetch_assoc()['total'] ?? 0;

      $inactiveUsers = $totalUsers - $activeUsers;
      $unverifiedUsers = $totalUsers - $verifiedUsers;
      ?>

     <div class="page-panel bg-white shadow-md rounded-2xl p-6 w-full mx-auto">

      <!-- Dashboard Cards -->
      <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">

          <!-- Total Employees -->
          <div class="stat-card bg-white rounded-xl p-6 flex items-center justify-between">
              <div>
                  <h3 class="text-gray-500 text-sm font-medium">Total Employees</h3>
                  <p class="text-2xl font-bold text-gray-800"><?= $totalEmployees ?></p>
              </div>
              <i data-lucide="users" class="w-10 h-10 text-blue-500"></i>
          </div>

          <!-- Total Users -->
          <div class="stat-card bg-white rounded-xl p-6 flex items-center justify-between">
              <div>
                  <h3 class="text-gray-500 text-sm font-medium">Total Users</h3>
                  <p class="text-2xl font-bold text-gray-800"><?= $totalUsers ?></p>
              </div>
              <i data-lucide="user" class="w-10 h-10 text-purple-500"></i>
          </div>

          <!-- Email Verified Users -->
          <div class="stat-card bg-white rounded-xl p-6 flex items-center justify-between">
              <div>
                  <h3 class="text-gray-500 text-sm font-medium">Email Verified</h3>
                  <p class="text-2xl font-bold text-gray-800"><?= $verifiedUsers ?></p>
                  <p class="text-sm text-gray-500"><?= round(($verifiedUsers/$totalUsers)*100, 1) ?>% verified</p>
              </div>
              <i data-lucide="mail-check" class="w-10 h-10 text-green-500"></i>
          </div>

          <!-- Pending Verification -->
          <div class="stat-card bg-white rounded-xl p-6 flex items-center justify-between">
              <div>
                  <h3 class="text-gray-500 text-sm font-medium">Pending Verification</h3>
                  <p class="text-2xl font-bold text-gray-800"><?= $pendingVerification ?></p>
              </div>
              <i data-lucide="mail-warning" class="w-10 h-10 text-yellow-500"></i>
          </div>

          <!-- Active Users -->
          <div class="stat-card bg-white rounded-xl p-6 flex items-center justify-between">
              <div>
                  <h3 class="text-gray-500 text-sm font-medium">Active Users (30d)</h3>
                  <p class="text-2xl font-bold text-gray-800"><?= $activeUsers ?></p>
              </div>
              <i data-lucide="activity" class="w-10 h-10 text-green-500"></i>
          </div>

          <!-- Recently Added Users -->
          <div class="stat-card bg-white rounded-xl p-6 flex items-center justify-between">
              <div>
                  <h3 class="text-gray-500 text-sm font-medium">Recently Added (30d)</h3>
                  <p class="text-2xl font-bold text-gray-800"><?= $recentUsers ?></p>
              </div>
              <i data-lucide="clock" class="w-10 h-10 text-yellow-500"></i>
          </div>

          <!-- Active vs Inactive Users Card -->
          <div class="stat-card bg-white rounded-xl p-6 flex items-center justify-between relative">
              <div>
                  <h3 class="text-gray-500 text-sm font-medium">Active vs Inactive (30d)</h3>
                  <p class="text-2xl font-bold text-gray-800"><?= $activeUsers ?> / <?= $inactiveUsers ?></p>
              </div>
              <canvas id="userStatusChart" width="50" height="50"></canvas>
              <div id="chartjs-tooltip"></div>
          </div>

          <!-- Email Verification Status Card -->
          <div class="stat-card bg-white rounded-xl p-6 flex items-center justify-between relative">
              <div>
                  <h3 class="text-gray-500 text-sm font-medium">Email Verification Status</h3>
                  <p class="text-2xl font-bold text-gray-800"><?= $verifiedUsers ?> / <?= $unverifiedUsers ?></p>
              </div>
              <canvas id="emailVerificationChart" width="50" height="50"></canvas>
              <div id="chartjs-tooltip2"></div>
          </div>

      </div>

      <h2 class="text-2xl font-bold mb-6 mt-6">Employee Account</h2>

      <?php if ($canManageUsers): ?>
      <a href="createUser.php" class="button-primary inline-flex items-center justify-center px-4 py-2 text-white font-medium rounded-lg mb-6">Create Account</a>
      <?php endif; ?>

      <!-- jQuery (required) -->
      <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>

      <!-- DataTables CSS -->
      <link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/jquery.dataTables.min.css">

      <!-- DataTables JS -->
      <script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>

      <h2 class="text-2xl font-bold mb-4">User Profiles</h2>

      <!-- Responsive Table Wrapper -->
<div class="overflow-x-auto">
    <table id="usersTable" class="ui-table min-w-full border border-gray-300 rounded-lg overflow-hidden">
              <thead class="bg-gray-200">
                  <tr>
                      <th class="p-2 text-left">User ID</th>
                      <th class="p-2 text-left">Username</th>
                      <th class="p-2 text-left">Email</th>
                      <th class="p-2 text-left">Email Status</th>
                      <th class="p-2 text-left">First Name</th>
                      <th class="p-2 text-left">Last Name</th>
                      <th class="p-2 text-left">Profile Image</th>
                      <th class="p-2 text-left">Phone</th>
                      <th class="p-2 text-left">Address</th>
                      <th class="p-2 text-left">Timezone</th>
                      <th class="p-2 text-left">Locale</th>
                      <th class="p-2 text-center">Actions</th>
                  </tr>
              </thead>
              <tbody>
                  <?php while ($row = $res->fetch_assoc()): ?>
                  <tr class="border-t hover:bg-gray-50">
                      <td class="p-2 whitespace-nowrap"><?= htmlspecialchars($row['user_id']) ?></td>
                      <td class="p-2 whitespace-nowrap"><?= htmlspecialchars($row['username']) ?></td>
                      <td class="p-2 whitespace-nowrap"><?= htmlspecialchars($row['email']) ?></td>
                      <td class="p-2 whitespace-nowrap">
                          <?php if ($row['is_verified'] == 1): ?>
                              <span class="px-2 py-1 bg-green-100 text-green-800 rounded-full text-xs font-medium">
                                  <i data-lucide="mail-check" class="inline w-4 h-4"></i> Verified
                              </span>
                          <?php else: ?>
                              <span class="px-2 py-1 bg-yellow-100 text-yellow-800 rounded-full text-xs font-medium">
                                  <i data-lucide="mail-warning" class="inline w-4 h-4"></i> Pending
                              </span>
                          <?php endif; ?>
                      </td>
                      <td class="p-2 whitespace-nowrap"><?= htmlspecialchars($row['first_name']) ?></td>
                      <td class="p-2 whitespace-nowrap"><?= htmlspecialchars($row['last_name']) ?></td>
                      <td class="p-2">
                          <?php if (!empty($row['reference_image'])): ?>
                          <img src="<?= htmlspecialchars(hr3_url('/include/hr3File.php?kind=face&id=' . rawurlencode((string) $row['user_id']))) ?>" loading="lazy"
                               alt="Profile Image"
                               class="w-12 h-12 rounded-full object-cover cursor-pointer preview-img"
                               data-src="<?= htmlspecialchars(hr3_url('/include/hr3File.php?kind=face&id=' . rawurlencode((string) $row['user_id']))) ?>" />
                          <?php else: ?>
                          <span class="text-gray-400">No image</span>
                          <?php endif; ?>
                      </td>
                      <td class="p-2 whitespace-nowrap"><?= !empty($row['phone']) ? htmlspecialchars($row['phone']) : '-' ?></td>
                      <td class="p-2 whitespace-nowrap"><?= !empty($row['address']) ? htmlspecialchars($row['address']) : '-' ?></td>
                      <td class="p-2 whitespace-nowrap"><?= htmlspecialchars($row['timezone']) ?></td>
                      <td class="p-2 whitespace-nowrap"><?= htmlspecialchars($row['locale']) ?></td>
                      <td class="p-2"><div class="ui-actions justify-center">
                          <?php if ($canManageUsers): ?>
                          <!-- Edit button -->
                          <button
                            onclick='openEditModal(<?= json_encode($row) ?>)'
                            class="ui-action ui-action-edit ui-action-icon p-2 bg-gray-800 hover:bg-gray-900 text-white rounded flex items-center justify-center w-full sm:w-auto"
                           data-ui-action="edit" aria-label="Edit user" title="Edit user" type="button">
                            <i data-lucide="pencil" aria-hidden="true"></i>
                          </button>

                          <!-- Delete button -->
                          <button
                            onclick="openDeleteModal('<?= $row['user_id'] ?>')"
                            class="ui-action ui-action-delete ui-action-icon"
                           data-ui-action="delete" aria-label="Delete user" title="Delete user" type="button">
                            <i data-lucide="trash-2" aria-hidden="true"></i>
                          </button>
                          <?php else: ?>
                          <span class="hr-muted">View only</span>
                          <?php endif; ?>
                      </div></td>
                  </tr>
                  <?php endwhile; ?>
              </tbody>
          </table>
      </div>
    </div>

<script>
$(document).ready(function() {
    $('#usersTable').DataTable({
        pageLength: 10,
        lengthChange: true,
        searching: true,
        ordering: true,
        info: true,
        scrollX: true, // Enable horizontal scrolling
        language: {
            search: "Search:",
            lengthMenu: "Show _MENU_ entries",
            info: "Showing _START_ to _END_ of _TOTAL_ entries",
            paginate: {
                first: "First",
                last: "Last",
                next: "Next",
                previous: "Previous"
            }
        },
        columnDefs: [
            { orderable: false, targets: -1 }
        ]
    });
});
</script>

   <!-- Image Preview Modal -->
   <div id="imagePreviewModal" class="ui-modal hidden fixed inset-0 bg-black/70 flex items-end md:items-center justify-center opacity-0 pointer-events-none transition-opacity duration-300 z-50" data-ui-modal aria-label="Image preview" role="dialog" aria-modal="true" tabindex="-1">
       <div id="modalContent" class="ui-modal-panel ui-modal-panel-image relative transform translate-y-10 md:translate-y-0 md:scale-90 opacity-0 transition-all duration-300">
           <button id="closeImagePreview" class="ui-button ui-button-secondary absolute top-2 right-2 text-red-600 text-2xl" data-ui-modal-close type="button" aria-label="Close dialog" title="Close dialog"><i data-lucide="x" aria-hidden="true"></i></button>
           <img id="imagePreview" class="max-w-[90vw] max-h-[90vh] rounded shadow-lg mx-auto" alt="Preview">
       </div>
   </div>

   <script>
   const modal = document.getElementById('imagePreviewModal');
   const modalContent = document.getElementById('modalContent');
   const preview = document.getElementById('imagePreview');

   function closeModal() {
       modal.classList.add('opacity-0');
       if (window.innerWidth >= 768) {
           modalContent.classList.add('scale-90', 'opacity-0');
       } else {
           modalContent.classList.add('translate-y-10', 'opacity-0');
       }
       modal.classList.add('hidden', 'pointer-events-none');
   }

   document.querySelectorAll('.preview-img').forEach(img => {
       img.addEventListener('click', function() {
           const src = this.getAttribute('data-src');
           preview.src = src;

           modal.classList.remove('hidden', 'pointer-events-none');
           setTimeout(() => {
               modal.classList.remove('opacity-0');
               if (window.innerWidth >= 768) {
                   modalContent.classList.remove('scale-90', 'opacity-0');
               } else {
                   modalContent.classList.remove('translate-y-10', 'opacity-0');
               }
           }, 10);
       });
   });

   document.getElementById('closeImagePreview').addEventListener('click', closeModal);
   modal.addEventListener('click', (e) => {
       if (!modalContent.contains(e.target)) {
           closeModal();
       }
   });
   document.addEventListener('keydown', (e) => {
       if (e.key === 'Escape' && !modal.classList.contains('hidden')) {
           closeModal();
       }
   });
   </script>

</div>

  <!-- Edit Modal -->
  <div id="editModal" class="ui-modal fixed inset-0 flex items-center justify-center bg-black/50 hidden z-50 opacity-0 transition-opacity duration-300" data-ui-modal aria-labelledby="editModalTitle" role="dialog" aria-modal="true" tabindex="-1">
    <div class="ui-modal-panel bg-white rounded-lg shadow-lg w-96 p-6 transform scale-90 transition-transform duration-300">
      <form method="POST" enctype="multipart/form-data" class="space-y-3">
        <h2 class="ui-modal-header text-lg font-bold mb-4" id="editModalTitle">Edit User Profile</h2>

        <input type="hidden" name="user_id" id="edit_user_id">

        <div>
          <label for="edit_first_name" class="block">First Name</label>
          <input type="text" name="first_name" id="edit_first_name" class="w-full border p-2 rounded">
        </div>

        <div>
          <label for="edit_last_name" class="block">Last Name</label>
          <input type="text" name="last_name" id="edit_last_name" class="w-full border p-2 rounded">
        </div>

        <div>
          <label class="block mb-1">Profile Image</label>
          <img id="edit_reference_image_preview" src="<?= hr3_url() ?>/picture/placeholder.jpg" class="w-24 h-24 rounded-full mb-2 object-cover" alt="Profile Image Preview">
          <input type="file" name="reference_image" id="edit_reference_image" accept="image/jpeg,image/png,image/webp" class="w-full border p-2 rounded">
        </div>

        <div>
          <label for="edit_phone" class="block">Phone</label>
          <input type="tel" name="phone" id="edit_phone" class="w-full border p-2 rounded" maxlength="11" placeholder="09XXXXXXXXX">
        </div>

        <script>
          document.getElementById("edit_phone").addEventListener("input", function() {
            this.value = this.value.replace(/\D/g, "").slice(0, 11);
          });
        </script>

        <div>
          <label for="edit_address" class="block">Address</label>
          <textarea name="address" id="edit_address" class="w-full border p-2 rounded"></textarea>
        </div>

        <div>
          <label for="edit_timezone" class="block">Timezone</label>
          <input type="text" name="timezone" id="edit_timezone" class="w-full border p-2 rounded">
        </div>

        <div>
          <label for="edit_locale" class="block">Locale</label>
          <input type="text" name="locale" id="edit_locale" class="w-full border p-2 rounded">
        </div>

        <div class="ui-modal-footer flex justify-end space-x-2 pt-3">
          <button type="button" onclick="closeEditModal()" class="ui-button ui-button-secondary px-3 py-1 rounded bg-gray-300 hover:bg-gray-400" data-ui-modal-close>Cancel</button>
          <button type="submit" name="update_user" class="ui-button ui-button-primary px-3 py-1 rounded bg-green-500 text-white hover:bg-green-600">Save</button>
        </div>
      </form>
    </div>
  </div>

  <!-- Delete Modal -->
  <div id="deleteModal" class="ui-modal fixed inset-0 flex items-center justify-center bg-black/50 hidden z-50 transition-opacity duration-300 opacity-0" data-ui-modal aria-labelledby="deleteModalTitle" role="dialog" aria-modal="true" tabindex="-1">
    <div class="ui-modal-panel bg-white rounded-lg shadow-lg w-96 p-6 transform scale-90 transition-transform duration-300">
      <h2 class="ui-modal-header text-lg font-bold mb-4" id="deleteModalTitle">Delete user account?</h2>
      <p class="mb-6 text-gray-600">The selected record will be permanently deleted.</p>
      <div class="ui-modal-footer flex justify-end space-x-3">
        <button onclick="closeDeleteModal()" class="ui-button ui-button-secondary px-4 py-2 rounded bg-gray-300 hover:bg-gray-400" data-ui-modal-close type="button">Cancel</button>
        <a id="confirmDeleteBtn" href="#" data-hr-post class="ui-button ui-button-danger px-4 py-2 rounded bg-red-600 hover:bg-red-700 text-white">Delete</a>
      </div>
    </div>
  </div>

  <!-- Chart.js for dashboard charts -->
  <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
  <style>
    #chartjs-tooltip, #chartjs-tooltip2 {
      opacity: 0;
      position: absolute;
      background: white;
      border: 1px solid #ddd;
      padding: 8px 12px;
      border-radius: 6px;
      font-size: 14px;
      font-weight: 500;
      color: #333;
      pointer-events: none;
      box-shadow: 0 2px 6px rgba(0,0,0,0.15);
      white-space: nowrap;
      z-index: 9999;
      transition: opacity 0.2s ease;
    }
  </style>

  <script>
  // Edit Modal Functions
  function openEditModal(data) {
      const modal = document.getElementById("editModal");

      document.getElementById("edit_user_id").value = data.user_id ?? "";
      document.getElementById("edit_first_name").value = data.first_name ?? "";
      document.getElementById("edit_last_name").value = data.last_name ?? "";
      document.getElementById("edit_phone").value = data.phone ?? "";
      document.getElementById("edit_address").value = data.address ?? "";
      document.getElementById("edit_timezone").value = data.timezone ?? "";
      document.getElementById("edit_locale").value = data.locale ?? "";

      const preview = document.getElementById("edit_reference_image_preview");
      if (data.reference_image) {
          preview.src = "<?= hr3_url('/include/hr3File.php?kind=face&id=') ?>" + encodeURIComponent(data.user_id || "");
      } else {
          preview.src = "<?= hr3_url() ?>/picture/placeholder.jpg";
      }

      const fileInput = document.getElementById("edit_reference_image");
      fileInput.addEventListener("change", function(event) {
          const file = event.target.files[0];
          if (file) {
              const reader = new FileReader();
              reader.onload = function(e) {
                  preview.src = e.target.result;
              };
              reader.readAsDataURL(file);
          }
      });

      modal.classList.remove("hidden");
      setTimeout(() => {
          modal.classList.remove("opacity-0");
          modal.firstElementChild.classList.remove("scale-90");
      }, 10);
  }

  function closeEditModal() {
      const modal = document.getElementById("editModal");
      modal.classList.add("opacity-0");
      modal.firstElementChild.classList.add("scale-90");
      modal.classList.add("hidden");
  }

  // Delete Modal Functions
  function openDeleteModal(userId) {
      const modal = document.getElementById("deleteModal");
      const confirmBtn = document.getElementById("confirmDeleteBtn");
      confirmBtn.href = "?delete=" + userId;
      modal.classList.remove("hidden");
      setTimeout(() => {
          modal.classList.remove("opacity-0");
          modal.firstElementChild.classList.remove("scale-90");
      }, 10);
  }

  function closeDeleteModal() {
      const modal = document.getElementById("deleteModal");
      modal.classList.add("opacity-0");
      modal.firstElementChild.classList.add("scale-90");
      modal.classList.add("hidden");
  }

  // Event Listeners for modals
  document.getElementById("editModal").addEventListener("click", function(e) {
      if (e.target === this) closeEditModal();
  });

  document.getElementById("deleteModal").addEventListener("click", function(e) {
      if (e.target === this) closeDeleteModal();
  });

  // Dashboard Charts
  document.addEventListener('DOMContentLoaded', function() {
      // User Status Chart (Active vs Inactive)
      const ctx1 = document.getElementById('userStatusChart').getContext('2d');
      const tooltipEl1 = document.getElementById('chartjs-tooltip');

      new Chart(ctx1, {
          type: 'doughnut',
          data: {
              labels: ['Active', 'Inactive'],
              datasets: [{
                  data: [<?= $activeUsers ?>, <?= $inactiveUsers ?>],
                  backgroundColor: [
                      'rgba(75, 192, 192, 0.7)',
                      'rgba(255, 99, 132, 0.7)'
                  ],
                  borderColor: [
                      'rgba(75, 192, 192, 1)',
                      'rgba(255, 99, 132, 1)'
                  ],
                  borderWidth: 1
              }]
          },
          options: {
              responsive: false,
              plugins: {
                  legend: { display: false },
                  tooltip: {
                      enabled: false,
                      external: function(context) {
                          const tooltip = context.tooltip;
                          if (tooltip.opacity === 0) {
                              tooltipEl1.style.opacity = 0;
                              return;
                          }
                          if (tooltip.dataPoints) {
                              const dp = tooltip.dataPoints[0];
                              const label = dp.label;
                              const value = dp.raw;
                              const total = dp.dataset.data.reduce((a, b) => a + b, 0);
                              const percentage = ((value / total) * 100).toFixed(1);
                              tooltipEl1.innerHTML = `<div style="color:${dp.dataset.backgroundColor[dp.dataIndex].replace('0.7','1')};">${label}: <strong>${value}</strong> (${percentage}%)</div>`;
                          }
                          const chartRect = context.chart.canvas.getBoundingClientRect();
                          tooltipEl1.style.opacity = 1;
                          tooltipEl1.style.left = (tooltip.caretX - 1) + 'px';
                          tooltipEl1.style.top = (tooltip.caretY - 5) + 'px';
                      }
                  }
              },
              cutout: '70%'
          }
      });

      // Email Verification Chart
      const ctx2 = document.getElementById('emailVerificationChart').getContext('2d');
      const tooltipEl2 = document.getElementById('chartjs-tooltip2');

      new Chart(ctx2, {
          type: 'doughnut',
          data: {
              labels: ['Verified', 'Unverified'],
              datasets: [{
                  data: [<?= $verifiedUsers ?>, <?= $unverifiedUsers ?>],
                  backgroundColor: [
                      'rgba(75, 192, 192, 0.7)',
                      'rgba(255, 205, 86, 0.7)'
                  ],
                  borderColor: [
                      'rgba(75, 192, 192, 1)',
                      'rgba(255, 205, 86, 1)'
                  ],
                  borderWidth: 1
              }]
          },
          options: {
              responsive: false,
              plugins: {
                  legend: { display: false },
                  tooltip: {
                      enabled: false,
                      external: function(context) {
                          const tooltip = context.tooltip;
                          if (tooltip.opacity === 0) {
                              tooltipEl2.style.opacity = 0;
                              return;
                          }
                          if (tooltip.dataPoints) {
                              const dp = tooltip.dataPoints[0];
                              const label = dp.label;
                              const value = dp.raw;
                              const total = dp.dataset.data.reduce((a, b) => a + b, 0);
                              const percentage = ((value / total) * 100).toFixed(1);
                              tooltipEl2.innerHTML = `<div style="color:${dp.dataset.backgroundColor[dp.dataIndex].replace('0.7','1')};">${label}: <strong>${value}</strong> (${percentage}%)</div>`;
                          }
                          const chartRect = context.chart.canvas.getBoundingClientRect();
                          tooltipEl2.style.opacity = 1;
                          tooltipEl2.style.left = (tooltip.caretX - 1) + 'px';
                          tooltipEl2.style.top = (tooltip.caretY - 5) + 'px';
                      }
                  }
              },
              cutout: '70%'
          }
      });
  });
  </script>

</body>
</html>
