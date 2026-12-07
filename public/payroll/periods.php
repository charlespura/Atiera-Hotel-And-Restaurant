<?php
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/hr4.php';
require_once APP_ROOT . '/app/Support/fin.php'; // approved payroll is paid in FIN → Payments
hr_require_any('payroll.run', 'payroll.approve', 'payroll.release');

$me = hr_me();
$period = hr_in('id') !== '' ? hr_one('SELECT * FROM payroll_periods WHERE period_id = ?', [hr_in('id')]) : null;
$hr3CutoffClosed = true;
$hr3CutoffText = '';
if ($period && $period['run_type'] === 'Regular') {
    require_once APP_ROOT . '/app/Support/hr3/cutoff.php';
    [$hr3CutoffTone, $hr3CutoffText] = hr3_cutoff_payroll_status($period['start_date'], $period['end_date']);
    $hr3CutoffClosed = $hr3CutoffTone === 'success';
}

if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');
    try {
        if ($action === 'create') {
            hr_require('payroll.run');
            $thirteenth = hr_in('run_type') === '13th Month';
            $year = (int) hr_in('year');
            $start = $thirteenth ? sprintf('%04d-01-01', $year) : hr_date_in('start_date');
            $end = $thirteenth ? sprintf('%04d-12-31', $year) : hr_date_in('end_date');
            $pay = hr_date_in('pay_date');
            if ($thirteenth && ($year < 2000 || $year > (int) date('Y') + 1)) {
                throw new RuntimeException('Choose the year of the 13th-month pay.');
            }
            if (!$start || !$end || !$pay || $end < $start) {
                throw new RuntimeException('Enter a valid start, end and pay date.');
            }
            if ($thirteenth && hr_val("SELECT 1 FROM payroll_periods WHERE run_type = '13th Month' AND YEAR(end_date) = ?", [$year])) {
                throw new RuntimeException("There is already a 13th-month run for $year.");
            }
            if (!$thirteenth && hr_val("SELECT 1 FROM payroll_periods WHERE run_type = 'Regular' AND start_date <= ? AND end_date >= ?", [$end, $start])) {
                throw new RuntimeException('This period overlaps an existing payroll period.');
            }
            $id = hr_uuid();
            hr_exec(
                'INSERT INTO payroll_periods (period_id, name, run_type, start_date, end_date, pay_date) VALUES (?, ?, ?, ?, ?, ?)',
                [$id, hr_in('name') ?: ($thirteenth ? "13th-month pay $year" : date('M j', strtotime($start)) . '–' . date('j, Y', strtotime($end))),
                 $thirteenth ? '13th Month' : 'Regular', $start, $end, $pay]
            );
            hr_flash('success', $thirteenth
                ? "13th-month run for $year created. Compute it after the last regular payroll you want included is released."
                : 'Payroll period created. Compute it when HR3 timesheets are approved.');
            hr_redirect(hr_self(['id' => $id]));
        }
        if (!$period) {
            throw new RuntimeException('Payroll period not found.');
        }
        if ($action === 'compute') {
            hr_require('payroll.run');
            $totals = hr4_compute_period($period['period_id']);
            hr_audit('hr4.payroll.compute', ['period_id' => $period['period_id']] + $totals);
            hr_flash('success', sprintf('Computed %d payslip(s): gross %s, net %s. Ask an approver (not you) to review.', $totals['count'], hr_money($totals['gross']), hr_money($totals['net'])));
            if (!empty($totals['unscheduled'])) {
                $names = hr4_unscheduled($period['period_id']);
                hr_flash('warning', count($names) . ' employee(s) have no HR3 schedule, attendance or leave in this period but are paid the full salary: '
                    . implode(', ', array_slice($names, 0, 8)) . (count($names) > 8 ? ' and others' : '') . '. Check them in HR3 before approving.');
            }
            if (($totals['unapproved_ot_hours'] ?? 0) > 0) {
                hr_flash('warning', sprintf(
                    '%s hour(s) of overtime on timesheets were not paid because no approved overtime request covers them. Employees can file them under HR3 → Overtime, then recompute.',
                    rtrim(rtrim(number_format($totals['unapproved_ot_hours'], 2), '0'), '.')
                ));
            }
        }
        if ($action === 'approve') {
            hr_require('payroll.approve');
            hr_step_up_require('approve payroll');
            if ($period['status'] !== 'Computed') {
                throw new RuntimeException('Only a Computed payroll can be approved.');
            }
            if ($period['run_type'] === 'Regular' && !$hr3CutoffClosed) {
                throw new RuntimeException('Payroll cannot be approved until HR3 closes the cut-off. ' . $hr3CutoffText);
            }
            if ($period['computed_by'] === $me['user_id']) {
                throw new RuntimeException('You computed this payroll, so another person must approve it.');
            }
            $unscheduled = hr4_unscheduled($period['period_id']);
            if ($unscheduled && empty($_POST['confirm_unscheduled'])) {
                throw new RuntimeException(count($unscheduled) . ' employee(s) have no HR3 schedule, attendance or leave in this period (' . implode(', ', array_slice($unscheduled, 0, 5))
                    . (count($unscheduled) > 5 ? ', …' : '') . '). Check them, or tick "I checked the employees without HR3 records" to approve anyway.');
            }
            hr_exec("UPDATE payroll_periods SET status = 'Approved', approved_by = ?, approved_at = NOW() WHERE period_id = ?", [$me['user_id'], $period['period_id']]);
            fin_sync_hr_vouchers(); // creates the FIN payment voucher for this payroll
            $voucherId = (string) hr_val("SELECT voucher_id FROM fin_vouchers WHERE source_type = 'payroll_periods' AND source_id = ?", [$period['period_id']]);
            hr_notify_permission('disbursement.release', null, 'fin_vouchers', $voucherId, 'Payroll approved: ready to release', $period['name'] . ' was approved. Release it in FIN → Payments.');
            hr_audit('hr4.payroll.approve', ['period_id' => $period['period_id']]);
            hr_flash('success', 'Payroll approved. Finance releases it in FIN → Payments; employees see their payslips after that.');
        }
        if ($action === 'reopen') {
            hr_require('payroll.approve');
            hr_step_up_require('send payroll back');
            if ($period['status'] !== 'Approved') {
                throw new RuntimeException('Only an Approved payroll can be sent back.');
            }
            hr_exec("UPDATE payroll_periods SET status = 'Computed', approved_by = NULL, approved_at = NULL WHERE period_id = ?", [$period['period_id']]);
            fin_sync_hr_vouchers(); // voids the waiting FIN voucher
            hr_flash('info', 'Sent back to Computed for corrections. The FIN payment voucher was cancelled.');
        }
        if ($action === 'release') {
            // Releasing payroll is a payment: it happens in FIN → Payments (fin_release_voucher()), which
            // posts the payroll journal entry and then releases the payslips.
            throw new RuntimeException('Payroll is released in FIN → Payments now.');
        }
    } catch (RuntimeException $error) {
        hr_flash('danger', $error->getMessage());
    }
    hr_redirect(hr_self($period ? ['id' => $period['period_id']] : []));
}

if ($period) {
    $payslips = hr_all("SELECT ps.*, CONCAT(e.first_name, ' ', e.last_name) AS name, e.employee_code, d.name AS department_name
                          FROM payslips ps JOIN employees e ON e.employee_id = ps.employee_id LEFT JOIN departments d ON d.department_id = e.department_id
                         WHERE ps.period_id = ? ORDER BY d.name, name", [$period['period_id']]);
    $sum = static fn ($key) => array_sum(array_column($payslips, $key));
    $people = hr_all(
        'SELECT user_id, username FROM users WHERE user_id IN (?, ?, ?)',
        [(string) $period['computed_by'], (string) $period['approved_by'], (string) $period['released_by']]
    );
    $names = array_column($people, 'username', 'user_id');
    $pendingTimesheets = (int) hr_val('SELECT COUNT(*) FROM ' . "timesheet WHERE status = 'Pending' AND period_start BETWEEN ? AND ?", [$period['start_date'], $period['end_date']]);
}
$periods = hr_all("SELECT pp.*, (SELECT COUNT(*) FROM payslips ps WHERE ps.period_id = pp.period_id) AS slips,
                          (SELECT COALESCE(SUM(net_pay), 0) FROM payslips ps WHERE ps.period_id = pp.period_id) AS net
                     FROM payroll_periods pp ORDER BY pp.start_date DESC");
$day = (int) date('j');
$suggestStart = $day <= 15 ? date('Y-m-01') : date('Y-m-16');
$suggestEnd = $day <= 15 ? date('Y-m-15') : date('Y-m-t');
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
      <div class="hr-alert hr-alert-info">13th-month pay for <?= (int) substr($period['end_date'], 0, 4) ?>: 1/12 of each employee's basic pay earned in the year, from released payslips plus the monthly salary for half-months with no released payroll. No SSS, PhilHealth or Pag-IBIG; tax-exempt up to <?= hr_money(hr_setting('thirteenth_month_tax_exempt', 90000)) ?>. By law, pay it on or before December 24.</div>
    <?php endif; ?>
    <?php $pool = $period['run_type'] === 'Regular' ? hr_one('SELECT * FROM service_charge_pools WHERE period_id = ?', [$period['period_id']]) : null;
    if ($pool && (float) $pool['available'] > 0): ?>
      <div class="hr-alert hr-alert-info">Service charge (RA 11360): <?= hr_money($pool['distributed']) ?> shared among <?= (int) $pool['covered_count'] ?> covered employee(s) by days worked (<?= hr_money($pool['per_day']) ?> a day)<?= (float) $pool['carried'] > 0 ? '; ' . hr_money($pool['carried']) . ' waits for the next payroll' : '' ?>. <a href="<?= hr_e(app_url('/payroll/serviceCharge.php?period=' . rawurlencode($period['period_id']))) ?>">Details</a></div>
    <?php endif; ?>
    <?php if ($period['run_type'] === 'Regular' && in_array($period['status'], ['Open', 'Computed'], true)):
        // The HR3 → HR4 hand-off: has HR closed the attendance cut-off for these dates? (app/Support/hr3/cutoff.php)
        require_once APP_ROOT . '/app/Support/hr3/cutoff.php';
        [$cutoffTone, $cutoffText] = hr3_cutoff_payroll_status($period['start_date'], $period['end_date']); ?>
      <div class="hr-alert hr-alert-<?= $cutoffTone ?>"><?= hr_e($cutoffText) ?> <a href="<?= hr_e(app_url('/timesheet/cutoff.php?start=' . rawurlencode($period['start_date']))) ?>">Cut-off checklist</a></div>
    <?php endif; ?>
    <?php if ($period['run_type'] !== 'Regular'): ?>
    <?php elseif ($pendingTimesheets && in_array($period['status'], ['Open', 'Computed'], true)): ?>
      <div class="hr-alert hr-alert-warning"><?= $pendingTimesheets ?> HR3 timesheet(s) in this period are still Pending and will not be paid. Approve them in <a href="<?= hr_e(app_url('/timesheet/timesheet.php')) ?>">Timesheet</a>, then compute again.</div>
    <?php endif; ?>
    <form method="post" class="hr-actions" style="margin-top:12px"><?= hr_csrf_field() ?><input type="hidden" name="id" value="<?= hr_e($period['period_id']) ?>">
      <?php if (in_array($period['status'], ['Open', 'Computed'], true) && hr_can('payroll.run')): ?><button class="ui-button ui-button-primary" name="action" value="compute"><?= $period['status'] === 'Open' ? ($period['run_type'] === '13th Month' ? 'Compute 13th-month pay' : 'Compute payroll from HR3') : 'Recompute' ?></button><?php endif; ?>
      <?php if ($period['status'] === 'Computed' && hr_can('payroll.approve') && ($hr3Missing = hr4_unscheduled($period['period_id']))): ?>
        <label class="hr-check"><input type="checkbox" name="confirm_unscheduled" value="1"> I checked the <?= count($hr3Missing) ?> employee(s) without HR3 records</label>
      <?php endif; ?>
      <?php if ($period['status'] === 'Computed' && hr_can('payroll.approve')): ?><button class="ui-button ui-button-primary" name="action" value="approve" data-step-up="approve payroll" <?= $period['computed_by'] === $me['user_id'] ? 'disabled title="You computed it"' : (!$hr3CutoffClosed ? 'disabled title="HR3 must close the cut-off first"' : '') ?>>Approve</button><?php endif; ?>
      <?php if ($period['status'] === 'Approved' && hr_can('payroll.approve')): ?><button class="ui-button ui-button-secondary" name="action" value="reopen" data-step-up="send payroll back">Send back</button><?php endif; ?>
      <?php if ($period['status'] === 'Approved'): $voucher = hr_one("SELECT voucher_id, voucher_no FROM fin_vouchers WHERE source_type = 'payroll_periods' AND source_id = ?", [$period['period_id']]); ?>
        <?php if (hr_can('disbursement.release')): ?><a class="ui-button ui-button-primary" href="<?= hr_e(app_url('/financials/payables.php' . ($voucher ? '?voucher=' . rawurlencode($voucher['voucher_id']) : ''))) ?>">Release in FIN → Payments</a>
        <?php else: ?><span class="hr-muted">Waiting for Finance to release it in FIN<?= $voucher ? ' (' . hr_e($voucher['voucher_no']) . ')' : '' ?>.</span><?php endif; ?>
      <?php endif; ?>
    </form>
  </section>

  <?php if ($payslips): ?>
  <div class="hr-grid hr-grid-4">
    <div class="hr-stat"><div class="hr-stat-label">Employees</div><div class="hr-stat-value"><?= count($payslips) ?></div></div>
    <div class="hr-stat"><div class="hr-stat-label">Gross pay</div><div class="hr-stat-value"><?= hr_money($sum('gross_pay')) ?></div></div>
    <div class="hr-stat"><div class="hr-stat-label">Statutory + tax</div><div class="hr-stat-value"><?= hr_money($sum('sss') + $sum('philhealth') + $sum('pagibig') + $sum('withholding_tax')) ?></div>
      <div class="hr-stat-note">Employer share on top: <?= hr_money($sum('sss_er') + $sum('sss_ec') + $sum('philhealth_er') + $sum('pagibig_er')) ?></div></div>
    <div class="hr-stat"><div class="hr-stat-label">Net pay</div><div class="hr-stat-value"><?= hr_money($sum('net_pay')) ?></div></div>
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
        <td data-label=""><a class="ui-action" href="<?= hr_e(app_url('/ess/payslips.php?id=' . rawurlencode($p['payslip_id']))) ?>">Payslip</a></td>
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
          <label class="hr-field"><span>Start</span><input type="date" name="start_date" required value="<?= $suggestStart ?>"></label>
          <label class="hr-field"><span>End</span><input type="date" name="end_date" required value="<?= $suggestEnd ?>"></label>
        </div>
        <label class="hr-field"><span>Pay date</span><input type="date" name="pay_date" required value="<?= date('Y-m-d', strtotime($suggestEnd . ' +5 days')) ?>"></label>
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
