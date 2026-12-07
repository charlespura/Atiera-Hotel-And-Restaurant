<?php
/**
 * hr2/learning/courses.php, drawn by app/Http/Controllers/Hr2/Learning/CoursesController.php.
 *
 * Values from the controller: $canManage, $courseForm, $courseValues, $courses, $formCourseId, $formError, $formValues.
 */
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Courses'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Learning (LMS)', 'learning'); ?>

<div class="<?= $canManage ? 'hr-split hr-split-form' : '' ?>">
  <section>
    <?php if ($canManage): ?><div class="flex items-center justify-between gap-4 mb-4"><h2 class="hr-section-title">Course catalog</h2><button class="ui-button ui-button-primary" type="button" id="addCourseButton"<?= hr_edit_attrs('courseModal', 'Add course', $courseValues([])) ?>>Add course</button></div><?php endif; ?>
    <div class="hr-grid hr-grid-2">
    <?php foreach ($courses as $c): ?>
      <article class="hr-card">
        <div class="hr-card-title"><a class="hr-link" href="<?= hr_e(app_url('/hr2/learning/course.php?id=' . rawurlencode($c['course_id']))) ?>"><?= hr_e($c['title']) ?></a>
          <span><?= $c['is_mandatory'] ? hr_badge('Required') : '' ?> <?= $c['status'] !== 'Published' ? hr_badge($c['status']) : '' ?></span></div>
        <p class="hr-muted" style="margin:0 0 10px"><?= hr_e($c['description']) ?></p>
        <p class="hr-muted" style="margin:0 0 12px;font-size:13px"><?= hr_e($c['category'] ?: 'General') ?> · <?= (int) $c['lessons'] ?> lesson(s) · <?= (int) $c['questions'] ?>-question quiz · pass <?= (int) $c['passing_score'] ?>%
          <?php if ($canManage): ?> · <?= (int) $c['completed'] ?>/<?= (int) $c['enrolled'] ?> completed<?php endif; ?></p>
        <div class="hr-actions">
          <?php if ($c['my_status']): ?>
            <?= hr_badge($c['my_status']) ?> <a class="ui-action" href="<?= hr_e(app_url('/hr2/learning/course.php?id=' . rawurlencode($c['course_id']))) ?>"><?= $c['my_status'] === 'Completed' ? 'Review' : 'Continue' ?></a>
          <?php elseif ($c['status'] === 'Published' && hr_can('learning.course.enroll')): ?>
            <form method="post" class="hr-inline-form"><?= hr_csrf_field() ?><input type="hidden" name="course_id" value="<?= hr_e($c['course_id']) ?>"><button class="ui-action ui-action-edit" name="action" value="enroll">Enroll</button></form>
          <?php endif; ?>
          <?php if ($canManage): ?><button class="ui-action ui-action-edit ui-action-icon" data-ui-action="edit" type="button" aria-label="Edit <?= hr_e($c['title']) ?>" title="Edit <?= hr_e($c['title']) ?>"<?= hr_edit_attrs('courseModal', 'Edit course: ' . $c['title'], $courseValues($c)) ?>></button>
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
<?php hr_edit_modal_open('courseModal', $formCourseId !== '' ? 'Edit course: ' . ($courseForm['title'] ?? '') : 'Add course', $formError !== '', $formError); ?>
<form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="course_id" id="course_id" value="<?= hr_e($formCourseId) ?>">
  <label class="hr-field"><span>Title</span><input name="title" id="course_title" required maxlength="200" value="<?= hr_e($courseForm['title'] ?? '') ?>"></label>
  <label class="hr-field"><span>Description</span><textarea name="description" id="course_description" rows="3"><?= hr_e($courseForm['description'] ?? '') ?></textarea></label>
  <div class="hr-form-row">
    <label class="hr-field"><span>Category</span><input name="category" id="course_category" maxlength="64" value="<?= hr_e($courseForm['category'] ?? '') ?>" placeholder="Food safety"></label>
    <label class="hr-field"><span>Passing score %</span><input type="number" name="passing_score" id="course_passing_score" min="1" max="100" value="<?= hr_e($courseForm['passing_score'] ?? '70') ?>"></label>
    <label class="hr-field"><span>Status</span><select name="status" id="course_status"><?= hr_options(['Draft', 'Published', 'Archived'], $courseForm['status'] ?? 'Draft') ?></select></label>
  </div>
  <label class="hr-check"><input type="checkbox" name="is_mandatory" id="course_is_mandatory" value="1" <?= array_key_exists('is_mandatory', $formValues) ? ($formValues['is_mandatory'] ? 'checked' : '') : (!empty($courseForm['is_mandatory']) ? 'checked' : '') ?>> Required for new hires (auto-enrolled when hired)</label>
  <?= hr_edit_modal_footer(hr_self(), 'Save course') ?>
</form>
<?php hr_edit_modal_close(); ?>
<?php endif; ?>
</body>
</html>
