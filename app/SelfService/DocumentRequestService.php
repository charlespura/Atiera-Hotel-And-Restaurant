<?php

namespace Atiera\SelfService;

use RuntimeException;

/**
 * Self-Service document requests: Certificate of Employment (COE), BIR Form 2316 and payslip copies.
 * An employee requests one; HR issues it (a COE and a payslip copy get a verification code checked at
 * /verify/document.php, BIR 2316 is the signed PDF HR uploads) or rejects it with a note.
 */
final class DocumentRequestService
{
    public const TYPES = ['COE' => 'Certificate of Employment', 'BIR2316' => 'BIR Form 2316', 'PayslipCopy' => 'Payslip copy'];

    public function find(string $id): ?array
    {
        return hr_one("SELECT r.*, CONCAT(e.first_name, ' ', e.last_name) AS name, e.department_id, e.user_id
                         FROM document_requests r JOIN employees e ON e.employee_id = r.employee_id WHERE r.request_id = ?", [$id]);
    }

    /** The released payslip a payslip-copy request points to. */
    public function payslip(array $request): ?array
    {
        $id = hr_val("SELECT ps.payslip_id FROM payslips ps JOIN payroll_periods pp ON pp.period_id = ps.period_id
                       WHERE ps.employee_id = ? AND ps.period_id = ? AND pp.status = 'Released'", [$request['employee_id'], (string) $request['period_id']]);
        return $id ? hr4_payslip($id) : null;
    }

    /** The employee asks HR for a document; HR is told. */
    public function request(array $me, string $type, string $purpose, string $taxYear, string $periodId, string $includeSalary): void
    {
        $purpose = mb_substr($purpose, 0, 255);
        $taxYear = $type === 'BIR2316' ? (int) $taxYear : null;
        $periodId = $type === 'PayslipCopy' ? $periodId : null;
        if (empty($me['employee_id'])) {
            throw new RuntimeException('Your account is not linked to an employee record. Please contact HR.');
        } elseif (!isset(self::TYPES[$type])) {
            throw new RuntimeException('Choose a document.');
        } elseif ($purpose === '') {
            throw new RuntimeException('Tell HR what the document is for (for example: bank loan, visa application).');
        } elseif ($type === 'BIR2316' && ($taxYear < 2000 || $taxYear > (int) date('Y'))) {
            throw new RuntimeException('Choose the tax year.');
        } elseif ($type === 'PayslipCopy' && !hr_val("SELECT 1 FROM payslips ps JOIN payroll_periods pp ON pp.period_id = ps.period_id WHERE ps.employee_id = ? AND ps.period_id = ? AND pp.status = 'Released'", [$me['employee_id'], (string) $periodId])) {
            throw new RuntimeException('Choose a released payroll period.');
        } elseif (hr_val("SELECT 1 FROM document_requests WHERE employee_id = ? AND doc_type = ? AND status = 'Pending' AND (tax_year <=> ?) AND (period_id <=> ?)", [$me['employee_id'], $type, $taxYear, $periodId])) {
            throw new RuntimeException('You already have a pending request for this document.');
        }
        $id = hr_uuid();
        hr_exec(
            'INSERT INTO document_requests (request_id, employee_id, doc_type, purpose, include_salary, tax_year, period_id) VALUES (?, ?, ?, ?, ?, ?, ?)',
            [$id, $me['employee_id'], $type, $purpose, $type === 'COE' && $includeSalary === '1' ? 1 : 0, $taxYear, $periodId]
        );
        hr_notify_permission(
            'document.manage',
            $me['department_id'],
            'document_requests',
            $id,
            'Document request',
            $me['name'] . ' requested a ' . self::TYPES[$type] . ($taxYear ? " ($taxYear)" : '') . ' for: ' . $purpose . '.'
        );
    }

    /** Cancels the employee's own pending request; false when it is not theirs or not pending. */
    public function cancel(string $id, ?string $employeeId): bool
    {
        $request = $this->find($id);
        if (!$request || $request['employee_id'] !== $employeeId || $request['status'] !== 'Pending') {
            return false;
        }
        hr_exec("UPDATE document_requests SET status = 'Cancelled' WHERE request_id = ? AND status = 'Pending'", [$request['request_id']]);
        return true;
    }

    /**
     * HR issues ($issue) or rejects (with a note) a pending request and tells the employee. Never their own.
     * A COE keeps the certificate text as issued; BIR 2316 needs the uploaded PDF.
     */
    public function decide(array $request, bool $issue, string $note, ?array $upload, array $me): void
    {
        $note = mb_substr($note, 0, 500);
        if ($request['employee_id'] === $me['employee_id']) {
            throw new RuntimeException('Another HR person must issue your own documents.');
        }
        if (!$issue) {
            if ($note === '') {
                throw new RuntimeException('Add a short note so the employee knows why it was rejected.');
            }
            hr_exec("UPDATE document_requests SET status = 'Rejected', processed_by = ?, processed_at = NOW(), note = ? WHERE request_id = ?", [$me['user_id'], $note, $request['request_id']]);
            $message = self::TYPES[$request['doc_type']] . " request rejected: $note";
        } else {
            $file = null;
            $data = null;
            if ($request['doc_type'] === 'BIR2316') {
                try {
                    $file = hr_store_upload($upload, 'documents', ['pdf']);
                } catch (RuntimeException $error) {
                    throw new RuntimeException('BIR 2316: ' . $error->getMessage());
                }
            } elseif ($request['doc_type'] === 'COE') {
                $employee = hr_employee($request['employee_id']);
                // The certificate text is kept exactly as issued, even if the employee's record changes later.
                $data = json_encode([
                    'full_name' => $employee['full_name'], 'position' => $employee['position_title'], 'department' => $employee['department_name'],
                    'hire_date' => $employee['hire_date'], 'end_date' => $employee['end_date'] ?? null,
                    'salary' => $request['include_salary'] ? (float) $employee['salary_amount'] : null,
                    'purpose' => $request['purpose'], 'issued_by' => $me['name'], 'issued_on' => date('Y-m-d'),
                ], JSON_UNESCAPED_UNICODE);
            } elseif (!$this->payslip($request)) {
                throw new RuntimeException('That payslip is no longer available.');
            }
            hr_exec(
                "UPDATE document_requests SET status = 'Ready', file_path = ?, issued_data = ?, verification_code = ?, processed_by = ?, processed_at = NOW(), note = ?
                      WHERE request_id = ? AND status = 'Pending'",
                [$file, $data, strtoupper(bin2hex(random_bytes(5))), $me['user_id'], $note ?: null, $request['request_id']]
            );
            $message = 'Your ' . self::TYPES[$request['doc_type']] . ' is ready. Open Self-Service → Documents to view or download it.';
        }
        hr_audit('hr2.document.' . ($issue ? 'issue' : 'reject'), ['request_id' => $request['request_id'], 'doc_type' => $request['doc_type']], $request['user_id']);
        if ($request['user_id']) {
            hr_notify(
                'employee',
                $request['user_id'],
                null,
                'document_requests',
                $request['request_id'],
                self::TYPES[$request['doc_type']] . ($issue ? ' ready' : ' rejected'),
                $message
            );
        }
    }

    /** The employee's own requests, newest first. */
    public function mine(string $employeeId): array
    {
        return hr_all("SELECT r.*, pp.name AS period_name FROM document_requests r LEFT JOIN payroll_periods pp ON pp.period_id = r.period_id
                     WHERE r.employee_id = ? ORDER BY r.created_at DESC", [$employeeId]);
    }

    /** Released payroll periods the employee has a payslip in. */
    public function periods(string $employeeId): array
    {
        return hr_all("SELECT pp.period_id, pp.name FROM payslips ps JOIN payroll_periods pp ON pp.period_id = ps.period_id
                        WHERE ps.employee_id = ? AND pp.status = 'Released' ORDER BY pp.end_date DESC", [$employeeId]);
    }

    /** Pending requests of others within the HR person's scope (a condition on e), oldest first. */
    public function queue(string $employeeId, string $where, array $params): array
    {
        return hr_all("SELECT r.*, CONCAT(e.first_name, ' ', e.last_name) AS name, d.name AS department_name, pp.name AS period_name
                           FROM document_requests r JOIN employees e ON e.employee_id = r.employee_id
                           LEFT JOIN departments d ON d.department_id = e.department_id LEFT JOIN payroll_periods pp ON pp.period_id = r.period_id
                          WHERE r.status = 'Pending' AND r.employee_id <> ? AND $where ORDER BY r.created_at", [$employeeId, ...$params]);
    }
}
