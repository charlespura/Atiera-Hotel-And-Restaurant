<?php
// /api/budget/summaryClaims.php
header('Content-Type: application/json');

include __DIR__ . '/../dbconnection/mainDb.php'; // must define $conn (mysqli)

// Validate input
$departmentCode = $_GET['department_code'] ?? '';
if ($departmentCode === '') {
    http_response_code(400);
    echo json_encode(['error' => 'department_code is required']);
    exit;
}

try {
    $sql = "
        SELECT period, currency, total_budget, allocated, spent, updated_at
        FROM department_budget_summary
        WHERE department_code = ?
        ORDER BY FIELD(period, 'monthly','quarterly','semi-annually','annually','yearly')
    ";

    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        throw new Exception('Prepare failed');
    }

    $stmt->bind_param('s', $departmentCode);
    $stmt->execute();

    $result = $stmt->get_result();
    $rows = $result->fetch_all(MYSQLI_ASSOC);

    if (!$rows) {
        echo json_encode([
            'department_code' => $departmentCode,
            'currency' => 'PHP',
            'periods' => [],
            'updated_at' => date('c')
        ]);
        exit;
    }

    $currency = $rows[0]['currency'] ?? 'PHP';
    $periods = [];

    foreach ($rows as $row) {
        $total = (float)$row['total_budget'];
        $spent = (float)$row['spent'];
        $allocated = (float)$row['allocated'];

        $periods[] = [
            'period' => $row['period'],
            'total_budget' => $total,
            'allocated' => $allocated,
            'spent' => $spent,
            'remaining' => $total - $spent
        ];
    }

    echo json_encode([
        'department_code' => $departmentCode,
        'currency' => $currency,
        'periods' => $periods,
        'updated_at' => date('c')
    ]);

    $stmt->close();

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => 'Server error']);
}
