<?php
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/hr.php';
hr_require_any('learning.course.enroll', 'learning.course.manage');

$me = hr_me();
$canManage = hr_can('learning.course.manage');
$course = hr_one('SELECT * FROM courses WHERE course_id = ?', [hr_in('id')]);
if (!$course || ($course['status'] !== 'Published' && !$canManage)) {
    hr_forbidden('This course is not available.');
}
$courseId = $course['course_id'];
$self = hr_self(['id' => $courseId]);
$enrollment = hr_one('SELECT * FROM course_enrollments WHERE course_id = ? AND employee_id = ?', [$courseId, $me['employee_id'] ?? '']);
$questions = hr_all('SELECT * FROM course_questions WHERE course_id = ? ORDER BY sort_order, question', [$courseId]);

if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');

    if ($action === 'submit_quiz' && $enrollment && $enrollment['status'] !== 'Completed') {
        $correct = 0;
        foreach ($questions as $q) {
            if (isset($_POST['answer'][$q['question_id']]) && (int) $_POST['answer'][$q['question_id']] === (int) $q['correct_index']) {
                $correct++;
            }
        }
        $score = $questions ? round($correct / count($questions) * 100, 2) : 100.0;
        $passed = $score >= (int) $course['passing_score'];
        $certificate = null;
        if ($passed) {
            $year = date('Y');
            $n = (int) hr_val('SELECT COUNT(*) FROM course_enrollments WHERE certificate_no LIKE ?', ["CERT-$year-%"]);
            do {
                $certificate = sprintf('CERT-%s-%05d', $year, ++$n);
            } while (hr_val('SELECT 1 FROM course_enrollments WHERE certificate_no = ?', [$certificate]));
        }
        hr_exec(
            'UPDATE course_enrollments SET status = ?, score = ?, attempts = attempts + 1, completed_at = ?, certificate_no = ? WHERE enrollment_id = ?',
            [$passed ? 'Completed' : 'Failed', $score, $passed ? date('Y-m-d H:i:s') : null, $certificate, $enrollment['enrollment_id']]
        );
        if ($passed) {
            // Integration: finishing every required course completes the HR2 onboarding task.
            $remaining = (int) hr_val("SELECT COUNT(*) FROM courses c LEFT JOIN course_enrollments x ON x.course_id = c.course_id AND x.employee_id = ?
                                        WHERE c.is_mandatory = 1 AND c.status = 'Published' AND (x.status IS NULL OR x.status <> 'Completed')", [$me['employee_id']]);
            if ($remaining === 0) {
                if (hr_exec(
                    "UPDATE onboarding_tasks SET completed_at = NOW(), completed_by = ? WHERE employee_id = ? AND action_url = '/learning/myLearning.php' AND completed_at IS NULL",
                    [$me['user_id'], $me['employee_id']]
                )) {
                    require_once APP_ROOT . '/app/Support/onboarding_notifications.php';
                    hr_notify_onboarding_finished((string) $me['employee_id']); // only when that was the last open task
                }
            }
            hr_flash('success', "Passed with $score%. Certificate $certificate is in My learning.");
        } else {
            hr_flash('warning', "You scored $score%. You need {$course['passing_score']}% to pass. Review the lessons and try again.");
        }
        hr_redirect($self);
    }

    if ($canManage) {
        if ($action === 'add_lesson' && hr_in('title') !== '' && hr_in('content') !== '') {
            hr_exec(
                'INSERT INTO course_lessons (lesson_id, course_id, title, content, sort_order) VALUES (?, ?, ?, ?, ?)',
                [hr_uuid(), $courseId, hr_in('title'), hr_in('content'), (int) hr_in('sort_order')]
            );
            hr_flash('success', 'Lesson added.');
        }
        if ($action === 'add_question') {
            $choices = array_values(array_filter(array_map('trim', preg_split('/\R/', hr_in('choices')))));
            $correctIndex = (int) hr_in('correct') - 1;
            if (hr_in('question') === '' || count($choices) < 2 || !isset($choices[$correctIndex])) {
                hr_flash('danger', 'Enter a question, at least two choices (one per line) and the number of the correct choice.');
            } else {
                hr_exec(
                    'INSERT INTO course_questions (question_id, course_id, question, choices, correct_index, sort_order) VALUES (?, ?, ?, ?, ?, ?)',
                    [hr_uuid(), $courseId, hr_in('question'), json_encode($choices, JSON_UNESCAPED_UNICODE), $correctIndex, count($questions) + 1]
                );
                hr_flash('success', 'Question added.');
            }
        }
        if ($action === 'delete_lesson') {
            hr_exec('DELETE FROM course_lessons WHERE lesson_id = ? AND course_id = ?', [hr_in('item_id'), $courseId]);
        }
        if ($action === 'delete_question') {
            hr_exec('DELETE FROM course_questions WHERE question_id = ? AND course_id = ?', [hr_in('item_id'), $courseId]);
        }
    }
    hr_redirect($self);
}

$lessons = hr_all('SELECT * FROM course_lessons WHERE course_id = ? ORDER BY sort_order, title', [$courseId]);
$canTakeQuiz = $enrollment && $enrollment['status'] !== 'Completed';
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head($course['title']); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Learning (LMS)', 'learning'); ?>

<p><a class="hr-link" href="<?= hr_e(app_url('/learning/courses.php')) ?>">← Courses</a></p>
<div class="hr-split">
  <div>
    <section class="hr-card">
      <div class="hr-card-title"><?= hr_e($course['title']) ?> <span><?= $enrollment ? hr_badge($enrollment['status']) : '' ?></span></div>
      <p class="hr-muted"><?= hr_e($course['description']) ?></p>
      <?php if (!$enrollment && $course['status'] === 'Published' && hr_can('learning.course.enroll')): ?>
        <form method="post" action="<?= hr_e(app_url('/learning/courses.php')) ?>"><?= hr_csrf_field() ?><input type="hidden" name="course_id" value="<?= hr_e($courseId) ?>"><button class="ui-button ui-button-primary" name="action" value="enroll">Enroll to start</button></form>
      <?php endif; ?>
      <?php if ($enrollment && $enrollment['status'] === 'Completed'): ?>
        <div class="hr-alert hr-alert-success">Completed on <?= hr_date($enrollment['completed_at']) ?> with <?= hr_e($enrollment['score']) ?>%. <a href="<?= hr_e(app_url('/learning/myLearning.php?cert=' . rawurlencode($enrollment['enrollment_id']))) ?>">View certificate</a></div>
      <?php endif; ?>
    </section>

    <?php foreach ($lessons as $i => $lesson): ?>
      <section class="hr-card">
        <div class="hr-card-title">Lesson <?= $i + 1 ?>: <?= hr_e($lesson['title']) ?>
          <?php if ($canManage): ?><form method="post" class="hr-inline-form"><?= hr_csrf_field() ?><input type="hidden" name="id" value="<?= hr_e($courseId) ?>"><input type="hidden" name="item_id" value="<?= hr_e($lesson['lesson_id']) ?>"><button class="ui-action ui-action-delete ui-action-icon" data-ui-action="delete" aria-label="Delete" title="Delete" name="action" value="delete_lesson">Delete</button></form><?php endif; ?></div>
        <div class="careers-prose"><?= hr_e($lesson['content']) ?></div>
      </section>
    <?php endforeach; ?>
    <?php if (!$lessons): ?><div class="hr-card hr-muted">No lessons yet.</div><?php endif; ?>

    <?php if ($questions && ($canTakeQuiz || $canManage)): ?>
      <section class="hr-card">
        <div class="hr-card-title">Quiz <small>Pass mark <?= (int) $course['passing_score'] ?>%<?= $enrollment && $enrollment['attempts'] ? ' · attempts so far: ' . (int) $enrollment['attempts'] : '' ?></small></div>
        <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="id" value="<?= hr_e($courseId) ?>"><input type="hidden" name="action" value="submit_quiz">
          <?php foreach ($questions as $n => $q): ?>
            <fieldset class="hr-field" style="border:0;padding:0;margin:0">
              <legend class="hr-label"><?= $n + 1 ?>. <?= hr_e($q['question']) ?>
                <?php if ($canManage): ?><small class="hr-muted"> (answer: <?= (int) $q['correct_index'] + 1 ?>)</small><?php endif; ?></legend>
              <?php foreach (json_decode($q['choices'], true) as $index => $choice): ?>
                <label class="hr-check"><input type="radio" name="answer[<?= hr_e($q['question_id']) ?>]" value="<?= $index ?>" <?= $canTakeQuiz ? 'required' : 'disabled' ?>> <?= hr_e($choice) ?></label>
              <?php endforeach; ?>
            </fieldset>
          <?php endforeach; ?>
          <?php if ($canTakeQuiz): ?><button class="ui-button ui-button-primary" type="submit">Submit answers</button><?php endif; ?>
        </form>
        <?php if ($canManage): ?>
          <div class="hr-actions" style="margin-top:10px"><?php foreach ($questions as $n => $q): ?>
            <form method="post" class="hr-inline-form"><?= hr_csrf_field() ?><input type="hidden" name="id" value="<?= hr_e($courseId) ?>"><input type="hidden" name="item_id" value="<?= hr_e($q['question_id']) ?>"><button class="ui-action ui-action-delete" name="action" value="delete_question">Delete Q<?= $n + 1 ?></button></form>
          <?php endforeach; ?></div>
        <?php endif; ?>
      </section>
    <?php endif; ?>
  </div>

  <?php if ($canManage): ?>
  <aside>
    <section class="hr-card">
      <div class="hr-card-title">Add a lesson</div>
      <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="id" value="<?= hr_e($courseId) ?>"><input type="hidden" name="action" value="add_lesson">
        <label class="hr-field"><span>Title</span><input name="title" required maxlength="200"></label>
        <label class="hr-field"><span>Content</span><textarea name="content" rows="6" required></textarea></label>
        <label class="hr-field"><span>Order</span><input type="number" name="sort_order" value="<?= count($lessons) + 1 ?>"></label>
        <button class="ui-button ui-button-primary" type="submit">Add lesson</button>
      </form>
    </section>
    <section class="hr-card">
      <div class="hr-card-title">Add a quiz question</div>
      <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="id" value="<?= hr_e($courseId) ?>"><input type="hidden" name="action" value="add_question">
        <label class="hr-field"><span>Question</span><input name="question" required maxlength="500"></label>
        <label class="hr-field"><span>Choices (one per line)</span><textarea name="choices" rows="4" required></textarea></label>
        <label class="hr-field"><span>Correct choice number</span><input type="number" name="correct" min="1" max="10" value="1" required></label>
        <button class="ui-button ui-button-primary" type="submit">Add question</button>
      </form>
    </section>
  </aside>
  <?php endif; ?>
</div>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
