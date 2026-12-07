<?php

/**
 * HR3 Attendance rules (public/timeAndattendance/rules.php, which signs the user in first). The rules are in
 * app/TimeAttendance/RulesService.php; the page is resources/views/time-attendance/rules.php.
 * The HR3 settings in one place for HR (attendance.correction.approve for everyone). They are the same
 * payroll_settings keys payroll reads (Payroll → Rates and tax table shows them too), so a change here is used at
 * once by the kiosk, timesheets, exceptions, leave and payroll.
 */

use Atiera\TimeAttendance\RulesService;

require_once APP_ROOT . '/app/Support/hr3/roster.php';
hr_require('attendance.correction.approve');
if (hr_scope('attendance.correction.approve') !== 'all') {
    hr_forbidden('Only HR changes the attendance rules.');
}

$rulesService = new RulesService();

if (hr_is_post()) {
    hr_csrf_check();
    $input = [];
    foreach (array_keys(RulesService::RULES) as $key) {
        $input[$key] = hr_in($key);
    }
    $changed = $rulesService->save($input, hr_date_in('roster_publish_from'));
    if ($changed) {
        hr_flash('success', count($changed) . ' rule(s) saved. They apply from now on; closed cut-offs and approved payrolls do not change.');
    } else {
        hr_flash('info', 'Nothing changed.');
    }
    hr_redirect(hr_self());
}

$values = $rulesService->values();
$defaults = RulesService::DEFAULTS;
$groups = RulesService::groups();
$number = static fn ($value): string => rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.');

require APP_ROOT . '/resources/views/time-attendance/rules.php';
