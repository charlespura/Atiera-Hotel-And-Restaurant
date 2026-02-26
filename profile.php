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

if (!empty($_SESSION['user_id'])) {
    $userId = $_SESSION['user_id'];
    $employeeId = $_SESSION['employee_id'] ?? null;

    // --- Get user name and role from MAIN DB ---
    $stmt = $mainConn->prepare("
        SELECT u.username, u.reference_image, r.name AS role_name, p.first_name, p.last_name
        FROM users u
        LEFT JOIN user_roles ur ON u.user_id = ur.user_id
        LEFT JOIN roles r ON ur.role_id = r.role_id
        LEFT JOIN user_profiles p ON u.user_id = p.user_id
        WHERE u.user_id = ?
        LIMIT 1
    ");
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
    }
    $stmt->close();

    // --- Get department from EMPLOYEE DB ---
    if (!empty($employeeId)) {
        $deptStmt = $empConn->prepare("
            SELECT d.name AS department_name
            FROM employees e
            LEFT JOIN departments d ON e.department_id = d.department_id
            WHERE e.employee_id = ?
            LIMIT 1
        ");
        $deptStmt->bind_param("s", $employeeId);
        $deptStmt->execute();
        $deptResult = $deptStmt->get_result();
        if ($deptRow = $deptResult->fetch_assoc()) {
            $departmentName = $deptRow['department_name'] ?? "N/A";
        }
        $deptStmt->close();
    }
}
?>




<?php include '../loader.php'; ?>
<!-- Right: User Info -->


<div class="relative flex items-center gap-2 mt-4" id="headerContainer">

  <!-- Clock + SVG -->
  <div class="flex items-center gap-2">
    <span id="clock" class="text-sm text-gray-600 font-mono"></span>

    <!-- Zoomable SVG with tooltip (hover only on SVG) -->
    <div class="relative group">
      <svg id="clockIcon" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" 
           class="w-6 h-6 text-gray-600 cursor-pointer transition-transform duration-200 hover:scale-110">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" 
              d="M4 8V4m0 0h4M4 4l5 5m11-1V4m0 0h-4m4 0l-5 5M4 16v4m0 0h4m-4 0l5-5m11 5l-5-5m5 5v-4m0 4h-4"></path>
      </svg>

      <!-- Tooltip only shows when hovering the SVG -->
        <span class="absolute bottom-full left-1/2 transform -translate-x-2/4 mb-2 bg-gray-800 text-white text-xs px-2 py-1 rounded opacity-0 group-hover:opacity-100 transition-opacity duration-200 whitespace-nowrap z-40 pointer-events-none">
    Toggle Fullscreen
      </span>
    </div>
  </div>
<!-- Enhanced Notification Bell - Fully Responsive -->
<div class="relative">
  <button id="notifBell" class="relative p-1.5 sm:p-2 focus:outline-none transition-all duration-200 hover:bg-gray-100 rounded-full group">
    <div class="relative">
      <!-- Bell Icon with subtle animation -->
      <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5 sm:w-6 sm:h-6 text-gray-600 group-hover:text-gray-800 transition-all duration-300 group-hover:scale-110" fill="none" viewBox="0 0 24 24" stroke="currentColor">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6 6 0 10-12 0v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/>
      </svg>
      
      <!-- Notification count badge -->
      <span id="notifCount" class="absolute -top-1.5 -right-1.5 sm:-top-2 sm:-right-2 bg-gradient-to-r from-red-500 to-red-600 text-white text-[10px] sm:text-xs rounded-full min-w-[18px] sm:min-w-[20px] h-4 sm:h-5 px-1 flex items-center justify-center font-bold shadow-lg transform transition-all duration-300 scale-0 opacity-0 z-10">0</span>
      
      <!-- Ping animation -->
      <span id="notifPing" class="absolute -top-1.5 -right-1.5 sm:-top-2 sm:-right-2 w-4 h-4 sm:w-5 sm:h-5 opacity-0">
        <span class="absolute inset-0 rounded-full bg-red-400 animate-ping opacity-75"></span>
      </span>
    </div>
    
    <!-- Tooltip - Hidden on mobile, visible on desktop -->
   <span class="absolute bottom-full left-1/2 transform -translate-x-2/4 mb-2 bg-gray-800 text-white text-xs px-2 py-1 rounded opacity-0 group-hover:opacity-100 transition-opacity duration-200 whitespace-nowrap z-40 pointer-events-none">
      View Notifications
      </span>
  </button>

  <!-- Enhanced Dropdown - Responsive -->
  <div id="notifDropdown" class="fixed sm:absolute left-4 right-4 sm:left-auto sm:right-0 mx-auto sm:mx-0 mt-2 w-auto sm:w-96 bg-white shadow-xl rounded-lg border border-gray-200 hidden z-30 transform origin-top-right transition-all duration-200 scale-95 opacity-0" style="top: 60px; sm:top: auto; max-width: 400px;">
    
    <!-- Dropdown header -->
    <div class="bg-gray-800 px-3 sm:px-4 py-2.5 sm:py-3 rounded-t-lg">
      <div class="flex items-center justify-between">
        <div class="flex items-center space-x-2">
          <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 sm:w-5 sm:h-5 text-white" fill="none" viewBox="0 0 24 24" stroke="currentColor">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6 6 0 10-12 0v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/>
          </svg>
          <h3 class="font-semibold text-white text-sm sm:text-base">Notifications</h3>
        </div>
        <span id="notifDropdownCount" class="bg-gray-700 text-white text-[10px] sm:text-xs px-1.5 sm:px-2 py-0.5 sm:py-1 rounded-full font-medium">0</span>
      </div>
    </div>

    <!-- Notification list -->
    <div class="max-h-[70vh] sm:max-h-96 overflow-y-auto">
      <div id="notifList" class="divide-y divide-gray-100">
        <!-- Empty state -->
        <div class="px-3 sm:px-4 py-4 sm:py-6 text-center" id="emptyState">
          <div class="mx-auto w-10 h-10 sm:w-12 sm:h-12 bg-gray-100 rounded-full flex items-center justify-center mb-2 sm:mb-3">
            <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5 sm:w-6 sm:h-6 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6 6 0 10-12 0v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/>
            </svg>
          </div>
          <p class="text-gray-500 text-xs sm:text-sm">No notifications yet</p>
        </div>
      </div>
    </div>

    <!-- Dropdown footer -->
    <div class="bg-gray-50 px-3 sm:px-4 py-2.5 sm:py-3 rounded-b-lg border-t border-gray-200">
      <button id="markAllReadBtn" onclick="markAllAsRead()" class="text-xs sm:text-sm text-gray-600 hover:text-gray-800 hover:underline underline-offset-2 transition-colors flex items-center space-x-1 w-full justify-center sm:justify-start">
        <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5 sm:w-4 sm:h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
        </svg>
        <span>Mark all as read</span>
      </button>
      <a href="/public_html/settings/viewNotification.php" class="mt-2 text-xs sm:text-sm text-gray-600 hover:text-gray-800 hover:underline underline-offset-2 transition-colors flex items-center space-x-1 w-full justify-center sm:justify-start">
        <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5 sm:w-4 sm:h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14 3H5a2 2 0 00-2 2v14a2 2 0 002 2h14a2 2 0 002-2V10l-7-7z"/>
        </svg>
        <span>View all notifications</span>
      </a>
    </div>
  </div>
</div>

<!-- Optional: Add overlay for mobile to close dropdown when clicking outside -->
<div id="dropdownOverlay" class="fixed inset-0 bg-black bg-opacity-50 z-20 hidden sm:hidden" onclick="closeNotificationDropdown()"></div>
<script>
// Wait for DOM to be fully loaded
document.addEventListener('DOMContentLoaded', function() {
  
  const notifBell = document.getElementById('notifBell');
  const notifDropdown = document.getElementById('notifDropdown');
  const notifList = document.getElementById('notifList');
  const notifCount = document.getElementById('notifCount');
  const notifPing = document.getElementById('notifPing');
  const notifDropdownCount = document.getElementById('notifDropdownCount');
  const emptyState = document.getElementById('emptyState');
  const markAllReadBtn = document.getElementById('markAllReadBtn');

  // Toggle dropdown with animation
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
      } else {
        notifDropdown.classList.remove('scale-100', 'opacity-100');
        notifDropdown.classList.add('scale-95', 'opacity-0');
        setTimeout(() => {
          notifDropdown.classList.add('hidden');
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
      }, 200);
    }
  });

  // Load notifications
  async function loadNotifications() {
    try {
      const res = await fetch('/public_html/include/getNotifications.php');
      const data = await res.json();

      notifList.innerHTML = '';
      let unreadCount = 0;

      if (data.length === 0) {
        emptyState.style.display = 'block';
        notifDropdownCount.textContent = '0';
      } else {
        emptyState.style.display = 'none';
        
        data.forEach(notif => {
          if (notif.is_read == 0) unreadCount++;

          const notifItem = document.createElement('div');
          notifItem.className = `px-4 py-3 hover:bg-gray-50 cursor-pointer transition-colors duration-150 ${notif.is_read == 0 ? 'bg-blue-50 border-l-4 border-blue-500' : 'border-l-4 border-transparent'}`;
          
          // Time format helper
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
            return `${diffDays}d ago`;
          };

          notifItem.innerHTML = `
            <div class="flex items-start space-x-3">
              <div class="flex-shrink-0">
                <div class="w-8 h-8 rounded-full flex items-center justify-center ${notif.is_read == 0 ? 'bg-blue-100 text-blue-600' : 'bg-gray-100 text-gray-600'}">
                  ${notif.is_read == 0 ? 
                    '<svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>' :
                    '<svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>'
                  }
                </div>
              </div>
              <div class="flex-1 min-w-0">
                <div class="text-sm font-medium ${notif.is_read == 0 ? 'text-gray-900' : 'text-gray-700'} truncate">${notif.title}</div>
                <p class="text-xs text-gray-600 mt-1 line-clamp-2">${notif.message}</p>
                <div class="flex items-center justify-between mt-2">
                  <span class="text-xs ${notif.is_read == 0 ? 'text-blue-600 font-medium' : 'text-gray-500'}">${timeAgo(notif.created_at)}</span>
                  ${notif.is_read == 0 ? 
                    '<span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-blue-100 text-blue-800">New</span>' : 
                    ''
                  }
                </div>
              </div>
            </div>
          `;

          // Make the notification clickable and redirect
          notifItem.onclick = () => {
            markAsRead(notif.notification_id);

            // Redirect based on source table with ID parameter
            let redirectUrl = '';
            
            const sourceTable = String(notif.source_table || '').toLowerCase();
            const recipientRole = String(notif.recipient_role || '').toLowerCase();

            switch(sourceTable) {
              case 'leave_requests':
                redirectUrl = `/public_html/leave/assignLeave.php?id=${notif.source_id}`;
                break;
              case 'employee_shift_requests':
                redirectUrl = `/public_html/shift/reqShift.php?id=${notif.source_id}`;
                break;
              case 'claims':
                redirectUrl = `/public_html/claims/viewAssignClaim.php?id=${notif.source_id}`;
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
                console.warn('No redirect defined for source_table:', notif.source_table);
                return;
            }
            
            window.location.href = redirectUrl;
          };

          notifList.appendChild(notifItem);
        });

        notifDropdownCount.textContent = unreadCount;
      }

      // Update notification count badge
      updateNotificationBadge(unreadCount);

    } catch (err) {
      console.error('Error loading notifications:', err);
    }
  }

  // Function to update the notification badge with actual count
  function updateNotificationBadge(count) {
    if (!notifCount || !notifPing) return;
    
    notifCount.textContent = count;
    
    if (count > 0) {
      notifCount.classList.remove('scale-0', 'opacity-0');
      notifCount.classList.add('scale-100', 'opacity-100');
      
      if (count >= 10) {
        notifCount.style.minWidth = '24px';
        notifCount.style.padding = '0 4px';
      } else {
        notifCount.style.minWidth = '20px';
        notifCount.style.padding = '0';
      }
      
      if (count > 99) {
        notifCount.textContent = '99+';
        notifCount.style.minWidth = '32px';
      }
      
      notifPing.classList.remove('opacity-0');
    } else {
      notifCount.classList.add('scale-0', 'opacity-0');
      notifPing.classList.add('opacity-0');
    }
    
    notifCount.style.display = 'flex';
  }

  // Mark as read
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

  // Mark all as read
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
        }
      } catch (parseError) {
        console.error('Failed to parse JSON response:', text);
      }
      
    } catch(err) {
      console.error('Error marking all as read:', err);
    }
  };

  // Also attach click event directly to the button
  if (markAllReadBtn) {
    markAllReadBtn.addEventListener('click', function(e) {
      e.preventDefault();
      e.stopPropagation();
      window.markAllAsRead();
    });
  }

  // Initial load
  loadNotifications();

  // Refresh every 30 seconds
  setInterval(loadNotifications, 30000);
});
</script>
<!-- Parent container - add this wrapper if not already present -->
<div class="relative inline-block">
  <!-- User Dropdown Toggle -->
  <button id="userDropdownToggle" class="flex items-center gap-2 md:gap-3 focus:outline-none">
    <img src="/public_html/<?php echo htmlspecialchars($profileImage); ?>" 
         alt="profile picture" 
         class="w-8 h-8 rounded-full border object-cover" />

    <!-- Hide name/role on small screens -->
    <div class="hidden sm:flex flex-col items-start">
      <span class="text-sm text-gray-800 font-medium"><?php echo htmlspecialchars($fullName); ?></span>
      <span class="text-xs text-gray-500"><?php echo htmlspecialchars($roleName); ?></span>
      <span class="text-xs text-gray-500 font-semibold">Department: <?php echo htmlspecialchars($departmentName); ?></span>
    </div>

    <i data-lucide="chevron-down" class="w-4 h-4 text-gray-600 shrink-0"></i>
  </button>

  <!-- Dropdown - Fixed positioning to prevent layout shifts -->
  <div id="userDropdown" class="absolute right-0 top-full mt-2 w-56 z-50 hidden">
    <div class="bg-white rounded-lg shadow-lg border border-gray-100 py-1">
      <!-- Dropdown items here... -->
      <a href="/public_html/user/createUser.php" 
         class="flex items-center gap-3 px-4 py-2.5 text-sm text-gray-700 hover:bg-gray-50 transition-colors <?php echo ($currentPage == '/user/createUser.php') ? 'bg-gray-100 text-gray-900' : ''; ?>">
        <i data-lucide="user" class="w-4 h-4 text-gray-500"></i>
        <span>Profile</span>
      </a>
      
      <a href="/public_html/user/changePassword.php" 
         class="flex items-center gap-3 px-4 py-2.5 text-sm text-gray-700 hover:bg-gray-50 transition-colors">
        <i data-lucide="lock" class="w-4 h-4 text-gray-500"></i>
        <span>Change Password</span>
      </a>
      
      <a href="/public_html/user/quick_signin.php" 
         class="flex items-center gap-3 px-4 py-2.5 text-sm text-gray-700 hover:bg-gray-50 transition-colors">
        <i data-lucide="log-in" class="w-4 h-4 text-gray-500"></i>
        <span>Quick Sign In</span>
      </a>
      
      <a href="/public_html/settings/notificationPreferences.php" 
         class="flex items-center gap-3 px-4 py-2.5 text-sm text-gray-700 hover:bg-gray-50 transition-colors">
        <i data-lucide="bell" class="w-4 h-4 text-gray-500"></i>
        <span>Notification Pref.</span>
      </a>
      
      <a href="/public_html/user/setting.php" 
         class="flex items-center gap-3 px-4 py-2.5 text-sm text-gray-700 hover:bg-gray-50 transition-colors">
        <i data-lucide="settings" class="w-4 h-4 text-gray-500"></i>
        <span>Settings</span>
      </a>
      
      <?php include 'include/googleTranslate.php'; ?>
      
      <!-- Divider before logout -->
      <div class="border-t border-gray-100 my-1"></div>
      
      <a href="/public_html/logout.php" 
         class="flex items-center gap-3 px-4 py-2.5 text-sm text-red-500 hover:bg-red-50 hover:text-red-600 transition-colors">
        <i data-lucide="log-out" class="w-4 h-4"></i>
        <span>Logout</span>
      </a>
    </div>
  </div>
</div>
</div>

<!-- Fullscreen Overlay -->
<div id="fullscreenOverlay" class="fixed inset-0 bg-white z-50 hidden flex flex-col items-center justify-center transition-all duration-300 p-4 sm:p-0">
  <div class="flex flex-col sm:flex-row items-center gap-4 sm:gap-6 text-2xl sm:text-4xl font-bold" id="overlayContent">
    <span id="overlayClock"></span>
    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" class="w-16 h-16 text-gray-800">
      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" 
            d="M4 8V4m0 0h4M4 4l5 5m11-1V4m0 0h-4m4 0l-5 5M4 16v4m0 0h4m-4 0l5-5m11 5l-5-5m5 5v-4m0 4h-4"></path>
    </svg>
  </div>
</div>


<script>function updateClock() {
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
  let dateString = `${dayName}, ${day} ${month} ${year}`;

  // Update HTML
  document.getElementById('clock').textContent = `${dateString} | ${timeString}`;
  document.getElementById('overlayClock').textContent = `${dateString} | ${timeString}`;
}

setInterval(updateClock, 1000);
updateClock();


// Fullscreen toggle
const clockIcon = document.getElementById("clockIcon");
let isFullscreen = false;

clockIcon.addEventListener("click", () => {
  if (!document.fullscreenElement) {
    document.documentElement.requestFullscreen().catch(err => {
      console.error(`Error attempting to enable full-screen mode: ${err.message}`);
    });
    isFullscreen = true;
  } else {
    document.exitFullscreen();
    isFullscreen = false;
  }
});

// Listen for fullscreen changes
document.addEventListener('fullscreenchange', () => {
  isFullscreen = !!document.fullscreenElement;
});

// Handle dropdown clicks without exiting fullscreen
document.addEventListener("DOMContentLoaded", function () {
    const userDropdownToggle = document.getElementById("userDropdownToggle");
    const userDropdown = document.getElementById("userDropdown");
    const dropdownLinks = userDropdown.querySelectorAll('a');

    if(userDropdownToggle && userDropdown) {
        userDropdownToggle.addEventListener("click", function (event) {
            event.stopPropagation();
            userDropdown.classList.toggle("hidden");
        });

        // Close dropdown when clicking outside
        document.addEventListener("click", function (event) {
            if (!userDropdown.contains(event.target) && !userDropdownToggle.contains(event.target)) {
                userDropdown.classList.add("hidden");
            }
        });
        
        // Handle dropdown link clicks
        dropdownLinks.forEach(link => {
            link.addEventListener('click', function(e) {
                // For logout, allow normal behavior
                if (this.href.includes('logout.php')) {
                    return true;
                }
                
                // For other links, prevent default and handle with AJAX
                e.preventDefault();
                
                // Close dropdown
                userDropdown.classList.add("hidden");
                
                // If in fullscreen, load content via AJAX instead of navigating
                if (isFullscreen) {
                    loadContent(this.href);
                } else {
                    // Not in fullscreen, normal navigation
                    window.location.href = this.href;
                }
            });
        });
    }
});

// Function to load content via AJAX
function loadContent(url) {
    fetch(url)
        .then(response => response.text())
        .then(html => {
            // This would need to be customized based on your page structure
            // For demonstration, we're just updating the main content area
            const parser = new DOMParser();
            const doc = parser.parseFromString(html, 'text/html');
            const newContent = doc.querySelector('main') || doc.body;
            
            // Update the page content without reloading
            document.querySelector('main').innerHTML = newContent.innerHTML;
            
            // Update the page title
            document.title = doc.title;
            
            // Update browser history
            window.history.pushState({}, '', url);
            
            // Reinitialize any necessary scripts
            initializePageScripts();
        })
        .catch(err => {
            console.error('Failed to load page: ', err);
        });
}

// Function to reinitialize scripts after AJAX load
function initializePageScripts() {
    // Reinitialize any scripts that need to run after content load
    // This will depend on your specific page functionality
}

// Handle browser back/forward buttons
window.addEventListener('popstate', function(event) {
    if (isFullscreen) {
        loadContent(window.location.href);
    }
});
document.body.classList.toggle('dark');

</script>
