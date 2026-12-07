<?php

namespace Atiera\Hr4\Compensation;

use Atiera\Exceptions\ValidationException;

/**
 * HR4 Salary adjustments: compensation managers propose a new salary; another approver approves it (the
 * salary changes for the next payroll and is written to the job history) or rejects it.
 */
final class AdjustmentService
{
    /** Proposes a new salary and tells the approvers. Throws when the form is incomplete (code 1 = already pending). */
    public function propose(string $employeeId, float $proposed, string $reason, ?string $effectiveDate, string $userId): void
    {
        $employee = hr_employee($employeeId);
        if (!$employee || $proposed <= 0 || $reason === '') {
            throw new ValidationException('Choose an employee, a new salary and a reason.');
        }
        if (hr_val("SELECT 1 FROM compensation_adjustments WHERE employee_id = ? AND status = 'Pending'", [$employee['employee_id']])) {
            throw new ValidationException('This employee already has a pending adjustment.', 1);
        }
        $id = hr_uuid();
        hr_exec(
            'INSERT INTO compensation_adjustments (adjustment_id, employee_id, current_salary, proposed_salary, reason, effective_date, requested_by) VALUES (?, ?, ?, ?, ?, ?, ?)',
            [$id, $employee['employee_id'], (float) $employee['salary_amount'], $proposed, $reason, $effectiveDate ?? date('Y-m-d'), $userId]
        );
        hr_notify_permission('compensation.approve', $employee['department_id'], 'compensation_adjustments', $id, 'Salary adjustment needs approval', $employee['full_name'] . ': ' . hr_money($employee['salary_amount']) . ' → ' . hr_money($proposed));
    }

    /**
     * Approves or rejects a pending adjustment ($action: approve or reject). Throws when it is no longer pending
     * (code 1) or when the approver proposed it.
     */
    public function decide(string $adjustmentId, string $action, array $me): void
    {
        $adj = hr_one("SELECT * FROM compensation_adjustments WHERE adjustment_id = ? AND status = 'Pending'", [$adjustmentId]);
        if (!$adj) {
            throw new ValidationException('This adjustment is no longer pending.', 1);
        }
        if ($adj['requested_by'] === $me['user_id']) {
            throw new ValidationException('You proposed this adjustment, so another approver must decide.');
        }
        hr_tx(function () use ($adj, $action, $me) {
            hr_exec(
                'UPDATE compensation_adjustments SET status = ?, approved_by = ?, decided_at = NOW() WHERE adjustment_id = ?',
                [$action === 'approve' ? 'Approved' : 'Rejected', $me['user_id'], $adj['adjustment_id']]
            );
            if ($action === 'approve') {
                // The new salary feeds the next payroll computation.
                $emp = hr_employee($adj['employee_id']);
                hr_exec('UPDATE employees SET salary_amount = ? WHERE employee_id = ?', [$adj['proposed_salary'], $adj['employee_id']]);
                hr_exec(
                    "INSERT INTO employee_job_history (history_id, employee_id, change_type, from_department_id, to_department_id, from_position_id, to_position_id, from_salary, to_salary, effective_date, remarks, changed_by)
                         VALUES (?, ?, 'Salary', ?, ?, ?, ?, ?, ?, ?, ?, ?)",
                    [hr_uuid(), $adj['employee_id'], $emp['department_id'], $emp['department_id'], $emp['position_id'], $emp['position_id'],
                     $adj['current_salary'], $adj['proposed_salary'], $adj['effective_date'], mb_substr($adj['reason'], 0, 500), $me['user_id']]
                );
            }
        });
        hr_audit('hr4.compensation.' . $action, ['adjustment_id' => $adj['adjustment_id']]);
    }

    /** Every adjustment with the employee's grade range, pending first. */
    public function all(): array
    {
        return hr_all("SELECT a.*, CONCAT(e.first_name, ' ', e.last_name) AS name, p.title AS position_title, p.grade, g.min_salary, g.max_salary, u.username AS requester
                         FROM compensation_adjustments a JOIN employees e ON e.employee_id = a.employee_id LEFT JOIN positions p ON p.position_id = e.position_id
                         LEFT JOIN salary_grades g ON g.code = p.grade LEFT JOIN users u ON u.user_id = a.requested_by
                        ORDER BY a.status = 'Pending' DESC, a.created_at DESC");
    }
}
