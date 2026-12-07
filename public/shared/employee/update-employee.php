<?php

// Sign-in check, active-account check, RBAC page gate and audit trail, before any change is saved.
require_once __DIR__ . '/../../../bootstrap/app.php';
require_once __DIR__ . '/../../../app/Support/system/db.php';
require_once __DIR__ . '/../../../app/Support/system/hr.php';
require_once __DIR__ . '/../../../app/Support/shared/profile.php';

// Handle form submission (POST)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $employee_id      = $_POST['employee_id'];
    $employee_code    = $_POST['employee_code'];
    $first_name       = $_POST['first_name'];
    $middle_name      = $_POST['middle_name'] ?? null;
    $last_name        = $_POST['last_name'];
    $preferred_name   = $_POST['preferred_name'] ?? null;
    $dob              = $_POST['dob'] ?? null;
    $gender           = $_POST['gender'] ?? null;
    $personal_email   = $_POST['personal_email'] ?? null;
    $phone            = $_POST['phone'] ?? null;
    $hire_date        = $_POST['hire_date'];
    $end_date         = $_POST['end_date'] ?? null;
    $department_id    = $_POST['department_id'];
    $position_id      = $_POST['position_id'];
    $contract_type_id = trim((string) ($_POST['contract_type_id'] ?? ''));
    $contract_type_id = $contract_type_id !== '' ? $contract_type_id : null;
    $status           = $_POST['status'];
    $salary_currency  = $_POST['salary_currency'] ?? null;
    $salary_amount    = $_POST['salary_amount'] ?? null;

    // Empty date fields are stored as NULL (an empty string is not a valid date).
    $dob = empty($dob) ? null : $dob;
    $end_date = empty($end_date) ? null : $end_date;
    $hire_date = empty($hire_date) ? null : $hire_date;

    if ($dateProblems = profile_employee_date_problems($dob, $hire_date, $end_date)) {
        http_response_code(400);
        exit(implode(' ', $dateProblems));
    }

    // Audit trail: the record as it was before this change.
    $auditBefore = hr_one("SELECT * FROM employees WHERE employee_id = ?", [(string) $employee_id]) ?: [];
    $contractTypeAllowed = $contract_type_id === null
        || (string) ($auditBefore['contract_type_id'] ?? '') === $contract_type_id
        || (bool) hr_val('SELECT 1 FROM contract_types WHERE contract_type_id = ? AND is_active = 1', [$contract_type_id]);
    if (!$contractTypeAllowed) {
        http_response_code(400);
        exit('Choose an active employment type.');
    }

    // Same rule as Add employee: the position must belong to the chosen department. An unchanged
    // department and position pair is kept, so older records can still be saved.
    $positionUnchanged = (string) ($auditBefore['position_id'] ?? '') === (string) $position_id
        && (string) ($auditBefore['department_id'] ?? '') === (string) $department_id;
    if (!$positionUnchanged && (string) $position_id !== '') {
        $position = hr_one('SELECT position_id, department_id FROM positions WHERE position_id = ?', [(string) $position_id]);
        if (!$position || !hr_val('SELECT 1 FROM departments WHERE department_id = ?', [(string) $department_id])) {
            http_response_code(400);
            exit('Choose a valid department and position.');
        }
        if (!hr_employee_position_matches_department($position, (string) $department_id)) {
            http_response_code(400);
            exit('Choose a position that belongs to the selected department.');
        }
    }

    $sql = "UPDATE employees SET 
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
            WHERE employee_id = ?";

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
            $contract_type_id,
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
        header("Location: view-personal-details.php?id=" . rawurlencode($employee_id));
        exit;
    } catch (mysqli_sql_exception $e) {
        echo "Error updating employee: " . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8');
    }
}

// GET: the View personal details page (routed, app/Http/routes.php) checks the ID, loads the employee and shows the edit form.
require APP_ROOT . '/app/Http/Controllers/Shared/Employee/ViewPersonalDetailsController.php';
