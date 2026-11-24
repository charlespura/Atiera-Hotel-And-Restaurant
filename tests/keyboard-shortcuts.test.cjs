const assert = require('node:assert/strict');
const { execFileSync } = require('node:child_process');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const test = require('node:test');

const root = path.resolve(__dirname, '..');
const php = process.env.PHP_BINARY || (fs.existsSync('/Applications/XAMPP/xamppfiles/bin/php') ? '/Applications/XAMPP/xamppfiles/bin/php' : 'php');
const html = execFileSync(php, ['-r', `$_SERVER['HTTP_USER_AGENT']='Mac'; $_SERVER['SCRIPT_NAME']='/AtieraHotelAndRestaurant/employee/employee.php'; $_SESSION=['user_role'=>'Admin']; require $argv[1]; renderShortcutsModal();`, path.join(root, 'resources/views/partials/keyboard-shortcuts.php')], { encoding: 'utf8' });
const script = [...html.matchAll(/<script>([\s\S]*?)<\/script>/g)].map(match => match[1]).find(code => code.includes('function openShortcutsModal'));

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
    const modal = { style: { display: 'none' } };
    const document = {
        activeElement: node('body'), body: { style: {} },
        getElementById: id => id === 'shortcutsModal' ? modal : null,
        addEventListener: (type, callback) => { if (type === 'keydown') keydown = callback; },
    };
    const routes = [];
    const window = { HRNavigation: { navigate: url => routes.push(url) }, location: {} };
    vm.runInNewContext(script, { document, window });
    return {
        document, modal, routes,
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
        for (const keys of [{}, {}, { key: 'd', shiftKey: false, metaKey: true }, { key: 'F1', shiftKey: false }]) {
            const event = page.key(keys);
            assert.equal(event.defaultPrevented, false, 'Typing must keep its normal browser behavior.');
            assert.equal(page.modal.style.display, 'none');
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
    assert.equal(page.modal.style.display, 'none');
});

test('help and navigation shortcuts still work outside editors and ignore composition or handled events', () => {
    for (const keys of [{ isComposing: true }, { keyCode: 229 }, { repeat: true }, { defaultPrevented: true }]) {
        const page = browser(); page.key(keys); assert.equal(page.modal.style.display, 'none');
    }
    for (const keys of [{}, { key: 'F1', shiftKey: false }]) {
        const page = browser(); assert.equal(page.key(keys).defaultPrevented, true); assert.equal(page.modal.style.display, 'block');
    }
    const page = browser();
    assert.equal(page.key({ key: 'd', shiftKey: false, metaKey: true }).defaultPrevented, true);
    assert.equal(page.routes.length, 1);
    assert.match(page.routes[0], /dashboard\.php/);
});
