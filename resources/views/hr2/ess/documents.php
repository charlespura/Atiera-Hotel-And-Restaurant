<?php
/**
 * hr2/ess/documents.php, drawn by app/Http/Controllers/Hr2/Ess/DocumentsController.php.
 *
 * Values from the controller: $detail, $me, $mine, $periods, $queue, $view.
 */
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head($view ? DOC_TYPES[$view['doc_type']] : 'Documents'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Self-Service', 'ess'); ?>

<?php if ($view): ?>
  <p class="hr-no-print"><a class="hr-link" href="<?= hr_e(hr_self()) ?>">← Documents</a> · <button class="ui-action" type="button" onclick="window.print()">Print / save as PDF</button></p>
  <?php if ($view['doc_type'] === 'COE'): $c = json_decode((string) $view['issued_data'], true) ?: []; ?>
    <div class="hr-doc" style="line-height:1.7">
      <p style="text-align:center"><img src="<?= hr_e(app_url('/picture/logo2.png')) ?>" alt="" width="56" height="56"><br><strong>ATIERA Hotel &amp; Restaurant</strong></p>
      <h2 style="text-align:center;letter-spacing:.1em">CERTIFICATE OF EMPLOYMENT</h2>
      <p>This is to certify that <strong><?= hr_e($c['full_name'] ?? '') ?></strong> <?= !empty($c['end_date']) ? 'was' : 'is' ?> employed by ATIERA Hotel &amp; Restaurant as
        <strong><?= hr_e($c['position'] ?? '') ?></strong> in the <?= hr_e($c['department'] ?? '') ?> department
        from <strong><?= hr_date($c['hire_date'] ?? null, 'F j, Y') ?></strong> <?= !empty($c['end_date']) ? 'to <strong>' . hr_date($c['end_date'], 'F j, Y') . '</strong>' : 'up to the present' ?>.</p>
      <?php if (isset($c['salary'])): ?><p>The employee's current basic salary is <strong><?= hr_money($c['salary']) ?></strong> a month.</p><?php endif; ?>
      <p>This certification is issued upon the request of the employee for <?= hr_e($c['purpose'] ?? 'whatever legal purpose it may serve') ?>.</p>
      <p>Issued on <?= hr_date($c['issued_on'] ?? null, 'F j, Y') ?>.</p>
      <p style="margin-top:48px">______________________________<br><?= hr_e($c['issued_by'] ?? '') ?><br>Human Resources Department</p>
      <?= doc_verify_line($view) ?>
    </div>
  <?php else: $payslip = doc_payslip($view); ?>
    <?php if ($payslip): ?><?= hr4_payslip_html($payslip) ?>
      <div class="hr-doc" style="margin-top:12px"><strong>Certified true copy</strong> of the payslip released by ATIERA Hotel &amp; Restaurant, issued <?= hr_date($view['processed_at']) ?>.<?= doc_verify_line($view) ?></div>
    <?php else: ?><section class="hr-card"><p>This payslip is no longer available.</p></section><?php endif; ?>
  <?php endif; ?>
<?php else: ?>

<div class="hr-split hr-split-form">
  <div>
    <?php if (hr_can('document.manage')): ?>
    <section class="hr-card">
      <div class="hr-card-title">Requests to issue <small><?= count($queue) ?> pending</small></div>
      <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Employee</th><th>Document</th><th>Purpose</th><th>Requested</th><th>Issue</th></tr></thead><tbody>
      <?php foreach ($queue as $r): ?>
        <tr>
          <td data-label="Employee"><strong><?= hr_e($r['name']) ?></strong><br><small class="hr-muted"><?= hr_e($r['department_name'] ?? '') ?></small></td>
          <td data-label="Document"><?= hr_e($detail($r)) ?></td>
          <td data-label="Purpose"><?= hr_e($r['purpose']) ?></td>
          <td data-label="Requested"><?= hr_date($r['created_at']) ?></td>
          <td data-label="Issue">
            <form method="post" enctype="multipart/form-data" class="hr-inline-form" style="flex-wrap:wrap" data-native-navigation><?= hr_csrf_field() ?>
              <input type="hidden" name="request_id" value="<?= hr_e($r['request_id']) ?>">
              <?php if ($r['doc_type'] === 'BIR2316'): ?><input class="hr-input" type="file" name="file" accept=".pdf" aria-label="Signed BIR 2316 PDF"><?php endif; ?>
              <input class="hr-input" name="note" maxlength="500" placeholder="Note (needed to reject)" aria-label="Note">
              <button class="ui-action ui-action-approve" name="action" value="issue"><?= $r['doc_type'] === 'BIR2316' ? 'Upload and issue' : 'Issue' ?></button>
              <button class="ui-action ui-action-reject" name="action" value="reject">Reject</button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$queue) {
          echo hr_empty(5, 'No document requests waiting.');
      } ?>
      </tbody></table></div>
    </section>
    <?php endif; ?>

    <?php if (hr_can('document.request')): ?>
    <section class="hr-card">
      <div class="hr-card-title">My document requests</div>
      <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Document</th><th>Purpose</th><th>Requested</th><th>Status</th><th></th></tr></thead><tbody>
      <?php foreach ($mine as $r): ?>
        <tr>
          <td data-label="Document"><?= hr_e($detail($r)) ?></td>
          <td data-label="Purpose"><?= hr_e($r['purpose']) ?><?= $r['note'] ? '<br><small class="hr-muted">HR: ' . hr_e($r['note']) . '</small>' : '' ?></td>
          <td data-label="Requested"><?= hr_date($r['created_at']) ?></td>
          <td data-label="Status"><?= hr_badge($r['status']) ?></td>
          <td data-label="">
            <?php if ($r['status'] === 'Ready'): ?>
              <a class="ui-action ui-action-view" href="<?= hr_e(hr_self([$r['doc_type'] === 'BIR2316' ? 'download' : 'view' => $r['request_id']])) ?>"<?= $r['doc_type'] === 'BIR2316' ? ' data-native-navigation target="_blank" rel="noopener"' : '' ?>><?= $r['doc_type'] === 'BIR2316' ? 'Download' : 'View / print' ?></a>
            <?php elseif ($r['status'] === 'Pending'): ?>
              <form method="post" class="hr-inline-form"><?= hr_csrf_field() ?><input type="hidden" name="request_id" value="<?= hr_e($r['request_id']) ?>">
                <button class="ui-action ui-action-delete" name="action" value="cancel" data-ui-confirm="Cancel this request?" data-ui-confirm-accept="Cancel request">Cancel</button></form>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$mine) {
          echo hr_empty(5, 'No requests yet.');
      } ?>
      </tbody></table></div>
    </section>
    <?php endif; ?>
  </div>

  <?php if (hr_can('document.request') && !empty($me['employee_id'])): ?>
  <aside class="hr-card">
    <div class="hr-card-title">Request a document</div>
    <form method="post" class="hr-form" data-doc-form><?= hr_csrf_field() ?><input type="hidden" name="action" value="request">
      <label class="hr-field"><span>Document</span><select name="doc_type" required data-doc-type><?= hr_options_map(DOC_TYPES, null, true) ?></select></label>
      <label class="hr-field"><span>Purpose</span><input name="purpose" required maxlength="255" placeholder="For example: bank loan, visa application"></label>
      <label class="hr-check" data-doc-for="COE"><input type="checkbox" name="include_salary" value="1"><span>Show my monthly salary on the COE</span></label>
      <label class="hr-field" data-doc-for="BIR2316"><span>Tax year</span><select name="tax_year"><?= hr_options([(int) date('Y') - 1, (int) date('Y')], (int) date('Y') - 1) ?></select></label>
      <label class="hr-field" data-doc-for="PayslipCopy"><span>Payroll period</span>
        <select name="period_id"><?= $periods ? hr_options_map(array_column($periods, 'name', 'period_id'), null, true) : '<option value="">No released payslips yet</option>' ?></select></label>
      <p class="hr-muted" style="margin:0">HR issues the COE and payslip copies with a verification code. BIR 2316 is uploaded by HR as the signed form.</p>
      <button class="ui-button ui-button-primary" type="submit">Send request</button>
    </form>
  </aside>
  <?php endif; ?>
</div>
<?php endif; ?>

<script>
// Show only the fields for the chosen document.
document.querySelectorAll('[data-doc-form]').forEach((form) => {
  const type = form.querySelector('[data-doc-type]');
  const sync = () => form.querySelectorAll('[data-doc-for]').forEach((el) => { el.hidden = el.dataset.docFor !== type.value; });
  type.addEventListener('change', sync);
  sync();
});
</script>
<?php hr_shell_close(); ?>
</div>
</body>
</html>
