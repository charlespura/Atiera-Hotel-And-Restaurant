<?php

namespace Atiera\Hr4\Loans;

use Atiera\Exceptions\ValidationException;

/**
 * HR4 Loans and cash advances (rules: app/Support/hr4/loans.php).
 *   Employee (loan.request)         asks for a company loan and can cancel it while it is pending
 *   HR head (loan.approve)          approves or rejects company loan requests; an approved loan
 *                                   becomes a FIN payment voucher (Finance pays it out)
 *   Payroll officer (loan.manage)   enters government loans from the agency's billing, sees every loan,
 *                                   stops deductions with a note
 * Nobody approves their own loan. Needs app/Support/hr4/loans.php and app/Support/fin/fin.php, which the controllers load.
 */
final class LoanService
{
    public const SHOW = ['open', 'closed', 'all'];

    /** What a loan has paid so far: released payroll deductions and final pay. */
    private const PAID_SQL = "(SELECT COALESCE(SUM(d.amount), 0) FROM employee_loan_deductions d LEFT JOIN payroll_periods pp ON pp.period_id = d.period_id
              WHERE d.loan_id = l.loan_id AND (d.separation_id IS NOT NULL OR pp.status = 'Released'))";

    /** The employee asks for a company loan; HR is told. Returns the success message; throws when the request is refused. */
    public function request(?array $employee, array $me, string $type, float $amount, int $installments, string $reason): string
    {
        $reason = mb_substr($reason, 0, 500);
        $error = loan_request_error($employee, $type, $amount, $installments) ?? ($reason === '' ? 'Tell HR briefly what the money is for.' : null);
        if ($error) {
            throw new ValidationException($error);
        }
        $id = hr_uuid();
        require_once APP_ROOT . '/app/Support/fin/fin.php';
        $number = erp_next_no('LN');
        hr_exec(
            'INSERT INTO employee_loans (loan_id, loan_no, employee_id, loan_type, principal, installment, installments, reason, status, requested_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$id, $number, $employee['employee_id'], $type, $amount, loan_installment($amount, $installments), $installments, $reason, 'Pending', $me['user_id']]
        );
        hr_audit('hr4.loan.request', ['loan_id' => $id, 'loan_no' => $number, 'type' => $type, 'amount' => $amount, 'installments' => $installments]);
        hr_notify_permission(
            'loan.approve',
            $employee['department_id'],
            'employee_loans',
            $id,
            'Loan request',
            $employee['full_name'] . ' asks for a ' . strtolower($type) . ' of ' . hr_money($amount) . ' over ' . $installments . ' payroll(s).'
        );
        return $type . ' request ' . $number . ' sent to HR. When it is approved, Finance pays it out and each payroll deducts ' . hr_money(loan_installment($amount, $installments)) . '.';
    }

    /** The employee cancels their own pending request; false when it is not theirs or not pending. */
    public function cancelOwn(string $loanId, string $employeeId): bool
    {
        return (bool) hr_exec(
            "UPDATE employee_loans SET status = 'Cancelled', closed_at = NOW() WHERE loan_id = ? AND employee_id = ? AND status = 'Pending'",
            [$loanId, $employeeId]
        );
    }

    /** The employee's loans, open ones first, each with what is paid and the balance; and the total still owed on active loans. */
    public function mine(string $employeeId): array
    {
        $loans = hr_all("SELECT l.*, " . self::PAID_SQL . " AS paid
                           FROM employee_loans l WHERE l.employee_id = ? ORDER BY FIELD(l.status, 'Pending', 'Approved', 'Active') DESC, l.created_at DESC", [$employeeId]);
        $owed = 0.0;
        foreach ($loans as &$loan) {
            $loan['balance'] = round(max(0, (float) $loan['principal'] - (float) $loan['paid']), 2);
            if ($loan['status'] === 'Active') {
                $owed += $loan['balance'];
            }
        }
        unset($loan);
        return [$loans, $owed];
    }

    /** A loan with its employee's department, user and name. */
    public function find(string $loanId): ?array
    {
        return hr_one("SELECT l.*, e.department_id, e.user_id, CONCAT(e.first_name, ' ', e.last_name) AS name
                         FROM employee_loans l JOIN employees e ON e.employee_id = l.employee_id WHERE l.loan_id = ?", [$loanId]);
    }

    /**
     * Approves or rejects a pending request ($action: approve or reject; a rejection needs a note). The caller has
     * checked loan.approve for this loan. An approved loan becomes a FIN payment voucher. Returns the message.
     */
    public function decide(array $loan, string $action, string $note, array $me): string
    {
        if ($loan['employee_id'] === $me['employee_id']) {
            throw new ValidationException('You cannot approve your own loan.');
        }
        if ($action === 'reject' && $note === '') {
            throw new ValidationException('Add a short note so the employee knows why it was rejected.');
        }
        $status = $action === 'approve' ? 'Approved' : 'Rejected';
        hr_exec("UPDATE employee_loans SET status = ?, reviewed_by = ?, reviewed_at = NOW(), review_note = ?, closed_at = IF(? = 'Rejected', NOW(), NULL)
                  WHERE loan_id = ? AND status = 'Pending'", [$status, $me['user_id'], $note ?: null, $status, $loan['loan_id']]);
        hr_audit('hr4.loan.' . $action, ['loan_id' => $loan['loan_id'], 'loan_no' => $loan['loan_no'], 'amount' => (float) $loan['principal']], $loan['user_id']);
        if ($loan['user_id']) {
            hr_notify(
                'employee',
                $loan['user_id'],
                null,
                'employee_loans',
                $loan['loan_id'],
                $loan['loan_type'] . ' ' . strtolower($status),
                $loan['loan_no'] . ' (' . hr_money($loan['principal']) . ') was ' . strtolower($status) . ($action === 'approve' ? '. Finance will pay it out.' : ": $note")
            );
        }
        if ($action === 'approve') {
            fin_sync_hr_vouchers(); // the FIN payment voucher
            $voucherId = (string) hr_val("SELECT voucher_id FROM fin_vouchers WHERE source_type = 'employee_loans' AND source_id = ?", [$loan['loan_id']]);
            hr_notify_permission(
                'disbursement.release',
                null,
                'fin_vouchers',
                $voucherId,
                'Loan approved: ready to pay out',
                $loan['loan_type'] . ' ' . $loan['loan_no'] . ' of ' . hr_money($loan['principal']) . ' to ' . $loan['name'] . '. Release it in FIN → Payments.'
            );
        }
        return $loan['name'] . "'s " . strtolower($loan['loan_type']) . ' ' . strtolower($status) . '.' . ($action === 'approve' ? ' It now waits in FIN → Payments.' : '');
    }

    /** Cancels an approved loan that Finance has not paid out; its FIN voucher is voided. */
    public function cancel(array $loan, string $note): void
    {
        hr_exec(
            "UPDATE employee_loans SET status = 'Cancelled', closed_at = NOW(), review_note = ? WHERE loan_id = ? AND status = 'Approved' AND released_at IS NULL",
            [$note ?: 'Cancelled by HR before it was paid out.', $loan['loan_id']]
        );
        fin_sync_hr_vouchers(); // voids the waiting voucher
        hr_audit('hr4.loan.cancel', ['loan_id' => $loan['loan_id'], 'loan_no' => $loan['loan_no']], $loan['user_id']);
    }

    /** Stops the deductions of an active loan; the employee is told why. */
    public function stop(array $loan, string $note): void
    {
        hr_exec("UPDATE employee_loans SET status = 'Stopped', closed_at = NOW(), review_note = ? WHERE loan_id = ? AND status = 'Active'", [$note, $loan['loan_id']]);
        hr_audit('hr4.loan.stop', ['loan_id' => $loan['loan_id'], 'loan_no' => $loan['loan_no'], 'balance' => loan_balance($loan), 'note' => $note], $loan['user_id']);
        if ($loan['user_id']) {
            hr_notify('employee', $loan['user_id'], null, 'employee_loans', $loan['loan_id'], 'Loan deductions stopped', $loan['loan_no'] . ': ' . $note);
        }
    }

    /**
     * Payroll enters a government loan from the agency billing ($in: employee_id, loan_type, monthly, months,
     * start, reference); it is active at once and the employee is told. Returns the message; throws when refused.
     */
    public function addGovernment(array $in, array $governmentLoanTypes, array $me): string
    {
        $employee = hr_employee($in['employee_id']);
        $type = $in['loan_type'];
        $monthly = round($in['monthly'], 2);
        $months = (int) $in['months'];
        $start = $in['start'];
        $reference = mb_substr($in['reference'], 0, 40);
        $error = null;
        if (!$employee || !hr_can('loan.manage', hr_target($employee))) {
            $error = 'Choose an employee.';
        } elseif (!in_array($type, $governmentLoanTypes, true)) {
            $error = 'Choose an active government loan type.';
        } elseif ($monthly <= 0 || $months < 1 || $months > 60) {
            $error = 'Enter the monthly amortization and the months still to pay (1 to 60) from the agency billing.';
        } elseif ($reference === '') {
            $error = 'Enter the agency loan number so the remittance report can list it.';
        } elseif (!$start) {
            $error = 'Choose the date of the first payroll that deducts it.';
        } elseif (hr_val("SELECT 1 FROM employee_loans WHERE employee_id = ? AND reference_no = ? AND status IN ('Active', 'Pending', 'Approved')", [$employee['employee_id'], $reference])) {
            $error = 'This loan number is already active for this employee.';
        }
        if ($error) {
            throw new ValidationException($error);
        }
        $id = hr_uuid();
        $number = erp_next_no('LN');
        hr_exec(
            'INSERT INTO employee_loans (loan_id, loan_no, employee_id, loan_type, principal, installment, installments, reference_no, start_date, status, requested_by, reviewed_by, reviewed_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())',
            [$id, $number, $employee['employee_id'], $type, round($monthly * $months, 2), round($monthly / 2, 2), $months * 2, $reference, $start, 'Active', $me['user_id'], $me['user_id']]
        );
        hr_audit('hr4.loan.add_government', ['loan_id' => $id, 'loan_no' => $number, 'type' => $type, 'monthly' => $monthly, 'months' => $months], $employee['user_id']);
        if ($employee['user_id']) {
            hr_notify(
                'employee',
                $employee['user_id'],
                null,
                'employee_loans',
                $id,
                $type . ' added to payroll',
                'Payroll deducts ' . hr_money($monthly / 2) . ' each payday (' . hr_money($monthly) . ' a month) for loan ' . $reference . ' from ' . hr_date($start) . '.'
            );
        }
        return $type . ' ' . $reference . ' added for ' . $employee['full_name'] . ': ' . hr_money($monthly / 2) . ' per payroll.';
    }

    /** Loans of one status ($status SQL) inside a scope filter, with what is paid and the employee. */
    private function select(string $condition, string $where, array $params, string $order): array
    {
        return hr_all(
            "SELECT l.*, " . self::PAID_SQL . " AS paid, CONCAT(e.first_name, ' ', e.last_name) AS name, e.employee_code, e.salary_amount, e.user_id, d.name AS department_name
               FROM employee_loans l JOIN employees e ON e.employee_id = l.employee_id LEFT JOIN departments d ON d.department_id = e.department_id
              WHERE $condition AND $where ORDER BY $order",
            $params
        );
    }

    /** Pending requests and approved loans not yet paid out, in the viewer's loan.approve scope: [queue, approved]. */
    public function approvalQueues(): array
    {
        [$where, $params] = hr_scope_filter('loan.approve');
        return [
            $this->select("l.status = 'Pending'", $where, $params, 'l.created_at'),
            $this->select("l.status = 'Approved' AND l.released_at IS NULL", $where, $params, 'l.reviewed_at'),
        ];
    }

    /** Every loan in the scope of $permission: open (active), closed or all. */
    public function list(string $permission, string $show): array
    {
        [$where, $params] = hr_scope_filter($permission);
        $statusSql = ['open' => "l.status IN ('Active')", 'closed' => "l.status IN ('Paid', 'Stopped', 'Rejected', 'Cancelled')", 'all' => '1 = 1'][$show];
        return $this->select($statusSql, $where, $params, "l.status = 'Active' DESC, l.created_at DESC");
    }

    /** What active loans still owe, company-wide: ['company' => ..., 'government' => ...]. */
    public function outstanding(): array
    {
        $outstanding = ['company' => 0.0, 'government' => 0.0];
        foreach (hr_all("SELECT l.loan_type, l.principal, " . self::PAID_SQL . " AS paid FROM employee_loans l WHERE l.status = 'Active'") as $row) {
            $outstanding[loan_is_company($row['loan_type']) ? 'company' : 'government'] += max(0, (float) $row['principal'] - (float) $row['paid']);
        }
        return $outstanding;
    }
}
