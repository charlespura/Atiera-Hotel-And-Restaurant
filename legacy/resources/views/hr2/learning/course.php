<?php
/**
 * hr2/learning/course.php, drawn by app/Http/Controllers/Hr2/Learning/CourseController.php.
 *
 * Values from the controller: $canManage, $canTakeQuiz, $course, $courseId, $enrollment, $lessons, $questions.
 */
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head($course['title']); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Learning (LMS)', 'learning'); ?>

<p><a class="hr-link" href="<?= hr_e(app_url('/hr2/learning/courses.php')) ?>">← Courses</a></p>
<div class="hr-split">
  <div>
    <section class="hr-card">
      <div class="hr-card-title"><?= hr_e($course['title']) ?> <span><?= $enrollment ? hr_badge($enrollment['status']) : '' ?></span></div>
      <p class="hr-muted"><?= hr_e($course['description']) ?></p>
      <?php if (!$enrollment && $course['status'] === 'Published' && hr_can('learning.course.enroll')): ?>
        <form method="post" action="<?= hr_e(app_url('/hr2/learning/courses.php')) ?>"><?= hr_csrf_field() ?><input type="hidden" name="course_id" value="<?= hr_e($courseId) ?>"><button class="ui-button ui-button-primary" name="action" value="enroll">Enroll to start</button></form>
      <?php endif; ?>
      <?php if ($enrollment && $enrollment['status'] === 'Completed'): ?>
        <div class="hr-alert hr-alert-success">Completed on <?= hr_date($enrollment['completed_at']) ?> with <?= hr_e($enrollment['score']) ?>%. <a href="<?= hr_e(app_url('/hr2/learning/my-learning.php?cert=' . rawurlencode($enrollment['enrollment_id']))) ?>">View certificate</a></div>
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
