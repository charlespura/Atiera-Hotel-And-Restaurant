<?php
/**
 * hr4/separation/requests.php, drawn by app/Http/Controllers/Hr4/Separation/RequestsController.php.
 *
 * Values from the controller: $canApprove, $coe, $employee, $exit, $finalPay, $finalPayVoucher, $hr3Issues, $items, $list, $openAssets, $resignationType, $separation, $separationTypes.
 */
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head($coe ? 'Certificate of Employment' : 'Separation'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Separation', 'separation'); ?>

<?php if ($coe): ?>
  <p class="hr-no-print"><a class="hr-link" href="<?= hr_e(hr_self(['id' => $separation['separation_id']])) ?>">← Back</a> · <button class="ui-action" type="button" onclick="window.print()">Print</button></p>
  <div class="hr-doc" style="line-height:1.7">
    <p style="text-align:center"><img src="<?= hr_e(app_url('/picture/logo2.png')) ?>" alt="" width="56" height="56"><br><strong>ATIERA Hotel &amp; Restaurant</strong></p>
    <h2 style="text-align:center;letter-spacing:.1em">CERTIFICATE OF EMPLOYMENT</h2>
    <p>This is to certify that <strong><?= hr_e($employee['full_name']) ?></strong> was employed by ATIERA Hotel &amp; Restaurant as
      <strong><?= hr_e($employee['position_title']) ?></strong> in the <?= hr_e($employee['department_name']) ?> department
      from <strong><?= hr_date($employee['hire_date'], 'F j, Y') ?></strong> to <strong><?= hr_date($separation['last_day'], 'F j, Y') ?></strong>.</p>
    <p>This certification is issued upon the request of the above-named person for whatever legal purpose it may serve.</p>
    <p>Issued on <?= date('F j, Y') ?>.</p>
    <p style="margin-top:48px">______________________________<br>Human Resources Department</p>
  </div>
<?php elseif ($separation): ?>
  <p><a class="hr-link" href="<?= hr_e(hr_self()) ?>">← All separations</a></p>
  <div class="hr-split">
  <div>
    <section class="hr-card">
      <div class="hr-card-title"><span><?= hr_e($employee['full_name']) ?> · <?= hr_e($separation['type']) ?> <?= hr_badge($separation['status']) ?></span>
        <?php if ($separation['status'] === 'Completed'): ?><a class="ui-action" href="<?= hr_e(hr_self(['id' => $separation['separation_id'], 'coe' => 1])) ?>">Certificate of Employment</a><?php endif; ?></div>
      <dl class="hr-kv"><dt>Position</dt><dd><?= hr_e($employee['position_title']) ?> · <?= hr_e($employee['department_name']) ?></dd>
        <dt>Hired</dt><dd><?= hr_date($employee['hire_date']) ?></dd><dt>Last day</dt><dd><?= hr_date($separation['last_day']) ?></dd>
        <dt>Reason</dt><dd><?= hr_e($separation['reason']) ?></dd><dt>Filed</dt><dd><?= hr_datetime($separation['created_at']) ?></dd></dl>
      <?php if ($separation['status'] === 'Pending' && $canApprove): ?>
        <form method="post" class="hr-actions" style="margin-top:12px"><?= hr_csrf_field() ?><input type="hidden" name="id" value="<?= hr_e($separation['separation_id']) ?>">
          <button class="ui-button ui-button-primary" name="action" value="approve">Approve and start clearance</button><button class="ui-button ui-button-danger" name="action" value="reject">Reject</button></form>
      <?php endif; ?>
    </section>

    <?php if ($items): ?>
    <section class="hr-card">
      <div class="hr-card-title">Clearance</div>
      <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Area</th><th>Status</th><th>Signed</th><th></th></tr></thead><tbody>
      <?php foreach (CLEARANCE_AREAS as $area): $item = $items[$area] ?? null;
          if (!$item) {
              continue;
          } ?>
        <tr><td data-label="Area"><strong><?= hr_e($area) ?></strong><?= $area === 'HR3' && $hr3Issues && $item['status'] !== 'Cleared' ? '<br><small class="hr-muted">Open in HR3: ' . hr_e(implode(', ', $hr3Issues)) . '</small>' : '' ?>
          <?= $area === 'Logistics' && $openAssets && $item['status'] !== 'Cleared' ? '<br><small class="hr-muted">Still issued: ' . hr_e(implode(', ', array_map(static fn ($a) => $a['asset_tag'] . ' ' . $a['name'], $openAssets))) . '</small>' : '' ?></td>
          <td data-label="Status"><?= hr_badge($item['status']) ?></td>
          <td data-label="Signed"><?= $item['signed_at'] ? hr_e($item['username']) . ' · ' . hr_datetime($item['signed_at']) . ($item['remarks'] ? '<br><small class="hr-muted">' . hr_e($item['remarks']) . '</small>' : '') : '—' ?></td>
          <td data-label=""><?php if ($item['status'] !== 'Cleared' && $separation['status'] === 'Clearance' && separation_can_sign($area, $employee)): ?>
            <form method="post" class="hr-inline-form"><?= hr_csrf_field() ?><input type="hidden" name="id" value="<?= hr_e($separation['separation_id']) ?>"><input type="hidden" name="area" value="<?= hr_e($area) ?>">
              <input class="hr-input" name="remarks" placeholder="Remarks" maxlength="500"><button class="ui-action ui-action-approve" name="action" value="sign">Clear</button></form>
          <?php endif; ?></td></tr>
      <?php endforeach; ?>
      </tbody></table></div>
    </section>
    <?php endif; ?>

    <?php if ($canApprove && $separation['status'] !== 'Rejected'): ?>
    <section class="hr-card">
      <div class="hr-card-title">Exit interview</div>
      <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="id" value="<?= hr_e($separation['separation_id']) ?>"><input type="hidden" name="action" value="exit_interview">
        <div class="hr-form-row">
          <label class="hr-field"><span>Main reason</span><select name="main_reason"><?= hr_options(['Career growth', 'Compensation', 'Work schedule', 'Management', 'Personal', 'Relocation', 'Other'], $exit['main_reason'] ?? null) ?></select></label>
          <label class="hr-field"><span>Job (1–5)</span><input type="number" name="rating_job" min="1" max="5" value="<?= (int) ($exit['rating_job'] ?? 3) ?>"></label>
          <label class="hr-field"><span>Manager (1–5)</span><input type="number" name="rating_manager" min="1" max="5" value="<?= (int) ($exit['rating_manager'] ?? 3) ?>"></label>
          <label class="hr-field"><span>Pay (1–5)</span><input type="number" name="rating_pay" min="1" max="5" value="<?= (int) ($exit['rating_pay'] ?? 3) ?>"></label>
        </div>
        <label class="hr-check"><input type="checkbox" name="would_return" value="1" <?= !empty($exit['would_return']) ? 'checked' : '' ?>> Would return / recommend ATIERA</label>
        <label class="hr-field"><span>Comments</span><textarea name="comments" rows="2"><?= hr_e($exit['comments'] ?? '') ?></textarea></label>
        <button class="ui-button ui-button-secondary" type="submit"><?= $exit ? 'Update' : 'Save' ?> exit interview</button>
      </form>
    </section>
    <?php endif; ?>
  </div>

  <aside>
    <?php if ($finalPay): ?>
    <section class="hr-card">
      <div class="hr-card-title">Final pay <small><?= $separation['status'] === 'Completed' ? 'final' : 'estimate' ?></small></div>
      <dl class="hr-kv">
        <dt>Unpaid salary</dt><dd><?= hr_money($finalPay['final_salary']) ?> <small class="hr-muted"><?= (int) $finalPay['unpaid_days'] ?> day(s) from <?= hr_date($finalPay['salary_from']) ?></small></dd>
        <dt>Unused leave</dt><dd><?= hr_money($finalPay['leave_pay']) ?> <small class="hr-muted"><?= hr_e($finalPay['leave_days']) ?> convertible day(s)</small></dd>
        <dt>13th month (pro-rated)</dt><dd><?= hr_money($finalPay['thirteenth_month']) ?></dd>
        <dt>Less deductions</dt><dd>−<?= hr_money($finalPay['other_deductions']) ?></dd>
        <?php if (($finalPay['loan_balance'] ?? 0) > 0): ?>
          <dt>Less loans and cash advances</dt><dd>−<?= hr_money($finalPay['loan_deduction']) ?>
            <?php if ($finalPay['loan_deduction'] < $finalPay['loan_balance']): ?><small class="hr-muted"><?= hr_money($finalPay['loan_balance'] - $finalPay['loan_deduction']) ?> more is owed than final pay covers</small><?php endif; ?></dd>
        <?php endif; ?>
        <dt><strong>Total</strong></dt><dd><strong><?= hr_money($finalPay['total']) ?></strong></dd>
      </dl>
      <?php if ($canApprove && $separation['status'] === 'Clearance'): ?>
        <form method="post" class="hr-inline-form" style="margin-top:10px"><?= hr_csrf_field() ?><input type="hidden" name="id" value="<?= hr_e($separation['separation_id']) ?>"><input type="hidden" name="action" value="deductions">
          <input class="hr-input" type="number" step="0.01" min="0" name="other_deductions" value="<?= hr_e($separation['other_deductions']) ?>" title="Unreturned items and other deductions (loans in HR4 Loans are deducted automatically)"><button class="ui-action">Update deductions</button></form>
      <?php endif; ?>
      <?php if ($separation['status'] === 'Completed' && (float) $separation['final_pay_amount'] > 0): ?>
        <p style="margin:10px 0 0"><?= $separation['final_pay_paid_at'] ? hr_badge('Paid') . ' by FIN on ' . hr_datetime($separation['final_pay_paid_at'])
                : hr_badge('Pending') . ' waiting for release in FIN → Payments' . ($finalPayVoucher ? ' (' . hr_e($finalPayVoucher['voucher_no']) . ')' : '') ?></p>
      <?php endif; ?>
      <p class="hr-muted" style="font-size:12px">DOLE requires final pay within 30 days of separation. Taxes on final pay are not computed here.</p>
    </section>
    <?php endif; ?>
    <?php if ($canApprove && $separation['status'] === 'Clearance'): ?>
    <section class="hr-card">
      <div class="hr-card-title">Complete separation</div>
      <p class="hr-muted">Sets the employee to Terminated, deactivates their login (blocks HR3 sign-in and clock-in), removes shifts after the last day and records the final pay.</p>
      <form method="post"><?= hr_csrf_field() ?><input type="hidden" name="id" value="<?= hr_e($separation['separation_id']) ?>">
        <button data-step-up data-ui-confirm="Complete this separation? This deactivates the account." data-ui-confirm-message="The employee is set to Terminated, their login and HR3 clock-in are disabled and future shifts are removed." data-ui-confirm-accept="Complete separation" class="ui-button ui-button-danger" name="action" value="complete" <?= count(array_filter($items, static fn ($i) => $i['status'] !== 'Cleared')) ? 'disabled' : '' ?>>Complete separation</button></form>
    </section>
    <?php endif; ?>
  </aside>
  </div>
<?php else: ?>
  <div class="<?= $canApprove ? 'hr-split hr-split-form' : '' ?>">
    <section class="hr-card">
      <div class="hr-card-title">Separations <small>Resignation → approval → clearance → final pay → account closed</small></div>
      <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Employee</th><th>Type</th><th>Last day</th><th>Clearance</th><th>Status</th><th></th></tr></thead><tbody>
      <?php foreach ($list as $s): ?>
        <tr><td data-label="Employee"><?= hr_e($s['name']) ?><br><small class="hr-muted"><?= hr_e($s['department_name']) ?></small></td><td data-label="Type"><?= hr_e($s['type']) ?></td>
          <td data-label="Last day"><?= hr_date($s['last_day']) ?></td><td data-label="Clearance"><?= in_array($s['status'], ['Clearance', 'Completed'], true) ? (int) $s['cleared'] . '/' . count(CLEARANCE_AREAS) : '—' ?></td>
          <td data-label="Status"><?= hr_badge($s['status']) ?></td><td data-label=""><a class="ui-action" href="<?= hr_e(hr_self(['id' => $s['separation_id']])) ?>">Open</a></td></tr>
      <?php endforeach; ?>
      <?php if (!$list) {
          echo hr_empty(6, 'No separations.');
      } ?>
      </tbody></table></div>
    </section>
    <?php if ($canApprove): ?>
    <aside class="hr-card">
      <div class="hr-card-title">Record a separation</div>
      <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="create">
        <label class="hr-field"><span>Employee</span><select name="employee_id" required><?= hr_employee_options(null, hr_get('employee')) ?></select></label>
        <label class="hr-field"><span>Type<?php if (hr_can('separation.approve') && hr_scope('separation.approve') === 'all'): ?> · <a class="hr-link" href="<?= hr_e(app_url('/hr4/separation/types.php')) ?>">Manage types</a><?php endif; ?></span><select name="type" required><?= hr_options($separationTypes, hr_get('type') ?: ($resignationType ?: ($separationTypes[0] ?? ''))) ?></select></label>
        <label class="hr-field"><span>Last working day</span><input type="date" name="last_day" required></label>
        <label class="hr-field"><span>Reason</span><textarea name="reason" rows="3" required></textarea></label>
        <button class="ui-button ui-button-primary" type="submit">Save</button>
      </form>
      <p class="hr-muted">Employees file their own resignation in Self-Service.</p>
    </aside>
    <?php endif; ?>
  </div>
<?php endif; ?>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
