<?php

/**
 * HR1 Manpower requests (/hr1/recruitment/requisitions.php through public/router.php, which signs the user in first): managers ask for
 * headcount, approvers approve or reject it against the FIN salaries budget. The rules are in
 * app/Hr1/Recruitment/RequisitionService.php; the page is resources/views/hr1/recruitment/requisitions.php.
 */

use Atiera\Exceptions\ValidationException;
use Atiera\Hr1\Recruitment\RequisitionService;

require_once APP_ROOT . '/app/Support/fin/fin.php'; // FIN budget check on approval (5100 Salaries and wages)
hr_require_any('recruitment.requisition.create', 'recruitment.requisition.approve');

$me = hr_me();
$canCreate = hr_can('recruitment.requisition.create');
$canApprove = hr_can('recruitment.requisition.approve');
$createScope = hr_scope('recruitment.requisition.create');
$requisitionService = new RequisitionService();

if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');

    if ($action === 'create' && $canCreate) {
        $departmentId = $createScope === 'all' ? hr_in('department_id') : (string) $me['department_id'];
        try {
            hr_flash('success', $requisitionService->create($me, $departmentId, [
                'position_id' => hr_in('position_id'),
                'slots' => hr_in('slots', '1'),
                'salary_min' => hr_num('salary_min'),
                'salary_max' => hr_num('salary_max'),
                'contract_type_id' => hr_in('contract_type_id'),
                'reason' => hr_in('reason'),
                'needed_by' => hr_date_in('needed_by'),
                'justification' => hr_in('justification'),
            ]));
        } catch (ValidationException $e) {
            hr_flash('danger', $e->getMessage());
        }
    }

    if (in_array($action, ['approve', 'reject', 'cancel'], true)) {
        $req = $requisitionService->find(hr_in('id'));
        if (!$req || $req['status'] !== 'Pending') {
            hr_flash('warning', 'This request is no longer pending.');
        } elseif ($action === 'cancel') {
            if ($req['requested_by'] !== $me['user_id']) {
                hr_forbidden();
            }
            $requisitionService->cancel($req);
            hr_flash('info', 'Request cancelled.');
        } else {
            if (!$canApprove) {
                hr_forbidden();
            }
            try {
                hr_flash('success', $requisitionService->decide($me, $req, $action, hr_in('note'), mb_substr(hr_in('budget_reason'), 0, 500)));
            } catch (ValidationException $e) {
                hr_flash('danger', $e->getMessage());
            }
        }
    }
    hr_redirect(hr_self(['status' => hr_get('status')]));
}

$status = hr_get('status');
[$counts, $requisitions] = $requisitionService->list($me, $canApprove && hr_scope('recruitment.requisition.approve') === 'all', $createScope, $status);
$contracts = $requisitionService->contracts();
$myDepartment = $me['department_id'] ? $requisitionService->departmentName($me['department_id']) : null;

require APP_ROOT . '/resources/views/hr1/recruitment/requisitions.php';
