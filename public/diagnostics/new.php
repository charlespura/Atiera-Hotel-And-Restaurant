<?php
/**
 * HR4 Diagnostic Scheduling: the New Scheduling Form. The employee picks a clinic and a date; name, age,
 * gender, position, cost center, mobile number and email come from their employee profile.
 * With ?id= it edits the employee's own Returned request and resubmits it for approval.
 */
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/diagnostics.php';
hr_require('diagnostic.request');

$me = hr_me();
$profile = diag_profile($me['employee_id']);
$editing = null;
if (hr_in('id') !== '') {
    $editing = diag_request(hr_in('id'));
    if (!$editing || !diag_is_mine($editing) || $editing['status'] !== DIAG_RETURNED) {
        hr_flash('warning', 'Only your own returned request can be edited.');
        hr_redirect(app_url('/diagnostics/requests.php'));
    }
}
$open = $profile && !$editing
    ? hr_one(
        'SELECT request_id, ref_no, status FROM diag_requests WHERE employee_id = ? AND status IN (?, ?, ?, ?) ORDER BY created_at DESC LIMIT 1',
        [$profile['employee_id'], ...DIAG_OPEN_STATUSES]
    )
    : null;
$branches = hr_all('SELECT branch_id, code, name, region, email, address FROM diag_branches WHERE is_active = 1 ORDER BY name');
$branchLabel = static fn (array $b) => $b['name'] . ' (' . $b['code'] . ')';

if (hr_is_post()) {
    hr_csrf_check();
    $today = date('Y-m-d');
    try {
        if (!$profile) {
            throw new RuntimeException('Your account is not linked to an employee record. Please contact HR.');
        }
        if ($profile['missing']) {
            throw new RuntimeException('Your profile is missing: ' . implode(', ', $profile['missing']) . '. Ask HR to update it first.');
        }
        if ($open) {
            throw new RuntimeException('You already have a check-up request in progress (' . $open['ref_no'] . ', ' . $open['status'] . ').');
        }
        // The branch box accepts "Name (CODE)" from the list, the code alone, or the exact name.
        $typed = hr_in('branch');
        $code = preg_match('/\(([^()]+)\)\s*$/', $typed, $match) ? $match[1] : $typed;
        $branch = hr_one('SELECT * FROM diag_branches WHERE is_active = 1 AND (code = ? OR name = ?) LIMIT 1', [$code, $typed]);
        $date = hr_date_in('schedule_date');
        $mobile = mb_substr(hr_in('mobile'), 0, 32);
        $email = mb_substr(strtolower(hr_in('email')), 0, 160);
        if (!$branch) {
            throw new RuntimeException('Choose a diagnostic center from the list.');
        }
        if (!$date || $date < $today) {
            throw new RuntimeException('Choose a schedule date from today onwards. Past dates cannot be booked.');
        }
        if ($date > date('Y-m-d', strtotime('+1 year'))) {
            throw new RuntimeException('Book within the next 12 months.');
        }
        if (!preg_match('/^[0-9+()\s-]{7,20}$/', $mobile)) {
            throw new RuntimeException('Enter a valid mobile number, e.g. 0917 555 0192.');
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('Enter a valid email address.');
        }
        $values = [$profile['department_id'], $branch['branch_id'], $date, $profile['patient_name'], $profile['age'], $profile['gender'],
                   $profile['position_title'], $profile['cost_center'], $mobile, $email];
        if ($editing) {
            $id = $editing['request_id'];
            if (!hr_exec('UPDATE diag_requests SET department_id = ?, branch_id = ?, schedule_date = ?, patient_name = ?, age = ?, gender = ?, position_title = ?,
                                  cost_center = ?, mobile = ?, email = ?, status = ?, proposed_date = NULL, package_id = NULL, referral_file = NULL,
                                  referral_sent_to = NULL, signatory_name = NULL, approved_by = NULL, approved_at = NULL, endorsed_by = NULL, endorsed_at = NULL
                            WHERE request_id = ? AND status = ?', [...$values, DIAG_FOR_APPROVAL, $id, DIAG_RETURNED])) {
                throw new RuntimeException('This request is no longer returned to you. Refresh and check its status.');
            }
            if ($editing['referral_file']) {
                @unlink(hr_private_path($editing['referral_file']));
            }
            $ref = $editing['ref_no'];
            diag_log($id, 'Resubmitted', 'Resubmitted by the employee: ' . $branch['name'] . ' on ' . $date . '.');
        } else {
            $id = hr_uuid();
            $ref = hr_tx(static function (mysqli $db) use ($id, $values, $profile, $me): string {
                hr_exec(
                    'INSERT INTO diag_requests (request_id, department_id, branch_id, schedule_date, patient_name, age, gender, position_title, cost_center,
                                                    mobile, email, employee_id, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                    [$id, ...$values, $profile['employee_id'], $me['user_id']]
                );
                $ref = diag_ref_no((int) $db->insert_id, $profile['department_code']);
                hr_exec('UPDATE diag_requests SET ref_no = ? WHERE request_id = ?', [$ref, $id]);
                return $ref;
            });
            diag_log($id, 'Submitted', null);
        }
        hr_notify_permission(
            'diagnostic.approve',
            $profile['department_id'],
            'diag_requests',
            $id,
            $editing ? 'Check-up request resubmitted' : 'New check-up request',
            $profile['patient_name'] . ' (' . $profile['position_title'] . ') requested a check-up at ' . $branch['name'] . ' on ' . hr_date($date) . ' · ' . $ref . '.'
        );
        hr_audit(
            $editing ? 'diagnostics.request.resubmit' : 'diagnostics.request.submit',
            ['ref_no' => $ref, 'branch' => $branch['name'], 'schedule_date' => $date]
        );
        hr_flash('success', ($editing ? 'Request resubmitted' : 'Request submitted') . ': ' . $ref . '. HR will review it; you will be notified.');
        hr_redirect(app_url('/diagnostics/requests.php') . '?id=' . rawurlencode($id));
    } catch (RuntimeException $error) {
        hr_flash('danger', $error->getMessage());
        $_SESSION['diag_form'] = ['branch' => hr_in('branch'), 'schedule_date' => hr_in('schedule_date'), 'mobile' => hr_in('mobile'), 'email' => hr_in('email')];
        hr_redirect(hr_self($editing ? ['id' => $editing['request_id']] : []));
    }
}

// Values to show: what was just typed (after an error), the returned request, or the profile.
$old = $_SESSION['diag_form'] ?? [];
unset($_SESSION['diag_form']);
$currentBranch = $editing ? hr_one('SELECT code, name FROM diag_branches WHERE branch_id = ?', [$editing['branch_id']]) : null;
$form = [
    'branch' => $old['branch'] ?? ($currentBranch ? $branchLabel($currentBranch) : ''),
    'schedule_date' => $old['schedule_date'] ?? ($editing ? (($editing['proposed_date'] ?: $editing['schedule_date']) >= date('Y-m-d') ? ($editing['proposed_date'] ?: $editing['schedule_date']) : '') : ''),
    'mobile' => $old['mobile'] ?? ($editing['mobile'] ?? $profile['mobile'] ?? ''),
    'email' => $old['email'] ?? ($editing['email'] ?? $profile['email'] ?? ''),
];
$package = $profile ? diag_package_for_tier($profile['tier']) : null;
$blocked = !$profile || $profile['missing'] || $open || !$branches;
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head($editing ? 'Edit request ' . $editing['ref_no'] : 'New scheduling form'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Digital Diagnostic Scheduling', 'diagnostics'); ?>

<section class="hr-card">
  <div class="dg-head">
    <div class="hr-card-title" style="margin:0"><?= $editing ? 'Edit and resubmit ' . hr_e($editing['ref_no']) : 'New digital diagnostic scheduling request' ?></div>
    <a class="ui-button ui-button-secondary" href="<?= hr_e(app_url('/diagnostics/requests.php') . ($editing ? '?id=' . rawurlencode($editing['request_id']) : '')) ?>"><i data-lucide="arrow-left" class="w-4 h-4"></i> Back to list</a>
  </div>

  <?php if (!$profile): ?>
    <div class="hr-alert hr-alert-warning">Your account is not linked to an employee record, so the form cannot fill in your details. Please contact HR.</div>
  <?php elseif ($open): ?>
    <div class="hr-alert hr-alert-info">You already have a check-up request in progress:
      <a class="hr-link" href="<?= hr_e(app_url('/diagnostics/requests.php') . '?id=' . rawurlencode($open['request_id'])) ?>"><?= hr_e($open['ref_no']) ?></a> (<?= hr_e($open['status']) ?>).
      You can file a new one once it is completed or cancelled.</div>
  <?php elseif ($profile['missing']): ?>
    <div class="hr-alert hr-alert-warning">Your employee profile is missing: <strong><?= hr_e(implode(', ', $profile['missing'])) ?></strong>.
      The referral slip needs these, so ask HR to update your profile (or send a request in Self-Service → Profile requests).</div>
  <?php elseif (!$branches): ?>
    <div class="hr-alert hr-alert-warning">No diagnostic centers are set up yet. Please ask HR to add one in Clinic setup.</div>
  <?php endif; ?>
  <?php if ($editing && $editing['latest_note']): ?>
    <div class="hr-alert hr-alert-warning"><strong>HR remarks:</strong> <?= hr_e($editing['latest_note']) ?></div>
  <?php endif; ?>

  <?php if ($profile): ?>
  <form method="post" class="hr-form dg-form" id="dg-schedule-form" onsubmit="return confirm('Submit this check-up request to HR?')"><?= hr_csrf_field() ?>
    <?php if ($editing): ?><input type="hidden" name="id" value="<?= hr_e($editing['request_id']) ?>"><?php endif; ?>
    <div class="hr-form-row">
      <label class="hr-field"><span>Branch / location *</span>
        <input name="branch" list="dg-branches" required autocomplete="off" placeholder="Select or type a diagnostic branch…" value="<?= hr_e($form['branch']) ?>" <?= $blocked ? 'disabled' : '' ?>>
        <datalist id="dg-branches"><?php foreach ($branches as $b): ?><option value="<?= hr_e($branchLabel($b)) ?>"><?= hr_e($b['region']) ?></option><?php endforeach; ?></datalist>
        <small class="hr-muted" id="dg-branch-hint">Select from the active configured branches or type a branch name.</small></label>
      <label class="hr-field"><span>Date of schedule *</span>
        <input type="date" name="schedule_date" required min="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d', strtotime('+1 year')) ?>" value="<?= hr_e($form['schedule_date']) ?>" <?= $blocked ? 'disabled' : '' ?>>
        <?php if ($editing && $editing['proposed_date']): ?><small class="hr-muted">The clinic proposed <?= hr_e(hr_date($editing['proposed_date'])) ?>.</small><?php endif; ?></label>
    </div>
    <div class="hr-form-row dg-form-3">
      <label class="hr-field"><span>Patient name</span><input value="<?= hr_e($profile['patient_name']) ?>" readonly></label>
      <label class="hr-field"><span>Age</span><input value="<?= $profile['age'] !== null ? (int) $profile['age'] : '' ?>" readonly placeholder="No date of birth"></label>
      <label class="hr-field"><span>Gender</span><input value="<?= hr_e($profile['gender']) ?>" readonly placeholder="Not set"></label>
    </div>
    <div class="hr-form-row">
      <label class="hr-field"><span>Position</span><input value="<?= hr_e($profile['position_title']) ?>" readonly placeholder="Not set"></label>
      <label class="hr-field"><span>Cost center <span class="hr-badge hr-badge-info">Auto-filled</span></span><input value="<?= hr_e($profile['cost_center']) ?>" readonly placeholder="No department"></label>
    </div>
    <div class="hr-form-row">
      <label class="hr-field"><span>Mobile number *</span><input name="mobile" type="tel" required maxlength="20" value="<?= hr_e($form['mobile']) ?>" placeholder="0917 555 0192" <?= $blocked ? 'disabled' : '' ?>></label>
      <label class="hr-field"><span>Email address *</span><input name="email" type="email" required maxlength="160" value="<?= hr_e($form['email']) ?>" <?= $blocked ? 'disabled' : '' ?>></label>
    </div>
    <p class="hr-muted dg-note">Name, age, gender, position and cost center come from your employee profile.
      <?php if ($package): ?>Your position gets <strong><?= hr_e($package['name']) ?></strong>; HR confirms the package when approving.<?php endif; ?></p>
    <div class="hr-actions dg-form-actions">
      <button type="button" class="ui-button ui-button-secondary" id="dg-discard" <?= $blocked ? 'disabled' : '' ?>>Discard</button>
      <button type="submit" class="ui-button ui-button-primary" <?= $blocked ? 'disabled' : '' ?>><i data-lucide="send" class="w-4 h-4"></i> <?= $editing ? 'Resubmit request' : 'Submit request' ?></button>
    </div>
  </form>
  <?php endif; ?>
</section>

<?php if ($profile && !$blocked): ?>
<script>
(function () {
  var form = document.getElementById('dg-schedule-form');
  var branches = <?= json_encode(array_map(static fn ($b) => ['label' => $branchLabel($b), 'code' => $b['code'], 'email' => $b['email'], 'address' => $b['address']], $branches), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
  var input = form.querySelector('[name="branch"]');
  var hint = document.getElementById('dg-branch-hint');
  var defaultHint = hint.textContent;
  function showBranch() {
    var match = branches.find(function (b) { return b.label === input.value || b.code === input.value.trim().toUpperCase(); });
    hint.textContent = match ? '✓ Configured branch (' + match.code + ') · ' + match.address + ' · Auto-referral email: ' + match.email : defaultHint;
    hint.classList.toggle('dg-ok', !!match);
  }
  input.addEventListener('input', showBranch);
  showBranch();
  // Discard: clears what was typed (asks first when something was entered) and goes back to the list.
  var initial = new FormData(form);
  document.getElementById('dg-discard').addEventListener('click', function () {
    var changed = Array.from(new FormData(form).entries()).some(function (pair) { return pair[0] !== '_token' && initial.get(pair[0]) !== pair[1]; });
    var typed = input.value !== '' || form.querySelector('[name="schedule_date"]').value !== '';
    if ((changed || typed) && !confirm('Discard this form? Everything you entered will be cleared.')) { return; }
    form.reset();
    input.value = '';
    form.querySelector('[name="schedule_date"]').value = '';
    showBranch();
    window.location.href = <?= json_encode(app_url('/diagnostics/requests.php')) ?>;
  });
})();
</script>
<?php endif; ?>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
