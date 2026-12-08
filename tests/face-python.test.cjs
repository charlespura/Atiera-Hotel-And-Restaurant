// Face Recognition (Python): hr3/time-check/clockin-python.php, hr3/time-check/verify-python.php, app/Hr3/TimeCheck/face-attendance.php,
// app/Hr3/TimeCheck/face-service.php and the Python service in python/face_service (its own tests run here too when its .venv exists).
const assert = require('node:assert/strict');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const { pageEnv } = require('./support/page-env.cjs');
const { spawnSync } = require('node:child_process');
const test = require('node:test');

const root = path.resolve(__dirname, '..');
const xampp = '/Applications/XAMPP/xamppfiles/bin/php';
const php = process.env.PHP_BINARY || (fs.existsSync(xampp) ? xampp : 'php');
const xamppCgi = '/Applications/XAMPP/xamppfiles/bin/php-cgi';
const phpCgi = process.env.PHP_CGI_BINARY || (fs.existsSync(xamppCgi) ? xamppCgi : 'php-cgi');
// A page under public/ is read with its controller, services and views (tests/support/page-source.cjs).
const { readSource: read } = require('./support/page-source.cjs');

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
        const page = 'hr3/time-check/verify-python.php';
        const response = spawnSync(phpCgi, ['-d', 'session.save_path=' + sessions], {
            encoding: 'utf8',
            input: body,
            env: {
                ...process.env, ...env,
                HR3_AUDIT_DISABLED: '1', REDIRECT_STATUS: '200', GATEWAY_INTERFACE: 'CGI/1.1', SERVER_PROTOCOL: 'HTTP/1.1',
                REQUEST_METHOD: method, ...pageEnv(page),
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

test('Face Recognition is the Python kiosk; the Face++ kiosk is retired', () => {
    // The kiosk runs on the registered kiosk device; admins open it from Time & Attendance → Configure (a new tab).
    const tabs = read('app/Support/system/hr.php');
    assert.match(tabs, /\['\/hr3\/time-check\/clockin-python\.php', 'Open the clock-in kiosk', 'scan-face', \['user\.manage'\], true, \['scope' => 'all', 'configure' => true\]\]/);
    assert.doesNotMatch(tabs, /\/hr3\/time-check\/clockin\.php'/);
    // No face photo goes to Face++: verify.php is gone, the old addresses only redirect to the Python kiosk.
    assert.ok(!fs.existsSync(path.join(root, 'public/hr3/time-check/verify.php')), 'verify.php (Face++ compare) is removed');
    const redirects = read('app/Http/redirects.php');
    for (const page of ['hr3/timeCheck/clockin.php', 'hr3/timeCheck/clock.php']) { // old addresses
        assert.ok(!fs.existsSync(path.join(root, 'public', page)), page + ' has no file left');
        assert.ok(redirects.includes(`'${page}' => 'hr3/time-check/clockin-python.php',`), page + ' redirects to the Python kiosk');
    }
    for (const file of ['public/shared/user/create-user.php', 'public/hr3/time-check/clockin-python.php', 'public/include/search-index.php', '.env.example']) {
        assert.doesNotMatch(read(file), /faceplusplus|FACEPP_|Old Face\+\+ page/i, file + ' has no Face++ left');
    }
    assert.ok(!fs.existsSync(path.join(root, 'public/hr3/time-check/models')), 'the face-api.js models of the old page are gone');
    assert.match(read('public/include/search-index.php'), /"title" => "Face Recognition",[\s\S]{0,160}clockin-python\.php/);
    assert.match(read('resources/views/auth/login.php'), /\/hr3\/time-check\/clockin-python\.php">Face recognition</);
    const shortcuts = read('config/keyboard-shortcuts.php');
    assert.doesNotMatch(shortcuts, /timeCheck\/clockin\.php/);
    assert.match(read('app/Support/system/navigation.php'), /'hr3\/time-check' => \['clockin-python', 'set-office-location'\]/);
    for (const file of ['app/Support/system/page-response.php', 'public/assets/js/navigation.js']) {
        assert.match(read(file), /clockin\|clockin-python\|clock/, file + ' keeps the kiosk out of the sidebar shell');
    }
});

test('the kiosk layout: mirrored camera with a face oval, result card, keyboard and theme colours', () => {
    const page = read('public/hr3/time-check/clockin-python.php');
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
    const endpoint = read('public/hr3/time-check/verify-python.php');
    assert.match(endpoint, /'time' => \$result\['time'\] \?\? null/);
    assert.match(read('app/Hr3/TimeCheck/face-attendance.php'), /'hours' => fa_hours_text\(\$hours\)/);
});

test('the kiosk page keeps the old steps and sends three frames to verify-python.php', () => {
    const page = read('public/hr3/time-check/clockin-python.php');
    assert.match(page, /@mediapipe\/tasks-vision@0\.10\.14/, 'MediaPipe gives a real eye-closed score');
    assert.doesNotMatch(page, /face-api\.js/);
    assert.match(page, /\$hrVisionLocal[\s\S]*'\/assets\/vendor\/mediapipe\/vision_bundle\.js'/, 'MediaPipe from this computer once start.sh downloaded it');
    assert.match(page, /endpoint: 'verify-python\.php'/);
    assert.match(page, /geo: 'geo-location\.php'/, 'the location check');
    assert.doesNotMatch(page, /href="clockin\.php"|fallback:/, 'no way back to a Face++ page');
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

test('the clock in / out rules of the kiosk', t => {
    const out = runPhp(t, `
        require getenv('HR_TEST_ROOT') . '/app/Hr3/TimeCheck/face-attendance.php';
        $tz = new DateTimeZone('Asia/Manila');
        $at = fn($s) => new DateTimeImmutable($s, $tz);
        $day = ['schedule_id' => 'S1', 'work_date' => '2026-11-30', 'shift_name' => 'Day', 'start_time' => '08:00:00', 'end_time' => '17:00:00', 'is_overnight' => 0];
        $open = $day + ['attendance_id' => 'A1', 'clock_in' => '2026-11-30 08:05:00'];
        $night = ['schedule_id' => 'S0', 'work_date' => '2026-11-29', 'shift_name' => 'Night', 'start_time' => '22:00:00', 'end_time' => '06:00:00', 'is_overnight' => 1];
        $cases = [
            'on time' => fa_decide(null, $day, null, $at('2026-11-30 08:03'), 'Ana'),
            'early, inside the 30 minutes' => fa_decide(null, $day, null, $at('2026-11-30 07:35'), 'Ana'),
            'too early' => fa_decide(null, $day, null, $at('2026-11-30 07:20'), 'Ana'),
            'late' => fa_decide(null, $day, null, $at('2026-11-30 10:15'), 'Ana'),
            'after the shift' => fa_decide(null, $day, null, $at('2026-11-30 17:30'), 'Ana'),
            'no schedule' => fa_decide(null, null, null, $at('2026-11-30 08:10'), 'Ana'),
            'out at the end of the shift' => fa_decide($open, $day, $open, $at('2026-11-30 17:20'), 'Ana'),
            'double scan' => fa_decide($open, $day, $open, $at('2026-11-30 08:06'), 'Ana'),
            'already out' => fa_decide(null, $day, $open + ['clock_out' => '2026-11-30 17:00:00'], $at('2026-11-30 17:30'), 'Ana'),
            'overnight, next morning' => fa_decide($night + ['attendance_id' => 'A0', 'clock_in' => '2026-11-29 22:01:00'], $day, null, $at('2026-11-30 06:10'), 'Ana'),
            'forgot yesterday' => fa_decide(['work_date' => '2026-11-29', 'clock_in' => '2026-11-29 08:00:00'] + $day, $day, null, $at('2026-11-30 08:10'), 'Ana'),
            'settings' => fa_decide(null, $day, null, $at('2026-11-30 07:20'), 'Ana', ['early' => 45]),
        ];
        echo json_encode(array_map(fn($d) => [$d['action'], $d['message'] ?? '', $d['late_minutes'] ?? null], $cases) + ['hours' => fa_hours_text(8.999)]);
    `);
    if (!out) return;
    assert.deepEqual(out['on time'], ['clock_in', '', 0], 'within the 5 grace minutes: not late');
    assert.deepEqual(out['early, inside the 30 minutes'], ['clock_in', '', 0], 'early clock-in is accepted (paid time still starts at 08:00)');
    assert.deepEqual(out['too early'], ['refuse', '⏳ Too early to clock in. Clock-in opens at 07:30 (your shift starts at 08:00).', null]);
    assert.deepEqual(out.late, ['clock_in', '', 135], 'a late clock-in is accepted and the minutes are counted from the shift start (no 8-hour grace)');
    assert.match(out['after the shift'][1], /shift ended at 17:00\. Ask your manager or HR to enter the attendance/);
    assert.match(out['no schedule'][1], /Ana has no schedule or shift assigned for today/);
    assert.equal(out['out at the end of the shift'][0], 'clock_out', 'clock-out after the shift end (overtime) is allowed');
    assert.equal(out['double scan'][0], 'refuse');
    assert.match(out['already out'][1], /already clocked out for this shift/);
    assert.equal(out['overnight, next morning'][0], 'clock_out', 'an overnight shift is clocked out the next morning');
    assert.equal(out['forgot yesterday'][0], 'clock_in', 'a clock-out missing since yesterday does not block today');
    assert.equal(out.settings[0], 'clock_in', 'the payroll settings change the window');
    assert.equal(out.hours, '9h 00m');

    const record = read('app/Hr3/TimeCheck/face-attendance.php');
    assert.match(record, /\$photo = hr3_store_photo\(\$jpeg\);/, 'the camera photo is a private file');
    assert.doesNotMatch(record, /file_put_contents\(\$photo/);
});

test('PHP only talks to a service on this computer, with the token', t => {
    const out = runPhp(t, `
        require getenv('HR_TEST_ROOT') . '/app/Hr3/TimeCheck/face-service.php';
        echo json_encode(array_map('hr3_face_service_url_is_local', [
            'http://127.0.0.1:5001', 'http://localhost:5001', 'http://[::1]:5001',
            'https://127.0.0.1:5001', 'http://example.com:5001', 'http://127.0.0.1.example.com', 'http://user:pw@127.0.0.1:5001',
        ]));
    `);
    if (!out) return;
    assert.deepEqual(out, [true, true, true, false, false, false, false]);
    const client = read('app/Hr3/TimeCheck/face-service.php');
    assert.match(client, /'X-Face-Token: ' \. app_env\('FACE_SERVICE_TOKEN'/);
    assert.match(client, /CURLOPT_PROXY => ''/, 'never through a proxy');
});

test('verify-python.php: POST only, the location check first, and a non-local service address is refused', t => {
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

    const endpoint = read('public/hr3/time-check/verify-python.php');
    assert.match(endpoint, /FP_ATTEMPTS_PER_MINUTE = 10/, 'tries per minute are limited');
    assert.match(endpoint, /session_write_close\(\); \/\/ the check takes a few seconds/);
    assert.match(endpoint, /app_audit\('timeCheck\.face_python\.'/, 'clock-ins and refusals go to the audit trail');
    assert.doesNotMatch(endpoint, /AtieraHr3\/uploads/, 'no photo in a public folder');
    assert.match(endpoint, /\$placeProblem = kiosk_problem\(\$_SESSION\);/, 'registered kiosk, office network and a recent location');
    const kiosk = read('app/Hr3/TimeCheck/kiosk.php');
    assert.match(kiosk, /\$_SERVER\['REMOTE_ADDR'\]/, 'the office network check does not trust forwarded headers');
    assert.match(kiosk, /\(int\) \(\$session\['geo_checked_at'\] \?\? 0\) < time\(\) - KIOSK_GEO_MINUTES \* 60/, 'a location check expires');
    assert.match(kiosk, /hash\('sha256', \$token\)/, 'only the hash of the kiosk secret is stored');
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

test('face recognition ON/OFF: a setting on System Health, a helper starts and stops Python, the web never runs it', t => {
    const service = read('app/Hr3/TimeCheck/face-service.php');
    assert.match(service, /const HR3_FACE_SWITCH_KEY = 'face_service_enabled'/);
    assert.match(service, /function hr3_face_service_enabled\(\?mysqli \$db\): bool\s*\{\s*return hr3_face_setting_get\(\$db, HR3_FACE_SWITCH_KEY\) !== '0';/,
        'ON when never set, so the service starts after a fresh install');

    const health = read('public/shared/settings/system-health.php');
    assert.match(health, /\$_POST\['face_service'\][\s\S]*hr_can\('system\.settings\.manage'\)[\s\S]*hr3_face_service_set_enabled[\s\S]*app_audit\('system\.face_service\./,
        'only the Super Admin flips the switch, and it is in the audit trail');
    assert.match(health, /id="face-service"/);
    for (const file of ['public/shared/settings/system-health.php', 'app/Hr3/TimeCheck/face-service.php', 'public/hr3/time-check/verify-python.php']) {
        assert.doesNotMatch(read(file), /\b(exec|shell_exec|system|passthru|proc_open|popen)\s*\(/, file + ' must not start programs');
    }

    const switchCli = read('tools/face-service-switch.php');
    assert.match(switchCli, /PHP_SAPI !== 'cli'[\s\S]*http_response_code\(404\)/, 'command line only');

    const watch = read('python/face_service/watch.sh');
    assert.match(watch, /tools\/face-service-switch\.php/);
    assert.match(watch, /\.\/start\.sh >> "\$log" 2>&1 &/);
    assert.match(watch, /trap '[^']*stop_service/, 'the service stops with the helper');
    const install = read('python/face_service/install-autostart.sh');
    assert.match(install, /<key>KeepAlive<\/key><true\/>/);
    assert.match(install, /launchctl bootstrap "gui\/\$\(id -u\)"/);
    for (const file of ['watch.sh', 'install-autostart.sh', 'uninstall-autostart.sh']) {
        assert.ok(fs.statSync(path.join(root, 'python/face_service', file)).mode & 0o111, file + ' is executable');
    }

    const verify = read('public/hr3/time-check/verify-python.php');
    assert.match(verify, /if \(!hr3_face_service_enabled\(hr_db_try\(\)\)\) \{\s*fp_reply\(\['ok' => true, 'service' => 'disabled'\]\);/);
    assert.match(verify, /if \(!hr3_face_service_enabled\(hr_db_try\(\)\)\) \{\s*fp_reply\(\['ok' => false, 'type' => 'error', 'code' => 'service_off'/,
        'a clock-in is refused while it is turned off');

    const kiosk = read('public/assets/js/face-clock-python.js');
    assert.match(kiosk, /service === 'disabled'[\s\S]*Face recognition is turned off\. Ask HR to enter your attendance\./);
    assert.match(kiosk, /Face recognition is starting or not responding\. Try again in a minute/);
    assert.doesNotMatch(kiosk, /Terminal|start\.sh/, 'staff are never told to use Terminal');
});
