<?php

namespace Atiera\Shared\Employee;

use RuntimeException;

/**
 * An employee's government ID numbers and payroll bank account. Numbers are encrypted at rest
 * (app/Support/system/crypto.php); only this page and payroll decrypt them. A change to an existing bank account waits until
 * another HR person confirms it.
 *
 * Refusals throw RuntimeException with the message the person sees (the page also shows database errors that way,
 * as it always has).
 */
final class GovernmentIdService
{
    /**
     * Confirm a pending bank account change of $employee (hr_employee(), asked for as $employeeId) as $me (hr_me()),
     * never the requester. The page confirmed the person's identity first (hr_step_up_require()).
     */
    public function confirmBankChange(array $employee, string $employeeId, string $changeId, array $me): void
    {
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
    }

    /**
     * Save the government IDs and, when given, the bank account of $employee (asked for as $employeeId) as $me. $input: sss_no, philhealth_no,
     * pagibig_no, tin, bank_name, account_no, account_name (text as typed). A new account is saved at once; a change
     * to an existing one waits for another HR person. Returns the message to show.
     */
    public function save(array $employee, string $employeeId, array $input, array $me): string
    {
        $in = static fn (string $key): string => (string) ($input[$key] ?? '');
        $hasBankInput = self::hasBankInput($input);
        // The page confirmed the person's identity (hr_step_up_require()) before bank details are saved.
        if ($hasBankInput && ($in('bank_name') === '' || $in('account_no') === '')) {
            throw new RuntimeException('Enter both the bank and account number, or leave the bank fields blank.');
        }
        $clean = static fn ($key) => hr_encrypt(preg_replace('/[^0-9A-Za-z-]/', '', $in($key)) ?: null);
        $bank = hr_decrypt_row(hr_one('SELECT * FROM employee_bank_accounts WHERE employee_id = ?', [$employeeId]), ['account_no']) ?? [];
        $tasksClosed = 0;
        $bankRequestId = null;
        hr_tx(function () use ($employeeId, $clean, $in, $me, &$tasksClosed, &$bankRequestId, $bank, $hasBankInput) {
            hr_exec(
                'INSERT INTO employee_government_ids (employee_id, sss_no, philhealth_no, pagibig_no, tin) VALUES (?, ?, ?, ?, ?)
                     ON DUPLICATE KEY UPDATE sss_no = VALUES(sss_no), philhealth_no = VALUES(philhealth_no), pagibig_no = VALUES(pagibig_no), tin = VALUES(tin)',
                [$employeeId, $clean('sss_no'), $clean('philhealth_no'), $clean('pagibig_no'), $clean('tin')]
            );
            if ($hasBankInput) {
                $newAccount = preg_replace('/[^0-9A-Za-z-]/', '', $in('account_no'));
                $newBank = mb_substr(trim($in('bank_name')), 0, 64);
                $newName = mb_substr(trim($in('account_name')) ?: '', 0, 128);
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
            $message = 'Government IDs saved. The new account ••••' . $request['new_account_last4'] . ' will take effect after another HR person confirms it.';
        } else {
            $message = 'Saved. Payroll uses these details.';
        }
        if ($tasksClosed) {
            require_once APP_ROOT . '/app/Hr1/Onboarding/onboarding-notifications.php';
            hr_notify_onboarding_finished($employeeId); // when the ID or bank task above was the last open one
        }
        return $message;
    }

    /** Does the form change the bank account? ($input as for save()) */
    public static function hasBankInput(array $input): bool
    {
        return ($input['bank_name'] ?? '') !== '' || ($input['account_no'] ?? '') !== '' || ($input['account_name'] ?? '') !== '';
    }

    /** The decrypted government IDs ([] when none). */
    public function ids(string $employeeId): array
    {
        return hr_decrypt_row(hr_one('SELECT * FROM employee_government_ids WHERE employee_id = ?', [$employeeId]), ['sss_no', 'philhealth_no', 'pagibig_no', 'tin']) ?? [];
    }

    /** The decrypted bank account ([] when none). */
    public function bank(string $employeeId): array
    {
        return hr_decrypt_row(hr_one('SELECT * FROM employee_bank_accounts WHERE employee_id = ?', [$employeeId]), ['account_no']) ?? [];
    }

    /** The bank account change waiting for confirmation, with who asked for it. */
    public function pendingBankChange(string $employeeId): ?array
    {
        return hr_one("SELECT c.*, requester.username AS requester_name FROM employee_bank_changes c JOIN users requester ON requester.user_id = c.requested_by WHERE c.employee_id = ? AND c.status = 'Pending' ORDER BY c.created_at DESC LIMIT 1", [$employeeId]);
    }
}
