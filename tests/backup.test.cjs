// Database backups (app/Support/system/backup.php): encryption, damage detection, statement splitting, retention
// and the status rules, all offline in a temporary folder (no database). The real dump and restore of
// atiera_db is checked by the CI database job and by "php tools/backup-restore.php test".
const assert = require('node:assert/strict');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const { spawnSync } = require('node:child_process');
const test = require('node:test');

const root = path.resolve(__dirname, '..');
const xampp = '/Applications/XAMPP/bin/php';
const php = process.env.PHP_BINARY || (fs.existsSync(xampp) ? xampp : 'php');
const read = file => fs.readFileSync(path.join(root, file), 'utf8');

function runPhp(t, code, env = {}) {
    const dir = fs.mkdtempSync(path.join(os.tmpdir(), 'atiera-backup-'));
    t.after(() => fs.rmSync(dir, { recursive: true, force: true }));
    const result = spawnSync(php, ['-r', `
        define('APP_ROOT', getenv('HR_TEST_ROOT'));
        require APP_ROOT . '/app/Support/system/backup.php';
        $dir = getenv('HR_TEST_DIR');
        ${code}
    `], { encoding: 'utf8', env: { ...process.env, HR_TEST_ROOT: root, HR_TEST_DIR: dir, BACKUP_KEY: 'base64:' + Buffer.alloc(32, 7).toString('base64'), ...env } });
    if (result.error && result.error.code === 'ENOENT') {
        t.skip('PHP is not installed');
        return null;
    }
    assert.equal(result.status, 0, result.stderr || result.stdout);
    return JSON.parse(result.stdout);
}

test('a backup file round-trips through compression and encryption, in several chunks', (t) => {
    const out = runPhp(t, `
        $key = backup_key();
        $sql = '';
        for ($i = 0; $i < 60000; $i++) { $sql .= "INSERT INTO t VALUES ($i, '" . bin2hex(random_bytes(20)) . "');\\n"; }
        $w = new BackupWriter("$dir/a.enc", $key);
        foreach (str_split($sql, 7777) as $piece) { $w->write($piece); }
        $w->close();
        $back = implode('', iterator_to_array(backup_read("$dir/a.enc", $key), false));
        $raw = file_get_contents("$dir/a.enc");
        echo json_encode(['same' => $back === $sql, 'bytes' => strlen($sql), 'magic' => substr($raw, 0, 10) === "ATIERABK1\\n",
            'plaintextVisible' => strpos($raw, 'INSERT INTO') !== false]);
    `);
    if (!out) return;
    assert.ok(out.same, 'the decrypted SQL is byte-for-byte the original');
    assert.ok(out.bytes > 4 * 1048576, 'large enough to need several 1 MB chunks');
    assert.ok(out.magic);
    assert.equal(out.plaintextVisible, false, 'nothing readable is stored');
});

test('a wrong key, a changed byte, a cut-off file and swapped chunks are all refused', (t) => {
    const out = runPhp(t, `
        $key = backup_key();
        $w = new BackupWriter("$dir/a.enc", $key);
        for ($i = 0; $i < 3; $i++) { $w->write(random_bytes(1200000)); } // incompressible: 3+ chunks
        $w->close();
        $raw = file_get_contents("$dir/a.enc");
        $try = function (string $bytes, string $k) use ($dir) {
            file_put_contents("$dir/b.enc", $bytes);
            try { foreach (backup_read("$dir/b.enc", $k) as $_) {} return 'ok'; } catch (RuntimeException $e) { return $e->getMessage(); }
        };
        $flipped = $raw; $flipped[2000] = chr(ord($flipped[2000]) ^ 1);
        // Chunk layout: 18-byte header, then [4 len][1 flag][12 nonce][16 tag][len bytes] ...
        $first = 18; $len1 = unpack('N', substr($raw, $first, 4))[1]; $second = $first + 33 + $len1;
        $len2 = unpack('N', substr($raw, $second, 4))[1]; $third = $second + 33 + $len2;
        $swapped = substr($raw, 0, $first) . substr($raw, $second, $third - $second) . substr($raw, $first, $second - $first) . substr($raw, $third);
        echo json_encode([
            'good' => $try($raw, $key),
            'wrongKey' => $try($raw, str_repeat('x', 32)),
            'flipped' => $try($flipped, $key),
            'cutOff' => $try(substr($raw, 0, $third), $key),
            'swapped' => $try($swapped, $key),
            'extra' => $try($raw . 'junk', $key),
            'notBackup' => $try('hello world, not a backup at all', $key),
        ]);
    `);
    if (!out) return;
    assert.equal(out.good, 'ok');
    assert.match(out.wrongKey, /different key/);
    assert.match(out.flipped, /damaged or was changed/);
    assert.match(out.cutOff, /cut off/);
    assert.match(out.swapped, /damaged or was changed/);
    assert.match(out.extra, /extra data/);
    assert.match(out.notBackup, /not an ATIERA backup/);
});

test('the statement splitter runs each statement once and reads the manifest', (t) => {
    const out = runPhp(t, `
        $sql = "-- header comment\\nSET NAMES utf8mb4;\\n-- atiera:end\\n"
             . "INSERT INTO t VALUES\\n('a;b','-- not a comment'),\\n('line\\\\nbreak','x');\\n-- atiera:end\\n"
             . "DELIMITER ;;\\nCREATE TRIGGER x BEFORE UPDATE ON t FOR EACH ROW BEGIN SET @a = 1; SET @b = 2; END;;\\nDELIMITER ;\\n-- atiera:end\\n"
             . "-- only a comment\\n-- atiera:end\\n"
             . "-- atiera:manifest {\\"tables\\":{\\"t\\":2}}\\n";
        $gen = backup_statements(str_split($sql, 5)); // tiny pieces: lines are split across pieces
        $statements = iterator_to_array($gen, false);
        echo json_encode(['statements' => $statements, 'manifest' => $gen->getReturn()]);
    `);
    if (!out) return;
    assert.equal(out.statements.length, 3, 'comment-only blocks are skipped');
    assert.equal(out.statements[0], '-- header comment\nSET NAMES utf8mb4');
    assert.ok(out.statements[1].includes("('a;b','-- not a comment')"), 'semicolons and dashes inside values stay');
    assert.ok(!out.statements[1].endsWith(';'));
    assert.equal(out.statements[2], 'CREATE TRIGGER x BEFORE UPDATE ON t FOR EACH ROW BEGIN SET @a = 1; SET @b = 2; END', 'DELIMITER lines and ;; removed, the body kept');
    assert.deepEqual(out.manifest, { tables: { t: 2 } });
});

test('definers are removed so a restore works under another database account', (t) => {
    const out = runPhp(t, `echo json_encode([
        backup_strip_definer('CREATE ALGORITHM=UNDEFINED DEFINER=\`root\`@\`localhost\` SQL SECURITY DEFINER VIEW \`v\` AS select 1'),
        backup_strip_definer('CREATE DEFINER=\`cp_user\`@\`%\` TRIGGER t BEFORE UPDATE ON x FOR EACH ROW SET @a = 1'),
    ]);`);
    if (!out) return;
    assert.equal(out[0], 'CREATE ALGORITHM=UNDEFINED SQL SECURITY DEFINER VIEW `v` AS select 1');
    assert.equal(out[1], 'CREATE TRIGGER t BEFORE UPDATE ON x FOR EACH ROW SET @a = 1');
});

test('the key comes from BACKUP_KEY, else HR_DATA_KEY, and must be 32 bytes', (t) => {
    const noKey = runPhp(t, `try { backup_key(); echo json_encode('ok'); } catch (RuntimeException $e) { echo json_encode($e->getMessage()); }`, { BACKUP_KEY: '', HR_DATA_KEY: '', HR_TEST_NO_ENV: '1' });
    if (noKey === null) return;
    // A .env on this machine may supply HR_DATA_KEY; either way the result is a valid key or a clear message.
    assert.ok(noKey === 'ok' || /Set BACKUP_KEY/.test(noKey));
    const short = runPhp(t, `try { backup_key(); echo json_encode('ok'); } catch (RuntimeException $e) { echo json_encode($e->getMessage()); }`, { BACKUP_KEY: 'base64:' + Buffer.alloc(16).toString('base64') });
    assert.match(short, /32 random bytes/);
    const fallback = runPhp(t, `echo json_encode([bin2hex(backup_key()), backup_key_source()]);`, { BACKUP_KEY: '', HR_DATA_KEY: 'base64:' + Buffer.alloc(32, 9).toString('base64') });
    assert.deepEqual(fallback, ['09'.repeat(32), 'HR_DATA_KEY']);
});

test('backup names, retention (14 daily, 8 weekly) and file lookup', (t) => {
    const out = runPhp(t, `
        // Point storage at the temporary folder by testing the pure helpers on file lists.
        $names = [];
        for ($d = 1; $d <= 20; $d++) { $names[] = sprintf('atiera_db-2026-11-%02d_020000.sql.gz.enc', $d); }
        echo json_encode([
            'pattern' => array_map(fn ($n) => (bool) preg_match(BACKUP_FILE_PATTERN, $n), ['atiera_db-2026-11-29_020000.sql.gz.enc', '../etc/passwd', 'atiera_db-2026-11-29_020000.sql.gz.enc.part', 'x.sql']),
            'time' => date('Y-m-d H:i:s', backup_file_time('atiera_db-2026-11-29_021530.sql.gz.enc')),
            'keep' => [BACKUP_KEEP_DAILY, BACKUP_KEEP_WEEKLY],
            'resolveBad' => (function () { try { backup_resolve('../../.env'); return 'ok'; } catch (RuntimeException $e) { return $e->getMessage(); } })(),
            'size' => [backup_size(512), backup_size(152560), backup_size(5 * 1048576)],
        ]);
    `);
    if (!out) return;
    assert.deepEqual(out.pattern, [true, false, false, false]);
    assert.equal(out.time, '2026-11-29 02:15:30');
    assert.deepEqual(out.keep, [14, 8]);
    assert.match(out.resolveBad, /Not a backup file name/);
    assert.deepEqual(out.size, ['512 bytes', '149 KB', '5 MB']);
});

test('retention keeps the newest 14 daily and 8 weekly copies and one weekly copy per week', (t) => {
    const dir = fs.mkdtempSync(path.join(os.tmpdir(), 'atiera-backup-root-'));
    t.after(() => fs.rmSync(dir, { recursive: true, force: true }));
    const result = spawnSync(php, ['-r', `
        define('APP_ROOT', getenv('HR_FAKE_ROOT')); // storage/backups inside a temporary folder
        require getenv('HR_TEST_ROOT') . '/app/Support/system/backup.php';
        backup_prepare_folders();
        for ($d = 1; $d <= 20; $d++) { touch(backup_dir(sprintf('daily/atiera_db-2026-11-%02d_020000.sql.gz.enc', $d))); }
        for ($w = 1; $w <= 10; $w++) { touch(backup_dir(sprintf('weekly/atiera_db-2026-%02d-02_020000.sql.gz.enc', $w))); }
        touch(backup_dir('daily/notes.txt'));
        $removed = backup_prune();
        $daily = array_column(backup_files('daily'), 'name');
        $weekly = array_column(backup_files('weekly'), 'name');
        // This week already has a weekly copy (made "today" below), so a second backup the same week adds none.
        $today = backup_dir('daily/atiera_db-' . date('Y-m-d') . '_020000.sql.gz.enc');
        touch($today);
        $first = backup_keep_weekly($today);
        $second = backup_keep_weekly($today);
        echo json_encode(['removed' => $removed, 'daily' => $daily, 'weekly' => $weekly, 'first' => $first, 'second' => $second,
            'notes' => is_file(backup_dir('daily/notes.txt')), 'newest' => backup_list()[0]['name']]);
    `], { encoding: 'utf8', env: { ...process.env, HR_TEST_ROOT: root, HR_FAKE_ROOT: dir } });
    if (result.error && result.error.code === 'ENOENT') return t.skip('PHP is not installed');
    assert.equal(result.status, 0, result.stderr || result.stdout);
    const out = JSON.parse(result.stdout);
    assert.equal(out.removed, 8);
    assert.equal(out.daily.length, 14);
    assert.equal(out.daily[0], 'atiera_db-2026-11-20_020000.sql.gz.enc', 'newest first');
    assert.equal(out.daily[13], 'atiera_db-2026-11-07_020000.sql.gz.enc', 'the oldest six are gone');
    assert.equal(out.weekly.length, 8);
    assert.equal(out.weekly[7], 'atiera_db-2026-03-02_020000.sql.gz.enc');
    assert.equal(out.first, true);
    assert.equal(out.second, false);
    assert.ok(out.notes, 'files that are not backups are never deleted');
});

test('backup health: never run, fresh and tested, failed, stale, untested', (t) => {
    const out = runPhp(t, `
        $now = strtotime('2026-11-29 12:00:00');
        $ok = ['ok' => true, 'at' => '2026-11-29T02:00:00+08:00', 'error' => null, 'problems' => []];
        $fresh = [['time' => strtotime('2026-11-29 02:00:00')]];
        $old = [['time' => strtotime('2026-11-26 02:00:00')]];
        $h = fn ($status, $files) => backup_health($status, $now, $files);
        echo json_encode([
            'never' => $h([], [])['state'],
            'good' => $h(['backup' => $ok, 'restore_test' => $ok], $fresh),
            'failed' => $h(['backup' => ['ok' => false, 'at' => '2026-11-29T02:00:00+08:00', 'error' => 'Disk full'], 'restore_test' => $ok], $old),
            'stale' => $h(['backup' => $ok, 'restore_test' => $ok], $old),
            'untested' => $h(['backup' => $ok], $fresh),
            'testFailed' => $h(['backup' => $ok, 'restore_test' => ['ok' => false, 'at' => '2026-11-29T02:01:00+08:00', 'error' => null, 'problems' => ['Table x has 1 rows; the backup has 2.']]], $fresh),
            'testOld' => $h(['backup' => $ok, 'restore_test' => ['ok' => true, 'at' => '2026-11-10T02:01:00+08:00']], $fresh),
        ]);
    `);
    if (!out) return;
    assert.equal(out.never, 'off');
    assert.equal(out.good.state, 'ok');
    assert.deepEqual(out.good.messages, []);
    assert.equal(out.failed.state, 'warning');
    assert.ok(out.failed.messages.some(m => m.includes('Disk full')));
    assert.ok(out.stale.messages.some(m => m.includes('more than a day and a half old')));
    assert.ok(out.untested.messages.some(m => m.includes('No restore test')));
    assert.ok(out.testFailed.messages.some(m => m.includes('Table x has 1 rows')));
    assert.ok(out.testOld.messages.some(m => m.includes('more than a week old')));
});

test('backups are kept out of git and the web, and the jobs only run from the command line', () => {
    assert.match(read('storage/.gitignore'), /^backups\/\*$/m);
    assert.match(read('.htaccess'), /storage/);
    for (const file of ['tools/cron/backup-database.php', 'tools/backup-restore.php']) {
        assert.match(read(file), /if \(PHP_SAPI !== 'cli'(?: && !defined\('APP_CRON_WEB_RUN'\))?\) \{\s*http_response_code\(404\);\s*exit;/, `${file} refuses web requests`);
    }
    const lib = read('app/Support/system/backup.php');
    assert.ok(lib.includes('Refusing to empty the live database'), 'the restore test can never empty atiera_db');
    assert.ok(lib.includes('START TRANSACTION WITH CONSISTENT SNAPSHOT'), 'one consistent copy without locking the site');
    const code = lib.replace(/\/\*[\s\S]*?\*\//g, '').replace(/\/\/[^\n]*/g, '');
    assert.ok(!/\b(exec|shell_exec|passthru|proc_open|system|popen)\s*\(/.test(code), 'no shell commands (blocked on shared hosting, and the password would show in the process list)');
});
