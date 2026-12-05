<?php
/**
 * HR3 → HR4 hand-off: the cut-off checklist and closing (app/Support/hr3/cutoff.php).
 *   Managers (timesheet.approve, department) see their department's open items so they can clear them.
 *   HR (timesheet.approve, everyone) closes the period once it has ended; its HR3 records are then final and
 *   payroll is told. Payroll officers (payroll.run) see the status.
 */
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/hr3/cutoff.php';
if (!hr_scope_at_least('timesheet.approve', 'department') && !hr_can('payroll.run')) {
    hr_forbidden();
}

$hr = hr_scope('timesheet.approve') === 'all';
$seesAll = $hr || hr_can('payroll.run');
$periods = hr3_cutoff_periods(8);
$pick = hr_date_in('start');
[$start, $end] = $pick ? hr3_half_month($pick) : $periods[1]; // the last finished period by default
$departmentId = $seesAll ? (hr_get('department') ?: null) : (string) ($_SESSION['department_id'] ?? '');

if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');
    [$postStart, $postEnd] = hr3_half_month(hr_date_in('start') ?? $start);
    if ($action === 'refresh') {
        if (!hr_scope_at_least('timesheet.approve', 'department')) {
            hr_forbidden();
        }
        hr3_cutoff_refresh($postStart, $postEnd);
        hr_flash('success', 'Checked again: absences, timesheets and attendance exceptions are up to date.');
    } elseif ($action === 'close') {
        $done = hr3_cutoff_close($postStart, $postEnd, hr_in('override'));
        hr_flash($done['ok'] ? 'success' : 'danger', $done['message']);
    } elseif ($action === 'reopen') {
        $done = hr3_cutoff_reopen($postStart, $postEnd, hr_in('reason'));
        hr_flash($done['ok'] ? 'success' : 'danger', $done['message']);
    }
    hr_redirect(hr_self(array_filter(['start' => $postStart, 'department' => $seesAll ? hr_in('department') : ''])));
}

$cutoff = hr3_cutoff_get($start, $end);
$closed = $cutoff && $cutoff['status'] === 'Closed';
$checklist = hr3_cutoff_checklist($start, $end, $departmentId ?: null);
$blocking = hr3_cutoff_blocking($checklist);
$ended = $end < date('Y-m-d');
$departments = $seesAll ? hr_all('SELECT department_id, name FROM departments ORDER BY name') : [];
$payroll = hr_one("SELECT name, status FROM payroll_periods WHERE run_type = 'Regular' AND start_date <= ? AND end_date >= ? ORDER BY start_date LIMIT 1", [$end, $start]);
$label = hr3_period_label($start, $end);
$payrollFinal = $payroll && in_array($payroll['status'], ['Approved', 'Released'], true); // already final through payroll
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Close the cut-off'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Timesheet | Close the cut-off', 'timesheet'); ?>

<section class="hr-card">
  <form method="get" class="hr-filters">
    <label class="hr-field"><span>Cut-off</span><select name="start" onchange="this.form.submit()">
      <?php foreach ($periods as [$s, $e]): $row = hr3_cutoff_get($s, $e);
          $paid = hr_val("SELECT 1 FROM payroll_periods WHERE run_type = 'Regular' AND status IN ('Approved', 'Released') AND start_date <= ? AND end_date >= ? LIMIT 1", [$e, $s]); ?>
        <option value="<?= $s ?>" <?= $s === $start ? 'selected' : '' ?>><?= hr_e(hr3_period_label($s, $e) . ', ' . date('Y', strtotime($s))
            . ($row && $row['status'] === 'Closed' ? ' · closed' : ($paid ? ' · final (payroll approved)' : ($e >= date('Y-m-d') ? ' · in progress' : ' · open')))) ?></option>
      <?php endforeach; ?></select></label>
    <?php if ($departments): ?>
      <label class="hr-field"><span>Department</span><select name="department" onchange="this.form.submit()"><option value="">Everyone</option>
        <?php foreach ($departments as $d): ?><option value="<?= hr_e($d['department_id']) ?>" <?= $departmentId === $d['department_id'] ? 'selected' : '' ?>><?= hr_e($d['name']) ?></option><?php endforeach; ?></select></label>
    <?php endif; ?>
  </form>
</section>

<div class="hr-grid hr-grid-4">
  <div class="hr-stat"><div class="hr-stat-label">Cut-off</div><div class="hr-stat-value" style="font-size:22px"><?= hr_e($label) ?></div><div class="hr-stat-note"><?= hr_e(date('Y', strtotime($start))) ?> · same dates as payroll</div></div>
  <div class="hr-stat"><div class="hr-stat-label">Status</div><div class="hr-stat-value" style="font-size:22px"><?= $closed ? 'Closed' : ($payrollFinal ? 'Final' : ($ended ? 'Open' : 'In progress')) ?></div>
    <div class="hr-stat-note"><?= $closed ? 'By ' . hr_e($cutoff['closed_by_name'] ?? 'HR') . ', ' . hr_e(hr_datetime($cutoff['closed_at']))
        : ($payrollFinal ? 'The payroll for these dates is ' . hr_e(strtolower($payroll['status'])) : ($ended ? 'Ready to close when the list is clear' : 'Can be closed from ' . hr_e(hr_date(date('Y-m-d', strtotime("$end +1 day")), 'M j')))) ?></div></div>
  <div class="hr-stat"><div class="hr-stat-label">Open items</div><div class="hr-stat-value"><?= $blocking ?></div><div class="hr-stat-note"><?= $departmentId ? 'In this department' : 'Company-wide' ?></div></div>
  <div class="hr-stat"><div class="hr-stat-label">Payroll</div><div class="hr-stat-value" style="font-size:22px"><?= hr_e($payroll['status'] ?? 'Not created') ?></div><div class="hr-stat-note"><?= hr_e($payroll['name'] ?? 'HR4 creates the period') ?></div></div>
</div>

<?php if ($closed && $cutoff['override_reason']): ?>
  <div class="hr-alert hr-alert-warning">Closed with open items: <?= hr_e($cutoff['override_reason']) ?></div>
<?php elseif ($cutoff && $cutoff['status'] === 'Reopened'): ?>
  <div class="hr-alert hr-alert-warning">Reopened by <?= hr_e($cutoff['reopened_by_name'] ?? 'HR') ?> on <?= hr_e(hr_datetime($cutoff['reopened_at'])) ?>: <?= hr_e($cutoff['reopen_reason']) ?></div>
<?php endif; ?>

<section class="hr-card">
  <div class="hr-card-title"><span>Checklist <small>Everything here must be decided before payroll can trust the period</small></span>
    <?php if (!$closed && hr_scope_at_least('timesheet.approve', 'department')): ?>
      <form method="post" class="hr-inline-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="refresh"><input type="hidden" name="start" value="<?= hr_e($start) ?>">
        <input type="hidden" name="department" value="<?= hr_e((string) $departmentId) ?>"><button class="ui-action" type="submit">Check again</button></form>
    <?php endif; ?></div>
  <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Item</th><th class="hr-num">Count</th><th>Stops the cut-off?</th><th></th></tr></thead><tbody>
  <?php foreach ($checklist as $item): ?>
    <tr>
      <td data-label="Item"><strong><?= hr_e($item['label']) ?></strong><?= $item['hint'] !== '' ? '<br><small class="hr-muted">' . hr_e($item['hint']) . '</small>' : '' ?></td>
      <td data-label="Count" class="hr-num"><?= $item['count'] === 0 ? '<span class="hr-badge hr-badge-success">0</span>' : '<span class="hr-badge hr-badge-' . ($item['blocking'] ? 'warning' : 'neutral') . '">' . $item['count'] . '</span>' ?></td>
      <td data-label="Stops the cut-off?"><?= $item['blocking'] ? ($item['count'] ? 'Yes' : 'Clear') : 'No, a warning' ?></td>
      <td data-label=""><?php if ($item['count'] > 0): ?><a class="hr-link" href="<?= hr_e(app_url($item['link'] . ($item['link'] === '/timeAndattendance/exceptions.php' ? '?' . http_build_query(['from' => $start, 'to' => $end]) : ''))) ?>">Open</a><?php endif; ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody></table></div>
</section>

<?php if ($hr): ?>
<section class="hr-card">
  <?php if (!$closed && $payrollFinal): ?>
    <p class="hr-muted">The payroll for <?= hr_e($label) ?> is already <?= hr_e(strtolower($payroll['status'])) ?>, so its HR3 records are final. Nothing to close.</p>
  <?php elseif (!$closed): ?>
    <div class="hr-card-title">Close the cut-off <small>Company-wide, by HR</small></div>
    <?php if (!$ended): ?>
      <p class="hr-muted">The period is still running. It can be closed from <?= hr_e(hr_date(date('Y-m-d', strtotime("$end +1 day")))) ?>.</p>
    <?php else: ?>
      <p>Closing makes <?= hr_e($label) ?> final in HR3: attendance, schedules, leave, absences and requests on these dates no longer change, and payroll is told it can compute.
        <?= $departmentId ? '<strong>The list above is one department: closing checks everyone.</strong>' : '' ?></p>
      <form method="post" class="hr-form" style="max-width:640px"><?= hr_csrf_field() ?><input type="hidden" name="action" value="close"><input type="hidden" name="start" value="<?= hr_e($start) ?>">
        <?php if ($blocking > 0 || $departmentId): ?>
          <label class="hr-field"><span>Reason to close with open items</span><textarea name="override" rows="2" maxlength="500" placeholder="Only when items cannot wait, for example: payroll must be released today; the 2 overtime requests go to the next period"></textarea>
            <small>Pending timesheets are then not paid in this payroll.</small></label>
        <?php endif; ?>
        <button class="ui-button ui-button-primary" type="submit" data-ui-confirm="Close the cut-off <?= hr_e($label) ?>? Its HR3 records become final." data-ui-confirm-accept="Close the cut-off">Close the cut-off</button>
      </form>
    <?php endif; ?>
  <?php else: ?>
    <div class="hr-card-title">Reopen the cut-off <small>Only until the payroll for these dates is approved</small></div>
    <form method="post" class="hr-form" style="max-width:640px"><?= hr_csrf_field() ?><input type="hidden" name="action" value="reopen"><input type="hidden" name="start" value="<?= hr_e($start) ?>">
      <label class="hr-field"><span>Reason</span><textarea name="reason" rows="2" maxlength="500" required placeholder="For example: a sick leave certificate came in late"></textarea></label>
      <button class="ui-button ui-button-secondary" type="submit" data-ui-confirm="Reopen the cut-off <?= hr_e($label) ?>? Payroll is told to wait." data-ui-confirm-accept="Reopen">Reopen</button>
    </form>
  <?php endif; ?>
</section>
<?php endif; ?>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
