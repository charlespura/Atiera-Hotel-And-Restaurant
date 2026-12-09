<?php

/**
 * Day picker of the correction form (Time & Attendance → Corrections): the chosen employee's scheduled work days that
 * can still be corrected, with the shift and the recorded times (hr3_correction_days() in app/Hr3/TimeAttendance/exceptions.php).
 *   ?employee_id=…  someone else: HR only (attendance.correction.approve, all), never yourself
 *   no employee_id  yourself (attendance.correction.request)
 * Answers JSON: {"days": [{date, label, shift, clock_in, clock_out, in, out, pending}]} or {"error": "…"}.
 */
require_once __DIR__ . '/../../../bootstrap/app.php';
require_once APP_ROOT . '/app/Hr3/TimeAttendance/exceptions.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$answer = static function (int $status, array $body): void {
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_UNICODE);
    exit;
};
$me = (string) ($_SESSION['employee_id'] ?? '');
$target = hr_get('employee_id') ?: $me;
$forOther = $target !== $me;
if ($forOther) {
    $person = hr3_person($target);
    if (!$person || hr_scope('attendance.correction.approve') !== 'all' || !hr3_can_decide('attendance.correction.approve', $person)) {
        $answer(403, ['error' => 'You do not approve this employee\'s attendance.']);
    }
} elseif (!hr_can('attendance.correction.request')) {
    $answer(403, ['error' => 'You cannot file attendance corrections.']);
}
$answer(200, ['days' => hr3_correction_days($target, $forOther)]);
