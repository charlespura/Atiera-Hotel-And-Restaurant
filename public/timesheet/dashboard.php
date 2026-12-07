<?php
/**
 * Dashboard: the first page after sign-in, for every role. Data comes from app/Support/dashboard.php.
 *
 *  1. Welcome banner: greeting, what this person sees (company, department or own records), quick actions and My day
 *     (today's shift, clock-in, leave).
 *  2. Needs your attention: My approvals by kind plus other to-dos, most urgent first.
 *  3. Department snapshot: a figure for each department the person has a permission in (partials/hr-overview.php).
 *  4. Workforce, for attendance.view at department or all scope: today, trends, who is out, attendance watch, activity.
 *     The department filter is only for all scope; department scope always sees its own department.
 *     Personal view, for own scope: my month, the last 14 days, leave balances, shifts and requests.
 */
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/dashboard.php';
require_once APP_ROOT . '/config/heartbeat.php';
updateModuleHeartbeat('HR3 Dashboard');

$me = hr_me();
$scope = dash_scope();
$team = $scope !== 'own';
$withPay = dash_can_see_pay();
$departments = $scope === 'all' ? hr_all('SELECT department_id, name FROM departments ORDER BY name') : [];
$department = in_array(hr_get('dept'), array_column($departments, 'department_id'), true) ? hr_get('dept') : '';
$days = in_array((int) hr_get('days'), DASH_PERIODS, true) ? (int) hr_get('days') : 30;

$overview = dash_overview();
$todos = $overview['todos'];
$myDay = dash_my_day();
$quick = dash_quick_actions($overview['approvals']);
$workforce = $team ? dash_workforce($scope, $department, $days, $withPay) : null;
$personal = $team ? null : dash_personal();

$employee = hr_one(
    'SELECT e.first_name, e.preferred_name, d.name department FROM employees e LEFT JOIN departments d ON d.department_id = e.department_id WHERE e.employee_id = ?',
    [(string) ($me['employee_id'] ?? '')]
);
$firstName = trim((string) ($employee['preferred_name'] ?? '')) ?: trim((string) ($employee['first_name'] ?? '')) ?: (string) $me['name'];
$hour = (int) date('G');
$greeting = $hour < 12 ? 'Good morning' : ($hour < 18 ? 'Good afternoon' : 'Good evening');
$departmentName = trim((string) ($employee['department'] ?? ''));
$filteredName = $department !== '' ? (string) (array_column($departments, 'name', 'department_id')[$department] ?? '') : '';
$scopeLabel = match ($scope) {
    'all' => 'Company-wide view',
    'department' => 'Your department' . ($departmentName !== '' ? ': ' . $departmentName : ''),
    default => 'Your own records',
};
$query = array_filter(['dept' => $department, 'days' => $days !== 30 ? $days : null]);
$selfUrl = app_url('/timesheet/dashboard.php') . ($query ? '?' . http_build_query($query) : '');
$inboxUrl = dash_link('/approvals/inbox.php');
$plural = static fn (int $n, string $word): string => $n . ' ' . $word . ($n === 1 ? '' : 's');
$num = static fn (float $v): string => rtrim(rtrim(number_format($v, 1), '0'), '.');
$pct = static fn (?float $v): string => $v === null ? '—' : $num($v) . '%';

$stateLabels = ['on_time' => 'Present', 'late' => 'Late', 'absent' => 'Absent', 'not_in' => 'Not in', 'leave' => 'Leave', 'holiday' => 'Holiday', 'upcoming' => 'Shift', 'off' => 'Off'];

// Chart data: attendance per day and leave days per month (also shown as tables).
$chartData = null;
if ($workforce) {
    $trend = $workforce['trend'];
    $months = $workforce['leave_months'];
    $thisMonth = date('Y-m');
    $chartData = [
        'trend' => [
            'labels' => array_map(static fn ($d) => date('M j', strtotime($d)), array_keys($trend)),
            'expected' => array_values(array_map(static fn ($t) => $t['scheduled'] - $t['leave'], $trend)),
            'present' => array_values(array_column($trend, 'present')),
            'late' => array_values(array_column($trend, 'late')),
        ],
        'leave' => [
            'labels' => array_map(static fn ($m) => date('M Y', strtotime("$m-01")), array_keys($months)),
            'days' => array_values(array_column($months, 'days')),
            'ahead' => array_map(static fn ($m) => $m > $thisMonth, array_keys($months)),
        ],
        'today' => [
            'labels' => ['On time', 'Late', 'Not in', 'Shift not started'],
            'values' => [max(0, $workforce['today_state']['present'] - $workforce['today_state']['late']), $workforce['today_state']['late'],
                $workforce['today_state']['not_in'], $workforce['today_state']['upcoming']],
            'present' => $workforce['today_state']['present'],
            'scheduled' => max(0, $workforce['today_state']['scheduled'] - $workforce['today_state']['leave']),
        ],
    ];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<?php hr_head('Dashboard'); ?>
<link rel="stylesheet" href="<?= hr_e(app_url('/assets/css/dashboard.css')) ?>?v=<?= (int) @filemtime(APP_PUBLIC_ROOT . '/assets/css/dashboard.css') ?>">
<?php if ($workforce): ?><script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script><?php endif; ?>
</head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Dashboard'); ?>

<div class="dash" data-dash data-dash-user="<?= hr_e(substr(hash('sha256', (string) ($me['user_id'] ?? '')), 0, 12)) ?>">

  <!-- 1. Welcome banner -->
  <section class="dash-hero" aria-labelledby="dash-hello">
    <div>
      <h3 class="dash-hello" id="dash-hello"><?= $greeting ?>, <?= hr_e($firstName) ?></h3>
      <p class="dash-sub"><?= date('l, F j, Y') ?> · <?= hr_e(hr_display_role()) ?><?= $departmentName !== '' ? ' · ' . hr_e($departmentName) : '' ?></p>
      <span class="dash-scope"><i data-lucide="eye" aria-hidden="true"></i><?= hr_e($scopeLabel) ?></span>
      <?php if ($quick): ?>
        <nav class="dash-actions" aria-label="Quick actions">
          <?php foreach ($quick as $action): ?>
            <a class="ui-button ui-button-hero dash-action" href="<?= hr_e($action['href']) ?>"><i data-lucide="<?= hr_e($action['icon']) ?>" aria-hidden="true"></i><?= hr_e($action['label']) ?>
              <?php if ($action['count'] > 0): ?><span class="dash-action-count" aria-label="<?= (int) $action['count'] ?> waiting"><?= (int) $action['count'] ?></span><?php endif; ?></a>
          <?php endforeach; ?>
        </nav>
      <?php endif; ?>
    </div>
    <?php if ($myDay): $timesheetUrl = dash_link('/timesheet/timesheet.php'); ?>
      <aside class="dash-myday" aria-label="My day">
        <div class="dash-myday-head"><span>My day</span><?php if ($timesheetUrl): ?><a href="<?= hr_e($timesheetUrl) ?>">My timesheet</a><?php endif; ?></div>
        <div class="dash-myday-status"><span class="dash-myday-dot tone-<?= hr_e($myDay['tone']) ?>" aria-hidden="true"></span><?= hr_e($myDay['text']) ?></div>
        <?php if ($myDay['detail'] !== ''): ?><div class="dash-myday-detail"><?= hr_e($myDay['detail']) ?></div><?php endif; ?>
        <div class="dash-myday-shift"><i data-lucide="<?= $myDay['shift'] ? 'clock' : 'calendar-clock' ?>" aria-hidden="true"></i><?= hr_e($myDay['footer']) ?></div>
      </aside>
    <?php endif; ?>
  </section>

  <!-- 2. Needs your attention -->
  <section aria-labelledby="dash-todo-title">
    <div class="dash-section-head">
      <div>
        <h3 class="dash-section-title" id="dash-todo-title"><i data-lucide="bell-ring" aria-hidden="true"></i>Needs your attention
          <?php if ($todos): ?><span class="dash-count-pill"><?= array_sum(array_column($todos, 'count')) ?></span><?php endif; ?></h3>
        <p class="dash-section-note">
          <?php if ($overview['covering']): ?>Includes requests you cover for <?= hr_e(implode(', ', array_column($overview['covering'], 0))) ?> while they are away.
          <?php elseif (function_exists('approvals_escalation_days')): ?>Overdue and decisions first. Approvals turn red after <?= approvals_escalation_days() ?> days.
          <?php else: ?>Most urgent first.<?php endif; ?>
        </p>
      </div>
      <div class="dash-meta">
        <span>As of <?= date('g:i A') ?></span>
        <a href="<?= hr_e($selfUrl) ?>"><i data-lucide="refresh-cw" aria-hidden="true"></i>Refresh</a>
        <?php if ($inboxUrl && $overview['approvals']): ?><a href="<?= hr_e($inboxUrl) ?>"><i data-lucide="inbox" aria-hidden="true"></i>My approvals</a><?php endif; ?>
      </div>
    </div>
    <?php if ($todos): ?>
      <div class="dash-todos" id="dash-todos">
        <?php foreach ($todos as $i => $todo): ?>
          <a class="dash-todo<?= $todo['overdue'] ? ' is-overdue' : '' ?><?= $i >= 8 ? ' is-extra' : '' ?>" href="<?= hr_e($todo['href']) ?>">
            <span class="dash-icon tone-<?= hr_e($todo['tone']) ?>" aria-hidden="true"><i data-lucide="<?= hr_e($todo['icon']) ?>"></i></span>
            <span class="dash-todo-text">
              <span class="dash-todo-label"><span><?= hr_e($todo['label']) ?></span><span class="dash-tag"><?= $todo['dept'] === 'ME' ? 'You' : hr_e($todo['dept']) ?></span></span>
              <span class="dash-todo-note"><?php if ($todo['overdue']): ?><span class="is-late">Overdue</span> · <?php endif; ?><?= hr_e($todo['note']) ?></span>
            </span>
            <span class="dash-todo-count"><?= (int) $todo['count'] ?></span>
            <i data-lucide="chevron-right" aria-hidden="true"></i>
          </a>
        <?php endforeach; ?>
      </div>
      <?php if (count($todos) > 8): ?>
        <div class="dash-more"><button type="button" class="ui-button ui-button-secondary dash-link-button" data-dash-more aria-controls="dash-todos" aria-expanded="false" hidden>
          <i data-lucide="chevrons-down" aria-hidden="true"></i><span>Show <?= count($todos) - 8 ?> more</span></button></div>
      <?php endif; ?>
    <?php else: ?>
      <div class="dash-clear"><i data-lucide="circle-check-big" aria-hidden="true"></i><div><strong>You are all caught up</strong>Nothing is waiting for you right now.</div></div>
    <?php endif; ?>
  </section>

  <!-- 3. Department snapshot -->
  <?php $dashCards = $overview['cards'];
include APP_ROOT . '/resources/views/partials/hr-overview.php'; ?>

<?php if ($workforce):
    $w = $workforce;
    $t = $w['today_state'];
    $people = $w['people'];
    $timeUrl = dash_link('/timeAndattendance/time.php');
    $leaveUrl = dash_link('/leave/assignLeave.php');
    $claimsUrl = dash_link('/claims/viewAssignClaim.php');
    $employeesUrl = dash_link('/employee/employee.php');
    $anomalyUrl = dash_link('/timeAndattendance/exceptions.php');
    $detailsAllowed = dash_link('/employee/viewPersonalDetails.php') !== null;
    $kpi = static function (string $label, string $icon, string $value, string $note, ?string $href, string $extra = '', string $class = ''): string {
        $tag = $href ? 'a href="' . hr_e($href) . '"' : 'div';
        return '<' . $tag . ' class="dash-kpi' . ($class ? ' ' . $class : '') . '"><div class="dash-kpi-label"><i data-lucide="' . hr_e($icon) . '" aria-hidden="true"></i>' . hr_e($label) . '</div>'
            . '<div class="dash-kpi-value">' . $value . '</div><div class="dash-kpi-note">' . $note . '</div>' . $extra . '</' . ($href ? 'a' : 'div') . '>';
    };
    $todayOnTime = max(0, $t['present'] - $t['late']);
    $todayExpected = max(0, $t['scheduled'] - $t['leave']);
    $periodLabel = 'last ' . $days . ' days';
    $claimTotal = array_sum(array_column($w['claims'], 'count'));
    $foreignClaims = array_sum(array_column($w['claims'], 'foreign'));
    $headMax = max(1, ...array_map('intval', array_column($w['headcount'], 'n') ?: [1]));
    ?>
  <!-- 4. Workforce -->
  <section aria-labelledby="dash-team-title">
    <div class="dash-section-head">
      <div>
        <h3 class="dash-section-title" id="dash-team-title"><i data-lucide="users" aria-hidden="true"></i><?= $scope === 'all' ? ($filteredName !== '' ? hr_e($filteredName) : 'Workforce') : 'My team' ?></h3>
        <p class="dash-section-note">Attendance, leave and claims<?= $scope === 'department' && $departmentName !== '' ? ' for ' . hr_e($departmentName) : '' ?> · today and the <?= $periodLabel ?></p>
      </div>
      <form method="get" class="dash-filters" data-dash-filters>
        <?php if ($departments): ?>
          <label for="dash-dept">Department</label>
          <select id="dash-dept" name="dept">
            <option value="">All departments</option>
            <?= hr_options_map(array_column($departments, 'name', 'department_id'), $department) ?>
          </select>
        <?php endif; ?>
        <label for="dash-days">Period</label>
        <select id="dash-days" name="days">
          <?php foreach (DASH_PERIODS as $option): ?><option value="<?= $option ?>"<?= $option === $days ? ' selected' : '' ?>>Last <?= $option ?> days</option><?php endforeach; ?>
        </select>
        <button type="submit" class="ui-button ui-button-secondary dash-link-button" data-dash-apply>Apply</button>
      </form>
    </div>

    <div class="dash-kpis is-summary">
      <?= $kpi('Headcount', 'users', (string) ($people['active'] + $people['on_leave']),
          $people['active'] . ' active · ' . $people['on_leave'] . ' on leave' . ($people['new_this_month'] ? ' · ' . $people['new_this_month'] . ' joined this month' : ''), $employeesUrl) ?>
      <?= $kpi('On leave today', 'plane', (string) $t['on_leave'], $w['pending_leave'] ? $plural($w['pending_leave'], 'leave request') . ' waiting for a decision' : 'No leave requests waiting', $leaveUrl) ?>
      <?= $kpi(
          'Attendance rate',
          'activity',
          $pct($w['rate']),
          'On time ' . $pct($w['on_time_rate']) . ' · ' . $periodLabel
          . ($w['anomalies']['count'] ? ' · ' . $plural($w['anomalies']['count'], 'open exception') : ''),
          $anomalyUrl && $w['anomalies']['count'] ? $anomalyUrl : $timeUrl,
          '<div class="dash-meter" aria-hidden="true"><span class="m-main" style="width:' . (float) ($w['rate'] ?? 0) . '%"></span></div>'
      ) ?>
      <?php $open = $w['open_claims'];
    $pesoOpen = $open['count'] - $open['foreign']; ?>
      <?= $kpi('Open claims', 'receipt', (string) $open['count'], !$open['count'] ? 'Nothing waiting for a decision'
        : implode(' · ', array_filter([$pesoOpen ? hr_money($open['amount']) . ' in ' . $plural($pesoOpen, 'peso claim') : '',
            $open['foreign'] ? $open['foreign'] . ' in other currencies' : ''])) . ', not yet decided', $claimsUrl) ?>
      <?php if ($people['payroll'] !== null): ?>
        <?= $kpi('Monthly basic pay', 'wallet', hr_e(hr_money($people['payroll'])), 'Salaries of active staff in this view', $employeesUrl) ?>
      <?php endif; ?>
    </div>
  </section>

  <div class="dash-grid dash-grid-2-1">
    <section class="hr-card" aria-labelledby="dash-trend-title">
      <div class="hr-card-title"><span id="dash-trend-title">Attendance, <?= $periodLabel ?></span><small>Present against expected (scheduled, not on leave)</small></div>
      <ul class="dash-legend" aria-hidden="true">
        <li><i class="is-line" style="background:var(--hr-series-1)"></i>Present</li>
        <li><i class="is-dashed" style="color:var(--muted)"></i>Expected</li>
        <li><i style="background:var(--hr-series-2)"></i>Late</li>
      </ul>
      <div class="hr-chart"><canvas id="dash-trend" role="img" aria-label="Line chart of employees present and expected per day, with late arrivals as bars"></canvas></div>
      <details class="hr-chart-data"><summary>Show as table</summary>
        <div class="ui-table-scroll"><table class="ui-table" data-no-export><thead><tr><th>Day</th><th class="hr-num">Expected</th><th class="hr-num">Present</th><th class="hr-num">Late</th><th class="hr-num">Absent</th><th class="hr-num">On leave</th></tr></thead><tbody>
        <?php foreach (array_reverse($w['trend'], true) as $date => $row): ?>
          <tr><td><?= hr_date($date, 'D, M j') ?></td><td class="hr-num"><?= $row['scheduled'] - $row['leave'] ?></td><td class="hr-num"><?= $row['present'] ?></td><td class="hr-num"><?= $row['late'] ?></td><td class="hr-num"><?= $row['absent'] ?></td><td class="hr-num"><?= $row['leave'] ?></td></tr>
        <?php endforeach; ?>
        </tbody></table></div>
      </details>
    </section>

    <section class="hr-card" aria-labelledby="dash-late-title">
      <div class="hr-card-title"><span id="dash-late-title">Today's attendance</span><?php if ($timeUrl): ?><a href="<?= hr_e($timeUrl) ?>">Attendance</a><?php endif; ?></div>
      <p class="dash-today-caption"><?= (int) $t['present'] ?> present of <?= $todayExpected ?> expected · approved leave excluded</p>
      <div class="dash-today-summary">
        <div class="dash-today-chart"><canvas id="dash-today" role="img" aria-label="Doughnut chart: <?= $todayOnTime ?> on time, <?= (int) $t['late'] ?> late, <?= (int) $t['not_in'] ?> not in, <?= (int) $t['upcoming'] ?> shifts not started, out of <?= $todayExpected ?> expected employees"></canvas></div>
        <ul class="dash-today-legend" aria-label="Today's shift status">
          <li><span class="dash-today-swatch is-on-time"></span><span>On time</span><strong><?= $todayOnTime ?></strong></li>
          <li aria-label="Late, over <?= dash_late_grace_minutes() ?> minutes after shift start"><span class="dash-today-swatch is-late"></span><span title="More than <?= dash_late_grace_minutes() ?> minutes after shift start">Late</span><strong><?= (int) $t['late'] ?></strong></li>
          <li aria-label="Not in: shift started, no clock-in, no approved leave"><span class="dash-today-swatch is-not-in"></span><span title="Shift started, no clock-in or approved leave">Not in</span><strong><?= (int) $t['not_in'] ?></strong></li>
          <li><span class="dash-today-swatch is-upcoming"></span><span>Shift not started</span><strong><?= (int) $t['upcoming'] ?></strong></li>
        </ul>
      </div>
      <div class="dash-today-list-title">People late or not in</div>
      <?php if ($w['today_list']): ?>
        <ul class="dash-list">
          <?php foreach ($w['today_list'] as $row): ?>
            <li>
              <span class="dash-avatar" aria-hidden="true"><?= hr_e(dash_initials($row['name'])) ?></span>
              <div class="dash-list-main">
                <div class="dash-list-title"><?= hr_e($row['name']) ?></div>
                <div class="dash-list-sub"><?= hr_e($row['shift']) ?> · starts <?= dash_time($row['starts']) ?><?= $row['department'] ? ' · ' . hr_e($row['department']) : '' ?></div>
              </div>
              <div class="dash-list-end">
                <?php if ($row['state'] === 'late'): ?><span class="hr-badge hr-badge-warning"><?= $row['minutes'] ?> min late</span><strong style="margin-top:4px">In <?= dash_time($row['first_in']) ?></strong>
                <?php else: ?><span class="hr-badge hr-badge-danger">Not in</span><strong style="margin-top:4px"><?= $row['minutes'] ?> min</strong><?php endif; ?>
              </div>
            </li>
          <?php endforeach; ?>
        </ul>
        <?php if ($w['today_list_total'] > count($w['today_list'])): ?><p class="dash-foot">And <?= $w['today_list_total'] - count($w['today_list']) ?> more.</p><?php endif; ?>
      <?php else: ?>
        <div class="dash-empty"><i data-lucide="circle-check-big" aria-hidden="true"></i><?= !$todayExpected ? 'No shifts are scheduled today.' : 'Everyone whose shift has started is in.' ?></div>
      <?php endif; ?>
    </section>
  </div>

  <div class="dash-grid dash-grid-2">
    <section class="hr-card" aria-labelledby="dash-leave-title">
      <div class="hr-card-title"><span id="dash-leave-title">Leave days by month</span><small>Approved leave by start month</small></div>
      <ul class="dash-legend" aria-hidden="true">
        <li><i style="background:var(--hr-series-1)"></i>Taken</li>
        <li><i style="background:var(--hr-series-1);opacity:.4"></i>Booked ahead</li>
      </ul>
      <div class="hr-chart"><canvas id="dash-leave" role="img" aria-label="Bar chart of approved leave days per month, including months ahead"></canvas></div>
      <details class="hr-chart-data"><summary>Show as table</summary>
        <div class="ui-table-scroll"><table class="ui-table" data-no-export><thead><tr><th>Month</th><th class="hr-num">Requests</th><th class="hr-num">Days</th></tr></thead><tbody>
        <?php foreach ($w['leave_months'] as $month => $row): ?>
          <tr><td><?= date('F Y', strtotime("$month-01")) ?><?= $month > date('Y-m') ? ' (booked)' : '' ?></td><td class="hr-num"><?= $row['requests'] ?></td><td class="hr-num"><?= $num($row['days']) ?></td></tr>
        <?php endforeach; ?>
        </tbody></table></div>
      </details>
    </section>

    <section class="hr-card" aria-labelledby="dash-out-title">
      <div class="hr-card-title"><span id="dash-out-title">Who's out, next 14 days</span><?php if ($leaveUrl): ?><a href="<?= hr_e($leaveUrl) ?>">Leave</a><?php endif; ?></div>
      <?php if ($w['leave_soon']): ?>
        <ul class="dash-list">
          <?php foreach ($w['leave_soon'] as $row): $outNow = $row['start_date'] <= $w['today']; ?>
            <li>
              <span class="dash-avatar" aria-hidden="true"><?= hr_e(dash_initials($row['name'])) ?></span>
              <div class="dash-list-main">
                <div class="dash-list-title"><?= hr_e($row['name']) ?></div>
                <div class="dash-list-sub"><?= hr_e($row['leave_name']) ?> · <?= $num((float) $row['total_days']) ?> day(s)</div>
              </div>
              <div class="dash-list-end">
                <?= $outNow ? '<span class="hr-badge hr-badge-purple">Out today</span>' : '<strong>' . hr_date($row['start_date'], 'D, M j') . '</strong>' ?>
                <div style="margin-top:3px"><?= $row['end_date'] !== $row['start_date'] ? 'until ' . hr_date($row['end_date'], 'M j') : 'one day' ?></div>
              </div>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php else: ?>
        <div class="dash-empty"><i data-lucide="calendar-check" aria-hidden="true"></i>No approved leave in the next 14 days.</div>
      <?php endif; ?>
      <?php if ($w['pending_leave']): ?><p class="dash-foot">Not shown: <?= $plural($w['pending_leave'], 'leave request') ?> still waiting for a decision.</p><?php endif; ?>
    </section>
  </div>

  <div class="dash-grid dash-grid-3">
    <section class="hr-card" aria-labelledby="dash-watch-title">
      <div class="hr-card-title"><span id="dash-watch-title">Attendance watch</span><small><?= ucfirst($periodLabel) ?></small></div>
      <?php if ($w['watch']): ?>
        <ul class="dash-list">
          <?php foreach ($w['watch'] as $row): ?>
            <li>
              <span class="dash-avatar" aria-hidden="true"><?= hr_e(dash_initials($row['name'])) ?></span>
              <div class="dash-list-main">
                <div class="dash-list-title"><?= hr_e($row['name']) ?></div>
                <div class="dash-list-sub"><?= hr_e($row['department'] ?? '—') ?><?= $row['late'] ? ' · avg ' . round($row['late_minutes'] / $row['late']) . ' min late' : '' ?></div>
              </div>
              <div class="dash-list-end">
                <?php if ($row['absent']): ?><span class="hr-badge hr-badge-danger"><?= $row['absent'] ?> absent</span><?php endif; ?>
                <?php if ($row['late']): ?><span class="hr-badge hr-badge-warning"><?= $row['late'] ?> late</span><?php endif; ?>
              </div>
            </li>
          <?php endforeach; ?>
        </ul>
        <p class="dash-foot">Absent: scheduled, no clock-in and no approved leave. Late: more than <?= dash_late_grace_minutes() ?> min after the shift started.</p>
      <?php else: ?>
        <div class="dash-empty"><i data-lucide="award" aria-hidden="true"></i>No late arrivals or absences in the <?= $periodLabel ?>.</div>
      <?php endif; ?>
    </section>

    <section class="hr-card" aria-labelledby="dash-head-title">
      <div class="hr-card-title"><span id="dash-head-title">Headcount by <?= $w['headcount_by'] ?></span><small>Active and on leave</small></div>
      <?php if ($w['headcount']): ?>
        <?php $bar = static fn (array $row): string => '<div class="hr-bar-row"><span title="' . hr_e($row['label']) . '">' . hr_e(trim($row['label'])) . '</span>'
          . '<div class="hr-progress" role="img" aria-label="' . hr_e(trim($row['label'])) . ': ' . (int) $row['n'] . '"><span style="width:' . round((int) $row['n'] / $headMax * 100, 1) . '%"></span></div>'
          . '<span>' . (int) $row['n'] . '</span></div>'; ?>
        <div class="dash-bars">
          <?= implode('', array_map($bar, array_slice($w['headcount'], 0, 8))) ?>
          <?php if (count($w['headcount']) > 8): ?>
            <details class="dash-more-rows"><summary>Show <?= count($w['headcount']) - 8 ?> more</summary><?= implode('', array_map($bar, array_slice($w['headcount'], 8))) ?></details>
          <?php endif; ?>
        </div>
      <?php else: ?>
        <div class="dash-empty">No employees in this view.</div>
      <?php endif; ?>
    </section>

    <section class="hr-card" aria-labelledby="dash-claims-title">
      <div class="hr-card-title"><span id="dash-claims-title">Claims filed</span><?php if ($claimsUrl): ?><a href="<?= hr_e($claimsUrl) ?>">Claims</a><?php else: ?><small><?= ucfirst($periodLabel) ?></small><?php endif; ?></div>
      <?php if ($w['claims']): ?>
        <?php foreach (['Initiated', 'Submitted', 'Endorsed', 'Approved', 'Paid', 'Rejected', 'Cancelled'] as $status): if (empty($w['claims'][$status])) {
            continue;
        } $row = $w['claims'][$status]; ?>
          <div class="dash-status-row"><span><?= hr_badge($status) ?></span><span class="hr-num"><?= $row['count'] ?></span><span class="hr-num"><?= hr_money($row['amount']) ?></span></div>
        <?php endforeach; ?>
        <p class="dash-foot"><?= $plural($claimTotal, 'claim') ?> in the <?= $periodLabel ?>.<?= $foreignClaims ? ' Amounts add up peso claims only; ' . $foreignClaims . ' in other currencies are counted, not added.' : '' ?></p>
      <?php else: ?>
        <div class="dash-empty"><i data-lucide="receipt" aria-hidden="true"></i>No claims filed in the <?= $periodLabel ?>.</div>
      <?php endif; ?>
    </section>
  </div>

  <div class="dash-grid dash-grid-2-1">
    <section class="hr-card" aria-labelledby="dash-activity-title">
      <div class="hr-card-title"><span id="dash-activity-title">Recent activity</span>
        <div class="dash-tabs" role="tablist" aria-label="Filter activity">
          <?php foreach (['all' => 'All', 'attendance' => 'Clock-ins', 'leave' => 'Leave', 'claim' => 'Claims'] as $key => $label): ?>
            <button type="button" class="dash-tab" role="tab" data-dash-tab="<?= $key ?>" aria-selected="<?= $key === 'all' ? 'true' : 'false' ?>" aria-controls="dash-activity"><?= $label ?></button>
          <?php endforeach; ?>
        </div>
      </div>
      <?php if ($w['activity']): ?>
        <ul class="dash-list" id="dash-activity" role="tabpanel" aria-labelledby="dash-activity-title">
          <?php foreach ($w['activity'] as $item): $icon = ['attendance' => 'log-in', 'leave' => 'plane', 'claim' => 'receipt'][$item['type']];
              $tone = ['attendance' => 'success', 'leave' => 'purple', 'claim' => 'warning'][$item['type']]; ?>
            <li data-dash-type="<?= $item['type'] ?>">
              <span class="dash-icon tone-<?= $tone ?>" aria-hidden="true" style="width:34px;height:34px;border-radius:50%"><i data-lucide="<?= $icon ?>"></i></span>
              <div class="dash-list-main">
                <div class="dash-list-title"><?= hr_e($item['who']) ?></div>
                <div class="dash-list-sub"><?= hr_e($item['what']) ?></div>
              </div>
              <div class="dash-list-end">
                <?= $item['tone'] ? '<span class="hr-badge hr-badge-' . $item['tone'] . '">' . hr_e($item['status']) . '</span>' : hr_badge($item['status']) ?>
                <div style="margin-top:3px"><time datetime="<?= hr_e(date('c', strtotime($item['at']))) ?>" title="<?= hr_e(hr_datetime($item['at'])) ?>"><?= hr_e(dash_ago($item['at'])) ?></time></div>
              </div>
            </li>
          <?php endforeach; ?>
          <li data-dash-none hidden><div class="dash-empty" style="width:100%">Nothing of this kind recently.</div></li>
        </ul>
      <?php else: ?>
        <div class="dash-empty">No activity yet.</div>
      <?php endif; ?>
    </section>

    <section class="hr-card" aria-labelledby="dash-hired-title">
      <div class="hr-card-title"><span id="dash-hired-title">Recently hired</span><?php if ($employeesUrl): ?><a href="<?= hr_e($employeesUrl) ?>">All employees</a><?php endif; ?></div>
      <?php if ($w['hired']): ?>
        <ul class="dash-list">
          <?php foreach ($w['hired'] as $row): $detail = $detailsAllowed ? app_url('/employee/viewPersonalDetails.php?id=' . rawurlencode($row['employee_id'])) : null; ?>
            <li>
              <span class="dash-avatar" aria-hidden="true"><?= hr_e(dash_initials($row['name'])) ?></span>
              <div class="dash-list-main">
                <div class="dash-list-title"><?php if ($detail): ?><a class="hr-link" href="<?= hr_e($detail) ?>"><?= hr_e($row['name']) ?></a><?php else: ?><?= hr_e($row['name']) ?><?php endif; ?></div>
                <div class="dash-list-sub"><?= hr_e(implode(' · ', array_filter([$row['position'], $row['department']]))) ?: hr_e($row['employee_code']) ?></div>
              </div>
              <div class="dash-list-end">
                <strong><?= hr_date($row['hire_date'], 'M j, Y') ?></strong>
                <?php if (isset($row['salary_amount'])): ?><div style="margin-top:3px"><?= hr_money($row['salary_amount']) ?></div><?php endif; ?>
              </div>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php else: ?>
        <div class="dash-empty">No employees in this view.</div>
      <?php endif; ?>
    </section>
  </div>
<?php endif; ?>

<?php if ($personal):
    $p = $personal;
    $m = $p['month'];
    $requestUrls = ['leave' => dash_link('/leave/assignLeave.php'), 'claim' => dash_link('/claims/viewAssignClaim.php'), 'overtime' => dash_link('/overtime/requests.php'),
        'correction' => dash_link('/timeAndattendance/corrections.php')];
    $kpi = static function (string $label, string $icon, string $value, string $note, string $class = ''): string {
        return '<div class="dash-kpi' . ($class ? ' ' . $class : '') . '"><div class="dash-kpi-label"><i data-lucide="' . hr_e($icon) . '" aria-hidden="true"></i>' . hr_e($label) . '</div>'
            . '<div class="dash-kpi-value">' . $value . '</div><div class="dash-kpi-note">' . $note . '</div></div>';
    };
    ?>
  <!-- 4. Personal view -->
  <section aria-labelledby="dash-me-title">
    <div class="dash-section-head">
      <div>
        <h3 class="dash-section-title" id="dash-me-title"><i data-lucide="user-round" aria-hidden="true"></i>My attendance and requests</h3>
        <p class="dash-section-note"><?= date('F') ?> so far, and the last 14 days</p>
      </div>
      <?php if ($ess = dash_link('/ess/home.php')): ?><div class="dash-meta"><a href="<?= hr_e($ess) ?>"><i data-lucide="id-card" aria-hidden="true"></i>Self-Service</a></div><?php endif; ?>
    </div>
    <?php if (!empty($p['attendance_todo'])): $todoUrl = dash_link('/timeAndattendance/exceptions.php'); ?>
      <div class="hr-alert hr-alert-warning" role="status">Your attendance needs a look:
        <?= hr_e(implode('; ', array_map(static fn (array $x): string => in_array($x['type'], ['late_pattern', 'absence_pattern'], true)
                ? lcfirst($x['summary']) : hr_date($x['work_date'], 'D, M j') . ' (' . lcfirst($x['summary']) . ')', $p['attendance_todo']))) ?>.
        <?php if ($todoUrl): ?><a href="<?= hr_e($todoUrl) ?>">Fix or explain it</a><?php endif; ?></div>
    <?php endif; ?>
    <div class="dash-kpis">
      <?= $kpi('Present this month', 'calendar-check', $m['present'] . ' <small>of ' . $m['scheduled'] . ' shifts</small>',
          $m['absent'] ? $plural($m['absent'], 'shift') . ' without a clock-in' : ($m['scheduled'] ? 'No missed shifts' : 'No shifts yet this month')) ?>
      <?= $kpi('Late this month', 'alarm-clock', (string) $m['late'], $m['late'] ? $m['late_minutes'] . ' min in total' : 'Always on time', $m['late'] ? 'is-warn' : '') ?>
      <?= $p['leave_main'] ? $kpi(
          $p['leave_main']['name'] . ' left',
          'plane',
          $num($p['leave_main']['left']) . ' <small>of ' . $num($p['leave_main']['total']) . ' days</small>',
          $p['leave_sick'] ? $num($p['leave_sick']['left']) . ' days of sick leave left' : 'See all balances below'
      ) : '' ?>
      <?= $kpi('Pending requests', 'hourglass', (string) $p['pending'], $p['pending'] ? 'Leave, claims or overtime waiting for a decision' : 'Nothing waiting') ?>
      <?php if ($p['payslip'] && hr_can('payslip.view')): ?>
        <?= $kpi('Last net pay', 'wallet', hr_e(hr_money($p['payslip']['net_pay'])), hr_e($p['payslip']['name'])) ?>
      <?php endif; ?>
    </div>
  </section>

  <section class="hr-card" aria-labelledby="dash-strip-title">
    <div class="hr-card-title"><span id="dash-strip-title">My last 14 days</span><?php if ($u = dash_link('/timesheet/timesheet.php')): ?><a href="<?= hr_e($u) ?>">My timesheet</a><?php endif; ?></div>
    <ol class="dash-strip">
      <?php foreach ($p['strip'] as $day):
          $title = hr_date($day['date'], 'l, M j') . ': ' . ($day['state'] === 'holiday' ? 'Holiday · ' . $day['holiday'] : $stateLabels[$day['state']])
              . ($day['shift'] ? ' · ' . $day['shift'] : '') . ($day['first_in'] ? ' · in ' . dash_time($day['first_in']) : '') . ($day['minutes'] ? ' · ' . $day['minutes'] . ' min late' : ''); ?>
        <li class="dash-day is-<?= hr_e($day['state']) ?><?= $day['date'] === date('Y-m-d') ? ' is-today' : '' ?>" title="<?= hr_e($title) ?>" aria-label="<?= hr_e($title) ?>">
          <span><?= date('D', strtotime($day['date'])) ?></span><b><?= date('j', strtotime($day['date'])) ?></b><em><?= hr_e($stateLabels[$day['state']]) ?></em>
        </li>
      <?php endforeach; ?>
    </ol>
  </section>

  <div class="dash-grid dash-grid-3">
    <section class="hr-card" aria-labelledby="dash-balance-title">
      <div class="hr-card-title"><span id="dash-balance-title">Leave balances</span><?php if ($u = dash_link('/leave/leaveBalance.php')): ?><a href="<?= hr_e($u) ?>">Details</a><?php endif; ?></div>
      <?php if ($p['balances']): ?>
        <div class="dash-bars">
          <?php foreach ($p['balances'] as $b): $left = max(0, (float) $b['total_days'] - (float) $b['used_days']); ?>
            <div class="hr-bar-row"><span title="<?= hr_e($b['leave_name']) ?>"><?= hr_e($b['leave_name']) ?></span>
              <div class="hr-progress" role="img" aria-label="<?= hr_e($b['leave_name']) ?>: <?= $num($left) ?> of <?= $num((float) $b['total_days']) ?> days left"><span style="width:<?= round($left / max(0.01, (float) $b['total_days']) * 100, 1) ?>%"></span></div>
              <span><?= $num($left) ?></span></div>
          <?php endforeach; ?>
        </div>
        <p class="dash-foot">Days left this year. The bar shows what is left of each allowance.</p>
      <?php else: ?>
        <div class="dash-empty">No leave allowance set up yet. Ask HR.</div>
      <?php endif; ?>
    </section>

    <section class="hr-card" aria-labelledby="dash-shifts-title">
      <div class="hr-card-title"><span id="dash-shifts-title">My next 7 days</span><?php if ($u = dash_link('/shift/assignShift.php')): ?><a href="<?= hr_e($u) ?>">Schedule</a><?php endif; ?></div>
      <?php if ($p['shifts']): ?>
        <ul class="dash-list">
          <?php foreach ($p['shifts'] as $s): ?>
            <li>
              <span class="dash-avatar" aria-hidden="true" style="border-radius:10px"><?= date('j', strtotime($s['work_date'])) ?></span>
              <div class="dash-list-main"><div class="dash-list-title"><?= $s['work_date'] === date('Y-m-d') ? 'Today' : hr_date($s['work_date'], 'l') ?></div><div class="dash-list-sub"><?= hr_e($s['name']) ?></div></div>
              <div class="dash-list-end"><?php if ($s['start_time']): ?><strong><?= dash_time($s['work_date'] . ' ' . $s['start_time']) ?></strong>to <?= dash_time($s['work_date'] . ' ' . $s['end_time']) ?><?php else: ?>Time not set<?php endif; ?></div>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php else: ?>
        <div class="dash-empty"><i data-lucide="calendar" aria-hidden="true"></i>No shifts scheduled in the next 7 days.</div>
      <?php endif; ?>
    </section>

    <section class="hr-card" aria-labelledby="dash-req-title">
      <div class="hr-card-title"><span id="dash-req-title">My recent requests</span></div>
      <?php if ($p['requests']): ?>
        <ul class="dash-list">
          <?php foreach ($p['requests'] as $r): $icon = ['leave' => 'plane', 'claim' => 'receipt', 'overtime' => 'timer', 'correction' => 'pencil-line'][$r['type']];
              $href = $requestUrls[$r['type']]; ?>
            <li>
              <span class="dash-icon tone-<?= ['leave' => 'purple', 'claim' => 'warning', 'overtime' => 'info', 'correction' => 'info'][$r['type']] ?>" aria-hidden="true" style="width:34px;height:34px;border-radius:50%"><i data-lucide="<?= $icon ?>"></i></span>
              <div class="dash-list-main">
                <div class="dash-list-title"><?php if ($href): ?><a class="hr-link" href="<?= hr_e($href) ?>"><?= hr_e($r['title']) ?></a><?php else: ?><?= hr_e($r['title']) ?><?php endif; ?></div>
                <div class="dash-list-sub"><?= hr_e($r['detail']) ?></div>
              </div>
              <div class="dash-list-end"><?= hr_badge($r['status']) ?><div style="margin-top:3px"><?= hr_e(dash_ago($r['at'])) ?></div></div>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php else: ?>
        <div class="dash-empty"><i data-lucide="inbox" aria-hidden="true"></i>You have not filed any requests yet.</div>
      <?php endif; ?>
    </section>
  </div>
<?php endif; ?>

</div>

<?php if ($chartData): ?><script type="application/json" id="dash-chart-data"><?= json_encode($chartData, JSON_HEX_TAG | JSON_HEX_AMP) ?></script><?php endif; ?>
<script>
(function () {
  var root = document.querySelector('[data-dash]');
  if (!root) return;
  var user = root.getAttribute('data-dash-user') || '';
  function remember(key, value) {
    try {
      if (value === undefined) return window.localStorage.getItem('dash:' + user + ':' + key);
      window.localStorage.setItem('dash:' + user + ':' + key, value);
    } catch (e) { return null; }
    return null;
  }

  // Department snapshot: filter chips, remembered per person in this browser.
  var chips = Array.prototype.slice.call(root.querySelectorAll('[data-dash-chip]'));
  var snapshotRows = Array.prototype.slice.call(root.querySelectorAll('.dash-snapshot-table tbody tr[data-dash-group]'));
  var snapshotSearch = root.querySelector('[data-dash-search]');
  var noSnapshotResults = root.querySelector('[data-dash-no-results]');
  function filterSnapshot() {
    var activeChip = chips.find(function (chip) { return chip.getAttribute('aria-pressed') === 'true'; });
    var group = activeChip ? activeChip.getAttribute('data-dash-chip') : 'all';
    var query = snapshotSearch ? snapshotSearch.value.trim().toLocaleLowerCase() : '';
    var shown = 0;
    snapshotRows.forEach(function (row) {
      var groupMatches = group === 'all' || row.getAttribute('data-dash-group') === group;
      var textMatches = !query || (row.getAttribute('data-dash-search-text') || '').toLocaleLowerCase().indexOf(query) !== -1;
      row.hidden = !(groupMatches && textMatches);
      if (!row.hidden) shown++;
    });
    if (noSnapshotResults) noSnapshotResults.hidden = shown !== 0;
  }
  function showGroup(group) {
    chips.forEach(function (chip) { chip.setAttribute('aria-pressed', String(chip.getAttribute('data-dash-chip') === group)); });
    filterSnapshot();
  }
  chips.forEach(function (chip) {
    chip.addEventListener('click', function () {
      var group = chip.getAttribute('data-dash-chip');
      showGroup(group);
      remember('group', group);
    });
  });
  var savedGroup = remember('group');
  if (savedGroup && chips.some(function (chip) { return chip.getAttribute('data-dash-chip') === savedGroup; })) showGroup(savedGroup);
  if (snapshotSearch) snapshotSearch.addEventListener('input', filterSnapshot);

  // Needs your attention: the first 8, then "Show all".
  var todoList = root.querySelector('#dash-todos');
  var more = root.querySelector('[data-dash-more]');
  if (todoList && more) {
    todoList.setAttribute('data-collapsed', '');
    more.hidden = false;
    var moreLabel = more.querySelector('span').textContent;
    more.addEventListener('click', function () {
      var open = todoList.hasAttribute('data-collapsed');
      if (open) todoList.removeAttribute('data-collapsed'); else todoList.setAttribute('data-collapsed', '');
      more.setAttribute('aria-expanded', String(open));
      more.querySelector('span').textContent = open ? 'Show fewer' : moreLabel;
    });
  }

  // Workforce filters apply as soon as they change.
  var filters = root.querySelector('[data-dash-filters]');
  if (filters) {
    var apply = filters.querySelector('[data-dash-apply]');
    if (apply) apply.hidden = true;
    filters.querySelectorAll('select').forEach(function (select) {
      select.addEventListener('change', function () { filters.requestSubmit ? filters.requestSubmit() : filters.submit(); });
    });
  }

  // Recent activity tabs.
  var tabs = Array.prototype.slice.call(root.querySelectorAll('[data-dash-tab]'));
  var activity = root.querySelector('#dash-activity');
  tabs.forEach(function (tab) {
    tab.addEventListener('click', function () {
      var type = tab.getAttribute('data-dash-tab');
      var shown = 0;
      tabs.forEach(function (other) { other.setAttribute('aria-selected', String(other === tab)); });
      if (!activity) return;
      activity.querySelectorAll('[data-dash-type]').forEach(function (item) {
        item.hidden = type !== 'all' && item.getAttribute('data-dash-type') !== type;
        if (!item.hidden) shown++;
      });
      var none = activity.querySelector('[data-dash-none]');
      if (none) none.hidden = shown > 0;
    });
  });

  // Charts (Chart.js), redrawn in the theme's colors when it changes.
  var dataNode = document.getElementById('dash-chart-data');
  if (!dataNode) return;
  var data = JSON.parse(dataNode.textContent);
  var charts = [];
  function token(name, fallback) {
    var value = getComputedStyle(document.querySelector('.hr-page') || document.documentElement).getPropertyValue(name).trim();
    return value || fallback;
  }
  function alpha(color, a) {
    var hex = color.replace('#', '');
    if (hex.length !== 6) return color;
    return 'rgba(' + parseInt(hex.slice(0, 2), 16) + ',' + parseInt(hex.slice(2, 4), 16) + ',' + parseInt(hex.slice(4, 6), 16) + ',' + a + ')';
  }
  function draw() {
    if (!window.Chart) return;
    charts.forEach(function (chart) { chart.destroy(); });
    charts = [];
    var ink = token('--muted', '#5c6c82'), grid = token('--border', '#dce3ed'), surface = token('--surface', '#ffffff');
    var one = token('--hr-series-1', '#2a78d6'), two = token('--hr-series-2', '#eb6834');
    var success = token('--success-text', '#27754a'), warning = token('--warning-text', '#9b6500'), danger = token('--danger-text', '#bd3444');
    var axisX = { grid: { display: false }, border: { color: grid }, ticks: { color: ink, maxRotation: 0, autoSkip: true, maxTicksLimit: 8 } };
    var axisY = { beginAtZero: true, grid: { color: grid }, border: { display: false }, ticks: { color: ink, precision: 0 } };
    var today = document.getElementById('dash-today');
    if (today && data.today) {
      var todayHasShifts = data.today.scheduled > 0;
      var todayValues = todayHasShifts ? data.today.values : [1];
      charts.push(new Chart(today, {
        type: 'doughnut',
        data: { labels: todayHasShifts ? data.today.labels : ['No shifts scheduled'], datasets: [{
          data: todayValues,
          backgroundColor: todayHasShifts ? [success, warning, danger, ink] : [grid],
          borderWidth: 0, hoverOffset: todayHasShifts ? 4 : 0
        }] },
        options: { maintainAspectRatio: false, cutout: '72%', plugins: {
          legend: { display: false }, tooltip: { enabled: todayHasShifts, callbacks: { label: function (item) { return item.label + ': ' + item.parsed; } } }
        } },
        plugins: [{ id: 'dash-today-center', afterDraw: function (chart) {
          var area = chart.chartArea;
          if (!area) return;
          var ctx = chart.ctx, x = (area.left + area.right) / 2, y = (area.top + area.bottom) / 2;
          ctx.save(); ctx.textAlign = 'center'; ctx.textBaseline = 'middle';
          ctx.fillStyle = token('--text', '#18243a'); ctx.font = '700 22px system-ui, sans-serif';
          ctx.fillText(String(data.today.present), x, y - 5);
          ctx.fillStyle = ink; ctx.font = '11px system-ui, sans-serif'; ctx.fillText('present', x, y + 13); ctx.restore();
        } }]
      }));
    }
    var trend = document.getElementById('dash-trend');
    if (trend) {
      charts.push(new Chart(trend, {
        data: {
          labels: data.trend.labels,
          datasets: [
            { type: 'line', label: 'Present', data: data.trend.present, borderColor: one, backgroundColor: alpha(one, 0.12), fill: true, borderWidth: 2, tension: 0.25,
              pointRadius: data.trend.labels.length > 31 ? 0 : 2.5, pointHoverRadius: 5, pointBackgroundColor: one, pointHoverBorderColor: surface, pointHoverBorderWidth: 2, order: 1 },
            { type: 'line', label: 'Expected', data: data.trend.expected, borderColor: ink, borderDash: [5, 4], borderWidth: 1.5, pointRadius: 0, pointHoverRadius: 4, tension: 0, fill: false, order: 2 },
            { type: 'bar', label: 'Late', data: data.trend.late, backgroundColor: two, borderRadius: 3, maxBarThickness: 14, order: 3 }
          ]
        },
        options: { maintainAspectRatio: false, interaction: { mode: 'index', intersect: false },
          plugins: { legend: { display: false }, tooltip: { callbacks: { footer: function (items) {
            var present = items.find(function (i) { return i.dataset.label === 'Present'; });
            var expected = items.find(function (i) { return i.dataset.label === 'Expected'; });
            return present && expected && expected.parsed.y ? 'Rate: ' + Math.round(present.parsed.y / expected.parsed.y * 100) + '%' : '';
          } } } },
          scales: { x: axisX, y: axisY } }
      }));
    }
    var leave = document.getElementById('dash-leave');
    if (leave) {
      charts.push(new Chart(leave, {
        type: 'bar',
        data: { labels: data.leave.labels, datasets: [{ label: 'Leave days', data: data.leave.days,
          backgroundColor: data.leave.ahead.map(function (ahead) { return ahead ? alpha(one, 0.4) : one; }), borderRadius: 4, maxBarThickness: 36 }] },
        options: { maintainAspectRatio: false,
          plugins: { legend: { display: false }, tooltip: { callbacks: { label: function (c) {
            return c.parsed.y + ' day(s)' + (data.leave.ahead[c.dataIndex] ? ' booked ahead' : ' taken');
          } } } },
          scales: { x: axisX, y: axisY } }
      }));
    }
  }
  draw();
  window.addEventListener('themeChanged', function () { setTimeout(draw, 0); });
})();
</script>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
