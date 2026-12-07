<?php

/**
 * HR3 Holidays (/hr3/shift/holiday.php through public/router.php, which signs the user in first). The rules are in
 * app/Hr3/Shift/HolidayService.php; the page is resources/views/hr3/shift/holiday.php.
 * schedule.manage, department scope, can look. Holidays are company-wide: only HR (schedule.manage for all
 * departments) adds, changes or deletes them and their types.
 *   A holiday type's pay rule is how payroll pays work on that day (app/Support/hr4/hr4.php): regular +100%,
 *   special +30%, none = a normal day.
 *   Copy recurring: the fixed-date recurring holidays of a year are copied to the next year. Holidays that move
 *   every year (Holy Week, the Eids, Chinese New Year, National Heroes Day) are entered from the proclamation.
 *   A holiday type used by holidays is kept.
 */

use Atiera\Exceptions\ValidationException;
use Atiera\Hr3\Shift\HolidayService;

require_once APP_ROOT . '/app/Support/system/hr.php';
require_once APP_ROOT . '/app/Support/fin/fin.php'; // erp_tabs(), erp_stat()
if (!hr_scope_at_least('schedule.manage', 'department')) {
    hr_forbidden();
}
$canEdit = hr_scope('schedule.manage') === 'all';
const HOLIDAY_PAY_RULES = HolidayService::PAY_RULES;
$holidayService = new HolidayService();

if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');
    if (!$canEdit) {
        hr_flash('danger', 'Only HR can change holidays.');
        hr_redirect(hr_self());
    }
    $userId = (string) ($_SESSION['user_id'] ?? '');

    if ($action === 'copy_recurring') {
        $fromYear = (int) hr_in('year');
        $copied = $holidayService->copyRecurring($fromYear, $userId);
        hr_flash('success', "$copied holiday(s) copied to " . ($fromYear + 1) . '. Add the holidays that move every year (Holy Week, the Eids, Chinese New Year, National Heroes Day) from the proclamation.');
        hr_redirect(hr_self(['year' => $fromYear + 1]));
    }

    if ($action === 'save_holiday') {
        $id = hr_in('holiday_id');
        $row = [
            'holiday_type_id' => hr_in('holiday_type_id'),
            'holiday_name' => mb_substr(hr_in('holiday_name'), 0, 200),
            'holiday_date' => hr_date_in('holiday_date'),
            'description' => mb_substr(hr_in('description'), 0, 1000),
            'is_recurring_yearly' => hr_in('is_recurring_yearly') !== '' ? 1 : 0,
            'status' => hr_in('status') === 'Inactive' ? 'Inactive' : 'Active',
        ];
        $before = $id !== '' ? $holidayService->findHoliday($id) : null;
        try {
            hr_flash('success', $holidayService->saveHoliday($before, $row, $userId));
        } catch (ValidationException $e) {
            hr_flash('danger', $e->getMessage());
            hr_redirect(hr_self(['edit' => $before ? $id : 'new']));
        }
        hr_redirect(hr_self(['year' => substr($row['holiday_date'], 0, 4)]));
    }

    if ($action === 'delete_holiday') {
        $h = $holidayService->findHoliday(hr_in('holiday_id'));
        if ($h) {
            $holidayService->deleteHoliday($h);
            hr_flash('success', 'Holiday deleted.');
        }
        hr_redirect(hr_self(['year' => $h ? substr($h['holiday_date'], 0, 4) : null]));
    }

    if ($action === 'save_type') {
        $id = hr_in('type_id');
        $color = hr_in('color_code');
        $row = [
            'type_name' => mb_substr(hr_in('type_name'), 0, 100),
            'description' => mb_substr(hr_in('description'), 0, 1000),
            'color_code' => preg_match('/^#[0-9a-fA-F]{6}$/', $color) ? $color : '#3b82f6',
            'is_paid' => hr_in('is_paid') !== '' ? 1 : 0,
            'pay_rule' => isset(HOLIDAY_PAY_RULES[hr_in('pay_rule')]) ? hr_in('pay_rule') : 'none',
        ];
        $before = $id !== '' ? $holidayService->findType($id) : null;
        try {
            hr_flash('success', $holidayService->saveType($before, $row));
        } catch (ValidationException $e) {
            hr_flash('danger', $e->getMessage());
            hr_redirect(hr_self(['tab' => 'types', 'edit' => $before ? $id : 'new']));
        }
        hr_redirect(hr_self(['tab' => 'types']));
    }

    if ($action === 'delete_type') {
        try {
            $holidayService->deleteType($holidayService->findType(hr_in('type_id')));
            hr_flash('success', 'Holiday type deleted.');
        } catch (ValidationException $e) {
            hr_flash('danger', $e->getMessage());
        }
        hr_redirect(hr_self(['tab' => 'types']));
    }
    hr_redirect(hr_self());
}

$year = (int) hr_get('year', date('Y'));
$year = $year >= 2000 && $year <= 2100 ? $year : (int) date('Y');
$month = (int) hr_get('month');
$types = $holidayService->types();
$typeMap = array_column($types, 'type_name', 'holiday_type_id');
$holidays = $holidayService->holidays($year, $month);
$stats = $holidayService->stats();
$next = $holidayService->next();

$tabs = ['holidays' => ['Holidays', count($holidays)], 'types' => ['Holiday types', count($types)]];
$tab = erp_current_tab($tabs);
$edit = hr_get('edit');
$editing = null;
if ($canEdit && $edit !== '') {
    $editing = $edit === 'new' ? [] : ($tab === 'types' ? $holidayService->findType($edit) : $holidayService->findHoliday($edit));
}
// Values for the edit modals (hr_edit_attrs).
$holidayDefaults = ['status' => 'Active', 'is_recurring_yearly' => 0, 'holiday_type_id' => ''];
$typeDefaults = ['color_code' => '#3b82f6', 'is_paid' => 1, 'pay_rule' => 'none'];
$holidayValues = static fn (array $h): array => ['holiday_id' => $h['holiday_id'] ?? '', 'holiday_name' => $h['holiday_name'] ?? '', 'holiday_date' => $h['holiday_date'] ?? '',
    'holiday_type_id' => $h['holiday_type_id'], 'status' => $h['status'], 'description' => $h['description'] ?? '', 'is_recurring_yearly' => (int) $h['is_recurring_yearly'],
    '__labels' => ['holiday_type_id' => $h['type_name'] ?? '']];
$typeValues = static fn (array $t): array => ['type_id' => $t['holiday_type_id'] ?? '', 'type_name' => $t['type_name'] ?? '', 'pay_rule' => $t['pay_rule'],
    'color_code' => $t['color_code'], 'description' => $t['description'] ?? '', 'is_paid' => (int) $t['is_paid']];
$swatch = static fn (string $color): string => '<span aria-hidden="true" style="display:inline-block;width:10px;height:10px;border-radius:50%;margin-right:6px;background:' . hr_e(preg_match('/^#[0-9a-fA-F]{6}$/', $color) ? $color : '#94a3b8') . '"></span>';

require APP_ROOT . '/resources/views/hr3/shift/holiday.php';
