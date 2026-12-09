<?php
/**
 * hr1/performance/probation.php, drawn by app/Http/Controllers/Hr1/Performance/ProbationController.php.
 *
 * Values from the controller: $employee, $me, $review, $reviews, $summary, $tab.
 */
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
