<?php
// ================= CORS =================
header('Access-Control-Allow-Origin: *'); // Allow all origins (replace * with your frontend URL in production)
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

// Handle preflight OPTIONS request
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

// ================= DB CONNECTION =================
include __DIR__ . '/../dbconnection/mainDb.php'; // must define $conn (mysqli)

// ================= HELPER =================
function respond($data, $code = 200) {
    http_response_code($code);
    header('Content-Type: application/json');
    echo json_encode($data);
    exit;
}

// ================= GET =================
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $departmentCode = $_GET['department_code'] ?? '';
    if ($departmentCode === '') {
        respond(['error' => 'department_code is required'], 400);
    }

    $stmt = $conn->prepare("
        SELECT period, currency, total_budget, allocated, spent, updated_at
        FROM department_budget_summary
        WHERE department_code = ?
        ORDER BY FIELD(period, 'monthly','quarterly','semi-annually','annually','yearly')
    ");
    $stmt->bind_param('s', $departmentCode);
    $stmt->execute();
    $result = $stmt->get_result();
    $rows = $result->fetch_all(MYSQLI_ASSOC);

    $periods = [];
    $currency = 'PHP';

    foreach ($rows as $row) {
        $currency = $row['currency'] ?? 'PHP';
        $periods[] = [
            'period' => $row['period'],
            'total_budget' => (float)$row['total_budget'],
            'allocated' => (float)$row['allocated'],
            'spent' => (float)$row['spent'],
            'remaining' => (float)$row['total_budget'] - (float)$row['spent']
        ];
    }

    respond([
        'department_code' => $departmentCode,
        'currency' => $currency,
        'periods' => $periods,
        'updated_at' => date('c')
    ]);
}

// ================= POST / PUT =================
if ($_SERVER['REQUEST_METHOD'] === 'POST' || $_SERVER['REQUEST_METHOD'] === 'PUT') {
    $input = json_decode(file_get_contents('php://input'), true);
    $dept = $input['department_code'] ?? '';
    $period = $input['period'] ?? '';
    $total = isset($input['total_budget']) ? (float)$input['total_budget'] : 0;
    $allocated = isset($input['allocated']) ? (float)$input['allocated'] : 0;
    $spent = isset($input['spent']) ? (float)$input['spent'] : 0;

    if ($dept === '' || $period === '') {
        respond(['error' => 'department_code and period are required'], 400);
    }

    // Insert or update (UPSERT)
    $stmt = $conn->prepare("
        INSERT INTO department_budget_summary
        (department_code, period, total_budget, allocated, spent)
        VALUES (?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE
            total_budget = VALUES(total_budget),
            allocated = VALUES(allocated),
            spent = VALUES(spent),
            updated_at = CURRENT_TIMESTAMP
    ");
    $stmt->bind_param('ssddd', $dept, $period, $total, $allocated, $spent);
    $stmt->execute();

    respond(['success' => true, 'action' => 'created_or_updated']);
}

// ================= DELETE =================
if ($_SERVER['REQUEST_METHOD'] === 'DELETE') {
    $dept = $_GET['department_code'] ?? '';
    $period = $_GET['period'] ?? '';

    if ($dept === '' || $period === '') {
        respond(['error' => 'department_code and period are required'], 400);
    }

    $stmt = $conn->prepare("
        DELETE FROM department_budget_summary
        WHERE department_code = ? AND period = ?
    ");
    $stmt->bind_param('ss', $dept, $period);
    $stmt->execute();

    respond(['success' => true, 'action' => 'deleted']);
}

// ================= FALLBACK =================
respond(['error' => 'Method not allowed'], 405);
