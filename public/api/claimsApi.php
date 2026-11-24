<?php
require_once __DIR__ . '/../../app/Support/audit_request.php'; // audit trail
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");

// Handle preflight CORS
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

// Enable error reporting
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

header("Content-Type: application/json");

// --- Include heartbeat ---
require_once __DIR__ . '/../../config/heartbeatApi.php';

// --- Update heartbeat ---
updateApiHeartbeat('claimsApi.php');

// --- Include DB connections ---
include __DIR__ . '/../../config/database/employee.php';
$empConn = $conn;

include __DIR__ . '/../../config/database/main.php';
$claimConn = $conn;


// --- GET: Fetch all claims with attachments ---
if ($_SERVER['REQUEST_METHOD'] === 'GET') {

    // Optional filters
    $employee_id  = $_GET['employee_id'] ?? '';
    $reference_id = $_GET['reference_id'] ?? '';
    $status       = $_GET['status'] ?? '';
    $event_type   = $_GET['event_type'] ?? '';
    $from_date    = $_GET['from_date'] ?? '';
    $to_date      = $_GET['to_date'] ?? '';

    $sql = "
        SELECT 
            c.claim_id,
            c.reference_id,
            c.employee_id,
            CONCAT(e.first_name, ' ', e.last_name) AS employee_name,
            c.event_type_id,
            c.status,
            c.currency_code,
            c.remarks,
            c.total_amount,
            c.cancelled_by,
            c.cancelled_reason,
            c.cancelled_at,
            c.created_at,
            c.updated_at
        FROM claims c
        JOIN hr3_employeedbhr3.employees e ON e.employee_id = c.employee_id
        WHERE 1=1
    ";

    $params = [];
    $types = '';

    if ($employee_id !== '') {
        $sql .= " AND c.employee_id = ?";
        $params[] = $employee_id;
        $types .= 's';
    }
    if ($reference_id !== '') {
        $sql .= " AND c.reference_id LIKE ?";
        $params[] = "%$reference_id%";
        $types .= 's';
    }
    if ($status !== '') {
        $sql .= " AND c.status = ?";
        $params[] = $status;
        $types .= 's';
    }
    if ($event_type !== '') {
        $sql .= " AND c.event_type_id = ?";
        $params[] = $event_type;
        $types .= 's';
    }
    if ($from_date !== '') {
        $sql .= " AND DATE(c.created_at) >= ?";
        $params[] = $from_date;
        $types .= 's';
    }
    if ($to_date !== '') {
        $sql .= " AND DATE(c.created_at) <= ?";
        $params[] = $to_date;
        $types .= 's';
    }

    $sql .= " ORDER BY c.created_at DESC";

    $stmt = $claimConn->prepare($sql);
    if (!empty($params)) {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    $claims = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    // --- Attach attachments to each claim ---
    $claimIds = array_column($claims, 'claim_id');
    $attachments = [];
    if (!empty($claimIds)) {
        $in  = str_repeat('?,', count($claimIds) - 1) . '?';
        $types = str_repeat('s', count($claimIds));

        $stmt = $claimConn->prepare("
            SELECT attachment_id, claim_id, file_name, file_type, file_size, description, file_path, date_added, added_by
            FROM claim_attachments
            WHERE claim_id IN ($in)
        ");

        $stmt->bind_param($types, ...$claimIds);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $attachments[$row['claim_id']][] = $row;
        }
        $stmt->close();
    }

    // Merge attachments into claims
    foreach ($claims as &$claim) {
        $claim['attachments'] = $attachments[$claim['claim_id']] ?? [];
    }

    echo json_encode($claims);
    exit;
}

// --- POST: Create a new claim ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $employee_id   = $_POST['employee_id'] ?? null;
    $event_type_id = $_POST['event_type_id'] ?? null;
    $currency_code = $_POST['currency_code'] ?? null;
    $remarks       = $_POST['remarks'] ?? '';

    if (!$employee_id || !$event_type_id) {
        http_response_code(400);
        echo json_encode(['error' => 'employee_id and event_type_id are required']);
        exit;
    }

    $claim_id     = uniqid('claim_');
    $reference_id = date('YmdHis');

    $stmt = $claimConn->prepare("
        INSERT INTO claims 
        (claim_id, employee_id, reference_id, event_type_id, status, currency_code, remarks, created_at, updated_at)
        VALUES (?, ?, ?, ?, 'Initiated', ?, ?, NOW(), NOW())
    ");
    $stmt->bind_param("ssssss", $claim_id, $employee_id, $reference_id, $event_type_id, $currency_code, $remarks);

    if ($stmt->execute()) {
        echo json_encode([
            'status' => 'success',
            'message' => 'Claim created',
            'claim_id' => $claim_id,
            'reference_id' => $reference_id
        ]);
    } else {
        http_response_code(500);
        echo json_encode(['error' => $stmt->error]);
    }

    $stmt->close();
    exit;
}
// --- PUT: Mark claim as Paid (only if current status = Approved) ---
if ($_SERVER['REQUEST_METHOD'] === 'PUT') {
    parse_str(file_get_contents("php://input"), $_PUT);

    $claim_id = $_PUT['claim_id'] ?? null;
    $status   = $_PUT['status'] ?? null;
    $paid_by  = $_PUT['paid_by'] ?? null; // optional field: who paid (e.g., Finance user)

    if (!$claim_id || !$status) {
        http_response_code(400);
        echo json_encode(['error' => 'claim_id and status are required']);
        exit;
    }

    // ✅ Only allow update to "Paid"
    if (strtolower($status) !== 'paid') {
        http_response_code(403);
        echo json_encode(['error' => 'Only status update to "Paid" is allowed']);
        exit;
    }

    // 🔍 Check current claim status
    $stmt = $claimConn->prepare("SELECT status FROM claims WHERE claim_id = ?");
    $stmt->bind_param("s", $claim_id);
    $stmt->execute();
    $res = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$res) {
        http_response_code(404);
        echo json_encode(['error' => 'Claim not found']);
        exit;
    }

    $current_status = strtolower($res['status']);

    // 🚫 Only allow "Approved" → "Paid"
    if ($current_status !== 'approved') {
        http_response_code(403);
        echo json_encode(['error' => 'Only claims with status "Approved" can be marked as "Paid"']);
        exit;
    }

    // ✅ Update claim to "Paid"
    $stmt = $claimConn->prepare("
        UPDATE claims 
        SET status = 'Paid', updated_at = NOW(), paid_by = ?, paid_at = NOW()
        WHERE claim_id = ?
    ");
    $stmt->bind_param("ss", $paid_by, $claim_id);

    if ($stmt->execute()) {
        echo json_encode([
            'status' => 'success',
            'message' => 'Claim marked as Paid',
            'claim_id' => $claim_id,
            'paid_by' => $paid_by
        ]);
    } else {
        http_response_code(500);
        echo json_encode(['error' => $stmt->error]);
    }

    $stmt->close();
    exit;
}

http_response_code(405);
echo json_encode(['error' => 'Method not allowed']);
