<?php
/**
 * Global Keyboard Shortcuts Index
 * Used by resources/views/partials/keyboard-shortcuts.php
 * Format: Each shortcut includes title, description, keys (with Mac/Windows variants), url, context, and roles
 */

$KEYBOARD_SHORTCUTS = [

    /* ================= GLOBAL SHORTCUTS ================= */
    [
        "category" => "Global",
        "title" => "Show Shortcuts",
        "description" => "Display this keyboard shortcuts help dialog",
        "keys" => [
            "mac" => ["⇧", "?"],
            "windows" => ["Shift", "?"]
        ],
        "url" => "#", // This would trigger the modal, not a page navigation
        "context" => "global",
        "roles" => ["Admin", "Manager", "Employee"]
    ],
    [
        "category" => "Global",
        "title" => "Search",
        "description" => "Focus on global search bar",
        "keys" => [
            "mac" => ["⌘", "K"],
            "windows" => ["Ctrl", "K"]
        ],
        "url" => "javascript:void(0);", // This would focus search, not navigate
        "context" => "global",
        "roles" => ["Admin", "Manager", "Employee"]
    ],
    [
        "category" => "Global",
        "title" => "Go to Dashboard",
        "description" => "Navigate to main dashboard",
        "keys" => [
            "mac" => ["⌘", "D"],
            "windows" => ["Ctrl", "D"]
        ],
        "url" => "/public_html/timesheet/dashboard.php",
        "context" => "global",
        "roles" => ["Admin", "Manager", "Employee"]
    ],
    [
        "category" => "Global",
        "title" => "Notifications",
        "description" => "Open notifications panel",
        "keys" => [
            "mac" => ["⌘", "N"],
            "windows" => ["Ctrl", "N"]
        ],
        "url" => "/public_html/settings/notificationManagement.php",
        "context" => "global",
        "roles" => ["Admin", "Manager", "Employee"]
    ],
    [
        "category" => "Global",
        "title" => "Quick Sign In",
        "description" => "Open quick sign-in modal",
        "keys" => [
            "mac" => ["⌘", "I"],
            "windows" => ["Ctrl", "I"]
        ],
        "url" => "/public_html/user/quick_signin.php",
        "context" => "global",
        "roles" => ["Admin", "Manager", "Employee"]
    ],
    [
        "category" => "Global",
        "title" => "Report a Problem",
        "description" => "Open issue reporting form",
        "keys" => [
            "mac" => ["⌘", "B"],
            "windows" => ["Ctrl", "B"]
        ],
        "url" => "/public_html/support/reportProblem.php",
        "context" => "global",
        "roles" => ["Admin", "Manager", "Employee"]
    ],

    /* ================= NAVIGATION SHORTCUTS ================= */
    [
        "category" => "Navigation",
        "title" => "Next Result",
        "description" => "Move to next search result or list item",
        "keys" => [
            "mac" => ["J"],
            "windows" => ["J"]
        ],
        "url" => "javascript:void(0);", // JavaScript action, not navigation
        "context" => "lists",
        "roles" => ["Admin", "Manager", "Employee"]
    ],
    [
        "category" => "Navigation",
        "title" => "Previous Result",
        "description" => "Move to previous search result or list item",
        "keys" => [
            "mac" => ["K"],
            "windows" => ["K"]
        ],
        "url" => "javascript:void(0);", // JavaScript action, not navigation
        "context" => "lists",
        "roles" => ["Admin", "Manager", "Employee"]
    ],
    [
        "category" => "Navigation",
        "title" => "Go Back",
        "description" => "Return to previous page",
        "keys" => [
            "mac" => ["⌘", "←"],
            "windows" => ["Alt", "←"]
        ],
        "url" => "javascript:history.back()",
        "context" => "global",
        "roles" => ["Admin", "Manager", "Employee"]
    ],
    [
        "category" => "Navigation",
        "title" => "Go Forward",
        "description" => "Go to next page",
        "keys" => [
            "mac" => ["⌘", "→"],
            "windows" => ["Alt", "→"]
        ],
        "url" => "javascript:history.forward()",
        "context" => "global",
        "roles" => ["Admin", "Manager", "Employee"]
    ],
    [
        "category" => "Navigation",
        "title" => "Refresh",
        "description" => "Refresh current page",
        "keys" => [
            "mac" => ["⌘", "R"],
            "windows" => ["Ctrl", "R"]
        ],
        "url" => "javascript:location.reload()",
        "context" => "global",
        "roles" => ["Admin", "Manager", "Employee"]
    ],

    /* ================= EMPLOYEE MANAGEMENT ================= */
    [
        "category" => "Employee Management",
        "title" => "Employee List",
        "description" => "Go to employee masterlist",
        "keys" => [
            "mac" => ["⌘", "E"],
            "windows" => ["Ctrl", "E"]
        ],
        "url" => "/public_html/employee/employee.php",
        "context" => "employee",
        "roles" => ["Admin", "Manager"] // Employees shouldn't see all employees
    ],
    [
        "category" => "Employee Management",
        "title" => "Add Employee",
        "description" => "Create new employee record",
        "keys" => [
            "mac" => ["⌘", "⇧", "E"],
            "windows" => ["Ctrl", "Shift", "E"]
        ],
        "url" => "/public_html/employee/addemployee.php",
        "context" => "employee",
        "roles" => ["Admin", "Manager"] // Only admins/managers can add employees
    ],
    [
        "category" => "Employee Management",
        "title" => "User Profile",
        "description" => "View current user profile",
        "keys" => [
            "mac" => ["⌘", "U"],
            "windows" => ["Ctrl", "U"]
        ],
        "url" => "/public_html/user/userProfile.php",
        "context" => "employee",
        "roles" => ["Admin", "Manager", "Employee"] // All users can view their own profile
    ],

    /* ================= TIME & ATTENDANCE ================= */
    [
        "category" => "Time & Attendance",
        "title" => "Attendance Log",
        "description" => "View attendance records",
        "keys" => [
            "mac" => ["⌘", "Shift", "A"],
            "windows" => ["Ctrl", "Shift", "A"]
        ],
        "url" => "/public_html/timeAndattendance/time.php",
        "context" => "attendance",
        "roles" => ["Admin", "Manager", "Employee"] // Employees can view their own attendance
    ],
    [
        "category" => "Time & Attendance",
        "title" => "Clock In/Out",
        "description" => "Quick clock in/out action",
        "keys" => [
            "mac" => ["⌘", "⌥", "C"],
            "windows" => ["Ctrl", "Alt", "C"]
        ],
        "url" => "/public_html/timeCheck/clockin.php",
        "context" => "attendance",
        "roles" => ["Admin", "Manager", "Employee"] // All employees can clock in/out
    ],
    [
        "category" => "Time & Attendance",
        "title" => "Face Recognition",
        "description" => "Open face recognition camera",
        "keys" => [
            "mac" => ["⌘", "F"],
            "windows" => ["Ctrl", "F"]
        ],
        "url" => "/public_html/timeCheck/clockin.php",
        "context" => "attendance",
        "roles" => ["Admin", "Manager", "Employee"] // All employees can use face recognition
    ],
    [
        "category" => "Time & Attendance",
        "title" => "Attendance Anomaly",
        "description" => "View attendance anomalies",
        "keys" => [
            "mac" => ["⌘", "⇧", "A"],
            "windows" => ["Ctrl", "Shift", "A"]
        ],
        "url" => "/public_html/timeAndattendance/timeAnomaly.php",
        "context" => "attendance",
        "roles" => ["Admin", "Manager"] // Only admins/managers can view anomalies
    ],
    [
        "category" => "Time & Attendance",
        "title" => "Allowed Location",
        "description" => "Manage office locations",
        "keys" => [
            "mac" => ["⌘", "⌥", "L"],
            "windows" => ["Ctrl", "Alt", "L"]
        ],
        "url" => "/public_html/timeCheck/setOfficeLocation.php",
        "context" => "attendance",
        "roles" => ["Admin"] // Only admins can manage locations
    ],

    /* ================= SHIFT MANAGEMENT ================= */
    [
        "category" => "Shift Management",
        "title" => "My Shift",
        "description" => "View my current shift",
        "keys" => [
            "mac" => ["⌘", "S"],
            "windows" => ["Ctrl", "S"]
        ],
        "url" => "/public_html/shift/viewShift.php?my_shift=1",
        "context" => "shift",
        "roles" => ["Admin", "Manager", "Employee"]
    ],
    [
        "category" => "Shift Management",
        "title" => "Assign Shift",
        "description" => "Open shift assignment",
        "keys" => [
            "mac" => ["⌘", "⇧", "S"],
            "windows" => ["Ctrl", "Shift", "S"]
        ],
        "url" => "/public_html/shift/assignShift.php",
        "context" => "shift",
        "roles" => ["Admin", "Manager"] // Only admins/managers can assign shifts
    ],
    [
        "category" => "Shift Management",
        "title" => "Request Shift",
        "description" => "Create shift request",
        "keys" => [
            "mac" => ["⌘", "Shift", "R"],
            "windows" => ["Ctrl", "Shift", "R"]
        ],
        "url" => "/public_html/shift/reqShift.php",
        "context" => "shift",
        "roles" => ["Admin", "Manager", "Employee"] // All employees can request shifts
    ],
    [
        "category" => "Shift Management",
        "title" => "View All Shifts",
        "description" => "Browse all shifts",
        "keys" => [
            "mac" => ["⌘", "⇧", "V"],
            "windows" => ["Ctrl", "Shift", "V"]
        ],
        "url" => "/public_html/shift/viewShift.php",
        "context" => "shift",
        "roles" => ["Admin", "Manager", "Employee"] // Employees can view available shifts
    ],
    [
        "category" => "Shift Management",
        "title" => "Add Shift",
        "description" => "Create new shift type",
        "keys" => [
            "mac" => ["⌘", "⌥", "S"],
            "windows" => ["Ctrl", "Alt", "S"]
        ],
        "url" => "/public_html/shift/addShift.php",
        "context" => "shift",
        "roles" => ["Admin", "Manager"] // Only admins/managers can add shifts
    ],
    [
        "category" => "Shift Management",
        "title" => "No Shift Employees",
        "description" => "View employees without shifts",
        "keys" => [
            "mac" => ["⌘", "⌥", "N"],
            "windows" => ["Ctrl", "Alt", "N"]
        ],
        "url" => "/public_html/shift/noShift.php",
        "context" => "shift",
        "roles" => ["Admin", "Manager"] // Only admins/managers can view this
    ],
    [
        "category" => "Shift Management",
        "title" => "Shift Auto Balance",
        "description" => "Auto-balance shifts",
        "keys" => [
            "mac" => ["⌘", "⌥", "B"],
            "windows" => ["Ctrl", "Alt", "B"]
        ],
        "url" => "/public_html/shift/shiftAutoBalance.php",
        "context" => "shift",
        "roles" => ["Admin", "Manager"] // Only admins/managers can balance shifts
    ],

    /* ================= TIMESHEET ================= */
    [
        "category" => "Timesheet",
        "title" => "Timesheet",
        "description" => "Open timesheet",
        "keys" => [
            "mac" => ["⌘", "T"],
            "windows" => ["Ctrl", "T"]
        ],
        "url" => "/public_html/timesheet/timesheet.php",
        "context" => "timesheet",
        "roles" => ["Admin", "Manager", "Employee"] // All users can view timesheet
    ],
    [
        "category" => "Timesheet",
        "title" => "Timesheet Report",
        "description" => "Generate timesheet report",
        "keys" => [
            "mac" => ["⌘", "⇧", "T"],
            "windows" => ["Ctrl", "Shift", "T"]
        ],
        "url" => "/public_html/timesheet/timesheetReport.php",
        "context" => "timesheet",
        "roles" => ["Admin", "Manager", "Employee"] // All users can generate their own reports
    ],
    [
        "category" => "Timesheet",
        "title" => "Timesheet 15 Days",
        "description" => "View 15-day timesheet",
        "keys" => [
            "mac" => ["⌘", "1", "5"],
            "windows" => ["Ctrl", "1", "5"]
        ],
        "url" => "/public_html/timesheet/timesheet15day.php",
        "context" => "timesheet",
        "roles" => ["Admin", "Manager", "Employee"] // All users can view 15-day view
    ],

    /* ================= LEAVE MANAGEMENT ================= */
    [
        "category" => "Leave Management",
        "title" => "Leave Balance",
        "description" => "Check leave balance",
        "keys" => [
            "mac" => ["⌘", "L"],
            "windows" => ["Ctrl", "L"]
        ],
        "url" => "/public_html/leave/leaveBalance.php",
        "context" => "leave",
        "roles" => ["Admin", "Manager", "Employee"] // All users can check their balance
    ],
    [
        "category" => "Leave Management",
        "title" => "Request Leave",
        "description" => "Create leave request",
        "keys" => [
            "mac" => ["⌘", "⇧", "L"],
            "windows" => ["Ctrl", "Shift", "L"]
        ],
        "url" => "/public_html/leave/requestLeave.php",
        "context" => "leave",
        "roles" => ["Admin", "Manager", "Employee"] // All users can request leave
    ],
    [
        "category" => "Leave Management",
        "title" => "Assign Leave",
        "description" => "Assign leave to employee",
        "keys" => [
            "mac" => ["⌘", "⌥", "L"],
            "windows" => ["Ctrl", "Alt", "L"]
        ],
        "url" => "/public_html/leave/assignLeave.php",
        "context" => "leave",
        "roles" => ["Admin", "Manager"] // Only admins/managers can assign leave
    ],
    [
        "category" => "Leave Management",
        "title" => "Employee Leave Balance",
        "description" => "View all employees leave balance",
        "keys" => [
            "mac" => ["⌘", "⌥", "E", "L"],
            "windows" => ["Ctrl", "Alt", "E", "L"]
        ],
        "url" => "/public_html/leave/employeeLeaveBalance.php",
        "context" => "leave",
        "roles" => ["Admin", "Manager"] // Only admins/managers can view all balances
    ],
    [
        "category" => "Leave Management",
        "title" => "Leave Types",
        "description" => "Manage leave types",
        "keys" => [
            "mac" => ["⌘", "⌥", "T"],
            "windows" => ["Ctrl", "Alt", "T"]
        ],
        "url" => "/public_html/leave/leaveType.php",
        "context" => "leave",
        "roles" => ["Admin", "Manager"] // Only admins/managers can manage leave types
    ],

    /* ================= CLAIMS MANAGEMENT ================= */
    [
        "category" => "Claims Management",
        "title" => "My Claims",
        "description" => "View my claims",
        "keys" => [
            "mac" => ["⌘", "Shift", "C"],
            "windows" => ["Ctrl", "Shift", "C"]
        ],
        "url" => "/public_html/claims/myClaims.php",
        "context" => "claims",
        "roles" => ["Admin", "Manager", "Employee"]
    ],
    [
        "category" => "Claims Management",
        "title" => "Employee Claims",
        "description" => "View all employee claims",
        "keys" => [
            "mac" => ["⌘", "⇧", "C"],
            "windows" => ["Ctrl", "Shift", "C"]
        ],
        "url" => "/public_html/claims/viewAssignClaim.php",
        "context" => "claims",
        "roles" => ["Admin", "Manager"] // Only admins/managers can view all claims
    ],
    [
        "category" => "Claims Management",
        "title" => "Submit Claim",
        "description" => "Submit new claim",
        "keys" => [
            "mac" => ["⌘", "⌥", "C"],
            "windows" => ["Ctrl", "Alt", "C"]
        ],
        "url" => "/public_html/claims/claims.php",
        "context" => "claims",
        "roles" => ["Admin", "Manager", "Employee"] // All users can submit claims
    ],
    [
        "category" => "Claims Management",
        "title" => "Assign Claims",
        "description" => "Assign claims to employees",
        "keys" => [
            "mac" => ["⌘", "⌥", "A"],
            "windows" => ["Ctrl", "Alt", "A"]
        ],
        "url" => "/public_html/claims/claims.php",
        "context" => "claims",
        "roles" => ["Admin", "Manager"] // Only admins/managers can assign claims
    ],
    [
        "category" => "Claims Management",
        "title" => "Claims Budget",
        "description" => "View claims budget summary",
        "keys" => [
            "mac" => ["⌘", "⌥", "B"],
            "windows" => ["Ctrl", "Alt", "B"]
        ],
        "url" => "/public_html/claims/claimsView.php",
        "context" => "claims",
        "roles" => ["Admin", "Manager"]
    ],
    [
        "category" => "Claims Management",
        "title" => "Event Types",
        "description" => "Manage event types",
        "keys" => [
            "mac" => ["⌘", "⌥", "E"],
            "windows" => ["Ctrl", "Alt", "E"]
        ],
        "url" => "/public_html/claims/eventType.php",
        "context" => "claims",
        "roles" => ["Admin", "Manager"]
    ],
    [
        "category" => "Claims Management",
        "title" => "Expenses Types",
        "description" => "Manage expenses types",
        "keys" => [
            "mac" => ["⌘", "⌥", "X"],
            "windows" => ["Ctrl", "Alt", "X"]
        ],
        "url" => "/public_html/claims/expensesType.php",
        "context" => "claims",
        "roles" => ["Admin", "Manager"]
    ],

    /* ================= ACTIONS ================= */
    [
        "category" => "Actions",
        "title" => "Save",
        "description" => "Save current form",
        "keys" => [
            "mac" => ["⌘", "S"],
            "windows" => ["Ctrl", "S"]
        ],
        "url" => "javascript:void(0);", // JavaScript action
        "context" => "forms",
        "roles" => ["Admin", "Manager", "Employee"]
    ],
    [
        "category" => "Actions",
        "title" => "Print",
        "description" => "Print current view",
        "keys" => [
            "mac" => ["⌘", "P"],
            "windows" => ["Ctrl", "P"]
        ],
        "url" => "javascript:window.print()",
        "context" => "global",
        "roles" => ["Admin", "Manager", "Employee"]
    ],
    [
        "category" => "Actions",
        "title" => "Delete",
        "description" => "Delete selected item",
        "keys" => [
            "mac" => ["⌘", "⌫"],
            "windows" => ["Del"]
        ],
        "url" => "javascript:void(0);", // JavaScript action
        "context" => "lists",
        "roles" => ["Admin", "Manager"] // Only admins/managers can delete items
    ],
    [
        "category" => "Actions",
        "title" => "Approve",
        "description" => "Approve pending request",
        "keys" => [
            "mac" => ["⌘", "⌥", "A"],
            "windows" => ["Ctrl", "Alt", "A"]
        ],
        "url" => "javascript:void(0);", // JavaScript action
        "context" => "approvals",
        "roles" => ["Admin", "Manager"] // Only admins/managers can approve
    ],
    [
        "category" => "Actions",
        "title" => "Reject",
        "description" => "Reject pending request",
        "keys" => [
            "mac" => ["⌘", "⌥", "R"],
            "windows" => ["Ctrl", "Alt", "R"]
        ],
        "url" => "javascript:void(0);", // JavaScript action
        "context" => "approvals",
        "roles" => ["Admin", "Manager"] // Only admins/managers can reject
    ],

    /* ================= SETTINGS ================= */
    [
        "category" => "Settings",
        "title" => "PDF Password",
        "description" => "Configure PDF password settings",
        "keys" => [
            "mac" => ["⌘", "P", "D"],
            "windows" => ["Ctrl", "P", "D"]
        ],
        "url" => "/public_html/user/pdfReportPassword.php",
        "context" => "settings",
        "roles" => ["Admin", "Manager", "Employee"]
    ],
    [
        "category" => "Settings",
        "title" => "Notification Management",
        "description" => "Configure notification settings",
        "keys" => [
            "mac" => ["⌘", "N", "S"],
            "windows" => ["Ctrl", "N", "S"]
        ],
        "url" => "/public_html/settings/notificationManagement.php",
        "context" => "settings",
        "roles" => ["Admin", "Manager", "Employee"]
    ],
    [
        "category" => "Settings",
        "title" => "Sync To Cloud",
        "description" => "Sync data to cloud",
        "keys" => [
            "mac" => ["⌘", "⌥", "S"],
            "windows" => ["Ctrl", "Alt", "S"]
        ],
        "url" => "/public_html/settings/syncToCloud.php",
        "context" => "settings",
        "roles" => ["Admin", "Manager", "Employee"]
    ],
    [
        "category" => "Settings",
        "title" => "System Health",
        "description" => "View system health status",
        "keys" => [
            "mac" => ["⌘", "H"],
            "windows" => ["Ctrl", "H"]
        ],
        "url" => "/public_html/settings/system_health.php",
        "context" => "settings",
        "roles" => ["Admin"]
    ],
    [
        "category" => "Settings",
        "title" => "Module Status",
        "description" => "View module status",
        "keys" => [
            "mac" => ["⌘", "M"],
            "windows" => ["Ctrl", "M"]
        ],
        "url" => "/public_html/settings/module_name.php",
        "context" => "settings",
        "roles" => ["Admin"]
    ],

    /* ================= USER MANAGEMENT ================= */
    [
        "category" => "User Management",
        "title" => "User Log",
        "description" => "View user activity log",
        "keys" => [
            "mac" => ["⌘", "U", "L"],
            "windows" => ["Ctrl", "U", "L"]
        ],
        "url" => "/public_html/user/userLog.php",
        "context" => "users",
        "roles" => ["Admin", "Manager"]
    ],

    /* ================= HELP & SUPPORT ================= */
    [
        "category" => "Help & Support",
        "title" => "Help",
        "description" => "Open help documentation",
        "keys" => [
            "mac" => ["F1"],
            "windows" => ["F1"]
        ],
        "url" => "/public_html/help/index.php",
        "context" => "global",
        "roles" => ["Admin", "Manager", "Employee"]
    ],

    /* ================= DISABLED SHORTCUTS (For reference) ================= */
    [
        "category" => "Disabled",
        "title" => "Quick Edit",
        "description" => "Quick edit mode (currently disabled)",
        "keys" => [
            "mac" => ["⌘", "E"],
            "windows" => ["Ctrl", "E"]
        ],
        "url" => "#",
        "context" => "disabled",
        "roles" => [],
        "disabled" => true
    ],
    [
        "category" => "Disabled",
        "title" => "Bulk Actions",
        "description" => "Bulk operations (currently disabled)",
        "keys" => [
            "mac" => ["⌘", "B"],
            "windows" => ["Ctrl", "B"]
        ],
        "url" => "#",
        "context" => "disabled",
        "roles" => [],
        "disabled" => true
    ]
];

/**
 * Helper function to get shortcuts by category
 */
function getShortcutsByCategory($category = null) {
    global $KEYBOARD_SHORTCUTS;
    
    if ($category) {
        return array_filter($KEYBOARD_SHORTCUTS, function($shortcut) use ($category) {
            return $shortcut['category'] === $category;
        });
    }
    
    // Group by category
    $grouped = [];
    foreach ($KEYBOARD_SHORTCUTS as $shortcut) {
        $grouped[$shortcut['category']][] = $shortcut;
    }
    return $grouped;
}

/**
 * Helper function to get shortcuts by user role
 */
function getShortcutsByRole($userRole) {
    global $KEYBOARD_SHORTCUTS;
    
    return array_filter($KEYBOARD_SHORTCUTS, function($shortcut) use ($userRole) {
        return in_array($userRole, $shortcut['roles']);
    });
}

/**
 * Helper function to get shortcuts by context
 */
function getShortcutsByContext($context) {
    global $KEYBOARD_SHORTCUTS;
    
    return array_filter($KEYBOARD_SHORTCUTS, function($shortcut) use ($context) {
        return $shortcut['context'] === $context;
    });
}

/**
 * Helper function to get actionable shortcuts (with valid URLs)
 */
function getActionableShortcuts() {
    global $KEYBOARD_SHORTCUTS;
    
    return array_filter($KEYBOARD_SHORTCUTS, function($shortcut) {
        return isset($shortcut['url']) && 
               $shortcut['url'] !== '#' && 
               $shortcut['url'] !== 'javascript:void(0);' &&
               !isset($shortcut['disabled']);
    });
}

/**
 * Format shortcut keys for display
 */
function formatShortcutKeys($keys, $platform = 'windows') {
    if ($platform === 'mac') {
        return implode(' ', $keys);
    } else {
        return implode(' + ', $keys);
    }
}

/**
 * Check if shortcut has a navigational URL
 */
function hasNavigationUrl($shortcut) {
    return isset($shortcut['url']) && 
           $shortcut['url'] !== '#' && 
           $shortcut['url'] !== 'javascript:void(0);' &&
           strpos($shortcut['url'], 'javascript:') !== 0;
}
?>