<?php
/**
 * HR3 Absences (attendance.view; all departments, managers their own department): the absences found by the
 * detection (hr3_detect_absences(), also run hourly by cronjobAbsence.php) and the ones HR records by hand.
 *   attendance.correction.approve (all): decide an absence (hr3_absence_decide(): unexcused, excused or covered by
 *     leave; deducted or final ones are kept) and record one by hand (only a scheduled shift with no clock-in).
 *   attendance.correction.approve (department or all): run the detection for a date range (at most 92 days).
 *   Fix: they worked after all; opens Corrections → File for an employee with the day filled in.
 * ?decide=ID opens the decision form, ?new=1 the manual absence form.
 */
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/hr.php';
require_once APP_ROOT . '/app/Support/fin.php'; // erp_stat()
require_once APP_ROOT . '/app/Support/hr3/exceptions.php'; // hr3_absence_decide()
require_once APP_ROOT . '/app/Support/hr3/time.php'; // hr3_detect_absences(), hr3_locked()

$accessScope = hr_view_scope('attendance.view'); // 'all', 'department' or 'own'
$userDepartmentId = (string) ($_SESSION['department_id'] ?? '');
// Changing absences (decisions, manual absences) needs attendance.correction.approve for all departments.
$canManageAbsences = hr_scope('attendance.correction.approve') === 'all';
$canDetect = in_array(hr_scope('attendance.correction.approve'), ['department', 'all'], true);

if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');
    $back = array_intersect_key($_GET, array_flip(['employee_id', 'date_from', 'date_to', 'status', 'absence_type', 'auto_detected']));

    /* Decide an absence: one rule for this page and Attendance → Exceptions (hr3_absence_decide() in
       app/Support/hr3/exceptions.php): unexcused (deducted in the next payroll), excused (no deduction, with a reason)
       or covered by leave (a leave request is filed and approved, so the balance is used). Absences already deducted,
       or on dates whose cut-off or payroll is closed, are final. The amount is worked out by payroll. */
    if ($action === 'decide') {
        if (!$canManageAbsences) {
            hr_forbidden();
        }
        $result = hr3_absence_decide(hr_in('absence_id'), hr_in('decision'), hr_in('reason'), (int) hr_in('leave_type_id'));
        hr_flash($result['ok'] ? 'success' : 'danger', $result['message']);
        hr_redirect(hr_self($result['ok'] ? $back : $back + ['decide' => hr_in('absence_id')]));
    }

    /* Manual absence: only on a scheduled shift with no clock-in (the detection does the same every day). */
    if ($action === 'create') {
        if (!$canManageAbsences) {
            hr_forbidden();
        }
        $employeeId = hr_in('employee_id');
        $absenceDate = (string) hr_date_in('absence_date');
        $reason = hr_in('reason') ?: 'Recorded by HR';
        $schedule = hr_one("SELECT es.schedule_id FROM employee_schedules es WHERE es.employee_id = ? AND es.work_date = ? AND es.status = 'scheduled' AND es.shift_id IS NOT NULL", [$employeeId, $absenceDate]);
        $ok = false;
        if (!$schedule) {
            hr_flash('danger', 'There is no scheduled shift on that date: an absence needs a work day.');
        } elseif (hr_val('SELECT 1 FROM attendance WHERE schedule_id = ? AND clock_in IS NOT NULL', [$schedule['schedule_id']])) {
            hr_flash('danger', 'The employee clocked in that day: correct the attendance instead.');
        } elseif (hr_val('SELECT 1 FROM absences WHERE schedule_id = ?', [$schedule['schedule_id']])) {
            hr_flash('danger', 'That absence is already recorded.');
        } elseif (hr3_locked($absenceDate)) {
            hr_flash('danger', 'The payroll for that date is approved.');
        } else {
            hr_exec("INSERT INTO absences (schedule_id, employee_id, absence_date, absence_type, days, reason, auto_detected, status, reviewed_by, reviewed_at)
                     VALUES (?, ?, ?, 'Unexcused', 1, ?, 0, 'Recorded', ?, NOW())", [$schedule['schedule_id'], $employeeId, $absenceDate, $reason, $_SESSION['user_id'] ?? null]);
            hr_flash('success', 'Absence recorded (unexcused until it is excused or covered by leave).');
            $ok = true;
        }
        hr_redirect(hr_self($ok ? $back : $back + ['new' => 1]));
    }

    /* Absence detection for a date range: the same rule and limits as cronjobAbsence.php from the browser. */
    if ($action === 'detect') {
        if (!$canDetect) {
            hr_forbidden();
        }
        $start = hr_date_in('start_date');
        $end = hr_date_in('end_date');
        if (!$start || !$end) {
            hr_flash('danger', 'Please select start and end dates.');
        } else {
            if ($end < $start) {
                [$start, $end] = [$end, $start];
            }
            // At most 92 days (a quarter), so a typo cannot scan years.
            if ((strtotime($end) - strtotime($start)) / 86400 > 92) {
                $start = date('Y-m-d', strtotime("$end -92 days"));
            }
            try {
                $detected = hr3_detect_absences($start, $end);
                app_audit('attendance.absence.detect', ['description' => "Detected absences from $start to $end ($detected found)", 'details' => ['start' => $start, 'end' => $end, 'detected' => $detected]]);
                hr_flash('success', $detected > 0 ? "Absence detection completed: $detected absences found." : 'Absence detection completed. No new absences found.');
            } catch (Throwable $error) {
                error_log('Absence detection failed: ' . $error->getMessage());
                hr_flash('danger', 'Absence detection failed. See the server log.');
            }
        }
        hr_redirect(hr_self($back));
    }
    hr_redirect(hr_self($back));
}

/* ---------------- Filters ---------------- */
$where = [];
$params = [];
$search = hr_get('employee_id');
if ($search !== '') { // name or ID
    $where[] = "(a.employee_id LIKE ? OR CONCAT(e.first_name, ' ', e.last_name) LIKE ?)";
    array_push($params, "%$search%", "%$search%");
}
if (hr_get('date_from') !== '') {
    $where[] = 'a.absence_date >= ?';
    $params[] = hr_get('date_from');
}
if (hr_get('date_to') !== '') {
    $where[] = 'a.absence_date <= ?';
    $params[] = hr_get('date_to');
}
if (hr_get('status') !== '') {
    $where[] = 'a.status = ?';
    $params[] = hr_get('status');
}
if (hr_get('absence_type') !== '') {
    $where[] = 'a.absence_type = ?';
    $params[] = hr_get('absence_type');
}
if (hr_get('auto_detected') !== '') {
    $where[] = 'a.auto_detected = ?';
    $params[] = (int) hr_get('auto_detected');
}
if ($accessScope === 'department' && $userDepartmentId) { // managers: their department
    $where[] = 'e.department_id = ?';
    $params[] = $userDepartmentId;
}

$absences = hr_all("SELECT a.*, CONCAT(e.first_name, ' ', e.last_name) AS employee_name, e.employee_code, d.name AS department_name,
                           p.title AS position_title, es.work_date AS scheduled_date, lr.leave_request_id, lr.status AS leave_status, lr.reason AS leave_reason
                      FROM absences a
                      LEFT JOIN employees e ON a.employee_id = e.employee_id
                      LEFT JOIN departments d ON e.department_id = d.department_id
                      LEFT JOIN positions p ON e.position_id = p.position_id
                      LEFT JOIN employee_schedules es ON a.schedule_id = es.schedule_id
                      LEFT JOIN leave_requests lr ON a.employee_id = lr.employee_id AND a.absence_date BETWEEN lr.start_date AND lr.end_date AND lr.status = 'Approved'
                     " . ($where ? 'WHERE ' . implode(' AND ', $where) : '') . '
                     ORDER BY a.absence_date DESC, a.created_at DESC', $params);

/* Today at a glance */
$todayDate = date('Y-m-d');
$employeeCount = (int) hr_val('SELECT COUNT(*) FROM employees WHERE status = 1');
$scheduledToday = (int) hr_val("SELECT COUNT(*) FROM employee_schedules WHERE work_date = ? AND status = 'scheduled'", [$todayDate]);
$attendanceToday = (int) hr_val('SELECT COUNT(*) FROM attendance WHERE DATE(clock_in) = ?', [$todayDate]);
$hoursMinutes = (int) hr_val('SELECT SUM(TIMESTAMPDIFF(MINUTE, clock_in, clock_out)) FROM attendance WHERE DATE(clock_in) = ? AND clock_out IS NOT NULL', [$todayDate]);

$deciding = null;
if ($canManageAbsences && hr_get('decide') !== '') {
    foreach ($absences as $row) {
        if ((string) $row['absence_id'] === hr_get('decide')) {
            $deciding = $row;
        }
    }
    $deciding ??= hr_one("SELECT a.*, CONCAT(e.first_name, ' ', e.last_name) AS employee_name FROM absences a LEFT JOIN employees e ON e.employee_id = a.employee_id WHERE a.absence_id = ?", [hr_get('decide')]);
}
$creating = $canManageAbsences && hr_get('new') !== '';
$employeeMap = [];
if ($creating) {
    foreach (hr_all("SELECT employee_id, CONCAT(first_name, ' ', last_name) AS full_name, employee_code FROM employees WHERE status = 1 ORDER BY first_name") as $emp) {
        $employeeMap[(string) $emp['employee_id']] = $emp['full_name'] . ' (' . $emp['employee_code'] . ')';
    }
}
$leaveTypes = $deciding ? array_column(hr_all('SELECT leave_type_id, leave_name FROM leave_types ORDER BY leave_name'), 'leave_name', 'leave_type_id') : [];
$filters = array_intersect_key($_GET, array_flip(['employee_id', 'date_from', 'date_to', 'status', 'absence_type', 'auto_detected']));
$statuses = ['Recorded', 'Reviewed', 'Approved', 'Rejected', 'Excused'];
$types = ['Unexcused' => 'Unexcused', 'Excused' => 'Excused', 'Sick-No-Cert' => 'Sick (No Cert)', 'Emergency' => 'Emergency', 'Approved Leave' => 'Approved Leave'];
$typeTone = ['Unexcused' => 'hr-badge-danger', 'Excused' => 'hr-badge-success', 'Sick-No-Cert' => 'hr-badge-warning', 'Emergency' => 'hr-badge-warning', 'Approved Leave' => 'hr-badge-info'];
$showAside = $deciding || $creating || $canDetect || $canManageAbsences;
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Absences'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Time and attendance', 'attendance'); ?>

<div class="hr-grid hr-grid-4">
  <?= erp_stat('Active employees', (string) $employeeCount, 'Company-wide') ?>
  <?= erp_stat('Scheduled today', (string) $scheduledToday, hr_date($todayDate)) ?>
  <?= erp_stat('Clocked in today', (string) $attendanceToday, 'Attendance records') ?>
  <?= erp_stat('Hours worked today', number_format($hoursMinutes / 60, 2), 'Finished attendance') ?>
</div>

<div class="<?= $showAside ? 'hr-split hr-split-form' : '' ?>">
  <section class="hr-card">
    <div class="hr-card-title">Absence records <small><?= $accessScope === 'department' ? 'Your department' : 'All departments' ?></small></div>
    <form method="get" class="hr-filters">
      <label class="hr-field"><span>Employee</span><input type="search" name="employee_id" placeholder="Name or ID" value="<?= hr_e($search) ?>"></label>
      <label class="hr-field"><span>From</span><input type="date" name="date_from" value="<?= hr_e(hr_get('date_from')) ?>"></label>
      <label class="hr-field"><span>To</span><input type="date" name="date_to" value="<?= hr_e(hr_get('date_to')) ?>"></label>
      <label class="hr-field"><span>Status</span><select name="status"><?= hr_options_map(array_combine($statuses, $statuses), hr_get('status'), true, 'All statuses') ?></select></label>
      <label class="hr-field"><span>Type</span><select name="absence_type"><?= hr_options_map($types, hr_get('absence_type'), true, 'All types') ?></select></label>
      <label class="hr-field"><span>Source</span><select name="auto_detected"><?= hr_options_map(['1' => 'Auto-detected', '0' => 'Manual'], hr_get('auto_detected'), true, 'All') ?></select></label>
      <div class="hr-actions"><button class="ui-button ui-button-primary" type="submit">Apply filter</button><a class="ui-button ui-button-secondary" href="<?= hr_e(hr_self()) ?>">Clear</a></div>
    </form>
    <div class="ui-table-scroll"><table class="ui-table" data-order='[[0, "desc"]]'><thead><tr><th>Date</th><th>Employee</th><th>Department</th><th>Type</th><th>Status</th><th>Source</th><th>Penalty</th><th class="hr-num">Deduction</th><?php if ($canManageAbsences): ?><th></th><?php endif; ?></tr></thead><tbody>
    <?php foreach ($absences as $row): ?>
      <tr<?= $deciding && (string) $deciding['absence_id'] === (string) $row['absence_id'] ? ' class="hr-row-highlight"' : '' ?>>
        <td data-label="Date" data-order="<?= hr_e($row['absence_date']) ?>" style="white-space:nowrap"><?= hr_e(hr_date($row['absence_date'])) ?><?= $row['leave_request_id'] ? '<br><span class="hr-badge hr-badge-success">Has leave</span>' : '' ?></td>
        <td data-label="Employee"><strong><?= hr_e($row['employee_name'] ?? 'Unknown') ?></strong><br><small class="hr-muted"><?= hr_e($row['position_title'] ?? '—') ?> · ID: <?= hr_e($row['employee_code'] ?? $row['employee_id']) ?></small></td>
        <td data-label="Department"><?= hr_e($row['department_name'] ?? '—') ?></td>
        <td data-label="Type"><span class="hr-badge <?= $typeTone[$row['absence_type']] ?? 'hr-badge-neutral' ?>"><?= hr_e($row['absence_type']) ?></span></td>
        <td data-label="Status"><?= hr_badge((string) $row['status']) ?></td>
        <td data-label="Source"><?= $row['auto_detected'] ? 'Auto' : 'Manual' ?></td>
        <td data-label="Penalty"><?= $row['penalty_applied'] ? '<strong>Yes</strong>' : '<span class="hr-muted">No</span>' ?></td>
        <td data-label="Deduction" class="hr-num">₱<?= number_format((float) $row['deducted_amount'], 2) ?></td>
        <?php if ($canManageAbsences): ?><td data-label=""><div class="hr-actions"><a class="ui-action ui-action-edit" href="<?= hr_e(hr_self($filters + ['decide' => $row['absence_id']])) ?>">Decide</a>
          <?php if (!$row['payroll_period_id'] && (string) $row['employee_id'] !== (string) ($_SESSION['employee_id'] ?? '')): ?>
            <a class="ui-action" title="They worked: enter the clock times (the absence goes away)" href="<?= hr_e(app_url('/timeAndattendance/corrections.php?' . http_build_query(['for' => 1, 'employee' => $row['employee_id'], 'date' => $row['absence_date']]))) ?>#correctionForm">Fix</a>
          <?php endif; ?></div></td><?php endif; ?>
      </tr>
    <?php endforeach; ?>
    <?php if (!$absences) {
        echo hr_empty($canManageAbsences ? 9 : 8, 'No absence records found.');
    } ?>
    </tbody></table></div>
  </section>

  <?php if ($showAside): ?>
  <aside class="hr-card">
    <?php if ($deciding): ?>
      <div class="hr-card-title">Decide the absence <small><a class="hr-link" href="<?= hr_e(hr_self($filters)) ?>">Close</a></small></div>
      <p class="hr-muted" style="margin-top:0"><strong><?= hr_e($deciding['employee_name'] ?? '') ?></strong>, <?= hr_e(hr_date($deciding['absence_date'])) ?> · <?= hr_e($deciding['absence_type']) ?> · <?= hr_e($deciding['status']) ?></p>
      <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="decide"><input type="hidden" name="absence_id" value="<?= hr_e($deciding['absence_id']) ?>">
        <label class="hr-field"><span>Decision</span><select name="decision" required>
          <?= hr_options_map(['unexcused' => 'Unexcused: deducted in the next payroll', 'excused' => 'Excused: no deduction (give the reason)', 'leave' => 'Cover with leave: uses the leave balance'], $deciding['status'] === 'Excused' ? 'excused' : 'unexcused') ?></select></label>
        <label class="hr-field"><span>Leave type (when covered by leave)</span><select name="leave_type_id"><?= hr_options_map($leaveTypes) ?></select></label>
        <label class="hr-field"><span>Reason</span><input name="reason" maxlength="500" placeholder="For example: medical certificate received"></label>
        <p class="hr-muted" style="margin:0">The amount is worked out by payroll (one day's pay, half for a half day). Deducted absences and closed cut-offs are final.</p>
        <button class="ui-button ui-button-primary" type="submit">Save decision</button>
      </form>
    <?php elseif ($creating): ?>
      <div class="hr-card-title">Add a manual absence <small><a class="hr-link" href="<?= hr_e(hr_self($filters)) ?>">Close</a></small></div>
      <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="create">
        <label class="hr-field"><span>Employee</span><select name="employee_id" required><?= hr_options_map($employeeMap, null, true, 'Select employee…') ?></select></label>
        <label class="hr-field"><span>Absence date</span><input type="date" name="absence_date" required></label>
        <label class="hr-field"><span>Reason</span><textarea name="reason" rows="3"></textarea></label>
        <p class="hr-muted" style="margin:0">Recorded as unexcused, only on a scheduled shift with no clock-in. Then excuse it or cover it with leave from the list.</p>
        <button class="ui-button ui-button-primary" type="submit">Record absence</button>
      </form>
    <?php else: ?>
      <?php if ($canDetect): ?>
        <div class="hr-card-title">Run absence detection <small>At most 92 days</small></div>
        <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="detect">
          <div class="hr-form-row">
            <label class="hr-field"><span>Start date</span><input type="date" name="start_date" required value="<?= date('Y-m-d', strtotime('-1 day')) ?>"></label>
            <label class="hr-field"><span>End date</span><input type="date" name="end_date" required value="<?= date('Y-m-d', strtotime('-1 day')) ?>"></label>
          </div>
          <p class="hr-muted" style="margin:0">A scheduled shift that has ended with no clock-in is an absence. Approved leave covers it; a holiday is excused. It also runs every hour on its own.</p>
          <button class="ui-button ui-button-primary" type="submit">Run detection now</button>
        </form>
      <?php endif; ?>
      <?php if ($canManageAbsences): ?>
        <div class="hr-actions" style="margin-top:16px"><a class="ui-button ui-button-secondary" href="<?= hr_e(hr_self($filters + ['new' => 1])) ?>">+ Add manual absence</a></div>
      <?php endif; ?>
    <?php endif; ?>
  </aside>
  <?php endif; ?>
</div>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
