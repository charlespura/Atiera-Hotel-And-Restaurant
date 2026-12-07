<?php
/**
 * HR3 Attendance exceptions: one inbox for attendance problems, compared with the schedule (app/Support/hr3/exceptions.php).
 *   Employees   see their own, file a correction / overtime / official business from it, or explain it.
 *   Managers    decide their department's items (attendance.correction.approve, department), never their own.
 *   HR          decides absences, weak face matches and absence patterns (attendance.correction.approve, all).
 * The list is checked again when the page opens (at most every 10 minutes) and by tools/cron/attendance_exceptions.php.
 */
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/hr3/exceptions.php';
hr_require('attendance.view');

$me = hr_me();
$viewScope = hr_scope('attendance.view');
$canDecide = in_array(hr_scope('attendance.correction.approve'), ['department', 'all'], true);
$canEnterForOthers = hr_scope('attendance.correction.approve') === 'all'; // Fix: HR enters the right times
$types = hr3_exception_types();
$filters = [
    'status' => in_array(hr_get('status'), ['open', 'closed', 'all'], true) ? hr_get('status') : 'open',
    'type' => isset($types[hr_get('type')]) ? hr_get('type') : '',
    'from' => hr_date_in('from') ?? hr3_half_month(date('Y-m-d', strtotime(hr3_half_month(date('Y-m-d'))[0] . ' -1 day')))[0],
    'to' => hr_date_in('to') ?? date('Y-m-d'),
    'department' => $viewScope === 'all' ? hr_get('department') : '',
    'q' => mb_substr(hr_get('q'), 0, 60),
];

if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');
    if ($action === 'recheck') {
        if (!$canDecide) {
            hr_forbidden('Only attendance approvers run the check.');
        }
        $from = hr_date_in('from') ?? date('Y-m-d', strtotime('-14 days'));
        $to = min(hr_date_in('to') ?? date('Y-m-d'), date('Y-m-d'));
        if ((strtotime($to) - strtotime($from)) / 86400 > 62) {
            $from = date('Y-m-d', strtotime("$to -62 days"));
        }
        $absences = hr3_detect_absences($from, $to);
        hr3_timesheet_sync(['from' => $from, 'to' => $to]);
        $result = hr3_exceptions_scan($from, $to);
        hr_audit('attendance.exception.check', ['from' => $from, 'to' => $to] + $result, null, ['description' => "Checked attendance from $from to $to"]);
        hr_flash('success', sprintf(
            'Checked %s to %s: %d new, %d updated, %d closed because the record is now right%s.',
            hr_date($from, 'M j'),
            hr_date($to, 'M j'),
            $result['new'],
            $result['updated'],
            $result['fixed'],
            $absences ? ", $absences new absence(s)" : ''
        ));
    } elseif ($action === 'explain') {
        $done = hr3_exception_explain(hr_in('exception_id'), hr_in('note'));
        hr_flash($done['ok'] ? 'success' : 'danger', $done['message']);
    } elseif ($action === 'resolve') {
        $done = hr3_exception_resolve(
            hr_in('exception_id'),
            hr_in('resolution'),
            ['note' => hr_in('note'), 'leave_type_id' => (int) hr_in('leave_type_id')]
        );
        hr_flash($done['ok'] ? 'success' : 'danger', $done['message']);
    }
    hr_redirect(hr_self(array_filter($filters + ['status' => 'open'])));
}

try {
    hr3_exceptions_refresh(10);
} catch (Throwable $error) {
    error_log('Attendance exception refresh failed: ' . $error->getMessage());
}

[$scopeWhere, $params] = hr_scope_filter('attendance.view', 'e');
$where = [$scopeWhere, 'x.work_date BETWEEN ? AND ?'];
$params = [...$params, $filters['from'], $filters['to']];
$where[] = ['open' => "x.status IN ('Open', 'Explained')", 'closed' => "x.status IN ('Resolved', 'Dismissed')", 'all' => '1 = 1'][$filters['status']];
if ($filters['type'] !== '') {
    $where[] = 'x.type = ?';
    $params[] = $filters['type'];
}
if ($filters['department'] !== '') {
    $where[] = 'e.department_id = ?';
    $params[] = $filters['department'];
}
if ($filters['q'] !== '') {
    $where[] = "(CONCAT(e.first_name, ' ', e.last_name) LIKE ? OR e.employee_code LIKE ?)";
    $params[] = '%' . $filters['q'] . '%';
    $params[] = '%' . $filters['q'] . '%';
}
$rows = hr_all("SELECT x.*, CONCAT(e.first_name, ' ', e.last_name) AS name, e.employee_code, e.department_id, e.user_id, d.name AS department_name,
                       u.username AS resolved_by_name, a.attendance_id
                  FROM attendance_exceptions x JOIN employees e ON e.employee_id = x.employee_id
                  LEFT JOIN departments d ON d.department_id = e.department_id LEFT JOIN users u ON u.user_id = x.resolved_by
                  LEFT JOIN attendance a ON a.schedule_id = x.schedule_id
                 WHERE " . implode(' AND ', $where) . "
                 ORDER BY FIELD(x.status, 'Explained', 'Open', 'Resolved', 'Dismissed'), FIELD(x.severity, 'serious', 'action', 'info'), x.work_date DESC, name", $params);

$open = array_filter($rows, static fn (array $r): bool => in_array($r['status'], ['Open', 'Explained'], true));
$mine = array_filter($open, static fn (array $r): bool => hr3_exception_can_decide($r));
$myOwn = array_filter($open, static fn (array $r): bool => (string) $r['employee_id'] === (string) $me['employee_id'] && $r['owner'] === 'employee');
$serious = array_filter($open, static fn (array $r): bool => $r['severity'] === 'serious');
$departments = $viewScope === 'all' ? hr_all('SELECT department_id, name FROM departments ORDER BY name') : [];
$leaveTypes = $canDecide ? hr_all('SELECT leave_type_id, leave_name FROM leave_types ORDER BY leave_name') : [];

$statusBadge = static fn (string $status): string => '<span class="hr-badge hr-badge-'
    . (['Open' => 'warning', 'Explained' => 'info', 'Resolved' => 'success', 'Dismissed' => 'neutral'][$status] ?? 'neutral') . '">' . hr_e($status) . '</span>';
$severityBadge = static fn (string $severity): string => '<span class="hr-badge hr-badge-'
    . (['serious' => 'danger', 'action' => 'warning', 'info' => 'neutral'][$severity] ?? 'neutral') . '">' . hr_e(['serious' => 'Serious', 'action' => 'Needs action', 'info' => 'For information'][$severity] ?? $severity) . '</span>';
$ownerText = static fn (string $owner): string => ['employee' => 'the employee', 'manager' => 'the manager', 'hr' => 'HR'][$owner] ?? $owner;
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Attendance exceptions'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Time & Attendance | Exceptions', 'attendance'); ?>

<div class="hr-grid hr-grid-4">
  <div class="hr-stat"><div class="hr-stat-label">Open</div><div class="hr-stat-value"><?= count($open) ?></div><div class="hr-stat-note"><?= hr_e(hr_date($filters['from'], 'M j')) ?> – <?= hr_e(hr_date($filters['to'], 'M j')) ?></div></div>
  <div class="hr-stat"><div class="hr-stat-label">Waiting for you</div><div class="hr-stat-value"><?= count($mine) + count($myOwn) ?></div><div class="hr-stat-note"><?= $canDecide ? 'To decide, or your own to fix' : 'Your own to fix or explain' ?></div></div>
  <div class="hr-stat"><div class="hr-stat-label">Serious</div><div class="hr-stat-value"><?= count($serious) ?></div><div class="hr-stat-note">Weak face matches, absence patterns</div></div>
  <div class="hr-stat"><div class="hr-stat-label">Closed in view</div><div class="hr-stat-value"><?= count($rows) - count($open) ?></div><div class="hr-stat-note"><a class="hr-link" href="<?= hr_e(hr_self(['status' => 'closed'] + array_filter($filters))) ?>">Show closed</a></div></div>
</div>

<section class="hr-card">
  <form method="get" class="hr-filters">
    <label class="hr-field"><span>Show</span><select name="status">
      <?php foreach (['open' => 'Open and explained', 'closed' => 'Resolved and dismissed', 'all' => 'Everything'] as $value => $label): ?>
        <option value="<?= $value ?>" <?= $filters['status'] === $value ? 'selected' : '' ?>><?= $label ?></option>
      <?php endforeach; ?></select></label>
    <label class="hr-field"><span>Type</span><select name="type"><option value="">All types</option>
      <?php foreach ($types as $key => [$label]): ?><option value="<?= $key ?>" <?= $filters['type'] === $key ? 'selected' : '' ?>><?= hr_e($label) ?></option><?php endforeach; ?></select></label>
    <label class="hr-field"><span>From</span><input type="date" name="from" value="<?= hr_e($filters['from']) ?>"></label>
    <label class="hr-field"><span>To</span><input type="date" name="to" value="<?= hr_e($filters['to']) ?>"></label>
    <?php if ($departments): ?>
      <label class="hr-field"><span>Department</span><select name="department"><option value="">All departments</option>
        <?php foreach ($departments as $d): ?><option value="<?= hr_e($d['department_id']) ?>" <?= $filters['department'] === $d['department_id'] ? 'selected' : '' ?>><?= hr_e($d['name']) ?></option><?php endforeach; ?></select></label>
    <?php endif; ?>
    <?php if ($viewScope !== 'own'): ?><label class="hr-field"><span>Employee</span><input type="search" name="q" value="<?= hr_e($filters['q']) ?>" placeholder="Name or code"></label><?php endif; ?>
    <button class="ui-button ui-button-primary" type="submit">Filter</button>
  </form>
  <?php if ($canDecide): ?>
  <form method="post" class="hr-inline-form" style="margin-top:12px"><?= hr_csrf_field() ?><input type="hidden" name="action" value="recheck">
    <input type="hidden" name="from" value="<?= hr_e($filters['from']) ?>"><input type="hidden" name="to" value="<?= hr_e($filters['to']) ?>">
    <button class="ui-action" type="submit">Check again for these dates</button>
    <small class="hr-muted">Finds new absences, compares attendance with the schedule, and closes what was corrected. It also runs every night and at each clock-out.</small>
  </form>
  <?php endif; ?>
</section>

<section class="hr-card">
  <div class="hr-card-title"><?= $viewScope === 'own' ? 'My attendance exceptions' : 'Attendance exceptions' ?> <small><?= count($rows) ?> shown<?= count($rows) === 300 ? ' (the first 300)' : '' ?></small></div>
  <?php if ($viewScope === 'own'): ?>
    <p class="hr-muted">These are differences between your attendance and your schedule. Fix a missing clock-out with a correction, file overtime or official business, or explain what happened: your manager decides.</p>
  <?php endif; ?>
  <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Employee</th><th>Date</th><th>Exception</th><th>Status</th><th>What to do</th></tr></thead><tbody>
  <?php foreach ($rows as $r): $isOpen = in_array($r['status'], ['Open', 'Explained'], true);
      $isMine = (string) $r['employee_id'] === (string) $me['employee_id']; ?>
    <tr>
      <td data-label="Employee"><strong><?= hr_e($r['name']) ?></strong><br><small class="hr-muted"><?= hr_e(trim(($r['employee_code'] ?? '') . ' · ' . ($r['department_name'] ?? ''), ' ·')) ?></small></td>
      <td data-label="Date"><?= hr_e(in_array($r['type'], HR3_EXCEPTION_PATTERN_TYPES, true) ? 'Cut-off from ' . hr_date($r['work_date'], 'M j') : hr_date($r['work_date'], 'D, M j')) ?></td>
      <td data-label="Exception">
        <strong><i data-lucide="<?= hr_e($types[$r['type']][1] ?? 'circle-alert') ?>" class="w-4 h-4" style="display:inline;vertical-align:-3px"></i> <?= hr_e(hr3_exception_label($r['type'])) ?></strong> <?= $severityBadge($r['severity']) ?>
        <br><?= hr_e($r['summary']) ?>
        <?php if ($r['employee_note']): ?><br><small><strong>Employee:</strong> <?= hr_e($r['employee_note']) ?></small><?php endif; ?>
        <?php if (!$isOpen): ?><br><small class="hr-muted"><?= hr_e(hr3_exception_resolution_label($r['resolution'])) ?><?= $r['resolution_note'] ? ': ' . hr_e($r['resolution_note']) : '' ?>
          · <?= hr_e($r['resolved_by_name'] ?? 'the system') ?>, <?= hr_e(hr_datetime($r['resolved_at'])) ?></small><?php endif; ?>
        <?php if ($r['type'] === 'weak_face_match' && $r['attendance_id'] && $canDecide && !$isMine): ?>
          <br><a class="hr-link" target="_blank" rel="noopener" href="<?= hr_e(hr3_file_url('clock_in', (string) $r['attendance_id'])) ?>">Clock-in photo</a> ·
          <a class="hr-link" target="_blank" rel="noopener" href="<?= hr_e(hr3_file_url('clock_out', (string) $r['attendance_id'])) ?>">Clock-out photo</a>
        <?php endif; ?>
      </td>
      <td data-label="Status"><?= $statusBadge($r['status']) ?><?php if ($isOpen): ?><br><small class="hr-muted">With <?= hr_e($r['status'] === 'Explained' && $r['owner'] === 'employee' ? 'the manager' : $ownerText($r['owner'])) ?></small><?php endif; ?></td>
      <td data-label="What to do">
      <?php if ($isOpen && $isMine && $r['status'] === 'Open'): ?>
        <div class="hr-actions" style="margin-bottom:6px">
          <?php if (in_array($r['type'], HR3_CORRECTION_FIX_TYPES, true)): ?>
            <a class="ui-action ui-action-edit" href="<?= hr_e(app_url('/timeAndattendance/corrections.php?' . http_build_query(['date' => $r['work_date'], 'exception' => $r['exception_id']]))) ?>#correctionForm">Fix</a>
          <?php endif; ?>
          <?php if ($r['type'] === 'unapproved_overtime'): ?>
            <a class="ui-action" href="<?= hr_e(app_url('/overtime/requests.php?' . http_build_query(['work_date' => $r['work_date']]))) ?>">File overtime</a>
          <?php endif; ?>
          <?php if ($r['type'] === 'early_out'): ?>
            <a class="ui-action" href="<?= hr_e(app_url('/overtime/officialBusiness.php?' . http_build_query(['work_date' => $r['work_date']]))) ?>">File official business</a>
          <?php endif; ?>
        </div>
        <form method="post" class="hr-inline-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="explain"><input type="hidden" name="exception_id" value="<?= hr_e($r['exception_id']) ?>">
          <input class="hr-input" name="note" maxlength="500" required placeholder="What happened?" aria-label="Explain the <?= hr_e(strtolower(hr3_exception_label($r['type']))) ?>">
          <button class="ui-action" type="submit">Explain</button></form>
      <?php elseif ($isOpen && hr3_exception_can_decide($r)): ?>
        <?php if ($canEnterForOthers && in_array($r['type'], HR3_CORRECTION_FIX_TYPES, true)): ?>
          <div class="hr-actions" style="margin-bottom:6px"><a class="ui-action ui-action-edit" href="<?= hr_e(app_url('/timeAndattendance/corrections.php?' . http_build_query(['for' => 1, 'employee' => $r['employee_id'], 'date' => $r['work_date'], 'exception' => $r['exception_id']]))) ?>#correctionForm">Fix</a>
            <small class="hr-muted">Enter the right times</small></div>
        <?php endif; ?>
        <details><summary class="hr-link" style="cursor:pointer">Decide</summary>
          <form method="post" class="hr-form" style="margin-top:8px;gap:8px"><?= hr_csrf_field() ?><input type="hidden" name="action" value="resolve"><input type="hidden" name="exception_id" value="<?= hr_e($r['exception_id']) ?>">
            <?php if ($r['type'] === 'absent'): ?>
              <label class="hr-field"><span>Leave type (for "Cover with leave")</span><select name="leave_type_id"><option value="">Choose…</option>
                <?php foreach ($leaveTypes as $t): ?><option value="<?= (int) $t['leave_type_id'] ?>"><?= hr_e($t['leave_name']) ?></option><?php endforeach; ?></select></label>
            <?php endif; ?>
            <label class="hr-field"><span>Note</span><input name="note" maxlength="500" placeholder="Needed to excuse or dismiss"></label>
            <div class="hr-actions">
              <?php foreach (hr3_exception_resolutions($r['type']) as $value => $label): ?>
                <button class="ui-action <?= $value === 'dismissed' ? 'ui-action-delete' : (in_array($value, ['unexcused', 'not_paid', 'not_them', 'notice_to_explain'], true) ? 'ui-action-reject' : 'ui-action-approve') ?>"
                        name="resolution" value="<?= hr_e($value) ?>" type="submit"><?= hr_e($label) ?></button>
              <?php endforeach; ?>
            </div>
          </form>
        </details>
      <?php elseif ($isOpen): ?>
        <small class="hr-muted"><?= $isMine ? 'Waiting for your manager.' : 'Waiting for ' . hr_e($r['status'] === 'Open' && $r['owner'] === 'employee' ? 'the employee' : $ownerText($r['owner'])) . '.' ?></small>
      <?php else: ?>—<?php endif; ?>
      </td>
    </tr>
  <?php endforeach; ?>
  <?php if (!$rows) {
      echo hr_empty(5, $filters['status'] === 'open' ? 'No open exceptions for these dates. Attendance matches the schedule.' : 'Nothing found.');
  } ?>
  </tbody></table></div>
</section>

<section class="hr-card">
  <div class="hr-card-title">What each exception means</div>
  <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Exception</th><th>When</th><th>Who acts first</th></tr></thead><tbody>
    <tr><td>Absent</td><td>A scheduled shift ended with no clock-in and no approved leave or official business.</td><td>HR: unexcused (deducted), excused, or covered with leave</td></tr>
    <tr><td>Missing clock-out</td><td>Clocked in, but no clock-out <?= (int) hr3_rules()['clock_out_hours'] ?> hours after the shift ended.</td><td>The employee files a correction (Fix) and the manager approves, or the manager fixes it</td></tr>
    <tr><td>Left early</td><td>Clocked out before the shift ended, with no official business or half-day leave. Under 30 minutes is for information only.</td><td>The manager</td></tr>
    <tr><td>Overtime not approved</td><td>Stayed <?= (int) hr3_rules()['ot_min'] ?> minutes or more after the shift, more than the overtime filed. Payroll pays only approved overtime.</td><td>The manager approves it here, or it is not paid</td></tr>
    <tr><td>Worked on leave</td><td>Clocked in on a day of approved whole-day leave (the leave may need cancelling to return the day).</td><td>The manager</td></tr>
    <tr><td>Weak face match</td><td>The face match at clock-in or clock-out was under <?= hr_e(rtrim(rtrim(number_format(hr_setting('attendance_face_review_below', 50), 1), '0'), '.')) ?>%.</td><td>HR checks the photos</td></tr>
    <tr><td>Late pattern</td><td>Late <?= (int) hr_setting('attendance_late_pattern', 3) ?> times or more in one cut-off (each late is already deducted).</td><td>The manager talks with the employee</td></tr>
    <tr><td>Absence pattern</td><td><?= (int) hr_setting('attendance_absence_pattern', 2) ?> or more unexcused absences next to a rest day or holiday in one cut-off.</td><td>HR (it may need a Notice to Explain)</td></tr>
  </tbody></table></div>
</section>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
