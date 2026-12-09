const assert = require('node:assert/strict');
const { execFileSync } = require('node:child_process');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const test = require('node:test');

const root = path.resolve(__dirname, '../..');
const php = process.env.PHP_BINARY || (fs.existsSync('/Applications/XAMPP/xamppfiles/bin/php') ? '/Applications/XAMPP/xamppfiles/bin/php' : 'php');
const html = execFileSync(php, ['-r', `$_SERVER['SCRIPT_NAME']='/AtieraHotelAndRestaurant/shared/employee/employee.php'; $_SESSION=['user_role'=>'Admin']; require $argv[1];
    $GLOBALS['APP_SIDEBAR_SECTIONS'] = ['HR3 · Operations' => [['title' => 'Shift & Schedule', 'url' => '/AtieraHotelAndRestaurant/hr3/shift/assign-shift.php'], ['title' => 'Time & Attendance', 'url' => '/AtieraHotelAndRestaurant/hr3/time-attendance/time.php']],
        'FIN · Financials' => [['title' => 'General Ledger', 'url' => '/AtieraHotelAndRestaurant/fin/financials/ledger.php']]];
    renderShortcutsModal();`, path.join(root, 'resources/views/partials/keyboard-shortcuts.php')], { encoding: 'utf8' });
const script = [...html.matchAll(/<script>([\s\S]*?)<\/script>/g)].map(match => match[1]).find(code => code.includes('function openShortcutsModal'));
const shortcutsData = html.match(/data-shortcuts="([^"]*)"/)[1].replace(/&quot;/g, '"').replace(/&#039;/g, "'").replace(/&lt;/g, '<').replace(/&gt;/g, '>').replace(/&amp;/g, '&');

function node(tag, { parent = null, role = '', editable = false } = {}) {
    const current = { tag, parent, role, isContentEditable: editable || !!parent?.isContentEditable };
    current.closest = () => {
        for (let item = current; item; item = item.parent) {
            if (['input', 'textarea', 'select'].includes(item.tag) || ['textbox', 'combobox'].includes(item.role)) return item;
        }
        return null;
    };
    return current;
}

function browser() {
    let keydown;
    const timers = [];
    const modal = { hidden: true, classList: { add() {}, remove() {} }, querySelectorAll: () => [], querySelector: () => null, getAttribute: name => name === 'data-shortcuts' ? shortcutsData : null };
    const document = {
        activeElement: node('body'), body: { style: {} },
        getElementById: id => id === 'shortcutsModal' ? modal : null,
        addEventListener: (type, callback) => { if (type === 'keydown') keydown = callback; },
    };
    const routes = [];
    const window = {
        HRNavigation: { navigate: url => routes.push(url) }, location: {},
        setTimeout: callback => timers.push(callback), clearTimeout: () => {},
    };
    vm.runInNewContext(script, { document, window });
    return {
        document, modal, routes, timers,
        key(properties = {}) {
            const event = { key: '?', shiftKey: true, target: document.activeElement, defaultPrevented: false,
                preventDefault() { this.defaultPrevented = true; }, ...properties };
            keydown(event);
            return event;
        },
    };
}

test('typing question marks and modifier keys in text controls never opens shortcuts or navigates', () => {
    for (const control of [node('input'), node('textarea'), node('select'), node('span', { parent: node('div', { editable: true }) }), node('span', { parent: node('div', { role: 'textbox' }) }), node('input', { role: 'combobox' })]) {
        const page = browser(); page.document.activeElement = control;
        for (const keys of [{}, {}, { key: 'g', shiftKey: false }, { key: 'd', shiftKey: false }]) {
            const event = page.key(keys);
            assert.equal(event.defaultPrevented, false, 'Typing must keep its normal browser behavior.');
            assert.equal(page.modal.hidden, true);
            assert.deepEqual(page.routes, []);
        }
    }
});

test('editor targets, focused controls and shadow editor paths suppress global shortcuts', () => {
    const page = browser();
    assert.equal(page.key({ target: node('input') }).defaultPrevented, false);
    assert.equal(page.key({ target: node('div'), composedPath: () => [node('input'), node('div')] }).defaultPrevented, false);
    page.document.activeElement = node('textarea');
    assert.equal(page.key({ target: node('body') }).defaultPrevented, false);
    assert.equal(page.modal.hidden, true);
});

test('help and navigation shortcuts still work outside editors and ignore composition or handled events', () => {
    for (const keys of [{ isComposing: true }, { keyCode: 229 }, { repeat: true }, { defaultPrevented: true }]) {
        const page = browser(); page.key(keys); assert.equal(page.modal.hidden, true);
    }
    const help = browser(); assert.equal(help.key().defaultPrevented, true); assert.equal(help.modal.hidden, false);

    const jump = browser();
    assert.equal(jump.key({ key: 'g', shiftKey: false }).defaultPrevented, true);
    assert.equal(jump.key({ key: 'd', shiftKey: false }).defaultPrevented, true);
    assert.equal(jump.routes.length, 1);
    assert.match(jump.routes[0], /dashboard\.php/);
});

test('G, a department key and a number open that page; no number opens the first page', () => {
    const page = browser();
    page.key({ key: 'g', shiftKey: false }); page.key({ key: '3', shiftKey: false }); page.key({ key: '2', shiftKey: false });
    assert.deepEqual(page.routes, ['/AtieraHotelAndRestaurant/hr3/time-attendance/time.php']);

    const wait = browser();
    wait.key({ key: 'g', shiftKey: false }); wait.key({ key: 'f', shiftKey: false });
    assert.deepEqual(wait.routes, []);
    wait.timers.at(-1)();
    assert.deepEqual(wait.routes, ['/AtieraHotelAndRestaurant/fin/financials/ledger.php']);

    const unknown = browser();
    unknown.key({ key: 'g', shiftKey: false }); unknown.key({ key: 'x', shiftKey: false }); unknown.key({ key: '3', shiftKey: false });
    assert.deepEqual(unknown.routes, [], 'An unknown key cancels the shortcut.');

    const browserKeys = browser();
    assert.equal(browserKeys.key({ key: 'd', shiftKey: false, metaKey: true }).defaultPrevented, false, 'Browser shortcuts stay with the browser.');
});
