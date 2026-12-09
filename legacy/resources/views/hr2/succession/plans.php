<?php
/**
 * hr2/succession/plans.php, drawn by app/Http/Controllers/Hr2/Succession/PlansController.php.
 *
 * Values from the controller: $canManage, $candidates, $plans.
 */
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Succession plans'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Succession', 'succession'); ?>

<div class="<?= $canManage ? 'hr-split hr-split-form' : '' ?>">
  <div>
    <?php foreach ($plans as $plan): ?>
      <section class="hr-card">
        <div class="hr-card-title"><span><?= hr_e($plan['position_title']) ?> <small><?= hr_e($plan['department_name']) ?> · incumbent: <?= hr_e($plan['incumbent'] ?: 'vacant') ?></small></span>
          <span><?= hr_badge($plan['risk']) ?> <small class="hr-muted">risk</small></span></div>
        <?php if ($plan['notes']): ?><p class="hr-muted" style="margin-top:0"><?= hr_e($plan['notes']) ?></p><?php endif; ?>
        <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Candidate</th><th>Readiness</th><th>Competency fit</th><th>Development plan</th><?php if ($canManage): ?><th></th><?php endif; ?></tr></thead><tbody>
        <?php foreach ($candidates[$plan['plan_id']] as $c): $fit = $c['required'] ? round($c['met'] / $c['required'] * 100) : null; ?>
          <tr>
            <td data-label="Candidate"><?= hr_e($c['name']) ?><br><small class="hr-muted"><?= hr_e($c['current_position']) ?> · <?= (int) $c['courses'] ?> course(s) completed</small></td>
            <td data-label="Readiness"><?= hr_badge($c['readiness']) ?></td>
            <td data-label="Fit"><?php if ($fit === null): ?><span class="hr-muted">No requirements set</span><?php else: ?><div class="hr-progress" style="width:120px"><span style="width:<?= $fit ?>%"></span></div><small><?= (int) $c['met'] ?>/<?= (int) $c['required'] ?> met</small><?php endif; ?></td>
            <td data-label="Plan"><?= hr_e($c['development_plan'] ?: '—') ?></td>
            <?php if ($canManage): ?><td data-label=""><form method="post" class="hr-inline-form"><?= hr_csrf_field() ?><input type="hidden" name="plan_id" value="<?= hr_e($plan['plan_id']) ?>"><input type="hidden" name="employee_id" value="<?= hr_e($c['employee_id']) ?>"><button class="ui-action ui-action-delete" name="action" value="remove_candidate">Remove</button></form></td><?php endif; ?>
          </tr>
        <?php endforeach; ?>
        <?php if (!$candidates[$plan['plan_id']]) {
            echo hr_empty(5, 'No candidates yet.');
        } ?>
        </tbody></table></div>
        <?php if ($canManage): ?>
          <form method="post" class="hr-form-row" style="margin-top:12px"><?= hr_csrf_field() ?><input type="hidden" name="plan_id" value="<?= hr_e($plan['plan_id']) ?>"><input type="hidden" name="action" value="add_candidate">
            <label class="hr-field"><span>Candidate</span><select name="employee_id" required><?= hr_employee_options() ?></select></label>
            <label class="hr-field"><span>Readiness</span><select name="readiness"><?= hr_options(['Ready now', '1-2 years', '3+ years'], '1-2 years') ?></select></label>
            <label class="hr-field"><span>Development plan</span><input name="development_plan" maxlength="1000"></label>
            <div class="hr-field"><span>&nbsp;</span><div class="hr-actions"><button class="ui-button ui-button-primary" type="submit">Add</button>
              <button class="ui-button ui-button-danger" type="submit" name="action" value="delete_plan" formnovalidate data-ui-action="delete" data-ui-confirm="Delete this plan?" data-ui-confirm-message="The succession plan and its candidate list are deleted." data-ui-confirm-accept="Delete">Delete plan</button></div></div>
          </form>
        <?php endif; ?>
      </section>
    <?php endforeach; ?>
    <?php if (!$plans): ?><div class="hr-card hr-muted">No succession plans yet.</div><?php endif; ?>
  </div>

  <?php if ($canManage): ?>
  <aside class="hr-card">
    <div class="hr-card-title">New plan for a key position</div>
    <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="create">
      <label class="hr-field"><span>Key position</span><select name="position_id" required><?= hr_position_options() ?></select></label>
      <label class="hr-field"><span>Current incumbent</span><select name="incumbent"><?= hr_employee_options() ?></select></label>
      <label class="hr-field"><span>Risk of losing the incumbent</span><select name="risk"><?= hr_options(['Low', 'Medium', 'High'], 'Medium') ?></select></label>
      <label class="hr-field"><span>Notes</span><textarea name="notes" rows="2"></textarea></label>
      <button class="ui-button ui-button-primary" type="submit">Create plan</button>
    </form>
  </aside>
  <?php endif; ?>
</div>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
