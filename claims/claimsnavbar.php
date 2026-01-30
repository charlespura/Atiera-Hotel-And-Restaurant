<div id="claimsnavbar" class="bg-gray-800 px-4 py-3 flex flex-wrap md:flex-nowrap gap-2 text-sm font-medium text-white rounded-b-md overflow-x-visible relative">


   <a href="viewAssignClaim.php"
       class="flex items-center gap-2 px-3 py-2 rounded hover:bg-gray-700 text-white">
       <i data-lucide="calendar-range" class="w-4 h-4"></i>
       <?php if (in_array($roles, ['Admin', 'Manager'])): ?>
           <span>Employee Claims</span>
       <?php elseif ($roles === 'Employee'): ?>
           <span>My Claims</span>
       <?php endif; ?>
    </a>
    <!-- Claims Links -->
    <a href="claims.php?reset=1"
       class="flex items-center gap-2 px-3 py-2 rounded hover:bg-gray-700 text-white">
       <i data-lucide="calendar-range" class="w-4 h-4"></i>
       <?php if (in_array($roles, ['Admin', 'Manager'])): ?>
           <span>Assign Claims</span>
       <?php elseif ($roles === 'Employee'): ?>
           <span>Submit Claims</span>
       <?php endif; ?>
    </a>

 

    <!-- Configure dropdown only for Admin/Manager -->
<?php if (in_array($roles, ['Admin', 'Manager'])): ?>
    <div class="relative inline-block text-left">
        <button id="configBtn" type="button"
            class="flex items-center gap-2 px-3 py-2 rounded hover:bg-gray-700 text-white">
            <i data-lucide="settings" class="w-4 h-4"></i>
            <span>Configure</span>
            <i data-lucide="chevron-down" class="w-4 h-4 transition-transform" id="configArrow"></i>
        </button>

        <!-- Dropdown inside navbar -->
        <div id="configMenu" class="hidden absolute bg-gray-800 border border-gray-700 rounded-lg shadow-lg p-2 space-y-2 w-48 z-50">
            <a href="eventType.php" class="block px-3 py-2 rounded hover:bg-gray-700 text-white">Event Type</a>
            <a href="expensesType.php" class="block px-3 py-2 rounded hover:bg-gray-700 text-white">Expenses Type</a>
             <a href="claimsView.php" class="block px-3 py-2 rounded hover:bg-gray-700 text-white">Claims Budget Summary</a>
        </div>
    </div>
<?php endif; ?>

</div>

<script>
const btn = document.getElementById("configBtn");
const menu = document.getElementById("configMenu");
const arrow = document.getElementById("configArrow");

// Function to position dropdown relative to button inside navbar
function positionDropdown() {
    if(!btn || !menu) return;
    menu.style.top = (btn.offsetTop + btn.offsetHeight) + "px";
    menu.style.left = btn.offsetLeft + "px";
}

// Toggle dropdown
btn.addEventListener("click", (e) => {
    e.preventDefault();
    menu.classList.toggle("hidden");
    arrow.classList.toggle("rotate-180");
    positionDropdown();
});

// Update position on scroll and resize
window.addEventListener("scroll", positionDropdown);
window.addEventListener("resize", positionDropdown);

// Close dropdown when clicking outside
document.addEventListener("click", (e) => {
    if(!btn.contains(e.target) && !menu.contains(e.target)){
        menu.classList.add("hidden");
        arrow.classList.remove("rotate-180");
    }
});

// Active Link Highlighting
const currentFile = window.location.pathname.split("/").pop();

// Highlight main navbar links
document.querySelectorAll('#claimsnavbar > a').forEach(link => {
    const linkHref = link.getAttribute('href').split("?")[0]; // ignore query params
    if(linkHref === currentFile){
        link.classList.add('bg-gray-700','font-semibold');
    }
});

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


// Initialize Lucide icons
if(typeof lucide !== "undefined" && lucide.createIcons){
    lucide.createIcons();
}
</script>

<style>
/* Ensure dropdown can escape horizontal overflow */
.overflow-x-auto {
    overflow-x: visible;
}
</style>
