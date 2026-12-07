const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');
const vm = require('node:vm');
// A page under public/ is read with its controller, services and views (tests/support/page-source.cjs).
const { readPage } = require('./support/page-source.cjs');

const script = fs.readFileSync(path.join(__dirname, '../public/assets/js/components.js'), 'utf8');

// These helpers model the DOM operations used by the presentation controller.
// Mutations are delivered explicitly, keeping observer/frame timing deterministic.
class Events {
    constructor() { this.listeners = new Map(); }
    addEventListener(type, listener, options) {
        const entries = this.listeners.get(type) || [];
        entries.push({ listener, capture: options === true || !!options?.capture, once: !!options?.once });
        this.listeners.set(type, entries);
    }
    dispatchEvent(event) {
        event.target ||= this;
        const route = [];
        for (let node = this; node; node = node.parentNode) route.push(node);
        const deliver = (node, capture) => {
            event.currentTarget = node;
            for (const entry of [...(node.listeners.get(event.type) || [])]) {
                if (event.immediatePropagationStopped) break;
                if (entry.capture !== capture) continue;
                entry.listener.call(node, event);
                if (entry.once) node.listeners.set(event.type, node.listeners.get(event.type).filter(item => item !== entry));
            }
            const handler = node[`on${event.type}`];
            if (!capture && !event.immediatePropagationStopped && typeof handler === 'function') {
                if (handler.call(node, event) === false) event.preventDefault();
            }
        };
        for (const node of [...route].reverse()) {
            deliver(node, true);
            if (event.propagationStopped) break;
        }
        if (!event.propagationStopped) {
            for (const node of route) {
                deliver(node, false);
                if (event.propagationStopped) break;
            }
        }
        return !event.defaultPrevented;
    }
}

function matches(element, selector) {
    const simple = (node, part) => {
        if (!node?.tagName) return false;
        const excluded = [...part.matchAll(/:not\(([^)]+)\)/g)].map(match => match[1]);
        part = part.replace(/:not\([^)]+\)/g, '');
        if (excluded.some(rule => simple(node, rule))) return false;
        const tag = part.match(/^[a-z][\w-]*/i);
        if (tag && node.tagName.toLowerCase() !== tag[0].toLowerCase()) return false;
        for (const match of part.matchAll(/#([\w-]+)/g)) if (node.id !== match[1]) return false;
        for (const match of part.matchAll(/\.([\w-]+)/g)) if (!node.classList.contains(match[1])) return false;
        for (const match of part.matchAll(/\[([\w-]+)(?:=["']?([^\]"']*)["']?)?\]/g)) {
            if (!node.hasAttribute(match[1])) return false;
            if (match[2] !== undefined && node.getAttribute(match[1]) !== match[2]) return false;
        }
        return true;
    };
    return selector.split(',').some(option => {
        const parts = option.trim().split(/\s+/);
        let node = element;
        if (!simple(node, parts.pop())) return false;
        while (parts.length) {
            const part = parts.pop();
            node = node.parentNode;
            while (node && !simple(node, part)) node = node.parentNode;
            if (!node) return false;
        }
        return true;
    });
}

class Element extends Events {
    constructor(document, tag, attributes = {}) {
        super();
        this.ownerDocument = document;
        this.nodeType = 1;
        this.tagName = tag.toUpperCase();
        this.attributes = new Map(Object.entries(attributes).map(([key, value]) => [key, String(value)]));
        this.children = [];
        this.style = {};
        this._text = '';
        this._html = '';
        this.classes = new Set((attributes.class || '').split(/\s+/).filter(Boolean));
        this.classList = {
            add: (...names) => names.forEach(name => this.classes.add(name)),
            remove: (...names) => names.forEach(name => this.classes.delete(name)),
            contains: name => this.classes.has(name),
            toggle: (name, force = !this.classes.has(name)) => {
                force ? this.classes.add(name) : this.classes.delete(name);
                return force;
            }
        };
    }
    get id() { return this.getAttribute('id') || ''; }
    set id(value) { this.setAttribute('id', value); }
    get className() { return [...this.classes].join(' '); }
    set className(value) { this.classes = new Set(value.split(/\s+/).filter(Boolean)); }
    get parentElement() { return this.parentNode?.nodeType === 1 ? this.parentNode : null; }
    get isConnected() { return this === this.ownerDocument.documentElement || !!this.parentElement?.isConnected; }
    get inert() { return this.hasAttribute('inert'); }
    set inert(value) { value ? this.setAttribute('inert', '') : this.removeAttribute('inert'); }
    get hidden() { return this.hasAttribute('hidden'); }
    set hidden(value) { value ? this.setAttribute('hidden', '') : this.removeAttribute('hidden'); }
    get disabled() { return this.hasAttribute('disabled'); }
    set disabled(value) { value ? this.setAttribute('disabled', '') : this.removeAttribute('disabled'); }
    get type() { return this.getAttribute('type') || (this.tagName === 'BUTTON' ? 'submit' : 'text'); }
    get tabIndex() {
        if (this.hasAttribute('tabindex')) return Number(this.getAttribute('tabindex'));
        return /^(BUTTON|INPUT|SELECT|TEXTAREA)$/.test(this.tagName) || this.hasAttribute('href') ? 0 : -1;
    }
    get textContent() { return this._text + this.children.map(child => child.textContent).join(''); }
    set textContent(value) { this._text = String(value); this.children.forEach(child => { child.parentNode = null; }); this.children = []; }
    get innerHTML() { return this._html; }
    set innerHTML(value) { this._html = value; }
    getAttribute(name) { return name === 'class' ? this.className : this.attributes.get(name) ?? null; }
    hasAttribute(name) { return name === 'class' ? this.classes.size > 0 : this.attributes.has(name); }
    setAttribute(name, value) { name === 'class' ? this.className = String(value) : this.attributes.set(name, String(value)); }
    removeAttribute(name) { name === 'class' ? this.classes.clear() : this.attributes.delete(name); }
    append(...children) { children.forEach(child => this.appendChild(child)); }
    appendChild(child) {
        child.remove();
        child.parentNode = this;
        this.children.push(child);
        return child;
    }
    prepend(child) { child.remove(); child.parentNode = this; this.children.unshift(child); }
    before(sibling) {
        const parent = this.parentNode;
        sibling.remove();
        sibling.parentNode = parent;
        parent.children.splice(parent.children.indexOf(this), 0, sibling);
    }
    replaceWith(replacement) {
        const parent = this.parentNode;
        replacement.remove();
        replacement.parentNode = parent;
        parent.children.splice(parent.children.indexOf(this), 1, replacement);
        this.parentNode = null;
    }
    remove() {
        if (!this.parentNode?.children) return;
        this.parentNode.children.splice(this.parentNode.children.indexOf(this), 1);
        this.parentNode = null;
    }
    contains(node) { return node === this || this.children.some(child => child.contains(node)); }
    matches(selector) { return matches(this, selector); }
    closest(selector) {
        for (let node = this; node?.tagName; node = node.parentNode) if (matches(node, selector)) return node;
        return null;
    }
    querySelectorAll(selector) {
        return this.children.flatMap(child => [...(matches(child, selector) ? [child] : []), ...child.querySelectorAll(selector)]);
    }
    querySelector(selector) { return this.querySelectorAll(selector)[0] || null; }
    getClientRects() {
        for (let node = this; node?.tagName; node = node.parentNode) {
            if (node.hidden || node.classList.contains('hidden') || node.style.display === 'none' || node.style.visibility === 'hidden') return [];
        }
        return this.isConnected ? [{}] : [];
    }
    focus() {
        this.ownerDocument.activeElement = this;
        this.dispatchEvent({ type: 'focusin' });
    }
    click() {
        if (!this.disabled) this.dispatchEvent(event('click'));
    }
}

function event(type, attributes = {}) {
    return {
        type, ...attributes, defaultPrevented: false,
        preventDefault() { this.defaultPrevented = true; },
        stopPropagation() { this.propagationStopped = true; },
        stopImmediatePropagation() { this.immediatePropagationStopped = true; this.propagationStopped = true; }
    };
}

function browser(build) {
    const document = new Events();
    const window = new Events();
    const frames = [];
    const observers = [];
    document.readyState = 'complete';
    document.documentElement = new Element(document, 'html');
    document.documentElement.parentNode = document;
    document.body = new Element(document, 'body');
    document.documentElement.append(document.body);
    document.activeElement = document.body;
    document.querySelectorAll = selector => document.documentElement.querySelectorAll(selector);
    document.querySelector = selector => document.querySelectorAll(selector)[0] || null;
    document.getElementById = id => document.querySelector(`[id="${id}"]`);
    document.createElement = tag => new Element(document, tag);
    document.createElementNS = (namespace, tag) => Object.assign(new Element(document, tag), { namespaceURI: namespace });
    window.getComputedStyle = element => ({ display: element.style.display || 'block', visibility: element.style.visibility || 'visible' });
    window.requestAnimationFrame = callback => { frames.push(callback); };
    const element = (tag, attributes = {}, text) => {
        const node = new Element(document, tag, attributes);
        if (text !== undefined) node.textContent = text;
        return node;
    };
    const refs = build({ element, body: document.body });
    class MutationObserver {
        constructor(callback) { this.callback = callback; observers.push(this); }
        observe(target, options) { this.target = target; this.options = options; }
    }
    const run = () => vm.runInNewContext(script, { window, document, MutationObserver });
    const flush = () => {
        let count = 0;
        while (frames.length) { assert.ok(count++ < 20, 'frame callbacks must settle'); frames.shift()(); }
    };
    const notify = record => {
        observers.forEach(observer => observer.callback([{ addedNodes: [], removedNodes: [], ...record }]));
        flush();
    };
    const send = (target, type, properties) => {
        const sent = event(type, properties);
        target.dispatchEvent(sent);
        return sent;
    };
    run();
    flush();
    return { ...refs, document, window, element, run, flush, notify, send, observers };
}

function modalPage({ staticGate = false, initiallyInert = true } = {}) {
    return browser(({ element, body }) => {
        const main = element('main');
        const trigger = element('button', { id: 'deleteEmployee' }, 'Delete employee');
        const existingInert = element('aside');
        existingInert.inert = initiallyInert;
        const dialog = element('div', { id: 'deleteModal', 'data-ui-modal': '', class: 'hidden' });
        if (staticGate) dialog.setAttribute('data-ui-modal-static', '');
        const panel = element('section', { class: 'ui-modal-panel' });
        const heading = element('h2', {}, 'Delete employee?');
        const hiddenInput = element('input', { type: 'hidden' });
        const disabled = element('button', { disabled: '' }, 'Unavailable');
        const cancel = element('button', { 'data-ui-modal-close': '' }, 'Cancel');
        const confirm = element('a', { href: 'delete-employee.php?id=42&confirm=yes' }, 'Delete');
        panel.append(heading, hiddenInput, disabled, cancel, confirm);
        dialog.append(panel);
        main.append(trigger, dialog);
        body.append(main, existingInert);
        let cancelCalls = 0;
        trigger.addEventListener('click', () => dialog.classList.remove('hidden'));
        cancel.addEventListener('click', () => { cancelCalls++; dialog.classList.add('hidden'); });
        return { main, trigger, existingInert, dialog, panel, heading, cancel, confirm, cancelCalls: () => cancelCalls };
    });
}

function openDialog(page) {
    page.trigger.focus();
    page.send(page.trigger, 'click');
    page.notify({ type: 'attributes', target: page.dialog });
}

test('local edit/delete SVGs preserve native routes, callbacks, labels, and visible action text', () => {
    let calls = 0;
    const page = browser(({ element, body }) => {
        const edit = element('a', { href: 'view-personal-details.php?id=42', 'data-ui-action': 'edit', title: 'Edit employee' });
        const old = element('i', { id: 'editEmployeeIcon', 'data-lucide': 'edit' });
        edit.append(old);
        const remove = element('button', { type: 'button', 'data-ui-action': 'delete', onclick: 'openDeleteModal(42)' });
        const label = element('span', {}, 'Delete selected (2)');
        remove.append(label);
        remove.addEventListener('click', () => { calls++; });
        body.append(edit, remove);
        return { edit, old, remove, label };
    });
    const svg = page.edit.querySelector('svg');
    assert.equal(svg.namespaceURI, 'http://www.w3.org/2000/svg');
    assert.equal(svg.id, 'editEmployeeIcon');
    assert.equal(svg.getAttribute('data-ui-action-symbol'), 'edit');
    assert.equal(svg.getAttribute('aria-hidden'), 'true');
    assert.match(svg.innerHTML, /<path /);
    assert.equal(page.old.isConnected, false);
    assert.equal(page.edit.getAttribute('aria-label'), 'Edit employee');
    assert.ok(page.edit.classList.contains('ui-action-icon'));
    assert.equal(page.edit.getAttribute('href'), 'view-personal-details.php?id=42');
    assert.equal(page.send(page.edit, 'click', { ctrlKey: true }).defaultPrevented, false);
    assert.equal(page.remove.querySelector('svg').getAttribute('data-ui-action-symbol'), 'delete');
    assert.equal(page.remove.textContent, 'Delete selected (2)');
    assert.equal(page.remove.getAttribute('aria-label'), 'Delete selected (2)');
    assert.equal(page.remove.getAttribute('onclick'), 'openDeleteModal(42)');
    assert.equal(page.remove.getAttribute('type'), 'button');
    assert.equal(page.send(page.remove, 'click').defaultPrevented, false);
    assert.equal(calls, 1);
    assert.equal(page.remove.querySelector('span'), page.label);
});

test('table row delete links and submit buttons share the compact icon treatment without changing native actions', () => {
    let callbacks = 0;
    const page = browser(({ element, body }) => {
        const table = element('table', { class: 'ui-table' });
        const row = element('tr');
        const cell = element('td');
        const form = element('form', { action: 'module-name.php', method: 'post', id: 'delete-module-42' });
        const link = element('a', { href: '?delete=42', 'data-ui-action': 'delete', onclick: 'openDeleteModal(42)' }, 'Delete');
        const button = element('button', {
            type: 'submit', name: 'delete_module', value: '42', form: 'delete-module-42',
            'data-ui-action': 'delete', 'aria-label': 'Delete Employee Management', title: 'Delete Employee Management'
        });
        const oldIcon = element('i', { id: 'module-delete-icon', 'data-lucide': 'trash-2' });
        const label = element('span', {}, 'Delete');
        const count = element('span', { id: 'module-delete-count' }, ' (1)');
        button.append(oldIcon, label, count);
        button.onclick = () => { callbacks++; };
        form.append(button); cell.append(link, form); row.append(cell); table.append(row); body.append(table);
        return { table, form, link, button, label, count };
    });
    for (const action of [page.link, page.button]) {
        assert.ok(action.classList.contains('ui-action-icon'), 'all row delete controls must use the shared square icon size');
        assert.equal(action.querySelectorAll('[data-ui-action-symbol="delete"]').length, 1);
    }
    assert.equal(page.link.textContent, 'Delete', 'presentation must retain the original accessible text');
    assert.equal(page.link.getAttribute('aria-label'), 'Delete');
    assert.equal(page.link.getAttribute('href'), '?delete=42');
    assert.equal(page.link.getAttribute('onclick'), 'openDeleteModal(42)');
    assert.equal(page.send(page.link, 'click', { ctrlKey: true }).defaultPrevented, false);
    assert.equal(page.button.textContent, 'Delete (1)');
    assert.equal(page.button.getAttribute('aria-label'), 'Delete Employee Management');
    assert.equal(page.button.getAttribute('title'), 'Delete Employee Management');
    assert.equal(page.button.querySelector('#module-delete-count'), page.count, 'keep descendant identity for existing page handlers');
    assert.equal(page.button.querySelector('svg').id, 'module-delete-icon');
    assert.equal(page.button.getAttribute('type'), 'submit');
    assert.equal(page.button.getAttribute('name'), 'delete_module');
    assert.equal(page.button.getAttribute('value'), '42');
    assert.equal(page.button.getAttribute('form'), 'delete-module-42');
    assert.equal(page.form.getAttribute('action'), 'module-name.php');
    assert.equal(page.form.getAttribute('method'), 'post');
    assert.equal(page.send(page.button, 'click').defaultPrevented, false, 'presentation must leave the native submit default available');
    assert.equal(callbacks, 1, 'the original property callback stays attached to the same button');
});

test('compact row delete normalization survives redraw, label replacement, and repeated refresh without duplicate icons', () => {
    const page = browser(({ element, body }) => {
        const table = element('table', { class: 'ui-table' });
        const cell = element('td');
        const row = element('tr');
        row.append(cell); table.append(row); body.append(table);
        return { table, cell };
    });
    const action = page.element('button', { 'data-ui-action': 'delete', type: 'button', 'data-module': 'timesheet' }, 'Delete');
    page.cell.append(action);
    page.notify({ type: 'childList', target: page.cell, addedNodes: [action] });
    assert.ok(action.classList.contains('ui-action-icon'));
    const svg = action.querySelector('svg');
    for (let refresh = 0; refresh < 3; refresh++) page.window.HRUI.refresh(page.table);
    page.run(); page.flush();
    assert.equal(action.querySelector('svg'), svg);
    assert.equal(action.querySelectorAll('svg').length, 1);
    assert.equal(action.textContent, 'Delete');
    assert.equal(action.getAttribute('data-module'), 'timesheet');
    assert.equal(page.observers.length, 1);

    // Some page callbacks replace a control's children after an asynchronous update.
    action.textContent = 'Delete';
    page.notify({ type: 'childList', target: action });
    page.window.HRUI.refresh(action);
    assert.ok(action.classList.contains('ui-action-icon'));
    assert.equal(action.querySelectorAll('svg').length, 1, 'restore the local symbol after replacement');
    assert.equal(action.getAttribute('aria-label'), 'Delete');
    assert.equal(action.textContent, 'Delete');
});

test('bulk and confirmation delete controls retain their labels and live counts, including a table label opt out', () => {
    const page = browser(({ element, body }) => {
        const bulk = element('button', { 'data-ui-action': 'delete', type: 'button', 'aria-label': 'Delete selected employees' });
        const bulkLabel = element('span', {}, 'Delete Selected ');
        const count = element('span', { id: 'selected-delete-count' }, '(2)');
        bulk.append(bulkLabel, count);
        const table = element('table', { class: 'ui-table' });
        const head = element('thead');
        const row = element('tr');
        const cell = element('th');
        const labelled = element('button', { 'data-ui-action': 'delete', 'data-ui-action-variant': 'label', type: 'button' }, 'Delete Selected');
        cell.append(labelled); row.append(cell); head.append(row); table.append(head);
        const panel = element('section', { class: 'ui-modal-panel' });
        const confirm = element('button', { type: 'submit', name: 'confirm_delete', value: 'yes', 'data-ui-action': 'delete', 'data-ui-action-variant': 'label' }, 'Yes, Delete');
        panel.append(confirm); body.append(bulk, table, panel);
        return { bulk, count, labelled, confirm };
    });
    for (const control of [page.bulk, page.labelled, page.confirm]) {
        assert.ok(!control.classList.contains('ui-action-icon'), 'bulk and confirmation commands keep readable visible labels');
        assert.equal(control.querySelectorAll('svg').length, 1);
    }
    assert.equal(page.bulk.textContent, 'Delete Selected (2)');
    page.count.textContent = '(5)';
    page.notify({ type: 'childList', target: page.count });
    page.window.HRUI.refresh();
    assert.equal(page.bulk.textContent, 'Delete Selected (5)');
    assert.equal(page.bulk.querySelector('#selected-delete-count'), page.count);
    assert.equal(page.bulk.getAttribute('aria-label'), 'Delete selected employees');
    assert.equal(page.labelled.textContent, 'Delete Selected');
    assert.equal(page.confirm.textContent, 'Yes, Delete');
    assert.equal(page.confirm.getAttribute('type'), 'submit');
    assert.equal(page.confirm.getAttribute('name'), 'confirm_delete');
    assert.equal(page.confirm.getAttribute('value'), 'yes');
});

test('refresh and repeated script loading are idempotent and leave unrelated controls untouched', () => {
    const page = browser(({ element, body }) => {
        const action = element('a', { href: '?edit=1', 'data-ui-action': 'edit', 'aria-label': 'Edit role' });
        const ordinary = element('button', { title: 'Export' }, 'Export');
        const unsupported = element('button', { 'data-ui-action': 'archive' }, 'Archive');
        body.append(action, ordinary, unsupported);
        return { action, ordinary, unsupported };
    });
    const svg = page.action.querySelector('svg');
    page.window.HRUI.refresh();
    page.window.HRUI.refresh(page.action);
    page.run();
    page.flush();
    assert.equal(page.action.querySelectorAll('svg').length, 1);
    assert.equal(page.action.querySelector('svg'), svg);
    assert.equal(page.observers.length, 1);
    assert.equal(page.ordinary.className, '');
    assert.equal(page.ordinary.querySelector('svg'), null);
    assert.equal(page.unsupported.querySelector('svg'), null);
    assert.equal(page.action.getAttribute('aria-label'), 'Edit role');
});

test('HRUI.refresh handles new table rows and observer callbacks handle appended action roots', () => {
    const page = browser(({ element, body }) => {
        const table = element('table', { class: 'ui-table' });
        const head = element('thead');
        const row = element('tr');
        const heading = element('th', { 'aria-sort': 'ascending' }, 'Actions');
        row.append(heading); head.append(row); table.append(head); body.append(table);
        return { table, heading };
    });
    assert.ok(page.table.parentElement.classList.contains('ui-table-scroll'));
    assert.equal(page.heading.getAttribute('data-orderable'), 'false');
    assert.equal(page.heading.getAttribute('aria-sort'), null);
    const row = page.element('tr');
    const cell = page.element('td');
    const edit = page.element('a', { href: '?edit=9', 'data-ui-action': 'edit' });
    cell.append(edit); row.append(cell); page.table.append(row);
    page.window.HRUI.refresh(row); page.flush();
    assert.equal(edit.querySelectorAll('svg').length, 1);
    assert.equal(cell.tagName, 'TD');
    const remove = page.element('button', { 'data-ui-action': 'delete', title: 'Delete employee' });
    cell.append(remove);
    page.notify({ type: 'childList', target: cell, addedNodes: [remove] });
    assert.equal(remove.querySelector('svg').getAttribute('data-ui-action-symbol'), 'delete');
    assert.equal(page.document.querySelectorAll('.ui-table-scroll').length, 1);
});

test('delete dialogs start on Cancel and Escape uses the existing close callback then restores focus and inert state', () => {
    const page = modalPage();
    assert.equal(page.dialog.getAttribute('aria-hidden'), 'true');
    assert.equal(page.cancel.getAttribute('type'), 'button');
    assert.equal(page.dialog.getAttribute('aria-labelledby'), page.heading.id);
    openDialog(page);
    assert.equal(page.dialog.getAttribute('aria-hidden'), 'false');
    assert.equal(page.document.activeElement, page.cancel);
    assert.equal(page.trigger.inert, true);
    assert.equal(page.existingInert.inert, true);
    assert.ok(page.document.documentElement.classList.contains('ui-modal-open'));
    const escape = page.send(page.cancel, 'keydown', { key: 'Escape' });
    assert.equal(escape.defaultPrevented, true);
    assert.equal(page.cancelCalls(), 1);
    page.notify({ type: 'attributes', target: page.dialog });
    assert.equal(page.dialog.getAttribute('aria-hidden'), 'true');
    assert.equal(page.document.activeElement, page.trigger);
    assert.equal(page.trigger.inert, false);
    assert.equal(page.existingInert.inert, true);
    assert.ok(!page.document.documentElement.classList.contains('ui-modal-open'));
    assert.equal(page.confirm.getAttribute('href'), 'delete-employee.php?id=42&confirm=yes');
});

test('holidays are added, changed and deleted through POST forms with the token and the shared confirm dialog', () => {
    const holiday = readPage('hr3/shift/holiday.php');
    assert.match(holiday, /if \(hr_is_post\(\)\) \{\s*hr_csrf_check\(\);/);
    assert.doesNotMatch(holiday, /<script/, 'no page script: forms and the shared confirm dialog');
    for (const action of ['delete_holiday', 'delete_type', 'copy_recurring']) {
        assert.match(holiday, new RegExp(`name="action" value="${action}">[\\s\\S]{0,400}data-ui-confirm=`), `${action} asks first`);
    }
});

test('dialog focus trapping skips hidden and disabled controls and recovers focus moved outside', () => {
    const page = modalPage({ initiallyInert: false });
    openDialog(page);
    const backwards = page.send(page.cancel, 'keydown', { key: 'Tab', shiftKey: true });
    assert.equal(backwards.defaultPrevented, true);
    assert.equal(page.document.activeElement, page.confirm);
    const forwards = page.send(page.confirm, 'keydown', { key: 'Tab' });
    assert.equal(forwards.defaultPrevented, true);
    assert.equal(page.document.activeElement, page.cancel);
    page.trigger.focus();
    assert.equal(page.document.activeElement, page.cancel);
    page.send(page.dialog, 'click');
    assert.equal(page.cancelCalls(), 1);
    page.notify({ type: 'attributes', target: page.dialog });
    assert.equal(page.existingInert.inert, false);
});

test('static password gates keep focus trapping but ignore Escape and backdrop dismissal', () => {
    const page = modalPage({ staticGate: true });
    openDialog(page);
    const escape = page.send(page.cancel, 'keydown', { key: 'Escape' });
    page.send(page.dialog, 'click');
    assert.equal(escape.defaultPrevented, false);
    assert.equal(page.cancelCalls(), 0);
    assert.equal(page.dialog.classList.contains('hidden'), false);
    assert.equal(page.document.activeElement, page.cancel);
    page.send(page.cancel, 'keydown', { key: 'Tab', shiftKey: true });
    assert.equal(page.document.activeElement, page.confirm);
    page.cancel.click();
    page.notify({ type: 'attributes', target: page.dialog });
    assert.equal(page.cancelCalls(), 1);
    assert.equal(page.document.activeElement, page.trigger);
});

test('SweetAlert dialogs retain their own Escape and focus behavior above an open page dialog', () => {
    const page = modalPage();
    openDialog(page);
    const alert = page.element('div', { class: 'swal2-container' });
    const alertButton = page.element('button', {}, 'OK');
    alert.append(alertButton); page.document.body.append(alert);
    page.notify({ type: 'childList', target: page.document.body, addedNodes: [alert] });
    assert.equal(alert.inert, false, 'the higher SweetAlert layer must remain interactive after observer refresh');
    alertButton.focus();
    assert.equal(page.document.activeElement, alertButton);
    assert.equal(page.send(alertButton, 'keydown', { key: 'Escape' }).defaultPrevented, false);
    assert.equal(page.cancelCalls(), 0);
});

test('nonmodal SweetAlert toasts do not lock the page or suspend the page dialog controls', () => {
    const page = modalPage();
    const container = page.element('div', { class: 'swal2-container' });
    container.append(page.element('div', { class: 'swal2-toast' }, 'Saved'));
    page.document.body.append(container);
    page.notify({ type: 'childList', target: page.document.body, addedNodes: [container] });
    assert.equal(page.trigger.inert, false);
    assert.ok(!page.document.documentElement.classList.contains('ui-modal-open'));
    openDialog(page);
    page.send(page.cancel, 'keydown', { key: 'Escape' });
    assert.equal(page.cancelCalls(), 1);
});

test('visibility transitions synchronize dialog focus and background recovery without a second DOM mutation', () => {
    const page = modalPage();
    page.dialog.style.visibility = 'hidden';
    openDialog(page);
    assert.equal(page.dialog.getAttribute('aria-hidden'), 'true');
    page.dialog.style.visibility = 'visible';
    page.send(page.panel, 'transitionend');
    page.flush();
    assert.equal(page.dialog.getAttribute('aria-hidden'), 'false');
    assert.equal(page.document.activeElement, page.cancel);
    assert.equal(page.trigger.inert, true);
    page.dialog.style.visibility = 'hidden';
    page.send(page.panel, 'transitionend');
    page.flush();
    assert.equal(page.dialog.getAttribute('aria-hidden'), 'true');
    assert.equal(page.trigger.inert, false);
    assert.equal(page.document.activeElement, page.trigger);
});

test('delete confirmation cancels without acting and replays the original native control exactly once after acceptance', () => {
    const calls = [];
    const question = 'Delete this todo?';
    const href = '?delete=todo-42';
    const page = browser(({ element, body }) => {
        const control = element('a', { href, 'data-ui-action': 'delete', 'data-ui-confirm': question }, 'Delete');
        const child = element('span');
        control.append(child);
        control.addEventListener('click', event => calls.push({ event, confirmation: control.getAttribute('data-ui-confirm') }));
        // The browser fixture also covers the branch that creates this shared dialog.
        // Prebuilding its DOM here tests delegation/replay without an HTML parser mock.
        const dialog = element('div', { id: 'ui-confirm-delete', 'data-ui-modal': '', class: 'hidden' });
        const panel = element('div', { class: 'ui-modal-panel' });
        const title = element('h2', { id: 'ui-confirm-delete-title' }, 'Delete record?');
        const message = element('p', { 'data-ui-confirm-message': '' });
        const cancel = element('button', { type: 'button', 'data-ui-modal-close': '' }, 'Cancel');
        const accept = element('button', { type: 'button', 'data-ui-confirm-accept': '' }, 'Delete');
        cancel.addEventListener('click', () => dialog.classList.add('hidden'));
        panel.append(title, message, cancel, accept); dialog.append(panel); body.append(control, dialog);
        return { control, child, dialog, title, message, cancel, accept };
    });
    page.control.focus();
    const firstClick = page.send(page.child, 'click');
    page.flush();
    assert.equal(firstClick.defaultPrevented, true, 'the initial navigation must wait for confirmation');
    assert.equal(calls.length, 0, 'the existing click callback must also wait for confirmation');
    assert.equal(page.title.textContent, question);
    assert.match(page.message.textContent, /permanently deleted/);
    assert.equal(page.document.activeElement, page.cancel);
    assert.equal(page.control.getAttribute('href'), href);
    page.cancel.click();
    page.notify({ type: 'attributes', target: page.dialog });
    assert.equal(calls.length, 0);
    assert.equal(page.control.getAttribute('data-ui-confirm'), question);
    assert.equal(page.document.activeElement, page.control);

    const secondClick = page.send(page.control, 'click');
    page.flush();
    assert.equal(secondClick.defaultPrevented, true);
    assert.equal(calls.length, 0);
    page.accept.click();
    page.notify({ type: 'attributes', target: page.dialog });
    assert.equal(calls.length, 1);
    assert.equal(calls[0].confirmation, null, 'only the accepted replay temporarily bypasses confirmation');
    assert.equal(calls[0].event.defaultPrevented, false, 'accepted native navigation retains its default action');
    assert.equal(page.control.getAttribute('href'), href);
    assert.equal(page.control.getAttribute('data-ui-confirm'), question);
    assert.ok(page.dialog.classList.contains('hidden'));
    assert.equal(page.accept.disabled, true);
    page.accept.click();
    assert.equal(calls.length, 1, 'a second activation of the disabled accept button cannot replay deletion');
});

test('money verification initially focuses the visible password and skips a hidden username text field', () => {
    const page = browser(({ element, body }) => {
        const trigger = element('button', {}, 'Show amount');
        const dialog = element('div', { id: 'moneyPasswordModal', 'data-ui-modal': '', 'data-ui-modal-static': '', class: 'hidden' });
        const panel = element('section', { class: 'ui-modal-panel' });
        const title = element('h2', {}, 'Verify your password');
        const username = element('input', { type: 'text', name: 'username', autocomplete: 'username', 'aria-hidden': 'true', tabindex: '-1' });
        const password = element('input', { type: 'password', name: 'password', autocomplete: 'current-password' });
        const submit = element('button', { type: 'submit' }, 'Verify');
        panel.append(title, username, password, submit); dialog.append(panel); body.append(trigger, dialog);
        trigger.addEventListener('click', () => dialog.classList.remove('hidden'));
        return { trigger, dialog, username, password, submit };
    });
    openDialog(page);
    assert.equal(page.document.activeElement, page.password);
    assert.equal(page.username.tabIndex, -1);
    assert.equal(page.username.getAttribute('aria-hidden'), 'true');
    page.send(page.password, 'keydown', { key: 'Tab', shiftKey: true });
    assert.equal(page.document.activeElement, page.submit);
    page.send(page.submit, 'keydown', { key: 'Tab' });
    assert.equal(page.document.activeElement, page.password);
    page.send(page.password, 'keydown', { key: 'Escape' });
    assert.ok(!page.dialog.classList.contains('hidden'));
});

test('a close button leaves dialogs that open with inline display or a class able to open again', () => {
    // Like the keyboard-shortcuts dialog: opened with style.display, so a stray .hidden class
    // (.ui-modal.hidden is display:none !important) would keep it closed for good.
    const page = browser(({ element, body }) => {
        const trigger = element('button', { id: 'openShortcuts' }, 'Shortcuts');
        const dialog = element('div', { id: 'shortcutsModal', 'data-ui-modal': '' });
        dialog.style.display = 'none';
        const heading = element('h2', {}, 'Keyboard shortcuts');
        const close = element('button', { 'data-ui-modal-close': '' }, '×');
        dialog.append(heading, close);
        body.append(trigger, dialog);
        trigger.addEventListener('click', () => { dialog.style.display = 'block'; });
        close.addEventListener('click', () => { dialog.style.display = 'none'; });
        return { trigger, dialog, close };
    });
    const open = () => {
        page.trigger.focus();
        page.send(page.trigger, 'click');
        page.notify({ type: 'attributes', target: page.dialog });
    };
    open();
    assert.equal(page.dialog.getAttribute('aria-hidden'), 'false');
    page.close.click();
    page.notify({ type: 'attributes', target: page.dialog });
    assert.equal(page.dialog.classList.contains('hidden'), false, 'the shared script must not add a class the page never removes');
    assert.equal(page.dialog.getAttribute('aria-hidden'), 'true');
    open();
    assert.equal(page.dialog.getAttribute('aria-hidden'), 'false', 'the dialog opens a second time');
});

// Edit modals made with hr_edit_attrs()/hr_edit_modal_open() (app/Support/system/hr.php) open without a page load.
function editModalPage(search = '') {
    const replaced = [];
    const page = browser(({ element, body }) => {
        const field = (tag, attributes, extra = {}) => Object.assign(element(tag, attributes), { name: attributes.name, value: '', checked: false, readOnly: false }, extra);
        const options = [];
        const select = field('select', { name: 'category' }, {
            get options() { return options; },
            add(option) { options.push(option); },
            get value() { return this._value; },
            set value(next) { this._value = options.some(option => option.value === next) ? next : ''; }
        });
        ['Company', 'Government'].forEach(value => options.push({ value }));
        const main = element('main');
        const values = { loan_type_id: 'lt-1', name: "Employee's loan", category: 'Archived', agency: '', is_active: 0,
            __lock: ['name', 'category'], __show: ['used'], __labels: { category: 'Archived workflow' } };
        const edit = element('a', { href: '?edit=lt-1', 'data-edit-modal': 'loanTypeModal', 'data-edit-title': "Edit loan type: Employee's loan", 'data-edit-values': JSON.stringify(values) });
        const add = element('a', { href: '?edit=new', 'data-edit-modal': 'loanTypeModal', 'data-edit-title': 'Add loan type',
            'data-edit-values': JSON.stringify({ loan_type_id: '', name: '', category: 'Company', agency: '', is_active: 1, __lock: [], __show: [] }) });
        main.append(edit, add);
        const dialog = element('div', { id: 'loanTypeModal', 'data-ui-modal': '', 'data-edit-dialog': '', class: 'hidden' });
        const panel = element('div', { class: 'ui-modal-panel' });
        const title = element('h2', { class: 'ui-modal-header' }, 'Add loan type');
        const error = element('p', { role: 'alert' }, 'Old error');
        const form = element('form');
        const token = field('input', { type: 'hidden', name: 'csrf_token' }, { value: 'token' });
        const id = field('input', { type: 'hidden', name: 'loan_type_id' });
        const name = field('input', { name: 'name' });
        const agency = field('input', { name: 'agency' });
        const active = field('input', { type: 'checkbox', name: 'is_active' }, { checked: true });
        const note = element('p', { 'data-edit-show': 'used', hidden: '' });
        const cancel = Object.assign(element('a', { href: 'types.php', 'data-ui-modal-close': '' }, 'Cancel'), { href: 'types.php' });
        form.append(token, id, name, select, agency, active, note, cancel);
        panel.append(title, error, form);
        dialog.append(panel);
        body.append(main, dialog);
        return { edit, add, dialog, title, panel, token, id, name, select, agency, active, note, cancel, options };
    });
    page.window.location = { search };
    page.window.history = { state: null, replaceState: (state, unused, url) => replaced.push(url) };
    return { ...page, replaced };
}

test('edit links fill and open their modal at once; locks, notes and archived options follow the record', () => {
    const page = editModalPage();
    const click = page.send(page.edit, 'click', { button: 0 });
    assert.equal(click.defaultPrevented, true, 'no page load');
    assert.equal(page.dialog.classList.contains('hidden'), false);
    assert.equal(page.title.textContent, "Edit loan type: Employee's loan");
    assert.equal(page.panel.querySelector('[role="alert"]'), null, 'an old save error is cleared');
    assert.equal(page.token.value, 'token', 'the form token stays');
    assert.equal(page.id.value, 'lt-1');
    assert.equal(page.name.value, "Employee's loan");
    assert.equal(page.name.readOnly, true);
    assert.equal(page.select.value, 'Archived', 'the archived value is kept as an option');
    assert.equal(page.options.at(-1).textContent, 'Archived workflow');
    assert.equal(page.select.disabled, true);
    assert.equal(page.active.checked, false);
    assert.equal(page.note.hidden, false);

    page.dialog.classList.add('hidden');
    page.send(page.add, 'click', { button: 0 });
    assert.equal(page.title.textContent, 'Add loan type');
    assert.equal(page.id.value, '');
    assert.equal(page.name.value, '');
    assert.equal(page.name.readOnly, false, 'locks from the last record are cleared');
    assert.equal(page.select.disabled, false);
    assert.equal(page.select.value, 'Company');
    assert.equal(page.active.checked, true);
    assert.equal(page.note.hidden, true);
});

test('edit links keep native behavior for new-tab clicks; Cancel closes in place and tidies an ?edit= address', () => {
    const page = editModalPage('?edit=lt-1');
    assert.equal(page.send(page.edit, 'click', { button: 0, metaKey: true }).defaultPrevented, false);
    assert.equal(page.dialog.classList.contains('hidden'), true);
    page.send(page.edit, 'click', { button: 0 });
    const close = page.send(page.cancel, 'click', { button: 0 });
    assert.equal(close.defaultPrevented, true, 'no page load');
    assert.equal(page.dialog.classList.contains('hidden'), true);
    assert.deepEqual(page.replaced, ['types.php']);
});

test('edit buttons fill locked selects through their hidden twin, hide new-only options and drop kept archived options', () => {
    const page = browser(({ element, body }) => {
        const options = [];
        const removed = [];
        const option = value => Object.assign(element('option', { value }), { value, remove() { removed.push(value); options.splice(options.indexOf(this), 1); } });
        ['shift_swap', 'half_day'].forEach(value => options.push(option(value)));
        const select = Object.assign(element('select', { name: 'behavior_key' }), {
            name: 'behavior_key', get options() { return options; },
            add(added) { added.remove = () => { removed.push(added.value); options.splice(options.indexOf(added), 1); }; options.push(added); },
            get value() { return this._value; }, set value(next) { this._value = options.some(item => item.value === next) ? next : ''; }
        });
        const twin = Object.assign(element('input', { type: 'hidden', name: 'behavior_key', disabled: '' }), { name: 'behavior_key', value: '' });
        const dialog = element('div', { id: 'typeModal', 'data-ui-modal': '', 'data-edit-dialog': '', class: 'hidden' });
        const form = element('form');
        form.append(select, twin);
        dialog.append(element('h2', { class: 'ui-modal-header' }, 'Add type'), form);
        const used = element('button', { type: 'button', 'data-edit-modal': 'typeModal', 'data-edit-values': JSON.stringify({ behavior_key: 'retired', __lock: ['behavior_key'], __labels: { behavior_key: 'Retired kind' } }) });
        const add = element('button', { type: 'button', 'data-edit-modal': 'typeModal', 'data-edit-values': JSON.stringify({ behavior_key: 'shift_swap', __lock: [], __hideOptions: { behavior_key: ['half_day'] } }) });
        body.append(used, add, dialog);
        return { used, add, dialog, select, twin, options, removed };
    });
    page.send(page.used, 'click', { button: 0 });
    assert.equal(page.dialog.classList.contains('hidden'), false, 'buttons open the modal too');
    assert.equal(page.select.value, 'retired');
    assert.equal(page.select.disabled, true);
    assert.equal(page.twin.disabled, false, 'the hidden twin submits the locked value');
    assert.equal(page.twin.value, 'retired');
    page.send(page.add, 'click', { button: 0 });
    assert.deepEqual(page.removed, ['retired'], 'the archived option kept for the last record is removed');
    assert.equal(page.select.disabled, false);
    assert.equal(page.twin.disabled, true);
    assert.equal(page.options.find(item => item.value === 'half_day').hidden, true);
    assert.equal(page.options.find(item => item.value === 'shift_swap').hidden, false);
    assert.equal(page.select.value, 'shift_swap');
});
