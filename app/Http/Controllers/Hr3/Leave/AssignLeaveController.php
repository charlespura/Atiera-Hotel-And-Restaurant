<?php

/**
 * HR3 Leave requests (/hr3/leave/assign-leave.php through public/router.php, which signs the user in first): file leave, decide it and
 * cancel it. Every rule is in app/Support/hr3/leave.php (docs/hr3-processes.md), reached through
 * app/Hr3/Leave/LeaveRequestService.php; this page only collects the input and shows the result
 * (resources/views/hr3/leave/assign-leave.php).
 *   leave.request:  file your own leave. It goes to your approver. You may cancel it while it is pending, or
 *                   approved leave before it starts (the days go back to your balance).
 *   leave.approve:  department (or all) scope. Approve or reject pending leave of your department, never your
 *                   own. Leave you file for someone in your department is approved at once. You may cancel
 *                   their pending or approved leave with a reason (approved days go back to the balance).
 * Requests are never deleted. Before deciding, the approver sees blackout dates and short staffing
 * (hr3_leave_coverage()). ?id= opens one request (notifications, My approvals and the dashboard link here).
 */

use Atiera\Hr3\Leave\LeaveRequestService;

require_once APP_ROOT . '/app/Support/hr3/leave.php';
require_once APP_ROOT . '/app/Support/fin/fin.php'; // erp_tabs(), erp_stat()
require_once APP_ROOT . '/config/heartbeat.php';
hr_require_any('leave.request', 'leave.approve');
updateModuleHeartbeat('Leave Management');

$leaves = new LeaveRequestService();
$me = hr_me();
$myEmployeeId = (string) ($me['employee_id'] ?? '');
$isApprover = hr_scope_at_least('leave.approve', 'department');

/** The uploaded attachment (PDF or image up to 5 MB, stored privately in storage/private/hr/leave): [stored name or null, error or null]. */
function leave_page_attachment(): array
{
    if (!isset($_FILES['attachment']) || ($_FILES['attachment']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return [null, null];
    }
    try {
        return [hr3_store_upload($_FILES['attachment'], 'leave'), null];
    } catch (Throwable $error) {
        return [null, $error->getMessage()];
    }
}

if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');
    $id = (int) hr_in('leave_request_id');

    if ($action === 'file') {
        hr_require_any('leave.request', 'leave.approve');
        $target = hr3_person(hr_in('employee_id') !== '' ? hr_in('employee_id') : $myEmployeeId);
        $own = $target && (string) $target['employee_id'] === $myEmployeeId;
        if (!$target || ($own ? !hr_can('leave.request') : !hr3_can_decide('leave.approve', $target))) {
            hr_flash('danger', $own || !$isApprover ? 'Your account is not linked to an employee record. Please contact HR.' : 'Choose an employee in your department.');
            hr_redirect(hr_self(['new' => 1]));
        }
        [$attachment, $uploadError] = leave_page_attachment();
        if ($uploadError) {
            hr_flash('danger', $uploadError);
            hr_redirect(hr_self(['new' => 1]));
        }
        $result = $leaves->file($target['employee_id'], (int) hr_in('leave_type_id'), hr_in('start_date'), hr_in('end_date'), hr_in('half_day') ?: null, hr_in('reason'), $attachment);
        if (!$result['ok']) {
            hr_flash('danger', implode(' ', $result['errors']));
            hr_redirect(hr_self(['new' => 1]));
        }
        $days = hr3_num((float) $result['days']);
        $message = $result['status'] === 'Approved' ? "Leave filed and approved ($days work day(s))."
            : ($own ? "Leave request sent: $days work day(s). It waits for your approver." : "Leave filed ($days work day(s)). It waits for approval.");
        hr_flash('success', $message . ($result['warnings'] ? ' Note: ' . implode(' ', $result['warnings']) : ''));
        hr_redirect(hr_self(['id' => $result['id']]));
    }

    if (in_array($action, ['approve', 'reject'], true)) {
        $result = $leaves->decide($id, $action === 'approve', hr_in('review_note'));
        hr_flash($result['ok'] ? 'success' : 'danger', $result['message']);
    }

    if ($action === 'cancel') {
        $result = $leaves->cancel($id, hr_in('cancel_reason'));
        hr_flash($result['ok'] ? 'success' : 'danger', $result['message']);
    }
    hr_redirect(hr_in('back') === 'list' ? hr_self(['tab' => hr_in('tab')]) : hr_self($id ? ['id' => $id] : []));
}

/* ---------------------------------------------------------------- one request */
$view = hr_get('id') !== '' ? $leaves->find((int) hr_get('id')) : null;
if (hr_get('id') !== '' && (!$view || !$leaves->isVisible($view))) {
    hr_forbidden('This leave request is not yours or in your department.');
}

/* ---------------------------------------------------------------- lists */
$tabs = [];
if (hr_can('leave.request') && !empty($me['employee_id'])) {
    $tabs['mine'] = ['My leave', null];
}
$stats = [];
if ($isApprover) {
    $summary = $leaves->approverSummary($myEmployeeId);
    $tabs['approve'] = ['To approve', $summary['to_approve']];
    $tabs['all'] = ['All requests', null];
    $stats = $summary['stats'];
}
$tab = $tabs ? erp_current_tab($tabs) : 'mine';
if (!$tabs && !$view) {
    hr_forbidden('Your account is not linked to an employee record. Please contact HR.');
}
$requests = $leaves->requests($tab, $myEmployeeId);
foreach ($requests as &$request) {
    $request['days_text'] = LeaveRequestService::daysText($request);
    // The approver sees blackout dates and short staffing before deciding.
    $request['coverage'] = $tab === 'approve' ? $leaves->coverageWarnings($request) : [];
}
unset($request);

$mine = $canDecide = $canCancel = false;
$warnings = [];
if ($view) {
    $view['days_text'] = LeaveRequestService::daysText($view);
    $mine = $leaves->isMine($view);
    $canDecide = $view['status'] === 'Pending' && hr3_can_decide('leave.approve', $view);
    $warnings = $view['status'] === 'Pending' && !$mine ? $leaves->coverageWarnings($view) : [];
    $canCancel = $leaves->canCancel($view);
}

/* ---------------------------------------------------------------- the file form */
$showForm = !$view && hr_get('new') !== '';
$myBalances = !empty($me['employee_id']) ? $leaves->balances($myEmployeeId, (int) date('Y')) : [];
$typeOptions = $showForm ? $leaves->typeOptions($me['employee_id'] ?? null, hr_can('leave.request'), $isApprover) : [];
$employeeOptions = $showForm && $isApprover ? hr_employee_options('leave.approve', hr_get('employee') ?: ($me['employee_id'] ?? '')) : '';

require APP_ROOT . '/resources/views/hr3/leave/assign-leave.php';
