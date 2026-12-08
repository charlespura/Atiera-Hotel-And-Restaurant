// End-to-end check of staff sign-in (docs/login-security.md) in PRODUCTION mode, against the LOCAL database.
// Run: npm run test:e2e   (needs XAMPP's MySQL running and APP_ENV=local in .env)
// It creates two temporary accounts (zz_sec_emp, zz_sec_fin) and a temporary MySQL user (hr3_e2e, because the
// local root password is empty and an empty setting would fall back to .env's production password), runs the real
// pages through php-cgi with APP_ENV=production pointed at the local database, then removes everything it made.
// Email goes to a closed port, so nothing is sent; reCAPTCHA uses a fake secret, so it always fails when asked.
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

const db = fx('env');
const tempUser = fx('dbuser');
db.user = tempUser.user; db.pass = tempUser.pass;
const env = {
  ...process.env,
  APP_ENV: 'production', APP_DEBUG: 'false', HR3_AUDIT_DISABLED: '1',
  PROD_DB_HOST: db.host, PROD_DB_USER: db.user, PROD_DB_PASS: db.pass, PROD_DB_NAME: db.name,
  MAIL_HOST: '127.0.0.1', MAIL_PORT: '1', MAIL_USERNAME: 'nobody@example.invalid', MAIL_PASSWORD: 'x',
  RECAPTCHA_SECRET_KEY: 'test-secret-not-real', GROQ_API_CHATBOT: 'not-a-real-key', RECAPTCHA_SITE_KEY: 'test-site-key', BASE_URL: 'http://localhost',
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
  // Sign out: logout.php signs out only on a POST with the form token; its GET page asks "Sign out?".
  logout() {
    const page = this.get('logout.php');
    const m = page.text.match(/name="_token" value="([a-f0-9]{64})"/);
    return m ? this.post('logout.php', { _token: m[1] }) : page; // already signed out: the GET redirected
  }
}
const sessionHash = (b) => crypto.createHash('sha256').update(b.jar.PHPSESSID).digest('hex');

// ---------------------------------------------------------------- setup
fx('cleanup');
const users = fx('setup');
const EMP = users.zz_sec_emp.user_id, FIN = users.zz_sec_fin.user_id;
// "15 minutes later": earlier deliberate mistakes would (correctly) require reCAPTCHA, which a test cannot solve.
const later = () => sql(`DELETE FROM login_attempts WHERE user_id IN ('${EMP}','${FIN}') OR username_attempted LIKE 'zz_sec_%' OR ip_address LIKE '10.99.%'`);
console.log('Setup: two temporary accounts');

try {
  // ---------------------------------------------------------------- password, captcha, email code
  console.log('\nPassword sign-in (production mode)');
  const a = new Browser('10.99.0.1');
  check('fresh visitor: no reCAPTCHA on the page', () => { const r = a.get('index.php'); assert.equal(r.status, 200); assert.doesNotMatch(r.text, /class="g-recaptcha/); });
  check('headers: no framing by other sites, nosniff', () => { const r = a.get('index.php'); assert.match(r.head, /X-Frame-Options: SAMEORIGIN/); assert.match(r.head, /frame-ancestors 'self'/); assert.match(r.head, /X-Content-Type-Options: nosniff/); });
  check('session cookie is HttpOnly + SameSite=Lax', () => { const b = new Browser('10.99.0.9'); const r = b.get('index.php'); assert.match(r.head, /Set-Cookie: PHPSESSID=[^\n]*HttpOnly[^\n]*SameSite=Lax/i); });
  check('missing form token is refused', () => { const r = a.post('index.php', { action: 'login', username: 'zz_sec_emp', password: 'Test-Pass-123' }); assert.match(r.text, /open for too long/); });
  check('wrong password and unknown name give the same message', () => {
    const r1 = a.login('zz_sec_emp', 'wrong-1'); const r2 = a.login('nobody-zz', 'wrong-2');
    assert.match(r1.text, /Invalid username or password\./); assert.match(r2.text, /Invalid username or password\./);
  });
  check('after 2 failures from this IP, reCAPTCHA appears and is required', () => {
    const r = a.get('index.php'); assert.match(r.text, /class="g-recaptcha/);
    const s = a.login('zz_sec_emp'); assert.match(s.text, /I&#039;m not a robot|I'm not a robot/); assert.equal(s.status, 200);
  });

  const b = new Browser('10.99.0.2');
  let r = b.login('zz_sec_emp');
  check('right password on a new browser → email code step (mail server down → says so)', () => {
    assert.equal(r.status, 200); assert.match(r.text, /Verify this browser/); assert.match(r.text, /modal\.classList\.add\('active'\)/);
  });
  fx('code', EMP, '246810');
  check('wrong email code counts down tries', () => {
    const t = b.token(); const v = b.post('index.php', { _token: t, action: 'verify_device', verification_code: '111111' });
    assert.match(v.text, /4 tries left/);
  });
  const sidBefore = b.jar.PHPSESSID;
  check('right email code signs in, with a NEW session ID and a trusted-browser cookie', () => {
    const t = b.token(); const v = b.post('index.php', { _token: t, action: 'verify_device', verification_code: '246810' });
    assert.equal(v.status, 303); assert.match(v.location, /timesheet\/dashboard\.php$/);
    assert.notEqual(b.jar.PHPSESSID, sidBefore, 'session ID changes at sign-in'); assert.match(b.jar.atiera_device || '', /^[a-f0-9]{32}\.[a-f0-9]{64}$/);
  });
  check('database: session row, trusted browser (hash only), sign-in alert in the bell', () => {
    assert.equal(sql(`SELECT COUNT(*) n FROM user_sessions WHERE user_id='${EMP}' AND ended_at IS NULL`)[0].n, '1');
    const dev = sql(`SELECT token_hash, label FROM user_devices WHERE user_id='${EMP}'`)[0];
    assert.equal(dev.label, 'Chrome on macOS'); assert.ok(!b.jar.atiera_device.includes(dev.token_hash));
    assert.equal(sql(`SELECT COUNT(*) n FROM login_alerts WHERE user_id='${EMP}'`)[0].n, '1');
    assert.equal(sql(`SELECT COUNT(*) n FROM notifications WHERE recipient_id='${EMP}' AND source_table='account_security'`)[0].n, '1');
    assert.equal(sql(`SELECT login_verification_code c FROM users WHERE user_id='${EMP}'`)[0].c, null, 'code used up');
  });
  check('Sign-in & security lists this browser', () => {
    const p = b.get('shared/user/security.php'); assert.equal(p.status, 200, p.location);
    assert.match(p.text, /Where you&#039;re signed in|Where you're signed in/); assert.match(p.text, /This browser/); assert.match(p.text, /Chrome on macOS/);
  });
  check('signed-in visitor of the login page goes to the dashboard', () => { const g = b.get('index.php'); assert.equal(g.status, 302); });
  check('captcha is also required after 2 failures for the account (wrong password + wrong code)', () => {
    b.logout(); const v = b.login('zz_sec_emp'); assert.equal(v.status, 200); assert.match(v.text, /class="g-recaptcha/);
  });
  later();
  check('sign out keeps the browser trusted: next password sign-in needs no email code', () => {
    b.logout(); const v = b.login('zz_sec_emp'); assert.equal(v.status, 303, v.text.slice(0, 200)); assert.match(v.location, /dashboard/);
    assert.equal(sql(`SELECT COUNT(*) n FROM login_alerts WHERE user_id='${EMP}'`)[0].n, '1', 'known browser: no new alert');
  });

  // ---------------------------------------------------------------- remember me
  console.log('\nRemember me');
  b.logout();
  r = b.login('zz_sec_emp', 'Test-Pass-123', { remember: 'on' });
  const firstRemember = b.jar.remember_me;
  check('remember me issues a cookie tied to the trusted browser', () => { assert.equal(r.status, 303); assert.match(firstRemember || '', /^[a-f0-9]{32}\.[a-f0-9]{64}$/); });
  delete b.jar.PHPSESSID;
  check('new session + remember cookie → signed in, and the cookie secret changes', () => {
    const g = b.get('index.php'); assert.equal(g.status, 303); assert.match(g.location, /dashboard/); assert.notEqual(b.jar.remember_me, firstRemember);
  });
  check('remember cookie copied to another browser (no trusted-browser cookie) does nothing', () => {
    const thief = new Browser('10.99.0.66'); thief.jar.remember_me = b.jar.remember_me; const g = thief.get('index.php');
    assert.equal(g.status, 200); assert.ok(!thief.jar.remember_me, 'cookie cleared');
  });
  check('an OLD remember secret coming back = copied cookie: browser removed and signed out', () => {
    sql(`UPDATE user_devices SET remember_rotated_at = NOW() - INTERVAL 5 MINUTE WHERE user_id='${EMP}'`);
    const thief = new Browser('10.99.0.67'); thief.jar = { atiera_device: b.jar.atiera_device, remember_me: firstRemember };
    const g = thief.get('index.php'); assert.equal(g.status, 200);
    assert.notEqual(sql(`SELECT revoked_at FROM user_devices WHERE user_id='${EMP}'`)[0].revoked_at, null);
    const p = b.get('shared/user/security.php'); assert.equal(p.status, 302); assert.match(p.location, /signedout=1/);
  });

  // ---------------------------------------------------------------- sessions signed out remotely
  console.log('\nSign out other sessions');
  const c1 = new Browser('10.99.0.3'), c2 = new Browser('10.99.0.4', 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.0 Mobile/15E148 Safari/604.1');
  for (const br of [c1, c2]) { const x = br.login('zz_sec_emp'); if (x.status !== 303) { fx('code', EMP, '135790'); const t = br.token(); br.post('index.php', { _token: t, action: 'verify_device', verification_code: '135790' }); } }
  check('both browsers signed in', () => { assert.equal(c1.get('shared/user/security.php').status, 200); assert.equal(c2.get('shared/user/security.php').status, 200); });
  check('"Sign out" on one session ends it on its next page', () => {
    const t = c1.token('shared/user/security.php');
    const x = c1.post('shared/user/security.php', { _token: t, action: 'session_end', session: sessionHash(c2) }); assert.equal(x.status, 303);
    const g = c2.get('shared/user/security.php'); assert.equal(g.status, 302); assert.match(g.location, /signedout=1/);
    assert.equal(c1.get('shared/user/security.php').status, 200, 'this browser stays');
  });
  check('a signed-out session is also refused by endpoints that skip the bootstrap (AJAX save, chatbot)', () => {
    const c3 = new Browser('10.99.0.19');
    if (c3.login('zz_sec_emp').status !== 303) { fx('code', EMP, '135791'); const t = c3.token(); c3.post('index.php', { _token: t, action: 'verify_device', verification_code: '135791' }); }
    const page = c3.get('shared/user/security.php'); assert.equal(page.status, 200);
    const chatToken = (page.text.match(/const chatbotCsrfToken = "([a-f0-9]{64})"/) || [])[1];
    assert.ok(chatToken, 'the chatbot widget is on the page');
    sql(`UPDATE user_sessions SET ended_at = NOW(), end_reason = 'signed_out_remotely' WHERE session_hash = '${sessionHash(c3)}'`);
    const chat = c3.request('POST', 'api/chatbot.php', { json: { message: 'hello', csrf_token: chatToken } });
    assert.equal(chat.status, 401, chat.text.slice(0, 200));
    assert.match(chat.text, /This browser was signed out/);
    // With the page's form token, as assets/js/csrf.js sends it, so the ended-session check is what refuses it.
    const formToken = (page.text.match(/name="csrf-token" content="([a-f0-9]{64})"/) || [])[1];
    assert.ok(formToken, 'the page carries the form token');
    const save = c3.post('hr3/claims/claims-summary.php', { _token: formToken, department_code: 'HR3', period: 'monthly' });
    assert.equal(save.status, 401, save.text.slice(0, 200));
    const forged = c3.post('hr3/claims/claims-summary.php', { department_code: 'HR3', period: 'monthly' });
    assert.ok([401, 403].includes(forged.status), 'without the token it is refused as well');
  });

  // ---------------------------------------------------------------- forced 2FA
  later();
  console.log('\nForced 2FA (Finance Manager)');
  const f = new Browser('10.99.0.5');
  r = f.login('zz_sec_fin');
  fx('code', FIN, '112233');
  let tok = f.token();
  r = f.post('index.php', { _token: tok, action: 'verify_device', verification_code: '112233' });
  check('after sign-in, a 2FA role is sent to the setup page', () => { assert.equal(r.status, 303); assert.match(r.location, /user\/security\.php\?setup=2fa$/); });
  check('every other page redirects to the setup page', () => { const g = f.get('hr3/timesheet/dashboard.php'); assert.equal(g.status, 302); assert.match(g.location, /security\.php\?setup=2fa/); });
  check('JSON/POST endpoints answer 403 instead', () => { const p = f.request('POST', 'shared/user/passkey-register.php', { json: { action: 'options' } }); assert.equal(p.status, 403); });
  check('setup page explains why', () => { assert.match(f.get('shared/user/security.php').text, /Set up two-factor authentication to continue/); });
  tok = f.token('shared/user/security.php');
  f.post('shared/user/security.php', { _token: tok, action: '2fa_start' });
  let page = f.get('shared/user/security.php').text;
  const secret = (page.match(/secret=([A-Z2-7]+)&amp;issuer=ATIERA/) || [])[1];
  check('QR is drawn in the page (otpauth data, no external QR service)', () => {
    assert.ok(secret && secret.length === 32); assert.doesNotMatch(page, /qrserver|chart\.googleapis/);
  });
  const code0 = fxText('totp', secret, '0');
  tok = f.token('shared/user/security.php');
  r = f.post('shared/user/security.php', { _token: tok, action: '2fa_confirm', code: code0 });
  page = f.get('shared/user/security.php').text;
  check('confirming turns 2FA on, shows 10 recovery codes once, and unlocks the system', () => {
    assert.equal((page.match(/<li>[a-f0-9]{8}-[a-f0-9]{4}<\/li>/g) || []).length, 10);
    assert.doesNotMatch(f.get('shared/user/security.php').text, /<li>[a-f0-9]{8}-[a-f0-9]{4}<\/li>/, 'shown once');
    assert.notEqual(f.get('hr3/timesheet/dashboard.php').status, 302);
  });
  const recovery = page.match(/<li>([a-f0-9]{8}-[a-f0-9]{4})<\/li>/)[1];
  check('a 2FA role cannot turn 2FA off', () => {
    const t = f.token('shared/user/security.php'); f.post('shared/user/security.php', { _token: t, action: '2fa_disable', code: fxText('totp', secret, '1') });
    assert.match(f.get('shared/user/security.php').text, /cannot be turned off/); assert.equal(sql(`SELECT two_factor_enabled e FROM users WHERE user_id='${FIN}'`)[0].e, '1');
  });
  f.logout();
  r = f.login('zz_sec_fin');
  check('trusted browser + 2FA on → authenticator step (window opens)', () => { assert.equal(r.status, 200); assert.match(r.text, /<div id="twoFAModal" class="fixed/); });
  check('the same authenticator code cannot be used twice', () => {
    const t = f.token(); const v = f.post('index.php', { _token: t, action: 'verify_2fa', '2fa_code': code0 }); assert.match(v.text, /That code did not work/);
  });
  check('a recovery code works once', () => {
    let t = f.token(); let v = f.post('index.php', { _token: t, action: 'verify_2fa', '2fa_code': '', recovery_code: recovery });
    assert.equal(v.status, 303); f.logout(); f.login('zz_sec_fin');
    t = f.token(); v = f.post('index.php', { _token: t, action: 'verify_2fa', '2fa_code': '', recovery_code: recovery }); assert.match(v.text, /That code did not work/);
  });
  later();
  check('a NEW browser with 2FA on asks for the authenticator code, not an email code', () => {
    const n = new Browser('10.99.0.55'); const x = n.login('zz_sec_fin'); assert.match(x.text, /<div id="twoFAModal" class="fixed/); assert.doesNotMatch(x.text, /modal\.classList\.add\('active'\)/);
    const t = n.token(); const v = n.post('index.php', { _token: t, action: 'verify_2fa', '2fa_code': fxText('totp', secret, '1') }); assert.equal(v.status, 303);
  });

  later();
  check('a shared demo.* account in a 2FA role is not forced into 2FA and cannot turn it on', () => {
    const d = new Browser('10.99.0.40'); d.login('demo.zz_sec'); fx('code', users['demo.zz_sec'].user_id, '556677');
    const t = d.token(); const v = d.post('index.php', { _token: t, action: 'verify_device', verification_code: '556677' });
    assert.equal(v.status, 303); assert.match(v.location, /dashboard/);
    const p = d.get('shared/user/security.php'); assert.match(p.text, /shared demo account/); assert.doesNotMatch(p.text, /value="2fa_start"/);
    const t2 = d.token('shared/user/security.php'); d.post('shared/user/security.php', { _token: t2, action: '2fa_start' });
    assert.equal(sql(`SELECT two_factor_secret s FROM users WHERE username='demo.zz_sec'`)[0].s, null);
  });

  // ---------------------------------------------------------------- quick sign-in and QR
  later();
  console.log('\nQuick sign-in and QR');
  const approver = c1; // signed in as zz_sec_emp
  const newcomer = new Browser('10.99.0.7', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36 Edg/131.0');
  let q = newcomer.post('shared/user/generate-quick-code.php', {}).json();
  check('code made (no 0/O/1/I), token not handed out yet', () => { assert.match(q.code, /^[A-HJ-NP-Z2-9]{6}$/); assert.equal(q.token, undefined); });
  tok = approver.token('shared/user/quick-signin.php');
  approver.post('shared/user/quick-signin.php', { _token: tok, action: 'lookup_code', code: q.code.toLowerCase() });
  page = approver.get('shared/user/quick-signin.php').text;
  check('"Is this you?" shows the other browser before anything happens', () => { assert.match(page, /Is this you\?/); assert.match(page, /Edge on Windows/); assert.match(page, /10\.99\.0\.7/); });
  check('not approved yet: the waiting browser gets no token', () => { assert.equal(newcomer.get('shared/user/check-code-status.php', 'id=' + q.id).json().approved, false); });
  tok = approver.token('shared/user/quick-signin.php');
  approver.post('shared/user/quick-signin.php', { _token: tok, action: 'approve' });
  let st = newcomer.get('shared/user/check-code-status.php', 'id=' + q.id).json();
  check('approved: waiting browser signs in once', () => {
    assert.equal(st.approved, true); const g = newcomer.get('shared/user/quick-login-redirect.php', 'token=' + st.token); assert.equal(g.status, 303); assert.match(g.location, /dashboard/);
    const again = new Browser('10.99.0.8').get('shared/user/quick-login-redirect.php', 'token=' + st.token); assert.match(again.location, /link=expired/);
  });
  const n2 = new Browser('10.99.0.10');
  q = n2.post('shared/user/generate-quick-code.php', {}).json();
  tok = approver.token('shared/user/quick-signin.php');
  approver.post('shared/user/quick-signin.php', { _token: tok, action: 'lookup_code', code: q.code });
  tok = approver.token('shared/user/quick-signin.php');
  approver.post('shared/user/quick-signin.php', { _token: tok, action: 'deny' });
  check('deny: waiting browser is told no', () => { assert.equal(n2.get('shared/user/check-code-status.php', 'id=' + q.id).json().denied, true); });

  const n3 = new Browser('10.99.0.11');
  const qr = n3.post('shared/user/generate-qr-login.php', {}).json();
  tok = approver.token('shared/user/quick-signin.php');
  approver.post('shared/user/quick-signin.php', { _token: tok, action: 'lookup_qr', payload: qr.payload });
  check('QR scan shows "Is this you?"', () => { assert.match(approver.get('shared/user/quick-signin.php').text, /Is this you\?[\s\S]*QR code/); });
  tok = approver.token('shared/user/quick-signin.php');
  approver.post('shared/user/quick-signin.php', { _token: tok, action: 'approve' });
  st = n3.get('shared/user/check-qr-login-status.php', 'id=' + qr.id).json();
  check('QR approved: signs in once', () => {
    const g = n3.get('shared/user/qr-login-redirect.php', 'token=' + st.token); assert.equal(g.status, 303); assert.match(g.location, /dashboard/);
    assert.match(new Browser('10.99.0.12').get('shared/user/qr-login-redirect.php', 'token=' + st.token).location, /link=expired/);
  });
  check('wrong codes are limited per session', () => {
    for (let i = 0; i < 10; i++) { const t = approver.token('shared/user/quick-signin.php'); approver.post('shared/user/quick-signin.php', { _token: t, action: 'lookup_code', code: 'ZZZZZ' + (i % 9 + 1) }); }
    const t = approver.token('shared/user/quick-signin.php'); approver.post('shared/user/quick-signin.php', { _token: t, action: 'lookup_code', code: 'ABCDEF' });
    assert.match(approver.get('shared/user/quick-signin.php').text, /Too many codes that did not match/);
  });

  // ---------------------------------------------------------------- passkeys (software authenticator)
  later();
  console.log('\nPasskeys (simulated authenticator)');
  const pk = new Browser('10.99.0.13');
  pk.login('zz_sec_emp'); fx('code', EMP, '999000'); tok = pk.token(); pk.post('index.php', { _token: tok, action: 'verify_device', verification_code: '999000' });
  const csrf = pk.token('shared/user/security.php');
  const cbor = (() => {
    const head = (major, n) => n < 24 ? Buffer.from([major << 5 | n]) : n < 256 ? Buffer.from([major << 5 | 24, n]) : Buffer.from([major << 5 | 25, n >> 8, n & 255]);
    const enc = (v) => {
      if (Buffer.isBuffer(v)) return Buffer.concat([head(2, v.length), v]);
      if (typeof v === 'string') { const b = Buffer.from(v); return Buffer.concat([head(3, b.length), b]); }
      if (typeof v === 'number') return v >= 0 ? head(0, v) : head(1, -1 - v);
      if (v instanceof Map) return Buffer.concat([head(5, v.size), ...[...v].flatMap(([k, x]) => [enc(k), enc(x)])]);
      throw new Error('cbor type');
    };
    return enc;
  })();
  const b64u = (buf) => Buffer.from(buf).toString('base64url');
  const { privateKey, publicKey } = crypto.generateKeyPairSync('ec', { namedCurve: 'P-256' });
  const jwk = publicKey.export({ format: 'jwk' });
  const credId = crypto.randomBytes(16);
  const rpIdHash = crypto.createHash('sha256').update('localhost').digest();
  check('adding a passkey needs the password', () => {
    const x = pk.request('POST', 'shared/user/passkey-register.php', { json: { action: 'options', password: 'nope' }, headers: { 'X-CSRF-Token': csrf } }); assert.equal(x.status, 403);
  });
  const opt = pk.request('POST', 'shared/user/passkey-register.php', { json: { action: 'options', password: 'Test-Pass-123' }, headers: { 'X-CSRF-Token': csrf } }).json().options.publicKey;
  check('registration options: rp localhost, resident key + user verification required, attestation none', () => {
    assert.equal(opt.rp.id, 'localhost'); assert.equal(opt.authenticatorSelection.residentKey, 'required'); assert.equal(opt.authenticatorSelection.userVerification, 'required'); assert.equal(opt.attestation, 'none');
  });
  const coseKey = cbor(new Map([[1, 2], [3, -7], [-1, 1], [-2, Buffer.from(jwk.x, 'base64url')], [-3, Buffer.from(jwk.y, 'base64url')]]));
  const regAuthData = Buffer.concat([rpIdHash, Buffer.from([0x45]), Buffer.alloc(4), Buffer.alloc(16), Buffer.from([0, credId.length]), credId, coseKey]);
  const regClient = Buffer.from(JSON.stringify({ type: 'webauthn.create', challenge: opt.challenge, origin: 'http://localhost', crossOrigin: false }));
  const attObj = cbor(new Map([['fmt', 'none'], ['attStmt', new Map()], ['authData', regAuthData]]));
  const fin = pk.request('POST', 'shared/user/passkey-register.php', { json: { action: 'finish', name: 'Test key', clientDataJSON: b64u(regClient), attestationObject: b64u(attObj) }, headers: { 'X-CSRF-Token': csrf } });
  check('passkey saved', () => { assert.equal(fin.json().success, true, fin.text); assert.match(pk.get('shared/user/security.php').text, /value="Test key"/); });

  const stranger = new Browser('10.99.0.14');
  const loginTok = stranger.token();
  const gopt = stranger.request('POST', 'shared/user/passkey-login.php', { json: { action: 'options' }, headers: { 'X-CSRF-Token': loginTok } }).json().options.publicKey;
  const signIn = (counter, challenge, flags = 0x05) => {
    const authData = Buffer.concat([rpIdHash, Buffer.from([flags]), Buffer.from([0, 0, 0, counter])]);
    const client = Buffer.from(JSON.stringify({ type: 'webauthn.get', challenge, origin: 'http://localhost', crossOrigin: false }));
    const sig = crypto.sign('sha256', Buffer.concat([authData, crypto.createHash('sha256').update(client).digest()]), privateKey);
    return { action: 'finish', id: b64u(credId), clientDataJSON: b64u(client), authenticatorData: b64u(authData), signature: b64u(sig), userHandle: b64u(Buffer.from(EMP)) };
  };
  check('passkey sign-in without user verification is refused', () => {
    const x = stranger.request('POST', 'shared/user/passkey-login.php', { json: signIn(1, gopt.challenge, 0x01), headers: { 'X-CSRF-Token': loginTok } }); assert.equal(x.status, 401);
  });
  const gopt2 = stranger.request('POST', 'shared/user/passkey-login.php', { json: { action: 'options' }, headers: { 'X-CSRF-Token': loginTok } }).json().options.publicKey;
  const ok = stranger.request('POST', 'shared/user/passkey-login.php', { json: signIn(1, gopt2.challenge), headers: { 'X-CSRF-Token': loginTok } });
  check('passkey sign-in works with no password and no code', () => { assert.equal(ok.json().success, true, ok.text); assert.match(ok.json().redirect, /dashboard/); assert.equal(stranger.get('shared/user/security.php').status, 200); });
  check('a replayed passkey answer is refused (challenge used up)', () => {
    const x = new Browser('10.99.0.15'); const t = x.token(); const y = x.request('POST', 'shared/user/passkey-login.php', { json: signIn(2, gopt2.challenge), headers: { 'X-CSRF-Token': t } }); assert.equal(y.status, 401);
  });
  check('passkey sign-in without the page token is refused', () => {
    const x = new Browser('10.99.0.16'); const y = x.request('POST', 'shared/user/passkey-login.php', { json: { action: 'options' } }); assert.equal(y.status, 419);
  });

  // ---------------------------------------------------------------- "wasn't me"
  console.log('\n"This wasn\'t me"');
  const alert = fx('alert', EMP);
  const victimSession = new Browser('10.99.0.17');
  victimSession.jar = { ...pk.jar };
  const mail = new Browser('10.99.0.18');
  const show = mail.get('shared/user/not-me.php', `alert=${alert.alert}&key=${alert.key}`);
  check('opening the link only asks (email scanners cannot trigger it)', () => { assert.match(show.text, /Was this sign-in you\?/); assert.notEqual(pk.get('shared/user/security.php').status, 302); });
  const mt = show.text.match(/name="_token" value="([a-f0-9]{64})"/)[1];
  const done = mail.post('shared/user/not-me.php', { _token: mt, alert: alert.alert, key: alert.key });
  check('pressing it signs out every session and removes trusted browsers', () => {
    assert.match(done.text, /signed out everywhere/); assert.equal(pk.get('shared/user/security.php').status, 302);
    assert.equal(sql(`SELECT COUNT(*) n FROM user_sessions WHERE user_id='${EMP}' AND ended_at IS NULL`)[0].n, '0');
    assert.equal(sql(`SELECT COUNT(*) n FROM user_devices WHERE user_id='${EMP}' AND revoked_at IS NULL`)[0].n, '0');
  });
  check('the link works once', () => { assert.match(mail.get('shared/user/not-me.php', `alert=${alert.alert}&key=${alert.key}`).text, /Already done/); });
  check('a wrong key does nothing', () => { assert.match(mail.get('shared/user/not-me.php', `alert=${alert.alert}&key=${'0'.repeat(64)}`).text, /no longer works/); });
} finally {
  console.log('\nCleanup:', fxText('cleanup'), fxText('dbuser_drop'));
  fs.rmSync(sessions, { recursive: true, force: true });
  console.log('stderr lines:', STDERR_LOG.length); [...new Set(STDERR_LOG.map(l => l.replace(/\d+/g, '#')))].slice(0, 15).forEach(l => console.log('   ', l.slice(0, 300)));
  console.log(`\n${passed} checks passed${process.exitCode ? ', some FAILED' : ''}`);
}
