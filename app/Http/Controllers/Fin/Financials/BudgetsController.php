<?php

/**
 * FIN Budget management.
 *   budget.view (department / all): budgets and what is left; department heads see their own department.
 *   budget.manage: set budgets per department and account for a year; copy last year's budgets.
 * Usage = Committed (approved purchase requests and open POs) + Actual (supplier bills, payroll, claims,
 * final pay). Purchase requests, direct bills and HR1 manpower requisitions are checked against it;
 * going over needs a Finance Manager (budget.override) and a written reason, listed here.
 * (/fin/financials/budgets.php through public/router.php, which signs the user in first.)
 * The rules are in app/Fin/Financials/BudgetService.php; the page is resources/views/fin/financials/budgets.php.
 */

use Atiera\Fin\Financials\BudgetService;

require_once APP_ROOT . '/app/Support/fin/fin.php';
hr_require_any('budget.view', 'budget.manage');

$me = hr_me();
$canManage = hr_can('budget.manage');
$year = max(2020, min(2100, (int) (hr_in('year') ?: date('Y'))));
$allDepartments = hr_scope('budget.view') === 'all' || $canManage;

$budgets = new BudgetService();
if (hr_is_post()) {
    hr_csrf_check();
    hr_require('budget.manage');
    $action = hr_in('action');
    try {
        if ($action === 'save') {
            $account = hr_in('account_code');
            $amount = $budgets->save($year, hr_in('department_id'), $account, hr_num('amount'), hr_in('notes'), $me['user_id']);
            hr_flash('success', "Budget saved: $account " . fin_account_name($account) . ' ' . hr_money($amount) . " for $year.");
        }
        if ($action === 'copy') {
            $copied = $budgets->copyFromLastYear($year, $me['user_id']);
            hr_flash($copied ? 'success' : 'info', $copied ? "$copied budget line(s) copied from " . ($year - 1) . '. Adjust them as needed.' : 'Nothing new to copy.');
        }
    } catch (RuntimeException $error) {
        hr_flash('danger', $error->getMessage());
    }
    hr_redirect(hr_self(['year' => $year]));
}

$department = $allDepartments ? null : ($me['department_id'] ?? '');
// Every department + account that has a budget or any usage this year.
$rows = $budgets->rows($year, $department);
$totals = ['budget' => 0, 'committed' => 0, 'actual' => 0];
foreach ($rows as $r) {
    foreach ($totals as $key => $_) {
        $totals[$key] += (float) $r[$key];
    }
}
$detail = hr_get('department') !== '' && hr_get('account') !== '' && ($allDepartments || hr_get('department') === ($me['department_id'] ?? null))
    ? $budgets->usage($year, hr_get('department'), hr_get('account')) : null;
$overrides = $budgets->overrides($year, $department);

/** Link to the record behind a budget usage row (used by the view). */
function usage_link(array $u): string
{
    [$id, $label, $no] = (new BudgetService())->source($u);
    return '<a class="hr-link" href="' . hr_e(erp_doc_url($u['source'], $id)) . '">' . hr_e($label . ' ' . ($no ?? '')) . '</a>';
}

require APP_ROOT . '/resources/views/fin/financials/budgets.php';
