<?php

namespace App\Shared\Employee;

use App\Shared\User\UserAccounts;
use App\Support\Audit\AuditTrail;
use App\Support\Db;

/** Employee master records (legacy app/Shared/Employee/EmployeeService.php): the staff list in the viewer's scope. */
final class EmployeeService
{
    public const EDIT_FIELDS = ['employee_code', 'first_name', 'middle_name', 'last_name', 'preferred_name', 'dob', 'gender', 'personal_email', 'phone',
        'hire_date', 'end_date', 'department_id', 'position_id', 'contract_type_id', 'status', 'salary_currency', 'salary_amount'];

    public function __construct(private AuditTrail $audit, private UserAccounts $accounts) {}

    /** @return array<string, mixed>|null */
    public function find(string $employeeId): ?array
    {
        return Db::one('SELECT * FROM employees WHERE employee_id = ?', [$employeeId]);
    }

    public function departmentOf(string $employeeId): ?string
    {
        $id = Db::val('SELECT department_id FROM employees WHERE employee_id = ? LIMIT 1', [$employeeId]);

        return $id !== null ? (string) $id : null;
    }

    /**
     * The staff list. $scope is the viewer's employee.view scope ('all', 'department' or 'own'); a department viewer
     * needs $departmentId (none = nothing). Filters: name (first, last or preferred), department (all scope only), position.
     *
     * @return list<array<string, mixed>>
     */
    public function search(string $scope, ?string $departmentId, string $name, string $filterDepartmentId, string $positionId): array
    {
        $where = [];
        $params = [];
        if ($scope === 'department') {
            if (empty($departmentId)) {
                $where[] = '1=0'; // a manager without a department sees nothing
            } else {
                $where[] = 'e.department_id = ?';
                $params[] = $departmentId;
            }
        }
        if ($name !== '') {
            $where[] = '(e.first_name LIKE ? OR e.last_name LIKE ? OR e.preferred_name LIKE ?)';
            array_push($params, '%'.$name.'%', '%'.$name.'%', '%'.$name.'%');
        }
        if ($scope === 'all' && $filterDepartmentId !== '') {
            $where[] = 'e.department_id = ?';
            $params[] = $filterDepartmentId;
        }
        if ($positionId !== '') {
            $where[] = 'e.position_id = ?';
            $params[] = $positionId;
        }

        return Db::all('SELECT e.employee_id, e.employee_code, e.first_name, e.last_name, d.name AS department, p.title AS position
                          FROM employees e LEFT JOIN departments d ON e.department_id = d.department_id LEFT JOIN positions p ON e.position_id = p.position_id'
            .($where ? ' WHERE '.implode(' AND ', $where) : '').' ORDER BY e.first_name, e.last_name', $params);
    }

    /** @return list<array<string, mixed>> active employment types plus the one the employee already has */
    public function contractTypesFor(?string $current): array
    {
        return Db::all("SELECT contract_type_id, name FROM contract_types WHERE name <> '' AND (is_active = 1 OR contract_type_id = ?) ORDER BY name", [$current ?? '']);
    }

    /** @return list<array<string, mixed>> */
    public function statuses(): array
    {
        return Db::all('SELECT status_id, name FROM employee_statuses ORDER BY status_id');
    }

    /**
     * profile_employee_date_problems(): birth date in the future or under 18 at hire, an end date before the hire date,
     * or an end date that has passed while the status is still Active.
     *
     * @return list<string>
     */
    public static function dateProblems(?string $dob, ?string $hireDate, ?string $endDate, ?string $statusName = null): array
    {
        $problems = [];
        $today = date('Y-m-d');
        if ($dob) {
            if ($dob > $today) {
                $problems[] = 'Date of birth is in the future.';
            } elseif ($hireDate && $dob > date('Y-m-d', strtotime($hireDate.' -18 years'))) {
                $problems[] = 'Date of birth makes the employee younger than 18 on the hire date.';
            }
        }
        if ($hireDate && $endDate && $endDate < $hireDate) {
            $problems[] = 'End date is before the hire date.';
        } elseif ($endDate && $endDate < $today && $statusName === 'Active') {
            $problems[] = 'End date has passed but the status is still Active.';
        }

        return $problems;
    }

    /**
     * Change an employee's record from the edit form (legacy EmployeeService::update() and update-employee.php).
     * $form: EDIT_FIELDS as typed (empty dates already null). Returns [message, 'success' | 'error'].
     *
     * @param  array<string, mixed>  $form
     * @return array{0: string, 1: string}
     */
    public function update(string $employeeId, array $form): array
    {
        $before = $this->find($employeeId) ?: [];
        $departmentId = (string) ($form['department_id'] ?? '');
        $positionId = (string) ($form['position_id'] ?? '');
        $position = Db::one('SELECT position_id, department_id FROM positions WHERE position_id = ?', [$positionId]);
        $positionScope = $position ? trim((string) ($position['department_id'] ?? '')) : '';
        // An unchanged department and position pair is kept, so older records can still be saved.
        $unchanged = (string) ($before['position_id'] ?? '') === $positionId && (string) ($before['department_id'] ?? '') === $departmentId;
        $selectionIsValid = $unchanged || (Db::val('SELECT 1 FROM departments WHERE department_id = ?', [$departmentId])
            && $position && ($positionScope === '' || $positionScope === $departmentId));
        $contractTypeId = trim((string) ($form['contract_type_id'] ?? ''));
        $contractTypeAllowed = $contractTypeId === '' || (string) ($before['contract_type_id'] ?? '') === $contractTypeId
            || (bool) Db::val('SELECT 1 FROM contract_types WHERE contract_type_id = ? AND is_active = 1', [$contractTypeId]);
        if (! $selectionIsValid) {
            return ['Choose a position that belongs to the selected department.', 'error'];
        }
        if (! $contractTypeAllowed) {
            return ['Choose an active employment type.', 'error'];
        }
        if ($problems = self::dateProblems($form['dob'] ?? null, $form['hire_date'] ?? null, $form['end_date'] ?? null)) {
            return [implode(' ', $problems), 'error'];
        }
        $after = $form;
        $after['contract_type_id'] = $contractTypeId !== '' ? $contractTypeId : null;
        $after['status'] = $form['status'] === null || $form['status'] === '' ? null : (int) $form['status'];
        $after['salary_amount'] = $form['salary_amount'] === null || $form['salary_amount'] === '' ? null : (float) $form['salary_amount'];
        Db::exec('UPDATE employees SET '.implode(', ', array_map(static fn (string $f): string => "$f = ?", self::EDIT_FIELDS)).' WHERE employee_id = ?',
            [...array_map(static fn (string $f) => $after[$f] ?? null, self::EDIT_FIELDS), $employeeId]);
        // The account shows the same phone (profile_sync_phone()).
        try {
            Db::exec("UPDATE user_profiles SET phone = ? WHERE user_id = ? AND ? IS NOT NULL AND ? <> ''",
                [$after['phone'], $before['user_id'] ?? '', $after['phone'], (string) $after['phone']]);
        } catch (\Throwable) {
            // no user profiles table yet
        }
        $this->accounts->followEmployeeStatus($employeeId, $after['status']); // Terminated: the account is turned off
        $this->audit->log('employee.employee.update', ['employee_id' => $employeeId], [
            'description' => 'Updated employee record of '.trim($after['first_name'].' '.$after['last_name']).' ('.$after['employee_code'].')',
            'target_user_id' => $before['user_id'] ?? null,
            'before' => array_intersect_key($before, array_flip(self::EDIT_FIELDS)),
            'after' => array_intersect_key($after, array_flip(self::EDIT_FIELDS)),
        ]);

        return ['Employee updated successfully!', 'success'];
    }

    /**
     * @param  list<string>  $employeeIds
     * @return array<int, array<string, mixed>> id, code and full name of each
     */
    public function namesOf(array $employeeIds): array
    {
        if (! $employeeIds) {
            return [];
        }
        $marks = implode(',', array_fill(0, count($employeeIds), '?'));

        return Db::all("SELECT employee_id, employee_code, CONCAT(first_name, ' ', last_name) AS name FROM employees WHERE employee_id IN ($marks)", $employeeIds);
    }

    /**
     * Deletes the employees. A linked record (attendance, payroll, an account) makes the database refuse.
     *
     * @param  list<string>  $employeeIds
     */
    public function deleteMany(array $employeeIds): int
    {
        if (! $employeeIds) {
            return 0;
        }
        $marks = implode(',', array_fill(0, count($employeeIds), '?'));

        return Db::exec("DELETE FROM employees WHERE employee_id IN ($marks)", $employeeIds);
    }
}
