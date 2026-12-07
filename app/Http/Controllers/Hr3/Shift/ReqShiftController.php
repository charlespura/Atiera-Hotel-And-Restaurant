<?php

/**
 * HR3 Shift requests (/hr3/shift/req-shift.php through public/router.php, which signs the user in first). schedule.request, own scope. The
 * rules live in app/Support/hr3/shift-requests.php, the lists in app/Hr3/Shift/ShiftRequestService.php; the page is
 * resources/views/hr3/shift/req-shift.php.
 *   Change of rest day, swap with a co-worker (the co-worker accepts first, then the manager), extra shift.
 *   An employee files for themselves; an approver (schedule.manage, department or all) files for someone in their
 *   department, and approves or rejects pending requests there, never their own. An approval changes the schedule
 *   once. Requests are cancelled while pending, never deleted. Tabs: mine, to approve, all of my scope.
 */

use Atiera\Hr3\Shift\ShiftRequestService;

require_once APP_ROOT . '/app/Support/system/hr.php';
require_once APP_ROOT . '/app/Support/hr3/shift-requests.php';
require_once APP_ROOT . '/app/Support/fin/fin.php'; // erp_tabs(), erp_stat()
hr_require_any('schedule.request', 'schedule.manage');

$requests = new ShiftRequestService();
$me = (string) ($_SESSION['employee_id'] ?? '');
$isApprover = hr_scope_at_least('schedule.manage', 'department');
$typeLabels = ShiftRequestService::TYPE_LABELS;
$typeLabel = static fn ($t): string => $typeLabels[hr3sr_type((string) $t)] ?? ucwords(str_replace('_', ' ', (string) $t));

if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');
    $id = hr_in('request_id');
    $result = null;
    if ($action === 'file') {
        $result = hr3sr_file([
            'employee_id' => $isApprover ? hr_in('employee_id', $me) : $me,
            'request_type' => hr_in('request_type'), 'request_date' => hr_in('request_date'),
            'other_date' => hr_in('other_date'), 'shift_id' => hr_in('shift_id'),
            'swap_employee_id' => hr_in('swap_employee_id'), 'notes' => mb_substr(hr_in('notes'), 0, 1000),
        ]);
    } elseif ($action === 'approve' || $action === 'reject') {
        $result = hr3sr_decide($id, $action === 'approve', mb_substr(hr_in('review_note'), 0, 500));
    } elseif ($action === 'peer_accept' || $action === 'peer_decline') {
        $result = hr3sr_peer($id, $action === 'peer_accept');
    } elseif ($action === 'cancel') {
        // One request, or the ones ticked in the list (pending only; decided ones stay for the record).
        $result = $requests->cancel(array_values(array_filter(array_map('strval', (array) ($_POST['request_ids'] ?? [$id])))));
    }
    if ($result) {
        hr_flash($result['ok'] ? 'success' : 'warning', $result['message'] . (!empty($result['warnings']) ? ' ' . implode(' ', (array) $result['warnings']) : ''));
    }
    hr_redirect(hr_in('back') === 'list' || $id === '' || $action === 'file' ? hr_self(['tab' => hr_in('tab') ?: null]) : hr_self(['id' => $id]));
}

$detail = static function (array $r): string {
    $parts = [];
    if (!empty($r['other_date'])) {
        $parts[] = 'Works instead on ' . hr_date($r['other_date']);
    }
    if (!empty($r['swap_employee_id'])) {
        $parts[] = 'Swap with ' . ($r['swap_name'] ?: 'co-worker') . ' (' . strtolower((string) $r['peer_status']) . ')';
    }
    return implode(' · ', $parts);
};
$shiftText = static fn (array $r): string => $r['shift_id'] ? $r['shift_code'] . ' ' . $r['shift_name'] . ' (' . date('g:i A', strtotime($r['start_time'])) . ' – ' . date('g:i A', strtotime($r['end_time'])) . ')' : '—';

$view = null;
if (hr_get('id') !== '') {
    $view = $requests->find(hr_get('id'));
    if (!$view || !ShiftRequestService::isVisible($view, $me, $isApprover)) {
        hr_forbidden();
    }
}

$mine = $requests->mine($me);
$scoped = $isApprover ? $requests->scoped() : [];
$toApprove = array_values(array_filter($scoped, static fn ($r) => $r['status'] === 'pending' && (string) $r['employee_id'] !== $me));
$tabs = ['mine' => ['My requests', count($mine)]];
if ($isApprover) {
    $tabs['approve'] = ['To approve', count($toApprove)];
    $tabs['all'] = ['All requests', null];
}
$tab = erp_current_tab($tabs);
$rows = ['mine' => $mine, 'approve' => $toApprove, 'all' => $scoped][$tab];
$statBase = $isApprover ? $scoped : $mine;
$count = static fn (string $s): int => count(array_filter($statBase, static fn ($r) => $r['status'] === $s));

$requestTypes = $requests->requestTypes();
$shifts = $requests->activeShifts();
$coworkers = $requests->coworkers($me);
$actions = static function (array $r, string $back = '') use ($me, $isApprover): string {
    $id = hr_e($r['request_id']);
    $hidden = hr_csrf_field() . '<input type="hidden" name="request_id" value="' . $id . '">' . ($back !== '' ? '<input type="hidden" name="back" value="list"><input type="hidden" name="tab" value="' . hr_e($back) . '">' : '');
    $html = '';
    if ($r['status'] !== 'pending') {
        return '';
    }
    if ((string) ($r['swap_employee_id'] ?? '') === $me && $r['peer_status'] === 'Pending') {
        $html .= '<form method="post" class="hr-inline-form">' . $hidden
            . '<button class="ui-action ui-action-approve" type="submit" name="action" value="peer_accept">Accept swap</button>'
            . '<button class="ui-action ui-action-reject" type="submit" name="action" value="peer_decline">Decline</button></form>';
    }
    if ($isApprover && (string) $r['employee_id'] !== $me && hr_can('schedule.manage', hr_target($r))) {
        $html .= ShiftRequestService::waitsForPeer($r) ? hr_badge('Waiting for co-worker')
            : '<form method="post" class="hr-inline-form" style="flex-wrap:wrap">' . $hidden
                . '<input class="hr-input" name="review_note" maxlength="500" placeholder="Note (optional)" aria-label="Note for this decision" style="max-width:160px">'
                . '<button class="ui-action ui-action-approve" type="submit" name="action" value="approve">Approve</button>'
                . '<button class="ui-action ui-action-reject" type="submit" name="action" value="reject">Reject</button></form>';
    }
    if ((string) $r['employee_id'] === $me || ($isApprover && hr_can('schedule.manage', hr_target($r)))) {
        $html .= '<form method="post" class="hr-inline-form">' . $hidden . '<input type="hidden" name="action" value="cancel">'
            . '<button class="ui-action ui-action-delete" type="submit" data-ui-confirm="Cancel this request?" data-ui-confirm-message="The pending request of '
            . hr_e($r['employee_name']) . ' for ' . hr_e(hr_date($r['request_date'])) . ' will be cancelled." data-ui-confirm-accept="Cancel request">Cancel</button></form>';
    }
    return $html;
};

require APP_ROOT . '/resources/views/hr3/shift/req-shift.php';
