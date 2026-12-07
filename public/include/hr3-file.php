<?php

/**
 * Shows one private HR3 file (app/Support/hr3/files.php) to someone allowed to see it:
 *   kind=leave&id=<leave_request_id>     the employee, or leave approvers / viewers of their department (or all)
 *   kind=claim&id=<attachment_id>        whoever may see the claim (hr3c_can_view())
 *   kind=clock_in|clock_out&id=<attendance_id>   the employee, or attendance viewers of their department (or all)
 *   kind=face&id=<user_id>               the person, or user administrators
 * Anything else, or no permission: 404 (the same answer, so nobody learns which files exist).
 */
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/hr3/files.php';
require_once APP_ROOT . '/app/Support/hr3/claims.php';

$kind = (string) ($_GET['kind'] ?? '');
$id = (string) ($_GET['id'] ?? '');
$notFound = static function (): void {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    exit('File not found.');
};
if ($id === '' || strlen($id) > 64) {
    $notFound();
}
$mine = static fn (?string $employeeId): bool => $employeeId !== null && $employeeId !== '' && $employeeId === (string) ($_SESSION['employee_id'] ?? '');
$covers = static function (string $permission, ?array $employee): bool {
    return $employee !== null && in_array(hr_scope($permission), ['department', 'all'], true)
        && hr_can($permission, ['employee_id' => $employee['employee_id'], 'department_id' => $employee['department_id']]);
};

$file = null;
$name = 'file';
switch ($kind) {
    case 'leave':
        $row = hr_one('SELECT lr.attachment, lr.employee_id, e.department_id FROM leave_requests lr JOIN employees e ON e.employee_id = lr.employee_id
                        WHERE lr.leave_request_id = ?', [(int) $id]);
        if ($row && ($mine($row['employee_id']) || $covers('leave.approve', $row) || $covers('leave.view', $row))) {
            $file = hr3_file_abs($row['attachment'], 'leave');
            $name = 'leave-' . (int) $id;
        }
        break;
    case 'claim':
        $row = hr_one('SELECT a.file_path, a.claim_id, a.file_name FROM claim_attachments a WHERE a.attachment_id = ?', [$id]);
        $claim = $row ? hr3c_claim((string) $row['claim_id']) : null;
        if ($row && $claim && hr3c_can_view($claim)) {
            $file = hr3_file_abs($row['file_path'], 'claims');
            $name = 'receipt-' . preg_replace('/\.[^.]*$/', '', (string) $row['file_name']);
        }
        break;
    case 'clock_in':
    case 'clock_out':
        $row = hr_one("SELECT a.clock_in_image, a.clock_out_image, e.employee_id, e.department_id FROM attendance a
                         JOIN employee_schedules es ON es.schedule_id = a.schedule_id JOIN employees e ON e.employee_id = es.employee_id
                        WHERE a.attendance_id = ?", [$id]);
        if ($row && ($mine($row['employee_id']) || $covers('attendance.view', $row))) {
            $file = hr3_file_abs($row[$kind . '_image'], 'attendance');
            $name = str_replace('_', '-', $kind);
        }
        break;
    case 'face':
        $row = hr_one('SELECT u.reference_image, e.employee_id, e.department_id FROM users u LEFT JOIN employees e ON e.user_id = u.user_id WHERE u.user_id = ?', [$id]);
        if ($row && ($id === (string) ($_SESSION['user_id'] ?? '') || hr_scope('user.manage') === 'all')) {
            $file = hr3_file_abs($row['reference_image'], 'faces');
            $name = 'face-photo';
        }
        break;
}
if ($file === null) {
    $notFound();
}
hr3_send_file($file, $name);
