<?php
require_once __DIR__ . '/../../bootstrap/app.php';
require_once HR3_ROOT . '/app/Support/hr.php'; // page shell (hr_head, hr_shell_open)
require_once HR3_ROOT . '/app/Support/system_status.php';
require_once HR3_ROOT . '/app/Support/backup.php';
require_once HR3_ROOT . '/app/Support/form_token.php';
require_once HR3_ROOT . '/app/Support/audit.php';
require_once HR3_ROOT . '/app/Support/cron_status.php';

error_reporting(E_ALL);
date_default_timezone_set('Asia/Manila');

// Backups (app/Support/backup.php): back up now, test the newest copy, or download it to keep off the server.
// The form token is checked by the shared CSRF guard (bootstrap/app.php); the page itself is for administrators only.
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && in_array($_POST['backup_action'] ?? '', ['backup', 'test', 'download'], true)) {
    @set_time_limit(300);
    $who = (string) ($_SESSION['user_name'] ?? $_SESSION['username'] ?? 'administrator');
    if ($_POST['backup_action'] === 'download') {
        $newest = backup_list()[0] ?? null;
        if ($newest) {
            hr3_audit('system.backup.download', ['module' => 'settings', 'description' => 'Downloaded the encrypted backup ' . $newest['name'],
                'details' => ['file' => $newest['folder'] . '/' . $newest['name'], 'bytes' => $newest['bytes']]]);
            while (ob_get_level() > 0) {
                ob_end_clean();
            }
            header('Content-Type: application/octet-stream');
            header('Content-Disposition: attachment; filename="' . $newest['name'] . '"');
            header('Content-Length: ' . $newest['bytes']);
            header('Cache-Control: no-store');
            header('X-Content-Type-Options: nosniff');
            readfile($newest['path']);
            exit;
        }
        $_SESSION['backup_flash'] = [false, 'There is no backup to download yet.'];
    } elseif ($_POST['backup_action'] === 'backup') {
        $entry = backup_run($who);
        hr3_audit('system.backup.create', ['module' => 'settings', 'status' => $entry['ok'] ? 'success' : 'failed',
            'description' => $entry['ok'] ? 'Made a database backup' : 'Database backup failed', 'details' => ['file' => $entry['file'], 'error' => $entry['error']]]);
        $_SESSION['backup_flash'] = $entry['ok']
            ? [true, 'Backup saved: ' . backup_size($entry['bytes']) . ', ' . $entry['tables'] . ' tables, ' . number_format($entry['rows']) . ' rows.']
            : [false, 'Backup failed: ' . $entry['error']];
    } else {
        $entry = backup_restore_test(null, $who);
        hr3_audit('system.backup.restore_test', ['module' => 'settings', 'status' => $entry['ok'] ? 'success' : 'failed',
            'description' => $entry['ok'] ? 'Restore test passed' : 'Restore test failed', 'details' => ['file' => $entry['file'], 'error' => $entry['error']]]);
        $_SESSION['backup_flash'] = $entry['ok']
            ? [true, 'Restore test passed: ' . $entry['tables'] . ' tables and ' . number_format($entry['rows']) . ' rows came back, then the test database was emptied.']
            : [false, 'Restore test failed: ' . ($entry['error'] ?: implode(' ', array_slice($entry['problems'], 0, 3)))];
    }
    header('Location: system_health.php', true, 303);
    exit;
}

// Scheduled jobs (app/Support/cron_status.php): "Run now" is for the Super Admin only (system.settings.manage).
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && isset($_POST['cron_run'])) {
    $jobKey = (string) $_POST['cron_run'];
    $jobs = cron_jobs();
    if (!hr_can('system.settings.manage')) {
        $_SESSION['cron_flash'] = [false, 'Only the Super Admin can run a scheduled job from here.'];
    } elseif (!isset($jobs[$jobKey]) || !$jobs[$jobKey]['run_now']) {
        $_SESSION['cron_flash'] = [false, 'That job cannot be run from this page.'];
    } else {
        @set_time_limit(600);
        $who = (string) ($_SESSION['user_name'] ?? $_SESSION['username'] ?? 'administrator');
        $result = cron_status_run_now($jobKey, $who);
        hr3_audit('system.cron.run', ['module' => 'settings', 'status' => $result['ok'] ? 'success' : 'failed',
            'description' => 'Ran the scheduled job "' . $jobs[$jobKey]['label'] . '" by hand',
            'details' => ['job' => $jobKey, 'seconds' => $result['seconds'], 'message' => $result['message']]]);
        $_SESSION['cron_flash'] = [$result['ok'], $jobs[$jobKey]['label'] . ($result['ok'] ? ' worked: ' : ' failed: ') . $result['message']];
    }
    header('Location: system_health.php#scheduled-jobs', true, 303);
    exit;
}

// ----------- Helper functions -----------

// Disk usage (safe for shared hosting)
function getDiskPercent() {
    return round(100 - (disk_free_space(__DIR__) / disk_total_space(__DIR__) * 100), 2);
}

// Convert PHP memory limit to bytes
function memoryLimitBytes() {
    $val = ini_get('memory_limit');
    $last = strtolower($val[strlen($val)-1]);
    $val = (int)$val;
    switch($last){
        case 'g': $val *= 1024;
        case 'm': $val *= 1024;
        case 'k': $val *= 1024;
    }
    return $val;
}

// PHP memory usage as % of memory limit
function getMemoryPercent() {
    return round((memory_get_usage(true) / memoryLimitBytes()) * 100, 2);
}

// DB credentials come from .env through config/database/connection.php (hr_db_config()). The checks below open
// their own connection on purpose: they test that the database answers right now.
// 'main' and 'employee' are the same database (atiera_db); both names are kept for the status page.
function getDBCredentials($dbType) {
    if (!in_array($dbType, ['main', 'employee'], true)) return null;
    return hr_db_config();
}

// Database connection check
function checkDatabase($dbType) {
    $creds = getDBCredentials($dbType);
    $conn = @new mysqli($creds['host'],$creds['user'],$creds['pass'],$creds['db']);
    if($conn->connect_error){
        return "Connection Failed ({$dbType} DB): ".$conn->connect_error;
    }
    $conn->close();
    return "Connection Successful ({$dbType} DB)";
}

// Departments: installed or not, and last change (Settings → System status has the details).
// This replaced the old heartbeat list, which called a module "Offline" when nobody had opened its page for an hour.
function getDepartmentStatus() {
    $creds = getDBCredentials('main');
    $conn = @new mysqli($creds['host'],$creds['user'],$creds['pass'],$creds['db']);
    if($conn->connect_error) return [];
    $departments = hr3_system_department_status($conn);
    $conn->close();
    return $departments;
}

function getApiModuleStatus() {
    $creds = getDBCredentials('main');
    $conn = new mysqli($creds['host'],$creds['user'],$creds['pass'],$creds['db']);
    $statuses = [];
    if($conn->connect_error) return $statuses;

    // MySQL works out the age: PHP and MySQL may use different time zones.
    $res = $conn->query("SELECT api_name, last_called, TIMESTAMPDIFF(SECOND, last_called, NOW()) AS age FROM api_heartbeat");
    if(!$res) return $statuses;

    while($row = $res->fetch_assoc()){
        if($row['age'] !== null && (int) $row['age'] < 3600) {
            $statuses[] = [
                "name" => $row['api_name'],
                "status" => "OK",
                "last_called" => $row['last_called']
            ];
        } else {
            $statuses[] = [
                "name" => $row['api_name'],
                "status" => "Offline",
                "last_called" => $row['last_called']
            ];
        }
    }

    $conn->close();
    return $statuses;
}

function getMobileApiStatus() {
    $creds = getDBCredentials('main');
    $conn = new mysqli($creds['host'],$creds['user'],$creds['pass'],$creds['db']);
    $statuses = [];
    if($conn->connect_error) return $statuses;

    // Updated query to include php_file column
    $res = $conn->query("SELECT api_name, last_called, status, php_file, TIMESTAMPDIFF(SECOND, last_called, NOW()) AS age FROM mobile_api_heartbeat");
    if(!$res) return $statuses;

    while($row = $res->fetch_assoc()){
        // Called within the last hour: OK, otherwise Offline with the time. MySQL works out the age
        // because PHP and MySQL may use different time zones.
        if($row['age'] !== null && (int) $row['age'] < 3600) {
            $status = "OK";
        } else {
            $status = "Offline";
        }
        
        // Use php_file if available for main display, keep original_name for subtitle
        $displayName = !empty($row['php_file']) ? $row['php_file'] : $row['api_name'];
        
        $statuses[] = [
            "name" => $displayName, // This will show the PHP filename
            "friendly_name" => $row['api_name'], // Keep friendly name for subtitle
            "status" => $status,
            "last_called" => $row['last_called']
        ];
    }

    $conn->close();
    return $statuses;
}

// Alerts based on thresholds
function getAlerts($diskPercent,$memPercent){
    $alerts = [];
    if($diskPercent > 90) $alerts[] = "Disk usage is high: {$diskPercent}%";
    if($memPercent > 85) $alerts[] = "PHP memory usage high: {$memPercent}%";
    return $alerts;
}

// --------------------
// Gather Metrics
// --------------------
$diskPercent = getDiskPercent();
$memPercent  = getMemoryPercent();
$dbStatusMain = checkDatabase('main');
$backupHealth = backup_health();
$backupFiles  = backup_list();
$backupStatus = backup_status();
$apiModules   = getApiModuleStatus();
$mobileApiModules = getMobileApiStatus();
$departments = getDepartmentStatus();
$cronJobs    = cron_jobs();
$cronStatus  = cron_status_all();
$cronCanRun  = hr_can('system.settings.manage');
$cronAlerts  = [];
foreach ($cronJobs as $jobKey => $job) {
    $health = cron_job_health($job, $cronStatus[$jobKey] ?? null);
    if (in_array($health['state'], ['failed', 'late'], true)) {
        $cronAlerts[] = 'Scheduled job "' . $job['label'] . '": ' . strtolower($health['text']) . '.';
    }
}
$alerts      = array_merge(getAlerts($diskPercent,$memPercent), $backupHealth['messages'], $cronAlerts);
?>

<?php if (session_status() === PHP_SESSION_NONE) { session_start(); } ?>
<!DOCTYPE html>
<html lang="en">
<head>
<?php hr_head('Settings | Monitoring & Maintenance'); ?>
  <style>
    /* Prevent text truncation for filenames */
    .no-truncate {
      overflow: visible !important;
      white-space: normal !important;
      word-break: break-all !important;
    }

    /* Ensure the container doesn't truncate */
    .filename-container {
      max-width: none !important;
      width: auto !important;
      overflow: visible !important;
    }
  </style>

  <script>
    document.addEventListener("DOMContentLoaded", function () {
      lucide.createIcons();
    });
  </script>
</head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Settings | Monitoring & Maintenance', 'settings'); ?>

      <div class="hr-card">
        <!-- Dashboard Header -->
        <div class="mb-10">
          <h1 class="text-3xl font-bold text-gray-800">HRMS-HR3 Monitoring Dashboard</h1>
          <p class="text-gray-600 mt-2">Real-time system health and performance metrics</p>
          
          <!-- Auto-refresh Indicator -->
          <div class="flex items-center mt-4 text-sm text-gray-500">
            <i data-lucide="refresh-cw" class="w-4 h-4 mr-2"></i>
            <span>Auto-refreshes every 10 seconds</span>
            <div class="ml-2 h-2 w-2 bg-green-500 rounded-full animate-pulse"></div>
          </div>
        </div>

        <!-- Metrics Grid -->
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-10">
          <!-- Disk Usage Card -->
          <div class="bg-gradient-to-br from-blue-50 to-blue-100 rounded-2xl p-6 shadow-lg border border-blue-200 hover:shadow-xl transition-shadow duration-300">
            <div class="flex items-center justify-between mb-5">
              <div class="p-3.5 bg-blue-500 rounded-xl shadow-sm">
                <i data-lucide="hard-drive" class="w-7 h-7 text-white"></i>
              </div>
              <span class="hr-badge rounded-full <?php echo $diskPercent > 90 ? 'hr-badge-danger border border-red-200' : ($diskPercent > 70 ? 'hr-badge-warning border border-yellow-200' : 'hr-badge-success border border-green-200'); ?>">
                <?php echo $diskPercent > 90 ? 'Critical' : ($diskPercent > 70 ? 'Warning' : 'Normal'); ?>
              </span>
            </div>
            <h3 class="hr-card-title">Disk Usage</h3>
            <div class="mb-5">
              <div class="flex justify-between items-center text-sm text-gray-700 mb-2">
                <span class="font-medium">Usage</span>
                <span class="font-bold text-lg"><?php echo $diskPercent; ?>%</span>
              </div>
              <div class="w-full bg-gray-200 rounded-full h-2.5 overflow-hidden">
                <div class="h-2.5 rounded-full <?php echo $diskPercent > 90 ? 'bg-gradient-to-r from-red-500 to-red-600' : ($diskPercent > 70 ? 'bg-gradient-to-r from-yellow-500 to-yellow-600' : 'bg-gradient-to-r from-green-500 to-green-600'); ?>" 
                     style="width: <?php echo $diskPercent; ?>%"></div>
              </div>
            </div>
            <p class="text-sm text-gray-600 font-medium">Total: <?php echo round(disk_total_space(__DIR__) / (1024*1024*1024), 2); ?> GB</p>
          </div>

          <!-- Memory Usage Card -->
          <div class="bg-gradient-to-br from-purple-50 to-purple-100 rounded-2xl p-6 shadow-lg border border-purple-200 hover:shadow-xl transition-shadow duration-300">
            <div class="flex items-center justify-between mb-5">
              <div class="p-3.5 bg-purple-500 rounded-xl shadow-sm">
                <i data-lucide="cpu" class="w-7 h-7 text-white"></i>
              </div>
              <span class="hr-badge rounded-full <?php echo $memPercent > 85 ? 'hr-badge-danger border border-red-200' : ($memPercent > 70 ? 'hr-badge-warning border border-yellow-200' : 'hr-badge-success border border-green-200'); ?>">
                <?php echo $memPercent > 85 ? 'Critical' : ($memPercent > 70 ? 'Warning' : 'Normal'); ?>
              </span>
            </div>
            <h3 class="hr-card-title">PHP Memory</h3>
            <div class="mb-5">
              <div class="flex justify-between items-center text-sm text-gray-700 mb-2">
                <span class="font-medium">Usage</span>
                <span class="font-bold text-lg"><?php echo $memPercent; ?>%</span>
              </div>
              <div class="w-full bg-gray-200 rounded-full h-2.5 overflow-hidden">
                <div class="h-2.5 rounded-full <?php echo $memPercent > 85 ? 'bg-gradient-to-r from-red-500 to-red-600' : ($memPercent > 70 ? 'bg-gradient-to-r from-yellow-500 to-yellow-600' : 'bg-gradient-to-r from-green-500 to-green-600'); ?>" 
                     style="width: <?php echo $memPercent; ?>%"></div>
              </div>
            </div>
            <p class="text-sm text-gray-600 font-medium">Limit: <?php echo ini_get('memory_limit'); ?></p>
          </div>

          <!-- Database card: the one database every department uses (atiera_db) -->
          <div class="bg-gradient-to-br from-green-50 to-green-100 rounded-2xl p-6 shadow-lg border border-green-200 hover:shadow-xl transition-shadow duration-300">
            <div class="flex items-center justify-between mb-5">
              <div class="p-3.5 <?php echo strpos($dbStatusMain, 'Successful') !== false ? 'bg-green-500' : 'bg-red-500'; ?> rounded-xl shadow-sm">
                <i data-lucide="database" class="w-7 h-7 text-white"></i>
              </div>
              <span class="hr-badge rounded-full <?php echo strpos($dbStatusMain, 'Successful') !== false ? 'hr-badge-success border border-green-200' : 'hr-badge-danger border border-red-200'; ?>">
                <?php echo strpos($dbStatusMain, 'Successful') !== false ? 'Online' : 'Offline'; ?>
              </span>
            </div>
            <h3 class="hr-card-title">Database</h3>
            <p class="text-sm text-gray-600 mb-4 font-medium truncate"><?php echo htmlspecialchars(getDBCredentials('main')['db']); ?> · every department</p>
            <div class="flex items-center text-sm <?php echo strpos($dbStatusMain, 'Successful') !== false ? 'text-green-600' : 'text-red-600'; ?>">
              <i data-lucide="<?php echo strpos($dbStatusMain, 'Successful') !== false ? 'check-circle' : 'x-circle'; ?>" class="w-5 h-5 mr-2"></i>
              <span class="truncate font-medium"><?php echo htmlspecialchars(strpos($dbStatusMain, 'Successful') !== false ? 'Connection successful' : $dbStatusMain); ?></span>
            </div>
          </div>

          <!-- Backups card (app/Support/backup.php): daily encrypted copies, restore test, download -->
          <?php
            $backupTone = ['ok' => ['bg-emerald-500', 'bg-green-100 text-green-800 border border-green-200', 'Protected'],
                           'warning' => ['bg-amber-500', 'bg-yellow-100 text-yellow-800 border border-yellow-200', 'Needs attention'],
                           'off' => ['bg-gray-400', 'bg-gray-100 text-gray-700 border border-gray-200', 'Not set up']][$backupHealth['state']];
            $lastBackup = $backupStatus['backup'] ?? null;
            $lastTest = $backupStatus['restore_test'] ?? null;
            $newestBackup = $backupFiles[0] ?? null;
          ?>
          <div class="bg-gradient-to-br from-indigo-50 to-indigo-100 rounded-2xl p-6 shadow-lg border border-indigo-200 hover:shadow-xl transition-shadow duration-300">
            <div class="flex items-center justify-between mb-5">
              <div class="p-3.5 <?php echo $backupTone[0]; ?> rounded-xl shadow-sm">
                <i data-lucide="archive-restore" class="w-7 h-7 text-white"></i>
              </div>
              <span class="text-sm font-semibold px-3 py-1.5 rounded-full <?php echo $backupTone[1]; ?>"><?php echo $backupTone[2]; ?></span>
            </div>
            <h3 class="hr-card-title">Backups</h3>
            <dl class="text-sm text-gray-700 space-y-1 mb-4">
              <div><dt class="inline font-medium">Newest copy:</dt>
                <dd class="inline"><?php echo $newestBackup ? htmlspecialchars(hr3_status_ago(time() - $newestBackup['time']) . ' · ' . backup_size($newestBackup['bytes'])) : 'none yet'; ?></dd></div>
              <div><dt class="inline font-medium">Copies kept:</dt>
                <dd class="inline"><?php echo count(array_filter($backupFiles, fn ($f) => $f['folder'] === 'daily')); ?> daily, <?php echo count(array_filter($backupFiles, fn ($f) => $f['folder'] === 'weekly')); ?> weekly</dd></div>
              <div><dt class="inline font-medium">Restore test:</dt>
                <dd class="inline"><?php echo $lastTest ? htmlspecialchars(($lastTest['ok'] ? 'passed ' : 'FAILED ') . hr3_status_ago(time() - (int) strtotime($lastTest['at']))) : 'not run yet'; ?></dd></div>
            </dl>
            <?php foreach ($backupHealth['messages'] as $message): ?>
              <p class="text-sm text-amber-800 bg-amber-50 border border-amber-200 rounded-lg p-2 mb-2"><?php echo htmlspecialchars($message); ?></p>
            <?php endforeach; ?>
            <?php if (!empty($_SESSION['backup_flash'])): [$flashOk, $flashText] = $_SESSION['backup_flash']; unset($_SESSION['backup_flash']); ?>
              <p class="hr-alert <?php echo $flashOk ? 'hr-alert-success' : 'hr-alert-danger'; ?>" role="status"><?php echo htmlspecialchars($flashText); ?></p>
            <?php endif; ?>
            <form method="post" class="grid grid-cols-1 sm:grid-cols-3 gap-2 mt-3">
              <?php echo hr3_form_token_field(); ?>
              <button type="submit" name="backup_action" value="backup" class="ui-button ui-button-primary rounded-xl">Back up now</button>
              <button type="submit" name="backup_action" value="test" class="px-3 py-2 bg-white hover:bg-indigo-50 text-indigo-700 border border-indigo-300 rounded-xl text-sm font-semibold"<?php echo $newestBackup ? '' : ' disabled'; ?>>Test restore</button>
              <button type="submit" name="backup_action" value="download" class="px-3 py-2 bg-white hover:bg-indigo-50 text-indigo-700 border border-indigo-300 rounded-xl text-sm font-semibold"<?php echo $newestBackup ? '' : ' disabled'; ?>>Download newest</button>
            </form>
            <p class="text-xs text-gray-500 mt-3">Daily job: <code>tools/cron/backup_database.php</code>. Copies are encrypted with <?php echo htmlspecialchars(backup_key_source() ?? 'BACKUP_KEY'); ?>; keep that key and a downloaded copy somewhere off this server.</p>
          </div>
        </div>

        <!-- Scheduled jobs (app/Support/cron_status.php): last run of each tools/cron job; Run now for the Super Admin -->
        <?php
          $cronBadge = ['ok' => 'hr-badge-success', 'running' => 'hr-badge-info', 'late' => 'hr-badge-warning',
                        'failed' => 'hr-badge-danger', 'never' => 'hr-badge-neutral'];
        ?>
        <section id="scheduled-jobs" class="bg-gradient-to-br from-gray-50 to-gray-100 rounded-2xl p-4 md:p-6 shadow-sm border border-gray-200 mb-8">
          <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 mb-4">
            <h2 class="hr-card-title sm:mb-0">Scheduled jobs</h2>
            <p class="text-xs text-gray-500">Set them up in the server's cron (README → Installation). "Late" means a job has not run on time: cron is probably off.</p>
          </div>
          <?php if (!empty($_SESSION['cron_flash'])): [$flashOk, $flashText] = $_SESSION['cron_flash']; unset($_SESSION['cron_flash']); ?>
            <p class="hr-alert <?php echo $flashOk ? 'hr-alert-success' : 'hr-alert-danger'; ?> mb-4" role="status"><?php echo htmlspecialchars($flashText); ?></p>
          <?php endif; ?>
          <div class="overflow-x-auto">
            <table class="ui-table w-full text-sm" style="min-width: 46rem"><!-- scrolls sideways on a phone instead of squeezing the job names -->
              <thead>
                <tr>
                  <th class="text-left">Job</th>
                  <th class="text-left">Schedule</th>
                  <th class="text-left">Status</th>
                  <th class="text-left">Last run</th>
                  <th class="text-left">Result</th>
                  <?php if ($cronCanRun): ?><th class="text-left"><span class="sr-only">Run</span></th><?php endif; ?>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($cronJobs as $jobKey => $job):
                  $entry = $cronStatus[$jobKey] ?? null;
                  $health = cron_job_health($job, $entry);
                  $lastAt = !empty($entry['finished_at']) ? (int) strtotime((string) $entry['finished_at']) : null;
                ?>
                <tr>
                  <td>
                    <div class="font-medium text-gray-800"><?php echo htmlspecialchars($job['label']); ?></div>
                    <div class="text-xs text-gray-500"><?php echo htmlspecialchars($job['does']); ?></div>
                  </td>
                  <td class="whitespace-nowrap">Server cron · <?php echo htmlspecialchars(lcfirst($job['when'])); ?></td>
                  <td><span class="hr-badge rounded-full <?php echo $cronBadge[$health['state']]; ?>"><?php echo htmlspecialchars($health['text']); ?></span></td>
                  <td class="whitespace-nowrap">
                    <?php if ($lastAt): ?>
                      <span title="<?php echo htmlspecialchars(date('M j, Y g:i A', $lastAt)); ?>"><?php echo htmlspecialchars(hr3_status_ago(time() - $lastAt)); ?></span>
                      <div class="text-xs text-gray-500">by <?php echo htmlspecialchars((string) ($entry['by'] ?? 'cron')); ?><?php echo isset($entry['seconds']) ? ' · ' . htmlspecialchars((string) $entry['seconds']) . ' s' : ''; ?></div>
                    <?php else: ?>
                      <span class="text-gray-500">Never</span>
                    <?php endif; ?>
                  </td>
                  <td class="text-gray-700"><?php echo htmlspecialchars((string) ($entry['message'] ?? '')); ?></td>
                  <?php if ($cronCanRun): ?>
                  <td class="whitespace-nowrap">
                    <?php if ($job['run_now']): ?>
                      <form method="post">
                        <?php echo hr3_form_token_field(); ?>
                        <!-- The shared confirm dialog (public/assets/js/components.js, data-ui-confirm) -->
                        <button type="submit" name="cron_run" value="<?php echo htmlspecialchars($jobKey); ?>" class="ui-button ui-button-secondary rounded-xl"
                                data-ui-confirm="<?php echo htmlspecialchars('Run "' . $job['label'] . '" now?'); ?>"
                                data-ui-confirm-message="<?php echo htmlspecialchars($job['does'] . '. It does its real work, the same as the scheduled run.'); ?>"
                                data-ui-confirm-accept="Run now" data-ui-confirm-tone="primary"<?php echo $health['state'] === 'running' ? ' disabled' : ''; ?>>Run now</button>
                      </form>
                    <?php else: ?>
                      <span class="text-xs text-gray-500" title="It sends real Discord messages, so it only runs from the server's cron.">No Run now: sends real DMs</span>
                    <?php endif; ?>
                  </td>
                  <?php endif; ?>
                </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        </section>

        <!-- Bottom Section: Modules and Alerts -->
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-8">
          <!-- Departments: summary of Settings → System status (app/Support/system_status.php) -->
          <div class="bg-gradient-to-br from-gray-50 to-gray-100 rounded-2xl p-4 md:p-6 shadow-sm border border-gray-200">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between mb-4 sm:mb-6">
              <h2 class="hr-card-title sm:mb-0">Departments</h2>
              <a href="module_name.php" class="text-sm font-semibold text-blue-600 hover:underline">Open system status</a>
            </div>

            <div id="modules" class="space-y-4">
              <?php foreach($departments as $department): $isReady = $department['state'] === 'ready'; ?>
              <div class="hr-card flex flex-col sm:flex-row sm:items-center sm:justify-between <?php echo $isReady ? 'border-green-200' : 'border-amber-200'; ?>">
                <div class="flex items-center mb-2 sm:mb-0">
                  <div class="hr-alert mr-4 <?php echo $isReady ? 'hr-alert-success' : 'hr-alert-warning'; ?>">
                    <i data-lucide="<?php echo $isReady ? 'check-circle' : 'alert-triangle'; ?>" class="w-5 h-5 <?php echo $isReady ? 'text-green-600' : 'text-amber-600'; ?>"></i>
                  </div>
                  <div>
                    <h3 class="font-medium text-gray-800"><?php echo htmlspecialchars($department['code'] . ' · ' . $department['name']); ?></h3>
                    <p class="text-sm text-gray-500">Last change: <?php echo htmlspecialchars(hr3_status_ago($department['last_change'])); ?></p>
                  </div>
                </div>
                <span class="hr-badge rounded-full <?php echo $isReady ? 'hr-badge-success' : 'hr-badge-warning'; ?>">
                  <?php echo $isReady ? 'Ready' : ($department['state'] === 'setup' ? 'Needs setup' : 'Unavailable'); ?>
                </span>
              </div>
              <?php endforeach; ?>
            </div>
          </div>

          <!-- Vertical Layout: API Status on top, Alerts below -->
          <div class="space-y-8">

            <!-- API Status Panel -->
            <div class="bg-gradient-to-br from-orange-50 to-orange-100 rounded-xl p-6 shadow-sm border border-orange-200">
              <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between mb-4 sm:mb-6">
                <h2 class="hr-card-title sm:mb-0">API Status</h2>
                <span class="text-sm text-gray-500">Last API Call</span>
              </div>

              <div class="space-y-4">
                <?php if(!empty($apiModules)): ?>
                  <?php foreach($apiModules as $api): ?>
                    <div class="hr-card flex flex-col sm:flex-row sm:items-center sm:justify-between <?php echo $api['status']=="OK" ? 'border-green-200' : 'border-red-200'; ?>">
                      
                      <!-- Left -->
                      <div class="flex items-center mb-2 sm:mb-0">
                        <div class="hr-alert mr-4 <?php echo $api['status']=="OK" ? 'hr-alert-success' : 'hr-alert-danger'; ?>">
                          <i data-lucide="<?php echo $api['status']=="OK" ? 'check-circle' : 'alert-circle'; ?>"
                             class="w-5 h-5 <?php echo $api['status']=="OK" ? 'text-green-600' : 'text-red-600'; ?>">
                          </i>
                        </div>
                        <div class="overflow-hidden filename-container">
                          <h3 class="font-medium text-gray-800 no-truncate">
                            <?php echo htmlspecialchars($api['name']); ?>
                          </h3>
                          <p class="text-sm text-gray-500">API Endpoint</p>
                        </div>
                      </div>

                      <!-- Right -->
                      <span class="hr-badge rounded-full <?php echo $api['status']=="OK" ? 'hr-badge-success' : 'hr-badge-danger'; ?>">
                        <?php
                          echo $api['status'];
                          if($api['status'] === 'Offline') {
                            echo ' (Last: '.date('Y-m-d H:i', strtotime($api['last_called'])).')';
                          }
                        ?>
                      </span>

                    </div>
                  <?php endforeach; ?>
                <?php else: ?>
                  <p class="text-sm text-gray-500 text-center py-4">
                    No API heartbeat data available
                  </p>
                <?php endif; ?>
              </div>
              
            </div>

            <!-- Mobile API Status Panel - UPDATED TO SHOW FULL FILENAMES AND PROPER OFFLINE STATUS -->
            <div class="bg-gradient-to-br from-blue-50 to-blue-100 rounded-xl p-6 shadow-sm border border-blue-200">
              <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between mb-4 sm:mb-6">
                <h2 class="hr-card-title sm:mb-0">Mobile API Status</h2>
                <span class="text-sm text-gray-500">Last API Call</span>
              </div>

              <div class="space-y-4">
                <?php if(!empty($mobileApiModules)): ?>
                  <?php foreach($mobileApiModules as $mobileApi): ?>
                    <div class="hr-card flex flex-col sm:flex-row sm:items-center sm:justify-between <?php echo $mobileApi['status']=="OK" ? 'border-green-200' : 'border-red-200'; ?>">
                      
                      <!-- Left - with full filename visible -->
                      <div class="flex items-start sm:items-center mb-2 sm:mb-0 w-full sm:w-auto">
                        <div class="hr-alert mr-4 flex-shrink-0 <?php echo $mobileApi['status']=="OK" ? 'hr-alert-success' : 'hr-alert-danger'; ?>">
                          <i data-lucide="<?php echo $mobileApi['status']=="OK" ? 'smartphone' : 'alert-circle'; ?>"
                             class="w-5 h-5 <?php echo $mobileApi['status']=="OK" ? 'text-green-600' : 'text-red-600'; ?>">
                          </i>
                        </div>
                        <div class="flex-1 min-w-0 filename-container">
                          <!-- Show PHP filename as main title - NO TRUNCATION -->
                          <h3 class="font-medium text-gray-800 break-all pr-2">
                            <?php echo htmlspecialchars($mobileApi['name']); ?>
                          </h3>
                          <!-- Show friendly name as subtitle -->
                          <p class="text-sm text-gray-500 break-all">
                            <?php 
                              if(isset($mobileApi['friendly_name']) && $mobileApi['friendly_name'] != $mobileApi['name']) {
                                  echo htmlspecialchars($mobileApi['friendly_name']);
                              } else {
                                  echo 'Mobile API';
                              }
                            ?>
                          </p>
                        </div>
                      </div>

                      <!-- Right - Status with timestamp for both OK and Offline, matching Module Status format -->
                      <div class="flex flex-col items-end flex-shrink-0 mt-2 sm:mt-0">
                        <span class="hr-badge rounded-full <?php echo $mobileApi['status']=="OK" ? 'hr-badge-success' : 'hr-badge-danger'; ?>">
                          <?php echo $mobileApi['status']; ?>
                        </span>
                        <?php if(!empty($mobileApi['last_called'])): ?>
                          <span class="text-xs text-gray-500 mt-1 whitespace-nowrap">
                            Last: <?php echo date('Y-m-d H:i', strtotime($mobileApi['last_called'])); ?>
                          </span>
                        <?php endif; ?>
                      </div>

                    </div>
                  <?php endforeach; ?>
                <?php else: ?>
                  <p class="text-sm text-gray-500 text-center py-4">
                    No Mobile API heartbeat data available
                  </p>
                <?php endif; ?>
              </div>
            </div>

            <!-- System Alerts Panel -->
            <div class="bg-gradient-to-br from-orange-50 to-orange-100 rounded-xl p-6 shadow-sm border border-orange-200">
              <div class="flex items-center justify-between mb-4">
                <h2 class="hr-card-title">System Alerts</h2>

                <?php if (count($alerts) > 0): ?>
                  <span class="hr-badge hr-badge-danger flex rounded-full">
                    <i data-lucide="alert-triangle" class="w-4 h-4 mr-2"></i>
                    <?php echo count($alerts); ?> Alert<?php echo count($alerts) > 1 ? 's' : ''; ?>
                  </span>
                <?php endif; ?>
              </div>

              <div class="space-y-3">
                <?php if (count($alerts) > 0): ?>
                  <?php foreach ($alerts as $alert): ?>
                    <div class="flex items-start p-3 bg-white rounded-lg border border-red-200">
                      <div class="p-2 mr-3 rounded-lg bg-red-100">
                        <i data-lucide="alert-triangle" class="w-5 h-5 text-red-600"></i>
                      </div>
                      <div class="flex-1">
                        <h3 class="font-medium text-gray-800 mb-1 truncate">Warning</h3>
                        <p class="text-gray-600 text-sm line-clamp-2"><?php echo htmlspecialchars($alert); ?></p>
                      </div>
                      <button class="ml-2 text-gray-400 hover:text-gray-600">
                        <i data-lucide="x" class="w-4 h-4"></i>
                      </button>
                    </div>
                  <?php endforeach; ?>
                <?php else: ?>
                  <div class="flex flex-col items-center justify-center text-center py-6">
                    <div class="p-4 mb-4 rounded-full bg-green-100 inline-flex">
                      <i data-lucide="check-circle" class="w-12 h-12 text-green-600"></i>
                    </div>
                    <h3 class="text-lg font-medium text-gray-800 mb-2">All Systems Operational</h3>
                    <p class="text-gray-600">No alerts at this time.</p>
                  </div>
                <?php endif; ?>
              </div>
            </div>

          </div>
        </div>

        <!-- Last Updated -->
        <div class="mt-8 pt-6 border-t border-gray-200 text-center">
          <p class="text-sm text-gray-500" id="lastUpdated">
            Last updated: <?php echo date('l, d M Y | H:i:s'); ?> |
            Next refresh: <span id="countdown">10</span> seconds
          </p>
        </div>
      </div>

      <script>
        // Auto-refresh metrics every 10 seconds
        let countdown = 10;
        const countdownEl = document.getElementById('countdown');
        
        setInterval(() => {
          countdown--;
          if(countdownEl) countdownEl.textContent = countdown;
          
          if(countdown <= 0) {
            countdown = 10;
            fetch(window.location.href)
              .then(res => res.text())
              .then(html => {
                const parser = new DOMParser();
                const doc = parser.parseFromString(html, "text/html");
                
                // Update disk usage
                const diskEl = document.querySelector('[data-metric="disk"]');
                if(diskEl) {
                  const newPercent = doc.getElementById("diskPercent")?.innerText || "0";
                  diskEl.textContent = newPercent + '%';
                  diskEl.parentElement.nextElementSibling.querySelector('.rounded-full').style.width = newPercent + '%';
                  
                  // Update status badge
                  const statusBadge = diskEl.closest('.rounded-xl').querySelector('.rounded-full');
                  if(statusBadge) {
                    if(newPercent > 90) {
                      statusBadge.className = "text-sm font-medium px-3 py-1 rounded-full bg-red-100 text-red-800";
                      statusBadge.textContent = "Critical";
                    } else if(newPercent > 70) {
                      statusBadge.className = "text-sm font-medium px-3 py-1 rounded-full bg-yellow-100 text-yellow-800";
                      statusBadge.textContent = "Warning";
                    } else {
                      statusBadge.className = "text-sm font-medium px-3 py-1 rounded-full bg-green-100 text-green-800";
                      statusBadge.textContent = "Normal";
                    }
                  }
                }
                
                // Update Mobile API Status section
                const mobileApiSection = document.querySelector('.bg-gradient-to-br.from-blue-50.to-blue-100 .space-y-4');
                const newMobileApiSection = doc.querySelector('.bg-gradient-to-br.from-blue-50.to-blue-100 .space-y-4');
                if(mobileApiSection && newMobileApiSection) {
                  mobileApiSection.innerHTML = newMobileApiSection.innerHTML;
                }
                
                // Update Module Status section
                const moduleSection = document.querySelector('#modules');
                const newModuleSection = doc.querySelector('#modules');
                if(moduleSection && newModuleSection) {
                  moduleSection.innerHTML = newModuleSection.innerHTML;
                }
                
                // Update API Status section
                const apiSection = document.querySelector('.bg-gradient-to-br.from-orange-50.to-orange-100 .space-y-4');
                const newApiSection = doc.querySelector('.bg-gradient-to-br.from-orange-50.to-orange-100 .space-y-4');
                if(apiSection && newApiSection) {
                  apiSection.innerHTML = newApiSection.innerHTML;
                }
                
                // Update last updated time
                const newLastUpdated = doc.querySelector('#lastUpdated');
                if(newLastUpdated){
                  document.querySelector('#lastUpdated').innerHTML = newLastUpdated.innerHTML;
                }
                
                // Refresh Lucide icons
                lucide.createIcons();
              })
              .catch(err => console.error('Refresh error:', err));
          }
        }, 1000);
      </script>

    <?php hr_shell_close(); ?>
  </div>

</body>
</html>