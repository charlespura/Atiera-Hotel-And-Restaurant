<?php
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
        "url" => "/public_html/timesheet/dashboard.php",
        "roles" => ["Admin", "Manager", "Employee"]
    ],

    /* ================= EMPLOYEE ================= */
    [
        "title" => "Employee MasterList",
        "keywords" => ["employee", "employees", "staff", "list"],
        "url" => "/public_html/employee/employee.php",
        "roles" => ["Admin", "Manager"]
    ],
    [
        "title" => "Add Employee",
        "keywords" => ["add employee", "new employee", "create employee"],
        "url" => "/public_html/employee/addemployee.php",
        "roles" => ["Admin", "Manager"]
    ],

    /* ================= USER MANAGEMENT ================= */
    [
        "title" => "User Profile",
        "keywords" => ["user", "profile", "account"],
        "url" => "/public_html/user/userProfile.php",
        "roles" => ["Admin"]
    ],
    [
        "title" => "User Log",
        "keywords" => ["user log", "activity log", "audit"],
        "url" => "/public_html/user/userLog.php",
        "roles" => ["Admin"]
    ],

    /* ================= TIME & ATTENDANCE ================= */
    [
        "title" => "Attendance Log",
        "keywords" => ["attendance", "time log", "clock"],
        "url" => "/public_html/timeAndattendance/time.php",
        "roles" => ["Admin", "Manager", "Employee"]
    ],
    [
        "title" => "Attendance Anomaly",
        "keywords" => ["anomaly", "attendance anomaly"],
        "url" => "/public_html/timeAndattendance/timeAnomaly.php",
        "roles" => ["Admin"]
    ],
    [
        "title" => "Face Recognition",
        "keywords" => ["face", "camera", "clock in"],
        "url" => "/public_html/timeCheck/clockin.php",
        "roles" => ["Admin"]
    ],
    [
        "title" => "Allowed Location",
        "keywords" => ["location", "office location"],
        "url" => "/public_html/timeCheck/setOfficeLocation.php",
        "roles" => ["Admin"]
    ],
    [
        "title" => "Manage Allowed Location",
        "keywords" => ["manage location", "allowed location"],
        // "url" => "/public_html/timeCheck/manageAllowedLocation.php",
        "roles" => ["Admin"]
    ],

    /* ================= SHIFT & SCHEDULE ================= */
    [
        "title" => "Assign Shift",
        "keywords" => ["assign shift", "shift"],
        "url" => "/public_html/shift/assignShift.php",
        "roles" => ["Admin", "Manager"]
    ],
    [
        "title" => "My Shift",
        "keywords" => ["my shift", "shift"],
        "url" => "/public_html/shift/assignShift.php",
        "roles" => ["Employee"]
    ],
    [
        "title" => "View Shift",
        "keywords" => ["view shift", "shift list"],
        "url" => "/public_html/shift/viewShift.php",
        "roles" => ["Admin", "Manager"]
    ],
    [
        "title" => "No Shift Employee",
        "keywords" => ["no shift", "unassigned"],
        "url" => "/public_html/shift/noShift.php",
        "roles" => ["Admin", "Manager"]
    ],
    [
        "title" => "Shift Auto Balance",
        "keywords" => ["auto balance", "shift balance"],
        "url" => "/public_html/shift/shiftAutoBalance.php",
        "roles" => ["Admin", "Manager"]
    ],
    [
        "title" => "Request Shift",
        "keywords" => ["request shift"],
        "url" => "/public_html/shift/reqShift.php",
        "roles" => ["Admin", "Manager", "Employee"]
    ],
    [
        "title" => "Add Shift",
        "keywords" => ["add shift"],
        "url" => "/public_html/shift/addShift.php",
        "roles" => ["Admin", "Manager"]
    ],
    [
        "title" => "Shift Request Type",
        "keywords" => ["request type"],
        "url" => "/public_html/shift/reqType.php",
        "roles" => ["Admin", "Manager"]
    ],
    [
        "title" => "Shift Status Type",
        "keywords" => ["status type"],
        "url" => "/public_html/shift/statusType.php",
        "roles" => ["Admin", "Manager"]
    ],

    /* ================= TIMESHEET ================= */
    [
        "title" => "Timesheet",
        "keywords" => ["timesheet"],
        "url" => "/public_html/timesheet/timesheet.php",
        "roles" => ["Admin", "Manager", "Employee"]
    ],
    [
        "title" => "Timesheet Report",
        "keywords" => ["timesheet report"],
        "url" => "/public_html/timesheet/timesheetReport.php",
        "roles" => ["Admin", "Manager"]
    ],
    [
        "title" => "Timesheet 15 Days",
        "keywords" => ["15 days", "half month"],
        "url" => "/public_html/timesheet/timesheet15day.php",
        "roles" => ["Admin", "Manager"]
    ],

    /* ================= LEAVE ================= */
    [
        "title" => "Assign Leave",
        "keywords" => ["assign leave"],
        "url" => "/public_html/leave/assignLeave.php",
        "roles" => ["Admin", "Manager"]
    ],
    [
        "title" => "Request Leave",
        "keywords" => ["request leave"],
        "url" => "/public_html/leave/assignLeave.php",
          "roles" => ["Admin", "Manager", "Employee"]
    ],
    [
        "title" => "Leave Balance",
        "keywords" => ["leave balance"],
        "url" => "/public_html/leave/leaveBalance.php",
        "roles" => ["Admin", "Manager", "Employee"]
    ],
    [
        "title" => "Employee Leave Balance",
        "keywords" => ["employee leave"],
        "url" => "/public_html/leave/employeeLeaveBalance.php",
        "roles" => ["Admin", "Manager"]
    ],
    [
        "title" => "Leave Type",
        "keywords" => ["leave type"],
        "url" => "/public_html/leave/leaveType.php",
        "roles" => ["Admin", "Manager"]
    ],

    /* ================= CLAIMS ================= */
    [
        "title" => "Employee Claims",
        "keywords" => ["claims", "employee claims"],
        "url" => "/public_html/claims/viewAssignClaim.php",
        "roles" => ["Admin", "Manager"]
    ],
    [
        "title" => "My Claims",
        "keywords" => ["my claims"],
        "url" => "/public_html/claims/viewAssignClaim.php",
          "roles" => ["Admin", "Manager", "Employee"]
    ],
    [
        "title" => "Assign Claims",
        "keywords" => ["assign claims"],
        "url" => "/public_html/claims/claims.php",
        "roles" => ["Admin", "Manager"]
    ],
    [
        "title" => "Submit Claims",
        "keywords" => ["submit claims"],
        "url" => "/public_html/claims/claims.php",
         "roles" => ["Admin", "Manager", "Employee"]
    ],
    [
        "title" => "Event Type",
        "keywords" => ["event type"],
        "url" => "/public_html/claims/eventType.php",
        "roles" => ["Admin", "Manager"]
    ],
    [
        "title" => "Expenses Type",
        "keywords" => ["expenses type"],
        "url" => "/public_html/claims/expensesType.php",
        "roles" => ["Admin", "Manager"]
    ],
     [
        "title" => " Claims Budget Summary",
        "keywords" => ["expenses type"],
        "url" => "/public_html/claims/claimsView.php",
        "roles" => ["Admin"]
    ],


    /* ================= SETTINGS ================= */
    [
        "title" => "PDF Password",
        "keywords" => ["pdf password", "password"],
        "url" => "/public_html/user/pdfReportPassword.php",
        "roles" => ["Admin", "Manager"]
    ],
    [
        "title" => "Notification Management",
        "keywords" => ["notification"],
        "url" => "/public_html/settings/notificationManagement.php",
        "roles" => ["Admin", "Manager"]
    ],
    [
        "title" => "Sync To Cloud",
        "keywords" => ["sync", "cloud"],
        "url" => "/public_html/settings/syncToCloud.php",
        "roles" => ["Admin", "Manager"]
    ],
    [
        "title" => "System Health",
        "keywords" => ["system health", "monitoring"],
        "url" => "/public_html/settings/system_health.php",
        "roles" => ["Admin"]
    ],
    [
        "title" => "Module Status Detected",
        "keywords" => ["module", "status"],
        "url" => "/public_html/settings/module_name.php",
        "roles" => ["Admin"]
    ],
        [
        "title" => " Quick Sign In ",
        "keywords" => ["Quick ", "Approve"],
        "url" => "/public_html/user/quick_signin.php",
           "roles" => ["Admin", "Manager", "Employee"]
    ],
];
