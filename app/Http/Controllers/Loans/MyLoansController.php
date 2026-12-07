<?php

/**
 * Self-Service → My loans (public/loans/myLoans.php, which signs the user in first): ask for an active company
 * loan type, follow it, and see every company or agency loan with what is left and the payrolls still to come.
 * Rules: app/Loans/LoanService.php and app/Support/loans.php; the page is resources/views/loans/my-loans.php.
 * HR approves on loans/requests.php; Finance pays out in FIN → Payments.
 */

use Atiera\Exceptions\ValidationException;
use Atiera\Loans\LoanService;

require_once APP_ROOT . '/app/Support/loans.php';
hr_require('loan.request');

$me = hr_me();
$employee = hr_employee($me['employee_id'] ?? null);
$loanService = new LoanService();

if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');
    if ($action === 'request') {
        try {
            hr_flash('success', $loanService->request($employee, $me, hr_in('loan_type'), round(hr_num('amount'), 2), (int) hr_num('installments'), hr_in('reason')));
        } catch (ValidationException $e) {
            hr_flash('danger', $e->getMessage());
        }
    }
    if ($action === 'cancel') {
        $updated = $loanService->cancelOwn(hr_in('loan_id'), $me['employee_id'] ?? '');
        hr_flash($updated ? 'info' : 'warning', $updated ? 'Request cancelled.' : 'Only your own pending requests can be cancelled.');
    }
    hr_redirect(hr_self());
}

[$loans, $owed] = $loanService->mine($me['employee_id'] ?? '');
$limits = $employee ? loan_limits($employee) : ['max_amount' => 0, 'max_installments' => 12];
$companyLoanTypes = array_column(loan_types('Company'), 'name');
$hasOpenCompany = (bool) array_filter($loans, static fn ($l) => loan_is_company($l['loan_type']) && in_array($l['status'], ['Pending', 'Approved', 'Active'], true));

require APP_ROOT . '/resources/views/loans/my-loans.php';
