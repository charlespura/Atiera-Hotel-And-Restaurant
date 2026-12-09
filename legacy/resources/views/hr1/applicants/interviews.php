<?php
/**
 * hr1/applicants/interviews.php, drawn by app/Http/Controllers/Hr1/Applicants/InterviewsController.php.
 *
 * Values from the controller: $all, $mine.
 */
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Interviews'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Applicants', 'applicants'); ?>

<section class="hr-card">
  <div class="hr-card-title">My interview panels <small>Score each applicant you interviewed</small></div>
  <?php if (!$mine): ?><p class="hr-muted">You are not on any interview panel.</p><?php endif; ?>
  <div class="hr-grid hr-grid-2">
  <?php foreach ($mine as $row): ?>
    <div class="hr-card">
      <div class="hr-card-title"><a class="hr-link" href="<?= hr_e(app_url('/hr1/applicants/application.php?id=' . rawurlencode($row['application_id']))) ?>"><?= hr_e($row['applicant']) ?></a> <?= hr_badge($row['status']) ?></div>
      <p class="hr-muted" style="margin:0 0 10px"><?= hr_e($row['title']) ?> · <?= hr_e($row['round']) ?> · <?= hr_datetime($row['scheduled_at']) ?> · <?= hr_e($row['mode']) ?><?= $row['location_or_link'] ? ' · ' . hr_e($row['location_or_link']) : '' ?></p>
      <?php if ($row['submitted_at']): ?>
        <p><strong><?= (int) $row['score'] ?>/5</strong> <?= hr_badge($row['recommendation']) ?> <small class="hr-muted">submitted <?= hr_datetime($row['submitted_at']) ?></small></p>
        <?php if ($row['comments']): ?><p class="hr-muted"><?= hr_e($row['comments']) ?></p><?php endif; ?>
      <?php elseif ($row['status'] !== 'Cancelled'): ?>
        <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="interview_id" value="<?= hr_e($row['interview_id']) ?>">
          <div class="hr-form-row">
            <label class="hr-field"><span>Score (1–5)</span><select name="score" required><?= hr_options_map([5 => '5 · Excellent', 4 => '4 · Good', 3 => '3 · Acceptable', 2 => '2 · Weak', 1 => '1 · Poor'], null, true) ?></select></label>
            <label class="hr-field"><span>Recommendation</span><select name="recommendation" required><?= hr_options(['Hire', 'Hold', 'Reject'], null, true) ?></select></label>
          </div>
          <label class="hr-field"><span>Comments</span><textarea name="comments" rows="3" maxlength="2000"></textarea></label>
          <button class="ui-button ui-button-primary" type="submit">Submit scorecard</button>
        </form>
      <?php endif; ?>
    </div>
  <?php endforeach; ?>
  </div>
</section>

<?php if (hr_can('recruitment.interview.schedule')): ?>
<section class="hr-card">
  <div class="hr-card-title">Interview schedule <small>Last 30 days and upcoming</small></div>
  <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>When</th><th>Applicant</th><th>Job</th><th>Round</th><th>Scores</th><th>Status</th></tr></thead><tbody>
  <?php foreach ($all as $row): ?>
    <tr>
      <td data-label="When"><?= hr_datetime($row['scheduled_at']) ?></td>
      <td data-label="Applicant"><a class="hr-link" href="<?= hr_e(app_url('/hr1/applicants/application.php?id=' . rawurlencode($row['application_id']))) ?>"><?= hr_e($row['applicant']) ?></a></td>
      <td data-label="Job"><?= hr_e($row['title']) ?><br><small class="hr-muted"><?= hr_e($row['department_name']) ?></small></td>
      <td data-label="Round"><?= hr_e($row['round']) ?> · <?= hr_e($row['mode']) ?></td>
      <td data-label="Scores"><?= (int) $row['scored'] ?>/<?= (int) $row['panel_size'] ?><?= $row['avg_score'] ? ' · avg ' . hr_e($row['avg_score']) : '' ?></td>
      <td data-label="Status"><?= hr_badge($row['status']) ?></td>
    </tr>
  <?php endforeach; ?>
  <?php if (!$all) {
      echo hr_empty(6, 'No interviews in this period.');
  } ?>
  </tbody></table></div>
</section>
<?php endif; ?>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
