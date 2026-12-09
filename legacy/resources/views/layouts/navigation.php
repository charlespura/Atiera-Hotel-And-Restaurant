<?php
require_once dirname(__DIR__, 3) . '/app/System/navigation.php';

require_once dirname(__DIR__, 3) . '/bootstrap/paths.php';
require_once APP_ROOT . '/bootstrap/app.php';

$loggedInUserName = $_SESSION['user_name'] ?? 'Guest';

$currentUri = $_SERVER['REQUEST_URI'] ?? '';
$currentPath = (string) parse_url($currentUri, PHP_URL_PATH);
$escapeSidebar = static function ($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
};
$sidebarIcon = static function ($name) {
    $paths = [
        'home' => '<path d="m3 10 9-7 9 7v10a1 1 0 0 1-1 1h-5v-7H9v7H4a1 1 0 0 1-1-1Z"/>',
        'users' => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2m20 0v-2a4 4 0 0 0-3-3.9M16 3.1a4 4 0 0 1 0 7.8"/><circle cx="9" cy="7" r="4"/>',
        'clock' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'timer' => '<path d="M10 2h4M12 14l3-3"/><circle cx="12" cy="14" r="8"/>',
        'building' => '<rect x="4" y="2" width="16" height="20" rx="2"/><path d="M9 22v-4h6v4M8 6h.01M16 6h.01M12 6h.01M8 10h.01M16 10h.01M12 10h.01M8 14h.01M16 14h.01M12 14h.01"/>',
        'archive' => '<rect x="2" y="3" width="20" height="5" rx="1"/><path d="M4 8v11a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8M10 12h4"/>',
        'scale' => '<path d="m16 16 3-8 3 8c-.9.7-1.9 1-3 1s-2.1-.3-3-1ZM2 16l3-8 3 8c-.9.7-1.9 1-3 1s-2.1-.3-3-1ZM7 21h10M12 3v18M3 7h2c2 0 5-1 7-2 2 1 5 2 7 2h2"/>',
        'badge' => '<rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="9" cy="10" r="2"/><path d="M15 8h2M15 12h2M7 16h10"/>',
        'megaphone' => '<path d="m3 11 18-5v12L3 14v-3Z"/><path d="M11.6 16.8a3 3 0 1 1-5.8-1.6"/>',
        'life-buoy' => '<circle cx="12" cy="12" r="10"/><circle cx="12" cy="12" r="4"/><path d="m4.93 4.93 4.24 4.24M14.83 9.17l4.24-4.24M14.83 14.83l4.24 4.24M9.17 14.83l-4.24 4.24"/>',
        'calendar' => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 11h18m-12 4h2m3 0h2m-7 3h2"/>',
        'calendar-check' => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 11h18"/><path d="m8 16 2 2 4-4"/>',
        'file' => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8Z"/><path d="M14 2v6h6M8 13h8m-8 4h6"/>',
        'leave' => '<path d="M22 2 9 15m13-13-8 20-5-7-7-5Z"/>',
        'wallet' => '<path d="M20 8V5a2 2 0 0 0-2-2H5a3 3 0 0 0 0 6h15v11H5a3 3 0 0 1-3-3V6m18 7h-4v4h4"/>',
        'user-plus' => '<circle cx="9" cy="7" r="4"/><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2m18-13v6m-3-3h6"/>',
        'settings' => '<path d="M9.2 4.3 10 2h4l.8 2.3 2 .9 2.5-.5 2 3.5-1.7 1.8.2 2-.2 2 1.7 1.8-2 3.5-2.5-.5-2 .9L14 22h-4l-.8-2.3-2-.9-2.5.5-2-3.5L4.4 14l-.2-2 .2-2L2.7 8.2l2-3.5 2.5.5Z"/><circle cx="12" cy="12" r="3"/>',
        'logout' => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4m7 14 5-5-5-5m5 5H9"/>',
        'chevron' => '<path d="m14 6-6 6 6 6"/>',
        'menu' => '<path d="M4 6h16M4 12h16M4 18h16"/>',
        'close' => '<path d="m6 6 12 12M6 18 18 6"/>',
        'moon' => '<path d="M20.8 13a9 9 0 0 1-9.8-9.8A9 9 0 1 0 20.8 13Z"/>',
        'sun' => '<circle cx="12" cy="12" r="4"/><path d="M12 2v2m0 16v2M2 12h2m16 0h2M5 5l1.5 1.5m11 11L19 19M5 19l1.5-1.5m11-11L19 5"/>',
        'briefcase' => '<rect x="2" y="7" width="20" height="14" rx="2"/><path d="M16 7V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v2"/>',
        'user-search' => '<circle cx="10" cy="7" r="4"/><path d="M10.3 15H7a4 4 0 0 0-4 4v2"/><circle cx="17" cy="17" r="3"/><path d="m21 21-1.9-1.9"/>',
        'clipboard' => '<rect x="8" y="2" width="8" height="4" rx="1"/><path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"/><path d="m9 14 2 2 4-4"/>',
        'award' => '<circle cx="12" cy="8" r="6"/><path d="M15.5 13 17 22l-5-3-5 3 1.5-9"/>',
        'star' => '<path d="m12 2 3.1 6.3 6.9 1-5 4.9 1.2 6.8L12 17.8 5.8 21l1.2-6.8-5-4.9 6.9-1Z"/>',
        'target' => '<circle cx="12" cy="12" r="10"/><circle cx="12" cy="12" r="6"/><circle cx="12" cy="12" r="2"/>',
        'book' => '<path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20V2H6.5A2.5 2.5 0 0 0 4 4.5Z"/><path d="M4 19.5A2.5 2.5 0 0 0 6.5 22H20v-5"/>',
        'graduation' => '<path d="M22 10 12 5 2 10l10 5Z"/><path d="M6 12v5c3 3 9 3 12 0v-5"/>',
        'trending' => '<path d="m22 7-8.5 8.5-5-5L2 17"/><path d="M16 7h6v6"/>',
        'id-card' => '<rect x="2" y="5" width="20" height="14" rx="2"/><circle cx="8" cy="12" r="2"/><path d="M14 10h4m-4 4h4"/>',
        'banknote' => '<rect x="2" y="6" width="20" height="12" rx="2"/><circle cx="12" cy="12" r="2"/><path d="M6 12h.01M18 12h.01"/>',
        'percent' => '<path d="M19 5 5 19"/><circle cx="6.5" cy="6.5" r="2.5"/><circle cx="17.5" cy="17.5" r="2.5"/>',
        'heart' => '<path d="M19 14c1.5-1.5 3-3.2 3-5.5A5.5 5.5 0 0 0 16.5 3c-1.8 0-3 .5-4.5 2-1.5-1.5-2.7-2-4.5-2A5.5 5.5 0 0 0 2 8.5c0 2.3 1.5 4 3 5.5l7 7Z"/>',
        'stethoscope' => '<path d="M11 2v2M5 2v2"/><path d="M5 3H4a2 2 0 0 0-2 2v4a6 6 0 0 0 12 0V5a2 2 0 0 0-2-2h-1"/><path d="M8 15a6 6 0 0 0 12 0v-3"/><circle cx="20" cy="10" r="2"/>',
        'door' => '<path d="M13 4h3a2 2 0 0 1 2 2v14M2 20h3m8 0h9"/><path d="M13 4.6v16.2a1 1 0 0 1-1.2 1L5 20V5.6a2 2 0 0 1 1.5-1.9l4-1A2 2 0 0 1 13 4.6Z"/><path d="M10 12v.01"/>',
        'chart' => '<path d="M3 3v18h18"/><path d="M18 17V9M13 17V5M8 17v-3"/>',
        'shield' => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10Z"/><path d="m9 12 2 2 4-4"/>',
        'history' => '<path d="M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"/><path d="M3 3v5h5"/><path d="M12 7v5l4 2"/>',
        'cart' => '<circle cx="9" cy="20" r="1"/><circle cx="18" cy="20" r="1"/><path d="M2 3h3l2.7 12.4a2 2 0 0 0 2 1.6h7.6a2 2 0 0 0 2-1.6L21 8H6"/>',
        'store' => '<path d="M3 9 5 3h14l2 6M3 9h18v1a3 3 0 0 1-6 0 3 3 0 0 1-6 0 3 3 0 0 1-6 0Z"/><path d="M5 13v8h14v-8"/>',
        'package' => '<path d="M21 8 12 3 3 8v8l9 5 9-5Z"/><path d="m3 8 9 5 9-5M12 13v8"/>',
        'wrench' => '<path d="M14.7 6.3a4 4 0 0 0-5.4 5.4L3 18v3h3l6.3-6.3a4 4 0 0 0 5.4-5.4l-2.5 2.5-2.4-.6-.6-2.4Z"/>',
        'folder' => '<path d="M3 6a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2Z"/>',
        'receipt' => '<path d="M5 2v20l3-2 2 2 2-2 2 2 2-2 3 2V2l-3 2-2-2-2 2-2-2-2 2Z"/><path d="M9 8h6M9 12h6M9 16h4"/>',
        'inbox' => '<path d="M4 4h16l2 11h-6l-2 3h-4l-2-3H2L4 4Z"/><path d="M2 15h5l2 3h6l2-3h5"/>',
        'list-check' => '<path d="M8 6h13M8 12h13M8 18h13"/><path d="m3 6 1 1 2-2m-3 7 1 1 2-2m-3 7 1 1 2-2"/>',
        'file-check' => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8Z"/><path d="M14 2v6h6M8 14l2 2 5-5"/>',
        'party' => '<path d="m5 3 2 2m10-2-2 2M3 11h3m12 0h3M12 2v3m-6 7 3 9 3-4 3 4 3-9"/>',
        'coins' => '<ellipse cx="9" cy="6" rx="6" ry="3"/><path d="M3 6v5c0 1.7 2.7 3 6 3 1.1 0 2.1-.1 3-.4M3 11v5c0 1.7 2.7 3 6 3 1.2 0 2.4-.2 3.3-.5M15 10c-3.3 0-6 1.3-6 3s2.7 3 6 3 6-1.3 6-3-2.7-3-6-3Zm-6 3v5c0 1.7 2.7 3 6 3s6-1.3 6-3v-5"/>',
        'building-2' => '<path d="M3 22V7l9-4v19M12 10h9v12M7 10h.01M7 14h.01M7 18h.01M16 14h.01M19 14h.01M16 18h.01M19 18h.01M2 22h20"/>',
        'send' => '<path d="m22 2-7 20-4-9-9-4Z"/><path d="M22 2 11 13"/>',
        'ledger' => '<path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20V2H6.5A2.5 2.5 0 0 0 4 4.5Z"/><path d="M4 19.5A2.5 2.5 0 0 0 6.5 22H20v-5M8 7h8M8 11h6"/>',
        'hand-coins' => '<path d="M11 15h2a2 2 0 1 0 0-4h-3c-.6 0-1.1.2-1.4.6L3 17"/><path d="m7 21 1.6-1.4c.3-.4.8-.6 1.4-.6h4c1.1 0 2.1-.4 2.8-1.2l4.6-4.4a2 2 0 0 0-2.75-2.91l-4.2 3.9"/><path d="m2 16 6 6"/><circle cx="16" cy="9" r="2.9"/><circle cx="6" cy="5" r="3"/>',
        'pie' => '<path d="M21.2 15.9A10 10 0 1 1 8 2.8"/><path d="M22 12A10 10 0 0 0 12 2v10Z"/>',
        'piggy' => '<path d="M19 9a7 7 0 0 0-7-4H9a7 7 0 0 0-6 7c0 2.2 1 4 2.6 5.3L6 21h3l.5-2h5l.5 2h3l.6-3.2A6 6 0 0 0 21 13h1V10h-2Z"/><path d="M15 10h.01"/>',
        'landmark' => '<path d="M3 21h18M5 21V10m4 11V10m6 11V10m4 11V10M2 10l10-7 10 7Z"/>',
        'globe' => '<circle cx="12" cy="12" r="10"/><path d="M2 12h20"/><path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"/>',
        'bed' => '<path d="M2 20v-8a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v8M2 16h20M6 10V6a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2v4"/>',
        'bell' => '<path d="M3 18h18M5 18a7 7 0 0 1 14 0M12 8V6M10 6h4"/>',
        'search' => '<circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5M11 8v6M8 11h6"/>',
        'sparkles' => '<path d="m12 3 1.8 4.2L18 9l-4.2 1.8L12 15l-1.8-4.2L6 9l4.2-1.8Z"/><path d="m19 15 .8 1.7 1.7.8-1.7.8L19 20l-.8-1.7-1.7-.8 1.7-.8Z"/>',
        'utensils' => '<path d="M4 3v7a3 3 0 0 0 6 0V3M7 3v18M17 3c-2 0-3 2-3 5s1 4 3 4v9"/>',
        'pos' => '<rect x="3" y="4" width="18" height="12" rx="2"/><path d="M7 20h10M12 16v4M7 9h4"/>',
        'chef' => '<path d="M6 13.9A4 4 0 0 1 7 6a5 5 0 0 1 10 0 4 4 0 0 1 1 7.9V20H6Z"/><path d="M6 17h12"/>',
        'table' => '<path d="M3 8h18M5 8v12M19 8v12M8 8V5h8v3"/>',
        'qr' => '<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><path d="M14 14h3v3h-3zM20 14v.01M14 20h.01M17 20h4v-3"/>',
        'car' => '<path d="M5 17h14M3 13l2-6h14l2 6v4h-2a2 2 0 0 1-4 0H9a2 2 0 0 1-4 0H3Z"/>',
        'route' => '<circle cx="6" cy="19" r="2"/><circle cx="18" cy="5" r="2"/><path d="M8 19h8a3 3 0 0 0 0-6H8a3 3 0 0 1 0-6h8"/>',
        'fuel' => '<path d="M4 21V5a2 2 0 0 1 2-2h6a2 2 0 0 1 2 2v16M3 21h12M14 10h2a2 2 0 0 1 2 2v4a1.5 1.5 0 0 0 3 0V8l-3-3"/><path d="M7 7h4"/>',
    ];
    $themeAttributes = in_array($name, ['moon', 'sun'], true) ? ' data-theme-icon="' . $name . '"' . ($name === 'sun' ? ' hidden' : '') : '';
    return '<svg' . $themeAttributes . ' width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . ($paths[$name] ?? $paths['home']) . '</svg>';
};

$dashboardPath = '/hr3/timesheet/dashboard.php';

// Show a module link when the user has ANY of the listed permissions (app/System/rbac.php).
$canSee = static function (string ...$permissions): bool {
    foreach ($permissions as $permission) {
        if (hr_can($permission)) {
            return true;
        }
    }
    return false;
};
// Staff-side modules: department or all scope, not only "my own records".
$canManage = static function (string $permission): bool {
    return in_array(hr_scope($permission), ['department', 'all'], true);
};

// [label, landing page, icon, active-path prefixes, visible?]
// HR3 in the order of its flow: plan and publish the roster → clock in → leave and requests → close the cut-off
// (→ HR4 payroll), with claims beside it (→ FIN payments). The Staffing Planner is the first Shift & Schedule tab.
$hr3Links = [
    ['Shift & Schedule', '/hr3/shift/assign-shift.php', 'calendar', '/hr3/shift/|/hr3/staffing/', true],
    ['Time & Attendance', '/hr3/time-attendance/time.php', 'clock', '/hr3/time-attendance/|/hr3/time-check/', true],
    ['Leave Management', '/hr3/leave/assign-leave.php', 'leave', '/hr3/leave/', true],
    ['Timesheet & Cut-off', '/hr3/timesheet/timesheet.php', 'file', '/hr3/timesheet/timesheet|/hr3/timesheet/cutoff', true],
    ['Claims & Reimbursement', '/hr3/claims/view-assign-claim.php', 'wallet', '/hr3/claims/', true],
];
$sidebarSections = [
    'Workspace' => [
        ['Dashboard', $dashboardPath, 'home', '/hr3/timesheet/dashboard.php|/hr3/timesheet/employee_dashboard.php', true],
        ['GM Dashboard', '/shared/executive/dashboard.php', 'chart', '/shared/executive/dashboard.php', $canSee('executive.dashboard.view')],
        ['Live Office', '/shared/executive/live-office.php', 'building', '/shared/executive/live-office.php', $canSee('executive.dashboard.view')],
        ['Announcements', '/shared/announcements/board.php', 'megaphone', '/shared/announcements/', true],
        ['Helpdesk', '/shared/helpdesk/my-tickets.php', 'life-buoy', '/shared/helpdesk/', $canSee('helpdesk.create', 'helpdesk.handle', 'helpdesk.admin')],
        ['My Approvals', '/shared/approvals/inbox.php', 'inbox', '/shared/approvals/', (bool) array_intersect_key($_SESSION['permissions'] ?? [], array_flip(HR_APPROVAL_PERMISSIONS))],
        ['Employee', '/shared/employee/employee.php', 'users', '/shared/employee/', $canManage('employee.view')],
    ],
    'HR1 · Talent Acquisition' => [
        ['Recruitment', '/hr1/recruitment/requisitions.php', 'briefcase', '/hr1/recruitment/', $canSee('recruitment.requisition.create', 'recruitment.requisition.approve', 'recruitment.job.manage')],
        ['Applicants', '/hr1/applicants/pipeline.php', 'user-search', '/hr1/applicants/', $canSee('recruitment.application.view')],
        ['Onboarding', '/hr1/onboarding/tasks.php', 'list-check', '/hr1/onboarding/', $canManage('onboarding.task.view')],
        ['Performance', $canSee('performance.review', 'performance.manage') ? '/hr1/performance/appraisals.php' : ($canSee('probation.review.submit', 'probation.review.approve') ? '/hr1/performance/probation.php' : '/hr1/performance/my-appraisal.php'),
            'award', '/hr1/performance/', $canSee('performance.review', 'performance.manage', 'performance.self', 'probation.review.submit', 'probation.review.approve')],
        ['Recognition', '/hr1/recognition/wall.php', 'star', '/hr1/recognition/', $canSee('recognition.post')],
    ],
    'HR2 · Talent Development' => [
        ['Competencies', '/hr2/competency/library.php', 'target', '/hr2/competency/', $canSee('competency.assess', 'competency.manage')],
        ['Learning', '/hr2/learning/courses.php', 'book', '/hr2/learning/', $canSee('learning.course.enroll', 'learning.course.manage')],
        ['Training', '/hr2/training/sessions.php', 'graduation', '/hr2/training/', $canSee('training.session.manage', 'training.attendance.mark')],
        ['Succession', '/hr2/succession/plans.php', 'trending', '/hr2/succession/', $canSee('succession.plan.view')],
        ['Self-Service', '/hr2/ess/home.php', 'id-card', '/hr2/ess/|/hr4/benefits/my-benefits.php|/hr4/loans/my-loans.php|/hr1/performance/my-appraisal.php|/shared/employee/government-ids.php', $canSee('ess.profile.update')],
    ],
    'HR3 · Workforce' => [
        $hr3Links[0], $hr3Links[1], $hr3Links[2],
        ['Overtime & OB', '/hr3/overtime/requests.php', 'timer', '/hr3/overtime/', $canSee('overtime.request', 'overtime.approve', 'ob.request', 'ob.approve')],
        $hr3Links[3], $hr3Links[4],
    ],
    'HR4 · Compensation and HCM' => [
        ['Payroll', '/hr4/payroll/periods.php', 'coins', '/hr4/payroll/', $canSee('payroll.run', 'payroll.approve', 'payroll.release')],
        ['Loans & Advances', '/hr4/loans/requests.php', 'hand-coins', '/hr4/loans/requests.php', $canSee('loan.approve', 'loan.manage')],
        ['Compensation', '/hr4/compensation/grades.php', 'percent', '/hr4/compensation/', $canSee('compensation.manage', 'compensation.approve')],
        ['Benefits', '/hr4/benefits/plans.php', 'heart', '/hr4/benefits/plans.php', $canSee('benefits.manage')],
        ['Diagnostic Scheduling', '/hr4/diagnostics/requests.php', 'stethoscope', '/hr4/diagnostics/', $canSee('diagnostic.request', 'diagnostic.approve', 'diagnostic.setup', 'diagnostic.bill')],
        ['Separation', '/hr4/separation/requests.php', 'door', '/hr4/separation/', $canSee('separation.clearance.sign', 'separation.approve')],
        ['HR Analytics', '/hr4/analytics/overview.php', 'pie', '/hr4/analytics/', $canSee('analytics.view')],
    ],
    'ADM · Administrative' => [
        ['Facilities', '/adm/administrative/facilities.php', 'building-2', '/adm/administrative/facilities.php', $canSee('facility.reserve', 'facility.manage')],
        ['Documents & Records', '/adm/administrative/records.php', 'archive', '/adm/administrative/records.php', $canSee('records.view', 'records.manage')],
        ['Legal', '/adm/administrative/legal.php', 'scale', '/adm/administrative/legal.php', $canSee('legal.view', 'legal.manage')],
        ['Visitors', '/adm/administrative/visitors.php', 'badge', '/adm/administrative/visitors.php', $canSee('visitor.register', 'visitor.manage')],
    ],
    'CORE1 · Hotel' => [
        ['Front Desk', '/core1/hotel/frontdesk.php', 'bell', '/core1/hotel/frontdesk.php', $canSee('frontdesk.manage')],
        ['Reservations', '/core1/hotel/reservations.php', 'calendar-check', '/core1/hotel/reservations.php', $canSee('reservation.manage')],
        ['Rooms & Rates', '/core1/hotel/rooms.php', 'bed', '/core1/hotel/rooms.php', $canSee('room.view', 'room.manage')],
        ['Housekeeping', '/core1/hotel/housekeeping.php', 'sparkles', '/core1/hotel/housekeeping.php', $canSee('housekeeping.view', 'housekeeping.manage')],
        ['Lost & Found', '/core1/hotel/lost-found.php', 'search', '/core1/hotel/lost-found.php', $canSee('lostfound.report', 'lostfound.manage', 'lostfound.dispose')],
        ['Guests & Feedback', '/core1/hotel/guests.php', 'user-search', '/core1/hotel/guests.php', $canSee('guest.manage')],
        ['Website', '/core1/hotel/website.php', 'globe', '/core1/hotel/website.php', $canSee('room.manage')],
    ],
    'CORE2 · Restaurant' => [
        ['POS', '/core2/restaurant/pos.php', 'pos', '/core2/restaurant/pos.php', $canSee('pos.use', 'pos.supervise')],
        ['Kitchen Display', '/core2/restaurant/kitchen.php', 'chef', '/core2/restaurant/kitchen.php', $canSee('kitchen.view')],
        ['QR Orders', '/core2/restaurant/qr.php', 'qr', '/core2/restaurant/qr.php', $canSee('pos.use', 'table.manage', 'pos.supervise')],
        ['Tables', '/core2/restaurant/tables.php', 'table', '/core2/restaurant/tables.php', $canSee('table.manage')],
        ['Menu & Recipes', '/core2/restaurant/menu.php', 'utensils', '/core2/restaurant/menu.php', $canSee('menu.manage')],
        ['Banquets & Events', '/core2/restaurant/banquets.php', 'party', '/core2/restaurant/banquets.php', $canSee('banquet.manage')],
    ],
    'LOG1 · Logistics 1' => [
        ['Purchase Requests', '/log1/logistics/requests.php', 'cart', '/log1/logistics/requests.php', $canSee('purchase.request', 'purchase.approve', 'budget.check', 'purchase.order')],
        ['Purchase Orders', '/log1/logistics/orders.php', 'file-check', '/log1/logistics/orders.php', $canSee('purchase.order', 'purchase.po.approve', 'inventory.manage', 'logistics.documents.view', 'payables.manage')],
        ['Suppliers', '/log1/logistics/suppliers.php', 'store', '/log1/logistics/suppliers.php', $canSee('supplier.manage', 'purchase.order', 'payables.manage', 'logistics.documents.view')],
        ['Inventory', '/log1/logistics/inventory.php', 'package', '/log1/logistics/inventory.php', $canSee('inventory.view', 'inventory.request', 'inventory.manage')],
        ['Assets & Maintenance', '/log1/logistics/assets.php', 'wrench', '/log1/logistics/assets.php', $canSee('asset.view', 'asset.manage', 'maintenance.request', 'maintenance.manage')],
        ['Documents', '/log1/logistics/documents.php', 'folder', '/log1/logistics/documents.php', $canSee('logistics.documents.view')],
    ],
    'LOG2 · Fleet' => [
        ['Trips', '/log2/fleet/trips.php', 'route', '/log2/fleet/trips.php', $canSee('trip.request', 'trip.dispatch', 'trip.drive')],
        ['Vehicles & Drivers', '/log2/fleet/vehicles.php', 'car', '/log2/fleet/vehicles.php', $canSee('vehicle.manage')],
        ['Fuel & Costs', '/log2/fleet/costs.php', 'fuel', '/log2/fleet/costs.php', $canSee('fuel.manage', 'fleet.reports')],
    ],
    'FIN · Financials' => [
        ['Payables & Payments', '/fin/financials/payables.php', 'banknote', '/fin/financials/payables.php', $canSee('payables.manage', 'disbursement.approve', 'disbursement.release')],
        ['Receivables', '/fin/financials/receivables.php', 'receipt', '/fin/financials/receivables.php', $canSee('receivables.manage')],
        ['General Ledger', '/fin/financials/ledger.php', 'ledger', '/fin/financials/ledger.php', $canSee('ledger.view', 'ledger.post')],
        ['Budgets', '/fin/financials/budgets.php', 'piggy', '/fin/financials/budgets.php', $canSee('budget.view', 'budget.manage')],
        ['Financial Reports', '/fin/financials/reports.php', 'landmark', '/fin/financials/reports.php', $canSee('fin.reports.view')],
        ['Government Remittances', '/hr4/payroll/remittances.php?module=fin', 'send', '/hr4/payroll/remittances.php', $canSee('fin.reports.view') && !$canSee('payroll.run', 'payroll.approve')],
    ],
    'Administration' => [
        ['User Management', '/shared/user/user-profile.php', 'user-plus', '/shared/user/user-profile.php|/shared/user/create-user.php|/shared/user/user-log.php|/shared/user/role-type.php', hr_scope_at_least('user.manage', 'all')],
        ['Roles & Permissions', '/shared/rbac/roles.php', 'shield', '/shared/rbac/roles.php|/shared/rbac/matrix.php|/shared/rbac/assignments.php', $canSee('role.assign', 'rbac.manage')],
        ['Audit Trail', '/shared/rbac/audit-trail.php', 'history', '/shared/rbac/audit-trail.php', $canSee('audit.view')],
    ],
];
// Hide links whose landing page is not built yet, then hide empty headings. A link whose landing page is a
// module tab this person cannot open goes to the first tab they can open (hr_module_landing in app/System/hr.php).
foreach ($sidebarSections as $heading => $links) {
    $links = array_values(array_filter(
        $links,
        static fn (array $link): bool => $link[4] && app_page_exists((string) $link[1])
    ));
    foreach ($links as $index => $link) {
        $links[$index][1] = hr_module_landing($link[1]);
    }
    $sidebarSections[$heading] = $links;
}
$sidebarSections = array_filter($sidebarSections);
// The keyboard shortcuts dialog (resources/views/partials/keyboard-shortcuts.php) lists these same pages.
$GLOBALS['APP_SIDEBAR_SECTIONS'] = array_map(
    static fn (array $links): array => array_map(static fn (array $link): array => ['title' => $link[0], 'url' => app_url() . $link[1]], $links),
    $sidebarSections
);
$sidebarMatchLength = static function ($patterns) use ($currentPath): int {
    $best = 0;
    foreach (explode('|', $patterns) as $pattern) {
        if ($pattern !== '' && strpos($currentPath, $pattern) !== false) {
            $best = max($best, strlen($pattern));
        }
    }
    return $best;
};
// Only one link is current: the most specific matching prefix wins (on a tie, the first in the sidebar), so a page
// reached from two places, such as My appraisal under Performance and Self-Service, highlights one item.
$sidebarActiveLabel = null;
$sidebarActiveLength = 0;
foreach ($sidebarSections as $links) {
    foreach ($links as $link) {
        $length = $sidebarMatchLength($link[3]);
        if ($length > $sidebarActiveLength) {
            [$sidebarActiveLabel, $sidebarActiveLength] = [$link[0], $length];
        }
    }
}
$isSidebarActive = static function ($patterns, ?string $label = null) use ($sidebarMatchLength, $sidebarActiveLabel): bool {
    return $sidebarMatchLength($patterns) > 0 && ($label === null || $sidebarActiveLabel === null || $label === $sidebarActiveLabel);
};

// Use the current module's links for mobile shortcuts, so restaurant, hotel,
// finance, and admin pages don't all show the HR3 employee shortcuts.
$mobileNavLinks = $hr3Links;
foreach ($sidebarSections as $links) {
    $activeIndex = null;
    foreach ($links as $index => $link) {
        if ($isSidebarActive($link[3], $link[0])) {
            $activeIndex = $index;
            break;
        }
    }
    if ($activeIndex === null) {
        continue;
    }

    $maxShortcuts = 5;
    if (count($links) > $maxShortcuts) {
        $start = max(0, min($activeIndex - 2, count($links) - $maxShortcuts));
        $links = array_slice($links, $start, $maxShortcuts);
    }
    $mobileNavLinks = $links;
    break;
}

?>
<!-- hr-persistent-shell:start -->
<script>
// Existing module templates keep their own PHP controller and shared layout.
(function () {
    document.body.classList.add('app-page');
    var layout = document.currentScript.parentElement.closest('.flex.h-full');
    if (layout) layout.classList.add('app-page-layout');
    try { document.documentElement.classList.toggle('sidebar-collapsed', localStorage.getItem('sidebar_state') === 'collapsed'); } catch (_) {}
})();
</script>
<a class="skip-link" href="#app-page-content">Skip to main content</a>
<div class="mobile-page-bar">
    <button id="mobile-menu-button" class="mobile-menu-button" type="button" aria-label="Open navigation" aria-controls="sidebar" aria-expanded="false"><?= $sidebarIcon('menu') ?></button>
    <a class="mobile-workspace-brand" href="<?= app_url() ?><?= $escapeSidebar($dashboardPath) ?>"><strong>ATIERA</strong><span>Hotel &amp; Restaurant</span></a>
</div>
<aside id="sidebar" class="app-sidebar" aria-label="Main navigation" data-logout-url="<?= app_url() ?>/logout.php" data-idle-minutes="<?= function_exists('app_idle_minutes') ? (int) app_idle_minutes() : 15 ?>">
    <div class="sidebar-brand">
        <a href="<?= app_url() ?><?= $escapeSidebar($dashboardPath) ?>" class="sidebar-brand-link" aria-label="ATIERA Hotel &amp; Restaurant dashboard">
            <span class="sidebar-brand-mark"><img src="<?= app_url() ?>/picture/logo2.png" alt="" width="36" height="36"></span>
            <span class="sidebar-brand-copy"><strong>ATIERA</strong><span>Hotel &amp; Restaurant</span></span>
        </a>
        <button id="sidebar-mobile-close" class="sidebar-mobile-close" type="button" aria-label="Close navigation"><?= $sidebarIcon('close') ?></button>
        <button id="sidebar-toggle" class="sidebar-toggle" type="button" aria-label="Collapse navigation" aria-controls="sidebar" aria-expanded="true"><?= $sidebarIcon('chevron') ?></button>
    </div>
    <nav class="sidebar-navigation" aria-label="Workspace">
        <?php require APP_ROOT . '/resources/views/partials/global-search.php'; ?>
        <?php foreach ($sidebarSections as $heading => $links): ?>
            <?php
                $headingParts = explode('·', $heading, 2);
            $sectionCode = count($headingParts) === 2 ? trim($headingParts[0]) : '';
            $sectionName = trim(count($headingParts) === 2 ? $headingParts[1] : $heading);
            $sectionKey = strtolower(trim((string) preg_replace('/[^a-z0-9]+/i', '-', $heading), '-'));
            $sectionLinksId = 'sidebar-section-links-' . $sectionKey;
            $sectionActive = false;
            foreach ($links as $sectionLink) {
                if ($isSidebarActive($sectionLink[3], $sectionLink[0])) {
                    $sectionActive = true;
                    break;
                }
            }
            ?>
            <section class="sidebar-section<?= $sectionActive ? ' is-current' : '' ?>" aria-label="<?= $escapeSidebar($heading) ?>">
                <h2 class="sidebar-section-heading">
                    <button class="sidebar-section-toggle" type="button" data-sidebar-section-toggle data-section-key="<?= $escapeSidebar($sectionKey) ?>" aria-expanded="true" aria-controls="<?= $escapeSidebar($sectionLinksId) ?>">
                        <?php if ($sectionCode !== ''): ?><span class="sidebar-section-code"><?= $escapeSidebar($sectionCode) ?></span><?php endif; ?>
                        <span class="sidebar-section-name"><?= $escapeSidebar($sectionName) ?></span>
                        <svg class="sidebar-section-chevron" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
                    </button>
                </h2>
                <div class="sidebar-section-links" id="<?= $escapeSidebar($sectionLinksId) ?>">
                    <?php foreach ($links as $link): $active = $isSidebarActive($link[3], $link[0]); ?>
                        <a href="<?= app_url() ?><?= $escapeSidebar($link[1]) ?>" class="sidebar-link<?= $active ? ' is-active' : '' ?>" data-route-prefix="<?= $escapeSidebar($link[3]) ?>" title="<?= $escapeSidebar($link[0]) ?>"<?= $active ? ' aria-current="page"' : '' ?>>
                            <?= $sidebarIcon($link[2]) ?><span class="sidebar-text"><?= $escapeSidebar($link[0]) ?></span>
                        </a>
                    <?php endforeach; ?>
                </div>
            </section>
        <?php endforeach; ?>
    </nav>
</aside>
<button id="mobile-menu-overlay" class="mobile-menu-overlay" type="button" aria-label="Close navigation" tabindex="-1" hidden></button>
<nav class="bottom-nav" aria-label="Mobile shortcuts">
    <?php
        $shortNames = [
            'Dashboard' => 'Home', 'Announcements' => 'News', 'Employee' => 'Staff', 'Live Office' => 'Office',
            'Time & Attendance' => 'Time', 'Shift & Schedule' => 'Shift', 'Claims & Reimbursement' => 'Claims',
            'Leave Management' => 'Leave', 'Timesheet & Cut-off' => 'Timesheet', 'Purchase Orders' => 'Orders',
            'Documents' => 'Docs', 'General Ledger' => 'Ledger', 'Fuel & Costs' => 'Fuel', 'Audit Trail' => 'Audit',
            'Kitchen Display' => 'Kitchen', 'Menu & Recipes' => 'Menu', 'Banquets & Events' => 'Events',
            'Rooms & Rates' => 'Rooms', 'Guests & Feedback' => 'Guests', 'Documents & Records' => 'Records',
            'Payables & Payments' => 'Payables', 'Financial Reports' => 'Reports', 'Purchase Requests' => 'Requests',
            'Assets & Maintenance' => 'Assets', 'Vehicles & Drivers' => 'Vehicles', 'User Management' => 'Users',
            'Roles & Permissions' => 'Roles', 'Overtime & OB' => 'Overtime',
            'GM Dashboard' => 'GM', 'My Approvals' => 'Approvals', 'Loans & Advances' => 'Loans',
            'Government Remittances' => 'Remittances', 'HR Analytics' => 'HR data', 'Diagnostic Scheduling' => 'Check-ups',
        ];
?>
    <?php foreach ($mobileNavLinks as $link): $active = $isSidebarActive($link[3], $link[0]); ?>
        <a href="<?= app_url() ?><?= $escapeSidebar($link[1]) ?>" class="bottom-nav-item<?= $active ? ' active' : '' ?>" data-route-prefix="<?= $escapeSidebar($link[3]) ?>"<?= $active ? ' aria-current="page"' : '' ?>><?= $sidebarIcon($link[2]) ?><span><?= $escapeSidebar($shortNames[$link[0]] ?? $link[0]) ?></span></a>
    <?php endforeach; ?>
</nav>
<?php
$chatbotPartial = true;
require APP_ROOT . '/resources/views/components/chatbot.php';
unset($chatbotPartial);
?>
<!-- hr-persistent-shell:end -->
