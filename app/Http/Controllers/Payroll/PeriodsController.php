<?php

/**
 * HR4 Payroll → Periods (public/payroll/periods.php, which signs the user in first): the list of payroll runs, one
 * run with its payslips, and the buttons Create, Compute, Approve and Send back. The rules are in
 * app/Payroll/PayrollPeriodService.php; the page is resources/views/payroll/periods.php.
 */

use Atiera\Payroll\PayrollPeriodService;

require_once APP_ROOT . '/app/Support/hr4.php';
require_once APP_ROOT . '/app/Support/fin.php'; // approved payroll is paid in FIN → Payments
require_once APP_ROOT . '/app/Payroll/PayrollPeriodService.php';
hr_require_any('payroll.run', 'payroll.approve', 'payroll.release');

$payroll = new PayrollPeriodService();
$me = hr_me();
$period = hr_in('id') !== '' ? $payroll->find(hr_in('id')) : null;

// The HR3 → HR4 hand-off: has HR closed the attendance cut-off for these dates? (app/Support/hr3/cutoff.php)
$hr3CutoffClosed = true;
$hr3CutoffTone = '';
$hr3CutoffText = '';
if ($period && $period['run_type'] === PayrollPeriodService::REGULAR) {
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
            $thirteenth = hr_in('run_type') === PayrollPeriodService::THIRTEENTH_MONTH;
            $year = (int) hr_in('year');
            $id = $payroll->create($thirteenth, $year, hr_date_in('start_date'), hr_date_in('end_date'), hr_date_in('pay_date'), hr_in('name'));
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
            $totals = $payroll->compute($period);
            hr_flash('success', sprintf('Computed %d payslip(s): gross %s, net %s. Ask an approver (not you) to review.', $totals['count'], hr_money($totals['gross']), hr_money($totals['net'])));
            if (!empty($totals['unscheduled'])) {
                $names = $payroll->unscheduled($period['period_id']);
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
            $payroll->approve($period, $me['user_id'], !empty($_POST['confirm_unscheduled']), $hr3CutoffClosed, $hr3CutoffText);
            hr_flash('success', 'Payroll approved. Finance releases it in FIN → Payments; employees see their payslips after that.');
        }
        if ($action === 'reopen') {
            hr_require('payroll.approve');
            hr_step_up_require('send payroll back');
            $payroll->reopen($period);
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

$payslips = [];
$totals = [];
$names = [];
$pendingTimesheets = 0;
$thirteenthTaxExempt = null;
$pool = null;
$hr3Missing = [];
$voucher = null;
if ($period) {
    $payslips = $payroll->payslips($period['period_id']);
    $totals = $payroll->totals($payslips);
    $names = $payroll->stepUsernames($period);
    $pendingTimesheets = $payroll->pendingTimesheets($period);
    if ($period['run_type'] === PayrollPeriodService::THIRTEENTH_MONTH) {
        $thirteenthTaxExempt = hr_setting('thirteenth_month_tax_exempt', 90000);
    }
    if ($period['run_type'] === PayrollPeriodService::REGULAR) {
        $pool = $payroll->serviceChargePool($period['period_id']);
    }
    if ($period['status'] === 'Computed' && hr_can('payroll.approve')) {
        $hr3Missing = $payroll->unscheduled($period['period_id']); // the approver ticks that they checked these people
    }
    if ($period['status'] === 'Approved') {
        $voucher = $payroll->voucher($period['period_id']);
    }
}
$periods = $payroll->all();
$suggested = $payroll->suggestedDates();

require APP_ROOT . '/resources/views/payroll/periods.php';
