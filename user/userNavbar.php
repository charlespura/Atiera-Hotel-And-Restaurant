<?php
// Assume $roles contains the role of the currently logged-in user
// e.g., $roles = $_SESSION['user_role'];

if (in_array($roles, ['Admin', 'Manager'])): 
?>


<div class="bg-gray-800 px-4 py-3 flex flex-wrap md:flex-nowrap gap-2 text-sm font-medium text-white rounded-b-md relative">
     

      

      <a href="userProfile.php"
           class="flex items-center gap-2 px-3 py-2 rounded hover:bg-gray-700 text-white">
           <i data-lucide="calendar-range" class="w-4 h-4"></i>
           <span>User Profile</span>
        </a>

      <a href="userLog.php"
           class="flex items-center gap-2 px-3 py-2 rounded hover:bg-gray-700 text-white">
           <i data-lucide="calendar-range" class="w-4 h-4"></i>
           <span>User Log</span>
        </a>
        


<?php
// Assume $roles contains the role of the currently logged-in user
// e.g., $roles = $_SESSION['user_role'];

if (in_array($roles, ['Admin'])): 
?>

    <!-- Dropdown wrapper -->
    <div class="relative inline-block text-left">
        <button id="configBtn" type="button"
            class="flex items-center gap-2 px-3 py-2 rounded hover:bg-gray-700 text-white">
            <i data-lucide="settings" class="w-4 h-4"></i>
            <span>Configure</span>
            <i data-lucide="chevron-down" class="w-4 h-4 transition-transform" id="configArrow"></i>
        </button>

        <!-- Dropdown menu -->
        <div id="configMenu"
             class="hidden absolute mt-2 bg-gray-800 border border-gray-700 rounded-lg shadow-lg w-48 z-50">
            <a href="roleType.php"
               class="block px-3 py-2 rounded hover:bg-gray-700 text-white">Role Type</a>
        
        </div>
    </div>

        <?php 
else: 
  
endif; 
?>
</div>

<script>
const btn = document.getElementById("configBtn");
const menu = document.getElementById("configMenu");
const arrow = document.getElementById("configArrow");

btn.addEventListener("click", (e) => {
    e.preventDefault();
    menu.classList.toggle("hidden");
    arrow.classList.toggle("rotate-180");
});

// Close dropdown if clicked outside
document.addEventListener("click", (e) => {
    if (!btn.contains(e.target) && !menu.contains(e.target)) {
        menu.classList.add("hidden");
        arrow.classList.remove("rotate-180");
    }
});

// Initialize Lucide icons
if (typeof lucide !== "undefined" && lucide.createIcons) {
    lucide.createIcons();
}
</script>
  <?php 
else: 
  
endif; 
?>
<script>
// --- Active Link Highlighting for User Management Navbar ---
const currentFile = window.location.pathname.split("/").pop(); // Get current file name

// Highlight main navbar links
document.querySelectorAll('.bg-gray-800 > a').forEach(link => {
    const linkHref = link.getAttribute('href').split("?")[0]; // ignore query params
    if(linkHref === currentFile) {
        link.classList.add('bg-gray-700', 'font-semibold');
    }
});

// Highlight dropdown links and open dropdown if active
// document.querySelectorAll('#configMenu a').forEach(link => {
//     const linkHref = link.getAttribute('href').split("?")[0]; // ignore query params
//     if(linkHref === currentFile) {
//         // Highlight the dropdown link
//         link.classList.add('bg-gray-700', 'font-semibold');

//         // Highlight the parent dropdown button
//         if(btn) btn.classList.add('bg-gray-700', 'font-semibold');

//         // Show the dropdown naturally (absolute inside relative parent)
//         if(menu) menu.classList.remove('hidden');
//         if(arrow) arrow.classList.add('rotate-180');
//     }
// });

// Highlight dropdown links and open dropdown if active
document.querySelectorAll('#configMenu a').forEach(link => {
    const linkHref = link.getAttribute('href').split("?")[0]; // ignore query params
    if(linkHref === currentFile){
        link.classList.add('bg-gray-700','font-semibold');
        if(btn) btn.classList.add('bg-gray-700','font-semibold');
        // DO NOT open dropdown automatically
        // if(menu) menu.classList.remove('hidden');
        // if(arrow) arrow.classList.add('rotate-180');
    }
});

</script>
