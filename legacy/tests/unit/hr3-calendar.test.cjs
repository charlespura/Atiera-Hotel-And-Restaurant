const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');
const { execFileSync } = require('node:child_process');

const root = path.resolve(__dirname, '../..');
// A page under public/ is read with its controller, services and views (tests/support/page-source.cjs).
const { readSource: read } = require('../support/page-source.cjs');

test('the private calendar link needs its secret, shows published weeks only and can be reset', () => {
    const helper = read('app/Hr3/Shift/calendar.php');
    assert.match(helper, /bin2hex\(random_bytes\(24\)\)/, 'a random 48-character secret');
    assert.match(helper, /preg_match\('\/\^\[a-f0-9\]\{48\}\$\/', \$token\)/, 'anything else is refused before the database');
    assert.match(helper, /WHERE f\.token = \? AND e\.status IN \(1, 2\)/, 'active employees only');
    const feed = read('public/hr3/shift/calendar-feed.php');
    assert.doesNotMatch(feed, /bootstrap\/app\.php|session_start/, 'calendar apps cannot sign in');
    assert.match(feed, /hr3_calendar_ics\(\$employeeId, \$from, \$to\);/, 'never drafts: no $withDrafts');
    assert.match(feed, /http_response_code\(404\)/);
    const page = read('public/hr3/shift/assign-shift.php');
    assert.match(page, /hr_in\('action'\) === 'reset_calendar_link'\) \{\s*hr_csrf_check\(\);/, 'reset needs the form token');
    assert.match(page, /hr3_calendar_feed_url\(\$me, true\)/, 'only your own link is reset');
    assert.doesNotMatch(page, /HTTP_HOST/, 'the link uses BASE_URL, never the Host header');
    const migration = read('database/migrations/20261224_calendar_feed.sql');
    assert.match(migration, /CREATE TABLE IF NOT EXISTS calendar_feed_tokens/);
    assert.match(migration, /UNIQUE KEY token \(token\)/);
});

test('the calendar file escapes notes, ends overnight shifts the next day and hides draft weeks', () => {
    const script = `
        function hr_val($s, $p = []) { return str_contains($s, 'CONCAT') ? 'Ana, Reyes' : null; }
        function hr3_roster_published_sql($a) { return '1'; }
        function hr3_roster_draft_weeks($e, $f, $t) { return ['2026-12-28']; }
        function hr3_week_start($d) { return date('Y-m-d', strtotime('monday this week', strtotime($d))); }
        function hr_all($s, $p = []) {
            if (str_contains($s, 'FROM shifts')) return [['shift_id' => 'S2', 'shift_code' => 'NT', 'name' => 'Night', 'start_time' => '22:00:00', 'end_time' => '06:00:00']];
            if (str_contains($s, 'employee_schedules')) return [['work_date' => '2026-12-02', 'shift_id' => 'S2', 'notes' => "a,b;\\nSUMMARY:x"],
                ['work_date' => '2026-12-03', 'shift_id' => 'rest', 'notes' => '']];
            return [];
        }
        $src = preg_replace('/^require_once .*$/m', '', file_get_contents($argv[1]));
        eval('?>' . $src);
        echo hr3_calendar_ics('E1', '2026-12-01', '2026-12-31');`;
    let ics;
    try {
        ics = execFileSync('php', ['-r', script, path.join(root, 'app/Hr3/Shift/calendar.php')], { encoding: 'utf8' });
    } catch (error) {
        if (error.code === 'ENOENT') return; // no PHP on this machine
        throw error;
    }
    assert.equal((ics.match(/BEGIN:VEVENT/g) || []).length, 27, 'Dec 28-31 is a draft week: no events');
    assert.match(ics, /DTSTART;TZID=Asia\/Manila:20261202T220000\r\nDTEND;TZID=Asia\/Manila:20261203T060000/);
    assert.match(ics, /DESCRIPTION:Work shift at Atiera Hotel\\nNotes: a\\,b\\;\\nSUMMARY:x\r\n/, 'the note stays on one line');
    assert.match(ics, /X-WR-CALNAME:Ana\\, Reyes's Schedule/);
});

test('the budget API keeps amounts behind the claims lock, like the Budget summary page', () => {
    const api = read('public/hr3/claims/claims-summary.php');
    const lock = api.indexOf("if (!hr3c_lock()['open'] || !hr3c_amounts_revealed()) {");
    assert.ok(lock > 0 && lock < api.indexOf("if ($method === 'GET')"), 'checked before any budget is read or changed');
    assert.match(api, /unset\(\$_POST\['verify_password'\]\);/, 'no password check through the API');
    assert.match(api, /http_response_code\(423\)/);
});
