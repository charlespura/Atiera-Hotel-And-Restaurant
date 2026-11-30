<?php
require_once __DIR__ . '/../../app/Support/audit_request.php'; // audit trail
session_start();
require_once __DIR__ . '/../../app/Support/page_access.php'; // RBAC page gate (endpoint without the bootstrap)
hr_enforce_page_access();
error_reporting(E_ALL);

if (!isset($_SESSION['user_id'])) {
    header("Location: ../index.php");
    exit;
}

include __DIR__ . '/../../config/database/employee.php';
$empConn = $conn; // the queries below use $empConn; it was never assigned
include __DIR__ . '/../../config/database/main.php';

$userId = $_SESSION['user_id'];
$employeeId = $_SESSION['employee_id'] ?? null;
$accessScope = hr_view_scope('claims.approve'); // from permissions: 'all', 'department' or 'own'

// Get all employees with their claim statistics
$query = "
    SELECT 
        e.employee_id,
        CONCAT(e.first_name, ' ', e.last_name) AS employee_name,
        e.department_id,
        d.name AS department_name,
        COUNT(c.claim_id) AS total_claims,
        SUM(CASE WHEN c.status IN ('Submitted', 'Endorsed') THEN 1 ELSE 0 END) AS pending_claims,
        SUM(CASE WHEN c.status = 'Approved' THEN 1 ELSE 0 END) AS approved_claims,
        SUM(CASE WHEN c.status = 'Paid' THEN 1 ELSE 0 END) AS paid_claims,
        SUM(CASE WHEN c.status = 'Rejected' THEN 1 ELSE 0 END) AS rejected_claims,
        IFNULL(SUM(c.total_amount), 0) AS total_amount
    FROM employees e
    LEFT JOIN departments d ON e.department_id = d.department_id
    LEFT JOIN claims c ON e.employee_id = c.employee_id
    WHERE e.status IN (1, 2) -- status is numeric: 1 Active, 2 On Leave
";

$params = [];
$types = "";

// Role-based restrictions
if ($accessScope === 'department') {
    // Get manager's department
    $deptStmt = $empConn->prepare("SELECT department_id FROM employees WHERE employee_id = ?");
    $deptStmt->bind_param("s", $employeeId);
    $deptStmt->execute();
    $deptResult = $deptStmt->get_result();
    $deptRow = $deptResult->fetch_assoc();
    $deptStmt->close();
    
    if ($deptRow) {
        $query .= " AND e.department_id = ?";
        $params[] = $deptRow['department_id'];
        $types .= "s"; // department IDs are text
    } else {
        $query .= " AND 1=0";
    }
} elseif ($accessScope === 'own') {
    $query .= " AND e.employee_id = ?";
    $params[] = $employeeId;
    $types .= "s";
}

$query .= " GROUP BY e.employee_id ORDER BY employee_name";

$stmt = $empConn->prepare($query);
if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$result = $stmt->get_result();
$employees = $result->fetch_all(MYSQLI_ASSOC);
$stmt->close();
?>


<!DOCTYPE html>
<html>
<head>
    <title>Employee Claims List</title>
    <!-- Include your CSS and JS here -->
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<?php include __DIR__ . '/../../resources/views/partials/assets.php'; ?>
</head>
<body>
    <div class="p-6">
        <h2 class="text-2xl font-bold mb-6">Employees with Claims</h2>
        
        <div class="grid grid-cols-1 gap-4">
            <?php foreach ($employees as $employee): ?>
            <div class="bg-white rounded-lg shadow hover:shadow-lg transition-shadow">
                <a href="employee_claims_detail.php?employee_id=<?= $employee['employee_id'] ?>" class="block p-6">
                    <div class="flex justify-between items-center">
                        <div>
                            <h3 class="text-xl font-semibold text-blue-600"><?= htmlspecialchars($employee['employee_name']) ?></h3>
                            <p class="text-sm text-gray-600"><?= htmlspecialchars($employee['department_name'] ?? 'No Department') ?></p>
                        </div>
                        <div class="text-right">
                            <span class="text-2xl font-bold"><?= $employee['total_claims'] ?></span>
                            <span class="text-gray-600">Total Claims</span>
                        </div>
                    </div>
                    
                    <div class="grid grid-cols-5 gap-4 mt-4 text-center">
                        <div>
                            <div class="text-yellow-600 font-bold"><?= $employee['pending_claims'] ?></div>
                            <div class="text-xs text-gray-600">Pending</div>
                        </div>
                        <div>
                            <div class="text-green-600 font-bold"><?= $employee['approved_claims'] ?></div>
                            <div class="text-xs text-gray-600">Approved</div>
                        </div>
                        <div>
                            <div class="text-teal-600 font-bold"><?= $employee['paid_claims'] ?></div>
                            <div class="text-xs text-gray-600">Paid</div>
                        </div>
                        <div>
                            <div class="text-red-600 font-bold"><?= $employee['rejected_claims'] ?></div>
                            <div class="text-xs text-gray-600">Rejected</div>
                        </div>
                        <div>
                            <div class="text-purple-600 font-bold">$<?= number_format($employee['total_amount'], 2) ?></div>
                            <div class="text-xs text-gray-600">Total Amount</div>
                        </div>
                    </div>
                </a>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
</body>
</html>