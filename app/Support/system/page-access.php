<?php

/**
 * Page-level RBAC for the existing HR3 pages and their action endpoints.
 *
 * One map: page => [permission, minimum scope], ['any' => [[permission, minimum scope], ...]] (one is enough),
 * or ['admin_menu' => true] (hr_admin_menu_scope(): manages user accounts, or a department approver).
 * Only permissions decide; role names are never checked.
 * bootstrap/app.php calls hr_enforce_page_access() on every protected page; endpoints that do
 * not load the bootstrap call it themselves. Pages that are not listed keep their own checks
 * (the new HR1/HR2/HR4 pages check permissions per action).
 *
 * The map follows each module's own tab bars: self-service pages need "own" scope (every staff
 * account has the Employee role), management pages need department scope, admin pages need
 * all scope. A listed page is refused when this session's permissions cannot be loaded.
 */
require_once dirname(__DIR__, 3) . '/bootstrap/paths.php';
require_once dirname(__DIR__) . '/system/rbac.php';

/** Does this session's permissions satisfy one page rule (see hr_page_access_rules())? */
function hr_page_rule_allows(array $rule): bool
{
    if (!empty($rule['admin_menu'])) {
        return hr_admin_menu_scope() !== 'own';
    }
    foreach ($rule['any'] ?? [$rule] as [$permission, $minimum]) {
        if (hr_scope_at_least($permission, $minimum)) {
            return true;
        }
    }
    return false;
}

/**
 * May this person open the page at $url? Its rule from hr_page_access_rules(), or $access (same format) for a page
 * without one; a page with neither is open to every signed-in person. Used by search and the shortcuts list.
 */
function hr_url_allowed(string $url, ?array $access = null): bool
{
    // Rules are keyed by the path under public/ ("hr3/leave/leave-type.php"); the URL may carry the site's base path.
    $parts = explode('/', (string) parse_url($url, PHP_URL_PATH));
    $rules = hr_page_access_rules();
    $rule = $access ?? $rules[implode('/', array_slice($parts, -3))] ?? $rules[implode('/', array_slice($parts, -2))] ?? null;
    return $rule === null || hr_page_rule_allows($rule);
}

function hr_page_access_rules(): array
{
    // System administration pages: whoever manages user accounts for the whole system
    // (Admin and Super Admin today). Admins-and-managers pages: that, or a department approver.
    $admins = ['user.manage', 'all'];
    $adminsAndManagers = ['admin_menu' => true]; // hr_admin_menu_scope() in rbac.php is 'all' or 'department'
    return [
        // Employee module (HR4 Core HCM): directory for department+ scope, changes for HR admins only
        'shared/employee/employee.php' => ['employee.view', 'department'],
        'shared/employee/view-personal-details.php' => ['employee.view', 'department'],
        'shared/employee/addemployee.php' => ['employee.edit', 'all'],
        'shared/employee/update-employee.php' => ['employee.edit', 'all'],
        'shared/employee/delete-employee.php' => ['employee.edit', 'all'],
        'shared/employee/department-type.php' => ['employee.edit', 'all'],
        'shared/employee/position-type.php' => ['employee.edit', 'all'],

        // Shift & schedule: own calendar and requests for everyone, management for department+
        'hr3/shift/assign-shift.php' => ['schedule.view', 'own'],
        'hr3/shift/req-shift.php' => ['schedule.request', 'own'],
        'hr3/shift/view-shift.php' => ['schedule.manage', 'department'],
        'hr3/shift/no-shift.php' => ['schedule.manage', 'department'],
        'hr3/shift/shift-auto-balance.php' => ['schedule.manage', 'department'],
        'hr3/shift/add-shift.php' => ['schedule.manage', 'department'],
        'hr3/shift/reqType.php' => ['schedule.manage', 'department'],
        'hr3/shift/status-type.php' => ['schedule.manage', 'department'],
        'hr3/shift/holiday.php' => ['schedule.manage', 'department'],
        'hr3/shift/publish.php' => ['schedule.manage', 'department'],

        // Leave: request and own balance for everyone; other people's balances for department+
        'hr3/leave/assign-leave.php' => ['leave.request', 'own'],
        'hr3/leave/leave.php' => ['leave.view', 'own'],
        'hr3/leave/leave-balance.php' => ['leave.view', 'own'],
        'hr3/leave/employee-leave-balance.php' => ['leave.view', 'department'],
        'hr3/leave/leave-type.php' => ['leave.approve', 'department'],
        'hr3/leave/calendar.php' => ['leave.view', 'department'],
        'hr3/leave/blackouts.php' => ['leave.approve', 'all'],

        // Claims: own claims for everyone; budgets and configuration for approvers
        'hr3/claims/view-assign-claim.php' => ['claims.view', 'own'],
        'hr3/claims/claims.php' => ['claims.view', 'own'],
        'hr3/claims/employee-claims-list.php' => ['claims.view', 'own'],
        'hr3/claims/employee-claims-detail.php' => ['claims.view', 'own'], // + per-record check in the page
        'hr3/claims/claims-view.php' => ['claims.approve', 'department'],
        'hr3/claims/eventType.php' => ['claims.approve', 'department'],
        'hr3/claims/expenses-type.php' => ['claims.approve', 'department'],
        'hr3/claims/claims-summary.php' => ['claims.approve', 'department'], // budgets as in claimsView; changes need 'all' (in the file)

        // Timesheet
        'hr3/timesheet/timesheet.php' => ['timesheet.view', 'own'],
        'hr3/timesheet/timesheet-report.php' => ['timesheet.view', 'department'],
        'hr3/timesheet/timesheet15day.php' => ['timesheet.approve', 'department'],
        'hr3/timesheet/dashboard2.php' => ['attendance.view', 'department'],
        'hr3/timesheet/manageAllowedLocation.php' => $admins,

        // Time & attendance: own log and exceptions for everyone (each sees their scope); the absence register and
        // the attendance rules for all scope. Corrections are checked in the page (request or approve).
        'hr3/time-attendance/time.php' => ['attendance.view', 'own'],
        'hr3/time-attendance/exceptions.php' => ['attendance.view', 'own'],
        'hr3/time-attendance/timeAnomaly.php' => ['attendance.view', 'own'],
        'hr3/time-attendance/absence-management.php' => ['attendance.view', 'all'],
        'hr3/time-attendance/rules.php' => ['attendance.correction.approve', 'all'],
        'hr3/time-check/set-office-location.php' => $admins,

        // Settings (same audience as the Settings tab bar)
        'shared/user/pdf-report-password.php' => $adminsAndManagers,
        'shared/settings/notification-management.php' => $adminsAndManagers,
        'shared/settings/email-notification.php' => ['user.manage', 'all'],
        'shared/settings/email-dashboard.php' => ['user.manage', 'all'],
        'shared/settings/system-health.php' => $admins,
        'shared/settings/discord-management-notification.php' => $admins,
        'shared/settings/module-name.php' => $admins,
        'shared/settings/session-timeout.php' => ['system.settings.manage', 'all'],
        'shared/settings/approval-rules.php' => ['system.settings.manage', 'all'],
        'shared/settings/chatbot-review.php' => ['chatbot.review', 'all'],

        // User management (same audience as the User Management tab bar)
        'shared/user/user-profile.php' => $adminsAndManagers,
        'shared/user/user-log.php' => $adminsAndManagers,
        'shared/user/create-user.php' => ['user.invite', 'department'], // managers: own department only (app/Support/shared/user-accounts.php)
        'shared/user/role-type.php' => ['role.assign', 'all'],
    ];
}

/** Stop the request with 403 when the current page's rule is not met. */
function hr_enforce_page_access(?string $script = null): void
{
    if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
        session_start();
    }
    // Signed out from another browser, by "Wasn't me" or a password change: the session is emptied, so the
    // endpoint's own login check refuses it (app/Support/system/login-security.php).
    require_once APP_ROOT . '/app/Support/system/login-security.php';
    app_auth_session_still_valid();
    if (empty($_SESSION['user_id'])) {
        return; // not signed in: the page's own login check applies
    }
    if (empty($_SESSION['rbac_loaded'])) {
        // Endpoints can be called before any page has loaded this session's permissions.
        try {
            require_once APP_ROOT . '/app/Support/system/db.php';
            $mainDb = hr_db_try();
            if ($mainDb) {
                hr_refresh_session_access($mainDb);
            }
        } catch (Throwable $error) {
            error_log('RBAC load in page gate failed: ' . $error->getMessage());
        }
    }
    if ($script === null) {
        $key = app_current_page(); // routed pages have no file: public/router.php names them (bootstrap/paths.php)
    } else {
        $public = realpath(APP_PUBLIC_ROOT);
        $file = realpath($script);
        if (!$public || !$file || strpos($file, $public . DIRECTORY_SEPARATOR) !== 0) {
            return;
        }
        $key = str_replace(DIRECTORY_SEPARATOR, '/', substr($file, strlen($public) + 1));
    }
    if ($key === '') {
        return;
    }
    $rule = hr_page_access_rules()[$key] ?? null;
    if ($rule === null) {
        return;
    }
    $allowed = !empty($_SESSION['rbac_loaded']) && hr_page_rule_allows($rule); // permissions not loaded: refuse
    if ($allowed) {
        return;
    }
    $wantsJson = stripos($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json') !== false
        || !empty($_SERVER['HTTP_X_REQUESTED_WITH'])
        || ($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET';
    if ($wantsJson) {
        http_response_code(403);
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'status' => 'error', 'message' => 'You do not have permission to do this.']);
        exit;
    }
    hr_forbidden('Your role does not include access to this page.');
}
