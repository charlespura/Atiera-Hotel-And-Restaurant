<?php

/**
 * My profile rules (/shared/user/profile.php, /hr2/ess/profile-requests.php).
 *
 * Three kinds of details:
 *  - edit yourself, saved at once: address, timezone, locale (user_profiles), plus phone for an
 *    account with no employee record;
 *  - ask, then a manager with ess.request.approve applies it: the fields in profile_request_fields();
 *  - HR or admin only: everything else on the employee record (shared/employee/view-personal-details.php,
 *    employee.edit) and the account itself (shared/user/user-profile.php, user.manage).
 * The employee record's phone is the real one; profile_sync_phone() copies it to the account.
 */

require_once APP_ROOT . '/app/Support/system/hr.php';

/** Details an employee may ask to change: field => [label, input type]. */
function profile_request_fields(): array
{
    return [
        'phone' => ['Mobile number', 'tel'],
        'personal_email' => ['Personal email', 'email'],
        'preferred_name' => ['Preferred name', 'text'],
        'emergency_contact_name' => ['Emergency contact name', 'text'],
        'emergency_contact_relation' => ['Emergency contact relationship', 'text'],
        'emergency_contact_phone' => ['Emergency contact number', 'tel'],
    ];
}

function profile_request_label(string $field): string
{
    return profile_request_fields()[$field][0] ?? ucfirst(str_replace('_', ' ', $field));
}

/** Locales a person may pick; a stored value outside this list is kept as is. */
function profile_locales(): array
{
    return ['en' => 'English', 'fil_PH' => 'Filipino (Philippines)', 'en_PH' => 'English (Philippines)'];
}

/** Error message for a requested value, or null when it is fine. */
function profile_request_error(string $field, string $value): ?string
{
    $fields = profile_request_fields();
    if (!isset($fields[$field])) {
        return 'Choose what to change.';
    }
    if ($value === '') {
        return 'Enter the new value.';
    }
    if ($field === 'personal_email' && !filter_var($value, FILTER_VALIDATE_EMAIL)) {
        return 'Enter a valid email address.';
    }
    if ($fields[$field][1] === 'tel' && !preg_match('/^\d{11}$/', $value)) {
        return 'Enter an 11-digit number, such as 09171234567.'; // same rule as Add employee
    }
    if (mb_strlen($value) > ($field === 'emergency_contact_relation' ? 32 : 128) && $field !== 'personal_email') {
        return 'That value is too long.';
    }
    return null;
}

/**
 * Files a change request for the signed-in employee. Returns [flash type, message].
 * Needs ess.profile.update; checked here so every caller gets the same rule.
 */
function profile_request_submit(array $me, string $field, string $value, string $reason): array
{
    if (!hr_can('ess.profile.update')) {
        return ['danger', 'You do not have permission to request profile changes.'];
    }
    if (empty($me['employee_id'])) {
        return ['danger', 'Your account is not linked to an employee record. Ask HR to link it.'];
    }
    $value = trim($value);
    if ($error = profile_request_error($field, $value)) {
        return ['danger', $error];
    }
    if (hr_val("SELECT 1 FROM ess_change_requests WHERE employee_id = ? AND field_name = ? AND status = 'Pending'", [$me['employee_id'], $field])) {
        return ['warning', 'You already have a pending request for this detail.'];
    }
    $old = hr_val("SELECT `$field` FROM employees WHERE employee_id = ?", [$me['employee_id']]);
    if ((string) $old === $value) {
        return ['info', 'That is already the value on your record.'];
    }
    $id = hr_uuid();
    hr_exec(
        'INSERT INTO ess_change_requests (request_id, employee_id, field_name, old_value, new_value, reason) VALUES (?, ?, ?, ?, ?, ?)',
        [$id, $me['employee_id'], $field, $old, mb_substr($value, 0, 254), trim($reason) !== '' ? mb_substr(trim($reason), 0, 500) : null]
    );
    hr_notify_permission(
        'ess.request.approve',
        $me['department_id'],
        'ess_change_requests',
        $id,
        'Profile change request',
        $me['name'] . ' wants to update their ' . strtolower(profile_request_label($field)) . '.'
    );
    return ['success', 'Request sent for approval.'];
}

/** Applies an approved request to the employee record (inside the caller's transaction). */
function profile_request_apply(array $request): void
{
    $field = $request['field_name'];
    if (!isset(profile_request_fields()[$field])) {
        return;
    }
    hr_exec("UPDATE employees SET `$field` = ? WHERE employee_id = ?", [$request['new_value'], $request['employee_id']]);
    if ($field === 'phone') {
        profile_sync_phone((string) $request['employee_id']);
    }
}

/** Copies the employee record's phone to the linked account, so both screens show one number. */
function profile_sync_phone(string $employeeId): void
{
    hr_exec("UPDATE user_profiles p JOIN employees e ON e.user_id = p.user_id
                SET p.phone = e.phone
              WHERE e.employee_id = ? AND e.phone IS NOT NULL AND e.phone <> ''", [$employeeId]);
}

/** The reverse, after an admin edits the account phone: the linked employee record follows. */
function profile_sync_phone_from_account(string $userId, ?string $phone): void
{
    if ($phone === null || trim($phone) === '') {
        return;
    }
    hr_exec('UPDATE employees SET phone = ? WHERE user_id = ?', [trim($phone), $userId]);
}

/**
 * Date mistakes on an employee record: birth date in the future or under 18 at hire, an end
 * date before the hire date, or an end date that has passed while the status is still Active.
 * Used to block saves (employee pages) and to flag old records (profile page).
 */
function profile_employee_date_problems(?string $dob, ?string $hireDate, ?string $endDate, ?string $statusName = null): array
{
    $problems = [];
    $today = date('Y-m-d');
    $dob = $dob ?: null;
    $hireDate = $hireDate ?: null;
    $endDate = $endDate ?: null;
    if ($dob !== null) {
        if ($dob > $today) {
            $problems[] = 'Date of birth is in the future.';
        } elseif ($hireDate !== null && $dob > date('Y-m-d', strtotime($hireDate . ' -18 years'))) {
            $problems[] = 'Date of birth makes the employee younger than 18 on the hire date.';
        }
    }
    if ($hireDate !== null && $endDate !== null && $endDate < $hireDate) {
        $problems[] = 'End date is before the hire date.';
    } elseif ($endDate !== null && $endDate < $today && $statusName === 'Active') {
        $problems[] = 'End date has passed but the status is still Active.';
    }
    return $problems;
}
