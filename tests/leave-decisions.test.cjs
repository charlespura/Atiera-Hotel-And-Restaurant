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
    assert.equal((page.match(/<\?= hr3_form_token_field\(\) \?>/g) || []).length, 2, 'the Approve / Reject form and the delete dialog');
});

test('the Leave page changes a request only while it is pending, with the balance in the same transaction', () => {
    const page = read('public/leave/assignLeave.php');
    assert.match(page, /WHERE leave_request_id = \? AND status = 'Pending'/);
    assert.match(page, /\} elseif \(\$changed !== 1\) \{\s*\$shiftConn->rollback\(\);\s*\$message = "This leave request was already "/);
    assert.match(page, /\$shiftConn->begin_transaction\(\);[\s\S]*?used_days = used_days \+ \?[\s\S]*?\$shiftConn->commit\(\);/);
    assert.match(page, /\$leaveInScope = static function[\s\S]*?\$roles === 'Admin'[\s\S]*?hr3_employee_info\(\$approver\)/, 'Managers act only in their own department');
    assert.equal((page.match(/\$leaveInScope\(/g) || []).length, 2, 'decisions and deletes');
});

test('the mobile and chatbot APIs repeat the status check inside the UPDATE', () => {
    for (const file of ['public/api/chatbotApi.php', 'public/mobileAppApi/mobile_leaveApi.php']) {
        const source = read(file);
        for (const name of ['approveLeaveRequest', 'rejectLeaveRequest']) {
            const body = fn(source, name);
            assert.match(body, /WHERE leave_request_id = \? AND status = 'Pending'/, `${file} ${name}`);
            assert.match(body, /affected_rows/, `${file} ${name} checks that the row changed`);
        }
        const cancel = fn(source, 'cancelLeaveRequest');
        assert.match(cancel, /WHERE leave_request_id = \? AND status = \?/, `${file}: cancel only from the status that was checked`);
        assert.ok(cancel.indexOf("SET status = 'Cancelled'") < cancel.indexOf('used_days = GREATEST(used_days - ?, 0)'),
            `${file}: the days come back only after the status really changed`);
        assert.match(fn(source, 'bulkLeaveAction'), /AND status = 'Pending'\s*FOR UPDATE/, `${file}: bulk approval locks each request before deducting`);
    }
});

test('the old-page form token is the same session value as hr_csrf_token()', () => {
    const token = read('app/Support/form_token.php');
    assert.match(token, /\$_SESSION\['hr_csrf'\] = bin2hex\(random_bytes\(32\)\)/);
    assert.match(token, /hash_equals\(hr3_form_token\(\), \$sent\)/);
    assert.match(read('app/Support/hr.php'), /\$_SESSION\['hr_csrf'\] = bin2hex\(random_bytes\(32\)\)/);
    assert.doesNotMatch(token, /require[^;]*hr\.php/, 'old pages must not load hr.php');
});
