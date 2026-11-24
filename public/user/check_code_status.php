<?php
require_once __DIR__ . '/../../app/Support/audit_request.php'; // audit trail
require_once __DIR__ . '/../../app/Support/navigation.php';

header('Content-Type: application/json');
include __DIR__ . '/../../config/database/main.php';

date_default_timezone_set('UTC');

$code_id = $_GET['id'] ?? null;

if (!$code_id) {
    echo json_encode(['success' => false, 'message' => 'Missing code ID']);
    exit;
}

$stmt = $conn->prepare("
    SELECT user_id, used, expires_at, quick_login_token 
    FROM quick_login_codes 
    WHERE id = ? 
    LIMIT 1
");
$stmt->bind_param("s", $code_id);
$stmt->execute();
$code = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$code) {
    echo json_encode(['success' => false, 'message' => 'Code not found']);
} else if (strtotime($code['expires_at']) < time()) {
    echo json_encode(['success' => false, 'approved' => false, 'message' => 'Code expired']);
} else if ($code['used'] && $code['user_id']) {
    // Approved: return token for cross-browser login
    echo json_encode([
        'success' => true,
        'approved' => true,
        'redirect' => hr3_url('/timesheet/dashboard.php'),
        'token' => $code['quick_login_token']
    ]);
} else {
    echo json_encode(['success' => true, 'approved' => false]);
}
