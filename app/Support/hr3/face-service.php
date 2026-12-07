<?php

/**
 * PHP side of the Python face service (python/face_service, runs on this computer with no cloud service),
 * used by public/hr3/time-check/verify-python.php.
 *
 *   hr3_face_service_call('GET', '/health')                       // ['ok' => bool, 'status' => int, 'data' => array|null, 'error' => string]
 *   hr3_face_service_call('POST', '/verify', ['frames' => [...]])
 *   hr3_face_reference_users($db)                                 // [['user_id' => ..., 'path' => absolute file], ...]
 *
 * The service listens on this computer only (FACE_SERVICE_URL, default http://127.0.0.1:5001) and needs
 * FACE_SERVICE_TOKEN from .env in the X-Face-Token header. The URL is refused unless it is a loopback
 * address, so staff photos and the token never go to another machine by a mistyped setting.
 */
require_once dirname(__DIR__) . '/system/env.php';

function hr3_face_service_url(): string
{
    return rtrim((string) app_env('FACE_SERVICE_URL', 'http://127.0.0.1:5001'), '/');
}

function hr3_face_service_url_is_local(string $url): bool
{
    $parts = parse_url($url);
    return is_array($parts)
        && ($parts['scheme'] ?? '') === 'http'
        && in_array(strtolower((string) ($parts['host'] ?? '')), ['127.0.0.1', 'localhost', '[::1]', '::1'], true)
        && !isset($parts['user']) && !isset($parts['pass']);
}

/** Is the service set up in .env at all? ('' when it is, else what is missing, in plain words.) */
function hr3_face_service_setup_problem(): string
{
    if (strlen((string) app_env('FACE_SERVICE_TOKEN', '')) < 24) {
        return 'FACE_SERVICE_TOKEN is not set in .env (at least 24 characters).';
    }
    if (!hr3_face_service_url_is_local(hr3_face_service_url())) {
        return 'FACE_SERVICE_URL must point to this computer (http://127.0.0.1:...).';
    }
    return '';
}

function hr3_face_service_call(string $method, string $path, ?array $body = null, int $timeout = 45): array
{
    $problem = hr3_face_service_setup_problem();
    if ($problem !== '') {
        return ['ok' => false, 'status' => 0, 'data' => null, 'error' => $problem];
    }
    $headers = ['Accept: application/json', 'X-Face-Token: ' . app_env('FACE_SERVICE_TOKEN', '')];
    $options = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_CONNECTTIMEOUT => 2, // a local service answers at once; "off" must show quickly
        CURLOPT_TIMEOUT => $timeout,
        CURLOPT_PROXY => '',         // never through a proxy, even if one is set for the machine
        CURLOPT_FOLLOWLOCATION => false,
    ];
    if ($body !== null) {
        $headers[] = 'Content-Type: application/json';
        $options[CURLOPT_POSTFIELDS] = json_encode($body, JSON_UNESCAPED_SLASHES);
    }
    $options[CURLOPT_HTTPHEADER] = $headers;

    $ch = curl_init(hr3_face_service_url() . $path);
    curl_setopt_array($ch, $options);
    $response = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $error = curl_error($ch);
    curl_close($ch);

    if ($response === false) {
        return ['ok' => false, 'status' => 0, 'data' => null, 'error' => 'The Python face service is not running (' . $error . ').'];
    }
    $data = json_decode((string) $response, true);
    if ($status === 401) {
        return ['ok' => false, 'status' => 401, 'data' => null, 'error' => 'The Python face service refused FACE_SERVICE_TOKEN. Restart it after changing .env.'];
    }
    if ($status >= 400 || !is_array($data)) {
        return ['ok' => false, 'status' => $status, 'data' => is_array($data) ? $data : null, 'error' => 'The Python face service answered with an error (HTTP ' . $status . ').'];
    }
    return ['ok' => true, 'status' => $status, 'data' => $data, 'error' => ''];
}

/**
 * Everyone with a reference photo (users.reference_image). The photos are private files in storage/private/hr/faces
 * (app/Support/hr3/files.php); the service decides itself which are new or changed, and reads only that folder.
 */
function hr3_face_reference_users(mysqli $db): array
{
    require_once dirname(__DIR__) . '/hr3/files.php';
    $users = [];
    $result = $db->query("SELECT user_id, reference_image FROM users WHERE reference_image IS NOT NULL AND reference_image <> ''");
    while ($result && ($row = $result->fetch_assoc())) {
        $users[] = [
            'user_id' => (string) $row['user_id'],
            'path' => hr3_file_abs((string) $row['reference_image'], 'faces') ?? hr3_face_dir() . '/missing',
        ];
    }
    return $users;
}

/** Ask the running face service whether it finds a face in this user's photo: null = fine or service off, else the problem. */
function hr3_face_photo_problem(mysqli $db, string $userId): ?string
{
    if (hr3_face_service_setup_problem() !== '') {
        return null;
    }
    $call = hr3_face_service_call('POST', '/faces/sync', ['users' => hr3_face_reference_users($db)], 15);
    if (!$call['ok']) {
        return null; // the service is off: the photo is checked at the next clock-in sync
    }
    foreach ((array) ($call['data']['faces']['problems'] ?? []) as $problem) {
        if ((string) ($problem['user_id'] ?? '') === $userId) {
            return (string) ($problem['problem'] ?? 'no usable face');
        }
    }
    return null;
}

/** Short words for the page, from the service's FaceSet status. */
function hr3_face_service_summary(array $faces, array $names = []): array
{
    $problems = [];
    foreach ((array) ($faces['problems'] ?? []) as $problem) {
        $who = $names[$problem['user_id'] ?? ''] ?? ($problem['user_id'] ?? '?');
        $problems[] = $who . ': ' . ($problem['problem'] ?? 'not set up');
    }
    return [
        'enrolled' => (int) ($faces['enrolled'] ?? 0),
        'pending' => (int) ($faces['pending'] ?? 0),
        'running' => !empty($faces['running']),
        'last_error' => (string) ($faces['last_error'] ?? ''),
        'problems' => array_slice($problems, 0, 10),
    ];
}

/* ======================================================================
 * ON/OFF switch (Settings → System Health → Face recognition)
 *
 * The web server never starts Python itself: Apache runs as another user (daemon) and cannot use the .venv, and a
 * page that starts programs is a risk. The switch is only a row in system_settings. A small helper that macOS starts
 * at sign-in (python/face_service/watch.sh, installed once with install-autostart.sh) asks
 * tools/face-service-switch.php every few seconds and starts or stops the service to match.
 *
 *   hr3_face_service_enabled($db)            is the switch ON? (ON when never set or the table is missing)
 *   hr3_face_service_set_enabled($db, ...)   flips it (System Health, system.settings.manage)
 *   hr3_face_helper_check_in($db)            the helper says it is alive (tools/face-service-switch.php)
 *   hr3_face_service_state($db)              running / starting / stopping / off / no_helper / not_set_up, in words
 * ==================================================================== */

const HR3_FACE_SWITCH_KEY = 'face_service_enabled';
const HR3_FACE_HELPER_KEY = 'face_service_helper_seen';
const HR3_FACE_HELPER_EVERY = 5;   // seconds between the helper's checks (watch.sh)
const HR3_FACE_HELPER_LOST = 30;   // no check-in for this long: the helper is not running

function hr3_face_setting_get(?mysqli $db, string $key): ?string
{
    if (!$db) {
        return null;
    }
    try {
        $stmt = $db->prepare('SELECT setting_value FROM system_settings WHERE setting_key = ?');
        $stmt->bind_param('s', $key);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $row ? (string) $row['setting_value'] : null;
    } catch (Throwable $error) {
        return null; // system_settings not imported yet (database/migrations/20261219_session_timeout.sql)
    }
}

function hr3_face_setting_put(mysqli $db, string $key, string $value, ?string $userId): void
{
    $stmt = $db->prepare('INSERT INTO system_settings (setting_key, setting_value, updated_by) VALUES (?, ?, ?)
                          ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_by = VALUES(updated_by)');
    $stmt->bind_param('sss', $key, $value, $userId);
    $stmt->execute();
    $stmt->close();
}

function hr3_face_service_enabled(?mysqli $db): bool
{
    return hr3_face_setting_get($db, HR3_FACE_SWITCH_KEY) !== '0';
}

function hr3_face_service_set_enabled(mysqli $db, bool $on, string $userId): void
{
    hr3_face_setting_put($db, HR3_FACE_SWITCH_KEY, $on ? '1' : '0', $userId !== '' ? $userId : null);
}

function hr3_face_helper_check_in(mysqli $db): void
{
    hr3_face_setting_put($db, HR3_FACE_HELPER_KEY, (string) time(), null);
}

/** Seconds since the helper last checked in; null when it never has. */
function hr3_face_helper_seen_ago(?mysqli $db): ?int
{
    $seen = hr3_face_setting_get($db, HR3_FACE_HELPER_KEY);
    return is_numeric($seen) ? max(0, time() - (int) $seen) : null;
}

/** Everything the System Health card shows. */
function hr3_face_service_state(?mysqli $db): array
{
    $enabled = hr3_face_service_enabled($db);
    $seenAgo = hr3_face_helper_seen_ago($db);
    $helper = $seenAgo !== null && $seenAgo <= HR3_FACE_HELPER_LOST;
    $problem = hr3_face_service_setup_problem();
    $up = $problem === '' && hr3_face_service_call('GET', '/health', null, 3)['ok'];

    if ($problem !== '') {
        [$state, $text] = ['not_set_up', 'Not set up: ' . $problem];
    } elseif ($up && $enabled) {
        [$state, $text] = ['running', 'Running. Face clock-in works.'];
    } elseif ($up) {
        [$state, $text] = $helper
            ? ['stopping', 'Turning off…']
            : ['stopping', 'Still running: the helper that turns it off is not installed (see below).'];
    } elseif ($enabled && $helper) {
        [$state, $text] = ['starting', 'Starting… The very first start installs packages and downloads models, which can take a few minutes.'];
    } elseif ($enabled) {
        [$state, $text] = ['no_helper', 'Not running: the helper that starts it is not installed or not running (see below).'];
    } else {
        [$state, $text] = ['off', 'Turned off. Staff cannot clock in by face; HR enters the attendance.'];
    }
    return ['state' => $state, 'text' => $text, 'enabled' => $enabled, 'running' => $up,
            'helper' => $helper, 'helper_seen_ago' => $seenAgo];
}
