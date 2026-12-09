<?php
/**
 * hr1/recruitment/requisitions.php, drawn by app/Http/Controllers/Hr1/Recruitment/RequisitionsController.php.
 *
 * Values from the controller: $canApprove, $canCreate, $contracts, $counts, $createScope, $me, $myDepartment, $requisitions, $status.
 */
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Manpower requisitions'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Recruitment', 'recruitment'); ?>

<div class="hr-split hr-split-form">
  <section class="hr-card">
    <div class="hr-card-title">Manpower requests <small>Step 1 of hiring: a department asks for headcount</small></div>
    <div class="hr-pills" style="margin-bottom:12px">
      <a class="hr-pill<?= $status === '' ? ' is-active' : '' ?>" href="<?= hr_e(hr_self()) ?>">All</a>
      <?php foreach (['Pending', 'Approved', 'Rejected', 'Cancelled'] as $s): ?>
        <a class="hr-pill<?= $status === $s ? ' is-active' : '' ?>" href="<?= hr_e(hr_self(['status' => $s])) ?>"><?= $s ?><span class="hr-count"><?= (int) ($counts[$s] ?? 0) ?></span></a>
      <?php endforeach; ?>
    </div>
    <div class="ui-table-scroll"><table class="ui-table">
      <thead><tr><th>Position</th><th>Department</th><th>Slots</th><th>Salary range</th><th>Requested</th><th>Status</th><th>Actions</th></tr></thead>
      <tbody>
      <?php foreach ($requisitions as $r): ?>
        <tr>
          <td data-label="Position"><strong><?= hr_e($r['position_title']) ?></strong><br><small class="hr-muted"><?= hr_e($r['reason']) ?> · <?= hr_e($r['contract_name'] ?? 'Any contract') ?><?= $r['needed_by'] ? ' · needed by ' . hr_date($r['needed_by']) : '' ?></small>
            <?php if ($r['justification']): ?><br><small><?= hr_e($r['justification']) ?></small><?php endif; ?></td>
          <td data-label="Department"><?= hr_e($r['department_name']) ?></td>
          <td data-label="Slots" class="hr-num"><?= (int) $r['slots'] ?></td>
          <td data-label="Salary"><?= $r['salary_min'] ? hr_money($r['salary_min']) . ' – ' . hr_money($r['salary_max']) : '—' ?></td>
          <td data-label="Requested"><?= hr_e(trim((string) $r['requester_name']) ?: $r['requester_username']) ?><br><small class="hr-muted"><?= hr_date($r['created_at']) ?></small></td>
          <td data-label="Status"><?= hr_badge($r['status']) ?><?php if ($r['review_note']): ?><br><small class="hr-muted"><?= hr_e($r['review_note']) ?></small><?php endif; ?>
            <?php if ($r['budget_override_reason']): ?><br><?= hr_badge('Over budget') ?> <small class="hr-muted"><?= hr_e($r['budget_override_reason']) ?></small><?php endif; ?></td>
          <td data-label="Actions">
            <div class="hr-actions">
            <?php if ($r['status'] === 'Pending' && $canApprove && $r['requested_by'] !== $me['user_id']): $budget = fin_requisition_budget($r); ?>
              <small class="hr-muted"><?= $budget['need'] > 0 ? 'FIN budget: ' . ($budget['ok'] ? 'within the salaries budget' : '<strong>over</strong> · ' . hr_e(fin_budget_summary($budget))) : 'No salary range, so no budget check' ?></small>
              <form method="post" class="hr-inline-form"><?= hr_csrf_field() ?><input type="hidden" name="id" value="<?= hr_e($r['requisition_id']) ?>">
                <input class="hr-input" name="note" placeholder="Note (optional)" maxlength="500">
                <?php if (!$budget['ok'] && hr_can('budget.override')): ?><input class="hr-input" name="budget_reason" placeholder="Reason to approve over budget" maxlength="500"><?php endif; ?>
                <button class="ui-action ui-action-approve" name="action" value="approve"<?= !$budget['ok'] && hr_can('budget.override') ? ' data-step-up="override this budget"' : '' ?>>Approve</button>
                <button class="ui-action ui-action-reject" name="action" value="reject">Reject</button>
              </form>
            <?php elseif ($r['status'] === 'Pending' && $r['requested_by'] === $me['user_id']): ?>
              <span class="hr-muted">Waiting for approval</span>
              <form method="post" class="hr-inline-form"><?= hr_csrf_field() ?><input type="hidden" name="id" value="<?= hr_e($r['requisition_id']) ?>">
                <button class="ui-action" name="action" value="cancel">Cancel</button></form>
            <?php elseif ($r['status'] === 'Approved' && hr_can('recruitment.job.manage')): ?>
              <a class="ui-action ui-action-edit" href="<?= hr_e(app_url('/hr1/recruitment/postings.php?requisition=' . rawurlencode($r['requisition_id']))) ?>"><?= $r['posting_count'] ? 'View posting' : 'Create job posting' ?></a>
            <?php else: ?>—<?php endif; ?>
            </div>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$requisitions) {
          echo hr_empty(7, 'No manpower requests yet.');
      } ?>
      </tbody>
    </table></div>
  </section>

  <?php if ($canCreate): ?>
  <section class="hr-card">
    <div class="hr-card-title">New manpower request</div>
    <form method="post" class="hr-form">
      <?= hr_csrf_field() ?><input type="hidden" name="action" value="create">
      <?php if ($createScope === 'all'): ?>
        <label class="hr-field"><span>Department</span><select name="department_id" required><?= hr_department_options() ?></select></label>
      <?php else: ?>
        <label class="hr-field"><span>Department</span><input value="<?= hr_e($myDepartment ?? 'Your department is not set') ?>" disabled></label>
      <?php endif; ?>
      <label class="hr-field"><span>Position</span><select name="position_id" required><?= hr_position_options() ?></select></label>
      <div class="hr-form-row">
        <label class="hr-field"><span>Slots</span><input type="number" name="slots" min="1" max="50" value="1" required></label>
        <label class="hr-field"><span>Reason</span><select name="reason"><?= hr_options(['New', 'Replacement']) ?></select></label>
      </div>
      <label class="hr-field"><span>Employment type<?php if (hr_scope('employee.edit') === 'all'): ?> · <a class="hr-link" href="<?= hr_e(app_url('/shared/employee/contract-type.php')) ?>">Manage types</a><?php endif; ?></span><select name="contract_type_id"><?= hr_options_map(array_column($contracts, 'name', 'contract_type_id'), hr_probationary_contract_type_id(), true, 'Any') ?></select></label>
      <div class="hr-form-row">
        <label class="hr-field"><span>Salary from (monthly)</span><input type="number" name="salary_min" min="0" step="0.01"></label>
        <label class="hr-field"><span>Salary to</span><input type="number" name="salary_max" min="0" step="0.01"></label>
      </div>
      <label class="hr-field"><span>Needed by</span><input type="date" name="needed_by"></label>
      <label class="hr-field"><span>Justification</span><textarea name="justification" rows="3" maxlength="2000" placeholder="Why is this headcount needed?"></textarea></label>
      <button class="ui-button ui-button-primary" type="submit">Send for approval</button>
    </form>
  </section>
  <?php endif; ?>
</div>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
