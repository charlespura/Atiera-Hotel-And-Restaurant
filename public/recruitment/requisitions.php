<?php
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/fin.php'; // FIN budget check on approval (5100 Salaries and wages)
hr_require_any('recruitment.requisition.create', 'recruitment.requisition.approve');

$me = hr_me();
$canCreate = hr_can('recruitment.requisition.create');
$canApprove = hr_can('recruitment.requisition.approve');
$createScope = hr_scope('recruitment.requisition.create');

if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');

    if ($action === 'create' && $canCreate) {
        $departmentId = $createScope === 'all' ? hr_in('department_id') : (string) $me['department_id'];
        $positionId = hr_in('position_id');
        $slots = max(1, (int) hr_in('slots', '1'));
        $min = hr_num('salary_min');
        $max = hr_num('salary_max');
        if ($departmentId === '' || $positionId === '' || !hr_can('recruitment.requisition.create', ['department_id' => $departmentId])) {
            hr_flash('danger', 'Choose a department you manage and a position.');
        } elseif ($max && $min > $max) {
            hr_flash('danger', 'The minimum salary is higher than the maximum.');
        } else {
            $contractTypeId = hr_in('contract_type_id');
            if ($contractTypeId !== '' && !hr_val('SELECT 1 FROM contract_types WHERE contract_type_id = ? AND is_active = 1', [$contractTypeId])) {
                hr_flash('danger', 'Choose an active employment type, or select Any.');
            } else {
                $id = hr_uuid();
                hr_exec(
                    'INSERT INTO job_requisitions (requisition_id, department_id, position_id, contract_type_id, slots, reason, salary_min, salary_max, needed_by, justification, requested_by)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                    [$id, $departmentId, $positionId, $contractTypeId ?: null, $slots, hr_in('reason') === 'Replacement' ? 'Replacement' : 'New',
                     $min ?: null, $max ?: null, hr_date_in('needed_by'), hr_in('justification') ?: null, $me['user_id']]
                );
                hr_audit('hr1.requisition.create', ['requisition_id' => $id]);
                hr_notify_permission('recruitment.requisition.approve', $departmentId, 'job_requisitions', $id, 'Manpower request needs approval', $me['name'] . " requested $slots headcount.");
                hr_flash('success', 'Manpower request sent for approval.');
            }
        }
    }

    if (in_array($action, ['approve', 'reject', 'cancel'], true)) {
        $req = hr_one('SELECT * FROM job_requisitions WHERE requisition_id = ?', [hr_in('id')]);
        if (!$req || $req['status'] !== 'Pending') {
            hr_flash('warning', 'This request is no longer pending.');
        } elseif ($action === 'cancel') {
            if ($req['requested_by'] !== $me['user_id']) {
                hr_forbidden();
            }
            hr_exec("UPDATE job_requisitions SET status = 'Cancelled' WHERE requisition_id = ?", [$req['requisition_id']]);
            hr_flash('info', 'Request cancelled.');
        } else {
            if (!$canApprove) {
                hr_forbidden();
            }
            $budget = $action === 'approve' ? fin_requisition_budget($req) : ['ok' => true];
            $budgetReason = mb_substr(hr_in('budget_reason'), 0, 500);
            if ($req['requested_by'] === $me['user_id']) {
                hr_flash('danger', 'You cannot approve your own request. Another approver must review it.');
            } elseif (!$budget['ok'] && !(hr_can('budget.override') && mb_strlen($budgetReason) >= 10)) {
                hr_flash('danger', 'Over the FIN salaries budget: ' . fin_budget_summary($budget) . ' (about ' . $budget['months'] . ' month(s) of pay with 13th month). '
                    . (hr_can('budget.override') ? 'Write the reason to approve it over budget.' : 'Ask Finance to raise the budget in FIN → Budgets, then approve again.'));
            } elseif (!$budget['ok'] && !hr_step_up_confirmed()) {
                hr_flash('danger', 'Confirm your identity before you approve this request over budget.');
            } else {
                if (!$budget['ok']) {
                    fin_budget_override('job_requisitions', $req['requisition_id'], $req['department_id'], $budget, $budgetReason);
                    hr_exec('UPDATE job_requisitions SET budget_override_by = ?, budget_override_reason = ? WHERE requisition_id = ?', [$me['user_id'], $budgetReason, $req['requisition_id']]);
                }
                $status = $action === 'approve' ? 'Approved' : 'Rejected';
                hr_exec(
                    'UPDATE job_requisitions SET status = ?, approved_by = ?, approved_at = NOW(), review_note = ? WHERE requisition_id = ?',
                    [$status, $me['user_id'], hr_in('note') ?: null, $req['requisition_id']]
                );
                hr_audit('hr1.requisition.' . $action, ['requisition_id' => $req['requisition_id']]);
                hr_notify(
                    'employee',
                    $req['requested_by'],
                    null,
                    'job_requisitions',
                    $req['requisition_id'],
                    "Manpower request $status",
                    'Your manpower request was ' . strtolower($status) . '.'
                );
                hr_flash('success', "Request $status.");
            }
        }
    }
    hr_redirect(hr_self(['status' => hr_get('status')]));
}

$status = hr_get('status');
$where = ['1 = 1'];
$params = [];
if (!$canApprove || hr_scope('recruitment.requisition.approve') !== 'all') {
    if ($createScope === 'department') {
        $where[] = 'r.department_id = ?';
        $params[] = $me['department_id'] ?? '';
    } elseif ($createScope !== 'all') {
        $where[] = 'r.requested_by = ?';
        $params[] = $me['user_id'];
    }
}
$countRows = hr_all('SELECT r.status, COUNT(*) n FROM job_requisitions r WHERE ' . implode(' AND ', $where) . ' GROUP BY r.status', $params);
$counts = array_column($countRows, 'n', 'status');
if (in_array($status, ['Pending', 'Approved', 'Rejected', 'Cancelled'], true)) {
    $where[] = 'r.status = ?';
    $params[] = $status;
}
$requisitions = hr_all(
    'SELECT r.*, d.name AS department_name, p.title AS position_title, c.name AS contract_name,
            CONCAT(up.first_name, " ", up.last_name) AS requester_name, u.username AS requester_username,
            (SELECT COUNT(*) FROM job_postings jp WHERE jp.requisition_id = r.requisition_id) AS posting_count
       FROM job_requisitions r
       LEFT JOIN departments d ON d.department_id = r.department_id
       LEFT JOIN positions p ON p.position_id = r.position_id
       LEFT JOIN contract_types c ON c.contract_type_id = r.contract_type_id
       LEFT JOIN users u ON u.user_id = r.requested_by
       LEFT JOIN user_profiles up ON up.user_id = r.requested_by
      WHERE ' . implode(' AND ', $where) . '
      ORDER BY FIELD(r.status, "Pending", "Approved", "Rejected", "Cancelled"), r.created_at DESC',
    $params
);
$contracts = hr_all("SELECT contract_type_id, name FROM contract_types WHERE is_active = 1 AND name <> '' ORDER BY name");
$myDepartment = $me['department_id'] ? hr_val('SELECT name FROM departments WHERE department_id = ?', [$me['department_id']]) : null;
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
              <a class="ui-action ui-action-edit" href="<?= hr_e(app_url('/recruitment/postings.php?requisition=' . rawurlencode($r['requisition_id']))) ?>"><?= $r['posting_count'] ? 'View posting' : 'Create job posting' ?></a>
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
      <label class="hr-field"><span>Employment type<?php if (hr_scope('employee.edit') === 'all'): ?> · <a class="hr-link" href="<?= hr_e(app_url('/employee/contractType.php')) ?>">Manage types</a><?php endif; ?></span><select name="contract_type_id"><?= hr_options_map(array_column($contracts, 'name', 'contract_type_id'), hr_probationary_contract_type_id(), true, 'Any') ?></select></label>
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
