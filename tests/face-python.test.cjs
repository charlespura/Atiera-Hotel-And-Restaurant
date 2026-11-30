// Face Recognition (Python): timeCheck/clockinPython.php, timeCheck/verifyPython.php, app/Support/face_attendance.php,
// app/Support/face_service.php and the Python service in python/face_service (its own tests run here too when its .venv exists).
const assert = require('node:assert/strict');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const { spawnSync } = require('node:child_process');
const test = require('node:test');

const root = path.resolve(__dirname, '..');
const xampp = '/Applications/XAMPP/xamppfiles/bin/php';
const php = process.env.PHP_BINARY || (fs.existsSync(xampp) ? xampp : 'php');
const xamppCgi = '/Applications/XAMPP/xamppfiles/bin/php-cgi';
const phpCgi = process.env.PHP_CGI_BINARY || (fs.existsSync(xamppCgi) ? xamppCgi : 'php-cgi');
const read = file => fs.readFileSync(path.join(root, file), 'utf8');

function runPhp(t, code) {
    const result = spawnSync(php, ['-r', code], { encoding: 'utf8', env: { ...process.env, HR_TEST_ROOT: root } });
    if (result.error && result.error.code === 'ENOENT') {
        t.skip('PHP is not installed');
        return null;
    }
    assert.equal(result.status, 0, result.stderr || result.stdout);
    return JSON.parse(result.stdout);
}

function request(t, { method = 'POST', query = '', body = '', env = {} } = {}) {
    const sessions = fs.mkdtempSync(path.join(os.tmpdir(), 'hr-face-'));
    try {
        const page = 'timeCheck/verifyPython.php';
        const response = spawnSync(phpCgi, ['-d', 'session.save_path=' + sessions], {
            encoding: 'utf8',
            input: body,
            env: {
                ...process.env, ...env,
                HR3_AUDIT_DISABLED: '1', REDIRECT_STATUS: '200', GATEWAY_INTERFACE: 'CGI/1.1', SERVER_PROTOCOL: 'HTTP/1.1',
                REQUEST_METHOD: method, SCRIPT_FILENAME: path.join(root, 'public', page), SCRIPT_NAME: '/AtieraHotelAndRestaurant/' + page,
                REQUEST_URI: '/AtieraHotelAndRestaurant/' + page + (query ? '?' + query : ''), QUERY_STRING: query,
                DOCUMENT_ROOT: path.dirname(root), HTTP_HOST: 'localhost', SERVER_NAME: 'localhost', SERVER_PORT: '80',
                CONTENT_TYPE: 'application/json', CONTENT_LENGTH: String(Buffer.byteLength(body)),
            },
        });
        if (response.error && response.error.code === 'ENOENT') {
            t.skip('PHP CGI is unavailable');
            return null;
        }
        const split = response.stdout.search(/\r?\n\r?\n/);
        const head = response.stdout.slice(0, split);
        return {
            status: Number((head.match(/^Status: (\d+)/m) || [, 200])[1]),
            json: JSON.parse(response.stdout.slice(split).trim()),
        };
    } finally {
        fs.rmSync(sessions, { recursive: true, force: true });
    }
}

test('Face Recognition opens the Python page; the old Face++ page is kept and linked', () => {
    const nav = read('public/timeAndattendance/timenavbar.php');
    assert.match(nav, /\/timeCheck\/clockinPython\.php"\s+target="_blank"[\s\S]{0,300}<span>Face Recognition<\/span>/);
    assert.doesNotMatch(nav, /\/timeCheck\/clockin\.php"/, 'the old page left the tab bar');
    for (const file of ['public/timeCheck/clockin.php', 'public/timeCheck/verify.php']) {
        assert.ok(fs.existsSync(path.join(root, file)), file + ' is kept');
    }
    assert.match(read('public/timeCheck/clockin.php'), /action="verify\.php"/, 'and still works on its own');
    assert.match(read('public/timeCheck/clockinPython.php'), /<a href="clockin\.php">Old Face\+\+ page<\/a>/);
    const search = read('public/include/search_index.php');
    assert.match(search, /"title" => "Face Recognition",[\s\S]{0,160}clockinPython\.php/);
    assert.match(search, /"title" => "Face Recognition \(old Face\+\+ page\)",[\s\S]{0,160}\/timeCheck\/clockin\.php/);
    assert.match(read('resources/views/auth/login.php'), /\/timeCheck\/clockinPython\.php">Face recognition</);
    const shortcuts = read('config/keyboard-shortcuts.php');
    assert.equal((shortcuts.match(/timeCheck\/clockinPython\.php/g) || []).length, 2, 'Clock In/Out and Face Recognition shortcuts');
    assert.doesNotMatch(shortcuts, /timeCheck\/clockin\.php/);
    assert.match(read('app/Support/navigation.php'), /'timeCheck' => \['clockin', 'clockinPython',/);
    for (const file of ['app/Support/page_response.php', 'public/assets/js/navigation.js']) {
        assert.match(read(file), /clockin\|clockinPython\|clock/, file + ' keeps the kiosk out of the sidebar shell');
    }
});

test('the kiosk layout: mirrored camera with a face oval, result card, keyboard and theme colours', () => {
    const page = read('public/timeCheck/clockinPython.php');
    assert.match(page, /\.fk-camera video, \.fk-camera canvas \{[^}]*transform: scaleX\(-1\)/, 'a mirror, like a selfie');
    assert.match(page, /<ellipse class="fk-guide-ring"/, 'the face oval');
    assert.match(page, /id="result" class="fk-result" role="alert" hidden/);
    assert.match(page, /id="status" class="fk-pill is-wait" role="status" aria-live="polite"/);
    assert.match(page, /data-theme-toggle/, 'light / dark mode');
    assert.match(page, /var\(--surface, #fff\)/, 'colours from the app theme');
    assert.doesNotMatch(page, /#flashMessage|id="flashMessage"/);
    const js = read('public/assets/js/face-clock-python.js');
    assert.match(js, /showResult\(data, frames\.main\)/, 'the answer is shown on a card with the captured photo');
    assert.match(js, /event\.key !== 'Enter'/, 'Enter clocks in or out');
    assert.match(js, /navigator\.wakeLock\.request\('screen'\)/, 'the screen stays on');
    assert.match(js, /requestFullscreen/);
    const endpoint = read('public/timeCheck/verifyPython.php');
    assert.match(endpoint, /'time' => \$result\['time'\] \?\? null/);
    assert.match(read('app/Support/face_attendance.php'), /'hours' => fa_hours_text\(\$hours\)/);
});

test('the kiosk page keeps the old steps and sends three frames to verifyPython.php', () => {
    const page = read('public/timeCheck/clockinPython.php');
    assert.match(page, /@mediapipe\/tasks-vision@0\.10\.14/, 'MediaPipe gives a real eye-closed score');
    assert.doesNotMatch(page, /face-api\.js/);
    assert.match(page, /\$hrVisionLocal[\s\S]*'\/assets\/vendor\/mediapipe\/vision_bundle\.js'/, 'MediaPipe from this computer once start.sh downloaded it');
    assert.match(page, /endpoint: 'verifyPython\.php'/);
    assert.match(page, /geo: 'geoLocation\.php'/, 'the same location check as clockin.php');
    assert.match(page, /href="clockin\.php"/, 'a way back to the regular page');
    const js = read('public/assets/js/face-clock-python.js');
    assert.match(js, /frames = \{ main: live\.main\.frame, blink: live\.blink\.frame, move: live\.move\.frame \}/);
    assert.match(js, /categoryName === 'eyeBlinkLeft' \|\| c\.categoryName === 'eyeBlinkRight'/, 'MediaPipe\'s eye-closed scores');
    assert.match(js, /shut >= Math\.max\(CLOSED_MIN, open \+ CLOSED_RISE\)/, 'measured against the person\'s own open eyes (narrow eyes, glasses)');
    assert.match(js, /points\[234\][\s\S]*points\[454\][\s\S]*points\[1\]\.x/, 'the same face points as the server (engine.py)');
    assert.match(js, /setTimeout\(tick, 15\)/, 'checked continuously, not every 400 ms');
    assert.doesNotMatch(js, /setInterval\(async/, 'no overlapping checks');
    assert.match(js, /workCtx\.drawImage\(video[\s\S]*detectForVideo\(work,/, 'the kept frame is the one that was measured');
    assert.match(js, /createLandmarker\(files, 'GPU'\)\.catch\(function \(\) \{ return createLandmarker\(files, 'CPU'\)/);
    assert.match(js, /startCamera\(\)\.then\(tick\)[\s\S]*import\(cfg\.bundle\)/, 'the camera starts while the face model loads');
    assert.match(js, /open-meteo\.com/, 'weather as before');
});

test('the clock in / out rules: same as verify.php, plus clock-out after the shift and overnight mornings', t => {
    const out = runPhp(t, `
        require getenv('HR_TEST_ROOT') . '/app/Support/face_attendance.php';
        $tz = new DateTimeZone('Asia/Manila');
        $at = fn($s) => new DateTimeImmutable($s, $tz);
        $day = ['schedule_id' => 'S1', 'work_date' => '2026-11-30', 'shift_name' => 'Day', 'start_time' => '08:00:00', 'end_time' => '17:00:00', 'is_overnight' => 0];
        $open = $day + ['attendance_id' => 'A1', 'clock_in' => '2026-11-30 08:05:00'];
        $night = ['schedule_id' => 'S0', 'work_date' => '2026-11-29', 'shift_name' => 'Night', 'start_time' => '22:00:00', 'end_time' => '06:00:00', 'is_overnight' => 1];
        $long = ['start_time' => '08:00:00', 'end_time' => '20:00:00'] + $day;
        $cases = [
            'on time' => fa_decide(null, $day, null, $at('2026-11-30 08:10'), 'Ana'),
            'early' => fa_decide(null, $day, null, $at('2026-11-30 07:30'), 'Ana'),
            'after the shift' => fa_decide(null, $day, null, $at('2026-11-30 17:30'), 'Ana'),
            'past the grace minutes' => fa_decide(null, $long, null, $at('2026-11-30 16:30'), 'Ana'),
            'no schedule' => fa_decide(null, null, null, $at('2026-11-30 08:10'), 'Ana'),
            'out at the end of the shift' => fa_decide($open, $day, $open, $at('2026-11-30 17:20'), 'Ana'),
            'double scan' => fa_decide($open, $day, $open, $at('2026-11-30 08:06'), 'Ana'),
            'already out' => fa_decide(null, $day, $open + ['clock_out' => '2026-11-30 17:00:00'], $at('2026-11-30 17:30'), 'Ana'),
            'overnight, next morning' => fa_decide($night + ['attendance_id' => 'A0', 'clock_in' => '2026-11-29 22:01:00'], $day, null, $at('2026-11-30 06:10'), 'Ana'),
            'forgot yesterday' => fa_decide(['work_date' => '2026-11-29', 'clock_in' => '2026-11-29 08:00:00'] + $day, $day, null, $at('2026-11-30 08:10'), 'Ana'),
        ];
        echo json_encode(array_map(fn($d) => [$d['action'], $d['message'] ?? ''], $cases) + ['hours' => fa_hours_text(8.999)]);
    `);
    if (!out) return;
    assert.equal(out['on time'][0], 'clock_in');
    assert.deepEqual(out.early, ['refuse', '⏳ Too early to clock in. Your shift starts at 08:00:00.']);
    assert.deepEqual(out['after the shift'], ['refuse', 'Too late to clock in. Your shift was 08:00:00 – 17:00:00.']);
    assert.deepEqual(out['past the grace minutes'], ['refuse', 'You are late. Allowed clock-in until 16:00:00.'], '480 minutes, as verify.php');
    assert.match(out['no schedule'][1], /Ana has no schedule or shift assigned for today/);
    assert.equal(out['out at the end of the shift'][0], 'clock_out', 'verify.php says "Too late to clock in" here');
    assert.deepEqual(out['double scan'], ['refuse', 'Ana already clocked in at 08:05.']);
    assert.match(out['already out'][1], /already clocked out for this shift/);
    assert.equal(out['overnight, next morning'][0], 'clock_out', 'verify.php finds the new day\'s shift and says "Too early"');
    assert.equal(out['forgot yesterday'][0], 'clock_in', 'a clock-out missing since yesterday does not block today');
    assert.equal(out.hours, '9h 00m');
});

test('PHP only talks to a service on this computer, with the token', t => {
    const out = runPhp(t, `
        require getenv('HR_TEST_ROOT') . '/app/Support/face_service.php';
        echo json_encode(array_map('hr3_face_service_url_is_local', [
            'http://127.0.0.1:5001', 'http://localhost:5001', 'http://[::1]:5001',
            'https://127.0.0.1:5001', 'http://example.com:5001', 'http://127.0.0.1.example.com', 'http://user:pw@127.0.0.1:5001',
        ]));
    `);
    if (!out) return;
    assert.deepEqual(out, [true, true, true, false, false, false, false]);
    const client = read('app/Support/face_service.php');
    assert.match(client, /'X-Face-Token: ' \. hr3_env\('FACE_SERVICE_TOKEN'/);
    assert.match(client, /CURLOPT_PROXY => ''/, 'never through a proxy');
});

test('verifyPython.php: POST only, the location check first, and a non-local service address is refused', t => {
    const get = request(t, { method: 'GET', query: 'action=status' });
    if (!get) return;
    assert.equal(get.status, 405);

    const noLocation = request(t, { query: 'action=verify', body: '{"frames":{}}' });
    assert.equal(noLocation.status, 403);
    assert.equal(noLocation.json.code, 'location');

    const remote = request(t, { query: 'action=status', env: { FACE_SERVICE_URL: 'http://example.com:5001', FACE_SERVICE_TOKEN: 'x'.repeat(32) } });
    assert.equal(remote.status, 200);
    assert.equal(remote.json.service, 'not_set_up');
    assert.match(remote.json.message, /must point to this computer/);

    const endpoint = read('public/timeCheck/verifyPython.php');
    assert.match(endpoint, /FP_ATTEMPTS_PER_MINUTE = 10/, 'tries per minute are limited');
    assert.match(endpoint, /session_write_close\(\); \/\/ the check takes a few seconds/);
    assert.match(endpoint, /hr3_audit\('timeCheck\.face_python\.'/, 'clock-ins and refusals go to the audit trail');
    assert.match(endpoint, /FP_PHOTO_DIR = __DIR__ \. '\/AtieraHr3\/uploads\/attenance'/, 'photos in the same folder as verify.php');
});

test('the Python service: settings, ignore rules and its own tests', t => {
    const service = 'python/face_service';
    assert.match(read(service + '/atiera_face/settings.py'), /setting\("FACE_SERVICE_HOST", "127\.0\.0\.1"\)/);
    assert.match(read(service + '/atiera_face/server.py'), /hmac\.compare_digest/);
    const ignore = read('.gitignore');
    assert.match(ignore, /^\/python\/face_service\/\.venv\/$/m);
    assert.match(ignore, /^\/python\/face_service\/data\/$/m, 'the staff face fingerprints stay on this computer');
    assert.match(ignore, /^\/python\/face_service\/models\/$/m, 'the downloaded models are not in git');
    assert.match(ignore, /^\/public\/assets\/vendor\/mediapipe\/$/m, 'nor MediaPipe\'s browser files');
    assert.match(read('.env.example'), /^FACE_SERVICE_TOKEN=$/m);

    const python = path.join(root, service, '.venv/bin/python');
    if (!fs.existsSync(python)) {
        t.skip('python/face_service/.venv is missing (run python/face_service/start.sh once)');
        return;
    }
    const result = spawnSync(python, ['-m', 'unittest', 'discover', '-s', 'tests', '-t', '.'], { cwd: path.join(root, service), encoding: 'utf8' });
    assert.equal(result.status, 0, result.stderr);
});
