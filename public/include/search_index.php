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
        "url" => app_url('/timesheet/dashboard.php')
    ],

    /* ================= EMPLOYEE ================= */
    [
        "title" => "Employee MasterList",
        "keywords" => ["employee", "employees", "staff", "list"],
        "url" => app_url('/employee/employee.php')
    ],
    [
        "title" => "Add Employee",
        "keywords" => ["add employee", "new employee", "create employee"],
        "url" => app_url('/employee/addemployee.php')
    ],
    [
        "title" => "Create Employee Account",
        "keywords" => ["create account", "create acc", "create user", "new user account", "create employee account", "user account"],
        "url" => app_url('/user/createUser.php')
    ],

    /* ================= USER MANAGEMENT ================= */
    [
        "title" => "User Profile",
        "keywords" => ["user", "profile", "account"],
        "url" => app_url('/user/userProfile.php')
    ],
    [
        "title" => "User Log",
        "keywords" => ["user log", "login history", "sign in log"],
        "url" => app_url('/user/userLog.php')
    ],

    /* ================= TIME & ATTENDANCE ================= */
    [
        "title" => "Attendance Log",
        "keywords" => ["attendance", "time log", "clock"],
        "url" => app_url('/timeAndattendance/time.php')
    ],
    [
        "title" => "Attendance Exceptions",
        "keywords" => ["exception", "anomaly", "attendance anomaly", "missing clock-out", "absent", "late pattern"],
        "url" => app_url('/timeAndattendance/exceptions.php')
    ],
    [
        "title" => "Attendance Corrections",
        "keywords" => ["correction", "missed clock-out", "forgot to clock out", "wrong time", "certificate of attendance"],
        "url" => app_url('/timeAndattendance/corrections.php'),
        "access" => ['any' => [['attendance.correction.request', 'own'], ['attendance.correction.approve', 'own']]]
    ],
    [
        "title" => "Close the Cut-off",
        "keywords" => ["cut-off", "cutoff", "close period", "payroll hand-off", "timesheet checklist"],
        "url" => app_url('/timesheet/cutoff.php'),
        "access" => ['any' => [['timesheet.approve', 'department'], ['payroll.run', 'all']]]
    ],
    [
        "title" => "Publish Roster",
        "keywords" => ["publish", "roster", "schedule draft", "publish schedule"],
        "url" => app_url('/shift/publish.php')
    ],
    [
        "title" => "Leave Calendar",
        "keywords" => ["leave calendar", "who is off", "on leave", "coverage"],
        "url" => app_url('/leave/calendar.php')
    ],
    [
        "title" => "Face Recognition",
        "keywords" => ["face", "camera", "clock in", "clock out", "time clock", "python"],
        "url" => app_url('/timeCheck/clockinPython.php'),
        "access" => ['attendance.view', 'all']
    ],
    [
        "title" => "Allowed Location",
        "keywords" => ["location", "office location"],
        "url" => app_url('/timeCheck/setOfficeLocation.php')
    ],
    [
        "title" => "Manage Allowed Location",
        "keywords" => ["manage location", "allowed location"],
        "url" => app_url('/timesheet/manageAllowedLocation.php')
    ],

    /* ================= SHIFT & SCHEDULE ================= */
    [
        "title" => "Assign Shift",
        "keywords" => ["assign shift", "shift"],
        "url" => app_url('/shift/assignShift.php')
    ],
    [
        "title" => "My Shift",
        "keywords" => ["my shift", "shift"],
        "url" => app_url('/shift/assignShift.php')
    ],
    [
        "title" => "View Shift",
        "keywords" => ["view shift", "shift list"],
        "url" => app_url('/shift/viewShift.php')
    ],
    [
        "title" => "No Shift Employee",
        "keywords" => ["no shift", "unassigned"],
        "url" => app_url('/shift/noShift.php')
    ],
    [
        "title" => "Shift Auto Balance",
        "keywords" => ["auto balance", "shift balance"],
        "url" => app_url('/shift/shiftAutoBalance.php')
    ],
    [
        "title" => "Request Shift",
        "keywords" => ["request shift"],
        "url" => app_url('/shift/reqShift.php')
    ],
    [
        "title" => "Add Shift",
        "keywords" => ["add shift"],
        "url" => app_url('/shift/addShift.php')
    ],
    [
        "title" => "Shift Request Type",
        "keywords" => ["request type"],
        "url" => app_url('/settings/configurableTypes.php?group=shift_request_type')
    ],
    [
        "title" => "Shift Status Type",
        "keywords" => ["status type"],
        "url" => app_url('/shift/statusType.php')
    ],

    /* ================= TIMESHEET ================= */
    [
        "title" => "Timesheet",
        "keywords" => ["timesheet"],
        "url" => app_url('/timesheet/timesheet.php')
    ],
    [
        "title" => "Timesheet Report",
        "keywords" => ["timesheet report"],
        "url" => app_url('/timesheet/timesheetReport.php')
    ],
    [
        "title" => "Timesheet 15 Days",
        "keywords" => ["15 days", "half month"],
        "url" => app_url('/timesheet/timesheet15day.php')
    ],

    /* ================= LEAVE ================= */
    [
        "title" => "Assign Leave",
        "keywords" => ["assign leave"],
        "url" => app_url('/leave/assignLeave.php')
    ],
    [
        "title" => "Request Leave",
        "keywords" => ["request leave"],
        "url" => app_url('/leave/assignLeave.php')
    ],
    [
        "title" => "Leave Balance",
        "keywords" => ["leave balance"],
        "url" => app_url('/leave/leaveBalance.php')
    ],
    [
        "title" => "Employee Leave Balance",
        "keywords" => ["employee leave"],
        "url" => app_url('/leave/employeeLeaveBalance.php')
    ],
    [
        "title" => "Leave Type",
        "keywords" => ["leave type"],
        "url" => app_url('/leave/leaveType.php')
    ],

    /* ================= CLAIMS ================= */
    [
        "title" => "Employee Claims",
        "keywords" => ["claims", "employee claims"],
        "url" => app_url('/claims/viewAssignClaim.php')
    ],
    [
        "title" => "My Claims",
        "keywords" => ["my claims"],
        "url" => app_url('/claims/viewAssignClaim.php')
    ],
    [
        "title" => "Assign Claims",
        "keywords" => ["assign claims"],
        "url" => app_url('/claims/claims.php')
    ],
    [
        "title" => "Submit Claims",
        "keywords" => ["submit claims"],
        "url" => app_url('/claims/claims.php')
    ],
    [
        "title" => "Event Type",
        "keywords" => ["event type"],
        "url" => app_url('/settings/configurableTypes.php?group=claim_event_type')
    ],
    [
        "title" => "Expenses Type",
        "keywords" => ["expenses type"],
        "url" => app_url('/claims/expensesType.php')
    ],
     [
        "title" => " Claims Budget Summary",
        "keywords" => ["expenses type"],
        "url" => app_url('/claims/claimsView.php')
    ],


    /* ================= SETTINGS ================= */
    [
        "title" => "Export Protection (PDF / Excel passwords)",
        "keywords" => ["pdf password", "export password", "excel password", "report password", "export"],
        "url" => app_url('/user/pdfReportPassword.php')
    ],
    [
        "title" => "Session Timeout (auto sign-out)",
        "keywords" => ["session timeout", "idle", "logout timer", "auto logout", "inactivity"],
        "url" => app_url('/settings/sessionTimeout.php'),
        "permission" => "user.manage" // the page itself allows only the Super Admin
    ],
    [
        "title" => "ATIERAbot Review (answers marked Incorrect)",
        "keywords" => ["chatbot review", "atierabot", "incorrect answers", "chatbot feedback", "test cases"],
        "url" => app_url('/settings/chatbotReview.php'),
        "permission" => "chatbot.review"
    ],
    [
        "title" => "Notification Management",
        "keywords" => ["notification"],
        "url" => app_url('/settings/notificationManagement.php')
    ],
    [
        "title" => "System Health",
        "keywords" => ["system health", "monitoring"],
        "url" => app_url('/settings/system_health.php')
    ],
    [
        "title" => "System Status",
        "keywords" => ["system status", "module status", "departments", "setup", "migration", "email delivery"],
        "url" => app_url('/settings/module_name.php')
    ],
    [
        "title" => "Approve a sign-in",
        "keywords" => ["quick sign in", "qr", "scan", "approve", "code"],
        "url" => app_url('/user/quick_signin.php')
    ],
    [
        "title" => "Sign-in & security",
        "keywords" => ["2fa", "two-factor", "authenticator", "passkey", "sessions", "devices", "sign out", "security", "recovery codes"],
        "url" => app_url('/user/security.php')
    ],
];

/* ================= HR1 / HR2 / HR4 MODULES =================
 * These entries use "permission": search.php shows an entry when the signed-in user has that permission.
 * The HR3 entries above have none: search.php applies the page's own rule from app/Support/page_access.php,
 * or "access" (same format) for pages without one. No role names anywhere.
 */
require_once __DIR__ . '/../../app/Support/hr_pages.php';
foreach (hr_module_pages() as [$title, $keywords, $path, $permission]) {
    $SEARCH_PAGES[] = ['title' => $title, 'keywords' => $keywords, 'url' => app_url($path), 'permission' => $permission];
}
