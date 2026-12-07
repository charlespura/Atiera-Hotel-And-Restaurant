<?php

/**
 * HR3 Publish roster (/hr3/shift/publish.php through public/router.php, which signs the user in first). The publishing rules are in
 * app/Support/hr3/roster.php; the page is resources/views/hr3/shift/publish.php.
 * A department's week is a draft until the manager publishes it. Before publishing, the page shows who has no
 * schedule, the planner's staffing gaps and leave; publishing sends each employee their week. Changes after that tell the employee at once. schedule.manage: department managers
 * publish their department, HR any department.
 */

use Atiera\Hr3\Shift\RosterService;

require_once APP_ROOT . '/app/Support/hr3/roster.php';
if (!hr_scope_at_least('schedule.manage', 'department')) {
    hr_forbidden();
}

$all = hr_scope('schedule.manage') === 'all';
$departments = (new RosterService())->departments(!$all, (string) ($_SESSION['department_id'] ?? ''));
$departmentId = (string) (hr_get('department') ?: ($departments[0]['department_id'] ?? ''));
if (!in_array($departmentId, array_column($departments, 'department_id'), true)) {
    $departmentId = (string) ($departments[0]['department_id'] ?? '');
}
$monday = hr3_week_start(hr_date_in('week') ?? date('Y-m-d', strtotime('monday next week')));

if (hr_is_post()) {
    hr_csrf_check();
    $postDepartment = hr_in('department');
    $postWeek = hr3_week_start(hr_date_in('week') ?? $monday);
    if (hr_in('action') === 'publish') {
        $done = hr3_roster_publish($postDepartment, $postWeek);
        hr_flash($done['ok'] ? 'success' : 'danger', $done['message']);
    }
    hr_redirect(hr_self(['department' => $postDepartment, 'week' => $postWeek]));
}

$sunday = date('Y-m-d', strtotime("$monday +6 days"));
$week = $departmentId !== '' ? hr3_roster_week($departmentId, $monday) : ['people' => [], 'no_schedule' => [], 'shifts' => 0, 'rest_days' => 0, 'gaps' => []];
$publication = $departmentId !== '' ? hr3_roster_publication($departmentId, $monday) : null;
$publishFrom = hr3_roster_publish_from();
$needsPublishing = $monday >= $publishFrom;
$dates = [];
for ($i = 0; $i < 7; $i++) {
    $dates[] = date('Y-m-d', strtotime("$monday +$i days"));
}
// The next six weeks for this department, to see at a glance what is still a draft.
$upcoming = [];
for ($i = 0; $i < 6; $i++) {
    $m = date('Y-m-d', strtotime(hr3_week_start(date('Y-m-d')) . " +$i weeks"));
    $upcoming[] = ['monday' => $m, 'published' => $departmentId !== '' && hr3_roster_is_published($departmentId, $m),
        'publication' => $departmentId !== '' ? hr3_roster_publication($departmentId, $m) : null];
}

require APP_ROOT . '/resources/views/hr3/shift/publish.php';
