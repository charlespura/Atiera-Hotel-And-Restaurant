<?php
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/hr.php';
hr_require_any('learning.course.enroll', 'learning.course.manage');

$me = hr_me();
$canManage = hr_can('learning.course.manage');

$formError = '';
$formValues = [];
$formCourseId = '';
if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');
    $courseId = hr_in('course_id');
    if ($action === 'enroll') {
        hr_require('learning.course.enroll');
        if (hr_val("SELECT 1 FROM courses WHERE course_id = ? AND status = 'Published'", [$courseId])) {
            hr_exec('INSERT IGNORE INTO course_enrollments (enrollment_id, course_id, employee_id) VALUES (?, ?, ?)', [hr_uuid(), $courseId, $me['employee_id']]);
            hr_redirect(app_url('/learning/course.php?id=' . rawurlencode($courseId)));
        }
    }
    if ($action === 'save' && $canManage) {
        $formCourseId = $courseId;
        foreach (['title', 'description', 'category', 'passing_score', 'status'] as $field) {
            $formValues[$field] = isset($_POST[$field]) && is_string($_POST[$field]) ? $_POST[$field] : '';
        }
        $formValues['is_mandatory'] = isset($_POST['is_mandatory']);
        if (hr_in('title') === '') {
            $formError = 'Enter a course title.';
        } else {
            $values = [hr_in('title'), hr_in('description') ?: null, hr_in('category') ?: null, isset($_POST['is_mandatory']) ? 1 : 0,
                max(1, min(100, (int) hr_in('passing_score', '70'))), in_array(hr_in('status'), ['Draft', 'Published', 'Archived'], true) ? hr_in('status') : 'Draft'];
            if ($courseId !== '') {
                hr_exec('UPDATE courses SET title = ?, description = ?, category = ?, is_mandatory = ?, passing_score = ?, status = ? WHERE course_id = ?', [...$values, $courseId]);
            } else {
                $courseId = hr_uuid();
                hr_exec('INSERT INTO courses (title, description, category, is_mandatory, passing_score, status, course_id, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?)', [...$values, $courseId, $me['user_id']]);
            }
            hr_flash('success', 'Course saved. Add lessons and quiz questions on the course page.');
            hr_redirect(app_url('/learning/course.php?id=' . rawurlencode($courseId)));
        }
    }
    if ($action === 'assign' && $canManage) {
        $departmentId = hr_in('department_id');
        $count = hr_exec("INSERT IGNORE INTO course_enrollments (enrollment_id, course_id, employee_id)
                          SELECT UUID(), ?, employee_id FROM employees WHERE status IN (1, 2) AND (? = '' OR department_id = ?)",
            [$courseId, $departmentId, $departmentId]);
        foreach (hr_all("SELECT user_id FROM employees WHERE status IN (1, 2) AND user_id IS NOT NULL AND (? = '' OR department_id = ?) LIMIT 500", [$departmentId, $departmentId]) as $row) {
            hr_notify('employee', $row['user_id'], null, 'courses', $courseId, 'New course assigned', 'Open Learning > My learning to start: ' . hr_val('SELECT title FROM courses WHERE course_id = ?', [$courseId]));
        }
        hr_flash('success', "$count employee(s) enrolled.");
    }
    if ($action !== 'save' || $formError === '') hr_redirect(hr_self());
}

$courses = hr_all(
    "SELECT c.*, (SELECT COUNT(*) FROM course_lessons l WHERE l.course_id = c.course_id) AS lessons,
            (SELECT COUNT(*) FROM course_questions q WHERE q.course_id = c.course_id) AS questions,
            (SELECT COUNT(*) FROM course_enrollments x WHERE x.course_id = c.course_id) AS enrolled,
            (SELECT COUNT(*) FROM course_enrollments x WHERE x.course_id = c.course_id AND x.status = 'Completed') AS completed,
            me.status AS my_status
       FROM courses c LEFT JOIN course_enrollments me ON me.course_id = c.course_id AND me.employee_id = ?
      WHERE c.status = 'Published' OR ? = 1
      ORDER BY c.is_mandatory DESC, FIELD(c.status, 'Published', 'Draft', 'Archived'), c.title",
    [$me['employee_id'] ?? '', $canManage ? 1 : 0]
);
$editing = $canManage && $formCourseId !== '' ? hr_one('SELECT * FROM courses WHERE course_id = ?', [$formCourseId]) : null;
$courseForm = $formValues ?: ($editing ?? []);
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Courses'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Learning (LMS)', 'learning'); ?>

<div class="<?= $canManage ? 'hr-split hr-split-form' : '' ?>">
  <section>
    <?php if ($canManage): ?><div class="flex items-center justify-between gap-4 mb-4"><h2 class="hr-section-title">Course catalog</h2><button class="ui-button ui-button-primary" type="button" id="addCourseButton">Add course</button></div><?php endif; ?>
    <div class="hr-grid hr-grid-2">
    <?php foreach ($courses as $c): ?>
      <article class="hr-card">
        <div class="hr-card-title"><a class="hr-link" href="<?= hr_e(app_url('/learning/course.php?id=' . rawurlencode($c['course_id']))) ?>"><?= hr_e($c['title']) ?></a>
          <span><?= $c['is_mandatory'] ? hr_badge('Required') : '' ?> <?= $c['status'] !== 'Published' ? hr_badge($c['status']) : '' ?></span></div>
        <p class="hr-muted" style="margin:0 0 10px"><?= hr_e($c['description']) ?></p>
        <p class="hr-muted" style="margin:0 0 12px;font-size:13px"><?= hr_e($c['category'] ?: 'General') ?> · <?= (int) $c['lessons'] ?> lesson(s) · <?= (int) $c['questions'] ?>-question quiz · pass <?= (int) $c['passing_score'] ?>%
          <?php if ($canManage): ?> · <?= (int) $c['completed'] ?>/<?= (int) $c['enrolled'] ?> completed<?php endif; ?></p>
        <div class="hr-actions">
          <?php if ($c['my_status']): ?>
            <?= hr_badge($c['my_status']) ?> <a class="ui-action" href="<?= hr_e(app_url('/learning/course.php?id=' . rawurlencode($c['course_id']))) ?>"><?= $c['my_status'] === 'Completed' ? 'Review' : 'Continue' ?></a>
          <?php elseif ($c['status'] === 'Published' && hr_can('learning.course.enroll')): ?>
            <form method="post" class="hr-inline-form"><?= hr_csrf_field() ?><input type="hidden" name="course_id" value="<?= hr_e($c['course_id']) ?>"><button class="ui-action ui-action-edit" name="action" value="enroll">Enroll</button></form>
          <?php endif; ?>
          <?php if ($canManage): ?><button class="ui-action ui-action-edit ui-action-icon" data-ui-action="edit" type="button" aria-label="Edit <?= hr_e($c['title']) ?>" title="Edit <?= hr_e($c['title']) ?>" data-edit-course="<?= hr_e(json_encode($c, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_HEX_TAG)) ?>"></button>
            <?php if ($c['status'] === 'Published'): ?>
              <form method="post" class="hr-inline-form"><?= hr_csrf_field() ?><input type="hidden" name="course_id" value="<?= hr_e($c['course_id']) ?>">
                <select class="hr-input" name="department_id"><?= hr_department_options('', true) ?></select><button class="ui-action" name="action" value="assign" title="Enroll everyone in the department (blank = all)">Assign</button></form>
            <?php endif; ?>
          <?php endif; ?>
        </div>
      </article>
    <?php endforeach; ?>
    </div>
    <?php if (!$courses): ?><div class="hr-card hr-muted">No courses yet.</div><?php endif; ?>
  </section>

</div>

<?php hr_shell_close(); ?>
</div>
<?php if ($canManage): ?>
<div id="courseModal" class="ui-modal-form fixed inset-0 bg-black/50 <?= $formError !== '' ? '' : 'hidden' ?> items-center justify-center z-50" data-ui-modal aria-labelledby="courseModalTitle" role="dialog" aria-modal="true" tabindex="-1">
  <div class="ui-modal-panel">
    <h2 class="ui-modal-header" id="courseModalTitle"><?= $formCourseId !== '' ? 'Edit course: ' . hr_e($courseForm['title'] ?? '') : 'Add course' ?></h2>
    <?php if ($formError !== ''): ?><p class="hr-alert hr-alert-danger" role="alert"><?= hr_e($formError) ?></p><?php endif; ?>
    <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="course_id" id="course_id" value="<?= hr_e($formCourseId) ?>">
      <label class="hr-field"><span>Title</span><input name="title" id="course_title" required maxlength="200" value="<?= hr_e($courseForm['title'] ?? '') ?>"></label>
      <label class="hr-field"><span>Description</span><textarea name="description" id="course_description" rows="3"><?= hr_e($courseForm['description'] ?? '') ?></textarea></label>
      <div class="hr-form-row">
        <label class="hr-field"><span>Category</span><input name="category" id="course_category" maxlength="64" value="<?= hr_e($courseForm['category'] ?? '') ?>" placeholder="Food safety"></label>
        <label class="hr-field"><span>Passing score %</span><input type="number" name="passing_score" id="course_passing_score" min="1" max="100" value="<?= hr_e($courseForm['passing_score'] ?? '70') ?>"></label>
        <label class="hr-field"><span>Status</span><select name="status" id="course_status"><?= hr_options(['Draft', 'Published', 'Archived'], $courseForm['status'] ?? 'Draft') ?></select></label>
      </div>
      <label class="hr-check"><input type="checkbox" name="is_mandatory" id="course_is_mandatory" value="1" <?= array_key_exists('is_mandatory', $formValues) ? ($formValues['is_mandatory'] ? 'checked' : '') : (!empty($courseForm['is_mandatory']) ? 'checked' : '') ?>> Required for new hires (auto-enrolled when hired)</label>
      <div class="ui-modal-footer"><button class="ui-button ui-button-secondary" type="button" data-ui-modal-close onclick="closeCourseModal()">Cancel</button><button class="ui-button ui-button-primary" type="submit">Save course</button></div>
    </form>
  </div>
</div>
<script>
function closeCourseModal() { document.getElementById('courseModal').classList.add('hidden'); }
document.getElementById('addCourseButton').addEventListener('click', function () {
  const modal = document.getElementById('courseModal');
  modal.querySelector('form').reset();
  modal.querySelector('[role="alert"]')?.remove();
  document.getElementById('courseModalTitle').textContent = 'Add course';
  document.getElementById('course_id').value = '';
  document.getElementById('course_title').value = '';
  document.getElementById('course_description').value = '';
  document.getElementById('course_category').value = '';
  document.getElementById('course_passing_score').value = '70';
  document.getElementById('course_status').value = 'Draft';
  document.getElementById('course_is_mandatory').checked = false;
  modal.classList.remove('hidden');
});
document.querySelectorAll('[data-edit-course]').forEach(function (button) {
  button.addEventListener('click', function () {
    const record = JSON.parse(button.dataset.editCourse);
    const modal = document.getElementById('courseModal');
    modal.querySelector('[role="alert"]')?.remove();
    document.getElementById('courseModalTitle').textContent = 'Edit course: ' + record.title;
    document.getElementById('course_id').value = record.course_id;
    document.getElementById('course_title').value = record.title;
    document.getElementById('course_description').value = record.description || '';
    document.getElementById('course_category').value = record.category || '';
    document.getElementById('course_passing_score').value = record.passing_score;
    document.getElementById('course_status').value = record.status;
    document.getElementById('course_is_mandatory').checked = Number(record.is_mandatory) === 1;
    modal.classList.remove('hidden');
  });
});
</script>
<?php endif; ?>
</body>
</html>
