// jQuery DataTables everywhere: shared library, the automatic setup script and the server-side helper.
const assert = require('node:assert/strict');
const { execFileSync } = require('node:child_process');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');

const root = path.resolve(__dirname, '..');
const php = process.env.PHP_BINARY || (fs.existsSync('/Applications/XAMPP/xamppfiles/bin/php') ? '/Applications/XAMPP/xamppfiles/bin/php' : 'php');

function helper(code) {
    return JSON.parse(execFileSync(php, ['-r', `require getenv('HR_DT_ROOT') . '/app/Support/system/datatables.php'; ${code}`], {
        encoding: 'utf8', env: { ...process.env, HR_DT_ROOT: root }
    }));
}

function phpFiles(directory, found = []) {
    for (const entry of fs.readdirSync(directory, { withFileTypes: true })) {
        const full = path.join(directory, entry.name);
        if (entry.isDirectory()) {
            if (!/^(vendor|node_modules|uploads)$/.test(entry.name)) phpFiles(full, found);
        } else if (entry.name.endsWith('.php')) {
            found.push(full);
        }
    }
    return found;
}

const columns = `[['order' => 'l.created_at', 'search' => null], ['order' => 'u.username', 'search' => 'u.username'], ['order' => null, 'search' => 'l.page']]`;

test('a request can only sort by the columns the page lists, by number', () => {
    const request = helper(`echo json_encode(hr_dt_request(${columns}, 'l.created_at DESC', [
        'draw' => '7', 'start' => '20', 'length' => '25', 'search' => ['value' => '  ana  '],
        'order' => [['column' => '1', 'dir' => 'desc'], ['column' => '2', 'dir' => 'asc'], ['column' => '0; DROP TABLE users', 'dir' => 'asc'], ['column' => '9']],
    ]));`);
    assert.deepEqual(request, { draw: 7, start: 20, length: 25, search: 'ana', order: 'u.username DESC' });
});

test('without a usable order the page default applies, and the direction is only ASC or DESC', () => {
    const request = helper(`echo json_encode(hr_dt_request(${columns}, 'l.created_at DESC', ['order' => [['column' => '0', 'dir' => 'desc; --']]]));`);
    assert.equal(request.order, 'l.created_at ASC');
    const none = helper(`echo json_encode(hr_dt_request(${columns}, 'l.created_at DESC', []));`);
    assert.equal(none.order, 'l.created_at DESC');
    assert.equal(none.length, 10);
});

test('"All" and oversized pages are capped at what export needs', () => {
    for (const length of ['-1', '0', '999999']) {
        assert.equal(helper(`echo json_encode(hr_dt_request(${columns}, 'x', ['length' => '${length}']));`).length, 10001);
    }
    assert.equal(helper(`echo json_encode(hr_dt_request(${columns}, 'x', ['start' => '-40']));`).start, 0);
});

test('the search box matches every word in any searchable column, with LIKE wildcards escaped', () => {
    const result = helper(`$params = ['keep']; $sql = hr_dt_search_sql(${columns}, 'ana 50%_off', $params); echo json_encode([$sql, $params]);`);
    assert.equal(result[0], '(u.username LIKE ? OR l.page LIKE ?) AND (u.username LIKE ? OR l.page LIKE ?)');
    assert.deepEqual(result[1], ['keep', '%ana%', '%ana%', '%50\\%\\_off%', '%50\\%\\_off%']);
    assert.equal(helper(`$p = []; echo json_encode(hr_dt_search_sql(${columns}, '   ', $p));`), '');
});

test('jQuery and DataTables come from the shared vendored copies, never a CDN tag in a page', () => {
    for (const file of ['public/assets/vendor/jquery/jquery-3.7.1.min.js', 'public/assets/vendor/datatables/js/dataTables-2.3.8.min.js',
        'public/assets/vendor/datatables/css/dataTables-2.3.8.min.css', 'public/assets/js/datatables.js']) {
        assert.ok(fs.statSync(path.join(root, file)).size > 0, file);
    }
    const offenders = [...phpFiles(path.join(root, 'public')), ...phpFiles(path.join(root, 'resources'))]
        .filter(file => /code\.jquery\.com\/jquery|cdn\.datatables\.net/.test(fs.readFileSync(file, 'utf8')))
        .map(file => path.relative(root, file));
    assert.deepEqual(offenders, [], 'a second jQuery would replace the shared one and drop the DataTables plugin');
});

test('every server-side table is answered by its own page before any HTML', () => {
    // A page split into controller and view: the controller answers ?dt=1 before it loads the view.
    const controllers = phpFiles(path.join(root, 'app/Http/Controllers'));
    const sources = [];
    for (const file of phpFiles(path.join(root, 'public'))) {
        const source = fs.readFileSync(file, 'utf8');
        if (/data-dt-server=/.test(source)) {
            sources.push([file, source, source.indexOf('<!DOCTYPE html>')]);
        }
    }
    for (const view of phpFiles(path.join(root, 'resources/views'))) {
        if (!/data-dt-server=/.test(fs.readFileSync(view, 'utf8'))) {
            continue;
        }
        const include = `'/resources/views/${path.relative(path.join(root, 'resources/views'), view).split(path.sep).join('/')}'`;
        const controller = controllers.find(file => fs.readFileSync(file, 'utf8').includes(include));
        assert.ok(controller, `${path.relative(root, view)} is loaded by a controller`);
        const source = fs.readFileSync(controller, 'utf8');
        sources.push([controller, source, source.indexOf(include)]);
    }
    assert.ok(sources.length >= 4, 'audit trail, user log, attendance records and journal entries');
    for (const [file, source, page] of sources) {
        const answer = source.indexOf('hr_dt_requested()');
        assert.ok(answer > 0, `${path.relative(root, file)} answers ?dt=1`);
        assert.ok(answer < page, `${path.relative(root, file)} answers before printing the page`);
    }
});

test('the setup script keeps the rules that protect forms, grids and page-owned tables', () => {
    const script = fs.readFileSync(path.join(root, 'public/assets/js/datatables.js'), 'utf8');
    assert.match(script, /data-no-datatable/);
    assert.match(script, /destroy: true/, "a page's own init replaces the automatic one");
    assert.match(script, /order: \[\]/, "the server's order is kept until a column is clicked");
    assert.match(script, /closest\('form'\)/, 'tables inside one big form stay plain');
    assert.match(script, /hr:page-dispose/, 'tables are released when the page is left');
});
