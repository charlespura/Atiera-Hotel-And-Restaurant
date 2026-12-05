<?php
/**
 * HR3 Attendance log (attendance.view).
 *   Department or all scope: attendance insights and predictions (cached 10 minutes), live presence by department,
 *     today's figures and the attendance records of a date range (server-side table, default the last 31 days).
 *     attendance.correction.approve (department or all) also enters or corrects clock times by hand
 *     (hr3_attendance_set(): the timesheet is recalculated, an absence not yet deducted goes away).
 *   Own scope: my insights, today's status, my attendance and the break in / break out buttons.
 */
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/hr.php';
require_once APP_ROOT . '/app/Support/fin.php'; // erp_stat()
require_once APP_ROOT . '/config/heartbeat.php';
updateModuleHeartbeat('Time & Attendance');

// Clock-in / clock-out photos are private files (app/Support/hr3/files.php), shown through include/hr3File.php.
require_once APP_ROOT . '/app/Support/hr3/files.php';
require_once APP_ROOT . '/app/Support/hr3/time.php';
require_once APP_ROOT . '/app/Support/hr3/attendance_insights.php'; // insights, predictions, presence, formatHoursWorked()

date_default_timezone_set('Asia/Manila');

$accessScope = hr_view_scope('attendance.view'); // 'all', 'department' or 'own'
$employeeId = (string) ($_SESSION['employee_id'] ?? '');
$canEnter = empty($_SESSION['rbac_loaded']) || in_array(hr_scope('attendance.correction.approve'), ['department', 'all'], true);
$listFrom = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($_GET['from'] ?? '')) ? $_GET['from'] : date('Y-m-d', strtotime('-31 days'));
$listTo = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($_GET['to'] ?? '')) ? $_GET['to'] : date('Y-m-d');

if (hr_is_post()) {
    hr_csrf_check();

    // Manual clock times change someone's attendance: only who approves attendance corrections for that employee
    // (RBAC attendance.correction.approve: department or all).
    if (isset($_POST['manual_submit'])) {
        $employee_id = hr_in('employee_id');
        $target = hr_one('SELECT employee_id, department_id, user_id FROM employees WHERE employee_id = ? LIMIT 1', [$employee_id]);
        $allowed = $target && hr_scope('attendance.correction.approve') !== null && hr_scope('attendance.correction.approve') !== 'own'
            && hr_can('attendance.correction.approve', ['employee_id' => $target['employee_id'], 'department_id' => $target['department_id']]);
        if (!$allowed) {
            hr_forbidden();
        }
        $work_date = (string) hr_date_in('work_date');
        $clock_in = hr_in('clock_in') ?: null;
        $clock_out = hr_in('clock_out') ?: null;
        $remarks = hr_in('remarks') ?: 'Manual Entry';

        $sched = get_schedule($employee_id, $work_date);
        if (!$sched) {
            hr_flash('danger', "No schedule found for employee on {$work_date}");
        } elseif (empty($target['user_id'])) {
            hr_flash('danger', 'This employee has no linked account (no user_id). Manual clock-in is not allowed.');
        } else {
            $schedule_id = $sched['schedule_id'];
            $user_id = $target['user_id'];
            $clockInDT = $clock_in ? "$work_date $clock_in:00" : null;
            $clockOutDT = $clock_out ? "$work_date $clock_out:00" : null;
            // Overnight shift: a morning clock-in belongs to the next day, and a clock-out before the clock-in too.
            if ($clockInDT && !empty($sched['is_overnight']) && $clock_in < '12:00') {
                $clockInDT = date('Y-m-d H:i:s', strtotime("$clockInDT +1 day"));
            }
            if ($clock_in && $clock_out) {
                $inDT = new DateTime($clockInDT);
                $outDT = new DateTime($clockOutDT);
                while ($outDT < $inDT) {
                    $outDT->modify('+1 day');
                }
                $clockOutDT = $outDT->format('Y-m-d H:i:s'); // saved with the right date, not the work date
            } elseif ($clockOutDT && ($recorded = get_attendance((string) $schedule_id, (string) $user_id)) && !empty($recorded['clock_in'])
                      && strtotime($clockOutDT) <= strtotime($recorded['clock_in'])) {
                $clockOutDT = date('Y-m-d H:i:s', strtotime("$clockOutDT +1 day")); // only a clock-out, after midnight
            }
            // One rule for every way attendance is changed (app/Support/hr3/time.php hr3_attendance_set()): the
            // timesheet is recalculated, an absence not yet deducted goes away and the day's exceptions are checked.
            $set = hr3_attendance_set($employee_id, $work_date, $clockInDT, $clockOutDT, (string) $remarks);
            if (!$set['ok']) {
                hr_flash('danger', $set['error']);
            } else {
                $added = empty($set['before']['clock_in']);
                app_audit($added ? 'attendance.manual.add' : 'attendance.manual.update', ['description' => ($added ? 'Added' : 'Corrected') . " attendance for {$work_date}",
                    'details' => ['employee_id' => $employee_id, 'work_date' => $work_date, 'clock_in' => $set['after']['clock_in'], 'clock_out' => $set['after']['clock_out'], 'remarks' => $remarks],
                    'before' => $set['before']]);
                hr_flash('success', ($added ? 'Attendance added' : 'Attendance updated') . " for {$work_date}");
            }
        }
        hr_redirect(hr_self(array_intersect_key($_GET, ['from' => 1, 'to' => 1])));
    }

    // Break in / break out on my open attendance, inside the shift hours, when the shift allows a break.
    if ($accessScope === 'own' && in_array(hr_in('action'), ['break_in', 'break_out'], true)) {
        $attendance = hr_one("SELECT a.attendance_id, a.break_in, a.break_out, a.clock_in, s.work_date, s.shift_id, sh.start_time, sh.end_time, sh.break_minutes
                                FROM attendance a
                                JOIN employee_schedules s ON a.schedule_id = s.schedule_id
                                JOIN employees e ON s.employee_id = e.employee_id
                                JOIN shifts sh ON s.shift_id = sh.shift_id
                               WHERE e.employee_id = ? AND a.clock_out IS NULL
                               ORDER BY a.clock_in DESC LIMIT 1", [$employeeId]);
        if ($attendance) {
            $clockInDate = date('Y-m-d', strtotime($attendance['clock_in']));
            $shiftStart = strtotime($clockInDate . ' ' . $attendance['start_time']);
            $shiftEnd = strtotime($clockInDate . ' ' . $attendance['end_time']);
            if ($attendance['start_time'] > $attendance['end_time']) {
                $shiftEnd += 24 * 3600;
            }
            $nowTimestamp = time();
            $breakAllowed = (int) $attendance['break_minutes'];
            if ($nowTimestamp < $shiftStart || $nowTimestamp > $shiftEnd) {
                hr_flash('danger', 'Cannot record break outside shift hours.');
            } elseif (hr_in('action') === 'break_in' && !$attendance['break_in']) {
                if ($breakAllowed === 0) {
                    hr_flash('danger', 'This shift does not allow a break.');
                } else {
                    hr_exec('UPDATE attendance SET break_in = ? WHERE attendance_id = ? LIMIT 1', [date('Y-m-d H:i:s'), $attendance['attendance_id']]);
                    hr_flash('success', 'Break started.');
                }
            } elseif (hr_in('action') === 'break_out' && $attendance['break_in'] && !$attendance['break_out']) {
                if ($breakAllowed === 0) {
                    hr_flash('danger', 'This shift does not allow a break.');
                } else {
                    $breakDurationMinutes = ($nowTimestamp - strtotime($attendance['break_in'])) / 60;
                    $breakViolation = 0;
                    $overMinutes = 0;
                    if ($breakDurationMinutes > $breakAllowed) {
                        $breakViolation = 1;
                        $overMinutes = round($breakDurationMinutes - $breakAllowed, 2);
                    }
                    hr_exec('UPDATE attendance SET break_out = ?, break_violation = ?, break_over_minutes = ? WHERE attendance_id = ? LIMIT 1',
                        [date('Y-m-d H:i:s'), $breakViolation, (float) $overMinutes, $attendance['attendance_id']]);
                    hr_flash($breakViolation ? 'danger' : 'success', $breakViolation ? "Break exceeded allowed {$breakAllowed} minutes by {$overMinutes} minutes." : 'Break ended.');
                }
            }
        }
        hr_redirect(hr_self());
    }
    hr_redirect(hr_self());
}

/* Rows for the attendance records table: server-side DataTables (app/Support/datatables.php), one page at a time
   within the chosen dates. Same scope as the table: everyone, or the manager's own department. */
require_once APP_ROOT . '/app/Support/datatables.php';
$attendanceFilter = (string) ($_GET['filter'] ?? 'all');
$validAttendanceFilters = ['all', 'late', 'missing_clock_out', 'break_violation', 'no_photo'];
if (!in_array($attendanceFilter, $validAttendanceFilters, true)) {
    $attendanceFilter = 'all';
}
if (hr_dt_requested()) {
    $dtScope = hr_view_scope('attendance.view');
    if ($dtScope === 'own') {
        http_response_code(403);
        hr_dt_send(['error' => 'You can only see your own attendance.']);
    }
    $dtFrom = $listFrom;
    $dtTo = $listTo;
    $dtWhere = 's.work_date BETWEEN ? AND ?';
    $dtParams = [$dtFrom, $dtTo];
    $lateGrace = max(0, (int) hr3_rules()['grace']);
    $lateSql = "sh.start_time IS NOT NULL AND a.clock_in IS NOT NULL AND a.clock_in > DATE_ADD(CONCAT(s.work_date, ' ', sh.start_time), INTERVAL {$lateGrace} MINUTE)";
    // No clock-out only counts as missing once the shift has ended (overnight shifts end the next day);
    // without a shift end time, once the work date is over. Before that the person is still working.
    $missingOutSql = "a.clock_out IS NULL AND (CASE WHEN sh.end_time IS NULL THEN s.work_date < CURDATE()
        ELSE NOW() > DATE_ADD(CONCAT(s.work_date, ' ', sh.end_time), INTERVAL IF(sh.is_overnight = 1 OR sh.end_time <= sh.start_time, 1, 0) DAY) END)";
    if ($attendanceFilter === 'late') {
        $dtWhere .= " AND ($lateSql)";
    } elseif ($attendanceFilter === 'missing_clock_out') {
        $dtWhere .= " AND ($missingOutSql)";
    } elseif ($attendanceFilter === 'break_violation') {
        $dtWhere .= ' AND a.break_violation = 1';
    } elseif ($attendanceFilter === 'no_photo') {
        $dtWhere .= " AND (NULLIF(a.clock_in_image, '') IS NULL OR NULLIF(a.clock_out_image, '') IS NULL)";
    }
    if ($dtScope === 'department') {
        $dtWhere .= ' AND e.department_id = ?';
        $dtParams[] = (string) (hr_one('SELECT department_id FROM employees WHERE employee_id = ?', [$employeeId])['department_id'] ?? '');
    }
    $statusSql = "CASE WHEN ($missingOutSql) THEN 'Missing out' WHEN a.break_violation = 1 THEN 'Break over' WHEN ($lateSql) THEN CONCAT('Late ', CEIL(TIMESTAMPDIFF(SECOND, CONCAT(s.work_date, ' ', sh.start_time), a.clock_in) / 60), 'm') WHEN a.clock_out IS NULL THEN 'Working' ELSE 'On time' END";
    $dtTime = static fn ($value): string => !empty($value) ? date('H:i', strtotime((string) $value)) : '—';
    $dtDate = static fn ($value): string => !empty($value) ? date('D, M j', strtotime((string) $value)) : '—';
    $dtHours = static function ($value): string {
        if ($value === null || $value === '') {
            return '—';
        }
        $minutes = max(0, (int) round((float) $value * 60));
        return intdiv($minutes, 60) . 'h ' . ($minutes % 60) . 'm';
    };
    // Photos are private files served through include/hr3File.php and enlarged in the page's dialog.
    $dtPhoto = static function (array $row, string $kind): string {
        if (empty($row[$kind . '_image'])) {
            $label = $kind === 'clock_in' ? 'Clock-in photo missing' : 'Clock-out photo missing';
            return '<span class="attendance-photo-placeholder" aria-label="' . $label . '" title="' . $label . '"></span>';
        }
        $url = htmlspecialchars(hr3_file_url($kind, (string) $row['attendance_id']), ENT_QUOTES, 'UTF-8');
        $label = $kind === 'clock_in' ? 'Clock-in photo' : 'Clock-out photo';
        return '<a class="attendance-photo-link" href="' . $url . '" data-attendance-photo="' . $url . '" data-photo-label="' . $label
            . '" aria-label="View ' . $label . '"><img src="' . $url . '" loading="lazy" alt="' . $label . '"></a>';
    };
    hr_dt_send(hr_dt_query(
        'e.employee_id, e.first_name, e.last_name, d.name AS department_name, p.title AS position, s.work_date, sh.start_time, a.attendance_id,
         a.clock_in, a.clock_out, a.break_in, a.break_out, a.break_violation, a.break_over_minutes, a.clock_in_image, a.clock_out_image,
         a.hours_worked, a.remarks, (' . $missingOutSql . ') AS missing_out',
        'attendance a JOIN employee_schedules s ON a.schedule_id = s.schedule_id
         JOIN employees e ON s.employee_id = e.employee_id LEFT JOIN departments d ON e.department_id = d.department_id
         LEFT JOIN positions p ON e.position_id = p.position_id LEFT JOIN shifts sh ON s.shift_id = sh.shift_id',
        $dtWhere, $dtParams,
        [
            ['order' => 'e.last_name, e.first_name', 'search' => "CONCAT_WS(' ', e.first_name, e.last_name, e.employee_id, d.name, p.title)"],
            ['order' => 's.work_date', 'search' => 's.work_date'],
            ['order' => 'a.clock_in', 'search' => 'a.clock_in'],
            ['order' => 'a.break_in', 'search' => 'a.break_in'],
            ['order' => 'a.hours_worked', 'search' => null],
            ['order' => "CASE WHEN ($missingOutSql) THEN 0 WHEN a.break_violation = 1 THEN 1 WHEN ($lateSql) THEN 2 WHEN a.clock_out IS NULL THEN 3 ELSE 4 END", 'search' => "CONCAT(($statusSql), ' ', COALESCE(a.remarks, ''))"],
            ['order' => null, 'search' => null],
        ],
        's.work_date DESC, e.employee_id',
        static function (array $row) use ($dtTime, $dtDate, $dtHours, $dtPhoto, $lateGrace): array {
            $e = static fn ($value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
            $employeeMeta = array_values(array_filter([(string) ($row['position'] ?? ''), (string) ($row['department_name'] ?? '')], static fn ($value) => trim($value) !== ''));
            $employee = '<span class="attendance-employee-name" title="ID: ' . $e($row['employee_id']) . '"><strong>'
                . $e(trim((string) $row['first_name'] . ' ' . (string) $row['last_name'])) . '</strong></span>';
            if ($employeeMeta) {
                $employee .= '<small class="hr-muted attendance-employee-meta">' . $e(implode(' · ', $employeeMeta)) . '</small>';
            }
            if (trim((string) ($row['remarks'] ?? '')) !== '') {
                $employee .= '<details class="attendance-remarks"><summary>Remarks</summary><span>' . nl2br($e($row['remarks'])) . '</span></details>';
            }

            $timeIn = $dtTime($row['clock_in'] ?? null);
            $timeOut = $dtTime($row['clock_out'] ?? null);
            $overnight = !empty($row['clock_in']) && !empty($row['clock_out'])
                && date('Y-m-d', strtotime((string) $row['clock_out'])) > date('Y-m-d', strtotime((string) $row['clock_in']));
            $time = '<span class="attendance-time">' . $e($timeIn) . ' → ' . $e($timeOut)
                . ($overnight ? ' <small class="attendance-next-day">+1d</small>' : '') . '</span>';

            $break = '<span class="hr-muted">—</span>';
            if (!empty($row['break_in']) || !empty($row['break_out'])) {
                $breakIn = $dtTime($row['break_in'] ?? null);
                $breakOut = $dtTime($row['break_out'] ?? null);
                $duration = '';
                if (!empty($row['break_in']) && !empty($row['break_out'])) {
                    $durationMinutes = max(0, (int) round((strtotime((string) $row['break_out']) - strtotime((string) $row['break_in'])) / 60));
                    $duration = ' (' . $durationMinutes . ' min)';
                }
                $break = '<span class="attendance-time">' . $e($breakIn) . ' → ' . $e($breakOut) . $e($duration) . '</span>';
            }

            $lateMinutes = 0;
            if (!empty($row['clock_in']) && !empty($row['start_time'])) {
                $shiftStart = strtotime((string) $row['work_date'] . ' ' . (string) $row['start_time']);
                $clockIn = strtotime((string) $row['clock_in']);
                if ($clockIn > $shiftStart + $lateGrace * 60) {
                    $lateMinutes = (int) ceil(($clockIn - $shiftStart) / 60);
                }
            }
            if (!empty($row['missing_out'])) {
                $status = '<span class="hr-badge hr-badge-danger attendance-status-missing">Missing out</span>';
            } elseif (!empty($row['break_violation'])) {
                $over = (int) round((float) ($row['break_over_minutes'] ?? 0));
                $status = '<span class="hr-badge hr-badge-danger" title="Break exceeded by ' . $over . ' min">Break over</span>';
            } elseif ($lateMinutes > 0) {
                $status = '<span class="hr-badge hr-badge-warning attendance-status-late">Late ' . $lateMinutes . 'm</span>';
            } elseif (empty($row['clock_out'])) {
                $status = '<span class="hr-badge hr-badge-info">Working</span>';
            } else {
                $status = '<span class="hr-badge hr-badge-success">On time</span>';
            }

            return [
                $employee,
                $e($dtDate($row['work_date'] ?? null)),
                $time,
                $break,
                $e($dtHours($row['hours_worked'] ?? null)),
                $status,
                '<span class="attendance-photo-pair">' . $dtPhoto($row, 'clock_in') . $dtPhoto($row, 'clock_out') . '</span>',
            ];
        }
    ));
}

$tone = static fn (string $type): string => ['warning' => 'hr-badge-warning', 'success' => 'hr-badge-success', 'danger' => 'hr-badge-danger'][$type] ?? 'hr-badge-info';
$riskTone = static fn ($confidence): string => (int) $confidence > 70 ? 'hr-badge-danger' : ((int) $confidence > 50 ? 'hr-badge-warning' : 'hr-badge-success');

if ($accessScope !== 'own') {
    // Managers see their department.
    $userDeptId = $accessScope === 'department' && $employeeId !== '' ? hr_val('SELECT department_id FROM employees WHERE employee_id = ? LIMIT 1', [$employeeId]) : null;
    $heatmap_data = getRealTimeHeatmap();
    $insights = attendance_insights_cached('insights', [null, $userDeptId], fn () => getAIAttendanceInsights(null, $userDeptId));
    $predictions = attendance_insights_cached('predictions', [], fn () => getAIPredictions());

    $inDept = $accessScope === 'department' && !empty($userDeptId);
    $deptFilter = $inDept ? ' AND e.department_id = ? ' : '';
    $deptParams = $inDept ? [(string) $userDeptId] : [];
    $today = date('Y-m-d');
    $empCount = hr_val("SELECT COUNT(*) FROM employees e WHERE 1=1 $deptFilter", $deptParams) ?? 0;
    $totalSched = hr_val("SELECT COUNT(*) FROM employee_schedules es JOIN employees e ON e.employee_id = es.employee_id WHERE es.work_date = ? $deptFilter", array_merge([$today], $deptParams)) ?? 0;
    $totalAtt = hr_val("SELECT COUNT(*) FROM attendance a JOIN employee_schedules es ON a.schedule_id = es.schedule_id JOIN employees e ON e.employee_id = es.employee_id
                         WHERE es.work_date = ? $deptFilter", array_merge([$today], $deptParams)) ?? 0;
    $totalHours = round((float) (hr_val("SELECT SUM(a.hours_worked) FROM attendance a JOIN employee_schedules es ON a.schedule_id = es.schedule_id JOIN employees e ON e.employee_id = es.employee_id
                                          WHERE es.work_date = ? $deptFilter", array_merge([$today], $deptParams)) ?? 0), 2);
    $employeeMap = [];
    if ($canEnter) {
        $empSql = "SELECT employee_id, CONCAT(first_name,' ',last_name) AS name FROM employees WHERE 1=1";
        $empParams = [];
        if ($accessScope === 'department' && $userDeptId) {
            $empSql .= ' AND department_id = ?';
            $empParams[] = (string) $userDeptId;
        }
        $employeeMap = array_column(hr_all($empSql . ' ORDER BY name', $empParams), 'name', 'employee_id');
    }
} else {
    if ($employeeId === '') {
        header('Location: ../index.php');
        exit;
    }
    $personalInsights = attendance_insights_cached('insights', [$employeeId], fn () => getAIAttendanceInsights($employeeId));
    $personalPredictions = attendance_insights_cached('predictions', [$employeeId], fn () => getAIPredictions($employeeId));
    $myAttendance = hr_all("SELECT s.work_date, a.attendance_id, a.clock_in, a.clock_out, a.break_in, a.break_out, a.hours_worked, a.remarks
                              FROM attendance a
                              JOIN users u ON a.user_id = u.user_id
                              JOIN employee_schedules s ON a.schedule_id = s.schedule_id
                              JOIN employees e ON s.employee_id = e.employee_id
                             WHERE e.employee_id = ?
                             ORDER BY s.work_date DESC, a.clock_in DESC", [$employeeId]);
    $latest = hr_one('SELECT a.clock_in, a.clock_out, a.break_in, a.break_out FROM attendance a JOIN employee_schedules s ON a.schedule_id = s.schedule_id
                       WHERE s.employee_id = ? ORDER BY a.clock_in DESC LIMIT 1', [$employeeId]) ?? [];
    // Hours worked so far on the latest attendance, less the break.
    $worked = 0;
    if (!empty($latest['clock_in'])) {
        $worked = (strtotime($latest['clock_out'] ?: 'now') - strtotime($latest['clock_in']));
        if (!empty($latest['break_in'])) {
            $worked -= strtotime($latest['break_out'] ?: 'now') - strtotime($latest['break_in']);
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Attendance log'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Time and attendance', 'attendance'); ?>

<?php if ($accessScope !== 'own'): ?>
<div class="hr-grid hr-grid-4">
  <?= erp_stat('Employees', (string) $empCount, $inDept ? 'In your department' : 'All departments') ?>
  <?= erp_stat('Scheduled today', (string) $totalSched, hr_date($today)) ?>
  <?= erp_stat('Attendance today', (string) $totalAtt, 'Clock-ins on today\'s schedule') ?>
  <?= erp_stat('Hours worked today', (string) $totalHours, 'Recorded so far') ?>
</div>

<div class="<?= $canEnter ? 'hr-split hr-split-form' : '' ?>">
  <div>
    <section class="hr-card">
      <div class="hr-card-title">Attendance insights <small>Updated every 10 minutes</small></div>
      <div class="hr-grid hr-grid-3">
        <?php foreach ($insights as $insight): ?>
          <div class="hr-stat"><div class="hr-stat-label"><span class="hr-badge <?= $tone((string) ($insight['type'] ?? '')) ?>"><?= hr_e(ucfirst((string) ($insight['type'] ?? 'info'))) ?></span></div>
            <div style="font-weight:600;margin:8px 0 4px"><?= hr_e($insight['title']) ?></div><div class="hr-stat-note"><?= hr_e($insight['message']) ?></div></div>
        <?php endforeach; ?>
      </div>
    </section>

    <section class="hr-card">
      <div class="hr-card-title">Workforce presence now <small>By department</small></div>
      <div class="ui-table-scroll"><table class="ui-table" data-no-datatable><thead><tr><th>Department</th><th class="hr-num">Present</th><th class="hr-num">On break</th><th>Presence</th></tr></thead><tbody>
      <?php foreach ($heatmap_data['data'] as $dept): ?>
        <tr>
          <td data-label="Department"><strong><?= hr_e($dept['department']) ?></strong></td>
          <td data-label="Present" class="hr-num"><?= (int) $dept['present'] ?> / <?= (int) $dept['total'] ?></td>
          <td data-label="On break" class="hr-num"><?= (int) $dept['on_break'] ?></td>
          <td data-label="Presence"><div style="display:flex;align-items:center;gap:8px"><div style="flex:1;min-width:80px;height:8px;border-radius:99px;background:var(--border)" role="progressbar" aria-valuenow="<?= (int) $dept['percentage'] ?>" aria-valuemin="0" aria-valuemax="100" aria-label="<?= hr_e($dept['department']) ?> presence"><div style="height:8px;border-radius:99px;background:var(--accent);width:<?= (int) $dept['percentage'] ?>%"></div></div><span><?= (int) $dept['percentage'] ?>%</span></div></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$heatmap_data['data']) echo hr_empty(4, 'No departments to show.'); ?>
      </tbody></table></div>
    </section>

    <?php if (!empty($predictions)): ?>
    <section class="hr-card">
      <div class="hr-card-title">Predictive alerts <small>From recent attendance patterns</small></div>
      <div class="ui-table-scroll"><table class="ui-table" data-no-datatable><thead><tr><th>About</th><th>Alert</th><th>Risk</th></tr></thead><tbody>
      <?php foreach ($predictions as $prediction): $type = $prediction['type'] ?? ''; ?>
        <?php if ($type === 'employee'): ?>
          <tr><td data-label="About"><strong><?= hr_e($prediction['employee'] ?? 'Unknown Employee') ?></strong><br><small class="hr-muted"><?= hr_e($prediction['department'] ?? 'N/A') ?></small></td>
            <td data-label="Alert"><?= hr_e($prediction['prediction'] ?? 'No prediction available') ?><?= isset($prediction['reason']) ? '<br><small class="hr-muted">' . hr_e($prediction['reason']) . '</small>' : '' ?></td>
            <td data-label="Risk"><span class="hr-badge <?= $riskTone($prediction['confidence'] ?? 0) ?>"><?= hr_e((string) ($prediction['confidence'] ?? 'N/A')) ?></span></td></tr>
        <?php elseif ($type === 'department'): ?>
          <tr><td data-label="About"><strong><?= hr_e($prediction['department'] ?? 'Unknown Department') ?></strong><br><small class="hr-muted">Department</small></td>
            <td data-label="Alert"><?= hr_e($prediction['prediction'] ?? 'No prediction available') ?><?= isset($prediction['recommendation']) ? '<br><small class="hr-muted">Recommendation: ' . hr_e($prediction['recommendation']) . '</small>' : '' ?></td>
            <td data-label="Risk"><span class="hr-badge hr-badge-warning">Department</span></td></tr>
        <?php elseif ($type === 'peak'): ?>
          <tr><td data-label="About"><strong>Peak hour</strong></td><td data-label="Alert"><?= hr_e($prediction['message'] ?? 'No message available') ?></td><td data-label="Risk"><span class="hr-badge hr-badge-info">Info</span></td></tr>
        <?php endif; ?>
      <?php endforeach; ?>
      </tbody></table></div>
    </section>
    <?php endif; ?>
  </div>

  <?php if ($canEnter): ?>
  <aside class="hr-card">
    <div class="hr-card-title">Manual clock in / out <small>For a scheduled day</small></div>
    <form method="post" class="hr-form"><?= hr_csrf_field() ?>
      <label class="hr-field"><span>Employee</span><select name="employee_id" required><?= hr_options_map($employeeMap, null, true, 'Select employee…') ?></select></label>
      <label class="hr-field"><span>Work date</span><input type="date" name="work_date" required></label>
      <div class="hr-form-row">
        <label class="hr-field"><span>Clock in</span><input type="time" name="clock_in"></label>
        <label class="hr-field"><span>Clock out</span><input type="time" name="clock_out"></label>
      </div>
      <label class="hr-field"><span>Remarks</span><textarea name="remarks" rows="2" placeholder="Manual Entry"></textarea></label>
      <p class="hr-muted" style="margin:0">Fill one or both times. The timesheet is recalculated and an absence not yet deducted goes away.</p>
      <button class="ui-button ui-button-primary" type="submit" name="manual_submit" value="1">Save attendance</button>
    </form>
  </aside>
  <?php endif; ?>
</div>

<section class="hr-card">
  <div class="hr-card-title">Attendance records <small><?= hr_e(hr_date($listFrom)) ?> – <?= hr_e(hr_date($listTo)) ?></small></div>
  <form method="get" class="hr-filters">
    <label class="hr-field"><span>From</span><input type="date" name="from" value="<?= hr_e($listFrom) ?>"></label>
    <label class="hr-field"><span>To</span><input type="date" name="to" value="<?= hr_e($listTo) ?>"></label>
    <input type="hidden" name="filter" value="<?= hr_e($attendanceFilter) ?>">
    <div class="hr-actions"><button class="ui-button ui-button-primary" type="submit">Show</button><a class="ui-button ui-button-secondary" href="<?= hr_e(hr_self()) ?>">Last 31 days</a>
      <a class="ui-button ui-button-secondary" href="<?= hr_e(app_url('/timeAndattendance/employeeAttendanceReport.php?' . http_build_query(['start' => $listFrom, 'end' => $listTo]))) ?>">Export PDF</a></div>
  </form>
  <?php $attendanceFilters = ['all' => 'All', 'late' => 'Late', 'missing_clock_out' => 'Missing clock-out', 'break_violation' => 'Break violations', 'no_photo' => 'No photo']; ?>
  <nav class="attendance-filter-buttons" aria-label="Filter attendance records">
    <?php foreach ($attendanceFilters as $filterValue => $filterLabel): ?>
      <a class="ui-action<?= $attendanceFilter === $filterValue ? ' attendance-filter-active' : '' ?>" href="<?= hr_e(hr_self(['from' => $listFrom, 'to' => $listTo, 'filter' => $filterValue])) ?>"<?= $attendanceFilter === $filterValue ? ' aria-current="page"' : '' ?>><?= hr_e($filterLabel) ?></a>
    <?php endforeach; ?>
  </nav>
  <div class="ui-table-scroll">
    <table id="attendanceTable" class="ui-table attendance-logs-table" data-dt-server="<?= hr_e(hr_self(['dt' => 1, 'from' => $listFrom, 'to' => $listTo, 'filter' => $attendanceFilter])) ?>" data-order='[[1, "desc"]]'>
      <thead><tr><th>Employee</th><th>Date</th><th>Time</th><th>Break</th><th class="hr-num">Hours</th><th>Status</th><th data-orderable="false">Photos</th></tr></thead>
      <tbody><tr><td colspan="7">No attendance records found for these dates.</td></tr></tbody>
    </table>
  </div>
  <dialog id="attendancePhotoDialog" class="attendance-photo-dialog" aria-label="Attendance photo">
    <button class="attendance-photo-close" type="button" aria-label="Close photo">×</button>
    <img id="attendancePhotoDialogImage" src="" alt="">
  </dialog>
  <script>
  (function () {
    var dialog = document.getElementById('attendancePhotoDialog');
    var image = document.getElementById('attendancePhotoDialogImage');
    if (!dialog || !image) return;
    document.addEventListener('click', function (event) {
      var link = event.target.closest && event.target.closest('[data-attendance-photo]');
      if (link) {
        event.preventDefault();
        image.src = link.getAttribute('data-attendance-photo');
        image.alt = link.getAttribute('data-photo-label') || 'Attendance photo';
        if (typeof dialog.showModal === 'function') dialog.showModal();
        else window.open(image.src, '_blank', 'noopener');
        return;
      }
      if (event.target.closest && event.target.closest('.attendance-photo-close')) dialog.close();
    });
    dialog.addEventListener('click', function (event) {
      if (event.target === dialog) dialog.close();
    });
    dialog.addEventListener('close', function () { image.removeAttribute('src'); });
  })();
  </script>
</section>

<?php else: ?>
<div class="hr-grid hr-grid-3">
  <?= erp_stat("Today's status", !empty($latest['clock_in']) ? (empty($latest['clock_out']) ? 'Clocked in' : 'Clocked out') : 'Not clocked in',
      !empty($latest['clock_in']) ? 'Clocked in at ' . date('H:i', strtotime($latest['clock_in'])) : 'Latest attendance') ?>
  <?= erp_stat('Hours worked', formatHoursWorked(max(0, $worked) / 3600) ?: '0 min', 'Latest attendance, less the break') ?>
  <?= erp_stat('Break', !empty($latest['break_in']) && empty($latest['break_out']) ? 'On break' : (!empty($latest['break_out']) ? 'Taken' : 'Not taken'),
      !empty($latest['break_in']) && empty($latest['break_out']) ? 'Since ' . date('H:i', strtotime($latest['break_in'])) : 'Latest attendance') ?>
</div>

<section class="hr-card">
  <div class="hr-card-title">My attendance insights <small>Updated every 10 minutes</small></div>
  <div class="hr-grid hr-grid-3">
    <?php foreach ($personalInsights as $insight): ?>
      <div class="hr-stat"><div style="font-weight:600;margin-bottom:4px"><?= hr_e($insight['title']) ?></div><div class="hr-stat-note"><?= hr_e($insight['message']) ?></div></div>
    <?php endforeach; ?>
    <?php if (!empty($personalPredictions[0]['prediction'])): ?>
      <div class="hr-stat"><div style="font-weight:600;margin-bottom:4px">Suggestion</div><div class="hr-stat-note"><?= hr_e($personalPredictions[0]['prediction']) ?></div></div>
    <?php endif; ?>
  </div>
</section>

<section class="hr-card">
  <div class="hr-card-title">My attendance <small>Break in and break out while you are clocked in</small></div>
  <form method="post" id="breakForm"><?= hr_csrf_field() ?></form>
  <div class="ui-table-scroll"><table class="ui-table" data-order='[[0, "desc"]]'><thead><tr><th>Work date</th><th>Clock in</th><th>Clock out</th><th>Break in</th><th>Break out</th><th>Break</th><th>Hours worked</th><th>Remarks</th></tr></thead><tbody>
  <?php foreach ($myAttendance as $row): ?>
    <tr>
      <td data-label="Work date" style="white-space:nowrap"><?= hr_e($row['work_date'] ?? '') ?></td>
      <td data-label="Clock in" style="white-space:nowrap"><?= hr_e($row['clock_in'] ?? '') ?></td>
      <td data-label="Clock out" style="white-space:nowrap"><?= hr_e($row['clock_out'] ?? '') ?></td>
      <td data-label="Break in" style="white-space:nowrap"><?= hr_e($row['break_in'] ?? 'Not Started') ?></td>
      <td data-label="Break out" style="white-space:nowrap"><?= hr_e($row['break_out'] ?? 'Not Ended') ?></td>
      <td data-label="Break">
        <?php if (!$row['break_in'] && $row['clock_in'] && !$row['clock_out']): ?>
          <button class="ui-action ui-action-approve" type="submit" form="breakForm" name="action" value="break_in">Break in</button>
        <?php elseif ($row['break_in'] && !$row['break_out']): ?>
          <button class="ui-action ui-action-reject" type="submit" form="breakForm" name="action" value="break_out">Break out</button>
        <?php else: ?><span class="hr-muted">Completed</span><?php endif; ?>
      </td>
      <td data-label="Hours worked"><?= hr_e(formatHoursWorked($row['hours_worked'])) ?></td>
      <td data-label="Remarks"><?= hr_e($row['remarks'] ?? '') ?></td>
    </tr>
  <?php endforeach; ?>
  <?php if (!$myAttendance) echo hr_empty(8, 'No attendance records found.'); ?>
  </tbody></table></div>
</section>
<?php endif; ?>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
