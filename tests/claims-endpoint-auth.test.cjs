const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');

const root = path.resolve(__dirname, '..');
// A page under public/ is read with its controller, services and views (tests/support/page-source.cjs).
const { readSource: read } = require('./support/page-source.cjs');

test('claims JSON endpoints refuse signed-out callers and check permissions before any query', () => {
    const rules = read('app/Support/system/page-access.php');
    assert.ok(!fs.existsSync(path.join(root, 'public/hr3/claims/search_employee.php')), 'the unused employee search is removed');
    assert.doesNotMatch(rules, /claims\/search_employee\.php/);
    assert.match(rules, /'hr3\/claims\/claims-summary\.php' => \['claims\.approve', 'department'\]/);
    for (const file of ['public/hr3/claims/claims-summary.php']) {
        const page = read(file);
        const firstQuery = page.search(/hr_(all|one|val|exec)\(/);
        for (const guard of ['hr_enforce_page_access();', "if (empty($_SESSION['user_id'])) {", 'http_response_code(401);']) {
            assert.ok(page.indexOf(guard) > 0 && page.indexOf(guard) < firstQuery, `${file}: ${guard} before the first query`);
        }
    }
    const summary = read('public/hr3/claims/claims-summary.php');
    assert.match(summary, /\$_SERVER\['REQUEST_METHOD'\] !== 'GET' && hr_scope\('claims\.approve'\) !== 'all'/,
        'only company-wide claim approvers may change budgets');
});
