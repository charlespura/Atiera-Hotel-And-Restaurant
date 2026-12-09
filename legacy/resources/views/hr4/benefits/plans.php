<?php
/**
 * hr4/benefits/plans.php, drawn by app/Http/Controllers/Hr4/Benefits/PlansController.php.
 *
 * Values from the controller: $benefitTypes, $editing, $enrollments, $formError, $formPlanId, $formValues, $planForm, $planTypes, $planValues, $plans.
 */
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Benefit plans'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Benefits', 'benefits'); ?>

<div class="hr-split hr-split-form">
  <div>
    <section class="hr-card">
      <div class="flex items-center justify-between gap-4"><div class="hr-card-title">HMO and benefit plans <small>Employee share is deducted from payroll (half per semi-monthly payslip)</small></div><button class="ui-button ui-button-primary" type="button" id="addPlanButton"<?= hr_edit_attrs('planModal', 'Add plan', $planValues([])) ?>>Add plan</button></div>
      <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Plan</th><th>Type</th><th class="hr-num">Employee / employer per month</th><th>Members</th><th></th></tr></thead><tbody>
      <?php foreach ($plans as $p): ?>
        <tr><td data-label="Plan"><strong><?= hr_e($p['name']) ?></strong> <?= $p['is_active'] ? '' : hr_badge('Archived') ?><br><small class="hr-muted"><?= hr_e($p['provider']) ?> · <?= hr_e($p['coverage']) ?></small></td>
          <td data-label="Type"><?= hr_e($p['type']) ?></td><td data-label="Shares" class="hr-num"><?= hr_money($p['employee_share']) ?> / <?= hr_money($p['employer_share']) ?></td>
          <td data-label="Members"><?= (int) $p['members'] ?></td><td data-label=""><button class="ui-action ui-action-edit ui-action-icon" data-ui-action="edit" type="button" aria-label="Edit <?= hr_e($p['name']) ?>" title="Edit <?= hr_e($p['name']) ?>"<?= hr_edit_attrs('planModal', 'Edit plan: ' . $p['name'], $planValues($p)) ?>></button></td></tr>
      <?php endforeach; ?>
      <?php if (!$plans) {
          echo hr_empty(5, 'No plans yet.');
      } ?>
      </tbody></table></div>
    </section>
    <section class="hr-card">
      <div class="hr-card-title">Enrollments</div>
      <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Employee</th><th>Plan</th><th>Dependents</th><th>Requested</th><th>Status</th><th></th></tr></thead><tbody>
      <?php foreach ($enrollments as $b): ?>
        <tr><td data-label="Employee"><?= hr_e($b['employee']) ?></td><td data-label="Plan"><?= hr_e($b['plan_name']) ?></td><td data-label="Dependents"><?= (int) $b['dependents'] ?></td>
          <td data-label="Requested"><?= hr_date($b['requested_at']) ?></td><td data-label="Status"><?= hr_badge($b['status']) ?></td>
          <td data-label=""><form method="post" class="hr-inline-form"><?= hr_csrf_field() ?><input type="hidden" name="enrollment_id" value="<?= hr_e($b['enrollment_id']) ?>">
            <?php if ($b['status'] === 'Pending'): ?><button class="ui-action ui-action-approve" name="action" value="approve">Approve</button><button class="ui-action ui-action-reject" name="action" value="reject">Reject</button>
            <?php elseif ($b['status'] === 'Active'): ?><button class="ui-action" name="action" value="cancel">Cancel</button><?php endif; ?></form></td></tr>
      <?php endforeach; ?>
      <?php if (!$enrollments) {
          echo hr_empty(6, 'No enrollments yet.');
      } ?>
      </tbody></table></div>
    </section>
  </div>
  <aside>
    <section class="hr-card">
      <div class="hr-card-title">Enroll an employee</div>
      <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="enroll">
        <label class="hr-field"><span>Employee</span><select name="employee_id" required><?= hr_employee_options() ?></select></label>
        <label class="hr-field"><span>Plan</span><select name="plan_id" required><?= hr_options_map(array_column(array_filter($plans, static fn ($p) => $p['is_active']), 'name', 'plan_id'), null, true) ?></select></label>
        <label class="hr-field"><span>Dependents</span><input type="number" name="dependents" min="0" max="10" value="0"></label>
        <button class="ui-button ui-button-primary" type="submit">Enroll (active now)</button>
      </form>
    </section>
  </aside>
</div>

<?php hr_shell_close(); ?>
</div>
<?php hr_edit_modal_open('planModal', $formPlanId !== '' || ($editing && !empty($editing['plan_id'])) ? 'Edit plan: ' . ($planForm['name'] ?? '') : 'Add plan', $formError !== '' || is_array($editing), $formError); ?>
<form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="save_plan"><input type="hidden" name="plan_id" id="plan_id" value="<?= hr_e($formPlanId ?: ($editing['plan_id'] ?? '')) ?>">
  <label class="hr-field"><span>Name</span><input name="name" id="plan_name" required maxlength="128" value="<?= hr_e($planForm['name'] ?? '') ?>"></label>
  <div class="hr-form-row"><label class="hr-field"><span>Provider</span><input name="provider" id="plan_provider" maxlength="128" value="<?= hr_e($planForm['provider'] ?? '') ?>"></label>
    <label class="hr-field"><span>Type<?php if (hr_can('benefits.manage') && hr_scope('benefits.manage') === 'all'): ?> · <a class="hr-link" href="<?= hr_e(app_url('/hr4/benefits/types.php')) ?>">Manage types</a><?php endif; ?></span><select name="type" id="plan_type" required><?= hr_options($planTypes, $planForm['type'] ?? ($benefitTypes[0] ?? '')) ?></select>
      <?php if (!$benefitTypes): ?><small>No active types are configured.</small><?php endif; ?></label></div>
  <label class="hr-field"><span>Coverage</span><textarea name="coverage" id="plan_coverage" rows="2"><?= hr_e($planForm['coverage'] ?? '') ?></textarea></label>
  <div class="hr-form-row"><label class="hr-field"><span>Employee share / month</span><input type="number" step="0.01" min="0" name="employee_share" id="plan_employee_share" value="<?= hr_e($planForm['employee_share'] ?? '0') ?>"></label>
    <label class="hr-field"><span>Employer share / month</span><input type="number" step="0.01" min="0" name="employer_share" id="plan_employer_share" value="<?= hr_e($planForm['employer_share'] ?? '0') ?>"></label></div>
  <label class="hr-check"><input type="checkbox" name="is_active" id="plan_is_active" value="1" <?= array_key_exists('is_active', $formValues) ? ($formValues['is_active'] ? 'checked' : '') : (($planForm['is_active'] ?? 1) ? 'checked' : '') ?>> Open for enrollment</label>
  <?= hr_edit_modal_footer(hr_self(), 'Save') ?>
</form>
<?php hr_edit_modal_close(); ?>
</body>
</html>
