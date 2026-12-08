<?php

/**
 * HR3 roster publishing (docs/hr3-processes.md, "Plan and publish the roster").
 *
 *   Plan      Staffing planner (staff needed from CORE1 occupancy and CORE2 banquets) → auto-balance → roster board
 *   Draft     a department's week is a draft while the manager builds it: staff do not see it yet and changes send
 *             no messages
 *   Publish   the manager (schedule.manage for the department, or HR for every department) publishes the week:
 *             each employee gets one message with their whole week, and staff see it from then on
 *   After     a change to a published week tells the employee at once (hr3_schedule_changed()); employees ask for
 *             changes with shift requests
 *
 * Weeks before erp_settings roster_publish_from count as published (they were made before publishing existed).
 * Employees with no department always see their schedule. The clock-in kiosk uses the schedule whether or not it
 * is published, so a forgotten publish never stops anyone from clocking in.
 */
require_once dirname(__DIR__) . '/time.php';
require_once dirname(__DIR__) . '/notifications.php';
require_once __DIR__ . '/roster-sql.php'; // hr3_roster_published_sql()

/** Monday of the week of $date. */
function hr3_week_start(string $date): string
{
    return date('Y-m-d', strtotime('monday this week', strtotime($date)));
}

/** The first Monday whose roster must be published ('9999-12-31' when publishing is not set up). */
function hr3_roster_publish_from(): string
{
    static $from = null;
    if ($from === null) {
        try {
            $from = (string) (hr_val("SELECT value FROM erp_settings WHERE setting_key = 'roster_publish_from'") ?? '9999-12-31');
        } catch (Throwable $error) {
            $from = '9999-12-31';
        }
    }
    return $from;
}

/** The publication of a department's week, or null (also null for weeks that need no publishing). */
function hr3_roster_publication(string $departmentId, string $monday): ?array
{
    return hr_one('SELECT p.*, u.username AS published_by_name FROM schedule_publications p LEFT JOIN users u ON u.user_id = p.published_by
                    WHERE p.department_id = ? AND p.week_start = ?', [$departmentId, $monday]);
}

/** Is the department's week visible to its staff? */
function hr3_roster_is_published(?string $departmentId, string $monday): bool
{
    if (($departmentId ?? '') === '' || $monday < hr3_roster_publish_from()) {
        return true;
    }
    return hr3_roster_publication((string) $departmentId, $monday) !== null;
}

/** Draft weeks (Mondays) of one employee between two dates, for the "not published yet" note on their calendar. */
function hr3_roster_draft_weeks(string $employeeId, string $from, string $to): array
{
    $department = (string) (hr_val('SELECT department_id FROM employees WHERE employee_id = ?', [$employeeId]) ?? '');
    $weeks = [];
    for ($monday = hr3_week_start($from); $monday <= $to; $monday = date('Y-m-d', strtotime("$monday +7 days"))) {
        if (!hr3_roster_is_published($department, $monday)) {
            $weeks[] = $monday;
        }
    }
    return $weeks;
}

/**
 * A department's week for the publish page: the people and their days, and what to check before publishing.
 * Returns ['people' => [[employee_id, name, position, days => [date => label], shifts, leave_days]], 'no_schedule' => [names],
 * 'shifts' => n, 'rest_days' => n, 'gaps' => [date => [area, need, scheduled]]].
 */
function hr3_roster_week(string $departmentId, string $monday): array
{
    $sunday = date('Y-m-d', strtotime("$monday +6 days"));
    $people = [];
    foreach (hr_all("SELECT e.employee_id, CONCAT(e.first_name, ' ', e.last_name) AS name, p.title AS position
                       FROM employees e LEFT JOIN positions p ON p.position_id = e.position_id
                      WHERE e.department_id = ? AND e.status IN (1, 2) AND (e.hire_date IS NULL OR e.hire_date <= ?) AND (e.end_date IS NULL OR e.end_date >= ?)
                      ORDER BY name", [$departmentId, $sunday, $monday]) as $row) {
        $people[$row['employee_id']] = $row + ['days' => [], 'shifts' => 0, 'leave_days' => 0];
    }
    $out = ['people' => [], 'no_schedule' => [], 'shifts' => 0, 'rest_days' => 0, 'gaps' => []];
    if (!$people) {
        return $out;
    }
    $marks = implode(', ', array_fill(0, count($people), '?'));
    foreach (hr_all("SELECT es.employee_id, es.work_date, es.status, es.shift_id, s.shift_code, s.start_time
                       FROM employee_schedules es LEFT JOIN shifts s ON s.shift_id = es.shift_id
                      WHERE es.work_date BETWEEN ? AND ? AND es.employee_id IN ($marks)", [$monday, $sunday, ...array_keys($people)]) as $row) {
        $kind = hr3_day_kind($row);
        if ($kind === 'work') {
            $people[$row['employee_id']]['days'][$row['work_date']] = $row['shift_code'];
            $people[$row['employee_id']]['shifts']++;
            $out['shifts']++;
        } elseif ($kind === 'rest') {
            $people[$row['employee_id']]['days'][$row['work_date']] = 'Rest';
            $out['rest_days']++;
        }
    }
    foreach (hr_all("SELECT employee_id, start_date, end_date, half_day, counted_dates FROM leave_requests
                      WHERE status = 'Approved' AND end_date >= ? AND start_date <= ? AND employee_id IN ($marks)", [$monday, $sunday, ...array_keys($people)]) as $leave) {
        foreach (hr3_leave_dates_of($leave) as $date) {
            if ($date >= $monday && $date <= $sunday && !$leave['half_day']) {
                $people[$leave['employee_id']]['days'][$date] = 'Leave';
                $people[$leave['employee_id']]['leave_days']++;
            }
        }
    }
    foreach ($people as $person) {
        if (!$person['days']) {
            $out['no_schedule'][] = $person['name'];
        }
    }
    $out['people'] = array_values($people);
    // Staffing planner areas run by this department: days with fewer people scheduled than needed.
    require_once dirname(__DIR__) . '/Staffing/workforce.php';
    $areas = array_filter(wf_staffing_areas(), static fn (array $area): bool => erp_setting($area[1]) === $departmentId);
    if ($areas) {
        foreach (wf_staffing(7, $monday) as $date => $day) {
            foreach (array_keys($areas) as $key) {
                $area = $day['areas'][$key];
                if ($area['gap'] > 0) {
                    $out['gaps'][$date][] = [$area['label'], $area['need'], $area['scheduled']];
                }
            }
        }
    }
    return $out;
}

/**
 * Publish a department's week: staff see it and each person with a shift or rest day that week gets one message
 * with their week. schedule.manage for that department (or everyone). Returns ['ok', 'message', 'notified'].
 */
function hr3_roster_publish(string $departmentId, string $monday): array
{
    $monday = hr3_week_start($monday);
    if (!hr_val('SELECT 1 FROM departments WHERE department_id = ?', [$departmentId])) {
        return ['ok' => false, 'message' => 'Choose a department.', 'notified' => 0];
    }
    if (!in_array(hr_scope('schedule.manage'), ['department', 'all'], true) || !hr_can('schedule.manage', ['department_id' => $departmentId, 'employee_id' => ''])) {
        return ['ok' => false, 'message' => 'You can publish only your own department\'s roster.', 'notified' => 0];
    }
    if (date('Y-m-d', strtotime("$monday +6 days")) < date('Y-m-d')) {
        return ['ok' => false, 'message' => 'That week is over.', 'notified' => 0];
    }
    if ($monday < hr3_roster_publish_from()) {
        return ['ok' => false, 'message' => 'Staff already see that week: rosters are published from the week of ' . hr_date(hr3_roster_publish_from()) . '.', 'notified' => 0];
    }
    if (hr3_roster_publication($departmentId, $monday)) {
        return ['ok' => false, 'message' => 'That week is already published. Changes now tell each employee at once.', 'notified' => 0];
    }
    $week = hr3_roster_week($departmentId, $monday);
    if ($week['shifts'] === 0) {
        return ['ok' => false, 'message' => 'Nobody has a shift that week yet. Build the roster first.', 'notified' => 0];
    }
    $id = hr_uuid();
    if (hr_exec(
        'INSERT IGNORE INTO schedule_publications (publication_id, department_id, week_start, published_by) VALUES (?, ?, ?, ?)',
        [$id, $departmentId, $monday, $_SESSION['user_id'] ?? null]
    ) !== 1) {
        return ['ok' => false, 'message' => 'That week was just published by someone else.', 'notified' => 0];
    }
    $notified = 0;
    foreach ($week['people'] as $person) {
        if ($person['days']) {
            $notified += hr3_notify_schedule_week($person['employee_id'], $monday, hr3_actor(), true) ? 1 : 0;
        }
    }
    hr_exec('UPDATE schedule_publications SET people_notified = ? WHERE publication_id = ?', [$notified, $id]);
    hr_audit(
        'hr3.roster.publish',
        ['department_id' => $departmentId, 'week_start' => $monday, 'notified' => $notified],
        null,
        ['description' => 'Published the roster of ' . (hr_val('SELECT name FROM departments WHERE department_id = ?', [$departmentId]) ?? 'a department') . ' for the week of ' . $monday]
    );
    return ['ok' => true, 'message' => "Roster published. $notified employee(s) were sent their week.", 'notified' => $notified];
}

/**
 * The department a shift report (hr3/shift/pdfreport.php, hr3/shift/exportpdf.php) may show: schedule.manage with company-wide
 * scope picks any department (or '' for every department); department scope always gets its own department.
 * Callers check schedule.manage first.
 */
function hr3_shift_report_department(string $requested): string
{
    if (hr_scope('schedule.manage') === 'all') {
        return $requested;
    }
    return (string) ($_SESSION['department_id'] ?? (hr_me()['department_id'] ?? ''));
}

/**
 * One position's week for the shift report: ['department' => name, 'position' => title, 'days' => [Y-m-d x 7],
 * 'rows' => [['name', 'cells' => [date => ['label', 'note']]]]]. $department '' means every department.
 */
function hr3_shift_report(string $department, string $position, string $monday): array
{
    $days = array_map(static fn (int $i): string => date('Y-m-d', strtotime("$monday +$i days")), range(0, 6));
    $out = [
        'department' => $department !== '' ? (string) (hr_val('SELECT name FROM departments WHERE department_id = ?', [$department]) ?? '') : 'All departments',
        'position' => $position !== '' ? (string) (hr_val('SELECT title FROM positions WHERE position_id = ?', [$position]) ?? '') : '',
        'days' => $days,
        'rows' => [],
    ];
    if ($position === '') {
        return $out;
    }
    $employees = hr_all(
        "SELECT employee_id, CONCAT(first_name, ' ', last_name) AS name FROM employees
                          WHERE position_id = ? AND (? = '' OR department_id = ?) ORDER BY first_name, last_name",
        [$position, $department, $department]
    );
    if (!$employees) {
        return $out;
    }
    $ids = array_map('strval', array_column($employees, 'employee_id'));
    $marks = implode(', ', array_fill(0, count($ids), '?'));
    $cells = [];
    foreach (hr_all("SELECT es.employee_id, es.work_date, es.status, es.shift_id, es.notes, s.shift_code, s.start_time, s.end_time
                       FROM employee_schedules es LEFT JOIN shifts s ON s.shift_id = es.shift_id
                      WHERE es.work_date BETWEEN ? AND ? AND es.employee_id IN ($marks)", [$days[0], $days[6], ...$ids]) as $row) {
        $kind = hr3_day_kind($row);
        $label = $kind === 'work'
            ? $row['shift_code'] . ' (' . substr((string) $row['start_time'], 0, 5) . '–' . substr((string) $row['end_time'], 0, 5) . ')'
            : ($kind === 'rest' ? 'Rest day' : 'Off');
        $cells[$row['employee_id']][$row['work_date']] = [$label, (string) ($row['notes'] ?? '')];
    }
    foreach ($employees as $employee) {
        $row = ['name' => (string) $employee['name'], 'cells' => []];
        foreach ($days as $day) {
            $row['cells'][$day] = $cells[$employee['employee_id']][$day] ?? ['Off', ''];
        }
        $out['rows'][] = $row;
    }
    return $out;
}
