<?php
/**
 * HR3 availability and staffing, shared by every department that assigns people to work:
 * LOG2 dispatch (drivers), CORE1 housekeeping (room attendants), LOG1 work orders (technicians),
 * HR2 training (participants) and the HR3 staffing planner.
 *
 *   approved whole-day leave on the day → the assignment is refused
 *   half-day leave, or no HR3 shift at that time → allowed with a warning (overtime happens; schedules
 *   are sometimes incomplete)
 *
 * The staffing planner turns CORE1 occupancy and arrivals and CORE2 banquets into staff needed per day for
 * Housekeeping, Front Office and Food & Beverage, and compares it with the HR3 schedule.
 */
require_once __DIR__ . '/core1.php';

/** Approved leave of an employee touching any day from $from to $to (YYYY-MM-DD), or null. */
function wf_leave(string $employeeId, string $from, ?string $to = null): ?array
{
    $main = hr_main();
    return hr_one("SELECT l.start_date, l.end_date, l.half_day, COALESCE(t.leave_name, 'Leave') AS leave_type FROM $main.leave_requests l
                    LEFT JOIN $main.leave_types t ON t.leave_type_id = l.leave_type_id
                    WHERE l.employee_id = ? AND l.status = 'Approved' AND l.start_date <= ? AND l.end_date >= ? ORDER BY l.half_day IS NOT NULL LIMIT 1",
        [$employeeId, $to ?? $from, $from]);
}

/** The HR3 shift that overlaps $from–$to (datetimes), or null. Overnight shifts run into the next day. */
function wf_shift(string $employeeId, string $from, string $to): ?array
{
    $main = hr_main();
    $start = strtotime($from);
    $end = strtotime($to);
    foreach (hr_all("SELECT es.work_date, s.name, s.start_time, s.end_time, s.is_overnight FROM $main.employee_schedules es JOIN $main.shifts s ON s.shift_id = es.shift_id
                      WHERE es.employee_id = ? AND es.work_date BETWEEN DATE_SUB(?, INTERVAL 1 DAY) AND ?", [$employeeId, date('Y-m-d', $start), date('Y-m-d', $end)]) as $row) {
        $shiftStart = strtotime($row['work_date'] . ' ' . $row['start_time']);
        $shiftEnd = strtotime($row['work_date'] . ' ' . $row['end_time']);
        if ($row['is_overnight'] || $shiftEnd <= $shiftStart) {
            $shiftEnd += 86400;
        }
        if ($start < $shiftEnd && $end > $shiftStart) {
            return $row + ['label' => $row['name'] . ' ' . substr($row['start_time'], 0, 5) . '–' . substr($row['end_time'], 0, 5)];
        }
    }
    return null;
}

/**
 * Can this employee be given work from $from to $to (datetimes)?
 * Returns ['block' => message|null, 'warn' => message|null, 'state' => on_shift|no_shift|half_day|on_leave, 'shift' => label|null].
 */
function wf_check(string $employeeId, string $from, string $to, string $name = ''): array
{
    static $cache = [];
    $key = "$employeeId|$from|$to";
    if (isset($cache[$key])) {
        return $cache[$key];
    }
    return $cache[$key] = wf_check_uncached($employeeId, $from, $to, $name);
}

function wf_check_uncached(string $employeeId, string $from, string $to, string $name): array
{
    $name = $name !== '' ? $name : (string) (hr_val("SELECT CONCAT(first_name, ' ', last_name) FROM employees WHERE employee_id = ?", [$employeeId]) ?? 'This employee');
    $leave = wf_leave($employeeId, substr($from, 0, 10), substr($to, 0, 10));
    if ($leave && !$leave['half_day']) {
        return ['block' => "$name is on approved " . $leave['leave_type'] . ' (' . hr_date($leave['start_date'], 'M j') . ($leave['end_date'] !== $leave['start_date'] ? '–' . hr_date($leave['end_date'], 'M j') : '') . ') in HR3.',
            'warn' => null, 'state' => 'on_leave', 'shift' => null];
    }
    $shift = wf_shift($employeeId, $from, $to);
    if ($leave) {
        return ['block' => null, 'warn' => "$name has a half-day (" . $leave['half_day'] . ') ' . $leave['leave_type'] . ' that day.', 'state' => 'half_day', 'shift' => $shift['label'] ?? null];
    }
    if (!$shift) {
        return ['block' => null, 'warn' => "$name has no HR3 shift at that time, so this counts as overtime. Add it in Shift & Schedule if needed.", 'state' => 'no_shift', 'shift' => null];
    }
    return ['block' => null, 'warn' => null, 'state' => 'on_shift', 'shift' => $shift['label']];
}

/**
 * <option> tags for a list of [employee_id => name], on-shift people first and people on leave marked and
 * disabled, for the time $from–$to.
 */
function wf_options(array $people, string $from, string $to, $selected = null, string $blank = 'Select…'): string
{
    $rows = [];
    foreach ($people as $id => $name) {
        $check = wf_check((string) $id, $from, $to, (string) $name);
        $rows[] = [$id, $name, $check];
    }
    $order = ['on_shift' => 0, 'half_day' => 1, 'no_shift' => 2, 'on_leave' => 3];
    usort($rows, static fn ($a, $b) => [$order[$a[2]['state']], $a[1]] <=> [$order[$b[2]['state']], $b[1]]);
    $html = '<option value="">' . hr_e($blank) . '</option>';
    foreach ($rows as [$id, $name, $check]) {
        $label = $name . match ($check['state']) { 'on_shift' => ' · on shift ' . $check['shift'], 'half_day' => ' · half-day leave', 'no_shift' => ' · no shift (overtime)', default => ' · ON LEAVE' };
        $html .= '<option value="' . hr_e($id) . '"' . ((string) $selected === (string) $id ? ' selected' : '') . ($check['state'] === 'on_leave' ? ' disabled' : '') . '>' . hr_e($label) . '</option>';
    }
    return $html;
}

/* ======================================================================
 * Staffing planner (CORE1 / CORE2 → HR3)
 * ==================================================================== */

/** The three planned areas: key => [label, setting with its HR department, how the need is worked out]. */
function wf_staffing_areas(): array
{
    return [
        'housekeeping' => ['Housekeeping', 'staffing_dept_housekeeping', 'Rooms to clean ÷ ' . (int) erp_amount_setting('staffing_rooms_per_attendant', 14) . ' per attendant'],
        'frontoffice' => ['Front Office', 'staffing_dept_frontoffice', (int) erp_amount_setting('staffing_frontoffice_base', 3) . ' per day + 1 per ' . (int) erp_amount_setting('staffing_arrivals_per_agent', 20) . ' arrivals'],
        'fnb' => ['Food & Beverage', 'staffing_dept_fnb', (int) erp_amount_setting('staffing_fnb_base', 4) . ' per day + 1 per ' . (int) erp_amount_setting('staffing_guests_per_server', 15) . ' banquet guests'],
    ];
}

/**
 * For each of the next $days: hotel and banquet figures, and per area the staff needed, scheduled and free
 * (active employees of the area's department, not scheduled that day, not on whole-day approved leave).
 */
function wf_staffing(int $days = 7, ?string $start = null): array
{
    $start = $start ?? date('Y-m-d');
    $main = hr_main();
    $perAttendant = max(1, erp_amount_setting('staffing_rooms_per_attendant', 14));
    $perAgent = max(1, erp_amount_setting('staffing_arrivals_per_agent', 20));
    $perServer = max(1, erp_amount_setting('staffing_guests_per_server', 15));
    $hasRooms = (bool) hr_val('SELECT 1 FROM hotel_rooms WHERE is_active = 1 LIMIT 1');
    $stays = hr_all("SELECT arrival, departure FROM hotel_reservations WHERE status IN ('Confirmed', 'Checked in', 'Checked out') AND departure >= ? AND arrival <= DATE_ADD(?, INTERVAL ? DAY)", [$start, $start, $days]);
    $out = [];
    for ($i = 0; $i < $days; $i++) {
        $d = date('Y-m-d', strtotime("$start +$i day"));
        $previous = date('Y-m-d', strtotime("$d -1 day"));
        $inHouse = count(array_filter($stays, static fn ($s) => $s['arrival'] <= $d && $s['departure'] > $d));
        $toClean = count(array_filter($stays, static fn ($s) => $s['arrival'] <= $previous && $s['departure'] > $previous)); // in house last night: check-out or stay-over clean
        $arrivals = count(array_filter($stays, static fn ($s) => $s['arrival'] === $d));
        $departures = count(array_filter($stays, static fn ($s) => $s['departure'] === $d));
        $banquet = hr_one("SELECT COUNT(*) n, COALESCE(SUM(pax), 0) pax FROM rest_events WHERE status = 'Confirmed' AND event_date = ?", [$d]);
        $need = [
            'housekeeping' => $hasRooms ? max($toClean > 0 ? 1 : 0, (int) ceil($toClean / $perAttendant)) : 0,
            'frontoffice' => $hasRooms ? (int) erp_amount_setting('staffing_frontoffice_base', 3) + (int) ceil($arrivals / $perAgent) : 0,
            'fnb' => (int) erp_amount_setting('staffing_fnb_base', 4) + (int) ceil((int) $banquet['pax'] / $perServer),
        ];
        $areas = [];
        foreach (wf_staffing_areas() as $key => [$label, $setting]) {
            $dept = erp_setting($setting);
            $scheduled = $dept === '' ? 0 : (int) hr_val("SELECT COUNT(*) FROM $main.employee_schedules es JOIN employees e ON e.employee_id = es.employee_id
                                                          WHERE es.work_date = ? AND es.shift_id IS NOT NULL AND e.department_id = ?", [$d, $dept]);
            $areas[$key] = ['label' => $label, 'department_id' => $dept, 'need' => $need[$key], 'scheduled' => $scheduled, 'gap' => max(0, $need[$key] - $scheduled)];
        }
        $out[$d] = ['in_house' => $inHouse, 'to_clean' => $toClean, 'arrivals' => $arrivals, 'departures' => $departures,
            'banquets' => (int) $banquet['n'], 'banquet_guests' => (int) $banquet['pax'], 'areas' => $areas];
    }
    return $out;
}

/** Active employees of a department who are free on $date: not scheduled and not on whole-day approved leave. */
function wf_free_employees(string $departmentId, string $date): array
{
    $main = hr_main();
    return hr_all("SELECT e.employee_id, CONCAT(e.first_name, ' ', e.last_name) AS name, p.title AS position FROM employees e LEFT JOIN positions p ON p.position_id = e.position_id
                    WHERE e.department_id = ? AND e.status IN (1, 2)
                      AND NOT EXISTS (SELECT 1 FROM $main.employee_schedules es WHERE es.employee_id = e.employee_id AND es.work_date = ? AND es.shift_id IS NOT NULL)
                      AND NOT EXISTS (SELECT 1 FROM $main.leave_requests l WHERE l.employee_id = e.employee_id AND l.status = 'Approved' AND l.half_day IS NULL AND ? BETWEEN l.start_date AND l.end_date)
                    ORDER BY name", [$departmentId, $date, $date]);
}
