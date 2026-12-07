/*
 * Form token (CSRF) for every same-site request that changes something. The server side is
 * app/Support/system/csrf-guard.php: it refuses a POST from a signed-in session without the token.
 *
 * Loaded first on every page, without defer (resources/views/partials/assets.php, config/assets.php), so:
 *  - forms: a hidden "_token" field is added when a POST form is submitted, also by form.submit();
 *  - fetch() and XMLHttpRequest (and jQuery): the "X-CSRF-Token" header is added to POST/PUT/PATCH/DELETE;
 *  - links marked data-hr-post are sent as a POST form instead of being opened (delete, sign out).
 * The token comes from <meta name="csrf-token"> and is never sent to another website.
 * A request that already carries its own X-CSRF-Token header (the chatbot) keeps it.
 *
 * window.HR3Csrf.post(url, fields) sends a POST form with the token, for scripts that used to open a link.
 */
(function (global) {
    'use strict';
    if (global.HR3Csrf) return;
    var doc = global.document;
    var HEADER = 'X-CSRF-Token';
    var FIELD = '_token';

    function token() {
        var meta = doc.querySelector('meta[name="csrf-token"]');
        return meta ? meta.getAttribute('content') || '' : '';
    }
    function sameSite(url) {
        try { return new URL(url, global.location.href).origin === global.location.origin; } catch (error) { return false; }
    }
    function changes(method) {
        return ['GET', 'HEAD', 'OPTIONS'].indexOf(String(method || 'GET').toUpperCase()) === -1;
    }
    function needsToken(method, url) {
        return changes(method) && sameSite(url) && token() !== '';
    }

    // fetch(): add the header unless the request already has one.
    var nativeFetch = global.fetch;
    if (typeof nativeFetch === 'function') {
        global.fetch = function (input, init) {
            try {
                var request = typeof global.Request === 'function' && input instanceof global.Request ? input : null;
                var method = (init && init.method) || (request && request.method) || 'GET';
                var url = request ? request.url : String(input);
                if (needsToken(method, url)) {
                    var headers = new global.Headers((init && init.headers) || (request ? request.headers : undefined));
                    if (!headers.has(HEADER)) {
                        headers.set(HEADER, token());
                        init = Object.assign({}, init, { headers: headers });
                    }
                }
            } catch (error) { /* send the request unchanged */ }
            return nativeFetch.call(global, input, init);
        };
    }

    // XMLHttpRequest (jQuery uses it too): remember open(), add the header in send().
    var xhr = global.XMLHttpRequest && global.XMLHttpRequest.prototype;
    if (xhr) {
        var calls = new WeakMap();
        var open = xhr.open, send = xhr.send, setHeader = xhr.setRequestHeader;
        xhr.open = function (method, url) {
            calls.set(this, { method: String(method || 'GET'), url: String(url), has: false });
            return open.apply(this, arguments);
        };
        xhr.setRequestHeader = function (name) {
            var call = calls.get(this);
            if (call && String(name).toLowerCase() === HEADER.toLowerCase()) call.has = true;
            return setHeader.apply(this, arguments);
        };
        xhr.send = function () {
            var call = calls.get(this);
            if (call && !call.has && needsToken(call.method, call.url)) {
                try { setHeader.call(this, HEADER, token()); } catch (error) { /* not opened */ }
            }
            return send.apply(this, arguments);
        };
    }

    // Forms: getAttribute(), because an input named "method" or "action" hides form.method / form.action.
    function prepare(form, submitter) {
        if (!form || form.nodeName !== 'FORM') return;
        var method = (submitter && submitter.getAttribute && submitter.getAttribute('formmethod')) || form.getAttribute('method') || 'get';
        var action = (submitter && submitter.getAttribute && submitter.getAttribute('formaction')) || form.getAttribute('action') || global.location.href;
        if (!needsToken(method, action)) return;
        var field = form.querySelector('input[name="' + FIELD + '"]');
        if (!field) {
            field = doc.createElement('input');
            field.type = 'hidden';
            field.name = FIELD;
            form.appendChild(field);
        }
        if (!field.value) field.value = token();
    }
    global.addEventListener('submit', function (event) { prepare(event.target, event.submitter); }, true);
    var nativeSubmit = global.HTMLFormElement.prototype.submit;
    global.HTMLFormElement.prototype.submit = function () {
        prepare(this);
        return nativeSubmit.call(this);
    };

    // Send a POST form (with the token) to url; fields is a plain object of names and values.
    function post(url, fields, target) {
        var form = doc.createElement('form');
        form.method = 'post';
        form.action = url || global.location.href;
        if (target) form.target = target;
        form.style.display = 'none';
        Object.keys(fields || {}).forEach(function (name) {
            var input = doc.createElement('input');
            input.type = 'hidden';
            input.name = name;
            input.value = fields[name] == null ? '' : String(fields[name]);
            form.appendChild(input);
        });
        (doc.body || doc.documentElement).appendChild(form);
        form.submit();
    }

    // <a href="page.php?delete=5" data-hr-post> sends delete=5 as a POST to page.php. It runs after the
    // link's own onclick (a cancelled confirm() stops it) and before page navigation (navigation.js).
    doc.addEventListener('click', function (event) {
        if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
        var link = event.target && event.target.closest && event.target.closest('a[data-hr-post]');
        if (link && link.hasAttribute('data-step-up') && link.dataset.stepUpConfirmed !== '1') return; // step-up first; it replays this click after confirmation
        var href = link && link.getAttribute('href');
        if (!href || href.charAt(0) === '#') return; // a confirm button before its record was chosen
        var url = new URL(link.href, global.location.href);
        if (url.origin !== global.location.origin) return;
        event.preventDefault();
        var fields = {};
        url.searchParams.forEach(function (value, name) { fields[name] = value; });
        url.search = '';
        url.hash = '';
        post(url.href, fields, link.getAttribute('target'));
    });

    global.HR3Csrf = { token: token, post: post };
})(window);
