<?php
/**
 * hr4/diagnostics/requests.php, drawn by app/Http/Controllers/Hr4/Diagnostics/RequestsController.php.
 *
 * Values from the controller: $autoPackage, $branches, $canApprove, $canBill, $canRequest, $counts, $events, $mine, $packages, $profile, $receipt, $rows, $search, $status, $step, $view.
 */
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head($view ? 'Request ' . $view['ref_no'] : 'Diagnostic scheduling'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Digital Diagnostic Scheduling', 'diagnostics'); ?>

<?php if ($view): ?>
<div class="dg-head">
  <div>
    <h3 class="dg-title">Request details: <span><?= hr_e($view['ref_no']) ?></span></h3>
    <?= hr_badge($view['status']) ?>
  </div>
  <a class="ui-button ui-button-secondary" href="<?= hr_e(hr_self()) ?>"><i data-lucide="arrow-left" class="w-4 h-4"></i> Back to list</a>
</div>

<?php if ($receipt): ?>
<section class="hr-card dg-receipt" role="status" id="dg-receipt">
  <div class="dg-receipt-icon"><i data-lucide="circle-check-big"></i></div>
  <div class="dg-receipt-body">
    <strong><?= hr_e($receipt['title']) ?></strong>
    <div class="dg-receipt-ref">Request ID: <code><?= hr_e($view['ref_no']) ?></code>
      <button type="button" class="ui-button ui-button-secondary dg-copy" onclick="navigator.clipboard && navigator.clipboard.writeText(<?= hr_e(json_encode($view['ref_no'])) ?>); this.textContent = 'Copied';">Copy</button></div>
    <ul>
      <li><?= hr_e($receipt['line']) ?></li>
      <li><?= $receipt['sent'] ? 'Confirmation email sent to' : 'Email not sent (see the message above); it was meant for' ?>: <?= hr_e(implode(', ', $receipt['to']) ?: '—') ?></li>
      <?php if ($receipt['cc']): ?><li>CC: <?= hr_e(implode(', ', $receipt['cc'])) ?></li><?php endif; ?>
    </ul>
  </div>
  <button type="button" class="ui-button ui-button-secondary" onclick="document.getElementById('dg-receipt').remove()">Close</button>
</section>
<?php endif; ?>

<ol class="dg-steps" aria-label="Request progress">
  <?php foreach (DIAG_STEPS as $index => $label):
      $number = $index + 1;
      $state = $number < $step ? 'is-done' : ($number === $step ? ($view['status'] === DIAG_RETURNED ? 'is-returned' : ($view['status'] === DIAG_CANCELLED ? 'is-cancelled' : 'is-current')) : '');
      if ($number === 5 && $view['status'] === DIAG_BILLED) {
          $state = 'is-done';
      } ?>
    <li class="dg-step <?= $state ?>"<?= $number === $step ? ' aria-current="step"' : '' ?>>
      <span class="dg-dot"><?= $state === 'is-done' ? '✓' : $number ?></span><span><?= $number ?>. <?= hr_e($label) ?></span>
    </li>
  <?php endforeach; ?>
</ol>

<?php if ($view['latest_note']): ?>
  <div class="hr-alert hr-alert-warning"><strong>Latest remarks / audit note:</strong> <?= hr_e($view['latest_note']) ?></div>
<?php endif; ?>

<section class="hr-card">
  <dl class="dg-facts">
    <div><dt>Patient name, age &amp; gender</dt><dd><?= hr_e($view['patient_name']) ?> (<?= (int) $view['age'] ?> yrs old / <?= hr_e($view['gender']) ?>)</dd></div>
    <div><dt>Position</dt><dd><?= hr_e($view['position_title']) ?></dd></div>
    <div><dt>Cost center</dt><dd><?= hr_e($view['cost_center']) ?></dd></div>
    <div><dt>Diagnostic center branch</dt><dd><?= hr_e($view['branch_name']) ?> <small class="hr-muted">(<?= hr_e($view['branch_code']) ?>)</small></dd></div>
    <div><dt>Requested schedule date</dt><dd><?= hr_e($view['schedule_date']) ?> <small class="hr-muted"><?= hr_e(date('l', strtotime($view['schedule_date']))) ?></small></dd></div>
    <div><dt>Contact details</dt><dd><?= hr_e($view['mobile']) ?> | <?= hr_e($view['email']) ?></dd></div>
    <div><dt>Package</dt><dd><?= $view['package_name'] ? hr_e($view['package_name'])
        : ($autoPackage ? 'Assigned on approval: <strong>' . hr_e($autoPackage['name']) . '</strong> <small class="hr-muted">(' . hr_e($profile['tier']) . ' level)</small>' : 'Assigned on approval') ?></dd></div>
    <div><dt>Filed</dt><dd><?= hr_datetime($view['created_at']) ?></dd></div>
    <div class="dg-wide"><dt>Referral slip &amp; auto-email target</dt><dd>
      <?php if (!in_array($view['status'], [DIAG_FOR_APPROVAL, DIAG_RETURNED, DIAG_CANCELLED], true)): ?>
        <?php if ($view['referral_file']): ?>
          <a class="dg-file" href="<?= hr_e(diag_file_url($view, 'referral')) ?>" target="_blank" rel="noopener" data-native-navigation><i data-lucide="file-text" class="w-4 h-4"></i> REF-<?= hr_e($view['ref_no']) ?>.pdf</a> →
        <?php else: ?>REF-<?= hr_e($view['ref_no']) ?>.pdf <small class="hr-muted">(sample record: no file kept)</small> →<?php endif; ?>
        Sent to <?= hr_e($view['referral_sent_to'] ?: $view['branch_email']) ?> <small class="hr-muted">· signed by <?= hr_e($view['signatory_name']) ?></small>
      <?php else: ?>
        Pending approval <span class="hr-muted">(Target: <?= hr_e($view['branch_email']) ?>)</span>
      <?php endif; ?>
    </dd></div>
  </dl>
</section>

<?php /* ---------- Step 1: HR review ---------- */ ?>
<?php if ($view['status'] === DIAG_FOR_APPROVAL && $canApprove): ?>
<section class="hr-card dg-panel">
  <div class="hr-card-title"><span class="dg-ct"><i data-lucide="badge-check" class="w-4 h-4"></i> Approver review</span></div>
  <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="request_id" value="<?= hr_e($view['request_id']) ?>">
    <label class="hr-field"><span>Package on the referral slip</span>
      <select name="package_id"><?php foreach ($packages as $package): ?>
        <option value="<?= hr_e($package['package_id']) ?>"<?= ($autoPackage['package_id'] ?? '') === $package['package_id'] ? ' selected' : '' ?>><?= hr_e($package['name']) ?><?= ($autoPackage['package_id'] ?? '') === $package['package_id'] ? ' (automatic for this position)' : '' ?></option>
      <?php endforeach; ?></select></label>
    <label class="hr-field"><span>Remarks <small class="hr-muted">(required if returning to the requestor)</small></span>
      <textarea name="remarks" rows="2" maxlength="500" placeholder="Approval notes or reason for return…"></textarea></label>
    <div class="hr-actions">
      <button class="ui-button ui-button-primary" name="action" value="approve" onclick="return confirm('Approve this request? The referral slip will be generated and emailed to <?= hr_e(addslashes($view['branch_name'])) ?>.')"><i data-lucide="check" class="w-4 h-4"></i> Approve &amp; auto-generate referral slip</button>
      <button class="ui-button ui-button-danger" name="action" value="return" onclick="return confirm('Return this request to the employee with your remarks?')"><i data-lucide="undo-2" class="w-4 h-4"></i> Return to requestor</button>
    </div>
  </form>
</section>
<?php elseif ($view['status'] === DIAG_FOR_APPROVAL && $mine): ?>
  <div class="hr-alert hr-alert-info">Your request is waiting for HR approval. You will get a notification when it is approved or returned.</div>
<?php endif; ?>

<?php /* ---------- Returned: the employee edits and resubmits, or cancels ---------- */ ?>
<?php if ($view['status'] === DIAG_RETURNED && $mine): ?>
<section class="hr-card dg-panel">
  <div class="hr-card-title"><span class="dg-ct"><i data-lucide="undo-2" class="w-4 h-4"></i> Returned to you</span></div>
  <p><?= $view['proposed_date'] ? 'The clinic proposed a new date: <strong>' . hr_e(hr_date($view['proposed_date'])) . '</strong>. Open the form to confirm it (or choose another date) and resubmit.'
      : 'HR sent this request back. Read the remarks above, fix the form and resubmit, or cancel the request.' ?></p>
  <div class="hr-actions">
    <a class="ui-button ui-button-primary" data-ui-action="edit" href="<?= hr_e(app_url('/hr4/diagnostics/new.php') . '?id=' . rawurlencode($view['request_id'])) ?>"><i data-lucide="pencil" class="w-4 h-4"></i> Edit scheduling form</a>
    <form method="post" class="hr-inline-form" onsubmit="return confirm('Cancel this request? You can file a new one later.')"><?= hr_csrf_field() ?>
      <input type="hidden" name="request_id" value="<?= hr_e($view['request_id']) ?>"><button class="ui-button ui-button-danger" name="action" value="cancel">Cancel request</button></form>
  </div>
</section>
<?php endif; ?>

<?php /* ---------- Step 2 → 3: the clinic's answer ---------- */ ?>
<?php if ($view['status'] === DIAG_PENDING && $canApprove): ?>
<section class="hr-card dg-panel dg-panel-warm">
  <div class="hr-card-title"><span class="dg-ct"><i data-lucide="mail-check" class="w-4 h-4"></i> Diagnostic center confirmation</span></div>
  <p>Referral slip has been auto-emailed to <strong><?= hr_e($view['referral_sent_to'] ?: $view['branch_email']) ?></strong> (patient &amp; HR CC'd).
     Select the diagnostic center's confirmation, reschedule, or branch transfer action:</p>
  <form method="post" class="hr-actions" onsubmit="return confirm('Confirm that <?= hr_e(addslashes($view['branch_name'])) ?> accepted the schedule on <?= hr_e($view['schedule_date']) ?>?')"><?= hr_csrf_field() ?>
    <input type="hidden" name="request_id" value="<?= hr_e($view['request_id']) ?>">
    <button class="ui-button ui-button-primary" name="action" value="confirm"><i data-lucide="check-check" class="w-4 h-4"></i> Confirm endorsement</button>
  </form>

  <details class="dg-more">
    <summary class="ui-button ui-button-secondary"><i data-lucide="calendar-clock" class="w-4 h-4"></i> Reschedule date</summary>
    <form method="post" class="hr-form dg-subform" onsubmit="return confirm('Apply the new schedule date?')"><?= hr_csrf_field() ?>
      <input type="hidden" name="request_id" value="<?= hr_e($view['request_id']) ?>"><input type="hidden" name="action" value="reschedule">
      <div class="hr-form-row">
        <label class="hr-field"><span>New proposed / confirmed date *</span><input type="date" name="new_date" required min="<?= date('Y-m-d') ?>"></label>
        <label class="hr-field"><span>Update mode</span><select name="mode">
          <option value="direct">Direct update &amp; confirm endorsement</option>
          <option value="return">Return to patient for confirmation</option></select></label>
      </div>
      <label class="hr-field"><span>Reason / diagnostic center notes *</span><input name="reason" required maxlength="300" placeholder="e.g. Slot full on the requested date; moved to the next available schedule"></label>
      <div class="hr-actions"><button class="ui-button ui-button-primary" type="submit">Apply new schedule date</button></div>
    </form>
  </details>

  <details class="dg-more">
    <summary class="ui-button ui-button-secondary"><i data-lucide="map-pin" class="w-4 h-4"></i> Change diagnostic center</summary>
    <form method="post" class="hr-form dg-subform" onsubmit="return confirm('Move this check-up to the selected clinic and re-send the referral slip?')"><?= hr_csrf_field() ?>
      <input type="hidden" name="request_id" value="<?= hr_e($view['request_id']) ?>"><input type="hidden" name="action" value="change_branch">
      <div class="hr-form-row">
        <label class="hr-field"><span>New diagnostic center branch *</span><select name="branch_id" required>
          <option value="">Select a clinic…</option>
          <?php foreach ($branches as $branch): ?><option value="<?= hr_e($branch['branch_id']) ?>"><?= hr_e($branch['name']) ?> (<?= hr_e($branch['code']) ?>)</option><?php endforeach; ?>
        </select></label>
        <label class="hr-field"><span>Optional new schedule date</span><input type="date" name="new_date" min="<?= date('Y-m-d') ?>"><small class="hr-muted">Leave blank to keep <?= hr_e($view['schedule_date']) ?>.</small></label>
      </div>
      <label class="hr-field"><span>Reason *</span><input name="reason" required maxlength="300" placeholder="e.g. Branch closed for renovation; employee relocated"></label>
      <div class="hr-actions"><button class="ui-button ui-button-primary" type="submit">Update branch &amp; re-send referral slip</button></div>
    </form>
  </details>
</section>
<?php elseif ($view['status'] === DIAG_PENDING && $mine): ?>
  <div class="hr-alert hr-alert-info">HR approved your request and sent the referral slip to <?= hr_e($view['branch_name']) ?>. You will be notified once the clinic confirms your schedule.</div>
<?php endif; ?>

<?php /* ---------- Step 3 → 4: after the check-up ---------- */ ?>
<?php if ($view['status'] === DIAG_ENDORSED && $mine): ?>
<section class="hr-card dg-panel dg-panel-mint">
  <div class="hr-card-title"><span class="dg-ct"><i data-lucide="clipboard-check" class="w-4 h-4"></i> Post check-up completion</span></div>
  <p class="hr-muted">After attending your scheduled check-up, enter the actual check-up date and upload the signed routing slip (PDF, JPG, PNG or Word, up to 10 MB).</p>
  <form method="post" enctype="multipart/form-data" class="hr-form" onsubmit="return confirm('Submit the routing slip and mark your check-up as completed?')"><?= hr_csrf_field() ?>
    <input type="hidden" name="request_id" value="<?= hr_e($view['request_id']) ?>"><input type="hidden" name="action" value="complete">
    <div class="hr-form-row">
      <label class="hr-field"><span>Actual check-up date *</span><input type="date" name="actual_date" required max="<?= date('Y-m-d') ?>" value="<?= $view['schedule_date'] <= date('Y-m-d') ? hr_e($view['schedule_date']) : '' ?>"></label>
      <label class="hr-field"><span>Upload routing slip *</span><input type="file" name="routing_slip" required accept=".pdf,.jpg,.jpeg,.png,.doc,.docx"></label>
    </div>
    <div class="hr-actions"><button class="ui-button ui-button-primary" type="submit"><i data-lucide="send" class="w-4 h-4"></i> Submit routing slip &amp; complete</button></div>
  </form>
</section>
<?php elseif ($view['status'] === DIAG_ENDORSED && !$mine): ?>
  <div class="hr-alert hr-alert-info">Endorsed. Waiting for <?= hr_e($view['patient_name']) ?> to attend the check-up and upload the routing slip.</div>
<?php endif; ?>

<?php /* ---------- Step 4 → 5: the clinic's statement of account ---------- */ ?>
<?php if ($view['status'] === DIAG_COMPLETED && $canBill): ?>
<section class="hr-card dg-panel dg-panel-indigo">
  <div class="hr-card-title"><span class="dg-ct"><i data-lucide="receipt" class="w-4 h-4"></i> HR billing &amp; SOA encoding (for reporting)</span></div>
  <p class="hr-muted">The patient's check-up is marked as <strong>Completed</strong>. Encode the diagnostic center's billing details below.</p>
  <form method="post" class="hr-form" onsubmit="return confirm('Save the SOA details and close this request?')"><?= hr_csrf_field() ?>
    <input type="hidden" name="request_id" value="<?= hr_e($view['request_id']) ?>"><input type="hidden" name="action" value="bill">
    <div class="hr-form-row">
      <label class="hr-field"><span>SOA number *</span><input name="soa_ref" required maxlength="40" placeholder="e.g. SOA-2026-1104"></label>
      <label class="hr-field"><span>SOA date *</span><input type="date" name="soa_date" required min="<?= hr_e($view['actual_checkup_date']) ?>"></label>
    </div>
    <div class="hr-form-row">
      <label class="hr-field"><span>Billing amount (PHP) *</span><input type="number" name="soa_amount" required min="0.01" max="999999" step="0.01" placeholder="0.00"></label>
      <label class="hr-field"><span>Payment due date *</span><input type="date" name="soa_due_date" required min="<?= hr_e($view['actual_checkup_date']) ?>"></label>
    </div>
    <div class="hr-actions"><button class="ui-button ui-button-primary" type="submit"><i data-lucide="save" class="w-4 h-4"></i> Save SOA details &amp; close request</button></div>
  </form>
</section>
<?php endif; ?>

<?php if ($view['actual_checkup_date']): ?>
<section class="hr-card">
  <div class="hr-card-title"><span class="dg-ct"><i data-lucide="file-check-2" class="w-4 h-4"></i> Check-up &amp; billing record</span></div>
  <dl class="dg-facts dg-facts-5">
    <div><dt>Actual check-up date</dt><dd><?= hr_e($view['actual_checkup_date']) ?></dd></div>
    <div><dt>Routing slip</dt><dd><?php if ($view['routing_slip_file']): ?><a class="dg-file" href="<?= hr_e(diag_file_url($view, 'routing')) ?>" target="_blank" rel="noopener" data-native-navigation><?= hr_e($view['routing_slip_name'] ?: 'Routing slip') ?></a><?php else: ?><span class="hr-muted">Sample record: no file kept</span><?php endif; ?></dd></div>
    <div><dt>SOA # / date</dt><dd><?= $view['soa_ref'] ? hr_e($view['soa_ref']) . ' · ' . hr_e($view['soa_date']) : '<span class="hr-muted">Pending HR</span>' ?></dd></div>
    <div><dt>Amount</dt><dd><?= $view['soa_amount'] !== null ? hr_money($view['soa_amount']) : '<span class="hr-muted">Pending HR</span>' ?></dd></div>
    <div><dt>Payment due date</dt><dd><?= $view['soa_due_date'] ? hr_e($view['soa_due_date']) : '<span class="hr-muted">Pending HR</span>' ?></dd></div>
  </dl>
</section>
<?php endif; ?>

<section class="hr-card">
  <div class="hr-card-title"><span class="dg-ct"><i data-lucide="history" class="w-4 h-4"></i> History</span></div>
  <ol class="hr-timeline">
    <?php foreach (array_reverse($events) as $event): ?>
      <li><strong><?= hr_e($event['action']) ?></strong><?= $event['actor'] ? ' · ' . hr_e($event['actor']) : '' ?>
        <?php if ($event['note']): ?><br><?= hr_e($event['note']) ?><?php endif; ?><time><?= hr_datetime($event['created_at']) ?></time></li>
    <?php endforeach; ?>
  </ol>
</section>

<?php else: ?>
<section class="hr-card">
  <form method="get" class="hr-filters dg-toolbar" role="search">
    <label class="hr-field dg-search"><span>Search</span><input type="search" name="q" value="<?= hr_e($search) ?>" placeholder="Ref #, name, position, branch or status…"></label>
    <label class="hr-field"><span>Status</span><select name="status" onchange="this.form.requestSubmit()">
      <option value="">All statuses (<?= (int) array_sum($counts) ?>)</option>
      <?php foreach (DIAG_STATUSES as $option): ?><option value="<?= hr_e($option) ?>"<?= $status === $option ? ' selected' : '' ?>><?= hr_e($option) ?> (<?= (int) ($counts[$option] ?? 0) ?>)</option><?php endforeach; ?>
    </select></label>
    <button class="ui-button ui-button-secondary" type="submit">Search</button>
    <?php if ($canRequest): ?><a class="ui-button ui-button-primary dg-create" href="<?= hr_e(app_url('/hr4/diagnostics/new.php')) ?>"><i data-lucide="plus" class="w-4 h-4"></i> Create schedule request</a><?php endif; ?>
  </form>
  <?php if ($status !== ''): ?><p class="hr-muted" style="margin:8px 0 0"><?= hr_e(diag_status_help($status)) ?></p><?php endif; ?>
</section>
<section class="hr-card">
  <div class="ui-table-scroll"><table class="ui-table dg-list"><thead><tr><th>Ref #</th><th>Patient name</th><th>Position</th><th>Diagnostic center branch</th><th>Schedule date</th><th>Cost center</th><th>Status</th><th>Actions</th></tr></thead><tbody>
  <?php foreach ($rows as $row): $link = hr_self(['id' => $row['request_id']]); ?>
    <tr><td data-label="Ref #"><a class="hr-link" href="<?= hr_e($link) ?>"><?= hr_e($row['ref_no']) ?></a></td>
      <td data-label="Patient name"><?= hr_e($row['patient_name']) ?><br><small class="hr-muted"><?= hr_e($row['gender']) ?></small></td>
      <td data-label="Position"><?= hr_e($row['position_title']) ?></td><td data-label="Diagnostic center"><?= hr_e($row['branch_name']) ?></td>
      <td data-label="Schedule date"><?= hr_e($row['schedule_date']) ?></td><td data-label="Cost center"><?= hr_e($row['cost_center']) ?></td>
      <td data-label="Status"><?= hr_badge($row['status']) ?></td>
      <td data-label=""><a class="ui-action ui-action-view" href="<?= hr_e($link) ?>">View</a></td></tr>
  <?php endforeach; ?>
  <?php if (!$rows) {
      echo hr_empty(8, $search !== '' || $status !== '' ? 'No requests match your search.' : ($canRequest ? 'No schedule requests yet. Use "Create schedule request" to book your check-up.' : 'No schedule requests yet.'));
  } ?>
  </tbody></table></div>
</section>
<?php endif; ?>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
