<?php

/**
 * My profile: the signed-in person's own account and employee record. Three kinds of details
 * (app/Support/shared/profile.php): edit yourself, ask and a manager approves, or HR/admin only.
 * (/shared/user/profile.php through public/router.php, which signs the user in first.)
 * The queries and the self-edit rules are in app/Shared/User/ProfileService.php; the page is resources/views/shared/user/profile.php.
 */

use Atiera\Shared\User\ProfileService;

require_once APP_ROOT . '/app/Support/system/hr.php'; // page shell (hr_head, hr_shell_open)
require_once APP_ROOT . '/app/Support/shared/profile.php'; // who may change which detail

error_reporting(E_ALL);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once APP_ROOT . '/config/heartbeat.php';
updateModuleHeartbeat('User Management');

$me = hr_me();
$userId = (string) ($me['user_id'] ?? '');
$employeeId = (string) ($me['employee_id'] ?? '');

$profileService = new ProfileService($userId);
$account = $profileService->account();
$employee = $employeeId !== '' ? hr_employee($employeeId) : null;
$timezones = DateTimeZone::listIdentifiers();
$locales = profile_locales();

$selfForm = null;   // values from a failed self-edit save, shown again in the open modal
$selfError = '';
$requestForm = null;
$requestError = '';

if (hr_is_post() && $account) {
    hr_csrf_check();
    $action = hr_in('action');

    if ($action === 'save_mine') {
        // Edit yourself: address, timezone, locale; phone only when no employee record holds it.
        $selfForm = [
            'address' => trim(hr_in('address')),
            'timezone' => trim(hr_in('timezone')),
            'locale' => trim(hr_in('locale')),
            'phone' => trim(hr_in('phone')),
        ];
        $selfError = $profileService->saveOwnDetails($account, (bool) $employee, $selfForm, $timezones, $locales);
        if ($selfError === '') {
            hr_flash('success', 'Your details were saved.');
            hr_redirect(hr_self());
        }
    }
    if ($action === 'request') {
        // Ask, then a manager approves (same rules as Self-Service > Profile requests).
        [$type, $message] = profile_request_submit($me, hr_in('field_name'), hr_in('new_value'), hr_in('reason'));
        if ($type === 'danger') {
            $requestError = $message;
            $requestForm = ['field_name' => hr_in('field_name'), 'new_value' => hr_in('new_value'), 'reason' => hr_in('reason')];
        } else {
            hr_flash($type, $message);
            hr_redirect(hr_self());
        }
    }
}

if (!$account) {
    hr_flash('danger', 'Your account could not be loaded. Sign in again.');
}
$account = $account ?: ['username' => 'Guest', 'email' => '', 'reference_image' => '', 'is_verified' => 0, 'created_at' => null,
    'profile_user_id' => null, 'first_name' => '', 'last_name' => '', 'phone' => '', 'address' => '', 'timezone' => 'Asia/Manila', 'locale' => 'fil_PH', 'role_names' => ''];

// Pending requests, newest per detail, so each detail can show what is waiting.
$pending = $employee ? $profileService->pendingRequests($employeeId) : [];
$canRequest = $employee && hr_can('ess.profile.update');
$canEditEmployee = $employee && hr_scope('employee.edit') === 'all';
$canManageAccount = hr_scope('user.manage') === 'all';
$dateProblems = $employee ? profile_employee_date_problems($employee['dob'] ?? null, $employee['hire_date'] ?? null, $employee['end_date'] ?? null, $employee['status_name'] ?? null) : [];

$firstName = $employee['first_name'] ?? $account['first_name'] ?? '';
$lastName = $employee['last_name'] ?? $account['last_name'] ?? '';
$fullName = trim($firstName . ' ' . ($employee['middle_name'] ?? '') . ' ' . $lastName);
$fullName = preg_replace('/\s+/', ' ', $fullName) ?: (string) $account['username'];
$displayName = trim(($employee['preferred_name'] ?? '') ?: $firstName) . ' ' . $lastName;
$displayName = trim($displayName) !== '' ? trim($displayName) : (string) $account['username'];
$initials = strtoupper(mb_substr($firstName ?: (string) $account['username'], 0, 1) . mb_substr($lastName, 0, 1));
$displayRole = function_exists('hr_display_role') && !empty($_SESSION['role_list']) ? hr_display_role() : (explode(', ', (string) $account['role_names'])[0] ?: 'Employee');
$phone = $employee ? ($employee['phone'] ?? '') : ($account['phone'] ?? '');

// The face reference photo is a private file: it opens through include/hr3-file.php (the person, or user admins).
// It is also the clock-in face, so only a user admin changes it (User accounts).
$profileImageUrl = !empty($account['reference_image']) ? app_url('/include/hr3-file.php?kind=face&id=' . rawurlencode($userId)) : '';

$age = null;
if (!empty($employee['dob']) && $employee['dob'] <= date('Y-m-d')) {
    $age = (new DateTime($employee['dob']))->diff(new DateTime('today'))->y;
}
$tenure = '';
if (!empty($employee['hire_date']) && $employee['hire_date'] <= date('Y-m-d')) {
    $diff = (new DateTime($employee['hire_date']))->diff(new DateTime('today'));
    $tenure = $diff->y ? $diff->y . ' yr' . ($diff->y > 1 ? 's' : '') . ($diff->m ? ' ' . $diff->m . ' mo' : '') : ($diff->m ? $diff->m . ' mo' : 'New');
}

$salary = isset($employee['salary_amount']) && is_numeric($employee['salary_amount'])
    ? ($employee['salary_currency'] ?: 'PHP') . ' ' . number_format((float) $employee['salary_amount'], 2) : '';

$mineValues = [
    'address' => $account['address'] ?? '',
    'timezone' => $account['timezone'] ?: 'Asia/Manila',
    'locale' => $account['locale'] ?: 'fil_PH',
    'phone' => $account['phone'] ?? '',
];
$mineOpen = $selfForm !== null || hr_in('edit') === 'mine';
$mineForm = $selfForm ?? $mineValues;

$requestOpen = $canRequest && ($requestForm !== null || hr_in('edit') === 'request');
$requestField = $requestForm['field_name'] ?? (isset(profile_request_fields()[hr_in('field')]) ? hr_in('field') : '');
$requestFormValues = $requestForm ?? ['field_name' => $requestField, 'new_value' => $requestField !== '' ? (string) ($employee[$requestField] ?? '') : '', 'reason' => ''];
$requestLabels = array_map(static fn (array $field): string => $field[0], profile_request_fields());

/** One detail row: label, value, and what you can do about it. */
$row = static function (string $label, ?string $value, string $action = '', string $note = ''): void {
    $shown = $value !== null && trim($value) !== '' ? $value : '';
    echo '<div class="profile-row"><dt>' . hr_e($label) . '</dt><dd>'
        . ($shown !== '' ? '<span class="profile-value">' . hr_e($shown) . '</span>' : '<span class="profile-empty">Not set</span>')
        . ($note !== '' ? $note : '') . '</dd><div class="profile-row-action">' . $action . '</div></div>';
};

/** "Request change" link for a detail a manager approves, or its Pending badge. */
$requestAction = static function (string $field) use ($canRequest, $pending, $employee): string {
    if (!$canRequest) {
        return '';
    }
    if (isset($pending[$field])) {
        return '<span class="profile-chip profile-chip-pending" title="Waiting for approval: ' . hr_e($pending[$field]['new_value']) . '"><i data-lucide="clock" aria-hidden="true"></i>Pending</span>';
    }
    $label = profile_request_label($field);
    return '<a class="profile-link" href="' . hr_e(hr_self(['edit' => 'request', 'field' => $field])) . '"'
        . hr_edit_attrs('requestModal', 'Request a change: ' . $label, ['field_name' => $field, 'new_value' => (string) ($employee[$field] ?? ''), 'reason' => '', '__lock' => ['field_name']])
        . ' aria-label="Request a change to ' . hr_e(strtolower($label)) . '"><i data-lucide="send" aria-hidden="true"></i>Request change</a>';
};
$pendingNote = static fn (string $field): string => isset($pending[$field])
    ? '<small class="profile-pending-value">Requested: ' . hr_e($pending[$field]['new_value']) . '</small>' : '';
$selfAction = '<a class="profile-link" href="' . hr_e(hr_self(['edit' => 'mine'])) . '"' . hr_edit_attrs('mineModal', 'Edit my details', $mineValues) . '><i data-lucide="pencil" aria-hidden="true"></i>Edit</a>';
$hrOnly = '<span class="profile-lock" title="Only HR changes this"><i data-lucide="lock" aria-hidden="true"></i><span class="sr-only">Only HR changes this</span></span>';
$adminOnly = '<span class="profile-lock" title="Only a user admin changes this"><i data-lucide="lock" aria-hidden="true"></i><span class="sr-only">Only a user admin changes this</span></span>';
$employeeRecordUrl = $employee ? app_url('/shared/employee/view-personal-details.php?id=' . rawurlencode($employeeId)) : '';
$accountsUrl = app_url('/shared/user/user-profile.php');

require APP_ROOT . '/resources/views/shared/user/profile.php';
