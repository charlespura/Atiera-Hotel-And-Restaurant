<?php
require_once __DIR__ . '/../../app/Support/audit_request.php'; // audit trail
require_once __DIR__ . '/../../app/Support/page_access.php';
hr_enforce_page_access();
require_once __DIR__ . '/../../app/Support/db.php';
header('Content-Type: application/json');

if (empty($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(["status"=>"error","message"=>"Please sign in to save shift notes."]);
    exit;
}

$employee_id = $_POST['employee_id'] ?? '';
$work_date   = $_POST['work_date'] ?? '';
$notes       = $_POST['notes'] ?? '';

if (!$employee_id || !$work_date) {
    echo json_encode(["status"=>"error","message"=>"Missing data"]);
    exit;
}

$parsedWorkDate = DateTimeImmutable::createFromFormat('!Y-m-d', $work_date);
if (!$parsedWorkDate || $parsedWorkDate->format('Y-m-d') !== $work_date) {
    http_response_code(400);
    echo json_encode(["status"=>"error","message"=>"Invalid work date"]);
    exit;
}

// Managers with department scope can only write notes for employees in their department.
if (($_SESSION['permissions']['schedule.manage'] ?? null) === 'department') {
    $employeeDepartment = hr_val('SELECT department_id FROM employees WHERE employee_id = ? LIMIT 1', [(string) $employee_id]);
    if ($employeeDepartment === null || (string) $employeeDepartment !== (string) ($_SESSION['department_id'] ?? '')) {
        http_response_code(403);
        echo json_encode(["status"=>"error","message"=>"You can only add notes for employees in your department."]);
        exit;
    }
}

try {
    hr_exec("
    INSERT INTO employee_schedules (employee_id, work_date, notes, status, created_at, updated_at)
    VALUES (?, ?, ?, 'unassigned', NOW(), NOW()) -- a note alone is not a work day (no shift, so no absence either)
    ON DUPLICATE KEY UPDATE 
        notes = VALUES(notes),
        updated_at = NOW()
", [(string) $employee_id, $work_date, (string) $notes]);
    echo json_encode(["status"=>"success","message"=>"Note saved"]);
} catch (Throwable $e) {
    error_log('Shift note save failed: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(["status"=>"error","message"=>"The note could not be saved. Try again."]);
}
