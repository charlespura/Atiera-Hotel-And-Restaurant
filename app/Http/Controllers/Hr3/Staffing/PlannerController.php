<?php

/**
 * HR3 Staffing planner (/hr3/staffing/planner.php through public/router.php, which signs the user in first): staff needed vs staff
 * scheduled for the next days, from CORE1 occupancy and arrivals and CORE2 banquets.
 *   schedule.manage: department scope plans their own department's area; all scope plans every area and sets
 *                    the ratios and which HR department is Housekeeping, Front Office and Food & Beverage.
 * The planner suggests free employees (active, not scheduled that day, not on approved whole-day leave); the
 * manager picks the shift and clicks Assign, which writes the HR3 schedule (the employee is notified).
 * The rules are in app/Hr3/Staffing/PlannerService.php; the page is resources/views/hr3/staffing/planner.php.
 */

use Atiera\Hr3\Staffing\PlannerService;

require_once APP_ROOT . '/app/Support/hr3/workforce.php';
require_once APP_ROOT . '/app/Support/hr3/notifications.php'; // HR3 notifications (no database triggers)
hr_require('schedule.manage');

$me = hr_me();
$all = hr_scope('schedule.manage') === 'all';
$start = hr_date_in('start') ?: date('Y-m-d');
$areas = wf_staffing_areas();
$mayPlan = static fn (string $departmentId): bool => $departmentId !== '' && ($all || $departmentId === ($me['department_id'] ?? null));
$planner = new PlannerService();

if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');
    $back = ['start' => $start];
    try {
        if ($action === 'settings') {
            if (!$all) {
                hr_forbidden('Only all-department schedulers change the planner settings.');
            }
            $in = [];
            foreach ([...PlannerService::DEPARTMENT_SETTINGS, ...array_keys(PlannerService::RATIO_SETTINGS)] as $key) {
                $in[$key] = hr_in($key);
            }
            $planner->saveSettings($in);
            hr_flash('success', 'Planner settings saved.');
        }
        if ($action === 'assign') {
            $date = hr_date_in('date');
            $area = $areas[hr_in('area')] ?? null;
            $shift = $planner->shift(hr_in('shift_id'));
            $department = $area ? erp_setting($area[1]) : '';
            $ids = array_values(array_filter((array) ($_POST['employees'] ?? []), 'is_string'));
            if (!$date || $date < date('Y-m-d') || !$area || !$shift || !$ids) {
                throw new RuntimeException('Choose the day, the shift and at least one employee.');
            }
            if (!$mayPlan($department)) {
                hr_forbidden('You can plan only your own department.');
            }
            foreach ($planner->assign($department, $date, hr_in('area'), $area, $shift, $ids) as [$type, $message]) {
                hr_flash($type, $message);
            }
            $back += ['date' => $date, 'area' => hr_in('area')];
        }
    } catch (RuntimeException $error) {
        hr_flash('danger', $error->getMessage());
    }
    hr_redirect(hr_self($back));
}

$plan = wf_staffing(7, $start);
$shifts = $planner->shifts();
$pickDate = hr_date_in('date');
$pickArea = isset($areas[hr_get('area')]) ? hr_get('area') : null;
$missing = array_filter($areas, static fn ($a) => erp_setting($a[1]) === '');
$departments = $planner->departments();

require APP_ROOT . '/resources/views/hr3/staffing/planner.php';
