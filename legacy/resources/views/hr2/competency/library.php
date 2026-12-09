<?php
/**
 * hr2/competency/library.php, drawn by app/Http/Controllers/Hr2/Competency/LibraryController.php.
 *
 * Values from the controller: $canManage, $competencies, $competencyForm, $competencyValues, $formCompetencyId, $formError, $levels, $positionId, $required.
 */
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Competency library'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Competencies', 'competency'); ?>

<div class="hr-split hr-split-form">
  <section class="hr-card">
    <div class="flex items-center justify-between gap-4"><div class="hr-card-title">Competency library <small>Skills and behaviors the hotel expects</small></div>
      <?php if ($canManage): ?><button class="ui-button ui-button-primary" type="button" id="addCompetencyButton"<?= hr_edit_attrs('competencyModal', 'Add competency', $competencyValues([])) ?>>Add competency</button><?php endif; ?></div>
    <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Competency</th><th>Category</th><th>Used by</th><?php if ($canManage): ?><th></th><?php endif; ?></tr></thead><tbody>
    <?php foreach ($competencies as $c): ?>
      <tr>
        <td data-label="Competency"><strong><?= hr_e($c['name']) ?></strong><br><small class="hr-muted"><?= hr_e($c['description']) ?></small></td>
        <td data-label="Category"><?= hr_e($c['category']) ?></td>
        <td data-label="Used by"><?= (int) $c['positions'] ?> position(s)</td>
        <?php if ($canManage): ?><td data-label=""><div class="hr-actions"><button class="ui-action ui-action-edit ui-action-icon" data-ui-action="edit" type="button" aria-label="Edit <?= hr_e($c['name']) ?>" title="Edit <?= hr_e($c['name']) ?>"<?= hr_edit_attrs('competencyModal', 'Edit competency: ' . $c['name'], $competencyValues($c)) ?>></button>
          <form method="post" class="hr-inline-form"><?= hr_csrf_field() ?><input type="hidden" name="competency_id" value="<?= hr_e($c['competency_id']) ?>"><button data-ui-confirm="Delete this competency and its ratings?" data-ui-confirm-message="Its position requirements and all employee ratings are deleted too." data-ui-confirm-accept="Delete" class="ui-action ui-action-delete ui-action-icon" data-ui-action="delete" aria-label="Delete" title="Delete" name="action" value="delete_competency">Delete</button></form></div></td><?php endif; ?>
      </tr>
    <?php endforeach; ?>
    </tbody></table></div>

    <h3 class="hr-section-title">Required levels by position</h3>
    <form method="get" class="hr-filters"><label class="hr-field"><span>Position</span><select name="position" onchange="this.form.submit()"><?= hr_position_options($positionId) ?></select></label><noscript><button class="ui-button ui-button-secondary">Show</button></noscript></form>
    <?php if ($positionId !== ''): ?>
      <form method="post" class="hr-form" style="margin-top:12px"><?= hr_csrf_field() ?><input type="hidden" name="action" value="save_requirements"><input type="hidden" name="position" value="<?= hr_e($positionId) ?>">
        <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Competency</th><th>Required level</th></tr></thead><tbody>
        <?php foreach ($competencies as $c): ?>
          <tr><td><?= hr_e($c['name']) ?> <small class="hr-muted"><?= hr_e($c['category']) ?></small></td>
            <td><?php if ($canManage): ?><select class="hr-input" name="level[<?= hr_e($c['competency_id']) ?>]"><?= hr_options_map($levels, $required[$c['competency_id']] ?? 0) ?></select>
              <?php else: ?><?= hr_e($levels[$required[$c['competency_id']] ?? 0]) ?><?php endif; ?></td></tr>
        <?php endforeach; ?>
        </tbody></table></div>
        <?php if ($canManage): ?><button class="ui-button ui-button-primary" type="submit">Save required levels</button><?php endif; ?>
      </form>
    <?php endif; ?>
  </section>

</div>

<?php hr_shell_close(); ?>
</div>
<?php if ($canManage): ?>
<?php hr_edit_modal_open('competencyModal', $formCompetencyId !== '' ? 'Edit competency: ' . ($competencyForm['name'] ?? '') : 'Add competency', $formError !== '', $formError); ?>
<form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="save_competency"><input type="hidden" name="competency_id" id="competency_id" value="<?= hr_e($formCompetencyId) ?>"><input type="hidden" name="position" value="<?= hr_e($positionId) ?>">
  <label class="hr-field"><span>Name</span><input name="name" id="competency_name" required maxlength="128" value="<?= hr_e($competencyForm['name'] ?? '') ?>"></label>
  <label class="hr-field"><span>Category<?php if (hr_scope('competency.manage') === 'all'): ?> · <a class="hr-link" href="<?= hr_e(app_url('/shared/settings/configurable-types.php?group=competency_category')) ?>">Manage types</a><?php endif; ?></span><select name="category" id="competency_category"><?= hr_options(hr_configurable_type_values('competency_category', (string) ($competencyForm['category'] ?? '')), $competencyForm['category'] ?? 'Core') ?></select></label>
  <label class="hr-field"><span>What good looks like</span><textarea name="description" id="competency_description" rows="3" maxlength="1000"><?= hr_e($competencyForm['description'] ?? '') ?></textarea></label>
  <?= hr_edit_modal_footer(hr_self(['position' => $positionId]), 'Save') ?>
</form>
<?php hr_edit_modal_close(); ?>
<?php endif; ?>
</body>
</html>
