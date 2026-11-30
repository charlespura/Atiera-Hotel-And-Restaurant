<?php
require_once __DIR__ . '/../../app/Support/navigation.php';

require_once __DIR__ . '/../../bootstrap/app.php';

error_reporting(E_ALL);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../../config/heartbeat.php';
updateModuleHeartbeat('User Management');

include __DIR__ . '/../../config/database/employee.php';
$empConn = $conn;
include __DIR__ . '/../../config/database/main.php';
$mainConn = $conn;

if (!function_exists('formatDateDisplay')) {
    function formatDateDisplay($value) {
        if (empty($value)) {
            return '-';
        }
        try {
            return (new DateTime($value))->format('m/d/Y');
        } catch (Exception $e) {
            return $value;
        }
    }
}

$userId = $_SESSION['user_id'] ?? null;
$roles = $_SESSION['roles'] ?? $_SESSION['user_role'] ?? 'Employee';
$employeeId = $_SESSION['employee_id'] ?? null;

$profile = [
    'first_name' => '',
    'last_name' => '',
    'username' => 'Guest',
    'email' => 'Not available',
    'phone' => '-',
    'address' => '-',
    'timezone' => '-',
    'locale' => '-',
    'role' => 'Employee',
    'department' => 'N/A',
    'reference_image' => '',
    'is_verified' => false,
    'created_at' => null,
];

if ($userId) {
    $stmt = $mainConn->prepare(
        "SELECT u.username, u.email, u.reference_image, u.is_verified, u.created_at,
                r.name AS role_name,
                p.first_name, p.last_name, p.phone, p.address, p.timezone, p.locale
         FROM users u
         LEFT JOIN user_roles ur ON u.user_id = ur.user_id
         LEFT JOIN roles r ON ur.role_id = r.role_id
         LEFT JOIN user_profiles p ON u.user_id = p.user_id
         WHERE u.user_id = ?
         LIMIT 1"
    );
    $stmt->bind_param('s', $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($result && $row = $result->fetch_assoc()) {
        $profile = array_merge($profile, [
            'first_name' => $row['first_name'] ?? '',
            'last_name' => $row['last_name'] ?? '',
            'username' => $row['username'] ?? $profile['username'],
            'email' => $row['email'] ?? $profile['email'],
            'phone' => $row['phone'] ?? $profile['phone'],
            'address' => $row['address'] ?? $profile['address'],
            'timezone' => $row['timezone'] ?? $profile['timezone'],
            'locale' => $row['locale'] ?? $profile['locale'],
            'role' => $row['role_name'] ?? $profile['role'],
            'reference_image' => $row['reference_image'] ?? '',
            'is_verified' => (bool)($row['is_verified'] ?? false),
            'created_at' => $row['created_at'] ?? null,
        ]);
    }
    $stmt->close();

    if (!empty($employeeId)) {
        $deptStmt = $empConn->prepare(
            "SELECT d.name AS department_name
             FROM employees e
             LEFT JOIN departments d ON e.department_id = d.department_id
             WHERE e.employee_id = ?
             LIMIT 1"
        );
        $deptStmt->bind_param('s', $employeeId);
        $deptStmt->execute();
        $deptResult = $deptStmt->get_result();
        if ($deptRow = $deptResult->fetch_assoc()) {
            $profile['department'] = $deptRow['department_name'] ?? $profile['department'];
        }
        $deptStmt->close();
    }
}

$employeeDetails = [
    'employee_code' => '-',
    'first_name' => $profile['first_name'] ?: '',
    'middle_name' => '-',
    'last_name' => $profile['last_name'] ?: '',
    'preferred_name' => '-',
    'dob' => null,
    'gender' => '-',
    'personal_email' => $profile['email'] !== 'Not available' ? $profile['email'] : '-',
    'phone' => $profile['phone'] ?? '-',
    'hire_date' => null,
    'end_date' => null,
    'department' => $profile['department'],
    'position' => '-',
    'contract_type' => '-',
    'status' => '-',
    'salary_currency' => 'PHP',
    'salary_amount' => '-',
];

if (!empty($employeeId)) {
    $detailsStmt = $empConn->prepare(
        "SELECT e.employee_code, e.first_name, e.middle_name, e.last_name, e.preferred_name,
                e.dob, e.gender, e.personal_email, e.phone, e.hire_date, e.end_date,
                e.salary_currency, e.salary_amount,
                p.title AS position_title,
                ct.name AS contract_type_name,
                es.name AS status_name,
                d.name AS department_name
         FROM employees e
         LEFT JOIN positions p ON e.position_id = p.position_id
         LEFT JOIN contract_types ct ON e.contract_type_id = ct.contract_type_id
         LEFT JOIN employee_statuses es ON e.status = es.status_id
         LEFT JOIN departments d ON e.department_id = d.department_id
         WHERE e.employee_id = ?
         LIMIT 1"
    );
    $detailsStmt->bind_param('s', $employeeId);
    $detailsStmt->execute();
    $detailsResult = $detailsStmt->get_result();
    if ($detailsResult && $detailsRow = $detailsResult->fetch_assoc()) {
        $employeeDetails = array_merge($employeeDetails, [
            'employee_code' => $detailsRow['employee_code'] ?? $employeeDetails['employee_code'],
            'first_name' => $detailsRow['first_name'] ?: $employeeDetails['first_name'],
            'middle_name' => $detailsRow['middle_name'] ?: '-',
            'last_name' => $detailsRow['last_name'] ?: $employeeDetails['last_name'],
            'preferred_name' => $detailsRow['preferred_name'] ?: '-',
            'dob' => $detailsRow['dob'] ?: null,
            'gender' => $detailsRow['gender'] ?: '-',
            'personal_email' => $detailsRow['personal_email'] ?: $employeeDetails['personal_email'],
            'phone' => $detailsRow['phone'] ?: $employeeDetails['phone'],
            'hire_date' => $detailsRow['hire_date'] ?: null,
            'end_date' => $detailsRow['end_date'] ?: null,
            'department' => $detailsRow['department_name'] ?? $employeeDetails['department'],
            'position' => $detailsRow['position_title'] ?: '-',
            'contract_type' => $detailsRow['contract_type_name'] ?: '-',
            'status' => $detailsRow['status_name'] ?: '-',
            'salary_currency' => $detailsRow['salary_currency'] ?: $employeeDetails['salary_currency'],
            'salary_amount' => $detailsRow['salary_amount'] ?: $employeeDetails['salary_amount'],
        ]);
        $profile['department'] = $detailsRow['department_name'] ?? $profile['department'];
    }
    $detailsStmt->close();
}

$formattedSalaryAmount = $employeeDetails['salary_amount'];
if (is_numeric($formattedSalaryAmount)) {
    $formattedSalaryAmount = number_format((float)$formattedSalaryAmount, 2);
} else {
    $formattedSalaryAmount = $formattedSalaryAmount ?: '-';
}

$fullName = trim(($profile['first_name'] . ' ' . $profile['last_name']));
if ($fullName === '') {
    $fullName = $profile['username'];
}

$initials = '';
if (!empty($profile['first_name'])) {
    $initials .= strtoupper($profile['first_name'][0]);
}
if (!empty($profile['last_name'])) {
    $initials .= strtoupper($profile['last_name'][0]);
}
if ($initials === '' && !empty($profile['username'])) {
    $initials = strtoupper($profile['username'][0]);
}

$referenceImage = ltrim($profile['reference_image'], '/');
// The face reference photo is a private file: it opens through include/hr3File.php (the person, or user admins).
$profileImageUrl = $referenceImage ? hr3_url('/include/hr3File.php?kind=face&id=' . rawurlencode((string) ($_SESSION['user_id'] ?? ''))) : '/default-avatar.png';

$joinedLabel = 'Not available';
if (!empty($profile['created_at'])) {
    try {
        $joinedLabel = (new DateTime($profile['created_at']))->format('F j, Y');
    } catch (Exception $e) {
        $joinedLabel = $profile['created_at'];
    }
}

$verificationLabel = $profile['is_verified'] ? 'Verified' : 'Pending verification';
$verificationClass = $profile['is_verified'] ? 'bg-emerald-100 text-emerald-700' : 'bg-yellow-100 text-amber-700';
?>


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
  <style>
    /* Solid semantic surfaces keep profile fields readable in either theme. */
    .profile-page .profile-panel {
      background: var(--surface);
      border: 1px solid var(--border);
      box-shadow: var(--shadow-sm);
      margin-bottom: 24px;
    }
    .profile-page .profile-summary {
      background: var(--surface);
      border: 1px solid var(--border);
    }
    .profile-page .profile-overview {
      display: grid;
      grid-template-columns: minmax(0, 1fr);
    }
    .profile-page .profile-info {
      min-width: 0;
      background: var(--surface-muted);
      border: 1px solid var(--border);
    }
    .profile-page .profile-avatar-placeholder { background: var(--accent-soft); color: var(--accent); }
    .profile-page .profile-value { color: var(--text); }
    .profile-page .profile-label { color: var(--muted); }
    .profile-page .profile-info dl > div {
      display: grid;
      grid-template-columns: minmax(0, .9fr) minmax(0, 1.35fr);
      gap: 8px 16px;
      align-items: baseline;
    }
    .profile-page .profile-info dd {
      min-width: 0;
      text-align: right;
      overflow-wrap: anywhere;
    }
    @media (min-width: 1024px) {
      .profile-page .profile-overview {
        grid-template-columns: 240px minmax(0, 1fr);
      }
    }
    @media (max-width: 479px) {
      .profile-page .profile-info dl > div { grid-template-columns: minmax(0, 1fr); gap: 2px; }
      .profile-page .profile-info dd { text-align: left; }
    }
  </style>
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<?php include __DIR__ . '/../../resources/views/partials/assets.php'; ?>
</head>


<body class="profile-page h-screen overflow-hidden">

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

      <div class="profile-panel rounded-2xl p-4 sm:p-6 md:p-8 lg:p-10 w-full mx-auto">

        <!-- Profile Section -->
        <section class="profile-summary rounded-2xl p-6">
          <div class="profile-overview gap-6">
            <!-- Left Column - Profile Image & Basic Info -->
            <div class="flex flex-col items-center text-center gap-4">
              <div class="relative w-40 h-40 rounded-full overflow-hidden bg-slate-100 border border-slate-200 shadow-sm">
                <?php if ($referenceImage): ?>
                  <img src="<?= htmlspecialchars($profileImageUrl) ?>" alt="Profile" class="w-full h-full object-cover cursor-pointer preview-img" data-src="<?= htmlspecialchars($profileImageUrl) ?>" />
                <?php else: ?>
                  <div class="flex w-full h-full items-center justify-center profile-avatar-placeholder text-3xl font-semibold">
                    <?= htmlspecialchars($initials ?: 'U') ?>
                  </div>
                <?php endif; ?>
                <span class="absolute bottom-2 right-3 w-3 h-3 rounded-full border-2 border-white bg-emerald-500"></span>
              </div>
              <div>
                <p class="text-xl font-semibold profile-value"><?= htmlspecialchars($fullName) ?></p>
                <p class="text-sm profile-label"><?= htmlspecialchars($profile['role']) ?> • <?= htmlspecialchars($profile['department']) ?></p>
                <span class="inline-flex items-center gap-1 px-3 py-1 mt-1 rounded-full text-xs font-medium <?= $verificationClass ?>">
                  <i data-lucide="check-circle" class="w-3 h-3"></i>
                  <?= htmlspecialchars($verificationLabel) ?>
                </span>
              </div>
              <p class="text-xs profile-label">Joined <?= htmlspecialchars($joinedLabel) ?></p>
            </div>

            <!-- Right Column - Account & Contact Details -->
            <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
              <!-- Account Information -->
              <div class="profile-info rounded-2xl p-4">
                <h2 class="text-sm font-semibold profile-label uppercase tracking-wide">Account</h2>
                <dl class="mt-3 space-y-3 text-sm">
                  <div class="flex justify-between text-sm">
                    <dt class="profile-label">Username</dt>
                    <dd class="font-medium profile-value"><?= htmlspecialchars($profile['username']) ?></dd>
                  </div>
                  <div class="flex justify-between text-sm">
                    <dt class="profile-label">Email</dt>
                    <dd class="font-medium profile-value"><?= htmlspecialchars($profile['email']) ?></dd>
                  </div>
                  <div class="flex justify-between text-sm">
                    <dt class="profile-label">Timezone</dt>
                    <dd class="font-medium profile-value"><?= htmlspecialchars($profile['timezone']) ?></dd>
                  </div>
                  <div class="flex justify-between text-sm">
                    <dt class="profile-label">Locale</dt>
                    <dd class="font-medium profile-value"><?= htmlspecialchars($profile['locale']) ?></dd>
                  </div>
                </dl>
              </div>

              <!-- Contact Information -->
              <div class="profile-info rounded-2xl p-4">
                <h2 class="text-sm font-semibold profile-label uppercase tracking-wide">Contact</h2>
                <dl class="mt-3 space-y-3 text-sm">
                  <div class="flex justify-between text-sm">
                    <dt class="profile-label">Phone</dt>
                    <dd class="font-medium profile-value"><?= htmlspecialchars($profile['phone']) ?></dd>
                  </div>
                  <div class="flex justify-between text-sm">
                    <dt class="profile-label">Address</dt>
                    <dd class="font-medium profile-value"><?= htmlspecialchars($profile['address']) ?></dd>
                  </div>
                  <div class="flex justify-between text-sm">
                    <dt class="profile-label">Department</dt>
                    <dd class="font-medium profile-value"><?= htmlspecialchars($profile['department']) ?></dd>
                  </div>
                  <div class="flex justify-between text-sm">
                    <dt class="profile-label">Role</dt>
                    <dd class="font-medium profile-value"><?= htmlspecialchars($profile['role']) ?></dd>
                  </div>
                </dl>
              </div>
            </div>
          </div>
        </section>
      </div>

      <div class="profile-panel rounded-2xl p-4 sm:p-6 md:p-8 lg:p-10 w-full mx-auto">
        <section class="space-y-6">
          <div class="flex flex-col gap-3 md:flex-row md:items-end md:justify-between">
            <div>
              <p class="text-xs uppercase tracking-[0.3em] profile-label">Employee Record</p>
              <h2 class="text-2xl font-semibold profile-value">Personal & Employment Data</h2>

            </div>

          </div>

          <div class="grid gap-4 lg:grid-cols-3">
            <article class="profile-info rounded-2xl p-5">
              <h3 class="text-xs font-semibold uppercase tracking-[0.3em] profile-label">Personal Info</h3>
              <dl class="mt-5 space-y-3 text-sm">
                <div class="flex justify-between">
                  <dt class="profile-label">Employee Code</dt>
                  <dd class="font-medium profile-value"><?= htmlspecialchars($employeeDetails['employee_code']) ?></dd>
                </div>
                <div class="flex justify-between">
                  <dt class="profile-label">First Name</dt>
                  <dd class="font-medium profile-value"><?= htmlspecialchars($employeeDetails['first_name']) ?></dd>
                </div>
                <div class="flex justify-between">
                  <dt class="profile-label">Middle Name</dt>
                  <dd class="font-medium profile-value"><?= htmlspecialchars($employeeDetails['middle_name']) ?></dd>
                </div>
                <div class="flex justify-between">
                  <dt class="profile-label">Last Name</dt>
                  <dd class="font-medium profile-value"><?= htmlspecialchars($employeeDetails['last_name']) ?></dd>
                </div>
                <div class="flex justify-between">
                  <dt class="profile-label">Preferred Name</dt>
                  <dd class="font-medium profile-value"><?= htmlspecialchars($employeeDetails['preferred_name']) ?></dd>
                </div>
                <div class="flex justify-between">
                  <dt class="profile-label">Date of Birth</dt>
                  <dd class="font-medium profile-value"><?= htmlspecialchars(formatDateDisplay($employeeDetails['dob'])) ?></dd>
                </div>
                <div class="flex justify-between">
                  <dt class="profile-label">Gender</dt>
                  <dd class="font-medium profile-value"><?= htmlspecialchars($employeeDetails['gender']) ?></dd>
                </div>
              </dl>
            </article>

            <article class="profile-info rounded-2xl p-5">
              <h3 class="text-xs font-semibold uppercase tracking-[0.3em] profile-label">Contact</h3>
              <dl class="mt-5 space-y-3 text-sm">
                <div class="flex justify-between">
                  <dt class="profile-label">Personal Email</dt>
                  <dd class="font-medium profile-value"><?= htmlspecialchars($employeeDetails['personal_email']) ?></dd>
                </div>
                <div class="flex justify-between">
                  <dt class="profile-label">Phone Number</dt>
                  <dd class="font-medium profile-value"><?= htmlspecialchars($employeeDetails['phone']) ?></dd>
                </div>
              </dl>
            </article>

            <article class="profile-info rounded-2xl p-5">
              <h3 class="text-xs font-semibold uppercase tracking-[0.3em] profile-label">Employment</h3>
              <dl class="mt-5 space-y-3 text-sm">
                <div class="flex justify-between">
                  <dt class="profile-label">Hire Date</dt>
                  <dd class="font-medium profile-value"><?= htmlspecialchars(formatDateDisplay($employeeDetails['hire_date'])) ?></dd>
                </div>
                <div class="flex justify-between">
                  <dt class="profile-label">End Date</dt>
                  <dd class="font-medium profile-value"><?= htmlspecialchars(formatDateDisplay($employeeDetails['end_date'])) ?></dd>
                </div>
                <div class="flex justify-between">
                  <dt class="profile-label">Department</dt>
                  <dd class="font-medium profile-value"><?= htmlspecialchars($employeeDetails['department']) ?></dd>
                </div>
                <div class="flex justify-between">
                  <dt class="profile-label">Position</dt>
                  <dd class="font-medium profile-value"><?= htmlspecialchars($employeeDetails['position']) ?></dd>
                </div>
                <div class="flex justify-between">
                  <dt class="profile-label">Contract Type</dt>
                  <dd class="font-medium profile-value"><?= htmlspecialchars($employeeDetails['contract_type']) ?></dd>
                </div>
                <div class="flex justify-between">
                  <dt class="profile-label">Status</dt>
                  <dd class="font-medium profile-value"><?= htmlspecialchars($employeeDetails['status']) ?></dd>
                </div>
                <div class="flex justify-between">
                  <dt class="profile-label">Currency</dt>
                  <dd class="font-medium profile-value"><?= htmlspecialchars($employeeDetails['salary_currency'] ?? 'PHP') ?></dd>
                </div>
                <div class="flex justify-between">
                  <dt class="profile-label">Salary Amount</dt>
                  <dd class="font-medium profile-value"><?= htmlspecialchars($formattedSalaryAmount) ?></dd>
                </div>
              </dl>
            </article>
          </div>
        </section>
      </div>
    </div>
  </div>

  <!-- Image Preview Modal -->
  <div id="imagePreviewModal" class="ui-modal hidden fixed inset-0 bg-black/70 flex items-end md:items-center justify-center opacity-0 pointer-events-none transition-opacity duration-300 z-50" data-ui-modal aria-label="Image preview" role="dialog" aria-modal="true" tabindex="-1">
    <div id="modalContent" class="ui-modal-panel ui-modal-panel-image relative transform translate-y-10 md:translate-y-0 md:scale-90 opacity-0 transition-all duration-300">
      <button id="closeImagePreview" class="ui-button ui-button-secondary absolute top-2 right-2 text-white bg-red-600 hover:bg-red-700 rounded-full w-8 h-8 flex items-center justify-center text-2xl" data-ui-modal-close type="button" aria-label="Close dialog" title="Close dialog"><i data-lucide="x" aria-hidden="true"></i></button>
      <img id="imagePreview" class="max-w-[90vw] max-h-[90vh] rounded shadow-lg mx-auto" alt="Preview">
    </div>
  </div>

  <script>
    // Image Preview Modal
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

    // Add click event to profile images
    document.querySelectorAll('.preview-img').forEach(img => {
      img.addEventListener('click', function() {
        const src = this.getAttribute('data-src') || this.src;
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

</body>
</html>
