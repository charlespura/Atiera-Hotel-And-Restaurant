<?php
// monitoring.php
header('Content-Type: text/html');

// ----------- Helper functions -----------

function getDiskPercent() {
    $diskPercent = round(100 - (disk_free_space(__DIR__) / disk_total_space(__DIR__) * 100), 2);
    return $diskPercent;
}

function getMemoryPercent() {
    // Script memory usage (not system memory)
    return round((memory_get_usage(true) / memory_get_peak_usage(true)) * 100, 2);
}

function checkDatabase($host="localhost",$user="root",$pass="",$dbname="hr3_maindbhr3"){
    $conn = @new mysqli($host,$user,$pass,$dbname);
    if($conn->connect_error){
        return "Connection Failed: ".$conn->connect_error;
    }
    $conn->close();
    return "Connection Successful!";
}

// Example HRMS module heartbeat status
function getModuleStatus() {
    // Replace with actual heartbeat tracking if you have a table
    return [
        ["name"=>"Time & Attendance","status"=>"OK"],
        ["name"=>"Leave Management","status"=>"OK"],
        ["name"=>"Claims & Reimbursements","status"=>"OK"],
        ["name"=>"Shift Management","status"=>"OK"]
    ];
}

// Alerts based on thresholds
function getAlerts($diskPercent,$memPercent){
    $alerts = [];
    if($diskPercent > 90) $alerts[] = "Disk usage is high: {$diskPercent}%";
    if($memPercent > 90) $alerts[] = "PHP script memory usage high: {$memPercent}%";
    return $alerts;
}

$diskPercent = getDiskPercent();
$memPercent  = getMemoryPercent();
$dbStatus    = checkDatabase();
$modules     = getModuleStatus();
$alerts      = getAlerts($diskPercent,$memPercent);
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>HRMS Monitoring Dashboard</title>
<style>
body { font-family: Arial, sans-serif; background: #f5f5f5; padding: 20px; }
h1 { text-align: center; color: #333; }
.card { background: #fff; border-radius: 10px; box-shadow: 0 2px 6px rgba(0,0,0,0.1); padding: 20px; margin-bottom: 20px; }
h2 { color: #444; margin-top: 0; }
.status-ok { color: green; font-weight: bold; }
.status-alert { color: red; font-weight: bold; }
.module-list div { margin-bottom: 5px; }
</style>
</head>
<body>

<h1>HRMS Monitoring Dashboard</h1>

<div class="card">
    <h2>System Metrics</h2>
    <p>Disk Usage: <span id="diskPercent"><?php echo $diskPercent; ?></span>%</p>
    <p>PHP Memory Usage: <span id="memPercent"><?php echo $memPercent; ?></span>%</p>
    <p>Database Status: <span id="dbStatus"><?php echo $dbStatus; ?></span></p>
</div>

<div class="card">
    <h2>Module Status</h2>
    <div id="modules" class="module-list">
        <?php
        foreach($modules as $module){
            $class = $module['status']=="OK"?"status-ok":"status-alert";
            echo "<div>{$module['name']}: <span class='{$class}'>{$module['status']}</span></div>";
        }
        ?>
    </div>
</div>

<div class="card">
    <h2>Alerts</h2>
    <div id="alerts">
        <?php
        if(count($alerts)>0){
            foreach($alerts as $alert){
                echo "<div class='status-alert'>{$alert}</div>";
            }
        } else {
            echo "<div class='status-ok'>No alerts</div>";
        }
        ?>
    </div>
</div>

<script>
// Auto-refresh metrics every 10 seconds
setInterval(() => {
    fetch(window.location.href)
    .then(res => res.text())
    .then(html => {
        // Parse updated values
        const parser = new DOMParser();
        const doc = parser.parseFromString(html, "text/html");

        document.getElementById("diskPercent").innerText = doc.getElementById("diskPercent").innerText;
        document.getElementById("memPercent").innerText = doc.getElementById("memPercent").innerText;
        document.getElementById("dbStatus").innerText = doc.getElementById("dbStatus").innerText;

        // Update modules
        const newModules = doc.getElementById("modules").innerHTML;
        document.getElementById("modules").innerHTML = newModules;

        // Update alerts
        const newAlerts = doc.getElementById("alerts").innerHTML;
        document.getElementById("alerts").innerHTML = newAlerts;
    });
}, 10000); // 10 seconds
</script>

</body>
</html>
