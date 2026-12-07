// .env reading (app/Support/system/env.php): plain files skip Composer and Dotenv, special syntax still uses Dotenv.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { spawnSync } = require('node:child_process');
const test = require('node:test');

const root = path.resolve(__dirname, '..');
const xampp = '/Applications/XAMPP/bin/php';
const php = process.env.PHP_BINARY || (fs.existsSync(xampp) ? xampp : 'php');

function runPhp(t, code, cases) {
    const result = spawnSync(php, ['-r', code], { encoding: 'utf8', env: { ...process.env, HR_TEST_ROOT: root, HR_TEST_CASES: JSON.stringify(cases) } });
    if (result.error && result.error.code === 'ENOENT') {
        t.skip('PHP is not installed');
        return null;
    }
    assert.equal(result.status, 0, result.stderr || result.stdout);
    return JSON.parse(result.stdout);
}

const plain = [
    'APP_ENV=local\nAPP_DEBUG=false\n',
    '# comment\n\nDB_HOST=127.0.0.1\nDB_PASS=pa$$word!\nEMPTY=\n',
    'QUOTED="hello world"\nSINGLE=\'it is\'\nSPACED = value \nURL=https://example.com/a?b=c&d=e\n',
    'EQUALS=a=b=c\nMAIL_FROM_NAME="ATIERA Hotel & Restaurant"\n',
];
const special = {
    export: 'export APP_ENV=local\n',
    reference: 'HOST=db\nURL=mysql://${HOST}/hr\n',
    escape: 'GREETING="line\\nbreak"\n',
    inlineComment: 'APP_DEBUG=false # keep off in production\n',
    hashInPassword: 'DB_PASS=pa$$#word\n', // Dotenv reads "pa$$"
    hashInQuotes: 'NOTE="a # b"\n',
    commentAfterQuote: 'NAME="ATIERA" # brand\n',
    multiline: 'KEY="first\nsecond"\n',
};

test('a plain .env is read without Dotenv and gives the same values Dotenv would', (t) => {
    const out = runPhp(t, `
        require getenv('HR_TEST_ROOT') . '/vendor/autoload.php';
        require getenv('HR_TEST_ROOT') . '/app/Support/system/env.php';
        $out = [];
        foreach (json_decode(getenv('HR_TEST_CASES'), true) as $content) {
            $out[] = ['needs' => app_env_needs_dotenv($content), 'simple' => app_env_parse_simple($content), 'dotenv' => Dotenv\\Dotenv::parse($content)];
        }
        echo json_encode($out);`, plain);
    if (!out) return;
    out.forEach((result, index) => {
        assert.equal(result.needs, false, `case ${index} is plain`);
        assert.deepEqual(result.simple, result.dotenv, `case ${index} reads the same as Dotenv`);
    });
});

test('.env syntax the simple reader does not handle still goes to Dotenv', (t) => {
    const out = runPhp(t, `
        require getenv('HR_TEST_ROOT') . '/app/Support/system/env.php';
        echo json_encode(array_map('app_env_needs_dotenv', json_decode(getenv('HR_TEST_CASES'), true)));`, special);
    if (!out) return;
    for (const name of Object.keys(special)) {
        assert.equal(out[name], true, `${name} needs Dotenv`);
    }
});

test('on random values, every file read without Dotenv gives what the old Dotenv path gave', (t) => {
    // Old path: Dotenv, or the simple reader when Dotenv rejects the file. The new path must match it exactly.
    const out = runPhp(t, `
        require getenv('HR_TEST_ROOT') . '/vendor/autoload.php';
        require getenv('HR_TEST_ROOT') . '/app/Support/system/env.php';
        mt_srand(2026);
        $chars = str_split("abcXYZ019 _-.:/@=#$\\"'\\\\{}!&?%+*,;\\t");
        $checked = 0; $differ = [];
        for ($i = 0; $i < 30000; $i++) {
            $v = '';
            for ($j = mt_rand(0, 12); $j > 0; $j--) $v .= $chars[mt_rand(0, count($chars) - 1)];
            $wrap = mt_rand(0, 3);
            if ($wrap === 1) $v = '"' . $v . '"'; elseif ($wrap === 2) $v = "'" . $v . "'";
            $content = (mt_rand(0, 4) === 0 ? "# note\\n" : '') . 'KEY' . (mt_rand(0, 5) === 0 ? ' = ' : '=') . $v . "\\nB=x\\n";
            if (app_env_needs_dotenv($content)) continue;
            $checked++;
            try { $old = Dotenv\\Dotenv::parse($content); } catch (Throwable $e) { $old = app_env_parse_simple($content); }
            if ($old !== app_env_parse_simple($content) && count($differ) < 5) $differ[] = $content;
        }
        echo json_encode(['checked' => $checked, 'differ' => $differ]);`, null);
    if (!out) return;
    assert.ok(out.checked > 10000, `enough plain samples (${out.checked})`);
    assert.deepEqual(out.differ, [], 'these files would be read differently without Dotenv');
});

test('loading env.php for a plain .env does not load Composer', () => {
    const source = fs.readFileSync(path.join(root, 'app/Support/system/env.php'), 'utf8');
    assert.match(source, /if \(\$content !== '' && !app_env_needs_dotenv\(\$content\)\) \{[\s\S]*?\$file = app_env_parse_simple\(\$content\);/);
    assert.ok(source.indexOf('app_env_needs_dotenv($content)') < source.indexOf("require_once APP_ROOT . '/vendor/autoload.php'"),
        'the plain-file check runs before Composer is loaded');
});

test('no page turns on error display by itself (APP_DEBUG decides, app/Support/system/env.php)', () => {
    const fs = require('node:fs');
    const path = require('node:path');
    const root = path.resolve(__dirname, '..');
    const found = [];
    const walk = dir => {
        for (const entry of fs.readdirSync(dir, { withFileTypes: true })) {
            const full = path.join(dir, entry.name);
            if (entry.isDirectory()) {
                if (!['vendor', 'node_modules', 'uploads'].includes(entry.name)) walk(full);
            } else if (entry.name.endsWith('.php') && /ini_set\(\s*['"]display(?:_startup)?_errors['"]\s*,\s*['"]?(?:1|on|true)/i.test(fs.readFileSync(full, 'utf8'))) {
                found.push(path.relative(root, full));
            }
        }
    };
    for (const dir of ['app', 'public', 'resources', 'config', 'bootstrap']) walk(path.join(root, dir));
    assert.deepEqual(found, []);
});
