<?php

namespace App\Shared\Employee;

use App\Exceptions\RuleViolation;
use App\Models\User;
use App\Shared\User\UserAccounts;
use App\Support\Audit\AuditTrail;
use App\Support\Db;
use DateTime;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Log;

/**
 * Add Employee (legacy app/Shared/Employee/NewEmployeeService.php): checks the form and adds the employee, with an
 * optional sign-in account (UserAccounts, the Employee role, an emailed invite).
 */
final class NewEmployeeService
{
    public const FIELDS = ['employee_code', 'first_name', 'middle_name', 'last_name', 'preferred_name', 'dob', 'gender', 'personal_email', 'phone',
        'hire_date', 'end_date', 'department_id', 'position_id', 'contract_type_id', 'status', 'salary_currency', 'salary_amount'];

    public function __construct(private AuditTrail $audit, private UserAccounts $accounts) {}

    /**
     * @param  array<string, string>  $f  the cleaned form
     * @return list<string> the form's problems
     */
    public static function validate(array $f): array
    {
        $errors = [];
        if ($f['employee_code'] === '') {
            $errors[] = 'Employee code is required.';
        } elseif (! preg_match('/^[A-Za-z0-9\-_]+$/', $f['employee_code'])) {
            $errors[] = 'Employee code can only contain letters, numbers, hyphens, and underscores.';
        } elseif (Db::val('SELECT employee_id FROM employees WHERE employee_code = ?', [$f['employee_code']])) {
            $errors[] = 'Employee code already exists. Please use a unique code.';
        }
        foreach ([['first_name', true], ['last_name', true], ['middle_name', false], ['preferred_name', false]] as [$field, $required]) {
            $label = ucfirst(str_replace('_', ' ', $field));
            $value = $f[$field];
            if ($required && $value === '') {
                $errors[] = "$label is required.";
            } elseif ($value !== '' && ! preg_match("/^[A-Za-z\\s\\-']+$/", $value)) {
                $errors[] = "$label can only contain letters, spaces, hyphens, and apostrophes.";
            } elseif ($value !== '' && strlen($value) > 50) {
                $errors[] = "$label must not exceed 50 characters.";
            }
        }
        if ($f['personal_email'] !== '') {
            if (! filter_var($f['personal_email'], FILTER_VALIDATE_EMAIL)) {
                $errors[] = 'Please enter a valid email address.';
            } elseif (strlen($f['personal_email']) > 100) {
                $errors[] = 'Email must not exceed 100 characters.';
            }
        }
        if ($f['phone'] === '') {
            $errors[] = 'Phone number is required.';
        } elseif (! preg_match('/^[0-9]{11}$/', $f['phone'])) {
            $errors[] = 'Phone number must be exactly 11 digits.';
        }
        $date = static fn (string $value): bool => ($d = DateTime::createFromFormat('Y-m-d', $value)) && $d->format('Y-m-d') === $value;
        $dobOk = true;
        if ($f['dob'] !== '' && ! $date($f['dob'])) {
            $errors[] = 'Date of birth must be a valid date in YYYY-MM-DD format.';
            $dobOk = false;
        }
        if ($dobOk && $f['dob'] !== '') {
            $age = (new DateTime)->diff(new DateTime($f['dob']))->y;
            if ($age < 18) {
                $errors[] = 'Employee must be at least 18 years old.';
            } elseif ($age > 100) {
                $errors[] = 'Please enter a valid date of birth.';
            }
        }
        $hireOk = true;
        if ($f['hire_date'] === '') {
            $errors[] = 'Hire date is required.';
            $hireOk = false;
        } elseif (! $date($f['hire_date'])) {
            $errors[] = 'Hire date must be a valid date in YYYY-MM-DD format.';
            $hireOk = false;
        }
        if ($f['end_date'] !== '') {
            if (! $date($f['end_date'])) {
                $errors[] = 'End date must be a valid date in YYYY-MM-DD format.';
            }
            if ($hireOk && $f['end_date'] <= $f['hire_date']) {
                $errors[] = 'End date must be after hire date.';
            }
        }
        foreach (['department_id' => 'department', 'position_id' => 'position'] as $field => $label) {
            if ($f[$field] === '') {
                $errors[] = "Please select $label.";
            }
        }
        if ($f['contract_type_id'] !== '' && ! Db::val('SELECT 1 FROM contract_types WHERE contract_type_id = ? AND is_active = 1', [$f['contract_type_id']])) {
            $errors[] = 'Please select an active employment type.';
        }
        $position = $f['position_id'] !== '' ? Db::one('SELECT position_id, department_id FROM positions WHERE position_id = ?', [$f['position_id']]) : null;
        if (! Db::val('SELECT 1 FROM departments WHERE department_id = ?', [$f['department_id']])) {
            $errors[] = 'Please select a valid department.';
        } elseif ($position && trim((string) $position['department_id']) !== '' && $position['department_id'] !== $f['department_id']) {
            $errors[] = 'Please choose a position that belongs to the selected department.';
        } elseif (! $position && $f['position_id'] !== '') {
            $errors[] = 'Please select a valid position.';
        }
        if ($f['status'] === '') {
            $errors[] = 'Please select status.';
        }
        if ($f['salary_amount'] !== '') {
            if (! is_numeric($f['salary_amount']) || $f['salary_amount'] < 0) {
                $errors[] = 'Salary amount must be a positive number.';
            } elseif ($f['salary_amount'] > 9999999.99) {
                $errors[] = 'Salary amount is too high.';
            }
        }
        if ($f['salary_currency'] !== '' && ! preg_match('/^[A-Z]{3}$/', $f['salary_currency'])) {
            $errors[] = 'Currency must be a 3-letter currency code (e.g., PHP, USD).';
        }

        return $errors;
    }

    /**
     * Add the employee (a checked form) and, when $createAccount, a sign-in account with the Employee role.
     *
     * @param  array<string, string>  $f
     * @return array{0: string, 1: string} [message, 'success' | 'error']
     */
    public function create(User $creator, array $f, bool $createAccount): array
    {
        $id = uniqid();
        try {
            Db::exec('INSERT INTO employees (employee_id, '.implode(', ', self::FIELDS).') VALUES (?'.str_repeat(', ?', count(self::FIELDS)).')', [
                $id, $f['employee_code'], $f['first_name'], $f['middle_name'], $f['last_name'], $f['preferred_name'], $f['dob'] ?: null, $f['gender'],
                $f['personal_email'], $f['phone'], $f['hire_date'] ?: null, $f['end_date'] ?: null, $f['department_id'], $f['position_id'],
                $f['contract_type_id'], $f['status'], $f['salary_currency'], (float) $f['salary_amount'],
            ]);
        } catch (QueryException $error) {
            Log::error('Adding an employee failed: '.$error->getMessage());

            return ['The employee could not be saved. Check the code is unique and try again.', 'error'];
        }
        $message = 'Employee added successfully!';
        $employeeRole = Db::val("SELECT role_id FROM roles WHERE name = 'Employee'");
        if ($createAccount && $this->accounts->creatorScope($creator) !== null && $employeeRole) {
            try {
                $account = $this->accounts->createAccount($creator, ['employee_id' => $id, 'username' => $this->accounts->suggestUsername($f['first_name'], $f['last_name']),
                    'email' => $f['personal_email'], 'role_ids' => [(string) $employeeRole], 'method' => 'invite']);
                $message .= match (true) {
                    $account['method'] === 'otp' => " Account {$account['username']} was created. One-time password (shown only now): {$account['password']}",
                    $account['emailed'] => " Account {$account['username']} was created and an invite was emailed to {$account['email']}.",
                    default => " Account {$account['username']} was created. The invite email could not be sent; give them this link: {$account['invite_url']}",
                };
            } catch (RuleViolation $accountError) {
                $message .= ' The sign-in account was not created: '.$accountError->getMessage();
            }
        }
        $this->audit->log('employee.employee.create', ['employee_id' => $id, 'employee_code' => $f['employee_code'], 'department_id' => $f['department_id'],
            'position_id' => $f['position_id'], 'status' => $f['status'], 'hire_date' => $f['hire_date'] ?: null],
            ['description' => 'Added employee '.trim($f['first_name'].' '.$f['last_name']).' ('.$f['employee_code'].')']);

        return [$message, 'success'];
    }
}
