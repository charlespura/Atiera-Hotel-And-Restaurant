<?php

namespace Atiera\Shared\Employee;

use mysqli_sql_exception;

/**
 * Employee master records: the staff list in the viewer's scope, one record with its choices, adding an employee
 * (with an optional sign-in account) and changing one.
 */
final class EmployeeService
{
    public function find(string $employeeId): ?array
    {
        return hr_one('SELECT * FROM employees WHERE employee_id = ?', [$employeeId]);
    }

    /** The department of an employee. */
    public function departmentOf(string $employeeId): mixed
    {
        return hr_val('SELECT department_id FROM employees WHERE employee_id = ? LIMIT 1', [$employeeId]);
    }

    /**
     * The staff list. $scope is the viewer's employee.view scope ('all', 'department' or 'own'); a department viewer
     * needs $departmentId (none = nothing). Filters: name (first, last or preferred name), department (all scope
     * only), position.
     */
    public function search(string $scope, ?string $departmentId, string $name, string $filterDepartmentId, string $positionId): array
    {
        $where = [];
        $params = [];
        if ($scope === 'department') {
            if (empty($departmentId)) {
                // A manager without a department sees nothing.
                $where[] = '1=0';
            } else {
                $where[] = 'e.department_id = ?';
                $params[] = (string) $departmentId;
            }
        }
        if ($name !== '') {
            $where[] = '(e.first_name LIKE ? OR e.last_name LIKE ? OR e.preferred_name LIKE ?)';
            $search = '%' . $name . '%';
            $params[] = $search;
            $params[] = $search;
            $params[] = $search;
        }
        if ($scope === 'all' && $filterDepartmentId !== '') {
            $where[] = 'e.department_id = ?';
            $params[] = $filterDepartmentId;
        }
        if ($positionId !== '') {
            $where[] = 'e.position_id = ?';
            $params[] = $positionId;
        }
        $sql = "
            SELECT
                e.employee_id,
                e.employee_code,
                e.first_name,
                e.last_name,
                d.name AS department,
                p.title AS position
            FROM employees e
            LEFT JOIN departments d ON e.department_id = d.department_id
            LEFT JOIN positions p ON e.position_id = p.position_id
        ";
        if ($where) {
            $sql .= ' WHERE ' . implode(' AND ', $where);
        }
        $sql .= ' ORDER BY e.first_name, e.last_name';
        return hr_all($sql, $params);
    }

    /** Active employment types (contract_type_id, name). */
    public function activeContractTypes(): array
    {
        return hr_all("SELECT contract_type_id, name FROM contract_types WHERE is_active = 1 AND name <> '' ORDER BY name");
    }

    /** Active employment types plus the one the employee already has. */
    public function contractTypesFor(?string $currentContractTypeId): array
    {
        return hr_all("SELECT contract_type_id, name FROM contract_types WHERE name <> '' AND (is_active = 1 OR contract_type_id = ?) ORDER BY name", [$currentContractTypeId ?? '']);
    }

    /** Employee statuses (status_id, name). */
    public function statuses(): array
    {
        return hr_all('SELECT status_id, name FROM employee_statuses ORDER BY status_id');
    }

    /**
     * Change an employee's record from the edit form. $form holds the form's values as the page read them
     * (employee_id, employee_code, first_name, middle_name, last_name, preferred_name, dob, gender, personal_email,
     * phone, hire_date, end_date, department_id, position_id, contract_type_id, status, salary_currency,
     * salary_amount; empty dates already null). $departments and $positions are the choices the form offered.
     * Returns [message, 'success' | 'error'].
     */
    public function update(array $form, array $departments, array $positions): array
    {
        extract($form);
        // Audit trail: the record as it was before this change.
        $auditBefore = $this->find((string) $employee_id) ?: [];

        $sql = 'UPDATE employees SET
                    employee_code = ?,
                    first_name = ?,
                    middle_name = ?,
                    last_name = ?,
                    preferred_name = ?,
                    dob = ?,
                    gender = ?,
                    personal_email = ?,
                    phone = ?,
                    hire_date = ?,
                    end_date = ?,
                    department_id = ?,
                    position_id = ?,
                    contract_type_id = ?,
                    status = ?,
                    salary_currency = ?,
                    salary_amount = ?
                WHERE employee_id = ?';

        $departmentIds = array_column($departments, 'department_id');
        $positionsById = array_column($positions, null, 'position_id');
        $selectionIsValid = in_array((string) $department_id, $departmentIds, true)
            && isset($positionsById[$position_id])
            && hr_employee_position_matches_department($positionsById[$position_id], (string) $department_id);
        $contractTypeId = trim((string) ($contract_type_id ?? ''));
        $contractTypeAllowed = $contractTypeId === ''
            || (string) ($auditBefore['contract_type_id'] ?? '') === $contractTypeId
            || (bool) hr_val('SELECT 1 FROM contract_types WHERE contract_type_id = ? AND is_active = 1', [$contractTypeId]);

        if (!$selectionIsValid) {
            return ['Choose a position that belongs to the selected department.', 'error'];
        }
        if (!$contractTypeAllowed) {
            return ['Choose an active employment type.', 'error'];
        }
        if ($dateProblems = profile_employee_date_problems($dob, $hire_date, $end_date)) {
            return [implode(' ', $dateProblems), 'error'];
        }
        try {
            hr_exec($sql, [
                $employee_code,
                $first_name,
                $middle_name,
                $last_name,
                $preferred_name,
                $dob,
                $gender,
                $personal_email,
                $phone,
                $hire_date,
                $end_date,
                $department_id,
                $position_id,
                $contractTypeId !== '' ? $contractTypeId : null,
                $status === null ? null : (int) $status,
                $salary_currency,
                $salary_amount === null ? null : (float) $salary_amount,
                $employee_id,
            ]);
            profile_sync_phone((string) $employee_id); // the account shows the same phone
            require_once APP_ROOT . '/app/Support/shared/user-accounts.php';
            ua_follow_employee_status((string) $employee_id, $status); // Terminated: the account is turned off
            $auditAfter = compact(
                'employee_code',
                'first_name',
                'middle_name',
                'last_name',
                'preferred_name',
                'dob',
                'gender',
                'personal_email',
                'phone',
                'hire_date',
                'end_date',
                'department_id',
                'position_id',
                'contract_type_id',
                'status',
                'salary_currency',
                'salary_amount'
            );
            app_audit('employee.employee.update', [
                'description' => 'Updated employee record of ' . trim($first_name . ' ' . $last_name) . ' (' . $employee_code . ')',
                'details' => ['employee_id' => $employee_id],
                'target_user_id' => $auditBefore['user_id'] ?? null,
                'before' => array_intersect_key($auditBefore, $auditAfter),
                'after' => $auditAfter,
            ]);
            return ['Employee updated successfully!', 'success'];
        } catch (mysqli_sql_exception $e) {
            return ['Error: ' . $e->getMessage(), 'error'];
        }
    }
}
