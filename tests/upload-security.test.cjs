// Upload hardening fixtures: active PDF content, DOCX macros and EXIF GPS are handled by the shared PHP checks.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const { spawnSync } = require('node:child_process');
const test = require('node:test');

const root = path.resolve(__dirname, '..');
const xampp = '/Applications/XAMPP/bin/php';
const php = process.env.PHP_BINARY || (fs.existsSync(xampp) ? xampp : 'php');

function runPhp(t, dir, code) {
    const result = spawnSync(php, ['-r', `
        define('APP_ROOT', getenv('HR_TEST_ROOT'));
        require APP_ROOT . '/bootstrap/paths.php';
        require APP_ROOT . '/app/Support/system/hr.php';
        ${code}
    `], { encoding: 'utf8', env: { ...process.env, HR_TEST_ROOT: root, HR_TEST_DIR: dir } });
    if (result.error && result.error.code === 'ENOENT') {
        t.skip('PHP is not installed');
        return null;
    }
    assert.equal(result.status, 0, result.stderr || result.stdout);
    return JSON.parse(result.stdout);
}

function crc32(buf) {
    let crc = 0xffffffff;
    for (const byte of buf) {
        crc ^= byte;
        for (let bit = 0; bit < 8; bit++) crc = (crc >>> 1) ^ ((crc & 1) ? 0xedb88320 : 0);
    }
    return (crc ^ 0xffffffff) >>> 0;
}

function storedZip(files) {
    const local = [], central = [];
    let offset = 0;
    for (const [fileName, content] of Object.entries(files)) {
        const name = Buffer.from(fileName), data = Buffer.from(content), crc = crc32(data);
        const header = Buffer.alloc(30);
        header.writeUInt32LE(0x04034b50, 0); header.writeUInt16LE(20, 4); header.writeUInt32LE(crc, 14);
        header.writeUInt32LE(data.length, 18); header.writeUInt32LE(data.length, 22); header.writeUInt16LE(name.length, 26);
        local.push(header, name, data);
        const entry = Buffer.alloc(46);
        entry.writeUInt32LE(0x02014b50, 0); entry.writeUInt16LE(20, 4); entry.writeUInt16LE(20, 6);
        entry.writeUInt32LE(crc, 16); entry.writeUInt32LE(data.length, 20); entry.writeUInt32LE(data.length, 24);
        entry.writeUInt16LE(name.length, 28); entry.writeUInt32LE(offset, 42);
        central.push(entry, name);
        offset += header.length + name.length + data.length;
    }
    const directory = Buffer.concat(central), end = Buffer.alloc(22);
    end.writeUInt32LE(0x06054b50, 0); end.writeUInt16LE(Object.keys(files).length, 8); end.writeUInt16LE(Object.keys(files).length, 10);
    end.writeUInt32LE(directory.length, 12); end.writeUInt32LE(offset, 16);
    return Buffer.concat([...local, directory, end]);
}

function tempDir(t) {
    const dir = fs.mkdtempSync(path.join(os.tmpdir(), 'atiera-upload-security-'));
    t.after(() => fs.rmSync(dir, { recursive: true, force: true }));
    return dir;
}

test('PDF JavaScript and hidden attachments are rejected', (t) => {
    const dir = tempDir(t);
    fs.writeFileSync(path.join(dir, 'active.pdf'), '%PDF-1.7\n1 0 obj << /JavaScript (app.alert) /OpenAction 2 0 R >> endobj\n%%EOF');
    const out = runPhp(t, dir, `
        try { hr_validate_uploaded_pdf(getenv('HR_TEST_DIR') . '/active.pdf'); $result = ['accepted' => true]; }
        catch (RuntimeException $e) { $result = ['accepted' => false, 'message' => $e->getMessage()]; }
        echo json_encode($result);
    `);
    if (!out) return;
    assert.equal(out.accepted, false);
    assert.match(out.message, /scripts or hidden files/);
});

test('a DOCX containing a VBA macro is rejected', (t) => {
    const dir = tempDir(t);
    fs.writeFileSync(path.join(dir, 'macro.docx'), storedZip({
        '[Content_Types].xml': '<Types></Types>',
        'word/document.xml': '<w:document></w:document>',
        'word/vbaProject.bin': 'fake macro payload',
    }));
    const out = runPhp(t, dir, `
        if (!class_exists(ZipArchive::class)) { echo json_encode(['skipped' => 'PHP ZIP is not installed']); exit; }
        try { hr_validate_uploaded_docx(getenv('HR_TEST_DIR') . '/macro.docx'); $result = ['accepted' => true]; }
        catch (RuntimeException $e) { $result = ['accepted' => false, 'message' => $e->getMessage()]; }
        echo json_encode($result);
    `);
    if (!out) return;
    if (out.skipped) return t.skip(out.skipped);
    assert.equal(out.accepted, false);
    assert.match(out.message, /Macro-enabled/);
});

test('a JPG with EXIF GPS data is re-encoded without the GPS block', (t) => {
    const dir = tempDir(t);
    const out = runPhp(t, dir, `
        if (!function_exists('imagecreatetruecolor') || !function_exists('exif_read_data')) {
            echo json_encode(['skipped' => 'PHP GD and EXIF extensions are required']); exit;
        }
        $path = getenv('HR_TEST_DIR') . '/gps.jpg';
        $image = imagecreatetruecolor(8, 8);
        $color = imagecolorallocate($image, 20, 80, 140);
        imagefill($image, 0, 0, $color);
        imagejpeg($image, $path, 90);
        imagedestroy($image);
        // EXIF IFD0 points to a minimal GPSVersionID entry.
        $tiff = 'II' . pack('v', 42) . pack('V', 8) . pack('v', 1)
            . pack('v', 0x8825) . pack('v', 4) . pack('V', 1) . pack('V', 26)
            . pack('V', 0) . pack('v', 1) . pack('v', 0) . pack('v', 1) . pack('V', 4)
            . pack('C4', 2, 3, 0, 0) . pack('V', 0);
        $payload = "Exif\\0\\0" . $tiff;
        $segment = "\\xff\\xe1" . pack('n', strlen($payload) + 2) . $payload;
        $jpeg = file_get_contents($path);
        file_put_contents($path, substr($jpeg, 0, 2) . $segment . substr($jpeg, 2));
        $before = exif_read_data($path, 'GPS', true);
        hr_normalize_uploaded_image($path, 'jpg');
        $after = exif_read_data($path, 'GPS', true);
        echo json_encode(['hadGps' => isset($before['GPS']), 'hasGpsAfter' => isset($after['GPS']), 'hasExifAfter' => strpos(file_get_contents($path), "Exif\\0\\0") !== false]);
    `);
    if (!out) return;
    if (out.skipped) return t.skip(out.skipped);
    assert.equal(out.hadGps, true, 'the fixture really has an EXIF GPS directory');
    assert.equal(out.hasGpsAfter, false);
    assert.equal(out.hasExifAfter, false, 're-encoding drops the original EXIF segment');
});

test('legacy .doc files are refused, DOCX and careers uploads have bounded totals', () => {
    const hr = fs.readFileSync(path.join(root, 'app/Support/system/hr.php'), 'utf8');
    const careers = fs.readFileSync(path.join(root, 'app/Hr1/Recruitment/careers.php'), 'utf8');
    assert.match(hr, /Legacy \.doc files are not accepted/);
    assert.match(hr, /\$zip->numFiles > 500/);
    assert.match(hr, /50 \* 1048576/);
    assert.match(careers, /CAREERS_DOC_TYPES = \['pdf', 'docx'\]/);
    assert.match(careers, /careers_upload', 20, 3600/);
    assert.match(careers, /30 \* 1048576/);
});
