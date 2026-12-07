<?php

/**
 * HR3 Leave types (/hr3/leave/leave-type.php through public/router.php, which signs the user in first; leave.approve, department scope, can
 * look). Only HR (leave.balance.manage for all departments) adds, changes or deletes them. Each type's rules are read
 * by app/Support/hr3/leave.php:
 *   balance_rule  yearly (needs a yearly balance), per_event (each time up to the days; maternity, paternity) or
 *                 none (leave without pay); count_rule work_days or calendar_days; months of service needed; most
 *                 times per employee; carry-over limit; attachment needed above N days; file N days ahead;
 *                 convertible (unused days paid in cash at year end, SIL).
 * A type with leave requests or used balances is kept for the record. Rules: app/Hr3/Leave/LeaveTypeService.php;
 * page: resources/views/hr3/leave/leave-type.php.
 */

use Atiera\Exceptions\ValidationException;
use Atiera\Hr3\Leave\LeaveTypeService;

require_once APP_ROOT . '/app/Support/hr3/leave.php';
if (!hr_scope_at_least('leave.approve', 'department')) {
    hr_forbidden();
}

$leaveTypes = new LeaveTypeService();
$canEditTypes = hr_scope('leave.balance.manage') === 'all';
const LEAVE_TYPE_FIELDS = ['leave_name', 'description', 'max_days_per_year', 'gender', 'is_paid', 'balance_rule', 'count_rule', 'min_service_months',
    'max_events', 'carry_over_max', 'convertible', 'attachment_after_days', 'notice_days'];

if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');
    $id = (int) hr_in('leave_type_id');
    if (!$canEditTypes) {
        hr_flash('danger', 'Only HR can change leave types.');
        hr_redirect(hr_self());
    }
    if ($action === 'save') {
        $input = [];
        foreach (LEAVE_TYPE_FIELDS as $field) {
            $input[$field] = $field === 'is_paid' ? hr_in('is_paid', '1') : hr_in($field);
        }
        try {
            [, $added] = $leaveTypes->save($id, LeaveTypeService::clean($input));
        } catch (ValidationException $refused) {
            hr_flash('danger', $refused->getMessage());
            hr_redirect(hr_self(['edit' => $id ?: 'new']));
        }
        hr_flash('success', $added ? 'Leave type added. Give employees a balance in Credits and leave year when it needs one.' : 'Leave type updated.');
    }
    if ($action === 'delete') {
        try {
            $leaveTypes->delete($id);
            hr_flash('success', 'Leave type deleted.');
        } catch (ValidationException $refused) {
            hr_flash('danger', $refused->getMessage());
        }
    }
    hr_redirect(hr_self());
}

$types = $leaveTypes->all();
$edit = hr_get('edit');
$editing = $canEditTypes && $edit !== '' ? ($edit === 'new' ? [] : $leaveTypes->find((int) $edit)) : null;
$rulesText = [LeaveTypeService::class, 'rulesText'];
$balanceRules = LeaveTypeService::BALANCE_RULES;
$countRules = LeaveTypeService::COUNT_RULES;

require APP_ROOT . '/resources/views/hr3/leave/leave-type.php';
