// Ported from legacy/tests/unit/face-python.test.cjs: the Python face service's settings, its own tests, the helper
// that starts and stops it, and the kiosk's messages. The Laravel side (face:switch, the kiosk page) has PHP tests.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { spawnSync } = require('node:child_process');
const test = require('node:test');

const root = path.resolve(__dirname, '../..');
const read = file => fs.readFileSync(path.join(root, file), 'utf8');
const service = 'python/face_service';

test('the Python service: settings, ignore rules and its own tests', t => {
    const ignore = read('.gitignore');
    assert.match(ignore, /^\/python\/face_service\/\.venv\/$/m);
    assert.match(ignore, /^\/python\/face_service\/data\/$/m, 'the staff face fingerprints stay on this computer');
    assert.match(ignore, /^\/python\/face_service\/models\/$/m, 'the downloaded models are not in git');
    assert.match(ignore, /^\/public\/assets\/vendor\/mediapipe\/$/m, 'nor MediaPipe\'s browser files');
    assert.match(read('.env.example'), /^FACE_SERVICE_TOKEN=/m);

    const python = path.join(root, service, '.venv/bin/python');
    if (!fs.existsSync(python)) {
        t.skip('python/face_service/.venv is missing (run python/face_service/start.sh once)');
        return;
    }
    const result = spawnSync(python, ['-m', 'unittest', 'discover', '-s', 'tests', '-t', '.'], { cwd: path.join(root, service), encoding: 'utf8' });
    assert.equal(result.status, 0, result.stderr);
});

test('a helper starts and stops Python as php artisan face:switch says; staff are never told to use Terminal', () => {
    const watch = read('python/face_service/watch.sh');
    assert.match(watch, /"\$root\/artisan" face:switch/);
    assert.match(watch, /\.\/start\.sh >> "\$log" 2>&1 &/);
    assert.match(watch, /trap '[^']*stop_service/, 'the service stops with the helper');
    const install = read('python/face_service/install-autostart.sh');
    assert.match(install, /<key>KeepAlive<\/key><true\/>/);
    assert.match(install, /launchctl bootstrap "gui\/\$\(id -u\)"/);
    for (const file of ['watch.sh', 'install-autostart.sh', 'uninstall-autostart.sh']) {
        assert.ok(fs.statSync(path.join(root, service, file)).mode & 0o111, file + ' is executable');
    }

    const kiosk = read('resources/js/lib/face-clock-python.js');
    assert.match(kiosk, /service === 'disabled'[\s\S]*Face recognition is turned off\. Ask HR to enter your attendance\./);
    assert.match(kiosk, /Face recognition is starting or not responding\. Try again in a minute/);
    assert.doesNotMatch(kiosk, /Terminal|start\.sh/);
});
