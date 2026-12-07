<?php
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/hr1.php';
hr_require_any('recruitment.interview.schedule', 'recruitment.interview.feedback');

$me = hr_me();

if (hr_is_post()) {
    hr_csrf_check();
    hr_require('recruitment.interview.feedback');
    $interviewId = hr_in('interview_id');
    $seat = hr_one(
        "SELECT ip.*, i.status FROM interview_panel ip JOIN interviews i ON i.interview_id = ip.interview_id WHERE ip.interview_id = ? AND ip.employee_id = ?",
        [$interviewId, $me['employee_id']]
    );
    $score = (int) hr_in('score');
    if (!$seat) {
        hr_flash('danger', 'You are not on this interview panel.');
    } elseif ($seat['status'] === 'Cancelled') {
        hr_flash('warning', 'This interview was cancelled.');
    } elseif ($score < 1 || $score > 5 || !in_array(hr_in('recommendation'), ['Hire', 'Hold', 'Reject'], true)) {
        hr_flash('danger', 'Give a score from 1 to 5 and a recommendation.');
    } else {
        hr_exec(
            'UPDATE interview_panel SET score = ?, recommendation = ?, comments = ?, submitted_at = NOW() WHERE interview_id = ? AND employee_id = ?',
            [$score, hr_in('recommendation'), hr_in('comments') ?: null, $interviewId, $me['employee_id']]
        );
        $pending = (int) hr_val('SELECT COUNT(*) FROM interview_panel WHERE interview_id = ? AND submitted_at IS NULL', [$interviewId]);
        if ($pending === 0) {
            hr_exec("UPDATE interviews SET status = 'Done' WHERE interview_id = ? AND status = 'Scheduled'", [$interviewId]);
        }
        hr_flash('success', 'Scorecard submitted.');
    }
    hr_redirect(hr_self());
}

$mine = hr_all(
    "SELECT i.*, ip.score, ip.recommendation, ip.comments, ip.submitted_at, a.application_id, a.reference_no,
            CONCAT(ap.first_name, ' ', ap.last_name) AS applicant, jp.title
       FROM interview_panel ip
       JOIN interviews i ON i.interview_id = ip.interview_id
       JOIN applications a ON a.application_id = i.application_id
       JOIN applicants ap ON ap.applicant_id = a.applicant_id
       JOIN job_postings jp ON jp.posting_id = a.posting_id
      WHERE ip.employee_id = ? ORDER BY ip.submitted_at IS NOT NULL, i.scheduled_at",
    [$me['employee_id'] ?? '']
);

$all = [];
if (hr_can('recruitment.interview.schedule')) {
    [$scopeSql, $scopeParams] = hr1_application_scope();
    $all = hr_all(
        "SELECT i.*, a.application_id, CONCAT(ap.first_name, ' ', ap.last_name) AS applicant, jp.title, d.name AS department_name,
                (SELECT COUNT(*) FROM interview_panel ip WHERE ip.interview_id = i.interview_id) AS panel_size,
                (SELECT COUNT(*) FROM interview_panel ip WHERE ip.interview_id = i.interview_id AND ip.submitted_at IS NOT NULL) AS scored,
                (SELECT ROUND(AVG(ip.score), 1) FROM interview_panel ip WHERE ip.interview_id = i.interview_id) AS avg_score
           FROM interviews i
           JOIN applications a ON a.application_id = i.application_id
           JOIN applicants ap ON ap.applicant_id = a.applicant_id
           JOIN job_postings jp ON jp.posting_id = a.posting_id
           JOIN job_requisitions jr ON jr.requisition_id = jp.requisition_id
           LEFT JOIN departments d ON d.department_id = jr.department_id
          WHERE $scopeSql AND i.scheduled_at >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
          ORDER BY i.scheduled_at",
        $scopeParams
    );
}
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
      <div class="hr-card-title"><a class="hr-link" href="<?= hr_e(app_url('/applicants/application.php?id=' . rawurlencode($row['application_id']))) ?>"><?= hr_e($row['applicant']) ?></a> <?= hr_badge($row['status']) ?></div>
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
      <td data-label="Applicant"><a class="hr-link" href="<?= hr_e(app_url('/applicants/application.php?id=' . rawurlencode($row['application_id']))) ?>"><?= hr_e($row['applicant']) ?></a></td>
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
