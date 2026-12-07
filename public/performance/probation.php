<?php
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/hr1.php';
hr_require_any('probation.review.submit', 'probation.review.approve');

$me = hr_me();
$review = hr_get('review') !== '' || hr_is_post()
    ? hr_one('SELECT r.*, e.department_id, e.user_id FROM probation_reviews r JOIN employees e ON e.employee_id = r.employee_id WHERE r.review_id = ?', [hr_in('review')])
    : null;
$employee = $review ? hr_employee($review['employee_id']) : null;
if ($review && !hr_can('probation.review.submit', hr_target($review)) && !hr_can('probation.review.approve', hr_target($review))) {
    hr_forbidden();
}

if (hr_is_post() && $review) {
    hr_csrf_check();
    $action = hr_in('action');
    $self = hr_self(['review' => $review['review_id']]);
    if ($action === 'submit') {
        hr_require('probation.review.submit', hr_target($review));
        $rating = (int) hr_in('rating');
        if (!in_array($review['status'], ['Due', 'Returned'], true)) {
            hr_flash('warning', 'This review was already submitted.');
        } elseif ($rating < 1 || $rating > 5 || !in_array(hr_in('recommendation'), ['Regularize', 'Do not regularize'], true) || hr_in('comments') === '') {
            hr_flash('danger', 'Give a rating, a recommendation and comments.');
        } else {
            $summary = hr1_attendance_summary($employee, $employee['hire_date'] ?: date('Y-m-d'));
            hr_exec(
                "UPDATE probation_reviews SET attendance_summary = ?, rating = ?, recommendation = ?, comments = ?, reviewed_by = ?, submitted_at = NOW(), status = 'Submitted' WHERE review_id = ?",
                [json_encode($summary), $rating, hr_in('recommendation'), hr_in('comments'), $me['user_id'], $review['review_id']]
            );
            hr_notify_permission('probation.review.approve', $review['department_id'], 'probation_reviews', $review['review_id'], 'Probation review submitted', $employee['full_name'] . ' month-' . $review['review_month'] . ' review needs approval.');
            hr_flash('success', 'Review submitted for HR approval.');
        }
    }
    if (in_array($action, ['approve', 'return'], true)) {
        hr_require('probation.review.approve', hr_target($review));
        if ($review['status'] !== 'Submitted') {
            hr_flash('warning', 'This review is not waiting for approval.');
        } elseif ($review['reviewed_by'] === $me['user_id']) {
            hr_flash('danger', 'You wrote this review, so another approver must approve it.');
        } elseif ($action === 'return') {
            hr_exec("UPDATE probation_reviews SET status = 'Returned' WHERE review_id = ?", [$review['review_id']]);
            hr_flash('info', 'Review returned to the manager.');
        } else {
            $isFinal = (int) $review['review_month'] >= 5;
            hr_tx(function () use ($review, $employee, $me, $isFinal) {
                hr_exec("UPDATE probation_reviews SET status = 'Approved', approved_by = ?, approved_at = NOW() WHERE review_id = ?", [$me['user_id'], $review['review_id']]);
                if ($isFinal && $review['recommendation'] === 'Regularize') {
                    $regular = hr_regular_contract_type_id();
                    if ($regular) {
                        hr_exec('UPDATE employees SET contract_type_id = ? WHERE employee_id = ?', [$regular, $employee['employee_id']]);
                    }
                    hr_exec(
                        "INSERT INTO employee_job_history (history_id, employee_id, change_type, from_department_id, to_department_id, from_position_id, to_position_id, effective_date, remarks, changed_by)
                             VALUES (?, ?, 'Regularization', ?, ?, ?, ?, CURDATE(), 'Passed probation', ?)",
                        [hr_uuid(), $employee['employee_id'], $employee['department_id'], $employee['department_id'], $employee['position_id'], $employee['position_id'], $me['user_id']]
                    );
                }
            });
            if ($isFinal && $review['recommendation'] === 'Regularize') {
                if ($employee['user_id']) {
                    hr_notify('employee', $employee['user_id'], null, 'probation_reviews', $review['review_id'], 'You are now a regular employee', 'Congratulations on passing your probation!');
                }
                hr_flash('success', $employee['full_name'] . ' is now a Regular employee.');
            } elseif ($isFinal) {
                hr_flash(
                    'warning',
                    'Approved: do not regularize. Start the separation (End of Contract) before the probation ends.',
                    app_url('/separation/requests.php?employee=' . rawurlencode($employee['employee_id']) . '&type=' . rawurlencode((string) hr_val("SELECT name FROM hr_separation_types WHERE system_key = 'end_of_contract' AND is_active = 1")))
                );
            } else {
                hr_flash('success', 'Month-' . $review['review_month'] . ' review approved.');
            }
        }
    }
    hr_redirect($self);
}

$tab = in_array(hr_get('tab'), ['due', 'submitted', 'all'], true) ? hr_get('tab') : (hr_can('probation.review.approve') ? 'submitted' : 'due');
$filters = ['due' => "r.status IN ('Due','Returned') AND r.due_date <= DATE_ADD(CURDATE(), INTERVAL 30 DAY)", 'submitted' => "r.status = 'Submitted'", 'all' => '1 = 1'];
[$scopeSql, $scopeParams] = hr_scope('probation.review.approve') === 'all' ? ['1 = 1', []] : hr_scope_filter('probation.review.submit');
$reviews = hr_all(
    "SELECT r.*, CONCAT(e.first_name, ' ', e.last_name) AS name, e.hire_date, d.name AS department_name, p.title AS position_title
       FROM probation_reviews r JOIN employees e ON e.employee_id = r.employee_id
       LEFT JOIN departments d ON d.department_id = e.department_id LEFT JOIN positions p ON p.position_id = e.position_id
      WHERE {$filters[$tab]} AND $scopeSql AND e.status IN (1, 2)
      ORDER BY r.due_date",
    $scopeParams
);
$summary = $review ? (json_decode((string) $review['attendance_summary'], true) ?: hr1_attendance_summary($employee, $employee['hire_date'] ?: date('Y-m-d'))) : null;
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Probation reviews'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Probation Reviews', 'performance'); ?>

<div class="hr-split">
<section class="hr-card">
<?php if ($review): ?>
  <div class="hr-card-title"><span><?= hr_e($employee['full_name']) ?> · month <?= (int) $review['review_month'] ?> review <?= hr_badge($review['status']) ?></span><a class="hr-link" style="font-size:13px" href="<?= hr_e(hr_self(['tab' => $tab])) ?>">← List</a></div>
  <dl class="hr-kv">
    <dt>Position</dt><dd><?= hr_e($employee['position_title']) ?> · <?= hr_e($employee['department_name']) ?></dd>
    <dt>Hired</dt><dd><?= hr_date($employee['hire_date']) ?> · <?= hr_e($employee['contract_name']) ?></dd>
    <dt>Review due</dt><dd><?= hr_date($review['due_date']) ?></dd>
  </dl>
  <h3 class="hr-section-title">HR3 attendance since hire <?= $review['attendance_summary'] ? '(saved when submitted)' : '(live)' ?></h3>
  <div class="hr-grid hr-grid-4">
    <?php foreach (['scheduled_days' => 'Scheduled days', 'days_present' => 'Days present', 'late_minutes' => 'Late minutes', 'undertime_hours' => 'Undertime hours', 'anomalies' => 'Attendance exceptions', 'absences' => 'Absences', 'leave_days' => 'Approved leave days'] as $key => $label): ?>
      <div class="hr-stat"><div class="hr-stat-label"><?= $label ?></div><div class="hr-stat-value"><?= hr_e($summary[$key] ?? 0) ?></div></div>
    <?php endforeach; ?>
  </div>
  <?php if ($review['submitted_at']): ?>
    <h3 class="hr-section-title">Manager evaluation</h3>
    <dl class="hr-kv"><dt>Rating</dt><dd><?= (int) $review['rating'] ?>/5</dd><dt>Recommendation</dt><dd><?= hr_badge($review['recommendation']) ?></dd><dt>Comments</dt><dd><?= hr_e($review['comments']) ?></dd><dt>Submitted</dt><dd><?= hr_datetime($review['submitted_at']) ?></dd></dl>
  <?php endif; ?>

  <?php if (in_array($review['status'], ['Due', 'Returned'], true) && hr_can('probation.review.submit', hr_target($review))): ?>
    <h3 class="hr-section-title">Your evaluation</h3>
    <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="review" value="<?= hr_e($review['review_id']) ?>"><input type="hidden" name="action" value="submit">
      <div class="hr-form-row">
        <label class="hr-field"><span>Overall rating</span><select name="rating" required><?= hr_options_map([5 => '5 · Outstanding', 4 => '4 · Exceeds', 3 => '3 · Meets', 2 => '2 · Needs improvement', 1 => '1 · Unsatisfactory'], null, true) ?></select></label>
        <label class="hr-field"><span>Recommendation</span><select name="recommendation" required><?= hr_options(['Regularize', 'Do not regularize'], null, true) ?></select></label>
      </div>
      <label class="hr-field"><span>Comments (strengths, areas to improve)</span><textarea name="comments" rows="4" required maxlength="3000"></textarea></label>
      <button class="ui-button ui-button-primary" type="submit">Submit for approval</button>
    </form>
  <?php endif; ?>
  <?php if ($review['status'] === 'Submitted' && hr_can('probation.review.approve', hr_target($review)) && $review['reviewed_by'] !== $me['user_id']): ?>
    <form method="post" class="hr-actions" style="margin-top:14px"><?= hr_csrf_field() ?><input type="hidden" name="review" value="<?= hr_e($review['review_id']) ?>">
      <button class="ui-button ui-button-primary" name="action" value="approve"><?= (int) $review['review_month'] >= 5 && $review['recommendation'] === 'Regularize' ? 'Approve and regularize' : 'Approve' ?></button>
      <button class="ui-button ui-button-secondary" name="action" value="return">Return to manager</button></form>
  <?php endif; ?>
<?php else: ?>
  <div class="hr-card-title">Probation reviews <small>Step 11: month 3 and month 5 evaluations; the final approval regularizes the employee</small></div>
  <div class="hr-pills" style="margin-bottom:12px">
    <?php foreach (['due' => 'Due within 30 days', 'submitted' => 'Waiting for approval', 'all' => 'All'] as $key => $label): ?>
      <a class="hr-pill<?= $tab === $key ? ' is-active' : '' ?>" href="<?= hr_e(hr_self(['tab' => $key])) ?>"><?= $label ?></a>
    <?php endforeach; ?>
  </div>
  <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Employee</th><th>Review</th><th>Due</th><th>Status</th><th></th></tr></thead><tbody>
  <?php foreach ($reviews as $r): ?>
    <tr>
      <td data-label="Employee"><?= hr_e($r['name']) ?><br><small class="hr-muted"><?= hr_e($r['position_title']) ?> · <?= hr_e($r['department_name']) ?> · hired <?= hr_date($r['hire_date']) ?></small></td>
      <td data-label="Review">Month <?= (int) $r['review_month'] ?></td>
      <td data-label="Due"><?= hr_date($r['due_date']) ?> <?= $r['status'] === 'Due' && $r['due_date'] < date('Y-m-d') ? hr_badge('Overdue') : '' ?></td>
      <td data-label="Status"><?= hr_badge($r['status']) ?></td>
      <td data-label=""><a class="ui-action" href="<?= hr_e(hr_self(['review' => $r['review_id'], 'tab' => $tab])) ?>">Open</a></td>
    </tr>
  <?php endforeach; ?>
  <?php if (!$reviews) {
      echo hr_empty(5, 'No reviews in this list.');
  } ?>
  </tbody></table></div>
<?php endif; ?>
</section>
<aside class="hr-card">
  <div class="hr-card-title">How probation works</div>
  <ol class="hr-timeline">
    <li>Hire creates month-3 and month-5 reviews automatically.</li>
    <li>The manager rates the employee. HR3 attendance is attached.</li>
    <li>HR approves (a different person from the reviewer).</li>
    <li>Final review + Regularize → contract becomes Regular. Probation may not exceed 6 months.</li>
  </ol>
</aside>
</div>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
