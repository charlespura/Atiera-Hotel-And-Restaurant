<?php

/**
 * HR4 Salary adjustments (/hr4/compensation/adjustments.php through public/router.php, which signs the user in first): propose a new
 * salary; another approver approves or rejects it. The rules are in app/Hr4/Compensation/AdjustmentService.php;
 * the page is resources/views/hr4/compensation/adjustments.php.
 */

use Atiera\Hr4\Compensation\AdjustmentService;
use Atiera\Exceptions\ValidationException;

require_once APP_ROOT . '/app/Support/system/hr.php';
hr_require_any('compensation.manage', 'compensation.approve');

$me = hr_me();
$adjustments = new AdjustmentService();

if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');
    if ($action === 'propose') {
        hr_require('compensation.manage');
        try {
            $adjustments->propose(hr_in('employee_id'), hr_num('proposed_salary'), hr_in('reason'), hr_date_in('effective_date'), $me['user_id']);
            hr_flash('success', 'Adjustment proposed. An approver must review it.');
        } catch (ValidationException $e) {
            hr_flash($e->getCode() === 1 ? 'warning' : 'danger', $e->getMessage());
        }
    }
    if (in_array($action, ['approve', 'reject'], true)) {
        hr_require('compensation.approve');
        try {
            $adjustments->decide(hr_in('adjustment_id'), $action, $me);
            hr_flash('success', $action === 'approve' ? 'Approved. The new salary is used from the next payroll computation.' : 'Adjustment rejected.');
        } catch (ValidationException $e) {
            hr_flash($e->getCode() === 1 ? 'warning' : 'danger', $e->getMessage());
        }
    }
    hr_redirect(hr_self());
}

$rows = $adjustments->all();

require APP_ROOT . '/resources/views/hr4/compensation/adjustments.php';
