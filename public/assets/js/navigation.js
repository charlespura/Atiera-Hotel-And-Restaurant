/* Persistent sidebar, native PHP responses and disposable page scripts. */
(function (window, document) {
  'use strict';
  if (window.HRNavigation) return;
  var routes = new Set();
  var current = null;
  var pending = null;
  var sequence = 0;
  var busy = false;
  var started = false;
  var pageNodes = [];
  var externalLoads = new Map();
  var nativeFetch = window.fetch.bind(window);
  var nativeSubmit = window.HTMLFormElement.prototype.submit;
  var nativeAssign = function (url, bypass) {
    if (bypass) document.cookie = 'hr_native_navigation=1; path=/; SameSite=Lax';
    window.location.assign(url);
  };
  var unsafeKeys = /^(?:delete(?:_id)?|remove|action|ajax(?:_filter)?|download(?:_pdf)?|view_pdf|export|disconnect|trigger|diagnose|token|reset|confirm|logout|approve|reject)(?:\[|$)/i;
  function contentOf(doc) {
    var sidebar = doc.getElementById('sidebar');
    var layout = sidebar && sidebar.closest('.flex.h-full');
    return layout && Array.from(layout.children).find(function (node) { return node.classList.contains('flex-1'); });
  }
  function eligible(value) {
    var url;
    try { url = new URL(value, window.location.href); } catch (_) { return false; }
    if (url.origin !== window.location.origin || !/^https?:$/.test(url.protocol) || !routes.has(url.pathname)) return false;
    if (/\/(?:quick-signin|clockin|clockin-python|clock)\.php$/i.test(url.pathname)) return false;
    for (var key of url.searchParams.keys()) if (unsafeKeys.test(key)) return false;
    return url;
  }
  function libraryKey(src) {
    var path = new URL(src, window.location.href).pathname.toLowerCase();
    if (/jquery(?:-\d[\w.-]*)?(?:\.min)?\.js$/.test(path) && !/jquery\.(?:data|ui)/.test(path)) return 'jquery';
    if (/datatables|jquery\.datatable/.test(path) && /\.js$/.test(path)) return 'datatables';
    if (/select2(?:\.min)?\.js$/.test(path)) return 'select2';
    if (/lucide/.test(path)) return 'lucide';
    if (/chart(?:\.umd)?(?:\.min)?\.js$/.test(path) || /chart\.js/.test(path)) return 'chart';
    if (/translate\.google\.com.*element\.js/.test(src) || /translate_a\/element\.js/.test(path)) return 'translate';
    return new URL(src, window.location.href).href;
  }
  function available(key) {
    if (key === 'jquery') return !!window.jQuery;
    if (key === 'datatables') return !!(window.jQuery && window.jQuery.fn.dataTable);
    if (key === 'select2') return !!(window.jQuery && window.jQuery.fn.select2);
    if (key === 'lucide') return !!window.lucide;
    if (key === 'chart') return !!window.Chart;
    if (key === 'translate') return !!(window.google && window.google.translate && window.google.translate.TranslateElement);
    return false;
  }
  async function loadExternal(script) {
    var src = new URL(script.src, window.location.href).href;
    var key = libraryKey(src);
    if (available(key) || externalLoads.has(key)) {
      if (externalLoads.has(key)) await externalLoads.get(key);
      if (key === 'translate' && window.googleTranslateElementInit) window.googleTranslateElementInit();
      return;
    }
    var promise = new Promise(function (resolve, reject) {
      var node = document.createElement('script');
      node.src = src;
      node.async = false;
      node.setAttribute('data-hr-dependency', '');
      node.onload = resolve;
      node.onerror = function () { node.remove(); reject(new Error('Could not load ' + src)); };
      document.head.appendChild(node);
    });
    externalLoads.set(key, promise);
    try { await promise; } catch (error) { externalLoads.delete(key); throw error; }
  }
  function scriptsOf(doc, url) {
    return Array.from(doc.querySelectorAll('script[type="application/x-hr-page"]')).map(function (node) {
      var src = node.getAttribute('data-hr-src');
      return { src: src ? new URL(src, url).href : null, code: node.textContent, element: node };
    });
  }
  async function prepareScripts(doc, url, signal) {
    var scripts = scriptsOf(doc, url);
    // Local application controllers are page-owned; libraries remain shared.
    await Promise.all(scripts.map(async function (script) {
      if (script.src && /\/assets\/js\//.test(new URL(script.src).pathname)) {
        var response = await nativeFetch(script.src, { credentials: 'same-origin', signal: signal });
        if (!response.ok) throw new Error('Could not load page controller');
        script.code = await response.text();
        script.src = null;
      }
    }));
    return scripts;
  }
  function bodyExtras(doc, content) {
    var layout = content.closest('.flex.h-full');
    var comments = doc.createTreeWalker(doc.body, NodeFilter.SHOW_COMMENT);
    var start, end, comment;
    while ((comment = comments.nextNode())) {
      if (comment.data.trim() === 'hr-persistent-shell:start') start = comment;
      if (comment.data.trim() === 'hr-persistent-shell:end') { end = comment; break; }
    }
    var shell;
    if (start && end) {
      shell = doc.createRange(); shell.setStartAfter(start); shell.setEndBefore(end);
    }
    // Legacy modules also place their dialogs beside the content inside the
    // flex layout. Carry those with the page while leaving the whole shell.
    return Array.from(layout.children).concat(Array.from(doc.body.children)).filter(function (node) {
      return node !== content && node !== layout && !node.contains(layout) &&
        !/^(SCRIPT|STYLE|LINK)$/.test(node.tagName) && !(shell && shell.intersectsNode(node));
    });
  }
  function absoluteAssets(root, base) {
    root.querySelectorAll('[src], [href], [action], [poster]').forEach(function (node) {
      ['src', 'href', 'action', 'poster'].forEach(function (name) {
        var value = node.getAttribute(name);
        if (value === null || value[0] === '#' || /^javascript:|^data:|^blob:/.test(value)) return;
        if (name === 'action' && value === '') { node.setAttribute(name, base); return; }
        try { node.setAttribute(name, new URL(value, base).href); } catch (_) {}
      });
    });
  }
  function refreshSidebar() {
    document.querySelectorAll('[data-route-prefix]').forEach(function (link) {
      var active = link.getAttribute('data-route-prefix').split('|').some(function (path) { return window.location.pathname.indexOf(path) !== -1; });
      link.classList.toggle(link.classList.contains('bottom-nav-item') ? 'active' : 'is-active', active);
      if (active) link.setAttribute('aria-current', 'page'); else link.removeAttribute('aria-current');
    });
    document.querySelectorAll('.sidebar-section').forEach(function (section) {
      section.classList.toggle('is-current', !!section.querySelector('.sidebar-link.is-active'));
    });
  }
  function status(text) {
    var element = document.getElementById('hr-navigation-status');
    if (!element) {
      element = document.createElement('div'); element.id = 'hr-navigation-status';
      element.className = 'sr-only'; element.setAttribute('role', 'status'); element.setAttribute('aria-live', 'polite');
      document.body.appendChild(element);
    }
    element.textContent = text;
  }
  function setBusy(value) {
    busy = value;
    document.documentElement.classList.toggle('hr-navigating', value);
    var content = contentOf(document);
    if (content) content.setAttribute('aria-busy', String(value));
    if (value) status('Loading page…');
  }
  function saveScroll() {
    var content = contentOf(document);
    var state = Object.assign({}, window.history.state, { hrNavigation: true, scroll: content ? content.scrollTop : 0 });
    window.history.replaceState(state, '', window.location.href);
  }
  // Remember where the clicked tab or submitted form sat on screen, so the
  // new page can put it back in the same spot even when the list got shorter.
  function scrollAnchor(content, element) {
    var anchor = { top: content.scrollTop };
    if (!element || !content.contains(element)) return anchor;
    var all = Array.from(content.querySelectorAll(element.tagName));
    anchor.tag = element.tagName;
    anchor.index = all.indexOf(element);
    anchor.href = element.tagName === 'A' ? element.href : null;
    anchor.offset = element.getBoundingClientRect().top - content.getBoundingClientRect().top;
    return anchor;
  }
  function restoreAnchor(content, anchor) {
    var element = null;
    if (anchor.tag) {
      var all = Array.from(content.querySelectorAll(anchor.tag));
      if (anchor.href) element = all.find(function (node) { return node.href === anchor.href && node.matches(keepScrollLinks); }) || null;
      if (!element) element = all[anchor.index] || null;
    }
    var target = anchor.top;
    if (element) {
      content.scrollTop = 0;
      target = element.getBoundingClientRect().top - content.getBoundingClientRect().top - anchor.offset;
    }
    var missing = target - (content.scrollHeight - content.clientHeight);
    if (missing > 0) {
      var padding = parseFloat(window.getComputedStyle(content).paddingBottom) || 0;
      content.style.paddingBottom = Math.ceil(padding + missing) + 'px';
    }
    content.scrollTop = Math.max(0, target);
  }
  function disposePage() {
    if (current) { current.dispose(); current = null; }
    pageNodes.forEach(function (node) { node.remove(); });
    pageNodes = [];
    document.querySelectorAll('[data-hr-page-style]').forEach(function (node) { node.remove(); });
  }
  async function startPage(content, scripts, url, extras) {
    content.classList.add('app-page-content'); content.id = 'app-page-content'; content.setAttribute('tabindex', '-1');
    current = window.HRPageRuntime.create({ root: content, roots: [content].concat(extras || []), url: url });
    var scope = current;
    content.inert = true;
    try { await scope.run(scripts, { loadExternal: loadExternal }); }
    finally { content.inert = false; }
    if (scope.disposed) return;
    content.addEventListener('scroll', function () {
      if (!busy && content.isConnected) saveScroll();
    }, { passive: true });
    if (window.HRUI) window.HRUI.refresh();
    if (window.HRTheme) window.HRTheme.refresh();
    if (window.HRSidebar) window.HRSidebar.watchActivity(content);
    refreshSidebar();
    document.dispatchEvent(new CustomEvent('hr:navigation:complete', { detail: { url: url, content: content } }));
  }
  async function navigate(value, options) {
    options = options || {};
    var url = eligible(value);
    if (!started || !url) { nativeAssign(value); return false; }
    if (url.pathname === window.location.pathname && url.search === window.location.search && url.hash) {
      var target = document.getElementById(decodeURIComponent(url.hash.slice(1)));
      if (target) target.scrollIntoView();
      if (!options.pop) window.history.pushState({ hrNavigation: true }, '', url.href);
      return true;
    }
    if (pending) pending.abort();
    var request = new AbortController(); pending = request;
    var visit = ++sequence;
    if (!options.pop) saveScroll();
    var oldContent = contentOf(document);
    var kept = options.keepScroll && url.pathname === window.location.pathname && !url.hash && oldContent ? scrollAnchor(oldContent, options.anchor) : null;
    setBusy(true);
    try {
      var response = await nativeFetch(url.href, { credentials: 'same-origin', headers: { 'X-HR-Navigation': '1', 'Accept': 'text/html' }, signal: request.signal });
      if (visit !== sequence) return false;
      var finalUrl = new URL(response.url || url.href, url.href);
      if (!response.ok || !eligible(finalUrl.href) || !/text\/html/i.test(response.headers.get('Content-Type') || '') || /attachment/i.test(response.headers.get('Content-Disposition') || '')) {
        nativeAssign(finalUrl.href); return false;
      }
      var html = await response.text();
      var next = new DOMParser().parseFromString(html, 'text/html');
      var replacement = contentOf(next);
      if (!next.body.hasAttribute('data-hr-navigation') || !replacement) { nativeAssign(finalUrl.href); return false; }
      var scripts = await prepareScripts(next, finalUrl.href, request.signal);
      if (visit !== sequence) return false;
      // Dispose only after a complete, authenticated replacement is available.
      disposePage();
      document.querySelectorAll('#hr-navigation-status').forEach(function (node) { node.textContent = ''; });
      document.querySelectorAll('script[type="application/x-hr-page"]').forEach(function (node) { node.remove(); });
      var old = contentOf(document);
      var extras = bodyExtras(next, replacement);
      var styles = Array.from(next.querySelectorAll('[data-hr-page-style]'));
      styles.forEach(function (node) {
        var clone = node.cloneNode(true);
        if (clone.tagName === 'LINK') clone.href = new URL(node.getAttribute('href'), finalUrl.href).href;
        document.head.appendChild(clone); node.remove();
      });
      replacement.querySelectorAll('script').forEach(function (node) { node.remove(); });
      absoluteAssets(replacement, finalUrl.href);
      var imported = document.importNode(replacement, true);
      old.replaceWith(imported);
      pageNodes = extras.map(function (node) {
        var parent = node.parentNode === replacement.parentNode ? imported.parentNode : document.body;
        node.querySelectorAll('script').forEach(function (script) { script.remove(); });
        absoluteAssets(node, finalUrl.href);
        var clone = document.importNode(node, true); parent.appendChild(clone); return clone;
      });
      document.title = next.title;
      document.body.className = next.body.className;
      document.body.classList.add('app-page');
      document.documentElement.classList.remove('ui-modal-open', 'mobile-navigation-open');
      if (!options.pop) window.history.pushState({ hrNavigation: true, scroll: 0 }, '', finalUrl.href + (url.hash || ''));
      else if (window.location.href !== finalUrl.href) window.history.replaceState(window.history.state, '', finalUrl.href);
      if (window.HRSidebar) window.HRSidebar.close();
      await startPage(imported, scripts, finalUrl.href, pageNodes);
      if (visit !== sequence) return false;
      if (options.pop) imported.scrollTop = Number(options.scroll || 0);
      else if (kept) restoreAnchor(imported, kept);
      else imported.scrollTop = 0;
      if (url.hash) {
        var anchor = document.getElementById(decodeURIComponent(url.hash.slice(1)));
        if (anchor) anchor.scrollIntoView();
      }
      if (!document.querySelector('[data-ui-modal][aria-hidden="false"]')) {
        var heading = imported.querySelector('#main-content-title, h1, h2');
        if (heading) { heading.setAttribute('tabindex', '-1'); heading.focus({ preventScroll: true }); }
      }
      status((next.title || 'Page') + ' loaded.');
      return true;
    } catch (error) {
      if (error.name !== 'AbortError' && visit === sequence) {
        console.error('Page navigation failed; opening the native page.', error);
        nativeAssign(url.href, true);
      }
      return false;
    } finally {
      if (visit === sequence) { setBusy(false); pending = null; }
    }
  }
  function getFormUrl(form, submitter) {
    var method = (submitter && submitter.getAttribute('formmethod')) || form.getAttribute('method') || 'get';
    if (method.toLowerCase() !== 'get' || form.hasAttribute('data-native-navigation') || (form.target && form.target !== '_self')) return false;
    var action = (submitter && submitter.getAttribute('formaction')) || form.getAttribute('action') || window.location.href;
    var url = new URL(action, window.location.href);
    var data = new FormData(form);
    if (submitter && submitter.name) data.append(submitter.name, submitter.value);
    url.search = '';
    data.forEach(function (value, key) { if (typeof value === 'string') url.searchParams.append(key, value); });
    return eligible(url.href);
  }
  var keepScrollLinks = '.hr-pill, [data-keep-scroll] a, a[data-keep-scroll]';
  var keepScrollKey = 'hr-keep-scroll';
  // Pages outside the router reload fully; carry the scroll across that reload.
  function rememberNativeScroll(link) {
    var content = contentOf(document);
    var url;
    try { url = new URL(link.href, window.location.href); } catch (_) { return; }
    if (!content || url.pathname !== window.location.pathname || url.hash) return;
    try { window.sessionStorage.setItem(keepScrollKey, JSON.stringify({ path: url.pathname, top: content.scrollTop })); } catch (_) {}
  }
  function restoreNativeScroll() {
    var saved;
    try { saved = JSON.parse(window.sessionStorage.getItem(keepScrollKey) || 'null'); window.sessionStorage.removeItem(keepScrollKey); } catch (_) { return; }
    var content = contentOf(document);
    if (saved && content && saved.path === window.location.pathname) content.scrollTop = Number(saved.top) || 0;
  }
  document.addEventListener('click', function (event) {
    var keepLink = !event.defaultPrevented && event.button === 0 && event.target.closest && event.target.closest(keepScrollLinks);
    if (keepLink && keepLink.href && (!started || !eligible(keepLink.href))) rememberNativeScroll(keepLink);
    if (!started || event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
    var link = event.target.closest && event.target.closest('a[href]');
    if (!link || link.hasAttribute('download') || link.hasAttribute('data-native-navigation') || (link.target && link.target !== '_self') || link.hasAttribute('onclick') || link.hasAttribute('data-ui-confirm')) return;
    var url = eligible(link.href);
    if (!url) return;
    // Filter tabs stay where the reader is looking instead of jumping to the top.
    event.preventDefault(); navigate(url.href, { keepScroll: link.matches(keepScrollLinks), anchor: link });
  });
  document.addEventListener('submit', function (event) {
    if (!started || event.defaultPrevented) return;
    var url = getFormUrl(event.target, event.submitter);
    if (!url) return;
    event.preventDefault(); navigate(url.href, { keepScroll: true, anchor: event.target });
  });
  window.HTMLFormElement.prototype.submit = function () {
    var url = started && getFormUrl(this);
    if (url) { navigate(url.href); return; }
    return nativeSubmit.call(this);
  };
  window.addEventListener('popstate', function (event) {
    if (!started) return;
    navigate(window.location.href, { pop: true, scroll: event.state && event.state.scroll });
  });
  async function initialize() {
    restoreNativeScroll();
    var options = document.getElementById('hr-navigation-options');
    var content = contentOf(document);
    if (!document.body.hasAttribute('data-hr-navigation') || !options || !content) return;
    routes = new Set(JSON.parse(options.textContent).routes);
    if (!eligible(window.location.href)) {
      // Standalone/mutation responses retain ordinary browser execution.
      nativeAssign(window.location.href, true); return;
    }
    started = true;
    window.history.scrollRestoration = 'manual';
    window.history.replaceState(Object.assign({}, window.history.state, { hrNavigation: true, scroll: content.scrollTop }), '', window.location.href);
    pageNodes = bodyExtras(document, content);
    setBusy(true);
    try {
      var scripts = await prepareScripts(document, window.location.href);
      if (sequence === 0) await startPage(content, scripts, window.location.href, pageNodes);
    }
    catch (error) {
      if (sequence === 0) {
        console.error('Page initialization failed; opening native page.', error);
        nativeAssign(window.location.href, true);
      }
    }
    finally { if (sequence === 0) setBusy(false); }
  }
  var readyResolve;
  var ready = new Promise(function (resolve) { readyResolve = resolve; });
  window.HRNavigation = Object.freeze({ navigate: navigate, eligible: eligible, ready: ready, get busy() { return busy; } });
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', function () { initialize().finally(readyResolve); }, { once: true });
  else initialize().finally(readyResolve);
})(window, document);
