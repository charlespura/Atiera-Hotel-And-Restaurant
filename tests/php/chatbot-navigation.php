<?php

require dirname(__DIR__, 2) . '/app/Services/Chatbot/ChatbotNavigation.php';

$checks = 0;
$check = static function (bool $condition, string $description) use (&$checks): void {
    $checks++;
    if (!$condition) {
        throw new LogicException($description);
    }
};

foreach (['', '/', '/AtieraHotelAndRestaurant', '/nested/hr3'] as $base) {
    $navigation = new ChatbotNavigation($base);
    $prefix = rtrim($base, '/');
    $report = $navigation->resolve('no_shifts', 'all');
    $check($report['success'] && $report['url'] === $prefix . '/hr3/shift/no-shift.php', 'No-shift links must use the actual report and deployment path.');
    $check($report['title'] === 'No Shift Employees', 'Verified links need a human label.');
    $check($navigation->resolve('shift_requests', 'all')['url'] === $prefix . '/hr3/shift/req-shift.php', 'Shift requests and no-shift reports have different destinations.');
    $check(!$navigation->allows($prefix . '/shift_requests', 'all'), 'Invented aliases must not become links.');
    $check($navigation->allows($report['url'], 'all'), 'Verified report destinations must be allowed.');
    $check($navigation->allows($report['url'] . '?start_date=2026-11-08&end_date=2026-11-08', 'all'), 'The screenshot date must reach the report as supported GET filters.');
    $check($navigation->allows($report['url'] . '?end_date=2026-11-08&start_date=2026-11-01#report', 'department'), 'Date query order and benign anchors do not change the report destination.');
    $check($navigation->allows($prefix . '/include/system-help.php#chatbot', 'self'), 'Known help anchors remain usable.');
    $check(!$navigation->resolve('no_shifts', 'self')['success'], 'Employees must not receive the management no-shift report.');
    $check(!$navigation->allows($report['url'], 'self'), 'Role-restricted report URLs must fail validation.');
    $check($navigation->resolve('claims', 'self')['url'] === $prefix . '/hr3/claims/employee-claims-list.php', 'Employee claims links use the employee list.');
    $check($navigation->resolve('leave_balance', 'self')['url'] === $prefix . '/hr3/leave/leave-balance.php', 'Employee leave balances use their own page.');
    $check($navigation->resolve('assign_leave', 'self')['title'] === 'Request Leave', 'Employee leave form has a role-appropriate label.');
    $check($navigation->resolve('shift_calendar', 'all')['url'] === $prefix . '/hr3/shift/view-shift.php', 'Seeded shift guide points to an existing verified staff page.');

    foreach ($navigation->links('all') as $page => $link) {
        $relative = substr($link['url'], strlen($prefix));
        $routes = require dirname(__DIR__, 2) . '/app/Http/routes.php'; // pages drawn by public/router.php have no file
        $exists = isset($routes[ltrim($relative, '/')]) || is_file(dirname(__DIR__, 2) . '/public' . $relative);
        $check($exists && $navigation->allows($link['url'], 'all'), 'Every advertised page must exist and validate: ' . $page);
    }

    foreach ([
        'https://hr3.example.com/shift_requests',
        'https://localhost' . $report['url'],
        '//hr3.example.com' . $report['url'],
        'javascript:alert(1)',
        $prefix . '/api/chatbot-api.php',
        $prefix . '/.env',
        $prefix . '/hr3/shift/../shift/no-shift.php',
        $prefix . '/hr3/shift/%6eoShift.php',
        $prefix . '//shift/no-shift.php',
        $report['url'] . '?redirect=https://example.com',
        $report['url'] . '?start_date=2026-11-08',
        $report['url'] . '?start_date=2026-11-08&end_date=2026-11-07',
        $report['url'] . '?start_date=2026-02-30&end_date=2026-03-01',
        $report['url'] . '?start_date=0000-01-01&end_date=2026-11-08',
        $report['url'] . '?start_date=2026-11-08&end_date=2026-11-08&start_date=2026-11-07',
        $report['url'] . '?start_date[]=2026-11-08&end_date=2026-11-08',
        $report['url'] . '?start_date=2026-11-08&end_date=2026-11-08&employee_id=other',
        $prefix . '/hr3/claims/claims.php?delete=1',
        $report['url'] . '#<script>',
        $report['url'] . "\n",
    ] as $unverified) {
        $check(!$navigation->allows($unverified, 'all'), 'Unverified addresses and unsupported filters must be rejected.');
    }
}

$directory = sys_get_temp_dir() . '/hr3-navigation-' . bin2hex(random_bytes(6));
mkdir($directory);
mkdir($directory . '/hr3/timesheet', 0777, true);
mkdir($directory . '/hr3/claims', 0777, true);
file_put_contents($directory . '/hr3/timesheet/dashboard.php', '<?php');
$outside = tempnam(sys_get_temp_dir(), 'hr3-outside-');
file_put_contents($outside, '<?php');
try {
    symlink($outside, $directory . '/hr3/claims/claims.php');
    $navigation = new ChatbotNavigation('/hr', $directory);
    $check($navigation->resolve('dashboard', 'all')['success'], 'Known pages inside a configured installation remain available.');
    $check(!$navigation->resolve('claims', 'all')['success'], 'A registered symlink outside the installation must not be advertised.');
    $check(!$navigation->resolve('timesheet', 'all')['success'], 'Known but missing UI pages must not be advertised.');
    $check(!$navigation->resolve('../timesheet/dashboard.php', 'all')['success'], 'Caller-supplied paths must never substitute for registered page names.');
    unlink($directory . '/hr3/timesheet/dashboard.php');
    clearstatcache();
    $check(!$navigation->allows('/hr/timesheet/dashboard.php', 'all'), 'A removed page must no longer validate.');
    foreach (['https://example.com/hr', '//example.com/hr', '/../hr', '/hr?redirect=other'] as $invalidBase) {
        try {
            new ChatbotNavigation($invalidBase, $directory);
            $check(false, 'External or ambiguous installation prefixes must be rejected.');
        } catch (InvalidArgumentException $error) {
            $check(true, 'Invalid installation prefix rejected.');
        }
    }
} finally {
    if (is_file($directory . '/hr3/timesheet/dashboard.php')) {
        unlink($directory . '/hr3/timesheet/dashboard.php');
    }
    unlink($directory . '/hr3/claims/claims.php');
    unlink($outside);
    rmdir($directory . '/hr3/claims');
    rmdir($directory . '/hr3/timesheet');
    rmdir($directory . '/hr3');
    rmdir($directory);
}

// HR1/HR2/HR4 pages follow the signed-in user's RBAC permissions, never the legacy scope alone.
$navigation = new ChatbotNavigation('/AtieraHotelAndRestaurant');
$check(!isset($navigation->links('all')['payroll_periods']), 'Without a loaded RBAC session no module page is offered.');
$_SESSION = ['rbac_loaded' => true, 'permissions' => ['payslip.view' => 'own', 'learning.course.enroll' => 'own']];
$links = $navigation->links('self');
$check(($links['payslips']['url'] ?? '') === '/AtieraHotelAndRestaurant/hr2/ess/payslips.php' && isset($links['my_learning']), 'Self-service pages are offered to employees who hold the permission.');
$check(!isset($links['payroll_periods']) && !isset($links['applicant_pipeline']), 'Module pages without the permission are not offered.');
$check($navigation->allows('/AtieraHotelAndRestaurant/hr2/ess/payslips.php', 'self') && !$navigation->allows('/AtieraHotelAndRestaurant/hr4/payroll/periods.php', 'self'), 'Module links validate against the same permissions.');
$check(($links['careers']['url'] ?? '') === '/AtieraHotelAndRestaurant/careers/index.php', 'The public careers portal is always available.');
$_SESSION = [];
echo $checks . " chatbot navigation checks passed.\n";
