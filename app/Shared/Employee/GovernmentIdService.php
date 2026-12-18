<?php

namespace App\Shared\Employee;

use App\Exceptions\RuleViolation;
use App\Hr1\Onboarding\TaskService;
use App\Support\Audit\AuditTrail;
use App\Support\Db;
use App\Support\FieldCrypto;
use App\Support\Notifications\Notifier;
use Illuminate\Support\Facades\DB as LaravelDB;
use Illuminate\Support\Str;

/**
 * An employee's government ID numbers and payroll bank account (legacy app/Shared/Employee/GovernmentIdService.php).
 * Numbers are encrypted at rest (FieldCrypto); a change to an existing bank account waits until another HR person
 * confirms it. Refusals are RuleViolation messages for the person.
 */
final class GovernmentIdService
{
    public const FIELDS = ['sss_no', 'philhealth_no', 'pagibig_no', 'tin', 'bank_name', 'account_no', 'account_name'];

    public function __construct(private FieldCrypto $crypto, private AuditTrail $audit, private Notifier $notifier, private TaskService $onboarding) {}

    /**
     * Confirm a pending bank account change as $userId, never the requester (the caller checked the step-up first).
     *
     * @param  array<string, mixed>  $employee
     */
    public function confirmBankChange(array $employee, string $employeeId, string $changeId, string $userId): void
    {
        $change = Db::one("SELECT * FROM employee_bank_changes WHERE change_id = ? AND employee_id = ? AND status = 'Pending'", [$changeId, $employeeId]);
        if (! $change) {
            throw new RuleViolation(__('That bank account change is no longer waiting for confirmation.'));
        }
        if ($change['requested_by'] === $userId) {
            throw new RuleViolation(__('The person who entered this bank change cannot confirm it.'));
        }
        $plainAccount = $this->crypto->decrypt($change['new_account_no']);
        if (! $plainAccount) {
            throw new RuleViolation(__('The proposed account number could not be decrypted. Check HR_DATA_KEY and try again.'));
        }
        Db::tx(function () use ($change, $plainAccount, $userId, $employeeId): void {
            $locked = LaravelDB::table('employee_bank_changes')->where('change_id', $change['change_id'])->where('status', 'Pending')->lockForUpdate()->value('change_id');
            if (! $locked) {
                throw new RuleViolation(__('Another HR person already confirmed this change.'));
            }
            Db::exec('UPDATE employee_bank_accounts SET bank_name = ?, account_name = ?, account_no = ? WHERE employee_id = ?',
                [$change['new_bank_name'], $change['new_account_name'], $this->crypto->encrypt($plainAccount), $employeeId]);
            Db::exec("UPDATE employee_bank_changes SET status = 'Confirmed', confirmed_by = ?, confirmed_at = ? WHERE change_id = ? AND status = 'Pending'",
                [$userId, now()->format('Y-m-d H:i:s'), $change['change_id']]);
        });
        $last4 = (string) $change['new_account_last4'];
        $this->audit->log('hr4.employee.bank.change.confirm', ['employee_id' => $employeeId, 'old_last4' => $change['old_account_last4'], 'new_last4' => $last4,
            'institution' => $change['new_bank_name']], ['target_user_id' => $employee['user_id']]);
        if (! empty($employee['user_id'])) {
            $this->notifier->user('employee', (string) $employee['user_id'], null, 'employee_bank_changes', (string) $change['change_id'], 'Payroll bank account changed',
                'Your payroll bank account was changed to ••••'.$last4.' on '.date('M j').'. If this was not you, tell HR now.');
        }
    }

    /**
     * Save the government IDs and, when given, the bank account. A new account is saved at once; a change to an
     * existing one waits for another HR person. Returns the message to show.
     *
     * @param  array<string, mixed>  $employee
     * @param  array<string, string>  $input  the FIELDS as typed
     */
    public function save(array $employee, string $employeeId, array $input, string $userId): string
    {
        $in = static fn (string $key): string => (string) ($input[$key] ?? '');
        $hasBankInput = self::hasBankInput($input);
        if ($hasBankInput && ($in('bank_name') === '' || $in('account_no') === '')) {
            throw new RuleViolation(__('Enter both the bank and account number, or leave the bank fields blank.'));
        }
        $clean = fn (string $key): ?string => $this->crypto->encrypt(preg_replace('/[^0-9A-Za-z-]/', '', $in($key)) ?: null);
        $bank = $this->crypto->decryptRow(Db::one('SELECT * FROM employee_bank_accounts WHERE employee_id = ?', [$employeeId]), ['account_no']) ?? [];
        $tasksClosed = 0;
        $bankRequestId = null;
        $now = now()->format('Y-m-d H:i:s');
        Db::tx(function () use ($employeeId, $clean, $in, $userId, &$tasksClosed, &$bankRequestId, $bank, $hasBankInput, $now): void {
            LaravelDB::table('employee_government_ids')->updateOrInsert(['employee_id' => $employeeId],
                ['sss_no' => $clean('sss_no'), 'philhealth_no' => $clean('philhealth_no'), 'pagibig_no' => $clean('pagibig_no'), 'tin' => $clean('tin')]);
            if ($hasBankInput) {
                $newAccount = (string) preg_replace('/[^0-9A-Za-z-]/', '', $in('account_no'));
                $newBank = mb_substr(trim($in('bank_name')), 0, 64);
                $newName = mb_substr(trim($in('account_name')) ?: '', 0, 128);
                $changed = ! $bank || (string) $bank['account_no'] !== $newAccount || (string) $bank['bank_name'] !== $newBank || (string) $bank['account_name'] !== $newName;
                if (! $bank) {
                    LaravelDB::table('employee_bank_accounts')->updateOrInsert(['employee_id' => $employeeId],
                        ['bank_name' => $newBank, 'account_name' => $newName, 'account_no' => $this->crypto->encrypt($newAccount)]);
                } elseif ($changed) {
                    if (Db::val("SELECT 1 FROM employee_bank_changes WHERE employee_id = ? AND status = 'Pending'", [$employeeId])) {
                        throw new RuleViolation(__('A bank account change is already waiting for another HR person to confirm.'));
                    }
                    $digits = (string) preg_replace('/[^0-9A-Za-z]/', '', $newAccount);
                    $oldDigits = (string) preg_replace('/[^0-9A-Za-z]/', '', (string) $bank['account_no']);
                    $bankRequestId = (string) Str::uuid();
                    Db::exec("INSERT INTO employee_bank_changes (change_id, employee_id, old_account_last4, new_bank_name, new_account_name, new_account_no, new_account_last4, requested_by, status)
                              VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'Pending')", [$bankRequestId, $employeeId, substr($oldDigits, -4), $newBank, $newName,
                        $this->crypto->encrypt($newAccount), substr($digits, -4), $userId]);
                }
            }
            $ids = Db::one('SELECT * FROM employee_government_ids WHERE employee_id = ?', [$employeeId]);
            if ($ids['sss_no'] && $ids['philhealth_no'] && $ids['pagibig_no'] && $ids['tin']) {
                $tasksClosed += Db::exec("UPDATE onboarding_tasks SET completed_at = ?, completed_by = ? WHERE employee_id = ? AND completed_at IS NULL AND title LIKE '%government ID%'",
                    [$now, $userId, $employeeId]);
            }
            if (Db::val('SELECT 1 FROM employee_bank_accounts WHERE employee_id = ?', [$employeeId])) {
                $tasksClosed += Db::exec("UPDATE onboarding_tasks SET completed_at = ?, completed_by = ? WHERE employee_id = ? AND completed_at IS NULL AND title LIKE '%bank account%'",
                    [$now, $userId, $employeeId]);
            }
        });
        $this->audit->log('hr4.employee.government_ids', ['employee_id' => $employeeId], ['target_user_id' => $employee['user_id']]);
        if ($bankRequestId) {
            $request = Db::one('SELECT old_account_last4, new_account_last4, new_bank_name FROM employee_bank_changes WHERE change_id = ?', [$bankRequestId]);
            $this->audit->log('hr4.employee.bank.change.request', ['employee_id' => $employeeId, 'old_last4' => $request['old_account_last4'], 'new_last4' => $request['new_account_last4'],
                'institution' => $request['new_bank_name']], ['target_user_id' => $employee['user_id']]);
            $this->notifier->permission('employee.sensitive.view', null, 'employee_bank_changes', $bankRequestId, 'Payroll bank change needs confirmation',
                $employee['full_name'].' has a bank account change waiting for another HR person.');
            $message = 'Government IDs saved. The new account ••••'.$request['new_account_last4'].' will take effect after another HR person confirms it.';
        } else {
            $message = 'Saved. Payroll uses these details.';
        }
        if ($tasksClosed) {
            $this->onboarding->notifyIfFinished($employeeId); // when the ID or bank task above was the last open one
        }

        return $message;
    }

    /** @param array<string, string> $input does the form change the bank account? */
    public static function hasBankInput(array $input): bool
    {
        return ($input['bank_name'] ?? '') !== '' || ($input['account_no'] ?? '') !== '' || ($input['account_name'] ?? '') !== '';
    }

    /** @return array<string, mixed> the decrypted government IDs ([] when none) */
    public function ids(string $employeeId): array
    {
        return $this->crypto->decryptRow(Db::one('SELECT * FROM employee_government_ids WHERE employee_id = ?', [$employeeId]), ['sss_no', 'philhealth_no', 'pagibig_no', 'tin']) ?? [];
    }

    /** @return array<string, mixed> the decrypted bank account ([] when none) */
    public function bank(string $employeeId): array
    {
        return $this->crypto->decryptRow(Db::one('SELECT * FROM employee_bank_accounts WHERE employee_id = ?', [$employeeId]), ['account_no']) ?? [];
    }

    /** @return array<string, mixed>|null the bank account change waiting for confirmation, with who asked for it */
    public function pendingBankChange(string $employeeId): ?array
    {
        return Db::one("SELECT c.*, requester.username AS requester_name FROM employee_bank_changes c JOIN users requester ON requester.user_id = c.requested_by
                         WHERE c.employee_id = ? AND c.status = 'Pending' ORDER BY c.created_at DESC LIMIT 1", [$employeeId]);
    }
}
