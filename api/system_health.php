<?php
header('Content-Type: application/json');

$os = PHP_OS_FAMILY;

// Default values
$cpuPercent = 0;
$memPercent = 0;
$diskPercent = 0;
$uptime = "Unknown";
$alerts = [];

try {
    // ----------------------
    // DISK USAGE (Safe path)
    // ----------------------
    $diskPercent = round(100 - (disk_free_space(__DIR__) / disk_total_space(__DIR__) * 100), 2);

    if ($diskPercent > 90) $alerts[] = "Disk usage is high: {$diskPercent}%";

    // ----------------------
    // SYSTEM-SPECIFIC
    // ----------------------
    if ($os === 'Linux') {
        // CPU Load
        $load = sys_getloadavg();
        $cpuCores = (int)shell_exec("nproc");
        $cpuPercent = round(($load[0]/$cpuCores)*100, 2);
        if($cpuPercent > 85) $alerts[] = "CPU usage is high: {$cpuPercent}%";

        // Memory
        $memInfo = file_get_contents("/proc/meminfo");
        preg_match('/MemTotal:\s+(\d+) kB/', $memInfo, $totalMatches);
        preg_match('/MemAvailable:\s+(\d+) kB/', $memInfo, $availMatches);
        if(isset($totalMatches[1], $availMatches[1]) && $totalMatches[1] > 0) {
            $memPercent = round((($totalMatches[1]-$availMatches[1])/$totalMatches[1])*100,2);
            if($memPercent > 90) $alerts[] = "Memory usage is high: {$memPercent}%";
        }

        // Uptime
        $uptimeRaw = file_get_contents("/proc/uptime");
        if($uptimeRaw) {
            $seconds = (int)explode(' ', $uptimeRaw)[0];
            $uptime = sprintf("%d days, %d hours, %d minutes", floor($seconds/86400), floor(($seconds%86400)/3600), floor(($seconds%3600)/60));
        }

    } elseif($os === 'Darwin') {
        // macOS
        $load = sys_getloadavg();
        $cpuCores = (int)shell_exec("sysctl -n hw.ncpu");
        $cpuPercent = round(($load[0]/$cpuCores)*100,2);
        if($cpuPercent > 85) $alerts[] = "CPU usage is high: {$cpuPercent}%";

        // Memory
        $vm = shell_exec("vm_stat");
        if($vm){
            preg_match('/page size of (\d+) bytes/', $vm, $pageSizeMatches);
            $pageSize = $pageSizeMatches[1] ?? 4096;
            preg_match_all('/Pages (active|wired down|speculative|inactive):\s+(\d+)/', $vm, $matches, PREG_SET_ORDER);
            $usedPages = 0;
            $freePages = 0;
            foreach($matches as $m){
                if(in_array($m[1], ['active','wired down','speculative','inactive'])){
                    $usedPages += $m[2];
                }
            }
            preg_match('/Pages free:\s+(\d+)/', $vm, $freeMatch);
            $freePages = $freeMatch[1] ?? 0;
            $totalPages = $usedPages + $freePages;
            if($totalPages > 0){
                $memPercent = round(($usedPages/$totalPages)*100,2);
                if($memPercent > 90) $alerts[] = "Memory usage is high: {$memPercent}%";
            }
        }

        // Uptime
        $uptimeRaw = shell_exec("uptime");
        preg_match('/up\s+(.*?),\s+\d+\s+users?/', $uptimeRaw, $matches);
        $uptime = $matches[1] ?? "Unknown";

    } elseif($os === 'Windows') {
        // CPU
        $load = shell_exec("wmic cpu get loadpercentage /value");
        if(preg_match('/LoadPercentage=(\d+)/', $load, $match)) {
            $cpuPercent = (float)$match[1];
            if($cpuPercent > 85) $alerts[] = "CPU usage is high: {$cpuPercent}%";
        }

        // Memory
        $memInfo = shell_exec("wmic OS get FreePhysicalMemory,TotalVisibleMemorySize /value");
        preg_match('/FreePhysicalMemory=(\d+)/', $memInfo, $free);
        preg_match('/TotalVisibleMemorySize=(\d+)/', $memInfo, $total);
        if(isset($free[1], $total[1]) && $total[1] > 0){
            $memPercent = round((($total[1]-$free[1])/$total[1])*100,2);
            if($memPercent > 90) $alerts[] = "Memory usage is high: {$memPercent}%";
        }

        // Uptime
        $uptimeRaw = shell_exec("net stats srv");
        if(preg_match('/Statistics since (.*)/', $uptimeRaw, $match)){
            $start = strtotime($match[1]);
            $seconds = time() - $start;
            $uptime = sprintf("%d days, %d hours, %d minutes", floor($seconds/86400), floor(($seconds%86400)/3600), floor(($seconds%3600)/60));
        }
    }

} catch(Exception $e){
    // keep defaults if any error occurs
}

// Return JSON
echo json_encode([
    "cpu_percent" => $cpuPercent,
    "memory_percent" => $memPercent,
    "disk_percent" => $diskPercent,
    "uptime" => $uptime,
    "alerts" => $alerts
]);
?>