<?php
require_once __DIR__ . '/../../app/Support/audit_request.php'; // audit trail
// ----------------------------------------------------
// MOBILE API VERSION of verify.php
// ----------------------------------------------------
date_default_timezone_set('Asia/Manila');
error_reporting(E_ALL);
ini_set('display_errors', 1);

header("Content-Type: application/json");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST");
header("Access-Control-Allow-Headers: Content-Type");

// ---------------------
// CONFIG
// ---------------------
require_once __DIR__ . '/../../app/Support/env.php';
$api_key    = hr3_env('FACEPP_API_KEY', '');
$api_secret = hr3_env('FACEPP_API_SECRET', '');
$GRACE_MINUTES = 15;

$baseUploadDir = __DIR__ . '/AtieraHr3/uploads/attenance/';
$clockInDir    = $baseUploadDir . 'clock_in/';
$clockOutDir   = $baseUploadDir . 'clock_out/';
$tempDir       = __DIR__ . '/AtieraHr3/uploads/reference_image/';

foreach ([$baseUploadDir, $clockInDir, $clockOutDir, $tempDir] as $dir) {
    if (!is_dir($dir)) mkdir($dir, 0777, true);
}

// ---------------------
// DATABASE
// ---------------------
include __DIR__ . '/../../config/database/employee.php';
$empConn = $conn;

include __DIR__ . '/../../config/database/main.php';
$mainConn = $conn;

$mainConn->query("SET time_zone = '+08:00'");
$empConn->query("SET time_zone = '+08:00'");

// ---------------------
// HELPERS
// ---------------------
function respond_json($message, $status = 'success', $extra = []) {
    echo json_encode(array_merge([
        'status' => $status,
        'message' => $message
    ], $extra));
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
    $err = curl_error($ch);
    curl_close($ch);
    if (!$response) return ['error' => "Face++ request error: $err"];
    $json = json_decode($response, true);
    if (!is_array($json)) return ['error' => 'Face++ invalid response'];
    if (isset($json['error_message'])) return ['error' => "Face++ API error: " . $json['error_message']];
    return $json;
}

function get_today_or_overnight_schedule(mysqli $db, string $employee_id): ?array {
    $today = date('Y-m-d');
    $sql = "SELECT es.schedule_id, es.work_date, s.shift_id, s.name AS shift_name,
                   s.start_time, s.end_time, s.is_overnight
            FROM employee_schedules es
            INNER JOIN shifts s ON es.shift_id = s.shift_id
            WHERE es.employee_id = ? AND es.work_date = ? AND es.status = 'scheduled'
            LIMIT 1";
    $stmt = $db->prepare($sql);
    $stmt->bind_param('ss', $employee_id, $today);
    $stmt->execute();
    $res = $stmt->get_result();
    if ($res && $res->num_rows > 0) return $res->fetch_assoc();

    // Yesterday (overnight)
    $yesterday = date('Y-m-d', strtotime('-1 day'));
    $sql = "SELECT es.schedule_id, es.work_date, s.shift_id, s.name AS shift_name,
                   s.start_time, s.end_time, s.is_overnight
            FROM employee_schedules es
            INNER JOIN shifts s ON es.shift_id = s.shift_id
            WHERE es.employee_id = ? AND es.work_date = ? AND es.status = 'scheduled' AND s.is_overnight = 1
            LIMIT 1";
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

// ---------------------
// RECEIVE IMAGE
// ---------------------
if (!isset($_POST['current']) || empty($_POST['current'])) {
    respond_json("No image data received.", "error");
}

$raw = str_replace(['data:image/jpeg;base64,','data:image/png;base64,',' '],'', $_POST['current']);
$tempImage = $tempDir . 'temp_' . time() . '_' . bin2hex(random_bytes(4)) . '.jpg';
file_put_contents($tempImage, base64_decode($raw));

// ---------------------
// FACE++ MATCH
// ---------------------
$usersStmt = $mainConn->prepare("SELECT user_id, username, reference_image FROM users WHERE reference_image IS NOT NULL");
$usersStmt->execute();
$usersRes = $usersStmt->get_result();
if ($usersRes->num_rows == 0) {
    @unlink($tempImage);
    respond_json("No registered users with reference images.", "error");
}

$matched = false;
$matchedUser = null;
while ($user = $usersRes->fetch_assoc()) {
    $referencePath = __DIR__ . '/../' . ltrim($user['reference_image'], '/');
    if (!file_exists($referencePath)) continue;
    $compare = facepp_compare($api_key, $api_secret, $referencePath, $tempImage);
    if (isset($compare['error'])) continue;
    if (($compare['confidence'] ?? 0) > 85) {
        $matched = true;
        $matchedUser = $user;
        break;
    }
}

if (!$matched) {
    @unlink($tempImage);
    respond_json("Face not recognized!", "error");
}

// ---------------------
// MAP USER -> EMPLOYEE
// ---------------------
$user_id = $matchedUser['user_id'];
$username = $matchedUser['username'];

$empStmt = $empConn->prepare("SELECT employee_id FROM employees WHERE user_id = ? LIMIT 1");
$empStmt->bind_param('s', $user_id);
$empStmt->execute();
$empRes = $empStmt->get_result();
if ($empRes->num_rows == 0) {
    @unlink($tempImage);
    respond_json("No employee record found for $username", "error");
}
$employee_id = $empRes->fetch_assoc()['employee_id'];

// ---------------------
// GET SCHEDULE
// ---------------------
$sched = get_today_or_overnight_schedule($mainConn, $employee_id);
if (!$sched) {
    @unlink($tempImage);
    respond_json("$username has no schedule assigned today.", "error");
}

$schedule_id = $sched['schedule_id'];
$shift_name  = $sched['shift_name'];
$workDate    = $sched['work_date'];
$start_time  = $sched['start_time'];
$end_time    = $sched['end_time'];
$isOvernight = (bool)$sched['is_overnight'];

list($shiftStart, $shiftEnd) = get_shift_window($workDate, $start_time, $end_time, $isOvernight);
$now = new DateTime();

// ---------------------
// TIME VALIDATION
// ---------------------
$graceEnd = (clone $shiftStart)->modify("+{$GRACE_MINUTES} minutes");
if ($now < $shiftStart) respond_json("Too early to clock in. Shift starts at ".$shiftStart->format('H:i:s'), "error");
if ($now > $shiftEnd) respond_json("Shift ended at ".$shiftEnd->format('H:i:s'), "error");

// ---------------------
// ATTENDANCE LOGIC
// ---------------------
$attendance = get_open_attendance($mainConn, $schedule_id, $user_id);

date_default_timezone_set('Asia/Manila');
$tz = new DateTimeZone('Asia/Manila');

if ($attendance === null) {
    // CLOCK IN
    $finalInPath = $clockInDir . $user_id . '_' . time() . '.jpg';
    if (!rename($tempImage, $finalInPath)) { copy($tempImage, $finalInPath); @unlink($tempImage); }

    $ins = $mainConn->prepare("INSERT INTO attendance (attendance_id, schedule_id, user_id, clock_in, clock_in_image) VALUES (UUID(), ?, ?, NOW(), ?)");
    $ins->bind_param('sss', $schedule_id, $user_id, $finalInPath);
    if ($ins->execute()) {
        respond_json("$username Clocked In! Shift: $shift_name ($start_time-$end_time)", "success", [
            'clock_in_time' => (new DateTime())->format('Y-m-d H:i:s')
        ]);
    } else {
        @unlink($finalInPath);
        respond_json("DB Error (Clock In): ".$ins->error, "error");
    }
} else {
    // CLOCK OUT
    if (!empty($attendance['clock_out'])) respond_json("$username already clocked out.", "error");

    $finalOutPath = $clockOutDir . $user_id . '_' . time() . '.jpg';
    if (!rename($tempImage, $finalOutPath)) { copy($tempImage, $finalOutPath); @unlink($tempImage); }

    $clockInDT  = new DateTime($attendance['clock_in'], $tz);
    $clockOutDT = new DateTime('now', $tz);

    $secondsWorked = max(0, $clockOutDT->getTimestamp() - $clockInDT->getTimestamp());
    $workedHours = $secondsWorked / 3600;
    $hours = floor($workedHours);
    $minutes = round(($workedHours - $hours) * 60);
    $workedTimeStr = sprintf("%dh %02dm", $hours, $minutes);

    $upd = $mainConn->prepare("UPDATE attendance SET clock_out = NOW(), clock_out_image = ?, hours_worked = ? WHERE attendance_id = ? LIMIT 1");
    $upd->bind_param('sds', $finalOutPath, $workedHours, $attendance['attendance_id']);
    if ($upd->execute()) {
        respond_json("$username Clocked Out! Hours worked: $workedTimeStr", "success", [
            'clock_out_time' => (new DateTime())->format('Y-m-d H:i:s'),
            'hours_worked' => $workedTimeStr
        ]);
    } else {
        @unlink($finalOutPath);
        respond_json("DB Error (Clock Out): ".$upd->error, "error");
    }
}

// Fallback
@unlink($tempImage);
respond_json("No action taken.", "error");
?>
