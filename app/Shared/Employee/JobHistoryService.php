<?php

namespace App\Shared\Employee;

use App\Exceptions\RuleViolation;
use App\Support\Audit\AuditTrail;
use App\Support\Db;
use App\Support\Format;
use App\Support\Lookups;
use App\Support\Notifications\Notifier;
use Illuminate\Support\Str;

/**
 * An employee's transfers, promotions and demotions (legacy app/Shared/Employee/JobHistoryService.php). Recording one
 * changes the master record (department, position, salary), which moves the employee to the new manager's HR3 view,
 * and keeps the change in employee_job_history.
 */
final class JobHistoryService
{
    public const CHANGE_TYPES = ['Transfer', 'Promotion', 'Demotion'];

    public function __construct(private AuditTrail $audit, private Notifier $notifier) {}

    /**
     * Record a change for $employee (EmployeeRecords::find()) by user $userId. Returns the message to show. "Nothing
     * changed" is thrown with code 1 (a warning); other refusals are errors.
     *
     * @param  array<string, mixed>  $employee
     */
    public function record(array $employee, string $type, ?string $departmentId, ?string $positionId, float $salary, string $effective, ?string $remarks, string $userId): string
    {
        if (! in_array($type, self::CHANGE_TYPES, true)) {
            throw new RuleViolation(__('Choose the type of change.'));
        }
        if (! Lookups::positionMatches($departmentId, $positionId)) {
            throw new RuleViolation(__('Choose a position that belongs to the selected department.'));
        }
        if ($departmentId === $employee['department_id'] && $positionId === $employee['position_id'] && abs($salary - (float) $employee['salary_amount']) < 0.01) {
            throw new RuleViolation(__('Nothing changed.'), 1);
        }
        Db::tx(function () use ($employee, $type, $departmentId, $positionId, $salary, $effective, $userId, $remarks): void {
            // Updating the master record is what moves the employee to the new manager's HR3 view.
            Db::exec('UPDATE employees SET department_id = ?, position_id = ?, salary_amount = ? WHERE employee_id = ?', [$departmentId, $positionId, $salary, $employee['employee_id']]);
            Db::exec('INSERT INTO employee_job_history (history_id, employee_id, change_type, from_department_id, to_department_id, from_position_id, to_position_id, from_salary, to_salary, effective_date, remarks, changed_by)
                      VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', [(string) Str::uuid(), $employee['employee_id'], $type, $employee['department_id'], $departmentId,
                $employee['position_id'], $positionId, $employee['salary_amount'], $salary, $effective, $remarks, $userId]);
        });
        $this->audit->log('hr4.employee.'.strtolower($type), ['employee_id' => $employee['employee_id'], 'to_department_id' => $departmentId, 'to_position_id' => $positionId,
            'to_salary' => $salary], ['target_user_id' => $employee['user_id']]);
        if ($employee['user_id']) {
            $this->notifier->user('employee', (string) $employee['user_id'], null, 'employee_job_history', (string) $employee['employee_id'], "Your $type was recorded",
                'Effective '.Format::date($effective).'.');
        }
        if ($departmentId !== $employee['department_id']) {
            // The new department's head (people who see that department's staff list, not company-wide HR).
            $this->notifier->permission('employee.view', $departmentId, 'employees', (string) $employee['employee_id'], 'New team member',
                $employee['full_name'].' transferred to your department, effective '.Format::date($effective).'.', ['scope' => 'department']);
        }

        return "$type saved. HR3 schedules, leave approvals and timesheets now follow the new department.";
    }

    /** @return list<array<string, mixed>> the employee's job changes, newest first, with names */
    public function history(string $employeeId): array
    {
        return Db::all('SELECT h.*, fd.name AS from_dept, td.name AS to_dept, fp.title AS from_pos, tp.title AS to_pos, u.username
                          FROM employee_job_history h
                          LEFT JOIN departments fd ON fd.department_id = h.from_department_id LEFT JOIN departments td ON td.department_id = h.to_department_id
                          LEFT JOIN positions fp ON fp.position_id = h.from_position_id LEFT JOIN positions tp ON tp.position_id = h.to_position_id
                          LEFT JOIN users u ON u.user_id = h.changed_by
                         WHERE h.employee_id = ? ORDER BY h.effective_date DESC, h.created_at DESC', [$employeeId]);
    }

    /** @return list<array<string, mixed>> */
    public function documents(string $employeeId): array
    {
        return Db::all('SELECT * FROM employee_documents WHERE employee_id = ? ORDER BY uploaded_at DESC', [$employeeId]);
    }
}
