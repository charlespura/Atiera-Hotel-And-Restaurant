<?php

namespace App\Fin\Financials;

use App\Exceptions\RuleViolation;
use App\Hr4\Loans\LoanAccounts;
use App\Support\Audit\AuditTrail;
use App\Support\Db;
use App\Support\Format;
use App\Support\Notifications\Notifier;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/**
 * Paying a voucher (legacy fin_release_voucher): the journal entry, the actual budget use, and the source record
 * (payroll Released and payslips shown, loan Active, claim Paid, final pay paid, supplier bill Paid).
 */
final class VoucherRelease
{
    public const METHODS = ['Bank transfer', 'Check', 'Cash', 'E-wallet'];

    public function __construct(
        private JournalPoster $journal,
        private BudgetGuard $budgets,
        private AuditTrail $audit,
        private Notifier $notifier,
        private LoanAccounts $loans,
    ) {}

    public static function isCashAccount(string $code): bool
    {
        return (bool) Db::val('SELECT 1 FROM fin_accounts WHERE account_code = ? AND is_cash = 1 AND is_active = 1', [$code]);
    }

    /**
     * Why this person cannot release the voucher, or null.
     *
     * @param array<mixed> $voucher
     */
    public static function blockReason(array $voucher, string $userId): ?string
    {
        if (in_array($userId, array_filter([(string) ($voucher['prepared_by'] ?? ''), (string) ($voucher['approved_by'] ?? ''), (string) ($voucher['approved2_by'] ?? '')]), true)) {
            return 'You prepared or approved it. Another person must release it.';
        }
        if (($voucher['source_type'] ?? '') === 'payroll_periods') {
            $period = Db::one('SELECT computed_by, approved_by FROM payroll_periods WHERE period_id = ?', [$voucher['source_id']]);
            if ($period && in_array($userId, array_filter([(string) ($period['computed_by'] ?? ''), (string) ($period['approved_by'] ?? '')]), true)) {
                return 'You computed or approved the payroll. Another person must release it.';
            }
        }

        return null;
    }

    /** Create or refresh a system voucher (fin_upsert_voucher). A voucher Finance rejected is left alone. */
    public function upsert(string $sourceType, string $sourceId, string $payeeType, string $payeeName, ?string $departmentId, string $description, float $gross, float $ewt, string $status = 'Approved'): string
    {
        $existing = Db::one('SELECT voucher_id, status FROM fin_vouchers WHERE source_type = ? AND source_id = ?', [$sourceType, $sourceId]);
        if ($existing) {
            if (in_array($existing['status'], ['Void', 'Approved', 'Pending approval', 'Pending 2nd approval'], true)) {
                $void = $existing['status'] === 'Void';
                Db::exec(
                    'UPDATE fin_vouchers SET payee_name = ?, department_id = ?, description = ?, gross_amount = ?, ewt_amount = ?, net_amount = ?, status = ?'
                        .($void ? ', note = NULL' : '').' WHERE voucher_id = ?',
                    [mb_substr($payeeName, 0, 160), $departmentId, mb_substr($description, 0, 255), JournalPoster::round($gross), JournalPoster::round($ewt),
                        JournalPoster::round($gross - $ewt), $void ? $status : $existing['status'], $existing['voucher_id']],
                );
            }

            return (string) $existing['voucher_id'];
        }
        $id = (string) Str::uuid();
        Db::exec(
            'INSERT INTO fin_vouchers (voucher_id, voucher_no, payee_type, payee_name, source_type, source_id, department_id, description, gross_amount, ewt_amount, net_amount, status, prepared_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$id, $this->budgets->nextNumber('PV'), $payeeType, mb_substr($payeeName, 0, 160), $sourceType, $sourceId, $departmentId, mb_substr($description, 0, 255),
                JournalPoster::round($gross), JournalPoster::round($ewt), JournalPoster::round($gross - $ewt), $status, $sourceType === 'fin_bills' ? Auth::id() : null],
        );

        return $id;
    }

    /** Close a fully received and fully paid PO and release whatever budget it still holds. */
    public function closePoIfDone(string $poId): void
    {
        $po = Db::one('SELECT status FROM purchase_orders WHERE po_id = ?', [$poId]);
        $unbilled = (int) Db::val('SELECT COUNT(*) FROM receiving_reports WHERE po_id = ? AND bill_id IS NULL', [$poId]);
        $unpaid = (int) Db::val("SELECT COUNT(*) FROM fin_bills WHERE po_id = ? AND status = 'Open'", [$poId]);
        if ($po && $po['status'] === 'Received' && $unbilled === 0 && $unpaid === 0) {
            Db::exec("UPDATE purchase_orders SET status = 'Closed' WHERE po_id = ?", [$poId]);
            $this->budgets->release('purchase_orders', $poId);
        }
    }

    /**
     * Pay one approved voucher.
     *
     * @param array<string, mixed> $voucher
     */
    public function release(array $voucher, string $method, string $reference, string $cashAccount, ?string $userId, string $userName): void
    {
        $today = date('Y-m-d');
        $now = date('Y-m-d H:i:s');
        Db::tx(function () use ($voucher, $method, $reference, $cashAccount, $userId, $userName, $today, $now): void {
            $v = Db::one('SELECT * FROM fin_vouchers WHERE voucher_id = ? FOR UPDATE', [$voucher['voucher_id']]);
            if (! $v || $v['status'] !== 'Approved') {
                throw new RuleViolation(__('Only an approved voucher can be released.'));
            }
            if ($userId !== null && ($blocked = self::blockReason($v, $userId)) !== null) {
                throw new RuleViolation($blocked);
            }
            if (! self::isCashAccount($cashAccount)) {
                throw new RuleViolation(__('Choose the cash or bank account the money is paid from.'));
            }
            $year = (int) date('Y');
            match ($v['source_type']) {
                'payroll_periods' => $this->payroll($v, $cashAccount, $userId, $today, $now, $year),
                'employee_loans' => $this->loan($v, $method, $cashAccount, $userId, $today, $now),
                'claims' => $this->claim($v, $method, $cashAccount, $userId, $userName, $today, $now, $year),
                'separations' => $this->finalPay($v, $cashAccount, $userId, $today, $now, $year),
                'fin_bills' => $this->bill($v, $cashAccount, $userId, $today),
                default => throw new RuleViolation(__('Unknown voucher source.')),
            };
            Db::exec(
                "UPDATE fin_vouchers SET status = 'Released', method = ?, reference_no = ?, cash_account = ?, released_by = ?, released_at = ? WHERE voucher_id = ?",
                [$method, mb_substr($reference, 0, 64) ?: null, $cashAccount, $userId, $now, $v['voucher_id']],
            );
            $this->audit->log('fin.voucher.release', ['voucher_no' => $v['voucher_no'], 'payee' => $v['payee_name'], 'amount' => $v['net_amount'], 'source' => $v['source_type'], 'external' => false]);
        });
    }

    /** @param array<string, mixed> $v */
    private function payroll(array $v, string $cashAccount, ?string $userId, string $today, string $now, int $year): void
    {
        $period = Db::one('SELECT * FROM payroll_periods WHERE period_id = ? FOR UPDATE', [$v['source_id']]);
        if (! $period || $period['status'] !== 'Approved') {
            throw new RuleViolation(__('This payroll is no longer approved in HR4.'));
        }
        $byDept = Db::all('SELECT e.department_id, SUM(ps.gross_pay) gross, SUM(ps.sss) sss, SUM(ps.philhealth) ph, SUM(ps.pagibig) pi,
                                  SUM(ps.withholding_tax + ps.tax_adjustment) tax, SUM(ps.total_deductions) ded, SUM(ps.net_pay) net,
                                  SUM(ps.sss_er + ps.sss_ec) sss_er, SUM(ps.philhealth_er) ph_er, SUM(ps.pagibig_er) pi_er, SUM(ps.service_charge) sc
                             FROM payslips ps JOIN employees e ON e.employee_id = ps.employee_id
                            WHERE ps.period_id = ? GROUP BY e.department_id', [$period['period_id']]);
        $expense = $period['run_type'] === '13th Month' ? '5105' : '5100';
        $lines = [];
        $totals = ['sss' => 0, 'ph' => 0, 'pi' => 0, 'tax' => 0, 'ded' => 0, 'net' => 0, 'gross' => 0, 'sss_er' => 0, 'ph_er' => 0, 'pi_er' => 0, 'sc' => 0];
        $usage = [];
        $employerUsage = [];
        foreach ($byDept as $row) {
            // The service charge share is the staff's money collected by CORE2 (2170), not salary expense.
            $lines[] = JournalPoster::debit($expense, (float) $row['gross'] - (float) $row['sc'], $row['department_id'], $period['name']);
            $employer = JournalPoster::round((float) $row['sss_er'] + (float) $row['ph_er'] + (float) $row['pi_er']);
            if ($employer > 0) {
                $lines[] = JournalPoster::debit('5110', $employer, $row['department_id'], 'Employer contributions · '.$period['name']);
            }
            foreach ($totals as $key => $_) {
                $totals[$key] += (float) $row[$key];
            }
            if ($row['department_id']) {
                $usage[$row['department_id']] = ($usage[$row['department_id']] ?? 0) + (float) $row['gross'] - (float) $row['sc'];
                $employerUsage[$row['department_id']] = ($employerUsage[$row['department_id']] ?? 0) + $employer;
            }
        }
        if ($totals['sc'] > 0) {
            $lines[] = JournalPoster::debit('2170', $totals['sc'], null, 'Service charge shared with staff (RA 11360)');
        }
        $loanLines = $this->loans->periodByAccount($period['period_id']);
        $other = $totals['ded'] - $totals['sss'] - $totals['ph'] - $totals['pi'] - $totals['tax'] - array_sum($loanLines);
        foreach ($loanLines as $account => $amount) {
            $accountName = (string) Db::val('SELECT name FROM fin_accounts WHERE account_code = ?', [$account]);
            $lines[] = JournalPoster::credit((string) $account, $amount, null, 'Loan deductions · '.($accountName ?: $account));
        }
        $gap = JournalPoster::round($totals['gross'] - $totals['ded'] - $totals['net']);
        if (abs($gap) > 1) {
            throw new RuleViolation(__('Payslip totals do not add up (gross − deductions ≠ net by :value1). Recompute the payroll in HR4.', ['value1' => Format::money($gap)]));
        }
        array_push(
            $lines,
            JournalPoster::credit('2110', $totals['sss'], null, 'SSS employee share'),
            JournalPoster::credit('2120', $totals['ph'], null, 'PhilHealth employee share'),
            JournalPoster::credit('2130', $totals['pi'], null, 'Pag-IBIG employee share'),
            JournalPoster::credit('2140', $totals['tax'], null, 'Withholding tax on compensation'),
            JournalPoster::credit('2160', $other + $gap, null, 'Other deductions'),
            JournalPoster::credit($cashAccount, $totals['net'], null, 'Net pay'),
        );
        foreach ([['2110', 'sss_er', 'SSS employer share and EC'], ['2120', 'ph_er', 'PhilHealth employer share'], ['2130', 'pi_er', 'Pag-IBIG employer share']] as [$account, $key, $memo]) {
            if ($totals[$key] > 0) {
                $lines[] = JournalPoster::credit($account, $totals[$key], null, $memo);
            }
        }
        $this->journal->post('Payroll', $period['period_id'], $today, 'Payroll released: '.$period['name'], $lines, 'Posted', $userId);
        Db::exec("UPDATE payroll_periods SET status = 'Released', released_by = ?, released_at = ? WHERE period_id = ?", [$userId, $now, $period['period_id']]);
        Db::exec("DELETE FROM fin_budget_usage WHERE source = 'fin_vouchers' AND source_id = ?", [$v['voucher_id']]);
        foreach ($usage as $departmentId => $amount) {
            $this->budgets->record('fin_vouchers', $v['voucher_id'], 'Actual', $year, (string) $departmentId, array_filter([$expense => $amount, '5110' => $employerUsage[$departmentId] ?? 0]), false);
        }
        foreach (Db::all('SELECT ps.payslip_id, ps.net_pay, e.user_id FROM payslips ps JOIN employees e ON e.employee_id = ps.employee_id WHERE ps.period_id = ? AND e.user_id IS NOT NULL', [$period['period_id']]) as $row) {
            $this->notifier->user('employee', $row['user_id'], null, 'payslips', $row['payslip_id'], 'Your payslip is ready',
                $period['name'].': net pay '.Format::money($row['net_pay']).'. Open Self-Service > My payslips.');
        }
        $this->loans->closePaidAfterRelease($period['period_id']);
        $this->audit->log('hr4.payroll.release', ['period_id' => $period['period_id'], 'voucher_no' => $v['voucher_no']]);
    }

    /** @param array<string, mixed> $v */
    private function loan(array $v, string $method, string $cashAccount, ?string $userId, string $today, string $now): void
    {
        $loan = Db::one('SELECT l.*, e.department_id, e.user_id FROM employee_loans l JOIN employees e ON e.employee_id = l.employee_id WHERE l.loan_id = ? FOR UPDATE', [$v['source_id']]);
        if (! $loan || $loan['status'] !== 'Approved' || $loan['released_at']) {
            throw new RuleViolation(__('This loan is no longer approved in HR4.'));
        }
        $this->journal->post('Employee loan', $loan['loan_id'], $today, $loan['loan_type'].' '.$loan['loan_no'].' to '.$v['payee_name'], [
            JournalPoster::debit($this->loans->account($loan['loan_type']), $loan['principal'], $loan['department_id'], $loan['loan_type'].' '.$loan['loan_no']),
            JournalPoster::credit($cashAccount, $loan['principal']),
        ], 'Posted', $userId);
        Db::exec("UPDATE employee_loans SET status = 'Active', released_at = ?, start_date = ? WHERE loan_id = ?", [$now, $today, $loan['loan_id']]);
        if ($loan['user_id']) {
            $this->notifier->user('employee', $loan['user_id'], null, 'employee_loans', $loan['loan_id'], 'Loan released',
                $loan['loan_type'].' '.$loan['loan_no'].' of '.Format::money($loan['principal']).' was paid to you by '.strtolower($method)
                .'. Each payroll from now on deducts '.Format::money($loan['installment']).' until it is paid.');
        }
    }

    /** @param array<string, mixed> $v */
    private function claim(array $v, string $method, string $cashAccount, ?string $userId, string $userName, string $today, string $now, int $year): void
    {
        $claim = Db::one('SELECT c.*, e.department_id, e.user_id FROM claims c JOIN employees e ON e.employee_id = c.employee_id WHERE c.claim_id = ? FOR UPDATE', [$v['source_id']]);
        if (! $claim || $claim['status'] !== 'Approved') {
            throw new RuleViolation(__('This claim is no longer approved in HR3.'));
        }
        $this->journal->post('Claim', $claim['claim_id'], $today, 'Claim '.$claim['reference_id'].' paid to '.$v['payee_name'], [
            JournalPoster::debit('5140', $claim['total_amount'], $claim['department_id'], 'Claim '.$claim['reference_id']),
            JournalPoster::credit($cashAccount, $claim['total_amount']),
        ], 'Posted', $userId);
        Db::exec("UPDATE claims SET status = 'Paid', paid_by = ?, paid_at = ? WHERE claim_id = ? AND status = 'Approved'", [mb_substr($userName ?: 'Finance', 0, 100), $now, $claim['claim_id']]);
        if ($claim['user_id']) {
            $this->notifier->user('employee', $claim['user_id'], null, 'claims', $claim['claim_id'], 'Claim paid',
                'Claim '.$claim['reference_id'].' ('.Format::money($claim['total_amount']).') was paid by '.strtolower($method).'.');
        }
        if ($claim['department_id']) {
            $this->budgets->record('fin_vouchers', $v['voucher_id'], 'Actual', $year, $claim['department_id'], ['5140' => (float) $claim['total_amount']]);
        }
    }

    /** @param array<string, mixed> $v */
    private function finalPay(array $v, string $cashAccount, ?string $userId, string $today, string $now, int $year): void
    {
        $separation = Db::one('SELECT s.*, e.department_id FROM separations s JOIN employees e ON e.employee_id = s.employee_id WHERE s.separation_id = ? FOR UPDATE', [$v['source_id']]);
        if (! $separation || $separation['status'] !== 'Completed' || $separation['final_pay_paid_at']) {
            throw new RuleViolation(__('This final pay is not waiting for payment.'));
        }
        $loanSettled = JournalPoster::round((float) (json_decode((string) $separation['final_pay_breakdown'], true)['loan_deduction'] ?? 0));
        $earned = JournalPoster::round((float) $separation['final_pay_amount'] + $loanSettled);
        $settlement = [];
        foreach ($this->loans->finalPayByAccount($separation['separation_id']) as $account => $amount) {
            $accountName = (string) Db::val('SELECT name FROM fin_accounts WHERE account_code = ?', [$account]);
            $settlement[] = JournalPoster::credit((string) $account, $amount, null, 'Loan settled from final pay · '.($accountName ?: $account));
        }
        $this->journal->post('Final pay', $separation['separation_id'], $today, 'Final pay of '.$v['payee_name'], [
            JournalPoster::debit('5100', $earned, $separation['department_id'], 'Final pay'), ...$settlement, JournalPoster::credit($cashAccount, $separation['final_pay_amount']),
        ], 'Posted', $userId);
        Db::exec('UPDATE separations SET final_pay_paid_at = ? WHERE separation_id = ?', [$now, $separation['separation_id']]);
        $this->budgets->record('fin_vouchers', $v['voucher_id'], 'Actual', $year, (string) $separation['department_id'], ['5100' => $earned]);
    }

    /** @param array<string, mixed> $v */
    private function bill(array $v, string $cashAccount, ?string $userId, string $today): void
    {
        $bill = Db::one('SELECT * FROM fin_bills WHERE bill_id = ? FOR UPDATE', [$v['source_id']]);
        if (! $bill || $bill['status'] !== 'Open') {
            throw new RuleViolation(__('This bill is not open.'));
        }
        $lines = [JournalPoster::debit('2000', $bill['gross_amount'], null, 'Bill '.$bill['bill_no']), JournalPoster::credit($cashAccount, $v['net_amount'], null, $v['payee_name'])];
        if ((float) $bill['ewt_amount'] > 0) {
            $lines[] = JournalPoster::credit('2150', $bill['ewt_amount'], null, 'EWT withheld (BIR 2307)');
        }
        $this->journal->post('Payment', $v['voucher_id'], $today, 'Payment '.$v['voucher_no'].' to '.$v['payee_name'], $lines, 'Posted', $userId);
        Db::exec("UPDATE fin_bills SET status = 'Paid' WHERE bill_id = ?", [$bill['bill_id']]);
        if ($bill['po_id']) {
            $this->closePoIfDone($bill['po_id']);
        }
    }
}
