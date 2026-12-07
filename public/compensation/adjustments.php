<?php
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/hr.php';
hr_require_any('compensation.manage', 'compensation.approve');

$me = hr_me();

if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');
    if ($action === 'propose') {
        hr_require('compensation.manage');
        $employee = hr_employee(hr_in('employee_id'));
        $proposed = hr_num('proposed_salary');
        if (!$employee || $proposed <= 0 || hr_in('reason') === '') {
            hr_flash('danger', 'Choose an employee, a new salary and a reason.');
        } elseif (hr_val("SELECT 1 FROM compensation_adjustments WHERE employee_id = ? AND status = 'Pending'", [$employee['employee_id']])) {
            hr_flash('warning', 'This employee already has a pending adjustment.');
        } else {
            $id = hr_uuid();
            hr_exec(
                'INSERT INTO compensation_adjustments (adjustment_id, employee_id, current_salary, proposed_salary, reason, effective_date, requested_by) VALUES (?, ?, ?, ?, ?, ?, ?)',
                [$id, $employee['employee_id'], (float) $employee['salary_amount'], $proposed, hr_in('reason'), hr_date_in('effective_date') ?? date('Y-m-d'), $me['user_id']]
            );
            hr_notify_permission('compensation.approve', $employee['department_id'], 'compensation_adjustments', $id, 'Salary adjustment needs approval', $employee['full_name'] . ': ' . hr_money($employee['salary_amount']) . ' → ' . hr_money($proposed));
            hr_flash('success', 'Adjustment proposed. An approver must review it.');
        }
    }
    if (in_array($action, ['approve', 'reject'], true)) {
        hr_require('compensation.approve');
        $adj = hr_one("SELECT * FROM compensation_adjustments WHERE adjustment_id = ? AND status = 'Pending'", [hr_in('adjustment_id')]);
        if (!$adj) {
            hr_flash('warning', 'This adjustment is no longer pending.');
        } elseif ($adj['requested_by'] === $me['user_id']) {
            hr_flash('danger', 'You proposed this adjustment, so another approver must decide.');
        } else {
            hr_tx(function () use ($adj, $action, $me) {
                hr_exec(
                    'UPDATE compensation_adjustments SET status = ?, approved_by = ?, decided_at = NOW() WHERE adjustment_id = ?',
                    [$action === 'approve' ? 'Approved' : 'Rejected', $me['user_id'], $adj['adjustment_id']]
                );
                if ($action === 'approve') {
                    // The new salary feeds the next payroll computation.
                    $emp = hr_employee($adj['employee_id']);
                    hr_exec('UPDATE employees SET salary_amount = ? WHERE employee_id = ?', [$adj['proposed_salary'], $adj['employee_id']]);
                    hr_exec(
                        "INSERT INTO employee_job_history (history_id, employee_id, change_type, from_department_id, to_department_id, from_position_id, to_position_id, from_salary, to_salary, effective_date, remarks, changed_by)
                             VALUES (?, ?, 'Salary', ?, ?, ?, ?, ?, ?, ?, ?, ?)",
                        [hr_uuid(), $adj['employee_id'], $emp['department_id'], $emp['department_id'], $emp['position_id'], $emp['position_id'],
                         $adj['current_salary'], $adj['proposed_salary'], $adj['effective_date'], mb_substr($adj['reason'], 0, 500), $me['user_id']]
                    );
                }
            });
            hr_audit('hr4.compensation.' . $action, ['adjustment_id' => $adj['adjustment_id']]);
            hr_flash('success', $action === 'approve' ? 'Approved. The new salary is used from the next payroll computation.' : 'Adjustment rejected.');
        }
    }
    hr_redirect(hr_self());
}

$rows = hr_all("SELECT a.*, CONCAT(e.first_name, ' ', e.last_name) AS name, p.title AS position_title, p.grade, g.min_salary, g.max_salary, u.username AS requester
                  FROM compensation_adjustments a JOIN employees e ON e.employee_id = a.employee_id LEFT JOIN positions p ON p.position_id = e.position_id
                  LEFT JOIN salary_grades g ON g.code = p.grade LEFT JOIN users u ON u.user_id = a.requested_by
                 ORDER BY a.status = 'Pending' DESC, a.created_at DESC");
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Salary adjustments'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Compensation', 'compensation'); ?>

<div class="hr-split hr-split-form">
  <section class="hr-card">
    <div class="hr-card-title">Salary adjustments <small>Merit increases and corrections; approval updates the employee's salary for payroll</small></div>
    <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Employee</th><th class="hr-num">Current → proposed</th><th>Reason</th><th>Effective</th><th>Status</th><th></th></tr></thead><tbody>
    <?php foreach ($rows as $r): $pct = $r['current_salary'] > 0 ? round(($r['proposed_salary'] - $r['current_salary']) / $r['current_salary'] * 100, 1) : 0;
        $outside = $r['min_salary'] && ($r['proposed_salary'] < $r['min_salary'] || $r['proposed_salary'] > $r['max_salary']); ?>
      <tr><td data-label="Employee"><?= hr_e($r['name']) ?><br><small class="hr-muted"><?= hr_e($r['position_title']) ?><?= $r['grade'] ? ' · ' . hr_e($r['grade']) : '' ?></small></td>
        <td data-label="Salary" class="hr-num"><?= hr_money($r['current_salary']) ?> → <strong><?= hr_money($r['proposed_salary']) ?></strong><br><small class="hr-muted"><?= $pct >= 0 ? '+' : '' ?><?= $pct ?>%<?= $outside ? ' · outside grade range' : '' ?></small></td>
        <td data-label="Reason"><?= hr_e($r['reason']) ?><br><small class="hr-muted">by <?= hr_e($r['requester']) ?></small></td>
        <td data-label="Effective"><?= hr_date($r['effective_date']) ?></td>
        <td data-label="Status"><?= hr_badge($r['status']) ?></td>
        <td data-label=""><?php if ($r['status'] === 'Pending' && hr_can('compensation.approve') && $r['requested_by'] !== $me['user_id']): ?>
          <form method="post" class="hr-inline-form"><?= hr_csrf_field() ?><input type="hidden" name="adjustment_id" value="<?= hr_e($r['adjustment_id']) ?>">
            <button class="ui-action ui-action-approve" name="action" value="approve">Approve</button><button class="ui-action ui-action-reject" name="action" value="reject">Reject</button></form>
        <?php endif; ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$rows) {
        echo hr_empty(6, 'No salary adjustments yet.');
    } ?>
    </tbody></table></div>
  </section>
  <?php if (hr_can('compensation.manage')): ?>
  <aside class="hr-card">
    <div class="hr-card-title">Propose an adjustment</div>
    <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="propose">
      <label class="hr-field"><span>Employee</span><select name="employee_id" required><?= hr_employee_options() ?></select></label>
      <label class="hr-field"><span>New monthly salary</span><input type="number" step="0.01" min="1" name="proposed_salary" required></label>
      <label class="hr-field"><span>Effective date</span><input type="date" name="effective_date" value="<?= date('Y-m-d') ?>"></label>
      <label class="hr-field"><span>Reason</span><textarea name="reason" rows="2" required maxlength="500" placeholder="Annual merit increase, rating 4/5"></textarea></label>
      <button class="ui-button ui-button-primary" type="submit">Propose</button>
    </form>
  </aside>
  <?php endif; ?>
</div>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
