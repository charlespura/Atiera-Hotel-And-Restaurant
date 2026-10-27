<?php
session_start();
error_reporting(E_ALL);
ini_set('display_errors', 1);

if (!isset($_SESSION['geo_allowed']) || $_SESSION['geo_allowed'] !== true) {
    header("HTTP/1.1 403 Forbidden");
    exit("Location verification required.");
}

// ----------------------------------------------------
// CONFIG
// ----------------------------------------------------
date_default_timezone_set('Asia/Manila');

// Face++ credentials
$api_key    = "nlDPUaWDEsAAD81T-zdC3lNhdKOL2zHH";
$api_secret = "nfZ00JGDKhX3izjF0U6H6VwxCWNaoeCn";

// Grace minutes for late allowance
$GRACE_MINUTES = 480;

// Directories
$baseUploadDir = __DIR__ . '/public_html/uploads/attenance/';
$clockInDir    = $baseUploadDir . 'clock_in/';
$clockOutDir   = $baseUploadDir . 'clock_out/';
$tempDir       = __DIR__ . '/public_html/uploads/reference_image/';

foreach ([$baseUploadDir, $clockInDir, $clockOutDir, $tempDir] as $dir) {
    if (!is_dir($dir)) mkdir($dir, 0777, true);
}

// ----------------------------------------------------
// DB CONNECTIONS
// ----------------------------------------------------
include __DIR__ . '/../config/database/employee.php';
$empConn = $conn;

include __DIR__ . '/../config/database/main.php';
$mainConn = $conn;

$mainConn->query("SET time_zone = '+08:00'");
$empConn->query("SET time_zone = '+08:00'");

// ----------------------------------------------------
// HELPERS
// ----------------------------------------------------
function flash_and_redirect(string $message, string $type = 'success'): void {
    $_SESSION['flash_message'] = $message;
    $_SESSION['flash_type'] = $type;
    header("Location: clockin.php");
    exit;
}

function facepp_compare(string $api_key, string $api_secret, string $path1, string $path2): array {
    $url = "https://api-us.faceplusplus.com/facepp/v3/compare";

    $postData = [
        "api_key"    => $api_key,
        "api_secret" => $api_secret,
        "image_file1"=> new CURLFile($path1),
        "image_file2"=> new CURLFile($path2),
    ];

    $ch = curl_init();
    curl_setopt_array($ch, [
        CURLOPT_URL => $url,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $postData,
        CURLOPT_TIMEOUT => 30,
    ]);
    $response = curl_exec($ch);
    $curlErr  = curl_error($ch);
    curl_close($ch);

    if ($response === false) {
        return ['error' => "Face++ request error: $curlErr"];
    }

    $json = json_decode($response, true);
    if (!is_array($json)) {
        return ['error' => 'Face++ invalid response'];
    }
    if (isset($json['error_message'])) {
        return ['error' => "Face++ API error: " . $json['error_message']];
    }
    return $json;
}

function get_today_or_overnight_schedule(mysqli $db, string $employee_id): ?array {
    $today = date('Y-m-d');

    $sql = "
        SELECT es.schedule_id, es.work_date, s.shift_id, s.name AS shift_name,
               s.start_time, s.end_time, s.is_overnight
        FROM employee_schedules es
        INNER JOIN shifts s ON es.shift_id = s.shift_id
        WHERE es.employee_id = ? AND es.work_date = ? AND es.status = 'scheduled'
        LIMIT 1
    ";
    $stmt = $db->prepare($sql);
    $stmt->bind_param('ss', $employee_id, $today);
    $stmt->execute();
    $res = $stmt->get_result();
    if ($res && $res->num_rows > 0) return $res->fetch_assoc();

    $yesterday = date('Y-m-d', strtotime('-1 day'));
    $sql = "
        SELECT es.schedule_id, es.work_date, s.shift_id, s.name AS shift_name,
               s.start_time, s.end_time, s.is_overnight
        FROM employee_schedules es
        INNER JOIN shifts s ON es.shift_id = s.shift_id
        WHERE es.employee_id = ? AND es.work_date = ? AND es.status = 'scheduled' AND s.is_overnight = 1
        LIMIT 1
    ";
    $stmt = $db->prepare($sql);
    $stmt->bind_param('ss', $employee_id, $yesterday);
    $stmt->execute();
    $res = $stmt->get_result();
    if ($res && $res->num_rows > 0) return $res->fetch_assoc();

    return null;
}

function get_shift_window(string $workDate, string $start_time, string $end_time, bool $isOvernight): array {
    if ($isOvernight) {
        $start = new DateTime("$workDate $start_time");
        $end   = new DateTime("$workDate $end_time");
        $end->modify('+1 day');
    } else {
        $start = new DateTime("$workDate $start_time");
        $end   = new DateTime("$workDate $end_time");
    }
    return [$start, $end];
}

function get_open_attendance(mysqli $db, string $schedule_id, string $user_id): ?array {
    $sql = "SELECT * FROM attendance WHERE schedule_id = ? AND user_id = ? LIMIT 1";
    $stmt = $db->prepare($sql);
    $stmt->bind_param('ss', $schedule_id, $user_id);
    $stmt->execute();
    $res = $stmt->get_result();
    if (!$res || $res->num_rows === 0) return null;
    return $res->fetch_assoc();
}

// ----------------------------------------------------
// RECEIVE IMAGE
// ----------------------------------------------------
if (!isset($_POST['current']) || empty($_POST['current'])) {
    flash_and_redirect("No image data received from webcam.", "error");
}

$raw = str_replace(['data:image/jpeg;base64,', 'data:image/png;base64,', ' '], ['', '', '+'], $_POST['current']);
$tempImage = $tempDir . 'temp_' . time() . '_' . bin2hex(random_bytes(4)) . '.jpg';
file_put_contents($tempImage, base64_decode($raw));

// ----------------------------------------------------
// FIND MATCHED USER (Face++)
// ----------------------------------------------------
$usersStmt = $mainConn->prepare("SELECT user_id, username, reference_image FROM users WHERE reference_image IS NOT NULL");
$usersStmt->execute();
$usersRes = $usersStmt->get_result();

if ($usersRes->num_rows == 0) {
    if (file_exists($tempImage)) unlink($tempImage);
    flash_and_redirect("No registered users with reference images found.", "error");
}

$matched = false;
$matchedUser = null;

while ($user = $usersRes->fetch_assoc()) {
    $referencePath = __DIR__ . '/../' . ltrim($user['reference_image'], '/');

    if (!file_exists($referencePath)) continue;

    $compare = facepp_compare($api_key, $api_secret, $referencePath, $tempImage);
    if (isset($compare['error'])) {
        continue;
    }

    $confidence = $compare['confidence'] ?? 0;
    if ($confidence > 85) {
        $matched = true;
        $matchedUser = $user;
        break;
    }
}

if (!$matched) {
    if (file_exists($tempImage)) unlink($tempImage);
    flash_and_redirect("Face not recognized! Please try again.", "error");
}

// ----------------------------------------------------
// MAP user -> employee
// ----------------------------------------------------
$user_id = $matchedUser['user_id'];
$username = $matchedUser['username'];

$empStmt = $empConn->prepare("SELECT employee_id FROM employees WHERE user_id = ? LIMIT 1");
$empStmt->bind_param('s', $user_id);
$empStmt->execute();
$empRes = $empStmt->get_result();

if ($empRes->num_rows == 0) {
    if (file_exists($tempImage)) unlink($tempImage);
    flash_and_redirect("No employee record found for {$username}.", "error");
}

$employee_id = $empRes->fetch_assoc()['employee_id'];

// ----------------------------------------------------
// GET SCHEDULE
// ----------------------------------------------------
$sched = get_today_or_overnight_schedule($mainConn, $employee_id);

if (!$sched) {
    if (file_exists($tempImage)) unlink($tempImage);
    // Voice will announce this message
    flash_and_redirect("⚠️ {$username} has no schedule or shift assigned for today.", "error");
}

$schedule_id = $sched['schedule_id'];
$shift_name  = $sched['shift_name'];
$workDate    = $sched['work_date'];
$start_time  = $sched['start_time'];
$end_time    = $sched['end_time'];
$isOvernight = (bool)$sched['is_overnight'];

list($shiftStart, $shiftEnd) = get_shift_window($workDate, $start_time, $end_time, $isOvernight);
$now = new DateTime();

// ----------------------------------------------------
// TIME VALIDATION
// ----------------------------------------------------
$graceEnd = (clone $shiftStart)->modify("+{$GRACE_MINUTES} minutes");

if ($now < $shiftStart) {
    if (file_exists($tempImage)) unlink($tempImage);
    flash_and_redirect("⏳ Too early to clock in. Your shift starts at " . $shiftStart->format('H:i:s') . ".", "error");
}
if ($now > $shiftEnd) {
    if (file_exists($tempImage)) unlink($tempImage);
    flash_and_redirect("Too late to clock in. Your shift was " . $shiftStart->format('H:i:s') . " – " . $shiftEnd->format('H:i:s') . ".", "error");
}
if ($now > $graceEnd) {
    if (file_exists($tempImage)) unlink($tempImage);
    flash_and_redirect("You are late. Allowed clock-in until " . $graceEnd->format('H:i:s') . ".", "error");
}

// ----------------------------------------------------
// ATTENDANCE LOGIC
// ----------------------------------------------------
date_default_timezone_set('Asia/Manila');
$tz = new DateTimeZone('Asia/Manila');

$attendance = get_open_attendance($mainConn, $schedule_id, $user_id);

if ($attendance === null) {
    // Clock IN
    $finalInPath = $clockInDir . $user_id . '_' . time() . '.jpg';
    if (!rename($tempImage, $finalInPath)) {
        copy($tempImage, $finalInPath);
        @unlink($tempImage);
    }

    $ins = $mainConn->prepare("
        INSERT INTO attendance (attendance_id, schedule_id, user_id, clock_in, clock_in_image)
        VALUES (UUID(), ?, ?, NOW(), ?)
    ");
    $ins->bind_param('sss', $schedule_id, $user_id, $finalInPath);
    
    if ($ins->execute()) {
        // Voice will announce: "Welcome [username], you have successfully clocked in."
        flash_and_redirect("{$username} Clocked In! Shift: {$shift_name} ({$start_time}-{$end_time})", "success");
    } else {
        if (file_exists($finalInPath)) unlink($finalInPath);
        flash_and_redirect("❌ DB Error (Clock In): " . $ins->error, "error");
    }
} else {
    if (!empty($attendance['clock_out'])) {
        if (file_exists($tempImage)) unlink($tempImage);
        flash_and_redirect("{$username} already clocked out for this shift.", "error");
    }

    // Clock OUT
    $finalOutPath = $clockOutDir . $user_id . '_' . time() . '.jpg';
    if (!rename($tempImage, $finalOutPath)) {
        copy($tempImage, $finalOutPath);
        @unlink($tempImage);
    }

    $clockInDT  = new DateTime($attendance['clock_in'], $tz);
    $clockOutDT = new DateTime('now', $tz);

    $secondsWorked = $clockOutDT->getTimestamp() - $clockInDT->getTimestamp();
    if ($secondsWorked < 0) $secondsWorked = 0;

    $workedHours = $secondsWorked / 3600;
    $hours       = floor($workedHours);
    $minutes     = round(($workedHours - $hours) * 60);
    $workedTimeStr = sprintf("%dh %02dm", $hours, $minutes);

    $upd = $mainConn->prepare("
        UPDATE attendance
           SET clock_out = NOW(),
               clock_out_image = ?,
               hours_worked = ?
         WHERE attendance_id = ?
         LIMIT 1
    ");
    $upd->bind_param('sds', $finalOutPath, $workedHours, $attendance['attendance_id']);
    
    if ($upd->execute()) {
        // Voice will announce: "Goodbye [username], you have successfully clocked out. Hours worked: [time]"
        flash_and_redirect("{$username} Clocked Out! Hours worked: {$workedTimeStr}", "success");
    } else {
        if (file_exists($finalOutPath)) unlink($finalOutPath);
        flash_and_redirect("❌ DB Error (Clock Out): " . $upd->error, "error");
    }
}

if (file_exists($tempImage)) unlink($tempImage);
flash_and_redirect("No action taken.", "error");
?>