<?php
/**
 * HR3 "My schedule" as a calendar file (.ics), the Download ICS file button of shift/assignShift.php.
 * Your own month, or the month of an employee whose schedules you may see (schedule.view for their department or all).
 * Staff get published weeks only, as on the page (app/Support/hr3/roster.php); people who manage the employee's
 * schedule also get draft weeks. A draft week has no events, so it never shows as days off.
 */
require_once __DIR__ . '/../../bootstrap/app.php'; // sign-in, permissions, audit trail and page access
require_once APP_ROOT . '/app/Support/hr.php';
require_once APP_ROOT . '/app/Support/hr3/roster.php';

$employeeId = (string) ($_GET['employee_id'] ?? $_SESSION['employee_id']);
$owner = hr_one('SELECT employee_id, department_id, CONCAT(first_name, \' \', last_name) AS fullname FROM employees WHERE employee_id = ?', [$employeeId]);
$isMine = $employeeId === (string) $_SESSION['employee_id'];
if (!$owner || (!$isMine && !(hr_scope_at_least('schedule.view', 'department') && hr_can('schedule.view', hr_target($owner))))) {
    hr_forbidden();
}
$withDrafts = hr_scope_at_least('schedule.manage', 'department') && hr_can('schedule.manage', hr_target($owner));

$month = max(1, min(12, (int) ($_GET['month'] ?? date('m'))));
$year = max(2000, min(2100, (int) ($_GET['year'] ?? date('Y'))));
$monthStart = sprintf('%04d-%02d-01', $year, $month);
$monthEnd = date('Y-m-t', strtotime($monthStart));

$shifts = array_column(hr_all('SELECT shift_id, shift_code, name, start_time, end_time FROM shifts'), null, 'shift_id');
$schedules = array_column(hr_all('SELECT es.work_date, es.shift_id, es.notes FROM employee_schedules es WHERE es.employee_id = ? AND es.work_date BETWEEN ? AND ?'
    . ($withDrafts ? '' : ' AND ' . hr3_roster_published_sql('es')), [$employeeId, $monthStart, $monthEnd]), null, 'work_date');
$draftWeeks = $withDrafts ? [] : array_flip(hr3_roster_draft_weeks($employeeId, $monthStart, $monthEnd));

$leave = [];
foreach (hr_all("SELECT start_date, end_date FROM leave_requests WHERE employee_id = ? AND status = 'Approved' AND start_date <= ? AND end_date >= ?",
         [$employeeId, $monthEnd, $monthStart]) as $row) {
    for ($d = max($row['start_date'], $monthStart); $d <= min($row['end_date'], $monthEnd); $d = date('Y-m-d', strtotime("$d +1 day"))) {
        $leave[$d] = true;
    }
}
$holidays = array_column(hr_all("SELECT h.holiday_date, h.holiday_name, h.description, t.type_name, t.is_paid FROM holidays h
                                  JOIN holiday_types t ON t.holiday_type_id = h.holiday_type_id
                                  WHERE h.holiday_date BETWEEN ? AND ? AND h.status = 'Active'", [$monthStart, $monthEnd]), null, 'holiday_date');

/** Text for an ICS property: backslash, comma, semicolon and line breaks escaped, so a note cannot add lines. */
function hr3_ics_text(string $value): string
{
    return str_replace(['\\', ';', ',', "\r\n", "\n", "\r"], ['\\\\', '\\;', '\\,', '\\n', '\\n', ''], $value);
}

$stamp = gmdate('Ymd\THis\Z');
$host = preg_replace('/[^a-z0-9.-]/i', '', (string) ($_SERVER['HTTP_HOST'] ?? 'atiera')) ?: 'atiera';
$lines = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Atiera Hotel//Schedule Calendar//EN', 'CALSCALE:GREGORIAN', 'METHOD:PUBLISH',
    'X-WR-CALNAME:' . hr3_ics_text($owner['fullname'] . "'s Schedule"), 'X-WR-TIMEZONE:Asia/Manila'];
$allDay = static function (string $date, string $summary, string $description) use (&$lines, $stamp, $employeeId, $host): void {
    array_push($lines, 'BEGIN:VEVENT', 'UID:' . sha1($employeeId) . '-' . $date . '@' . $host, 'DTSTAMP:' . $stamp,
        'DTSTART;VALUE=DATE:' . date('Ymd', strtotime($date)), 'DTEND;VALUE=DATE:' . date('Ymd', strtotime("$date +1 day")),
        'SUMMARY:' . hr3_ics_text($summary), 'DESCRIPTION:' . hr3_ics_text($description), 'LOCATION:Atiera Hotel', 'STATUS:CONFIRMED', 'END:VEVENT');
};

for ($date = $monthStart; $date <= $monthEnd; $date = date('Y-m-d', strtotime("$date +1 day"))) {
    if (isset($draftWeeks[hr3_week_start($date)])) {
        continue; // not published yet: nothing to show
    }
    $schedule = $schedules[$date] ?? null;
    $shift = $schedule ? ($shifts[(string) $schedule['shift_id']] ?? null) : null;
    if (isset($leave[$date])) {
        $allDay($date, 'On Leave', 'Approved leave');
    } elseif (isset($holidays[$date]) && !$shift) {
        $h = $holidays[$date];
        $allDay($date, $h['holiday_name'], $h['type_name'] . ' - ' . ($h['is_paid'] ? 'Paid' : 'Unpaid') . ' Holiday'
            . (!empty($h['description']) ? "\n" . $h['description'] : ''));
    } elseif ($shift) {
        $end = $shift['end_time'] <= $shift['start_time'] ? date('Y-m-d', strtotime("$date +1 day")) : $date; // overnight shift
        $description = 'Work shift at Atiera Hotel' . (isset($holidays[$date]) ? "\nHoliday: " . $holidays[$date]['holiday_name'] : '')
            . (!empty($schedule['notes']) ? "\nNotes: " . $schedule['notes'] : '');
        array_push($lines, 'BEGIN:VEVENT', 'UID:' . sha1($employeeId) . '-' . $date . '@' . $host, 'DTSTAMP:' . $stamp,
            'DTSTART;TZID=Asia/Manila:' . date('Ymd\THis', strtotime($date . ' ' . $shift['start_time'])),
            'DTEND;TZID=Asia/Manila:' . date('Ymd\THis', strtotime($end . ' ' . $shift['end_time'])),
            'SUMMARY:' . hr3_ics_text('Shift ' . $shift['shift_code']), 'DESCRIPTION:' . hr3_ics_text($description),
            'LOCATION:Atiera Hotel', 'STATUS:CONFIRMED', 'END:VEVENT');
    } else {
        $allDay($date, 'Day Off', 'Rest day' . (!empty($schedule['notes']) ? "\nNotes: " . $schedule['notes'] : ''));
    }
}
$lines[] = 'END:VCALENDAR';
$ics = implode("\r\n", $lines) . "\r\n";

header('Content-Type: text/calendar; charset=utf-8');
header('Content-Disposition: attachment; filename="schedule_' . $year . '_' . sprintf('%02d', $month) . '.ics"');
header('Content-Length: ' . strlen($ics));
echo $ics;
