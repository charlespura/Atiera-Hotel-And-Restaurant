<?php

/**
 * Transitional adapter for requests that have not moved to Laravel yet.
 * Keep this in public/index.php's request path until the old application is retired.
 */
$legacyRoot = dirname(__DIR__) . '/legacy';
$legacyPublic = realpath($legacyRoot . '/public');
$legacyPath = ltrim(rawurldecode((string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH)), '/');

if ($legacyPublic === false || str_contains($legacyPath, "\0")) {
    return false;
}

// Old page addresses Laravel redirects (resources/data/legacy-addresses.php).
if (isset((require dirname(__DIR__) . '/resources/data/legacy-addresses.php')[$legacyPath])) {
    return false;
}
// Old page links are redirected by Laravel. Legacy forms already open in a tab can still submit.
if ($legacyPath === 'hr3/claims/claims-summary.php') {
    return false;
}
if ($legacyPath === 'include/hr3-file.php' && ($_GET['kind'] ?? '') === 'claim') {
    return false;
}
if ($legacyPath === 'hr3/staffing/planner.php') {
    return false;
}
if ($legacyPath === 'hr3/time-attendance/rules.php') {
    return false;
}
if ($legacyPath === 'hr3/time-attendance/time.php') {
    return false;
}
if ($legacyPath === 'hr3/time-attendance/absence-management.php') {
    return false;
}
if (in_array($legacyPath, ['hr3/time-attendance/corrections.php', 'hr3/time-attendance/correction-days.php', 'hr3/time-attendance/exceptions.php'], true)) {
    return false;
}
if ($legacyPath === 'hr3/time-check/set-office-location.php') {
    return false;
}
if (in_array($legacyPath, ['hr3/overtime/requests.php', 'hr3/overtime/official-business.php'], true)) {
    return false;
}
// The guest website pages Laravel serves (routes/booking.php).
if (in_array($legacyPath, ['booking/photo.php', 'booking/feedback.php', 'booking/lost-found.php', 'booking/order.php', 'booking/account.php', 'booking/index.php', 'booking/', 'booking',
    'kiosk/index.php', 'kiosk/', 'kiosk', 'kiosk/api.php', 'kiosk/status.php'], true)) {
    return false;
}
if (in_array($legacyPath, ['hr3/time-check/clockin-python.php', 'hr3/time-check/geo-location.php', 'hr3/time-check/verify-python.php'], true)) {
    return false;
}
// ATIERAbot (routes/departments/shared.php): its endpoints take POST at these addresses.
if (in_array($legacyPath, ['api/chatbot.php', 'api/chatbot-api.php', 'api/chatbotApi.php', 'get-chat-history.php', 'save-chat-history.php', 'chatbot.php'], true)) {
    return false;
}
if (in_array($legacyPath, ['hr3/timesheet/timesheet.php', 'hr3/timesheet/timesheet15day.php', 'hr3/timesheet/timesheet-report.php', 'hr3/timesheet/cutoff.php', 'hr3/timesheet/dashboard.php'], true)) {
    return false;
}
if (in_array($legacyPath, [
    'hr1/applicants/file.php', 'shared/employee/contract-type.php', 'shared/employee/department-type.php', 'shared/employee/position-type.php', 'shared/employee/job-history.php', 'shared/employee/government-ids.php', 'shared/employee/employee.php', 'shared/employee/view-personal-details.php', 'shared/employee/addemployee.php', 'shared/approvals/inbox.php', 'shared/announcements/board.php', 'shared/settings/approval-rules.php', 'shared/settings/security-alerts.php', 'shared/settings/email-dashboard.php', 'shared/settings/session-timeout.php', 'shared/settings/notification-preferences.php', 'shared/rbac/roles.php', 'shared/rbac/matrix.php', 'shared/rbac/assignments.php', 'include/export-download.php', 'shared/user/pdf-report-password.php', 'shared/user/change-password.php', 'shared/user/user-log.php', 'shared/user/setting.php', 'shared/user/profile.php', 'shared/user/user-profile.php', 'shared/user/create-user.php', 'shared/settings/configurable-types.php', 'shared/settings/notification-management.php', 'shared/settings/view-notification.php', 'shared/settings/chatbot-review.php', 'shared/executive/dashboard.php', 'shared/executive/live-office.php', 'shared/executive/live-office-feed.php', 'shared/settings/module-name.php', 'shared/settings/email-notification.php', 'shared/settings/discord-management-notification.php', 'shared/settings/process-discord-notifications-cron.php', 'shared/settings/send-discord-notification.php', 'shared/settings/system-health.php', 'include/get-notifications.php', 'include/search.php', 'verify/document.php', 'skill-and-technology.php', 'config/heartbeat.php', 'app-shell.php', 'fullscreen.php', 'not-found.php', 'shared/employee/update-employee.php', 'include/clock-info.php', 'include/system-help.php', 'include/open-notification.php', 'shared/rbac/audit-trail.php', 'shared/user/role-type.php', 'shared/helpdesk/new.php', 'shared/helpdesk/my-tickets.php', 'shared/helpdesk/queue.php',
    'shared/helpdesk/ticket.php', 'shared/helpdesk/admin.php', 'shared/helpdesk/dashboard.php', 'hr3/time-attendance/employee-attendance-report.php', 'hr3/time-attendance/cronjob-absence.php',
    'hr3/claims/claims-view.php',
    'hr3/claims/employee-claims-list.php',
    'hr3/claims/employee-claims-detail.php',
    'hr3/claims/view-assign-claim.php',
    'hr3/claims/claims.php',
    'hr3/claims/expenses-type.php',
    'hr3/shift/add-shift.php', 'hr3/shift/holiday.php', 'hr3/shift/assign-shift.php', 'hr3/shift/no-shift.php',
    'hr3/shift/pdfreport.php', 'hr3/shift/shift-schedulereport.php', 'hr3/shift/exportpdf.php',
    'hr3/shift/publish.php',
    'hr3/shift/req-shift.php',
    'hr3/shift/shift-auto-balance.php',
    'hr3/shift/status-type.php',
    'hr3/shift/view-shift.php',
    'hr3/shift/calendar-feed.php', 'hr3/shift/download-calendar.php', 'hr3/shift/discord-callback.php',
    'hr4/benefits/types.php', 'hr4/benefits/plans.php', 'hr4/benefits/my-benefits.php',
    'hr4/compensation/grades.php', 'hr4/compensation/adjustments.php', 'hr4/separation/types.php', 'hr4/separation/requests.php', 'hr4/loans/types.php', 'hr4/loans/my-loans.php', 'hr4/loans/requests.php', 'hr4/analytics/overview.php', 'hr4/payroll/contributions.php', 'hr4/payroll/remittances.php', 'hr4/payroll/service-charge.php', 'hr4/payroll/periods.php',
    'hr4/diagnostics/setup.php', 'hr4/diagnostics/new.php', 'hr4/diagnostics/requests.php', 'hr4/diagnostics/reports.php', 'hr4/diagnostics/file.php',
    'adm/administrative/facilities.php', 'adm/administrative/legal.php',
    'core1/hotel/guests.php', 'core1/hotel/rooms.php',
    'core1/hotel/reservations.php', 'core1/hotel/frontdesk.php', 'core1/hotel/housekeeping.php',
    'core1/hotel/website.php', 'core1/hotel/lost-found.php',
    'core2/restaurant/banquets.php', 'core2/restaurant/kitchen.php', 'core2/restaurant/menu.php',
    'core2/restaurant/pos.php', 'core2/restaurant/qr.php', 'core2/restaurant/tables.php',
    'adm/administrative/visitors.php', 'adm/administrative/records.php',
    'log1/logistics/requests.php', 'fin/financials/budgets.php', 'fin/financials/reports.php', 'log2/fleet/costs.php', 'log2/fleet/vehicles.php', 'log2/fleet/trips.php', 'fin/financials/ledger.php', 'fin/financials/payables.php', 'fin/financials/receivables.php', 'log1/logistics/suppliers.php', 'log1/logistics/documents.php', 'log1/logistics/inventory.php', 'log1/logistics/orders.php', 'log1/logistics/assets.php',
], true)
    && in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD'], true)) {
    return false;
}

if ($legacyPath === '') {
    $legacyPath = 'index.php';
} elseif (str_ends_with($legacyPath, '/') && is_dir($legacyPublic . '/' . $legacyPath)) {
    $legacyPath .= 'index.php';
}

if (
    !str_ends_with($legacyPath, '.php')
    || preg_match('~(^|/)\.|^(uploads|picture)/~i', $legacyPath)
) {
    return false;
}

$legacyFile = realpath($legacyPublic . '/' . $legacyPath);
if (
    $legacyFile !== false
    && str_starts_with($legacyFile, $legacyPublic . DIRECTORY_SEPARATOR)
    && is_file($legacyFile)
) {
    $_SERVER['SCRIPT_NAME'] = $_SERVER['PHP_SELF'] = '/' . $legacyPath;
    $_SERVER['SCRIPT_FILENAME'] = $legacyFile;
    chdir(dirname($legacyFile));
    require $legacyFile;

    return true;
}

$legacyRoutes = require $legacyRoot . '/app/Http/routes.php';
$legacyRedirects = require $legacyRoot . '/app/Http/redirects.php';
if (isset($legacyRoutes[$legacyPath]) || isset($legacyRedirects[$legacyPath])) {
    $_SERVER['SCRIPT_NAME'] = $_SERVER['PHP_SELF'] = '/router.php';
    $_SERVER['SCRIPT_FILENAME'] = $legacyPublic . DIRECTORY_SEPARATOR . 'router.php';
    require $legacyPublic . '/router.php';

    return true;
}

return false;
