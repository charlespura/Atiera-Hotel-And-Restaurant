// Ported from legacy/tests/unit: runs the browser script in public/assets/js in a small DOM stand-in.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');
const vm = require('node:vm');

const script = fs.readFileSync(path.join(__dirname, '../../public/assets/js/theme.js'), 'utf8');

class Events {
    constructor() { this.listeners = new Map(); }
    addEventListener(type, listener, options) {
        const list = this.listeners.get(type) || [];
        list.push({ listener, once: !!(options && options.once) });
        this.listeners.set(type, list);
    }
    dispatchEvent(event) {
        for (const entry of [...(this.listeners.get(event.type) || [])]) {
            entry.listener(event);
            if (entry.once) {
                this.listeners.set(event.type, this.listeners.get(event.type).filter(item => item !== entry));
            }
        }
        return true;
    }
}

class Element {
    constructor(tagName, attributes = {}) {
        this.tagName = tagName.toUpperCase();
        this.nodeType = 1;
        this.attributes = new Map(Object.entries(attributes));
        this.style = {};
        this.classes = new Set();
        this.classList = {
            toggle: (name, enabled) => enabled ? this.classes.add(name) : this.classes.delete(name),
            contains: name => this.classes.has(name)
        };
    }
    setAttribute(name, value) { this.attributes.set(name, value); }
    removeAttribute(name) { this.attributes.delete(name); }
    getAttribute(name) { return this.attributes.get(name) ?? null; }
    closest() { return this.control || null; }
}

function browser(options = {}) {
    const window = new Events();
    const document = new Events();
    const storage = new Map(Object.entries(options.storage || {}));
    const controls = [];
    const selections = [];
    const labels = [];
    const icons = [];
    const observers = [];
    let cookies = options.cookie || '';
    window.location = { origin: 'http://localhost', protocol: 'http:' };
    window.localStorage = {
        getItem(key) {
            if (options.blockedStorage) throw new Error('Storage disabled');
            return storage.get(key) ?? null;
        },
        setItem(key, value) {
            if (options.blockedStorage) throw new Error('Storage disabled');
            storage.set(key, value);
        }
    };
    const media = new Events();
    media.matches = !!options.prefersDark;
    window.matchMedia = () => media;
    window.CustomEvent = class {
        constructor(type, properties) { this.type = type; Object.assign(this, properties); }
    };
    window.MutationObserver = class {
        constructor(callback) { this.callback = callback; observers.push(this); }
        observe() { this.active = true; }
        disconnect() { this.active = false; }
    };
    document.documentElement = new Element('html', { lang: options.locale || 'en' });
    document.body = options.noBody ? null : new Element('body');
    document.readyState = options.noBody ? 'loading' : 'complete';
    document.querySelectorAll = selector => {
        if (selector === '[data-theme-select]') return selections;
        if (selector === '[data-theme-label]') return labels;
        if (selector === '[data-theme-icon]') return icons;
        if (selector.startsWith('[data-theme-picker')) return [];
        return controls;
    };
    Object.defineProperty(document, 'cookie', {
        get() { return cookies; },
        set(value) { cookies = value.split(';')[0]; }
    });
    const context = vm.createContext({ window, document });
    const run = () => vm.runInContext(script, context);
    run();
    return { window, document, storage, controls, selections, labels, icons, observers, media, run };
}

test('the appearance selector saves Light, Dark and System and can resume following the device', () => {
    const page = browser({ storage: { theme: 'dark' } });
    const select = new Element('select', { 'data-theme-select': '' });
    page.selections.push(select);
    page.window.HRTheme.refresh();
    assert.equal(select.value, 'dark');
    for (const value of ['light', 'dark', 'system']) {
        select.value = value;
        page.document.dispatchEvent({ type: 'change', target: select });
        assert.equal(page.window.HRTheme.preference(), value);
        assert.equal(page.storage.get('theme'), value);
        assert.equal(page.storage.get('app-shell-theme'), value);
        assert.equal(page.document.cookie, 'theme=' + value);
    }
    assert.equal(page.window.HRTheme.get(), 'light');
    page.media.matches = true;
    page.media.dispatchEvent({ type: 'change', matches: true });
    assert.equal(page.window.HRTheme.get(), 'dark');
    assert.equal(select.value, 'system');
    assert.equal(page.storage.get('theme'), 'system');
    page.window.HRTheme.set('light');
    page.media.dispatchEvent({ type: 'change', matches: true });
    assert.equal(page.window.HRTheme.get(), 'light');
});

test('saved System mode resolves before paint and survives reloads and disabled local storage', () => {
    for (const options of [
        { storage: { theme: 'system' } },
        { cookie: 'theme=system', blockedStorage: true },
    ]) {
        const page = browser({ ...options, prefersDark: true, noBody: true });
        assert.equal(page.window.HRTheme.get(), 'dark');
        assert.equal(page.document.documentElement.getAttribute('data-theme'), 'dark');
        assert.equal(page.window.HRTheme.preference(), 'system');
        page.media.matches = false;
        page.media.dispatchEvent({ type: 'change', matches: false });
        assert.equal(page.window.HRTheme.get(), 'light');
        assert.equal(page.document.cookie, 'theme=system');
    }
});

test('System selection synchronizes across tabs without being replaced by the resolved palette', () => {
    const page = browser({ storage: { theme: 'light', 'app-shell-theme': 'light' }, prefersDark: true });
    page.storage.set('theme', 'system');
    page.storage.set('app-shell-theme', 'system');
    page.window.dispatchEvent({ type: 'storage', key: 'theme', newValue: 'system' });
    assert.equal(page.window.HRTheme.get(), 'dark');
    assert.equal(page.window.HRTheme.preference(), 'system');
    assert.equal(page.document.cookie, 'theme=system');
    assert.equal(page.storage.get('theme'), 'system');
});

test('canonical preference wins; legacy and cookie preferences migrate safely', () => {
    const canonical = browser({ storage: { theme: 'light', 'app-shell-theme': 'dark' }, cookie: 'theme=dark' });
    assert.equal(canonical.window.HRTheme.get(), 'light');
    assert.equal(canonical.storage.get('app-shell-theme'), 'light');

    const legacy = browser({ storage: { 'app-shell-theme': 'dark' } });
    assert.equal(legacy.window.HRTheme.get(), 'dark');
    assert.equal(legacy.storage.get('theme'), 'dark');
    assert.equal(legacy.document.cookie, 'theme=dark');

    const cookie = browser({ storage: { theme: 'invalid' }, cookie: 'other=value; theme=dark' });
    assert.equal(cookie.window.HRTheme.get(), 'dark');
    assert.equal(cookie.storage.get('theme'), 'dark');

    const blocked = browser({ blockedStorage: true, cookie: 'theme=light' });
    assert.equal(blocked.window.HRTheme.toggle(), 'dark');
    assert.equal(blocked.document.body.getAttribute('data-theme'), 'dark');
});

test('an explicit choice overrides the operating system for compiled dark utilities', () => {
    const app = browser({ prefersDark: true, storage: { theme: 'light' } });
    assert.equal(app.document.documentElement.getAttribute('data-theme'), 'light');
    assert.ok(!app.document.documentElement.classList.contains('dark'));
    app.window.HRTheme.set('dark');
    assert.equal(app.document.documentElement.getAttribute('data-theme'), 'dark');
    assert.equal(app.document.body.getAttribute('data-theme'), 'dark');
    assert.ok(app.document.documentElement.classList.contains('dark'));
    app.window.HRTheme.set('light');
    app.media.dispatchEvent({ type: 'change', matches: true });
    assert.equal(app.document.documentElement.getAttribute('data-theme'), 'light');
    assert.ok(!app.document.documentElement.classList.contains('dark'));
});

test('head execution sets the root immediately and synchronizes the later body and controls', () => {
    const app = browser({ noBody: true, storage: { theme: 'dark' } });
    assert.equal(app.document.documentElement.getAttribute('data-theme'), 'dark');
    assert.ok(app.document.documentElement.classList.contains('dark'));

    const control = new Element('button', { 'data-theme-toggle': '' });
    const label = new Element('span', { 'data-theme-label': '' });
    const icon = new Element('span', { 'data-theme-icon': '' });
    app.controls.push(control);
    app.labels.push(label);
    app.icons.push(icon);
    app.document.body = new Element('body');
    app.observers[0].callback();
    assert.equal(app.observers[0].active, false);
    assert.equal(app.document.body.getAttribute('data-theme'), 'dark');
    assert.ok(app.document.body.classList.contains('dark'));
    assert.equal(control.getAttribute('aria-pressed'), 'true');
    assert.equal(label.textContent, 'Light mode');

    app.window.HRTheme.set('light');
    app.document.dispatchEvent({ type: 'DOMContentLoaded' });
    assert.equal(app.document.body.getAttribute('data-theme'), 'light');
    assert.equal(control.getAttribute('aria-label'), 'Switch to dark mode');
    assert.equal(icon.textContent, '☾');
    assert.ok(!app.document.body.classList.contains('dark'));
});

test('system changes are followed until an explicit user choice', () => {
    const app = browser({ prefersDark: true });
    assert.equal(app.window.HRTheme.get(), 'dark');
    assert.equal(app.storage.size, 0);
    app.media.matches = false;
    app.media.dispatchEvent({ type: 'change', matches: false });
    assert.equal(app.window.HRTheme.get(), 'light');
    assert.equal(app.storage.size, 0);
    app.window.HRTheme.set('dark');
    app.media.dispatchEvent({ type: 'change', matches: false });
    assert.equal(app.window.HRTheme.get(), 'dark');
    assert.equal(app.storage.get('theme'), 'dark');
});

test('SVG mode icons reflect visibility in attributes as well as properties', () => {
    const app = browser({ storage: { theme: 'light' } });
    const moon = new Element('svg', { 'data-theme-icon': 'moon' });
    const sun = new Element('svg', { 'data-theme-icon': 'sun', hidden: '' });
    app.icons.push(moon, sun);
    app.window.HRTheme.refresh();
    assert.equal(moon.getAttribute('hidden'), null);
    assert.equal(sun.getAttribute('hidden'), '');
    app.window.HRTheme.toggle();
    assert.equal(moon.getAttribute('hidden'), '');
    assert.equal(sun.getAttribute('hidden'), null);
    assert.equal(moon.hidden, true);
    assert.equal(sun.hidden, false);
    app.window.HRTheme.toggle();
    assert.equal(moon.getAttribute('hidden'), null);
    assert.equal(sun.getAttribute('hidden'), '');
});

test('repeated loading preserves one delegated handler and each click toggles once', () => {
    const app = browser({ storage: { theme: 'light' } });
    const control = new Element('button', { 'data-theme-toggle': '' });
    control.control = control;
    app.controls.push(control);
    app.run();
    app.run();
    assert.equal(app.document.listeners.get('click').length, 1);
    let prevented = 0;
    app.document.dispatchEvent({ type: 'click', target: control, preventDefault() { prevented++; } });
    assert.equal(prevented, 1);
    assert.equal(app.window.HRTheme.get(), 'dark');
    control.disabled = true;
    app.document.dispatchEvent({ type: 'click', target: control, preventDefault() { prevented++; } });
    assert.equal(prevented, 1);
    assert.equal(app.window.HRTheme.get(), 'dark');
    assert.equal(app.window.HRTheme.set('invalid'), 'dark');
});

test('full-page navigation restores the selected theme from persistent storage before the body exists', () => {
    const firstPage = browser({ prefersDark: false });
    firstPage.window.HRTheme.set('dark');
    const nextPage = browser({
        storage: Object.fromEntries(firstPage.storage),
        cookie: firstPage.document.cookie,
        prefersDark: false,
        noBody: true
    });
    assert.equal(nextPage.document.documentElement.getAttribute('data-theme'), 'dark');
    assert.ok(nextPage.document.documentElement.classList.contains('dark'));
    nextPage.document.body = new Element('body');
    nextPage.observers[0].callback();
    assert.equal(nextPage.document.body.getAttribute('data-theme'), 'dark');
    nextPage.window.HRTheme.set('light');
    const followingPage = browser({ storage: Object.fromEntries(nextPage.storage), prefersDark: true });
    assert.equal(followingPage.window.HRTheme.get(), 'light');
});

test('the cookie preserves full-page theme choices when local storage is unavailable', () => {
    const firstPage = browser({ blockedStorage: true, prefersDark: false });
    firstPage.window.HRTheme.set('dark');
    const nextPage = browser({ blockedStorage: true, cookie: firstPage.document.cookie });
    assert.equal(nextPage.window.HRTheme.get(), 'dark');
    nextPage.media.dispatchEvent({ type: 'change', matches: false });
    assert.equal(nextPage.window.HRTheme.get(), 'dark');
    assert.equal(nextPage.storage.size, 0);
});

test('native navigation clicks remain untouched and disabled theme controls do not toggle', () => {
    const page = browser({ storage: { theme: 'light' } });
    let prevented = 0;
    const click = target => page.document.dispatchEvent({
        type: 'click', target, preventDefault() { prevented++; }
    });
    click(new Element('a', { href: '/AtieraHotelAndRestaurant/shared/user/profile.php' }));
    assert.equal(prevented, 0);
    assert.equal(page.window.HRTheme.get(), 'light');

    const control = new Element('button', { 'data-theme-toggle': '', 'aria-disabled': 'true' });
    control.control = control;
    click(control);
    assert.equal(prevented, 0);
    assert.equal(page.window.HRTheme.get(), 'light');
    control.setAttribute('aria-disabled', 'false');
    control.disabled = true;
    click(control);
    assert.equal(prevented, 0);
    control.disabled = false;
    click(control);
    assert.equal(prevented, 1);
    assert.equal(page.window.HRTheme.get(), 'dark');
});

test('cross-tab updates and legacy themeChanged events converge without feedback loops', () => {
    const app = browser({ storage: { theme: 'light' } });
    let announced = 0;
    app.window.addEventListener('themeChanged', event => {
        announced++;
        if (event.detail.source === 'HRTheme') {
            app.window.dispatchEvent(new app.window.CustomEvent('themeChanged', {
                detail: { theme: event.detail.theme }
            }));
        }
    });
    app.storage.set('theme', 'dark');
    app.storage.set('app-shell-theme', 'dark');
    app.window.dispatchEvent({ type: 'storage', key: 'theme', newValue: 'dark' });
    assert.equal(app.window.HRTheme.get(), 'dark');
    assert.equal(app.storage.get('app-shell-theme'), 'dark');
    assert.equal(announced, 2);
    app.window.dispatchEvent(new app.window.CustomEvent('themeChanged', { detail: { theme: 'light' } }));
    assert.equal(app.window.HRTheme.get(), 'light');
    assert.equal(app.storage.get('theme'), 'light');
    assert.equal(announced, 5);
    app.window.HRTheme.set('light');
    assert.equal(announced, 5, 'setting the same explicit theme produces no extra event');
});

test('queued cross-tab events cannot overwrite a newer saved selection', () => {
    const app = browser({ storage: { theme: 'dark' } });
    app.storage.set('theme', 'light');
    app.storage.set('app-shell-theme', 'light');
    app.window.dispatchEvent({ type: 'storage', key: 'theme', newValue: 'dark' });
    assert.equal(app.window.HRTheme.get(), 'light');
    assert.equal(app.storage.get('theme'), 'light');
    assert.equal(app.storage.get('app-shell-theme'), 'light');
});

test('invalid saved and event themes are ignored while the operating system remains the default', () => {
    const page = browser({
        storage: { theme: 'invalid', 'app-shell-theme': 'invalid' },
        cookie: 'theme=invalid', prefersDark: true
    });
    assert.equal(page.window.HRTheme.get(), 'dark');
    assert.equal(page.window.HRTheme.set('invalid'), 'dark');
    page.window.dispatchEvent(new page.window.CustomEvent('themeChanged', { detail: { theme: 'invalid' } }));
    assert.equal(page.window.HRTheme.get(), 'dark');
    assert.equal(page.storage.get('theme'), 'invalid');
    page.media.dispatchEvent({ type: 'change', matches: false });
    assert.equal(page.window.HRTheme.get(), 'light');
});

test('Filipino theme controls remain Filipino after changing modes', () => {
    const page = browser({ locale: 'fil', storage: { theme: 'dark' } });
    const control = new Element('button', { 'data-theme-toggle': '' });
    const label = new Element('span', { 'data-theme-label': '' });
    page.controls.push(control);
    page.labels.push(label);
    page.window.HRTheme.refresh();
    assert.equal(label.textContent, 'Maliwanag');
    assert.equal(control.getAttribute('aria-label'), 'Lumipat sa maliwanag na tema');
    page.window.HRTheme.set('light');
    assert.equal(label.textContent, 'Madilim');
});
