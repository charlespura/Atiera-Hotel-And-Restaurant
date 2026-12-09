// End-to-end check of staff sign-in (docs/login-security.md) in LOCAL mode (APP_ENV=local from .env).
// Run: npm run test:e2e. Creates two temporary accounts and removes them again.
const { spawnSync, execFileSync } = require('node:child_process');
const crypto = require('node:crypto');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const assert = require('node:assert/strict');

const root = path.resolve(__dirname, '../../..');
const php = process.env.PHP_BINARY || '/Applications/XAMPP/xamppfiles/bin/php';
const phpCgi = process.env.PHP_CGI_BINARY || '/Applications/XAMPP/xamppfiles/bin/php-cgi';
const fixture = path.join(__dirname, 'login-security-fixture.php');
const sessions = fs.mkdtempSync(path.join(os.tmpdir(), 'hr-e2e-sess-'));
const fx = (...args) => JSON.parse(execFileSync(php, [fixture, ...args], { encoding: 'utf8' }));
const fxText = (...args) => execFileSync(php, [fixture, ...args], { encoding: 'utf8' });
const sql = (q) => fx('sql', q);

const env = {
  ...process.env,
  HR3_AUDIT_DISABLED: '1', MAIL_HOST: '127.0.0.1', MAIL_PORT: '1', MAIL_USERNAME: 'nobody@example.invalid', MAIL_PASSWORD: 'x',
  RECAPTCHA_SECRET_KEY: 'test-secret-not-real', RECAPTCHA_SITE_KEY: 'test-site-key', BASE_URL: 'http://localhost',
};

let passed = 0;
const STDERR_LOG = [];
function check(name, fn) {
  try { fn(); passed++; console.log('  ok  ' + name); }
  catch (error) { console.log('  FAIL ' + name + '\n       ' + String(error.message).split('\n').slice(0, 6).join('\n       ')); process.exitCode = 1; }
}

class Browser {
  constructor(ip, ua = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36') {
    this.ip = ip; this.ua = ua; this.jar = {};
  }
  request(method, page, { query = '', form = null, json = null, headers = {} } = {}) {
    const body = form ? new URLSearchParams(form).toString() : (json ? JSON.stringify(json) : '');
    const cookie = Object.entries(this.jar).map(([k, v]) => `${k}=${v}`).join('; ');
    const extra = Object.fromEntries(Object.entries(headers).map(([k, v]) => ['HTTP_' + k.toUpperCase().replace(/-/g, '_'), v]));
    const r = spawnSync(phpCgi, ['-d', 'session.save_path=' + sessions], {
      encoding: 'utf8', input: body,
      env: { ...env, ...extra, REDIRECT_STATUS: '200', GATEWAY_INTERFACE: 'CGI/1.1', SERVER_PROTOCOL: 'HTTP/1.1', REQUEST_METHOD: method,
        SCRIPT_FILENAME: path.join(root, 'public', page), SCRIPT_NAME: '/AtieraHotelAndRestaurant/' + page,
        REQUEST_URI: '/AtieraHotelAndRestaurant/' + page + (query ? '?' + query : ''), QUERY_STRING: query,
        DOCUMENT_ROOT: path.dirname(root), HTTP_HOST: 'localhost', SERVER_NAME: 'localhost', SERVER_PORT: '80',
        REMOTE_ADDR: this.ip, HTTP_USER_AGENT: this.ua, HTTP_COOKIE: cookie,
        CONTENT_TYPE: json ? 'application/json' : 'application/x-www-form-urlencoded', CONTENT_LENGTH: String(Buffer.byteLength(body)) },
    });
    const split = r.stdout.indexOf('\r\n\r\n');
    const head = r.stdout.slice(0, split), text = r.stdout.slice(split + 4);
    const status = Number((head.match(/^Status: (\d+)/m) || [, 200])[1]);
    const location = (head.match(/^Location: (.*)$/m) || [, ''])[1].trim();
    for (const line of head.split(/\r?\n/).filter(l => /^Set-Cookie:/i.test(l))) {
      const [pair, ...attrs] = line.replace(/^Set-Cookie:\s*/i, '').split(';');
      const [k, ...v] = pair.split('=');
      const expired = attrs.some(a => /expires=.*19[0-9]{2}|max-age=0|expires=Thu, 01 Jan 1970/i.test(a)) || v.join('=') === 'deleted';
      if (expired || v.join('=') === '') delete this.jar[k.trim()]; else this.jar[k.trim()] = v.join('=');
    }
    if (r.stderr && r.stderr.trim()) STDERR_LOG.push(page + ': ' + r.stderr.trim().split('\n').slice(0, 3).join(' | '));
    if (r.stderr && /Fatal|Parse error|Uncaught/.test(r.stderr)) throw new Error('PHP error on ' + page + ': ' + r.stderr.slice(0, 600));
    if (/Fatal error|Uncaught|Warning: |Notice: |Deprecated: /.test(text)) throw new Error('PHP output on ' + page + ': ' + text.match(/(Fatal error|Uncaught|Warning|Notice|Deprecated)[^\n]*/)[0]);
    return { status, location, head, text, json: () => JSON.parse(text) };
  }
  get(page, query = '') { return this.request('GET', page, { query }); }
  post(page, form, query = '') { return this.request('POST', page, { form, query }); }
  token(page = 'index.php') {
    const r = this.get(page);
    const m = r.text.match(/name="_token" value="([a-f0-9]{64})"/) || r.text.match(/name="csrf-token" content="([a-f0-9]{64})"/);
    if (!m) throw new Error('no form token on ' + page + ' (status ' + r.status + ' → ' + r.location + ')');
    return m[1];
  }
  login(username, password = 'Test-Pass-123', extra = {}) {
    const token = this.token();
    return this.post('index.php', { _token: token, action: 'login', username, password, terms: 'on', ...extra });
  }
}
const sessionHash = (b) => crypto.createHash('sha256').update(b.jar.PHPSESSID).digest('hex');


fx('cleanup');
const users = fx('setup');
const EMP = users.zz_sec_emp.user_id, FIN = users.zz_sec_fin.user_id;
try {
  console.log('Local mode (APP_ENV=local from .env)');
  const a = new Browser('10.99.1.1');
  check('password alone signs in (no email or authenticator step) and trusts the browser', () => {
    const r = a.login('zz_sec_emp'); assert.equal(r.status, 303); assert.match(r.location, /dashboard/); assert.match(a.jar.atiera_device || '', /\./);
  });
  check('a 2FA role is NOT forced to set up 2FA in local mode', () => {
    const f = new Browser('10.99.1.2'); const r = f.login('zz_sec_fin'); assert.match(r.location, /dashboard/); assert.equal(f.get('shared/user/security.php').status, 200);
  });
  check('5 wrong passwords lock the account (no reCAPTCHA locally), even with the right password after', () => {
    const x = new Browser('10.99.1.3'); let r;
    for (let i = 0; i < 5; i++) r = x.login('zz_sec_emp', 'wrong-' + i);
    assert.match(r.text, /Too many failed attempts\. Try again in 5 minutes\./);
    r = x.login('zz_sec_emp'); assert.match(r.text, /Too many failed attempts/); assert.equal(r.status, 200);
  });
  check('the lock is per account: another account from the same network still signs in', () => {
    const y = new Browser('10.99.1.3'); const r = y.login('zz_sec_fin'); assert.equal(r.status, 303);
  });
  check('the old remember-me cookie format is simply ignored and cleared', () => {
    const z = new Browser('10.99.1.4'); z.jar.remember_me = 'a'.repeat(64); const r = z.get('index.php'); assert.equal(r.status, 200); assert.ok(!z.jar.remember_me);
  });
  check('keepalive needs POST, the form token and a signed-in session', () => {
    // The sidebar's ping sends the token in the X-CSRF-Token header (assets/js/csrf.js).
    const token = a.token('shared/user/setting.php');
    assert.equal(a.request('POST', 'shared/user/keepalive.php', { headers: { 'X-CSRF-Token': token } }).json().success, true);
    assert.equal(a.request('POST', 'shared/user/keepalive.php').status, 403, 'a POST without the token is refused');
    assert.equal(a.get('shared/user/keepalive.php').status, 405);
    assert.equal(new Browser('10.99.1.5').request('POST', 'shared/user/keepalive.php').status, 302);
  });
  check('Settings page links to Sign-in & security', () => { const r = a.get('shared/user/setting.php'); assert.equal(r.status, 200); assert.match(r.text, /Open Sign-in &amp; security/); });
  check('an old page carries the form token, loads csrf.js before page scripts, and posts its buttons', () => {
    const r = a.get('shared/user/setting.php'); assert.equal(r.status, 200);
    assert.match(r.text, /<meta name="csrf-token" content="[a-f0-9]{64}">/);
    assert.match(r.text, /assets\/js\/csrf\.js\?v=\d+"><\/script>/, 'csrf.js is not deferred');
    const csrf = r.text.indexOf('assets/js/csrf.js'), runtime = r.text.indexOf('assets/js/page-runtime.js');
    assert.ok(csrf > 0 && csrf < runtime, 'csrf.js loads before page-runtime.js keeps its copy of fetch()');
    assert.match(r.text, /id="confirmDeleteBtn" href="#" data-hr-post/, 'Discord disconnect posts');
    assert.match(r.text, /logout\.php" data-hr-post class="sidebar-logout"/, 'Sign out posts');
  });
  check('Approve a sign-in page loads (camera scanner and code form)', () => { const r = a.get('shared/user/quick-signin.php'); assert.equal(r.status, 200); assert.match(r.text, /Scan QR code/); assert.match(r.text, /jsQR\.js/); });
} finally {
  console.log('Cleanup:', fxText('cleanup'));
  fs.rmSync(sessions, { recursive: true, force: true });
  console.log('stderr lines:', STDERR_LOG.length); [...new Set(STDERR_LOG.map(l => l.replace(/\d+/g, '#')))].slice(0, 15).forEach(l => console.log('   ', l.slice(0, 300)));
  console.log(`${passed} checks passed${process.exitCode ? ', some FAILED' : ''}`);
}
