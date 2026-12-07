<?php

/**
 * Self-Service profile changes.
 *   ess.profile.update:  ask to change my phone, personal email, preferred name or emergency contact.
 *   ess.request.approve: approve (the change is applied) or reject others' requests in my scope.
 * (/hr2/ess/profile-requests.php through public/router.php, which signs the user in first.)
 * The rules are in app/Hr2/Ess/ProfileRequestService.php and app/Support/shared/profile.php; the page is resources/views/hr2/ess/profile-requests.php.
 */

use Atiera\Hr2\Ess\ProfileRequestService;

require_once APP_ROOT . '/app/Support/system/hr.php';
require_once APP_ROOT . '/app/Support/shared/profile.php';
hr_require_any('ess.profile.update', 'ess.request.approve');

$me = hr_me();
$fields = profile_request_fields();
$labels = array_map(static fn (array $field): string => $field[0], $fields);
$requests = new ProfileRequestService();

if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');
    if ($action === 'request') {
        hr_require('ess.profile.update');
        [$type, $message] = profile_request_submit($me, hr_in('field_name'), hr_in('new_value'), hr_in('reason'));
        hr_flash($type, $message);
    }
    if (in_array($action, ['approve', 'reject'], true)) {
        $request = $requests->pending(hr_in('request_id'));
        if (!$request) {
            hr_flash('warning', 'This request is no longer pending.');
        } else {
            hr_require('ess.request.approve', hr_target($request));
            try {
                $requests->decide($request, $action === 'approve', $me);
                hr_flash('success', 'Request ' . ($action === 'approve' ? 'approved and applied.' : 'rejected.'));
            } catch (RuntimeException $error) {
                hr_flash('danger', $error->getMessage());
            }
        }
    }
    hr_redirect(hr_self());
}

$mine = $requests->mine($me['employee_id'] ?? '');
$queue = [];
if (hr_can('ess.request.approve')) {
    [$where, $params] = hr_scope_filter('ess.request.approve');
    $queue = $requests->queue($me['employee_id'] ?? '', $where, $params);
}
$employee = hr_employee($me['employee_id']);

require APP_ROOT . '/resources/views/hr2/ess/profile-requests.php';
