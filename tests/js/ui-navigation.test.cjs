// Ported from legacy/tests/unit: runs the browser script in public/assets/js in a small DOM stand-in.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');
const vm = require('node:vm');

const script = fs.readFileSync(path.join(__dirname, '../../public/assets/js/ui.js'), 'utf8');

class Events {
    constructor() { this.listeners = new Map(); }
    addEventListener(type, listener, options) {
        const listeners = this.listeners.get(type) || [];
        listeners.push({ listener, once: !!(options && options.once) });
        this.listeners.set(type, listeners);
    }
    dispatchEvent(event) {
        event.target ||= this;
        event.currentTarget = this;
        for (const entry of [...(this.listeners.get(event.type) || [])]) {
            entry.listener.call(this, event);
            if (entry.once) {
                this.listeners.set(event.type, this.listeners.get(event.type).filter(item => item !== entry));
            }
        }
        if (!event.propagationStopped && this.parentNode) this.parentNode.dispatchEvent(event);
        return !event.defaultPrevented;
    }
}

// A small DOM tree keeps these tests independent of a browser and external packages.
// Selectors are evaluated against ancestors and descendants, so an accidental
// document-wide query can still affect the wrong sidebar or module navigation.
function matches(element, selector) {
    return selector.split(',').some(option => {
        const parts = option.trim().replace(/:scope\s*>?\s*/g, '').split(/\s+/);
        let current = element;
        const simple = (node, part) => {
            if (!node || !node.tagName) return false;
            const tag = part.match(/^[a-z][\w-]*/i);
            if (tag && node.tagName.toLowerCase() !== tag[0].toLowerCase()) return false;
            for (const match of part.matchAll(/#([\w-]+)/g)) {
                if (node.id !== match[1]) return false;
            }
            for (const match of part.matchAll(/\.([\w-]+)/g)) {
                if (!node.classList.contains(match[1])) return false;
            }
            for (const match of part.matchAll(/\[([\w-]+)(?:=["']?([^\]"']*)["']?)?\]/g)) {
                if (!node.hasAttribute(match[1])) return false;
                if (match[2] !== undefined && node.getAttribute(match[1]) !== match[2]) return false;
            }
            return true;
        };
        if (!simple(current, parts.pop())) return false;
        while (parts.length) {
            const part = parts.pop();
            current = current.parentNode;
            while (current && !simple(current, part)) current = current.parentNode;
            if (!current) return false;
        }
        return true;
    });
}

class Element extends Events {
    constructor(document, tagName, attributes = {}) {
        super();
        this.ownerDocument = document;
        this.nodeType = 1;
        this.tagName = tagName.toUpperCase();
        this.attributes = new Map(Object.entries(attributes));
        this.dataset = {};
        this.style = {};
        this.children = [];
        this.hidden = false;
        this.disabled = false;
        const classes = new Set((attributes.class || '').split(/\s+/).filter(Boolean));
        this.classList = {
            add: (...names) => names.forEach(name => classes.add(name)),
            remove: (...names) => names.forEach(name => classes.delete(name)),
            contains: name => classes.has(name),
            toggle: (name, force) => {
                const enabled = force === undefined ? !classes.has(name) : force;
                enabled ? classes.add(name) : classes.delete(name);
                return enabled;
            }
        };
    }
    get id() { return this.getAttribute('id') || ''; }
    get href() { return this.getAttribute('href') || ''; }
    append(...children) {
        children.forEach(child => { child.parentNode = this; this.children.push(child); });
    }
    setAttribute(name, value) { this.attributes.set(name, String(value)); }
    getAttribute(name) { return this.attributes.get(name) ?? null; }
    hasAttribute(name) { return this.attributes.has(name); }
    removeAttribute(name) { this.attributes.delete(name); }
    contains(element) { return element === this || this.children.some(child => child.contains(element)); }
    closest(selector) {
        for (let node = this; node?.tagName; node = node.parentNode) {
            if (matches(node, selector)) return node;
        }
        return null;
    }
    querySelectorAll(selector) {
        return this.children.flatMap(child => [
            ...(matches(child, selector) ? [child] : []), ...child.querySelectorAll(selector)
        ]);
    }
    querySelector(selector) { return this.querySelectorAll(selector)[0] || null; }
    focus() { this.ownerDocument.activeElement = this; }
}

function browser(currentUrl = 'http://localhost/AtieraHotelAndRestaurant/shared/employee/employee.php', build) {
    const document = new Events();
    const window = new Events();
    document.readyState = 'complete';
    document.documentElement = new Element(document, 'html');
    document.documentElement.parentNode = document;
    document.body = new Element(document, 'body');
    document.documentElement.append(document.body);
    document.activeElement = document.body;
    document.querySelectorAll = selector => document.documentElement.querySelectorAll(selector);
    document.querySelector = selector => document.querySelectorAll(selector)[0] || null;
    document.getElementById = id => document.querySelector(`[id="${id}"]`);
    const element = (tag, attributes) => new Element(document, tag, attributes);
    const refs = build({ element, body: document.body });
    window.location = new URL(currentUrl);
    const run = () => vm.runInNewContext(script, { window, document, URL });
    run();
    document.dispatchEvent({ type: 'DOMContentLoaded' });
    function send(target, type, properties = {}) {
        const event = {
            type, ...properties, defaultPrevented: false,
            preventDefault() { this.defaultPrevented = true; },
            stopPropagation() { this.propagationStopped = true; }
        };
        target.dispatchEvent(event);
        return event;
    }
    return { ...refs, document, window, run, send };
}

function navigation(element, hrefs = ['employee.php', 'addemployee.php'], configHref = 'department-type.php') {
    const nav = element('nav', { class: 'module-nav' });
    const links = hrefs.map(href => element('a', { href }));
    const wrapper = element('div', { class: 'module-nav-dropdown' });
    const button = element('button', {
        id: 'configBtn', 'data-module-nav-toggle': '',
        'aria-controls': 'configMenu', 'aria-expanded': 'false'
    });
    const icon = element('i', { id: 'configArrow' });
    button.append(icon);
    const menu = element('div', { id: 'configMenu', class: 'module-nav-menu hidden' });
    const configLink = element('a', { href: configHref });
    menu.append(configLink);
    wrapper.append(button, menu);
    nav.append(...links, wrapper);
    return { nav, links, button, icon, menu, configLink };
}

function singleNavigation(currentUrl, hrefs, configHref) {
    return browser(currentUrl, ({ element, body }) => {
        const refs = navigation(element, hrefs, configHref);
        const sidebar = element('aside');
        const sidebarLink = element('a', { href: currentUrl || 'employee.php' });
        sidebar.append(sidebarLink);
        const outside = element('button');
        body.append(sidebar, refs.nav, outside);
        return { ...refs, sidebarLink, outside };
    });
}

test('module active links ignore filters and hashes without highlighting the sidebar or another origin', () => {
    const page = singleNavigation('http://localhost/AtieraHotelAndRestaurant/hr3/claims/claims.php?status=pending#results', [
        'claims.php?reset=1', 'view-assign-claim.php',
        'https://other.example/AtieraHotelAndRestaurant/hr3/claims/claims.php', '../other/claims.php', 'http://['
    ]);
    assert.equal(page.links[0].getAttribute('aria-current'), 'page');
    assert.ok(page.links[0].classList.contains('is-active'));
    assert.equal(page.links[1].getAttribute('aria-current'), null);
    assert.equal(page.links[2].getAttribute('aria-current'), null);
    assert.equal(page.links[3].getAttribute('aria-current'), null);
    assert.equal(page.links[4].getAttribute('aria-current'), null);
    assert.equal(page.sidebarLink.getAttribute('aria-current'), null);
    assert.equal(page.button.getAttribute('aria-expanded'), 'false');
});

test('a selected Configure page marks its parent active while leaving the dropdown closed', () => {
    const page = singleNavigation('http://localhost/AtieraHotelAndRestaurant/shared/employee/department-type.php?sort=name');
    assert.equal(page.configLink.getAttribute('aria-current'), 'page');
    assert.ok(page.button.classList.contains('is-active'));
    assert.equal(page.button.getAttribute('aria-expanded'), 'false');
    assert.ok(page.menu.hidden);
    assert.ok(page.menu.classList.contains('hidden'));
    assert.equal(page.links[0].getAttribute('aria-current'), null);
});

test('Configure opens from its icon and keeps visibility and accessible state synchronized', () => {
    const page = singleNavigation();
    page.send(page.icon, 'click');
    assert.equal(page.button.getAttribute('aria-expanded'), 'true');
    assert.equal(page.menu.hidden, false);
    assert.ok(!page.menu.classList.contains('hidden'));
    page.send(page.button, 'click');
    assert.equal(page.button.getAttribute('aria-expanded'), 'false');
    assert.equal(page.menu.hidden, true);
    assert.ok(page.menu.classList.contains('hidden'));
});

test('outside clicks close Configure and Escape restores focus to its trigger', () => {
    const page = singleNavigation();
    page.send(page.button, 'click');
    page.send(page.outside, 'click');
    assert.equal(page.button.getAttribute('aria-expanded'), 'false');
    assert.equal(page.menu.hidden, true);
    page.send(page.button, 'click');
    page.configLink.focus();
    page.send(page.configLink, 'keydown', { key: 'Escape' });
    assert.equal(page.button.getAttribute('aria-expanded'), 'false');
    assert.equal(page.menu.hidden, true);
    assert.equal(page.document.activeElement, page.button);
});

test('ArrowDown opens Configure and focuses the first destination', () => {
    const page = singleNavigation();
    page.button.focus();
    const event = page.send(page.button, 'keydown', { key: 'ArrowDown' });
    assert.ok(event.defaultPrevented);
    assert.equal(page.button.getAttribute('aria-expanded'), 'true');
    assert.equal(page.menu.hidden, false);
    assert.equal(page.document.activeElement, page.configLink);
});

test('tabbing within Configure keeps it open and moving focus outside closes it', () => {
    const page = singleNavigation();
    page.send(page.button, 'click');
    page.send(page.button, 'focusout', { relatedTarget: page.configLink });
    assert.equal(page.button.getAttribute('aria-expanded'), 'true');
    page.outside.focus();
    page.send(page.configLink, 'focusout', { relatedTarget: page.outside });
    assert.equal(page.button.getAttribute('aria-expanded'), 'false');
    assert.equal(page.menu.hidden, true);
    assert.equal(page.document.activeElement, page.outside);
});

test('repeated shared-script initialization keeps each Configure click attached once', () => {
    const page = singleNavigation();
    page.run();
    page.run();
    page.send(page.button, 'click');
    assert.equal(page.button.getAttribute('aria-expanded'), 'true');
    assert.equal(page.menu.hidden, false);
    page.send(page.button, 'click');
    assert.equal(page.button.getAttribute('aria-expanded'), 'false');
    assert.equal(page.menu.hidden, true);
});

test('partial navigation initializes replacement controls without accumulating document handlers', () => {
    const page = singleNavigation();
    const parent = page.nav.parentNode;
    parent.children = parent.children.filter(child => child !== page.nav);
    page.nav.parentNode = null;
    const next = navigation((tag, attributes) => new Element(page.document, tag, attributes),
        ['../shift/assign-shift.php', '../shift/view-shift.php'], '../shift/holiday.php');
    parent.append(next.nav);
    page.window.location = new URL('http://localhost/AtieraHotelAndRestaurant/hr3/shift/holiday.php');

    page.send(page.document, 'hr:navigation:complete');
    page.window.HRModuleUI.refresh();
    page.run();
    assert.equal(next.configLink.getAttribute('aria-current'), 'page');
    assert.ok(next.button.classList.contains('is-active'));
    assert.equal(page.document.listeners.get('hr:navigation:complete').length, 1);
    assert.equal(page.document.listeners.get('click').length, 1);
    assert.equal(page.document.listeners.get('keydown').length, 1);
    page.send(next.button, 'click');
    assert.equal(next.button.getAttribute('aria-expanded'), 'true');
    assert.equal(next.menu.hidden, false);
    page.send(next.configLink, 'keydown', { key: 'Escape' });
    assert.equal(next.menu.hidden, true);
    assert.equal(page.document.activeElement, next.button);
});

test('native navigation and modified link clicks retain their default browser behavior', () => {
    const page = singleNavigation();
    assert.equal(page.send(page.links[0], 'click').defaultPrevented, false);
    assert.equal(page.send(page.links[1], 'click', { ctrlKey: true }).defaultPrevented, false);
    page.send(page.button, 'click');
    assert.equal(page.send(page.configLink, 'click').defaultPrevented, false);
    assert.equal(page.sidebarLink.getAttribute('aria-current'), null);
});

test('multiple module navbars scope their controls even when legacy Configure IDs repeat', () => {
    const page = browser(undefined, ({ element, body }) => {
        const employee = navigation(element);
        const settings = navigation(element, ['../settings/email-notification.php'], '../settings/module-name.php');
        body.append(employee.nav, settings.nav);
        return { employee, settings };
    });
    page.send(page.settings.button, 'click');
    assert.equal(page.settings.button.getAttribute('aria-expanded'), 'true');
    assert.equal(page.settings.menu.hidden, false);
    assert.equal(page.employee.button.getAttribute('aria-expanded'), 'false');
    assert.equal(page.employee.menu.hidden, true);
    page.send(page.employee.button, 'click');
    assert.equal(page.employee.button.getAttribute('aria-expanded'), 'true');
    assert.equal(page.employee.menu.hidden, false);
    assert.equal(page.settings.button.getAttribute('aria-expanded'), 'false');
    assert.equal(page.settings.menu.hidden, true);
});
