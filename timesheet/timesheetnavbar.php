<div class="bg-gray-800 px-4 py-3 flex flex-wrap md:flex-nowrap gap-2 text-sm font-medium text-white rounded-b-md relative">
    <?php if ($roles !== 'Employee'): ?>
      
    <?php endif; ?>
      <a href="timesheet.php"
           class="flex items-center gap-2 px-3 py-2 rounded hover:bg-gray-700 text-white">
           <i data-lucide="calendar-range" class="w-4 h-4"></i>
           <span>Timesheet</span>
        </a>
              <a href="timesheetReport.php"
           class="flex items-center gap-2 px-3 py-2 rounded hover:bg-gray-700 text-white">
           <i data-lucide="calendar-range" class="w-4 h-4"></i>
           <span>Report</span>
        </a>
             <a href="timesheet15day.php"
           class="flex items-center gap-2 px-3 py-2 rounded hover:bg-gray-700 text-white">
           <i data-lucide="calendar-range" class="w-4 h-4"></i>
           <span>Timesheet 15 days</span>
        </a>
             <a href="timesheetSyncOnline.php"
           class="flex items-center gap-2 px-3 py-2 rounded hover:bg-gray-700 text-white">
           <i data-lucide="calendar-range" class="w-4 h-4"></i>
           <span>Sync From Online</span>
        </a>
        every 1 min 
   
</div>
<script>
// Highlight active link based on current page
const currentPage = window.location.pathname.split("/").pop(); // e.g., timesheet.php
const links = document.querySelectorAll('.bg-gray-800 a');

links.forEach(link => {
    const href = link.getAttribute('href');
    if (href === currentPage) {
        link.classList.add('bg-gray-700', 'font-semibold');
    }
});

// Initialize Lucide icons
if (typeof lucide !== "undefined" && lucide.createIcons) {
    lucide.createIcons();
}
</script>
