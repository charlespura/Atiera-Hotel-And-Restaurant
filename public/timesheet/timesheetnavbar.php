<nav class="module-nav flex flex-wrap relative" aria-label="Timesheet navigation">

    <a href="timesheet.php"
       class="flex items-center gap-2 px-3 py-2 rounded hover:bg-gray-700 text-white group">
       <i data-lucide="clock" class="w-4 h-4 text-blue-400 group-hover:text-blue-300 transition-colors"></i>
       <span>Timesheet</span>
    </a>
    
    <?php if ($roles !== 'Employee'): ?>
    
    <a href="timesheetReport.php"
       class="flex items-center gap-2 px-3 py-2 rounded hover:bg-gray-700 text-white group">
       <i data-lucide="bar-chart-2" class="w-4 h-4 text-green-400 group-hover:text-green-300 transition-colors"></i>
       <span>Report</span>
    </a>
    
    <a href="timesheet15day.php"
       class="flex items-center gap-2 px-3 py-2 rounded hover:bg-gray-700 text-white group">
       <i data-lucide="calendar-days" class="w-4 h-4 text-purple-400 group-hover:text-purple-300 transition-colors"></i>
       <span>Timesheet 15 days</span>
    </a>
    
    <?php endif; ?>
    
</nav>
