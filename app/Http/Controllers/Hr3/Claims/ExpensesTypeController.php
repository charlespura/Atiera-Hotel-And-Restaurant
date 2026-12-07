<?php

/**
 * HR3 Claim expense types (/hr3/claims/expenses-type.php through public/router.php, which signs the user in first; claims.approve,
 * department scope to view; all departments to change): the kinds of expense a claim line can be, with the most
 * allowed per line and whether a receipt is required. The claim rules (app/Support/hr3/claims.php) check both when a
 * claim is submitted. Deleting a type used in claims switches it off. Rules: app/Hr3/Claims/ExpenseTypeService.php;
 * page: resources/views/hr3/claims/expenses-type.php.
 */

use Atiera\Hr3\Claims\ExpenseTypeService;
use Atiera\Exceptions\ValidationException;

require_once APP_ROOT . '/app/Support/system/hr.php';

$expenseTypes = new ExpenseTypeService();
// Expense types are set by company-wide claims staff (claims.approve: all).
$canEditExpenseTypes = hr_scope('claims.approve') === 'all';

if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');
    $id = hr_in('expense_type_id');
    if (!$canEditExpenseTypes) {
        hr_flash('danger', 'Only Finance or Admin can change expense types.');
        hr_redirect(hr_self());
    }
    if ($action === 'save') {
        $input = [];
        foreach (['expense_name', 'description', 'is_active', 'max_amount', 'receipt_required'] as $field) {
            $input[$field] = hr_in($field);
        }
        try {
            hr_flash('success', $expenseTypes->save($id, ExpenseTypeService::clean($input)));
        } catch (ValidationException $refused) {
            hr_flash('danger', $refused->getMessage());
            hr_redirect(hr_self(['edit' => $id !== '' ? $id : 'new']));
        }
    }
    if ($action === 'delete') {
        try {
            hr_flash('success', $expenseTypes->delete($id));
        } catch (ValidationException $refused) {
            hr_flash('danger', $refused->getMessage());
        }
    }
    hr_redirect(hr_self());
}

$expenses = $expenseTypes->all();
$edit = $canEditExpenseTypes ? hr_get('edit') : '';
$editing = $edit !== '' ? ($edit === 'new' ? [] : $expenseTypes->find($edit)) : null;

require APP_ROOT . '/resources/views/hr3/claims/expenses-type.php';
