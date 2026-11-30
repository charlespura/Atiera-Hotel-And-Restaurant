<nav id="navbar-container" class="module-nav flex flex-wrap relative" aria-label="Time and attendance navigation">

        <?php
require_once __DIR__ . '/../../app/Support/navigation.php';
 if ($roles !== 'Employee'): ?>
        <?php endif; ?>
        
        <a href="<?= hr3_url() ?>/timeAndattendance/time.php"
           class="flex items-center gap-2 px-3 py-2 rounded hover:bg-gray-700 text-white group">
           <i data-lucide="clock" class="w-4 h-4 text-blue-400 group-hover:text-blue-300 transition-colors"></i>
           <span>Attendance Log</span>
        </a>
        
        <?php
        if (in_array($roles, ['Admin'])): 
        ?>
        <a href="<?= hr3_url() ?>/timeAndattendance/timeAnomaly.php"
           class="flex items-center gap-2 px-3 py-2 rounded hover:bg-gray-700 text-white group">
           <i data-lucide="alert-triangle" class="w-4 h-4 text-amber-400 group-hover:text-amber-300 transition-colors"></i>
           <span>Attendance Anomaly</span>
        </a>
             <a href="<?= hr3_url() ?>/timeAndattendance/absenceManagement.php"
           class="flex items-center gap-2 px-3 py-2 rounded hover:bg-gray-700 text-white group">
           <i data-lucide="alert-circle" class="w-4 h-4 text-amber-400 group-hover:text-amber-300 transition-colors"></i>
           <span>Absence Management</span>
        </a>
        <?php // The Python face service page is the main clock-in; the old Face++ page (clockin.php) is kept, linked from its footer. ?>
        <a href="<?= hr3_url() ?>/timeCheck/clockinPython.php"
           target="_blank"
           rel="noopener noreferrer"
           class="flex items-center gap-2 px-3 py-2 rounded hover:bg-gray-700 text-white group">
           <i data-lucide="scan-face" class="w-4 h-4 text-purple-400 group-hover:text-purple-300 transition-colors"></i>
           <span>Face Recognition</span>
        </a>

        <a href="/GithubProject/CCtvmonitoring/cctvmonitoring.php"
           target="_blank"
           rel="noopener noreferrer"
           class="flex items-center gap-2 px-3 py-2 rounded hover:bg-gray-700 text-white group">
           <i data-lucide="camera" class="w-4 h-4 text-purple-400 group-hover:text-purple-300 transition-colors"></i>
           <span>CCTV Monitoring</span>
        </a>

        <div class="module-nav-dropdown relative">
            <button id="configBtn" type="button" data-module-nav-toggle aria-controls="configMenu" aria-expanded="false" class="flex items-center gap-2 px-3 py-2 rounded hover:bg-gray-700 text-white group">
                <i data-lucide="settings" class="w-4 h-4 text-slate-400 group-hover:text-slate-300 transition-colors"></i>
                <span>Configure</span>
                <i data-lucide="chevron-down" class="w-4 h-4 transition-transform text-slate-400 group-hover:text-slate-300" id="configArrow"></i>
            </button>

            <!-- Dropdown inside navbar - Fixed duplicate IDs -->
            <div id="configMenu" class="module-nav-menu hidden absolute bg-gray-800 border border-gray-700 rounded-lg shadow-lg p-2 space-y-2 w-48 z-50">
                <a href="<?= hr3_url() ?>/timeCheck/setOfficeLocation.php" class="dropdown-link flex items-center gap-2 px-3 py-2 rounded hover:bg-gray-700 text-white group">
                    <i data-lucide="map-pin" class="w-4 h-4 text-green-400 group-hover:text-green-300 transition-colors"></i>
                    <span>Add Allowed Location</span>
                </a>
                <!-- <a href="<?= hr3_url() ?>/timesheet/manageAllowedLocation.php" class="dropdown-link flex items-center gap-2 px-3 py-2 rounded hover:bg-gray-700 text-white group">
                    <i data-lucide="edit-3" class="w-4 h-4 text-indigo-400 group-hover:text-indigo-300 transition-colors"></i>
                    <span>Manage Allowed Location</span>
                </a> -->
            </div>
        </div>
        
        <?php 
        endif; 
        ?>

</nav>
