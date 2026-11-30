// Leave approvals, rejections, cancellations and deletes happen once: forms with a token on the Leave page,
// and a status check inside the UPDATE everywhere, so a double click or a refresh cannot deduct days twice.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');

const root = path.resolve(__dirname, '..');
const read = file => fs.readFileSync(path.join(root, file), 'utf8');
const fn = (source, name) => {
    const start = source.indexOf(`function ${name}(`);
    assert.ok(start >= 0, `${name} exists`);
    return source.slice(start, source.indexOf('\n}\n', start));
};

test('the Leave page decides and deletes only through forms with the page token', () => {
    const page = read('public/leave/assignLeave.php');
    assert.match(page, /require_once __DIR__ \. '\/\.\.\/\.\.\/app\/Support\/form_token\.php';/);
    assert.doesNotMatch(page, /\$_GET\['action'\]|\$_GET\['delete_id'\]/, 'a link, a refresh or another website could approve or delete');
    assert.doesNotMatch(page, /href="\?action=|delete_id=" \+ id/, 'no approve, reject or delete links');
    assert.match(page, /\$_SERVER\['REQUEST_METHOD'\] === 'POST' && isset\(\$_POST\['leave_action'\], \$_POST\['id'\]\)\) \{[\s\S]{0,200}if \(!hr3_form_token_valid\(\)\)/);
    assert.match(page, /\$_SERVER\['REQUEST_METHOD'\] === 'POST' && isset\(\$_POST\['delete_id'\]\)\) \{[\s\S]{0,400}if \(!hr3_form_token_valid\(\)\)/);
    // Assign leave, Approve / Reject, the cancel dialog, Request leave and Cancel my leave.
    assert.equal((page.match(/<\?= hr3_form_token_field\(\) \?>/g) || []).length, 5, 'every form that changes leave carries the token');
    assert.match(page, /isset\(\$_POST\['add_leave_request'\]\)\) \{\s*if \(!hr3_form_token_valid\(\)\)/);
    assert.match(page, /isset\(\$_POST\['request_leave'\]\)\) \{[\s\S]{0,200}if \(!hr3_form_token_valid\(\)\)/);
});

test('the Leave page changes a request only while it is pending, with the balance in the same transaction', () => {
    // The page calls the leave rules (app/Support/hr3_leave.php); they hold the transaction and the checks.
    const page = read('public/leave/assignLeave.php');
    assert.match(page, /hr3_leave_decide\(\$id, \$action,/);
    assert.match(page, /hr3_leave_cancel\(intval\(\$_POST\['delete_id'\]\)/, 'the old delete cancels: requests stay for the record');
    assert.doesNotMatch(page, /DELETE FROM leave_requests/, 'leave is never deleted');
    const rules = read('app/Support/hr3_leave.php');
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

test('the retired mobile API in chatbotApi.php is gone (it approved leave for any user_id sent to it)', () => {
    const source = read('public/api/chatbotApi.php');
    assert.doesNotMatch(source, /function (approveLeaveRequest|rejectLeaveRequest|cancelLeaveRequest)/);
    assert.match(source, /http_response_code\(410\)/);
});

test('the old-page form token is the same session value as hr_csrf_token()', () => {
    const token = read('app/Support/form_token.php');
    assert.match(token, /\$_SESSION\['hr_csrf'\] = bin2hex\(random_bytes\(32\)\)/);
    assert.match(token, /hash_equals\(hr3_form_token\(\), \$sent\)/);
    assert.match(read('app/Support/hr.php'), /\$_SESSION\['hr_csrf'\] = bin2hex\(random_bytes\(32\)\)/);
    assert.doesNotMatch(token, /require[^;]*hr\.php/, 'old pages must not load hr.php');
});
