<?php
header('Content-Type: application/json');

// CPU usage (Linux example)
$load = sys_getloadavg(); // Returns array with 1, 5, 15 min load
$cpu = $load[0] * 100; // Approximation

// Memory usage
$mem = shell_exec("free -m");
preg_match('/Mem:\s+(\d+)\s+(\d+)/', $mem, $matches);
$totalMem = $matches[1];
$usedMem = $matches[2];
$memPercent = round(($usedMem/$totalMem)*100,2);

// Disk usage
$diskPercent = round(disk_free_space("/") / disk_total_space("/") * 100,2);
$diskPercent = 100 - $diskPercent;

// Uptime
$uptime = shell_exec("uptime -p");

// JSON response
echo json_encode([
    "cpu_percent" => $cpu,
    "memory_percent" => $memPercent,
    "disk_percent" => $diskPercent,
    "uptime" => trim($uptime)
]);
?>
