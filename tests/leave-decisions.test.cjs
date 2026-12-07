// Leave approvals, rejections, cancellations and deletes happen once: forms with a token on the Leave page,
// and a status check inside the UPDATE everywhere, so a double click or a refresh cannot deduct days twice.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');
const { readPage } = require('./support/page-source.cjs');

const root = path.resolve(__dirname, '..');
// A page under public/ is read with its controller, services and views (tests/support/page-source.cjs).
const { readSource: read } = require('./support/page-source.cjs');
const fn = (source, name) => {
    const start = source.indexOf(`function ${name}(`);
    assert.ok(start >= 0, `${name} exists`);
    return source.slice(start, source.indexOf('\n}\n', start));
};

test('the Leave page decides and cancels only through POST forms with the page token', () => {
    const page = readPage('hr3/leave/assign-leave.php');
    assert.doesNotMatch(page, /\$_GET\['action'\]|\$_GET\['delete_id'\]/, 'a link, a refresh or another website could approve or delete');
    assert.doesNotMatch(page, /href="\?action=|delete_id=" \+ id/, 'no approve, reject or delete links');
    assert.match(page, /if \(hr_is_post\(\)\) \{\s*hr_csrf_check\(\);/, 'every change is a POST checked against the session token');
    const forms = (page.match(/<form method="post"/g) || []).length;
    const tokens = (page.match(/<\?= hr_csrf_field\(\) \?>/g) || []).length;
    assert.ok(forms > 0 && tokens >= forms, 'every form that changes leave carries the token');
});

test('the Leave page changes a request only while it is pending, with the balance in the same transaction', () => {
    // The page calls the leave rules (app/Support/hr3/leave.php); they hold the transaction and the checks.
    const page = readPage('hr3/leave/assign-leave.php');
    assert.match(page, /hr3_leave_decide\(\$id, \$approve \? 'Approved' : 'Rejected',/);
    assert.match(page, /hr3_leave_cancel\(\$id,/, 'the old delete cancels: requests stay for the record');
    assert.doesNotMatch(page, /DELETE FROM leave_requests/, 'leave is never deleted');
    const rules = read('app/Support/hr3/leave.php');
    const decide = fn(rules, 'hr3_leave_decide');
    assert.match(decide, /hr3_can_decide\('leave\.approve', \$employee\)/, 'only the approver of the department, never your own leave');
    assert.match(decide, /SELECT \* FROM leave_requests WHERE leave_request_id = \? FOR UPDATE/);
    assert.match(decide, /hr_tx\(function[\s\S]*?FOR UPDATE[\s\S]*?used_days = used_days \+ \?[\s\S]*?WHERE leave_request_id = \? AND status = 'Pending'/,
        'the balance is re-checked and used in the same transaction as the status change');
    assert.match(decide, /'at_approval' => true/, 'the days and the balance are checked again when approving');
    const cancel = fn(rules, 'hr3_leave_cancel');
    assert.match(cancel, /used_days = GREATEST\(0, used_days - \?\)/, 'cancelling approved leave returns the days');
    assert.match(cancel, /hr3_absences_uncover\(\$id\)/, 'and the absences it covered are unexcused again');
});

test('the retired mobile API in chatbot-api.php is gone (it approved leave for any user_id sent to it)', () => {
    const source = read('public/api/chatbot-api.php');
    assert.doesNotMatch(source, /function (approveLeaveRequest|rejectLeaveRequest|cancelLeaveRequest)/);
    assert.match(source, /http_response_code\(410\)/);
});

test('the old-page form token is the same session value as hr_csrf_token()', () => {
    const token = read('app/Support/system/form-token.php');
    assert.match(token, /\$_SESSION\['hr_csrf'\] = bin2hex\(random_bytes\(32\)\)/);
    assert.match(token, /hash_equals\(app_form_token\(\), \$sent\)/);
    assert.match(read('app/Support/system/hr.php'), /\$_SESSION\['hr_csrf'\] = bin2hex\(random_bytes\(32\)\)/);
    assert.doesNotMatch(token, /require[^;]*hr\.php/, 'old pages must not load hr.php');
});
