<?php

namespace Atiera\Shared\Employee;

use DateTime;
use mysqli_sql_exception;
use RuntimeException;

/**
 * Add Employee: checks the form (code, names, email, phone, dates, department and position, employment type, status,
 * salary) and adds the employee, with an optional sign-in account (app/Support/shared/user-accounts.php).
 */
final class NewEmployeeService
{
    /**
     * The form's problems ([] = none). $formData holds the cleaned form values; $departments and $positions are the
     * choices the form offered.
     */
    public static function validate(array $formData, array $departments, array $positions): array
    {
        $errors = [];
        $codeErrors = self::validateEmployeeCode($formData['employee_code']);
        $errors = array_merge($errors, $codeErrors);

        // Names
        $firstNameErrors = self::validateName($formData['first_name'], 'first_name', true);
        $errors = array_merge($errors, $firstNameErrors);

        $lastNameErrors = self::validateName($formData['last_name'], 'last_name', true);
        $errors = array_merge($errors, $lastNameErrors);

        if (!empty($formData['middle_name'])) {
            $middleNameErrors = self::validateName($formData['middle_name'], 'middle_name', false);
            $errors = array_merge($errors, $middleNameErrors);
        }

        if (!empty($formData['preferred_name'])) {
            $preferredNameErrors = self::validateName($formData['preferred_name'], 'preferred_name', false);
            $errors = array_merge($errors, $preferredNameErrors);
        }

        // Email
        $emailErrors = self::validateEmail($formData['personal_email']);
        $errors = array_merge($errors, $emailErrors);

        // Phone
        $phoneErrors = self::validatePhone($formData['phone']);
        $errors = array_merge($errors, $phoneErrors);

        // Dates
        $dobErrors = self::validateDate($formData['dob'], 'date of birth', false);
        $errors = array_merge($errors, $dobErrors);

        if (empty($dobErrors) && !empty($formData['dob'])) {
            $ageErrors = self::validateAge($formData['dob']);
            $errors = array_merge($errors, $ageErrors);
        }

        $hireDateErrors = self::validateDate($formData['hire_date'], 'hire date', true);
        $errors = array_merge($errors, $hireDateErrors);

        if (!empty($formData['end_date'])) {
            $endDateErrors = self::validateDate($formData['end_date'], 'end date', false);
            $errors = array_merge($errors, $endDateErrors);

            // Check if end date is after hire date
            if (empty($hireDateErrors) && !empty($formData['hire_date']) && !empty($formData['end_date'])) {
                if ($formData['end_date'] <= $formData['hire_date']) {
                    $errors[] = "End date must be after hire date.";
                }
            }
        }

        // Select fields
        $deptErrors = self::validateSelect($formData['department_id'], 'department', true);
        $errors = array_merge($errors, $deptErrors);

        $positionErrors = self::validateSelect($formData['position_id'], 'position', true);
        $errors = array_merge($errors, $positionErrors);

        if ($formData['contract_type_id'] !== ''
            && !hr_val('SELECT 1 FROM contract_types WHERE contract_type_id = ? AND is_active = 1', [$formData['contract_type_id']])) {
            $errors[] = 'Please select an active employment type.';
        }

        $departmentIds = array_column($departments, 'department_id');
        $positionsById = array_column($positions, null, 'position_id');
        if (!in_array($formData['department_id'], $departmentIds, true)) {
            $errors[] = 'Please select a valid department.';
        } elseif (isset($positionsById[$formData['position_id']])
            && !hr_employee_position_matches_department($positionsById[$formData['position_id']], $formData['department_id'])) {
            $errors[] = 'Please choose a position that belongs to the selected department.';
        } elseif (!isset($positionsById[$formData['position_id']]) && $formData['position_id'] !== '') {
            $errors[] = 'Please select a valid position.';
        }

        $statusErrors = self::validateSelect($formData['status'], 'status', true);
        $errors = array_merge($errors, $statusErrors);

        // Salary
        $salaryErrors = self::validateSalary($formData['salary_amount'], $formData['salary_currency']);
        $errors = array_merge($errors, $salaryErrors);

        return $errors;
    }

    /**
     * Add the employee (a checked $formData) and, when $createAccount, a sign-in account with the Employee role.
     * Returns [message, 'success' | 'error'].
     */
    public function create(array $formData, bool $createAccount): array
    {
        $id = uniqid();

        // Handle empty date values - convert empty string to NULL
        $dob = empty($formData['dob']) ? null : $formData['dob'];
        $hire_date = empty($formData['hire_date']) ? null : $formData['hire_date'];
        $end_date = !empty($formData['end_date']) ? $formData['end_date'] : null;

        try {
            hr_exec("
            INSERT INTO employees
            (employee_id, employee_code, first_name, middle_name, last_name, preferred_name, dob, gender, personal_email, phone, hire_date, end_date, department_id, position_id, contract_type_id, status, salary_currency, salary_amount)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ", [
            $id,
            $formData['employee_code'],
            $formData['first_name'],
            $formData['middle_name'],
            $formData['last_name'],
            $formData['preferred_name'],
            $dob,
            $formData['gender'],
            $formData['personal_email'],
            $formData['phone'],
            $hire_date,
            $end_date,
            $formData['department_id'],
            $formData['position_id'],
            $formData['contract_type_id'],
            $formData['status'],
            $formData['salary_currency'],
            (float) $formData['salary_amount'],
        ]);
            $message = "Employee added successfully!";
            // Optional sign-in account (app/Support/shared/user-accounts.php): the Employee role only; more roles in Create account.
            if ($createAccount && ua_creator_scope() !== null && ($employeeRoleId = hr_val("SELECT role_id FROM roles WHERE name = 'Employee'"))) {
                try {
                    $account = ua_create_account([
                        'employee_id' => $id,
                        'username' => ua_suggest_username($formData['first_name'], $formData['last_name']),
                        'email' => (string) $formData['personal_email'],
                        'role_ids' => [$employeeRoleId],
                        'method' => 'invite',
                    ]);
                    if ($account['method'] === 'otp') {
                        $message .= " Account {$account['username']} was created. One-time password (shown only now): {$account['password']}";
                    } elseif ($account['emailed']) {
                        $message .= " Account {$account['username']} was created and an invite was emailed to {$account['email']}.";
                    } else {
                        $message .= " Account {$account['username']} was created. The invite email could not be sent; give them this link: {$account['invite_url']}";
                    }
                } catch (RuntimeException $accountError) {
                    $message .= ' The sign-in account was not created: ' . $accountError->getMessage();
                }
            }
            app_audit('employee.employee.create', [
                'description' => 'Added employee ' . trim($formData['first_name'] . ' ' . $formData['last_name']) . ' (' . $formData['employee_code'] . ')',
                'details' => ['employee_id' => $id, 'employee_code' => $formData['employee_code'], 'department_id' => $formData['department_id'],
                    'position_id' => $formData['position_id'], 'status' => $formData['status'], 'hire_date' => $hire_date],
            ]);
            return [$message, 'success'];
        } catch (mysqli_sql_exception $e) {
            return ["Error: " . $e->getMessage(), 'error'];
        }
    }

    private static function validateEmployeeCode($code)
    {
        $errors = [];
        if (empty($code)) {
            $errors[] = "Employee code is required.";
        } elseif (!preg_match('/^[A-Za-z0-9\-_]+$/', $code)) {
            $errors[] = "Employee code can only contain letters, numbers, hyphens, and underscores.";
        } else {
            // Check if employee code already exists
            if (hr_one("SELECT employee_id FROM employees WHERE employee_code = ?", [(string) $code])) {
                $errors[] = "Employee code already exists. Please use a unique code.";
            }
        }
        return $errors;
    }

    private static function validateName($name, $fieldName, $required = true)
    {
        $errors = [];
        if ($required && empty($name)) {
            $errors[] = ucfirst(str_replace('_', ' ', $fieldName)) . " is required.";
        } elseif (!empty($name) && !preg_match('/^[A-Za-z\s\-\']+$/', $name)) {
            $errors[] = ucfirst(str_replace('_', ' ', $fieldName)) . " can only contain letters, spaces, hyphens, and apostrophes.";
        } elseif (!empty($name) && strlen($name) > 50) {
            $errors[] = ucfirst(str_replace('_', ' ', $fieldName)) . " must not exceed 50 characters.";
        }
        return $errors;
    }

    private static function validateEmail($email)
    {
        $errors = [];
        if (!empty($email)) {
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $errors[] = "Please enter a valid email address.";
            } elseif (strlen($email) > 100) {
                $errors[] = "Email must not exceed 100 characters.";
            }
        }
        return $errors;
    }

    private static function validatePhone($phone)
    {
        $errors = [];
        if (empty($phone)) {
            $errors[] = "Phone number is required.";
        } elseif (!preg_match('/^[0-9]{11}$/', $phone)) {
            $errors[] = "Phone number must be exactly 11 digits.";
        }
        return $errors;
    }

    private static function validateDate($date, $fieldName, $required = true)
    {
        $errors = [];
        if ($required && empty($date)) {
            $errors[] = ucfirst(str_replace('_', ' ', $fieldName)) . " is required.";
        } elseif (!empty($date)) {
            $d = DateTime::createFromFormat('Y-m-d', $date);
            if (!$d || $d->format('Y-m-d') !== $date) {
                $errors[] = ucfirst(str_replace('_', ' ', $fieldName)) . " must be a valid date in YYYY-MM-DD format.";
            }
        }
        return $errors;
    }

    private static function validateAge($dob)
    {
        $errors = [];
        if (!empty($dob)) {
            $dobDate = new DateTime($dob);
            $today = new DateTime();
            $age = $today->diff($dobDate)->y;

            if ($age < 18) {
                $errors[] = "Employee must be at least 18 years old.";
            } elseif ($age > 100) {
                $errors[] = "Please enter a valid date of birth.";
            }
        }
        return $errors;
    }

    private static function validateSalary($amount, $currency)
    {
        $errors = [];
        if (!empty($amount)) {
            if (!is_numeric($amount) || $amount < 0) {
                $errors[] = "Salary amount must be a positive number.";
            } elseif ($amount > 9999999.99) {
                $errors[] = "Salary amount is too high.";
            }
        }

        if (!empty($currency) && !preg_match('/^[A-Z]{3}$/', $currency)) {
            $errors[] = "Currency must be a 3-letter currency code (e.g., PHP, USD).";
        }
        return $errors;
    }

    private static function validateSelect($value, $fieldName, $required = true)
    {
        $errors = [];
        if ($required && (empty($value) || $value == '')) {
            $errors[] = "Please select " . $fieldName . ".";
        }
        return $errors;
    }
}
