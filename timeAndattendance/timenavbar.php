<div class="bg-gray-800 px-4 py-3 flex flex-wrap md:flex-nowrap gap-2 text-sm font-medium text-white rounded-b-md relative">

    <!-- Actual Nav Items -->
    <div id="navbar-container" class="flex flex-wrap md:flex-nowrap gap-2">
        <?php if ($roles !== 'Employee'): ?>
        <?php endif; ?>
        
        <a href="/public_html/timeAndattendance/time.php"
           class="flex items-center gap-2 px-3 py-2 rounded hover:bg-gray-700 text-white">
           <i data-lucide="calendar-range" class="w-4 h-4"></i>
           <span>Attendance Log</span>
        </a>
           <?php
        if (in_array($roles, ['Admin'])): 
        ?>
        <a href="/public_html/timeAndattendance/timeAnomaly.php"
           class="flex items-center gap-2 px-3 py-2 rounded hover:bg-gray-700 text-white">
           <i data-lucide="calendar-range" class="w-4 h-4"></i>
           <span>Attendance Anomaly</span>
        </a>
  
     
     <a href="/public_html/timeCheck/clockin.php"
   target="_blank"
   rel="noopener noreferrer"
   class="flex items-center gap-2 px-3 py-2 rounded hover:bg-gray-700 text-white">
   <i data-lucide="camera" class="w-4 h-4"></i>
   <span>Face Recognition</span>
</a>

    <div class="relative inline-block text-left">
        <button id="configBtn" type="button" class="flex items-center gap-2 px-3 py-2 rounded hover:bg-gray-700 text-white">
            <i data-lucide="settings" class="w-4 h-4"></i>
            <span>Configure</span>
            <i data-lucide="chevron-down" class="w-4 h-4 transition-transform" id="configArrow"></i>
        </button>

        <!-- Dropdown inside navbar -->
        <div id="configMenu" class="hidden absolute bg-gray-800 border border-gray-700 rounded-lg shadow-lg p-2 space-y-2 w-48 z-50">
            <a href="/public_html/timeCheck/setOfficeLocation.php" class="block px-3 py-2 rounded hover:bg-gray-700 text-white">Add Allowed Location </a>
        </div>
         <div id="configMenu" class="hidden absolute bg-gray-800 border border-gray-700 rounded-lg shadow-lg p-2 space-y-2 w-48 z-50">
            <a href="/public_html/timeCheck/manageAllowedLocation.php" class="block px-3 py-2 rounded hover:bg-gray-700 text-white">Manage Allowed Location </a>
        </div>
   


</div>

        <?php 
        else: 
        endif; 
        ?>

    </div>

</div>

<script>
const btn = document.getElementById("configBtn");
const menu = document.getElementById("configMenu");
const arrow = document.getElementById("configArrow");

// Toggle dropdown
if(btn && menu && arrow){
    btn.addEventListener("click", e => {
        e.preventDefault();
        menu.classList.toggle("hidden");
        arrow.classList.toggle("rotate-180");
        menu.style.top = (btn.offsetTop + btn.offsetHeight) + "px";
        menu.style.left = btn.offsetLeft + "px";
    });

    // Close when clicking outside
    document.addEventListener("click", e => {
        if(!btn.contains(e.target) && !menu.contains(e.target)){
            menu.classList.add("hidden");
            arrow.classList.remove("rotate-180");
        }
    });

    // Reposition dropdown on scroll/resize
    window.addEventListener("scroll", () => {
        menu.style.top = (btn.offsetTop + btn.offsetHeight) + "px";
        menu.style.left = btn.offsetLeft + "px";
    });
    window.addEventListener("resize", () => {
        menu.style.top = (btn.offsetTop + btn.offsetHeight) + "px";
        menu.style.left = btn.offsetLeft + "px";
    });
}

// Highlight active link
const currentFile = window.location.pathname.split("/").pop();

document.querySelectorAll("#navbar-container > a").forEach(link => {
    if(link.getAttribute("href").split("/").pop() === currentFile){
        link.classList.add("bg-gray-700","font-semibold");
    }
});

document.querySelectorAll("#configMenu a").forEach(link => {
    if(link.getAttribute("href").split("/").pop() === currentFile){
        link.classList.add("bg-gray-700","font-semibold");
        menu.classList.remove("hidden");
        arrow.classList.add("rotate-180");
        btn.classList.add("bg-gray-700","font-semibold");
    }
});

// Initialize Lucide icons
if(typeof lucide !== "undefined" && lucide.createIcons){
    lucide.createIcons();
}

</script>

<script>
const btn = document.getElementById("configBtn");
const menu = document.getElementById("configMenu");
const arrow = document.getElementById("configArrow");

// Position dropdown relative to navbar button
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

// Reposition dropdown on scroll and resize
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

// Highlight top navbar links
document.querySelectorAll('.bg-gray-800 > a').forEach(link => {
    if(link.getAttribute('href') === currentFile){
        link.classList.add('bg-gray-700','font-semibold');
    }
});

// Highlight dropdown links without opening dropdown
document.querySelectorAll('#configMenu a').forEach(link => {
    if(link.getAttribute('href') === currentFile){
        link.classList.add('bg-gray-700','font-semibold'); // highlight active link
        if(btn) btn.classList.add('bg-gray-700','font-semibold'); // highlight button
        // Do NOT open dropdown automatically
        // if(menu) menu.classList.remove('hidden');
        // if(arrow) arrow.classList.add('rotate-180');
    }
});


// Initialize Lucide icons
if(typeof lucide !== "undefined" && lucide.createIcons){
    lucide.createIcons();
}
</script>
