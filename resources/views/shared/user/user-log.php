<?php
/**
 * shared/user/user-log.php, drawn by app/Http/Controllers/Shared/User/UserLogController.php.
 *
 * Values from the controller: none.
 */
?>


<!DOCTYPE html>
<html lang="en">
<head>
<?php hr_head('User Management | Login Logs'); ?>
  <script>
    document.addEventListener("DOMContentLoaded", function () {
      lucide.createIcons();
    });
  </script>
</head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('User Management | Login Logs', 'users'); ?>

<?php
// Fetch login counts and failed logins per day for the last 30 days
$days = 30;
$loginCounts = [];
$failedCounts = [];
for ($i = 0; $i < $days; $i++) {
    $loginCounts[$i] = 0;
    $failedCounts[$i] = 0;
}

$query = "
    SELECT DATE(login_time) AS login_date,
           SUM(login_status = 'SUCCESS') AS success_count,
           SUM(login_status = 'FAILED') AS failed_count
    FROM user_logins
    WHERE login_time >= CURDATE() - INTERVAL ? DAY
    GROUP BY login_date
";
foreach (hr_all($query, [(int) $days]) as $row) {
    $diff = (int) ((strtotime(date('Y-m-d')) - strtotime($row['login_date'])) / 86400);
    if ($diff < $days) {
        $loginCounts[$diff] = $row['success_count'];
        $failedCounts[$diff] = $row['failed_count'];
    }
}

$maxLogins = max($loginCounts);
$maxFailed = max($failedCounts);
?>
<?php
// ... Your existing PHP logic for fetching counts ...

$totalSuccess = array_sum($loginCounts);
$totalFailed = array_sum($failedCounts);
$totalAttempts = $totalSuccess + $totalFailed;

// Success Rate Calculation
$successRate = $totalAttempts > 0
    ? number_format(($totalSuccess / $totalAttempts) * 100, 2)
    : "100.00";

// Failure Rate Calculation (Optional, used for the center of the failed chart)
$failureRate = $totalAttempts > 0
    ? number_format(($totalFailed / $totalAttempts) * 100, 2)
    : "0.00";
?>

<div class="hr-card">

<div class="hr-card flex flex-col font-sans">
    <div class="flex justify-between items-center mb-6 ">

        <div>
            <h3 class="hr-card-title leading-tight">Login Activity</h3>
            <p class="text-sm text-gray-500">Over the past 30 days</p>
        </div>
        <div class="hr-badge hr-badge-success">
            <?= $totalSuccess ?> Successful Logins
        </div>
    </div>

    <div class="flex items-end space-x-1 h-12">
        <?php
        foreach (array_reverse(array_keys($loginCounts)) as $i) {
            $success = $loginCounts[$i];
            $dateLabel = date('d M Y', strtotime("-$i days"));
            $height = $maxLogins > 0 ? max(4, ($success / $maxLogins) * 40) : 4;
            $barColor = $success > 0 ? '#10b981' : '#f3f4f6';
            ?>
            <div class="relative flex-1 group h-full flex flex-col justify-end">
                <div style="height:<?= $height ?>px; background-color:<?= $barColor ?>;" class="w-full rounded-sm transition-all duration-200 group-hover:opacity-75"></div>
                <div class="absolute top-full left-1/2 -translate-x-1/2 mt-3 hidden group-hover:block z-50">
                    <div class="w-3 h-3 bg-white border-l border-t border-gray-200 rotate-45 absolute -top-1.5 left-1/2 -translate-x-1/2"></div>
                    <div class="bg-white border border-gray-200 shadow-2xl rounded-lg p-3 text-center min-w-[140px]">
                        <p class="text-[10px] uppercase tracking-tighter text-gray-400 font-bold mb-1"><?= $dateLabel ?></p>
                        <p class="text-sm font-bold text-gray-800"><?= $success ?> logins</p>
                    </div>
                </div>
            </div>
        <?php } ?>
    </div>

    <div class="flex justify-between items-center text-xs text-gray-400 mt-4 pt-2 border-t border-gray-50">
        <span>30 days ago</span>
        <div class="h-px bg-gray-200 flex-grow mx-4"></div>
        <div class="flex items-baseline space-x-1 whitespace-nowrap">
            <span class="text-gray-900 font-bold text-lg"><?= $successRate ?>%</span>
            <span class="text-gray-400 font-normal">success</span>
        </div>
        <div class="h-px bg-gray-200 flex-grow mx-4"></div>
        <span>Today</span>
    </div>
</div>

<div class="hr-card flex flex-col font-sans">
    <div class="flex justify-between items-center mb-6">
        <div>
            <h3 class="hr-card-title text-red-600 leading-tight">Failed Login Activity</h3>
            <p class="text-sm text-gray-500">Security Monitoring</p>
        </div>
        <div class="hr-badge hr-badge-danger">
            <?= $totalFailed ?> Failures Login
        </div>
    </div>

    <div class="flex items-end space-x-1 h-12">
        <?php
        foreach (array_reverse(array_keys($failedCounts)) as $i) {
            $failed = $failedCounts[$i];
            $dateLabel = date('d M Y', strtotime("-$i days"));
            $height = $maxFailed > 0 ? max(4, ($failed / $maxFailed) * 40) : 4;
            $barColor = $failed > 0 ? '#ef4444' : '#f3f4f6';
            ?>
            <div class="relative flex-1 group h-full flex flex-col justify-end">
                <div style="height:<?= $height ?>px; background-color:<?= $barColor ?>;" class="w-full rounded-sm transition-all duration-200 group-hover:opacity-75"></div>
                <div class="absolute top-full left-1/2 -translate-x-1/2 mt-3 hidden group-hover:block z-50">
                    <div class="w-3 h-3 bg-white border-l border-t border-gray-200 rotate-45 absolute -top-1.5 left-1/2 -translate-x-1/2"></div>
                    <div class="bg-white border border-gray-200 shadow-2xl rounded-lg p-3 text-center min-w-[140px]">
                        <p class="text-[10px] uppercase tracking-tighter text-gray-400 font-bold mb-1"><?= $dateLabel ?></p>
                        <p class="text-sm font-bold text-red-600"><?= $failed ?> failed</p>
                    </div>
                </div>
            </div>
        <?php } ?>
    </div>

    <div class="flex justify-between items-center text-xs text-gray-400 mt-4 pt-2 border-t border-gray-50">
        <span>30 days ago</span>
        <div class="h-px bg-gray-200 flex-grow mx-4"></div>
        <div class="flex items-baseline space-x-1 whitespace-nowrap">
            <span class="text-red-600 font-bold text-lg"><?= $failureRate ?>%</span>
            <span class="text-gray-400 font-normal">failure rate</span>
        </div>
        <div class="h-px bg-gray-200 flex-grow mx-4"></div>
        <span>Today</span>
    </div>
</div>


<div class="overflow-x mt-6 p-0 sm:p-6 md:p-8 lg:p-10">
    <table id="userLogsTable" class="ui-table" data-dt-server="<?= hr_e(hr_self(['dt' => 1])) ?>" data-order='[[2, "desc"]]'>
        <thead>
            <tr>
                <th data-orderable="false">User Info</th>
                <th>Role</th>
                <th>Login Time</th>
                <th>Logout Time</th>
                <th>IP Address</th>
                <th>User Agent</th>
                <th>Status</th>
            </tr>
        </thead>
        <tbody><?= hr_empty(7, 'No sign-ins recorded yet.') ?></tbody>
    </table>
</div>


    </div>
<?php hr_shell_close(); ?>
   </div>
</body>
</html>
