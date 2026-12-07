<?php
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/hr4.php';
require_once APP_ROOT . '/app/Support/log1.php'; // Logistics clearance (issued assets) and FIN final pay
hr_require_any('separation.clearance.sign', 'separation.approve');

const CLEARANCE_AREAS = ['Department', 'HR3', 'IT', 'Logistics', 'Payroll', 'Finance'];
$me = hr_me();
$canApprove = hr_can('separation.approve');
$separationTypes = array_column(hr_all('SELECT name FROM hr_separation_types WHERE is_active = 1 ORDER BY name'), 'name');
$resignationType = (string) hr_val("SELECT name FROM hr_separation_types WHERE system_key = 'resignation' AND is_active = 1");

/**
 * Who signs which clearance item, by permission: whoever approves separations signs any line; the department line
 * is the employee's department head (clearance at department scope); HR3, Payroll and Finance each have their own
 * separation.clearance.* permission (RBAC → Matrix).
 */
function separation_can_sign(string $area, array $employee): bool
{
    if (!hr_can('separation.clearance.sign', hr_target($employee))) {
        return false;
    }
    if (hr_can('separation.approve')) {
        return true;
    }
    return match ($area) {
        'Department' => hr_scope('separation.clearance.sign') === 'department'
            && hr_can('separation.clearance.sign', ['department_id' => $employee['department_id'], 'employee_id' => null]),
        'HR3' => hr_can('separation.clearance.hr3'),
        'Payroll' => hr_can('separation.clearance.payroll'),
        'Finance' => hr_can('separation.clearance.finance'),
        'Logistics' => hr_can('asset.manage'), // LOG1: every issued asset returned
        default => false,
    };
}

$separation = hr_in('id') !== '' ? hr_one('SELECT * FROM separations WHERE separation_id = ?', [hr_in('id')]) : null;
$employee = $separation ? hr_employee($separation['employee_id']) : null;
if ($separation && !hr_can('separation.clearance.sign', hr_target($employee)) && !$canApprove) {
    hr_forbidden();
}

if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');
    try {
        if ($action === 'create') {
            hr_require('separation.approve');
            $target = hr_employee(hr_in('employee_id'));
            $lastDay = hr_date_in('last_day');
            if (!$target || !in_array(hr_in('type'), $separationTypes, true) || !$lastDay || hr_in('reason') === '') {
                throw new RuntimeException('Choose the employee, type, last day and reason.');
            }
            if (hr_val("SELECT 1 FROM separations WHERE employee_id = ? AND status IN ('Pending','Clearance')", [$target['employee_id']])) {
                throw new RuntimeException('This employee already has a separation in progress.');
            }
            $id = hr_uuid();
            hr_exec(
                'INSERT INTO separations (separation_id, employee_id, type, reason, last_day, filed_by) VALUES (?, ?, ?, ?, ?, ?)',
                [$id, $target['employee_id'], hr_in('type'), hr_in('reason'), $lastDay, $me['user_id']]
            );
            hr_flash('success', 'Separation recorded. Approve it to start clearance.');
            hr_redirect(hr_self(['id' => $id]));
        }
        if (!$separation) {
            throw new RuntimeException('Separation not found.');
        }
        switch ($action) {
            case 'approve':
                hr_require('separation.approve');
                if ($separation['status'] !== 'Pending') {
                    throw new RuntimeException('Only a pending separation can be approved.');
                }
                hr_tx(function () use ($separation, $me) {
                    hr_exec("UPDATE separations SET status = 'Clearance', approved_by = ?, approved_at = NOW() WHERE separation_id = ?", [$me['user_id'], $separation['separation_id']]);
                    foreach (CLEARANCE_AREAS as $area) {
                        hr_exec('INSERT IGNORE INTO clearance_items (separation_id, area) VALUES (?, ?)', [$separation['separation_id'], $area]);
                    }
                });
                hr_notify_permission(
                    'separation.clearance.sign',
                    $employee['department_id'],
                    'separations',
                    $separation['separation_id'],
                    'Clearance to sign',
                    $employee['full_name'] . ' is leaving on ' . hr_date($separation['last_day']) . '. Sign your area on the Separation page.'
                );
                hr_flash('success', 'Approved. Clearance items were created for each area.');
                break;
            case 'reject':
                hr_require('separation.approve');
                hr_exec("UPDATE separations SET status = 'Rejected' WHERE separation_id = ? AND status = 'Pending'", [$separation['separation_id']]);
                hr_flash('info', 'Separation rejected.');
                break;
            case 'sign':
                $area = hr_in('area');
                if (!in_array($area, CLEARANCE_AREAS, true) || !separation_can_sign($area, $employee)) {
                    hr_forbidden('You cannot sign the ' . $area . ' clearance.');
                }
                if ($area === 'HR3' && ($issues = hr4_hr3_clearance_issues($employee))) {
                    throw new RuntimeException('HR3 cannot clear yet: ' . implode(', ', $issues) . '.');
                }
                if ($area === 'Logistics' && ($assets = log_employee_open_assets($employee['employee_id']))) {
                    throw new RuntimeException('Logistics cannot clear yet: still issued ' . implode(', ', array_map(static fn ($a) => $a['asset_tag'] . ' ' . $a['name'], $assets))
                        . '. Record the return in LOG1 → Assets (or mark it lost and add a deduction).');
                }
                hr_exec(
                    "UPDATE clearance_items SET status = 'Cleared', remarks = ?, signed_by = ?, signed_at = NOW() WHERE separation_id = ? AND area = ?",
                    [hr_in('remarks') ?: null, $me['user_id'], $separation['separation_id'], $area]
                );
                hr_flash('success', "$area clearance signed.");
                break;
            case 'exit_interview':
                hr_require('separation.approve');
                hr_exec(
                    'INSERT INTO exit_interviews (separation_id, main_reason, rating_job, rating_manager, rating_pay, would_return, comments) VALUES (?, ?, ?, ?, ?, ?, ?)
                         ON DUPLICATE KEY UPDATE main_reason = VALUES(main_reason), rating_job = VALUES(rating_job), rating_manager = VALUES(rating_manager),
                                                 rating_pay = VALUES(rating_pay), would_return = VALUES(would_return), comments = VALUES(comments)',
                    [$separation['separation_id'], hr_in('main_reason') ?: 'Other', max(1, min(5, (int) hr_in('rating_job'))), max(1, min(5, (int) hr_in('rating_manager'))),
                     max(1, min(5, (int) hr_in('rating_pay'))), isset($_POST['would_return']) ? 1 : 0, hr_in('comments') ?: null]
                );
                hr_flash('success', 'Exit interview saved.');
                break;
            case 'deductions':
                hr_require('separation.approve');
                hr_exec('UPDATE separations SET other_deductions = ? WHERE separation_id = ?', [max(0, hr_num('other_deductions')), $separation['separation_id']]);
                hr_flash('success', 'Final pay deductions updated.');
                break;
            case 'complete':
                hr_require('separation.approve');
                hr_step_up_require('complete a separation and deactivate the employee account');
                if ($separation['status'] !== 'Clearance') {
                    throw new RuntimeException('Approve the separation and finish clearance first.');
                }
                if ((int) hr_val("SELECT COUNT(*) FROM clearance_items WHERE separation_id = ? AND status <> 'Cleared'", [$separation['separation_id']]) > 0) {
                    throw new RuntimeException('Every clearance item must be signed first.');
                }
                $finalPay = hr4_final_pay($separation, $employee);
                hr4_complete_separation($separation, $employee, $finalPay);
                if ($finalPay['total'] > 0) {
                    fin_sync_hr_vouchers(); // final pay becomes a FIN payment voucher
                    hr_notify_permission(
                        'disbursement.release',
                        null,
                        'fin_vouchers',
                        (string) hr_val("SELECT voucher_id FROM fin_vouchers WHERE source_type = 'separations' AND source_id = ?", [$separation['separation_id']]),
                        'Final pay to release',
                        $employee['full_name'] . ': ' . hr_money($finalPay['total']) . '. Release it in FIN → Payments.'
                    );
                }
                hr_flash('success', $employee['full_name'] . ' is separated. Final pay ' . hr_money($finalPay['total']) . '. Their account is deactivated, so they can no longer sign in or clock in.');
                break;
        }
    } catch (RuntimeException $error) {
        hr_flash('danger', $error->getMessage());
    }
    hr_redirect(hr_self($separation ? ['id' => $separation['separation_id']] : []));
}

// Certificate of Employment (printable) for completed separations.
$coe = $separation && $separation['status'] === 'Completed' && hr_get('coe') === '1';

$items = $separation ? array_column(hr_all("SELECT c.*, u.username FROM clearance_items c LEFT JOIN users u ON u.user_id = c.signed_by WHERE c.separation_id = ?", [$separation['separation_id']]), null, 'area') : [];
$exit = $separation ? hr_one('SELECT * FROM exit_interviews WHERE separation_id = ?', [$separation['separation_id']]) : null;
$finalPay = $separation && $separation['status'] !== 'Completed' ? hr4_final_pay($separation, $employee) : ($separation ? json_decode((string) $separation['final_pay_breakdown'], true) : null);
$hr3Issues = $employee ? hr4_hr3_clearance_issues($employee) : [];
$openAssets = $employee ? log_employee_open_assets($employee['employee_id']) : [];
$finalPayVoucher = $separation && $separation['status'] === 'Completed'
    ? hr_one("SELECT voucher_no, status, released_at FROM fin_vouchers WHERE source_type = 'separations' AND source_id = ?", [$separation['separation_id']]) : null;

[$scopeSql, $scopeParams] = $canApprove && hr_scope('separation.approve') === 'all' ? ['1 = 1', []] : hr_scope_filter('separation.clearance.sign');
$list = hr_all(
    "SELECT s.*, CONCAT(e.first_name, ' ', e.last_name) AS name, d.name AS department_name,
            (SELECT COUNT(*) FROM clearance_items c WHERE c.separation_id = s.separation_id AND c.status = 'Cleared') AS cleared
       FROM separations s JOIN employees e ON e.employee_id = s.employee_id LEFT JOIN departments d ON d.department_id = e.department_id
      WHERE $scopeSql AND s.status <> 'Cancelled'
      ORDER BY FIELD(s.status, 'Pending', 'Clearance', 'Completed', 'Rejected'), s.last_day",
    $scopeParams
);
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head($coe ? 'Certificate of Employment' : 'Separation'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Separation', 'separation'); ?>

<?php if ($coe): ?>
  <p class="hr-no-print"><a class="hr-link" href="<?= hr_e(hr_self(['id' => $separation['separation_id']])) ?>">← Back</a> · <button class="ui-action" type="button" onclick="window.print()">Print</button></p>
  <div class="hr-doc" style="line-height:1.7">
    <p style="text-align:center"><img src="<?= hr_e(app_url('/picture/logo2.png')) ?>" alt="" width="56" height="56"><br><strong>ATIERA Hotel &amp; Restaurant</strong></p>
    <h2 style="text-align:center;letter-spacing:.1em">CERTIFICATE OF EMPLOYMENT</h2>
    <p>This is to certify that <strong><?= hr_e($employee['full_name']) ?></strong> was employed by ATIERA Hotel &amp; Restaurant as
      <strong><?= hr_e($employee['position_title']) ?></strong> in the <?= hr_e($employee['department_name']) ?> department
      from <strong><?= hr_date($employee['hire_date'], 'F j, Y') ?></strong> to <strong><?= hr_date($separation['last_day'], 'F j, Y') ?></strong>.</p>
    <p>This certification is issued upon the request of the above-named person for whatever legal purpose it may serve.</p>
    <p>Issued on <?= date('F j, Y') ?>.</p>
    <p style="margin-top:48px">______________________________<br>Human Resources Department</p>
  </div>
<?php elseif ($separation): ?>
  <p><a class="hr-link" href="<?= hr_e(hr_self()) ?>">← All separations</a></p>
  <div class="hr-split">
  <div>
    <section class="hr-card">
      <div class="hr-card-title"><span><?= hr_e($employee['full_name']) ?> · <?= hr_e($separation['type']) ?> <?= hr_badge($separation['status']) ?></span>
        <?php if ($separation['status'] === 'Completed'): ?><a class="ui-action" href="<?= hr_e(hr_self(['id' => $separation['separation_id'], 'coe' => 1])) ?>">Certificate of Employment</a><?php endif; ?></div>
      <dl class="hr-kv"><dt>Position</dt><dd><?= hr_e($employee['position_title']) ?> · <?= hr_e($employee['department_name']) ?></dd>
        <dt>Hired</dt><dd><?= hr_date($employee['hire_date']) ?></dd><dt>Last day</dt><dd><?= hr_date($separation['last_day']) ?></dd>
        <dt>Reason</dt><dd><?= hr_e($separation['reason']) ?></dd><dt>Filed</dt><dd><?= hr_datetime($separation['created_at']) ?></dd></dl>
      <?php if ($separation['status'] === 'Pending' && $canApprove): ?>
        <form method="post" class="hr-actions" style="margin-top:12px"><?= hr_csrf_field() ?><input type="hidden" name="id" value="<?= hr_e($separation['separation_id']) ?>">
          <button class="ui-button ui-button-primary" name="action" value="approve">Approve and start clearance</button><button class="ui-button ui-button-danger" name="action" value="reject">Reject</button></form>
      <?php endif; ?>
    </section>

    <?php if ($items): ?>
    <section class="hr-card">
      <div class="hr-card-title">Clearance</div>
      <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Area</th><th>Status</th><th>Signed</th><th></th></tr></thead><tbody>
      <?php foreach (CLEARANCE_AREAS as $area): $item = $items[$area] ?? null;
          if (!$item) {
              continue;
          } ?>
        <tr><td data-label="Area"><strong><?= hr_e($area) ?></strong><?= $area === 'HR3' && $hr3Issues && $item['status'] !== 'Cleared' ? '<br><small class="hr-muted">Open in HR3: ' . hr_e(implode(', ', $hr3Issues)) . '</small>' : '' ?>
          <?= $area === 'Logistics' && $openAssets && $item['status'] !== 'Cleared' ? '<br><small class="hr-muted">Still issued: ' . hr_e(implode(', ', array_map(static fn ($a) => $a['asset_tag'] . ' ' . $a['name'], $openAssets))) . '</small>' : '' ?></td>
          <td data-label="Status"><?= hr_badge($item['status']) ?></td>
          <td data-label="Signed"><?= $item['signed_at'] ? hr_e($item['username']) . ' · ' . hr_datetime($item['signed_at']) . ($item['remarks'] ? '<br><small class="hr-muted">' . hr_e($item['remarks']) . '</small>' : '') : '—' ?></td>
          <td data-label=""><?php if ($item['status'] !== 'Cleared' && $separation['status'] === 'Clearance' && separation_can_sign($area, $employee)): ?>
            <form method="post" class="hr-inline-form"><?= hr_csrf_field() ?><input type="hidden" name="id" value="<?= hr_e($separation['separation_id']) ?>"><input type="hidden" name="area" value="<?= hr_e($area) ?>">
              <input class="hr-input" name="remarks" placeholder="Remarks" maxlength="500"><button class="ui-action ui-action-approve" name="action" value="sign">Clear</button></form>
          <?php endif; ?></td></tr>
      <?php endforeach; ?>
      </tbody></table></div>
    </section>
    <?php endif; ?>

    <?php if ($canApprove && $separation['status'] !== 'Rejected'): ?>
    <section class="hr-card">
      <div class="hr-card-title">Exit interview</div>
      <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="id" value="<?= hr_e($separation['separation_id']) ?>"><input type="hidden" name="action" value="exit_interview">
        <div class="hr-form-row">
          <label class="hr-field"><span>Main reason</span><select name="main_reason"><?= hr_options(['Career growth', 'Compensation', 'Work schedule', 'Management', 'Personal', 'Relocation', 'Other'], $exit['main_reason'] ?? null) ?></select></label>
          <label class="hr-field"><span>Job (1–5)</span><input type="number" name="rating_job" min="1" max="5" value="<?= (int) ($exit['rating_job'] ?? 3) ?>"></label>
          <label class="hr-field"><span>Manager (1–5)</span><input type="number" name="rating_manager" min="1" max="5" value="<?= (int) ($exit['rating_manager'] ?? 3) ?>"></label>
          <label class="hr-field"><span>Pay (1–5)</span><input type="number" name="rating_pay" min="1" max="5" value="<?= (int) ($exit['rating_pay'] ?? 3) ?>"></label>
        </div>
        <label class="hr-check"><input type="checkbox" name="would_return" value="1" <?= !empty($exit['would_return']) ? 'checked' : '' ?>> Would return / recommend ATIERA</label>
        <label class="hr-field"><span>Comments</span><textarea name="comments" rows="2"><?= hr_e($exit['comments'] ?? '') ?></textarea></label>
        <button class="ui-button ui-button-secondary" type="submit"><?= $exit ? 'Update' : 'Save' ?> exit interview</button>
      </form>
    </section>
    <?php endif; ?>
  </div>

  <aside>
    <?php if ($finalPay): ?>
    <section class="hr-card">
      <div class="hr-card-title">Final pay <small><?= $separation['status'] === 'Completed' ? 'final' : 'estimate' ?></small></div>
      <dl class="hr-kv">
        <dt>Unpaid salary</dt><dd><?= hr_money($finalPay['final_salary']) ?> <small class="hr-muted"><?= (int) $finalPay['unpaid_days'] ?> day(s) from <?= hr_date($finalPay['salary_from']) ?></small></dd>
        <dt>Unused leave</dt><dd><?= hr_money($finalPay['leave_pay']) ?> <small class="hr-muted"><?= hr_e($finalPay['leave_days']) ?> convertible day(s)</small></dd>
        <dt>13th month (pro-rated)</dt><dd><?= hr_money($finalPay['thirteenth_month']) ?></dd>
        <dt>Less deductions</dt><dd>−<?= hr_money($finalPay['other_deductions']) ?></dd>
        <?php if (($finalPay['loan_balance'] ?? 0) > 0): ?>
          <dt>Less loans and cash advances</dt><dd>−<?= hr_money($finalPay['loan_deduction']) ?>
            <?php if ($finalPay['loan_deduction'] < $finalPay['loan_balance']): ?><small class="hr-muted"><?= hr_money($finalPay['loan_balance'] - $finalPay['loan_deduction']) ?> more is owed than final pay covers</small><?php endif; ?></dd>
        <?php endif; ?>
        <dt><strong>Total</strong></dt><dd><strong><?= hr_money($finalPay['total']) ?></strong></dd>
      </dl>
      <?php if ($canApprove && $separation['status'] === 'Clearance'): ?>
        <form method="post" class="hr-inline-form" style="margin-top:10px"><?= hr_csrf_field() ?><input type="hidden" name="id" value="<?= hr_e($separation['separation_id']) ?>"><input type="hidden" name="action" value="deductions">
          <input class="hr-input" type="number" step="0.01" min="0" name="other_deductions" value="<?= hr_e($separation['other_deductions']) ?>" title="Unreturned items and other deductions (loans in HR4 Loans are deducted automatically)"><button class="ui-action">Update deductions</button></form>
      <?php endif; ?>
      <?php if ($separation['status'] === 'Completed' && (float) $separation['final_pay_amount'] > 0): ?>
        <p style="margin:10px 0 0"><?= $separation['final_pay_paid_at'] ? hr_badge('Paid') . ' by FIN on ' . hr_datetime($separation['final_pay_paid_at'])
                : hr_badge('Pending') . ' waiting for release in FIN → Payments' . ($finalPayVoucher ? ' (' . hr_e($finalPayVoucher['voucher_no']) . ')' : '') ?></p>
      <?php endif; ?>
      <p class="hr-muted" style="font-size:12px">DOLE requires final pay within 30 days of separation. Taxes on final pay are not computed here.</p>
    </section>
    <?php endif; ?>
    <?php if ($canApprove && $separation['status'] === 'Clearance'): ?>
    <section class="hr-card">
      <div class="hr-card-title">Complete separation</div>
      <p class="hr-muted">Sets the employee to Terminated, deactivates their login (blocks HR3 sign-in and clock-in), removes shifts after the last day and records the final pay.</p>
      <form method="post"><?= hr_csrf_field() ?><input type="hidden" name="id" value="<?= hr_e($separation['separation_id']) ?>">
        <button data-step-up data-ui-confirm="Complete this separation? This deactivates the account." data-ui-confirm-message="The employee is set to Terminated, their login and HR3 clock-in are disabled and future shifts are removed." data-ui-confirm-accept="Complete separation" class="ui-button ui-button-danger" name="action" value="complete" <?= count(array_filter($items, static fn ($i) => $i['status'] !== 'Cleared')) ? 'disabled' : '' ?>>Complete separation</button></form>
    </section>
    <?php endif; ?>
  </aside>
  </div>
<?php else: ?>
  <div class="<?= $canApprove ? 'hr-split hr-split-form' : '' ?>">
    <section class="hr-card">
      <div class="hr-card-title">Separations <small>Resignation → approval → clearance → final pay → account closed</small></div>
      <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Employee</th><th>Type</th><th>Last day</th><th>Clearance</th><th>Status</th><th></th></tr></thead><tbody>
      <?php foreach ($list as $s): ?>
        <tr><td data-label="Employee"><?= hr_e($s['name']) ?><br><small class="hr-muted"><?= hr_e($s['department_name']) ?></small></td><td data-label="Type"><?= hr_e($s['type']) ?></td>
          <td data-label="Last day"><?= hr_date($s['last_day']) ?></td><td data-label="Clearance"><?= in_array($s['status'], ['Clearance', 'Completed'], true) ? (int) $s['cleared'] . '/' . count(CLEARANCE_AREAS) : '—' ?></td>
          <td data-label="Status"><?= hr_badge($s['status']) ?></td><td data-label=""><a class="ui-action" href="<?= hr_e(hr_self(['id' => $s['separation_id']])) ?>">Open</a></td></tr>
      <?php endforeach; ?>
      <?php if (!$list) {
          echo hr_empty(6, 'No separations.');
      } ?>
      </tbody></table></div>
    </section>
    <?php if ($canApprove): ?>
    <aside class="hr-card">
      <div class="hr-card-title">Record a separation</div>
      <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="create">
        <label class="hr-field"><span>Employee</span><select name="employee_id" required><?= hr_employee_options(null, hr_get('employee')) ?></select></label>
        <label class="hr-field"><span>Type<?php if (hr_can('separation.approve') && hr_scope('separation.approve') === 'all'): ?> · <a class="hr-link" href="<?= hr_e(app_url('/separation/types.php')) ?>">Manage types</a><?php endif; ?></span><select name="type" required><?= hr_options($separationTypes, hr_get('type') ?: ($resignationType ?: ($separationTypes[0] ?? ''))) ?></select></label>
        <label class="hr-field"><span>Last working day</span><input type="date" name="last_day" required></label>
        <label class="hr-field"><span>Reason</span><textarea name="reason" rows="3" required></textarea></label>
        <button class="ui-button ui-button-primary" type="submit">Save</button>
      </form>
      <p class="hr-muted">Employees file their own resignation in Self-Service.</p>
    </aside>
    <?php endif; ?>
  </div>
<?php endif; ?>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
