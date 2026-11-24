<?php
require_once __DIR__ . '/../../app/Support/audit_request.php'; // audit trail
session_start();
error_reporting(E_ALL);

if (!isset($_SESSION['user_id'])) {
    exit;
}

$userId     = $_SESSION['user_id'];
$employeeId = $_SESSION['employee_id'] ?? null;
require_once __DIR__ . '/../../app/Support/rbac.php'; // hr3_role(): role from permissions
$roles      = hr3_role('claims');

// Include database connections properly
include __DIR__ . '/../../config/database/employee.php';
$empConn = $conn;  // Save employee DB connection

include __DIR__ . '/../../config/database/main.php';
$claimConn = $conn;  // Save main DB connection

$employeeDB = 'hr3_employeedbhr3';
$claimsDB   = 'hr3_maindbhr3';

$amounts_revealed = isset($_SESSION['amounts_revealed']) && $_SESSION['amounts_revealed'] === true;

// Get manager department if needed
$userDeptId = null;
if ($roles === 'Manager' && !empty($employeeId)) {
    $stmt = $empConn->prepare("SELECT department_id FROM employees WHERE employee_id = ?");
    if ($stmt) {
        $stmt->bind_param("s", $employeeId);
        $stmt->execute();
        $res = $stmt->get_result();
        if ($row = $res->fetch_assoc()) {
            $userDeptId = $row['department_id'];
        }
        $stmt->close();
    }
}

// Get all filters from POST
$filters = [
    'employee_name' => $_POST['employee_name'] ?? '',
    'reference_id'  => $_POST['reference_id'] ?? '',
    'department_id' => $_POST['department_id'] ?? '',
    'event_type'    => $_POST['event_type'] ?? '',
    'status'        => $_POST['status'] ?? '',
    'from_date'     => $_POST['from_date'] ?? '',
    'to_date'       => $_POST['to_date'] ?? '',
    'amount_range'  => $_POST['amount_range'] ?? '',
    'priority'      => $_POST['priority'] ?? '',
    'claim_age'     => $_POST['claim_age'] ?? '',
    'currency'      => $_POST['currency'] ?? '',
    'current_only'  => isset($_POST['current_only']) && $_POST['current_only'] == 'on'
];

// Build the query
$query = "
    SELECT 
        c.employee_id,
        CONCAT(e.first_name, ' ', e.last_name) AS employee_name,
        e.department_id,
        d.name AS department_name,
        COUNT(c.claim_id) AS total_claims,
        SUM(CASE WHEN c.status = 'Submitted' THEN 1 ELSE 0 END) AS pending_claims,
        SUM(CASE WHEN c.status = 'Approved' THEN 1 ELSE 0 END) AS approved_claims,
        SUM(CASE WHEN c.status = 'Paid' THEN 1 ELSE 0 END) AS paid_claims,
        SUM(CASE WHEN c.status = 'Rejected' THEN 1 ELSE 0 END) AS rejected_claims,
        SUM(CASE WHEN c.status = 'Cancelled' THEN 1 ELSE 0 END) AS cancelled_claims,
        SUM(CASE WHEN c.status = 'Initiated' THEN 1 ELSE 0 END) AS initiated_claims,
        IFNULL(SUM(c.total_amount), 0) AS total_amount
    FROM {$claimsDB}.claims c
    JOIN {$employeeDB}.employees e ON e.employee_id = c.employee_id
    LEFT JOIN {$employeeDB}.departments d ON e.department_id = d.department_id
    WHERE 1=1
";

$params = [];
$types  = "";

// Role-based restrictions
if ($roles === 'Manager') {
    if (empty($userDeptId)) {
        $query .= " AND 1=0 ";
    } else {
        $query .= " AND e.department_id = ?";
        $params[] = $userDeptId;
        $types .= "i";
    }
} elseif ($roles === 'Employee') {
    $query .= " AND c.employee_id = ?";
    $params[] = $employeeId;
    $types .= "s";
}

// Apply filters
if (!empty($filters['employee_name'])) {
    $query .= " AND CONCAT(e.first_name, ' ', e.last_name) LIKE ?";
    $params[] = "%" . $filters['employee_name'] . "%";
    $types .= "s";
}

if (!empty($filters['reference_id'])) {
    $query .= " AND c.reference_id LIKE ?";
    $params[] = "%" . $filters['reference_id'] . "%";
    $types .= "s";
}

if (!empty($filters['department_id'])) {
    $query .= " AND e.department_id = ?";
    $params[] = $filters['department_id'];
    $types .= "i";
}

if (!empty($filters['event_type'])) {
    $query .= " AND c.event_type_id IN (SELECT event_type_id FROM {$claimsDB}.claim_event_types WHERE event_name = ?)";
    $params[] = $filters['event_type'];
    $types .= "s";
}

if (!empty($filters['status'])) {
    $query .= " AND c.status = ?";
    $params[] = $filters['status'];
    $types .= "s";
}

if (!empty($filters['from_date'])) {
    $query .= " AND DATE(c.created_at) >= ?";
    $params[] = $filters['from_date'];
    $types .= "s";
}

if (!empty($filters['to_date'])) {
    $query .= " AND DATE(c.created_at) <= ?";
    $params[] = $filters['to_date'];
    $types .= "s";
}

if (!empty($filters['currency'])) {
    $query .= " AND c.currency_code = ?";
    $params[] = $filters['currency'];
    $types .= "s";
}

// Handle amount range filter
if (!empty($filters['amount_range'])) {
    switch($filters['amount_range']) {
        case '0-1000':
            $query .= " AND c.total_amount BETWEEN 0 AND 1000";
            break;
        case '1000-5000':
            $query .= " AND c.total_amount BETWEEN 1000 AND 5000";
            break;
        case '5000-10000':
            $query .= " AND c.total_amount BETWEEN 5000 AND 10000";
            break;
        case '10000-50000':
            $query .= " AND c.total_amount BETWEEN 10000 AND 50000";
            break;
        case '50000+':
            $query .= " AND c.total_amount > 50000";
            break;
    }
}

// Handle claim age filter
if (!empty($filters['claim_age'])) {
    $today = date('Y-m-d');
    switch($filters['claim_age']) {
        case 'today':
            $query .= " AND DATE(c.created_at) = '$today'";
            break;
        case 'week':
            $weekStart = date('Y-m-d', strtotime('monday this week'));
            $query .= " AND DATE(c.created_at) >= '$weekStart'";
            break;
        case 'month':
            $monthStart = date('Y-m-01');
            $query .= " AND DATE(c.created_at) >= '$monthStart'";
            break;
        case 'quarter':
            $quarterStart = date('Y-m-d', strtotime('first day of this quarter'));
            $query .= " AND DATE(c.created_at) >= '$quarterStart'";
            break;
        case 'year':
            $yearStart = date('Y-01-01');
            $query .= " AND DATE(c.created_at) >= '$yearStart'";
            break;
    }
}

if ($filters['current_only']) {
    $query .= " AND e.status = 'Active'";
}

$query .= " GROUP BY c.employee_id ORDER BY employee_name";

// Prepare and execute the query
$stmt = $claimConn->prepare($query);
if (!$stmt) {
    echo '<tr><td colspan="11" class="px-3 py-4 text-center text-red-600">Database error: ' . htmlspecialchars($claimConn->error) . '</td></tr>';
    exit;
}

if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$result = $stmt->get_result();

  {
    // We have results - loop through them
    while ($emp = $result->fetch_assoc()):
        // Ensure all numeric fields have default values
        $emp['total_claims'] = $emp['total_claims'] ?? 0;
        $emp['initiated_claims'] = $emp['initiated_claims'] ?? 0;
        $emp['pending_claims'] = $emp['pending_claims'] ?? 0;
        $emp['approved_claims'] = $emp['approved_claims'] ?? 0;
        $emp['paid_claims'] = $emp['paid_claims'] ?? 0;
        $emp['rejected_claims'] = $emp['rejected_claims'] ?? 0;
        $emp['cancelled_claims'] = $emp['cancelled_claims'] ?? 0;
        $emp['total_amount'] = $emp['total_amount'] ?? 0;
?>
<tr class="hover:bg-gray-50 transition-colors employee-card">
    <td class="px-3 py-2 whitespace-nowrap font-medium"><?= htmlspecialchars($emp['employee_name'] ?? '-') ?></td>
    <td class="px-3 py-2 whitespace-nowrap"><?= htmlspecialchars($emp['department_name'] ?? '-') ?></td>
    <td class="px-3 py-2 text-center"><?= $emp['total_claims'] ?></td>
    <td class="px-3 py-2 text-center text-blue-600"><?= $emp['initiated_claims'] ?></td>
    <td class="px-3 py-2 text-center text-yellow-600"><?= $emp['pending_claims'] ?></td>
    <td class="px-3 py-2 text-center text-green-600"><?= $emp['approved_claims'] ?></td>
    <td class="px-3 py-2 text-center text-teal-600"><?= $emp['paid_claims'] ?></td>
    <td class="px-3 py-2 text-center text-red-600"><?= $emp['rejected_claims'] ?></td>
    <td class="px-3 py-2 text-center text-gray-600"><?= $emp['cancelled_claims'] ?></td>
    <td class="px-3 py-2 text-right whitespace-nowrap">
        <div class="masked-amount-wrapper" data-employee-id="<?= $emp['employee_id'] ?>" data-amount="<?= $emp['total_amount'] ?>" data-currency="">
            <?php if ($amounts_revealed): ?>
                <span class="revealed-amount">
                    <i data-lucide="eye" class="inline-block w-4 h-4 mr-1"></i>
                    <?= number_format($emp['total_amount'], 2) ?>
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
        <a href="employee_claims_detail.php?employee_id=<?= urlencode($emp['employee_id']) ?>" 
           class="text-blue-600 hover:underline font-medium">View Claims</a>
    </td>
</tr>
<?php 
    endwhile;
}

$stmt->close();
$claimConn->close();
$empConn->close();
?>