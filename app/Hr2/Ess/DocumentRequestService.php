<?php

namespace App\Hr2\Ess;

use App\Exceptions\RuleViolation;
use App\Support\Audit\AuditTrail;
use App\Support\Db;
use App\Support\Files\UploadStore;
use App\Support\Notifications\Notifier;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

final class DocumentRequestService
{
    public const TYPES = ['COE' => 'Certificate of Employment', 'BIR2316' => 'BIR Form 2316', 'PayslipCopy' => 'Payslip copy'];

    public function __construct(private UploadStore $uploads, private AuditTrail $audit, private Notifier $notifier) {}

    /** @return array<string, mixed>|null */
    public function find(string $id): ?array
    {
        return Db::one("SELECT r.*, CONCAT(e.first_name, ' ', e.last_name) AS name, e.department_id, e.user_id
            FROM document_requests r JOIN employees e ON e.employee_id = r.employee_id WHERE r.request_id = ?", [$id]);
    }

    /** @return list<array<string, mixed>> */
    public function mine(string $employeeId): array
    {
        return Db::all('SELECT r.*, pp.name AS period_name FROM document_requests r LEFT JOIN payroll_periods pp ON pp.period_id = r.period_id
            WHERE r.employee_id = ? ORDER BY r.created_at DESC', [$employeeId]);
    }

    /** @return list<array<string, mixed>> */
    public function periods(string $employeeId): array
    {
        return Db::all("SELECT pp.period_id, pp.name FROM payslips ps JOIN payroll_periods pp ON pp.period_id = ps.period_id
            WHERE ps.employee_id = ? AND pp.status = 'Released' ORDER BY pp.end_date DESC", [$employeeId]);
    }

    /**
     * @param array<int, string> $params
     * @return list<array<string, mixed>>
     */
    public function queue(string $employeeId, string $where, array $params): array
    {
        return Db::all("SELECT r.*, CONCAT(e.first_name, ' ', e.last_name) AS name, d.name AS department_name, pp.name AS period_name
            FROM document_requests r JOIN employees e ON e.employee_id = r.employee_id
            LEFT JOIN departments d ON d.department_id = e.department_id LEFT JOIN payroll_periods pp ON pp.period_id = r.period_id
            WHERE r.status = 'Pending' AND r.employee_id <> ? AND $where ORDER BY r.created_at", [$employeeId, ...$params]);
    }

    /**
     * @param array<string, mixed> $request
     * @return array<string, mixed>|null
     */
    public function payslip(array $request): ?array
    {
        $id = Db::val("SELECT ps.payslip_id FROM payslips ps JOIN payroll_periods pp ON pp.period_id = ps.period_id
            WHERE ps.employee_id = ? AND ps.period_id = ? AND pp.status = 'Released'", [$request['employee_id'], (string) $request['period_id']]);

        return $id ? app(PayslipService::class)->find((string) $id) : null;
    }

    /** @param array<string, string|null> $me */
    public function request(array $me, string $type, string $purpose, string $taxYear, string $periodId, string $includeSalary): void
    {
        $purpose = mb_substr($purpose, 0, 255);
        $taxYearValue = $type === 'BIR2316' ? (int) $taxYear : null;
        $periodValue = $type === 'PayslipCopy' ? $periodId : null;

        if (empty($me['employee_id'])) {
            throw new RuleViolation(__('Your account is not linked to an employee record. Please contact HR.'));
        }
        if (! isset(self::TYPES[$type])) {
            throw new RuleViolation(__('Choose a document.'));
        }
        if ($purpose === '') {
            throw new RuleViolation(__('Tell HR what the document is for (for example: bank loan, visa application).'));
        }
        if ($type === 'BIR2316' && ($taxYearValue < 2000 || $taxYearValue > (int) date('Y'))) {
            throw new RuleViolation(__('Choose the tax year.'));
        }
        if ($type === 'PayslipCopy' && ! Db::val("SELECT 1 FROM payslips ps JOIN payroll_periods pp ON pp.period_id = ps.period_id
            WHERE ps.employee_id = ? AND ps.period_id = ? AND pp.status = 'Released'", [$me['employee_id'], (string) $periodValue])) {
            throw new RuleViolation(__('Choose a released payroll period.'));
        }
        if (Db::val("SELECT 1 FROM document_requests WHERE employee_id = ? AND doc_type = ? AND status = 'Pending' AND (tax_year <=> ?) AND (period_id <=> ?)",
            [$me['employee_id'], $type, $taxYearValue, $periodValue])) {
            throw new RuleViolation(__('You already have a pending request for this document.'));
        }

        $id = (string) Str::uuid();
        Db::exec('INSERT INTO document_requests (request_id, employee_id, doc_type, purpose, include_salary, tax_year, period_id) VALUES (?, ?, ?, ?, ?, ?, ?)',
            [$id, $me['employee_id'], $type, $purpose, $type === 'COE' && $includeSalary === '1' ? 1 : 0, $taxYearValue, $periodValue]);
        $this->notifier->permission('document.manage', $me['department_id'] ?? null, 'document_requests', $id, 'Document request',
            $me['name'].' requested a '.self::TYPES[$type].($taxYearValue ? ' ('.$taxYearValue.')' : '').' for: '.$purpose.'.');
    }

    public function cancel(string $id, ?string $employeeId): bool
    {
        $request = $this->find($id);
        if (! $request || $request['employee_id'] !== $employeeId || $request['status'] !== 'Pending') {
            return false;
        }
        Db::exec("UPDATE document_requests SET status = 'Cancelled' WHERE request_id = ? AND status = 'Pending'", [$request['request_id']]);

        return true;
    }

    /**
     * @param array<string, string|null> $me
     * @param array<string, mixed> $request
     */
    public function decide(array $request, bool $issue, string $note, ?UploadedFile $upload, array $me): void
    {
        $note = mb_substr($note, 0, 500);
        if ($request['employee_id'] === $me['employee_id']) {
            throw new RuleViolation(__('Another HR person must issue your own documents.'));
        }
        if (! $issue && $note === '') {
            throw new RuleViolation(__('Add a short note so the employee knows why it was rejected.'));
        }
        if (! $issue) {
            Db::exec("UPDATE document_requests SET status = 'Rejected', processed_by = ?, processed_at = NOW(), note = ? WHERE request_id = ?",
                [$me['user_id'], $note, $request['request_id']]);
            $message = self::TYPES[$request['doc_type']].' request rejected: '.$note;
        } else {
            $file = null;
            $data = null;
            if ($request['doc_type'] === 'BIR2316') {
                if (! $upload) {
                    throw new RuleViolation(__('BIR 2316: upload the signed PDF.'));
                }
                try {
                    $file = $this->uploads->store($upload, 'documents', ['pdf']);
                } catch (RuleViolation $error) {
                    throw new RuleViolation(__('BIR 2316: :value1', ['value1' => $error->getMessage()]));
                }
            } elseif ($request['doc_type'] === 'COE') {
                $employee = app(HomeService::class)->employee((string) $request['employee_id']);
                $data = json_encode([
                    'full_name' => $employee['full_name'], 'position' => $employee['position_title'], 'department' => $employee['department_name'],
                    'hire_date' => $employee['hire_date'], 'end_date' => $employee['end_date'] ?? null,
                    'salary' => $request['include_salary'] ? (float) $employee['salary_amount'] : null,
                    'purpose' => $request['purpose'], 'issued_by' => $me['name'], 'issued_on' => date('Y-m-d'),
                ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            } elseif (! $this->payslip($request)) {
                throw new RuleViolation(__('That payslip is no longer available.'));
            }
            Db::exec("UPDATE document_requests SET status = 'Ready', file_path = ?, issued_data = ?, verification_code = ?, processed_by = ?, processed_at = NOW(), note = ?
                WHERE request_id = ? AND status = 'Pending'",
                [$file, $data, strtoupper(bin2hex(random_bytes(5))), $me['user_id'], $note ?: null, $request['request_id']]);
            $message = 'Your '.self::TYPES[$request['doc_type']].' is ready. Open Self-Service → Documents to view or download it.';
        }

        $this->audit->log('hr2.document.'.($issue ? 'issue' : 'reject'), ['request_id' => $request['request_id'], 'doc_type' => $request['doc_type']], ['target_user_id' => $request['user_id']]);
        if ($request['user_id']) {
            $this->notifier->user('employee', $request['user_id'], null, 'document_requests', $request['request_id'],
                self::TYPES[$request['doc_type']].($issue ? ' ready' : ' rejected'), $message);
        }
    }

    /**
     * @param array<string, mixed> $request
     * @return array<mixed>
     */
    public function viewData(array $request): ?array
    {
        if ($request['doc_type'] === 'COE') {
            return json_decode((string) $request['issued_data'], true) ?: [];
        }

        return $request['doc_type'] === 'PayslipCopy' ? $this->payslip($request) : null;
    }

    /** @return array<string, mixed>|null a certificate of employment or payslip copy by its printed verification code */
    public function verification(string $code): ?array
    {
        return Db::one("SELECT r.doc_type, r.processed_at, r.status, e.first_name, e.last_name, pp.name AS period_name
            FROM document_requests r JOIN employees e ON e.employee_id = r.employee_id LEFT JOIN payroll_periods pp ON pp.period_id = r.period_id
            WHERE r.verification_code = ? AND r.doc_type IN ('COE', 'PayslipCopy')", [$code]);
    }
}
