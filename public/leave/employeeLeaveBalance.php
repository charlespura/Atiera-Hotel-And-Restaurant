<?php
require_once __DIR__ . '/../../bootstrap/app.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
error_reporting(E_ALL);

if (!isset($_SESSION['user_id'])) {
    header("Location: ../index.php");
    exit;
}

$accessScope = hr_view_scope('leave.approve'); // from permissions: 'all', 'department' or 'own'
$userId = $_SESSION['user_id'] ?? null;    // Logged-in user ID

$message = '';
$messageType = '';

include __DIR__ . '/../../config/database/employee.php';
$empConn = $conn;
include __DIR__ . '/../../config/database/main.php';
require_once __DIR__ . '/../../app/Support/hr3_notifications.php'; // HR3 notifications (no database triggers)
$shiftConn = $conn;

// ==========================
// Handle Edit / Update / Delete
// ==========================
// Balances are HR's (leave.balance.manage): never below the days already used, never in a closed year.
$canManageBalance = in_array(hr_scope('leave.balance.manage'), ['department', 'all'], true);
$balanceInScope = static function (?array $row): bool {
    return $row !== null && hr_can('leave.balance.manage', ['employee_id' => $row['employee_id'], 'department_id' => $row['department_id']]);
};
$balanceRow = static fn (int $id): ?array => hr3n_rows(hr3n_db('main'), 'SELECT b.employee_id, b.leave_type_id, b.year, b.total_days, b.used_days, b.closed_at, e.department_id
    FROM employee_leave_balance b JOIN employees e ON e.employee_id = b.employee_id WHERE b.id = ?', [$id])[0] ?? null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_balance']) && $canManageBalance) {
    $balance_id = intval($_POST['balance_id']);
    $total_days = round(max(0, (float) $_POST['total_days']), 2);

    $before = $balanceRow($balance_id);
    if (!$balanceInScope($before)) {
        $message = "Leave balance not found.";
        $messageType = "error";
    } elseif ($before['closed_at'] !== null) {
        $message = "The {$before['year']} leave year is closed: its balances can no longer change.";
        $messageType = "error";
    } elseif ($total_days < (float) $before['used_days']) {
        $message = "The total cannot be less than the " . (float) $before['used_days'] . " day(s) already used.";
        $messageType = "error";
    } else {
        $stmt = $shiftConn->prepare("UPDATE employee_leave_balance SET total_days=? WHERE id=?");
        $stmt->bind_param("di", $total_days, $balance_id);
        if ($stmt->execute()) {
            hr3_notify_leave_balance($before['employee_id'], $before['leave_type_id'], $before['total_days'], $total_days); // bell only
            hr3_audit('leave.balance.update', ['description' => 'Changed a leave balance from ' . (float) $before['total_days'] . ' to ' . $total_days . ' day(s)', 'details' => ['balance_id' => $balance_id, 'year' => $before['year']]]);
            $message = "Leave balance updated successfully!";
            $messageType = "success";
        } else {
            $message = "Error updating balance: " . $shiftConn->error;
            $messageType = "error";
        }
        $stmt->close();
    }
}

// A POST with the form token (app/Support/csrf_guard.php): a link can no longer delete.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_id']) && $canManageBalance) {
    $delete_id = intval($_POST['delete_id']);
    $row = $balanceRow($delete_id);
    // A balance that days were taken from is history: set it to what was used instead of deleting it.
    $stmt = $shiftConn->prepare("DELETE FROM employee_leave_balance WHERE id=? AND used_days = 0 AND closed_at IS NULL");
    $stmt->bind_param("i", $delete_id);
    if (!$balanceInScope($row)) {
        $message = "Leave balance not found.";
        $messageType = "error";
    } elseif ((float) $row['used_days'] > 0 || $row['closed_at'] !== null) {
        $message = "This balance was already used (or its year is closed), so it is kept. Lower the total to the days used instead.";
        $messageType = "error";
    } elseif ($stmt->execute()) {
        $message = "Leave balance deleted!";
        $messageType = "success";
    } else {
        $message = "Error deleting balance: " . $shiftConn->error;
        $messageType = "error";
    }
    $stmt->close();
}

// ==========================
// Fetch Employees & Leave Types
// ==========================
$employees = $empConn->query("SELECT employee_id, first_name, last_name FROM employees ORDER BY first_name")->fetch_all(MYSQLI_ASSOC);
$leaveTypes = $shiftConn->query("SELECT leave_type_id, leave_name FROM leave_types ORDER BY leave_name")->fetch_all(MYSQLI_ASSOC);

// ==========================
// Determine Manager Department
// ==========================
$userDeptId = null;
if ($accessScope === 'department') {
    $stmtDept = $shiftConn->prepare("SELECT department_id FROM employees WHERE user_id=? LIMIT 1");
    $stmtDept->bind_param("s", $userId);
    $stmtDept->execute();
    $resDept = $stmtDept->get_result();
    if ($rowDept = $resDept->fetch_assoc()) {
        $userDeptId = $rowDept['department_id'];
    }
    $stmtDept->close();
}

// ==========================
// Fetch Leave Balances
// ==========================
$sql = "
    SELECT elb.id AS balance_id, elb.employee_id, elb.year, e.first_name, e.last_name, lt.leave_name,
           elb.total_days, elb.used_days, (elb.total_days - elb.used_days) AS remaining_days, elb.carried_over, elb.converted_days, elb.closed_at
    FROM employee_leave_balance elb
    JOIN employees e ON elb.employee_id = e.employee_id
    JOIN leave_types lt ON elb.leave_type_id = lt.leave_type_id
    WHERE elb.year = " . (int) ($_GET['year'] ?? date('Y')) . "
";

// Apply department filter if Manager (department IDs are text, e.g. "demo-dept-kitchen":
// the old intval() turned them into 0 and showed the wrong rows).
if ($accessScope === 'department' && $userDeptId) {
    $sql .= " AND e.department_id = '" . $shiftConn->real_escape_string((string) $userDeptId) . "'";
}

$sql .= " ORDER BY e.first_name, lt.leave_name";

$balances = $shiftConn->query($sql)->fetch_all(MYSQLI_ASSOC);
?>



<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Leave | Employee Leave Balances</title>
  <script src="https://unpkg.com/lucide@latest"></script>
  <link rel="icon" type="image/png" href="../picture/logo2.png" />
  <script>document.addEventListener("DOMContentLoaded", () => lucide.createIcons());</script>
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<?php include __DIR__ . '/../../resources/views/partials/assets.php'; ?>
<link rel="stylesheet" href="../assets/css/hr-modules.css">
</head>

<body class="h-screen overflow-hidden">

<div class="flex h-full">
  <!-- Sidebar -->
  <?php include __DIR__ . '/../../resources/views/layouts/sidebar.php'; ?>

  <!-- Main -->

  <div class="flex-1 flex flex-col overflow-y-auto">
    <main class="p-6 space-y-4 hr-page">
      <div class="flex items-center justify-between border-b">
        <h2 class="text-xl font-semibold text-gray-800 mt-4" id="main-content-title">Leave Management | Employee Leave Balances</h2>
        <?php include __DIR__ . '/../../resources/views/layouts/header.php'; ?>
      </div>
      <?php include __DIR__ . '/leavenavbar.php'; ?>
<?php
$shownYear = (int) ($_GET['year'] ?? date('Y'));
$sumTotal = $sumUsed = 0.0;
$people = [];
foreach ($balances as $b) {
    $sumTotal += (float) $b['total_days'];
    $sumUsed += (float) $b['used_days'];
    $people[$b['first_name'] . ' ' . $b['last_name']] = true;
}
$fmt = static fn ($n): string => rtrim(rtrim(number_format((float) $n, 2), '0'), '.');
?>
<style>
  .lb-table td, .lb-table th { white-space: nowrap; vertical-align: middle; }
  .lb-employee { font-weight: 600; color: var(--text); }
  .lb-used { min-width: 150px; }
  .lb-used .hr-progress { margin-top: 6px; height: 6px; }
  .lb-used .is-high > span { background: var(--danger-text); }
  .lb-edit { display: inline-flex; gap: 6px; align-items: center; margin: 0; }
  .lb-edit input { width: 84px; min-height: 36px; padding: 6px 10px; border: 1px solid var(--border); border-radius: 8px; background: var(--surface); color: var(--text); }
  .lb-meta { display: block; font-size: 12px; color: var(--muted); }
  #balanceTable_wrapper .dataTables_filter input { min-height: 36px; }
</style>

<?php if ($message): ?>
  <div class="hr-alert <?= $messageType === 'success' ? 'hr-alert-success' : 'hr-alert-danger' ?>"><?= htmlspecialchars($message) ?></div>
<?php endif; ?>

<div class="hr-grid hr-grid-4">
  <div class="hr-stat"><div class="hr-stat-label">Employees</div><div class="hr-stat-value"><?= count($people) ?></div><div class="hr-stat-note">With a <?= $shownYear ?> balance</div></div>
  <div class="hr-stat"><div class="hr-stat-label">Days entitled</div><div class="hr-stat-value"><?= $fmt($sumTotal) ?></div><div class="hr-stat-note">Carried-over days included</div></div>
  <div class="hr-stat"><div class="hr-stat-label">Days used</div><div class="hr-stat-value"><?= $fmt($sumUsed) ?></div><div class="hr-stat-note"><?= $sumTotal > 0 ? round($sumUsed / $sumTotal * 100) : 0 ?>% of entitlement</div></div>
  <div class="hr-stat"><div class="hr-stat-label">Days remaining</div><div class="hr-stat-value"><?= $fmt($sumTotal - $sumUsed) ?></div><div class="hr-stat-note">Still available to file</div></div>
</div>

<section class="hr-card">
  <h3 class="hr-card-title">
    <span class="flex items-center gap-2"><i data-lucide="wallet-cards" class="w-5 h-5"></i> Leave Balances</span>
    <form method="GET" class="hr-inline-form">
      <label for="balanceYear" class="hr-muted">Year</label>
      <select id="balanceYear" name="year" class="hr-input" onchange="this.form.submit()">
        <?php foreach (range((int) date('Y') + 1, (int) date('Y') - 3) as $y): ?>
          <option value="<?= $y ?>"<?= $y === $shownYear ? ' selected' : '' ?>><?= $y ?></option>
        <?php endforeach; ?>
      </select>
    </form>
  </h3>
  <p class="hr-muted mb-4">Carried-over days are included in the total. A total can't go below the days already used, and a closed year can't change.</p>

<?php
// One row per employee; their balances open in a popup.
$byEmployee = [];
foreach ($balances as $b) {
    $id = (string) $b['employee_id'];
    $byEmployee[$id] ??= ['name' => $b['first_name'] . ' ' . $b['last_name'], 'rows' => [], 'total' => 0.0, 'used' => 0.0, 'over' => 0];
    $byEmployee[$id]['rows'][] = $b;
    $byEmployee[$id]['total'] += (float) $b['total_days'];
    $byEmployee[$id]['used'] += (float) $b['used_days'];
    $byEmployee[$id]['over'] += (float) $b['remaining_days'] < 0 ? 1 : 0;
}
$reopen = (string) ($_POST['open_employee'] ?? '');
?>
  <div class="ui-table-scroll">
    <table class="ui-table lb-table w-full text-sm" id="balanceTable">
      <thead>
        <tr><th>Employee</th><th class="hr-num">Leave types</th><th class="hr-num">Entitled</th><th>Used</th><th class="hr-num">Remaining</th><th class="ui-table-actions-heading">Actions</th></tr>
      </thead>
      <tbody>
      <?php foreach ($byEmployee as $empId => $emp):
          $left = $emp['total'] - $emp['used'];
          $pct = $emp['total'] > 0 ? min(100, round($emp['used'] / $emp['total'] * 100)) : 0; ?>
        <tr>
          <td class="lb-employee"><?= htmlspecialchars($emp['name']) ?>
            <?php if ($emp['over']): ?><span class="hr-badge hr-badge-danger" title="Leave types where more days were used than given"><?= $emp['over'] ?> overdrawn</span><?php endif; ?></td>
          <td class="hr-num"><?= count($emp['rows']) ?></td>
          <td class="hr-num" data-order="<?= $emp['total'] ?>"><?= $fmt($emp['total']) ?></td>
          <td class="lb-used" data-order="<?= $emp['used'] ?>">
            <?= $fmt($emp['used']) ?> <span class="hr-muted">of <?= $fmt($emp['total']) ?></span>
            <div class="hr-progress<?= $pct >= 90 ? ' is-high' : '' ?>"><span style="width: <?= $pct ?>%"></span></div>
          </td>
          <td class="hr-num" data-order="<?= $left ?>"><span class="hr-badge <?= $left <= 0 ? 'hr-badge-danger' : 'hr-badge-success' ?>"><?= $fmt($left) ?> days</span></td>
          <td><button type="button" class="ui-action ui-action-view" data-ui-action="view" onclick="openBalances('<?= htmlspecialchars($empId, ENT_QUOTES) ?>')"><i data-lucide="eye" aria-hidden="true"></i> View</button></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>

<!-- One employee's balances -->
<div id="balanceModal" class="ui-modal fixed inset-0 flex items-center justify-center bg-black/50 hidden z-50" role="dialog" aria-modal="true" style="z-index: 1000" aria-labelledby="balanceModalTitle" onclick="if (event.target === this) closeBalances()">
  <div class="ui-modal-panel ui-modal-panel-wide bg-white rounded-lg shadow-xl w-full p-6" style="max-height: 90vh; overflow-y: auto">
    <div class="ui-modal-header flex justify-between items-center mb-4">
      <h3 id="balanceModalTitle" class="ui-modal-title text-xl font-semibold"></h3>
      <button type="button" onclick="closeBalances()" class="ui-button ui-button-secondary" aria-label="Close dialog"><i data-lucide="x" class="w-4 h-4"></i></button>
    </div>
    <?php foreach ($byEmployee as $empId => $emp): ?>
    <div class="lb-panel hidden" data-employee="<?= htmlspecialchars($empId) ?>" data-name="<?= htmlspecialchars($emp['name']) ?>">
      <p class="hr-muted mb-3"><?= $shownYear ?> · <?= count($emp['rows']) ?> leave types · <?= $fmt($emp['used']) ?> of <?= $fmt($emp['total']) ?> days used</p>
      <div class="ui-table-scroll">
        <table class="ui-table lb-table w-full text-sm">
          <thead><tr><th>Leave type</th><th>Total days</th><th>Used</th><th class="hr-num">Remaining</th><th class="ui-table-actions-heading">Actions</th></tr></thead>
          <tbody>
          <?php foreach ($emp['rows'] as $b):
              $total = (float) $b['total_days']; $used = (float) $b['used_days']; $left = (float) $b['remaining_days'];
              $pct = $total > 0 ? min(100, round($used / $total * 100)) : 100; ?>
            <tr>
              <td><?= htmlspecialchars($b['leave_name']) ?>
                <?php if ((float) ($b['carried_over'] ?? 0) > 0): ?><span class="lb-meta">+<?= $fmt($b['carried_over']) ?> carried over</span><?php endif; ?>
                <?php if ($b['closed_at'] !== null): ?><span class="hr-badge hr-badge-neutral">Closed</span><?php endif; ?></td>
              <td>
                <?php if ($canManageBalance && $b['closed_at'] === null): ?>
                  <form method="POST" class="lb-edit">
                    <input type="number" name="total_days" value="<?= $total ?>" min="<?= $used ?>" step="0.5" required aria-label="Total days for <?= htmlspecialchars($b['leave_name']) ?>">
                    <input type="hidden" name="balance_id" value="<?= $b['balance_id'] ?>">
                    <input type="hidden" name="open_employee" value="<?= htmlspecialchars($empId) ?>">
                    <button type="submit" name="update_balance" class="ui-action ui-action-edit" data-ui-action="edit"><i data-lucide="save" aria-hidden="true"></i> Save</button>
                  </form>
                <?php else: ?><?= $fmt($total) ?><?php endif; ?>
              </td>
              <td class="lb-used"><?= $fmt($used) ?> <span class="hr-muted">of <?= $fmt($total) ?></span>
                <div class="hr-progress<?= $pct >= 90 ? ' is-high' : '' ?>"><span style="width: <?= $pct ?>%"></span></div></td>
              <td class="hr-num"><span class="hr-badge <?= $left <= 0 ? 'hr-badge-danger' : ($left < 2 ? 'hr-badge-warning' : 'hr-badge-success') ?>"><?= $fmt($left) ?> day<?= $left == 1 ? '' : 's' ?></span></td>
              <td>
                <?php if ($canManageBalance && $used == 0 && $b['closed_at'] === null): ?>
                  <form method="POST" class="hr-inline-form">
                    <input type="hidden" name="delete_id" value="<?= $b['balance_id'] ?>">
                    <input type="hidden" name="open_employee" value="<?= htmlspecialchars($empId) ?>">
                    <button type="submit" class="ui-action ui-action-delete ui-action-icon" data-ui-action="delete" title="Delete leave balance" aria-label="Delete leave balance"
                            data-ui-confirm="Delete this leave balance?"
                            data-ui-confirm-message="<?= htmlspecialchars($emp['name'] . ' – ' . $b['leave_name'] . ' (' . $b['year'] . '). No days were used from it, so it can be removed.') ?>"
                            data-ui-confirm-accept="Delete"><i data-lucide="trash-2" aria-hidden="true"></i></button>
                  </form>
                <?php else: ?><span class="hr-muted">—</span><?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
    <?php endforeach; ?>
  </div>
</div>

<link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/jquery.dataTables.min.css">
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
<script>
function openBalances(id) {
  const modal = document.getElementById('balanceModal');
  // Cover the whole window, not just the scrolling content area.
  if (modal.parentElement !== document.body) document.body.appendChild(modal);
  let name = '';
  modal.querySelectorAll('.lb-panel').forEach(p => {
    const on = p.dataset.employee === id;
    p.classList.toggle('hidden', !on);
    if (on) name = p.dataset.name;
  });
  document.getElementById('balanceModalTitle').textContent = name + ' – Leave balances';
  modal.classList.remove('hidden');
}
function closeBalances() { document.getElementById('balanceModal').classList.add('hidden'); }
document.addEventListener('keydown', e => { if (e.key === 'Escape') closeBalances(); });

$(function () {
  $('#balanceTable').DataTable({
    pageLength: 25,
    lengthMenu: [10, 25, 50, 100],
    order: [[0, 'asc']],
    columnDefs: [{ orderable: false, targets: 5 }],
    autoWidth: false,
    language: {
      search: 'Search:',
      lengthMenu: 'Show _MENU_ employees',
      info: 'Showing _START_ to _END_ of _TOTAL_ employees',
      emptyTable: 'No leave balances for this year.',
      paginate: { previous: 'Prev', next: 'Next' }
    }
  });
  if (window.lucide) lucide.createIcons();
  <?php if ($reopen !== '' && isset($byEmployee[$reopen])): ?>openBalances(<?= json_encode($reopen) ?>);<?php endif; ?>
});
</script>
    </main>
  </div>
</div>

</body>
</html>
