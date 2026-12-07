<?php

/**
 * HR4 Loans and cash advances (/hr4/loans/requests.php through public/router.php, which signs the user in first).
 *   HR head (loan.approve)          approves or rejects company loan requests; an approved loan
 *                                   becomes a FIN payment voucher (Finance pays it out)
 *   Payroll officer (loan.manage)   enters government loans from the agency's billing, sees every loan,
 *                                   stops deductions with a note
 * Nobody approves their own loan. Rules: app/Hr4/Loans/LoanService.php and app/Support/hr4/loans.php; the page is
 * resources/views/hr4/loans/requests.php.
 */

use Atiera\Exceptions\ValidationException;
use Atiera\Hr4\Loans\LoanService;

require_once APP_ROOT . '/app/Support/hr4/loans.php';
require_once APP_ROOT . '/app/Support/fin/fin.php';
hr_require_any('loan.approve', 'loan.manage');

$me = hr_me();
$governmentLoanTypes = array_column(loan_types('Government'), 'name');
$loanService = new LoanService();

if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');
    $loan = $loanService->find(hr_in('loan_id'));
    $note = mb_substr(hr_in('note'), 0, 500);

    if (in_array($action, ['approve', 'reject'], true)) {
        if (!$loan || $loan['status'] !== 'Pending') {
            hr_flash('warning', 'This request is no longer pending.');
        } else {
            hr_require('loan.approve', hr_target($loan));
            try {
                hr_flash('success', $loanService->decide($loan, $action, $note, $me));
            } catch (ValidationException $e) {
                hr_flash('danger', $e->getMessage());
            }
        }
    }

    if ($action === 'cancel') {
        if (!$loan || $loan['status'] !== 'Approved' || $loan['released_at']) {
            hr_flash('warning', 'Only an approved loan that Finance has not paid out yet can be cancelled.');
        } else {
            hr_require('loan.approve', hr_target($loan));
            $loanService->cancel($loan, $note);
            hr_flash('info', 'Loan ' . $loan['loan_no'] . ' cancelled; its FIN payment voucher was voided.');
        }
    }

    if ($action === 'stop') {
        if (!$loan || $loan['status'] !== 'Active') {
            hr_flash('warning', 'Only an active loan can be stopped.');
        } elseif ($note === '') {
            hr_flash('danger', 'Say why deductions stop (for example: paid in full at the cashier).');
        } else {
            hr_require('loan.manage', hr_target($loan));
            $loanService->stop($loan, $note);
            hr_flash('info', 'Deductions for ' . $loan['loan_no'] . ' stopped. Recompute any open payroll that already took an installment.');
        }
    }

    if ($action === 'add_government') {
        hr_require('loan.manage');
        try {
            hr_flash('success', $loanService->addGovernment(['employee_id' => hr_in('employee_id'), 'loan_type' => hr_in('loan_type'), 'monthly' => hr_num('monthly_amortization'),
                'months' => hr_num('months'), 'start' => hr_date_in('start_date'), 'reference' => hr_in('reference_no')], $governmentLoanTypes, $me));
        } catch (ValidationException $e) {
            hr_flash('danger', $e->getMessage());
        }
    }
    hr_redirect(hr_self(array_filter(['show' => hr_get('show')])));
}

$queue = [];
$approved = [];
if (hr_can('loan.approve')) {
    [$queue, $approved] = $loanService->approvalQueues();
}
$show = in_array(hr_get('show'), LoanService::SHOW, true) ? hr_get('show') : 'open';
$all = [];
if (hr_can_any('loan.manage', 'loan.approve')) {
    $all = $loanService->list(hr_can('loan.manage') ? 'loan.manage' : 'loan.approve', $show);
}
$outstanding = $loanService->outstanding();

require APP_ROOT . '/resources/views/hr4/loans/requests.php';
