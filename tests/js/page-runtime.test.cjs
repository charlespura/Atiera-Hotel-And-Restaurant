// Ported from legacy/tests/unit: runs the browser script in public/assets/js in a small DOM stand-in.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(__dirname, '../../public/assets/js/page-runtime.js'), 'utf8');

function environment() {
    class Target extends EventTarget {}
    const child = new Target();
    child.nodeType = 1;
    child.attributes = [];
    child.querySelectorAll = () => [];
    child.contains = target => target === child;
    const document = new Target();
    Object.assign(document, { body: child, readyState: 'complete', getElementById: () => child });
    const window = new Target();
    const observations = [];
    const requests = [];
    class Observer {
        constructor(callback) { this.callback = callback; this.disconnected = false; observations.push(this); }
        observe() {}
        disconnect() { this.disconnected = true; }
    }
    const context = vm.createContext({
        window, document, navigator: {}, console, Event, CustomEvent,
        EventTarget: Target, AbortController, DOMException, URL,
        setTimeout, clearTimeout, setInterval, clearInterval,
        requestAnimationFrame: callback => setTimeout(() => callback(1), 0),
        cancelAnimationFrame: clearTimeout,
        fetch: (input, options) => new Promise((resolve, reject) => {
            requests.push({ input, options, resolve, reject });
            options.signal.addEventListener('abort', () => reject(new DOMException('aborted', 'AbortError')));
        }),
        MutationObserver: Observer, ResizeObserver: Observer, IntersectionObserver: Observer
    });
    Object.assign(window, {
        document, navigator: context.navigator, EventTarget: Target,
        setTimeout, clearTimeout, setInterval, clearInterval,
        requestAnimationFrame: context.requestAnimationFrame,
        cancelAnimationFrame: clearTimeout,
        fetch: context.fetch,
        MutationObserver: Observer, ResizeObserver: Observer, IntersectionObserver: Observer,
        location: { href: 'http://localhost/AtieraHotelAndRestaurant/hr3/timesheet/dashboard.php' }
    });
    vm.runInContext(source, context);
    return { window, context, document, child, observations, requests, create: options => window.HRPageRuntime.create({ root: child, ...options }) };
}

test('page scripts share lexical scope, keep dependency order, and revisit without redeclaration errors', async () => {
    const env = environment();
    for (let visit = 0; visit < 3; visit++) {
        const scope = env.create();
        const order = [];
        env.window.result = [];
        await scope.run([
            { code: 'const label = "employee"; let count = 1; var extra = 2; function edit(amount) { count += amount; return label + ":" + (count + extra); } window.result.push("first");' },
            { src: '/vendor.js' },
            { code: 'window.result.push(label + count); document.addEventListener("DOMContentLoaded", () => window.result.push(edit(2)));' }
        ], { loadExternal: async script => { order.push(script.src); assert.deepEqual([...env.window.result], ['first']); } });
        assert.deepEqual(order, ['/vendor.js']);
        assert.deepEqual([...env.window.result], ['first', 'employee1', 'employee:5']);
        assert.equal(scope.evaluate('return edit(3)', env.child), 'employee:8');
        assert.equal(env.window.edit, undefined);
        scope.dispose();
    }
});

test('ready callbacks run per visit and window exports restore on disposal', async () => {
    const env = environment();
    const original = () => 'original';
    env.window.shared = original;
    const scope = env.create();
    await scope.run([{ code: 'window.shared = () => "page"; window.temporary = 2; window.readyStates = [document.readyState]; document.addEventListener("DOMContentLoaded", () => window.readyStates.push(document.readyState)); window.addEventListener("load", () => window.readyStates.push("loaded"));' }]);
    assert.equal(env.window.shared(), 'page');
    assert.deepEqual([...env.window.readyStates], ['loading', 'complete', 'loaded']);
    scope.dispose();
    assert.equal(env.window.shared, original);
    assert.equal('temporary' in env.window, false);
    assert.equal('readyStates' in env.window, false);
});

test('disposal removes page listeners and timers while preserving unrelated listeners', async () => {
    const env = environment();
    const counts = { document: 0, element: 0, timer: 0, shared: 0 };
    env.window.counts = counts;
    env.document.addEventListener('change', () => counts.shared++);
    const scope = env.create();
    await scope.run([{ code: 'document.addEventListener("change", () => window.counts.document++); document.getElementById("field").addEventListener("change", () => window.counts.element++); setInterval(() => window.counts.timer++, 5);' }]);
    env.document.dispatchEvent(new Event('change'));
    env.child.dispatchEvent(new Event('change'));
    await new Promise(resolve => setTimeout(resolve, 20));
    assert.equal(counts.document, 1);
    assert.equal(counts.element, 1);
    assert.ok(counts.timer > 0);
    scope.dispose();
    const timers = counts.timer;
    env.document.dispatchEvent(new Event('change'));
    env.child.dispatchEvent(new Event('change'));
    await new Promise(resolve => setTimeout(resolve, 20));
    assert.equal(counts.document, 1);
    assert.equal(counts.element, 1);
    assert.equal(counts.timer, timers);
    assert.equal(counts.shared, 2);
});

test('disposal disconnects observers and aborts unfinished fetches', async () => {
    const env = environment();
    const scope = env.create();
    await scope.run([{ code: 'new MutationObserver(() => {}).observe(document.body, {childList:true}); window.request = fetch("/slow").catch(error => error.name);' }]);
    const request = env.window.request;
    assert.equal(env.requests.length, 1);
    assert.equal(env.requests[0].options.signal.aborted, false);
    scope.dispose();
    assert.equal(await request, 'AbortError');
    assert.equal(env.requests[0].options.signal.aborted, true);
    assert.ok(env.observations.every(observer => observer.disconnected));
});

test('inline handlers retain lexical names, element this, event, and return values', async () => {
    const env = environment();
    const scope = env.create();
    await scope.run([{ code: 'let edits = 0; function edit(event) { edits++; return this === document.getElementById("button") && event.type === "click"; }' }]);
    assert.equal(scope.evaluate('return edit.call(this,event)', env.child, new Event('click')), true);
    assert.equal(scope.evaluate('return edits', env.child), 1);
    assert.equal(scope.evaluate('return false', env.child), false);
    scope.dispose();
    assert.equal(scope.evaluate('throw new Error("must not run")'), undefined);
});

test('media requested by a page stops on disposal, including streams resolved after leaving', async () => {
    const env = environment();
    let resolve;
    let stopped = 0;
    const stream = { getTracks: () => [{ stop: () => stopped++ }] };
    env.window.navigator.mediaDevices = { getUserMedia: () => new Promise(done => { resolve = done; }) };
    const scope = env.create();
    await scope.run([{ code: 'window.media = navigator.mediaDevices.getUserMedia({video:true}).catch(error => error.name);' }]);
    const pending = env.window.media;
    scope.dispose();
    resolve(stream);
    assert.equal(await pending, 'AbortError');
    assert.equal(stopped, 1);

    env.window.navigator.mediaDevices.getUserMedia = () => Promise.resolve(stream);
    const next = env.create();
    await next.run([{ code: 'window.media = navigator.mediaDevices.getUserMedia({video:true});' }]);
    await env.window.media;
    next.dispose();
    assert.equal(stopped, 2);
});

test('library-owned timers and observers also dispose with their invoking page', async () => {
    const env = environment();
    let ticks = 0;
    env.window.library = {
        initialize() {
            env.window.setInterval(() => ticks++, 5);
            new env.window.MutationObserver(() => {}).observe(env.child, { childList: true });
        }
    };
    const scope = env.create();
    await scope.run([{ code: 'window.library.initialize();' }]);
    await new Promise(resolve => setTimeout(resolve, 20));
    assert.ok(ticks > 0);
    scope.dispose();
    const before = ticks;
    await new Promise(resolve => setTimeout(resolve, 20));
    assert.equal(ticks, before);
    assert.ok(env.observations.every(observer => observer.disconnected));
});

test('window exports retain constructor prototypes, static methods and lifecycle scope', async () => {
    const env = environment();
    let ticks = 0;
    env.window.countTick = () => ticks++;
    const scope = env.create();
    await scope.run([{ code: 'window.Example = class Example { static label = "widget"; static describe() { return this.label; } constructor(value) { this.value = value; setInterval(() => window.countTick(), 5); } };' }]);
    const Constructor = env.window.Example;
    const instance = new Constructor(42);
    assert.ok(instance instanceof Constructor);
    assert.equal(Object.getPrototypeOf(instance), Constructor.prototype);
    assert.equal(instance.value, 42);
    assert.equal(Constructor.describe(), 'widget');
    await new Promise(resolve => setTimeout(resolve, 20));
    assert.ok(ticks > 0);
    scope.dispose();
    const before = ticks;
    await new Promise(resolve => setTimeout(resolve, 20));
    assert.equal(ticks, before);
    assert.equal(env.window.Example, undefined);
    assert.throws(() => new Constructor(1), { name: 'AbortError' });
});

test('scoped jQuery receives native document and window objects', async () => {
    const env = environment();
    const selected = [];
    function jquery(selector) { selected.push(selector); return { jquery: 'fixture', 0: selector, length: 1 }; }
    jquery.fn = {};
    env.window.jQuery = jquery;
    const scope = env.create();
    await scope.run([{ code: '$(document); $(window);' }]);
    assert.equal(selected[0], env.document);
    assert.equal(selected[1], env.window);
    scope.dispose();
});
