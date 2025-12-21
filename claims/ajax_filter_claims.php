<?php
include __DIR__ . '/../dbconnection/dbEmployee.php';
$empConn = $conn;

include __DIR__ . '/../dbconnection/mainDb.php';
$claimConn = $conn;

$employeeDB = 'hr3_employeedbhr3';
$claimsDB   = 'hr3_maindbhr3';

// --- Filters from POST ---
$filters = [
    'employee_name' => $_POST['employee_name'] ?? '',
    'reference_id'  => $_POST['reference_id'] ?? '',
    'event_type'    => $_POST['event_type'] ?? '',
    'status'        => $_POST['status'] ?? '',
    'from_date'     => $_POST['from_date'] ?? '',
    'to_date'       => $_POST['to_date'] ?? '',
];

// --- Check if event_types table exists ---
$eventTypesCheck = $claimConn->query("SHOW TABLES LIKE 'claim_event_types'");
$hasEventTypes = $eventTypesCheck && $eventTypesCheck->num_rows > 0;

// --- Select Columns ---
$eventSelect = $hasEventTypes ? "et.event_name AS event_name" : "c.event_type_id AS event_name";
$eventColumn = $hasEventTypes ? "et.event_name" : "c.event_type_id";
$eventJoin = $hasEventTypes ? "LEFT JOIN {$claimsDB}.claim_event_types et ON c.event_type_id = et.event_type_id" : "";

// --- Base Query ---
$query = "
    SELECT 
        c.claim_id,
        c.reference_id,
        c.employee_id,
        $eventSelect,
        c.currency_code,
        c.created_at AS submitted_date,
        c.status,
        c.total_amount,
        CONCAT(e.first_name, ' ', e.last_name) AS employee_name
    FROM {$claimsDB}.claims c
    JOIN {$employeeDB}.employees e ON c.employee_id = e.employee_id
    $eventJoin
    WHERE 1
";

$params = [];
$types  = "";

// --- Apply Filters ---
if ($filters['employee_name']) {
    $query .= " AND CONCAT(e.first_name, ' ', e.last_name) LIKE ?";
    $params[] = "%".$filters['employee_name']."%";
    $types .= "s";
}
if ($filters['reference_id']) {
    $query .= " AND c.reference_id LIKE ?";
    $params[] = "%".$filters['reference_id']."%";
    $types .= "s";
}
if ($filters['event_type']) {
    $query .= " AND $eventColumn LIKE ?";
    $params[] = "%".$filters['event_type']."%";
    $types .= "s";
}
if ($filters['status']) {
    $query .= " AND c.status = ?";
    $params[] = $filters['status'];
    $types .= "s";
}
if ($filters['from_date']) {
    $query .= " AND DATE(c.created_at) >= ?";
    $params[] = $filters['from_date'];
    $types .= "s";
}
if ($filters['to_date']) {
    $query .= " AND DATE(c.created_at) <= ?";
    $params[] = $filters['to_date'];
    $types .= "s";
}

$query .= " ORDER BY c.created_at DESC";

// --- Prepare and Execute ---
$stmt = $claimConn->prepare($query);
if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$result = $stmt->get_result();

// --- Handle No Results ---
if ($result->num_rows === 0) {
    echo "<tr><td colspan='8' class='text-center text-gray-500 py-4'>No records found</td></tr>";
    exit;
}

// --- Output Rows ---
while ($row = $result->fetch_assoc()):
    $status = strtolower($row['status']);
    $statusColor = match($status) {
        'approved'  => 'bg-green-100 text-green-700',
        'submitted' => 'bg-blue-100 text-blue-700',
        'pending'   => 'bg-yellow-100 text-yellow-700',
        'rejected'  => 'bg-red-100 text-red-700',
        'cancelled' => 'bg-purple-100 text-purple-700',
        default     => 'bg-gray-100 text-gray-700'
    };
?>
<tr class="border-t hover:bg-gray-50 transition-colors">
    <td><?= htmlspecialchars($row['reference_id'] ?? '-') ?></td>
    <td><?= htmlspecialchars($row['employee_name'] ?? '-') ?></td>
    <td><?= htmlspecialchars($row['event_name'] ?? '-') ?></td>
    <td><?= htmlspecialchars($row['currency_code'] ?? '-') ?></td>
    <td><?= htmlspecialchars($row['submitted_date'] ?? '-') ?></td>
    <td>
        <span class="px-2 py-1 rounded-full text-xs font-medium <?= $statusColor ?>">
            <?= htmlspecialchars($row['status'] ?? '-') ?>
        </span>
    </td>
    <td><?= number_format($row['total_amount'] ?? 0, 2) ?></td>
    <td class="text-center">
        <a href="claims.php?claim_id=<?= $row['claim_id'] ?>" 
           class="text-blue-600 hover:underline font-medium">View Details</a>
    </td>
</tr>
<?php endwhile; ?>
