const assert = require('node:assert/strict');
const { spawnSync } = require('node:child_process');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');

const root = path.resolve(__dirname, '..');
const xamppPhp = '/Applications/XAMPP/xamppfiles/bin/php';
const php = process.env.PHP_BINARY || (fs.existsSync(xamppPhp) ? xamppPhp : 'php');

/** Run PHP code with app/Support/audit.php loaded; returns the decoded JSON it prints. */
function runAudit(t, code) {
    const script = `require ${JSON.stringify(path.join(root, 'app/Support/audit.php'))};\n${code}`;
    const result = spawnSync(php, ['-r', script], { encoding: 'utf8' });
    if (result.error?.code === 'ENOENT') {
        t.skip('PHP is unavailable.');
        return null;
    }
    assert.equal(result.status, 0, result.stderr || result.stdout);
    return JSON.parse(result.stdout);
}

test('secrets are never stored and ID numbers keep only the last 4 characters', (t) => {
    const clean = runAudit(t, `echo json_encode(hr3_audit_clean([
        'password' => 'hunter2', 'new_password' => 'x', 'confirm_password' => 'y', 'csrf_token' => 'abc',
        'verification_code' => '123456', 'code' => '999999', '2fa_code' => '111', 'g-recaptcha-response' => 'r',
        'money_password' => 'm', 'remember_token' => 't', 'pin' => '1234',
        'sss_no' => '12-3456789-0', 'tin' => '123-456-789-000', 'bank_account_number' => '0012 3456 7890',
        'employee_code' => 'EMP-001', 'leave_code' => 'VL', 'leave_name' => 'Vacation',
        'photo' => 'data:image/png;base64,AAAA', 'nested' => ['password' => 'p', 'note' => 'ok'],
    ]));`);
    if (!clean) return;
    for (const key of ['password', 'new_password', 'confirm_password', 'csrf_token', 'verification_code', 'code', '2fa_code',
        'g-recaptcha-response', 'money_password', 'remember_token', 'pin']) {
        assert.equal(clean[key], '[hidden]', key);
    }
    assert.equal(clean.nested.password, '[hidden]');
    assert.equal(clean.nested.note, 'ok');
    assert.equal(clean.sss_no, '••••7890');
    assert.equal(clean.tin, '••••9000');
    assert.equal(clean.bank_account_number, '••••7890');
    assert.equal(clean.employee_code, 'EMP-001');
    assert.equal(clean.leave_code, 'VL');
    assert.equal(clean.leave_name, 'Vacation');
    assert.match(clean.photo, /^\[file data/);
});

test('every request that changes something is logged, reads and polling are not', (t) => {
    const cases = runAudit(t, `echo json_encode([
        hr3_audit_request_verb('POST', 'leave/leaveType.php', [], ['update_leave' => '1', 'leave_type_id' => '3']),
        hr3_audit_request_verb('GET', 'leave/assignLeave.php', ['action' => 'Approved', 'id' => '5'], []),
        hr3_audit_request_verb('GET', 'employee/deleteEmployee.php', ['confirm' => 'yes', 'id' => '7'], []),
        hr3_audit_request_verb('POST', 'api/chatbotApi.php', [], ['action' => 'approve_request']),
        hr3_audit_request_verb('POST', 'mobileAppApi/mobile_leaveApi.php', [], ['action' => 'cancel_request']),
        hr3_audit_request_verb('POST', 'user/changePassword.php', [], ['current' => 'a', 'new' => 'b']),
        hr3_audit_request_verb('POST', 'learning/courses.php', [], ['action' => 'enroll']),
        hr3_audit_request_verb('DELETE', 'api/scheduleApi.php', [], []),
        hr3_audit_request_verb('GET', 'leave/leaveType.php', [], []),
        hr3_audit_request_verb('GET', 'api/leaveApi.php', ['action' => 'view_balance'], []),
        hr3_audit_request_verb('POST', 'api/leaveApi.php', [], ['action' => 'get_leave_types']),
        hr3_audit_request_verb('POST', 'claims/ajax_filter_claims.php', [], ['status' => 'Approved']),
        hr3_audit_request_verb('POST', 'config/heartbeat.php', [], []),
        hr3_audit_request_verb('POST', 'api/chatbot.php', [], ['message' => 'hi']),
        hr3_audit_request_verb('POST', 'include/markAsRead.php', [], ['id' => '1']),
        hr3_audit_request_verb('POST', 'api/chatbotApi.php', [], ['action' => 'feedback']),
        hr3_audit_request_verb('POST', 'applicants/interviews.php', [], ['action' => 'feedback']),
        hr3_audit_request_verb('POST', 'user/changePassword.php', [], ['new_password' => 'b', 'new' => 'c']),
    ]);`);
    if (!cases) return;
    assert.deepEqual(cases, [
        'update_leave', 'approved', 'confirm', 'approve_request', 'cancel_request', 'change', 'enroll', 'delete',
        null, null, null, null, null, null, null, null, 'feedback', 'change',
    ]);
});

test('actions are grouped for the audit trail filters', (t) => {
    const groups = runAudit(t, `echo json_encode(array_map('hr3_audit_group', [
        'leave.request.approve', 'leave.assignLeave.approved', 'claims.claim.reject', 'mobileAppApi.mobile_leaveApi.cancel_request',
        'employee.employee.delete', 'employee.employee.create', 'employee.employee.update', 'auth.login', 'auth.login.failed',
        'auth.logout', 'auth.session_timeout', 'leave.leaveType.update_leave', 'rbac.role.create', 'learning.courses.enroll',
    ]));`);
    if (!groups) return;
    assert.deepEqual(groups, [
        'approve', 'approve', 'reject', 'reject', 'delete', 'create', 'update', 'login', 'login', 'logout', 'logout',
        'update', 'create', 'create',
    ]);
});

test('API and mobile calls are filed under the module they change', (t) => {
    const modules = runAudit(t, `echo json_encode(array_map('hr3_audit_page_module', [
        'mobileAppApi/mobile_leaveApi.php', 'api/claimsApi.php', 'api/core1ApiShift.php', 'mobileAppApi/mobile_timesheetApi.php',
        'mobileAppApi/mobile_auth.php', 'api/discord/process_shift_request.php', 'index.php', 'logout.php', 'include/nfc.php', 'leave/leaveType.php',
    ]));`);
    if (!modules) return;
    assert.deepEqual(modules, ['leave', 'claims', 'shift', 'timesheet', 'auth', 'shift', 'auth', 'auth', 'system', 'leave']);
});

test('before/after values keep only the fields that changed', (t) => {
    const diff = runAudit(t, `echo json_encode(hr3_audit_diff(
        ['status' => 'Pending', 'salary_amount' => '20000.00', 'updated_at' => '2026-01-01', 'phone' => '0917'],
        ['status' => 'Approved', 'salary_amount' => '20000.00', 'updated_at' => '2026-02-02', 'phone' => '0918']
    ));`);
    if (!diff) return;
    assert.deepEqual(diff, { status: { from: 'Pending', to: 'Approved' }, phone: { from: '0917', to: '0918' } });
});

test('every PHP entry point records changes in the audit trail', () => {
    // Partials included by other pages, static pages, and file servers that never change data.
    const exempt = new Set([
        'app-shell.php', 'firebase-config.php', 'fullscreen.php', 'notFound.php', 'skillAndTechnology.php',
        'include/downloadApp.php', 'user/privacyPolicy.php', 'user/terms.php',
        'booking/photo.php', 'careers/file.php',
    ]);
    const missing = [];
    const walk = (directory) => {
        for (const entry of fs.readdirSync(directory, { withFileTypes: true })) {
            const full = path.join(directory, entry.name);
            const relative = path.relative(path.join(root, 'public'), full).split(path.sep).join('/');
            if (entry.isDirectory()) {
                if (!/^(assets|uploads|picture)(\/|$)|\/(uploads|vendor|AtieraHr3)(\/|$)/.test(relative)) walk(full);
                continue;
            }
            if (!entry.name.endsWith('.php') || exempt.has(relative) || /navbar\.php$/i.test(entry.name)) continue;
            const source = fs.readFileSync(full, 'utf8');
            if (!/bootstrap\/app\.php|app\/Support\/audit_request\.php/.test(source)) missing.push(relative);
        }
    };
    walk(path.join(root, 'public'));
    assert.deepEqual(missing, [], 'Add require_once of app/Support/audit_request.php (or bootstrap/app.php) to these files');
});
