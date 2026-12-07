<?php
/**
 * HR3 Overtime requests.
 * Employees file overtime before working it (or within 7 days after, in an emergency; marked "filed late").
 * Managers approve their department, HR3 Admin everyone; nobody approves their own request.
 * HR4 payroll pays only approved overtime (payroll setting overtime_requires_approval), so a request
 * can no longer change once the payroll period for its date is approved or released.
 */
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/hr3/requests.php';
hr_require_any('overtime.request', 'overtime.approve');

const OT_MAX_DAYS_BACK = HR3_REQUEST_MAX_DAYS_BACK;
const OT_MAX_DAYS_AHEAD = HR3_REQUEST_MAX_DAYS_AHEAD;
const OT_MAX_HOURS = 12;

$me = hr_me();

function overtime_locked(string $date): bool
{
    return hr3_request_locked($date);
}

function overtime_span(array $row): string
{
    return hr3_request_span($row);
}

function overtime_hours(float $hours): string
{
    return hr3_hours($hours);
}

if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');

    if ($action === 'request') {
        hr_require('overtime.request');
        $date = hr_date_in('work_date');
        $from = hr_in('start_time');
        $to = hr_in('end_time');
        $reason = mb_substr(hr_in('reason'), 0, 500);
        $start = $date && preg_match('/^\d{2}:\d{2}$/', $from) ? strtotime("$date $from") : false;
        $end = $date && preg_match('/^\d{2}:\d{2}$/', $to) ? strtotime("$date $to") : false;
        if ($start !== false && $end !== false && $end <= $start) {
            $end += 86400; // ends after midnight
        }
        $hours = $start !== false && $end !== false ? round(($end - $start) / 3600, 2) : 0;
        $today = strtotime(date('Y-m-d'));
        $error = null;
        if (empty($me['employee_id'])) {
            $error = 'Your account is not linked to an employee record. Please contact HR.';
        } elseif (!$date || $start === false || $end === false) {
            $error = 'Enter the date and the start and end time.';
        } elseif (strtotime($date) < $today - OT_MAX_DAYS_BACK * 86400) {
            $error = 'Overtime older than ' . OT_MAX_DAYS_BACK . ' days cannot be filed here. Please talk to your manager.';
        } elseif (strtotime($date) > $today + OT_MAX_DAYS_AHEAD * 86400) {
            $error = 'You can file overtime up to ' . OT_MAX_DAYS_AHEAD . ' days ahead.';
        } elseif ($hours < 0.5 || $hours > OT_MAX_HOURS) {
            $error = 'Overtime must be between 30 minutes and ' . OT_MAX_HOURS . ' hours.';
        } elseif ($reason === '') {
            $error = 'Tell your approver why the overtime is needed.';
        } elseif (overtime_locked($date)) {
            $error = 'Payroll for this date is already approved, so overtime can no longer be filed for it.';
        } elseif (hr_val(
            "SELECT 1 FROM overtime_requests WHERE employee_id = ? AND status IN ('Pending', 'Approved') AND start_at < ? AND end_at > ?",
            [$me['employee_id'], date('Y-m-d H:i:s', $end), date('Y-m-d H:i:s', $start)]
        )) {
            $error = 'You already have overtime filed for part of this time.';
        }
        if ($error) {
            hr_flash('danger', $error);
        } else {
            $id = hr_uuid();
            $late = $start < time();
            hr_exec(
                'INSERT INTO overtime_requests (request_id, employee_id, work_date, start_at, end_at, hours, reason, filed_late, requested_by)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$id, $me['employee_id'], $date, date('Y-m-d H:i:s', $start), date('Y-m-d H:i:s', $end), $hours, $reason, $late ? 1 : 0, $me['user_id']]
            );
            hr_notify_permission(
                'overtime.approve',
                $me['department_id'],
                'overtime_requests',
                $id,
                'Overtime request',
                $me['name'] . ' requests ' . overtime_hours($hours) . ' overtime on ' . hr_date($date) . ($late ? ' (filed after the overtime started).' : '.')
            );
            hr_flash('success', 'Overtime request sent: ' . overtime_hours($hours) . ' on ' . hr_date($date) . '. It is paid only after approval.');
        }
    }

    if ($action === 'cancel') {
        $request = hr_one('SELECT * FROM overtime_requests WHERE request_id = ? AND employee_id = ?', [hr_in('request_id'), $me['employee_id'] ?? '']);
        if (!$request || $request['status'] !== 'Pending') {
            hr_flash('warning', 'Only your own pending requests can be cancelled.');
        } else {
            hr_exec("UPDATE overtime_requests SET status = 'Cancelled' WHERE request_id = ? AND status = 'Pending'", [$request['request_id']]);
            hr_flash('info', 'Overtime request cancelled.');
        }
    }

    if (in_array($action, ['approve', 'reject'], true)) {
        $request = hr_one("SELECT o.*, e.department_id, e.user_id, CONCAT(e.first_name, ' ', e.last_name) AS name
                             FROM overtime_requests o JOIN employees e ON e.employee_id = o.employee_id WHERE o.request_id = ?", [hr_in('request_id')]);
        $note = mb_substr(hr_in('review_note'), 0, 500);
        if (!$request || $request['status'] !== 'Pending') {
            hr_flash('warning', 'This request is no longer pending.');
        } else {
            hr_require('overtime.approve', hr_target($request));
            if ($request['employee_id'] === $me['employee_id']) {
                hr_flash('danger', 'You cannot approve your own overtime.');
            } elseif (overtime_locked($request['work_date'])) {
                hr_flash('danger', 'Payroll for this date is already approved, so this request can no longer change.');
            } elseif ($action === 'reject' && $note === '') {
                hr_flash('danger', 'Add a short note so the employee knows why it was rejected.');
            } else {
                $status = $action === 'approve' ? 'Approved' : 'Rejected';
                hr_exec(
                    "UPDATE overtime_requests SET status = ?, reviewed_by = ?, reviewed_at = NOW(), review_note = ? WHERE request_id = ? AND status = 'Pending'",
                    [$status, $me['user_id'], $note ?: null, $request['request_id']]
                );
                hr_audit('hr3.overtime.' . $action, ['request_id' => $request['request_id'], 'employee_id' => $request['employee_id'],
                    'work_date' => $request['work_date'], 'hours' => (float) $request['hours']], $request['user_id']);
                if ($request['user_id']) {
                    hr_notify(
                        'employee',
                        $request['user_id'],
                        null,
                        'overtime_requests',
                        $request['request_id'],
                        'Overtime ' . strtolower($status),
                        'Your ' . overtime_hours((float) $request['hours']) . ' overtime on ' . hr_date($request['work_date']) . ' was ' . strtolower($status) . ($note ? ": $note" : '.')
                    );
                }
                hr_flash('success', $request['name'] . "'s overtime " . strtolower($status) . '.');
            }
        }
    }
    hr_redirect(hr_self());
}

$mine = hr_all('SELECT * FROM overtime_requests WHERE employee_id = ? ORDER BY work_date DESC, start_at DESC', [$me['employee_id'] ?? '']);
$myMonth = (float) hr_val(
    "SELECT COALESCE(SUM(hours), 0) FROM overtime_requests WHERE employee_id = ? AND status = 'Approved' AND work_date BETWEEN ? AND ?",
    [$me['employee_id'] ?? '', date('Y-m-01'), date('Y-m-t')]
);

$queue = [];
$decided = [];
if (hr_can('overtime.approve')) {
    [$where, $params] = hr_scope_filter('overtime.approve');
    $queue = hr_all(
        "SELECT o.*, CONCAT(e.first_name, ' ', e.last_name) AS name, e.user_id, d.name AS department_name
                       FROM overtime_requests o JOIN employees e ON e.employee_id = o.employee_id LEFT JOIN departments d ON d.department_id = e.department_id
                      WHERE o.status = 'Pending' AND o.employee_id <> ? AND $where ORDER BY o.work_date, o.start_at",
        [$me['employee_id'] ?? '', ...$params]
    );
    // What the approver needs to decide: the scheduled shift and the actual clock-in/out that day.
    foreach ($queue as &$row) {
        $row['context'] = hr3_day_context($row['employee_id'], $row['user_id'], $row['work_date']);
        $row['clocked_ot'] = hr3_clocked_overtime($row['user_id'], $row['work_date']); // compare with the hours asked for
    }
    unset($row);
    $decided = hr_all("SELECT o.*, CONCAT(e.first_name, ' ', e.last_name) AS name
                         FROM overtime_requests o JOIN employees e ON e.employee_id = o.employee_id
                        WHERE o.status IN ('Approved', 'Rejected') AND o.employee_id <> ? AND o.reviewed_at >= NOW() - INTERVAL 30 DAY AND $where
                        ORDER BY o.reviewed_at DESC LIMIT 30", [$me['employee_id'] ?? '', ...$params]);
}
$multiplier = hr_setting('overtime_multiplier', 1.25);
$approvalNeeded = hr_setting('overtime_requires_approval', 0) >= 1;
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Overtime'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Overtime', 'overtime'); ?>

<div class="hr-split hr-split-form">
  <div>
    <?php if (hr_can('overtime.approve')): ?>
    <section class="hr-card">
      <div class="hr-card-title">Waiting for your approval <small><?= count($queue) ?> request(s)</small></div>
      <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Employee</th><th>Overtime asked</th><th>Clocked overtime</th><th>Scheduled · clocked</th><th>Reason</th><th>Decision</th></tr></thead><tbody>
      <?php foreach ($queue as $r): ?>
        <tr>
          <td data-label="Employee"><strong><?= hr_e($r['name']) ?></strong><br><small class="hr-muted"><?= hr_e($r['department_name'] ?? '') ?></small></td>
          <td data-label="Overtime"><?= hr_date($r['work_date']) ?> · <strong><?= overtime_hours((float) $r['hours']) ?></strong><br><small class="hr-muted"><?= hr_e(overtime_span($r)) ?></small>
            <?= $r['filed_late'] ? '<br>' . hr_badge('Filed late') : '' ?></td>
          <td data-label="Clocked overtime"><?php if ($r['clocked_ot'] === null): ?><small class="hr-muted"><?= $r['work_date'] > date('Y-m-d') ? 'Not worked yet' : 'No timesheet yet' ?></small>
            <?php else: ?><strong><?= overtime_hours($r['clocked_ot']) ?></strong>
              <?php if ($r['clocked_ot'] + 0.01 < (float) $r['hours']): ?><br><?= hr_badge('Conflict') ?> <small>Asks more than the clock shows</small><?php endif; ?>
            <?php endif; ?></td>
          <td data-label="Scheduled · clocked"><small><?= $r['context'] ?></small></td>
          <td data-label="Reason"><?= hr_e($r['reason']) ?></td>
          <td data-label="Decision">
            <form method="post" class="hr-inline-form" style="flex-wrap:wrap"><?= hr_csrf_field() ?><input type="hidden" name="request_id" value="<?= hr_e($r['request_id']) ?>">
              <input class="hr-input" name="review_note" maxlength="500" placeholder="Note (needed to reject)" aria-label="Note for <?= hr_e($r['name']) ?>">
              <button class="ui-action ui-action-approve" name="action" value="approve">Approve</button>
              <button class="ui-action ui-action-reject" name="action" value="reject">Reject</button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$queue) {
          echo hr_empty(6, 'Nothing waiting for you.');
      } ?>
      </tbody></table></div>
    </section>
    <?php endif; ?>

    <?php if (hr_can('overtime.request')): ?>
    <section class="hr-card">
      <div class="hr-card-title">My overtime <small>Approved this month: <?= overtime_hours($myMonth) ?></small></div>
      <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Date</th><th>Time</th><th>Hours</th><th>Reason</th><th>Status</th><th></th></tr></thead><tbody>
      <?php foreach ($mine as $r): ?>
        <tr>
          <td data-label="Date"><?= hr_date($r['work_date']) ?></td>
          <td data-label="Time"><?= hr_e(overtime_span($r)) ?></td>
          <td data-label="Hours"><?= overtime_hours((float) $r['hours']) ?></td>
          <td data-label="Reason"><?= hr_e($r['reason']) ?><?= $r['review_note'] ? '<br><small class="hr-muted">Approver: ' . hr_e($r['review_note']) . '</small>' : '' ?></td>
          <td data-label="Status"><?= hr_badge($r['status']) ?></td>
          <td data-label=""><?php if ($r['status'] === 'Pending'): ?>
            <form method="post" class="hr-inline-form"><?= hr_csrf_field() ?><input type="hidden" name="request_id" value="<?= hr_e($r['request_id']) ?>">
              <button class="ui-action ui-action-delete" name="action" value="cancel" data-ui-confirm="Cancel this overtime request?" data-ui-confirm-accept="Cancel request">Cancel</button></form>
          <?php endif; ?></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$mine) {
          echo hr_empty(6, 'No overtime filed yet.');
      } ?>
      </tbody></table></div>
    </section>
    <?php endif; ?>

    <?php if ($decided): ?>
    <section class="hr-card">
      <div class="hr-card-title">Decided in the last 30 days</div>
      <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Employee</th><th>Date</th><th>Hours</th><th>Status</th><th>Note</th></tr></thead><tbody>
      <?php foreach ($decided as $r): ?>
        <tr><td data-label="Employee"><?= hr_e($r['name']) ?></td><td data-label="Date"><?= hr_date($r['work_date']) ?></td><td data-label="Hours"><?= overtime_hours((float) $r['hours']) ?></td>
          <td data-label="Status"><?= hr_badge($r['status']) ?></td><td data-label="Note"><?= hr_e($r['review_note'] ?: '—') ?></td></tr>
      <?php endforeach; ?>
      </tbody></table></div>
    </section>
    <?php endif; ?>
  </div>

  <?php if (hr_can('overtime.request') && !empty($me['employee_id'])): ?>
  <aside class="hr-card">
    <div class="hr-card-title">File overtime</div>
    <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="request">
      <label class="hr-field"><span>Date</span><input type="date" name="work_date" required value="<?= hr_e(hr_date_in('work_date') ?? date('Y-m-d')) ?>"
        min="<?= date('Y-m-d', strtotime('-' . OT_MAX_DAYS_BACK . ' days')) ?>" max="<?= date('Y-m-d', strtotime('+' . OT_MAX_DAYS_AHEAD . ' days')) ?>"></label>
      <label class="hr-field"><span>From</span><input type="time" name="start_time" required></label>
      <label class="hr-field"><span>To</span><input type="time" name="end_time" required><small class="hr-muted">An end time earlier than the start means the next day.</small></label>
      <label class="hr-field"><span>Reason</span><textarea name="reason" rows="2" maxlength="500" required placeholder="For example: banquet for 200 guests ran late"></textarea></label>
      <p class="hr-muted" style="margin:0">File before you work overtime. In an emergency, file within <?= OT_MAX_DAYS_BACK ?> days; it is marked <em>filed late</em>.
        <?= $approvalNeeded ? 'Payroll pays only approved overtime, ' : 'Overtime is paid ' ?>at <?= (int) round($multiplier * 100) ?>% of your hourly rate.</p>
      <button class="ui-button ui-button-primary" type="submit">Send for approval</button>
    </form>
  </aside>
  <?php endif; ?>
</div>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
