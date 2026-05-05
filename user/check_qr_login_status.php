<?php
header('Content-Type: application/json');
include __DIR__ . '/../dbconnection/mainDb.php';

date_default_timezone_set('Asia/Manila');

$id = $_GET['id'] ?? null;
if (!$id) {
    echo json_encode(['success' => false, 'message' => 'Missing id']);
    exit;
}

$stmt = $conn->prepare("
    SELECT user_id, used, expires_at, login_token
    FROM qr_login_tokens
    WHERE id = ?
    LIMIT 1
");
$stmt->bind_param("s", $id);
$stmt->execute();
$row = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$row) {
    echo json_encode(['success' => false, 'message' => 'Not found']);
    exit;
}

if (strtotime($row['expires_at']) < time()) {
    echo json_encode(['success' => true, 'approved' => false, 'expired' => true]);
    exit;
}

if ((int)$row['used'] === 1 && !empty($row['user_id']) && !empty($row['login_token'])) {
    echo json_encode([
        'success' => true,
        'approved' => true,
        'token' => $row['login_token']
    ]);
    exit;
}

echo json_encode(['success' => true, 'approved' => false]);

