const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { execFileSync } = require('node:child_process');

const root = path.resolve(__dirname, '..');
// A page under public/ is read with its controller, services and views (tests/support/page-source.cjs).
const { readSource: read } = require('./support/page-source.cjs');

function suggest(code, title) {
    const script = `require ${JSON.stringify(path.join(root, 'bootstrap/paths.php'))}; require APP_ROOT . '/app/Support/shared/user-accounts.php';`
        + `echo json_encode(ua_suggested_roles($argv[1], $argv[2]));`;
    return JSON.parse(execFileSync('php', ['-r', script, code, title], { encoding: 'utf8' }));
}

test('roles are suggested from the department and position, every department, Employee always', () => {
    assert.deepEqual(suggest('CORE', 'Server').slice(0, 1), ['Restaurant Server']);
    assert.deepEqual(suggest('KIT', 'Commis Cook').slice(0, 1), ['Kitchen Staff']);
    assert.deepEqual(suggest('FINA', 'Finance Assistant').slice(0, 1), ['Finance']);
    assert.deepEqual(suggest('FIN', 'Payroll Accountant').slice(0, 1), ['Accountant'], 'payroll words do not pull a role from another area');
    assert.deepEqual(suggest('LOGI1', 'Driver').slice(0, 1), ['Driver']);
    assert.deepEqual(suggest('FRO', 'Front Desk Agent').slice(0, 1), ['Front Desk Officer']);
    assert.ok(suggest('HR3', 'HR3 Manager').includes('Manager'), 'managers are offered the Manager role');
    for (const [code, title] of [['CORE', 'Server'], ['HR1', 'HR1 Staff'], ['XYZ', 'Anything']]) {
        assert.equal(suggest(code, title).at(-1), 'Employee');
    }
});

test('accounts start with an invite or a one-time password; nobody types a password for someone else', () => {
    const page = read('public/shared/user/create-user.php');
    assert.doesNotMatch(page, /name="password"/, 'no password field on the create page');
    assert.match(page, /hr_step_up_require\('create a user account'\)/);
    const accounts = read('app/Support/shared/user-accounts.php');
    assert.match(accounts, /const UA_INVITE_HOURS = 48;/);
    assert.match(accounts, /must_change_password = 1, is_verified = 1/);
    assert.match(accounts, /Only a Super Admin can give this role\./);
    assert.match(accounts, /You can only create accounts for your own department\./);
    assert.match(read('app/Support/system/page-access.php'), /'shared\/user\/create-user\.php' => \['user\.invite', 'department'\]/);
});

test('a one-time password must be replaced before anything else opens', () => {
    const security = read('app/Support/system/login-security.php');
    assert.match(security, /if \(!empty\(\$_SESSION\['must_change_password'\]\)\) \{\s*return 'password';/);
    assert.match(read('bootstrap/app.php'), /\$hr3SessionState === 'password' && !in_array\(\$hr3Page, \['shared\/user\/change-password\.php', 'shared\/user\/keepalive\.php'\], true\)/);
    assert.match(read('app/Http/Controllers/Auth/LoginController.php'), /Your one-time password has expired\. Ask HR for a new one\./);
    assert.match(read('public/shared/user/change-password.php'), /UPDATE users SET must_change_password = 0, temp_password_expires = NULL/);
    assert.match(read('public/shared/user/reset-password.php'), /UPDATE users SET is_verified = 1, must_change_password = 0/);
});

test('terminated employees lose their account', () => {
    for (const file of ['public/shared/employee/view-personal-details.php', 'public/shared/employee/update-employee.php']) {
        assert.match(read(file), /ua_follow_employee_status\(\(string\) \$employee_id, \$status\)/, file);
    }
    assert.match(read('app/Support/hr4/hr4.php'), /UPDATE users SET is_active = 0 WHERE user_id = \?/, 'separation still turns it off');
});

function accountBlock(action, targetId, targetRoles, myId, iAmSuperAdmin) {
    const script = `require ${JSON.stringify(path.join(root, 'bootstrap/paths.php'))}; require APP_ROOT . '/app/Support/shared/user-accounts.php';`
        + `echo json_encode(ua_account_block_reason($argv[1], $argv[2], json_decode($argv[3], true), $argv[4], $argv[5] === '1'));`;
    return JSON.parse(execFileSync('php', ['-r', script, action, targetId, JSON.stringify(targetRoles), myId, iAmSuperAdmin ? '1' : '0'], { encoding: 'utf8' }));
}

test('only a Super Admin edits, resets, turns off or deletes an Admin or Super Admin account', () => {
    for (const action of ['edit', 'invite', 'otp', 'disable', 'enable', 'delete']) {
        for (const roles of [['Super Admin'], ['Admin', 'Employee']]) {
            assert.equal(accountBlock(action, 'target', roles, 'me', false), 'Only a Super Admin can change an Admin or Super Admin account.', `Admin ${action} ${roles}`);
            assert.equal(accountBlock(action, 'target', roles, 'me', true), null, `Super Admin ${action} ${roles}`);
        }
        assert.equal(accountBlock(action, 'target', ['Manager', 'Employee'], 'me', false), null, `Admin ${action} on a normal account`);
    }
});

test('nobody deletes, resets or turns off their own account; editing your own details still works', () => {
    assert.equal(accountBlock('delete', 'me', ['Super Admin'], 'me', true), 'You cannot delete your own account.');
    for (const action of ['otp', 'disable', 'enable', 'invite']) {
        assert.equal(accountBlock(action, 'me', ['Admin'], 'me', false), 'Use Change password or Sign-in & security for your own account.', action);
    }
    assert.equal(accountBlock('edit', 'me', ['Admin'], 'me', false), null);
});

test('every account action on User Profile asks the rule on the server', () => {
    const page = read('public/shared/user/user-profile.php');
    assert.match(page, /ua_manage_block_reason\(\$uaAction, \$targetId\)/, 'invite, one-time password, turn off/on');
    assert.match(page, /ua_manage_block_reason\('delete', \$deleteId\)/, 'delete');
    assert.match(page, /ua_manage_block_reason\('edit', \$user_id\)/, 'edit');
    assert.ok(page.indexOf("ua_manage_block_reason('delete'") < page.indexOf('DELETE FROM users WHERE'), 'checked before anything is deleted');
});

test('two people creating an account for the same employee leave no extra login', () => {
    assert.match(read('app/Support/shared/user-accounts.php'),
        /if \(hr_exec\('UPDATE employees SET user_id = \? WHERE employee_id = \? AND user_id IS NULL', \[\$userId, \$employee\['employee_id'\]\]\) !== 1\) \{\s*throw new RuntimeException/);
});
