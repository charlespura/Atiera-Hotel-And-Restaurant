<?php

namespace Atiera\Shared\User;

use RuntimeException;

/**
 * Giving employees access to ATIERA: one account, or the same roles for many employees at once, and the
 * employee and role choices for the form. Who may create which account, invites and one-time passwords:
 * app/Support/shared/user-accounts.php.
 */
final class AccountCreationService
{
    public function __construct()
    {
        require_once APP_ROOT . '/app/Support/shared/user-accounts.php';
    }

    /** Creates one account ($form: employee_id, username, email, role_ids, method); returns its result. */
    public function create(array $form): array
    {
        return ua_create_account($form);
    }

    /**
     * Creates an account for each employee (at most 50) with a suggested username and their personal email.
     * Returns [results, failures ("Name: problem")]; employees that no longer exist are skipped.
     */
    public function createMany(array $employeeIds, array $roleIds, string $method): array
    {
        if (!$employeeIds) {
            throw new RuntimeException('Tick at least one employee.');
        }
        if (count($employeeIds) > 50) {
            throw new RuntimeException('Create at most 50 accounts at a time.');
        }
        $results = [];
        $failures = [];
        foreach ($employeeIds as $employeeId) {
            $employee = hr_one('SELECT first_name, last_name, personal_email FROM employees WHERE employee_id = ?', [$employeeId]);
            if (!$employee) {
                continue;
            }
            try {
                $results[] = ua_create_account([
                    'employee_id' => $employeeId,
                    'username' => ua_suggest_username($employee['first_name'], $employee['last_name']),
                    'email' => (string) $employee['personal_email'],
                    'role_ids' => $roleIds,
                    'method' => $method,
                ]);
            } catch (RuntimeException $error) {
                $failures[] = trim($employee['first_name'] . ' ' . $employee['last_name']) . ': ' . $error->getMessage();
            }
        }

        return [$results, $failures];
    }

    /** Roles the form offers, keyed by role id. */
    public function roles(): array
    {
        return ua_roles();
    }

    /**
     * Employees without an account, for the form: [employees, data by employee id (name, code, department,
     * position, email, suggested username and roles), departments shown (code => label, sorted)].
     */
    public function employeeChoices(array $roles): array
    {
        $roleIdByName = array_column($roles, 'role_id', 'name');
        $employees = ua_employees_without_account();
        $employeeData = [];
        $departmentsShown = [];
        foreach ($employees as $employee) {
            $suggestedIds = [];
            foreach (ua_suggested_roles($employee['department_code'], $employee['position_title']) as $roleName) {
                if (isset($roleIdByName[$roleName]) && !$roles[$roleIdByName[$roleName]]['blocked']) {
                    $suggestedIds[] = $roleIdByName[$roleName];
                }
            }
            $employeeData[$employee['employee_id']] = [
                'id' => $employee['employee_id'],
                'name' => trim($employee['first_name'] . ' ' . $employee['last_name']),
                'code' => (string) $employee['employee_code'],
                'dept' => trim((string) $employee['department_code']),
                'deptName' => trim((string) $employee['department_name']),
                'position' => (string) $employee['position_title'],
                'email' => (string) $employee['personal_email'],
                'username' => ua_suggest_username($employee['first_name'], $employee['last_name']),
                'suggested' => $suggestedIds,
            ];
            if ($employee['department_code'] !== '') {
                $departmentsShown[trim($employee['department_code'])] = trim($employee['department_code']) . ' · ' . trim($employee['department_name']);
            }
        }
        ksort($departmentsShown);

        return [$employees, $employeeData, $departmentsShown];
    }
}
