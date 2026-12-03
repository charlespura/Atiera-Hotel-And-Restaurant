<?php
/**
 * HR3 Leave calendar: who is off each day, for managers (their department) and HR (any department).
 * Approved leave is solid, pending leave is dashed; blackout dates and holidays are marked, and each day shows how
 * many of the department are off, so an approver sees coverage before deciding.
 */
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/hr3/leave.php';
if (!hr_scope_at_least('leave.view', 'department') && !hr_scope_at_least('leave.approve', 'department')) {
    hr_forbidden();
}

$all = hr_scope('leave.view') === 'all' || hr_scope('leave.approve') === 'all';
$departments = $all ? hr_all('SELECT department_id, name FROM departments ORDER BY name')
    : hr_all('SELECT department_id, name FROM departments WHERE department_id = ?', [(string) ($_SESSION['department_id'] ?? '')]);
$departmentId = $all ? hr_get('department') : (string) ($_SESSION['department_id'] ?? '');
$month = preg_match('/^\d{4}-\d{2}$/', hr_get('month')) ? hr_get('month') : date('Y-m');
$first = $month . '-01';
$last = date('Y-m-t', strtotime($first));

$params = [$last, $first];
$deptWhere = '';
if ($departmentId !== '') {
    $deptWhere = ' AND e.department_id = ?';
    $params[] = $departmentId;
}
$byDate = [];
foreach (hr_all("SELECT lr.leave_request_id, lr.employee_id, lr.start_date, lr.end_date, lr.half_day, lr.counted_dates, lr.status, lt.leave_name,
                        CONCAT(e.first_name, ' ', e.last_name) AS name
                   FROM leave_requests lr JOIN employees e ON e.employee_id = lr.employee_id JOIN leave_types lt ON lt.leave_type_id = lr.leave_type_id
                  WHERE lr.status IN ('Approved', 'Pending') AND lr.start_date <= ? AND lr.end_date >= ?$deptWhere ORDER BY name", $params) as $leave) {
    foreach (hr3_leave_dates_of($leave) as $date) {
        if ($date >= $first && $date <= $last) {
            $byDate[$date][] = $leave;
        }
    }
}
$headcount = (int) hr_val('SELECT COUNT(*) FROM employees e WHERE e.status IN (1, 2)' . $deptWhere, $departmentId !== '' ? [$departmentId] : []);
$blackouts = hr3_leave_blackouts($departmentId !== '' ? $departmentId : null, $first, $last);
if ($departmentId === '') {
    $blackouts = hr_all('SELECT * FROM leave_blackouts WHERE start_date <= ? AND end_date >= ? ORDER BY start_date', [$last, $first]);
}
$limit = (float) hr_setting('leave_max_off_percent', 30);
$previous = date('Y-m', strtotime("$first -1 month"));
$next = date('Y-m', strtotime("$first +1 month"));
$query = static fn (string $m): string => hr_self(array_filter(['month' => $m, 'department' => $all ? $departmentId : '']));
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Leave calendar'); ?>
<style>
  .leave-cal { display: grid; grid-template-columns: repeat(7, minmax(0, 1fr)); gap: 6px; }
  .leave-cal-head { font-size: 12px; font-weight: 700; color: var(--muted); text-align: center; padding: 4px 0; }
  .leave-cal-day { min-height: 110px; border: 1px solid var(--border); border-radius: 10px; padding: 6px; background: var(--surface); display: flex; flex-direction: column; gap: 4px; min-width: 0; }
  .leave-cal-day.is-out { visibility: hidden; }
  .leave-cal-day.is-blackout { border-color: var(--danger-border); background: color-mix(in srgb, var(--danger-bg) 45%, var(--surface)); }
  .leave-cal-day.is-today { outline: 2px solid var(--accent); outline-offset: -1px; }
  .leave-cal-date { display: flex; justify-content: space-between; gap: 4px; font-size: 12px; font-weight: 700; color: var(--text); }
  .leave-cal-count { font-weight: 600; color: var(--muted); }
  .leave-cal-count.is-high { color: var(--warning-text); }
  .leave-chip { font-size: 11px; line-height: 1.3; padding: 2px 6px; border-radius: 6px; background: var(--info-bg); color: var(--info-text); border: 1px solid var(--info-border);
                white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
  .leave-chip.is-pending { background: transparent; border-style: dashed; }
  .leave-cal-note { font-size: 11px; color: var(--muted); }
  @media (max-width: 760px) { .leave-cal { grid-template-columns: minmax(0, 1fr); } .leave-cal-head, .leave-cal-day.is-out { display: none; } .leave-cal-day { min-height: 0; } }
</style>
</head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Leave Management | Leave calendar', 'leave'); ?>

<section class="hr-card">
  <form method="get" class="hr-filters">
    <label class="hr-field"><span>Month</span><input type="month" name="month" value="<?= hr_e($month) ?>" onchange="this.form.submit()"></label>
    <?php if ($all): ?>
      <label class="hr-field"><span>Department</span><select name="department" onchange="this.form.submit()"><option value="">Everyone</option>
        <?php foreach ($departments as $d): ?><option value="<?= hr_e($d['department_id']) ?>" <?= $departmentId === $d['department_id'] ? 'selected' : '' ?>><?= hr_e($d['name']) ?></option><?php endforeach; ?></select></label>
    <?php endif; ?>
    <div class="hr-actions"><a class="ui-action" href="<?= hr_e($query($previous)) ?>">← <?= hr_e(date('M', strtotime("$previous-01"))) ?></a>
      <a class="ui-action" href="<?= hr_e($query($next)) ?>"><?= hr_e(date('M', strtotime("$next-01"))) ?> →</a></div>
  </form>
  <p class="hr-muted" style="margin:10px 0 0">Solid = approved, dashed = waiting for approval. Each day shows how many of the <?= $headcount ?> <?= $departmentId !== '' ? 'in the department' : 'staff' ?> are off;
    it turns amber above <?= hr_e(rtrim(rtrim(number_format($limit, 1), '0'), '.')) ?>%. Red days are blackout dates.</p>
</section>

<?php if ($blackouts): ?>
  <div class="hr-alert hr-alert-warning">Blackout dates this month: <?= hr_e(implode('; ', array_map(static fn (array $b): string => $b['name'] . ' (' . hr3n_dates_text($b['start_date'], $b['end_date']) . ')', $blackouts))) ?>.
    Planned leave cannot be filed then.</div>
<?php endif; ?>

<section class="hr-card">
  <div class="hr-card-title"><?= hr_e(date('F Y', strtotime($first))) ?></div>
  <div class="leave-cal">
    <?php foreach (['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $day): ?><div class="leave-cal-head"><?= $day ?></div><?php endforeach; ?>
    <?php for ($i = 1; $i < (int) date('N', strtotime($first)); $i++): ?><div class="leave-cal-day is-out" aria-hidden="true"></div><?php endfor; ?>
    <?php for ($d = strtotime($first); $d <= strtotime($last); $d = strtotime('+1 day', $d)):
        $date = date('Y-m-d', $d);
        $people = $byDate[$date] ?? [];
        $approved = count(array_filter($people, static fn (array $p): bool => $p['status'] === 'Approved' && !$p['half_day']));
        $blocked = array_filter($blackouts, static fn (array $b): bool => $date >= $b['start_date'] && $date <= $b['end_date']);
        $holiday = hr3_holiday($date);
        $high = $headcount > 0 && $approved / $headcount * 100 > $limit; ?>
      <div class="leave-cal-day<?= $blocked ? ' is-blackout' : '' ?><?= $date === date('Y-m-d') ? ' is-today' : '' ?>">
        <div class="leave-cal-date"><span><?= date('D j', $d) ?></span><?php if ($people): ?><span class="leave-cal-count<?= $high ? ' is-high' : '' ?>"><?= $approved ?> off</span><?php endif; ?></div>
        <?php if ($holiday): ?><div class="leave-cal-note"><?= hr_e($holiday['holiday_name']) ?></div><?php endif; ?>
        <?php foreach (array_slice($people, 0, 5) as $p): ?>
          <div class="leave-chip<?= $p['status'] === 'Pending' ? ' is-pending' : '' ?>" title="<?= hr_e($p['name'] . ' · ' . $p['leave_name'] . ($p['half_day'] ? ' (' . $p['half_day'] . ' half day)' : '') . ' · ' . $p['status']) ?>">
            <?= hr_e($p['name']) ?><?= $p['half_day'] ? ' ½' : '' ?></div>
        <?php endforeach; ?>
        <?php if (count($people) > 5): ?><div class="leave-cal-note">+<?= count($people) - 5 ?> more</div><?php endif; ?>
      </div>
    <?php endfor; ?>
  </div>
</section>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
