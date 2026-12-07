<?php
/**
 * HR4 Payroll → Periods (app/Http/Controllers/Hr4/Payroll/PeriodsController.php).
 *
 * @var array|null  $period             the open run, or null for the list of runs
 * @var array       $periods            every run, with 'slips' and 'net'
 * @var array       $payslips           the open run's payslips; $totals their totals (PayrollPeriodService::totals())
 * @var array       $names              username by user ID, for who computed, approved and released it
 * @var int         $pendingTimesheets  HR3 timesheets of the run still Pending
 * @var string      $hr3CutoffTone      'success' or 'warning'; $hr3CutoffText says why; $hr3CutoffClosed
 * @var array|null  $pool               service charge shared by a regular run
 * @var array       $hr3Missing         employees without HR3 records, shown to an approver of a Computed run
 * @var array|null  $voucher            FIN payment voucher of an Approved run
 * @var mixed       $thirteenthTaxExempt the tax-exempt ceiling of a 13th-month run
 * @var array       $suggested          'start', 'end' and 'pay' dates for the New period form
 * @var array       $me                 hr_me()
 */
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head($period ? 'Payroll ' . $period['name'] : 'Payroll periods'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Payroll', 'payroll'); ?>

<?php if ($period): ?>
  <p><a class="hr-link" href="<?= hr_e(hr_self()) ?>">← All periods</a></p>
  <section class="hr-card">
    <div class="hr-card-title"><span><?= hr_e($period['name']) ?> <?= hr_badge($period['status']) ?></span>
      <small><?= hr_date($period['start_date']) ?> – <?= hr_date($period['end_date']) ?> · pay date <?= hr_date($period['pay_date']) ?></small></div>
    <ol class="hr-timeline" style="display:flex;gap:24px;flex-wrap:wrap">
      <li style="border:0">Computed <time><?= $period['computed_at'] ? hr_e($names[$period['computed_by']] ?? '') . ' · ' . hr_datetime($period['computed_at']) : 'not yet' ?></time></li>
      <li style="border:0">Approved <time><?= $period['approved_at'] ? hr_e($names[$period['approved_by']] ?? '') . ' · ' . hr_datetime($period['approved_at']) : 'not yet' ?></time></li>
      <li style="border:0">Released <time><?= $period['released_at'] ? hr_e($names[$period['released_by']] ?? '') . ' · ' . hr_datetime($period['released_at']) : 'not yet' ?></time></li>
    </ol>
    <?php if ($period['run_type'] === '13th Month'): ?>
      <div class="hr-alert hr-alert-info">13th-month pay for <?= (int) substr($period['end_date'], 0, 4) ?>: 1/12 of each employee's basic pay earned in the year, from released payslips plus the monthly salary for half-months with no released payroll. No SSS, PhilHealth or Pag-IBIG; tax-exempt up to <?= hr_money($thirteenthTaxExempt) ?>. By law, pay it on or before December 24.</div>
    <?php endif; ?>
    <?php if ($pool && (float) $pool['available'] > 0): ?>
      <div class="hr-alert hr-alert-info">Service charge (RA 11360): <?= hr_money($pool['distributed']) ?> shared among <?= (int) $pool['covered_count'] ?> covered employee(s) by days worked (<?= hr_money($pool['per_day']) ?> a day)<?= (float) $pool['carried'] > 0 ? '; ' . hr_money($pool['carried']) . ' waits for the next payroll' : '' ?>. <a href="<?= hr_e(app_url('/hr4/payroll/service-charge.php?period=' . rawurlencode($period['period_id']))) ?>">Details</a></div>
    <?php endif; ?>
    <?php if ($period['run_type'] === 'Regular' && in_array($period['status'], ['Open', 'Computed'], true)): /* the HR3 → HR4 hand-off: has HR closed the attendance cut-off? */ ?>
      <div class="hr-alert hr-alert-<?= $hr3CutoffTone ?>"><?= hr_e($hr3CutoffText) ?> <a href="<?= hr_e(app_url('/hr3/timesheet/cutoff.php?start=' . rawurlencode($period['start_date']))) ?>">Cut-off checklist</a></div>
    <?php endif; ?>
    <?php if ($period['run_type'] !== 'Regular'): ?>
    <?php elseif ($pendingTimesheets && in_array($period['status'], ['Open', 'Computed'], true)): ?>
      <div class="hr-alert hr-alert-warning"><?= $pendingTimesheets ?> HR3 timesheet(s) in this period are still Pending and will not be paid. Approve them in <a href="<?= hr_e(app_url('/hr3/timesheet/timesheet.php')) ?>">Timesheet</a>, then compute again.</div>
    <?php endif; ?>
    <form method="post" class="hr-actions" style="margin-top:12px"><?= hr_csrf_field() ?><input type="hidden" name="id" value="<?= hr_e($period['period_id']) ?>">
      <?php if (in_array($period['status'], ['Open', 'Computed'], true) && hr_can('payroll.run')): ?><button class="ui-button ui-button-primary" name="action" value="compute"><?= $period['status'] === 'Open' ? ($period['run_type'] === '13th Month' ? 'Compute 13th-month pay' : 'Compute payroll from HR3') : 'Recompute' ?></button><?php endif; ?>
      <?php if ($period['status'] === 'Computed' && hr_can('payroll.approve') && $hr3Missing): ?>
        <label class="hr-check"><input type="checkbox" name="confirm_unscheduled" value="1"> I checked the <?= count($hr3Missing) ?> employee(s) without HR3 records</label>
      <?php endif; ?>
      <?php if ($period['status'] === 'Computed' && hr_can('payroll.approve')): ?><button class="ui-button ui-button-primary" name="action" value="approve" data-step-up="approve payroll" <?= $period['computed_by'] === $me['user_id'] ? 'disabled title="You computed it"' : (!$hr3CutoffClosed ? 'disabled title="HR3 must close the cut-off first"' : '') ?>>Approve</button><?php endif; ?>
      <?php if ($period['status'] === 'Approved' && hr_can('payroll.approve')): ?><button class="ui-button ui-button-secondary" name="action" value="reopen" data-step-up="send payroll back">Send back</button><?php endif; ?>
      <?php if ($period['status'] === 'Approved'): ?>
        <?php if (hr_can('disbursement.release')): ?><a class="ui-button ui-button-primary" href="<?= hr_e(app_url('/fin/financials/payables.php' . ($voucher ? '?voucher=' . rawurlencode($voucher['voucher_id']) : ''))) ?>">Release in FIN → Payments</a>
        <?php else: ?><span class="hr-muted">Waiting for Finance to release it in FIN<?= $voucher ? ' (' . hr_e($voucher['voucher_no']) . ')' : '' ?>.</span><?php endif; ?>
      <?php endif; ?>
    </form>
  </section>

  <?php if ($payslips): ?>
  <div class="hr-grid hr-grid-4">
    <div class="hr-stat"><div class="hr-stat-label">Employees</div><div class="hr-stat-value"><?= $totals['employees'] ?></div></div>
    <div class="hr-stat"><div class="hr-stat-label">Gross pay</div><div class="hr-stat-value"><?= hr_money($totals['gross']) ?></div></div>
    <div class="hr-stat"><div class="hr-stat-label">Statutory + tax</div><div class="hr-stat-value"><?= hr_money($totals['statutory']) ?></div>
      <div class="hr-stat-note">Employer share on top: <?= hr_money($totals['employer_share']) ?></div></div>
    <div class="hr-stat"><div class="hr-stat-label">Net pay</div><div class="hr-stat-value"><?= hr_money($totals['net']) ?></div></div>
  </div>
  <?php endif; ?>
  <section class="hr-card">
    <div class="hr-card-title">Payslips <small>From approved HR3 timesheets, attendance, unpaid leave and HR4 benefits</small></div>
    <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Employee</th><th>HR3 data</th><th class="hr-num">Basic</th><th class="hr-num">OT / ND / holiday</th><th class="hr-num">Late, UT, unpaid</th><th class="hr-num">Gross</th><th class="hr-num">Deductions</th><th class="hr-num">Net</th><th></th></tr></thead><tbody>
    <?php foreach ($payslips as $p): ?>
      <tr>
        <td data-label="Employee"><?= hr_e($p['name']) ?><br><small class="hr-muted"><?= hr_e($p['employee_code']) ?> · <?= hr_e($p['department_name']) ?></small></td>
        <td data-label="HR3 data"><small><?php if ($period['run_type'] === '13th Month'): ?><?= hr_e((string) $p['notes']) ?><?php else: ?><?= (int) $p['timesheet_count'] ?> timesheet(s) · OT <?= hr_e($p['overtime_hours']) ?>h · ND <?= hr_e($p['night_diff_hours']) ?>h · late <?= (int) $p['late_minutes'] ?>m<?= $p['unpaid_leave_days'] > 0 ? ' · unpaid ' . hr_e($p['unpaid_leave_days']) . 'd' : '' ?><?php endif; ?></small></td>
        <td data-label="Basic" class="hr-num"><?= hr_money($p['basic_pay']) ?></td>
        <td data-label="OT/ND/Hol" class="hr-num"><?= hr_money($p['overtime_pay'] + $p['night_diff_pay'] + $p['holiday_pay']) ?><?= (float) $p['service_charge'] > 0 ? '<br><small class="hr-muted">+ SC ' . hr_money($p['service_charge']) . '</small>' : '' ?></td>
        <td data-label="Less" class="hr-num"><?= hr_money($p['late_undertime_deduction'] + $p['unpaid_leave_deduction']) ?></td>
        <td data-label="Gross" class="hr-num"><?= hr_money($p['gross_pay']) ?></td>
        <td data-label="Deductions" class="hr-num"><?= hr_money($p['total_deductions']) ?></td>
        <td data-label="Net" class="hr-num"><strong><?= hr_money($p['net_pay']) ?></strong></td>
        <td data-label=""><a class="ui-action" href="<?= hr_e(app_url('/hr2/ess/payslips.php?id=' . rawurlencode($p['payslip_id']))) ?>">Payslip</a></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$payslips) {
        echo hr_empty(9, $period['status'] === 'Open' ? 'Not computed yet.' : 'No employees with a salary in this period.');
    } ?>
    </tbody></table></div>
  </section>
<?php else: ?>
  <div class="hr-split hr-split-form">
    <section class="hr-card">
      <div class="hr-card-title">Payroll periods <small>Semi-monthly, matching HR3's 15-day timesheets</small></div>
      <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Period</th><th>Dates</th><th>Pay date</th><th class="hr-num">Payslips</th><th class="hr-num">Net pay</th><th>Status</th></tr></thead><tbody>
      <?php foreach ($periods as $p): ?>
        <tr><td data-label="Period"><a class="hr-link" href="<?= hr_e(hr_self(['id' => $p['period_id']])) ?>"><?= hr_e($p['name']) ?></a><?= $p['run_type'] === '13th Month' ? ' ' . hr_badge('13th month') : '' ?></td>
          <td data-label="Dates"><?= hr_date($p['start_date']) ?> – <?= hr_date($p['end_date']) ?></td><td data-label="Pay date"><?= hr_date($p['pay_date']) ?></td>
          <td data-label="Payslips" class="hr-num"><?= (int) $p['slips'] ?></td><td data-label="Net" class="hr-num"><?= hr_money($p['net']) ?></td><td data-label="Status"><?= hr_badge($p['status']) ?></td></tr>
      <?php endforeach; ?>
      <?php if (!$periods) {
          echo hr_empty(6, 'No payroll periods yet.');
      } ?>
      </tbody></table></div>
    </section>
    <?php if (hr_can('payroll.run')): ?>
    <aside class="hr-card">
      <div class="hr-card-title">New period</div>
      <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="create">
        <label class="hr-field"><span>Name (optional)</span><input name="name" maxlength="64" placeholder="Nov 1–15, 2026"></label>
        <div class="hr-form-row">
          <label class="hr-field"><span>Start</span><input type="date" name="start_date" required value="<?= $suggested['start'] ?>"></label>
          <label class="hr-field"><span>End</span><input type="date" name="end_date" required value="<?= $suggested['end'] ?>"></label>
        </div>
        <label class="hr-field"><span>Pay date</span><input type="date" name="pay_date" required value="<?= $suggested['pay'] ?>"></label>
        <button class="ui-button ui-button-primary" type="submit">Create period</button>
      </form>
      <div class="hr-section-title">13th-month pay</div>
      <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="create"><input type="hidden" name="run_type" value="13th Month">
        <div class="hr-form-row">
          <label class="hr-field"><span>Year</span><select name="year"><?= hr_options([(int) date('Y') - 1, (int) date('Y')], (int) date('Y')) ?></select></label>
          <label class="hr-field"><span>Pay date</span><input type="date" name="pay_date" required value="<?= date('Y') ?>-12-15"><small class="hr-muted">On or before December 24.</small></label>
        </div>
        <button class="ui-button ui-button-secondary" type="submit">Create 13th-month run</button>
      </form>
    </aside>
    <?php endif; ?>
  </div>
<?php endif; ?>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
