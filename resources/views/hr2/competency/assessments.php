<?php
/**
 * hr2/competency/assessments.php, drawn by app/Http/Controllers/Hr2/Competency/AssessmentsController.php.
 *
 * Values from the controller: $assessorType, $employee, $employeeId, $gapReport, $latest, $rows.
 */
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Competency assessments'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Competencies', 'competency'); ?>

<div class="hr-split">
  <section class="hr-card">
    <div class="hr-card-title"><span><?= hr_e($employee['full_name']) ?> <small><?= hr_e($employee['position_title'] ?? 'No position') ?> · <?= hr_e($employee['department_name']) ?></small></span>
      <?php if (hr_scope('competency.assess') !== 'own'): ?>
        <form method="get" class="hr-inline-form"><select class="hr-input" name="employee" onchange="this.form.submit()"><?= hr_employee_options('competency.assess', $employeeId) ?></select></form>
      <?php endif; ?></div>
    <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="employee" value="<?= hr_e($employeeId) ?>">
      <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Competency</th><th>Required</th><th>Self</th><th>Manager / HR</th><th>Gap</th><th>Your rating (<?= $assessorType ?>)</th></tr></thead><tbody>
      <?php foreach ($rows as $row): $self = $latest[$row['competency_id']]['self'] ?? null;
          $official = $latest[$row['competency_id']]['official'] ?? null;
          $current = $official['level'] ?? $self['level'] ?? null;
          $gap = $row['required_level'] && $current !== null ? (int) $row['required_level'] - (int) $current : null; ?>
        <tr>
          <td data-label="Competency"><?= hr_e($row['name']) ?> <small class="hr-muted"><?= hr_e($row['category']) ?></small></td>
          <td data-label="Required"><?= $row['required_level'] ? (int) $row['required_level'] : '—' ?></td>
          <td data-label="Self"><?= $self ? (int) $self['level'] : '—' ?></td>
          <td data-label="Manager/HR"><?= $official ? (int) $official['level'] : '—' ?></td>
          <td data-label="Gap"><?= $gap === null ? ($row['required_level'] ? hr_badge('Pending') : '—') : ($gap > 0 ? hr_badge('Reject') . " -$gap" : hr_badge('Done')) ?></td>
          <td data-label="Your rating"><select class="hr-input" name="level[<?= hr_e($row['competency_id']) ?>]"><?= hr_options_map(['' => '—', 1 => '1', 2 => '2', 3 => '3', 4 => '4', 5 => '5']) ?></select></td>
        </tr>
      <?php endforeach; ?>
      </tbody></table></div>
      <label class="hr-field"><span>Notes</span><input name="notes" maxlength="500" placeholder="Evidence or examples (optional)"></label>
      <button class="ui-button ui-button-primary" type="submit">Save ratings</button>
      <p class="hr-muted">Gaps use the latest manager/HR rating, or the self-rating if no one else has rated yet. Close gaps with <a class="hr-link" href="<?= hr_e(app_url('/hr2/learning/courses.php')) ?>">courses</a> and <a class="hr-link" href="<?= hr_e(app_url('/hr2/training/sessions.php')) ?>">training sessions</a>.</p>
    </form>
  </section>

  <?php if ($gapReport || hr_scope_at_least('competency.assess', 'department')): ?>
  <aside class="hr-card">
    <div class="hr-card-title">Gap report <small><?= hr_scope('competency.assess') === 'all' ? 'all departments' : 'your department' ?></small></div>
    <?php foreach ($gapReport as $row): ?>
      <a class="hr-tile" href="<?= hr_e(hr_self(['employee' => $row['employee_id']])) ?>"><strong><?= hr_e($row['name']) ?></strong>
        <span><?= hr_e($row['position_title']) ?> · <?= (int) $row['gaps'] ?> of <?= (int) $row['required'] ?> required competencies below level</span></a>
    <?php endforeach; ?>
    <?php if (!$gapReport): ?><p class="hr-muted">No gaps found. Set required levels in the library, then rate employees.</p><?php endif; ?>
  </aside>
  <?php endif; ?>
</div>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
