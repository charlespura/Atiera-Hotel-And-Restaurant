<?php

/**
 * HR3 Shifts (/hr3/shift/add-shift.php through public/router.php, which signs the user in first). The rules are in app/Hr3/Shift/ShiftService.php;
 * the page is resources/views/hr3/shift/add-shift.php.
 * schedule.manage, department scope, can look. Shifts are company-wide: only HR (schedule.manage for all departments)
 * adds, changes, switches off or deletes them.
 *   Times of a shift already worked (a schedule on a past date) never change: the late, undertime and overtime of
 *   those days were worked out with them. Rename it, or switch it off and create a new shift for the new times.
 *   A switched-off shift keeps its history but is not offered for new schedules.
 *   A shift assigned to employees is never deleted.
 */

use Atiera\Exceptions\ValidationException;
use Atiera\Hr3\Shift\ShiftService;

require_once APP_ROOT . '/app/Support/system/hr.php';
require_once APP_ROOT . '/app/Support/fin/fin.php';
if (!hr_scope_at_least('schedule.manage', 'department')) {
    hr_forbidden();
}
$canEdit = hr_scope('schedule.manage') === 'all';
$shiftService = new ShiftService();

if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');
    $id = hr_in('shift_id');
    if (!$canEdit) {
        hr_flash('danger', 'Only HR can change shifts.');
        hr_redirect(hr_self());
    }
    $current = $shiftService->find($id);

    if ($action === 'save') {
        $row = [
            'shift_code' => mb_substr(hr_in('shift_code'), 0, 32),
            'name' => mb_substr(hr_in('name'), 0, 64),
            'start_time' => hr_in('start_time'),
            'end_time' => hr_in('end_time'),
            'break_minutes' => max(0, (int) hr_in('break_minutes', '0')),
            'is_overnight' => hr_in('is_overnight') !== '' ? 1 : 0,
        ];
        try {
            hr_flash('success', $shiftService->save($current, $row));
        } catch (ValidationException $e) {
            hr_flash($e->getCode() === 1 ? 'warning' : 'danger', $e->getMessage());
            hr_redirect(hr_self(['edit' => $current ? $id : 'new']));
        }
    }

    if ($action === 'toggle_active' && $current) {
        hr_flash('success', 'Shift switched ' . ($shiftService->toggleActive($current) ? 'on' : 'off') . '.');
    }

    if ($action === 'delete') {
        if (!$current) {
            hr_flash('danger', 'Shift not found.');
        } else {
            try {
                $shiftService->delete($current);
                hr_flash('success', 'Shift deleted.');
            } catch (ValidationException $e) {
                hr_flash('warning', $e->getMessage());
            }
        }
    }
    hr_redirect(hr_self());
}

$shifts = $shiftService->all();
$edit = hr_get('edit');
$editing = $canEdit && $edit !== '' ? ($edit === 'new' ? [] : (array_values(array_filter($shifts, static fn ($s) => $s['shift_id'] === $edit))[0] ?? null)) : null;
$time = static fn ($t): string => $t ? date('g:i A', strtotime((string) $t)) : '—';
$active = count(array_filter($shifts, static fn ($s) => (int) $s['is_active']));
// Values for the edit modal (hr_edit_attrs).
$shiftDefaults = ['break_minutes' => 0, 'is_overnight' => 0];
$shiftValues = static fn (array $s): array => ['shift_id' => $s['shift_id'] ?? '', 'shift_code' => $s['shift_code'] ?? '', 'name' => $s['name'] ?? '',
    'start_time' => substr((string) ($s['start_time'] ?? ''), 0, 5), 'end_time' => substr((string) ($s['end_time'] ?? ''), 0, 5),
    'break_minutes' => (int) $s['break_minutes'], 'is_overnight' => (int) $s['is_overnight'], '__show' => (int) ($s['used'] ?? 0) ? ['used'] : []];

require APP_ROOT . '/resources/views/hr3/shift/add-shift.php';
