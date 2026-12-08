<?php
require_once __DIR__ . '/../../../app/Support/system/navigation.php';

require_once dirname(__DIR__, 3) . '/bootstrap/paths.php';
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once APP_ROOT . '/app/Support/system/db.php';
$conn = $empConn = $mainConn = hr_db(); // the one shared connection; $conn for pages that still use it

$fullName = "Guest";
$roleName = "";
$departmentName = "N/A";
$profileImage = "picture/placeholder.jpg"; // Existing local fallback asset
$prefersFullscreenFromDb = false;

if (!empty($_SESSION['user_id'])) {
    $userId = $_SESSION['user_id'];
    $employeeId = $_SESSION['employee_id'] ?? null;

    // --- Get user name and role from MAIN DB ---
    $stmt = $mainConn->prepare("
        SELECT u.username, u.reference_image, u.fullscreen_mode, r.name AS role_name, p.first_name, p.last_name
        FROM users u
        LEFT JOIN user_roles ur ON u.user_id = ur.user_id
        LEFT JOIN roles r ON ur.role_id = r.role_id
        LEFT JOIN user_profiles p ON u.user_id = p.user_id
        WHERE u.user_id = ?
        LIMIT 1
    ");
    if ($stmt) {
        $stmt->bind_param("s", $userId);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($result && $result->num_rows > 0) {
            $userRow = $result->fetch_assoc();
            $fullName = trim(($userRow['first_name'] ?? '') . ' ' . ($userRow['last_name'] ?? ''));
            if ($fullName === "") {
                $fullName = $userRow['username'];
            }
            $roleName = $userRow['role_name'] ?? 'Employee';
            // Users can hold several roles; the query above returns an arbitrary one.
            if (!empty($_SESSION['role_list']) && function_exists('hr_display_role')) {
                $roleName = hr_display_role();
            }
            if (!empty($userRow['reference_image'])) {
                $profileImage = ltrim($userRow['reference_image'], '/');
                // Private face photos are served only through the permission-checked file endpoint.
                if (strncmp($profileImage, 'private:', 8) === 0) {
                    $profileImage = 'include/hr3-file.php?kind=face&id=' . rawurlencode((string) $_SESSION['user_id']);
                }
                foreach (['AtieraHotelAndRestaurant/', 'AtieraHr3/'] as $legacyPrefix) {
                    if (strpos($profileImage, $legacyPrefix) === 0) {
                        $profileImage = substr($profileImage, strlen($legacyPrefix));
                        break;
                    }
                }
            }
            $prefersFullscreenFromDb = ($userRow['fullscreen_mode'] ?? 0) == 1;
        }
        $stmt->close();
    } else {
        error_log("header.php: Failed to prepare main user query: " . $mainConn->error);
    }

    // --- Get department from EMPLOYEE DB ---
    if (!empty($employeeId)) {
        $deptStmt = $empConn->prepare("
            SELECT d.name AS department_name
            FROM employees e
            LEFT JOIN departments d ON e.department_id = d.department_id
            WHERE e.employee_id = ?
            LIMIT 1
        ");
        if ($deptStmt) {
            $deptStmt->bind_param("s", $employeeId);
            $deptStmt->execute();
            $deptResult = $deptStmt->get_result();
            if ($deptRow = $deptResult->fetch_assoc()) {
                $departmentName = $deptRow['department_name'] ?? "N/A";
            }
            $deptStmt->close();
        } else {
            error_log("header.php: Failed to prepare department query: " . $empConn->error);
        }
    }
}
?>
<?php include APP_ROOT . '/resources/views/partials/assets.php'; ?>

<?php include APP_ROOT . '/resources/views/components/connection-status.php'; ?>

<?php
// Include keyboard shortcuts helper
require_once APP_ROOT . '/resources/views/partials/keyboard-shortcuts.php';

// PDF / Excel buttons above this page's tables (app/Support/system/export.php, assets/js/table-export.js).
$hrExportReport = null;
if (!empty($_SESSION['user_id']) && is_file(APP_ROOT . '/app/Support/system/export.php')) {
    require_once APP_ROOT . '/app/Support/system/export.php';
    $hrExportReport = hr_export_report_for_page(app_audit_page());
}
if ($hrExportReport): ?>
<div hidden id="hr-export-config" data-endpoint="<?= htmlspecialchars(app_url('/include/export-table.php'), ENT_QUOTES) ?>"
     data-token="<?= htmlspecialchars(hr_export_token(), ENT_QUOTES) ?>" data-level="<?= htmlspecialchars(hr_export_level($hrExportReport[0]), ENT_QUOTES) ?>"></div>
<?php endif;
unset($hrExportReport); ?>

<!-- Header Container -->
<div class="account-toolbar relative flex items-center gap-2 sm:gap-4" id="headerContainer">
  
  <!-- Left: Fullscreen + Shortcuts -->
  <div class="flex items-center gap-2 sm:gap-3">
    <!-- Fullscreen Button -->
    <div class="relative group hidden sm:block">
      <button type="button" id="fullscreenBtn" aria-label="Enter fullscreen" aria-pressed="false" class="header-icon-button ui-icon-button">
        <svg id="clockIcon" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" 
             class="w-4 h-4 sm:w-5 sm:h-5">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" 
                d="M4 8V4m0 0h4M4 4l5 5m11-1V4m0 0h-4m4 0l-5 5M4 16v4m0 0h4m-4 0l5-5m11 5l-5-5m5 5v-4m0 4h-4"></path>
        </svg>
      </button>
      <span class="absolute bottom-full left-1/2 transform -translate-x-1/2 mb-2 bg-gray-900 text-white text-xs px-2 py-1 rounded-md opacity-0 group-hover:opacity-100 transition-opacity duration-200 whitespace-nowrap z-50 shadow-lg">
        Toggle Fullscreen
      </span>
      <span id="fullscreenStatus" class="sr-only" role="status" aria-live="polite"></span>
    </div>
    
    <!-- Keyboard Shortcuts Button (Desktop) -->
    <div class="relative group hidden sm:block">
      <button type="button" aria-label="Keyboard shortcuts" onclick="openShortcutsModal()" class="header-icon-button ui-icon-button" title="Keyboard shortcuts (?)">
        <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 sm:w-5 sm:h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
          <rect x="3" y="5" width="18" height="14" rx="2" stroke-width="1.7" />
          <path stroke-linecap="round" stroke-width="1.7" d="M7 9h.01M11 9h.01M15 9h2M7 12h.01M11 12h.01M15 12h2M7 15h10" />
        </svg>
      </button>
      <span class="absolute bottom-full left-1/2 transform -translate-x-1/2 mb-2 bg-gray-900 text-white text-xs px-2 py-1 rounded-md opacity-0 group-hover:opacity-100 transition-opacity duration-200 whitespace-nowrap z-50 shadow-lg">
        Keyboard Shortcuts
      </span>
    </div>
  </div>
  
  <!-- Spacer -->
  <div class="flex-1"></div>
  
  <!-- Mobile Shortcut Button (visible on mobile only) -->
  <div class="relative group sm:hidden">
    <button type="button" aria-label="Keyboard shortcuts" onclick="openShortcutsModal()" class="header-icon-button ui-icon-button" title="Keyboard shortcuts (?)">
      <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
        <rect x="3" y="5" width="18" height="14" rx="2" stroke-width="1.7" />
        <path stroke-linecap="round" stroke-width="1.7" d="M7 9h.01M11 9h.01M15 9h2M7 12h.01M11 12h.01M15 12h2M7 15h10" />
      </svg>
    </button>
  </div>
  
  <!-- Right: Notifications + Profile -->
  <div class="flex items-center gap-1 sm:gap-2">

    <!-- Clock: Philippine time from the server, so it matches clock-ins and the audit trail on any device.
         Opens today's details (public/include/clock-info.php). -->
    <div class="relative" id="clockContainer">
      <button type="button" id="clockButton" class="account-clock" aria-controls="clockPanel" aria-expanded="false"
              data-server-ms="<?= (int) round(microtime(true) * 1000) ?>" data-info-url="<?= htmlspecialchars(app_url('/include/clock-info.php'), ENT_QUOTES) ?>"
              aria-label="Philippine time. Show today's shift and payroll dates">
        <time id="clock" class="account-clock-time"></time>
        <span id="clockDate" class="account-clock-date" aria-hidden="true"></span>
        <span id="clockDrift" class="account-clock-drift" hidden aria-hidden="true"></span>
      </button>
      <div id="clockPanel" class="account-menu clock-panel absolute right-0 top-full mt-2 hidden" hidden>
        <div class="clock-panel-head">
          <p id="clockPanelTime" class="clock-panel-time"></p>
          <p id="clockPanelDate" class="clock-panel-date"></p>
          <p class="clock-panel-zone">Philippine time (UTC+8) · server clock</p>
        </div>
        <p id="clockPanelDrift" class="clock-panel-drift" hidden></p>
        <dl id="clockPanelRows" class="clock-panel-rows" aria-live="polite">
          <div class="clock-panel-row"><dt>Today</dt><dd>Loading…</dd></div>
        </dl>
      </div>
    </div>

    <!-- Enhanced Notification Bell -->
    <div class="relative" id="notificationContainer">
      <button id="notifBell" type="button" aria-label="Notifications" aria-controls="notifDropdown" aria-expanded="false" class="header-icon-button ui-icon-button relative group">
        <span class="notification-bell-glyph" aria-hidden="true">
          <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 sm:w-5 sm:h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6 6 0 10-12 0v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/>
          </svg>
        </span>
        <!-- Badge sits on the button corner so a large count never covers the bell. -->
        <span id="notifPing" class="notification-bell-ping opacity-0" aria-hidden="true"><span class="absolute inset-0 rounded-full bg-red-400 animate-ping opacity-75"></span></span>
        <span id="notifCount" class="notification-bell-count absolute bg-gradient-to-r from-red-500 to-red-600 text-white text-xs rounded-full min-w-[18px] sm:min-w-[20px] h-4 sm:h-5 px-1 flex items-center justify-center font-bold shadow-lg transform transition-all duration-300 scale-0 opacity-0 z-10 ring-1 sm:ring-2 ring-white text-[10px] sm:text-xs">0</span>
        
        <!-- Tooltip - hidden on mobile -->
        <span class="hidden sm:block absolute bottom-full left-1/2 transform -translate-x-1/2 mb-2 bg-gray-900 text-white text-xs px-2 py-1 rounded-md opacity-0 group-hover:opacity-100 transition-opacity duration-200 whitespace-nowrap z-50 shadow-lg">
          Notifications
        </span>
      </button>

      <!-- Notification Dropdown - Mobile Responsive -->
      <div id="notifDropdown" class="account-menu absolute right-0 mt-2 border hidden z-50 transform origin-top-right transition-all duration-200 scale-95 opacity-0">
        
        <!-- Header with matching navbar style -->
        <div class="notification-header">
          <div>
            <h3 class="notification-heading">Notifications</h3>
            <p class="notification-subtitle">Updates across your workspace</p>
          </div>
          <div class="notification-count">
            <span id="notifDropdownCount" class="notification-count-number">0</span>
            <span class="notification-count-label">new</span>
          </div>
        </div>

        <!-- Notification List with matching navbar style -->
        <div class="custom-scrollbar" id="notifListContainer">
          <div id="notifList">
            <!-- Empty State -->
            <div class="px-3 sm:px-4 py-4 sm:py-8 text-center" id="emptyState">
              <div class="mx-auto w-12 h-12 sm:w-16 sm:h-16 bg-gray-700 rounded-full flex items-center justify-center mb-2 sm:mb-4">
                <svg xmlns="http://www.w3.org/2000/svg" class="w-6 h-6 sm:w-8 sm:h-8 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6 6 0 10-12 0v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/>
                </svg>
              </div>
              <p class="text-gray-300 text-xs sm:text-sm font-medium mb-0.5 sm:mb-1">No notifications yet</p>
              <p class="text-gray-400 text-[10px] sm:text-xs">We'll notify you when something arrives</p>
            </div>
          </div>
        </div>

        <!-- Footer with actions - matching navbar style -->
        <div class="notification-footer">
          <div class="flex items-center justify-between">
            <button id="markAllReadBtn" onclick="markAllAsRead()" class="notification-footer-action">
              <svg xmlns="http://www.w3.org/2000/svg" class="w-3 h-3 sm:w-4 sm:h-4 notification-action-icon" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
              </svg>
              <span class="hidden sm:inline">Mark all read</span>
              <span class="sm:hidden">Mark read</span>
            </button>
            <button id="notifAlertsBtn" type="button" class="notification-footer-action" aria-pressed="false" hidden
                    title="Show a pop-up on this device when a new notification arrives while ATIERA is open">
              <i data-lucide="bell-ring" class="w-3 h-3 sm:w-4 sm:h-4 notification-action-icon"></i>
              <span id="notifAlertsLabel" class="hidden sm:inline">Turn on pop-up alerts</span>
            </button>
            <a href="<?= app_url() ?>/shared/settings/view-notification.php" class="notification-footer-action">
              <span class="hidden sm:inline">View all</span>
              <span class="sm:hidden">All</span>
              <svg xmlns="http://www.w3.org/2000/svg" class="w-3 h-3 sm:w-4 sm:h-4 notification-action-icon" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/>
              </svg>
            </a>
          </div>
        </div>
      </div>
    </div>
    
    <!-- User Profile Dropdown - Enhanced Mobile Responsive -->
    <div class="relative" id="profileContainer">
      <button id="userDropdownToggle" type="button" aria-label="Account menu" aria-controls="userDropdown" aria-expanded="false" class="account-profile-button flex items-center gap-1 sm:gap-3 focus:outline-none group">
        <!-- Profile Image with status indicator -->
        <div class="relative">
          <img src="<?= app_url() ?>/<?php echo htmlspecialchars($profileImage); ?>"
               alt="profile picture" 
               class="w-8 h-8 sm:w-10 sm:h-10 rounded-lg sm:rounded-xl border-2 border-gray-200 object-cover group-hover:border-indigo-300 transition-all duration-200 shadow-sm" />
          <span class="absolute bottom-0 right-0 w-2 h-2 sm:w-3 sm:h-3 bg-green-500 border-2 border-white rounded-full"></span>
        </div>

        <!-- User Info - Hidden on mobile, shown on tablet/desktop -->
        <div class="hidden md:flex flex-col items-start">
          <span class="text-sm font-semibold text-gray-800 group-hover:text-indigo-600 transition-colors"><?php echo htmlspecialchars($fullName); ?></span>
          <div class="flex items-center gap-2 text-xs">
            <span class="bg-indigo-100 text-indigo-700 px-2 py-0.5 rounded-full font-medium whitespace-nowrap"><?php echo htmlspecialchars($roleName); ?></span>
            <span class="text-gray-500">•</span>
            <span class="text-gray-500"><?php echo htmlspecialchars($departmentName); ?></span>
          </div>
        </div>

        <!-- Chevron - Hidden on mobile -->
        <i data-lucide="chevron-down" class="hidden md:block w-4 h-4 text-gray-500 group-hover:text-indigo-600 transition-colors"></i>
      </button>

      <!-- Dropdown Menu - Mobile Optimized -->
      <div id="userDropdown" class="account-menu absolute right-0 top-full mt-2 w-56 sm:w-64 z-50 hidden">
        <div class="bg-white rounded-lg sm:rounded-xl shadow-2xl border border-gray-200 py-1 sm:py-2 transform transition-all duration-200">
          
          <!-- Keep the identity header on mobile, where the trigger hides the user details. -->
          <div class="px-3 sm:px-4 py-2 sm:py-3 border-b border-gray-100 md:hidden">
            <div class="flex items-center gap-2 sm:gap-3">
              <img src="<?= app_url() ?>/<?php echo htmlspecialchars($profileImage); ?>"
                   alt="profile" 
                   class="w-8 h-8 sm:w-10 sm:h-10 rounded-lg border-2 border-gray-200 object-cover" />
              <div class="min-w-0">
                <div class="font-medium text-gray-800 text-sm sm:text-base truncate"><?php echo htmlspecialchars($fullName); ?></div>
                <div class="text-[10px] sm:text-xs text-gray-500 truncate"><?php echo htmlspecialchars($roleName); ?> • <?php echo htmlspecialchars($departmentName); ?></div>
              </div>
            </div>
          </div>
          
          <!-- Menu Items -->
          <div class="py-1">
            <a href="<?= app_url() ?>/shared/user/profile.php"
               class="flex items-center gap-2 sm:gap-3 px-3 sm:px-4 py-2 sm:py-2.5 text-xs sm:text-sm text-gray-700 hover:bg-indigo-50 hover:text-indigo-600 transition-colors group">
              <div class="w-6 h-6 sm:w-8 sm:h-8 bg-gray-100 rounded-lg flex items-center justify-center group-hover:bg-indigo-100 flex-shrink-0">
                <i data-lucide="user" class="w-3 h-3 sm:w-4 sm:h-4 text-gray-600 group-hover:text-indigo-600"></i>
              </div>
              <div class="min-w-0">
                <span class="font-medium">My Profile</span>
                <p class="text-[10px] sm:text-xs text-gray-400 truncate hidden sm:block">View and edit profile</p>
              </div>
            </a>

            <a href="<?= app_url() ?>/include/system-help.php#guides"
               class="flex items-center gap-2 sm:gap-3 px-3 sm:px-4 py-2 sm:py-2.5 text-xs sm:text-sm text-gray-700 hover:bg-indigo-50 hover:text-indigo-600 transition-colors group">
              <div class="w-6 h-6 sm:w-8 sm:h-8 bg-gray-100 rounded-lg flex items-center justify-center group-hover:bg-indigo-100 flex-shrink-0">
                <i data-lucide="circle-help" class="w-3 h-3 sm:w-4 sm:h-4 text-gray-600 group-hover:text-indigo-600"></i>
              </div>
              <div class="min-w-0">
                <span class="font-medium">Help</span>
                <p class="text-[10px] sm:text-xs text-gray-400 truncate hidden sm:block">Step-by-step guides</p>
              </div>
            </a>
            
            <a href="<?= app_url() ?>/shared/user/change-password.php"
               class="flex items-center gap-2 sm:gap-3 px-3 sm:px-4 py-2 sm:py-2.5 text-xs sm:text-sm text-gray-700 hover:bg-indigo-50 hover:text-indigo-600 transition-colors group">
              <div class="w-6 h-6 sm:w-8 sm:h-8 bg-gray-100 rounded-lg flex items-center justify-center group-hover:bg-indigo-100 flex-shrink-0">
                <i data-lucide="lock" class="w-3 h-3 sm:w-4 sm:h-4 text-gray-600 group-hover:text-indigo-600"></i>
              </div>
              <div class="min-w-0">
                <span class="font-medium">Change Password</span>
                <p class="text-[10px] sm:text-xs text-gray-400 truncate hidden sm:block">Update your password</p>
              </div>
            </a>
            
            <a href="<?= app_url() ?>/shared/user/security.php"
               class="flex items-center gap-2 sm:gap-3 px-3 sm:px-4 py-2 sm:py-2.5 text-xs sm:text-sm text-gray-700 hover:bg-indigo-50 hover:text-indigo-600 transition-colors group">
              <div class="w-6 h-6 sm:w-8 sm:h-8 bg-gray-100 rounded-lg flex items-center justify-center group-hover:bg-indigo-100 flex-shrink-0">
                <i data-lucide="shield-check" class="w-3 h-3 sm:w-4 sm:h-4 text-gray-600 group-hover:text-indigo-600"></i>
              </div>
              <div class="min-w-0">
                <span class="font-medium">Sign-in &amp; security</span>
                <p class="text-[10px] sm:text-xs text-gray-400 truncate hidden sm:block">2FA, passkeys, devices</p>
              </div>
            </a>

            <a href="<?= app_url() ?>/shared/user/quick-signin.php"
               class="flex items-center gap-2 sm:gap-3 px-3 sm:px-4 py-2 sm:py-2.5 text-xs sm:text-sm text-gray-700 hover:bg-indigo-50 hover:text-indigo-600 transition-colors group">
              <div class="w-6 h-6 sm:w-8 sm:h-8 bg-gray-100 rounded-lg flex items-center justify-center group-hover:bg-indigo-100 flex-shrink-0">
                <i data-lucide="log-in" class="w-3 h-3 sm:w-4 sm:h-4 text-gray-600 group-hover:text-indigo-600"></i>
              </div>
              <div class="min-w-0">
                <span class="font-medium">Approve a sign-in</span>
                <p class="text-[10px] sm:text-xs text-gray-400 truncate hidden sm:block">Code or QR from another screen</p>
              </div>
            </a>
            
            <a href="<?= app_url() ?>/shared/settings/notification-preferences.php"
               class="flex items-center gap-2 sm:gap-3 px-3 sm:px-4 py-2 sm:py-2.5 text-xs sm:text-sm text-gray-700 hover:bg-indigo-50 hover:text-indigo-600 transition-colors group">
              <div class="w-6 h-6 sm:w-8 sm:h-8 bg-gray-100 rounded-lg flex items-center justify-center group-hover:bg-indigo-100 flex-shrink-0">
                <i data-lucide="bell" class="w-3 h-3 sm:w-4 sm:h-4 text-gray-600 group-hover:text-indigo-600"></i>
              </div>
              <div class="min-w-0">
                <span class="font-medium">Notification Pref.</span>
                <p class="text-[10px] sm:text-xs text-gray-400 truncate hidden sm:block">Manage notifications</p>
              </div>
            </a>
            
            <a href="<?= app_url() ?>/shared/user/setting.php"
               class="flex items-center gap-2 sm:gap-3 px-3 sm:px-4 py-2 sm:py-2.5 text-xs sm:text-sm text-gray-700 hover:bg-indigo-50 hover:text-indigo-600 transition-colors group">
              <div class="w-6 h-6 sm:w-8 sm:h-8 bg-gray-100 rounded-lg flex items-center justify-center group-hover:bg-indigo-100 flex-shrink-0">
                <i data-lucide="settings" class="w-3 h-3 sm:w-4 sm:h-4 text-gray-600 group-hover:text-indigo-600"></i>
              </div>
              <div class="min-w-0">
                <span class="font-medium">Settings</span>
                <p class="text-[10px] sm:text-xs text-gray-400 truncate hidden sm:block">Account preferences</p>
              </div>
            </a>

            <!-- Appearance (assets/js/theme.js keeps the custom picker and theme preference in sync). -->
            <div class="account-theme-setting flex items-center gap-2 px-3 sm:px-4 py-2 sm:py-2.5 text-xs sm:text-sm text-gray-700 hover:bg-indigo-50 hover:text-indigo-600 transition-colors group">
              <div class="w-6 h-6 sm:w-8 sm:h-8 bg-gray-100 rounded-lg flex items-center justify-center group-hover:bg-indigo-100 flex-shrink-0">
                <i data-lucide="monitor" class="w-3 h-3 sm:w-4 sm:h-4 text-gray-600 group-hover:text-indigo-600"></i>
              </div>
              <span class="font-medium whitespace-nowrap flex-shrink-0">Appearance</span>
              <div class="account-theme-picker" data-theme-picker>
                <button type="button" class="account-theme-trigger" data-theme-picker-toggle aria-haspopup="listbox"
                        aria-controls="accountThemeOptions" aria-expanded="false" aria-label="Color theme: System">
                  <span data-theme-current>System</span>
                  <i data-lucide="chevron-down" aria-hidden="true"></i>
                </button>
                <div class="account-theme-options" id="accountThemeOptions" role="listbox" aria-label="Color theme" hidden>
                  <button type="button" class="account-theme-option" role="option" aria-selected="false" tabindex="-1" data-theme-choice="light">
                    <span>Light mode</span><span class="account-theme-check" aria-hidden="true">✓</span>
                  </button>
                  <button type="button" class="account-theme-option" role="option" aria-selected="false" tabindex="-1" data-theme-choice="dark">
                    <span>Dark mode</span><span class="account-theme-check" aria-hidden="true">✓</span>
                  </button>
                  <button type="button" class="account-theme-option" role="option" aria-selected="true" tabindex="-1" data-theme-choice="system">
                    <span>System</span><span class="account-theme-check" aria-hidden="true">✓</span>
                  </button>
                </div>
              </div>
            </div>

            <?php include APP_ROOT . '/resources/views/partials/google-translate.php'; ?>
          </div>
          
          <!-- Divider -->
          <div class="border-t border-gray-100 my-1"></div>
          
          <!-- Logout (a POST with the form token: assets/js/csrf.js) -->
          <a href="<?= app_url() ?>/logout.php" data-hr-post
             class="flex items-center gap-2 sm:gap-3 px-3 sm:px-4 py-2 sm:py-2.5 text-xs sm:text-sm text-red-600 hover:bg-red-50 transition-colors group">
            <div class="w-6 h-6 sm:w-8 sm:h-8 bg-red-50 rounded-lg flex items-center justify-center group-hover:bg-red-100 flex-shrink-0">
              <i data-lucide="log-out" class="w-3 h-3 sm:w-4 sm:h-4 text-red-500"></i>
            </div>
            <div class="min-w-0">
              <span class="font-medium">Sign out</span>
              <p class="text-[10px] sm:text-xs text-red-400 truncate hidden sm:block">Sign out of your account</p>
            </div>
          </a>
        </div>
      </div>
    </div>
  </div>
</div>

<!-- Render the shortcuts modal -->
<?php renderShortcutsModal(); ?>

<!-- Custom Scrollbar Styles -->
<style>
/* Notification panel: palette tokens keep light surfaces and text consistent. */
#notifBell { overflow: visible; }
#notifBell .notification-bell-glyph { position: relative; z-index: 2; display: flex; align-items: center; justify-content: center; }
#notifBell #notifCount { top: -9px; right: -5px; z-index: 4; height: 20px; min-width: 20px; padding: 0 4px; line-height: 1; white-space: nowrap; }
#notifBell #notifPing { position: absolute; top: -9px; right: -5px; z-index: 1; width: 20px; height: 20px; pointer-events: none; }
.account-theme-picker { position: relative; flex: 0 0 auto; }
.account-theme-trigger { display: inline-flex; align-items: center; justify-content: space-between; gap: 4px; min-width: 0; min-height: 34px; padding: 6px 7px; border: 1px solid var(--border); border-radius: 9px; background: var(--surface); color: var(--text); font-size: 12px; font-weight: 550; cursor: pointer; transition: border-color .15s ease, background-color .15s ease, box-shadow .15s ease; }
.account-theme-trigger:hover, .account-theme-trigger[aria-expanded="true"] { border-color: var(--accent); background: var(--surface-muted); }
.account-theme-trigger:focus-visible { outline: 2px solid var(--accent); outline-offset: 0; }
.account-theme-option:focus-visible { outline: 2px solid var(--accent); outline-offset: 2px; }
.account-theme-trigger svg { width: 14px; height: 14px; color: var(--muted); transition: transform .15s ease; }
.account-theme-trigger[aria-expanded="true"] svg { transform: rotate(180deg); }
.account-theme-options { position: absolute; right: 0; bottom: calc(100% + 7px); z-index: 120; width: 196px; padding: 5px; border: 1px solid var(--border); border-radius: 12px; background: var(--surface); color: var(--text); box-shadow: 0 14px 34px rgba(23, 36, 59, .2), 0 3px 9px rgba(23, 36, 59, .08); }
.account-theme-options[hidden] { display: none; }
.account-theme-option { display: flex; align-items: center; justify-content: space-between; width: 100%; min-height: 38px; padding: 8px 10px; border: 0; border-radius: 8px; background: transparent; color: var(--text); font: inherit; font-size: 13px; text-align: left; cursor: pointer; }
.account-theme-option:hover, .account-theme-option[aria-selected="true"] { background: var(--accent-soft); color: var(--accent); }
.account-theme-check { visibility: hidden; color: var(--accent); font-size: 15px; font-weight: 700; }
.account-theme-option[aria-selected="true"] .account-theme-check { visibility: visible; }
#notifDropdown {
  width: min(420px, calc(100vw - 24px));
  max-height: min(640px, calc(100dvh - 150px));
  overflow: hidden;
  border: 1px solid var(--border);
  border-radius: 16px;
  background: var(--surface);
  color: var(--text);
  box-shadow: 0 16px 48px rgba(23, 36, 59, .12), 0 4px 12px rgba(23, 36, 59, .04);
}
#notifDropdown .notification-header { display: flex; align-items: center; justify-content: space-between; gap: 16px; padding: 18px 20px; border-bottom: 1px solid var(--border); }
#notifDropdown .notification-heading { margin: 0; color: var(--text); font-size: 16px; font-weight: 650; letter-spacing: -.02em; }
#notifDropdown .notification-subtitle { margin: 3px 0 0; color: var(--muted); font-size: 12px; line-height: 1.5; }
#notifDropdown .notification-count { display: inline-flex; align-items: center; gap: 5px; flex-shrink: 0; padding: 5px 10px; border-radius: 20px; background: var(--accent-soft); color: var(--accent); font-size: 12px; }
#notifDropdown .notification-count-number { font-weight: 700; font-variant-numeric: tabular-nums; }
#notifListContainer { max-height: min(420px, calc(100dvh - 290px)); overflow-y: auto; overscroll-behavior: contain; background: var(--surface); scrollbar-width: thin; scrollbar-color: var(--border) transparent; }
#notifDropdown .notification-item { padding: 16px 20px; background: var(--surface); transition: background-color .15s ease; cursor: pointer; }
#notifDropdown .notification-item + .notification-item { border-top: 1px solid var(--border); }
#notifDropdown .notification-item.is-unread { background: var(--info-bg); box-shadow: inset 3px 0 0 var(--info-text); }
#notifDropdown .notification-item:hover { background: var(--surface-muted); }
#notifDropdown .notification-item.is-unread:hover { background: var(--accent-soft); }
#notifDropdown .notification-icon { width: 36px; height: 36px; border-radius: 11px; display: flex; align-items: center; justify-content: center; }
#notifDropdown .notification-icon :is(i, svg) { width: 18px; height: 18px; }
/* Colour per notification type (hr_notification_meta()); also used on the notifications page. */
[data-notif-tone="info"] { background: var(--info-bg); color: var(--info-text); }
[data-notif-tone="success"] { background: var(--success-bg); color: var(--success-text); }
[data-notif-tone="warning"] { background: var(--warning-bg); color: var(--warning-text); }
[data-notif-tone="danger"] { background: var(--danger-bg); color: var(--danger-text); }
[data-notif-tone="purple"] { background: var(--purple-bg); color: var(--purple-text); }
[data-notif-tone="accent"] { background: var(--accent-soft); color: var(--accent); }
[data-notif-tone="neutral"] { background: var(--surface-muted); color: var(--muted); }
.notification-module { margin: 0 0 2px; color: var(--muted); font-size: 10px; font-weight: 650; letter-spacing: .04em; text-transform: uppercase; }
#notifDropdown .notification-title { margin: 0; color: var(--text); font-size: 13px; font-weight: 600; line-height: 1.5; overflow-wrap: anywhere; }
#notifDropdown .notification-message { margin: 4px 0 0; color: var(--muted); font-size: 12px; line-height: 1.65; overflow-wrap: anywhere; }
#notifDropdown .notification-meta { display: flex; align-items: center; justify-content: space-between; gap: 12px; margin-top: 9px; }
#notifDropdown .notification-time { color: var(--muted); font-size: 11px; font-variant-numeric: tabular-nums; }
#notifDropdown .notification-unread-label { display: inline-flex; align-items: center; gap: 4px; margin-top: 2px; margin-left: 8px; color: var(--info-text); font-size: 10px; font-weight: 650; white-space: nowrap; }
#notifDropdown .notification-unread-label::before { content: ''; width: 5px; height: 5px; border-radius: 50%; background: currentColor; }
#notifDropdown .notification-read-action { color: var(--accent); background: transparent; font-size: 11px; font-weight: 600; padding: 5px 7px; margin: -5px -7px; border-radius: 6px; }
#notifDropdown .notification-footer { padding: 10px 12px; background: var(--surface); border-top: 1px solid var(--border); }
#notifDropdown .notification-footer-action { display: inline-flex; align-items: center; gap: 7px; min-height: 36px; padding: 7px 10px; border-radius: 8px; color: var(--accent); font-size: 12px; font-weight: 600; transition: background-color .15s ease; }
#notifDropdown .notification-action-icon { color: currentColor; }
#notifDropdown .notification-footer-action[hidden] { display: none; }
#notifDropdown :is(.notification-read-action, .notification-footer-action):hover { background: var(--accent-soft) !important; }
#notifDropdown :is(button, a):focus-visible { outline: 2px solid var(--accent); outline-offset: 2px; }
@media (max-width: 640px) {
  #notifDropdown .notification-header { padding: 15px 16px; }
  #notifDropdown .notification-item { padding: 14px 16px; }
  #notifDropdown .notification-read-action { min-height: 32px; }
}

/* Animation for new notifications */
@keyframes slideIn {
  from {
    opacity: 0;
    transform: translateX(-10px);
  }
  to {
    opacity: 1;
    transform: translateX(0);
  }
}

.notification-item-new {
  animation: slideIn 0.3s ease-out;
}

/* Pulse animation for bell */
@keyframes bellShake {
  0%, 100% { transform: rotate(0); }
  20% { transform: rotate(15deg); }
  40% { transform: rotate(-15deg); }
  60% { transform: rotate(7deg); }
  80% { transform: rotate(-7deg); }
}

.bell-shake {
  animation: bellShake 0.5s ease-in-out;
}

/* Line clamp for notification messages */
.line-clamp-2 {
  display: -webkit-box;
  -webkit-line-clamp: 2;
  -webkit-box-orient: vertical;
  overflow: hidden;
}

/* Fade in up animation for toast */
@keyframes fadeInUp {
  from {
    opacity: 0;
    transform: translateY(20px);
  }
  to {
    opacity: 1;
    transform: translateY(0);
  }
}

.animate-fade-in-up {
  animation: fadeInUp 0.3s ease-out;
}

/* Safe area insets for modern mobile devices */
@supports (padding: max(0px)) {
  #notifDropdown {
    padding-bottom: env(safe-area-inset-bottom, 0);
  }
}
</style>

<script>
// Header clock: Philippine time from the server, so every device shows the time the system records.
// The page gets the server's time when it loads (data-server-ms); the offset to this device's clock is kept,
// and opening the panel refreshes it from public/include/clock-info.php.
const hrClock = (() => {
  const button = document.getElementById('clockButton');
  const zone = 'Asia/Manila';
  const DRIFT_WARN_MS = 120000;
  const parts = (date, options) => Object.fromEntries(new Intl.DateTimeFormat('en-US', { timeZone: zone, ...options })
    .formatToParts(date).map(part => [part.type, part.value]));
  const timeText = (date, seconds = false) => {
    const p = parts(date, { hour: 'numeric', minute: '2-digit', ...(seconds ? { second: '2-digit' } : {}), hour12: true });
    return `${p.hour}:${p.minute}${seconds ? ':' + p.second : ''} ${p.dayPeriod}`;
  };
  const dateText = (date, long = false) => {
    const p = parts(date, { weekday: long ? 'long' : 'short', day: 'numeric', month: long ? 'long' : 'short', year: 'numeric' });
    return long ? `${p.weekday}, ${p.day} ${p.month} ${p.year}` : `${p.weekday}, ${p.day} ${p.month}`;
  };
  const isoText = date => {
    const p = parts(date, { year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit', hourCycle: 'h23' });
    return `${p.year}-${p.month}-${p.day}T${p.hour}:${p.minute}+08:00`;
  };
  const duration = ms => {
    const minutes = Math.max(1, Math.round(Math.abs(ms) / 60000));
    if (minutes < 60) return `${minutes} min`;
    const hours = Math.floor(minutes / 60), rest = minutes % 60;
    return rest ? `${hours} h ${rest} min` : `${hours} h`;
  };
  const escapeHtml = value => String(value ?? '').replace(/[&<>"']/g, ch => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ch]));

  let offset = 0;          // server time minus device time, in ms
  let info = null;         // the last clock-info.php answer
  let minuteTimer = null;
  let secondTimer = null;

  function setServerTime(serverMs) {
    if (!Number.isFinite(serverMs) || serverMs <= 0) return;
    offset = serverMs - Date.now();
    const drift = document.getElementById('clockDrift');
    const panelDrift = document.getElementById('clockPanelDrift');
    const off = Math.abs(offset) >= DRIFT_WARN_MS;
    const text = off ? `This device's clock is ${duration(offset)} ${offset > 0 ? 'behind' : 'ahead'}. The time shown here is the server's.` : '';
    if (drift) { drift.hidden = !off; }
    if (panelDrift) { panelDrift.hidden = !off; panelDrift.textContent = text; }
    if (button) button.title = text;
  }
  const now = () => new Date(Date.now() + offset);

  function render() {
    const date = now();
    const time = document.getElementById('clock');
    if (time) {
      time.textContent = timeText(date);
      time.dateTime = isoText(date);
    }
    const day = document.getElementById('clockDate');
    if (day) day.textContent = dateText(date);
    if (isOpen()) renderPanel();
  }

  // Wake at the next minute; the button shows no seconds, so it does not need to change more often.
  function scheduleMinute() {
    clearTimeout(minuteTimer);
    if (document.visibilityState === 'hidden') return;
    minuteTimer = setTimeout(() => { render(); scheduleMinute(); }, 60000 - (now().getTime() % 60000) + 50);
  }

  const isOpen = () => button && button.getAttribute('aria-expanded') === 'true';

  function row(label, value, detail = '', tone = '') {
    return `<div class="clock-panel-row"><dt>${escapeHtml(label)}</dt><dd${tone ? ` class="is-${tone}"` : ''}>${value}`
      + (detail ? `<span class="clock-panel-detail">${escapeHtml(detail)}</span>` : '') + '</dd></div>';
  }

  function renderPanel() {
    const date = now();
    const panelTime = document.getElementById('clockPanelTime');
    const panelDate = document.getElementById('clockPanelDate');
    if (panelTime) panelTime.textContent = timeText(date, true);
    if (panelDate) panelDate.textContent = dateText(date, true);
    const rows = document.getElementById('clockPanelRows');
    if (!rows || !info) return;

    const html = [];
    if (info.employee) {
      const shift = info.shift;
      if (shift) {
        const start = new Date(shift.start), end = new Date(shift.end), t = date.getTime();
        const detail = t < start ? `Starts in ${duration(start - t)}`
          : t < end ? `Ends in ${duration(end - t)}` : `Ended ${duration(t - end)} ago`;
        html.push(row('Your shift', `${escapeHtml(shift.name)} · ${timeText(start)} – ${timeText(end)}`, detail));

        const att = info.attendance;
        if (att && att.clock_out) html.push(row('Attendance', `Clocked out ${timeText(new Date(att.clock_out))}`, `In at ${timeText(new Date(att.clock_in))}`, 'done'));
        else if (att && att.clock_in) html.push(row('Attendance', `Clocked in ${timeText(new Date(att.clock_in))}`, '', 'done'));
        else html.push(row('Attendance', 'Not clocked in', t >= start ? 'Your shift has started' : '', t >= start ? 'warn' : ''));
      } else {
        html.push(row('Your shift', info.rest_day ? 'Rest day' : 'No shift today'));
      }
    }
    if (info.holiday) {
      const dot = info.holiday.color ? `<span class="clock-panel-dot" style="background:${info.holiday.color}"></span>` : '';
      html.push(row('Holiday', `${dot}${escapeHtml(info.holiday.name)}`, info.holiday.type));
    }
    if (info.cutoff) {
      const midnight = ymd => new Date(`${ymd}T00:00:00+08:00`);
      const shortDate = ymd => { const p = parts(midnight(ymd), { month: 'short', day: 'numeric' }); return `${p.month} ${p.day}`; };
      const days = Math.round((midnight(info.cutoff.date) - midnight(isoText(date).slice(0, 10))) / 86400000);
      const when = days <= 0 ? 'Today' : days === 1 ? 'Tomorrow' : `In ${days} days`;
      const pay = info.cutoff.pay_date ? ` · pay day ${shortDate(info.cutoff.pay_date)}` : '';
      html.push(row('Payroll cut-off', `${shortDate(info.cutoff.date)}${pay}`, when));
    }
    if (info.error) html.push(row('Note', escapeHtml(info.error)));
    rows.innerHTML = html.join('') || row('Today', 'Nothing scheduled');
  }

  async function loadInfo() {
    if (!button) return;
    try {
      const sent = Date.now();
      const response = await fetch(button.dataset.infoUrl, { credentials: 'same-origin', headers: { Accept: 'application/json' } });
      if (!response.ok) throw new Error(response.status);
      info = await response.json();
      // Half the round trip is the best guess of how old the server's "now" is.
      setServerTime(info.now + (Date.now() - sent) / 2);
    } catch (error) {
      info = { error: "Today's details could not be loaded." };
    }
    render();
  }

  function onOpenChange(open) {
    clearInterval(secondTimer);
    if (!open) return;
    renderPanel();
    loadInfo();
    secondTimer = setInterval(() => { if (isOpen()) renderPanel(); else clearInterval(secondTimer); }, 1000);
  }

  setServerTime(Number(button?.dataset.serverMs));
  render();
  scheduleMinute();
  document.addEventListener('visibilitychange', () => {
    if (document.visibilityState === 'visible') { render(); scheduleMinute(); }
    else { clearTimeout(minuteTimer); clearInterval(secondTimer); }
  });

  return { render, onOpenChange };
})();

// Older code calls this name.
function updateClock() { hrClock.render(); }

// Fullscreen only changes this document. Links and forms use normal browser navigation.
const fullscreenBtn = document.getElementById('fullscreenBtn');
const fullscreenStatus = document.getElementById('fullscreenStatus');
const canUseFullscreen = typeof document.documentElement.requestFullscreen === 'function'
  && typeof document.exitFullscreen === 'function' && document.fullscreenEnabled !== false;
let fullscreenRequestPending = false;

function updateFullscreenButton() {
  if (!fullscreenBtn) return;
  const active = !!document.fullscreenElement;
  fullscreenBtn.disabled = !canUseFullscreen || fullscreenRequestPending;
  fullscreenBtn.setAttribute('aria-pressed', String(active));
  fullscreenBtn.setAttribute('aria-label', active ? 'Exit fullscreen' : 'Enter fullscreen');
  fullscreenBtn.title = canUseFullscreen
    ? (active ? 'Exit fullscreen (Esc)' : 'Enter fullscreen')
    : 'Fullscreen is unavailable in this browser';
}

async function saveFullscreenPreference(active) {
  try {
    await fetch('<?= app_url() ?>/include/update-fullscreen-pref.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ fullscreen: active ? 1 : 0 })
    });
  } catch (error) {
    // A preference failure must not interrupt the browser's fullscreen controls.
  }
}

if (fullscreenBtn) {
  fullscreenBtn.addEventListener('click', async () => {
    if (!canUseFullscreen || fullscreenRequestPending) return;
    fullscreenRequestPending = true;
    updateFullscreenButton();
    if (fullscreenStatus) fullscreenStatus.textContent = '';
    try {
      if (document.fullscreenElement) {
        await document.exitFullscreen();
      } else {
        await document.documentElement.requestFullscreen();
      }
    } catch (error) {
      if (fullscreenStatus) fullscreenStatus.textContent = 'Fullscreen could not be changed. Please try again.';
    } finally {
      fullscreenRequestPending = false;
      updateFullscreenButton();
    }
  });
}

document.addEventListener('fullscreenchange', () => {
  updateFullscreenButton();
  saveFullscreenPreference(!!document.fullscreenElement);
});
updateFullscreenButton();

// Account menus share predictable click, outside-click, and Escape behavior.
function initializeAccountMenus() {
  const menus = [
    [document.getElementById('userDropdownToggle'), document.getElementById('userDropdown')],
    [document.getElementById('notifBell'), document.getElementById('notifDropdown')],
    [document.getElementById('clockButton'), document.getElementById('clockPanel')]
  ].filter(([button, menu]) => button && menu);

  function setOpen(button, menu, open) {
    button.setAttribute('aria-expanded', String(open));
    menu.hidden = !open;
    menu.classList.toggle('hidden', !open);
    menu.classList.toggle('scale-95', !open);
    menu.classList.toggle('opacity-0', !open);
    menu.classList.toggle('scale-100', open);
    menu.classList.toggle('opacity-100', open);
    if (button.id === 'clockButton') hrClock.onOpenChange(open);
  }

  menus.forEach(([button, menu]) => {
    setOpen(button, menu, false);
    button.addEventListener('click', () => {
      const open = button.getAttribute('aria-expanded') !== 'true';
      menus.forEach(([otherButton, otherMenu]) => setOpen(otherButton, otherMenu, false));
      setOpen(button, menu, open);
    });
  });

  if (!menus.length) return;
  document.addEventListener('click', event => {
    menus.forEach(([button, menu]) => {
      if (!button.contains(event.target) && !menu.contains(event.target)) setOpen(button, menu, false);
    });
  });
  document.addEventListener('keydown', event => {
    if (event.key !== 'Escape') return;
    menus.forEach(([button, menu]) => {
      if (button.getAttribute('aria-expanded') === 'true') {
        setOpen(button, menu, false);
        button.focus();
      }
    });
  });
}

document.addEventListener("DOMContentLoaded", function() {
  initializeAccountMenus();

  // Load notifications
  loadNotifications();

  // Pop-up alerts switch (per browser)
  const alertsButton = document.getElementById('notifAlertsBtn');
  if (alertsButton) alertsButton.addEventListener('click', event => {
    event.stopPropagation();
    toggleBrowserAlerts();
  });
  updateBrowserAlertsButton();

  // Refresh every 30 seconds while the tab is in front; a tab in the background does not ask the server.
  // Coming back to the tab refreshes at once (unless it just did), so the count is never stale.
  setInterval(() => {
    if (document.visibilityState !== 'hidden') loadNotifications();
  }, 30000);
  document.addEventListener('visibilitychange', () => {
    if (document.visibilityState === 'visible' && Date.now() - notifLastLoad > 10000) loadNotifications();
  });

});

// Notification functions
const notifBell = document.getElementById('notifBell');
const notifDropdown = document.getElementById('notifDropdown');
const notifList = document.getElementById('notifList');
const notifCount = document.getElementById('notifCount');
const notifPing = document.getElementById('notifPing');
const notifDropdownCount = document.getElementById('notifDropdownCount');
const emptyState = document.getElementById('emptyState');

// Notification titles and messages include text people typed (reasons, guest comments), so they are
// only ever set with textContent, never as HTML. Icon, tone and department tag come from the server
// (hr_notification_meta() in app/Shared/Notifications/notification-meta.php).
const NOTIF_TONES = ['info', 'success', 'warning', 'danger', 'purple', 'accent', 'neutral'];

function notifNode(tag, className, text) {
  const node = document.createElement(tag);
  if (className) node.className = className;
  if (text !== undefined && text !== null) node.textContent = String(text);
  return node;
}

function notifIcon(notif, glyphClass) {
  const icon = notifNode('div', 'notification-icon');
  icon.setAttribute('data-notif-tone', NOTIF_TONES.includes(notif.tone) ? notif.tone : 'neutral');
  const glyph = notifNode('i', glyphClass);
  glyph.setAttribute('data-lucide', /^[a-z0-9-]+$/.test(String(notif.icon || '')) ? notif.icon : 'bell');
  icon.appendChild(glyph);
  return icon;
}

function notifTimeAgo(dateString) {
  const date = new Date(String(dateString || '').replace(' ', 'T'));
  const diffMs = Date.now() - date;
  const diffMins = Math.floor(diffMs / 60000);
  const diffHours = Math.floor(diffMs / 3600000);
  const diffDays = Math.floor(diffMs / 86400000);
  if (Number.isNaN(diffMins)) return '';
  if (diffMins < 1) return 'Just now';
  if (diffMins < 60) return `${diffMins}m ago`;
  if (diffHours < 24) return `${diffHours}h ago`;
  if (diffDays < 7) return `${diffDays}d ago`;
  return date.toLocaleDateString();
}

function openNotificationLink(notif) {
  // The server picks the page for this viewer (get-notifications.php: hr_notification_link()),
  // so a click never leads to a page their role cannot open.
  if (!notif.link) return;
  const redirectUrl = `<?= app_url() ?>${notif.link}`;
  if (window.HRNavigation) window.HRNavigation.navigate(redirectUrl);
  else window.location.href = redirectUrl;
}

/* Browser alerts: while ATIERA is open, new notifications that have alerts on (the same ones that go by
   email and Discord) also pop up on the computer or phone. Each browser opts in once, from the bell. */
const NOTIF_ALERTS_KEY = 'atiera.browserAlerts';
let notifNewestSeen = null; // highest notification ID already loaded: the first load never pops up old ones

function browserAlertsSupported() {
  return typeof Notification !== 'undefined';
}

function browserAlertsOn() {
  if (!browserAlertsSupported() || Notification.permission !== 'granted') return false;
  try { return localStorage.getItem(NOTIF_ALERTS_KEY) !== 'off'; } catch (error) { return true; }
}

function updateBrowserAlertsButton() {
  const button = document.getElementById('notifAlertsBtn');
  const label = document.getElementById('notifAlertsLabel');
  if (!button || !label) return;
  // Hidden where the browser cannot show alerts, or where the person blocked them in the browser.
  const usable = browserAlertsSupported() && Notification.permission !== 'denied';
  button.hidden = !usable;
  if (!usable) return;
  const on = browserAlertsOn();
  label.textContent = on ? 'Pop-up alerts on' : 'Turn on pop-up alerts';
  button.setAttribute('aria-label', label.textContent); // the label is hidden on small screens
  button.setAttribute('aria-pressed', String(on));
}

async function toggleBrowserAlerts() {
  if (!browserAlertsSupported()) return;
  let on = browserAlertsOn();
  if (!on && Notification.permission === 'default') {
    on = (await Notification.requestPermission()) === 'granted';
  } else {
    on = !on && Notification.permission === 'granted';
  }
  try { localStorage.setItem(NOTIF_ALERTS_KEY, on ? 'on' : 'off'); } catch (error) { /* per-browser setting only */ }
  updateBrowserAlertsButton();
}

function showBrowserAlerts(list) {
  const newest = list.reduce((max, notif) => Math.max(max, Number(notif.notification_id) || 0), 0);
  if (notifNewestSeen === null) {
    notifNewestSeen = newest;
    return;
  }
  const fresh = list.filter(notif => (Number(notif.notification_id) || 0) > notifNewestSeen && notif.is_read == 0 && notif.is_enabled != 0);
  notifNewestSeen = Math.max(notifNewestSeen, newest);
  if (!fresh.length || !browserAlertsOn()) return;
  fresh.slice(0, 3).forEach(notif => {
    try {
      // The tag stops two open tabs from showing the same alert twice.
      const alert = new Notification(String(notif.title || 'ATIERA'), {
        body: String(notif.message || ''),
        tag: `atiera-notification-${notif.notification_id}`,
        icon: '<?= app_url() ?>/picture/logo2.png'
      });
      alert.onclick = () => {
        window.focus();
        markAsRead(notif.notification_id);
        openNotificationLink(notif);
        alert.close();
      };
    } catch (error) {
      // Some mobile browsers only allow alerts from an installed app; the bell still shows it.
    }
  });
}

/** Unread count on the installed ATIERA app icon (where the browser supports it). */
function updateAppBadge(count) {
  if (typeof navigator === 'undefined') return;
  try {
    if (count > 0 && navigator.setAppBadge) navigator.setAppBadge(count).catch(() => {});
    else if (navigator.clearAppBadge) navigator.clearAppBadge().catch(() => {});
  } catch (error) { /* not supported */ }
}

function buildNotificationItem(notif) {
  const unread = notif.is_read == 0;
  const item = notifNode('div', `notification-item${unread ? ' is-unread' : ''}`);
  const row = notifNode('div', 'flex items-start space-x-2 sm:space-x-3');
  const iconWrap = notifNode('div', 'flex-shrink-0');
  iconWrap.appendChild(notifIcon(notif, 'w-4 h-4 sm:w-5 sm:h-5'));

  const body = notifNode('div', 'flex-1 min-w-0');
  const head = notifNode('div', 'flex items-start justify-between');
  const texts = notifNode('div');
  if (notif.module) texts.appendChild(notifNode('p', 'notification-module', notif.module));
  texts.appendChild(notifNode('p', 'notification-title', notif.title));
  texts.appendChild(notifNode('p', 'notification-message line-clamp-2', notif.message));
  head.appendChild(texts);
  if (unread) head.appendChild(notifNode('span', 'notification-unread-label', 'New'));

  const meta = notifNode('div', 'notification-meta');
  meta.appendChild(notifNode('span', 'notification-time', notifTimeAgo(notif.created_at)));
  if (unread) {
    const readButton = notifNode('button', 'notification-read-action', 'Mark read');
    readButton.type = 'button';
    readButton.addEventListener('click', event => {
      event.stopPropagation();
      markAsRead(notif.notification_id);
    });
    meta.appendChild(readButton);
  }
  body.appendChild(head);
  body.appendChild(meta);
  row.appendChild(iconWrap);
  row.appendChild(body);
  item.appendChild(row);

  item.onclick = () => {
    markAsRead(notif.notification_id);
    openNotificationLink(notif);
  };
  return item;
}

// Load notifications: the latest 20, plus the number of all unread ones (the badge is not limited to 20).
let notifLastLoad = 0;
async function loadNotifications() {
  notifLastLoad = Date.now();
  try {
    const res = await fetch('<?= app_url() ?>/include/get-notifications.php');
    const response = await res.json();
    if (!response || !Array.isArray(response.items)) return; // server error: keep what the bell already shows
    const data = response.items;
    const unreadCount = Math.max(0, Number(response.unread) || 0);

    if (notifList) {
      notifList.innerHTML = '';
    }

    if (data.length === 0) {
      if (emptyState && notifList) {
        emptyState.style.display = 'block';
        notifList.appendChild(emptyState);
      }
      if (notifDropdownCount) notifDropdownCount.textContent = String(unreadCount);
    } else {
      if (emptyState) emptyState.style.display = 'none';

      data.forEach(notif => {
        if (notifList) {
          notifList.appendChild(buildNotificationItem(notif));
        }
      });

      if (notifDropdownCount) {
        notifDropdownCount.textContent = unreadCount;
      }

      // Initialize Lucide icons
      if (typeof lucide !== 'undefined' && lucide.createIcons) {
        lucide.createIcons();
      }
    }

    // Update notification badge
    updateNotificationBadge(unreadCount);
    updateAppBadge(unreadCount);
    showBrowserAlerts(data);
    
  } catch (err) {
    console.error('Error loading notifications:', err);
  }
}

function updateNotificationBadge(count) {
  if (!notifCount || !notifPing) return;
  
  notifCount.textContent = count > 99 ? '99+' : count;
  const bell = document.getElementById('notifBell');
  if (bell) bell.setAttribute('aria-label', count > 0 ? `Notifications, ${count} unread` : 'Notifications');
  
  if (count > 0) {
    notifCount.classList.remove('scale-0', 'opacity-0');
    notifCount.classList.add('scale-100', 'opacity-100');
    notifPing.classList.remove('opacity-0');
    
    // Adjust badge size for large numbers
    if (count >= 10) {
      notifCount.style.minWidth = window.innerWidth < 640 ? '20px' : '24px';
      notifCount.style.padding = '0 3px';
    } else {
      notifCount.style.minWidth = window.innerWidth < 640 ? '16px' : '20px';
      notifCount.style.padding = '0';
    }
  } else {
    notifCount.classList.add('scale-0', 'opacity-0');
    notifPing.classList.add('opacity-0');
  }
  
  notifCount.style.display = 'flex';
}

async function markAsRead(id) {
  try {
    // keepalive: a click marks it read and opens its page at once; the request still finishes if that
    // page replaces this one, so the notification does not stay "New".
    const res = await fetch('<?= app_url() ?>/include/mark-as-read.php', {
      method: 'POST',
      headers: {'Content-Type': 'application/x-www-form-urlencoded'},
      body: `id=${encodeURIComponent(id)}`,
      keepalive: true
    });
    const data = await res.json();
    if (data.status === 'success') {
      loadNotifications();
    }
  } catch(err) {
    console.error('Error marking as read:', err);
  }
}

window.markAllAsRead = async function() {
  try {
    const res = await fetch('<?= app_url() ?>/include/mark-all-as-read.php', {
      method: 'POST',
      headers: {'Content-Type': 'application/x-www-form-urlencoded'}
    });
    
    const text = await res.text();
    
    try {
      const data = JSON.parse(text);
      if (data.status === 'success') {
        loadNotifications();
        
        // Show success message - mobile optimized
        const toast = document.createElement('div');
        toast.className = 'fixed bottom-3 sm:bottom-4 left-3 sm:left-4 right-3 sm:right-auto sm:left-auto bg-green-500 text-white px-3 sm:px-4 py-2 sm:py-2 rounded-lg shadow-lg z-50 animate-fade-in-up text-xs sm:text-sm text-center';
        toast.textContent = 'All notifications marked as read';
        document.body.appendChild(toast);
        setTimeout(() => toast.remove(), 3000);
      }
    } catch (parseError) {
      console.error('Failed to parse JSON response:', text);
    }
    
  } catch(err) {
    console.error('Error marking all as read:', err);
  }
};

// Initialize Lucide icons
document.addEventListener('DOMContentLoaded', function() {
  if (typeof lucide !== 'undefined' && lucide.createIcons) {
    lucide.createIcons();
  }
});
</script>
