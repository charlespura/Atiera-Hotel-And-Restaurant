<?php
/**
 * Page-level RBAC for the existing HR3 pages and their action endpoints.
 *
 * One map: page => [permission, minimum scope], or ['module' => ..., 'module_roles' => [...]]
 * (the module's role from permissions, see hr3_module_role()).
 * bootstrap/app.php calls hr_enforce_page_access() on every protected page; endpoints that do
 * not load the bootstrap call it themselves. Pages that are not listed keep their own checks
 * (the new HR1/HR2/HR4 pages check permissions per action).
 *
 * The map follows each module's own tab bars: self-service pages need "own" scope (every staff
 * account has the Employee role), management pages need department scope, admin pages need
 * all scope or an admin role. Without loaded permissions (RBAC not installed) nothing changes.
 */
require_once dirname(__DIR__, 2) . '/bootstrap/paths.php';
require_once __DIR__ . '/rbac.php';

function hr_page_access_rules(): array
{
    // System administration pages: whoever manages user accounts for the whole system
    // (Admin and Super Admin today). Admin-or-Manager pages: the user/settings module role
    // from permissions (hr3_module_role() in rbac.php), not role names.
    $admins = ['user.manage', 'all'];
    $adminsAndManagers = ['module' => 'settings', 'module_roles' => ['Admin', 'Manager']];
    return [
        // Employee module (HR4 Core HCM): directory for department+ scope, changes for HR admins only
        'employee/employee.php' => ['employee.view', 'department'],
        'employee/viewPersonalDetails.php' => ['employee.view', 'department'],
        'employee/addemployee.php' => ['employee.edit', 'all'],
        'employee/updateEmployee.php' => ['employee.edit', 'all'],
        'employee/deleteEmployee.php' => ['employee.edit', 'all'],
        'employee/departmentType.php' => ['employee.edit', 'all'],
        'employee/positionType.php' => ['employee.edit', 'all'],

        // Shift & schedule: own calendar and requests for everyone, management for department+
        'shift/assignShift.php' => ['schedule.view', 'own'],
        'shift/reqShift.php' => ['schedule.request', 'own'],
        'shift/viewShift.php' => ['schedule.manage', 'department'],
        'shift/noShift.php' => ['schedule.manage', 'department'],
        'shift/shiftAutoBalance.php' => ['schedule.manage', 'department'],
        'shift/save_schedule.php' => ['schedule.manage', 'department'],
        'shift/save_note.php' => ['schedule.manage', 'department'],
        'shift/addShift.php' => ['schedule.manage', 'department'],
        'shift/reqType.php' => ['schedule.manage', 'department'],
        'shift/statusType.php' => ['schedule.manage', 'department'],
        'shift/holiday.php' => ['schedule.manage', 'department'],
        'shift/publish.php' => ['schedule.manage', 'department'],

        // Leave: request and own balance for everyone; other people's balances for department+
        'leave/assignLeave.php' => ['leave.request', 'own'],
        'leave/leave.php' => ['leave.view', 'own'],
        'leave/leaveBalance.php' => ['leave.view', 'own'],
        'leave/employeeLeaveBalance.php' => ['leave.view', 'department'],
        'leave/leaveType.php' => ['leave.approve', 'department'],
        'leave/calendar.php' => ['leave.view', 'department'],
        'leave/blackouts.php' => ['leave.approve', 'all'],

        // Claims: own claims for everyone; budgets and configuration for approvers
        'claims/viewAssignClaim.php' => ['claims.view', 'own'],
        'claims/claims.php' => ['claims.view', 'own'],
        'claims/employee_claims_list.php' => ['claims.view', 'own'],
        'claims/employee_claims_detail.php' => ['claims.view', 'own'], // + per-record check in the page
        'claims/claimsView.php' => ['claims.approve', 'department'],
        'claims/eventType.php' => ['claims.approve', 'department'],
        'claims/expensesType.php' => ['claims.approve', 'department'],

        // Timesheet
        'timesheet/timesheet.php' => ['timesheet.view', 'own'],
        'timesheet/timesheetReport.php' => ['timesheet.view', 'department'],
        'timesheet/timesheet15day.php' => ['timesheet.approve', 'department'],
        'timesheet/timesheet_action.php' => ['timesheet.approve', 'department'],
        'timesheet/dashboard2.php' => ['attendance.view', 'department'],
        'timesheet/manageAllowedLocation.php' => $admins,

        // Time & attendance: own log and exceptions for everyone (each sees their scope); the absence register and
        // the attendance rules for all scope. Corrections are checked in the page (request or approve).
        'timeAndattendance/time.php' => ['attendance.view', 'own'],
        'timeAndattendance/exceptions.php' => ['attendance.view', 'own'],
        'timeAndattendance/timeAnomaly.php' => ['attendance.view', 'own'],
        'timeAndattendance/absenceManagement.php' => ['attendance.view', 'all'],
        'timeAndattendance/rules.php' => ['attendance.correction.approve', 'all'],
        'timeCheck/setOfficeLocation.php' => $admins,

        // Settings (same audience as the Settings tab bar)
        'user/pdfReportPassword.php' => $adminsAndManagers,
        'settings/notificationManagement.php' => $adminsAndManagers,
        'settings/emailNotification.php' => ['user.manage', 'all'],
        'settings/email_dashboard.php' => ['user.manage', 'all'],
        'settings/system_health.php' => $admins,
        'settings/discord_management_notification.php' => $admins,
        'settings/module_name.php' => $admins,
        'settings/sessionTimeout.php' => $admins, // + Super Admin only, checked in the page

        // User management (same audience as the User Management tab bar)
        'user/userProfile.php' => $adminsAndManagers,
        'user/userLog.php' => $adminsAndManagers,
        'user/createUser.php' => ['user.manage', 'all'],
        'user/roleType.php' => ['role.assign', 'all'],
    ];
}

/** Stop the request with 403 when the current page's rule is not met. */
function hr_enforce_page_access(?string $script = null): void
{
    if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
        session_start();
    }
    // Signed out from another browser, by "Wasn't me" or a password change: the session is emptied, so the
    // endpoint's own login check refuses it (app/Support/login_security.php).
    require_once HR3_ROOT . '/app/Support/login_security.php';
    hr3_auth_session_still_valid();
    if (empty($_SESSION['user_id'])) {
        return; // not signed in: the page's own login check applies
    }
    if (empty($_SESSION['rbac_loaded'])) {
        // Endpoints can be called before any page has loaded this session's permissions.
        try {
            $hr3DbConfigOnly = true;
            $config = require HR3_ROOT . '/config/database/main.php';
            $mainDb = new mysqli($config['host'], $config['user'], $config['pass'], $config['db']);
            $mainDb->query("SET time_zone = '+08:00'");
            hr_refresh_session_access($mainDb);
            $mainDb->close();
        } catch (Throwable $error) {
            error_log('RBAC load in page gate failed: ' . $error->getMessage());
        }
    }
    if (empty($_SESSION['rbac_loaded'])) {
        return; // RBAC not installed: keep each page's own checks.
    }
    $public = realpath(HR3_PUBLIC_ROOT);
    $file = realpath($script ?? ($_SERVER['SCRIPT_FILENAME'] ?? ''));
    if (!$public || !$file || strpos($file, $public . DIRECTORY_SEPARATOR) !== 0) {
        return;
    }
    $key = str_replace(DIRECTORY_SEPARATOR, '/', substr($file, strlen($public) + 1));
    $rule = hr_page_access_rules()[$key] ?? null;
    if ($rule === null) {
        return;
    }
    if (isset($rule['module_roles'])) {
        $allowed = in_array(hr3_role($rule['module']), $rule['module_roles'], true);
    } else {
        $allowed = isset($rule['roles']) ? hr_has_role(...$rule['roles']) : hr_scope_at_least($rule[0], $rule[1]);
    }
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
