<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
?>


<?php
include __DIR__ . '/userDelete.php';


// Start session only if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start(); // Must be first
}

// Make sure user is logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: ../index.php"); // redirect to login
    exit;
}

// --- SECURITY: Server-side inactivity check ---
$timeout = 900; // 15 minutes in seconds
if (isset($_SESSION['last_activity'])) {
    if ((time() - $_SESSION['last_activity']) > $timeout) {
        session_unset();
        session_destroy();
        header("Location: ../index.php?timeout=1");
        exit;
    }
}
$_SESSION['last_activity'] = time(); // update last activity timestamp

// Get user info from session safely
$roles = $_SESSION['roles'] ?? 'Employee';   
$loggedInUserId = $_SESSION['employee_id'] ?? null;
$loggedInUserName = $_SESSION['user_name'] ?? 'Guest';

// Optional: redirect if employee_id is missing
if (!$loggedInUserId) {
    header("Location: ../index.php"); 
    exit;
}

// Detect embed and shell contexts
$fetchDest = strtolower($_SERVER['HTTP_SEC_FETCH_DEST'] ?? '');
$isIframeRequest = $fetchDest === 'iframe';
$isEmbedRequest = (isset($_GET['embed']) && $_GET['embed'] !== '0') || $isIframeRequest;
$currentScript = basename($_SERVER['SCRIPT_NAME'] ?? '');
$insideShell = $currentScript === 'app-shell.php';
$currentUri = $_SERVER['REQUEST_URI'] ?? '';

// Pages that should NOT be forced into the shell (e.g., clock-in standalone)
$shellBypass = [
    '/public_html/timeCheck/clockin.php',
    '/timeCheck/clockin.php',
    '/timeCheck/clockin'
];

// If not in shell and not an embed request, redirect page into the app shell so the sidebar stays persistent
if (
    !$isEmbedRequest &&
    !$insideShell &&
    !in_array(parse_url($currentUri, PHP_URL_PATH), $shellBypass, true)
) {
    $fullPath = $_SERVER['REQUEST_URI'] ?? '';
    $target = '/public_html/app-shell.php?page=' . urlencode($fullPath);
    echo "<script>window.location.replace(" . json_encode($target) . ");</script>";
    exit;
}

// When loading content inside an SPA/iframe, skip rendering the sidebar markup
if ($isEmbedRequest) {
    return;
}
?>
<!-- Add JavaScript idle detection for better UX -->
<script>
(function() {
    let timer;
    const timeout = 15 * 60 * 1000; // 15 min in ms
//  const timeout = 15 * 1000; // 15 secs in ms

    function logout() {
        // Redirect to server logout
        window.location.href = "/public_html/logout.php";
    }

    function resetTimer() {
        clearTimeout(timer);
        timer = setTimeout(logout, timeout);
    }

    // Activity listeners
    window.onload = resetTimer;
    document.onmousemove = resetTimer;
    document.onkeydown = resetTimer;
    document.onclick = resetTimer;
    document.onscroll = resetTimer;
})();
</script>

<!-- HTML content here -->

<!DOCTYPE html>
<html lang="en">
<head>

<script>
  (function () {
    try {
      const state = localStorage.getItem('sidebar_state');
      if (state === 'collapsed') {
        document.documentElement.classList.add('sidebar-collapsed');
      }
    } catch (e) {}
  })();
</script>


  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=yes">
  <title>Sidebar</title>
  <script src="https://unpkg.com/lucide@latest"></script>
  <link rel="icon" type="image/png" href="picture/logo2.png" />
  
  <!-- Tailwind CDN -->
  <script src="https://cdn.tailwindcss.com"></script>
<link rel="stylesheet" href="/public_html/src/output.css">
  <script src="https://unpkg.com/lucide@latest"></script>
  <link href="https://cdn.jsdelivr.net/npm/tailwindcss@2.2.19/dist/tailwind.min.css" rel="stylesheet">

  <style>
    @media (max-width: 768px) {
      #sidebar {
        position: fixed;
        left: -100%;
        z-index: 50;
        transition: left 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        box-shadow: 2px 0 10px rgba(0, 0, 0, 0.1);
        top: 0;
        height: 100vh;
      }
      
      #sidebar.sidebar-open {
        left: 0;
      }
      
      #mobile-menu-overlay {
        display: none;
        position: fixed;
        top: 0;
        left: 0;
        right: 0;
        bottom: 0;
        background-color: rgba(0, 0, 0, 0.5);
        z-index: 40;
        opacity: 0;
        transition: opacity 0.3s ease;
        backdrop-filter: blur(2px);
      }
      
      #sidebar.sidebar-open ~ #mobile-menu-overlay {
        display: block;
        opacity: 1;
      }
      
      /* Mobile menu button animation */
      #mobile-menu-button {
        transition: all 0.3s ease;
        border-radius: 0 8px 8px 0;
        padding: 12px 6px;
        background: linear-gradient(135deg, #1f2937 0%, #111827 100%);
      }
      
      #mobile-menu-button:hover {
        transform: scale(1.05);
        background: #374151;
      }
      
      #mobile-menu-button i {
        transition: transform 0.3s ease;
      }
      
      #mobile-menu-button:hover i {
        transform: translateX(2px);
      }
      
      /* Active state for mobile menu */
      .sidebar-open #mobile-menu-button {
        left: 260px;
      }
      
      /* Floating Bottom Navigation for Mobile - Gray 800 Solid */
      .bottom-nav {
        display: flex;
        position: fixed;
        bottom: 16px;
        left: 12px;
        right: 12px;
        background: #1f2937; /* gray-800 */
        box-shadow: 0 8px 32px rgba(0, 0, 0, 0.4);
        z-index: 30;
        padding: 8px 4px;
        border-radius: 24px;
        border: 1px solid #374151; /* gray-700 */
        margin: 0 auto;
        max-width: 500px;
      }
      
      .bottom-nav-item {
        flex: 1;
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        padding: 8px 0;
        border-radius: 20px;
        transition: all 0.2s ease;
        color: #9ca3af; /* gray-400 */
        position: relative;
      }
      
      .bottom-nav-item.active {
        color: #fbbf24; /* amber-400 */
      }
      
      .bottom-nav-item i {
        width: 22px;
        height: 22px;
        margin-bottom: 2px;
        transition: all 0.2s ease;
      }
      
      .bottom-nav-item span {
        font-size: 11px;
        font-weight: 500;
        transition: all 0.2s ease;
      }
      
      .bottom-nav-item:hover {
        color: #fbbf24; /* amber-400 */
        background: rgba(251, 191, 36, 0.1);
      }
      
      .bottom-nav-item:hover i {
        transform: translateY(-2px);
      }
      
      /* Active indicator dot */
      .bottom-nav-item.active::after {
        content: '';
        position: absolute;
        bottom: -4px;
        left: 50%;
        transform: translateX(-50%);
        width: 4px;
        height: 4px;
        border-radius: 50%;
        background-color: #fbbf24; /* amber-400 */
        box-shadow: 0 0 8px #fbbf24;
      }
      
      /* Add padding to body to account for floating nav */
      body {
        padding-bottom: 80px;
      }
      
      /* Main content adjustment for mobile */
      .main-content {
        margin-left: 0 !important;
        width: 100% !important;
      }
    }

    /* Desktop styles */
    @media (min-width: 769px) {
      .bottom-nav {
        display: none;
      }
      
      body {
        padding-bottom: 0;
      }
      
      .main-content {
        margin-left: 16rem;
        transition: margin-left 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        width: calc(100% - 16rem);
      }
      
      .sidebar-collapsed .main-content {
        margin-left: 4rem;
        width: calc(100% - 4rem);
      }
    }

    /* Desktop sidebar transitions */
    #sidebar {
      transition: width 0.3s cubic-bezier(0.4, 0, 0.2, 1);
    }
    
    /* ===== NO FLASH COLLAPSE ===== */
    .sidebar-collapsed #sidebar {
      width: 4rem;
    }
    
    /* Hide text */
    .sidebar-collapsed #sidebar .sidebar-text {
      display: none;
    }
    
    /* Logo swap */
    .sidebar-collapsed #sidebar .sidebar-logo-expanded {
      display: none;
    }
    .sidebar-collapsed #sidebar .sidebar-logo-collapsed {
      display: block;
    }
    
    /* Chevron swap */
    .sidebar-collapsed #sidebar .chevron-left {
      display: none;
    }
    .sidebar-collapsed #sidebar .chevron-right {
      display: flex;
    }
    
    /* Icon colors for sidebar links */
    .sidebar-link i {
      transition: color 0.2s ease;
    }
    
    /* Active link styling - only background changes, icons keep colors */
    .sidebar-link.bg-gray-700 {
      background-color: #374151;
    }
    
    .sidebar-link.bg-gray-700 i {
      color: inherit;
    }
    
    /* Icon color classes */
    .text-blue-400 { color: #60a5fa; }
    .text-green-400 { color: #4ade80; }
    .text-purple-400 { color: #c084fc; }
    .text-amber-400 { color: #fbbf24; }
    .text-indigo-400 { color: #818cf8; }
    .text-red-400 { color: #f87171; }
    .text-slate-400 { color: #94a3b8; }
    .text-orange-400 { color: #fb923c; }
    
    /* Hover states for sidebar links */
    .sidebar-link:hover i.text-blue-400 { color: #93c5fd; }
    .sidebar-link:hover i.text-green-400 { color: #86efac; }
    .sidebar-link:hover i.text-purple-400 { color: #d8b4fe; }
    .sidebar-link:hover i.text-amber-400 { color: #fcd34d; }
    .sidebar-link:hover i.text-indigo-400 { color: #a5b4fc; }
    .sidebar-link:hover i.text-red-400 { color: #fca5a5; }
    .sidebar-link:hover i.text-slate-400 { color: #cbd5e1; }
    .sidebar-link:hover i.text-orange-400 { color: #fdba74; }
    
    /* Ensure active icons keep their colors */
    .sidebar-link.bg-gray-700 i.text-blue-400 { color: #60a5fa; }
    .sidebar-link.bg-gray-700 i.text-green-400 { color: #4ade80; }
    .sidebar-link.bg-gray-700 i.text-purple-400 { color: #c084fc; }
    .sidebar-link.bg-gray-700 i.text-amber-400 { color: #fbbf24; }
    .sidebar-link.bg-gray-700 i.text-indigo-400 { color: #818cf8; }
    .sidebar-link.bg-gray-700 i.text-red-400 { color: #f87171; }
    .sidebar-link.bg-gray-700 i.text-slate-400 { color: #94a3b8; }
    .sidebar-link.bg-gray-700 i.text-orange-400 { color: #fb923c; }
    
    /* Main content wrapper */
    .main-content {
      flex: 1;
      transition: margin-left 0.3s cubic-bezier(0.4, 0, 0.2, 1);
    }
    
    /* Floating animation for bottom nav */
    @keyframes float {
      0% {
        transform: translateY(0px);
      }
      50% {
        transform: translateY(-4px);
      }
      100% {
        transform: translateY(0px);
      }
    }
    
    .bottom-nav {
      animation: float 4s ease-in-out infinite;
    }
  </style>
</head>


<body class="flex md:block">
<!-- Mobile menu button -->
<div id="mobile-menu-container" class="md:hidden fixed top-0 left-0 h-screen z-50 flex flex-col items-center cursor-pointer">
  <div class="w-1.5 bg-gray-800 h-full"></div>
  <button 
    id="mobile-menu-button" 
    class="absolute left-0 top-[45%] transform -translate-y-1/2 bg-gray-800 text-white p-3 rounded-r-lg shadow-xl flex items-center justify-center gap-2 focus:outline-none focus:ring-2 focus:ring-gray-500 transition-all duration-300 group z-50"
  >
    <i data-lucide="chevron-right" class="w-5 h-5 text-amber-400 group-hover:text-amber-300 transition-colors"></i>
  </button>
</div>

<!-- Sidebar -->
<div id="sidebar" class="relative bg-gray-800 text-white w-64 transition-all duration-300 h-screen flex flex-col overflow-visible shadow-[4px_0_15px_-2px_rgba(0,0,0,1.9)] z-40">
  <!-- Toggle button (desktop only) -->
  <button id="sidebar-toggle" 
          class="absolute top-20 -right-3 hidden md:flex items-center justify-center w-6 h-6 rounded-full bg-gray-700 text-white shadow-lg hover:bg-gray-600 transition-all group">
    <!-- Left chevron (expanded) -->
    <span class="chevron-left flex">
      <i data-lucide="chevron-left" class="w-6 h-6 text-slate-400 group-hover:text-slate-300 transition-colors"></i>
    </span>
    <!-- Right chevron (collapsed) -->
    <span class="chevron-right hidden">
      <i data-lucide="chevron-right" class="w-6 h-6 text-slate-400 group-hover:text-slate-300 transition-colors"></i>
    </span>
  </button>

  <!-- Logo + header -->
  <div class="flex items-center justify-between border-b border-gray-700 py-2">
    <a href="/public_html/timesheet/dashboard.php">
      <img src="/public_html/picture/logo.png" alt="Logo" class="ml-10 h-20 sidebar-logo-expanded" />
    </a>
    <a href="/public_html/timesheet/dashboard.php">
      <img src="/public_html/picture/logo2.png" alt="Logo" class="h-20 sidebar-logo-collapsed hidden" />
    </a>
  </div>

  <?php include 'chatbot.php'; ?>

  <?php
  $currentPage = basename($_SERVER['PHP_SELF']);
  ?>
  <?php
  $currentPath = $_SERVER['REQUEST_URI'];
  ?>

  <!-- Navigation -->
<nav class="flex-1 px-2 py-4 space-y-2 overflow-y-auto overflow-x-hidden">
    <?php include __DIR__ . '/include/searchGlobal.php'; ?>
    
    <?php
    function isActive($folderOrPage) {
        global $currentPath;
        return strpos($currentPath, $folderOrPage) !== false;
    }
    
    // Function to check if a bottom nav item is active
    function isBottomNavActive($paths) {
        global $currentPath;
        foreach ($paths as $path) {
            if (strpos($currentPath, $path) !== false) {
                return true;
            }
        }
        return false;
    }
    ?>

    <!-- Employee (Admin/Manager only) -->
    <?php if ($roles !== 'Employee'): ?>
      <a href="/public_html/employee/employee.php"
         class="flex items-center gap-3 px-3 py-2 rounded sidebar-link group
         <?= isActive('/employee/') ? 'bg-gray-700 font-semibold' : 'hover:bg-gray-700' ?>">
        <i data-lucide="users" class="w-5 h-5 text-blue-400 group-hover:text-blue-300 transition-colors"></i>
        <span class="sidebar-text">Employee</span>
      </a>
    <?php endif; ?>

    <!-- Dashboard -->
    <a href="/public_html/timesheet/dashboard.php"
       class="flex items-center gap-3 px-3 py-2 rounded sidebar-link group
       <?= isActive('/timesheet/dashboard.php') ? 'bg-gray-700 font-semibold' : 'hover:bg-gray-700' ?>">
      <i data-lucide="home" class="w-5 h-5 text-green-400 group-hover:text-green-300 transition-colors"></i>
      <span class="sidebar-text">Dashboard</span>
    </a>

    <!-- Time and Attendance (hidden on mobile - appears in bottom nav) -->
    <a href="/public_html/timeAndattendance/time.php"
       class="flex items-center gap-3 px-3 py-2 rounded sidebar-link group md:flex hidden
       <?= (isActive('/timeAndattendance/') || isActive('/timeCheck/')) ? 'bg-gray-700 font-semibold' : 'hover:bg-gray-700' ?>">
      <i data-lucide="clock" class="w-5 h-5 text-purple-400 group-hover:text-purple-300 transition-colors"></i>
      <span class="sidebar-text">Time and Attendance</span>
    </a>

    <!-- Shift & Schedule (hidden on mobile - appears in bottom nav) -->
    <a href="/public_html/shift/assignShift.php"
       class="flex items-center gap-3 px-3 py-2 rounded sidebar-link group md:flex hidden
       <?= isActive('/shift/') ? 'bg-gray-700 font-semibold' : 'hover:bg-gray-700' ?>">
      <i data-lucide="calendar-range" class="w-5 h-5 text-amber-400 group-hover:text-amber-300 transition-colors"></i>
      <span class="sidebar-text">Shift & Schedule</span>
    </a>

    <!-- Timesheet (hidden on mobile - appears in bottom nav) -->
    <a href="/public_html/timesheet/timesheet.php"
       class="flex items-center gap-3 px-3 py-2 rounded sidebar-link group md:flex hidden
       <?= (isActive('/timesheet/timesheet.php') || isActive('/timesheet/timesheetReport.php') || isActive('/timesheet/timesheet15day.php')) ? 'bg-gray-700 font-semibold' : 'hover:bg-gray-700' ?>">
      <i data-lucide="file-text" class="w-5 h-5 text-indigo-400 group-hover:text-indigo-300 transition-colors"></i>
      <span class="sidebar-text">Timesheet</span>
    </a>

    <!-- Leave Management (hidden on mobile - appears in bottom nav) -->
    <a href="/public_html/leave/assignLeave.php"
       class="flex items-center gap-3 px-3 py-2 rounded sidebar-link group md:flex hidden
       <?= isActive('/leave/') ? 'bg-gray-700 font-semibold' : 'hover:bg-gray-700' ?>">
      <i data-lucide="plane" class="w-5 h-5 text-red-400 group-hover:text-red-300 transition-colors"></i>
      <span class="sidebar-text">Leave Management</span>
    </a>

    <!-- Claims & Reimbursement (hidden on mobile - appears in bottom nav) -->
    <a href="/public_html/claims/viewAssignClaim.php"
       class="flex items-center gap-3 px-3 py-2 rounded sidebar-link group md:flex hidden
       <?= isActive('/claims/') ? 'bg-gray-700 font-semibold' : 'hover:bg-gray-700' ?>">
      <i data-lucide="dollar-sign" class="w-5 h-5 text-green-400 group-hover:text-green-300 transition-colors"></i>
      <span class="sidebar-text whitespace-nowrap">Claims & Reimbursement</span>
    </a>

    <!-- User Management (Admin only) -->
    <?php if (in_array($roles, ['Admin'])): ?>
      <a href="/public_html/user/userProfile.php"
         class="flex items-center gap-3 px-3 py-2 rounded sidebar-link group
         <?= isActive('/user/') ? 'bg-gray-700 font-semibold' : 'hover:bg-gray-700' ?>">
        <i data-lucide="user-plus" class="w-5 h-5 text-purple-400 group-hover:text-purple-300 transition-colors"></i>
        <span class="sidebar-text">User Management</span>
      </a>
    <?php endif; ?>
  </nav>
<!-- Bottom logo with transparency -->
<div class="flex items-center justify-between py-2 mt-2 opacity-10">
  <a href="/public_html/timesheet/dashboard.php">
    <img src="/public_html/picture/logo.png" alt="Logo" class="ml-10 h-20 sidebar-logo-expanded" />
  </a>
  <a href="/public_html/timesheet/dashboard.php">
    <img src="/public_html/picture/logo2.png" alt="Logo" class="h-20 sidebar-logo-collapsed hidden" />
  </a>
</div>
</div>

<!-- Mobile menu overlay -->
<div id="mobile-menu-overlay"></div>

<!-- Floating Bottom Navigation for Mobile - Gray 800 Solid -->
<div class="bottom-nav md:hidden">
  <!-- Time and Attendance -->
  <a href="/public_html/timeAndattendance/time.php" 
     class="bottom-nav-item <?= (isActive('/timeAndattendance/') || isActive('/timeCheck/')) ? 'active' : '' ?>">
    <i data-lucide="clock" class="<?= (isActive('/timeAndattendance/') || isActive('/timeCheck/')) ? 'text-amber-400' : '' ?>"></i>
    <span>Time</span>
  </a>
  
  <!-- Shift & Schedule -->
  <a href="/public_html/shift/assignShift.php" 
     class="bottom-nav-item <?= isActive('/shift/') ? 'active' : '' ?>">
    <i data-lucide="calendar-range" class="<?= isActive('/shift/') ? 'text-amber-400' : '' ?>"></i>
    <span>Shift</span>
  </a>
  
  <!-- Timesheet -->
  <a href="/public_html/timesheet/timesheet.php" 
     class="bottom-nav-item <?= (isActive('/timesheet/timesheet.php') || isActive('/timesheet/timesheetReport.php') || isActive('/timesheet/timesheet15day.php')) ? 'active' : '' ?>">
    <i data-lucide="file-text" class="<?= (isActive('/timesheet/timesheet.php') || isActive('/timesheet/timesheetReport.php') || isActive('/timesheet/timesheet15day.php')) ? 'text-amber-400' : '' ?>"></i>
    <span>Timesheet</span>
  </a>
  
  <!-- Leave Management -->
  <a href="/public_html/leave/assignLeave.php" 
     class="bottom-nav-item <?= isActive('/leave/') ? 'active' : '' ?>">
    <i data-lucide="plane" class="<?= isActive('/leave/') ? 'text-amber-400' : '' ?>"></i>
    <span>Leave</span>
  </a>
  
  <!-- Claims & Reimbursement -->
  <a href="/public_html/claims/viewAssignClaim.php" 
     class="bottom-nav-item <?= isActive('/claims/') ? 'active' : '' ?>">
    <i data-lucide="dollar-sign" class="<?= isActive('/claims/') ? 'text-amber-400' : '' ?>"></i>
    <span>Claims</span>
  </a>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
  const sidebar = document.getElementById('sidebar');
  const toggleBtn = document.getElementById('sidebar-toggle');
  const root = document.documentElement;
  const mobileMenuButton = document.getElementById('mobile-menu-button');
  const mobileMenuOverlay = document.getElementById('mobile-menu-overlay');
  const menuIcon = mobileMenuButton?.querySelector('i');

  // Sync sidebar class (NO animation on load)
  if (root.classList.contains('sidebar-collapsed')) {
    sidebar.classList.add('collapsed');
  }

  // Desktop toggle
  toggleBtn?.addEventListener('click', () => {
    const isCollapsed = root.classList.toggle('sidebar-collapsed');
    sidebar.classList.toggle('collapsed', isCollapsed);
    localStorage.setItem('sidebar_state', isCollapsed ? 'collapsed' : 'expanded');
  });

  // Mobile menu toggle with animations
  mobileMenuButton?.addEventListener('click', (e) => {
    e.stopPropagation();
    
    // Toggle sidebar open state
    sidebar.classList.toggle('sidebar-open');
    
    // Animate menu button icon
    if (menuIcon) {
      if (sidebar.classList.contains('sidebar-open')) {
        menuIcon.setAttribute('data-lucide', 'x');
        menuIcon.style.transform = 'rotate(90deg)';
      } else {
        menuIcon.setAttribute('data-lucide', 'chevron-right');
        menuIcon.style.transform = 'rotate(0deg)';
      }
    }
    
    // Update Lucide icons
    if (window.lucide?.createIcons) {
      lucide.createIcons();
    }
  });

  // Close mobile menu when clicking overlay
  mobileMenuOverlay?.addEventListener('click', () => {
    sidebar.classList.remove('sidebar-open');
    
    // Reset menu button icon
    if (menuIcon) {
      menuIcon.setAttribute('data-lucide', 'chevron-right');
      menuIcon.style.transform = 'rotate(0deg)';
    }
    
    // Update Lucide icons
    if (window.lucide?.createIcons) {
      lucide.createIcons();
    }
  });

  // Close mobile menu when pressing Escape key
  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape' && sidebar?.classList.contains('sidebar-open')) {
      sidebar.classList.remove('sidebar-open');
      
      // Reset menu button icon
      if (menuIcon) {
        menuIcon.setAttribute('data-lucide', 'chevron-right');
        menuIcon.style.transform = 'rotate(0deg)';
      }
      
      // Update Lucide icons
      if (window.lucide?.createIcons) {
        lucide.createIcons();
      }
    }
  });

  // Prevent clicks inside sidebar from closing it
  sidebar?.addEventListener('click', (e) => {
    e.stopPropagation();
  });

  // Initialize Lucide icons
  if (window.lucide?.createIcons) {
    lucide.createIcons();
  }
  
  // Handle bottom nav active states
  const bottomNavItems = document.querySelectorAll('.bottom-nav-item');
  bottomNavItems.forEach(item => {
    item.addEventListener('click', function(e) {
      // Remove active class from all items
      bottomNavItems.forEach(navItem => {
        navItem.classList.remove('active');
        const icon = navItem.querySelector('i');
        if (icon) icon.classList.remove('text-amber-400');
      });
      
      // Add active class to clicked item
      this.classList.add('active');
      const icon = this.querySelector('i');
      if (icon) icon.classList.add('text-amber-400');
    });
  });
});

// Sidebar search script
const searchInput = document.getElementById('sidebarSearch');
if (searchInput) {
  searchInput.addEventListener('keyup', function() {
    const filter = searchInput.value.toLowerCase();
    const links = document.querySelectorAll('.sidebar-link');
    links.forEach(link => {
      const text = link.querySelector('.sidebar-text')?.textContent.toLowerCase();
      if (text) {
        link.style.display = text.includes(filter) ? '' : 'none';
      }
    });
  });
}
</script>

</body>
</html>
