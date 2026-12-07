<?php
/**
 * HR3 Roster / My schedule (schedule.view, own scope).
 *   schedule.manage (department or all): the week grid of one department and position. Each cell is a shift, a rest
 *     day or nothing. Save writes only the changed cells, each through hr3_schedule_save() (app/Support/hr3/time.php:
 *     no shift on approved leave, none on a day with a clock-in or approved payroll, rest between shifts, past days only
 *     by HR, rest-day work marked for payroll), and tells the employee once per week (hr3_schedule_changed()).
 *     Quick fill gives one value to the ticked employees on the ticked days; Copy previous week repeats last week.
 *     Approved whole-day leave and unpaid holidays are locked. Department managers see their own department only.
 *   Everyone else: their own month, published weeks only (app/Support/hr3/roster.php), with calendar export and a
 *     private calendar link for Google Calendar or a phone (app/Support/hr3/calendar.php); Reset link makes a new one.
 */
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/hr.php';
require_once APP_ROOT . '/app/Support/fin.php'; // erp_stat()
require_once APP_ROOT . '/app/Support/hr3/time.php';
require_once APP_ROOT . '/app/Support/hr3/notifications.php'; // schedule change messages
require_once APP_ROOT . '/app/Support/hr3/roster.php';
require_once APP_ROOT . '/app/Support/hr3/calendar.php'; // calendar file and private calendar link
require_once APP_ROOT . '/app/Support/hr3/discord.php'; // Connect with Discord
require_once __DIR__ . '/../../config/heartbeat.php';
hr_require_any('schedule.view', 'schedule.manage');
updateModuleHeartbeat('Shift and Schedule');

$me = (string) ($_SESSION['employee_id'] ?? '');
$isManager = hr_scope_at_least('schedule.manage', 'department');
$ownDepartment = hr_scope('schedule.manage') === 'department';
$userDepartment = (string) ($_SESSION['department_id'] ?? (hr_me()['department_id'] ?? ''));

/** Monday of the week of a Y-m-d date (today when not a date). */
function roster_monday(string $date): string
{
    $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
    $day = $parsed && $parsed->format('Y-m-d') === $date ? $parsed : new DateTimeImmutable('today');
    return $day->modify('monday this week')->format('Y-m-d');
}

/** The week grid of one department and position: employees, cell values, notes, leave, holidays. */
function roster_week(string $department, string $position, string $monday): array
{
    $days = array_map(static fn ($i) => date('Y-m-d', strtotime("$monday +$i days")), range(0, 6));
    $out = ['days' => $days, 'employees' => [], 'cells' => [], 'notes' => [], 'restWork' => [], 'leave' => [], 'holidays' => []];
    if ($department === '' || $position === '') {
        return $out;
    }
    $out['employees'] = hr_all("SELECT employee_id, employee_code, department_id, CONCAT(first_name, ' ', last_name) AS fullname
                                  FROM employees WHERE department_id = ? AND position_id = ? ORDER BY first_name", [$department, $position]);
    $ids = array_map('strval', array_column($out['employees'], 'employee_id'));
    if (!$ids) {
        return $out;
    }
    $in = implode(',', array_fill(0, count($ids), '?'));
    foreach (hr_all(
        "SELECT employee_id, work_date, shift_id, status, rest_day_work, notes FROM employee_schedules WHERE employee_id IN ($in) AND work_date BETWEEN ? AND ?",
        array_merge($ids, [$days[0], $days[6]])
    ) as $row) {
        $value = $row['status'] === 'rest_day' ? 'rest' : ($row['status'] === 'scheduled' ? (string) $row['shift_id'] : '');
        $out['cells'][$row['employee_id']][$row['work_date']] = $value;
        $out['notes'][$row['employee_id']][$row['work_date']] = (string) $row['notes'];
        if ((int) $row['rest_day_work'] === 1) {
            $out['restWork'][$row['employee_id']][$row['work_date']] = true;
        }
    }
    foreach (hr_all(
        "SELECT employee_id, start_date, end_date FROM leave_requests WHERE status = 'Approved' AND half_day IS NULL AND employee_id IN ($in) AND start_date <= ? AND end_date >= ?",
        array_merge($ids, [$days[6], $days[0]])
    ) as $row) {
        foreach ($days as $d) {
            if ($d >= $row['start_date'] && $d <= $row['end_date']) {
                $out['leave'][$row['employee_id']][$d] = true;
            }
        }
    }
    foreach (hr_all("SELECT h.holiday_date, h.holiday_name, t.color_code, t.is_paid FROM holidays h JOIN holiday_types t ON t.holiday_type_id = h.holiday_type_id
                      WHERE h.holiday_date BETWEEN ? AND ? AND h.status = 'Active'", [$days[0], $days[6]]) as $row) {
        $out['holidays'][$row['holiday_date']] = $row;
    }
    return $out;
}

/** Locked: approved whole-day leave or an unpaid holiday (nothing can be scheduled). */
function roster_locked(array $week, string $employeeId, string $date): bool
{
    $holiday = $week['holidays'][$date] ?? null;
    return !empty($week['leave'][$employeeId][$date]) || ($holiday && !(int) $holiday['is_paid']);
}

// ---------- Manager: filters (a notification link ?id= opens the week of that schedule) ----------
$department = '';
$position = '';
$monday = roster_monday(hr_get('week_start', date('Y-m-d')));
if ($isManager) {
    $department = $ownDepartment ? $userDepartment : hr_get('department');
    $position = hr_get('role');
    if (hr_get('id') !== '') {
        $hit = hr_one('SELECT es.employee_id, es.work_date, e.department_id, e.position_id FROM employee_schedules es JOIN employees e ON e.employee_id = es.employee_id
                        WHERE es.schedule_id = ? OR es.employee_id = ? ORDER BY (es.schedule_id = ?) DESC, es.work_date DESC LIMIT 1', [hr_get('id'), hr_get('id'), hr_get('id')]);
        if ($hit && (!$ownDepartment || (string) $hit['department_id'] === $userDepartment)) {
            [$department, $position, $monday] = [(string) $hit['department_id'], (string) $hit['position_id'], roster_monday($hit['work_date'])];
        }
    }
    if ($department !== '' && !hr_val('SELECT 1 FROM departments WHERE department_id = ?', [$department])) {
        $department = '';
    }
}

// ---------- My schedule: a new private calendar link (the old one stops working) ----------
if (hr_is_post() && hr_in('action') === 'reset_calendar_link') {
    hr_csrf_check();
    if ($me === '' || !hr3_calendar_feed_url($me, true)) {
        hr_forbidden('There is no calendar link to reset.');
    }
    hr_audit('hr3.calendar_link.reset', ['description' => 'Reset their private calendar link']);
    hr_flash('success', 'Your calendar link was reset. Add it to your calendar again: the old link no longer works.');
    hr_redirect(hr_self());
}

// ---------- Manager: save the grid, quick fill, copy the previous week ----------
if (hr_is_post()) {
    hr_csrf_check();
    if (!$isManager) {
        hr_forbidden('You do not manage schedules.');
    }
    $department = $ownDepartment ? $userDepartment : hr_in('department');
    $position = hr_in('role');
    $monday = roster_monday(hr_in('week_start'));
    $back = hr_self(['department' => $ownDepartment ? null : $department, 'role' => $position, 'week_start' => $monday]);
    $week = roster_week($department, $position, $monday);
    $people = array_column($week['employees'], null, 'employee_id');
    $shiftIds = array_column(hr_all('SELECT shift_id FROM shifts WHERE is_active = 1'), 'shift_id');
    $valid = static fn (string $v): bool => $v === '' || $v === 'rest' || in_array($v, $shiftIds, true);
    $action = hr_in('action');

    // The wanted value of each cell: [employee][date] => '' | 'rest' | shift id.
    $wanted = [];
    if ($action === 'save') {
        foreach ((array) ($_POST['cell'] ?? []) as $employeeId => $dates) {
            foreach ((array) $dates as $date => $value) {
                $wanted[(string) $employeeId][(string) $date] = (string) $value;
            }
        }
    } elseif ($action === 'fill') {
        $value = hr_in('fill_value');
        $dayIndexes = array_map('intval', (array) ($_POST['fill_days'] ?? []));
        $ticked = array_map('strval', (array) ($_POST['employees'] ?? []));
        if (!$ticked || !$dayIndexes) {
            hr_flash('warning', 'Tick at least one employee and one day first.');
            hr_redirect($back);
        }
        foreach ($ticked as $employeeId) {
            foreach ($dayIndexes as $i) {
                if (isset($week['days'][$i])) {
                    $wanted[$employeeId][$week['days'][$i]] = $value;
                }
            }
        }
    } elseif ($action === 'copy') {
        $previous = roster_week($department, $position, date('Y-m-d', strtotime("$monday -7 days")));
        foreach ($week['employees'] as $e) {
            foreach ($week['days'] as $i => $date) {
                $wanted[(string) $e['employee_id']][$date] = (string) ($previous['cells'][$e['employee_id']][$previous['days'][$i]] ?? '');
            }
        }
    }

    $saved = 0;
    $errors = [];
    $warnings = [];
    foreach ($wanted as $employeeId => $dates) {
        $person = $people[$employeeId] ?? null;
        if (!$person || !hr_can('schedule.manage', hr_target($person))) {
            continue; // not in this roster, or not your department
        }
        foreach ($dates as $date => $value) {
            if (!in_array($date, $week['days'], true) || !$valid($value) || roster_locked($week, $employeeId, $date)
                || $value === (string) ($week['cells'][$employeeId][$date] ?? '')) {
                continue; // unchanged, locked or not a real value
            }
            $result = hr3_schedule_save($employeeId, $date, $value === '' ? null : $value);
            if (!$result['saved']) {
                $errors[] = $person['fullname'] . ' ' . date('D M j', strtotime($date)) . ': ' . implode(' ', $result['errors']);
                continue;
            }
            hr3_schedule_changed($employeeId, $date); // one message per employee and week, sent at the end
            app_audit('shift.schedule.save', ['description' => 'Schedule of ' . $date . ': ' . ($value === '' ? 'removed' : ($value === 'rest' ? 'rest day' : 'shift')),
                'details' => ['employee_id' => $employeeId, 'work_date' => $date, 'shift_id' => $value === '' ? null : $value, 'rest_day_work' => $result['rest_day_work'], 'warnings' => $result['warnings']]]);
            foreach ($result['warnings'] as $w) {
                $warnings[$w] = true;
            }
            $saved++;
        }
    }

    // Notes (Save only): a note alone is not a work day (status 'unassigned', so no absence either).
    $notesSaved = 0;
    if ($action === 'save') {
        foreach ((array) ($_POST['note'] ?? []) as $employeeId => $dates) {
            $person = $people[(string) $employeeId] ?? null;
            if (!$person || !hr_can('schedule.manage', hr_target($person))) {
                continue;
            }
            foreach ((array) $dates as $date => $note) {
                $note = mb_substr(trim((string) $note), 0, 500);
                if (!in_array((string) $date, $week['days'], true) || $note === (string) ($week['notes'][$employeeId][$date] ?? '')) {
                    continue;
                }
                hr_exec("INSERT INTO employee_schedules (employee_id, work_date, notes, status, created_at, updated_at) VALUES (?, ?, ?, 'unassigned', NOW(), NOW())
                         ON DUPLICATE KEY UPDATE notes = VALUES(notes), updated_at = NOW()", [(string) $employeeId, (string) $date, $note]);
                $notesSaved++;
            }
        }
    }

    if ($errors) {
        hr_flash('danger', count($errors) . ' cell(s) not saved: ' . implode(' · ', array_slice($errors, 0, 6)) . (count($errors) > 6 ? ' …' : ''));
    }
    if ($warnings) {
        hr_flash('warning', implode(' ', array_keys($warnings)));
    }
    hr_flash($saved || $notesSaved ? 'success' : 'info', $saved || $notesSaved
        ? $saved . ' schedule cell(s)' . ($notesSaved ? " and $notesSaved note(s)" : '') . ' saved. The employees are told about their new schedule.'
        : 'Nothing changed.');
    hr_redirect($back);
}

// ---------- Page data ----------
$discord = hr_one('SELECT discord_id FROM employee_discord WHERE employee_id = ?', [$me]);
$discordLink = $discord ? '' : hr3_discord_link('/shift/assignShift.php');
$shifts = hr_all('SELECT shift_id, shift_code, name, start_time, end_time FROM shifts WHERE is_active = 1 ORDER BY start_time');
$shiftLabel = static fn (array $s): string => $s['shift_code'] . ' (' . date('g:i A', strtotime($s['start_time'])) . '–' . date('g:i A', strtotime($s['end_time'])) . ')';

if ($isManager) {
    $departments = $ownDepartment ? hr_all('SELECT department_id, name FROM departments WHERE department_id = ?', [$userDepartment]) : hr_all('SELECT department_id, name FROM departments ORDER BY name');
    $positions = $department !== '' ? hr_all('SELECT DISTINCT p.position_id, p.title FROM positions p JOIN employees e ON e.position_id = p.position_id
                                               WHERE e.department_id = ? ORDER BY p.title', [$department]) : [];
    if (!in_array($position, array_column($positions, 'position_id'), true)) {
        $position = '';
    }
    $week = roster_week($department, $position, $monday);
    $published = $department !== '' && hr3_roster_is_published($department, $monday);
    [$scopeSql, $scopeParams] = hr_scope_filter('schedule.manage', 'e');
    $today = date('Y-m-d');
    $sunday = date('Y-m-d', strtotime('sunday this week'));
    $stats = hr_one("SELECT COUNT(*) AS employees,
                            COALESCE(SUM(EXISTS (SELECT 1 FROM employee_schedules es WHERE es.employee_id = e.employee_id AND es.work_date = ?)), 0) AS today,
                            COALESCE(SUM(EXISTS (SELECT 1 FROM employee_schedules es WHERE es.employee_id = e.employee_id AND es.work_date BETWEEN ? AND ?)), 0) AS week
                       FROM employees e WHERE $scopeSql", array_merge([$today, date('Y-m-d', strtotime('monday this week')), $sunday], $scopeParams)) ?: [];
    $keep = ['department' => $ownDepartment ? null : ($department ?: null), 'role' => $position ?: null];
} else {
    $year = max(2000, min(2100, (int) hr_get('year', date('Y'))));
    $month = max(1, min(12, (int) hr_get('month', date('m'))));
    $monthStart = sprintf('%04d-%02d-01', $year, $month);
    $monthEnd = date('Y-m-t', strtotime($monthStart));
    // Staff see only published weeks (app/Support/hr3/roster.php); a draft week shows a note instead.
    $draftWeeks = hr3_roster_draft_weeks($me, $monthStart, $monthEnd);
    $mine = [];
    foreach (hr_all('SELECT es.work_date, es.shift_id, es.status, es.notes, es.rest_day_work FROM employee_schedules es WHERE es.employee_id = ? AND es.work_date BETWEEN ? AND ? AND '
        . hr3_roster_published_sql('es'), [$me, $monthStart, $monthEnd]) as $row) {
        $mine[$row['work_date']] = $row;
    }
    $myLeave = [];
    foreach (hr_all("SELECT start_date, end_date FROM leave_requests WHERE employee_id = ? AND status = 'Approved' AND start_date <= ? AND end_date >= ?", [$me, $monthEnd, $monthStart]) as $row) {
        for ($d = max($row['start_date'], $monthStart); $d <= min($row['end_date'], $monthEnd); $d = date('Y-m-d', strtotime("$d +1 day"))) {
            $myLeave[$d] = true;
        }
    }
    $monthHolidays = array_column(hr_all("SELECT h.holiday_date, h.holiday_name, t.color_code, t.is_paid FROM holidays h JOIN holiday_types t ON t.holiday_type_id = h.holiday_type_id
                                           WHERE h.holiday_date BETWEEN ? AND ? AND h.status = 'Active'", [$monthStart, $monthEnd]), null, 'holiday_date');
    $allShifts = array_column(hr_all('SELECT shift_id, shift_code, name, start_time, end_time FROM shifts'), null, 'shift_id');
    $icsUrl = app_url('/shift/download_calendar.php') . '?' . http_build_query(['employee_id' => $me, 'month' => $month, 'year' => $year]);
    $feedUrl = $me !== '' ? hr3_calendar_feed_url($me) : null; // null until the calendar_feed migration is imported
    $prev = date('Y-m', strtotime("$monthStart -1 month"));
    $next = date('Y-m', strtotime("$monthStart +1 month"));
}
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head($isManager ? 'Roster' : 'My schedule'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Shift and schedule', 'shift'); ?>

<?php if (!empty($discord['discord_id'])): ?>
  <div class="hr-alert hr-alert-success">Discord connected: you receive automatic shift notifications.</div>
<?php else: ?>
  <div class="hr-alert hr-alert-info">Get automatic shift notifications through Discord.
    <a class="hr-link" href="<?= hr_e($discordLink) ?>" target="_blank" rel="noopener noreferrer"><strong>Connect with Discord</strong></a></div>
<?php endif; ?>

<?php if ($isManager): ?>
<div class="hr-grid hr-grid-4">
  <?= erp_stat('Employees', (string) (int) ($stats['employees'] ?? 0), $ownDepartment ? 'In your department' : 'All departments') ?>
  <?= erp_stat('Scheduled today', (string) (int) ($stats['today'] ?? 0), 'No shift today: ' . max(0, (int) ($stats['employees'] ?? 0) - (int) ($stats['today'] ?? 0))) ?>
  <?= erp_stat('Scheduled this week', (string) (int) ($stats['week'] ?? 0), 'No shift this week: ' . max(0, (int) ($stats['employees'] ?? 0) - (int) ($stats['week'] ?? 0))) ?>
  <?= erp_stat('This roster', $department === '' ? '—' : ($published ? 'Published' : 'Draft'), $department === '' ? 'Choose a team' : 'Week of ' . hr_date($monday)) ?>
</div>

<section class="hr-card">
  <div class="hr-card-title">Weekly team roster <small><?= hr_e(hr_date($monday)) ?> – <?= hr_e(hr_date(date('Y-m-d', strtotime("$monday +6 days")))) ?></small></div>
  <form method="get" class="hr-filters">
    <label class="hr-field"><span>Department</span><select name="department" onchange="this.form.submit()" <?= $ownDepartment ? 'disabled' : '' ?>>
      <?= hr_options_map(array_column($departments, 'name', 'department_id'), $department, true, 'Select department…') ?></select></label>
    <label class="hr-field"><span>Position</span><select name="role" onchange="this.form.submit()">
      <?= hr_options_map(array_column($positions, 'title', 'position_id'), $position, true, $positions ? 'Select position…' : 'Choose a department first') ?></select></label>
    <label class="hr-field"><span>Week of</span><input type="date" name="week_start" value="<?= hr_e($monday) ?>" onchange="this.form.submit()"></label>
    <div class="hr-actions">
      <a class="ui-button ui-button-secondary" href="<?= hr_e(hr_self($keep + ['week_start' => date('Y-m-d', strtotime("$monday -7 days"))])) ?>" aria-label="Previous week">‹ Previous</a>
      <a class="ui-button ui-button-secondary" href="<?= hr_e(hr_self($keep)) ?>">This week</a>
      <a class="ui-button ui-button-secondary" href="<?= hr_e(hr_self($keep + ['week_start' => date('Y-m-d', strtotime("$monday +7 days"))])) ?>" aria-label="Next week">Next ›</a>
    </div>
  </form>
  <?php if ($department !== '' && !$published): ?>
    <div class="hr-alert hr-alert-info">Draft: employees see this week once it is published. <a class="hr-link" href="<?= hr_e(app_url('/shift/publish.php')) ?>">Publish roster</a></div>
  <?php endif; ?>
</section>

<?php if ($week['employees']): ?>
<div class="hr-split hr-split-form">
  <section class="hr-card">
    <div class="hr-card-title">Schedule <small>
      <a class="hr-link" href="<?= hr_e(app_url('/shift/pdfreport.php') . '?' . http_build_query(['department' => $department, 'role' => $position, 'week_start' => $monday])) ?>" target="_blank" rel="noopener">PDF</a></small></div>
    <form method="post" id="rosterForm"><?= hr_csrf_field() ?>
      <input type="hidden" name="department" value="<?= hr_e($department) ?>"><input type="hidden" name="role" value="<?= hr_e($position) ?>"><input type="hidden" name="week_start" value="<?= hr_e($monday) ?>">
      <div class="ui-table-scroll"><table class="ui-table" data-no-datatable><thead><tr>
        <th style="min-width:180px">Employee</th>
        <?php foreach ($week['days'] as $d): $h = $week['holidays'][$d] ?? null; ?>
          <th style="min-width:150px<?= $h && preg_match('/^#[0-9a-fA-F]{6}$/', (string) $h['color_code']) ? ';border-top:3px solid ' . $h['color_code'] : '' ?>"><?= date('D', strtotime($d)) ?> <?= date('M j', strtotime($d)) ?>
            <?= $h ? '<br><small class="hr-muted">' . hr_e($h['holiday_name']) . ((int) $h['is_paid'] ? '' : ' (unpaid)') . '</small>' : '' ?></th>
        <?php endforeach; ?>
      </tr></thead><tbody>
      <?php foreach ($week['employees'] as $e): $id = (string) $e['employee_id']; ?>
        <tr>
          <td data-label="Employee"><label class="hr-check"><input type="checkbox" name="employees[]" value="<?= hr_e($id) ?>">
            <span><strong><?= hr_e($e['fullname']) ?></strong><?= $e['employee_code'] ? '<br><small class="hr-muted">' . hr_e($e['employee_code']) . '</small>' : '' ?></span></label></td>
          <?php foreach ($week['days'] as $d):
              $value = (string) ($week['cells'][$id][$d] ?? '');
              $locked = roster_locked($week, $id, $d);
              $h = $week['holidays'][$d] ?? null; ?>
            <td data-label="<?= date('D M j', strtotime($d)) ?>">
              <?php if ($locked): ?>
                <span class="hr-badge hr-badge-neutral"><?= !empty($week['leave'][$id][$d]) ? 'On leave' : 'Unpaid holiday' ?></span>
              <?php else: ?>
                <select class="hr-input" name="cell[<?= hr_e($id) ?>][<?= $d ?>]" aria-label="<?= hr_e($e['fullname']) ?> · <?= date('l M j', strtotime($d)) ?>">
                  <option value=""><?= $h ? 'Holiday · Off' : 'Off' ?></option>
                  <option value="rest" <?= $value === 'rest' ? 'selected' : '' ?>>Rest day</option>
                  <?php foreach ($shifts as $s): ?><option value="<?= hr_e($s['shift_id']) ?>" <?= $value === (string) $s['shift_id'] ? 'selected' : '' ?>><?= hr_e($shiftLabel($s)) ?></option><?php endforeach; ?>
                </select>
                <?= !empty($week['restWork'][$id][$d]) ? '<small class="hr-muted">Rest-day work</small>' : '' ?>
              <?php endif; ?>
              <input class="hr-input" name="note[<?= hr_e($id) ?>][<?= $d ?>]" maxlength="500" placeholder="Note" value="<?= hr_e($week['notes'][$id][$d] ?? '') ?>" aria-label="Note for <?= hr_e($e['fullname']) ?> on <?= date('M j', strtotime($d)) ?>" style="margin-top:4px;font-size:12px">
            </td>
          <?php endforeach; ?>
        </tr>
      <?php endforeach; ?>
      </tbody></table></div>
      <div class="hr-actions" style="margin-top:12px"><button class="ui-button ui-button-primary" type="submit" name="action" value="save">Save changes</button>
        <span class="hr-muted">Only changed cells are saved. Each is checked: leave, clock-ins, payroll, rest between shifts.</span></div>
    </form>
  </section>

  <aside class="hr-card">
    <div class="hr-card-title">Quick fill</div>
    <div class="hr-form">
      <label class="hr-field"><span>Value</span><select name="fill_value" form="rosterForm"><option value="">Off / remove shift</option><option value="rest">Rest day</option>
        <?php foreach ($shifts as $s): ?><option value="<?= hr_e($s['shift_id']) ?>"><?= hr_e($shiftLabel($s)) ?></option><?php endforeach; ?></select></label>
      <fieldset class="hr-field"><span>Days</span><div class="hr-actions" style="gap:12px">
        <?php foreach ($week['days'] as $i => $d): ?><label class="hr-check"><input type="checkbox" name="fill_days[]" value="<?= $i ?>" form="rosterForm"> <span><?= date('D', strtotime($d)) ?></span></label><?php endforeach; ?>
      </div></fieldset>
      <p class="hr-muted" style="margin:0">Tick the employees in the grid. Unsaved changes in the grid are not kept.</p>
      <button class="ui-button ui-button-primary" type="submit" form="rosterForm" name="action" value="fill" data-ui-confirm="Fill the ticked cells?" data-ui-confirm-message="The value is saved for the ticked employees on the ticked days." data-ui-confirm-accept="Fill">Apply to ticked</button>
      <hr style="border:0;border-top:1px solid var(--border);margin:4px 0">
      <button class="ui-button ui-button-secondary" type="submit" form="rosterForm" name="action" value="copy" data-ui-confirm="Copy last week into this week?" data-ui-confirm-message="Every editable cell gets last week's value for the same day." data-ui-confirm-accept="Copy week">Copy previous week</button>
    </div>
  </aside>
</div>
<?php elseif ($position !== ''): ?>
  <div class="hr-card"><?= '<p class="hr-muted" style="margin:0">There are no employees in this department and position.</p>' ?></div>
<?php endif; ?>

<?php else: ?>
<section class="hr-card">
  <div class="hr-card-title"><?= date('F Y', strtotime($monthStart)) ?>
    <small class="hr-actions">
      <a class="ui-button ui-button-secondary" href="<?= hr_e(hr_self(['month' => substr($prev, 5), 'year' => substr($prev, 0, 4)])) ?>">‹ Previous</a>
      <a class="ui-button ui-button-secondary" href="<?= hr_e(hr_self(['month' => substr($next, 5), 'year' => substr($next, 0, 4)])) ?>">Next ›</a>
    </small></div>
  <?php if ($draftWeeks): ?>
    <div class="hr-alert hr-alert-info">Not published yet: the week<?= count($draftWeeks) > 1 ? 's' : '' ?> of <?= hr_e(implode(', ', array_map(static fn ($m) => date('M j', strtotime($m)), $draftWeeks))) ?>. Your manager sends your schedule when it is ready.</div>
  <?php endif; ?>
  <div class="hr-actions" style="margin-bottom:12px">
    <a class="ui-button ui-button-primary" href="<?= hr_e($icsUrl) ?>">Download ICS file</a>
    <?php if ($feedUrl): $webcal = preg_replace('/^https?:/', 'webcal:', $feedUrl); ?>
      <a class="ui-button ui-button-secondary" href="<?= hr_e('https://calendar.google.com/calendar/render?cid=' . rawurlencode($webcal)) ?>" target="_blank" rel="noopener noreferrer">Add to Google Calendar</a>
      <a class="ui-button ui-button-secondary" href="<?= hr_e($webcal) ?>">Sync to device</a>
    <?php endif; ?>
  </div>
  <?php if ($feedUrl): ?>
    <details style="margin-bottom:12px">
      <summary class="hr-muted">Your private calendar link</summary>
      <p class="hr-muted">Google Calendar and your phone read your published schedule (last month to two months ahead) from this link and update it by themselves. Anyone who has the link can see your schedule, so do not share it. If you did, reset it.</p>
      <form method="post" class="hr-inline-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="reset_calendar_link">
        <input class="ui-input" type="text" readonly value="<?= hr_e($feedUrl) ?>" aria-label="Private calendar link" onfocus="this.select()" style="min-width:320px">
        <button class="ui-button ui-button-secondary" type="submit" onclick="return confirm('Reset your calendar link? Calendars that use the old link stop updating.')">Reset link</button>
      </form>
    </details>
  <?php endif; ?>
  <div class="ui-table-scroll"><table class="ui-table" data-no-datatable><thead><tr>
    <?php foreach (['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'] as $wd): ?><th><?= $wd ?></th><?php endforeach; ?></tr></thead><tbody>
    <?php
      $cells = array_merge(array_fill(0, (int) date('w', strtotime($monthStart)), null), array_map(static fn ($i) => date('Y-m-d', strtotime("$monthStart +$i days")), range(0, (int) date('t', strtotime($monthStart)) - 1)));
foreach (array_chunk(array_pad($cells, (int) ceil(count($cells) / 7) * 7, null), 7) as $row): ?>
      <tr>
      <?php foreach ($row as $d): ?>
        <td style="vertical-align:top;min-width:110px<?= $d === date('Y-m-d') ? ';background:var(--accent-soft)' : '' ?>">
        <?php if ($d !== null):
            $s = $mine[$d] ?? null;
            $h = $monthHolidays[$d] ?? null; ?>
          <strong><?= (int) date('j', strtotime($d)) ?></strong><br>
          <?php if (!empty($myLeave[$d])): ?><span class="hr-badge hr-badge-info">On leave</span>
          <?php elseif ($h && !(int) $h['is_paid']): ?><span class="hr-badge hr-badge-neutral"><?= hr_e($h['holiday_name']) ?> (unpaid)</span>
          <?php elseif ($s && $s['status'] === 'scheduled' && isset($allShifts[$s['shift_id']])): $sh = $allShifts[$s['shift_id']]; ?>
            <span class="hr-badge hr-badge-success"><?= hr_e($sh['shift_code']) ?></span><br><small><?= date('g:i A', strtotime($sh['start_time'])) ?>–<?= date('g:i A', strtotime($sh['end_time'])) ?></small>
            <?= (int) $s['rest_day_work'] ? '<br><small class="hr-muted">Rest-day work</small>' : '' ?>
          <?php elseif ($s && $s['status'] === 'rest_day'): ?><span class="hr-badge hr-badge-neutral">Rest day</span>
          <?php else: ?><small class="hr-muted">Off</small><?php endif; ?>
          <?= $h && (int) $h['is_paid'] ? '<br><small class="hr-muted">' . hr_e($h['holiday_name']) . '</small>' : '' ?>
          <?= $s && $s['notes'] ? '<br><small>' . hr_e($s['notes']) . '</small>' : '' ?>
        <?php endif; ?>
        </td>
      <?php endforeach; ?>
      </tr>
    <?php endforeach; ?>
  </tbody></table></div>
</section>
<?php endif; ?>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
