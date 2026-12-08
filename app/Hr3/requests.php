<?php

/**
 * Shared helpers for HR3 time requests: overtime (/hr3/overtime/requests.php) and
 * official business (/hr3/overtime/official-business.php).
 */
require_once dirname(__DIR__) . '/Support/system/hr.php';

const HR3_REQUEST_MAX_DAYS_BACK = 7;
const HR3_REQUEST_MAX_DAYS_AHEAD = 60;

/** True when HR closed the date's cut-off or its regular payroll is approved or released: time requests for it are final. */
function hr3_request_locked(string $date): bool
{
    require_once __DIR__ . '/time.php';
    return hr3_locked($date);
}

/** Overtime hours on the employee's timesheet for a date (what the clock shows after the shift), or null with no timesheet. */
function hr3_clocked_overtime(?string $userId, string $date): ?float
{
    if (!$userId) {
        return null;
    }
    $hours = hr_val('SELECT overtime_hours FROM timesheet WHERE user_id = ? AND period_start = ? AND leave_request_id IS NULL LIMIT 1', [$userId, $date]);
    return $hours === null ? null : (float) $hours;
}

/** "6:00 PM – 9:00 PM" (adds "next day" when it ends after midnight). */
function hr3_request_span(array $row): string
{
    $nextDay = date('Y-m-d', strtotime($row['end_at'])) !== $row['work_date'];
    return date('g:i A', strtotime($row['start_at'])) . ' – ' . date('g:i A', strtotime($row['end_at'])) . ($nextDay ? ' (next day)' : '');
}

/** "3 h", "1.5 h". */
function hr3_hours(float $hours): string
{
    return rtrim(rtrim(number_format($hours, 2), '0'), '.') . ' h';
}

/** The employee's scheduled shift on a date (code, start, end, break), or null. */
function hr3_shift_on(string $employeeId, string $date): ?array
{
    return hr_one("SELECT s.shift_code, s.start_time, s.end_time, s.break_minutes FROM employee_schedules es JOIN shifts s ON s.shift_id = es.shift_id
                    WHERE es.employee_id = ? AND es.work_date = ? LIMIT 1", [$employeeId, $date]);
}

/** First clock-in, last clock-out and hours worked on a date, for approvers. */
function hr3_clock_on(?string $userId, string $date): ?array
{
    if (!$userId) {
        return null;
    }
    return hr_one("SELECT MIN(clock_in) AS first_in, MAX(clock_out) AS last_out, SUM(hours_worked) AS worked
                     FROM attendance WHERE user_id = ? AND DATE(clock_in) = ?", [$userId, $date]);
}

/** "Shift D 8:00 AM–5:00 PM<br>Clocked 8:02 AM–9:10 PM · 12 h worked" for the approval tables (HTML-safe). */
function hr3_day_context(string $employeeId, ?string $userId, string $date): string
{
    $shift = hr3_shift_on($employeeId, $date);
    $clock = hr3_clock_on($userId, $date);
    $html = $shift
        ? 'Shift ' . hr_e($shift['shift_code']) . ' ' . date('g:i A', strtotime($shift['start_time'])) . '–' . date('g:i A', strtotime($shift['end_time']))
        : 'No shift scheduled';
    if (!empty($clock['first_in'])) {
        $html .= '<br>Clocked ' . date('g:i A', strtotime($clock['first_in'])) . '–' . ($clock['last_out'] ? date('g:i A', strtotime($clock['last_out'])) : 'still in')
            . ($clock['worked'] !== null ? ' · ' . hr3_hours((float) $clock['worked']) . ' worked' : '');
    } else {
        $html .= '<br><span class="hr-muted">' . ($date > date('Y-m-d') ? 'Not worked yet' : 'No clock-in that day') . '</span>';
    }
    return $html;
}
