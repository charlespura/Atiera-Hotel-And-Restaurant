<?php

/**
 * HR3 schedule as a calendar (.ics): the Download ICS file button (hr3/shift/download-calendar.php) and the private
 * calendar link that Google Calendar or a phone subscribes to (hr3/shift/calendar-feed.php).
 *
 * The private link carries a random secret (calendar_feed_tokens, database/migrations/20261224_calendar_feed.sql)
 * because Google and phones cannot sign in. It shows only the employee's published weeks, never drafts, and the
 * employee can reset it on My schedule (the old link then stops working). It stops working when the employee is no
 * longer active.
 */
require_once __DIR__ . '/roster.php'; // hr3_roster_published_sql(), hr3_roster_draft_weeks(), hr3_week_start()

/** Text for an ICS property: backslash, comma, semicolon and line breaks escaped, so a note cannot add lines. */
function hr3_ics_text(string $value): string
{
    return str_replace(['\\', ';', ',', "\r\n", "\n", "\r"], ['\\\\', '\\;', '\\,', '\\n', '\\n', ''], $value);
}

/**
 * The employee's days from $from to $to (Y-m-d) as an ICS document: leave, holidays, shifts and days off.
 * Without $withDrafts only published weeks are included, and a week not published yet has no events at all.
 */
function hr3_calendar_ics(string $employeeId, string $from, string $to, bool $withDrafts = false): string
{
    $name = (string) (hr_val("SELECT CONCAT(first_name, ' ', last_name) FROM employees WHERE employee_id = ?", [$employeeId]) ?? '');
    $shifts = array_column(hr_all('SELECT shift_id, shift_code, name, start_time, end_time FROM shifts'), null, 'shift_id');
    $schedules = array_column(hr_all('SELECT es.work_date, es.shift_id, es.notes FROM employee_schedules es WHERE es.employee_id = ? AND es.work_date BETWEEN ? AND ?'
        . ($withDrafts ? '' : ' AND ' . hr3_roster_published_sql('es')), [$employeeId, $from, $to]), null, 'work_date');
    $draftWeeks = $withDrafts ? [] : array_flip(hr3_roster_draft_weeks($employeeId, $from, $to));

    $leave = [];
    foreach (hr_all(
        "SELECT start_date, end_date FROM leave_requests WHERE employee_id = ? AND status = 'Approved' AND start_date <= ? AND end_date >= ?",
        [$employeeId, $to, $from]
    ) as $row) {
        for ($d = max($row['start_date'], $from); $d <= min($row['end_date'], $to); $d = date('Y-m-d', strtotime("$d +1 day"))) {
            $leave[$d] = true;
        }
    }
    $holidays = array_column(hr_all("SELECT h.holiday_date, h.holiday_name, h.description, t.type_name, t.is_paid FROM holidays h
                                      JOIN holiday_types t ON t.holiday_type_id = h.holiday_type_id
                                      WHERE h.holiday_date BETWEEN ? AND ? AND h.status = 'Active'", [$from, $to]), null, 'holiday_date');

    $stamp = gmdate('Ymd\THis\Z');
    $uid = static fn (string $date): string => 'UID:' . sha1($employeeId) . '-' . $date . '@atiera-hr3';
    $lines = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Atiera Hotel//Schedule Calendar//EN', 'CALSCALE:GREGORIAN', 'METHOD:PUBLISH',
        'X-WR-CALNAME:' . hr3_ics_text(trim($name . "'s Schedule")), 'X-WR-TIMEZONE:Asia/Manila', 'REFRESH-INTERVAL;VALUE=DURATION:PT6H'];
    $allDay = static function (string $date, string $summary, string $description) use (&$lines, $stamp, $uid): void {
        array_push(
            $lines,
            'BEGIN:VEVENT',
            $uid($date),
            'DTSTAMP:' . $stamp,
            'DTSTART;VALUE=DATE:' . date('Ymd', strtotime($date)),
            'DTEND;VALUE=DATE:' . date('Ymd', strtotime("$date +1 day")),
            'SUMMARY:' . hr3_ics_text($summary),
            'DESCRIPTION:' . hr3_ics_text($description),
            'LOCATION:Atiera Hotel',
            'STATUS:CONFIRMED',
            'END:VEVENT'
        );
    };

    for ($date = $from; $date <= $to; $date = date('Y-m-d', strtotime("$date +1 day"))) {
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
            array_push(
                $lines,
                'BEGIN:VEVENT',
                $uid($date),
                'DTSTAMP:' . $stamp,
                'DTSTART;TZID=Asia/Manila:' . date('Ymd\THis', strtotime($date . ' ' . $shift['start_time'])),
                'DTEND;TZID=Asia/Manila:' . date('Ymd\THis', strtotime($end . ' ' . $shift['end_time'])),
                'SUMMARY:' . hr3_ics_text('Shift ' . $shift['shift_code']),
                'DESCRIPTION:' . hr3_ics_text($description),
                'LOCATION:Atiera Hotel',
                'STATUS:CONFIRMED',
                'END:VEVENT'
            );
        } else {
            $allDay($date, 'Day Off', 'Rest day' . (!empty($schedule['notes']) ? "\nNotes: " . $schedule['notes'] : ''));
        }
    }
    $lines[] = 'END:VCALENDAR';
    return implode("\r\n", $lines) . "\r\n";
}

/** Is the calendar_feed_tokens table there (database/migrations/20261224_calendar_feed.sql imported)? */
function hr3_calendar_feed_ready(): bool
{
    static $ready = null;
    if ($ready === null) {
        try {
            $ready = hr_val("SHOW TABLES LIKE 'calendar_feed_tokens'") !== null;
        } catch (Throwable $e) {
            $ready = false;
        }
    }
    return $ready;
}

/**
 * The employee's private calendar link (absolute URL), made on first use. $reset makes a new secret, so the old
 * link stops working. Null when the migration is not imported yet.
 */
function hr3_calendar_feed_url(string $employeeId, bool $reset = false): ?string
{
    if (!hr3_calendar_feed_ready()) {
        return null;
    }
    $token = $reset ? null : hr_val('SELECT token FROM calendar_feed_tokens WHERE employee_id = ?', [$employeeId]);
    if ($token === null) {
        $token = bin2hex(random_bytes(24));
        hr_exec('INSERT INTO calendar_feed_tokens (employee_id, token) VALUES (?, ?)
                 ON DUPLICATE KEY UPDATE token = VALUES(token), created_at = NOW(), last_used_at = NULL', [$employeeId, $token]);
    }
    return hr_absolute_url('/hr3/shift/calendar-feed.php?t=' . rawurlencode((string) $token));
}

/** The active employee whose private link this is, or null. */
function hr3_calendar_feed_employee(string $token): ?string
{
    if (!preg_match('/^[a-f0-9]{48}$/', $token) || !hr3_calendar_feed_ready()) {
        return null;
    }
    $employeeId = hr_val('SELECT f.employee_id FROM calendar_feed_tokens f JOIN employees e ON e.employee_id = f.employee_id
                          WHERE f.token = ? AND e.status IN (1, 2)', [$token]);
    if ($employeeId === null) {
        return null;
    }
    hr_exec('UPDATE calendar_feed_tokens SET last_used_at = NOW() WHERE token = ?', [$token]);
    return (string) $employeeId;
}
