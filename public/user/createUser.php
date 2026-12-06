<?php
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/hr.php'; // page shell (hr_head, hr_shell_open)
require_once APP_ROOT . '/app/Support/user_accounts.php'; // who may create which account, invites, one-time passwords

/*
 * Give an employee access to ATIERA (every department).
 *   1 Who      an employee without an account (managers: their department only)
 *   2 Access   roles suggested from the department and position; several may be ticked
 *   3 Sign-in  username + email; an emailed invite link, or a one-time password when there is no email
 *   4 Review   then create; the result (invite link or one-time password) is shown once
 * "Several people" gives the same roles to many employees at once.
 * The face photo for clock-in is no longer taken here: HR3 face enrollment or the kiosk does it.
 */

$scope = ua_creator_scope();
if ($scope === null) {
    hr_forbidden('You do not have permission to create accounts.');
}
$mode = hr_in('mode') === 'bulk' ? 'bulk' : 'single';
$formError = '';
$form = ['employee_id' => '', 'username' => '', 'email' => '', 'role_ids' => [], 'method' => 'invite'];

if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');
    try {
        hr_step_up_require('create a user account');
        $results = [];
        $failures = [];
        if ($action === 'create') {
            $form = [
                'employee_id' => hr_in('employee_id'),
                'username' => hr_in('username'),
                'email' => hr_in('email'),
                'role_ids' => array_map('strval', (array) ($_POST['role_ids'] ?? [])),
                'method' => hr_in('method') === 'otp' ? 'otp' : 'invite',
            ];
            $results[] = ua_create_account($form);
        } elseif ($action === 'bulk') {
            $mode = 'bulk';
            $employeeIds = array_values(array_unique(array_map('strval', (array) ($_POST['employee_ids'] ?? []))));
            $roleIds = array_map('strval', (array) ($_POST['role_ids'] ?? []));
            $method = hr_in('method') === 'otp' ? 'otp' : 'invite';
            if (!$employeeIds) {
                throw new RuntimeException('Tick at least one employee.');
            }
            if (count($employeeIds) > 50) {
                throw new RuntimeException('Create at most 50 accounts at a time.');
            }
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
        }
        if ($results || $failures) {
            // Shown once on the next page load, then forgotten (one-time passwords are never stored in plain text).
            $_SESSION['ua_results'] = ['results' => $results, 'failures' => $failures];
            hr_redirect(hr_self($mode === 'bulk' ? ['mode' => 'bulk'] : []));
        }
    } catch (RuntimeException $error) {
        $formError = $error->getMessage();
    }
}

$shown = $_SESSION['ua_results'] ?? null;
unset($_SESSION['ua_results']);

$roles = ua_roles();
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
$employeeRoleId = $roleIdByName['Employee'] ?? '';
$roleData = array_map(static fn (array $role): array => [
    'id' => $role['role_id'], 'name' => $role['name'], 'description' => (string) $role['description'],
    'needs2fa' => $role['needs_2fa'], 'blocked' => $role['blocked'],
], $roles);
$h = static fn ($value): string => hr_e((string) $value);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<?php hr_head('Create account'); ?>
<style>
  .cu { display: grid; gap: 20px; min-width: 0; }
  .cu-layout { display: grid; gap: 20px; grid-template-columns: minmax(0, 1fr); align-items: start; }
  @media (min-width: 1180px) { .cu-layout { grid-template-columns: minmax(0, 1fr) 340px; } .cu-review { position: sticky; top: 0; } }
  .cu-steps { display: grid; gap: 20px; min-width: 0; }
  .cu .hr-card { padding: 20px; margin: 0; }
  .cu-step-head { display: flex; align-items: center; gap: 12px; margin-bottom: 14px; }
  .cu-num { flex: none; width: 28px; height: 28px; border-radius: 50%; display: grid; place-items: center; background: var(--accent-soft); color: var(--accent); font-weight: 700; font-size: 13px; }
  .cu-step-head h2 { margin: 0; font-size: 16px; font-weight: 650; color: var(--text); }
  .cu-step-head p { margin: 1px 0 0; font-size: 13px; color: var(--muted); }
  .cu-filter { display: grid; gap: 10px; grid-template-columns: minmax(0, 1fr) 220px; margin-bottom: 10px; }
  @media (max-width: 640px) { .cu-filter { grid-template-columns: 1fr; } }
  .cu-people { display: grid; gap: 6px; max-height: 330px; overflow-y: auto; padding-right: 2px; }
  .cu-person { display: grid; grid-template-columns: auto minmax(0, 1fr) auto; gap: 12px; align-items: center; padding: 10px 12px; border: 1px solid var(--border); border-radius: 12px; cursor: pointer; background: var(--surface); }
  .cu-person:hover { background: var(--surface-muted); }
  .cu-person:has(input:checked) { border-color: var(--accent); background: var(--accent-soft); }
  .cu-person input { width: 16px; height: 16px; accent-color: var(--accent-strong); }
  .cu-person strong { display: block; color: var(--text); font-size: 14px; }
  .cu-person small { display: block; color: var(--muted); font-size: 12px; overflow-wrap: anywhere; }
  .cu-chip { display: inline-flex; align-items: center; gap: 4px; padding: 2px 8px; border-radius: 6px; font-size: 11px; font-weight: 700; background: var(--surface-muted); border: 1px solid var(--border); color: var(--muted); white-space: nowrap; }
  .cu-chip-warn { background: var(--warning-bg); color: var(--warning-text); border-color: var(--warning-border); }
  .cu-chip-info { background: var(--info-bg); color: var(--info-text); border-color: var(--info-border); }
  .cu small { font-weight: 400; }
  .cu-empty { padding: 24px; text-align: center; color: var(--muted); font-size: 13px; border: 1px dashed var(--border); border-radius: 12px; }
  .cu-roles { display: grid; gap: 8px; grid-template-columns: repeat(auto-fill, minmax(260px, 1fr)); }
  .cu-role { display: grid; grid-template-columns: auto minmax(0, 1fr); gap: 10px; align-items: start; padding: 10px 12px; border: 1px solid var(--border); border-radius: 12px; cursor: pointer; background: var(--surface); }
  .cu-role:has(input:checked) { border-color: var(--accent); background: var(--accent-soft); }
  .cu-role.is-blocked { opacity: .55; cursor: not-allowed; }
  .cu-role input { margin-top: 3px; width: 16px; height: 16px; accent-color: var(--accent-strong); }
  .cu-role strong { color: var(--text); font-size: 14px; }
  .cu-role small { display: block; color: var(--muted); font-size: 12px; line-height: 1.4; }
  .cu-role .cu-chip { margin-left: 6px; vertical-align: 1px; }
  .cu-sub { margin: 14px 0 8px; font-size: 12px; font-weight: 700; color: var(--muted); text-transform: uppercase; letter-spacing: .05em; }
  .cu-more summary { cursor: pointer; color: var(--accent); font-weight: 600; font-size: 13px; margin-top: 14px; }
  .cu-fields { display: grid; gap: 14px; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); }
  .cu-methods { display: grid; gap: 8px; margin-top: 14px; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); }
  .cu-method { display: grid; grid-template-columns: auto minmax(0, 1fr); gap: 10px; padding: 12px; border: 1px solid var(--border); border-radius: 12px; cursor: pointer; }
  .cu-method:has(input:checked) { border-color: var(--accent); background: var(--accent-soft); }
  .cu-method:has(input:disabled) { opacity: .55; cursor: not-allowed; }
  .cu-method input { margin-top: 3px; accent-color: var(--accent-strong); }
  .cu-method strong { display: block; font-size: 14px; color: var(--text); }
  .cu-method small { display: block; font-size: 12px; color: var(--muted); line-height: 1.45; }
  .cu-review dl { display: grid; gap: 10px; margin: 0 0 16px; font-size: 13px; }
  .cu-review dt { color: var(--muted); font-size: 11px; text-transform: uppercase; letter-spacing: .05em; font-weight: 700; }
  .cu-review dd { margin: 2px 0 0; color: var(--text); font-weight: 600; overflow-wrap: anywhere; }
  .cu-review dd.is-missing { color: var(--muted); font-weight: 400; font-style: italic; }
  .cu-review .ui-button { width: 100%; justify-content: center; }
  .cu-note { margin: 12px 0 0; font-size: 12px; color: var(--muted); line-height: 1.5; }
  .cu-result { display: grid; gap: 10px; }
  .cu-result-row { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: 10px 16px; align-items: center; padding: 12px 14px; border: 1px solid var(--border); border-radius: 12px; background: var(--surface); }
  .cu-result-row strong { color: var(--text); }
  .cu-result-row small { display: block; color: var(--muted); font-size: 12px; overflow-wrap: anywhere; }
  .cu-secret { display: inline-flex; align-items: center; gap: 8px; font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 15px; font-weight: 700; padding: 6px 10px; border-radius: 8px; background: var(--surface-muted); border: 1px solid var(--border); color: var(--text); }
  .cu-copy { border: 0; background: none; color: var(--accent); font-weight: 600; font-size: 12px; cursor: pointer; padding: 2px 4px; font-family: inherit; }
  .cu-bulk-table { width: 100%; border-collapse: collapse; font-size: 14px; }
  .cu-bulk-table th { text-align: left; padding: 8px 10px; font-size: 12px; color: var(--muted); background: var(--surface-muted); border-bottom: 1px solid var(--border); }
  .cu-bulk-table td { padding: 9px 10px; border-top: 1px solid var(--border); color: var(--text); }
  .cu-bulk-table tr:first-child td { border-top: 0; }
  .cu-bulk-table input { width: 16px; height: 16px; accent-color: var(--accent-strong); }
  .cu-table-wrap { border: 1px solid var(--border); border-radius: 12px; overflow: auto; max-height: 420px; }
</style>
</head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Create account', 'users'); ?>

<div class="cu">
  <?php if ($shown): ?>
    <section class="hr-card" aria-labelledby="cuResultTitle">
      <div class="hr-card-title" id="cuResultTitle"><?= count($shown['results']) === 1 ? 'Account created' : count($shown['results']) . ' accounts created' ?>
        <small>One-time passwords are shown only now. Copy them before you leave this page.</small></div>
      <div class="cu-result">
        <?php foreach ($shown['results'] as $result): ?>
          <div class="cu-result-row">
            <div>
              <strong><?= $h($result['name']) ?></strong> <span class="cu-chip"><?= $h($result['username']) ?></span>
              <small><?= $h(implode(', ', $result['roles'])) ?></small>
              <?php if ($result['method'] === 'invite'): ?>
                <small><?= $result['emailed'] ? 'Invite emailed to ' . $h($result['email']) . '. The link works for ' . UA_INVITE_HOURS . ' hours.'
                    : 'The invite email could not be sent from this computer. Give them this link (valid ' . UA_INVITE_HOURS . ' hours):' ?></small>
                <?php if (!$result['emailed']): ?><small><a class="hr-link" href="<?= $h($result['invite_url']) ?>" target="_blank" rel="noopener"><?= $h($result['invite_url']) ?></a></small><?php endif; ?>
              <?php else: ?>
                <small>Give this one-time password in person. It works for <?= UA_OTP_HOURS ?> hours and must be changed at first sign-in.</small>
              <?php endif; ?>
            </div>
            <div>
              <?php if ($result['method'] === 'otp'): ?>
                <span class="cu-secret"><span data-secret><?= $h($result['password']) ?></span><button type="button" class="cu-copy" data-copy>Copy</button></span>
              <?php elseif (!$result['emailed']): ?>
                <button type="button" class="ui-button ui-button-secondary" data-copy-text="<?= $h($result['invite_url']) ?>">Copy link</button>
              <?php else: ?>
                <span class="hr-badge hr-badge-success">Invite sent</span>
              <?php endif; ?>
            </div>
          </div>
        <?php endforeach; ?>
        <?php foreach ($shown['failures'] as $failure): ?>
          <div class="hr-alert hr-alert-danger"><?= $h($failure) ?></div>
        <?php endforeach; ?>
      </div>
    </section>
  <?php endif; ?>

  <nav class="hr-pills" aria-label="Create accounts for">
    <a class="hr-pill<?= $mode === 'single' ? ' is-active' : '' ?>" href="<?= $h(hr_self()) ?>"<?= $mode === 'single' ? ' aria-current="page"' : '' ?>>One person</a>
    <a class="hr-pill<?= $mode === 'bulk' ? ' is-active' : '' ?>" href="<?= $h(hr_self(['mode' => 'bulk'])) ?>"<?= $mode === 'bulk' ? ' aria-current="page"' : '' ?>>Several people</a>
    <?php if ($scope === 'department'): ?><span class="hr-muted" style="align-self:center">Only employees of your department are listed.</span><?php endif; ?>
  </nav>

  <?php if ($formError !== ''): ?><div class="hr-alert hr-alert-danger" role="alert"><?= $h($formError) ?></div><?php endif; ?>

  <?php if (!$employees): ?>
    <section class="hr-card"><div class="cu-empty">Everyone<?= $scope === 'department' ? ' in your department' : '' ?> already has an account. Add the employee first in <a class="hr-link" href="<?= $h(app_url('/employee/addemployee.php')) ?>">Add employee</a>.</div></section>
  <?php elseif ($mode === 'single'): ?>
  <form method="post" class="cu-layout" id="cuForm" data-step-up="create a user account">
    <?= hr_csrf_field() ?><input type="hidden" name="action" value="create">
    <div class="cu-steps">
      <section class="hr-card" aria-labelledby="cuStep1">
        <div class="cu-step-head"><span class="cu-num">1</span><div><h2 id="cuStep1">Who</h2><p>Employees without an account yet.</p></div></div>
        <div class="cu-filter">
          <label class="hr-field"><span class="sr-only">Search</span><input type="search" id="cuSearch" placeholder="Search name or employee code…" autocomplete="off"></label>
          <label class="hr-field"><span class="sr-only">Department</span><select id="cuDept"><option value="">All departments</option><?= hr_options_map($departmentsShown) ?></select></label>
        </div>
        <div class="cu-people" id="cuPeople" role="radiogroup" aria-label="Employee">
          <?php foreach ($employeeData as $person): ?>
            <label class="cu-person" data-dept="<?= $h($person['dept']) ?>" data-search="<?= $h(strtolower($person['name'] . ' ' . $person['code'] . ' ' . $person['position'])) ?>">
              <input type="radio" name="employee_id" value="<?= $h($person['id']) ?>" required <?= $form['employee_id'] === $person['id'] ? 'checked' : '' ?>>
              <span><strong><?= $h($person['name']) ?></strong><small><?= $h(implode(' · ', array_filter([$person['code'] ? '#' . $person['code'] : '', $person['position'], $person['deptName']]))) ?></small></span>
              <span><?php if ($person['dept'] !== ''): ?><span class="cu-chip"><?= $h($person['dept']) ?></span><?php endif; ?>
                <?php if ($person['email'] === ''): ?> <span class="cu-chip cu-chip-warn">No email</span><?php endif; ?></span>
            </label>
          <?php endforeach; ?>
          <div class="cu-empty" id="cuNoMatch" hidden>No employee matches.</div>
        </div>
      </section>

      <section class="hr-card" aria-labelledby="cuStep2">
        <div class="cu-step-head"><span class="cu-num">2</span><div><h2 id="cuStep2">Access</h2><p>Suggested from their department and position. Tick every role they need.</p></div></div>
        <p class="cu-sub" id="cuSuggestedLabel">Suggested</p>
        <div class="cu-roles" id="cuSuggested"><div class="cu-empty" style="grid-column:1/-1">Choose an employee first.</div></div>
        <details class="cu-more" id="cuMore">
          <summary>Show all roles</summary>
          <div class="cu-roles" id="cuAllRoles" style="margin-top:10px">
            <?php foreach ($roles as $role): ?>
              <label class="cu-role<?= $role['blocked'] ? ' is-blocked' : '' ?>" data-role="<?= $h($role['role_id']) ?>"<?= $role['blocked'] ? ' title="' . $h($role['blocked']) . '"' : '' ?>>
                <input type="checkbox" name="role_ids[]" value="<?= $h($role['role_id']) ?>" <?= in_array($role['role_id'], $form['role_ids'], true) ? 'checked' : '' ?> <?= $role['blocked'] ? 'disabled' : '' ?>>
                <span><strong><?= $h($role['name']) ?></strong><?php if ($role['needs_2fa']): ?><span class="cu-chip cu-chip-info">Needs 2FA</span><?php endif; ?>
                  <small><?= $h($role['blocked'] ?: ($role['description'] ?: '')) ?></small></span>
              </label>
            <?php endforeach; ?>
          </div>
        </details>
      </section>

      <section class="hr-card" aria-labelledby="cuStep3">
        <div class="cu-step-head"><span class="cu-num">3</span><div><h2 id="cuStep3">Sign-in</h2><p>Nobody types a password for them.</p></div></div>
        <div class="cu-fields">
          <label class="hr-field"><span>Username</span><input name="username" id="cuUsername" required maxlength="32" pattern="[a-z0-9][a-z0-9._\-]{2,31}" autocomplete="off" value="<?= $h($form['username']) ?>"><small class="hr-muted">Lowercase letters, numbers, dots or dashes.</small></label>
          <label class="hr-field"><span>Email</span><input type="email" name="email" id="cuEmail" maxlength="254" autocomplete="off" value="<?= $h($form['email']) ?>" placeholder="No email: a one-time password is given"><small class="hr-muted">From the employee record. Used to sign in and for the invite.</small></label>
        </div>
        <div class="cu-methods">
          <label class="cu-method"><input type="radio" name="method" value="invite" id="cuMethodInvite" <?= $form['method'] !== 'otp' ? 'checked' : '' ?>>
            <span><strong>Email an invite (recommended)</strong><small>They get a link to set their own password. It works once, for <?= UA_INVITE_HOURS ?> hours.</small></span></label>
          <label class="cu-method"><input type="radio" name="method" value="otp" id="cuMethodOtp" <?= $form['method'] === 'otp' ? 'checked' : '' ?>>
            <span><strong>Give a one-time password</strong><small>Shown to you once, handed over in person. Works for <?= UA_OTP_HOURS ?> hours; they must change it at first sign-in.</small></span></label>
        </div>
      </section>
    </div>

    <aside class="hr-card cu-review" aria-labelledby="cuStep4">
      <div class="cu-step-head"><span class="cu-num">4</span><div><h2 id="cuStep4">Review</h2></div></div>
      <dl>
        <div><dt>Person</dt><dd id="cuRvPerson" class="is-missing">Not chosen</dd></div>
        <div><dt>Department</dt><dd id="cuRvDept" class="is-missing">—</dd></div>
        <div><dt>Roles</dt><dd id="cuRvRoles" class="is-missing">None ticked</dd></div>
        <div><dt>Sign-in</dt><dd id="cuRvSignin" class="is-missing">—</dd></div>
      </dl>
      <p class="hr-alert hr-alert-info" id="cuRv2fa" hidden style="font-size:13px;margin:0 0 12px">A role you ticked needs an authenticator app. They will be asked to set it up at first sign-in.</p>
      <button class="ui-button ui-button-primary" type="submit" id="cuSubmit"><i data-lucide="user-plus" aria-hidden="true"></i><span>Create account</span></button>
      <p class="cu-note">You will confirm it’s you first. Their department head is notified, and it is recorded in the audit trail.</p>
    </aside>
  </form>

  <?php else: ?>
  <form method="post" class="cu-layout" id="cuBulk" data-step-up="create a user account">
    <?= hr_csrf_field() ?><input type="hidden" name="action" value="bulk">
    <div class="cu-steps">
      <section class="hr-card" aria-labelledby="cuBulk1">
        <div class="cu-step-head"><span class="cu-num">1</span><div><h2 id="cuBulk1">Who</h2><p>Tick the employees. Usernames are made from their names.</p></div></div>
        <div class="cu-filter">
          <label class="hr-field"><span class="sr-only">Search</span><input type="search" id="cuBulkSearch" placeholder="Search name or employee code…" autocomplete="off"></label>
          <label class="hr-field"><span class="sr-only">Department</span><select id="cuBulkDept"><option value="">All departments</option><?= hr_options_map($departmentsShown) ?></select></label>
        </div>
        <div class="cu-table-wrap">
          <table class="cu-bulk-table">
            <thead><tr><th><input type="checkbox" id="cuBulkAll" aria-label="Tick every employee shown"></th><th>Employee</th><th>Department · position</th><th>Sign-in</th></tr></thead>
            <tbody>
              <?php foreach ($employeeData as $person): ?>
                <tr data-dept="<?= $h($person['dept']) ?>" data-search="<?= $h(strtolower($person['name'] . ' ' . $person['code'] . ' ' . $person['position'])) ?>">
                  <td><input type="checkbox" name="employee_ids[]" value="<?= $h($person['id']) ?>" data-email="<?= $person['email'] !== '' ? '1' : '0' ?>" aria-label="<?= $h($person['name']) ?>"></td>
                  <td><strong><?= $h($person['name']) ?></strong><br><small class="hr-muted"><?= $h($person['username']) ?></small></td>
                  <td><?= $h(implode(' · ', array_filter([$person['dept'], $person['position']]))) ?></td>
                  <td><?= $person['email'] !== '' ? $h($person['email']) : '<span class="cu-chip cu-chip-warn">No email: one-time password</span>' ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </section>

      <section class="hr-card" aria-labelledby="cuBulk2">
        <div class="cu-step-head"><span class="cu-num">2</span><div><h2 id="cuBulk2">Access for all of them</h2><p>The same roles go to everyone ticked. Add more later per person in Roles.</p></div></div>
        <div class="cu-roles">
          <?php foreach ($roles as $role): ?>
            <label class="cu-role<?= $role['blocked'] ? ' is-blocked' : '' ?>"<?= $role['blocked'] ? ' title="' . $h($role['blocked']) . '"' : '' ?>>
              <input type="checkbox" name="role_ids[]" value="<?= $h($role['role_id']) ?>" <?= $role['role_id'] === $employeeRoleId ? 'checked' : '' ?> <?= $role['blocked'] ? 'disabled' : '' ?>>
              <span><strong><?= $h($role['name']) ?></strong><?php if ($role['needs_2fa']): ?><span class="cu-chip cu-chip-info">Needs 2FA</span><?php endif; ?>
                <small><?= $h($role['blocked'] ?: ($role['description'] ?: '')) ?></small></span>
            </label>
          <?php endforeach; ?>
        </div>
      </section>

      <section class="hr-card" aria-labelledby="cuBulk3">
        <div class="cu-step-head"><span class="cu-num">3</span><div><h2 id="cuBulk3">Sign-in</h2></div></div>
        <div class="cu-methods" style="margin-top:0">
          <label class="cu-method"><input type="radio" name="method" value="invite" checked>
            <span><strong>Email invites (recommended)</strong><small>Each person gets their own link. Anyone without an email gets a one-time password instead.</small></span></label>
          <label class="cu-method"><input type="radio" name="method" value="otp">
            <span><strong>One-time passwords for everyone</strong><small>Shown to you once on the next page, to hand out in person.</small></span></label>
        </div>
      </section>
    </div>
    <aside class="hr-card cu-review" aria-labelledby="cuBulk4">
      <div class="cu-step-head"><span class="cu-num">4</span><div><h2 id="cuBulk4">Review</h2></div></div>
      <dl>
        <div><dt>People</dt><dd id="cuBulkCount" class="is-missing">None ticked</dd></div>
        <div><dt>Without email</dt><dd id="cuBulkNoEmail">0</dd></div>
      </dl>
      <button class="ui-button ui-button-primary" type="submit" id="cuBulkSubmit" disabled><i data-lucide="users" aria-hidden="true"></i><span>Create accounts</span></button>
      <p class="cu-note">At most 50 at a time. You will confirm it’s you first.</p>
    </aside>
  </form>
  <?php endif; ?>
</div>

<?php hr_shell_close(); ?>
</div>

<script>
(function () {
  const people = <?= json_encode($employeeData, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
  const roles = <?= json_encode($roleData, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
  const keepRoles = <?= json_encode($form['role_ids']) ?>;

  // Copy buttons for one-time passwords and invite links.
  document.querySelectorAll('[data-copy], [data-copy-text]').forEach(button => {
    button.addEventListener('click', async () => {
      const text = button.dataset.copyText || button.parentElement.querySelector('[data-secret]').textContent;
      try { await navigator.clipboard.writeText(text); button.textContent = 'Copied'; } catch (error) { window.prompt('Copy this:', text); }
    });
  });

  function filterList(search, dept, items, empty) {
    const query = search.value.trim().toLowerCase();
    let shown = 0;
    items.forEach(item => {
      const visible = (!dept.value || item.dataset.dept === dept.value) && (!query || item.dataset.search.includes(query));
      item.hidden = !visible;
      if (visible) shown++;
    });
    if (empty) empty.hidden = shown > 0;
  }

  /* ---------- One person ---------- */
  const form = document.getElementById('cuForm');
  if (form) {
    const search = document.getElementById('cuSearch');
    const dept = document.getElementById('cuDept');
    const cards = Array.from(form.querySelectorAll('.cu-person'));
    const suggested = document.getElementById('cuSuggested');
    const allRoles = document.getElementById('cuAllRoles');
    const username = document.getElementById('cuUsername');
    const email = document.getElementById('cuEmail');
    const invite = document.getElementById('cuMethodInvite');
    const otp = document.getElementById('cuMethodOtp');
    let current = null;

    const roleBox = id => allRoles.querySelector(`input[value="${CSS.escape(id)}"]`);

    // Suggested roles are shown as cards above; they tick the same boxes as "Show all roles".
    function renderSuggested() {
      suggested.innerHTML = '';
      if (!current) {
        suggested.innerHTML = '<div class="cu-empty" style="grid-column:1/-1">Choose an employee first.</div>';
        return;
      }
      current.suggested.forEach(id => {
        const role = roles[id];
        const box = roleBox(id);
        if (!role || !box) return;
        const label = document.createElement('label');
        label.className = 'cu-role';
        const input = document.createElement('input');
        input.type = 'checkbox';
        input.checked = box.checked;
        input.setAttribute('aria-label', role.name);
        input.addEventListener('change', () => { box.checked = input.checked; update(); });
        box.addEventListener('change', () => { input.checked = box.checked; });
        const text = document.createElement('span');
        const name = document.createElement('strong');
        name.textContent = role.name;
        text.appendChild(name);
        if (role.needs2fa) { const chip = document.createElement('span'); chip.className = 'cu-chip cu-chip-info'; chip.textContent = 'Needs 2FA'; text.appendChild(chip); }
        const description = document.createElement('small');
        description.textContent = role.description;
        text.appendChild(description);
        label.append(input, text);
        suggested.appendChild(label);
      });
    }

    function choose(id, fresh) {
      current = people[id] || null;
      if (!current) return;
      if (fresh) {
        allRoles.querySelectorAll('input[type="checkbox"]').forEach(box => { box.checked = false; });
        // The best match and "Employee" start ticked; the others are offered.
        const first = current.suggested[0];
        [first, <?= json_encode($employeeRoleId) ?>].forEach(roleId => { const box = roleId && roleBox(roleId); if (box && !box.disabled) box.checked = true; });
        username.value = current.username;
        email.value = current.email;
      }
      renderSuggested();
      update();
    }

    function update() {
      const hasEmail = email.value.trim() !== '';
      invite.disabled = !hasEmail;
      if (!hasEmail) otp.checked = true;
      const ticked = Array.from(allRoles.querySelectorAll('input:checked')).map(box => roles[box.value]).filter(Boolean);
      const set = (id, text, missing) => { const el = document.getElementById(id); el.textContent = text; el.classList.toggle('is-missing', missing); };
      set('cuRvPerson', current ? `${current.name}${current.code ? ' · #' + current.code : ''}` : 'Not chosen', !current);
      set('cuRvDept', current ? [current.deptName || current.dept, current.position].filter(Boolean).join(' · ') || '—' : '—', !current);
      set('cuRvRoles', ticked.length ? ticked.map(role => role.name).join(', ') : 'None ticked', !ticked.length);
      set('cuRvSignin', current ? `${username.value || '(no username)'} · ${otp.checked ? 'one-time password' : 'invite to ' + email.value}` : '—', !current);
      document.getElementById('cuRv2fa').hidden = !ticked.some(role => role.needs2fa);
      document.getElementById('cuSubmit').disabled = !current || !ticked.length;
    }

    cards.forEach(card => card.querySelector('input').addEventListener('change', event => choose(event.target.value, true)));
    [search, dept].forEach(input => input.addEventListener('input', () => filterList(search, dept, cards, document.getElementById('cuNoMatch'))));
    form.addEventListener('change', event => { if (event.target.closest('#cuAllRoles') || event.target.name === 'method') update(); });
    [username, email].forEach(input => input.addEventListener('input', update));

    const checked = form.querySelector('input[name="employee_id"]:checked');
    if (checked) choose(checked.value, keepRoles.length === 0);
    else update();
  }

  /* ---------- Several people ---------- */
  const bulk = document.getElementById('cuBulk');
  if (bulk) {
    const rows = Array.from(bulk.querySelectorAll('tbody tr'));
    const search = document.getElementById('cuBulkSearch');
    const dept = document.getElementById('cuBulkDept');
    const all = document.getElementById('cuBulkAll');
    function count() {
      const ticked = rows.map(row => row.querySelector('input')).filter(box => box.checked);
      const countEl = document.getElementById('cuBulkCount');
      countEl.textContent = ticked.length ? `${ticked.length} ${ticked.length === 1 ? 'person' : 'people'}` : 'None ticked';
      countEl.classList.toggle('is-missing', !ticked.length);
      document.getElementById('cuBulkNoEmail').textContent = String(ticked.filter(box => box.dataset.email === '0').length);
      const roleTicked = bulk.querySelector('input[name="role_ids[]"]:checked');
      document.getElementById('cuBulkSubmit').disabled = !ticked.length || !roleTicked || ticked.length > 50;
      document.querySelector('#cuBulkSubmit span').textContent = ticked.length ? `Create ${ticked.length} account${ticked.length === 1 ? '' : 's'}` : 'Create accounts';
    }
    all.addEventListener('change', () => { rows.forEach(row => { if (!row.hidden) row.querySelector('input').checked = all.checked; }); count(); });
    [search, dept].forEach(input => input.addEventListener('input', () => { filterList(search, dept, rows, null); all.checked = false; }));
    bulk.addEventListener('change', count);
    count();
  }
  if (window.lucide && lucide.createIcons) lucide.createIcons();
})();
</script>
</body>
</html>
