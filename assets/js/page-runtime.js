/* A disposable JavaScript scope for each PHP page loaded by workspace navigation. */
(function (global) {
    'use strict';
    if (global.HRPageRuntime) return;

    var document = global.document;
    var current = null;
    var scopes = new Set();
    var sequence = 0;
    var native = {
        add: global.EventTarget.prototype.addEventListener,
        remove: global.EventTarget.prototype.removeEventListener,
        timeout: global.setTimeout.bind(global),
        interval: global.setInterval.bind(global),
        clearTimeout: global.clearTimeout.bind(global),
        clearInterval: global.clearInterval.bind(global),
        frame: global.requestAnimationFrame && global.requestAnimationFrame.bind(global),
        cancelFrame: global.cancelAnimationFrame && global.cancelAnimationFrame.bind(global),
        fetch: global.fetch && global.fetch.bind(global),
        MutationObserver: global.MutationObserver,
        ResizeObserver: global.ResizeObserver,
        IntersectionObserver: global.IntersectionObserver,
        XMLHttpRequest: global.XMLHttpRequest,
        WebSocket: global.WebSocket,
        EventSource: global.EventSource,
        Worker: global.Worker,
        SpeechRecognition: global.SpeechRecognition,
        webkitSpeechRecognition: global.webkitSpeechRecognition
    };
    var listenerRecords = new WeakMap();
    var owned = new WeakMap();

    function report(error) {
        if (error && error.name === 'AbortError') return;
        if (typeof global.reportError === 'function') global.reportError(error);
        else global.console.error(error);
    }

    function owner(target) {
        if (current && !current.disposed) return current;
        var assigned = owned.get(target);
        if (assigned && !assigned.disposed) return assigned;
        if (target && target.nodeType) {
            for (var scope of scopes) {
                if (!scope.disposed && scope.contains(target)) return scope;
            }
        }
        return null;
    }

    function capture(options) { return options === true || !!(options && options.capture); }

    function invoke(scope, callback, receiver, args) {
        if (scope.disposed) return;
        var previous = current;
        current = scope;
        try { return callback.apply(receiver, args || []); }
        finally { current = previous; }
    }

    function guarded(scope, callback) {
        if (typeof callback !== 'function') return callback;
        // A function proxy also preserves constructor prototypes and static
        // properties when a page intentionally exposes a class on window.
        return new Proxy(callback, {
            apply: function (target, receiver, args) { return invoke(scope, target, receiver, args); },
            construct: function (target, args, constructor) {
                if (scope.disposed) throw new DOMException('The page was left.', 'AbortError');
                var previous = current;
                current = scope;
                try { return Reflect.construct(target, args, constructor); }
                finally { current = previous; }
            }
        });
    }

    function addListener(scope, target, type, listener, options) {
        if (!listener || scope.disposed) return;
        // jQuery uses one native dispatcher for all handlers of an event. Keep
        // that dispatcher independent: page handlers have their own namespace
        // and guard, and a persistent handler may share it after navigation.
        var jq = global.jQuery;
        if (jq && typeof jq._data === 'function' && jq._data(target, 'handle') === listener) {
            native.add.call(target, type, listener, options);
            return;
        }
        if (target === document && (type === 'DOMContentLoaded' || type === 'readystatechange')) {
            scope.ready(listener, document, type);
            return;
        }
        if (target === global && type === 'load') {
            scope.ready(listener, global, type);
            return;
        }
        var entries = listenerRecords.get(target);
        if (!entries) { entries = []; listenerRecords.set(target, entries); }
        var existing = entries.find(function (entry) {
            return entry.listener === listener && entry.type === type && entry.capture === capture(options);
        });
        if (existing) return;
        var entry = { target: target, type: type, listener: listener, options: options, capture: capture(options), scope: scope };
        entry.wrapped = function () {
            if (options && options.once) removeRecord(entry);
            if (typeof listener === 'function') return invoke(scope, listener, this, arguments);
            if (listener && typeof listener.handleEvent === 'function') return invoke(scope, listener.handleEvent, listener, arguments);
        };
        entries.push(entry);
        scope.listeners.add(entry);
        native.add.call(target, type, entry.wrapped, options);
    }

    function removeRecord(entry) {
        native.remove.call(entry.target, entry.type, entry.wrapped, entry.options);
        entry.scope.listeners.delete(entry);
        var entries = listenerRecords.get(entry.target);
        if (entries) {
            var index = entries.indexOf(entry);
            if (index !== -1) entries.splice(index, 1);
        }
    }

    // Libraries can attach listeners to document/window internally. Attribute those
    // listeners to the page while its initialization or callbacks are running.
    global.EventTarget.prototype.addEventListener = function (type, listener, options) {
        var scope = owner(this);
        if (scope) return addListener(scope, this, type, listener, options);
        return native.add.call(this, type, listener, options);
    };
    global.EventTarget.prototype.removeEventListener = function (type, listener, options) {
        var entries = listenerRecords.get(this);
        var entry = entries && entries.find(function (item) {
            return item.type === type && item.listener === listener && item.capture === capture(options);
        });
        if (entry) return removeRecord(entry);
        return native.remove.call(this, type, listener, options);
    };

    function Scope(options) {
        options = options || {};
        this.id = ++sequence;
        this.roots = options.roots || (options.root ? [options.root] : [document.body]);
        this.root = options.root || this.roots[0];
        this.url = options.url || global.location.href;
        this.disposed = false;
        this.loaded = false;
        this.running = false;
        this.listeners = new Set();
        this.timeouts = new Set();
        this.intervals = new Set();
        this.frames = new Set();
        this.cleanups = [];
        this.readyQueue = [];
        this.globals = new Map();
        this.jqueryObjects = new Set();
        this.jqueryProxies = new WeakMap();
        this.inlineEvents = new WeakMap();
        this.controller = new AbortController();
        this.signal = this.controller.signal;
        this.evaluator = null;
        this.plugins = new Set();
        this.librarySnapshots = new Map();
        this.ownedNodes = new Set();
        this.values = Object.create(null);
        this.installValues();
        scopes.add(this);
    }

    Scope.prototype.contains = function (node) {
        return this.ownedNodes.has(node) || this.roots.some(function (root) { return root && (root === node || root.contains(node)); });
    };

    Scope.prototype.ownNode = function (node) {
        if (!node || !node.nodeType) return node;
        owned.set(node, this);
        this.ownedNodes.add(node);
        return node;
    };

    Scope.prototype.ownTree = function (node) {
        this.ownNode(node);
        if (node && node.querySelectorAll) {
            var scope = this;
            node.querySelectorAll('*').forEach(function (child) { scope.ownNode(child); });
        }
    };

    Scope.prototype.captureNodes = function () {
        var scope = this;
        scope.roots.forEach(function (root) {
            if (!root) return;
            scope.ownNode(root);
            if (root.querySelectorAll) root.querySelectorAll('*').forEach(function (node) { scope.ownNode(node); });
        });
    };

    Scope.prototype.onDispose = function (callback) {
        if (this.disposed) callback();
        else this.cleanups.push(callback);
        return callback;
    };

    Scope.prototype.ready = function (callback, receiver, type) {
        var scope = this;
        var run = function () {
            if (typeof callback === 'function') return invoke(scope, callback, receiver, [type === 'jquery' ? scope.jquery() : new Event(type || 'DOMContentLoaded')]);
            if (callback && typeof callback.handleEvent === 'function') return invoke(scope, callback.handleEvent, callback, [new Event(type || 'DOMContentLoaded')]);
        };
        if (this.loaded) native.timeout(function () { if (!scope.disposed) run(); }, 0);
        else this.readyQueue.push(run);
    };

    Scope.prototype.timer = function (kind, callback, delay, args) {
        var scope = this;
        if (scope.disposed) return 0;
        var collection = kind === 'interval' ? scope.intervals : kind === 'frame' ? scope.frames : scope.timeouts;
        var id = native[kind](function () {
            if (kind !== 'interval') collection.delete(id);
            if (typeof callback === 'function') return invoke(scope, callback, scope.window, kind === 'frame' ? arguments : args);
            return scope.evaluate(String(callback), scope.window);
        }, delay);
        collection.add(id);
        return id;
    };

    Scope.prototype.jquery = function () {
        var scope = this;
        var jq = global.jQuery;
        if (!jq) return undefined;
        if (scope.jqueryLibrary === jq) return scope.jqueryFacade;
        scope.jqueryLibrary = jq;
        scope.captureLibraries();
        var facade = new Proxy(jq, {
            apply: function (target, receiver, args) {
                if (typeof args[0] === 'function') {
                    scope.ready(args[0], document, 'jquery');
                    return scope.wrapJQuery(jq(document));
                }
                args = args.map(function (arg) { return arg === scope.document ? document : arg === scope.window ? global : arg; });
                return scope.wrapJQuery(invoke(scope, target, receiver, args));
            },
            get: function (target, key) {
                var value = target[key];
                if (typeof value !== 'function' || key === 'fn' || key === 'prototype') return value;
                return function () {
                    var args = Array.prototype.slice.call(arguments);
                    args = args.map(function (arg) { return arg === scope.document ? document : arg === scope.window ? global : arg; });
                    if (/^(ajax|get|post|getJSON|getScript)$/.test(String(key))) {
                        args = args.map(function (arg) {
                            if (typeof arg === 'function') return guarded(scope, arg);
                            if (!arg || typeof arg !== 'object' || Array.isArray(arg)) return arg;
                            var copy = Object.assign({}, arg);
                            ['success', 'error', 'complete', 'beforeSend', 'dataFilter'].forEach(function (name) {
                                if (typeof copy[name] === 'function') copy[name] = guarded(scope, copy[name]);
                            });
                            return copy;
                        });
                    }
                    var result = invoke(scope, value, target, args);
                    if (/^(ajax|get|post|getJSON|getScript)$/.test(String(key)) && result && typeof result.abort === 'function') {
                        scope.onDispose(function () { result.abort(); });
                    }
                    return result;
                };
            }
        });
        scope.jqueryFacade = facade;
        return facade;
    };

    Scope.prototype.captureLibraries = function () {
        var scope = this;
        var jq = global.jQuery;
        var filters = jq && jq.fn.dataTable && jq.fn.dataTable.ext.search;
        if (filters && !scope.librarySnapshots.has(filters)) {
            var original = new Set(filters);
            scope.librarySnapshots.set(filters, original);
            scope.onDispose(function () {
                for (var index = filters.length - 1; index >= 0; index--) if (!original.has(filters[index])) filters.splice(index, 1);
            });
        }
    };

    Scope.prototype.wrapJQuery = function (object) {
        var scope = this;
        if (!object || !object.jquery) return object;
        if (scope.jqueryProxies.has(object)) return scope.jqueryProxies.get(object);
        var proxy = new Proxy(object, {
            get: function (target, key) {
                if (key === 'ready') return function (callback) { scope.ready(callback, document, 'jquery'); return proxy; };
                var value = target[key];
                if (typeof value !== 'function') return value;
                return function () {
                    var args = Array.prototype.slice.call(arguments);
                    if (key === 'on' || key === 'one') {
                        var namespace = '.hrPage' + scope.id;
                        if (typeof args[0] === 'string') args[0] = args[0].split(/\s+/).map(function (type) { return type + namespace; }).join(' ');
                        else if (args[0] && typeof args[0] === 'object') {
                            var mapped = {};
                            Object.keys(args[0]).forEach(function (type) { mapped[type + namespace] = guarded(scope, args[0][type]); });
                            args[0] = mapped;
                        }
                        args = args.map(function (arg) { return typeof arg === 'function' ? guarded(scope, arg) : arg; });
                        scope.jqueryObjects.add(target);
                    }
                    var result = invoke(scope, value, target, args);
                    if (key === 'DataTable' && result && typeof result.destroy === 'function' && !scope.plugins.has(target[0])) {
                        scope.plugins.add(target[0]);
                        scope.onDispose(function () { result.destroy(); });
                    }
                    if (key === 'select2' && (args.length === 0 || typeof args[0] === 'object') && !scope.plugins.has(target[0])) {
                        scope.plugins.add(target[0]);
                        scope.onDispose(function () { if (target.data('select2')) target.select2('destroy'); });
                    }
                    return result === target ? proxy : scope.wrapJQuery(result);
                };
            }
        });
        scope.jqueryProxies.set(object, proxy);
        return proxy;
    };

    Scope.prototype.exportValue = function (target, key, value) {
        if (!this.globals.has(target)) this.globals.set(target, new Map());
        var properties = this.globals.get(target);
        if (!properties.has(key)) properties.set(key, Object.getOwnPropertyDescriptor(target, key));
        var wrapped = typeof value === 'function' ? guarded(this, value) : value;
        if ((target === global || target === document) && /^on/.test(String(key)) && typeof value === 'function') {
            if (key === 'onload' && target === global) { this.ready(value, global, 'load'); return true; }
            wrapped = guarded(this, value);
        }
        target[key] = wrapped;
        return true;
    };

    Scope.prototype.installValues = function () {
        var scope = this;
        var values = this.values;
        var boundWindow = new Map();
        var boundDocument = new Map();
        values.setTimeout = function (callback, delay) { return scope.timer('timeout', callback, delay, Array.prototype.slice.call(arguments, 2)); };
        values.setInterval = function (callback, delay) { return scope.timer('interval', callback, delay, Array.prototype.slice.call(arguments, 2)); };
        values.clearTimeout = function (id) { scope.timeouts.delete(id); native.clearTimeout(id); };
        values.clearInterval = function (id) { scope.intervals.delete(id); native.clearInterval(id); };
        values.queueMicrotask = function (callback) { global.queueMicrotask(guarded(scope, callback)); };
        if (native.frame) {
            values.requestAnimationFrame = function (callback) { return scope.timer('frame', callback); };
            values.cancelAnimationFrame = function (id) { scope.frames.delete(id); native.cancelFrame(id); };
        }
        values.fetch = function (input, options) {
            if (scope.disposed) return Promise.reject(new DOMException('The page was left.', 'AbortError'));
            var controller = new AbortController();
            var dispose = function () { controller.abort(); };
            var originalSignal = options && options.signal || input && input.signal;
            native.add.call(scope.signal, 'abort', dispose, { once: true });
            if (originalSignal) {
                if (originalSignal.aborted) controller.abort();
                else native.add.call(originalSignal, 'abort', dispose, { once: true });
            }
            return native.fetch(input, Object.assign({}, options, { signal: controller.signal })).finally(function () {
                native.remove.call(scope.signal, 'abort', dispose);
                if (originalSignal) native.remove.call(originalSignal, 'abort', dispose);
            });
        };
        ['MutationObserver', 'ResizeObserver', 'IntersectionObserver'].forEach(function (name) {
            if (!native[name]) return;
            var Constructor = function (callback, options) {
                var observer = new native[name](guarded(scope, callback), options);
                scope.onDispose(function () { observer.disconnect(); });
                return observer;
            };
            Constructor.prototype = native[name].prototype;
            Object.setPrototypeOf(Constructor, native[name]);
            values[name] = Constructor;
        });
        ['XMLHttpRequest', 'WebSocket', 'EventSource', 'Worker', 'SpeechRecognition', 'webkitSpeechRecognition'].forEach(function (name) {
            if (!native[name]) return;
            var Constructor = new Proxy(native[name], {
                construct: function (target, args) {
                    var instance = Reflect.construct(target, args);
                    owned.set(instance, scope);
                    scope.onDispose(function () {
                        if (typeof instance.abort === 'function') instance.abort();
                        else if (typeof instance.terminate === 'function') instance.terminate();
                        else if (typeof instance.close === 'function') instance.close();
                        else if (typeof instance.stop === 'function') instance.stop();
                    });
                    return instance;
                }
            });
            values[name] = Constructor;
        });
        var mediaDevices = global.navigator && global.navigator.mediaDevices;
        var mediaProxy = mediaDevices && new Proxy(mediaDevices, {
            get: function (target, key) {
                var value = target[key];
                if (key === 'getUserMedia' || key === 'getDisplayMedia') return function () {
                    return value.apply(target, arguments).then(function (stream) {
                        function stop() { stream.getTracks().forEach(function (track) { track.stop(); }); }
                        if (scope.disposed) { stop(); throw new DOMException('The page was left.', 'AbortError'); }
                        scope.onDispose(stop);
                        return stream;
                    });
                };
                return typeof value === 'function' ? value.bind(target) : value;
            }
        });
        values.navigator = global.navigator && new Proxy(global.navigator, {
            get: function (target, key) {
                if (key === 'mediaDevices') return mediaProxy;
                var value = target[key];
                return typeof value === 'function' ? value.bind(target) : value;
            }
        });
        function proxyFor(target, cache, isWindow) {
            return new Proxy(target, {
                get: function (object, key) {
                    if (isWindow && (key === 'window' || key === 'self' || key === 'globalThis')) return scope.window;
                    if (isWindow && (key === '$' || key === 'jQuery')) return scope.jquery();
                    if (isWindow && Object.prototype.hasOwnProperty.call(values, key)) return values[key];
                    if (!isWindow && key === 'readyState') return scope.loaded ? 'complete' : 'loading';
                    if (!isWindow && /^(createElement|createElementNS|createTextNode|createDocumentFragment)$/.test(String(key))) {
                        return function () { return scope.ownNode(object[key].apply(object, arguments)); };
                    }
                    if (key === 'addEventListener') return function (type, listener, options) { return addListener(scope, object, type, listener, options); };
                    if (key === 'removeEventListener') return global.EventTarget.prototype.removeEventListener.bind(object);
                    var value = Reflect.get(object, key, object);
                    if (typeof value !== 'function' || /^[A-Z]/.test(String(key))) return value;
                    if (!cache.has(key) || cache.get(key).original !== value) cache.set(key, { original: value, bound: value.bind(object) });
                    return cache.get(key).bound;
                },
                set: function (object, key, value) { return scope.exportValue(object, key, value); }
            });
        }
        scope.document = proxyFor(document, boundDocument, false);
        scope.window = proxyFor(global, boundWindow, true);
        values.window = scope.window;
        values.self = scope.window;
        values.globalThis = scope.window;
        values.document = scope.document;
        scope.context = new Proxy(values, {
            has: function (target, key) { return key === '$' || key === 'jQuery' || Object.prototype.hasOwnProperty.call(target, key); },
            get: function (target, key) {
                if (key === Symbol.unscopables) return undefined;
                if (key === '$' || key === 'jQuery') return scope.jquery();
                return target[key];
            }
        });
    };

    Scope.prototype.bindInlineEvents = function () {
        var scope = this;
        function scan(node) {
            if (!node || node.nodeType !== 1) return;
            var nodes = [node].concat(Array.from(node.querySelectorAll('*')));
            nodes.forEach(function (element) {
                scope.ownNode(element);
                Array.from(element.attributes).forEach(function (attribute) {
                    if (!/^on[a-z]+$/i.test(attribute.name)) return;
                    var type = attribute.name.slice(2).toLowerCase();
                    var code = attribute.value;
                    element.removeAttribute(attribute.name);
                    element[attribute.name] = null;
                    var handlers = scope.inlineEvents.get(element);
                    if (!handlers) { handlers = new Map(); scope.inlineEvents.set(element, handlers); }
                    if (handlers.has(type)) native.remove.call(element, type, handlers.get(type));
                    var listener = function (event) {
                        var result = scope.evaluate(code, element, event);
                        if (result === false) event.preventDefault();
                        return result;
                    };
                    handlers.set(type, listener);
                    addListener(scope, element, type, listener);
                });
            });
        }
        scope.roots.forEach(scan);
        if (native.MutationObserver) {
            var observer = new native.MutationObserver(function (records) {
                records.forEach(function (record) {
                    if (!scope.contains(record.target)) return;
                    if (record.type === 'attributes') scan(record.target);
                    else record.addedNodes.forEach(scan);
                });
            });
            scope.roots.forEach(function (root) { if (root) observer.observe(root, { subtree: true, childList: true, attributes: true }); });
            // Expanded dialogs can move to body without becoming independent of
            // their page. Keep their later content/handler mutations in scope.
            if (document.body && !scope.roots.includes(document.body)) observer.observe(document.body, { subtree: true, childList: true, attributes: true });
            scope.onDispose(function () { observer.disconnect(); });
        }
    };

    Scope.prototype.evaluate = function (code, element, event) {
        if (this.disposed || !this.evaluator) return;
        return invoke(this, this.evaluator, this.window, [code, element || this.window, event]);
    };

    Scope.prototype.run = async function (scripts, options) {
        if (this.running || this.loaded || this.disposed) throw new Error('A page runtime can only be initialized once.');
        options = options || {};
        if (options.root) this.roots = [options.root];
        if (options.roots) this.roots = options.roots;
        this.root = options.root || this.roots[0];
        if (options.url) this.url = options.url;
        this.running = true;
        var scope = this;
        scope.captureNodes();
        var descriptors = Array.from(scripts || []);
        var code = descriptors.map(function (script, index) {
            var text = script.code !== undefined ? script.code : script.text !== undefined ? script.text : script.textContent || '';
            return (script.src ? '' : '\n' + text + '\n') + '\n;yield ' + index + ';\n';
        }).join('');
        // One generator provides the same shared lexical scope as classic scripts
        // while keeping that scope separate from every other page visit.
        var factory = new Function('__hrScope', '__hrAttach',
            'return (function* () { with (__hrScope) {\n' +
            '__hrAttach(function (__hrCode, __hrElement, __hrEvent) {\n' +
            'return (function (event) { return eval("(function(event){\\n" + __hrCode + "\\n}).call(this,event)"); }).call(__hrElement, __hrEvent);\n' +
            '});\n' + code + '\n} }).call(__hrScope.window);\n' +
            '//# sourceURL=hr-page-' + scope.id + '.js');
        var iterator = factory(scope.context, function (evaluate) { scope.evaluator = evaluate; });
        scope.captureLibraries();
        var charts = global.Chart && global.Chart.instances ? new Set(Object.values(global.Chart.instances)) : null;
        scope.onDispose(function () {
            if (global.Chart && global.Chart.instances) Object.values(global.Chart.instances).forEach(function (chart) {
                if ((!charts || !charts.has(chart)) && chart.canvas && scope.contains(chart.canvas)) chart.destroy();
            });
        });
        try {
            for (var index = 0; index < descriptors.length; index++) {
                if (scope.disposed) return;
                var script = descriptors[index];
                if (script.src) {
                    if (typeof options.loadExternal !== 'function') throw new Error('An external script loader is required for ' + script.src);
                    await options.loadExternal(script);
                    if (scope.disposed) return;
                    scope.captureLibraries();
                }
                invoke(scope, iterator.next, iterator);
            }
            invoke(scope, iterator.next, iterator);
            scope.loaded = true;
            scope.bindInlineEvents();
            while (scope.readyQueue.length && !scope.disposed) {
                var ready = scope.readyQueue.shift();
                try { ready(); } catch (error) { report(error); }
            }
        } finally { scope.running = false; }
        return scope;
    };

    Scope.prototype.dispose = function () {
        if (this.disposed) return;
        // Notify existing page-specific cleanup before guarding future callbacks.
        try { invoke(this, function () { global.dispatchEvent(new CustomEvent('hr:page-dispose', { detail: { runtime: this, url: this.url } })); }, this); }
        catch (error) { report(error); }
        this.disposed = true;
        scopes.delete(this);
        this.controller.abort();
        this.timeouts.forEach(native.clearTimeout);
        this.intervals.forEach(native.clearInterval);
        if (native.cancelFrame) this.frames.forEach(native.cancelFrame);
        this.timeouts.clear(); this.intervals.clear(); this.frames.clear();
        this.readyQueue.length = 0;
        this.jqueryObjects.forEach(function (object) { object.off('.hrPage' + this.id); }, this);
        for (var index = this.cleanups.length - 1; index >= 0; index--) {
            try { this.cleanups[index](); } catch (error) { report(error); }
        }
        this.cleanups.length = 0;
        if (global.Swal && typeof global.Swal.getPopup === 'function' && this.contains(global.Swal.getPopup())) {
            try { global.Swal.close(); } catch (error) { report(error); }
        }
        Array.from(this.listeners).forEach(removeRecord);
        this.globals.forEach(function (properties, target) {
            properties.forEach(function (descriptor, key) {
                try {
                    if (descriptor) Object.defineProperty(target, key, descriptor);
                    else delete target[key];
                } catch (error) { report(error); }
            });
        });
        this.globals.clear();
        this.jqueryObjects.clear();
        this.plugins.clear();
        this.librarySnapshots.clear();
        var scope = this;
        scope.ownedNodes.forEach(function (node) {
            if (node.tagName && /^(VIDEO|AUDIO)$/.test(node.tagName)) {
                try {
                    if (node.srcObject && typeof node.srcObject.getTracks === 'function') node.srcObject.getTracks().forEach(function (track) { track.stop(); });
                    if (typeof node.pause === 'function') node.pause();
                } catch (error) { report(error); }
            }
            // Some legacy dialogs move themselves to body when expanded. They
            // remain page-owned even after they leave the replaced content root.
            if (!scope.roots.includes(node) && node.isConnected && !scope.roots.some(function (root) { return root && root.contains(node); })) {
                if (typeof node.remove === 'function') node.remove();
            }
        });
        scope.ownedNodes.clear();
        this.evaluator = null;
    };

    // Timers started internally by a library also inherit the active page scope.
    global.setTimeout = function (callback, delay) {
        if (current) return current.timer('timeout', callback, delay, Array.prototype.slice.call(arguments, 2));
        return native.timeout.apply(null, arguments);
    };
    global.setInterval = function (callback, delay) {
        if (current) return current.timer('interval', callback, delay, Array.prototype.slice.call(arguments, 2));
        return native.interval.apply(null, arguments);
    };
    if (native.frame) global.requestAnimationFrame = function (callback) {
        return current ? current.timer('frame', callback) : native.frame(callback);
    };
    if (native.fetch) global.fetch = function () {
        return current ? current.values.fetch.apply(null, arguments) : native.fetch.apply(null, arguments);
    };
    ['MutationObserver', 'ResizeObserver', 'IntersectionObserver', 'XMLHttpRequest', 'WebSocket', 'EventSource', 'Worker', 'SpeechRecognition', 'webkitSpeechRecognition'].forEach(function (name) {
        if (!native[name]) return;
        global[name] = new Proxy(native[name], {
            construct: function (target, args, constructor) {
                if (current && current.values[name]) return Reflect.construct(current.values[name], args);
                return Reflect.construct(target, args, constructor);
            }
        });
    });
    // Plugins such as Select2 and dialog libraries append portals directly to
    // body using their own document reference. Remember those insertions while
    // a page callback is active so navigation cannot leave an orphan overlay.
    function trackInsertion(prototype, name, everyArgument) {
        if (!prototype || typeof prototype[name] !== 'function') return;
        var original = prototype[name];
        prototype[name] = function () {
            if (current && !current.disposed) {
                var count = everyArgument ? arguments.length : Math.min(1, arguments.length);
                for (var index = 0; index < count; index++) current.ownTree(arguments[index]);
            }
            return original.apply(this, arguments);
        };
    }
    if (global.Node) ['appendChild', 'insertBefore', 'replaceChild'].forEach(function (name) { trackInsertion(global.Node.prototype, name, false); });
    if (global.Element) ['append', 'prepend', 'replaceChildren', 'before', 'after', 'replaceWith'].forEach(function (name) { trackInsertion(global.Element.prototype, name, true); });

    global.HRPageRuntime = Object.freeze({
        create: function (options) { return new Scope(options); }
    });
})(window);
