<?php
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/hr.php';
hr_require_any('competency.manage', 'competency.assess');

$canManage = hr_can('competency.manage');
$positionId = hr_in('position');

if (hr_is_post()) {
    hr_csrf_check();
    hr_require('competency.manage');
    $action = hr_in('action');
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
        hr_flash('danger', 'A competency with that name already exists.');
    } catch (RuntimeException $error) {
        hr_flash('danger', $error->getMessage());
    }
    hr_redirect(hr_self(['position' => $positionId]));
}

$competencies = hr_all("SELECT c.*, (SELECT COUNT(*) FROM position_competencies pc WHERE pc.competency_id = c.competency_id) AS positions
                         FROM competencies c LEFT JOIN hr_configurable_types t ON t.group_key = 'competency_category' AND t.name = c.category
                         ORDER BY COALESCE(t.sort_order, 9999), c.category, c.name");
$editing = hr_get('edit') !== '' ? hr_one('SELECT * FROM competencies WHERE competency_id = ?', [hr_get('edit')]) : null;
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
    <div class="hr-card-title">Competency library <small>Skills and behaviors the hotel expects</small></div>
    <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Competency</th><th>Category</th><th>Used by</th><?php if ($canManage): ?><th></th><?php endif; ?></tr></thead><tbody>
    <?php foreach ($competencies as $c): ?>
      <tr>
        <td data-label="Competency"><strong><?= hr_e($c['name']) ?></strong><br><small class="hr-muted"><?= hr_e($c['description']) ?></small></td>
        <td data-label="Category"><?= hr_e($c['category']) ?></td>
        <td data-label="Used by"><?= (int) $c['positions'] ?> position(s)</td>
        <?php if ($canManage): ?><td data-label=""><div class="hr-actions"><a class="ui-action ui-action-edit ui-action-icon" data-ui-action="edit" aria-label="Edit" title="Edit" href="<?= hr_e(hr_self(['edit' => $c['competency_id'], 'position' => $positionId])) ?>"></a>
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

  <?php if ($canManage): ?>
  <section class="hr-card">
    <div class="hr-card-title"><?= $editing ? 'Edit competency' : 'Add a competency' ?></div>
    <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="save_competency"><input type="hidden" name="competency_id" value="<?= hr_e($editing['competency_id'] ?? '') ?>"><input type="hidden" name="position" value="<?= hr_e($positionId) ?>">
      <label class="hr-field"><span>Name</span><input name="name" required maxlength="128" value="<?= hr_e($editing['name'] ?? '') ?>"></label>
      <label class="hr-field"><span>Category<?php if (hr_scope('competency.manage') === 'all'): ?> · <a class="hr-link" href="<?= hr_e(app_url('/settings/configurableTypes.php?group=competency_category')) ?>">Manage types</a><?php endif; ?></span><select name="category"><?= hr_options(hr_configurable_type_values('competency_category', (string) ($editing['category'] ?? '')), $editing['category'] ?? 'Core') ?></select></label>
      <label class="hr-field"><span>What good looks like</span><textarea name="description" rows="3" maxlength="1000"><?= hr_e($editing['description'] ?? '') ?></textarea></label>
      <div class="hr-actions"><button class="ui-button ui-button-primary" type="submit">Save</button><?php if ($editing): ?><a class="ui-button ui-button-secondary" href="<?= hr_e(hr_self(['position' => $positionId])) ?>">Cancel</a><?php endif; ?></div>
    </form>
  </section>
  <?php endif; ?>
</div>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
