<?php
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/hr.php';
hr_require('learning.course.enroll');

$me = hr_me();

if (hr_is_post()) {
    hr_csrf_check();
    $rating = (int) hr_in('rating');
    $updated = $rating >= 1 && $rating <= 5 ? hr_exec(
        "UPDATE training_participants SET rating = ?, feedback = ? WHERE session_id = ? AND employee_id = ? AND attendance = 'Present'",
        [$rating, mb_substr(hr_in('feedback'), 0, 1000) ?: null, hr_in('session_id'), $me['employee_id']]
    ) : 0;
    hr_flash($updated ? 'success' : 'warning', $updated ? 'Thanks for your feedback.' : 'You can rate a session after you are marked present.');
    hr_redirect(hr_self());
}

// Printable certificate: the owner or a course manager.
if (hr_get('cert') !== '') {
    $cert = hr_one("SELECT x.*, c.title, CONCAT(e.first_name, ' ', e.last_name) AS name, e.department_id
                      FROM course_enrollments x JOIN courses c ON c.course_id = x.course_id JOIN employees e ON e.employee_id = x.employee_id
                     WHERE x.enrollment_id = ? AND x.status = 'Completed'", [hr_get('cert')]);
    if (!$cert || ($cert['employee_id'] !== $me['employee_id'] && !hr_can('learning.course.manage'))) {
        hr_forbidden('Certificate not found.');
    }
}

$enrollments = hr_all(
    "SELECT x.*, c.title, c.is_mandatory, c.passing_score FROM course_enrollments x JOIN courses c ON c.course_id = x.course_id
      WHERE x.employee_id = ? ORDER BY x.status = 'Completed', c.is_mandatory DESC, x.enrolled_at DESC",
    [$me['employee_id'] ?? '']
);
$sessions = hr_all(
    "SELECT s.*, p.attendance, p.rating FROM training_participants p JOIN training_sessions s ON s.session_id = p.session_id
      WHERE p.employee_id = ? AND s.status <> 'Cancelled' ORDER BY s.starts_at DESC",
    [$me['employee_id'] ?? '']
);
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head(isset($cert) ? 'Certificate' : 'My learning'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Learning (LMS)', 'learning'); ?>

<?php if (isset($cert)): ?>
  <p class="hr-no-print"><a class="hr-link" href="<?= hr_e(hr_self()) ?>">← My learning</a> · <button class="ui-action" type="button" onclick="window.print()">Print</button></p>
  <div class="hr-doc hr-cert">
    <img src="<?= hr_e(app_url('/picture/logo2.png')) ?>" alt="" width="64" height="64">
    <p style="letter-spacing:.2em;text-transform:uppercase;color:#315b99">Certificate of completion</p>
    <h1><?= hr_e($cert['name']) ?></h1>
    <p>has successfully completed</p>
    <h2 style="margin:6px 0 18px"><?= hr_e($cert['title']) ?></h2>
    <p>with a score of <?= hr_e($cert['score']) ?>% on <?= hr_date($cert['completed_at'], 'F j, Y') ?></p>
    <p style="margin-top:28px;color:#555">ATIERA Hotel &amp; Restaurant · Certificate no. <?= hr_e($cert['certificate_no']) ?></p>
  </div>
<?php else: ?>
  <div class="hr-split">
    <section class="hr-card">
      <div class="hr-card-title">My courses</div>
      <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Course</th><th>Status</th><th>Score</th><th>Certificate</th></tr></thead><tbody>
      <?php foreach ($enrollments as $x): ?>
        <tr>
          <td data-label="Course"><a class="hr-link" href="<?= hr_e(app_url('/learning/course.php?id=' . rawurlencode($x['course_id']))) ?>"><?= hr_e($x['title']) ?></a> <?= $x['is_mandatory'] ? hr_badge('Required') : '' ?></td>
          <td data-label="Status"><?= hr_badge($x['status']) ?></td>
          <td data-label="Score"><?= $x['score'] !== null ? hr_e($x['score']) . '%' : '—' ?></td>
          <td data-label="Certificate"><?= $x['certificate_no'] ? '<a class="hr-link" href="' . hr_e(hr_self(['cert' => $x['enrollment_id']])) . '">' . hr_e($x['certificate_no']) . '</a>' : '—' ?></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$enrollments) {
          echo hr_empty(4, 'You are not enrolled in any course. Browse Courses to start.');
      } ?>
      </tbody></table></div>
    </section>
    <aside class="hr-card">
      <div class="hr-card-title">My training sessions</div>
      <?php foreach ($sessions as $s): ?>
        <div class="hr-tile"><strong><?= hr_e($s['title']) ?></strong><span><?= hr_datetime($s['starts_at']) ?> · <?= hr_e($s['location']) ?></span><span><?= hr_badge($s['attendance']) ?> <?= hr_badge($s['status']) ?></span>
          <?php if ($s['attendance'] === 'Present' && !$s['rating']): ?>
            <form method="post" class="hr-inline-form" style="margin-top:8px"><?= hr_csrf_field() ?><input type="hidden" name="session_id" value="<?= hr_e($s['session_id']) ?>">
              <select class="hr-input" name="rating" required><?= hr_options_map([5 => '5 ★', 4 => '4', 3 => '3', 2 => '2', 1 => '1'], null, true, 'Rate') ?></select>
              <input class="hr-input" name="feedback" placeholder="Feedback" maxlength="1000"><button class="ui-action">Send</button></form>
          <?php elseif ($s['rating']): ?><span>You rated <?= (int) $s['rating'] ?>/5</span><?php endif; ?></div>
      <?php endforeach; ?>
      <?php if (!$sessions): ?><p class="hr-muted">No training sessions.</p><?php endif; ?>
    </aside>
  </div>
<?php endif; ?>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
