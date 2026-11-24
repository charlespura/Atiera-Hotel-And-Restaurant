<?php
require_once __DIR__ . '/../../app/Support/audit_request.php'; // audit trail
session_start();
require __DIR__ . '/../../app/Support/main_db_json.php';

date_default_timezone_set('Asia/Manila');

header('Content-Type: application/json');

$approver_id = $_SESSION['user_id'] ?? null;
if (!$approver_id) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Not logged in']);
    exit;
}

$payload = '';

// Accept JSON payload
$raw = file_get_contents('php://input');
if (is_string($raw) && trim($raw) !== '') {
    $data = json_decode($raw, true);
    if (is_array($data) && isset($data['payload'])) {
        $payload = (string)$data['payload'];
    }
}

// Accept regular POST/GET payload (fallback for clients that can't send JSON)
if ($payload === '') {
    $payload = (string)($_POST['payload'] ?? $_GET['payload'] ?? '');
}

$payload = trim($payload);
if ($payload === '') {
    echo json_encode([
        'success' => false,
        'message' => 'Missing payload',
        'hint' => 'Expected JSON {"payload":"HR3QRLOGIN:<token>"} or POST/GET payload=HR3QRLOGIN:<token>',
        'debug' => [
            'method' => $_SERVER['REQUEST_METHOD'] ?? null,
            'content_type' => $_SERVER['CONTENT_TYPE'] ?? ($_SERVER['HTTP_CONTENT_TYPE'] ?? null),
            'raw_len' => is_string($raw) ? strlen($raw) : null
        ]
    ]);
    exit;
}

// Accept either full payload "HR3QRLOGIN:<token>" or raw "<token>"
$token = $payload;
if (str_starts_with($payload, 'HR3QRLOGIN:')) {
    $token = substr($payload, strlen('HR3QRLOGIN:'));
}
$token = trim($token);

if ($token === '' || !preg_match('/^[a-f0-9]{32}$/', $token)) {
    echo json_encode(['success' => false, 'message' => 'Invalid QR token']);
    exit;
}

$token_hash = hash('sha256', $token);

try {
    $conn = hr3_main_db_connect();
    $conn->query("SET time_zone = '+08:00'");
} catch (Throwable $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    exit;
}

// Find most recent active unused token (hash is unique)
$stmt = $conn->prepare("
    SELECT id, used, expires_at
    FROM qr_login_tokens
    WHERE qr_token_hash = ?
    LIMIT 1
");
$stmt->bind_param("s", $token_hash);
$stmt->execute();
$row = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$row) {
    echo json_encode(['success' => false, 'message' => 'Token not found']);
    exit;
}

if ((int)$row['used'] === 1) {
    echo json_encode(['success' => false, 'message' => 'Token already used']);
    exit;
}

if (strtotime($row['expires_at']) < time()) {
    echo json_encode(['success' => false, 'message' => 'Token expired']);
    exit;
}

$upd = $conn->prepare("
    UPDATE qr_login_tokens
    SET used = 1, user_id = ?, approved_at = NOW()
    WHERE id = ? AND used = 0
");
$upd->bind_param("ss", $approver_id, $row['id']);
$ok = $upd->execute();
$upd->close();

if (!$ok) {
    echo json_encode(['success' => false, 'message' => 'Approval failed']);
    exit;
}

echo json_encode(['success' => true, 'message' => 'Approved']);
