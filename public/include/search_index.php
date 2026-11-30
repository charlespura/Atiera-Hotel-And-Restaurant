<?php
require_once __DIR__ . '/../../app/Support/audit_request.php'; // audit trail
require_once __DIR__ . '/../../app/Support/navigation.php';

/**
 * Global Search Index
 * Used by search.php
 * DO NOT scan folders dynamically (security + performance)
 */

$SEARCH_PAGES = [

    /* ================= DASHBOARD ================= */
    [
        "title" => "Dashboard",
        "keywords" => ["dashboard", "home"],
        "url" => hr3_url('/timesheet/dashboard.php'),
        "roles" => ["Admin", "Manager", "Employee"]
    ],

    /* ================= EMPLOYEE ================= */
    [
        "title" => "Employee MasterList",
        "keywords" => ["employee", "employees", "staff", "list"],
        "url" => hr3_url('/employee/employee.php'),
        "roles" => ["Admin", "Manager"]
    ],
    [
        "title" => "Add Employee",
        "keywords" => ["add employee", "new employee", "create employee"],
        "url" => hr3_url('/employee/addemployee.php'),
        "roles" => ["Admin", "Manager"]
    ],

    /* ================= USER MANAGEMENT ================= */
    [
        "title" => "User Profile",
        "keywords" => ["user", "profile", "account"],
        "url" => hr3_url('/user/userProfile.php'),
        "roles" => ["Admin"]
    ],
    [
        "title" => "User Log",
        "keywords" => ["user log", "login history", "sign in log"],
        "url" => hr3_url('/user/userLog.php'),
        "roles" => ["Admin"]
    ],

    /* ================= TIME & ATTENDANCE ================= */
    [
        "title" => "Attendance Log",
        "keywords" => ["attendance", "time log", "clock"],
        "url" => hr3_url('/timeAndattendance/time.php'),
        "roles" => ["Admin", "Manager", "Employee"]
    ],
    [
        "title" => "Attendance Exceptions",
        "keywords" => ["exception", "anomaly", "attendance anomaly", "missing clock-out", "absent", "late pattern"],
        "url" => hr3_url('/timeAndattendance/exceptions.php'),
        "roles" => ["Admin", "Manager", "Employee"]
    ],
    [
        "title" => "Attendance Corrections",
        "keywords" => ["correction", "missed clock-out", "forgot to clock out", "wrong time", "certificate of attendance"],
        "url" => hr3_url('/timeAndattendance/corrections.php'),
        "roles" => ["Admin", "Manager", "Employee"]
    ],
    [
        "title" => "Close the Cut-off",
        "keywords" => ["cut-off", "cutoff", "close period", "payroll hand-off", "timesheet checklist"],
        "url" => hr3_url('/timesheet/cutoff.php'),
        "roles" => ["Admin", "Manager"]
    ],
    [
        "title" => "Publish Roster",
        "keywords" => ["publish", "roster", "schedule draft", "publish schedule"],
        "url" => hr3_url('/shift/publish.php'),
        "roles" => ["Admin", "Manager"]
    ],
    [
        "title" => "Leave Calendar",
        "keywords" => ["leave calendar", "who is off", "on leave", "coverage"],
        "url" => hr3_url('/leave/calendar.php'),
        "roles" => ["Admin", "Manager"]
    ],
    [
        "title" => "Face Recognition",
        "keywords" => ["face", "camera", "clock in", "clock out", "time clock", "python"],
        "url" => hr3_url('/timeCheck/clockinPython.php'),
        "roles" => ["Admin"]
    ],
    [
        "title" => "Allowed Location",
        "keywords" => ["location", "office location"],
        "url" => hr3_url('/timeCheck/setOfficeLocation.php'),
        "roles" => ["Admin"]
    ],
    [
        "title" => "Manage Allowed Location",
        "keywords" => ["manage location", "allowed location"],
        "url" => hr3_url('/timesheet/manageAllowedLocation.php'),
        "roles" => ["Admin"]
    ],

    /* ================= SHIFT & SCHEDULE ================= */
    [
        "title" => "Assign Shift",
        "keywords" => ["assign shift", "shift"],
        "url" => hr3_url('/shift/assignShift.php'),
        "roles" => ["Admin", "Manager"]
    ],
    [
        "title" => "My Shift",
        "keywords" => ["my shift", "shift"],
        "url" => hr3_url('/shift/assignShift.php'),
        "roles" => ["Employee"]
    ],
    [
        "title" => "View Shift",
        "keywords" => ["view shift", "shift list"],
        "url" => hr3_url('/shift/viewShift.php'),
        "roles" => ["Admin", "Manager"]
    ],
    [
        "title" => "No Shift Employee",
        "keywords" => ["no shift", "unassigned"],
        "url" => hr3_url('/shift/noShift.php'),
        "roles" => ["Admin", "Manager"]
    ],
    [
        "title" => "Shift Auto Balance",
        "keywords" => ["auto balance", "shift balance"],
        "url" => hr3_url('/shift/shiftAutoBalance.php'),
        "roles" => ["Admin", "Manager"]
    ],
    [
        "title" => "Request Shift",
        "keywords" => ["request shift"],
        "url" => hr3_url('/shift/reqShift.php'),
        "roles" => ["Admin", "Manager", "Employee"]
    ],
    [
        "title" => "Add Shift",
        "keywords" => ["add shift"],
        "url" => hr3_url('/shift/addShift.php'),
        "roles" => ["Admin", "Manager"]
    ],
    [
        "title" => "Shift Request Type",
        "keywords" => ["request type"],
        "url" => hr3_url('/shift/reqType.php'),
        "roles" => ["Admin", "Manager"]
    ],
    [
        "title" => "Shift Status Type",
        "keywords" => ["status type"],
        "url" => hr3_url('/shift/statusType.php'),
        "roles" => ["Admin", "Manager"]
    ],

    /* ================= TIMESHEET ================= */
    [
        "title" => "Timesheet",
        "keywords" => ["timesheet"],
        "url" => hr3_url('/timesheet/timesheet.php'),
        "roles" => ["Admin", "Manager", "Employee"]
    ],
    [
        "title" => "Timesheet Report",
        "keywords" => ["timesheet report"],
        "url" => hr3_url('/timesheet/timesheetReport.php'),
        "roles" => ["Admin", "Manager"]
    ],
    [
        "title" => "Timesheet 15 Days",
        "keywords" => ["15 days", "half month"],
        "url" => hr3_url('/timesheet/timesheet15day.php'),
        "roles" => ["Admin", "Manager"]
    ],

    /* ================= LEAVE ================= */
    [
        "title" => "Assign Leave",
        "keywords" => ["assign leave"],
        "url" => hr3_url('/leave/assignLeave.php'),
        "roles" => ["Admin", "Manager"]
    ],
    [
        "title" => "Request Leave",
        "keywords" => ["request leave"],
        "url" => hr3_url('/leave/assignLeave.php'),
          "roles" => ["Admin", "Manager", "Employee"]
    ],
    [
        "title" => "Leave Balance",
        "keywords" => ["leave balance"],
        "url" => hr3_url('/leave/leaveBalance.php'),
        "roles" => ["Admin", "Manager", "Employee"]
    ],
    [
        "title" => "Employee Leave Balance",
        "keywords" => ["employee leave"],
        "url" => hr3_url('/leave/employeeLeaveBalance.php'),
        "roles" => ["Admin", "Manager"]
    ],
    [
        "title" => "Leave Type",
        "keywords" => ["leave type"],
        "url" => hr3_url('/leave/leaveType.php'),
        "roles" => ["Admin", "Manager"]
    ],

    /* ================= CLAIMS ================= */
    [
        "title" => "Employee Claims",
        "keywords" => ["claims", "employee claims"],
        "url" => hr3_url('/claims/viewAssignClaim.php'),
        "roles" => ["Admin", "Manager"]
    ],
    [
        "title" => "My Claims",
        "keywords" => ["my claims"],
        "url" => hr3_url('/claims/viewAssignClaim.php'),
          "roles" => ["Admin", "Manager", "Employee"]
    ],
    [
        "title" => "Assign Claims",
        "keywords" => ["assign claims"],
        "url" => hr3_url('/claims/claims.php'),
        "roles" => ["Admin", "Manager"]
    ],
    [
        "title" => "Submit Claims",
        "keywords" => ["submit claims"],
        "url" => hr3_url('/claims/claims.php'),
         "roles" => ["Admin", "Manager", "Employee"]
    ],
    [
        "title" => "Event Type",
        "keywords" => ["event type"],
        "url" => hr3_url('/claims/eventType.php'),
        "roles" => ["Admin", "Manager"]
    ],
    [
        "title" => "Expenses Type",
        "keywords" => ["expenses type"],
        "url" => hr3_url('/claims/expensesType.php'),
        "roles" => ["Admin", "Manager"]
    ],
     [
        "title" => " Claims Budget Summary",
        "keywords" => ["expenses type"],
        "url" => hr3_url('/claims/claimsView.php'),
        "roles" => ["Admin"]
    ],


    /* ================= SETTINGS ================= */
    [
        "title" => "Export Protection (PDF / Excel passwords)",
        "keywords" => ["pdf password", "export password", "excel password", "report password", "export"],
        "url" => hr3_url('/user/pdfReportPassword.php'),
        "roles" => ["Admin", "Manager"]
    ],
    [
        "title" => "Session Timeout (auto sign-out)",
        "keywords" => ["session timeout", "idle", "logout timer", "auto logout", "inactivity"],
        "url" => hr3_url('/settings/sessionTimeout.php'),
        "permission" => "user.manage" // the page itself allows only the Super Admin
    ],
    [
        "title" => "Notification Management",
        "keywords" => ["notification"],
        "url" => hr3_url('/settings/notificationManagement.php'),
        "roles" => ["Admin", "Manager"]
    ],
    [
        "title" => "System Health",
        "keywords" => ["system health", "monitoring"],
        "url" => hr3_url('/settings/system_health.php'),
        "roles" => ["Admin"]
    ],
    [
        "title" => "System Status",
        "keywords" => ["system status", "module status", "departments", "setup", "migration", "email delivery"],
        "url" => hr3_url('/settings/module_name.php'),
        "roles" => ["Admin"]
    ],
    [
        "title" => "Approve a sign-in",
        "keywords" => ["quick sign in", "qr", "scan", "approve", "code"],
        "url" => hr3_url('/user/quick_signin.php'),
        "roles" => ["Admin", "Manager", "Employee"]
    ],
    [
        "title" => "Sign-in & security",
        "keywords" => ["2fa", "two-factor", "authenticator", "passkey", "sessions", "devices", "sign out", "security", "recovery codes"],
        "url" => hr3_url('/user/security.php'),
        "roles" => ["Admin", "Manager", "Employee"]
    ],
];

/* ================= HR1 / HR2 / HR4 MODULES =================
 * These entries use "permission" (RBAC) instead of "roles": search.php shows an
 * entry when the signed-in user has that permission.
 */
require_once __DIR__ . '/../../app/Support/hr_pages.php';
foreach (hr_module_pages() as [$title, $keywords, $path, $permission]) {
    $SEARCH_PAGES[] = ['title' => $title, 'keywords' => $keywords, 'url' => hr3_url($path), 'roles' => [], 'permission' => $permission];
}
