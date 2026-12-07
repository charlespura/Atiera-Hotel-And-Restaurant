<?php
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/hr.php';
hr_require('employee.sensitive.view');

$me = hr_me();
$employeeId = hr_in('employee') ?: (string) $me['employee_id'];
$employee = hr_employee($employeeId);
if (!$employee) {
    hr_forbidden('Employee not found.');
}
hr_require('employee.sensitive.view', hr_target($employee));
// HR admins and payroll staff maintain these; employees see their own.
$canEdit = hr_can('employee.edit', hr_target($employee)) || hr_can('payroll.run');
$isOwnView = $employeeId === $me['employee_id'] && hr_scope('employee.sensitive.view') === 'own';

if (hr_is_post()) {
    hr_csrf_check();
    if (!$canEdit) {
        hr_forbidden();
    }
    try {
        $action = hr_in('action') ?: 'save';
        if ($action === 'confirm_bank_change') {
            hr_step_up_require('confirm an employee bank account change');
            $changeId = hr_in('change_id');
            $change = hr_one("SELECT * FROM employee_bank_changes WHERE change_id = ? AND employee_id = ? AND status = 'Pending'", [$changeId, $employeeId]);
            if (!$change) {
                throw new RuntimeException('That bank account change is no longer waiting for confirmation.');
            }
            if ($change['requested_by'] === $me['user_id']) {
                throw new RuntimeException('The person who entered this bank change cannot confirm it.');
            }
            $plainAccount = hr_decrypt($change['new_account_no']);
            if (!$plainAccount) {
                throw new RuntimeException('The proposed account number could not be decrypted. Check HR_DATA_KEY and try again.');
            }
            hr_tx(function () use ($change, $plainAccount, $me, $employeeId) {
                $locked = hr_one("SELECT change_id FROM employee_bank_changes WHERE change_id = ? AND status = 'Pending' FOR UPDATE", [$change['change_id']]);
                if (!$locked) {
                    throw new RuntimeException('Another HR person already confirmed this change.');
                }
                hr_exec(
                    'UPDATE employee_bank_accounts SET bank_name = ?, account_name = ?, account_no = ? WHERE employee_id = ?',
                    [$change['new_bank_name'], $change['new_account_name'], hr_encrypt($plainAccount), $employeeId]
                );
                hr_exec("UPDATE employee_bank_changes SET status = 'Confirmed', confirmed_by = ?, confirmed_at = NOW() WHERE change_id = ? AND status = 'Pending'", [$me['user_id'], $change['change_id']]);
            });
            $last4 = (string) $change['new_account_last4'];
            hr_audit('hr4.employee.bank.change.confirm', ['employee_id' => $employeeId, 'old_last4' => $change['old_account_last4'], 'new_last4' => $last4, 'institution' => $change['new_bank_name']], $employee['user_id']);
            if (!empty($employee['user_id'])) {
                hr_notify(
                    'employee',
                    (string) $employee['user_id'],
                    null,
                    'employee_bank_changes',
                    $change['change_id'],
                    'Payroll bank account changed',
                    'Your payroll bank account was changed to ••••' . $last4 . ' on ' . date('M j') . '. If this was not you, tell HR now.'
                );
            }
            hr_flash('success', 'The bank account change was confirmed. Payroll will use the new account.');
        } else {
            $hasBankInput = hr_in('bank_name') !== '' || hr_in('account_no') !== '' || hr_in('account_name') !== '';
            if ($hasBankInput) {
                hr_step_up_require('change payroll bank details');
                if (hr_in('bank_name') === '' || hr_in('account_no') === '') {
                    throw new RuntimeException('Enter both the bank and account number, or leave the bank fields blank.');
                }
            }
            // Numbers are encrypted at rest (app/Support/crypto.php); only this page and payroll decrypt them.
            $clean = static fn ($key) => hr_encrypt(preg_replace('/[^0-9A-Za-z-]/', '', hr_in($key)) ?: null);
            $bank = hr_decrypt_row(hr_one('SELECT * FROM employee_bank_accounts WHERE employee_id = ?', [$employeeId]), ['account_no']) ?? [];
            $tasksClosed = 0;
            $bankRequestId = null;
            hr_tx(function () use ($employeeId, $clean, $me, &$tasksClosed, &$bankRequestId, $bank, $hasBankInput) {
                hr_exec(
                    'INSERT INTO employee_government_ids (employee_id, sss_no, philhealth_no, pagibig_no, tin) VALUES (?, ?, ?, ?, ?)
                         ON DUPLICATE KEY UPDATE sss_no = VALUES(sss_no), philhealth_no = VALUES(philhealth_no), pagibig_no = VALUES(pagibig_no), tin = VALUES(tin)',
                    [$employeeId, $clean('sss_no'), $clean('philhealth_no'), $clean('pagibig_no'), $clean('tin')]
                );
                if ($hasBankInput) {
                    $newAccount = preg_replace('/[^0-9A-Za-z-]/', '', hr_in('account_no'));
                    $newBank = mb_substr(trim(hr_in('bank_name')), 0, 64);
                    $newName = mb_substr(trim(hr_in('account_name')) ?: '', 0, 128);
                    $changed = !$bank || (string) $bank['account_no'] !== $newAccount || (string) $bank['bank_name'] !== $newBank || (string) $bank['account_name'] !== $newName;
                    if (!$bank) {
                        hr_exec(
                            'INSERT INTO employee_bank_accounts (employee_id, bank_name, account_name, account_no) VALUES (?, ?, ?, ?)
                                 ON DUPLICATE KEY UPDATE bank_name = VALUES(bank_name), account_name = VALUES(account_name), account_no = VALUES(account_no)',
                            [$employeeId, $newBank, $newName, hr_encrypt($newAccount)]
                        );
                    } elseif ($changed) {
                        if (hr_val("SELECT 1 FROM employee_bank_changes WHERE employee_id = ? AND status = 'Pending'", [$employeeId])) {
                            throw new RuntimeException('A bank account change is already waiting for another HR person to confirm.');
                        }
                        $digits = preg_replace('/[^0-9A-Za-z]/', '', (string) $newAccount);
                        $oldDigits = preg_replace('/[^0-9A-Za-z]/', '', (string) $bank['account_no']);
                        $bankRequestId = hr_uuid();
                        hr_exec(
                            "INSERT INTO employee_bank_changes (change_id, employee_id, old_account_last4, new_bank_name, new_account_name, new_account_no, new_account_last4, requested_by, status)
                                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'Pending')",
                            [$bankRequestId, $employeeId, substr($oldDigits, -4), $newBank, $newName, hr_encrypt($newAccount), substr($digits, -4), $me['user_id']]
                        );
                    }
                }
                $ids = hr_one('SELECT * FROM employee_government_ids WHERE employee_id = ?', [$employeeId]);
                if ($ids['sss_no'] && $ids['philhealth_no'] && $ids['pagibig_no'] && $ids['tin']) {
                    $tasksClosed += hr_exec("UPDATE onboarding_tasks SET completed_at = NOW(), completed_by = ? WHERE employee_id = ? AND completed_at IS NULL AND title LIKE '%government ID%'", [$me['user_id'], $employeeId]);
                }
                if (hr_val('SELECT 1 FROM employee_bank_accounts WHERE employee_id = ?', [$employeeId])) {
                    $tasksClosed += hr_exec("UPDATE onboarding_tasks SET completed_at = NOW(), completed_by = ? WHERE employee_id = ? AND completed_at IS NULL AND title LIKE '%bank account%'", [$me['user_id'], $employeeId]);
                }
            });
            hr_audit('hr4.employee.government_ids', ['employee_id' => $employeeId], $employee['user_id']);
            if ($bankRequestId) {
                $request = hr_one('SELECT old_account_last4, new_account_last4, new_bank_name FROM employee_bank_changes WHERE change_id = ?', [$bankRequestId]);
                hr_audit('hr4.employee.bank.change.request', ['employee_id' => $employeeId, 'old_last4' => $request['old_account_last4'], 'new_last4' => $request['new_account_last4'], 'institution' => $request['new_bank_name']], $employee['user_id']);
                hr_notify_permission(
                    'employee.sensitive.view',
                    null,
                    'employee_bank_changes',
                    $bankRequestId,
                    'Payroll bank change needs confirmation',
                    $employee['full_name'] . ' has a bank account change waiting for another HR person.'
                );
                hr_flash('success', 'Government IDs saved. The new account ••••' . $request['new_account_last4'] . ' will take effect after another HR person confirms it.');
            } else {
                hr_flash('success', 'Saved. Payroll uses these details.');
            }
            if ($tasksClosed) {
                require_once APP_ROOT . '/app/Support/onboarding_notifications.php';
                hr_notify_onboarding_finished((string) $employeeId); // when the ID or bank task above was the last open one
            }
        }
    } catch (RuntimeException $error) {
        hr_flash('danger', $error->getMessage());
    }
    hr_redirect(hr_self(['employee' => $employeeId]));
}

$ids = hr_decrypt_row(hr_one('SELECT * FROM employee_government_ids WHERE employee_id = ?', [$employeeId]), ['sss_no', 'philhealth_no', 'pagibig_no', 'tin']) ?? [];
$bank = hr_decrypt_row(hr_one('SELECT * FROM employee_bank_accounts WHERE employee_id = ?', [$employeeId]), ['account_no']) ?? [];
$pendingBankChange = hr_one("SELECT c.*, requester.username AS requester_name FROM employee_bank_changes c JOIN users requester ON requester.user_id = c.requested_by WHERE c.employee_id = ? AND c.status = 'Pending' ORDER BY c.created_at DESC LIMIT 1", [$employeeId]);
$mask = static fn (?string $value) => hr_mask($value);
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Government IDs'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open($isOwnView ? 'Self-Service' : 'Employee', $isOwnView ? 'ess' : 'employee'); ?>

<?php if (!$isOwnView): ?>
<section class="hr-card">
  <form method="get" class="hr-filters"><label class="hr-field" style="min-width:320px"><span>Employee</span>
    <select name="employee" onchange="this.form.submit()"><?= hr_employee_options('employee.sensitive.view', $employeeId, false) ?></select></label></form>
</section>
<?php endif; ?>

<section class="hr-card" style="max-width:760px">
  <div class="hr-card-title"><?= hr_e($employee['full_name']) ?> <small>Sensitive data: shown only to the employee, HR admins and payroll</small></div>
  <?php if ($canEdit): ?>
    <form method="post" class="hr-form" data-step-up="change payroll bank details"><?= hr_csrf_field() ?><input type="hidden" name="employee" value="<?= hr_e($employeeId) ?>">
      <div class="hr-form-row">
        <label class="hr-field"><span>SSS number</span><input name="sss_no" maxlength="32" value="<?= hr_e($ids['sss_no'] ?? '') ?>"></label>
        <label class="hr-field"><span>PhilHealth number</span><input name="philhealth_no" maxlength="32" value="<?= hr_e($ids['philhealth_no'] ?? '') ?>"></label>
      </div>
      <div class="hr-form-row">
        <label class="hr-field"><span>Pag-IBIG MID</span><input name="pagibig_no" maxlength="32" value="<?= hr_e($ids['pagibig_no'] ?? '') ?>"></label>
        <label class="hr-field"><span>TIN</span><input name="tin" maxlength="32" value="<?= hr_e($ids['tin'] ?? '') ?>"></label>
      </div>
      <h3 class="hr-section-title">Payroll bank account</h3>
      <div class="hr-form-row">
        <label class="hr-field"><span>Bank</span><input name="bank_name" maxlength="64" value="<?= hr_e($bank['bank_name'] ?? '') ?>"></label>
        <label class="hr-field"><span>Account name</span><input name="account_name" maxlength="128" value="<?= hr_e($bank['account_name'] ?? $employee['full_name']) ?>"></label>
        <label class="hr-field"><span>Account number</span><input name="account_no" maxlength="64" value="<?= hr_e($bank['account_no'] ?? '') ?>"></label>
      </div>
      <button class="ui-button ui-button-primary" type="submit">Save</button>
    </form>
    <?php if ($pendingBankChange): ?>
      <div class="hr-alert hr-alert-warning" style="margin-top:14px">New account ••••<?= hr_e($pendingBankChange['new_account_last4']) ?> at <?= hr_e($pendingBankChange['new_bank_name']) ?> is waiting for confirmation by another HR person (requested by <?= hr_e($pendingBankChange['requester_name']) ?>).</div>
      <?php if ($pendingBankChange['requested_by'] !== $me['user_id']): ?>
      <form method="post" class="hr-inline-form" data-step-up="confirm an employee bank account change"><?= hr_csrf_field() ?><input type="hidden" name="action" value="confirm_bank_change"><input type="hidden" name="employee" value="<?= hr_e($employeeId) ?>"><input type="hidden" name="change_id" value="<?= hr_e($pendingBankChange['change_id']) ?>"><button class="ui-button ui-button-primary" type="submit">Confirm bank account change</button></form>
      <?php endif; ?>
    <?php endif; ?>
  <?php else: ?>
    <dl class="hr-kv">
      <dt>SSS</dt><dd><?= hr_e($mask($ids['sss_no'] ?? null)) ?></dd><dt>PhilHealth</dt><dd><?= hr_e($mask($ids['philhealth_no'] ?? null)) ?></dd>
      <dt>Pag-IBIG</dt><dd><?= hr_e($mask($ids['pagibig_no'] ?? null)) ?></dd><dt>TIN</dt><dd><?= hr_e($mask($ids['tin'] ?? null)) ?></dd>
      <dt>Bank</dt><dd><?= $bank ? hr_e($bank['bank_name']) . ' · ' . hr_e($mask($bank['account_no'])) : '—' ?></dd>
    </dl>
    <p class="hr-muted">To correct these, contact HR or payroll.</p>
  <?php endif; ?>
</section>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
