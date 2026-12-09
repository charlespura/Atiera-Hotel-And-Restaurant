<?php

namespace App\Fin\Financials;

use App\Support\Audit\AuditTrail;
use App\Support\Db;
use App\Support\Format;
use App\Support\Notifications\Notifier;
use App\Support\Settings;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB as LaravelDB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/** Keeps approved HR payments synchronized with FIN payment vouchers. */
final class HrVoucherSync
{
    public function __construct(
        private BudgetGuard $budgets,
        private JournalPoster $journal,
        private Notifier $notifier,
        private AuditTrail $audit,
        private Settings $settings,
    ) {
    }

    /**
     * Mirror approved HR payment records into FIN and record eligible claims paid outside FIN.
     * Synchronization is deliberately best effort, matching the legacy dashboard and FIN page behavior.
     */
    public function sync(): void
    {
        try {
            LaravelDB::transaction(function (): void {
                $this->syncPayroll();
                $this->syncClaims();
                $this->syncCompanyLoans();
                $this->syncFinalPay();
            });
        } catch (Throwable $exception) {
            Log::error('FIN voucher sync failed.', ['exception' => $exception]);
        }
    }

    private function syncPayroll(): void
    {
        foreach (Db::all(
            "SELECT pp.period_id, pp.name, pp.run_type, pp.computed_by, pp.approved_by, pp.approved_at,
                    COUNT(ps.payslip_id) AS slips, COALESCE(SUM(ps.gross_pay), 0) AS gross,
                    COALESCE(SUM(ps.net_pay), 0) AS net
               FROM payroll_periods pp JOIN payslips ps ON ps.period_id = pp.period_id
              WHERE pp.status = 'Approved'
              GROUP BY pp.period_id, pp.name, pp.run_type, pp.computed_by, pp.approved_by, pp.approved_at",
        ) as $period) {
            $this->syncGeneratedVoucher(
                'payroll_periods',
                (string) $period['period_id'],
                'Payroll',
                'Employees (' . (int) $period['slips'] . ' payslips)',
                null,
                ($period['run_type'] === '13th Month' ? '13th-month pay: ' : 'Payroll: ')
                    . $period['name'] . ' · net pay ' . Format::money($period['net']),
                (float) $period['net'],
                0.0,
                $period['computed_by'] !== null ? (string) $period['computed_by'] : null,
                $period['approved_by'] !== null ? (string) $period['approved_by'] : null,
                $period['approved_at'] !== null ? (string) $period['approved_at'] : null,
            );
        }

        foreach (Db::all(
            "SELECT v.source_id FROM fin_vouchers v JOIN payroll_periods pp ON pp.period_id = v.source_id
              WHERE v.source_type = 'payroll_periods'
                AND v.status IN ('Approved', 'Pending approval', 'Pending 2nd approval')
                AND pp.status <> 'Approved'",
        ) as $voucher) {
            $this->voidVoucher('payroll_periods', (string) $voucher['source_id'], 'Payroll was sent back in HR4 for corrections.');
        }
    }

    private function syncClaims(): void
    {
        foreach (Db::all(
            "SELECT c.claim_id, c.reference_id, c.total_amount, finance_user.user_id AS approved_by, c.approved_at,
                    e.department_id, e.user_id AS preparer, e.first_name, e.last_name
               FROM claims c JOIN employees e ON e.employee_id = c.employee_id
               LEFT JOIN employees finance_approver ON finance_approver.employee_id = c.approved_by
               LEFT JOIN users finance_user ON finance_user.user_id = finance_approver.user_id
              WHERE c.status = 'Approved' AND c.total_amount > 0
                AND COALESCE(c.currency_code, 'PHP') = 'PHP'",
        ) as $claim) {
            $this->syncGeneratedVoucher(
                'claims',
                (string) $claim['claim_id'],
                'Employee claim',
                trim((string) $claim['first_name'] . ' ' . (string) $claim['last_name']),
                $claim['department_id'] !== null ? (string) $claim['department_id'] : null,
                'Claim ' . $claim['reference_id'] . ' reimbursement',
                (float) $claim['total_amount'],
                0.0,
                $claim['preparer'] !== null ? (string) $claim['preparer'] : null,
                $claim['approved_by'] !== null ? (string) $claim['approved_by'] : null,
                $claim['approved_at'] !== null ? (string) $claim['approved_at'] : null,
            );
        }

        foreach (Db::all(
            "SELECT v.source_id, c.status FROM fin_vouchers v JOIN claims c ON c.claim_id = v.source_id
              WHERE v.source_type = 'claims'
                AND v.status IN ('Approved', 'Pending approval', 'Pending 2nd approval')
                AND c.status NOT IN ('Approved', 'Paid')",
        ) as $voucher) {
            $this->voidVoucher('claims', (string) $voucher['source_id'], 'The claim is now ' . $voucher['status'] . ' in HR3.');
        }

        $goLive = (string) $this->settings->get('fin_go_live', date('Y-m-d'));
        foreach (Db::all(
            "SELECT c.claim_id, c.reference_id, c.total_amount, e.department_id, e.first_name, e.last_name
               FROM claims c JOIN employees e ON e.employee_id = c.employee_id
               LEFT JOIN fin_vouchers v ON v.source_type = 'claims' AND v.source_id = c.claim_id
              WHERE c.status = 'Paid' AND v.voucher_id IS NULL AND c.paid_at >= ?
                AND c.total_amount > 0 AND COALESCE(c.currency_code, 'PHP') = 'PHP'",
            [$goLive],
        ) as $claim) {
            $this->upsertVoucher(
                'claims',
                (string) $claim['claim_id'],
                'Employee claim',
                trim((string) $claim['first_name'] . ' ' . (string) $claim['last_name']),
                $claim['department_id'] !== null ? (string) $claim['department_id'] : null,
                'Claim ' . $claim['reference_id'] . ' reimbursement',
                (float) $claim['total_amount'],
                0.0,
            );
        }

        foreach (Db::all(
            "SELECT v.* FROM fin_vouchers v JOIN claims c ON c.claim_id = v.source_id
              WHERE v.source_type = 'claims'
                AND v.status IN ('Approved', 'Pending approval', 'Pending 2nd approval')
                AND c.status = 'Paid'",
        ) as $voucher) {
            $this->recordPaidClaim($voucher);
        }
    }

    private function syncCompanyLoans(): void
    {
        foreach (Db::all(
            "SELECT l.loan_id, l.loan_no, l.loan_type, l.principal, l.requested_by, l.reviewed_by, l.reviewed_at,
                    e.department_id, e.first_name, e.last_name
               FROM employee_loans l JOIN employees e ON e.employee_id = l.employee_id
               LEFT JOIN hr_loan_types t ON t.name = l.loan_type
              WHERE l.status = 'Approved' AND l.released_at IS NULL
                AND COALESCE(t.category, CASE WHEN l.loan_type IN ('Cash advance', 'Salary loan') THEN 'Company' ELSE 'Government' END) = 'Company'",
        ) as $loan) {
            $name = trim((string) $loan['first_name'] . ' ' . (string) $loan['last_name']);
            $this->syncGeneratedVoucher(
                'employee_loans',
                (string) $loan['loan_id'],
                'Employee loan',
                $name,
                $loan['department_id'] !== null ? (string) $loan['department_id'] : null,
                $loan['loan_type'] . ' ' . $loan['loan_no'] . ' to ' . $name,
                (float) $loan['principal'],
                0.0,
                $loan['requested_by'] !== null ? (string) $loan['requested_by'] : null,
                $loan['reviewed_by'] !== null ? (string) $loan['reviewed_by'] : null,
                $loan['reviewed_at'] !== null ? (string) $loan['reviewed_at'] : null,
            );
        }

        foreach (Db::all(
            "SELECT v.source_id, l.status FROM fin_vouchers v JOIN employee_loans l ON l.loan_id = v.source_id
              WHERE v.source_type = 'employee_loans'
                AND v.status IN ('Approved', 'Pending approval', 'Pending 2nd approval')
                AND l.status <> 'Approved'",
        ) as $voucher) {
            $this->voidVoucher('employee_loans', (string) $voucher['source_id'], 'The loan is now ' . $voucher['status'] . ' in HR4.');
        }
    }

    private function syncFinalPay(): void
    {
        foreach (Db::all(
            "SELECT s.separation_id, s.final_pay_amount, s.filed_by, s.approved_by, s.approved_at,
                    e.department_id, e.first_name, e.last_name
               FROM separations s JOIN employees e ON e.employee_id = s.employee_id
              WHERE s.status = 'Completed' AND s.final_pay_amount > 0 AND s.final_pay_paid_at IS NULL",
        ) as $separation) {
            $name = trim((string) $separation['first_name'] . ' ' . (string) $separation['last_name']);
            $this->syncGeneratedVoucher(
                'separations',
                (string) $separation['separation_id'],
                'Final pay',
                $name,
                $separation['department_id'] !== null ? (string) $separation['department_id'] : null,
                'Final pay of ' . $name,
                (float) $separation['final_pay_amount'],
                0.0,
                $separation['filed_by'] !== null ? (string) $separation['filed_by'] : null,
                $separation['approved_by'] !== null ? (string) $separation['approved_by'] : null,
                $separation['approved_at'] !== null ? (string) $separation['approved_at'] : null,
            );
        }
    }

    private function syncGeneratedVoucher(
        string $sourceType,
        string $sourceId,
        string $payeeType,
        string $payeeName,
        ?string $departmentId,
        string $description,
        float $gross,
        float $ewt,
        ?string $preparer,
        ?string $approver,
        ?string $approvedAt,
    ): ?string {
        $existing = Db::one(
            'SELECT voucher_id, status, net_amount, prepared_by, approved_by, approved_at, approved2_by, approved2_at
               FROM fin_vouchers WHERE source_type = ? AND source_id = ?',
            [$sourceType, $sourceId],
        );
        $voucherId = $this->upsertVoucher($sourceType, $sourceId, $payeeType, $payeeName, $departmentId, $description, $gross, $ewt);
        if ($voucherId === null) {
            return null;
        }

        $net = $this->round($gross - $ewt);
        $threshold = (float) $this->settings->get('fin_dual_approval_amount', 100000.0);
        $amountChanged = !$existing || $existing['status'] === 'Void' || abs((float) $existing['net_amount'] - $net) >= 0.01;
        if (!$approver && !$amountChanged && !empty($existing['approved_by'])) {
            $approver = (string) $existing['approved_by'];
            $approvedAt = $existing['approved_at'] !== null ? (string) $existing['approved_at'] : null;
        }

        $changed = $amountChanged
            || (string) ($existing['prepared_by'] ?? '') !== (string) ($preparer ?? '')
            || (string) ($existing['approved_by'] ?? '') !== (string) ($approver ?? '');
        $secondApprover = !$changed && $net >= $threshold ? ($existing['approved2_by'] ?? null) : null;
        $secondAt = $secondApprover ? ($existing['approved2_at'] ?? null) : null;
        $status = !$approver ? 'Pending approval' : ($net >= $threshold && !$secondApprover ? 'Pending 2nd approval' : 'Approved');

        Db::exec(
            "UPDATE fin_vouchers SET status = ?, prepared_by = ?, approved_by = ?, approved_at = ?, approved2_by = ?, approved2_at = ?
              WHERE voucher_id = ? AND status IN ('Approved', 'Pending approval', 'Pending 2nd approval')",
            [$status, $preparer, $approver, $approvedAt, $secondApprover, $secondAt, $voucherId],
        );

        if ($status === 'Pending 2nd approval' && (!$existing || $existing['status'] !== 'Pending 2nd approval' || $changed)) {
            $this->notifier->permission(
                'disbursement.approve',
                null,
                'fin_vouchers',
                $voucherId,
                'Second payment approval needed',
                $payeeName . ': ' . Format::money($net) . '. A different Finance approver must review this payment.',
            );
        }

        return $voucherId;
    }

    private function upsertVoucher(
        string $sourceType,
        string $sourceId,
        string $payeeType,
        string $payeeName,
        ?string $departmentId,
        string $description,
        float $gross,
        float $ewt,
        string $status = 'Approved',
    ): ?string {
        $existing = Db::one(
            'SELECT voucher_id, status FROM fin_vouchers WHERE source_type = ? AND source_id = ?',
            [$sourceType, $sourceId],
        );

        $values = [
            'payee_name' => mb_substr($payeeName, 0, 160),
            'department_id' => $departmentId,
            'description' => mb_substr($description, 0, 255),
            'gross_amount' => $this->round($gross),
            'ewt_amount' => $this->round($ewt),
            'net_amount' => $this->round($gross - $ewt),
        ];
        if ($existing !== null) {
            if (in_array($existing['status'], ['Void', 'Approved', 'Pending approval', 'Pending 2nd approval'], true)) {
                $values['status'] = $existing['status'] === 'Void' ? $status : $existing['status'];
                if ($existing['status'] === 'Void') {
                    $values['note'] = null;
                }
                LaravelDB::table('fin_vouchers')->where('voucher_id', $existing['voucher_id'])->update($values);
            }

            return (string) $existing['voucher_id'];
        }

        $voucherId = (string) Str::uuid();
        Db::exec(
            'INSERT INTO fin_vouchers
                (voucher_id, voucher_no, payee_type, payee_name, source_type, source_id, department_id, description,
                 gross_amount, ewt_amount, net_amount, status, prepared_by)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [
                $voucherId,
                $this->budgets->nextNumber('PV'),
                $payeeType,
                mb_substr($payeeName, 0, 160),
                $sourceType,
                $sourceId,
                $departmentId,
                mb_substr($description, 0, 255),
                $this->round($gross),
                $this->round($ewt),
                $this->round($gross - $ewt),
                $status,
                null,
            ],
        );

        return $voucherId;
    }

    private function voidVoucher(string $sourceType, string $sourceId, string $reason): void
    {
        Db::exec(
            "UPDATE fin_vouchers SET status = 'Void', note = ?
              WHERE source_type = ? AND source_id = ?
                AND status IN ('Approved', 'Pending approval', 'Pending 2nd approval')",
            [mb_substr($reason, 0, 500), $sourceType, $sourceId],
        );
    }

    /** A claim already paid in the mobile app still needs its single FIN journal record. */
    private function recordPaidClaim(array $voucher): void
    {
        $claim = Db::one(
            'SELECT c.*, e.department_id, e.user_id FROM claims c JOIN employees e ON e.employee_id = c.employee_id WHERE c.claim_id = ?',
            [(string) $voucher['source_id']],
        );
        if (!$claim || $claim['status'] !== 'Paid') {
            return;
        }

        $today = date('Y-m-d');
        $this->journal->post(
            'Claim',
            (string) $claim['claim_id'],
            $today,
            'Claim ' . $claim['reference_id'] . ' paid to ' . $voucher['payee_name'],
            [
                JournalPoster::debit('5140', (float) $claim['total_amount'], $claim['department_id'], 'Claim ' . $claim['reference_id']),
                JournalPoster::credit('1010', (float) $claim['total_amount']),
            ],
            'Posted',
            Auth::id() ? (string) Auth::id() : null,
        );

        $year = (int) date('Y');
        if ($claim['department_id']) {
            $this->budgets->record(
                'fin_vouchers',
                (string) $voucher['voucher_id'],
                'Actual',
                $year,
                (string) $claim['department_id'],
                ['5140' => (float) $claim['total_amount']],
            );
        }

        Db::exec(
            "UPDATE fin_vouchers SET status = 'Released', method = ?, reference_no = ?, cash_account = ?, released_by = ?, released_at = ?, note = ?
              WHERE voucher_id = ? AND status IN ('Approved', 'Pending approval', 'Pending 2nd approval')",
            [
                'Bank transfer',
                'Paid in the mobile app',
                '1010',
                Auth::id() ? (string) Auth::id() : null,
                now()->toDateTimeString(),
                'Paid outside FIN (mobile app); recorded automatically.',
                (string) $voucher['voucher_id'],
            ],
        );
        $this->audit->log('fin.voucher.release', [
            'voucher_no' => $voucher['voucher_no'],
            'payee' => $voucher['payee_name'],
            'amount' => $voucher['net_amount'],
            'source' => 'claims',
            'external' => true,
        ]);
    }

    private function round(int|float|string|null $amount): float
    {
        return round((float) $amount, 2);
    }
}
