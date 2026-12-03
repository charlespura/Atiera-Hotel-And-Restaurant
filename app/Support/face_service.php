<?php
/**
 * PHP side of the Python face service (python/face_service, runs on this computer with no cloud service),
 * used by public/timeCheck/verifyPython.php.
 *
 *   hr3_face_service_call('GET', '/health')                       // ['ok' => bool, 'status' => int, 'data' => array|null, 'error' => string]
 *   hr3_face_service_call('POST', '/verify', ['frames' => [...]])
 *   hr3_face_reference_users($db)                                 // [['user_id' => ..., 'path' => absolute file], ...]
 *
 * The service listens on this computer only (FACE_SERVICE_URL, default http://127.0.0.1:5001) and needs
 * FACE_SERVICE_TOKEN from .env in the X-Face-Token header. The URL is refused unless it is a loopback
 * address, so staff photos and the token never go to another machine by a mistyped setting.
 */
require_once __DIR__ . '/env.php';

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
    require_once __DIR__ . '/hr3/files.php';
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
