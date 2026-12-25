<?php

namespace App\Hr2\Ess;

use App\Support\Db;

final class PayslipService
{
    /** @return list<array<string, mixed>> */
    public function released(string $employeeId): array
    {
        return Db::all("SELECT ps.payslip_id, ps.gross_pay, ps.total_deductions, ps.net_pay, pp.name, pp.pay_date
            FROM payslips ps JOIN payroll_periods pp ON pp.period_id = ps.period_id
            WHERE ps.employee_id = ? AND pp.status = 'Released' ORDER BY pp.end_date DESC", [$employeeId]);
    }

    /** @return array<string, mixed>|null */
    public function find(string $payslipId): ?array
    {
        $payslip = Db::one("SELECT ps.*, pp.name AS period_name, pp.run_type, pp.start_date, pp.end_date, pp.pay_date, pp.status AS period_status,
                CONCAT(e.first_name, ' ', e.last_name) AS employee_name, e.employee_code, e.department_id, e.user_id,
                d.name AS department_name, p.title AS position_title
            FROM payslips ps JOIN payroll_periods pp ON pp.period_id = ps.period_id JOIN employees e ON e.employee_id = ps.employee_id
            LEFT JOIN departments d ON d.department_id = e.department_id LEFT JOIN positions p ON p.position_id = e.position_id
            WHERE ps.payslip_id = ?", [$payslipId]);
        if ($payslip === null) {
            return null;
        }

        if ((float) ($payslip['loan_deductions'] ?? 0) > 0) {
            $payslip['loan_lines'] = Db::all('SELECT d.amount, l.loan_id, l.loan_no, l.loan_type, l.reference_no, l.principal
                FROM employee_loan_deductions d JOIN employee_loans l ON l.loan_id = d.loan_id
                WHERE d.payslip_id = ? ORDER BY l.loan_no', [$payslipId]);
        } else {
            $payslip['loan_lines'] = [];
        }

        return $payslip;
    }
}
