<div class="bg-gray-800 px-4 py-3 flex flex-wrap md:flex-nowrap gap-2 text-sm font-medium text-white rounded-b-md relative">

    <!-- Actual Nav Items -->
    <div id="navbar-container" class="flex flex-wrap md:flex-nowrap gap-2">
        <?php if ($roles !== 'Employee'): ?>
        <?php endif; ?>
        
        <a href="time.php"
           class="flex items-center gap-2 px-3 py-2 rounded hover:bg-gray-700 text-white">
           <i data-lucide="calendar-range" class="w-4 h-4"></i>
           <span>Attendance Log</span>
        </a>
        
        <a href="timeAnomaly.php"
           class="flex items-center gap-2 px-3 py-2 rounded hover:bg-gray-700 text-white">
           <i data-lucide="calendar-range" class="w-4 h-4"></i>
           <span>Attendance Anomaly</span>
        </a>

<?php
// Assume $roles contains the role of the currently logged-in user
// e.g., $roles = $_SESSION['user_role'];

if (in_array($roles, ['Admin'])): 
?>
        <?php 
else: 
  
endif; 
?>
    </div>

    <!-- Skeleton Loader (hidden by default) -->
    <div id="navbar-skeleton" class="hidden flex flex-wrap md:flex-nowrap gap-2 w-full md:w-auto">
        <div class="h-8 w-32 bg-gray-600 rounded animate-pulse"></div>
        <div class="h-8 w-40 bg-gray-600 rounded animate-pulse"></div>
        <div class="h-8 w-24 bg-gray-600 rounded animate-pulse"></div>
    </div>

</div>

<script>

const btn = document.getElementById("configBtn");
const menu = document.getElementById("configMenu");
const arrow = document.getElementById("configArrow");

// Only attach events if the elements exist
if(btn && menu && arrow) {
    btn.addEventListener("click", (e) => {
        e.preventDefault();
        menu.classList.toggle("hidden");
        arrow.classList.toggle("rotate-180");
    });

    document.addEventListener("click", (e) => {
        if (!btn.contains(e.target) && !menu.contains(e.target)) {
            menu.classList.add("hidden");
            arrow.classList.remove("rotate-180");
        }
    });
}

// --- Skeleton Toggle for Offline Mode ---
function toggleNavbarSkeleton(showSkeleton) {
    const navbar = document.getElementById("navbar-container");
    const skeleton = document.getElementById("navbar-skeleton");

    if (showSkeleton) {
        navbar.classList.add("hidden");
        skeleton.classList.remove("hidden");
    } else {
        navbar.classList.remove("hidden");
        skeleton.classList.add("hidden");
    }
}

// Initial state
toggleNavbarSkeleton(!navigator.onLine);

// Listen for online/offline changes
window.addEventListener("offline", () => toggleNavbarSkeleton(true));
window.addEventListener("online", () => toggleNavbarSkeleton(false));
</script>
<script>
// --- Highlight active link ---
const currentPath = window.location.pathname.split("/").pop(); // get the current filename

// Highlight main nav links
document.querySelectorAll("#navbar-container > a").forEach(link => {
    if(link.getAttribute("href") === currentPath) {
        link.classList.add("bg-gray-700", "font-semibold");
    }
});

// Highlight dropdown links and parent button
document.querySelectorAll("#configMenu a").forEach(link => {
    if(link.getAttribute("href") === currentPath) {
        // Highlight the link
        link.classList.add("bg-gray-700", "font-semibold");
        
        // Open the parent dropdown
        if(menu) {
            menu.classList.remove("hidden");
            if(arrow) arrow.classList.add("rotate-180");
        }

        // Highlight the parent button
        if(btn) {
            btn.classList.add("bg-gray-700", "font-semibold");
        }
    }
});
</script>
