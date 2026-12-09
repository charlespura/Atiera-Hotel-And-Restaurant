<?php

namespace Atiera\Hr4\Benefits;

use Atiera\Exceptions\ValidationException;

/**
 * HR4 Benefit enrolments: an employee asks to join a plan or cancels; HR approves, rejects, cancels or enrols
 * someone directly. The employee share of an active plan is deducted in payroll.
 */
final class EnrollmentService
{
    public const DECISIONS = ['approve' => 'Active', 'reject' => 'Rejected', 'cancel' => 'Cancelled'];

    /**
     * The employee asks to join an active plan (again, after a rejection or cancellation); HR is told.
     * Returns null when the plan is not active, else whether a row was added or changed.
     */
    public function request(array $me, string $planId, int $dependents): ?bool
    {
        if (!hr_val('SELECT 1 FROM benefit_plans WHERE plan_id = ? AND is_active = 1', [$planId])) {
            return null;
        }
        $affected = hr_exec(
            "INSERT INTO benefit_enrollments (enrollment_id, plan_id, employee_id, dependents) VALUES (?, ?, ?, ?)
                             ON DUPLICATE KEY UPDATE status = IF(status IN ('Rejected','Cancelled'), 'Pending', status), dependents = VALUES(dependents), requested_at = NOW()",
            [hr_uuid(), $planId, $me['employee_id'], max(0, min(10, $dependents))]
        );
        hr_notify_permission('benefits.manage', $me['department_id'], 'benefit_enrollments', $planId, 'Benefit enrollment request', $me['name'] . ' requested a benefit plan.');
        return (bool) $affected;
    }

    /** The employee cancels a pending or active enrolment. */
    public function cancelOwn(?string $employeeId, string $planId): void
    {
        hr_exec("UPDATE benefit_enrollments SET status = 'Cancelled' WHERE plan_id = ? AND employee_id = ? AND status IN ('Pending','Active')", [$planId, $employeeId]);
    }

    /** Plans the employee can join, or is in, with their own status. */
    public function plansFor(string $employeeId): array
    {
        return hr_all("SELECT p.*, b.status AS my_status, b.dependents FROM benefit_plans p
                        LEFT JOIN benefit_enrollments b ON b.plan_id = p.plan_id AND b.employee_id = ?
                       WHERE p.is_active = 1 OR b.status = 'Active' ORDER BY p.type, p.name", [$employeeId]);
    }

    /**
     * HR approves, rejects or cancels an enrolment ($action: approve, reject or cancel); the employee is told.
     * Returns the new status, or null when there is no such enrolment.
     */
    public function decide(string $enrollmentId, string $action, string $userId): ?string
    {
        $row = hr_one('SELECT b.*, e.user_id, p.name FROM benefit_enrollments b JOIN employees e ON e.employee_id = b.employee_id JOIN benefit_plans p ON p.plan_id = b.plan_id WHERE b.enrollment_id = ?', [$enrollmentId]);
        if (!$row) {
            return null;
        }
        $status = self::DECISIONS[$action];
        hr_exec('UPDATE benefit_enrollments SET status = ?, decided_by = ?, decided_at = NOW() WHERE enrollment_id = ?', [$status, $userId, $row['enrollment_id']]);
        if ($row['user_id']) {
            hr_notify('employee', $row['user_id'], null, 'benefit_enrollments', $row['enrollment_id'], 'Benefit enrollment ' . strtolower($status), $row['name'] . ' is now ' . strtolower($status) . '.');
        }
        return $status;
    }

    /** HR enrols an employee directly, as active. */
    public function enroll(string $employeeId, string $planId, int $dependents, string $userId): void
    {
        if ($employeeId === '' || $planId === '') {
            throw new ValidationException('Choose an employee and a plan.');
        }
        hr_exec(
            "INSERT INTO benefit_enrollments (enrollment_id, plan_id, employee_id, dependents, status, decided_by, decided_at) VALUES (?, ?, ?, ?, 'Active', ?, NOW())
                 ON DUPLICATE KEY UPDATE status = 'Active', dependents = VALUES(dependents), decided_by = VALUES(decided_by), decided_at = NOW()",
            [hr_uuid(), $planId, $employeeId, max(0, $dependents), $userId]
        );
    }

    /** Every enrolment, pending first. */
    public function all(): array
    {
        return hr_all("SELECT b.*, p.name AS plan_name, p.employee_share, CONCAT(e.first_name, ' ', e.last_name) AS employee FROM benefit_enrollments b
                        JOIN benefit_plans p ON p.plan_id = b.plan_id JOIN employees e ON e.employee_id = b.employee_id
                       ORDER BY b.status = 'Pending' DESC, b.requested_at DESC");
    }
}
