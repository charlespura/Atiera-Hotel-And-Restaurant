<?php

require_once __DIR__ . '/../../app/Support/system/audit-request.php'; // audit trail
// The header clock's popover (resources/views/layouts/header.php): the server time and the signed-in person's day.
//
// GET → {"now": 1796...000, "shift": {...}|null, "rest_day": false, "attendance": {...}|null,
//        "holiday": {"name": "...", "type": "...", "color": "#ef4444"}|null, "cutoff": {"date": "2026-12-15", "pay_date": ...}}
// Times are ISO 8601 with the +08:00 offset, so the page can count down to them on any device.
// Only the person's own schedule and attendance are read, so no permission beyond being signed in is needed.
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
header('Content-Type: application/json');
header('Cache-Control: no-store');

// Signed out from another browser, by "Wasn't me" or a password change: empties the session, so the check below refuses it.
require_once __DIR__ . '/../../app/Support/system/login-security.php';
app_auth_session_still_valid();
if (empty($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

require_once __DIR__ . '/../../app/Support/system/db.php';
require_once __DIR__ . '/../../app/Support/hr3/face-attendance.php';

$tz = new DateTimeZone('Asia/Manila');
$now = new DateTimeImmutable('now', $tz);
$today = $now->format('Y-m-d');
$userId = (string) $_SESSION['user_id'];
$employeeId = (string) ($_SESSION['employee_id'] ?? '');
$iso = static fn (?string $value): ?string => $value ? (new DateTimeImmutable($value, $tz))->format(DATE_ATOM) : null;

$out = ['now' => (int) round(microtime(true) * 1000), 'employee' => $employeeId !== '', 'shift' => null,
        'rest_day' => false, 'attendance' => null, 'holiday' => null, 'cutoff' => null];

try {
    $db = hr_db();

    if ($employeeId !== '') {
        // The same shift the clock-in kiosk would use: today's, or last night's overnight shift while it runs.
        $schedule = fa_schedule_for($db, $employeeId, $now);
        if ($schedule) {
            [$start, $end] = fa_shift_window(
                $schedule['work_date'],
                $schedule['start_time'],
                $schedule['end_time'],
                (bool) $schedule['is_overnight'],
                $tz
            );
            $out['shift'] = ['name' => (string) $schedule['shift_name'], 'work_date' => $schedule['work_date'],
                             'start' => $start->format(DATE_ATOM), 'end' => $end->format(DATE_ATOM)];
            $row = fa_attendance_for($db, (string) $schedule['schedule_id'], $userId);
            if ($row) {
                $out['attendance'] = ['clock_in' => $iso($row['clock_in']), 'clock_out' => $iso($row['clock_out'])];
            }
        } else {
            $out['rest_day'] = (bool) hr_val(
                "SELECT 1 FROM employee_schedules WHERE employee_id = ? AND work_date = ? AND status = 'rest_day' LIMIT 1",
                [$employeeId, $today]
            );
        }
    }

    $holiday = hr_one(
        "SELECT h.holiday_name, ht.type_name, ht.color_code FROM holidays h
                         LEFT JOIN holiday_types ht ON ht.holiday_type_id = h.holiday_type_id
                        WHERE h.status = 'Active' AND (h.holiday_date = ? OR (h.is_recurring_yearly = 1 AND h.month = ? AND h.day = ?))
                        ORDER BY h.holiday_date = ? DESC LIMIT 1",
        [$today, (int) $now->format('n'), (int) $now->format('j'), $today]
    );
    if ($holiday) {
        $color = (string) ($holiday['color_code'] ?? '');
        $out['holiday'] = ['name' => (string) $holiday['holiday_name'], 'type' => (string) ($holiday['type_name'] ?? ''),
                           'color' => preg_match('/^#[0-9a-f]{6}$/i', $color) ? $color : null];
    }

    // Payroll is semi-monthly (app/Support/hr4/hr4.php): cut-off on the 15th and on the last day of the month.
    $cutoff = (int) $now->format('j') <= 15 ? $now->format('Y-m-15') : $now->format('Y-m-t');
    $payDate = hr_val("SELECT pay_date FROM payroll_periods WHERE run_type = 'Regular' AND end_date = ? LIMIT 1", [$cutoff]);
    $out['cutoff'] = ['date' => $cutoff, 'pay_date' => $payDate ?: null];
} catch (Throwable $error) {
    error_log('clockInfo failed: ' . $error->getMessage());
    $out['error'] = 'Some details could not be loaded.';
}

echo json_encode($out);
