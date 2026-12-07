// Notification fixes of 2026-11-28 (docs/hr3-notifications.md): safe bell, no role broadcasts, onboarding,
// competency and succession notifications, onboarding reminders and the Discord job.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { spawnSync } = require('node:child_process');
const test = require('node:test');

const root = path.resolve(__dirname, '..');
const xampp = '/Applications/XAMPP/bin/php';
const php = process.env.PHP_BINARY || (fs.existsSync(xampp) ? xampp : 'php');
// A page under public/ is read with its controller, services and views (tests/support/page-source.cjs).
const { readSource: read } = require('./support/page-source.cjs');

function phpFiles(dir) {
    return fs.readdirSync(path.join(root, dir), { withFileTypes: true }).flatMap(entry => {
        const relative = path.join(dir, entry.name);
        if (entry.isDirectory()) return ['vendor', 'uploads'].includes(entry.name) ? [] : phpFiles(relative);
        return entry.name.endsWith('.php') ? [relative] : [];
    });
}

test('nobody broadcasts to every admin or manager by role any more: recipients are chosen by permission', () => {
    const offenders = [...phpFiles('public'), ...phpFiles('app')]
        .filter(file => /hr_notify\(\s*'(admin|manager)'/.test(read(file)));
    assert.deepEqual(offenders, []);
    const resign = read('app/SelfService/ResignationService.php');
    assert.match(resign, /hr_notify_permission\('separation\.approve'/);
    assert.match(resign, /hr_notify_permission\('separation\.clearance\.sign', [^;]*\['scope' => 'department'\]\)/, 'the department head signs clearance');
    assert.match(read('public/employee/jobHistory.php'), /hr_notify_permission\(\s*'employee\.view',\s*\$departmentId,\s*[^;]*\['scope' => 'department'\]\s*\)/s,
        'a transfer tells the new department head');
});

test('the department-head option skips company-wide access, and reminders are sent once', () => {
    const hr = read('app/Support/hr.php');
    assert.match(hr, /\(\$onlyScope === null \|\| \$row\['scope'\] === \$onlyScope\)/);
    assert.match(hr, /if \(!empty\(\$options\['once'\]\) && \$recipients\)/);
    assert.match(hr, /hr_notify\('employee', \$userId, \$departmentId, \$source, \$sourceId, \$title, \$message, \$alerts, \$needsAction\)/);
});

test('the mobile notifications API is gone: it trusted any user_id and no app uses it', () => {
    assert.equal(fs.existsSync(path.join(root, 'public/mobileAppApi/mobile_notificationApi.php')), false);
});

test('the notifications page shows text as plain text and asks the server for icons and departments', () => {
    const page = read('public/settings/viewNotification.php');
    assert.doesNotMatch(page, /\$\{notif\.(title|message)\}/);
    assert.match(page, /getNotifications\.php\?\$\{params\}/);
    assert.match(page, /const PAGE_SIZE = 50;/);
    assert.match(page, /element\.textContent = String\(text\)/);
    const endpoint = read('public/include/getNotifications.php');
    assert.match(endpoint, /\$item \+= hr_notification_meta\(/);
    assert.match(endpoint, /\$limit = min\(max\(\(int\) \(\$_GET\['limit'\] \?\? 20\), 1\), 100\);/);
});

test('onboarding tasks tell the people who do the work, and finishing tells HR1', () => {
    assert.match(read('app/Support/hr1.php'), /hr_notify_onboarding_assigned\(\$result\['employee_id'\], null, \['HR3'\]\)/,
        'a new hire\'s checklist goes to each area; HR3 already gets the hire message');
    const tasks = read('public/onboarding/tasks.php');
    assert.match(tasks, /hr_notify_onboarding_assigned\(\$employeeId, \[\$taskId\]\)/);
    assert.match(tasks, /if \(\$completed\) \{\s*hr_notify_onboarding_finished\(\$employeeId\)/);
    assert.match(read('public/employee/governmentIds.php'), /if \(\$tasksClosed\) \{[\s\S]*?hr_notify_onboarding_finished/, 'saving IDs again does not repeat "finished"');
    assert.match(read('public/learning/course.php'), /hr_notify_onboarding_finished/);
    const helper = read('app/Support/onboarding_notifications.php');
    for (const [area, permission] of [['HR1', 'recruitment.hire'], ['HR2', 'learning.course.manage'], ['HR3', 'schedule.manage'], ['HR4', 'payroll.run'], ['IT', 'user.manage']]) {
        assert.match(helper, new RegExp(`'${area}' => \\['${permission.replace('.', '\\.')}', \\[\\]\\]`));
    }
    assert.match(helper, /default => \['onboarding\.task\.complete', \['scope' => 'department'\]\]/);
    assert.match(helper, /\$options \+ \['once' => true, 'alerts' => \$group\['alert'\]\]/);
    assert.match(read('tools/cron/notification_reminders.php'), /if \(PHP_SAPI !== 'cli'(?: && !defined\('APP_CRON_WEB_RUN'\))?\)/, 'the reminder job only runs from the command line, or from "Run now" (app/Support/cron_status.php)');
});

test('onboarding lists read naturally', (t) => {
    const result = spawnSync(php, ['-r', `
        require getenv('HR_TEST_ROOT') . '/app/Support/onboarding_notifications.php';
        echo json_encode([hr_onboarding_list(['A']), hr_onboarding_list(['A', 'B']), hr_onboarding_list(['A', 'B', 'C']), hr_onboarding_list(['A', 'B', 'C', 'D', 'E'])]);`],
        { encoding: 'utf8', env: { ...process.env, HR_TEST_ROOT: root } });
    if (result.error && result.error.code === 'ENOENT') return t.skip('PHP is not installed');
    assert.equal(result.status, 0, result.stderr || result.stdout);
    assert.deepEqual(JSON.parse(result.stdout), ['A', 'A and B', 'A, B and C', 'A, B, C and 2 more']);
});

test('competency ratings reach the employee or the department head; succession stays confidential', () => {
    const competency = read('public/competency/assessments.php');
    assert.match(competency, /if \(\s*\$isSelf\) \{[\s\S]*?hr_notify_permission\(\s*'competency\.assess',\s*[\s\S]*?\['scope' => 'department'\]\s*\)/);
    assert.match(competency, /hr_notify\(\s*'employee',\s*\$employee\['user_id'\],\s*[^;]*'Your competencies were rated'/);
    const succession = read('public/succession/plans.php');
    assert.match(succession, /hr_notify_permission\(\s*'succession\.plan\.view',\s*\$candidate\['plan_department_id'\],\s*[\s\S]*?\['scope' => 'department', 'alerts' => false, 'action' => false\]\s*\)/);
    assert.doesNotMatch(succession, /hr_notify\('employee'/, 'the candidate is not told');
});

test('Discord: one job, each notification sent once, and typed text can never ping @everyone', () => {
    const job = read('public/settings/process_discord_notifications_cron.php');
    assert.match(job, /INSERT INTO discord_notification_log \(notification_id, sent_at, status\) VALUES \(\?, NOW\(\), \?\)/,
        'the job records each attempt, so the next run does not send it again');
    assert.match(job, /AND n\.created_at >= NOW\(\) - INTERVAL 1 DAY/, 'turning the job on does not send old notifications');
    assert.match(read('public/settings/cron_send_discord_notifications.php'), /require __DIR__ \. '\/process_discord_notifications_cron\.php';/);
    for (const file of ['public/settings/send_discord_notification.php', 'public/settings/discord_management_notification.php']) {
        assert.match(read(file), /'allowed_mentions' => \['parse' => \[\]\]/, file);
    }
});
