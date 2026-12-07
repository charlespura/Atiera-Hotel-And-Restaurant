<?php
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/hr.php'; // page shell (hr_head, hr_shell_open)

error_reporting(E_ALL);
require_once __DIR__ . '/../../config/heartbeat.php';

// Update heartbeat for Time & Attendance module
updateModuleHeartbeat('User Management');

?>

<?php
// Deleting or editing user accounts needs the RBAC permission user.manage (all scope).
// Others who may open this page (department managers) can only view it.
$canManageUsers = hr_scope('user.manage') === 'all';
if (!$canManageUsers && (($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete'])) || ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_user'])))) {
    http_response_code(403);
    exit('You do not have permission to change user accounts.');
}

// ================== Account access: invite, one-time password, turn off/on ==================
// app/Support/user_accounts.php. A new one-time password and turning an account off ask the admin to confirm it's them.
// ua_manage_block_reason(): nobody resets, turns off or deletes their own account here, and only a Super Admin
// acts on an Admin or Super Admin account. Every action below asks it on the server; hidden buttons are only a convenience.
require_once APP_ROOT . '/app/Support/user_accounts.php';
$canInvite = ua_creator_scope() !== null;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ua_action'])) {
    $targetId = (string) ($_POST['user_id'] ?? '');
    $uaAction = (string) $_POST['ua_action'];
    try {
        if (!$canManageUsers) {
            throw new RuntimeException('You do not have permission to change user accounts.');
        }
        if (!in_array($uaAction, ['invite', 'otp', 'disable', 'enable'], true)) {
            throw new RuntimeException('Unknown account action.');
        }
        $targetName = (string) hr_val('SELECT username FROM users WHERE user_id = ?', [$targetId]);
        if ($targetName === '') {
            throw new RuntimeException('That account no longer exists.');
        }
        if ($blocked = ua_manage_block_reason($uaAction, $targetId)) {
            throw new RuntimeException($blocked);
        }
        if ($uaAction === 'invite') {
            [$inviteUrl, $emailed] = ua_send_invite($targetId);
            hr_flash($emailed ? 'success' : 'warning', $emailed ? "A new invite was emailed to $targetName." : "The email could not be sent from this computer. Give $targetName this link (valid " . UA_INVITE_HOURS . ' hours):', $emailed ? null : $inviteUrl);
        } elseif ($uaAction === 'otp') {
            hr_step_up_require('give a one-time password');
            $password = ua_issue_one_time_password($targetId);
            hr_flash('info', "One-time password for $targetName: $password  (shown only now; works " . UA_OTP_HOURS . ' hours; they must change it at first sign-in)');
        } elseif ($uaAction === 'disable' || $uaAction === 'enable') {
            hr_step_up_require(($uaAction === 'disable' ? 'turn off' : 'turn on') . ' an account');
            ua_set_active($targetId, $uaAction === 'enable');
            hr_flash('success', ($uaAction === 'enable' ? 'Turned on ' : 'Turned off ') . $targetName . '.' . ($uaAction === 'disable' ? ' They were signed out everywhere.' : ''));
        }
    } catch (RuntimeException $error) {
        hr_flash('danger', $error->getMessage());
    }
    hr_redirect(hr_self());
}

// ================== Handle Delete ==================
// A POST with the form token (app/Support/csrf_guard.php): a link can no longer delete.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete'])) {
    $deleteId = (string) $_POST['delete'];
    try {
        if ($blocked = ua_manage_block_reason('delete', $deleteId)) {
            throw new RuntimeException($blocked);
        }
        hr_step_up_require('delete a user account');
    } catch (RuntimeException $error) {
        hr_flash('danger', $error->getMessage());
        hr_redirect(hr_self());
    }

    // 1. Unlink employee
    hr_exec("UPDATE employees SET user_id = NULL WHERE user_id = ?", [(string) $deleteId]);

    // 2. Delete user roles
    hr_exec("DELETE FROM user_roles WHERE user_id = ?", [(string) $deleteId]);

    // 3. Delete user profile
    hr_exec("DELETE FROM user_profiles WHERE user_id = ?", [(string) $deleteId]);

    // 4. Delete user
    hr_exec("DELETE FROM users WHERE user_id = ?", [(string) $deleteId]);

    header("Location: " . $_SERVER['PHP_SELF']);
    exit;
}

// ================== Handle Update ==================
$imageUploadError = "";

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_user'])) {
    $user_id    = (string) $_POST['user_id'];
    if ($blocked = ua_manage_block_reason('edit', $user_id)) {
        hr_flash('danger', $blocked);
        hr_redirect(hr_self());
    }
    $first_name = $_POST['first_name'];
    $last_name  = $_POST['last_name'];
    $phone      = $_POST['phone'];
    $address    = $_POST['address'];
    $timezone   = $_POST['timezone'];
    $locale     = $_POST['locale'];

    // Face reference photo for the clock-in kiosk: stored privately in the Python face service's folder
    // (storage/private/hr/faces, app/Support/hr3/files.php); the old photo is removed.
    if (isset($_FILES['reference_image']) && $_FILES['reference_image']['error'] !== UPLOAD_ERR_NO_FILE) {
        require_once __DIR__ . '/../../app/Support/hr3/files.php';
        try {
            $reference_image = hr3_store_face($_FILES['reference_image']);
            $previous = hr_val("SELECT reference_image FROM users WHERE user_id = ?", [(string) $user_id]);
            hr_exec("UPDATE users SET reference_image=? WHERE user_id=?", [$reference_image, (string) $user_id]);
            hr3_delete_stored($previous, 'faces');
        } catch (Throwable $error) {
            $imageUploadError = $error->getMessage();
        }
    }

    // Update user profile details
    hr_exec("
        UPDATE user_profiles
        SET first_name=?, last_name=?, phone=?, address=?, timezone=?, locale=?
        WHERE user_id=?
    ", [$first_name, $last_name, $phone, $address, $timezone, $locale, $user_id]);
    // One phone number: the linked employee record follows the account (app/Support/profile.php).
    require_once APP_ROOT . '/app/Support/profile.php';
    profile_sync_phone_from_account((string) $user_id, $phone);

    // Redirect back to the same page
    header("Location: " . $_SERVER['PHP_SELF']);
    exit;
}

// ================== Fetch Records ==================
$users = hr_all("
    SELECT u.user_id, u.reference_image, u.username, u.email, u.is_verified, " . ua_status_columns() . ",
           p.first_name, p.last_name, p.phone, p.address, p.timezone, p.locale,
           (SELECT GROUP_CONCAT(r.name SEPARATOR '|') FROM user_roles ur JOIN roles r ON r.role_id = ur.role_id WHERE ur.user_id = u.user_id) AS role_names
    FROM users u
    LEFT JOIN user_profiles p ON u.user_id = p.user_id
");
?>

<?php if (session_status() === PHP_SESSION_NONE) { session_start(); } ?>
<!DOCTYPE html>
<html lang="en">
<head>
<?php hr_head('User Management | Profile'); ?>
  <script>
    document.addEventListener("DOMContentLoaded", function () {
      lucide.createIcons();
    });
  </script>
</head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('User Management | Profile', 'users'); ?>

      <?php
      // ================== DASHBOARD METRICS ==================

      // 1. Total Employees
      $totalEmployees = hr_val("SELECT COUNT(*) AS total FROM employees") ?? 0;

      // 2. Total Users
      $totalUsers = hr_val("SELECT COUNT(*) AS total FROM users") ?? 0;

      // 3. Recently Added Users (last 30 days)
      $recentUsers = hr_val("
          SELECT COUNT(*) AS total
          FROM users
          WHERE created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
      ") ?? 0;

      // 4. Total Active Users (last login in past 30 days)
      $activeUsers = hr_val("
          SELECT COUNT(*) AS total
          FROM users
          WHERE last_login >= DATE_SUB(NOW(), INTERVAL 30 DAY)
      ") ?? 0;

      // 5. Email Verified Users
      $verifiedUsers = hr_val("
          SELECT COUNT(*) AS total
          FROM users
          WHERE is_verified = 1
      ") ?? 0;

      // 6. Pending Email Verification Users
      $pendingVerification = hr_val("
          SELECT COUNT(*) AS total
          FROM users
          WHERE is_verified = 0
          AND verification_token IS NOT NULL
          AND verification_expires > NOW()
      ") ?? 0;

      $inactiveUsers = $totalUsers - $activeUsers;
      $unverifiedUsers = $totalUsers - $verifiedUsers;
      ?>

     <div class="hr-card page-panel">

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

      <h2 class="hr-card-title">Employee Account</h2>

      <?php if ($canManageUsers): ?>
      <a href="createUser.php" class="ui-button ui-button-primary mb-6">Create Account</a>
      <?php elseif ($canInvite): ?>
      <a href="createUser.php" class="ui-button ui-button-primary mb-6">Create account for my department</a>
      <?php endif; ?>

      <h2 class="hr-card-title">User Profiles</h2>

      <!-- Responsive Table Wrapper -->
<div class="ui-table-scroll">
    <table id="usersTable" class="ui-table">
              <thead>
                  <tr>
                      <th>User ID</th>
                      <th>Username</th>
                      <th>Email</th>
                      <th>Status</th>
                      <th>First Name</th>
                      <th>Last Name</th>
                      <th>Profile Image</th>
                      <th>Phone</th>
                      <th>Address</th>
                      <th>Timezone</th>
                      <th>Locale</th>
                      <th class="text-center">Actions</th>
                  </tr>
              </thead>
              <tbody>
                  <?php foreach ($users as $row): ?>
                  <tr>
                      <td class="whitespace-nowrap"><?= htmlspecialchars($row['user_id']) ?></td>
                      <td class="whitespace-nowrap"><?= htmlspecialchars($row['username']) ?></td>
                      <td class="whitespace-nowrap"><?= htmlspecialchars($row['email']) ?></td>
                      <td class="whitespace-nowrap">
                          <?php [$uaLabel, $uaTone, $uaDetail] = isset($row['is_active']) ? ua_status($row) : [((int) $row['is_verified'] ? 'Active' : 'Not verified'), ((int) $row['is_verified'] ? 'success' : 'warning'), '']; ?>
                          <span class="hr-badge hr-badge-<?= htmlspecialchars($uaTone) ?>" title="<?= htmlspecialchars($uaDetail) ?>"><?= htmlspecialchars($uaLabel) ?></span>
                      </td>
                      <td class="whitespace-nowrap"><?= htmlspecialchars((string) ($row['first_name'] ?? '')) ?></td>
                      <td class="whitespace-nowrap"><?= htmlspecialchars((string) ($row['last_name'] ?? '')) ?></td>
                      <td>
                          <?php if (!empty($row['reference_image'])): ?>
                          <img src="<?= htmlspecialchars(app_url('/include/hr3File.php?kind=face&id=' . rawurlencode((string) $row['user_id']))) ?>" loading="lazy"
                               alt="Profile Image"
                               class="w-12 h-12 rounded-full object-cover cursor-pointer preview-img"
                               data-src="<?= htmlspecialchars(app_url('/include/hr3File.php?kind=face&id=' . rawurlencode((string) $row['user_id']))) ?>" />
                          <?php else: ?>
                          <span class="text-gray-400">No image</span>
                          <?php endif; ?>
                      </td>
                      <td class="whitespace-nowrap"><?= !empty($row['phone']) ? htmlspecialchars($row['phone']) : '-' ?></td>
                      <td class="whitespace-nowrap"><?= !empty($row['address']) ? htmlspecialchars($row['address']) : '-' ?></td>
                      <td class="whitespace-nowrap"><?= htmlspecialchars((string) ($row['timezone'] ?? '')) ?></td>
                      <td class="whitespace-nowrap"><?= htmlspecialchars((string) ($row['locale'] ?? '')) ?></td>
                      <td><div class="ui-actions justify-center">
                          <?php
                          $rowRoles = array_filter(explode('|', (string) ($row['role_names'] ?? '')));
                          $rowBlock = static fn (string $action): ?string => ua_account_block_reason($action, (string) $row['user_id'], $rowRoles, (string) ($_SESSION['user_id'] ?? ''), ua_is_super_admin());
                          unset($row['role_names']);
                          ?>
                          <?php if ($canManageUsers && $rowBlock('edit') !== null): ?>
                          <span class="hr-muted" title="<?= htmlspecialchars($rowBlock('edit')) ?>">Super Admin only</span>
                          <?php elseif ($canManageUsers): ?>
                          <!-- Edit button -->
                          <button
                            onclick='openEditModal(<?= json_encode($row, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_HEX_TAG) ?>)'
                            class="ui-action ui-action-edit ui-action-icon w-full sm:w-auto"
                           data-ui-action="edit" aria-label="Edit user" title="Edit user" type="button">
                            <i data-lucide="pencil" aria-hidden="true"></i>
                          </button>

                          <?php if ((string) $row['user_id'] !== (string) ($_SESSION['user_id'] ?? '')): ?>
                          <form method="post" class="hr-inline-form"><input type="hidden" name="user_id" value="<?= htmlspecialchars($row['user_id']) ?>">
                            <?php if ((int) ($row['is_active'] ?? 1)): ?>
                              <?php if (!empty($row['email']) && empty($row['last_login'])): ?>
                              <button class="ui-action ui-action-icon" name="ua_action" value="invite" type="submit" aria-label="Resend invite to <?= htmlspecialchars($row['username']) ?>" title="Resend invite"><i data-lucide="mail" aria-hidden="true"></i></button>
                              <?php endif; ?>
                              <button class="ui-action ui-action-icon" name="ua_action" value="otp" type="submit" data-step-up="give a one-time password" aria-label="Give <?= htmlspecialchars($row['username']) ?> a one-time password" title="Give a one-time password"
                                data-ui-confirm="Give <?= htmlspecialchars($row['username']) ?> a one-time password?" data-ui-confirm-message="Their current password stops working and they are signed out everywhere." data-ui-confirm-accept="Give password"><i data-lucide="key-round" aria-hidden="true"></i></button>
                              <button class="ui-action ui-action-icon" name="ua_action" value="disable" type="submit" data-step-up="turn off an account" aria-label="Turn off <?= htmlspecialchars($row['username']) ?>" title="Turn off account"
                                data-ui-confirm="Turn off <?= htmlspecialchars($row['username']) ?>?" data-ui-confirm-message="They are signed out and cannot sign in or clock in until it is turned on again." data-ui-confirm-accept="Turn off"><i data-lucide="user-x" aria-hidden="true"></i></button>
                            <?php else: ?>
                              <button class="ui-action ui-action-icon" name="ua_action" value="enable" type="submit" data-step-up="turn on an account" aria-label="Turn on <?= htmlspecialchars($row['username']) ?>" title="Turn on account"><i data-lucide="user-check" aria-hidden="true"></i></button>
                            <?php endif; ?>
                          </form>
                          <?php endif; ?>

                          <!-- Delete button (not on your own account) -->
                          <?php if ($rowBlock('delete') === null): ?>
                          <button
                            onclick="openDeleteModal('<?= $row['user_id'] ?>')"
                            class="ui-action ui-action-delete ui-action-icon"
                           data-ui-action="delete" aria-label="Delete user" title="Delete user" type="button">
                            <i data-lucide="trash-2" aria-hidden="true"></i>
                          </button>
                          <?php endif; ?>
                          <?php else: ?>
                          <span class="hr-muted">View only</span>
                          <?php endif; ?>
                      </div></td>
                  </tr>
                  <?php endforeach; ?>
              </tbody>
          </table>
      </div>
    </div>

<script>
$(document).ready(function() {
    $('#usersTable').DataTable({
        columnDefs: [
            { orderable: false, targets: -1 }
        ]
    });
});
</script>

   <!-- Image Preview Modal -->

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

<?php hr_shell_close(); ?>
   <div id="imagePreviewModal" class="ui-modal hidden fixed inset-0 bg-black/70 flex items-end md:items-center justify-center opacity-0 pointer-events-none transition-opacity duration-300 z-50" data-ui-modal aria-label="Image preview" role="dialog" aria-modal="true" tabindex="-1">
       <div id="modalContent" class="ui-modal-panel ui-modal-panel-image relative transform translate-y-10 md:translate-y-0 md:scale-90 opacity-0 transition-all duration-300">
           <button id="closeImagePreview" class="ui-icon-button ui-icon-button-danger absolute top-2 right-2" data-ui-modal-close type="button" aria-label="Close dialog" title="Close dialog"><i data-lucide="x" aria-hidden="true"></i></button>
           <img id="imagePreview" class="max-w-[90vw] max-h-[90vh] rounded shadow-lg mx-auto" alt="Preview">
       </div>
   </div>

  <!-- Edit Modal -->
  <div id="editModal" class="ui-modal fixed inset-0 flex items-center justify-center bg-black/50 hidden z-50 opacity-0 transition-opacity duration-300" data-ui-modal aria-labelledby="editModalTitle" role="dialog" aria-modal="true" tabindex="-1">
    <div class="ui-modal-panel bg-white rounded-lg shadow-lg w-96 p-6 transform scale-90 transition-transform duration-300">
      <form method="POST" enctype="multipart/form-data" class="space-y-3">
        <h2 class="ui-modal-header text-lg font-bold mb-4" id="editModalTitle">Edit User Profile</h2>

        <input type="hidden" name="user_id" id="edit_user_id">

        <div>
          <label for="edit_first_name" class="hr-label">First Name</label>
          <input type="text" name="first_name" id="edit_first_name" class="hr-input">
        </div>

        <div>
          <label for="edit_last_name" class="hr-label">Last Name</label>
          <input type="text" name="last_name" id="edit_last_name" class="hr-input">
        </div>

        <div>
          <label class="hr-label">Profile Image</label>
          <img id="edit_reference_image_preview" src="<?= app_url() ?>/picture/placeholder.jpg" class="w-24 h-24 rounded-full mb-2 object-cover" alt="Profile Image Preview">
          <input type="file" name="reference_image" id="edit_reference_image" accept="image/jpeg,image/png,image/webp" class="hr-input">
        </div>

        <div>
          <label for="edit_phone" class="hr-label">Phone</label>
          <input type="tel" name="phone" id="edit_phone" class="hr-input" maxlength="11" placeholder="09XXXXXXXXX">
        </div>

        <script>
          document.getElementById("edit_phone").addEventListener("input", function() {
            this.value = this.value.replace(/\D/g, "").slice(0, 11);
          });
        </script>

        <div>
          <label for="edit_address" class="hr-label">Address</label>
          <textarea name="address" id="edit_address" class="hr-input"></textarea>
        </div>

        <div>
          <label for="edit_timezone" class="hr-label">Timezone</label>
          <input type="text" name="timezone" id="edit_timezone" class="hr-input">
        </div>

        <div>
          <label for="edit_locale" class="hr-label">Locale</label>
          <input type="text" name="locale" id="edit_locale" class="hr-input">
        </div>

        <div class="ui-modal-footer flex justify-end space-x-2 pt-3">
          <button type="button" onclick="closeEditModal()" class="ui-button ui-button-secondary" data-ui-modal-close>Cancel</button>
          <button type="submit" name="update_user" class="ui-button ui-button-primary">Save</button>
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
        <button onclick="closeDeleteModal()" class="ui-button ui-button-secondary" data-ui-modal-close type="button">Cancel</button>
            <a id="confirmDeleteBtn" href="#" data-hr-post data-step-up="delete a user account" class="ui-button ui-button-danger">Delete</a>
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
          preview.src = "<?= app_url('/include/hr3File.php?kind=face&id=') ?>" + encodeURIComponent(data.user_id || "");
      } else {
          preview.src = "<?= app_url() ?>/picture/placeholder.jpg";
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
