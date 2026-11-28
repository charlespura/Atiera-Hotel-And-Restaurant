const assert = require('node:assert/strict');
const { spawnSync } = require('node:child_process');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');

const root = path.resolve(__dirname, '..');
const xamppPhp = '/Applications/XAMPP/xamppfiles/bin/php';
const php = process.env.PHP_BINARY || (fs.existsSync(xamppPhp) ? xamppPhp : 'php');

function runExport(t, code) {
    const script = `require ${JSON.stringify(path.join(root, 'app/Support/export.php'))};\n${code}`;
    const result = spawnSync(php, ['-r', script], { encoding: 'utf8' });
    if (result.error?.code === 'ENOENT') {
        t.skip('PHP is unavailable.');
        return null;
    }
    assert.equal(result.status, 0, result.stderr || result.stdout);
    return JSON.parse(result.stdout);
}

test('every report has a valid protection level and its pages exist', (t) => {
    const reports = runExport(t, 'echo json_encode(["reports" => hr_export_reports(), "levels" => array_keys(HR_EXPORT_LEVELS)]);');
    if (!reports) return;
    const pages = new Set();
    for (const [key, [label, module, level, list]] of Object.entries(reports.reports)) {
        assert.ok(label, key);
        assert.ok(['HR1', 'HR2', 'HR3', 'HR4', 'ESS', 'ADM', 'CORE1', 'CORE2', 'LOG1', 'LOG2', 'FIN', 'SYS'].includes(module), key);
        assert.ok(reports.levels.includes(level), `${key}: ${level}`);
        for (const page of list) {
            assert.ok(fs.existsSync(path.join(root, 'public', page)), `${key}: public/${page} is missing`);
            assert.ok(!pages.has(page), `${page} is listed under two reports`);
            pages.add(page);
        }
    }
    // Payroll, salaries and the audit trail ask the person to confirm who they are.
    for (const key of ['payroll', 'compensation', 'audit_trail']) assert.equal(reports.reports[key][2], 'confirm', key);
});

test('one-time passwords and export IDs are random, readable and grouped', (t) => {
    const values = runExport(t, 'echo json_encode([hr_export_random(12, true), hr_export_random(12, true), hr_export_random(4)]);');
    if (!values) return;
    assert.match(values[0], /^[A-HJ-KM-NP-Z2-9]{4}-[A-HJ-KM-NP-Z2-9]{4}-[A-HJ-KM-NP-Z2-9]{4}$/);
    assert.notEqual(values[0], values[1]);
    assert.match(values[2], /^[A-HJ-KM-NP-Z2-9]{4}$/);
    assert.doesNotMatch(values.join(''), /[01ILO]/);
});

test('spreadsheet cells never start a formula', (t) => {
    const cells = runExport(t, `echo json_encode(array_map('hr_export_safe_cell', ['=HYPERLINK("x")', '+1+2', '@SUM(A1)', '-5', '-cmd', 'Normal']));`);
    if (!cells) return;
    assert.deepEqual(cells, [`'=HYPERLINK("x")`, "'+1+2", "'@SUM(A1)", '-5', "'-cmd", 'Normal']);
});

test('pages get export buttons through the shared header and assets', () => {
    const assets = fs.readFileSync(path.join(root, 'config/assets.php'), 'utf8');
    assert.match(assets, /assets\/js\/table-export\.js/);
    const header = fs.readFileSync(path.join(root, 'resources/views/layouts/header.php'), 'utf8');
    assert.match(header, /id="hr-export-config"/);
    const endpoint = fs.readFileSync(path.join(root, 'public/include/exportTable.php'), 'utf8');
    assert.match(endpoint, /hash_equals\(\$_SESSION\['hr_csrf'\]/, 'the export endpoint checks the form token');
    assert.match(endpoint, /hr_export_report_for_page/, 'only listed pages can be exported');
});

test('no report uses the old fixed shared passwords anymore', () => {
    const offenders = [];
    const walk = (directory) => {
        for (const entry of fs.readdirSync(directory, { withFileTypes: true })) {
            const full = path.join(directory, entry.name);
            if (entry.isDirectory()) {
                if (!/^(vendor|node_modules|assets|uploads)$/.test(entry.name)) walk(full);
            } else if (entry.name.endsWith('.php') && /FROM\s+report_passwords/i.test(fs.readFileSync(full, 'utf8'))) {
                offenders.push(path.relative(root, full));
            }
        }
    };
    walk(path.join(root, 'public'));
    walk(path.join(root, 'app'));
    assert.deepEqual(offenders, []);
});

test('Timesheet keeps its summary report next to the table export, for Admins and Managers', () => {
    const page = fs.readFileSync(path.join(root, 'public/timesheet/timesheet.php'), 'utf8');
    assert.match(page, /hr_export_begin\('timesheet_report'/, 'the report is protected like every other export');
    const links = page.slice(page.indexOf('<?php if (in_array($role, [\'Admin\', \'Manager\'])): ?>\n            <!-- Timesheet report'));
    assert.ok(links.length > 0, 'the report links are only for Admins and Managers');
    for (const format of ['pdf', 'excel', 'csv']) {
        assert.match(links.slice(0, 1200), new RegExp(`'${format}' => \\[`), `${format} report link`);
    }
    assert.match(links.slice(0, 1200), /http_build_query\(array_merge\(\$_GET, \['export' => \$format\]\)\)/, 'the report keeps the current filters');
});
