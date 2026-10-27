<?php
require_once __DIR__ . '/../bootstrap/app.php';

error_reporting(E_ALL);
ini_set('display_errors', 1);
date_default_timezone_set('Asia/Manila');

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

// Detect environment and return DB credentials
function getDBCredentials($dbType) {
    if (strpos($_SERVER['SERVER_NAME'], 'localhost') !== false || strpos($_SERVER['SERVER_NAME'], '127.0.0.1') !== false) {
        // Localhost
        if ($dbType === 'main') return ["host"=>"localhost","user"=>"root","pass"=>"","db"=>"hr3_maindbhr3"];
        if ($dbType === 'employee') return ["host"=>"localhost","user"=>"root","pass"=>"","db"=>"hr3_employeedbhr3"];
    } else {
        // Live server
        if ($dbType === 'main') return ["host"=>"localhost","user"=>"hratier2","pass"=>"REMOVED_DB_PASSWORD","db"=>"hr3_maindbhr3"];
        if ($dbType === 'employee') return ["host"=>"localhost","user"=>"hratier2","pass"=>"REMOVED_DB_PASSWORD","db"=>"hr3_employeedbhr3"];
    }
    return null;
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

function getModuleStatus() {
    $creds = getDBCredentials('main');
    $conn = new mysqli($creds['host'],$creds['user'],$creds['pass'],$creds['db']);
    $statuses = [];
    if($conn->connect_error) return $statuses;

    $res = $conn->query("SELECT module_name, last_heartbeat FROM module_heartbeat");
    $now = time();
    while($row = $res->fetch_assoc()){
        $last = strtotime($row['last_heartbeat']);
        // If last heartbeat within 60 minutes, OK; else Offline with last time
        if($now - $last < 3600) {
            $statuses[] = [
                "name" => $row['module_name'], 
                "status" => "OK", 
                "last_heartbeat" => $row['last_heartbeat']
            ];
        } else {
            $statuses[] = [
                "name" => $row['module_name'], 
                "status" => "Offline", 
                "last_heartbeat" => $row['last_heartbeat']
            ];
        }
    }

    $conn->close();
    return $statuses;
}

function getApiModuleStatus() {
    $creds = getDBCredentials('main');
    $conn = new mysqli($creds['host'],$creds['user'],$creds['pass'],$creds['db']);
    $statuses = [];
    if($conn->connect_error) return $statuses;

    $res = $conn->query("SELECT api_name, last_called FROM api_heartbeat");
    if(!$res) return $statuses;

    $now = time();

    while($row = $res->fetch_assoc()){
        $last = strtotime($row['last_called']);

        if($last && ($now - $last < 3600)) {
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
    $res = $conn->query("SELECT api_name, last_called, status, php_file FROM mobile_api_heartbeat");
    if(!$res) return $statuses;

    $now = time();

    while($row = $res->fetch_assoc()){
        $last = strtotime($row['last_called']);
        
        // Check if last_called is within the last hour (3600 seconds)
        // If within 1 hour, show OK, otherwise show Offline with timestamp
        if($last && ($now - $last < 3600)) {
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

function backupDatabase() {
    $creds = getDBCredentials('main');
    $backupDir = __DIR__ . '/backups/'; // or move outside public_html for security
    
    // Make sure backups folder exists
    if(!is_dir($backupDir)){
        if(!mkdir($backupDir, 0755, true)){
            return "Backup Failed! Cannot create backups folder. Check permissions.";
        }
    }

    $backupFile = $backupDir . 'hr3_maindbhr3_' . date('Ymd_His') . '.sql';

    // Full path to mysqldump on your server
    $mysqldump = '/usr/bin/mysqldump';

    // Build command
    $cmd = "{$mysqldump} -h {$creds['host']} -u {$creds['user']}";
    if($creds['pass'] !== '') $cmd .= " -p{$creds['pass']}";
    $cmd .= " {$creds['db']} > {$backupFile}";

    // Execute
    exec($cmd, $output, $returnVar);

    if($returnVar === 0){
        return "Backup Success: " . basename($backupFile);
    } else {
        return "Backup Failed! Check mysqldump path, credentials, or folder permissions.";
    }
}

function backupEmployeeDatabase() {
    $creds = getDBCredentials('employee'); // Employee DB credentials
    $backupDir = __DIR__ . '/backups/';

    // Ensure folder exists
    if(!is_dir($backupDir)){
        if(!mkdir($backupDir, 0755, true)){
            return "Backup Failed! Cannot create backups folder. Check permissions.";
        }
    }

    $backupFile = $backupDir . 'hr3_employeedbhr3_' . date('Ymd_His') . '.sql';

    // Full path to mysqldump (works for live server)
    $mysqldump = '/usr/bin/mysqldump';

    $cmd = "{$mysqldump} -h {$creds['host']} -u {$creds['user']}";
    if($creds['pass'] !== '') $cmd .= " -p{$creds['pass']}";
    $cmd .= " {$creds['db']} > {$backupFile}";

    exec($cmd, $output, $returnVar);

    if($returnVar === 0){
        return "Backup Success: " . basename($backupFile);
    } else {
        return "Backup Failed! Check mysqldump path, credentials, or folder permissions.";
    }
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
$dbStatusEmp  = checkDatabase('employee');
$apiModules   = getApiModuleStatus();
$mobileApiModules = getMobileApiStatus();
$modules     = getModuleStatus();
$alerts      = getAlerts($diskPercent,$memPercent);
?>

<?php if (session_status() === PHP_SESSION_NONE) { session_start(); } ?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Settings | Monitoring & Maintenance </title>
  <script src="https://unpkg.com/lucide@latest"></script>
  <link rel="icon" type="image/png" href="../picture/logo2.png" />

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
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<?php include __DIR__ . '/../resources/views/partials/assets.php'; ?>
</head>
<body class="h-screen overflow-hidden">

  <!-- FLEX LAYOUT: Sidebar + Main -->
  <div class="flex h-full">

    <!-- Sidebar -->
    <?php include __DIR__ . '/../resources/views/layouts/sidebar.php'; ?>

    <!-- Main Content -->
    <div class="flex-1 flex flex-col overflow-y-auto">

      <!-- Main Top Header (inside content) -->
      <main class="p-6 space-y-4">
        <!-- Header -->
        <div class="flex items-center justify-between border-b">
          <!-- Left: Title -->
          <h2 class="text-xl font-semibold text-gray-800 mt-4" id="main-content-title">Setting | Monitoring & Maintenance  </h2>
          <?php include __DIR__ . '/../resources/views/layouts/header.php'; ?>
        </div>

        <!-- Second Header: Submodules -->
        <?php include '../user/settingNavbar.php'; ?>

        <!-- Page Body -->
        <p class="text-gray-600"></p>
      </main>

      <div class="bg-white shadow-lg rounded-2xl p-8 mx-6">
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
              <span class="text-sm font-semibold px-3 py-1.5 rounded-full <?php echo $diskPercent > 90 ? 'bg-red-100 text-red-800 border border-red-200' : ($diskPercent > 70 ? 'bg-yellow-100 text-yellow-800 border border-yellow-200' : 'bg-green-100 text-green-800 border border-green-200'); ?>">
                <?php echo $diskPercent > 90 ? 'Critical' : ($diskPercent > 70 ? 'Warning' : 'Normal'); ?>
              </span>
            </div>
            <h3 class="text-lg font-semibold text-gray-800 mb-3">Disk Usage</h3>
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
              <span class="text-sm font-semibold px-3 py-1.5 rounded-full <?php echo $memPercent > 85 ? 'bg-red-100 text-red-800 border border-red-200' : ($memPercent > 70 ? 'bg-yellow-100 text-yellow-800 border border-yellow-200' : 'bg-green-100 text-green-800 border border-green-200'); ?>">
                <?php echo $memPercent > 85 ? 'Critical' : ($memPercent > 70 ? 'Warning' : 'Normal'); ?>
              </span>
            </div>
            <h3 class="text-lg font-semibold text-gray-800 mb-3">PHP Memory</h3>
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

          <!-- Main DB Status Card -->
          <div class="bg-gradient-to-br from-green-50 to-green-100 rounded-2xl p-6 shadow-lg border border-green-200 hover:shadow-xl transition-shadow duration-300">
            <div class="flex items-center justify-between mb-5">
              <div class="p-3.5 <?php echo strpos($dbStatusMain, 'Successful') !== false ? 'bg-green-500' : 'bg-red-500'; ?> rounded-xl shadow-sm">
                <i data-lucide="database" class="w-7 h-7 text-white"></i>
              </div>
              <span class="text-sm font-semibold px-3 py-1.5 rounded-full <?php echo strpos($dbStatusMain, 'Successful') !== false ? 'bg-green-100 text-green-800 border border-green-200' : 'bg-red-100 text-red-800 border border-red-200'; ?>">
                <?php echo strpos($dbStatusMain, 'Successful') !== false ? 'Online' : 'Offline'; ?>
              </span>
            </div>
            <h3 class="text-lg font-semibold text-gray-800 mb-2">Main Database</h3>
            <p class="text-sm text-gray-600 mb-4 font-medium truncate">hr3_maindbhr3</p>
            <div class="flex items-center text-sm <?php echo strpos($dbStatusMain, 'Successful') !== false ? 'text-green-600' : 'text-red-600'; ?> mb-6">
              <i data-lucide="<?php echo strpos($dbStatusMain, 'Successful') !== false ? 'check-circle' : 'x-circle'; ?>" 
                 class="w-5 h-5 mr-2"></i>
              <span class="truncate font-medium"><?php echo $dbStatusMain; ?></span>
            </div>

            <!-- Backup Button -->
            <form method="post" class="mt-4">
              <button type="submit" name="backup_db" 
                class="w-full px-5 py-3 bg-blue-500 hover:bg-blue-600 text-white rounded-xl text-sm font-semibold shadow-md hover:shadow-lg transition-all duration-300">
                Backup Database
              </button>
            </form>

            <?php
              if(isset($_POST['backup_db'])){
                // Call backup function
                $backupResult = backupDatabase(); // define this function
                echo '<div class="mt-3 p-3 rounded-lg '.(strpos($backupResult,"Success")!==false?'bg-green-100 border border-green-300':'bg-red-100 border border-red-300').'">';
                echo '<p class="text-sm '.(strpos($backupResult,"Success")!==false?'text-green-800':'text-red-800').' font-medium">';
                echo htmlspecialchars($backupResult);
                echo '</p></div>';
              }
            ?>
          </div>

          <!-- Employee DB Status Card -->
          <div class="bg-gradient-to-br from-indigo-50 to-indigo-100 rounded-2xl p-6 shadow-lg border border-indigo-200 hover:shadow-xl transition-shadow duration-300">
            <div class="flex items-center justify-between mb-5">
              <div class="p-3.5 <?php echo strpos($dbStatusEmp, 'Successful') !== false ? 'bg-indigo-500' : 'bg-red-500'; ?> rounded-xl shadow-sm">
                <i data-lucide="server" class="w-7 h-7 text-white"></i>
              </div>
              <span class="text-sm font-semibold px-3 py-1.5 rounded-full <?php echo strpos($dbStatusEmp, 'Successful') !== false ? 'bg-indigo-100 text-indigo-800 border border-indigo-200' : 'bg-red-100 text-red-800 border border-red-200'; ?>">
                <?php echo strpos($dbStatusEmp, 'Successful') !== false ? 'Online' : 'Offline'; ?>
              </span>
            </div>
            <h3 class="text-lg font-semibold text-gray-800 mb-2">Employee Database</h3>
            <p class="text-sm text-gray-600 mb-4 font-medium truncate">hr3_employeedbhr3</p>
            <div class="flex items-center text-sm <?php echo strpos($dbStatusEmp, 'Successful') !== false ? 'text-indigo-600' : 'text-red-600'; ?> mb-6">
              <i data-lucide="<?php echo strpos($dbStatusEmp, 'Successful') !== false ? 'check-circle' : 'x-circle'; ?>" 
                 class="w-5 h-5 mr-2"></i>
              <span class="truncate font-medium"><?php echo $dbStatusEmp; ?></span>
            </div>

            <!-- Backup Button -->
            <form method="post">
              <button type="submit" name="backup_emp_db" 
                class="w-full px-5 py-3 bg-indigo-500 hover:bg-indigo-600 text-white rounded-xl text-sm font-semibold shadow-md hover:shadow-lg transition-all duration-300">
                Backup Database
              </button>
            </form>

            <?php
              if(isset($_POST['backup_emp_db'])){
                echo '<div class="mt-3 p-3 rounded-lg bg-indigo-50 border border-indigo-300">';
                echo '<p class="text-sm text-indigo-800 font-medium">';
                echo backupEmployeeDatabase(); // Function for employee DB backup
                echo '</p></div>';
              }
            ?>
          </div>
        </div>

        <!-- Bottom Section: Modules and Alerts -->
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-8">
          <!-- Module Status -->
          <div class="bg-gradient-to-br from-gray-50 to-gray-100 rounded-2xl p-4 md:p-6 shadow-sm border border-gray-200">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between mb-4 sm:mb-6">
              <h2 class="text-xl font-bold text-gray-800 mb-2 sm:mb-0">Module Status</h2>
              <span class="text-sm text-gray-500">Last Heartbeat Check</span>
            </div>

            <div id="modules" class="space-y-4">
              <?php foreach($modules as $module): ?>
              <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between p-4 bg-white rounded-lg border <?php echo $module['status']=="OK"?'border-green-200':'border-red-200'; ?>">
                
                <!-- Left: Icon + Module Info -->
                <div class="flex items-center mb-2 sm:mb-0">
                  <div class="p-2 mr-4 rounded-lg <?php echo $module['status']=="OK"?'bg-green-100':'bg-red-100'; ?>">
                    <i data-lucide="<?php echo $module['status']=="OK"?'check-circle':'alert-circle'; ?>" 
                       class="w-5 h-5 <?php echo $module['status']=="OK"?'text-green-600':'text-red-600'; ?>"></i>
                  </div>
                  <div>
                    <h3 class="font-medium text-gray-800"><?php echo htmlspecialchars($module['name']); ?></h3>
                    <p class="text-sm text-gray-500">HRMS Module</p>
                  </div>
                </div>

                <!-- Right: Status Badge -->
                <span class="px-3 py-1 rounded-full text-sm font-medium whitespace-nowrap <?php echo $module['status']=="OK"?'bg-green-100 text-green-800':'bg-red-100 text-red-800'; ?>">
                  <?php 
                    echo $module['status']; 
                    if($module['status'] === 'Offline') {
                        echo ' (Last: '.date('Y-m-d H:i:s', strtotime($module['last_heartbeat'])).')';
                    }
                  ?>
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
                <h2 class="text-xl font-bold text-gray-800 mb-2 sm:mb-0">API Status</h2>
                <span class="text-sm text-gray-500">Last API Call</span>
              </div>

              <div class="space-y-4">
                <?php if(!empty($apiModules)): ?>
                  <?php foreach($apiModules as $api): ?>
                    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between p-4 bg-white rounded-lg border 
                      <?php echo $api['status']=="OK" ? 'border-green-200' : 'border-red-200'; ?>">
                      
                      <!-- Left -->
                      <div class="flex items-center mb-2 sm:mb-0">
                        <div class="p-2 mr-4 rounded-lg 
                          <?php echo $api['status']=="OK" ? 'bg-green-100' : 'bg-red-100'; ?>">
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
                      <span class="px-3 py-1 rounded-full text-sm font-medium whitespace-nowrap
                        <?php echo $api['status']=="OK" ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800'; ?>">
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
                <h2 class="text-xl font-bold text-gray-800 mb-2 sm:mb-0">Mobile API Status</h2>
                <span class="text-sm text-gray-500">Last API Call</span>
              </div>

              <div class="space-y-4">
                <?php if(!empty($mobileApiModules)): ?>
                  <?php foreach($mobileApiModules as $mobileApi): ?>
                    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between p-4 bg-white rounded-lg border 
                      <?php echo $mobileApi['status']=="OK" ? 'border-green-200' : 'border-red-200'; ?>">
                      
                      <!-- Left - with full filename visible -->
                      <div class="flex items-start sm:items-center mb-2 sm:mb-0 w-full sm:w-auto">
                        <div class="p-2 mr-4 rounded-lg flex-shrink-0
                          <?php echo $mobileApi['status']=="OK" ? 'bg-green-100' : 'bg-red-100'; ?>">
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
                        <span class="px-3 py-1 rounded-full text-sm font-medium whitespace-nowrap
                          <?php echo $mobileApi['status']=="OK" ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800'; ?>">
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
                <h2 class="text-xl font-bold text-gray-800">System Alerts</h2>

                <?php if (count($alerts) > 0): ?>
                  <span class="flex items-center px-3 py-1 bg-red-100 text-red-800 rounded-full text-sm font-medium">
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

    </div>
  </div>

</body>
</html>