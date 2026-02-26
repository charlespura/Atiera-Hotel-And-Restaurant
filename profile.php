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

<!-- Header Container -->
<div class="relative flex items-center gap-4 mt-4 px-4" id="headerContainer">
  
  <!-- Left: Clock + SVG -->
  <div class="flex items-center gap-3">
    <div class="bg-gray-100 px-3 py-1.5 rounded-lg shadow-sm">
      <span id="clock" class="text-sm text-gray-700 font-mono font-medium"></span>
    </div>
    
    <!-- Zoomable SVG with tooltip -->
    <div class="relative group">
      <button id="fullscreenBtn" class="p-2 hover:bg-gray-100 rounded-lg transition-all duration-200 focus:outline-none focus:ring-2 focus:ring-gray-300">
        <svg id="clockIcon" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" 
             class="w-5 h-5 text-gray-600 transition-transform duration-200 group-hover:scale-110">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" 
                d="M4 8V4m0 0h4M4 4l5 5m11-1V4m0 0h-4m4 0l-5 5M4 16v4m0 0h4m-4 0l5-5m11 5l-5-5m5 5v-4m0 4h-4"></path>
        </svg>
      </button>
      <span class="absolute bottom-full left-1/2 transform -translate-x-1/2 mb-2 bg-gray-900 text-white text-xs px-2 py-1 rounded-md opacity-0 group-hover:opacity-100 transition-opacity duration-200 whitespace-nowrap z-50 shadow-lg">
        Toggle Fullscreen
      </span>
    </div>
  </div>
  
  <!-- Spacer -->
  <div class="flex-1"></div>
  
  <!-- Right: Notifications + Profile -->
  <div class="flex items-center gap-2">
    
    <!-- Enhanced Notification Bell -->
    <div class="relative" id="notificationContainer">
      <button id="notifBell" class="relative p-2.5 hover:bg-gray-100 rounded-lg transition-all duration-200 focus:outline-none focus:ring-2 focus:ring-gray-300 group">
        <div class="relative">
          <!-- Bell Icon -->
          <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5 text-gray-600 group-hover:text-gray-800 transition-all duration-300 group-hover:scale-110" fill="none" viewBox="0 0 24 24" stroke="currentColor">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6 6 0 10-12 0v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/>
          </svg>
          
          <!-- Notification count badge -->
          <span id="notifCount" class="absolute -top-1.5 -right-1.5 bg-gradient-to-r from-red-500 to-red-600 text-white text-xs rounded-full min-w-[20px] h-5 px-1 flex items-center justify-center font-bold shadow-lg transform transition-all duration-300 scale-0 opacity-0 z-10 ring-2 ring-white">0</span>
          
          <!-- Ping animation -->
          <span id="notifPing" class="absolute -top-1.5 -right-1.5 w-5 h-5 opacity-0">
            <span class="absolute inset-0 rounded-full bg-red-400 animate-ping opacity-75"></span>
          </span>
        </div>
        
        <!-- Tooltip -->
        <span class="absolute bottom-full left-1/2 transform -translate-x-1/2 mb-2 bg-gray-900 text-white text-xs px-2 py-1 rounded-md opacity-0 group-hover:opacity-100 transition-opacity duration-200 whitespace-nowrap z-50 shadow-lg">
          Notifications
        </span>
      </button>

      <!-- Notification Dropdown - Styled like navbar -->
      <div id="notifDropdown" class="absolute right-0 mt-2 w-96 bg-gray-800 rounded-lg shadow-lg border border-gray-700 hidden z-50 transform origin-top-right transition-all duration-200 scale-95 opacity-0">
        
        <!-- Header with matching navbar style -->
        <div class="px-4 py-3 flex items-center justify-between border-b border-gray-700">
          <div>
            <h3 class="text-sm font-medium text-white">Notifications</h3>
            <p class="text-xs text-gray-400 mt-0.5">Stay updated with latest activities</p>
          </div>
          <div class="bg-gray-700 px-3 py-1.5 rounded-lg">
            <span id="notifDropdownCount" class="text-white text-sm font-medium">0</span>
            <span class="text-gray-400 text-xs ml-1">new</span>
          </div>
        </div>

        <!-- Notification List with matching navbar style -->
        <div class="max-h-96 overflow-y-auto custom-scrollbar bg-gray-800" id="notifListContainer">
          <div id="notifList" class="divide-y divide-gray-700">
            <!-- Empty State -->
            <div class="px-4 py-8 text-center" id="emptyState">
              <div class="mx-auto w-16 h-16 bg-gray-700 rounded-full flex items-center justify-center mb-4">
                <svg xmlns="http://www.w3.org/2000/svg" class="w-8 h-8 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6 6 0 10-12 0v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/>
                </svg>
              </div>
              <p class="text-gray-300 text-sm font-medium mb-1">No notifications yet</p>
              <p class="text-gray-400 text-xs">We'll notify you when something arrives</p>
            </div>
          </div>
        </div>

        <!-- Footer with actions - matching navbar style -->
        <div class="px-4 py-3 border-t border-gray-700 bg-gray-800 rounded-b-lg">
          <div class="flex items-center justify-between">
            <button id="markAllReadBtn" onclick="markAllAsRead()" class="flex items-center gap-2 px-3 py-2 rounded hover:bg-gray-700 text-gray-300 hover:text-white transition-colors text-sm">
              <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 text-indigo-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
              </svg>
              <span>Mark all read</span>
            </button>
            <a href="/public_html/settings/viewNotification.php" class="flex items-center gap-2 px-3 py-2 rounded hover:bg-gray-700 text-gray-300 hover:text-white transition-colors text-sm">
              <span>View all</span>
              <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 text-blue-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/>
              </svg>
            </a>
          </div>
        </div>
      </div>
    </div>
    
    <!-- User Profile Dropdown - Enhanced -->
    <div class="relative" id="profileContainer">
      <button id="userDropdownToggle" class="flex items-center gap-3 focus:outline-none group">
        <!-- Profile Image with status indicator -->
        <div class="relative">
          <img src="/public_html/<?php echo htmlspecialchars($profileImage); ?>" 
               alt="profile picture" 
               class="w-10 h-10 rounded-xl border-2 border-gray-200 object-cover group-hover:border-indigo-300 transition-all duration-200 shadow-sm" />
          <span class="absolute bottom-0 right-0 w-3 h-3 bg-green-500 border-2 border-white rounded-full"></span>
        </div>

        <!-- User Info -->
        <div class="hidden md:flex flex-col items-start">
          <span class="text-sm font-semibold text-gray-800 group-hover:text-indigo-600 transition-colors"><?php echo htmlspecialchars($fullName); ?></span>
          <div class="flex items-center gap-2 text-xs">
            <span class="bg-indigo-100 text-indigo-700 px-2 py-0.5 rounded-full font-medium"><?php echo htmlspecialchars($roleName); ?></span>
            <span class="text-gray-500">•</span>
            <span class="text-gray-500"><?php echo htmlspecialchars($departmentName); ?></span>
          </div>
        </div>

        <i data-lucide="chevron-down" class="w-4 h-4 text-gray-500 group-hover:text-indigo-600 transition-colors hidden md:block"></i>
      </button>

      <!-- Dropdown Menu -->
      <div id="userDropdown" class="absolute right-0 top-full mt-2 w-64 z-50 hidden">
        <div class="bg-white rounded-xl shadow-2xl border border-gray-200 py-2 transform transition-all duration-200">
          
          <!-- User header in dropdown (mobile) -->
          <div class="md:hidden px-4 py-3 border-b border-gray-100">
            <div class="flex items-center gap-3">
              <img src="/public_html/<?php echo htmlspecialchars($profileImage); ?>" 
                   alt="profile" 
                   class="w-10 h-10 rounded-lg border-2 border-gray-200 object-cover" />
              <div>
                <div class="font-medium text-gray-800"><?php echo htmlspecialchars($fullName); ?></div>
                <div class="text-xs text-gray-500"><?php echo htmlspecialchars($roleName); ?></div>
              </div>
            </div>
          </div>
          
          <!-- Menu Items -->
          <div class="py-1">
            <a href="/public_html/user/profile.php" 
               class="flex items-center gap-3 px-4 py-2.5 text-sm text-gray-700 hover:bg-indigo-50 hover:text-indigo-600 transition-colors group">
              <div class="w-8 h-8 bg-gray-100 rounded-lg flex items-center justify-center group-hover:bg-indigo-100">
                <i data-lucide="user" class="w-4 h-4 text-gray-600 group-hover:text-indigo-600"></i>
              </div>
              <div>
                <span class="font-medium">My Profile</span>
                <p class="text-xs text-gray-400">View and edit profile</p>
              </div>
            </a>
            
            <a href="/public_html/user/changePassword.php" 
               class="flex items-center gap-3 px-4 py-2.5 text-sm text-gray-700 hover:bg-indigo-50 hover:text-indigo-600 transition-colors group">
              <div class="w-8 h-8 bg-gray-100 rounded-lg flex items-center justify-center group-hover:bg-indigo-100">
                <i data-lucide="lock" class="w-4 h-4 text-gray-600 group-hover:text-indigo-600"></i>
              </div>
              <div>
                <span class="font-medium">Change Password</span>
                <p class="text-xs text-gray-400">Update your password</p>
              </div>
            </a>
            
            <a href="/public_html/user/quick_signin.php" 
               class="flex items-center gap-3 px-4 py-2.5 text-sm text-gray-700 hover:bg-indigo-50 hover:text-indigo-600 transition-colors group">
              <div class="w-8 h-8 bg-gray-100 rounded-lg flex items-center justify-center group-hover:bg-indigo-100">
                <i data-lucide="log-in" class="w-4 h-4 text-gray-600 group-hover:text-indigo-600"></i>
              </div>
              <div>
                <span class="font-medium">Quick Sign In</span>
                <p class="text-xs text-gray-400">Fast access to your account</p>
              </div>
            </a>
            
            <a href="/public_html/settings/notificationPreferences.php" 
               class="flex items-center gap-3 px-4 py-2.5 text-sm text-gray-700 hover:bg-indigo-50 hover:text-indigo-600 transition-colors group">
              <div class="w-8 h-8 bg-gray-100 rounded-lg flex items-center justify-center group-hover:bg-indigo-100">
                <i data-lucide="bell" class="w-4 h-4 text-gray-600 group-hover:text-indigo-600"></i>
              </div>
              <div>
                <span class="font-medium">Notification Pref.</span>
                <p class="text-xs text-gray-400">Manage notifications</p>
              </div>
            </a>
            
            <a href="/public_html/user/setting.php" 
               class="flex items-center gap-3 px-4 py-2.5 text-sm text-gray-700 hover:bg-indigo-50 hover:text-indigo-600 transition-colors group">
              <div class="w-8 h-8 bg-gray-100 rounded-lg flex items-center justify-center group-hover:bg-indigo-100">
                <i data-lucide="settings" class="w-4 h-4 text-gray-600 group-hover:text-indigo-600"></i>
              </div>
              <div>
                <span class="font-medium">Settings</span>
                <p class="text-xs text-gray-400">Account preferences</p>
              </div>
            </a>
            
            <?php include 'include/googleTranslate.php'; ?>
          </div>
          
          <!-- Divider -->
          <div class="border-t border-gray-100 my-1"></div>
          
          <!-- Logout -->
          <a href="/public_html/logout.php" 
             class="flex items-center gap-3 px-4 py-2.5 text-sm text-red-600 hover:bg-red-50 transition-colors group">
            <div class="w-8 h-8 bg-red-50 rounded-lg flex items-center justify-center group-hover:bg-red-100">
              <i data-lucide="log-out" class="w-4 h-4 text-red-500"></i>
            </div>
            <div>
              <span class="font-medium">Logout</span>
              <p class="text-xs text-red-400">Sign out of your account</p>
            </div>
          </a>
        </div>
      </div>
    </div>
  </div>
</div>

<!-- Fullscreen Overlay -->
<div id="fullscreenOverlay" class="fixed inset-0 bg-gradient-to-br from-gray-900 to-gray-800 z-50 hidden flex flex-col items-center justify-center transition-all duration-300">
  <div class="text-center">
    <div class="mb-8">
      <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" class="w-24 h-24 text-white mx-auto animate-pulse">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" 
              d="M4 8V4m0 0h4M4 4l5 5m11-1V4m0 0h-4m4 0l-5 5M4 16v4m0 0h4m-4 0l5-5m11 5l-5-5m5 5v-4m0 4h-4"></path>
      </svg>
    </div>
    <div class="text-6xl font-bold text-white mb-4 font-mono" id="overlayClock"></div>
    <p class="text-gray-400 text-xl">Fullscreen Mode</p>
    <button id="exitFullscreenBtn" class="mt-8 px-6 py-3 bg-white/10 hover:bg-white/20 text-white rounded-lg transition-colors text-sm">
      Exit Fullscreen (ESC)
    </button>
  </div>
</div>

<!-- Custom Scrollbar Styles -->
<style>
.custom-scrollbar::-webkit-scrollbar {
  width: 6px;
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

/* Ensure dropdown doesn't overflow horizontally */
#notifDropdown {
  max-width: calc(100vw - 2rem);
  right: 0;
  left: auto;
}

@media (max-width: 640px) {
  #notifDropdown {
    width: calc(100vw - 2rem);
    right: -1rem;
  }
}
</style>

<script>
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
  let dateString = `${dayName}, ${day} ${month} ${year}`;
  
  // Update HTML
  document.getElementById('clock').textContent = `${dateString} | ${timeString}`;
  document.getElementById('overlayClock').textContent = `${dateString} | ${timeString}`;
}

setInterval(updateClock, 1000);
updateClock();

// Fullscreen functionality
const fullscreenBtn = document.getElementById('fullscreenBtn');
const exitFullscreenBtn = document.getElementById('exitFullscreenBtn');
const fullscreenOverlay = document.getElementById('fullscreenOverlay');
let isFullscreen = false;

function toggleFullscreen() {
  if (!document.fullscreenElement) {
    document.documentElement.requestFullscreen().then(() => {
      fullscreenOverlay.classList.remove('hidden');
      isFullscreen = true;
    }).catch(err => {
      console.error(`Error attempting to enable full-screen mode: ${err.message}`);
    });
  } else {
    document.exitFullscreen();
    fullscreenOverlay.classList.add('hidden');
    isFullscreen = false;
  }
}

fullscreenBtn.addEventListener('click', toggleFullscreen);
exitFullscreenBtn.addEventListener('click', toggleFullscreen);

document.addEventListener('fullscreenchange', () => {
  isFullscreen = !!document.fullscreenElement;
  if (!isFullscreen) {
    fullscreenOverlay.classList.add('hidden');
  }
});

document.addEventListener('keydown', (e) => {
  if (e.key === 'Escape' && isFullscreen) {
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
    });
    
    document.addEventListener("click", function(event) {
      if (!userDropdown.contains(event.target) && !userDropdownToggle.contains(event.target)) {
        userDropdown.classList.add("hidden");
      }
    });
  }
  
  // Load notifications
  loadNotifications();
  
  // Refresh every 30 seconds
  setInterval(loadNotifications, 30000);
});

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
      
      // Add bell shake animation
      notifBell.querySelector('svg').classList.add('bell-shake');
      setTimeout(() => {
        notifBell.querySelector('svg').classList.remove('bell-shake');
      }, 500);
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
      
      const getNotificationIcon = (notif) => {
        const sourceTable = String(notif.source_table || '').toLowerCase();
        const icons = {
          'employee_schedules': { icon: 'calendar-range', bg: 'bg-blue-100', color: 'text-blue-600' },
          'employee_shift_requests': { icon: 'file-text', bg: 'bg-amber-100', color: 'text-amber-600' },
          'claims': { icon: 'folder-open', bg: 'bg-purple-100', color: 'text-purple-600' },
          'attendance_anomalies': { icon: 'alert-triangle', bg: 'bg-red-100', color: 'text-red-600' },
          'timesheet': { icon: 'clock', bg: 'bg-green-100', color: 'text-green-600' },
          'leave_requests': { icon: 'calendar-plus', bg: 'bg-indigo-100', color: 'text-indigo-600' },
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
        notifItem.className = `notification-item px-4 py-3 cursor-pointer transition-all duration-200 ${notif.is_read == 0 ? 'bg-gray-700/30' : ''}`;
        
        notifItem.innerHTML = `
          <div class="flex items-start space-x-3">
            <div class="flex-shrink-0">
              <div class="w-10 h-10 ${iconMeta.bg} rounded-lg flex items-center justify-center">
                <i data-lucide="${iconMeta.icon}" class="w-5 h-5 ${iconMeta.color}"></i>
              </div>
            </div>
            <div class="flex-1 min-w-0">
              <div class="flex items-start justify-between">
                <div>
                  <p class="text-sm font-semibold ${notif.is_read == 0 ? 'text-white' : 'text-gray-300'}">${notif.title}</p>
                  <p class="text-xs text-gray-400 mt-1 line-clamp-2">${notif.message}</p>
                </div>
                ${notif.is_read == 0 ? 
                  '<span class="inline-flex items-center px-2 py-1 rounded-md text-xs font-medium bg-blue-500/20 text-blue-400 ml-2">New</span>' : 
                  ''
                }
              </div>
              <div class="flex items-center justify-between mt-2">
                <span class="text-xs text-gray-500">${timeAgo(notif.created_at)}</span>
                <button onclick="markAsRead('${notif.notification_id}')" class="text-xs text-blue-400 hover:text-blue-300 font-medium transition-colors">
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
                return;
            }
            
            window.location.href = redirectUrl;
          }
        };
        
        notifList.appendChild(notifItem);
      });
      
      notifDropdownCount.textContent = unreadCount;
      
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
      notifCount.style.minWidth = '24px';
      notifCount.style.padding = '0 4px';
    } else {
      notifCount.style.minWidth = '20px';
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
        
        // Show success message
        const toast = document.createElement('div');
        toast.className = 'fixed bottom-4 right-4 bg-green-500 text-white px-4 py-2 rounded-lg shadow-lg z-50 animate-fade-in-up';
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
</script>