<?php
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/hr.php';
hr_require_any('competency.manage', 'competency.assess');

$canManage = hr_can('competency.manage');
$positionId = hr_in('position');

$formError = '';
$formValues = [];
$formCompetencyId = '';
if (hr_is_post()) {
    hr_csrf_check();
    hr_require('competency.manage');
    $action = hr_in('action');
    if ($action === 'save_competency') {
        $formCompetencyId = hr_in('competency_id');
        foreach (['name', 'category', 'description'] as $field) {
            $formValues[$field] = isset($_POST[$field]) && is_string($_POST[$field]) ? $_POST[$field] : '';
        }
    }
    try {
        if ($action === 'save_competency') {
            if (hr_in('name') === '') {
                throw new RuntimeException('Enter a competency name.');
            }
            $category = hr_in('category');
            $competencyId = hr_in('competency_id');
            $oldCategory = $competencyId !== '' ? hr_val('SELECT category FROM competencies WHERE competency_id = ?', [$competencyId]) : null;
            if (!hr_configurable_type_is_active('competency_category', $category) && ($oldCategory === null || $category !== $oldCategory)) {
                throw new RuntimeException('Choose an active competency category.');
            }
            if ($competencyId !== '') {
                hr_exec('UPDATE competencies SET name = ?, category = ?, description = ? WHERE competency_id = ?', [hr_in('name'), $category, hr_in('description') ?: null, $competencyId]);
            } else {
                hr_exec('INSERT INTO competencies (competency_id, name, category, description) VALUES (?, ?, ?, ?)', [hr_uuid(), hr_in('name'), $category, hr_in('description') ?: null]);
            }
            hr_flash('success', 'Competency saved.');
        }
        if ($action === 'delete_competency') {
            hr_exec('DELETE FROM competencies WHERE competency_id = ?', [hr_in('competency_id')]);
            hr_flash('info', 'Competency deleted (with its requirements and ratings).');
        }
        if ($action === 'save_requirements' && $positionId !== '') {
            hr_tx(function () use ($positionId) {
                foreach ((array) ($_POST['level'] ?? []) as $competencyId => $level) {
                    $level = (int) $level;
                    if ($level === 0) {
                        hr_exec('DELETE FROM position_competencies WHERE position_id = ? AND competency_id = ?', [$positionId, (string) $competencyId]);
                    } elseif ($level >= 1 && $level <= 5) {
                        hr_exec('INSERT INTO position_competencies (position_id, competency_id, required_level) VALUES (?, ?, ?)
                                 ON DUPLICATE KEY UPDATE required_level = VALUES(required_level)', [$positionId, (string) $competencyId, $level]);
                    }
                }
            });
            hr_flash('success', 'Required levels saved for this position.');
        }
    } catch (mysqli_sql_exception $error) {
        if ($action === 'save_competency') $formError = 'A competency with that name already exists.';
        else hr_flash('danger', 'A competency with that name already exists.');
    } catch (RuntimeException $error) {
        if ($action === 'save_competency') $formError = $error->getMessage();
        else hr_flash('danger', $error->getMessage());
    }
    if ($action !== 'save_competency' || $formError === '') hr_redirect(hr_self(['position' => $positionId]));
}

$competencies = hr_all("SELECT c.*, (SELECT COUNT(*) FROM position_competencies pc WHERE pc.competency_id = c.competency_id) AS positions
                         FROM competencies c LEFT JOIN hr_configurable_types t ON t.group_key = 'competency_category' AND t.name = c.category
                         ORDER BY COALESCE(t.sort_order, 9999), c.category, c.name");
$editing = $formCompetencyId !== '' ? hr_one('SELECT * FROM competencies WHERE competency_id = ?', [$formCompetencyId]) : null;
$competencyForm = $formValues ?: ($editing ?? []);
$required = $positionId !== '' ? array_column(hr_all('SELECT competency_id, required_level FROM position_competencies WHERE position_id = ?', [$positionId]), 'required_level', 'competency_id') : [];
$levels = [0 => 'Not required', 1 => '1 · Basic', 2 => '2 · Developing', 3 => '3 · Proficient', 4 => '4 · Advanced', 5 => '5 · Expert'];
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
      <?php if ($canManage): ?><button class="ui-button ui-button-primary" type="button" id="addCompetencyButton">Add competency</button><?php endif; ?></div>
    <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Competency</th><th>Category</th><th>Used by</th><?php if ($canManage): ?><th></th><?php endif; ?></tr></thead><tbody>
    <?php foreach ($competencies as $c): ?>
      <tr>
        <td data-label="Competency"><strong><?= hr_e($c['name']) ?></strong><br><small class="hr-muted"><?= hr_e($c['description']) ?></small></td>
        <td data-label="Category"><?= hr_e($c['category']) ?></td>
        <td data-label="Used by"><?= (int) $c['positions'] ?> position(s)</td>
        <?php if ($canManage): ?><td data-label=""><div class="hr-actions"><button class="ui-action ui-action-edit ui-action-icon" data-ui-action="edit" type="button" aria-label="Edit <?= hr_e($c['name']) ?>" title="Edit <?= hr_e($c['name']) ?>" data-edit-competency="<?= hr_e(json_encode($c, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_HEX_TAG)) ?>"></button>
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
<div id="competencyModal" class="ui-modal-form fixed inset-0 bg-black/50 <?= $formError !== '' ? '' : 'hidden' ?> items-center justify-center z-50" data-ui-modal aria-labelledby="competencyModalTitle" role="dialog" aria-modal="true" tabindex="-1">
  <div class="ui-modal-panel">
    <h2 class="ui-modal-header" id="competencyModalTitle"><?= $formCompetencyId !== '' ? 'Edit competency: ' . hr_e($competencyForm['name'] ?? '') : 'Add competency' ?></h2>
    <?php if ($formError !== ''): ?><p class="hr-alert hr-alert-danger" role="alert"><?= hr_e($formError) ?></p><?php endif; ?>
    <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="save_competency"><input type="hidden" name="competency_id" id="competency_id" value="<?= hr_e($formCompetencyId) ?>"><input type="hidden" name="position" value="<?= hr_e($positionId) ?>">
      <label class="hr-field"><span>Name</span><input name="name" id="competency_name" required maxlength="128" value="<?= hr_e($competencyForm['name'] ?? '') ?>"></label>
      <label class="hr-field"><span>Category<?php if (hr_scope('competency.manage') === 'all'): ?> · <a class="hr-link" href="<?= hr_e(app_url('/settings/configurableTypes.php?group=competency_category')) ?>">Manage types</a><?php endif; ?></span><select name="category" id="competency_category"><?= hr_options(hr_configurable_type_values('competency_category', (string) ($competencyForm['category'] ?? '')), $competencyForm['category'] ?? 'Core') ?></select></label>
      <label class="hr-field"><span>What good looks like</span><textarea name="description" id="competency_description" rows="3" maxlength="1000"><?= hr_e($competencyForm['description'] ?? '') ?></textarea></label>
      <div class="ui-modal-footer"><button class="ui-button ui-button-secondary" type="button" data-ui-modal-close onclick="closeCompetencyModal()">Cancel</button><button class="ui-button ui-button-primary" type="submit">Save</button></div>
    </form>
  </div>
</div>
<script>
const activeCompetencyCategories = <?= json_encode(hr_configurable_type_values('competency_category'), JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_HEX_TAG) ?>;
function closeCompetencyModal() { document.getElementById('competencyModal').classList.add('hidden'); }
document.getElementById('addCompetencyButton').addEventListener('click', function () {
  const modal = document.getElementById('competencyModal');
  modal.querySelector('form').reset();
  modal.querySelector('[role="alert"]')?.remove();
  document.getElementById('competencyModalTitle').textContent = 'Add competency';
  document.getElementById('competency_id').value = '';
  document.getElementById('competency_name').value = '';
  document.getElementById('competency_description').value = '';
  const category = document.getElementById('competency_category');
  category.replaceChildren(...activeCompetencyCategories.map(function (value) { return new Option(value, value); }));
  category.value = activeCompetencyCategories.includes('Core') ? 'Core' : (activeCompetencyCategories[0] || '');
  modal.classList.remove('hidden');
});
document.querySelectorAll('[data-edit-competency]').forEach(function (button) {
  button.addEventListener('click', function () {
    const record = JSON.parse(button.dataset.editCompetency);
    const modal = document.getElementById('competencyModal');
    modal.querySelector('[role="alert"]')?.remove();
    document.getElementById('competencyModalTitle').textContent = 'Edit competency: ' + record.name;
    document.getElementById('competency_id').value = record.competency_id;
    document.getElementById('competency_name').value = record.name;
    const category = document.getElementById('competency_category');
    // An archived category is still shown for the record that uses it, as before.
    if (!Array.from(category.options).some(function (option) { return option.value === record.category; })) category.add(new Option(record.category, record.category));
    category.value = record.category;
    document.getElementById('competency_description').value = record.description || '';
    modal.classList.remove('hidden');
  });
});
</script>
<?php endif; ?>
</body>
</html>
