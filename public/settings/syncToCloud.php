<?php
require_once __DIR__ . '/../../bootstrap/app.php';

error_reporting(E_ALL);
ini_set('display_errors', 1);

require_once __DIR__ . '/../../config/heartbeat.php';
updateModuleHeartbeat('Sync To Cloud');
?>
<?php if (session_status() === PHP_SESSION_NONE) { session_start(); } ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Settings | Sync To Cloud</title>
    <script src="https://unpkg.com/lucide@latest"></script>
    <link rel="icon" type="image/png" href="../picture/logo2.png" />
    <script>
        document.addEventListener("DOMContentLoaded", () => lucide.createIcons());
    </script>
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<?php include __DIR__ . '/../../resources/views/partials/assets.php'; ?>
</head>

<body class="h-screen overflow-hidden">
<div class="flex h-full">

    <?php include __DIR__ . '/../../resources/views/layouts/sidebar.php'; ?>

    <div class="flex-1 flex flex-col overflow-y-auto">
        <main class="p-6 space-y-4">
            <div class="flex items-center justify-between border-b">
                <h2 class="text-xl font-semibold text-gray-800 mt-4">Setting | Sync To Cloud</h2>
                <?php include __DIR__ . '/../../resources/views/layouts/header.php'; ?>
            </div>

      <?php include __DIR__ . '/../user/settingNavbar.php'; ?>
        </main>

        <div class="bg-white shadow-md rounded-2xl p-10 w-full mx-auto">

            <div class="flex justify-between items-center mb-6">
                <h3 class="text-lg font-semibold text-gray-800">
                    Timesheet Sync to Cloud
                </h3>
                <a href="../timesheet/timesheetSync.php"
                   class="bg-blue-500 hover:bg-blue-600 text-white font-semibold py-2 px-4 rounded-lg">
                    Sync Now
                </a>
            </div>

            <?php if (isset($_GET['status'])): ?>
                <?php if ($_GET['status'] === 'success'): ?>
                    <div class="bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded mb-4">
                        <strong>Success!</strong> Timesheet synced successfully.
                    </div>
                <?php elseif ($_GET['status'] === 'partial'): ?>
                    <div class="bg-yellow-100 border border-yellow-400 text-yellow-700 px-4 py-3 rounded mb-4">
                        <strong>Partial Sync!</strong> Some records failed.
                    </div>
                <?php else: ?>
                    <div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded mb-4">
                        <strong>Error!</strong> Sync failed.
                    </div>
                <?php endif; ?>
            <?php endif; ?>

        </div>
    </div>
</div>
</body>
</html>


