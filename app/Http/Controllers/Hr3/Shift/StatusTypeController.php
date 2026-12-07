<?php

/**
 * HR3 Shift request statuses (/hr3/shift/status-type.php through public/router.php, which signs the user in first). schedule.manage,
 * department scope. The rules are in app/Hr3/Shift/RequestStatusService.php; the page is
 * resources/views/hr3/shift/status-type.php. Pending, approved, rejected and cancelled are built in: their description
 * and active flag can change, never their name, and they are never deleted. A status used by a shift request is kept.
 */

use Atiera\Exceptions\ValidationException;
use Atiera\Hr3\Shift\RequestStatusService;

require_once APP_ROOT . '/app/Support/system/hr.php';
if (!hr_scope_at_least('schedule.manage', 'department')) {
    hr_forbidden();
}
$statusService = new RequestStatusService();

if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');
    $id = hr_in('status_id');
    $before = $id !== '' ? $statusService->find($id) : null;
    if ($action === 'save') {
        try {
            hr_flash('success', $statusService->save($before, $id, mb_substr(hr_in('status_name'), 0, 32), mb_substr(hr_in('description'), 0, 255), hr_in('is_active') !== ''));
        } catch (ValidationException $e) {
            hr_flash('danger', $e->getMessage());
            hr_redirect(hr_self(['edit' => $id !== '' ? $id : 'new']));
        }
    }
    if ($action === 'delete') {
        try {
            $statusService->delete($before, $id);
            hr_flash('success', 'Status deleted.');
        } catch (ValidationException $e) {
            hr_flash('danger', $e->getMessage());
        }
    }
    hr_redirect(hr_self());
}

$statuses = $statusService->all();
$edit = hr_get('edit');
$editing = $edit !== '' ? ($edit === 'new' ? [] : $statusService->find($edit)) : null;
$isSystem = static fn (array $s): bool => RequestStatusService::isSystem($s);
// Values for the edit modal (hr_edit_attrs): built-in statuses keep their name.
$statusValues = static fn (array $s): array => ['status_id' => $s['status_id'] ?? '', 'status_name' => $s['status_name'], 'description' => $s['description'] ?? '',
    'is_active' => (int) $s['is_active'], '__lock' => isset($s['status_id']) && $isSystem($s) ? ['status_name'] : [], '__show' => isset($s['status_id']) && $isSystem($s) ? ['builtin'] : []];

require APP_ROOT . '/resources/views/hr3/shift/status-type.php';
