<?php
require_once __DIR__ . '/../../bootstrap/app.php';

error_reporting(E_ALL);
?>

<?php
// Include DB connections
include __DIR__ . '/../../config/database/employee.php';
$empConn = $conn; // Employee DB
include __DIR__ . '/../../config/database/main.php';
$shiftConn = $conn; // Shift DB
require_once __DIR__ . '/../../app/Support/hr3_notifications.php'; // HR3 notifications (no database triggers)

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$accessScope = hr_view_scope('schedule.manage'); // from permissions: 'all', 'department' or 'own'
$employeeId  = $_SESSION['employee_id'] ?? null;

// Get manager department
$userDeptId = null;
if ($accessScope === 'department' && $employeeId) {
    $stmt = $empConn->prepare("
        SELECT department_id 
        FROM employees 
        WHERE employee_id = ?
        LIMIT 1
    ");
    $stmt->bind_param("s", $employeeId);
    $stmt->execute();
    $res = $stmt->get_result();
    if ($row = $res->fetch_assoc()) {
        $userDeptId = $row['department_id'];
    }
    $stmt->close();
}
$deptFilter = "";
if ($accessScope === 'department' && $userDeptId) {
    $deptFilter = " AND e.department_id = '".$empConn->real_escape_string($userDeptId)."' ";
}

$selfFilter = "";
if ($accessScope === 'own' && $employeeId) {
    $selfFilter = " AND r.employee_id = '".$shiftConn->real_escape_string($employeeId)."' ";
}
$requestedId = isset($_GET['id']) ? $shiftConn->real_escape_string($_GET['id']) : '';
$requestFilter = $requestedId !== '' ? " AND r.request_id = '".$requestedId."' " : "";

// Shift request rules: app/Support/hr3_shift_requests.php (swap needs the co-worker first, change of rest day,
// extra shift; approve only pending requests of your department, never your own; cancel instead of delete).
require_once __DIR__ . '/../../app/Support/hr3_shift_requests.php';
require_once __DIR__ . '/../../app/Support/form_token.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $result = null;
    if (!hr3_form_token_valid()) {
        $result = ['ok' => false, 'message' => 'This form expired. Refresh the page and try again.'];
    } elseif (isset($_POST['submit_request'])) {
        $result = hr3sr_file([
            'employee_id' => $accessScope !== 'own' ? (string) ($_POST['employee_id'] ?? $employeeId) : (string) $employeeId,
            'request_type' => (string) ($_POST['request_type'] ?? ''), 'request_date' => (string) ($_POST['request_date'] ?? ''),
            'other_date' => (string) ($_POST['other_date'] ?? ''), 'shift_id' => (string) ($_POST['shift_id'] ?? ''),
            'swap_employee_id' => (string) ($_POST['swap_employee_id'] ?? ''), 'notes' => (string) ($_POST['notes'] ?? ''),
        ]);
    } elseif (isset($_POST['approve_request']) || isset($_POST['reject_request'])) {
        $result = hr3sr_decide((string) ($_POST['request_id'] ?? ''), isset($_POST['approve_request']), (string) ($_POST['review_note'] ?? ''));
    } elseif (isset($_POST['peer_accept']) || isset($_POST['peer_decline'])) {
        $result = hr3sr_peer((string) ($_POST['request_id'] ?? ''), isset($_POST['peer_accept']));
    } elseif (isset($_POST['cancel_request']) || isset($_POST['delete_request'])) {
        // The old "delete" now cancels pending requests; decided ones stay for the record.
        $ids = (array) ($_POST['request_id'] ?? []);
        $done = 0;
        $last = '';
        foreach ($ids as $id) {
            $one = hr3sr_cancel((string) $id);
            $done += $one['ok'] ? 1 : 0;
            $last = $one['message'];
        }
        $result = ['ok' => $done > 0, 'message' => $done > 0 ? "$done request(s) cancelled." : ($last ?: 'Nothing was cancelled.')];
    }
    if ($result) {
        $_SESSION['flash_message'] = ($result['ok'] ? '✅ ' : '⚠️ ') . $result['message'];
        header("Location: " . $_SERVER['PHP_SELF']);
        exit;
    }
}

// Approved requests are applied when they are approved (reqshift_apply_to_schedule()), not on every page load.
// 2️⃣ Then fetch schedules to display
$schedulesResult = $shiftConn->query("
    SELECT * 
    FROM employee_schedules
    ORDER BY work_date, employee_id
");

// Build employee lookup from employee DB
$employeeLookup = [];
$empResult = $empConn->query("SELECT employee_id, CONCAT(first_name, ' ', last_name) AS fullname FROM employees");
while ($emp = $empResult->fetch_assoc()) {
    $employeeLookup[$emp['employee_id']] = $emp['fullname'];
}

// Fetch requests based on role
if ($accessScope === 'own') {
    // For employees: only show their own requests
    $requests = $shiftConn->query("
        SELECT 
            r.request_id,
            r.employee_id,
            r.shift_id,
            r.request_date,
            r.other_date,
            r.swap_employee_id,
            r.peer_status,
            r.review_note,
            r.notes,
            r.created_at,
            rt.type_name AS request_type,
            rs.status_name AS status,
            s.shift_code,
            s.name AS shift_name,
            s.start_time,
            s.end_time
        FROM employee_shift_requests r
        LEFT JOIN shifts s ON r.shift_id = s.shift_id
        LEFT JOIN request_types rt ON r.request_type_id = rt.type_id
        LEFT JOIN request_statuses rs ON r.status_id = rs.status_id
        WHERE r.employee_id = '" . $shiftConn->real_escape_string($employeeId) . "'
           OR r.swap_employee_id = '" . $shiftConn->real_escape_string($employeeId) . "'
        ORDER BY r.created_at DESC
    ");
} else {
    // For Admin/Manager: show filtered requests
    $requests = $shiftConn->query("
        SELECT 
            r.request_id,
            r.employee_id,
            r.shift_id,
            r.request_date,
            r.other_date,
            r.swap_employee_id,
            r.peer_status,
            r.review_note,
            r.notes,
            r.created_at,
            rt.type_name AS request_type,
            rs.status_name AS status,
            s.shift_code,
            s.name AS shift_name,
            s.start_time,
            s.end_time
        FROM employee_shift_requests r
        LEFT JOIN shifts s ON r.shift_id = s.shift_id
        LEFT JOIN request_types rt ON r.request_type_id = rt.type_id
        LEFT JOIN request_statuses rs ON r.status_id = rs.status_id
        LEFT JOIN employees e ON e.employee_id = r.employee_id
        WHERE 1=1
            $deptFilter
            $requestFilter
        ORDER BY r.created_at DESC
    ");
}

// Fetch employees for dropdown (Admin/Manager only)
if ($accessScope !== 'own') {
    $empSql = "
        SELECT employee_id, CONCAT(first_name,' ',last_name) AS fullname
        FROM employees
        WHERE 1=1
    ";
    
    if ($accessScope === 'department' && $userDeptId) {
        $empSql .= " AND department_id = '".$empConn->real_escape_string($userDeptId)."'";
    }
    
    $empSql .= " ORDER BY first_name, last_name";
    $employees = $empConn->query($empSql);
}

// Fetch shifts for dropdown
$shifts = $shiftConn->query("
    SELECT shift_id, shift_code, name, start_time, end_time 
    FROM shifts 
    WHERE is_active = 1
    ORDER BY start_time
");

// Fetch request types
$requestTypes = $shiftConn->query("SELECT type_name FROM request_types WHERE is_active = 1 ORDER BY type_name");

// Request Stats for Admin/Manager
if ($accessScope !== 'own') {
    // Approved
    $approvedRes = $shiftConn->query("
        SELECT COUNT(*) AS total 
        FROM employee_shift_requests r
        LEFT JOIN request_statuses rs ON r.status_id = rs.status_id
        WHERE rs.status_name = 'approved'
    ");
    $approvedCount = $approvedRes->fetch_assoc()['total'] ?? 0;

    // Rejected
    $rejectedRes = $shiftConn->query("
        SELECT COUNT(*) AS total 
        FROM employee_shift_requests r
        LEFT JOIN request_statuses rs ON r.status_id = rs.status_id
        WHERE rs.status_name = 'rejected'
    ");
    $rejectedCount = $rejectedRes->fetch_assoc()['total'] ?? 0;

    // Pending
    $pendingRes = $shiftConn->query("
        SELECT COUNT(*) AS total
        FROM employee_shift_requests r
        JOIN request_statuses rs ON r.status_id = rs.status_id
        JOIN employees e ON e.employee_id = r.employee_id
        WHERE rs.status_name = 'pending'
            $deptFilter
    ");
    $pendingCount = $pendingRes->fetch_assoc()['total'] ?? 0;
}
?>


<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Shift and Schedule | Request Shift</title>
  <script src="https://unpkg.com/lucide@latest"></script>
  <link rel="icon" type="image/png" href="../picture/logo2.png" />

  <script>
    document.addEventListener("DOMContentLoaded", function () {
      lucide.createIcons();
    });
  </script>
  <style>
    .shift-request-records { min-width: 0; }
    .shift-request-table td, .shift-request-table th { white-space: nowrap; vertical-align: top; }
    .shift-request-table .request-employee { min-width: 160px; white-space: normal; }
    .shift-request-table :is(.request-employee, .request-employee-heading) { position: sticky; left: 0; z-index: 1; background: var(--surface); box-shadow: 1px 0 0 var(--border); }
    .shift-request-table .request-employee-heading { z-index: 2; background: var(--surface-muted); }
    .shift-request-table .request-shift { min-width: 180px; white-space: normal; }
    .shift-request-table .request-notes { min-width: 180px; max-width: 260px; white-space: normal; overflow-wrap: anywhere; }
    .shift-request-table .request-type { white-space: normal; }
    .request-sub { display: block; font-size: 12px; color: var(--muted); }
    .request-note-input { width: 140px; }
    .shift-request-table .request-highlight > td { background: var(--warning-bg) !important; }
    .request-highlight { outline: 2px solid var(--warning-text); outline-offset: -2px; }
  </style>
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<?php include __DIR__ . '/../../resources/views/partials/assets.php'; ?>
<link rel="stylesheet" href="../assets/css/hr-modules.css">
</head>
<body class="h-screen overflow-hidden">

  <!-- FLEX LAYOUT: Sidebar + Main -->
  <div class="flex h-full">

    <!-- Sidebar -->
    <?php include __DIR__ . '/../../resources/views/layouts/sidebar.php'; ?>

    <!-- Main Content -->
    <div class="flex-1 flex flex-col overflow-y-auto">

      <!-- Main Top Header (inside content) -->
      <main class="p-6 space-y-4 hr-page">
        <!-- Header -->
        <div class="flex items-center justify-between border-b">
          <!-- Left: Title -->
          <h2 class="text-xl font-semibold text-gray-800 mt-4" id="main-content-title">Shift and Schedule | Request Shift</h2>

          <!-- Profile -->
          <?php include __DIR__ . '/../../resources/views/layouts/header.php'; ?>
        </div>

        <?php include __DIR__ . '/shiftnavbar.php'; ?>

<?php
$isApprover = $accessScope !== 'own';
$typeLabels = ['day_off' => 'Change of rest day', 'swap' => 'Swap with a co-worker', 'extra_shift' => 'Extra shift'];
$typeLabel = static fn ($t): string => $typeLabels[$t] ?? ucwords(str_replace('_', ' ', (string) $t));
$statusTone = ['pending' => ['Pending', 'hr-badge-warning'], 'approved' => ['Approved', 'hr-badge-success'],
               'rejected' => ['Rejected', 'hr-badge-danger'], 'cancelled' => ['Cancelled', 'hr-badge-neutral']];
$requestTypeRows = $shiftConn->query("SELECT type_name FROM request_types WHERE is_active = 1 ORDER BY type_name")->fetch_all(MYSQLI_ASSOC);
$shiftRows = $shiftConn->query("SELECT shift_id, shift_code, name, start_time, end_time FROM shifts WHERE is_active = 1 ORDER BY start_time")->fetch_all(MYSQLI_ASSOC);
$coworkers = hr_all("SELECT employee_id, CONCAT(first_name, ' ', last_name) AS name FROM employees
                     WHERE status IN (1, 2) AND department_id = (SELECT department_id FROM employees WHERE employee_id = ?) AND employee_id <> ?
                     ORDER BY first_name", [(string) $employeeId, (string) $employeeId]);
$requestRows = $requests ? $requests->fetch_all(MYSQLI_ASSOC) : [];
if (!$isApprover) {
    $pendingCount = $approvedCount = $rejectedCount = 0;
    foreach ($requestRows as $r) {
        $pendingCount += $r['status'] === 'pending' ? 1 : 0;
        $approvedCount += $r['status'] === 'approved' ? 1 : 0;
        $rejectedCount += $r['status'] === 'rejected' ? 1 : 0;
    }
}
$flash = $_SESSION['flash_message'] ?? '';
unset($_SESSION['flash_message']);
?>
        <?php if ($flash !== ''): $flashOk = str_starts_with($flash, '✅'); ?>
          <div class="hr-alert <?= $flashOk ? 'hr-alert-success' : 'hr-alert-warning' ?>"><?= htmlspecialchars(trim(preg_replace('/^(✅|⚠️)\s*/u', '', $flash))) ?></div>
        <?php endif; ?>

        <div class="hr-grid hr-grid-3">
          <div class="hr-stat"><div class="hr-stat-label">Pending</div><div class="hr-stat-value"><?= (int) $pendingCount ?></div><div class="hr-stat-note"><?= $isApprover ? 'Waiting for a decision' : 'Your requests in review' ?></div></div>
          <div class="hr-stat"><div class="hr-stat-label">Approved</div><div class="hr-stat-value"><?= (int) $approvedCount ?></div><div class="hr-stat-note">Applied to the schedule</div></div>
          <div class="hr-stat"><div class="hr-stat-label">Rejected</div><div class="hr-stat-value"><?= (int) $rejectedCount ?></div><div class="hr-stat-note">Kept for the record</div></div>
        </div>

        <section class="hr-card">
          <h3 class="hr-card-title">
            <span class="flex items-center gap-2"><i data-lucide="calendar-plus" class="w-5 h-5"></i> New shift request</span>
            <small>Swaps need the co-worker's OK first, then the manager's</small>
          </h3>
          <form method="post" class="hr-form">
            <?= hr3_form_token_field() ?>
            <div class="hr-form-row">
              <?php if ($isApprover): ?>
                <label class="hr-field"><span>Employee</span>
                  <select name="employee_id" required>
                    <option value="">Select employee</option>
                    <?php while ($e = $employees->fetch_assoc()): ?>
                      <option value="<?= htmlspecialchars($e['employee_id']) ?>"><?= htmlspecialchars($e['fullname']) ?></option>
                    <?php endwhile; ?>
                  </select>
                </label>
              <?php else: ?>
                <input type="hidden" name="employee_id" value="<?= htmlspecialchars((string) $employeeId) ?>">
              <?php endif; ?>
              <label class="hr-field"><span>Request date</span><input type="date" name="request_date" required></label>
              <label class="hr-field"><span>Request type</span>
                <select name="request_type" id="request_type" required onchange="toggleShiftSelect()">
                  <option value="">Select type</option>
                  <?php foreach ($requestTypeRows as $rt): ?>
                    <option value="<?= htmlspecialchars($rt['type_name']) ?>"><?= htmlspecialchars($typeLabel($rt['type_name'])) ?></option>
                  <?php endforeach; ?>
                </select>
              </label>
              <label class="hr-field" id="shift_select_wrapper"><span>Shift</span>
                <select name="shift_id">
                  <option value="">Select shift (if applicable)</option>
                  <?php foreach ($shiftRows as $sh): ?>
                    <option value="<?= htmlspecialchars($sh['shift_id']) ?>"><?= htmlspecialchars($sh['shift_code'] . ' – ' . $sh['name'] . ' (' . date('g:i A', strtotime($sh['start_time'])) . ' – ' . date('g:i A', strtotime($sh['end_time'])) . ')') ?></option>
                  <?php endforeach; ?>
                </select>
              </label>
              <label class="hr-field request-extra" data-for="day_off"><span>Work instead on (same week)</span>
                <input type="date" name="other_date" min="<?= date('Y-m-d') ?>">
                <small>To be absent without working another day, file leave instead.</small>
              </label>
              <label class="hr-field request-extra" data-for="swap"><span>Swap with</span>
                <select name="swap_employee_id">
                  <option value="">Select co-worker</option>
                  <?php foreach ($coworkers as $mate): ?>
                    <option value="<?= htmlspecialchars($mate['employee_id']) ?>"><?= htmlspecialchars($mate['name']) ?></option>
                  <?php endforeach; ?>
                </select>
                <small>Your co-worker accepts the swap first, then your manager approves it.</small>
              </label>
            </div>
            <label class="hr-field"><span>Notes</span><textarea name="notes" rows="2" placeholder="Reason or details for the approver"></textarea></label>
            <div class="hr-actions" style="justify-content: flex-end">
              <button type="submit" name="submit_request" class="ui-button ui-button-primary"><i data-lucide="send" class="w-4 h-4"></i> Submit request</button>
            </div>
          </form>
        </section>

        <section class="hr-card shift-request-records">
          <h3 class="hr-card-title" id="shift-requests-title">
            <span class="flex items-center gap-2"><i data-lucide="list-checks" class="w-5 h-5"></i> <?= $isApprover ? 'Submitted requests' : 'My shift requests' ?></span>
            <?php if ($isApprover): ?>
              <button id="bulkDeleteBtn" onclick="showDeleteModal()" class="ui-action ui-action-delete hidden" data-ui-action="delete" data-ui-action-variant="label" type="button"><i data-lucide="x-circle" aria-hidden="true"></i> Cancel selected</button>
            <?php endif; ?>
          </h3>

          <div class="ui-table-scroll" role="region" aria-labelledby="shift-requests-title" tabindex="0">
            <table class="shift-request-table ui-table w-full text-sm">
              <thead>
                <tr>
                  <?php if ($isApprover): ?><th style="width: 36px"><input type="checkbox" id="selectAll" onclick="toggleSelectAll(this)" aria-label="Select all shift requests"></th><?php endif; ?>
                  <th class="request-employee-heading">Employee</th>
                  <th>Request date</th>
                  <th>Type</th>
                  <th>Shift</th>
                  <th>Details</th>
                  <th>Status</th>
                  <th>Submitted</th>
                  <th class="ui-table-actions-heading">Actions</th>
                </tr>
              </thead>
              <tbody>
              <?php if (!$requestRows): ?>
                <?= hr_empty($isApprover ? 9 : 8, 'No requests submitted yet.') ?>
              <?php endif; ?>
              <?php foreach ($requestRows as $row):
                  $name = $employeeLookup[$row['employee_id']] ?? 'Unknown';
                  $isHighlighted = $requestedId && $row['request_id'] === $requestedId;
                  [$stLabel, $stTone] = $statusTone[$row['status']] ?? ['Unknown', 'hr-badge-neutral'];
                  $details = [];
                  if (!empty($row['other_date'])) $details[] = 'Works instead on ' . date('M j, Y', strtotime($row['other_date']));
                  if (!empty($row['swap_employee_id'])) $details[] = 'Swap with ' . ($employeeLookup[$row['swap_employee_id']] ?? 'co-worker') . ' (' . strtolower((string) $row['peer_status']) . ')';
                  if (!empty($row['notes'])) $details[] = $row['notes'];
                  $isMine = (string) $row['employee_id'] === (string) $employeeId;
                  $isPeer = (string) ($row['swap_employee_id'] ?? '') === (string) $employeeId;
                  $waitsForPeer = $row['request_type'] === 'swap' && $row['peer_status'] !== 'Accepted';
                  $canCancel = $row['status'] === 'pending' && ($isMine || $isApprover);
              ?>
                <tr class="<?= $isHighlighted ? 'request-highlight' : '' ?>">
                  <?php if ($isApprover): ?>
                    <td class="text-center">
                      <?php if ($row['status'] === 'pending'): ?>
                        <input type="checkbox" class="request_checkbox" value="<?= htmlspecialchars($row['request_id']) ?>" onchange="toggleBulkButton()" aria-label="Select request from <?= htmlspecialchars($name) ?>">
                      <?php endif; ?>
                    </td>
                  <?php endif; ?>
                  <td class="request-employee"><strong><?= htmlspecialchars($name) ?></strong></td>
                  <td><?= date('M j, Y', strtotime($row['request_date'])) ?><span class="request-sub"><?= date('l', strtotime($row['request_date'])) ?></span></td>
                  <td class="request-type"><?= htmlspecialchars($typeLabel($row['request_type'])) ?></td>
                  <td class="request-shift">
                    <?php if ($row['shift_id']): ?>
                      <strong><?= htmlspecialchars($row['shift_code']) ?></strong> <?= htmlspecialchars($row['shift_name']) ?>
                      <span class="request-sub"><?= date('g:i A', strtotime($row['start_time'])) ?> – <?= date('g:i A', strtotime($row['end_time'])) ?></span>
                    <?php else: ?><span class="hr-muted">—</span><?php endif; ?>
                  </td>
                  <td class="request-notes">
                    <?= $details ? htmlspecialchars(implode(' · ', $details)) : '<span class="hr-muted">—</span>' ?>
                    <?php if (!empty($row['review_note'])): ?><span class="request-sub"><i data-lucide="message-square" class="w-3 h-3 inline"></i> <?= htmlspecialchars($row['review_note']) ?></span><?php endif; ?>
                  </td>
                  <td><span class="hr-badge <?= $stTone ?>"><?= $stLabel ?></span></td>
                  <td class="text-xs" style="color: var(--muted)"><?= date('M j, Y', strtotime($row['created_at'])) ?><span class="request-sub"><?= date('g:i A', strtotime($row['created_at'])) ?></span></td>
                  <td class="request-actions">
                    <div class="ui-actions hr-actions">
                      <?php if ($row['status'] === 'pending' && $isPeer && $row['peer_status'] === 'Pending'): ?>
                        <form method="POST" class="hr-inline-form">
                          <?= hr3_form_token_field() ?>
                          <input type="hidden" name="request_id" value="<?= htmlspecialchars($row['request_id']) ?>">
                          <button type="submit" name="peer_accept" class="ui-action ui-action-approve">Accept swap</button>
                          <button type="submit" name="peer_decline" class="ui-action ui-action-reject">Decline</button>
                        </form>
                      <?php endif; ?>
                      <?php if ($row['status'] === 'pending' && $isApprover && !$isMine): ?>
                        <?php if ($waitsForPeer): ?>
                          <span class="hr-badge hr-badge-info">Waiting for co-worker</span>
                        <?php else: ?>
                          <form method="POST" class="hr-inline-form">
                            <?= hr3_form_token_field() ?>
                            <input type="hidden" name="request_id" value="<?= htmlspecialchars($row['request_id']) ?>">
                            <input type="text" name="review_note" maxlength="500" placeholder="Note (optional)" aria-label="Note for this decision" class="hr-input request-note-input">
                            <button type="submit" name="approve_request" class="ui-action ui-action-approve" title="Approve shift request"><i data-lucide="check" aria-hidden="true"></i> Approve</button>
                            <button type="submit" name="reject_request" class="ui-action ui-action-reject" title="Reject shift request"><i data-lucide="x" aria-hidden="true"></i> Reject</button>
                          </form>
                        <?php endif; ?>
                      <?php endif; ?>
                      <?php if ($canCancel): ?>
                        <form method="POST" class="hr-inline-form">
                          <?= hr3_form_token_field() ?>
                          <input type="hidden" name="request_id[]" value="<?= htmlspecialchars($row['request_id']) ?>">
                          <button type="submit" name="cancel_request" class="ui-action ui-action-delete" title="Cancel shift request"
                                  data-ui-confirm="Cancel this request?" data-ui-confirm-message="The pending request of <?= htmlspecialchars($name) ?> for <?= date('M j, Y', strtotime($row['request_date'])) ?> will be cancelled." data-ui-confirm-accept="Cancel request">Cancel</button>
                        </form>
                      <?php endif; ?>
                      <?php if (!$canCancel && !($row['status'] === 'pending' && $isPeer)): ?><span class="hr-muted">—</span><?php endif; ?>
                    </div>
                  </td>
                </tr>
              <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        </section>
      </main>
    </div>
  </div>

<!-- Bulk cancel confirmation -->
<div id="deleteModal" class="ui-modal fixed inset-0 flex items-center justify-center bg-black/50 hidden z-50 transition-opacity duration-300" data-ui-modal="" role="dialog" aria-modal="true" aria-labelledby="reqShift-deleteModal-title">
  <div id="deleteModalContent" class="ui-modal-panel bg-white rounded-lg shadow-xl w-96 p-6 transform transition-all duration-300 scale-95 opacity-0">
    <div class="flex items-center justify-center mb-4">
      <div class="bg-red-100 rounded-full p-3"><i data-lucide="x-circle" class="h-8 w-8 text-red-600"></i></div>
    </div>
    <h2 class="ui-modal-title text-xl font-bold text-center mb-2" id="reqShift-deleteModal-title">Cancel requests?</h2>
    <p id="deleteMessage" class="text-center text-gray-600 mb-6"></p>
    <form method="POST" id="bulkDeleteForm" class="flex justify-center space-x-3">
      <?= hr3_form_token_field() ?>
      <div id="bulkInputs"></div>
      <button type="button" onclick="closeDeleteModal()" class="ui-button ui-button-secondary px-6 py-2" data-ui-modal-close="" aria-label="Keep them">Keep them</button>
      <button type="submit" name="cancel_request" class="ui-button ui-button-danger px-6 py-2">Yes, cancel</button>
    </form>
  </div>
</div>

<script>
function toggleShiftSelect() {
    const type = document.getElementById('request_type').value;
    // Shift: for an extra shift, and for the day worked instead in a change of rest day.
    document.getElementById('shift_select_wrapper').style.display = (type === 'swap' || type === '') ? 'none' : '';
    document.querySelectorAll('.request-extra').forEach(el => { el.style.display = el.dataset.for === type ? '' : 'none'; });
}
toggleShiftSelect();

<?php if ($isApprover): ?>
function toggleSelectAll(source) {
    document.querySelectorAll('.request_checkbox').forEach(cb => cb.checked = source.checked);
    toggleBulkButton();
}
function toggleBulkButton() {
    const selected = document.querySelectorAll('.request_checkbox:checked').length;
    const btn = document.getElementById('bulkDeleteBtn');
    btn.classList.toggle('hidden', selected === 0);
    btn.lastChild.textContent = selected ? ` Cancel selected (${selected})` : ' Cancel selected';
}
function showDeleteModal() {
    const ids = Array.from(document.querySelectorAll('.request_checkbox:checked')).map(cb => cb.value);
    if (!ids.length) return;
    const box = document.getElementById('bulkInputs');
    box.innerHTML = '';
    ids.forEach(id => {
        const input = document.createElement('input');
        input.type = 'hidden'; input.name = 'request_id[]'; input.value = id;
        box.appendChild(input);
    });
    document.getElementById('deleteMessage').textContent = ids.length === 1
        ? 'The selected pending request will be cancelled. Decided requests are kept for the record.'
        : `The ${ids.length} selected pending requests will be cancelled. Decided requests are kept for the record.`;
    document.getElementById('deleteModal').classList.remove('hidden');
    setTimeout(() => {
        const c = document.getElementById('deleteModalContent');
        c.classList.remove('scale-95', 'opacity-0');
        c.classList.add('scale-100', 'opacity-100');
    }, 10);
}
function closeDeleteModal() {
    const c = document.getElementById('deleteModalContent');
    c.classList.remove('scale-100', 'opacity-100');
    c.classList.add('scale-95', 'opacity-0');
    document.getElementById('deleteModal').classList.add('hidden');
}
<?php endif; ?>
</script>

</body>
</html>
