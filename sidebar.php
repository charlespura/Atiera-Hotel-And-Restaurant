<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
?>


<?php
include __DIR__ . '/userDelete.php';

require_once __DIR__ . '/emailVerify.php';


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

/* Smooth animation AFTER paint */
#sidebar {
  transition: width 0.3s ease;
}

  </style>
</head>


<body class="flex">
<!-- Mobile menu button -->
<!-- <div class="md:hidden fixed top-4 left-4 z-30">
  <button 
    id="mobile-menu-button" 
    class="bg-gray-800 text-white p-2 rounded-md shadow-md focus:outline-none focus:ring-2 focus:ring-gray-500 transition-all duration-300"
  >
    <i data-lucide="menu" class="w-6 h-6"></i>
  </button>
</div> -->

<!-- Mobile menu button with line matching menu background -->
<div id="mobile-menu-container" class="md:hidden fixed top-0 left-0 h-screen z-30 flex flex-col items-center cursor-pointer ">
  <div class="w-1.5 bg-gray-800 h-full"></div>
<button 
  id="mobile-menu-button" 
  class="absolute left-0 top-[45%] transform -translate-y-1/2 bg-gray-800 text-white p-1 rounded-md shadow-md flex items-center justify-center gap-1  focus:outline-none focus:ring-2 focus:ring-gray-500 transition-all duration-300"
>
  <i data-lucide="chevron-right" class="w-4 h-4"></i>
  <span class="sr-only">Open menu</span>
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
  <div class="flex items-center justify-between  border-b border-gray-700">
    
    <a href="/public_html/timesheet/dashboard.php">
      <img src="../picture/logo.png" alt="Logo" class="ml-10 h-20 sidebar-logo-expanded" />
    </a>
    <a href="/public_html/timesheet/dashboard.php">
      <img src="../picture/logo2.png" alt="Logo" class="h-20 sidebar-logo-collapsed hidden" />
    </a>
  </div>


<!-- <script>
document.addEventListener("DOMContentLoaded", function () {
  const toggleBtn = document.getElementById("sidebar-toggle");
  const sidebar = document.getElementById("sidebar");
  const logoExpanded = document.querySelector(".sidebar-logo-expanded");
  const logoCollapsed = document.querySelector(".sidebar-logo-collapsed");
  const sidebarText = document.querySelectorAll(".sidebar-text");
  const chevronLeft = document.querySelector(".chevron-left");
  const chevronRight = document.querySelector(".chevron-right");
  const mobileMenuButton = document.getElementById("mobile-menu-button");
  const mobileMenuOverlay = document.getElementById("mobile-menu-overlay");

  // Load saved state from localStorage, default to true (open) if not set
  let isOpen = localStorage.getItem('sidebarState') !== 'closed';

  // Initialize sidebar based on saved state
  function initializeSidebar() {
    if (!sidebar) return;

    // Apply initial classes based on saved state
    sidebar.classList.toggle("w-64", isOpen);
    sidebar.classList.toggle("w-20", !isOpen);
    sidebar.classList.toggle("overflow-hidden", !isOpen);

    if (logoExpanded && logoCollapsed) {
      logoExpanded.classList.toggle("hidden", !isOpen);
      logoCollapsed.classList.toggle("hidden", isOpen);
    }

    sidebarText.forEach(el => {
      el.classList.toggle("hidden", !isOpen);
    });

    // Chevrons only on desktop
    if (window.innerWidth >= 768 && chevronLeft && chevronRight) {
      chevronLeft.classList.toggle("hidden", !isOpen);
      chevronRight.classList.toggle("hidden", isOpen);
    }

    const icon = toggleBtn ? toggleBtn.querySelector("i") : null;
    if (icon) {
      icon.classList.toggle("rotate-180", !isOpen);
    }
  }

  // Run initialization on page load
  initializeSidebar();

  // Desktop sidebar toggle
  if (toggleBtn) {
    toggleBtn.addEventListener("click", () => {
      isOpen = !isOpen;

      sidebar.classList.toggle("w-64", isOpen);
      sidebar.classList.toggle("w-20", !isOpen);
      sidebar.classList.toggle("overflow-hidden", !isOpen);

      if (logoExpanded && logoCollapsed) {
        logoExpanded.classList.toggle("hidden", !isOpen);
        logoCollapsed.classList.toggle("hidden", isOpen);
      }

      sidebarText.forEach(el => {
        el.classList.toggle("hidden", !isOpen);
      });

      // Chevrons only on desktop
      if (window.innerWidth >= 768 && chevronLeft && chevronRight) {
        chevronLeft.classList.toggle("hidden", !isOpen);
        chevronRight.classList.toggle("hidden", isOpen);
      }

      const icon = toggleBtn.querySelector("i");
      if (icon) {
        icon.classList.toggle("rotate-180");
      }

      // Save state to localStorage
      localStorage.setItem('sidebarState', isOpen ? 'open' : 'closed');
    });
  }

  // Mobile menu toggle (hamburger button)
  if (mobileMenuButton) {
    mobileMenuButton.addEventListener("click", (e) => {
      e.stopPropagation(); // Prevent container click
      sidebar.classList.toggle("sidebar-open");
    });
  }

  if (mobileMenuOverlay) {
    mobileMenuOverlay.addEventListener("click", () => {
      sidebar.classList.remove("sidebar-open");
    });
  }

  // Initialize Lucide icons
  if (typeof lucide !== "undefined" && lucide.createIcons) {
    lucide.createIcons();
  }
});

const mobileMenuContainer = document.getElementById("mobile-menu-container");

if (mobileMenuContainer) {
  mobileMenuContainer.addEventListener("click", () => {
    sidebar.classList.toggle("sidebar-open");
  });
}

// Optional: Add a reset function for testing
function resetSidebarState() {
  localStorage.removeItem('sidebarState');
  location.reload();
}
</script> -->


    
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

  <div class=" py-2 relative">
    <i data-lucide="search" class="pr-2 absolute left-6 top-1/2 transform -translate-y-1/2 w-5 h-5 text-gray-400"></i>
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
  <?php if (in_array($roles, ['Admin'])): ?>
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

  
<script>
document.addEventListener('DOMContentLoaded', () => {
  const sidebar = document.getElementById('sidebar');
  const toggleBtn = document.getElementById('sidebar-toggle');
  const root = document.documentElement;

  // Sync sidebar class (NO animation on load)
  if (root.classList.contains('sidebar-collapsed')) {
    sidebar.classList.add('collapsed');
  }

  toggleBtn.addEventListener('click', () => {
    const isCollapsed = root.classList.toggle('sidebar-collapsed');

    sidebar.classList.toggle('collapsed', isCollapsed);
    localStorage.setItem(
      'sidebar_state',
      isCollapsed ? 'collapsed' : 'expanded'
    );
  });
});
</script>
<script>
document.addEventListener("DOMContentLoaded", function () {
  const sidebar = document.getElementById("sidebar");
  const toggleBtn = document.getElementById("sidebar-toggle");
  const root = document.documentElement;

  const logoExpanded = document.querySelector(".sidebar-logo-expanded");
  const logoCollapsed = document.querySelector(".sidebar-logo-collapsed");
  const sidebarText = document.querySelectorAll(".sidebar-text");
  const chevronLeft = document.querySelector(".chevron-left");
  const chevronRight = document.querySelector(".chevron-right");

  const mobileMenuButton = document.getElementById("mobile-menu-button");
  const mobileMenuOverlay = document.getElementById("mobile-menu-overlay");

  // ✅ Read state applied BEFORE paint
  let isOpen = !root.classList.contains("sidebar-collapsed");

  function applyState(animate = true) {
    sidebar.classList.toggle("w-64", isOpen);
    sidebar.classList.toggle("w-20", !isOpen);
    sidebar.classList.toggle("overflow-hidden", !isOpen);

    if (logoExpanded && logoCollapsed) {
      logoExpanded.classList.toggle("hidden", !isOpen);
      logoCollapsed.classList.toggle("hidden", isOpen);
    }

    sidebarText.forEach(el => el.classList.toggle("hidden", !isOpen));

    if (window.innerWidth >= 768 && chevronLeft && chevronRight) {
      chevronLeft.classList.toggle("hidden", !isOpen);
      chevronRight.classList.toggle("hidden", isOpen);
    }

    if (!animate) {
      sidebar.style.transition = "none";
      requestAnimationFrame(() => sidebar.style.transition = "");
    }
  }

  // ✅ Initialize WITHOUT animation
  applyState(false);

  // ✅ Desktop toggle
  toggleBtn?.addEventListener("click", () => {
    isOpen = !isOpen;
    root.classList.toggle("sidebar-collapsed", !isOpen);
    localStorage.setItem("sidebarState", isOpen ? "open" : "closed");
    applyState();
  });

  // ✅ Mobile toggle
  mobileMenuButton?.addEventListener("click", e => {
    e.stopPropagation();
    sidebar.classList.toggle("sidebar-open");
  });

  mobileMenuOverlay?.addEventListener("click", () => {
    sidebar.classList.remove("sidebar-open");
  });

  // ✅ Lucide icons
  if (window.lucide?.createIcons) {
    lucide.createIcons();
  }
});
</script>

</body>
</html>

