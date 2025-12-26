<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
?>


<?php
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
?>
<!-- Add JavaScript idle detection for better UX -->
<script>
(function() {
    let timer;
    const timeout = 15 * 60 * 1000; // 15 min in ms
 //const timeout = 15 * 1000; // 15 min in ms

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
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Sidebar</title>
  <script src="https://unpkg.com/lucide@latest"></script>
  <link rel="icon" type="image/png" href="picture/logo2.png" />
  
  <!-- Tailwind CDN -->
  <script src="https://cdn.tailwindcss.com"></script>
  <script src="https://unpkg.com/lucide@latest"></script>
  <link href="https://cdn.jsdelivr.net/npm/tailwindcss@2.2.19/dist/tailwind.min.css" rel="stylesheet">

  <style>
    @media (max-width: 768px) {
      #sidebar {
        position: fixed;
        left: -100%;
        z-index: 50;
        transition: left 0.3s ease;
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
      }
      #sidebar.sidebar-open ~ #mobile-menu-overlay {
        display: block;
      }
    }
  </style>
</head>


<body class="flex">
<!-- Mobile menu button -->
<div class="md:hidden fixed top-4 left-4 z-30">
  <button 
    id="mobile-menu-button" 
    class="bg-gray-800 text-white p-2 rounded-md shadow-md focus:outline-none focus:ring-2 focus:ring-gray-500 transition-all duration-300"
  >
    <i data-lucide="menu" class="w-6 h-6"></i>
  </button>
</div>

<style>
/* Prevent initial animation */
#sidebar {
  visibility: hidden;
}

#sidebar.initialized {
  visibility: visible;
}
</style>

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

  <script>
document.addEventListener("DOMContentLoaded", function () {
  const sidebar = document.getElementById("sidebar");
  const toggleBtn = document.getElementById("sidebar-toggle");
  const logoExpanded = document.querySelector(".sidebar-logo-expanded");
  const logoCollapsed = document.querySelector(".sidebar-logo-collapsed");
  const sidebarText = document.querySelectorAll(".sidebar-text");
  const chevronLeft = document.querySelector(".chevron-left");
  const chevronRight = document.querySelector(".chevron-right");
  const mobileMenuButton = document.getElementById("mobile-menu-button");
  const mobileMenuOverlay = document.getElementById("mobile-menu-overlay");

  // Mark sidebar as initialized to make it visible
  sidebar.classList.add("initialized");

  function isDesktop() {
    return window.innerWidth >= 768;
  }

  // -------- Desktop state --------
  let isOpen = localStorage.getItem("sidebarOpen") !== "false";

  function applyDesktopState(animate = true) {
    if (!animate) {
      // Remove transition for initial load
      sidebar.classList.remove("transition-all", "duration-300");
    }
    
    sidebar.classList.remove("sidebar-open"); // Remove mobile class
    sidebar.classList.toggle("w-64", isOpen);
    sidebar.classList.toggle("w-20", !isOpen);
    sidebar.classList.toggle("overflow-hidden", !isOpen);

    logoExpanded?.classList.toggle("hidden", !isOpen);
    logoCollapsed?.classList.toggle("hidden", isOpen);

    sidebarText.forEach(el => el.classList.toggle("hidden", !isOpen));

    chevronLeft?.classList.toggle("hidden", !isOpen);
    chevronRight?.classList.toggle("hidden", isOpen);
    
    if (!animate) {
      // Restore transition after a small delay
      setTimeout(() => {
        sidebar.classList.add("transition-all", "duration-300");
      }, 100);
    }
  }

  // Apply state immediately on load WITHOUT animation
  if (isDesktop()) {
    applyDesktopState(false); // false = no animation on initial load
  } else {
    // On mobile, ensure sidebar is in correct initial state
    sidebar.classList.remove("w-64", "w-20", "overflow-hidden");
  }

  toggleBtn?.addEventListener("click", () => {
    isOpen = !isOpen;
    localStorage.setItem("sidebarOpen", isOpen);
    applyDesktopState(true); // true = animate on user click
  });

  // -------- Mobile state --------
  let isMobileOpen = false;

  function applyMobileState() {
    sidebar.classList.toggle("sidebar-open", isMobileOpen);
  }

  mobileMenuButton?.addEventListener("click", () => {
    isMobileOpen = !isMobileOpen;
    applyMobileState();
  });

  mobileMenuOverlay?.addEventListener("click", () => {
    isMobileOpen = false;
    applyMobileState();
  });

  // Close mobile menu on link click
  document.querySelectorAll(".sidebar-link").forEach(link => {
    link.addEventListener("click", () => {
      if (!isDesktop()) {
        isMobileOpen = false;
        applyMobileState();
      }
    });
  });

  // -------- On window resize --------
  window.addEventListener("resize", () => {
    if (isDesktop()) {
      applyDesktopState(true); // Animate on resize
    } else {
      sidebar.classList.remove("w-64", "w-20", "overflow-hidden");
      logoExpanded?.classList.remove("hidden");
      logoCollapsed?.classList.add("hidden");
      sidebarText.forEach(el => el.classList.remove("hidden"));
      chevronLeft?.classList.remove("hidden");
      chevronRight?.classList.add("hidden");
    }
  });

  if (typeof lucide !== "undefined") {
    lucide.createIcons();
  }
});
</script>

    
    <?php include 'chatbot2.php'; ?>


    
<?php
$currentPage = basename($_SERVER['PHP_SELF']); // only file name, e.g. dashboard.php
?>
<?php
$currentPath = $_SERVER['REQUEST_URI']; // Full URI path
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
  // Helper function to check if the current path is inside a folder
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


  </div>

  <!-- Mobile menu overlay -->
  <div id="mobile-menu-overlay"></div>

</body>
</html>

