const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { spawnSync } = require('node:child_process');
const test = require('node:test');
const vm = require('node:vm');

const script = fs.readFileSync(path.join(__dirname, '../public/assets/js/employee-sync.js'), 'utf8');

function browser(options = {}) {
    let now = 1700000000000;
    const intervals = new Map();
    const timeouts = new Map();
    const storage = new Map(Object.entries(options.storage || {}));
    const dialogs = [];
    const requests = [];
    const elements = {};
    let iconsCreated = 0;
    for (const id of ['syncEmployeeBtn', 'syncBtnText', 'syncProgress', 'employeeSyncStatus']) {
        elements[id] = {
            dataset: {}, style: {}, listeners: new Map(), attributes: {},
            addEventListener(type, callback) { this.listeners.set(type, callback); },
            setAttribute(key, value) { this.attributes[key] = value; }
        };
    }
    elements.syncEmployeeBtn.dataset.syncUrl = 'syncEmployee.php';
    const window = {
        localStorage: {
            getItem(key) {
                if (options.blockedStorage) throw new Error('Storage disabled');
                return storage.get(key) || null;
            },
            setItem(key, value) {
                if (options.blockedStorage) throw new Error('Storage disabled');
                storage.set(key, value);
            }
        },
        setInterval(callback) { intervals.set(1, callback); return 1; },
        clearInterval(id) { intervals.delete(id); },
        setTimeout(callback) { timeouts.set(1, callback); return 1; },
        clearTimeout(id) { timeouts.delete(id); },
        addEventListener() {},
        lucide: { createIcons() { iconsCreated++; } },
        Swal: { async fire(config) { dialogs.push(config); return { isConfirmed: true }; } },
        fetch(url, config) {
            requests.push({ url, config });
            return options.fetch ? options.fetch(url, config) : Promise.resolve({
                ok: true, status: 200,
                json: async () => ({ success: true, message: 'Employee sync completed. 1 imported.' })
            });
        }
    };
    class ClockDate extends Date {
        static now() { return now; }
    }
    const document = { getElementById: id => elements[id] || null };
    const context = vm.createContext({ window, document, AbortController, Date: ClockDate });
    const run = () => vm.runInContext(script, context);
    run();
    return {
        elements, requests, dialogs, storage, intervals, timeouts, run,
        tick(seconds = 1) { now += seconds * 1000; for (const callback of intervals.values()) callback(); },
        click() { return elements.syncEmployeeBtn.listeners.get('click')(); },
        get iconsCreated() { return iconsCreated; }
    };
}

const settle = () => new Promise(resolve => setImmediate(resolve));

test('employee countdown persists its deadline without recreating icons or fetching every second', () => {
    const app = browser();
    app.tick(1);
    assert.equal(app.elements.syncBtnText.textContent, 'Sync Employees in 59s');
    assert.equal(app.requests.length, 0);
    assert.equal(app.iconsCreated, 0);
    assert.equal(Date.parse(app.storage.get('nextEmployeeSync')), 1700000060000);
    app.run();
    assert.equal(app.intervals.size, 1, 'repeated script loading must not add another timer');
});

test('automatic upstream failures show inline status, never success dialogs, and retry after 60 seconds', async () => {
    const app = browser({ fetch: async () => ({
        ok: false, status: 502,
        json: async () => ({ success: false, message: 'Employee source is unavailable. Please try again later.' })
    }) });
    app.tick(60);
    await settle();
    assert.equal(app.requests.length, 1);
    assert.match(app.elements.employeeSyncStatus.textContent, /unavailable/);
    assert.match(app.elements.employeeSyncStatus.title, /Employee source is unavailable/);
    assert.equal(app.dialogs.length, 0);
    assert.equal(app.elements.syncBtnText.textContent, 'Sync Employees in 60s');
    assert.equal(app.elements.syncEmployeeBtn.disabled, false);
    app.tick(59);
    assert.equal(app.requests.length, 1);
    app.tick(1);
    await settle();
    assert.equal(app.requests.length, 2);
});

test('pending syncs are not overlapped by the countdown or manual clicks', async () => {
    let finish;
    const app = browser({ fetch: () => new Promise(resolve => { finish = resolve; }) });
    app.tick(60);
    app.tick(120);
    await app.click();
    assert.equal(app.requests.length, 1);
    assert.equal(app.elements.syncBtnText.textContent, 'Syncing employees…');
    assert.equal(app.elements.syncEmployeeBtn.disabled, true);
    finish({ ok: true, status: 200, json: async () => ({ success: true, message: 'No new employees.' }) });
    await settle();
    assert.equal(app.elements.syncEmployeeBtn.disabled, false);
    assert.equal(app.elements.syncBtnText.textContent, 'Sync Employees in 60s');
});

test('manual sync requires true JSON success and renders source messages as dialog text', async () => {
    const app = browser({ fetch: async () => ({
        ok: true, status: 200,
        json: async () => ({ success: false, message: '<strong>Source unavailable</strong>' })
    }) });
    await app.click();
    assert.equal(app.dialogs.length, 2);
    assert.equal(app.dialogs[1].icon, 'error');
    assert.equal(app.dialogs[1].text, '<strong>Source unavailable</strong>');
    assert.equal(app.dialogs[1].html, undefined);
    assert.equal(app.requests[0].config.credentials, 'same-origin');
});

test('unexpected HTML responses and network failures leave an honest inline status', async () => {
    for (const fetch of [
        async () => ({ ok: true, status: 200, json: async () => { throw new SyntaxError('HTML'); } }),
        async () => { throw new TypeError('Network unavailable'); }
    ]) {
        const app = browser({ fetch });
        app.tick(60);
        await settle();
        assert.match(app.elements.employeeSyncStatus.textContent, /unavailable/);
        assert.equal(app.dialogs.length, 0);
        assert.equal(app.elements.syncEmployeeBtn.disabled, false);
    }
});

test('expired sessions stop repeated requests and blocked storage preserves the countdown', async () => {
    const app = browser({ blockedStorage: true, fetch: async () => ({
        ok: false, status: 401,
        json: async () => ({ success: false, message: 'Your session has expired. Please sign in again.' })
    }) });
    app.tick(60);
    await settle();
    app.tick(120);
    assert.equal(app.requests.length, 1);
    assert.equal(app.elements.syncEmployeeBtn.disabled, true);
    assert.match(app.elements.employeeSyncStatus.textContent, /Sign in again/);
});

test('manual successful sync shows the server summary and resets the timer', async () => {
    const app = browser();
    await app.click();
    assert.equal(app.dialogs[1].icon, 'success');
    assert.match(app.dialogs[1].text, /1 imported/);
    assert.equal(app.elements.syncBtnText.textContent, 'Sync Employees in 60s');
});

test('PHP feed validation handles offline failures without warnings or database access', () => {
    const xampp = '/Applications/XAMPP/bin/php';
    const php = process.env.PHP_BINARY || (fs.existsSync(xampp) ? xampp : 'php');
    const result = spawnSync(php, [path.join(__dirname, 'employee-sync-offline.php')], { encoding: 'utf8' });
    assert.equal(result.status, 0, result.stderr || result.stdout);
    assert.equal(result.stderr, '');
    assert.match(result.stdout, /Offline employee feed checks passed/);
});
