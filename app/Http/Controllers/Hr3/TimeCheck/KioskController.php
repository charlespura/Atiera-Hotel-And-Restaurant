<?php

namespace App\Http\Controllers\Hr3\TimeCheck;

use App\Hr3\TimeCheck\FaceAttendance;
use App\Hr3\TimeCheck\FaceService;
use App\Hr3\TimeCheck\KioskGuard;
use App\Support\Audit\AuditTrail;
use App\Support\Db;
use App\Support\RateLimit;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The clock-in kiosk (legacy public/hr3/time-check/clockin-python.php, verify-python.php, geo-location.php). Kiosk
 * devices open these exact addresses, so they are kept. No sign-in: instead the place is checked (KioskGuard), and the
 * Python face service on this computer checks the live face and finds the employee (FaceService); then FaceAttendance
 * clocks them in or out.
 */
final class KioskController
{
    private const MAX_BODY = 4000000;        // three camera frames are about 0.3 MB

    private const ATTEMPTS_PER_MINUTE = 10;  // per browser session: stops someone trying photo after photo

    /** GET clockin-python.php */
    public function page(): View
    {
        $script = base_path('legacy/public/assets/js/face-clock-python.js');
        // MediaPipe (about 14 MB) from this computer when python/face_service/start.sh has downloaded it, otherwise from the internet.
        $vision = base_path('legacy/public/assets/vendor/mediapipe');
        $local = is_file($vision.'/vision_bundle.js') && is_file($vision.'/wasm/vision_wasm_internal.wasm') && is_file($vision.'/face_landmarker.task');

        return view('hr3.clockin-python', [
            'faceScript' => asset('assets/js/face-clock-python.js').'?v='.(is_file($script) ? filemtime($script) : '1'),
            'vision' => $local
                ? ['bundle' => asset('assets/vendor/mediapipe/vision_bundle.js'), 'wasm' => asset('assets/vendor/mediapipe/wasm'),
                    'model' => asset('assets/vendor/mediapipe/face_landmarker.task'), 'local' => true]
                : ['bundle' => 'https://cdn.jsdelivr.net/npm/@mediapipe/tasks-vision@0.10.14/vision_bundle.mjs',
                    'wasm' => 'https://cdn.jsdelivr.net/npm/@mediapipe/tasks-vision@0.10.14/wasm',
                    'model' => 'https://storage.googleapis.com/mediapipe-models/face_landmarker/face_landmarker/float16/1/face_landmarker.task',
                    'local' => false],
        ]);
    }

    /** POST geo-location.php: the browser's position and accuracy, accepted inside an office radius for GEO_MINUTES. */
    public function geo(Request $request, KioskGuard $guard): JsonResponse
    {
        $lat = $request->input('lat');
        $lng = $request->input('lng');
        if (! is_numeric($lat) || ! is_numeric($lng)) {
            return response()->json(['error' => 'Missing coordinates'], 400);
        }
        // At most 10 location checks per 10 minutes from one browser session.
        $session = $request->session();
        $tries = array_values(array_filter((array) $session->get('geo_tries', []), static fn ($at) => is_int($at) && $at > time() - 600));
        if (count($tries) >= 10) {
            return response()->json(['status' => 'denied', 'message' => 'Too many location checks. Please wait a few minutes.'], 429);
        }
        $tries[] = time();
        $session->put('geo_tries', $tries);

        $accuracy = is_numeric($request->input('accuracy')) ? (float) $request->input('accuracy') : null;
        $offices = Db::all('SELECT id, latitude, longitude, allowed_radius FROM office_locations');
        if (! $offices) {
            return response()->json(['error' => 'No office locations configured'], 500);
        }
        // A registered kiosk may only be used at its own office (when one is set).
        $kiosk = $guard->current($request);
        $allowed = false;
        $reason = 'You are not in the office location';
        foreach ($offices as $office) {
            if ($kiosk && ! empty($kiosk['office_location_id']) && (int) $kiosk['office_location_id'] !== (int) $office['id']) {
                continue;
            }
            $radius = (float) $office['allowed_radius'];
            if (self::distance((float) $lat, (float) $lng, (float) $office['latitude'], (float) $office['longitude']) > $radius) {
                continue;
            }
            // A position this unsure could be anywhere around the office: not good enough to clock in.
            if ($accuracy === null || $accuracy <= 0 || $accuracy > max(100.0, $radius * 2)) {
                $reason = 'The location is not precise enough. Turn on precise location (GPS or Wi-Fi) and try again.';

                continue;
            }
            $allowed = true;
            break;
        }
        $session->put('geo_allowed', $allowed);
        $session->put('geo_checked_at', $allowed ? time() : 0);

        return $allowed
            ? response()->json(['status' => 'allowed'])
            : response()->json(['status' => 'denied', 'message' => $reason], 403);
    }

    /** POST verify-python.php?action=status|verify */
    public function verify(Request $request, KioskGuard $guard, FaceService $faces, FaceAttendance $attendance, AuditTrail $audit): JsonResponse
    {
        $action = (string) $request->query('action', '');
        $placeProblem = $guard->problem($request);
        $placeOk = $placeProblem === null;

        if ($action === 'status') {
            if (($problem = $faces->setupProblem()) !== '') {
                return $this->reply(['ok' => true, 'service' => 'not_set_up', 'message' => $problem]);
            }
            if (! $faces->enabled()) {
                return $this->reply(['ok' => true, 'service' => 'disabled']);
            }
            // After the place check it also sends the reference photos, so new or changed photos are read.
            $call = $placeOk
                ? $faces->call('POST', '/faces/sync', ['users' => $faces->referenceUsers()], 10)
                : $faces->call('GET', '/health', null, 5);
            if (! $call['ok']) {
                return $this->reply(['ok' => true, 'service' => 'off', 'message' => $call['error']]);
            }
            $found = (array) ($call['data']['faces'] ?? []);

            return $this->reply(['ok' => true, 'service' => 'on', 'faces' => FaceService::summary($found, $placeOk ? $this->usernames($found) : [])]);
        }
        if ($action !== 'verify') {
            return $this->reply(['ok' => false, 'message' => 'Unknown action.'], 400);
        }

        if (! $placeOk) {
            return $this->reply(['ok' => false, 'type' => 'error', 'code' => $placeProblem === 'Location verification required.' ? 'location' : 'place',
                'message' => $placeProblem], 403);
        }
        $session = $request->session();
        $recent = array_values(array_filter((array) $session->get('face_python_attempts', []), static fn ($at) => is_int($at) && $at > time() - 60));
        // Also per address: a script that drops its cookie gets a new session every time. A shared kiosk serves many
        // staff, so the address may try six times as often.
        if (count($recent) >= self::ATTEMPTS_PER_MINUTE || RateLimit::hit('face_clock', self::ATTEMPTS_PER_MINUTE * 6, 60, KioskGuard::clientIp($request))) {
            return $this->reply(['ok' => false, 'type' => 'error', 'code' => 'too_many', 'message' => 'Too many tries. Please wait a minute.'], 429);
        }
        $recent[] = time();
        $session->put('face_python_attempts', $recent);
        $session->save(); // the check takes a few seconds; the page's status calls must not wait for it

        $raw = $request->getContent();
        $body = strlen($raw) <= self::MAX_BODY ? json_decode($raw, true) : null;
        $frames = is_array($body) ? ($body['frames'] ?? null) : null;
        $badFrame = ['ok' => false, 'type' => 'error', 'code' => 'bad_frame', 'message' => 'No image data received from webcam.'];
        if (! is_array($frames)) {
            return $this->reply($badFrame, 400);
        }
        $frames = array_intersect_key($frames, ['main' => 1, 'blink' => 1, 'move' => 1]);
        foreach (['main', 'blink', 'move'] as $name) {
            if (! isset($frames[$name]) || ! is_string($frames[$name]) || $frames[$name] === '') {
                return $this->reply($badFrame, 400);
            }
        }
        $jpeg = base64_decode((string) preg_replace('~^data:image/[a-z]+;base64,~i', '', $frames['main']), true);
        if ($jpeg === false || strlen($jpeg) < 1000) {
            return $this->reply($badFrame, 400);
        }
        if (! $faces->enabled()) {
            return $this->reply(['ok' => false, 'type' => 'error', 'code' => 'service_off',
                'message' => 'Face recognition is turned off. Ask HR to enter your attendance.'], 503);
        }
        $call = $faces->call('POST', '/verify', ['frames' => $frames, 'users' => $faces->referenceUsers()], 45);
        if (! $call['ok']) {
            return $this->reply(['ok' => false, 'type' => 'error', 'code' => 'service_off',
                'message' => 'Face recognition is starting or not responding. Try again in a minute, or ask HR to enter your attendance.'], 503);
        }
        $check = (array) $call['data'];
        if (empty($check['ok'])) {
            $code = (string) ($check['code'] ?? 'not_recognized');
            $audit->log('timeCheck.face_python.reject', ['code' => $code, 'readings' => $check['readings'] ?? null, 'ms' => $check['ms'] ?? null],
                ['module' => 'time-check', 'status' => 'failed', 'description' => 'Python face clock-in refused: '.$code]);

            return $this->reply(['ok' => false, 'type' => 'error', 'code' => $code, 'message' => (string) ($check['message'] ?? 'Face not recognized! Please try again.')]);
        }

        $person = $this->person((string) ($check['user_id'] ?? ''));
        if (! $person) {
            return $this->reply(['ok' => false, 'type' => 'error', 'code' => 'not_recognized', 'message' => 'Face not recognized! Please try again.']);
        }
        if ($person['employee_id'] === '') {
            return $this->reply(['ok' => false, 'type' => 'error', 'code' => 'no_employee', 'message' => "No employee record found for {$person['username']}."]);
        }
        $confidence = isset($check['confidence']) && is_numeric($check['confidence']) ? (float) $check['confidence'] : null;
        $result = $attendance->record($person, $jpeg, CarbonImmutable::now('Asia/Manila'), $confidence);
        $audit->log('timeCheck.face_python.'.($result['ok'] ? $result['action'] : 'reject'), [
            'employee' => $person['name'],
            'confidence' => $check['confidence'] ?? null,
            'engine' => 'Python on this computer (YuNet + SFace + MediaPipe)',
            'ms' => $check['ms'] ?? null,
            'schedule_id' => $result['schedule_id'] ?? null,
        ], ['module' => 'time-check', 'target_user_id' => $person['user_id'], 'status' => $result['ok'] ? 'success' : 'failed', 'description' => $result['message']]);

        return $this->reply([
            'ok' => $result['ok'],
            'type' => $result['type'],
            'code' => $result['ok'] ? $result['action'] : 'attendance',
            'action' => $result['action'],
            'name' => $person['name'],
            'message' => $result['message'],
            'speech' => $result['speech'],
            'time' => $result['time'] ?? null,
            'shift' => $result['shift'] ?? null,
            'hours' => $result['hours'] ?? null,
            'confidence' => $check['confidence'] ?? null,
            'ms' => $check['ms'] ?? null,
        ]);
    }

    /** Any other method on verify-python.php or geo-location.php: the legacy answers. */
    public function wrongMethod(Request $request): JsonResponse
    {
        return str_ends_with($request->path(), 'verify-python.php')
            ? $this->reply(['ok' => false, 'message' => 'Use POST.'], 405)->header('Allow', 'POST')
            : response()->json(['error' => 'Missing coordinates'], 400);
    }

    /** Haversine distance in meters. */
    public static function distance(float $lat1, float $lon1, float $lat2, float $lon2): float
    {
        $dLat = deg2rad($lat2 - $lat1);
        $dLon = deg2rad($lon2 - $lon1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLon / 2) ** 2;

        return 6371000 * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }

    /** @param array<string, mixed> $body */
    private function reply(array $body, int $status = 200): JsonResponse
    {
        return response()->json($body, $status, ['Cache-Control' => 'no-store'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * @param  array<string, mixed>  $faces
     * @return array<string, string> user_id => username, for naming photos the service could not use
     */
    private function usernames(array $faces): array
    {
        $names = [];
        foreach ((array) ($faces['problems'] ?? []) as $problem) {
            $id = (string) ($problem['user_id'] ?? '');
            if ($id !== '' && ! isset($names[$id])) {
                $names[$id] = (string) (Db::val('SELECT username FROM users WHERE user_id = ? LIMIT 1', [$id]) ?? $id);
            }
        }

        return $names;
    }

    /** @return array{user_id: string, employee_id: string, username: string, name: string}|null the matched account and the name to greet */
    private function person(string $userId): ?array
    {
        $row = Db::one('SELECT u.user_id, u.username, e.employee_id, e.first_name, e.last_name, e.preferred_name
                          FROM users u LEFT JOIN employees e ON e.user_id = u.user_id WHERE u.user_id = ? LIMIT 1', [$userId]);
        if (! $row) {
            return null;
        }
        $first = trim((string) ($row['preferred_name'] ?: $row['first_name']));
        $full = trim($first.' '.(string) $row['last_name']);

        return [
            'user_id' => (string) $row['user_id'],
            'employee_id' => (string) ($row['employee_id'] ?? ''),
            'username' => (string) $row['username'],
            'name' => $full !== '' ? $full : (string) $row['username'],
        ];
    }
}
