<?php
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/hr.php'; // page shell (hr_head, hr_shell_open)
require_once APP_ROOT . '/app/Support/profile.php'; // who may change which detail

error_reporting(E_ALL);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../../config/heartbeat.php';
updateModuleHeartbeat('User Management');

// My profile: the signed-in person's own account and employee record. Three kinds of details
// (app/Support/profile.php): edit yourself, ask and a manager approves, or HR/admin only.
$me = hr_me();
$userId = (string) ($me['user_id'] ?? '');
$employeeId = (string) ($me['employee_id'] ?? '');

$loadAccount = static fn (): ?array => $userId === '' ? null : hr_one(
    "SELECT u.username, u.email, u.reference_image, u.is_verified, u.created_at,
            p.user_id AS profile_user_id, p.first_name, p.last_name, p.phone, p.address, p.timezone, p.locale,
            (SELECT GROUP_CONCAT(r.name ORDER BY r.name SEPARATOR ', ')
               FROM user_roles ur JOIN roles r ON r.role_id = ur.role_id WHERE ur.user_id = u.user_id) AS role_names
       FROM users u
       LEFT JOIN user_profiles p ON p.user_id = u.user_id
      WHERE u.user_id = ?",
    [$userId]
);
$account = $loadAccount();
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
        if (mb_strlen($selfForm['address']) > 500) {
            $selfError = 'Keep the address under 500 characters.';
        } elseif (!in_array($selfForm['timezone'], $timezones, true)) {
            $selfError = 'Choose a timezone from the list.';
        } elseif (!isset($locales[$selfForm['locale']]) && $selfForm['locale'] !== (string) $account['locale']) {
            $selfError = 'Choose a language from the list.';
        } elseif (!$employee && $selfForm['phone'] !== '' && !preg_match('/^\d{11}$/', $selfForm['phone'])) {
            $selfError = 'Enter an 11-digit phone number, such as 09171234567.';
        } else {
            $before = array_intersect_key($account, array_flip(['address', 'timezone', 'locale', 'phone']));
            $after = ['address' => $selfForm['address'] !== '' ? $selfForm['address'] : null, 'timezone' => $selfForm['timezone'], 'locale' => $selfForm['locale']];
            if (!$employee) {
                $after['phone'] = $selfForm['phone'] !== '' ? $selfForm['phone'] : null;
            }
            if ($account['profile_user_id']) {
                $sets = implode(', ', array_map(static fn (string $column): string => "`$column` = ?", array_keys($after)));
                hr_exec("UPDATE user_profiles SET $sets WHERE user_id = ?", [...array_values($after), $userId]);
            } else {
                $columns = array_keys($after);
                hr_exec('INSERT INTO user_profiles (user_id, `' . implode('`, `', $columns) . '`) VALUES (?' . str_repeat(', ?', count($columns)) . ')',
                    [$userId, ...array_values($after)]);
            }
            app_audit('user.profile.self_update', [
                'description' => 'Updated their own profile details',
                'target_user_id' => $userId,
                'before' => array_intersect_key($before, $after),
                'after' => $after,
            ]);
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
$pending = [];
if ($employee) {
    foreach (hr_all("SELECT field_name, new_value, created_at FROM ess_change_requests WHERE employee_id = ? AND status = 'Pending' ORDER BY created_at", [$employeeId]) as $row) {
        $pending[$row['field_name']] = $row;
    }
}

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

// The face reference photo is a private file: it opens through include/hr3File.php (the person, or user admins).
// It is also the clock-in face, so only a user admin changes it (User accounts).
$profileImageUrl = !empty($account['reference_image']) ? app_url('/include/hr3File.php?kind=face&id=' . rawurlencode($userId)) : '';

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
$employeeRecordUrl = $employee ? app_url('/employee/viewPersonalDetails.php?id=' . rawurlencode($employeeId)) : '';
$accountsUrl = app_url('/user/userProfile.php');
?>
<!DOCTYPE html>
<html lang="en">
<head>
<?php hr_head('My profile'); ?>
  <style>
    .profile-page { display: grid; gap: 20px; }
    .profile-hero { display: flex; flex-wrap: wrap; align-items: center; gap: 20px 24px; }
    .profile-avatar { position: relative; flex: none; width: 96px; height: 96px; border-radius: 999px; overflow: hidden; background: var(--accent-soft); color: var(--accent);
      display: grid; place-items: center; font-size: 32px; font-weight: 700; border: 1px solid var(--border); padding: 0; cursor: default; }
    button.profile-avatar { cursor: zoom-in; }
    .profile-avatar img { width: 100%; height: 100%; object-fit: cover; }
    .profile-hero-main { flex: 1 1 260px; min-width: 0; }
    .profile-hero-name { margin: 0; font-size: 24px; line-height: 1.2; font-weight: 700; color: var(--text); }
    .profile-hero-sub { margin: 4px 0 10px; color: var(--muted); font-size: 14px; }
    .profile-tags { display: flex; flex-wrap: wrap; gap: 6px; }
    .profile-chip { display: inline-flex; align-items: center; gap: 4px; padding: 3px 10px; border-radius: 999px; font-size: 12px; font-weight: 600;
      background: var(--surface-muted); color: var(--text); border: 1px solid var(--border); white-space: nowrap; }
    .profile-chip svg { width: 13px; height: 13px; }
    .profile-chip-accent { background: var(--accent-soft); color: var(--accent); border-color: transparent; }
    .profile-chip-ok { background: var(--success-bg); color: var(--success-text); border-color: var(--success-border); }
    .profile-chip-warn, .profile-chip-pending { background: var(--warning-bg); color: var(--warning-text); border-color: var(--warning-border); }
    .profile-hero-actions { display: flex; flex-wrap: wrap; gap: 8px; }
    .profile-hero-actions .ui-button svg { width: 16px; height: 16px; }
    .profile-grid { display: grid; gap: 20px; grid-template-columns: repeat(auto-fit, minmax(min(100%, 420px), 1fr)); align-items: start; }
    .profile-card-head { display: flex; align-items: baseline; justify-content: space-between; gap: 12px; margin-bottom: 6px; }
    .profile-card-head small { color: var(--muted); font-size: 12px; }
    .profile-list { margin: 0; }
    .profile-row { display: grid; grid-template-columns: minmax(120px, 38%) minmax(0, 1fr) auto; gap: 4px 14px; align-items: baseline;
      padding: 11px 0; border-top: 1px solid var(--border); font-size: 14px; }
    .profile-row:first-child { border-top: 0; }
    .profile-row dt { color: var(--muted); }
    .profile-row dd { margin: 0; min-width: 0; overflow-wrap: anywhere; display: flex; flex-direction: column; gap: 2px; }
    .profile-value { color: var(--text); font-weight: 600; }
    .profile-empty { color: var(--muted); font-style: italic; }
    .profile-pending-value { color: var(--warning-text); font-size: 12px; }
    .profile-row-action { justify-self: end; }
    .profile-link { display: inline-flex; align-items: center; gap: 4px; font-size: 12px; font-weight: 600; color: var(--accent); text-decoration: none; white-space: nowrap; }
    .profile-link:hover { text-decoration: underline; }
    .profile-link svg, .profile-lock svg { width: 13px; height: 13px; }
    .profile-lock { color: var(--muted); display: inline-flex; }
    .profile-legend { display: flex; flex-wrap: wrap; gap: 6px 18px; color: var(--muted); font-size: 12px; margin: 0; }
    .profile-legend span { display: inline-flex; align-items: center; gap: 5px; }
    .profile-legend svg { width: 13px; height: 13px; }
    .profile-reveal { background: none; border: 0; padding: 0; font: inherit; color: var(--accent); font-weight: 600; cursor: pointer; text-align: left; }
    @media (max-width: 560px) {
      .profile-row { grid-template-columns: minmax(0, 1fr) auto; }
      .profile-row dd { grid-column: 1 / -1; grid-row: 2; }
      .profile-row-action { grid-column: 2; grid-row: 1; }
    }
  </style>
</head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('User Management | Profile', 'users'); ?>

<div class="profile-page">
  <section class="hr-card profile-hero" aria-label="Profile summary">
    <?php if ($profileImageUrl): ?>
      <button type="button" class="profile-avatar preview-img" data-src="<?= hr_e($profileImageUrl) ?>" aria-label="View profile photo">
        <img src="<?= hr_e($profileImageUrl) ?>" alt="">
      </button>
    <?php else: ?>
      <div class="profile-avatar" aria-hidden="true"><?= hr_e($initials ?: 'U') ?></div>
    <?php endif; ?>
    <div class="profile-hero-main">
      <h2 class="profile-hero-name"><?= hr_e($displayName) ?></h2>
      <p class="profile-hero-sub">
        <?= hr_e(implode(' · ', array_filter([$employee['position_title'] ?? null, $employee['department_name'] ?? null, $employee ? ($employee['employee_code'] ? '#' . $employee['employee_code'] : null) : null]))) ?: 'No employee record linked' ?>
      </p>
      <div class="profile-tags">
        <span class="profile-chip profile-chip-accent"><?= hr_e($displayRole) ?></span>
        <?php if ($employee && !empty($employee['status_name'])): ?><span class="profile-chip"><?= hr_e($employee['status_name']) ?></span><?php endif; ?>
        <?php if ((int) $account['is_verified']): ?>
          <span class="profile-chip profile-chip-ok"><i data-lucide="badge-check" aria-hidden="true"></i>Verified</span>
        <?php else: ?>
          <span class="profile-chip profile-chip-warn">Email not verified</span>
        <?php endif; ?>
        <?php if ($pending): ?><span class="profile-chip profile-chip-pending"><i data-lucide="clock" aria-hidden="true"></i><?= count($pending) ?> waiting for approval</span><?php endif; ?>
      </div>
    </div>
    <div class="profile-hero-actions">
      <a class="ui-button ui-button-primary" href="<?= hr_e(hr_self(['edit' => 'mine'])) ?>"<?= hr_edit_attrs('mineModal', 'Edit my details', $mineValues) ?>><i data-lucide="pencil" aria-hidden="true"></i>Edit my details</a>
      <?php if ($canRequest): ?>
        <a class="ui-button ui-button-secondary" href="<?= hr_e(hr_self(['edit' => 'request'])) ?>"<?= hr_edit_attrs('requestModal', 'Request a change', ['field_name' => '', 'new_value' => '', 'reason' => '']) ?>><i data-lucide="send" aria-hidden="true"></i>Request a change</a>
      <?php endif; ?>
      <?php if ($canEditEmployee): ?>
        <a class="ui-button ui-button-secondary" href="<?= hr_e($employeeRecordUrl) ?>"><i data-lucide="id-card" aria-hidden="true"></i>Edit employee record</a>
      <?php endif; ?>
      <?php if ($canManageAccount): ?>
        <a class="ui-button ui-button-secondary" href="<?= hr_e($accountsUrl) ?>"><i data-lucide="user-cog" aria-hidden="true"></i>Manage account</a>
      <?php endif; ?>
    </div>
  </section>

  <?php if ($dateProblems): ?>
    <div class="hr-alert hr-alert-warning" role="status">
      <strong>Your employee record has date mistakes:</strong> <?= hr_e(implode(' ', $dateProblems)) ?>
      <?php if ($canEditEmployee): ?>
        <a href="<?= hr_e($employeeRecordUrl) ?>">Fix them in the employee record</a>
      <?php else: ?>
        Ask HR to correct them.
      <?php endif; ?>
    </div>
  <?php endif; ?>

  <p class="profile-legend">
    <span><i data-lucide="pencil" aria-hidden="true"></i>You can edit</span>
    <?php if ($canRequest): ?><span><i data-lucide="send" aria-hidden="true"></i>A manager approves the change</span><?php endif; ?>
    <span><i data-lucide="lock" aria-hidden="true"></i>Only HR or a user admin changes it</span>
  </p>

  <div class="profile-grid">
    <section class="hr-card" aria-labelledby="personalTitle">
      <div class="profile-card-head"><div class="hr-card-title" id="personalTitle">Personal</div></div>
      <dl class="profile-list">
        <?php
        $row('Full name', $fullName, $hrOnly);
        if ($employee) {
            $row('Preferred name', $employee['preferred_name'] ?? '', $requestAction('preferred_name'), $pendingNote('preferred_name'));
            $row('Date of birth', !empty($employee['dob']) ? hr_date($employee['dob']) . ($age !== null ? ' · ' . $age . ' yrs' : '') : '', $hrOnly);
            $row('Gender', $employee['gender'] ?? '', $hrOnly);
        }
        ?>
      </dl>
    </section>

    <section class="hr-card" aria-labelledby="contactTitle">
      <div class="profile-card-head"><div class="hr-card-title" id="contactTitle">Contact</div></div>
      <dl class="profile-list">
        <?php
        if ($employee) {
            $row('Mobile number', $phone, $requestAction('phone'), $pendingNote('phone'));
            $row('Personal email', $employee['personal_email'] ?? '', $requestAction('personal_email'), $pendingNote('personal_email'));
        } else {
            $row('Phone', $phone, $selfAction);
        }
        $row('Address', $account['address'] ?? '', $selfAction);
        if ($employee) {
            $row('Emergency contact', $employee['emergency_contact_name'] ?? '', $requestAction('emergency_contact_name'), $pendingNote('emergency_contact_name'));
            $row('Relationship', $employee['emergency_contact_relation'] ?? '', $requestAction('emergency_contact_relation'), $pendingNote('emergency_contact_relation'));
            $row('Emergency number', $employee['emergency_contact_phone'] ?? '', $requestAction('emergency_contact_phone'), $pendingNote('emergency_contact_phone'));
        }
        ?>
      </dl>
    </section>

    <?php if ($employee): ?>
    <section class="hr-card" aria-labelledby="employmentTitle">
      <div class="profile-card-head"><div class="hr-card-title" id="employmentTitle">Employment</div><small>Kept by HR</small></div>
      <dl class="profile-list">
        <?php
        $row('Employee code', $employee['employee_code'] ?? '', $hrOnly);
        $row('Position', $employee['position_title'] ?? '', $hrOnly);
        $row('Department', $employee['department_name'] ?? '', $hrOnly);
        $row('Employment type', $employee['contract_name'] ?? '', $hrOnly);
        $row('Status', $employee['status_name'] ?? '', $hrOnly);
        $row('Hire date', !empty($employee['hire_date']) ? hr_date($employee['hire_date']) . ($tenure !== '' ? ' · ' . $tenure : '') : '', $hrOnly);
        if (!empty($employee['end_date'])) {
            $row('End date', hr_date($employee['end_date']), $hrOnly);
        }
        ?>
        <div class="profile-row">
          <dt>Monthly salary</dt>
          <dd>
            <?php if ($salary !== ''): ?>
              <button type="button" class="profile-reveal" data-salary-toggle aria-expanded="false">Show</button>
              <span class="profile-value" data-salary-value hidden><?= hr_e($salary) ?></span>
            <?php else: ?>
              <span class="profile-empty">Not set</span>
            <?php endif; ?>
          </dd>
          <div class="profile-row-action"><?= $hrOnly ?></div>
        </div>
      </dl>
    </section>
    <?php endif; ?>

    <section class="hr-card" aria-labelledby="accountTitle">
      <div class="profile-card-head"><div class="hr-card-title" id="accountTitle">Account</div>
        <a class="profile-link" href="<?= hr_e(app_url('/user/security.php')) ?>"><i data-lucide="shield" aria-hidden="true"></i>Password &amp; sign-in</a></div>
      <dl class="profile-list">
        <?php
        $row('Username', $account['username'] ?? '', $adminOnly);
        $row('Sign-in email', $account['email'] ?? '', $adminOnly);
        $row('Roles', $account['role_names'] ?? '', $adminOnly);
        $row('Timezone', $account['timezone'] ?? '', $selfAction);
        $row('Language', $locales[$account['locale'] ?? ''] ?? ($account['locale'] ?? ''), $selfAction);
        $row('Member since', !empty($account['created_at']) ? hr_date($account['created_at']) : '', '');
        ?>
      </dl>
    </section>
  </div>
</div>

<?php hr_shell_close(); ?>
</div>

<?php hr_edit_modal_open('mineModal', 'Edit my details', $mineOpen, $selfError); ?>
  <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="save_mine">
    <?php if (!$employee): ?>
      <label class="hr-field"><span>Phone</span><input type="tel" name="phone" inputmode="numeric" maxlength="11" pattern="\d{11}" placeholder="09171234567" value="<?= hr_e($mineForm['phone'] ?? '') ?>"></label>
    <?php endif; ?>
    <label class="hr-field"><span>Address</span><textarea name="address" rows="3" maxlength="500"><?= hr_e($mineForm['address'] ?? '') ?></textarea></label>
    <label class="hr-field"><span>Timezone</span><select name="timezone" required>
      <?php foreach ($timezones as $zone): ?><option value="<?= hr_e($zone) ?>" <?= ($mineForm['timezone'] ?? '') === $zone ? 'selected' : '' ?>><?= hr_e(str_replace('_', ' ', $zone)) ?></option><?php endforeach; ?>
    </select></label>
    <label class="hr-field"><span>Language</span><select name="locale" required><?= hr_options_map($locales, $mineForm['locale'] ?? '') ?></select></label>
    <?php if ($employee): ?>
      <p class="hr-muted" style="margin:0">Your mobile number, personal email, preferred name and emergency contact are changed through <strong>Request a change</strong>, so a manager can check them.</p>
    <?php endif; ?>
    <?= hr_edit_modal_footer(hr_self(), 'Save') ?>
  </form>
<?php hr_edit_modal_close(); ?>

<?php if ($canRequest): ?>
<?php hr_edit_modal_open('requestModal', $requestField !== '' ? 'Request a change: ' . profile_request_label($requestField) : 'Request a change', $requestOpen, $requestError); ?>
  <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="request">
    <label class="hr-field"><span>Detail</span><select name="field_name" required <?= $requestField !== '' && $requestForm === null ? 'disabled' : '' ?>><?= hr_options_map($requestLabels, $requestFormValues['field_name'], true) ?></select></label>
    <input type="hidden" name="field_name" value="<?= hr_e($requestFormValues['field_name']) ?>" <?= $requestField !== '' && $requestForm === null ? '' : 'disabled' ?>>
    <label class="hr-field"><span>New value</span><input name="new_value" required maxlength="254" value="<?= hr_e($requestFormValues['new_value']) ?>"></label>
    <label class="hr-field"><span>Reason <small class="hr-muted">(optional)</small></span><input name="reason" maxlength="500" value="<?= hr_e($requestFormValues['reason']) ?>"></label>
    <p class="hr-muted" style="margin:0">A manager approves it before it changes. Track it in <a class="hr-link" href="<?= hr_e(app_url('/ess/profileRequests.php')) ?>">Profile requests</a>.</p>
    <?= hr_edit_modal_footer(hr_self(), 'Send request') ?>
  </form>
<?php hr_edit_modal_close(); ?>
<?php endif; ?>

<!-- Image Preview Modal -->
<div id="imagePreviewModal" class="ui-modal hidden fixed inset-0 bg-black/70 flex items-center justify-center z-50" data-ui-modal aria-label="Profile photo" role="dialog" aria-modal="true" tabindex="-1">
  <div class="ui-modal-panel ui-modal-panel-image relative">
    <button id="closeImagePreview" class="ui-icon-button ui-icon-button-danger absolute top-2 right-2" data-ui-modal-close type="button" aria-label="Close dialog" title="Close dialog"><i data-lucide="x" aria-hidden="true"></i></button>
    <img id="imagePreview" class="max-w-[90vw] max-h-[90vh] rounded shadow-lg mx-auto" alt="Profile photo">
  </div>
</div>

<script>
  document.addEventListener('DOMContentLoaded', function () { if (window.lucide) lucide.createIcons(); });
  (function () {
    var modal = document.getElementById('imagePreviewModal');
    var preview = document.getElementById('imagePreview');
    function close() { modal.classList.add('hidden'); }
    document.querySelectorAll('.preview-img').forEach(function (button) {
      button.addEventListener('click', function () { preview.src = button.getAttribute('data-src'); modal.classList.remove('hidden'); });
    });
    document.getElementById('closeImagePreview').addEventListener('click', close);
    modal.addEventListener('click', function (event) { if (event.target === modal) close(); });
    document.addEventListener('keydown', function (event) { if (event.key === 'Escape' && !modal.classList.contains('hidden')) close(); });

    var toggle = document.querySelector('[data-salary-toggle]');
    var value = document.querySelector('[data-salary-value]');
    if (toggle && value) {
      toggle.addEventListener('click', function () {
        var show = value.hidden;
        value.hidden = !show;
        toggle.textContent = show ? 'Hide' : 'Show';
        toggle.setAttribute('aria-expanded', show ? 'true' : 'false');
      });
    }
  })();
</script>
</body>
</html>
