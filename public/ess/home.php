<?php
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/hr.php';
require_once APP_ROOT . '/app/Support/hr3/roster_sql.php'; // only published weeks
hr_require('ess.profile.update');

$me = hr_me();
$employee = hr_employee($me['employee_id']);
$empId = $me['employee_id'] ?? '';

$balances = hr_all("SELECT t.leave_name, b.total_days, b.used_days FROM employee_leave_balance b JOIN leave_types t ON t.leave_type_id = b.leave_type_id
                     WHERE b.employee_id = ? AND b.year = YEAR(CURDATE()) AND b.total_days > 0 ORDER BY t.leave_type_id", [$empId]);
$shifts = hr_all("SELECT es.work_date, s.name, s.start_time, s.end_time FROM employee_schedules es JOIN shifts s ON s.shift_id = es.shift_id
                   WHERE es.employee_id = ? AND es.work_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 7 DAY) AND " . hr3_roster_published_sql('es') . "
                   ORDER BY es.work_date LIMIT 7", [$empId]);
$payslip = hr_one("SELECT ps.payslip_id, ps.net_pay, pp.name, pp.pay_date FROM payslips ps JOIN payroll_periods pp ON pp.period_id = ps.period_id
                    WHERE ps.employee_id = ? AND pp.status = 'Released' ORDER BY pp.end_date DESC LIMIT 1", [$empId]);
$tasks = hr_all('SELECT title, due_date, action_url FROM onboarding_tasks WHERE employee_id = ? AND completed_at IS NULL ORDER BY due_date LIMIT 5', [$empId]);
$courses = hr_all("SELECT x.status, c.course_id, c.title, c.is_mandatory FROM course_enrollments x JOIN courses c ON c.course_id = x.course_id
                    WHERE x.employee_id = ? AND x.status <> 'Completed' ORDER BY c.is_mandatory DESC LIMIT 5", [$empId]);
$sessions = hr_all("SELECT s.title, s.starts_at, s.location FROM training_participants p JOIN training_sessions s ON s.session_id = p.session_id
                     WHERE p.employee_id = ? AND s.status = 'Scheduled' AND s.starts_at >= NOW() ORDER BY s.starts_at LIMIT 3", [$empId]);
$probation = hr_one("SELECT review_month, due_date, status FROM probation_reviews WHERE employee_id = ? AND status <> 'Approved' ORDER BY due_date LIMIT 1", [$empId]);
$kudos = (int) hr_val('SELECT COUNT(*) FROM recognitions WHERE to_employee_id = ? AND is_hidden = 0', [$empId]);
$benefits = hr_all("SELECT p.name, b.status FROM benefit_enrollments b JOIN benefit_plans p ON p.plan_id = b.plan_id WHERE b.employee_id = ? AND b.status IN ('Active','Pending')", [$empId]);
$separation = hr_one("SELECT status, last_day FROM separations WHERE employee_id = ? AND status IN ('Pending','Clearance') LIMIT 1", [$empId]);
$quick = [
    ['/leave/assignLeave.php', 'File leave', 'calendar'], ['/claims/viewAssignClaim.php', 'Submit a claim', 'wallet'],
    ['/timesheet/timesheet.php', 'My timesheet', 'file-text'], ['/shift/reqShift.php', 'Request a shift change', 'refresh-cw'],
    ['/ess/payslips.php', 'My payslips', 'wallet'], ['/ess/profileRequests.php', 'Update my details', 'user'],
];
if (hr_can('overtime.request')) {
    array_splice($quick, 2, 0, [['/overtime/requests.php', 'File overtime', 'timer']]);
}
if (hr_can('ob.request')) {
    array_splice($quick, 3, 0, [['/overtime/officialBusiness.php', 'Official business', 'map-pin']]);
}
if (hr_can('document.request')) {
    $quick[] = ['/ess/documents.php', 'Request a COE / document', 'file-text'];
}
// Announcements and policies waiting for this person's "I have read this".
$toAcknowledge = (int) hr_val(
    "SELECT COUNT(*) FROM announcements a
                                 LEFT JOIN announcement_acknowledgments k ON k.announcement_id = a.announcement_id AND k.employee_id = ?
                                WHERE a.status = 'Published' AND a.requires_ack = 1 AND k.employee_id IS NULL
                                  AND (a.expires_on IS NULL OR a.expires_on >= CURDATE()) AND (a.department_id IS NULL OR a.department_id = ?)",
    [$empId, (string) ($me['department_id'] ?? '')]
);
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Self-Service'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Self-Service', 'ess'); ?>

<section class="hr-card">
  <div class="hr-card-title">Hello, <?= hr_e($employee['first_name'] ?? $me['name']) ?> <small><?= hr_e($employee['position_title'] ?? '') ?> · <?= hr_e($employee['department_name'] ?? '') ?> · <?= hr_e($employee['contract_name'] ?? '') ?> since <?= hr_date($employee['hire_date'] ?? null) ?></small></div>
  <div class="hr-actions">
    <?php foreach ($quick as [$path, $label, $icon]): if (!is_file(app_public_path($path))) {
        continue;
    } ?>
      <a class="ui-button ui-button-secondary" href="<?= hr_e(app_url($path)) ?>"><i data-lucide="<?= $icon ?>"></i><?= hr_e($label) ?></a>
    <?php endforeach; ?>
  </div>
  <?php if ($toAcknowledge): ?><div class="hr-alert hr-alert-info" style="margin-top:12px"><?= $toAcknowledge ?> announcement(s) or policies need your "I have read this". <a class="hr-link" href="<?= hr_e(app_url('/announcements/board.php')) ?>">Read them now</a></div><?php endif; ?>
  <?php if ($separation): ?><div class="hr-alert hr-alert-warning" style="margin-top:12px">Your separation is <?= hr_e($separation['status']) ?>. Last day: <?= hr_date($separation['last_day']) ?>.</div><?php endif; ?>
</section>

<div class="hr-grid hr-grid-4">
  <div class="hr-stat"><div class="hr-stat-label">Latest net pay</div><div class="hr-stat-value"><?= $payslip ? hr_money($payslip['net_pay']) : '—' ?></div>
    <div class="hr-stat-note"><?= $payslip ? hr_e($payslip['name']) . ' · <a class="hr-link" href="' . hr_e(app_url('/ess/payslips.php?id=' . rawurlencode($payslip['payslip_id']))) . '">view</a>' : 'No released payslip yet' ?></div></div>
  <div class="hr-stat"><div class="hr-stat-label">Next shift</div><div class="hr-stat-value" style="font-size:18px"><?= $shifts ? hr_date($shifts[0]['work_date'], 'D, M j') : '—' ?></div>
    <div class="hr-stat-note"><?= $shifts ? hr_e($shifts[0]['name'] . ' ' . substr($shifts[0]['start_time'], 0, 5) . '–' . substr($shifts[0]['end_time'], 0, 5)) : 'No shift in the next 7 days' ?></div></div>
  <div class="hr-stat"><div class="hr-stat-label">Open onboarding tasks</div><div class="hr-stat-value"><?= count($tasks) ?></div><div class="hr-stat-note"><?= $probation ? 'Probation review month ' . (int) $probation['review_month'] . ' due ' . hr_date($probation['due_date']) : 'No probation review pending' ?></div></div>
  <div class="hr-stat"><div class="hr-stat-label">Recognitions received</div><div class="hr-stat-value"><?= $kudos ?></div><div class="hr-stat-note"><a class="hr-link" href="<?= hr_e(app_url('/recognition/wall.php')) ?>">Recognition wall</a></div></div>
</div>

<div class="hr-grid hr-grid-3">
  <section class="hr-card">
    <div class="hr-card-title">Leave balances <small>HR3</small></div>
    <?php foreach ($balances as $b): $left = max(0, $b['total_days'] - $b['used_days']); ?>
      <div class="hr-bar-row"><span><?= hr_e($b['leave_name']) ?></span><div class="hr-progress"><span style="width:<?= $b['total_days'] > 0 ? round($left / $b['total_days'] * 100) : 0 ?>%"></span></div><span><?= rtrim(rtrim(number_format($left, 1), '0'), '.') ?></span></div>
    <?php endforeach; ?>
    <?php if (!$balances): ?><p class="hr-muted">No leave balances yet.</p><?php endif; ?>
  </section>
  <section class="hr-card">
    <div class="hr-card-title">This week's shifts <small>HR3</small></div>
    <?php foreach ($shifts as $s): ?><div class="hr-bar-row" style="grid-template-columns:110px 1fr"><span><?= hr_date($s['work_date'], 'D, M j') ?></span><span><?= hr_e($s['name']) ?> · <?= substr($s['start_time'], 0, 5) ?>–<?= substr($s['end_time'], 0, 5) ?></span></div><?php endforeach; ?>
    <?php if (!$shifts): ?><p class="hr-muted">No shifts scheduled.</p><?php endif; ?>
  </section>
  <section class="hr-card">
    <div class="hr-card-title">To do</div>
    <?php foreach ($tasks as $t): ?><div class="hr-tile"><strong><?= hr_e($t['title']) ?></strong><span>Onboarding · due <?= hr_date($t['due_date']) ?></span></div><?php endforeach; ?>
    <?php foreach ($courses as $c): ?><a class="hr-tile" href="<?= hr_e(app_url('/learning/course.php?id=' . rawurlencode($c['course_id']))) ?>"><strong><?= hr_e($c['title']) ?></strong><span>Course · <?= hr_e($c['status']) ?><?= $c['is_mandatory'] ? ' · required' : '' ?></span></a><?php endforeach; ?>
    <?php foreach ($sessions as $s): ?><div class="hr-tile"><strong><?= hr_e($s['title']) ?></strong><span>Training · <?= hr_datetime($s['starts_at']) ?> · <?= hr_e($s['location']) ?></span></div><?php endforeach; ?>
    <?php if (!$tasks && !$courses && !$sessions): ?><p class="hr-muted">You are all caught up.</p><?php endif; ?>
  </section>
</div>

<?php if ($benefits): ?>
<section class="hr-card"><div class="hr-card-title">My benefits <small>HR4</small></div>
  <div class="hr-actions"><?php foreach ($benefits as $b): ?><span><?= hr_e($b['name']) ?> <?= hr_badge($b['status']) ?></span><?php endforeach; ?></div></section>
<?php endif; ?>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
