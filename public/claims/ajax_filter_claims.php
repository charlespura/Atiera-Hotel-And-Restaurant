<?php
require_once __DIR__ . '/../../app/Support/audit_request.php'; // audit trail
session_start();
require_once __DIR__ . '/../../app/Support/db.php';
error_reporting(E_ALL);

// ==========================
// AUTH
// ==========================
if (!isset($_SESSION['user_id'])) {
    exit;
}

$userId     = $_SESSION['user_id'];
$employeeId = $_SESSION['employee_id'] ?? null;
require_once __DIR__ . '/../../app/Support/rbac.php'; // hr_view_scope(): access from permissions
$accessScope = hr_view_scope('claims.approve'); // from permissions: 'all', 'department' or 'own'

// Check if amounts are revealed globally
$amounts_revealed = isset($_SESSION['amounts_revealed']) && $_SESSION['amounts_revealed'] === true;


// ==========================
// GET MANAGER DEPARTMENT
// ==========================
$userDeptId = null;

if ($accessScope === 'department' && !empty($employeeId)) {
    $userDeptId = hr_val("SELECT department_id FROM employees WHERE employee_id = ? LIMIT 1", [(string) $employeeId]);
}

// ==========================
// FILTERS
// ==========================
$filters = [
    'employee_name' => $_POST['employee_name'] ?? '',
    'reference_id'  => $_POST['reference_id'] ?? '',
    'event_type'    => $_POST['event_type'] ?? '',
    'status'        => $_POST['status'] ?? '',
    'from_date'     => $_POST['from_date'] ?? '',
    'to_date'       => $_POST['to_date'] ?? '',
];

// ==========================
// EVENT TYPES CHECK
// ==========================
$hasEventTypes = (bool) hr_all("SHOW TABLES LIKE 'claim_event_types'");

$eventSelect = $hasEventTypes ? "et.event_name AS event_name" : "'General' AS event_name";
$eventColumn = $hasEventTypes ? "et.event_name" : "c.event_type_id";
$eventJoin   = $hasEventTypes
    ? "LEFT JOIN claim_event_types et ON c.event_type_id = et.event_type_id"
    : "";

// ==========================
// BASE QUERY
// ==========================
$query = "
    SELECT 
        c.claim_id,
        c.reference_id,
        c.employee_id,
        $eventSelect,
        c.currency_code,
        DATE(c.created_at) AS submitted_date,
        c.status,
        c.total_amount,
        CONCAT(e.first_name, ' ', e.last_name) AS employee_name
    FROM claims c
    JOIN employees e ON c.employee_id = e.employee_id
    $eventJoin
    WHERE 1=1
";

$params = [];

// ==========================
// ROLE-BASED ACCESS CONTROL
// ==========================
if ($accessScope === 'department') {
    if (empty($userDeptId)) {
        $query .= " AND 1=0 ";
    } else {
        $query .= " AND e.department_id = ?";
        $params[] = (string) $userDeptId; // department IDs are text
    }
} elseif ($accessScope === 'own') {
    $query .= " AND c.employee_id = ?";
    $params[] = (string) $employeeId;
}
// Admin → no restriction

// ==========================
// APPLY FILTERS
// ==========================
if (!empty($filters['employee_name'])) {
    $query .= " AND CONCAT(e.first_name, ' ', e.last_name) LIKE ?";
    $params[] = "%" . $filters['employee_name'] . "%";
}

if (!empty($filters['reference_id'])) {
    $query .= " AND c.reference_id LIKE ?";
    $params[] = "%" . $filters['reference_id'] . "%";
}

if (!empty($filters['event_type'])) {
    $query .= " AND $eventColumn = ?";
    $params[] = $filters['event_type'];
}

if (!empty($filters['status'])) {
    $query .= " AND c.status = ?";
    $params[] = $filters['status'];
}

if (!empty($filters['from_date'])) {
    $query .= " AND DATE(c.created_at) >= ?";
    $params[] = $filters['from_date'];
}

if (!empty($filters['to_date'])) {
    $query .= " AND DATE(c.created_at) <= ?";
    $params[] = $filters['to_date'];
}

$query .= " ORDER BY c.created_at DESC";

// ==========================
// EXECUTE
// ==========================
$claimRows = hr_all($query, $params);

// ==========================
// OUTPUT HTML ROWS WITH MASKING
// ==========================
// if ($result->num_rows === 0) {
//     echo '<tr><td colspan="8" class="px-3 py-4 text-center text-gray-500">No claims found.</td></tr>';
// }

foreach ($claimRows as $row):
    $status = htmlspecialchars($row['status'] ?? '');
    $statusClass = match(strtolower($status)) {
        'approved'  => 'bg-green-100 text-green-700',
        'submitted' => 'bg-blue-100 text-blue-700',
        'pending'   => 'bg-yellow-100 text-yellow-700',
        'rejected'  => 'bg-red-100 text-red-700',
        'cancelled' => 'bg-purple-100 text-purple-700',
        'paid'      => 'bg-teal-100 text-teal-700',
        default     => 'bg-gray-100 text-gray-700'
    };
    
    $claim_id = $row['claim_id'] ?? 0;
    $amount = $row['total_amount'] ?? 0;
    $currency = htmlspecialchars($row['currency_code'] ?? '');
    $formatted_amount = number_format($amount, 2);
?>
<tr class="hover:bg-gray-50 transition-colors">
    <td class="px-3 py-2 whitespace-nowrap"><?= htmlspecialchars($row['reference_id'] ?? '-') ?></td>
    <td class="px-3 py-2 whitespace-nowrap"><?= htmlspecialchars($row['employee_name'] ?? '-') ?></td>
    <td class="px-3 py-2 whitespace-nowrap"><?= htmlspecialchars($row['event_name'] ?? '-') ?></td>
    <td class="px-3 py-2 whitespace-nowrap"><?= htmlspecialchars($row['currency_code'] ?? '-') ?></td>
    <td class="px-3 py-2 whitespace-nowrap"><?= htmlspecialchars($row['submitted_date'] ?? '-') ?></td>
    <td class="px-3 py-2 whitespace-nowrap">
        <span class="px-2 py-1 rounded-full text-xs font-medium <?= $statusClass ?>">
            <?= $status ?: '-' ?>
        </span>
    </td>
    <td class="px-3 py-2 text-right whitespace-nowrap">
        <div class="masked-amount-wrapper" data-claim-id="<?= $claim_id ?>" data-amount="<?= $amount ?>" data-currency="<?= $currency ?>">
            <?php if ($amounts_revealed): ?>
                <span class="revealed-amount">
                    <i data-lucide="eye" class="inline-block w-4 h-4 mr-1"></i>
                    <?= $currency ? $currency . ' ' : '' ?><?= $formatted_amount ?>
                </span>
            <?php else: ?>
                <span class="masked-amount">
                    <i data-lucide="eye-off" class="inline-block w-4 h-4"></i>
                    ****
                </span>
            <?php endif; ?>
        </div>
    </td>
    <td class="px-3 py-2 text-center whitespace-nowrap">
        <a href="claims.php?claim_id=<?= $claim_id ?>" 
           class="text-blue-600 hover:underline font-medium">View</a>
    </td>
</tr>
<?php 
endforeach;
?>