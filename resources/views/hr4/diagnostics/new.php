<?php
/**
 * hr4/diagnostics/new.php, drawn by app/Http/Controllers/Hr4/Diagnostics/NewController.php.
 *
 * Values from the controller: $blocked, $branchLabel, $branches, $editing, $form, $open, $package, $profile.
 */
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
    <a class="ui-button ui-button-secondary" href="<?= hr_e(app_url('/hr4/diagnostics/requests.php') . ($editing ? '?id=' . rawurlencode($editing['request_id']) : '')) ?>"><i data-lucide="arrow-left" class="w-4 h-4"></i> Back to list</a>
  </div>

  <?php if (!$profile): ?>
    <div class="hr-alert hr-alert-warning">Your account is not linked to an employee record, so the form cannot fill in your details. Please contact HR.</div>
  <?php elseif ($open): ?>
    <div class="hr-alert hr-alert-info">You already have a check-up request in progress:
      <a class="hr-link" href="<?= hr_e(app_url('/hr4/diagnostics/requests.php') . '?id=' . rawurlencode($open['request_id'])) ?>"><?= hr_e($open['ref_no']) ?></a> (<?= hr_e($open['status']) ?>).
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
    window.location.href = <?= json_encode(app_url('/hr4/diagnostics/requests.php')) ?>;
  });
})();
</script>
<?php endif; ?>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
