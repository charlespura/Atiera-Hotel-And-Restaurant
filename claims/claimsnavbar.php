<div id="claimsnavbar" class="bg-gray-800 px-4 py-3 flex flex-wrap md:flex-nowrap gap-2 text-sm font-medium text-white rounded-b-md overflow-x-auto relative">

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

    <a href="viewAssignClaim.php"
       class="flex items-center gap-2 px-3 py-2 rounded hover:bg-gray-700 text-white">
       <i data-lucide="calendar-range" class="w-4 h-4"></i>
       <?php if (in_array($roles, ['Admin', 'Manager'])): ?>
           <span>Employee Claims</span>
       <?php elseif ($roles === 'Employee'): ?>
           <span>My Claims</span>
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

            <div id="configMenu"
                 class="hidden fixed bg-gray-800 border border-gray-700 rounded-lg shadow-lg p-2 space-y-2 w-48 z-50"
                 style="top:0; left:0;">
                <a href="eventType.php"
                   class="block px-3 py-2 rounded hover:bg-gray-700 text-white">
                   Event Type
                </a>
                <a href="expensesType.php"
                   class="block px-3 py-2 rounded hover:bg-gray-700 text-white">
                   Expenses Type
                </a>
            </div>
        </div>
    <?php endif; ?>

</div>


<script>
const btn = document.getElementById("configBtn");
const menu = document.getElementById("configMenu");
const arrow = document.getElementById("configArrow");

btn.addEventListener("click", (e) => {
    e.preventDefault();
    menu.classList.toggle("hidden");
    arrow.classList.toggle("rotate-180");

    // Position dropdown below the button
    const rect = btn.getBoundingClientRect();
    menu.style.top = rect.bottom + window.scrollY + "px";
    menu.style.left = rect.left + window.scrollX + "px";
});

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
<script>
// --- Active Link Highlighting for Claims Navbar ---
const currentFile = window.location.pathname.split("/").pop(); // Get current file name

// Highlight main navbar links
document.querySelectorAll('#claimsnavbar > a').forEach(link => {
    const linkHref = link.getAttribute('href').split("?")[0]; // ignore query params
    if(linkHref === currentFile) {
        link.classList.add('bg-gray-700', 'font-semibold');
    }
});

// Highlight dropdown links and open dropdown if active
document.querySelectorAll('#configMenu a').forEach(link => {
    const linkHref = link.getAttribute('href').split("?")[0]; // ignore query params
    if(linkHref === currentFile) {
        // Highlight the dropdown link
        link.classList.add('bg-gray-700', 'font-semibold');

        // Highlight the parent dropdown button
        if(btn) btn.classList.add('bg-gray-700', 'font-semibold');

        // Make sure the dropdown is open
        if(menu) menu.classList.remove('hidden');
        if(arrow) arrow.classList.add('rotate-180');

        // Position the dropdown below the button
        const rect = btn.getBoundingClientRect();
        menu.style.top = rect.bottom + window.scrollY + "px";
        menu.style.left = rect.left + window.scrollX + "px";
    }
});
</script>
