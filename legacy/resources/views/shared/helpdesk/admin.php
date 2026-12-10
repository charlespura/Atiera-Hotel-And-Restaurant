<?php
/**
 * shared/helpdesk/admin.php, drawn by app/Http/Controllers/Shared/Helpdesk/AdminController.php.
 *
 * Values from the controller: $categories (all, active or not), $departments, $rules (SLA hours per priority).
 */

use Atiera\Shared\Helpdesk\SlaService;

$csrf = hr_csrf_field();
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Helpdesk | Categories and SLA'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Helpdesk | Categories and SLA', 'shared_helpdesk'); ?>

<div class="hr-split">
  <section class="hr-card">
    <div class="hr-card-title">Request categories <span class="hr-count"><?= count($categories) ?></span></div>
    <p class="hr-muted" style="margin-top:0">What people can ask each department for. Every department starts with "General request".</p>
    <div class="ui-table-scroll"><table class="ui-table" data-no-datatable><thead><tr><th>Department</th><th>Category</th><th>Status</th><th></th></tr></thead><tbody>
    <?php foreach ($categories as $c): $formId = 'hdCat' . substr(md5($c['category_id']), 0, 8); ?>
      <tr>
        <td data-label="Department"><select name="department_id" form="<?= $formId ?>"><?php foreach ($departments as $d): ?><option value="<?= hr_e($d['department_id']) ?>"<?= $d['department_id'] === $c['department_id'] ? ' selected' : '' ?>><?= hr_e($d['name']) ?></option><?php endforeach; ?></select></td>
        <td data-label="Category"><input name="name" form="<?= $formId ?>" value="<?= hr_e($c['name']) ?>" maxlength="100" required></td>
        <td data-label="Status"><select name="is_active" form="<?= $formId ?>"><option value="1"<?= $c['is_active'] ? ' selected' : '' ?>>Active</option><option value="0"<?= $c['is_active'] ? '' : ' selected' ?>>Inactive</option></select></td>
        <td data-label=""><form method="post" id="<?= $formId ?>"><?= $csrf ?><input type="hidden" name="action" value="category"><input type="hidden" name="category_id" value="<?= hr_e($c['category_id']) ?>"><button class="ui-action" type="submit">Save</button></form></td>
      </tr>
    <?php endforeach;
if (!$categories) {
    echo hr_empty(4, 'No categories yet.');
} ?>
    </tbody></table></div>
  </section>

  <aside>
    <section class="hr-card">
      <div class="hr-card-title">Add a category</div>
      <form method="post" class="hr-form"><?= $csrf ?><input type="hidden" name="action" value="category"><input type="hidden" name="is_active" value="1">
        <label class="hr-field"><span>Department</span><select name="department_id" required><option value="">Choose</option><?php foreach ($departments as $d): ?><option value="<?= hr_e($d['department_id']) ?>"><?= hr_e($d['name']) ?></option><?php endforeach; ?></select></label>
        <label class="hr-field"><span>Name</span><input name="name" maxlength="100" required placeholder="For example: Plumbing"></label>
        <button class="ui-button ui-button-primary" type="submit">Add category</button>
      </form>
    </section>

    <section class="hr-card">
      <div class="hr-card-title">Target times (SLA)</div>
      <p class="hr-muted" style="margin-top:0">Hours to first answer and to fix, per priority. Changes apply to new requests.</p>
      <div class="ui-table-scroll"><table class="ui-table" data-no-datatable><thead><tr><th>Priority</th><th>Answer (h)</th><th>Fix (h)</th><th></th></tr></thead><tbody>
      <?php foreach (SlaService::PRIORITIES as $p): $rule = $rules[$p] ?? ['response_hours' => 1, 'resolve_hours' => 4];
          $formId = 'hdSla' . $p; ?>
        <tr>
          <td data-label="Priority"><?= hr_badge($p) ?></td>
          <td data-label="Answer (h)"><input type="number" name="response_hours" form="<?= $formId ?>" min="1" max="720" value="<?= (int) $rule['response_hours'] ?>" required style="width:80px"></td>
          <td data-label="Fix (h)"><input type="number" name="resolve_hours" form="<?= $formId ?>" min="1" max="2160" value="<?= (int) $rule['resolve_hours'] ?>" required style="width:80px"></td>
          <td data-label=""><form method="post" id="<?= $formId ?>"><?= $csrf ?><input type="hidden" name="action" value="sla"><input type="hidden" name="priority" value="<?= hr_e($p) ?>"><button class="ui-action" type="submit">Save</button></form></td>
        </tr>
      <?php endforeach; ?>
      </tbody></table></div>
    </section>
  </aside>
</div>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
