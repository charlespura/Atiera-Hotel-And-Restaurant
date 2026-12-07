const assert = require('node:assert/strict');
const { execFileSync } = require('node:child_process');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const vm = require('node:vm');
const test = require('node:test');

const root = path.resolve(__dirname, '..');

// Render the real fragment with database/translation/shortcut dependencies stubbed.
function renderProfile(prefix = '/AtieraHotelAndRestaurant') {
  const fixture = fs.mkdtempSync(path.join(os.tmpdir(), 'hr-profile-navigation-'));
  try {
    for (const directory of [
      'bootstrap', 'app/Support/system', 'resources/views/layouts',
      'resources/views/components', 'resources/views/partials'
    ]) fs.mkdirSync(path.join(fixture, directory), { recursive: true });
    for (const file of [
      'bootstrap/paths.php', 'app/Support/system/session-security.php', 'app/Support/system/navigation.php', 'resources/views/layouts/header.php',
      'resources/views/components/connection-status.php'
    ]) fs.copyFileSync(path.join(root, file), path.join(fixture, file));
    const database = `<?php function hr_db() { static $db = null; return $db ??= new class {
      public function prepare($sql) { return new class {
        public function bind_param(...$args) {}
        public function execute() {}
        public function close() {}
        public function get_result() { return new class {
          public $num_rows = 1;
          public function fetch_assoc() { return [
            'first_name' => 'Test', 'last_name' => 'Employee', 'username' => 'employee',
            'role_name' => 'Employee', 'fullscreen_mode' => 1, 'department_name' => 'HR'
          ]; }
        }; }
      }; }
    }; }`;
    fs.writeFileSync(path.join(fixture, 'app/Support/system/db.php'), database); // stands in for the shared hr_db() connection
    for (const file of ['assets.php', 'google-translate.php']) {
      fs.writeFileSync(path.join(fixture, 'resources/views/partials', file), '<?php');
    }
    fs.writeFileSync(path.join(fixture, 'resources/views/partials/keyboard-shortcuts.php'), '<?php function renderShortcutsModal() {}');
    return execFileSync('php', ['-r', `$_SERVER['SCRIPT_NAME'] = $argv[2] . '/shared/user/profile.php'; session_start(); $_SESSION = ['user_id' => 'test', 'employee_id' => 'test']; require $argv[1];`, path.join(fixture, 'resources/views/layouts/header.php'), prefix], { encoding: 'utf8' });
  } finally {
    fs.rmSync(fixture, { recursive: true, force: true });
  }
}

const html = renderProfile();

test('account links and notification requests use the public document-root prefix', () => {
  const rendered = renderProfile('');
  assert.ok(rendered.includes('href="/shared/user/profile.php"'));
  assert.ok(rendered.includes("fetch('/include/get-notifications.php')"));
  assert.ok(!rendered.includes('/AtieraHotelAndRestaurant/'));
});
const script = [...html.matchAll(/<script>([\s\S]*?)<\/script>/g)].at(-1)[1];

function runProfile({ supported = true, denied = false, menus = false, notifications = [] } = {}) {
  const documentEvents = {};
  const buttonEvents = {};
  const button = {
    attrs: {},
    setAttribute(name, value) { this.attrs[name] = value; },
    addEventListener(name, callback) { buttonEvents[name] = callback; }
  };
  const status = { textContent: '' };
  let requests = 0;
  let exits = 0;
  const saves = [];
  const document = {
    fullscreenElement: null,
    fullscreenEnabled: supported,
    documentElement: {},
    getElementById(id) { return id === 'fullscreenBtn' ? button : id === 'fullscreenStatus' ? status : null; },
    addEventListener(name, callback) { (documentEvents[name] ??= []).push(callback); }
  };
  const elements = {};
  let notificationData = { items: notifications, unread: notifications.filter(notif => notif.is_read == 0).length };
  function element(id, classes = []) {
    const classNames = new Set(classes);
    return {
      id, attrs: {}, style: {}, children: [], events: {}, hidden: false,
      classList: {
        add: (...names) => names.forEach(name => classNames.add(name)),
        remove: (...names) => names.forEach(name => classNames.delete(name)),
        contains: name => classNames.has(name),
        toggle(name, force) {
          const add = force === undefined ? !classNames.has(name) : force;
          add ? classNames.add(name) : classNames.delete(name);
          return add;
        }
      },
      setAttribute(name, value) { this.attrs[name] = String(value); },
      getAttribute(name) { return this.attrs[name] ?? null; },
      addEventListener(name, callback) { (this.events[name] ??= []).push(callback); },
      contains(node) { return node === this || this.children.some(child => child.contains(node)); },
      appendChild(child) {
        if (child.parentNode) {
          child.parentNode.children = child.parentNode.children.filter(item => item !== child);
        }
        child.parentNode = this;
        this.children.push(child);
        return child;
      },
      set innerHTML(value) {
        this.children.forEach(child => { child.parentNode = null; });
        this.children = [];
        this.html = value;
      },
      get innerHTML() { return this.html || ''; },
      focus() { document.activeElement = this; }
    };
  }
  if (menus) {
    for (const id of [
      'userDropdownToggle', 'userDropdown', 'notifBell', 'notifDropdown', 'notifList',
      'notifCount', 'notifPing', 'notifDropdownCount', 'emptyState', 'outside', 'accountLink', 'avatar'
    ]) elements[id] = element(id);
    elements.userDropdownToggle.appendChild(elements.avatar);
    elements.userDropdown.appendChild(elements.accountLink);
    elements.notifDropdown.appendChild(elements.notifList);
    elements.notifList.appendChild(elements.emptyState);
    elements.accountLink.setAttribute('href', '/AtieraHotelAndRestaurant/shared/user/profile.php');
    const fullscreenElementById = document.getElementById;
    document.getElementById = id => elements[id] || fullscreenElementById(id);
    document.createElement = () => element();
    document.body = element('body');
    document.activeElement = document.body;
  }
  document.documentElement.requestFullscreen = async () => {
    requests++;
    if (denied) throw new Error('Permission denied');
    document.fullscreenElement = document.documentElement;
    for (const callback of documentEvents.fullscreenchange || []) callback();
  };
  document.exitFullscreen = async () => {
    exits++;
    document.fullscreenElement = null;
    for (const callback of documentEvents.fullscreenchange || []) callback();
  };
  const context = {
    document,
    window: { innerWidth: 1024, addEventListener() {} },
    fetch: async (url, options) => {
      if (url === '/AtieraHotelAndRestaurant/include/get-notifications.php') {
        return { json: async () => notificationData };
      }
      saves.push({ url, options });
      return {};
    },
    setInterval() {}, setTimeout() {}, clearTimeout() {}, console
  };
  vm.runInNewContext(script, context);
  function dispatch(type, target = document, properties = {}) {
    const event = {
      type, target, ...properties, defaultPrevented: false,
      preventDefault() { this.defaultPrevented = true; },
      stopPropagation() { this.propagationStopped = true; }
    };
    for (let node = target; node && node !== document; node = node.parentNode) {
      for (const callback of node.events?.[type] || []) callback(event);
      if (event.propagationStopped) return event;
    }
    for (const callback of documentEvents[type] || []) callback(event);
    return event;
  }
  return {
    button, buttonEvents, document, documentEvents, elements, status, saves, dispatch,
    requests: () => requests, exits: () => exits,
    loadNotifications: () => context.loadNotifications(),
    setNotifications(data) { notificationData = { items: data, unread: data.filter(notif => notif.is_read == 0).length }; },
    setResponse(response) { notificationData = response; }
  };
}

test('profile renders native module links and an includable connection indicator without frame documents', () => {
  assert.match(html, /href="\/AtieraHotelAndRestaurant\/shared\/user\/profile\.php"/);
  assert.match(html, /href="\/AtieraHotelAndRestaurant\/shared\/user\/change-password\.php"/);
  assert.match(html, /href="\/AtieraHotelAndRestaurant\/logout\.php"/);
  assert.match(html, /Test Employee/);
  assert.doesNotMatch(html, /data-theme-toggle|pageThemeToggle/);
  assert.match(html, /id="connectionStatus" role="status"/);
  assert.doesNotMatch(html, /<iframe|<!DOCTYPE|<html[\s>]|<head[\s>]|<body[\s>]/i);
});

test('saved fullscreen settings never arm gestures or intercept native navigation', () => {
  const page = runProfile();
  assert.equal(page.requests(), 0);
  assert.equal(page.documentEvents.pointerdown, undefined);
  assert.equal(page.documentEvents.keydown, undefined);
  assert.equal(page.documentEvents.submit, undefined);
  assert.doesNotMatch(script, /preventDefault|closest\(['"]a['"]\)|beforeunload|fullscreenFrame/);
  assert.equal(page.button.attrs['aria-pressed'], 'false');
});

test('fullscreen responds to its button, updates accessible state and preserves preference', async () => {
  const page = runProfile();
  await page.buttonEvents.click();
  assert.equal(page.requests(), 1);
  assert.equal(page.button.attrs['aria-pressed'], 'true');
  assert.equal(page.button.attrs['aria-label'], 'Exit fullscreen');
  assert.equal(JSON.parse(page.saves[0].options.body).fullscreen, 1);
  await page.buttonEvents.click();
  assert.equal(page.exits(), 1);
  assert.equal(page.button.attrs['aria-pressed'], 'false');
  assert.equal(JSON.parse(page.saves[1].options.body).fullscreen, 0);
});

test('unsupported fullscreen stays disabled and browser refusal is handled without a rejected click', async () => {
  const unsupported = runProfile({ supported: false });
  assert.equal(unsupported.button.disabled, true);
  await unsupported.buttonEvents.click();
  assert.equal(unsupported.requests(), 0);
  const denied = runProfile({ denied: true });
  await denied.buttonEvents.click();
  assert.match(denied.status.textContent, /could not be changed/);
  assert.equal(denied.button.disabled, false);
  assert.equal(denied.saves.length, 0);
});

test('account and notification menus initialize closed with matching accessible state', () => {
  const page = runProfile({ menus: true });
  page.dispatch('DOMContentLoaded');
  for (const [button, menu] of [
    [page.elements.userDropdownToggle, page.elements.userDropdown],
    [page.elements.notifBell, page.elements.notifDropdown]
  ]) {
    assert.equal(button.getAttribute('aria-expanded'), 'false');
    assert.equal(menu.hidden, true);
    for (const name of ['hidden', 'scale-95', 'opacity-0']) assert.ok(menu.classList.contains(name));
    for (const name of ['scale-100', 'opacity-100']) assert.ok(!menu.classList.contains(name));
  }
  assert.equal(page.requests(), 0);
});

test('account and notification menus toggle exclusively and handle clicks on avatar descendants', () => {
  const page = runProfile({ menus: true });
  const { userDropdownToggle, userDropdown, notifBell, notifDropdown, avatar } = page.elements;
  page.dispatch('DOMContentLoaded');
  page.dispatch('click', avatar);
  assert.equal(userDropdownToggle.getAttribute('aria-expanded'), 'true');
  assert.equal(userDropdown.hidden, false);
  assert.ok(userDropdown.classList.contains('scale-100'));
  assert.ok(userDropdown.classList.contains('opacity-100'));
  page.dispatch('click', notifBell);
  assert.equal(userDropdownToggle.getAttribute('aria-expanded'), 'false');
  assert.equal(userDropdown.hidden, true);
  assert.equal(notifBell.getAttribute('aria-expanded'), 'true');
  assert.equal(notifDropdown.hidden, false);
  page.dispatch('click', notifBell);
  assert.equal(notifBell.getAttribute('aria-expanded'), 'false');
  assert.equal(notifDropdown.hidden, true);
});

test('account links retain native navigation while outside clicks close the open menu', () => {
  const page = runProfile({ menus: true });
  const { userDropdownToggle, userDropdown, accountLink, outside } = page.elements;
  page.dispatch('DOMContentLoaded');
  page.dispatch('click', userDropdownToggle);
  const linkClick = page.dispatch('click', accountLink, { metaKey: true });
  assert.equal(linkClick.defaultPrevented, false);
  assert.equal(accountLink.getAttribute('href'), '/AtieraHotelAndRestaurant/shared/user/profile.php');
  assert.equal(userDropdown.hidden, false, 'clicking inside the account menu must not count as an outside click');
  page.dispatch('click', outside);
  assert.equal(userDropdownToggle.getAttribute('aria-expanded'), 'false');
  assert.equal(userDropdown.hidden, true);
});

test('Escape closes either account menu and returns focus to the button that opened it', () => {
  const page = runProfile({ menus: true });
  page.dispatch('DOMContentLoaded');
  for (const [button, menu, descendant] of [
    [page.elements.userDropdownToggle, page.elements.userDropdown, page.elements.accountLink],
    [page.elements.notifBell, page.elements.notifDropdown, page.elements.notifList]
  ]) {
    page.dispatch('click', button);
    descendant.focus();
    page.dispatch('keydown', descendant, { key: 'Escape' });
    assert.equal(menu.hidden, true);
    assert.equal(button.getAttribute('aria-expanded'), 'false');
    assert.equal(page.document.activeElement, button);
  }
  page.elements.outside.focus();
  page.dispatch('keydown', page.elements.outside, { key: 'Escape' });
  assert.equal(page.document.activeElement, page.elements.outside, 'Escape with no open menu must not move focus');
});

test('empty notification refreshes reattach the existing empty-state node and reset counts', async () => {
  const page = runProfile({ menus: true, notifications: [{
    notification_id: 'test-notification', is_read: 0, source_table: 'claims',
    title: 'Claim ready', message: 'A claim needs review.', created_at: new Date().toISOString()
  }] });
  const { notifList, emptyState, notifDropdownCount, notifCount, notifPing } = page.elements;
  await page.loadNotifications();
  assert.equal(notifList.children.length, 1);
  assert.equal(notifList.contains(emptyState), false);
  assert.equal(notifCount.textContent, 1);
  assert.equal(notifCount.classList.contains('opacity-0'), false);

  page.setNotifications([]);
  await page.loadNotifications();
  assert.equal(notifList.children.length, 1);
  assert.equal(notifList.children[0], emptyState);
  assert.equal(emptyState.parentNode, notifList);
  assert.equal(emptyState.style.display, 'block');
  assert.equal(notifDropdownCount.textContent, '0');
  assert.equal(notifCount.textContent, 0);
  assert.ok(notifCount.classList.contains('opacity-0'));
  assert.ok(notifPing.classList.contains('opacity-0'));

  await page.loadNotifications();
  assert.equal(notifList.children.length, 1, 'repeated empty refreshes must retain one empty state');
  assert.equal(notifList.children[0], emptyState);
});

test('the badge counts every unread notification, not only the 20 in the bell list', async () => {
  const page = runProfile({ menus: true });
  page.setResponse({ items: [{
    notification_id: 3, is_read: 0, source_table: 'leave_requests', title: 'Leave filed', message: 'Tess filed leave.',
    created_at: new Date().toISOString()
  }], unread: 49, has_more: true });
  await page.loadNotifications();
  assert.equal(page.elements.notifList.children.length, 1);
  assert.equal(page.elements.notifCount.textContent, 49, 'the server counts all unread notifications');
  assert.equal(page.elements.notifDropdownCount.textContent, 49);
  page.setResponse({ items: [], unread: 150 });
  await page.loadNotifications();
  assert.equal(page.elements.notifCount.textContent, '99+');
  page.setResponse({ error: 'Notifications are unavailable right now.' });
  await page.loadNotifications();
  assert.equal(page.elements.notifCount.textContent, '99+', 'a server error keeps what the bell already shows');
});

test('the bell waits while the tab is in the background and marks a clicked notification read even when the page changes', () => {
  assert.match(script, /if \(document\.visibilityState !== 'hidden'\) loadNotifications\(\);/);
  assert.match(script, /document\.addEventListener\('visibilitychange', \(\) => \{/);
  assert.match(script, /body: `id=\$\{encodeURIComponent\(id\)\}`,\s*keepalive: true/);
});

test('notification text people typed is shown as plain text, never as HTML', async () => {
  const attack = '<img src=x onerror="alert(document.cookie)">';
  const page = runProfile({ menus: true, notifications: [{
    notification_id: 7, is_read: 0, is_enabled: 1, source_table: 'hotel_feedback',
    title: `Low guest rating (1/5) ${attack}`, message: `RES-1: ${attack}`, created_at: new Date().toISOString(),
    module: 'CORE1 · Guests', department: 'CORE1', icon: 'star" onmouseover="alert(1)', tone: 'warning" onclick="x'
  }] });
  await page.loadNotifications();
  const nodes = [];
  const walk = node => { nodes.push(node); (node.children || []).forEach(walk); };
  walk(page.elements.notifList);
  assert.ok(nodes.every(node => !node.html), 'no notification element is built from an HTML string');
  const byClass = name => nodes.find(node => String(node.className || '').split(' ').includes(name));
  assert.equal(byClass('notification-title').textContent, `Low guest rating (1/5) ${attack}`);
  assert.equal(byClass('notification-message').textContent, `RES-1: ${attack}`);
  assert.equal(byClass('notification-module').textContent, 'CORE1 · Guests');
  assert.equal(byClass('notification-icon').getAttribute('data-notif-tone'), 'neutral', 'unknown tones fall back to neutral');
  assert.equal(nodes.find(node => node.getAttribute && node.getAttribute('data-lucide')).getAttribute('data-lucide'), 'bell', 'unsafe icon names fall back to the bell');
  assert.doesNotMatch(script, /\$\{notif\.(title|message)\}/, 'titles and messages are never put into HTML strings');
});

test('connection fragment retains offline refresh and online recovery without global handlers', () => {
  const connectionScript = [...html.matchAll(/<script>([\s\S]*?)<\/script>/g)][0][1];
  const events = {};
  const status = {
    dataset: {}, style: {}, children: [],
    replaceChildren() { this.children = []; },
    appendChild(child) { this.children.push(child); }
  };
  let refreshes = 0;
  let dismiss;
  const context = {
    document: {
      getElementById() { return status; },
      createElement() { return { addEventListener(name, handler) { this[name] = handler; } }; }
    },
    navigator: { onLine: true },
    window: {
      addEventListener(name, handler) { events[name] = handler; },
      location: { reload() { refreshes++; } }
    },
    clearTimeout() {}, setTimeout(handler) { dismiss = handler; }
  };
  vm.runInNewContext(connectionScript, context);
  assert.equal(context.showStatus, undefined);
  events.offline();
  assert.equal(status.dataset.status, 'error');
  assert.match(status.children[0].textContent, /offline/);
  assert.equal(status.children[1].type, 'button');
  status.children[1].click();
  assert.equal(refreshes, 1);
  events.online();
  assert.equal(status.dataset.status, 'success');
  assert.match(status.children[0].textContent, /restored/);
  dismiss();
  assert.equal(status.style.display, 'none');
});
