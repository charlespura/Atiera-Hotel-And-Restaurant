<?php
/**
 * Endpoint of the clock-in kiosk (clockinPython.php). JSON in, JSON out.
 *
 *   POST ?action=status   is the Python face service running, how many staff faces are ready; after the
 *                         place check it also sends users.reference_image, so new or changed photos are read
 *   POST ?action=verify   {"frames": {"main", "blink", "move"}}: the Python service checks the live face and
 *                         finds the employee on this computer, no cloud (python/face_service); then this file
 *                         clocks them in or out (app/Support/face_attendance.php, private photos)
 *
 * No sign-in; instead the place is checked (app/Support/kiosk.php): a registered kiosk once any is registered,
 * the office network when attendance_office_ips is set, and a location from geoLocation.php less than 15 minutes old.
 */
require_once __DIR__ . '/../../app/Support/audit_request.php'; // audit trail and form token check
session_start();
require_once __DIR__ . '/../../app/Support/face_service.php';
require_once __DIR__ . '/../../app/Support/face_attendance.php';

date_default_timezone_set('Asia/Manila');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

const FP_MAX_BODY = 4000000;        // three camera frames are about 0.3 MB
const FP_ATTEMPTS_PER_MINUTE = 10;  // per browser session: stops someone trying photo after photo
const FP_PHOTO_DIR = ''; // photos are private files now (app/Support/hr3_files.php); fa_record() ignores this

function fp_reply(array $body, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function fp_db(): mysqli
{
    include __DIR__ . '/../../config/database/connection.php';
    /** @var mysqli $conn */
    $conn->query("SET time_zone = '+08:00'");
    return $conn;
}

/** user_id => username, for naming photos the service could not use. */
function fp_usernames(mysqli $db, array $faces): array
{
    $names = [];
    foreach ((array) ($faces['problems'] ?? []) as $problem) {
        $id = (string) ($problem['user_id'] ?? '');
        if ($id === '' || isset($names[$id])) {
            continue;
        }
        $stmt = $db->prepare('SELECT username FROM users WHERE user_id = ? LIMIT 1');
        $stmt->bind_param('s', $id);
        $stmt->execute();
        $names[$id] = (string) ($stmt->get_result()->fetch_assoc()['username'] ?? $id);
        $stmt->close();
    }
    return $names;
}

/** The matched account's employee record and the name to greet them with. */
function fp_person(mysqli $db, string $userId): ?array
{
    $stmt = $db->prepare(
        "SELECT u.user_id, u.username, e.employee_id, e.first_name, e.last_name, e.preferred_name
           FROM users u LEFT JOIN employees e ON e.user_id = u.user_id
          WHERE u.user_id = ? LIMIT 1"
    );
    $stmt->bind_param('s', $userId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$row) {
        return null;
    }
    $first = trim((string) ($row['preferred_name'] ?: $row['first_name']));
    $full = trim($first . ' ' . (string) $row['last_name']);
    return [
        'user_id' => (string) $row['user_id'],
        'employee_id' => (string) ($row['employee_id'] ?? ''),
        'username' => (string) $row['username'],
        'name' => $full !== '' ? $full : (string) $row['username'],
    ];
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    header('Allow: POST');
    fp_reply(['ok' => false, 'message' => 'Use POST.'], 405);
}
$action = (string) ($_GET['action'] ?? '');
// Registered kiosk, office network and a recent location (app/Support/kiosk.php): a location alone can be faked.
require_once __DIR__ . '/../../app/Support/kiosk.php';
$placeProblem = kiosk_problem($_SESSION);
$geoAllowed = $placeProblem === null;

// ---------------------------------------------------------------------------------------------------------
// STATUS
// ---------------------------------------------------------------------------------------------------------
if ($action === 'status') {
    session_write_close();
    $problem = hr3_face_service_setup_problem();
    if ($problem !== '') {
        fp_reply(['ok' => true, 'service' => 'not_set_up', 'message' => $problem]);
    }
    $db = null;
    if ($geoAllowed) {
        $db = fp_db();
        $call = hr3_face_service_call('POST', '/faces/sync', ['users' => hr3_face_reference_users($db)], 10);
    } else {
        $call = hr3_face_service_call('GET', '/health', null, 5);
    }
    if (!$call['ok']) {
        fp_reply(['ok' => true, 'service' => 'off', 'message' => $call['error']]);
    }
    $faces = (array) ($call['data']['faces'] ?? []);
    fp_reply(['ok' => true, 'service' => 'on', 'faces' => hr3_face_service_summary($faces, $db ? fp_usernames($db, $faces) : [])]);
}

if ($action !== 'verify') {
    fp_reply(['ok' => false, 'message' => 'Unknown action.'], 400);
}

// ---------------------------------------------------------------------------------------------------------
// VERIFY: live face check and match (Python), then clock in / out (PHP)
// ---------------------------------------------------------------------------------------------------------
if (!$geoAllowed) {
    fp_reply(['ok' => false, 'type' => 'error', 'code' => $placeProblem === 'Location verification required.' ? 'location' : 'place',
        'message' => $placeProblem], 403);
}

$recent = array_values(array_filter((array) ($_SESSION['face_python_attempts'] ?? []), static function ($at) {
    return is_int($at) && $at > time() - 60;
}));
if (count($recent) >= FP_ATTEMPTS_PER_MINUTE) {
    fp_reply(['ok' => false, 'type' => 'error', 'code' => 'too_many', 'message' => 'Too many tries. Please wait a minute.'], 429);
}
$recent[] = time();
$_SESSION['face_python_attempts'] = $recent;
session_write_close(); // the check takes a few seconds; the page's status calls must not wait for it

$raw = file_get_contents('php://input', false, null, 0, FP_MAX_BODY + 1);
$body = is_string($raw) && strlen($raw) <= FP_MAX_BODY ? json_decode($raw, true) : null;
$frames = is_array($body) ? ($body['frames'] ?? null) : null;
if (!is_array($frames)) {
    fp_reply(['ok' => false, 'type' => 'error', 'code' => 'bad_frame', 'message' => 'No image data received from webcam.'], 400);
}
$frames = array_intersect_key($frames, ['main' => 1, 'blink' => 1, 'move' => 1]);
foreach (['main', 'blink', 'move'] as $name) {
    if (!isset($frames[$name]) || !is_string($frames[$name]) || $frames[$name] === '') {
        fp_reply(['ok' => false, 'type' => 'error', 'code' => 'bad_frame', 'message' => 'No image data received from webcam.'], 400);
    }
}
$jpeg = base64_decode((string) preg_replace('~^data:image/[a-z]+;base64,~i', '', $frames['main']), true);
if ($jpeg === false || strlen($jpeg) < 1000) {
    fp_reply(['ok' => false, 'type' => 'error', 'code' => 'bad_frame', 'message' => 'No image data received from webcam.'], 400);
}

$db = fp_db();
$call = hr3_face_service_call('POST', '/verify', ['frames' => $frames, 'users' => hr3_face_reference_users($db)], 45);
if (!$call['ok']) {
    fp_reply(['ok' => false, 'type' => 'error', 'code' => 'service_off', 'message' => $call['error']], 503);
}
$check = (array) $call['data'];

if (empty($check['ok'])) {
    $code = (string) ($check['code'] ?? 'not_recognized');
    hr3_audit('timeCheck.face_python.reject', [
        'module' => 'timeCheck',
        'status' => 'failed',
        'description' => 'Python face clock-in refused: ' . $code,
        'details' => ['code' => $code, 'readings' => $check['readings'] ?? null, 'ms' => $check['ms'] ?? null],
    ]);
    fp_reply(['ok' => false, 'type' => 'error', 'code' => $code,
        'message' => (string) ($check['message'] ?? 'Face not recognized! Please try again.')]);
}

$person = fp_person($db, (string) $check['user_id']);
if (!$person) {
    fp_reply(['ok' => false, 'type' => 'error', 'code' => 'not_recognized', 'message' => 'Face not recognized! Please try again.']);
}
if ($person['employee_id'] === '') {
    fp_reply(['ok' => false, 'type' => 'error', 'code' => 'no_employee', 'message' => "No employee record found for {$person['username']}."]);
}

$result = fa_record($db, $person, $jpeg, new DateTimeImmutable('now', new DateTimeZone('Asia/Manila')), FP_PHOTO_DIR,
    isset($check['confidence']) && is_numeric($check['confidence']) ? (float) $check['confidence'] : null);
hr3_audit('timeCheck.face_python.' . ($result['ok'] ? $result['action'] : 'reject'), [
    'module' => 'timeCheck',
    'target_user_id' => $person['user_id'],
    'status' => $result['ok'] ? 'success' : 'failed',
    'description' => $result['message'],
    'details' => [
        'employee' => $person['name'],
        'confidence' => $check['confidence'] ?? null,
        'engine' => 'Python on this computer (YuNet + SFace + MediaPipe)',
        'ms' => $check['ms'] ?? null,
        'schedule_id' => $result['schedule_id'] ?? null,
    ],
]);

fp_reply([
    'ok' => $result['ok'],
    'type' => $result['type'],
    'code' => $result['ok'] ? $result['action'] : 'attendance',
    'action' => $result['action'],
    'name' => $person['name'],
    'message' => $result['message'],
    'speech' => $result['speech'],
    'time' => $result['time'] ?? null,      // shown on the result card
    'shift' => $result['shift'] ?? null,
    'hours' => $result['hours'] ?? null,
    'confidence' => $check['confidence'] ?? null,
    'ms' => $check['ms'] ?? null,
]);
