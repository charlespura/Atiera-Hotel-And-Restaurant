const assert = require('node:assert/strict');
const { spawnSync } = require('node:child_process');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');

const root = path.resolve(__dirname, '..');
const xamppPhp = '/Applications/XAMPP/xamppfiles/bin/php';
const php = process.env.PHP_BINARY || (fs.existsSync(xamppPhp) ? xamppPhp : 'php');

/** Run PHP code with app/Support/system/audit.php loaded; returns the decoded JSON it prints. */
function runAudit(t, code) {
    const script = `require ${JSON.stringify(path.join(root, 'app/Support/system/audit.php'))};\n${code}`;
    const result = spawnSync(php, ['-r', script], { encoding: 'utf8' });
    if (result.error?.code === 'ENOENT') {
        t.skip('PHP is unavailable.');
        return null;
    }
    assert.equal(result.status, 0, result.stderr || result.stdout);
    return JSON.parse(result.stdout);
}

test('secrets are never stored and ID numbers keep only the last 4 characters', (t) => {
    const clean = runAudit(t, `echo json_encode(app_audit_clean([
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
        app_audit_request_verb('POST', 'hr3/leave/leave-type.php', [], ['update_leave' => '1', 'leave_type_id' => '3']),
        app_audit_request_verb('GET', 'hr3/leave/assign-leave.php', ['action' => 'Approved', 'id' => '5'], []),
        app_audit_request_verb('GET', 'shared/employee/delete-employee.php', ['confirm' => 'yes', 'id' => '7'], []),
        app_audit_request_verb('POST', 'api/chatbot-api.php', [], ['action' => 'approve_request']),
        app_audit_request_verb('POST', 'mobileAppApi/mobile_leaveApi.php', [], ['action' => 'cancel_request']),
        app_audit_request_verb('POST', 'shared/user/change-password.php', [], ['current' => 'a', 'new' => 'b']),
        app_audit_request_verb('POST', 'hr2/learning/courses.php', [], ['action' => 'enroll']),
        app_audit_request_verb('DELETE', 'api/scheduleApi.php', [], []),
        app_audit_request_verb('GET', 'hr3/leave/leave-type.php', [], []),
        app_audit_request_verb('GET', 'api/leaveApi.php', ['action' => 'view_balance'], []),
        app_audit_request_verb('POST', 'api/leaveApi.php', [], ['action' => 'get_leave_types']),
        app_audit_request_verb('POST', 'hr3/claims/ajax_filter_claims.php', [], ['status' => 'Approved']),
        app_audit_request_verb('POST', 'config/heartbeat.php', [], []),
        app_audit_request_verb('POST', 'api/chatbot.php', [], ['message' => 'hi']),
        app_audit_request_verb('POST', 'include/mark-as-read.php', [], ['id' => '1']),
        app_audit_request_verb('POST', 'api/chatbot-api.php', [], ['action' => 'feedback']),
        app_audit_request_verb('POST', 'hr1/applicants/interviews.php', [], ['action' => 'feedback']),
        app_audit_request_verb('POST', 'shared/user/change-password.php', [], ['new_password' => 'b', 'new' => 'c']),
    ]);`);
    if (!cases) return;
    assert.deepEqual(cases, [
        'update_leave', 'approved', 'confirm', 'approve_request', 'cancel_request', 'change', 'enroll', 'delete',
        null, null, null, null, null, null, null, null, 'feedback', 'change',
    ]);
});

test('actions are grouped for the audit trail filters', (t) => {
    const groups = runAudit(t, `echo json_encode(array_map('app_audit_group', [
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
    const modules = runAudit(t, `echo json_encode(array_map('app_audit_page_module', [
        'mobileAppApi/mobile_leaveApi.php', 'api/claimsApi.php', 'api/core1ApiShift.php', 'mobileAppApi/mobile_timesheetApi.php',
        'mobileAppApi/mobile_auth.php', 'api/discord/process_shift_request.php', 'index.php', 'logout.php', 'include/nfc.php', 'hr3/leave/leave-type.php',
    ]));`);
    if (!modules) return;
    assert.deepEqual(modules, ['leave', 'claims', 'shift', 'timesheet', 'auth', 'shift', 'auth', 'auth', 'system', 'leave']);
});

test('before/after values keep only the fields that changed', (t) => {
    const diff = runAudit(t, `echo json_encode(app_audit_diff(
        ['status' => 'Pending', 'salary_amount' => '20000.00', 'updated_at' => '2026-01-01', 'phone' => '0917'],
        ['status' => 'Approved', 'salary_amount' => '20000.00', 'updated_at' => '2026-02-02', 'phone' => '0918']
    ));`);
    if (!diff) return;
    assert.deepEqual(diff, { status: { from: 'Pending', to: 'Approved' }, phone: { from: '0917', to: '0918' } });
});

test('every PHP entry point records changes in the audit trail', () => {
    // Partials included by other pages, static pages, and file servers that never change data.
    const exempt = new Set([
        'app-shell.php', 'fullscreen.php', 'not-found.php', 'skill-and-technology.php',
        'shared/user/privacy-policy.php', 'shared/user/terms.php',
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
            if (!/bootstrap\/app\.php|app\/Support\/system\/audit-request\.php/.test(source)) missing.push(relative);
        }
    };
    walk(path.join(root, 'public'));
    assert.deepEqual(missing, [], 'Add require_once of app/Support/system/audit-request.php (or bootstrap/app.php) to these files');
});
