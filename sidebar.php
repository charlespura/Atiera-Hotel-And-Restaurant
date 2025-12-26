<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Start session only if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Make sure user is logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: ../index.php");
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
$_SESSION['last_activity'] = time();

// Get user info from session safely
$roles = $_SESSION['roles'] ?? 'Employee';   
$loggedInUserId = $_SESSION['employee_id'] ?? null;
$loggedInUserName = $_SESSION['user_name'] ?? 'Guest';

// Optional: redirect if employee_id is missing
if (!$loggedInUserId) {
    header("Location: ../index.php"); 
    exit;
}
?>

<!-- Sidebar HTML starts here (no <html>, <head>, <body> tags) -->
<!-- Mobile menu button -->
<div class="md:hidden fixed top-4 left-4 z-30">
  <button 
    id="mobile-menu-button" 
    class="bg-gray-800 text-white p-2 rounded-md shadow-md focus:outline-none focus:ring-2 focus:ring-gray-500 transition-all duration-300"
  >
    <i data-lucide="menu" class="w-6 h-6"></i>
  </button>
</div>

<!-- Sidebar -->
<div id="sidebar" class="relative bg-gray-800 text-white w-64 transition-all duration-300 h-screen flex flex-col overflow-visible">
  <!-- Toggle button (desktop only) -->
  <button id="sidebar-toggle" 
          class="absolute top-20 -right-3 hidden md:flex items-center justify-center w-6 h-6 rounded-full bg-gray-700 text-white shadow-lg hover:bg-gray-600 transition-all">
    <!-- Left chevron (expanded) -->
    <span class="chevron-left flex">
      <i data-lucide="chevron-left" class="w-6 h-6"></i>
    </span>
    <!-- Right chevron (collapsed) -->
    <span class="chevron-right hidden">
      <i data-lucide="chevron-right" class="w-6 h-6"></i>
    </span>
  </button>

  <!-- Logo + header -->
  <div class="flex items-center justify-between px-4 py-4 border-b border-gray-700">
    <a href="/public_html/timesheet/dashboard.php">
      <img src="../picture/logo.png" alt="Logo" class="h-20 sidebar-logo-expanded" />
    </a>
    <a href="/public_html/timesheet/dashboard.php">
      <img src="../picture/logo2.png" alt="Logo" class="h-20 sidebar-logo-collapsed hidden" />
    </a>
  </div>
    
<?php include 'chatbot2.php'; ?>
    
<?php
$currentPage = basename($_SERVER['PHP_SELF']);
$currentPath = $_SERVER['REQUEST_URI'];
?>

<!-- Navigation -->
<nav class="flex-1 px-2 py-4 space-y-2">
  <!-- Search input -->
  <div class="px-3 py-2 relative">
    <i data-lucide="search" class="absolute left-3 top-1/2 transform -translate-y-1/2 w-5 h-5 text-gray-400"></i>
    <input 
      type="text" 
      id="sidebarSearch" 
      placeholder="Search..." 
      class="w-full pl-10 pr-3 py-2 rounded bg-gray-700 text-white placeholder-gray-400 focus:outline-none focus:ring-2 focus:ring-blue-500"
    >
  </div>

  <?php
  function isActive($folderOrPage) {
      global $currentPath;
      return strpos($currentPath, $folderOrPage) !== false;
  }
  ?>

  <!-- Employee (Admin/Manager only) -->
  <?php if ($roles !== 'Employee'): ?>
    <a href="/public_html/employee/employee.php"
       class="flex items-center gap-3 px-3 py-2 rounded sidebar-link 
       <?= isActive('/employee/') ? 'bg-gray-700 text-white font-semibold' : 'hover:bg-gray-700' ?>">
      <i data-lucide="users" class="w-5 h-5"></i>
      <span class="sidebar-text">Employee</span>
    </a>
  <?php endif; ?>

  <!-- Dashboard -->
  <a href="/public_html/timesheet/dashboard.php"
     class="flex items-center gap-3 px-3 py-2 rounded sidebar-link 
     <?= isActive('/timesheet/dashboard.php') ? 'bg-gray-700 text-white font-semibold' : 'hover:bg-gray-700' ?>">
    <i data-lucide="home" class="w-5 h-5"></i>
    <span class="sidebar-text">Dashboard</span>
  </a>

  <!-- Time and Attendance -->
  <a href="/public_html/timeAndattendance/time.php"
     class="flex items-center gap-3 px-3 py-2 rounded sidebar-link 
     <?= isActive('/timeAndattendance/') ? 'bg-gray-700 text-white font-semibold' : 'hover:bg-gray-700' ?>">
    <i data-lucide="clock" class="w-5 h-5"></i>
    <span class="sidebar-text">Time and Attendance</span>
  </a>

  <!-- Shift & Schedule -->
  <a href="/public_html/shift/assignShift.php"
     class="flex items-center gap-3 px-3 py-2 rounded sidebar-link 
     <?= isActive('/shift/') ? 'bg-gray-700 text-white font-semibold' : 'hover:bg-gray-700' ?>">
    <i data-lucide="calendar-range" class="w-5 h-5"></i>
    <span class="sidebar-text">Shift & Schedule</span>
  </a>

  <!-- Timesheet -->
  <a href="/public_html/timesheet/timesheet.php"
     class="flex items-center gap-3 px-3 py-2 rounded sidebar-link 
     <?= (isActive('/timesheet/timesheet.php') || 
          isActive('/timesheet/timesheetReport.php') || 
          isActive('/timesheet/timesheet15day.php')) 
          ? 'bg-gray-700 text-white font-semibold' 
          : 'hover:bg-gray-700' ?>">
    <i data-lucide="file-text" class="w-5 h-5"></i>
    <span class="sidebar-text">Timesheet</span>
  </a>

  <!-- Leave Management -->
  <a href="/public_html/leave/assignLeave.php"
     class="flex items-center gap-3 px-3 py-2 rounded sidebar-link 
     <?= isActive('/leave/') ? 'bg-gray-700 text-white font-semibold' : 'hover:bg-gray-700' ?>">
    <i data-lucide="plane" class="w-5 h-5"></i>
    <span class="sidebar-text">Leave Management</span>
  </a>

  <!-- Claims & Reimbursement -->
  <a href="/public_html/claims/viewAssignClaim.php"
     class="flex items-center gap-3 px-3 py-2 rounded sidebar-link 
     <?= isActive('/claims/') ? 'bg-gray-700 text-white font-semibold' : 'hover:bg-gray-700' ?>">
    <i data-lucide="dollar-sign" class="w-5 h-5"></i>
    <span class="sidebar-text whitespace-nowrap">Claims & Reimbursement</span>
  </a>

  <!-- User Management (Admin/Manager only) -->
  <?php if (in_array($roles, ['Admin', 'Manager'])): ?>
    <a href="/public_html/user/userProfile.php"
       class="flex items-center gap-3 px-3 py-2 rounded sidebar-link 
       <?= isActive('/user/') ? 'bg-gray-700 text-white font-semibold' : 'hover:bg-gray-700' ?>">
      <i data-lucide="user-plus" class="w-5 h-5"></i>
      <span class="sidebar-text">User Management</span>
    </a>
  <?php endif; ?>
</nav>
</div>

<!-- Mobile menu overlay -->
<div id="mobile-menu-overlay"></div>

<!-- Sidebar search script -->
<script>
  const searchInput = document.getElementById('sidebarSearch');
  searchInput.addEventListener('keyup', function() {
    const filter = searchInput.value.toLowerCase();
    const links = document.querySelectorAll('.sidebar-link');
    links.forEach(link => {
      const text = link.querySelector('.sidebar-text').textContent.toLowerCase();
      link.style.display = text.includes(filter) ? '' : 'none';
    });
  });
</script>