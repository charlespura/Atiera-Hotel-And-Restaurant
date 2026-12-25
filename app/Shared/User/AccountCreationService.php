<?php

namespace App\Shared\User;

use App\Exceptions\RuleViolation;
use App\Models\User;
use App\Support\Db;
use App\Support\Me;

/**
 * Giving employees access to ATIERA (legacy app/Shared/User/AccountCreationService.php and the ua_* form helpers of
 * user-accounts.php): the employees without an account the creator may pick, the roles suggested from their department
 * and position, and the same roles for many employees at once. One account: UserAccounts::createAccount().
 */
final class AccountCreationService
{
    public const BULK_LIMIT = 50;

    public function __construct(private UserAccounts $accounts) {}

    /** ua_department_area(): department code => the system area its people work in. */
    public static function departmentArea(string $code): string
    {
        $code = strtoupper(trim($code));

        return [
            'HR1' => 'HR1', 'HR2' => 'HR2', 'HR3' => 'HR3', 'HR4' => 'HR4', 'HR' => 'HR',
            'FIN' => 'FIN', 'FINA' => 'FIN',
            'CORE' => 'CORE2', 'FNB' => 'CORE2', 'KIT' => 'CORE2',
            'FRO' => 'CORE1', 'HSK' => 'CORE1',
            'LOG' => 'LOG', 'LOGI' => 'LOG1', 'LOGI1' => 'LOG2',
            'ADM' => 'ADM', 'EXE' => 'EXE',
        ][$code] ?? $code;
    }

    /**
     * ua_suggested_roles(): role names for a department and position, best match first; "Employee" always last.
     *
     * @return list<string>
     */
    public static function suggestedRoles(string $departmentCode, string $positionTitle): array
    {
        $area = self::departmentArea($departmentCode);
        $title = strtolower($positionTitle);
        $byArea = [
            'HR1' => ['Recruiter', 'Interviewer'],
            'HR2' => ['Training Officer'],
            'HR3' => ['HR3 Admin'],
            'HR4' => ['Payroll Officer'],
            'HR' => ['Recruiter', 'HR3 Admin', 'Payroll Officer', 'Training Officer'],
            'FIN' => ['Accountant', 'Finance', 'Finance Manager'],
            'CORE2' => ['Restaurant Server', 'Kitchen Staff', 'Restaurant Supervisor', 'Banquet Coordinator'],
            'CORE1' => ['Front Desk Officer', 'Room Attendant', 'Housekeeping Supervisor'],
            'LOG1' => ['Inventory Officer', 'Procurement Officer'],
            'LOG2' => ['Driver', 'Fleet Dispatcher'],
            'LOG' => ['Procurement Officer', 'Inventory Officer', 'Fleet Dispatcher', 'Driver'],
            'ADM' => ['Administrative Officer'],
            'EXE' => ['General Manager'],
        ];
        // Position words => role, checked in order; the first hit goes to the top.
        $byTitle = [
            'general manager' => 'General Manager',
            'payroll' => 'Payroll Officer',
            'assistant' => 'Finance', 'accountant' => 'Accountant', 'budget' => 'Accountant', 'financ' => 'Finance Manager',
            'chef' => 'Kitchen Staff', 'cook' => 'Kitchen Staff', 'kitchen' => 'Kitchen Staff', 'kot' => 'Kitchen Staff', 'steward' => 'Kitchen Staff',
            'server' => 'Restaurant Server', 'hostess' => 'Restaurant Server', 'cashier' => 'Restaurant Server', 'reservation' => 'Restaurant Server',
            'restaurant manager' => 'Restaurant Supervisor', 'restaurant supervisor' => 'Restaurant Supervisor',
            'event' => 'Banquet Coordinator', 'banquet' => 'Banquet Coordinator',
            'front desk' => 'Front Desk Officer', 'room attendant' => 'Room Attendant', 'housekeeping' => 'Housekeeping Supervisor',
            'driver' => 'Driver', 'dispatch' => 'Fleet Dispatcher', 'fleet' => 'Fleet Dispatcher',
            'procurement' => 'Procurement Officer', 'warehouse' => 'Inventory Officer', 'storekeeper' => 'Inventory Officer', 'asset' => 'Inventory Officer',
            'trainer' => 'Training Officer', 'training' => 'Training Officer',
            'recruit' => 'Recruiter', 'administrative' => 'Administrative Officer', 'record' => 'Administrative Officer',
        ];
        $suggested = [];
        foreach ($byTitle as $word => $role) {
            if (str_contains($title, $word) && in_array($role, $byArea[$area] ?? [$role], true)) {
                $suggested[] = $role;
                break;
            }
        }
        if (preg_match('/\b(manager|supervisor|head)\b/', $title)) {
            $suggested[] = 'Manager'; // approves for their department
        }
        foreach ($byArea[$area] ?? [] as $role) {
            $suggested[] = $role;
        }
        $suggested[] = 'Employee';

        return array_values(array_unique($suggested));
    }

    /**
     * ua_employees_without_account(): employees without an account that $creator may create one for.
     *
     * @return list<array<string, mixed>>
     */
    public function employeesWithoutAccount(User $creator): array
    {
        $scope = $this->accounts->creatorScope($creator);
        if ($scope === null) {
            return [];
        }
        $where = 'e.user_id IS NULL AND (e.status IS NULL OR e.status <> 4)'; // legacy COALESCE(e.status, 1) <> 4
        $params = [];
        if ($scope === 'department') {
            $where .= ' AND e.department_id = ?';
            $params[] = (string) (Me::of($creator)['department_id'] ?? '');
        }

        return Db::all("SELECT e.employee_id, e.employee_code, e.first_name, e.last_name, e.personal_email, e.department_id,
                               COALESCE(d.code, '') AS department_code, COALESCE(d.name, '') AS department_name, COALESCE(p.title, '') AS position_title
                          FROM employees e
                          LEFT JOIN departments d ON d.department_id = e.department_id
                          LEFT JOIN positions p ON p.position_id = e.position_id
                         WHERE $where
                         ORDER BY d.code, e.last_name, e.first_name", $params);
    }

    /**
     * The form's employees (name, code, department, position, email, suggested username and role ids) and the
     * departments shown (code => "CODE · Name", sorted).
     *
     * @param  array<string, array<string, mixed>>  $roles  UserAccounts::roles()
     * @return array{0: list<array<string, mixed>>, 1: array<string, string>}
     */
    public function employeeChoices(User $creator, array $roles): array
    {
        $roleIdByName = array_column($roles, 'role_id', 'name');
        $people = [];
        $departments = [];
        foreach ($this->employeesWithoutAccount($creator) as $employee) {
            $suggested = [];
            foreach (self::suggestedRoles((string) $employee['department_code'], (string) $employee['position_title']) as $roleName) {
                if (isset($roleIdByName[$roleName]) && ! $roles[$roleIdByName[$roleName]]['blocked']) {
                    $suggested[] = (string) $roleIdByName[$roleName];
                }
            }
            $people[] = [
                'id' => (string) $employee['employee_id'],
                'name' => trim($employee['first_name'].' '.$employee['last_name']),
                'code' => (string) $employee['employee_code'],
                'dept' => trim((string) $employee['department_code']),
                'deptName' => trim((string) $employee['department_name']),
                'position' => (string) $employee['position_title'],
                'email' => (string) $employee['personal_email'],
                'username' => $this->accounts->suggestUsername((string) $employee['first_name'], (string) $employee['last_name']),
                'suggested' => $suggested,
            ];
            if (trim((string) $employee['department_code']) !== '') {
                $departments[trim((string) $employee['department_code'])] = trim((string) $employee['department_code']).' · '.trim((string) $employee['department_name']);
            }
        }
        ksort($departments);

        return [$people, $departments];
    }

    /**
     * An account for each employee (at most 50) with a suggested username and their personal email. Returns
     * [results, failures ("Name: problem")]; employees that no longer exist are skipped.
     *
     * @param  list<string>  $employeeIds
     * @param  list<string>  $roleIds
     * @return array{list<array<string, mixed>>, list<string>}
     */
    public function createMany(User $creator, array $employeeIds, array $roleIds, string $method): array
    {
        if (! $employeeIds) {
            throw new RuleViolation(__('Tick at least one employee.'));
        }
        if (count($employeeIds) > self::BULK_LIMIT) {
            throw new RuleViolation(__('Create at most :value1 accounts at a time.', ['value1' => self::BULK_LIMIT]));
        }
        $results = [];
        $failures = [];
        foreach ($employeeIds as $employeeId) {
            $employee = Db::one('SELECT first_name, last_name, personal_email FROM employees WHERE employee_id = ?', [$employeeId]);
            if (! $employee) {
                continue;
            }
            try {
                $results[] = $this->accounts->createAccount($creator, [
                    'employee_id' => $employeeId,
                    'username' => $this->accounts->suggestUsername((string) $employee['first_name'], (string) $employee['last_name']),
                    'email' => (string) $employee['personal_email'],
                    'role_ids' => $roleIds,
                    'method' => $method,
                ]);
            } catch (RuleViolation $error) {
                $failures[] = trim($employee['first_name'].' '.$employee['last_name']).': '.$error->getMessage();
            }
        }

        return [$results, $failures];
    }
}
