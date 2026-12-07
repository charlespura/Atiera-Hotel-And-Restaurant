<?php
/**
 * hr4/diagnostics/setup.php, drawn by app/Http/Controllers/Hr4/Diagnostics/SetupController.php.
 *
 * Values from the controller: $activeCount, $branchForm, $branches, $editing, $packages, $regions, $search, $settings, $statusFilter, $tab, $tabs, $tierHelp.
 */
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Diagnostic clinic setup'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Digital Diagnostic Scheduling', 'diagnostics'); ?>

<nav class="hr-pills" aria-label="Setup sections">
  <?php foreach ($tabs as $key => $label): ?>
    <a class="hr-pill<?= $key === $tab ? ' is-active' : '' ?>" href="<?= hr_e(hr_self(['tab' => $key])) ?>"<?= $key === $tab ? ' aria-current="page"' : '' ?>><?= hr_e($label) ?><?= $key === 'branches' ? '<span class="hr-count">' . $activeCount . ' active</span>' : '' ?></a>
  <?php endforeach; ?>
</nav>

<?php if ($tab === 'branches'): ?>
<div class="hr-alert hr-alert-info"><strong>Live connection:</strong> any branch added, edited or set to Active here immediately updates the Branch / location list and the auto-referral email of the scheduling form.</div>
<div class="hr-split hr-split-form">
  <section class="hr-card">
    <div class="hr-card-title">Branch / location parameter setup <small>Accredited diagnostic center branches, the email that receives the referral slip, and their status</small></div>
    <form method="get" class="hr-filters" role="search" style="margin-bottom:12px"><input type="hidden" name="tab" value="branches">
      <label class="hr-field"><span>Search</span><input type="search" name="q" value="<?= hr_e($search) ?>" placeholder="Code, branch name or region…"></label>
      <label class="hr-field"><span>Status</span><select name="status" onchange="this.form.requestSubmit()"><?= hr_options_map(['' => 'All statuses', 'active' => 'Active', 'inactive' => 'Inactive'], $statusFilter) ?></select></label>
      <button class="ui-button ui-button-secondary" type="submit">Search</button>
    </form>
    <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Branch code</th><th>Branch / location name</th><th>Region / area</th><th>Branch email (auto-referral)</th><th>Contact no.</th><th>Status</th><th>Actions</th></tr></thead><tbody>
    <?php foreach ($branches as $b): ?>
      <tr><td data-label="Code"><strong><?= hr_e($b['code']) ?></strong></td>
        <td data-label="Branch"><?= hr_e($b['name']) ?><br><small class="hr-muted"><?= hr_e($b['address']) ?></small></td>
        <td data-label="Region"><?= hr_e($b['region']) ?></td><td data-label="Email"><?= hr_e($b['email']) ?></td><td data-label="Contact"><?= hr_e($b['contact_no']) ?></td>
        <td data-label="Status"><?= hr_badge($b['is_active'] ? 'Active' : 'Inactive') ?></td>
        <td data-label=""><div class="hr-inline-form">
          <a class="ui-action ui-action-edit" href="<?= hr_e(hr_self(['tab' => 'branches', 'edit' => $b['branch_id']])) ?>">Edit</a>
          <form method="post" class="hr-inline-form" onsubmit="return confirm('<?= $b['is_active'] ? 'Deactivate' : 'Activate' ?> <?= hr_e(addslashes($b['name'])) ?>?')"><?= hr_csrf_field() ?>
            <input type="hidden" name="tab" value="branches"><input type="hidden" name="branch_id" value="<?= hr_e($b['branch_id']) ?>">
            <?php if ($b['is_active']): ?><button class="ui-action ui-action-reject" name="action" value="deactivate">Deactivate</button>
            <?php else: ?><button class="ui-action ui-action-approve" name="action" value="activate">Activate</button><?php endif; ?></form></div></td></tr>
    <?php endforeach; ?>
    <?php if (!$branches) {
        echo hr_empty(7, $search !== '' || $statusFilter !== '' ? 'No branches match your search.' : 'No branches yet. Add the first diagnostic center.');
    } ?>
    </tbody></table></div>
  </section>
  <aside>
    <section class="hr-card">
      <div class="hr-card-title"><?= $editing ? 'Edit branch / location' : 'Add branch / location' ?> <small>All fields are required</small></div>
      <form method="post" class="hr-form" id="dg-branch-form"><?= hr_csrf_field() ?>
        <input type="hidden" name="tab" value="branches"><input type="hidden" name="action" value="save_branch"><input type="hidden" name="branch_id" value="<?= hr_e($editing['branch_id'] ?? '') ?>">
        <div class="hr-form-row">
          <label class="hr-field"><span>Branch code *</span><input name="code" required maxlength="20" pattern="[A-Za-z0-9][A-Za-z0-9-]*" placeholder="e.g. CF-CUBAO" value="<?= hr_e($branchForm['code'] ?? '') ?>"></label>
          <label class="hr-field"><span>Status *</span><select name="is_active"><?= hr_options_map(['1' => 'Active', '0' => 'Inactive'], (string) ($branchForm['is_active'] ?? '1')) ?></select></label>
        </div>
        <label class="hr-field"><span>Branch / location name *</span><input name="name" required maxlength="120" placeholder="e.g. CareFirst Diagnostics - Cubao" value="<?= hr_e($branchForm['name'] ?? '') ?>"></label>
        <label class="hr-field"><span>Region / area *</span><input name="region" required maxlength="80" list="dg-regions" placeholder="e.g. NCR - Quezon City" value="<?= hr_e($branchForm['region'] ?? '') ?>">
          <datalist id="dg-regions"><?php foreach ($regions as $r): ?><option value="<?= hr_e($r['region']) ?>"><?php endforeach; ?></datalist></label>
        <label class="hr-field"><span>Branch contact no. *</span><input name="contact_no" required maxlength="40" placeholder="(02) 8XXX-XXXX" value="<?= hr_e($branchForm['contact_no'] ?? '') ?>"></label>
        <label class="hr-field"><span>Branch recipient email (for auto-referral) *</span><input type="email" name="email" required maxlength="160" placeholder="branch.referrals@clinic.example" value="<?= hr_e($branchForm['email'] ?? '') ?>"></label>
        <label class="hr-field"><span>Complete address / notes *</span><textarea name="address" required rows="2" maxlength="255" placeholder="Building, street, city…"><?= hr_e($branchForm['address'] ?? '') ?></textarea></label>
        <div class="hr-actions">
          <button class="ui-button ui-button-primary" type="submit" onclick="return confirm('Save this branch?')"><i data-lucide="save" class="w-4 h-4"></i> Save parameter</button>
          <button class="ui-button ui-button-secondary" type="button" id="dg-branch-cancel">Cancel</button>
        </div>
      </form>
    </section>
  </aside>
</div>
<script>
(function () {
  var form = document.getElementById('dg-branch-form');
  var initial = new FormData(form);
  document.getElementById('dg-branch-cancel').addEventListener('click', function () {
    var changed = Array.from(new FormData(form).entries()).some(function (pair) { return initial.get(pair[0]) !== pair[1]; });
    if (changed && !confirm('Cancel this setup? What you entered will be discarded.')) { return; }
    window.location.href = <?= json_encode(hr_self(['tab' => 'branches'])) ?>;
  });
})();
</script>

<?php elseif ($tab === 'packages'): ?>
<div class="hr-alert hr-alert-info">The system picks the package from the employee's position when HR approves (HR can still choose another). Tests are printed on the referral slip, one per line.</div>
<div class="hr-grid hr-grid-3">
  <?php foreach ($packages as $p): ?>
  <section class="hr-card">
    <div class="hr-card-title"><?= hr_e($p['name']) ?> <?= $p['is_active'] ? '' : hr_badge('Inactive') ?><small><?= hr_e($tierHelp[$p['tier']] ?? $p['tier']) ?></small></div>
    <form method="post" class="hr-form" onsubmit="return confirm('Save this package?')"><?= hr_csrf_field() ?>
      <input type="hidden" name="tab" value="packages"><input type="hidden" name="action" value="save_package"><input type="hidden" name="package_id" value="<?= hr_e($p['package_id']) ?>">
      <label class="hr-field"><span>Package name</span><input name="name" required maxlength="120" value="<?= hr_e($p['name']) ?>"></label>
      <label class="hr-field"><span>Tests (one per line)</span><textarea name="tests" rows="12" required><?= hr_e($p['tests']) ?></textarea></label>
      <label class="hr-check"><input type="checkbox" name="is_active" value="1" <?= $p['is_active'] ? 'checked' : '' ?>> Active</label>
      <div class="hr-actions"><button class="ui-button ui-button-primary" type="submit">Save package</button></div>
    </form>
  </section>
  <?php endforeach; ?>
</div>

<?php else: ?>
<form method="post" enctype="multipart/form-data" class="hr-form" onsubmit="return confirm('Save the signatories and email settings?')"><?= hr_csrf_field() ?>
  <input type="hidden" name="tab" value="signatories"><input type="hidden" name="action" value="save_signatories">
  <div class="hr-grid hr-grid-2">
    <section class="hr-card">
      <div class="hr-card-title">Referral slip signatory <small>Signs every referral slip (normally the HR Manager)</small></div>
      <label class="hr-field"><span>Signatory</span><select name="signatory_employee"><?= hr_employee_options(null, $settings['signatory_employee']) ?></select></label>
      <label class="hr-field"><span>E-signature (PNG or JPG, transparent PNG looks best)</span><input type="file" name="signature" accept=".png,.jpg,.jpeg"></label>
      <?php if (diag_signature_path($settings['signatory_signature'])): ?><img class="dg-signature" src="<?= hr_e(app_url('/hr4/diagnostics/file.php') . '?sig=main') ?>" alt="Current signature"><?php else: ?><p class="hr-muted">No signature uploaded yet: slips show a blank signature line.</p><?php endif; ?>
    </section>
    <section class="hr-card">
      <div class="hr-card-title">Alternate signatory <small>Signs instead when the signatory is the patient (a higher-ranking official)</small></div>
      <div class="hr-form-row">
        <label class="hr-field"><span>Name</span><input name="alt_signatory_name" maxlength="120" value="<?= hr_e($settings['alt_signatory_name']) ?>"></label>
        <label class="hr-field"><span>Title</span><input name="alt_signatory_title" maxlength="160" value="<?= hr_e($settings['alt_signatory_title']) ?>"></label>
      </div>
      <label class="hr-field"><span>E-signature (PNG or JPG)</span><input type="file" name="alt_signature" accept=".png,.jpg,.jpeg"></label>
      <?php if (diag_signature_path($settings['alt_signature'])): ?><img class="dg-signature" src="<?= hr_e(app_url('/hr4/diagnostics/file.php') . '?sig=alt') ?>" alt="Current alternate signature"><?php endif; ?>
    </section>
    <section class="hr-card">
      <div class="hr-card-title">Referral email <small>The clinic branch email always receives it; the employee is always copied</small></div>
      <label class="hr-field"><span>HR copies (CC) *</span><input name="cc_emails" required maxlength="255" value="<?= hr_e($settings['cc_emails']) ?>" placeholder="hr.benefits@atiera.example"><small class="hr-muted">Separate several addresses with commas.</small></label>
      <label class="hr-field"><span>Clinic corporate inbox (optional)</span><input name="clinic_inbox" maxlength="255" value="<?= hr_e($settings['clinic_inbox']) ?>" placeholder="corporate.endorsement@clinic.example"><small class="hr-muted">Also receives every referral, e.g. the clinic's central endorsement desk.</small></label>
    </section>
    <section class="hr-card">
      <div class="hr-card-title">Billing</div>
      <label class="hr-field"><span>Bill to (company name on the slip and email)</span><input name="bill_to" maxlength="160" value="<?= hr_e($settings['bill_to']) ?>"></label>
    </section>
  </div>
  <div class="hr-actions" style="margin-top:16px"><button class="ui-button ui-button-primary" type="submit"><i data-lucide="save" class="w-4 h-4"></i> Save settings</button></div>
</form>
<?php endif; ?>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
