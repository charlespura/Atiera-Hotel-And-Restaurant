<nav class="module-nav flex flex-wrap relative" aria-label="Shift and schedule navigation">

    <?php $currentShiftPage = basename($_SERVER['PHP_SELF'] ?? ''); ?>

    <a href="assignShift.php" <?= $currentShiftPage === 'assignShift.php' ? 'aria-current="page"' : '' ?> class="flex items-center gap-2 px-3 py-2 rounded hover:bg-gray-700 text-white group <?= $currentShiftPage === 'assignShift.php' ? 'is-active' : '' ?>">
        <i data-lucide="calendar-range" class="w-4 h-4 text-blue-400 group-hover:text-blue-300 transition-colors"></i>
        <?php if(in_array($roles, ['Admin','Manager'])): ?>
            <span>Assign Shift</span>
        <?php elseif(in_array($roles, ['Employee'])): ?>
            <span>My Shift</span>
        <?php endif; ?>
    </a>

    <?php if(in_array($roles, ['Admin','Manager'])): ?>
    <a href="viewShift.php" class="flex items-center gap-2 px-3 py-2 rounded hover:bg-gray-700 text-white group">
        <i data-lucide="calendar" class="w-4 h-4 text-green-400 group-hover:text-green-300 transition-colors"></i>
        <span>View Shift</span>
    </a>
    <a href="noShift.php" class="flex items-center gap-2 px-3 py-2 rounded hover:bg-gray-700 text-white group">
        <i data-lucide="calendar-x" class="w-4 h-4 text-red-400 group-hover:text-red-300 transition-colors"></i>
        <span>No Shift Employee</span>
    </a>
       <a href="shiftAutoBalance.php" class="flex items-center gap-2 px-3 py-2 rounded hover:bg-gray-700 text-white group">
        <i data-lucide="scale" class="w-4 h-4 text-purple-400 group-hover:text-purple-300 transition-colors"></i>
        <span>Shift Auto Balance</span>
    </a>
    <?php endif; ?>

    <a href="reqShift.php" class="flex items-center gap-2 px-3 py-2 rounded hover:bg-gray-700 text-white group">
        <i data-lucide="file-text" class="w-4 h-4 text-amber-400 group-hover:text-amber-300 transition-colors"></i>
        <?php if(in_array($roles, ['Admin','Manager'])): ?>
            <span>View Request Shift</span>
        <?php elseif(in_array($roles, ['Employee'])): ?>
            <span>Request Shift</span>
        <?php endif; ?>
    </a>

    <?php if(in_array($roles, ['Admin','Manager'])): ?>
    <div class="module-nav-dropdown relative">
        <button id="configBtn" type="button" data-module-nav-toggle aria-controls="configMenu" aria-expanded="false" class="flex items-center gap-2 px-3 py-2 rounded hover:bg-gray-700 text-white group">
            <i data-lucide="settings" class="w-4 h-4 text-slate-400 group-hover:text-slate-300 transition-colors"></i>
            <span>Configure</span>
            <i data-lucide="chevron-down" class="w-4 h-4 transition-transform text-slate-400 group-hover:text-slate-300" id="configArrow"></i>
        </button>

        <!-- Dropdown inside navbar -->
        <div id="configMenu" class="module-nav-menu hidden absolute bg-gray-800 border border-gray-700 rounded-lg shadow-lg p-2 space-y-2 w-48 z-50">
            <a href="addShift.php" class="block px-3 py-2 rounded hover:bg-gray-700 text-white group">
                <i data-lucide="plus-circle" class="w-4 h-4 inline mr-2 text-blue-400 group-hover:text-blue-300 transition-colors"></i>
                <span>Add Shift</span>
            </a>
            <a href="reqType.php" class="block px-3 py-2 rounded hover:bg-gray-700 text-white group">
                <i data-lucide="list-checks" class="w-4 h-4 inline mr-2 text-green-400 group-hover:text-green-300 transition-colors"></i>
                <span>Request Type</span>
            </a>
            <a href="statusType.php" class="block px-3 py-2 rounded hover:bg-gray-700 text-white group">
                <i data-lucide="badge-check" class="w-4 h-4 inline mr-2 text-purple-400 group-hover:text-purple-300 transition-colors"></i>
                <span>Status Type</span>
            </a>
               <a href="holiday.php" class="block px-3 py-2 rounded hover:bg-gray-700 text-white group">
                <i data-lucide="calendar" class="w-4 h-4 inline mr-2 text-purple-400 group-hover:text-purple-300 transition-colors"></i>
                <span>Holiday</span>
            </a>
        </div>
    </div>
    <?php endif; ?>

</nav>

<!-- Lucide Icons Script -->
<script src="https://unpkg.com/lucide@latest"></script>
