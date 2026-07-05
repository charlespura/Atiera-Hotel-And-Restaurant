<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

include __DIR__ . '/dbconnection/dbEmployee.php'; // Employee DB
$empConn = $conn;

include __DIR__ . '/dbconnection/mainDb.php'; // Main DB
$mainConn = $conn;

$fullName = "Guest";
$roleName = "";
$departmentName = "N/A";
$profileImage = "/default-avatar.png"; // fallback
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
            if ($fullName === "") $fullName = $userRow['username'];
            $roleName = $userRow['role_name'] ?? 'Employee';
            if (!empty($userRow['reference_image'])) {
                $profileImage = "/" . $userRow['reference_image'];
            }
            $prefersFullscreenFromDb = ($userRow['fullscreen_mode'] ?? 0) == 1;
        }
        $stmt->close();
    } else {
        error_log("profile.php: Failed to prepare main user query: " . $mainConn->error);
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
            error_log("profile.php: Failed to prepare department query: " . $empConn->error);
        }
    }
}
?>
<?php include __DIR__ . '/include/theme-sync.php'; ?>

<?php include '../loader.php'; ?>

<?php
// Include keyboard shortcuts helper
require_once __DIR__ . '/include/shortcuts_helper.php';
?>

<!-- Header Container -->
<div class="relative flex items-center gap-2 sm:gap-4 mt-4 sm:mt-8 px-3 sm:px-8" id="headerContainer">
  
  <!-- Left: Clock + SVG + Shortcuts -->
  <div class="flex items-center gap-2 sm:gap-3">
    <div class="bg-gray-100 px-2 sm:px-3 py-1 sm:py-1.5 rounded-lg shadow-sm">
      <span id="clock" class="text-xs sm:text-sm text-gray-700 font-mono font-medium"></span>
    </div>
    
    <!-- Fullscreen Button -->
    <div class="relative group hidden sm:block">
      <button id="fullscreenBtn" class="p-1.5 sm:p-2 hover:bg-gray-100 rounded-lg transition-all duration-200 focus:outline-none focus:ring-2 focus:ring-gray-300">
        <svg id="clockIcon" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" 
             class="w-4 h-4 sm:w-5 sm:h-5 text-gray-600 transition-transform duration-200 group-hover:scale-110">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" 
                d="M4 8V4m0 0h4M4 4l5 5m11-1V4m0 0h-4m4 0l-5 5M4 16v4m0 0h4m-4 0l5-5m11 5l-5-5m5 5v-4m0 4h-4"></path>
        </svg>
      </button>
      <span class="absolute bottom-full left-1/2 transform -translate-x-1/2 mb-2 bg-gray-900 text-white text-xs px-2 py-1 rounded-md opacity-0 group-hover:opacity-100 transition-opacity duration-200 whitespace-nowrap z-50 shadow-lg">
        Toggle Fullscreen
      </span>
    </div>
    
    <!-- Keyboard Shortcuts Button (Desktop) -->
    <div class="relative group hidden sm:block">
      <button onclick="openShortcutsModal()" class="p-1.5 sm:p-2 hover:bg-gray-100 rounded-lg transition-all duration-200 focus:outline-none focus:ring-2 focus:ring-gray-300" title="Keyboard Shortcuts (Shift+? or F1)">
        <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 sm:w-5 sm:h-5 text-gray-600" fill="none" viewBox="0 0 24 24" stroke="currentColor">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 9h.01M9 15h.01M4.5 19.5l15-15m0 0l-15 15m15-15H4.5m15 15H4.5" />
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 9h.01M15 15h.01" />
        </svg>
      </button>
      <span class="absolute bottom-full left-1/2 transform -translate-x-1/2 mb-2 bg-gray-900 text-white text-xs px-2 py-1 rounded-md opacity-0 group-hover:opacity-100 transition-opacity duration-200 whitespace-nowrap z-50 shadow-lg">
        Keyboard Shortcuts
      </span>
    </div>
  </div>
  
  <!-- Spacer -->
  <div class="flex-1"></div>
  
  <!-- Inline theme toggle (mirrors shell toggle) -->
<!-- Inline theme toggle - Minimal mobile version -->
<div class="flex items-center">
  <button id="pageThemeToggle" class="flex items-center gap-1 px-2 py-1.5 rounded-full border border-gray-200 bg-white text-gray-700 hover:bg-gray-100 transition focus:outline-none focus:ring-2 focus:ring-indigo-400">
    <!-- Sun/Moon icon -->
    <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 sm:w-5 sm:h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 3v1m0 16v1m9-9h-1M4 12H3m15.364 6.364l-.707-.707M6.343 6.343l-.707-.707m12.728 0l-.707.707M6.343 17.657l-.707.707M16 12a4 4 0 11-8 0 4 4 0 018 0z" />
    </svg>
    <span id="pageThemeToggleLabel" class="text-[10px] uppercase tracking-wide hidden sm:inline">Dark</span>
  </button>
</div>
  <!-- Mobile Shortcut Button (visible on mobile only) -->
  <div class="relative group sm:hidden">
    <button onclick="openShortcutsModal()" class="p-1.5 hover:bg-gray-100 rounded-lg transition-all duration-200 focus:outline-none focus:ring-2 focus:ring-gray-300" title="Keyboard Shortcuts">
      <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 text-gray-600" fill="none" viewBox="0 0 24 24" stroke="currentColor">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 9h.01M9 15h.01M4.5 19.5l15-15m0 0l-15 15m15-15H4.5m15 15H4.5" />
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 9h.01M15 15h.01" />
      </svg>
    </button>
  </div>
  
  <!-- Right: Notifications + Profile -->
  <div class="flex items-center gap-1 sm:gap-2">
    
    <!-- Enhanced Notification Bell -->
    <div class="relative" id="notificationContainer">
      <button id="notifBell" class="relative p-1.5 sm:p-2.5 hover:bg-gray-100 rounded-lg transition-all duration-200 focus:outline-none focus:ring-2 focus:ring-gray-300 group">
        <div class="relative">
          <!-- Bell Icon -->
          <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 sm:w-5 sm:h-5 text-gray-600 group-hover:text-gray-800 transition-all duration-300 group-hover:scale-110" fill="none" viewBox="0 0 24 24" stroke="currentColor">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6 6 0 10-12 0v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/>
          </svg>
          
          <!-- Notification count badge -->
          <span id="notifCount" class="absolute -top-1.5 -right-1.5 bg-gradient-to-r from-red-500 to-red-600 text-white text-xs rounded-full min-w-[18px] sm:min-w-[20px] h-4 sm:h-5 px-1 flex items-center justify-center font-bold shadow-lg transform transition-all duration-300 scale-0 opacity-0 z-10 ring-1 sm:ring-2 ring-white text-[10px] sm:text-xs">0</span>
          
          <!-- Ping animation -->
          <span id="notifPing" class="absolute -top-1.5 -right-1.5 w-4 h-4 sm:w-5 sm:h-5 opacity-0">
            <span class="absolute inset-0 rounded-full bg-red-400 animate-ping opacity-75"></span>
          </span>
        </div>
        
        <!-- Tooltip - hidden on mobile -->
        <span class="hidden sm:block absolute bottom-full left-1/2 transform -translate-x-1/2 mb-2 bg-gray-900 text-white text-xs px-2 py-1 rounded-md opacity-0 group-hover:opacity-100 transition-opacity duration-200 whitespace-nowrap z-50 shadow-lg">
          Notifications
        </span>
      </button>

      <!-- Notification Dropdown - Mobile Responsive -->
      <div id="notifDropdown" class="absolute right-0 mt-2 w-[calc(100vw-2rem)] sm:w-96 bg-gray-800 rounded-lg shadow-lg border border-gray-700 hidden z-50 transform origin-top-right transition-all duration-200 scale-95 opacity-0">
        
        <!-- Header with matching navbar style -->
        <div class="px-3 sm:px-4 py-2 sm:py-3 flex items-center justify-between border-b border-gray-700">
          <div>
            <h3 class="text-xs sm:text-sm font-medium text-white">Notifications</h3>
            <p class="text-[10px] sm:text-xs text-gray-400 mt-0.5 hidden sm:block">Stay updated with latest activities</p>
          </div>
          <div class="bg-gray-700 px-2 sm:px-3 py-1 sm:py-1.5 rounded-lg">
            <span id="notifDropdownCount" class="text-white text-xs sm:text-sm font-medium">0</span>
            <span class="text-gray-400 text-[10px] sm:text-xs ml-1 hidden sm:inline">new</span>
          </div>
        </div>

        <!-- Notification List with matching navbar style -->
        <div class="max-h-80 sm:max-h-96 overflow-y-auto custom-scrollbar bg-gray-800" id="notifListContainer">
          <div id="notifList" class="divide-y divide-gray-700">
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
        <div class="px-3 sm:px-4 py-2 sm:py-3 border-t border-gray-700 bg-gray-800 rounded-b-lg">
          <div class="flex items-center justify-between">
            <button id="markAllReadBtn" onclick="markAllAsRead()" class="flex items-center gap-1 sm:gap-2 px-2 sm:px-3 py-1.5 sm:py-2 rounded hover:bg-gray-700 text-gray-300 hover:text-white transition-colors text-xs sm:text-sm">
              <svg xmlns="http://www.w3.org/2000/svg" class="w-3 h-3 sm:w-4 sm:h-4 text-indigo-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
              </svg>
              <span class="hidden sm:inline">Mark all read</span>
              <span class="sm:hidden">Mark read</span>
            </button>
            <a href="/public_html/settings/viewNotification.php" class="flex items-center gap-1 sm:gap-2 px-2 sm:px-3 py-1.5 sm:py-2 rounded hover:bg-gray-700 text-gray-300 hover:text-white transition-colors text-xs sm:text-sm">
              <span class="hidden sm:inline">View all</span>
              <span class="sm:hidden">All</span>
              <svg xmlns="http://www.w3.org/2000/svg" class="w-3 h-3 sm:w-4 sm:h-4 text-blue-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/>
              </svg>
            </a>
          </div>
        </div>
      </div>
    </div>
    
    <!-- User Profile Dropdown - Enhanced Mobile Responsive -->
    <div class="relative" id="profileContainer">
      <button id="userDropdownToggle" class="flex items-center gap-1 sm:gap-3 focus:outline-none group">
        <!-- Profile Image with status indicator -->
        <div class="relative">
          <img src="/public_html/<?php echo htmlspecialchars($profileImage); ?>" 
               alt="profile picture" 
               class="w-8 h-8 sm:w-10 sm:h-10 rounded-lg sm:rounded-xl border-2 border-gray-200 object-cover group-hover:border-indigo-300 transition-all duration-200 shadow-sm" />
          <span class="absolute bottom-0 right-0 w-2 h-2 sm:w-3 sm:h-3 bg-green-500 border-2 border-white rounded-full"></span>
        </div>

        <!-- User Info - Hidden on mobile, shown on tablet/desktop -->
        <div class="hidden md:flex flex-col items-start">
          <span class="text-sm font-semibold text-gray-800 group-hover:text-indigo-600 transition-colors"><?php echo htmlspecialchars($fullName); ?></span>
          <div class="flex items-center gap-2 text-xs">
            <span class="bg-indigo-100 text-indigo-700 px-2 py-0.5 rounded-full font-medium"><?php echo htmlspecialchars($roleName); ?></span>
            <span class="text-gray-500">•</span>
            <span class="text-gray-500"><?php echo htmlspecialchars($departmentName); ?></span>
          </div>
        </div>

        <!-- Chevron - Hidden on mobile -->
        <i data-lucide="chevron-down" class="hidden md:block w-4 h-4 text-gray-500 group-hover:text-indigo-600 transition-colors"></i>
      </button>

      <!-- Dropdown Menu - Mobile Optimized -->
      <div id="userDropdown" class="absolute right-0 top-full mt-2 w-56 sm:w-64 z-50 hidden">
        <div class="bg-white rounded-lg sm:rounded-xl shadow-2xl border border-gray-200 py-1 sm:py-2 transform transition-all duration-200">
          
          <!-- User header in dropdown (visible on all devices) -->
          <div class="px-3 sm:px-4 py-2 sm:py-3 border-b border-gray-100">
            <div class="flex items-center gap-2 sm:gap-3">
              <img src="/public_html/<?php echo htmlspecialchars($profileImage); ?>" 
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
            <a href="/public_html/user/profile.php" 
               class="flex items-center gap-2 sm:gap-3 px-3 sm:px-4 py-2 sm:py-2.5 text-xs sm:text-sm text-gray-700 hover:bg-indigo-50 hover:text-indigo-600 transition-colors group">
              <div class="w-6 h-6 sm:w-8 sm:h-8 bg-gray-100 rounded-lg flex items-center justify-center group-hover:bg-indigo-100 flex-shrink-0">
                <i data-lucide="user" class="w-3 h-3 sm:w-4 sm:h-4 text-gray-600 group-hover:text-indigo-600"></i>
              </div>
              <div class="min-w-0">
                <span class="font-medium">My Profile</span>
                <p class="text-[10px] sm:text-xs text-gray-400 truncate hidden sm:block">View and edit profile</p>
              </div>
            </a>
            
            <a href="/public_html/user/changePassword.php" 
               class="flex items-center gap-2 sm:gap-3 px-3 sm:px-4 py-2 sm:py-2.5 text-xs sm:text-sm text-gray-700 hover:bg-indigo-50 hover:text-indigo-600 transition-colors group">
              <div class="w-6 h-6 sm:w-8 sm:h-8 bg-gray-100 rounded-lg flex items-center justify-center group-hover:bg-indigo-100 flex-shrink-0">
                <i data-lucide="lock" class="w-3 h-3 sm:w-4 sm:h-4 text-gray-600 group-hover:text-indigo-600"></i>
              </div>
              <div class="min-w-0">
                <span class="font-medium">Change Password</span>
                <p class="text-[10px] sm:text-xs text-gray-400 truncate hidden sm:block">Update your password</p>
              </div>
            </a>
            
            <a href="/public_html/user/quick_signin.php" 
               class="flex items-center gap-2 sm:gap-3 px-3 sm:px-4 py-2 sm:py-2.5 text-xs sm:text-sm text-gray-700 hover:bg-indigo-50 hover:text-indigo-600 transition-colors group">
              <div class="w-6 h-6 sm:w-8 sm:h-8 bg-gray-100 rounded-lg flex items-center justify-center group-hover:bg-indigo-100 flex-shrink-0">
                <i data-lucide="log-in" class="w-3 h-3 sm:w-4 sm:h-4 text-gray-600 group-hover:text-indigo-600"></i>
              </div>
              <div class="min-w-0">
                <span class="font-medium">Quick Sign In</span>
                <p class="text-[10px] sm:text-xs text-gray-400 truncate hidden sm:block">Quiz Sign In account</p>
              </div>
            </a>
            
            <a href="/public_html/settings/notificationPreferences.php" 
               class="flex items-center gap-2 sm:gap-3 px-3 sm:px-4 py-2 sm:py-2.5 text-xs sm:text-sm text-gray-700 hover:bg-indigo-50 hover:text-indigo-600 transition-colors group">
              <div class="w-6 h-6 sm:w-8 sm:h-8 bg-gray-100 rounded-lg flex items-center justify-center group-hover:bg-indigo-100 flex-shrink-0">
                <i data-lucide="bell" class="w-3 h-3 sm:w-4 sm:h-4 text-gray-600 group-hover:text-indigo-600"></i>
              </div>
              <div class="min-w-0">
                <span class="font-medium">Notification Pref.</span>
                <p class="text-[10px] sm:text-xs text-gray-400 truncate hidden sm:block">Manage notifications</p>
              </div>
            </a>
            
            <a href="/public_html/user/setting.php" 
               class="flex items-center gap-2 sm:gap-3 px-3 sm:px-4 py-2 sm:py-2.5 text-xs sm:text-sm text-gray-700 hover:bg-indigo-50 hover:text-indigo-600 transition-colors group">
              <div class="w-6 h-6 sm:w-8 sm:h-8 bg-gray-100 rounded-lg flex items-center justify-center group-hover:bg-indigo-100 flex-shrink-0">
                <i data-lucide="settings" class="w-3 h-3 sm:w-4 sm:h-4 text-gray-600 group-hover:text-indigo-600"></i>
              </div>
              <div class="min-w-0">
                <span class="font-medium">Settings</span>
                <p class="text-[10px] sm:text-xs text-gray-400 truncate hidden sm:block">Account preferences</p>
              </div>
            </a>
            
            <?php include 'include/googleTranslate.php'; ?>
          </div>
          
          <!-- Divider -->
          <div class="border-t border-gray-100 my-1"></div>
          
          <!-- Logout -->
          <a href="/public_html/logout.php" 
             class="flex items-center gap-2 sm:gap-3 px-3 sm:px-4 py-2 sm:py-2.5 text-xs sm:text-sm text-red-600 hover:bg-red-50 transition-colors group">
            <div class="w-6 h-6 sm:w-8 sm:h-8 bg-red-50 rounded-lg flex items-center justify-center group-hover:bg-red-100 flex-shrink-0">
              <i data-lucide="log-out" class="w-3 h-3 sm:w-4 sm:h-4 text-red-500"></i>
            </div>
            <div class="min-w-0">
              <span class="font-medium">Logout</span>
              <p class="text-[10px] sm:text-xs text-red-400 truncate hidden sm:block">Sign out of your account</p>
            </div>
          </a>
        </div>
      </div>
    </div>
  </div>
</div>

<!-- Page-level Loading Overlay (used when not in fullscreen) -->
<div id="pageLoadingOverlay" class="fixed inset-0 z-40 hidden bg-white/90">
  <div class="absolute inset-0 flex items-center justify-center">
    <div class="bg-gray-800 px-6 py-5 flex flex-col items-center gap-3 text-sm font-medium text-white rounded-lg relative shadow-xl animate-fade-in">
      <div class="relative">
        <img src="../picture/logo2.png" 
             alt="Company Logo" 
             class="h-12 w-auto object-contain animate-pulse-slow">
        <div class="absolute inset-0 bg-white/20 blur-xl rounded-full -z-10 animate-pulse"></div>
      </div>
      <div class="flex items-center gap-2 mt-1">
        <svg class="animate-spin h-5 w-5 text-white" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
          <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
          <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
        </svg>
        <span>Loading...</span>
      </div>
    </div>
  </div>
</div>

<!-- Fullscreen Entry Overlay (Shows briefly when entering fullscreen) - Mobile Optimized -->
<div id="fullscreenEntryOverlay" class="fixed inset-0 bg-gradient-to-br from-gray-900 to-gray-800 z-50 hidden flex-col items-center justify-center transition-all duration-500 px-4">
  <div class="text-center animate-bounce-in">
    <div class="mb-4 sm:mb-8">
      <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" class="w-16 h-16 sm:w-24 sm:h-24 text-white mx-auto animate-pulse">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" 
              d="M4 8V4m0 0h4M4 4l5 5m11-1V4m0 0h-4m4 0l-5 5M4 16v4m0 0h4m-4 0l5-5m11 5l-5-5m5 5v-4m0 4h-4"></path>
      </svg>
    </div>
    <div class="text-3xl sm:text-6xl font-bold text-white mb-2 sm:mb-4 font-mono" id="overlayClock"></div>
    <p class="text-gray-400 text-base sm:text-xl">Fullscreen Mode</p>
    <p class="text-gray-500 text-xs sm:text-sm mt-2 sm:mt-4">Press ESC to exit</p>
  </div>
</div>
<!-- Fullscreen iframe container for SPA-style navigation -->
<div id="fullscreenFrameContainer" class="fixed inset-0 z-40 hidden bg-white">
  <div id="fullscreenFrameLoader" class="absolute inset-0 flex items-center justify-center">
    <div class="bg-gray-800 px-6 py-5 flex flex-col items-center gap-3 text-sm font-medium text-white rounded-lg relative shadow-xl animate-fade-in">
      <!-- Company Logo with pulse animation -->
      <div class="relative">
        <img src="../picture/logo2.png" 
             alt="Company Logo" 
             class="h-12 w-auto object-contain animate-pulse-slow">
        
        <!-- Optional: Glow effect behind logo -->
        <div class="absolute inset-0 bg-white/20 blur-xl rounded-full -z-10 animate-pulse"></div>
      </div>
      
      <!-- Loading spinner and text -->
      <div class="flex items-center gap-2 mt-1">
        <svg class="animate-spin h-5 w-5 text-white" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
          <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
          <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
        </svg>
        <span>Loading...</span>
      </div>
    </div>
  </div>
  <iframe id="fullscreenFrame" class="w-full h-full border-0" src=""></iframe>
</div>

<!-- Alternative minimalist version with just logo (no spinner) -->
<div id="fullscreenFrameContainer2" class="fixed inset-0 z-40 hidden bg-white">
  <div id="fullscreenFrameLoader2" class="absolute inset-0 flex items-center justify-center">
    <div class="bg-gray-800 px-8 py-6 flex flex-col items-center gap-3 text-white rounded-xl relative shadow-2xl animate-fade-in">
      <!-- Logo with rotating animation -->
      <div class="relative">
        <img src="../picture/logo2.png" 
             alt="Company Logo" 
             class="h-16 w-auto object-contain animate-spin-slow">
        
        <!-- Pulsing rings effect -->
        <div class="absolute inset-0 rounded-full border-2 border-white/30 animate-ping"></div>
        <div class="absolute inset-0 rounded-full border-2 border-white/20 animate-ping animation-delay-300"></div>
      </div>
      
      <!-- Loading text with dots animation -->
      <div class="text-sm font-medium mt-2">
        <span class="inline-flex">
          Loading
          <span class="animate-ellipsis">.</span>
          <span class="animate-ellipsis animation-delay-150">.</span>
          <span class="animate-ellipsis animation-delay-300">.</span>
        </span>
      </div>
    </div>
  </div>
  <iframe id="fullscreenFrame2" class="w-full h-full border-0" src=""></iframe>
</div>

<!-- Add these animation classes to your global CSS or style tag -->
<style>
  @keyframes fade-in {
    from {
      opacity: 0;
      transform: scale(0.95);
    }
    to {
      opacity: 1;
      transform: scale(1);
    }
  }
  
  .animate-fade-in {
    animation: fade-in 0.3s ease-out forwards;
  }
  
  @keyframes pulse-slow {
    0%, 100% {
      opacity: 1;
      transform: scale(1);
    }
    50% {
      opacity: 0.8;
      transform: scale(1.05);
    }
  }
  
  .animate-pulse-slow {
    animation: pulse-slow 2s ease-in-out infinite;
  }
  
  @keyframes spin-slow {
    from { transform: rotate(0deg); }
    to { transform: rotate(360deg); }
  }
  
  .animate-spin-slow {
    animation: spin-slow 8s linear infinite;
  }
  
  @keyframes ellipsis {
    0%, 20% { opacity: 0; transform: translateY(0); }
    50% { opacity: 1; transform: translateY(-2px); }
    80%, 100% { opacity: 0; transform: translateY(0); }
  }
  
  .animate-ellipsis {
    animation: ellipsis 1.4s infinite;
    display: inline-block;
    width: 4px;
    margin-left: 2px;
  }
  
  .animation-delay-150 {
    animation-delay: 150ms;
  }
  
  .animation-delay-300 {
    animation-delay: 300ms;
  }
  
  @keyframes ping {
    75%, 100% {
      transform: scale(2);
      opacity: 0;
    }
  }
  
  .animate-ping {
    animation: ping 1.5s cubic-bezier(0, 0, 0.2, 1) infinite;
  }
</style>

<!-- Render the shortcuts modal -->
<?php renderShortcutsModal(); ?>

<!-- Custom Scrollbar Styles -->
<style>
/* Base responsive styles */
@media (max-width: 640px) {
  #headerContainer {
    padding-left: 0.75rem;
    padding-right: 0.75rem;
  }
  
  #notifDropdown {
    position: fixed;
    top: auto;
    left: 0.5rem;
    right: 0.5rem;
    width: calc(100% - 1rem);
    max-width: none;
    margin-top: 0.5rem;
  }
  
  #userDropdown {
    width: 280px;
    right: 0;
  }
}

/* Ensure touch targets are large enough on mobile */
@media (max-width: 768px) {
  button, a {
    min-height: 40px;
    min-width: 40px;
  }
  
  #notifBell, #userDropdownToggle {
    min-height: 36px;
    min-width: 36px;
  }
}

.custom-scrollbar::-webkit-scrollbar {
  width: 4px;
}

@media (min-width: 640px) {
  .custom-scrollbar::-webkit-scrollbar {
    width: 6px;
  }
}

.custom-scrollbar::-webkit-scrollbar-track {
  background: #374151; /* gray-700 */
  border-radius: 10px;
}

.custom-scrollbar::-webkit-scrollbar-thumb {
  background: #4b5563; /* gray-600 */
  border-radius: 10px;
}

.custom-scrollbar::-webkit-scrollbar-thumb:hover {
  background: #6b7280; /* gray-500 */
}

/* Notification item styling - matching navbar hover effect */
.notification-item {
  transition: all 0.2s ease;
}

.notification-item:hover {
  background-color: #374151; /* gray-700 */
}

/* Keep text colors consistent on hover */
.notification-item:hover .text-gray-900,
.notification-item:hover .text-gray-700,
.notification-item:hover .text-gray-500,
.notification-item:hover .text-gray-400 {
  color: #ffffff; /* white */
}

/* Icon container hover state */
.notification-item:hover .w-8.h-8,
.notification-item:hover .w-10.h-10 {
  background-color: #4b5563 !important; /* gray-600 */
}

/* Icon colors on hover - maintain original colors but brighter */
.notification-item:hover i.text-blue-600 { color: #60a5fa; } /* blue-400 */
.notification-item:hover i.text-amber-600 { color: #fbbf24; } /* amber-400 */
.notification-item:hover i.text-purple-600 { color: #c084fc; } /* purple-400 */
.notification-item:hover i.text-red-600 { color: #f87171; } /* red-400 */
.notification-item:hover i.text-green-600 { color: #4ade80; } /* green-400 */
.notification-item:hover i.text-indigo-600 { color: #818cf8; } /* indigo-400 */
.notification-item:hover i.text-teal-600 { color: #2dd4bf; } /* teal-400 */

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

/* Bounce in animation for fullscreen entry */
@keyframes bounceIn {
  0% {
    opacity: 0;
    transform: scale(0.3);
  }
  50% {
    opacity: 1;
    transform: scale(1.05);
  }
  70% {
    transform: scale(0.9);
  }
  100% {
    transform: scale(1);
  }
}

.animate-bounce-in {
  animation: bounceIn 0.6s ease-out;
}

/* Fade out animation */
@keyframes fadeOut {
  from {
    opacity: 1;
  }
  to {
    opacity: 0;
  }
}

.animate-fade-out {
  animation: fadeOut 0.5s ease-out forwards;
}

/* Prevent body scroll when dropdown is open on mobile */
body.dropdown-open {
  overflow: hidden;
}

/* Fullscreen iframe container styles */
#fullscreenFrameContainer iframe {
  background: white;
}

/* Safe area insets for modern mobile devices */
@supports (padding: max(0px)) {
  #notifDropdown {
    padding-bottom: env(safe-area-inset-bottom, 0);
  }
}
</style>

<script>
// Disable the non-fullscreen page loading overlay (keep fullscreen loaders intact)
const pageLoadingOverlay = document.getElementById('pageLoadingOverlay');
const pageLoaderEnabled = false;

function showPageLoader() {
  if (!pageLoaderEnabled || !pageLoadingOverlay || document.fullscreenElement) return;
  pageLoadingOverlay.classList.remove('hidden');
}

function hidePageLoader() {
  if (!pageLoaderEnabled || !pageLoadingOverlay) return;
  pageLoadingOverlay.classList.add('hidden');
}

if (pageLoaderEnabled) {
  window.addEventListener('pageshow', hidePageLoader);
  window.addEventListener('beforeunload', showPageLoader);
}

// Update clock function
function updateClock() {
  const now = new Date();
  
  // Time
  let hours = now.getHours().toString().padStart(2,'0');
  let minutes = now.getMinutes().toString().padStart(2,'0');
  let seconds = now.getSeconds().toString().padStart(2,'0');
  let timeString = `${hours}:${minutes}:${seconds}`;
  
  // Day + Date
  const days = ["Sunday","Monday","Tuesday","Wednesday","Thursday","Friday","Saturday"];
  const months = ["Jan","Feb","Mar","Apr","May","Jun","Jul","Aug","Sep","Oct","Nov","Dec"];
  
  let dayName = days[now.getDay()];
  let day = now.getDate().toString().padStart(2,'0');
  let month = months[now.getMonth()];
  let year = now.getFullYear();
  
  // Mobile vs Desktop date format
  const isMobile = window.innerWidth < 640;
  let dateString;
  if (isMobile) {
    dateString = `${day}/${month}/${year}`;
  } else {
    dateString = `${dayName}, ${day} ${month} ${year}`;
  }
  
  // Update HTML
  const clockElement = document.getElementById('clock');
  const overlayClockElement = document.getElementById('overlayClock');
  
  if (clockElement) {
    clockElement.textContent = `${dateString} | ${timeString}`;
  }
  
  if (overlayClockElement) {
    overlayClockElement.textContent = `${dateString} | ${timeString}`;
  }
}

setInterval(updateClock, 1000);
updateClock();

// Update clock format on resize
window.addEventListener('resize', updateClock);

// Fullscreen functionality
const fullscreenBtn = document.getElementById('fullscreenBtn');
const fullscreenEntryOverlay = document.getElementById('fullscreenEntryOverlay');
const fullscreenFrameContainer = document.getElementById('fullscreenFrameContainer');
const fullscreenFrame = document.getElementById('fullscreenFrame');
const fullscreenFrameLoader = document.getElementById('fullscreenFrameLoader');
const FULLSCREEN_PREF_KEY = 'hr_prefersFullscreen';
const prefersFullscreenServer = <?php echo $prefersFullscreenFromDb ? 'true' : 'false'; ?>;
let isFullscreen = false;
let overlayTimeout;
let userInitiatedExit = false;
const storedFullscreen = localStorage.getItem(FULLSCREEN_PREF_KEY);
let prefersFullscreen = storedFullscreen === null ? prefersFullscreenServer : storedFullscreen === 'true';
if (storedFullscreen === null && prefersFullscreenServer) {
  localStorage.setItem(FULLSCREEN_PREF_KEY, 'true');
}
let restoreArmed = false;

function setFullscreenPreference(value) {
  prefersFullscreen = value;
  localStorage.setItem(FULLSCREEN_PREF_KEY, value ? 'true' : 'false');
  updateFullscreenPreferenceOnServer(value);
}

async function updateFullscreenPreferenceOnServer(value) {
  try {
    await fetch('/public_html/include/updateFullscreenPref.php', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json'
      },
      body: JSON.stringify({ fullscreen: value ? 1 : 0 })
    });
  } catch (err) {
    console.error('Unable to update fullscreen preference on server', err);
  }
}

function armGestureRestore() {
  // Requesting fullscreen must follow a gesture; listen for the next one.
  if (restoreArmed) return;
  restoreArmed = true;
  const gestureRestore = () => {
    restoreArmed = false;
    attemptRestoreFullscreen(true);
  };
  document.addEventListener('pointerdown', gestureRestore, { once: true });
  document.addEventListener('keydown', gestureRestore, { once: true });
}

function attemptRestoreFullscreen(fromGesture = false) {
  if (!prefersFullscreen || document.fullscreenElement) {
    return;
  }
  // Skip automatic calls without a gesture to avoid browser warnings.
  if (!fromGesture) {
    armGestureRestore();
    return;
  }
  document.documentElement.requestFullscreen().then(() => {
    isFullscreen = true;
  }).catch(() => {
    // If the gesture failed (unlikely), arm the next gesture automatically.
    armGestureRestore();
  });
}

function shouldHandleLink(anchor) {
  if (!anchor || !anchor.href) return false;
  const href = anchor.getAttribute('href');
  if (!href || href.startsWith('#') || href.startsWith('mailto:') || href.startsWith('tel:') || href.startsWith('javascript:')) return false;
  if (anchor.target && anchor.target !== '_self') return false;
  if (anchor.hasAttribute('download') || anchor.getAttribute('rel') === 'external') return false;
  const url = new URL(href, window.location.href);
  if (url.origin !== window.location.origin) return false;
  // Skip logout so it can tear down fullscreen cleanly
  if (url.pathname.includes('logout.php')) return false;
  return url.pathname.endsWith('.php') || url.pathname.endsWith('/');
}

function shouldHandlePageLink(anchor) {
  if (!anchor || !anchor.href) return false;
  const href = anchor.getAttribute('href');
  if (!href || href.startsWith('#') || href.startsWith('mailto:') || href.startsWith('tel:') || href.startsWith('javascript:')) return false;
  if (anchor.target && anchor.target !== '_self') return false;
  if (anchor.hasAttribute('download') || anchor.getAttribute('rel') === 'external') return false;
  const url = new URL(href, window.location.href);
  if (url.origin !== window.location.origin) return false;
  return url.pathname.endsWith('.php') || url.pathname.endsWith('/');
}

function openFullscreenFrame(url) {
  if (!fullscreenFrameContainer || !fullscreenFrame) return;
  if (!prefersFullscreen && !document.fullscreenElement) return;
  fullscreenFrameLoader.classList.remove('hidden');
  fullscreenFrameContainer.classList.remove('hidden');
  fullscreenFrame.src = url;
}

function closeFullscreenFrame() {
  if (fullscreenFrameContainer) {
    fullscreenFrameContainer.classList.add('hidden');
  }
  if (fullscreenFrame) {
    fullscreenFrame.src = '';
  }
}

function hideFullscreenUI() {
  // Ensure overlays and iframe containers are hidden even if the browser exits fullscreen unexpectedly (e.g., ESC).
  if (overlayTimeout) {
    clearTimeout(overlayTimeout);
    overlayTimeout = null;
  }
  if (fullscreenEntryOverlay) {
    fullscreenEntryOverlay.classList.add('hidden');
    fullscreenEntryOverlay.classList.remove('flex', 'animate-fade-out');
  }
  closeFullscreenFrame();
}

if (fullscreenFrame) {
  fullscreenFrame.addEventListener('load', () => {
    if (fullscreenFrameLoader) {
      fullscreenFrameLoader.classList.add('hidden');
    }
  });
}

function toggleFullscreen() {
  if (!document.fullscreenElement) {
    // Enter fullscreen
    document.documentElement.requestFullscreen().then(() => {
      isFullscreen = true;
      setFullscreenPreference(true);
      
      // Show entry overlay
      if (fullscreenEntryOverlay) {
        fullscreenEntryOverlay.classList.remove('hidden');
        fullscreenEntryOverlay.classList.add('flex');
        
        // Clear any existing timeout
        if (overlayTimeout) {
          clearTimeout(overlayTimeout);
        }
        
        // Hide overlay after 2 seconds with fade out
        overlayTimeout = setTimeout(() => {
          fullscreenEntryOverlay.classList.add('animate-fade-out');
          setTimeout(() => {
            fullscreenEntryOverlay.classList.add('hidden');
            fullscreenEntryOverlay.classList.remove('flex', 'animate-fade-out');
          }, 500);
        }, 2000);
      }
    }).catch(err => {
      console.error(`Error attempting to enable full-screen mode: ${err.message}`);
    });
  } else {
    // Exit fullscreen
    userInitiatedExit = true;
    setFullscreenPreference(false);
    hideFullscreenUI();
    document.exitFullscreen();
    isFullscreen = false;
  }
}

if (fullscreenBtn) {
  fullscreenBtn.addEventListener('click', toggleFullscreen);
}

document.addEventListener('fullscreenchange', () => {
  isFullscreen = !!document.fullscreenElement;
  if (!isFullscreen) {
    hideFullscreenUI();
    // Treat any exit as intentional so the page doesn't bounce back into fullscreen on the next click
    if (prefersFullscreen) {
      setFullscreenPreference(false);
    }
    restoreArmed = false;
    userInitiatedExit = false;
  }
});

document.addEventListener('keydown', (e) => {
  if (e.key === 'Escape' && isFullscreen) {
    userInitiatedExit = true;
    document.exitFullscreen();
  }
});

// User dropdown toggle
document.addEventListener("DOMContentLoaded", function() {
  const userDropdownToggle = document.getElementById("userDropdownToggle");
  const userDropdown = document.getElementById("userDropdown");
  
  if(userDropdownToggle && userDropdown) {
    userDropdownToggle.addEventListener("click", function(event) {
      event.stopPropagation();
      userDropdown.classList.toggle("hidden");
      
      // Prevent body scroll on mobile when dropdown is open
      if (window.innerWidth < 640) {
        if (!userDropdown.classList.contains('hidden')) {
          document.body.classList.add('dropdown-open');
        } else {
          document.body.classList.remove('dropdown-open');
        }
      }
    });
    
    document.addEventListener("click", function(event) {
      if (!userDropdown.contains(event.target) && !userDropdownToggle.contains(event.target)) {
        userDropdown.classList.add("hidden");
        document.body.classList.remove('dropdown-open');
      }
    });
  }
  
  // Load notifications
  loadNotifications();
  
  // Refresh every 30 seconds
  setInterval(loadNotifications, 30000);
  
  // Handle orientation change
  window.addEventListener('orientationchange', function() {
    updateClock();
  });
  
  // Try to restore fullscreen automatically if previously preferred
  if (prefersFullscreen && !document.fullscreenElement) {
    armGestureRestore();
  }
});

// Intercept link clicks to keep fullscreen alive by loading target into iframe
function handleFullscreenNavigation(e) {
  if (!document.fullscreenElement) return;
  if (e.defaultPrevented || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
  const anchor = e.target.closest ? e.target.closest('a') : null;
  if (!anchor || !shouldHandleLink(anchor)) return;
  e.preventDefault();
  openFullscreenFrame(anchor.href);
}

document.addEventListener('click', handleFullscreenNavigation, true);

function handlePageNavigationLoader(e) {
  if (document.fullscreenElement) return;
  if (e.defaultPrevented || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
  const anchor = e.target.closest ? e.target.closest('a') : null;
  if (!anchor || !shouldHandlePageLink(anchor)) return;
  showPageLoader();
}

document.addEventListener('click', handlePageNavigationLoader, true);
document.addEventListener('submit', () => {
  if (!document.fullscreenElement) showPageLoader();
}, true);

// Notification functions
const notifBell = document.getElementById('notifBell');
const notifDropdown = document.getElementById('notifDropdown');
const notifList = document.getElementById('notifList');
const notifCount = document.getElementById('notifCount');
const notifPing = document.getElementById('notifPing');
const notifDropdownCount = document.getElementById('notifDropdownCount');
const emptyState = document.getElementById('emptyState');

// Toggle notification dropdown
if (notifBell) {
  notifBell.addEventListener('click', (e) => {
    e.stopPropagation();
    const isHidden = notifDropdown.classList.contains('hidden');
    
    if (isHidden) {
      notifDropdown.classList.remove('hidden');
      setTimeout(() => {
        notifDropdown.classList.remove('scale-95', 'opacity-0');
        notifDropdown.classList.add('scale-100', 'opacity-100');
      }, 10);
      
      // Prevent body scroll on mobile
      if (window.innerWidth < 640) {
        document.body.classList.add('dropdown-open');
      }
      
      // Add bell shake animation
      const bellIcon = notifBell.querySelector('svg');
      if (bellIcon) {
        bellIcon.classList.add('bell-shake');
        setTimeout(() => {
          bellIcon.classList.remove('bell-shake');
        }, 500);
      }
    } else {
      notifDropdown.classList.remove('scale-100', 'opacity-100');
      notifDropdown.classList.add('scale-95', 'opacity-0');
      setTimeout(() => {
        notifDropdown.classList.add('hidden');
        document.body.classList.remove('dropdown-open');
      }, 200);
    }
  });
}

// Close dropdown when clicking outside
document.addEventListener('click', (e) => {
  if (notifBell && notifDropdown && !notifBell.contains(e.target) && !notifDropdown.contains(e.target)) {
    notifDropdown.classList.remove('scale-100', 'opacity-100');
    notifDropdown.classList.add('scale-95', 'opacity-0');
    setTimeout(() => {
      notifDropdown.classList.add('hidden');
      document.body.classList.remove('dropdown-open');
    }, 200);
  }
});

// Load notifications
async function loadNotifications() {
  try {
    const res = await fetch('/public_html/include/getNotifications.php');
    const data = await res.json();
    
    if (notifList) {
      notifList.innerHTML = '';
    }
    
    let unreadCount = 0;
    
    if (data.length === 0) {
      if (emptyState) emptyState.style.display = 'block';
      if (notifDropdownCount) notifDropdownCount.textContent = '0';
    } else {
      if (emptyState) emptyState.style.display = 'none';
      
      const getNotificationIcon = (notif) => {
        const sourceTable = String(notif.source_table || '').toLowerCase();
        const icons = {
          'employee_schedules': { icon: 'calendar', bg: 'bg-blue-100', color: 'text-blue-600' },
          'employee_shift_requests': { icon: 'file-text', bg: 'bg-amber-100', color: 'text-amber-600' },
          'claims': { icon: 'folder', bg: 'bg-purple-100', color: 'text-purple-600' },
          'attendance_anomalies': { icon: 'alert-triangle', bg: 'bg-red-100', color: 'text-red-600' },
          'timesheet': { icon: 'clock', bg: 'bg-green-100', color: 'text-green-600' },
          'leave_requests': { icon: 'calendar', bg: 'bg-indigo-100', color: 'text-indigo-600' },
          'employee_leave_balance': { icon: 'scale', bg: 'bg-teal-100', color: 'text-teal-600' }
        };
        return icons[sourceTable] || { icon: 'bell', bg: 'bg-gray-100', color: 'text-gray-600' };
      };
      
      const timeAgo = (dateString) => {
        const date = new Date(dateString);
        const now = new Date();
        const diffMs = now - date;
        const diffMins = Math.floor(diffMs / 60000);
        const diffHours = Math.floor(diffMs / 3600000);
        const diffDays = Math.floor(diffMs / 86400000);
        
        if (diffMins < 1) return 'Just now';
        if (diffMins < 60) return `${diffMins}m ago`;
        if (diffHours < 24) return `${diffHours}h ago`;
        if (diffDays < 7) return `${diffDays}d ago`;
        return date.toLocaleDateString();
      };
      
      data.forEach(notif => {
        if (notif.is_read == 0) unreadCount++;
        const iconMeta = getNotificationIcon(notif);
        
        const notifItem = document.createElement('div');
        notifItem.className = `notification-item px-3 sm:px-4 py-2 sm:py-3 cursor-pointer transition-all duration-200 ${notif.is_read == 0 ? 'bg-gray-700/30' : ''}`;
        
        notifItem.innerHTML = `
          <div class="flex items-start space-x-2 sm:space-x-3">
            <div class="flex-shrink-0">
              <div class="w-8 h-8 sm:w-10 sm:h-10 ${iconMeta.bg} rounded-lg flex items-center justify-center">
                <i data-lucide="${iconMeta.icon}" class="w-4 h-4 sm:w-5 sm:h-5 ${iconMeta.color}"></i>
              </div>
            </div>
            <div class="flex-1 min-w-0">
              <div class="flex items-start justify-between">
                <div>
                  <p class="text-xs sm:text-sm font-semibold ${notif.is_read == 0 ? 'text-white' : 'text-gray-300'} truncate max-w-[150px] sm:max-w-full">${notif.title}</p>
                  <p class="text-[10px] sm:text-xs text-gray-400 mt-0.5 sm:mt-1 line-clamp-2">${notif.message}</p>
                </div>
                ${notif.is_read == 0 ? 
                  '<span class="inline-flex items-center px-1.5 sm:px-2 py-0.5 sm:py-1 rounded-md text-[10px] sm:text-xs font-medium bg-blue-500/20 text-blue-400 ml-1 sm:ml-2">New</span>' : 
                  ''
                }
              </div>
              <div class="flex items-center justify-between mt-1 sm:mt-2">
                <span class="text-[10px] sm:text-xs text-gray-500">${timeAgo(notif.created_at)}</span>
                <button onclick="event.stopPropagation(); markAsRead('${notif.notification_id}')" class="text-[10px] sm:text-xs text-blue-400 hover:text-blue-300 font-medium transition-colors">
                  Mark read
                </button>
              </div>
            </div>
          </div>
        `;
        
        notifItem.onclick = (e) => {
          if (!e.target.closest('button')) {
            markAsRead(notif.notification_id);
            
            // Redirect based on source table
            const sourceTable = String(notif.source_table || '').toLowerCase();
            const recipientRole = String(notif.recipient_role || '').toLowerCase();
            
            let redirectUrl = '';
            switch(sourceTable) {
              case 'leave_requests':
                redirectUrl = `/public_html/leave/assignLeave.php?id=${notif.source_id}`;
                break;
              case 'employee_shift_requests':
                redirectUrl = `/public_html/shift/reqShift.php?id=${notif.source_id}`;
                break;
              case 'claims':
                redirectUrl = `/public_html/claims/claims.php?id=${notif.source_id}`;
                break;
              case 'timesheet':
                redirectUrl = `/public_html/timesheet/timesheet.php?id=${notif.source_id}`;
                break;
              case 'employee_schedules':
                redirectUrl = `/public_html/shift/assignShift.php?id=${notif.source_id}`;
                break;
              case 'attendance_anomalies':
                redirectUrl = `/public_html/timeAndattendance/timeAnomaly.php?id=${notif.source_id}`;
                break;
              case 'employee_leave_balance':
                redirectUrl = recipientRole === 'employee'
                  ? `/public_html/leave/employeeLeaveBalance.php`
                  : `/public_html/leave/leaveBalance.php`;
                break;
              default:
                return;
            }
            
            showPageLoader();
            window.location.href = redirectUrl;
          }
        };
        
        if (notifList) {
          notifList.appendChild(notifItem);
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
    
  } catch (err) {
    console.error('Error loading notifications:', err);
  }
}

function updateNotificationBadge(count) {
  if (!notifCount || !notifPing) return;
  
  notifCount.textContent = count > 99 ? '99+' : count;
  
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
    const res = await fetch('/public_html/include/markAsRead.php', {
      method: 'POST',
      headers: {'Content-Type': 'application/x-www-form-urlencoded'},
      body: `id=${encodeURIComponent(id)}`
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
    const res = await fetch('/public_html/include/markAllAsRead.php', {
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

<script>
(function(){
  const BUTTON_ID = 'pageThemeToggle';
  const LABEL_ID = 'pageThemeToggleLabel';
  const STORAGE_KEY = 'app-shell-theme';
  const toggleBtn = document.getElementById(BUTTON_ID);
  const label = document.getElementById(LABEL_ID);

  const normalize = (value)=> value === 'dark' ? 'dark' : 'light';
  const refreshLabel = (theme)=>{
    if(!label) return;
    label.textContent = theme === 'dark' ? 'Light' : 'Dark';
  };

  const postToggle = ()=>{
    if(window.parent && window.parent !== window){
      window.parent.postMessage({ type:'toggle-theme' }, window.location.origin);
    }
  };

  const stored = ()=>{
    try {
      return localStorage.getItem(STORAGE_KEY);
    } catch {
      return null;
    }
  };

  const apply = (theme)=>{
    refreshLabel(theme);
  };

  if(toggleBtn){
    toggleBtn.addEventListener('click', postToggle);
    apply(normalize(stored() || 'light'));
  }

  window.addEventListener('message',(event)=>{
    if(event.data?.type === 'theme' && typeof event.data.value === 'string'){
      apply(normalize(event.data.value));
    }
  });

  window.addEventListener('storage',(event)=>{
    if(event.key === STORAGE_KEY && event.newValue){
      apply(normalize(event.newValue));
    }
  });
})();
</script>
