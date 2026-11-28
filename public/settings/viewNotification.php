<?php
require_once __DIR__ . '/../../app/Support/navigation.php';

require_once __DIR__ . '/../../bootstrap/app.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Setting | Notifications</title>
  <script src="https://unpkg.com/lucide@latest"></script>
  <link rel="icon" type="image/png" href="../picture/logo2.png" />
  <script>
    document.addEventListener("DOMContentLoaded", function () {
      lucide.createIcons();
    });
  </script>
<?php include __DIR__ . '/../../resources/views/partials/assets.php'; ?>
</head>
<body class="h-screen overflow-hidden bg-gray-50">
  <div class="flex h-full">
    <?php include __DIR__ . '/../../resources/views/layouts/sidebar.php'; ?>

    <div class="flex-1 flex flex-col overflow-y-auto">
      <main class="p-6 space-y-6">
        <div class="flex items-center justify-between border-b">
          <h2 class="text-xl font-semibold text-gray-800">Setting | Notifications</h2>
          <?php include __DIR__ . '/../../resources/views/layouts/header.php'; ?>
        </div>

        <?php include __DIR__ . '/../user/settingNavbar.php'; ?>

        <div class="max-w-3xl mx-auto w-full">
          <div class="flex items-center justify-between mb-4">
            <div class="flex items-center space-x-2">
              <svg xmlns="http://www.w3.org/2000/svg" class="w-6 h-6 text-gray-700" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6 6 0 10-12 0v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/>
              </svg>
              <h1 class="text-xl font-semibold text-gray-800">Notifications</h1>
              <span id="notifPageCount" class="text-xs bg-gray-200 text-gray-700 px-2 py-0.5 rounded-full" title="Unread">0</span>
            </div>
            <button id="markAllPageReadBtn" type="button" class="text-sm text-gray-600 hover:text-gray-800 transition-colors flex items-center space-x-1">
              <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
              </svg>
              <span>Mark all as read</span>
            </button>
          </div>

          <!-- Filters: one chip per department that has notifications, plus unread only. -->
          <div id="notifFilters" class="notif-filters" role="toolbar" aria-label="Filter notifications"></div>

          <div class="bg-white shadow-sm rounded-lg border border-gray-200">
            <div id="notifPageList" class="divide-y divide-gray-100">
              <div class="px-4 py-6 text-center" id="emptyPageState">
                <div class="mx-auto w-12 h-12 bg-gray-100 rounded-full flex items-center justify-center mb-3">
                  <svg xmlns="http://www.w3.org/2000/svg" class="w-6 h-6 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6 6 0 10-12 0v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/>
                  </svg>
                </div>
                <p id="emptyPageText" class="text-gray-500 text-sm">No notifications yet</p>
              </div>
            </div>
          </div>
          <div class="notif-more">
            <button id="notifLoadMore" type="button" class="notif-more-button" hidden>Load more</button>
          </div>
        </div>
      </main>
    </div>
  </div>

  <style>
    .notif-filters { display: flex; flex-wrap: wrap; gap: 8px; margin-bottom: 12px; }
    .notif-filter { padding: 5px 12px; border-radius: 999px; border: 1px solid var(--border); background: var(--surface); color: var(--muted); font-size: 12px; font-weight: 600; }
    .notif-filter[aria-pressed="true"] { background: var(--accent-soft); border-color: var(--accent); color: var(--accent); }
    .notif-filter:focus-visible { outline: 2px solid var(--accent); outline-offset: 2px; }
    .notif-page-item { display: flex; gap: 12px; align-items: flex-start; padding: 12px 16px; cursor: pointer; border-left: 4px solid transparent; }
    .notif-page-item:hover { background: var(--surface-muted); }
    .notif-page-item.is-unread { background: var(--info-bg); border-left-color: var(--info-text); }
    .notif-page-item .notification-icon { width: 36px; height: 36px; border-radius: 11px; display: flex; align-items: center; justify-content: center; flex-shrink: 0; }
    .notif-page-item .notification-icon :is(i, svg) { width: 18px; height: 18px; }
    .notif-page-title { font-size: 14px; font-weight: 600; color: var(--text); overflow-wrap: anywhere; }
    .notif-page-message { margin-top: 2px; font-size: 13px; color: var(--muted); overflow-wrap: anywhere; }
    .notif-page-meta { display: flex; align-items: center; justify-content: space-between; gap: 12px; margin-top: 6px; font-size: 12px; color: var(--muted); }
    .notif-page-new { padding: 1px 8px; border-radius: 6px; background: var(--info-bg); color: var(--info-text); font-weight: 600; }
    .notif-page-day { padding: 8px 16px; background: var(--surface-muted); color: var(--muted); font-size: 12px; font-weight: 650; letter-spacing: .02em; }
    .notif-more { display: flex; justify-content: center; margin-top: 12px; }
    .notif-more-button { padding: 7px 18px; border-radius: 8px; border: 1px solid var(--border); background: var(--surface); color: var(--accent); font-size: 13px; font-weight: 600; }
    .notif-more-button:hover { background: var(--accent-soft); }
    .notif-more-button:disabled { opacity: .6; cursor: progress; }
    .notif-more-button:focus-visible { outline: 2px solid var(--accent); outline-offset: 2px; }
  </style>

  <script>
    document.addEventListener('DOMContentLoaded', function() {
      const notifPageList = document.getElementById('notifPageList');
      const emptyPageState = document.getElementById('emptyPageState');
      const emptyPageText = document.getElementById('emptyPageText');
      const notifPageCount = document.getElementById('notifPageCount');
      const notifFilters = document.getElementById('notifFilters');
      const markAllPageReadBtn = document.getElementById('markAllPageReadBtn');
      const loadMoreButton = document.getElementById('notifLoadMore');
      const tones = ['info', 'success', 'warning', 'danger', 'purple', 'accent', 'neutral'];
      const PAGE_SIZE = 50;
      let items = [];          // loaded so far, newest first
      let departments = {};    // code => {label, total, unread}, from the server (all notifications, not only loaded ones)
      let unreadTotal = 0;
      let hasMore = false;
      let department = 'all';
      let unreadOnly = false;
      let loading = false;

      // Titles and messages include text people typed, so they are set as plain text only (never HTML).
      function node(tag, className, text) {
        const element = document.createElement(tag);
        if (className) element.className = className;
        if (text !== undefined && text !== null) element.textContent = String(text);
        return element;
      }

      function parseDate(dateString) {
        return new Date(String(dateString || '').replace(' ', 'T'));
      }

      function timeAgo(dateString) {
        const date = parseDate(dateString);
        const diffMins = Math.floor((Date.now() - date) / 60000);
        if (Number.isNaN(diffMins)) return '';
        if (diffMins < 1) return 'Just now';
        if (diffMins < 60) return `${diffMins}m ago`;
        if (diffMins < 1440) return `${Math.floor(diffMins / 60)}h ago`;
        if (diffMins < 10080) return `${Math.floor(diffMins / 1440)}d ago`;
        return date.toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' });
      }

      /** "Today", "Yesterday", or "Mon, Nov 24" (with the year when it is not this year). */
      function dayHeading(dateString) {
        const date = parseDate(dateString);
        if (Number.isNaN(date.getTime())) return 'Earlier';
        const today = new Date();
        const startOf = d => new Date(d.getFullYear(), d.getMonth(), d.getDate()).getTime();
        const days = Math.round((startOf(today) - startOf(date)) / 86400000);
        if (days === 0) return 'Today';
        if (days === 1) return 'Yesterday';
        const options = { weekday: 'short', month: 'short', day: 'numeric' };
        if (date.getFullYear() !== today.getFullYear()) options.year = 'numeric';
        return date.toLocaleDateString([], options);
      }

      function chip(label, pressed, onClick) {
        const button = node('button', 'notif-filter', label);
        button.type = 'button';
        button.setAttribute('aria-pressed', String(pressed));
        button.addEventListener('click', onClick);
        return button;
      }

      function renderFilters() {
        notifFilters.innerHTML = '';
        const codes = Object.keys(departments);
        if (department !== 'all' && !codes.includes(department)) department = 'all';
        notifFilters.appendChild(chip('All', department === 'all', () => { department = 'all'; loadPage(true); }));
        codes.forEach(code => {
          const unread = Number(departments[code].unread) || 0;
          notifFilters.appendChild(chip(unread ? `${code} (${unread})` : code, department === code, () => { department = code; loadPage(true); }));
        });
        notifFilters.appendChild(chip('Unread only', unreadOnly, () => { unreadOnly = !unreadOnly; loadPage(true); }));
      }

      function item(notif) {
        const unread = notif.is_read == 0;
        const row = node('div', `notif-page-item${unread ? ' is-unread' : ''}`);
        const icon = node('div', 'notification-icon');
        icon.setAttribute('data-notif-tone', tones.includes(notif.tone) ? notif.tone : 'neutral');
        const glyph = node('i');
        glyph.setAttribute('data-lucide', /^[a-z0-9-]+$/.test(String(notif.icon || '')) ? notif.icon : 'bell');
        icon.appendChild(glyph);

        const body = node('div', 'flex-1 min-w-0');
        if (notif.module) body.appendChild(node('p', 'notification-module', notif.module));
        body.appendChild(node('div', 'notif-page-title', notif.title));
        body.appendChild(node('p', 'notif-page-message', notif.message));
        const meta = node('div', 'notif-page-meta');
        meta.appendChild(node('span', '', timeAgo(notif.created_at)));
        if (unread) meta.appendChild(node('span', 'notif-page-new', 'New'));
        body.appendChild(meta);

        row.appendChild(icon);
        row.appendChild(body);
        row.addEventListener('click', () => {
          markAsRead(notif);
          // The server picks the page for this viewer (getNotifications.php: hr_notification_link()),
          // so a click never leads to a page their role cannot open.
          if (!notif.link) return;
          const redirectUrl = `<?= hr3_url() ?>${notif.link}`;
          if (window.HRNavigation) window.HRNavigation.navigate(redirectUrl);
          else window.location.href = redirectUrl;
        });
        return row;
      }

      function render() {
        renderFilters();
        notifPageList.innerHTML = '';
        notifPageCount.textContent = String(unreadTotal);
        loadMoreButton.hidden = !hasMore;
        if (!items.length) {
          const anything = Object.keys(departments).length > 0;
          emptyPageText.textContent = anything ? 'No notifications match this filter' : 'No notifications yet';
          emptyPageState.style.display = 'block';
          notifPageList.appendChild(emptyPageState);
          return;
        }
        emptyPageState.style.display = 'none';
        let lastHeading = null;
        items.forEach(notif => {
          const heading = dayHeading(notif.created_at);
          if (heading !== lastHeading) {
            notifPageList.appendChild(node('div', 'notif-page-day', heading));
            lastHeading = heading;
          }
          notifPageList.appendChild(item(notif));
        });
        if (window.lucide && lucide.createIcons) lucide.createIcons();
      }

      /** reset: first page (with per-department totals); otherwise the next 50 after the last one shown. */
      async function loadPage(reset) {
        if (loading) return;
        loading = true;
        loadMoreButton.disabled = true;
        const params = new URLSearchParams({ limit: String(PAGE_SIZE) });
        if (reset) params.set('summary', '1');
        if (department !== 'all') params.set('department', department);
        if (unreadOnly) params.set('unread', '1');
        if (!reset && items.length) params.set('before', String(items[items.length - 1].notification_id));
        try {
          const res = await fetch(`<?= hr3_url() ?>/include/getNotifications.php?${params}`);
          const data = await res.json();
          if (!data || !Array.isArray(data.items)) return; // server error: keep the current list
          const seen = new Set(reset ? [] : items.map(notif => notif.notification_id));
          items = (reset ? [] : items).concat(data.items.filter(notif => !seen.has(notif.notification_id)));
          if (data.departments) departments = data.departments;
          unreadTotal = Math.max(0, Number(data.unread) || 0);
          hasMore = Boolean(data.has_more);
          render();
        } catch (err) {
          console.error('Error loading notifications:', err);
        } finally {
          loading = false;
          loadMoreButton.disabled = false;
        }
      }

      async function markAsRead(notif) {
        if (notif.is_read != 0) return;
        try {
          // keepalive: the click also opens the notification's page; the request still finishes.
          const res = await fetch('<?= hr3_url() ?>/include/markAsRead.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: `id=${encodeURIComponent(notif.notification_id)}`,
            keepalive: true
          });
          const data = await res.json();
          if (data.status === 'success') {
            notif.is_read = 1;
            unreadTotal = Math.max(0, unreadTotal - 1);
            const counts = departments[notif.department || 'ATIERA'];
            if (counts) counts.unread = Math.max(0, (Number(counts.unread) || 0) - 1);
            if (unreadOnly) items = items.filter(other => other !== notif);
            render();
            if (typeof window.loadNotifications === 'function') window.loadNotifications(); // the bell
          }
        } catch (err) {
          console.error('Error marking as read:', err);
        }
      }

      async function markAllAsRead() {
        try {
          const res = await fetch('<?= hr3_url() ?>/include/markAllAsRead.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' }
          });
          const text = await res.text();
          try {
            const data = JSON.parse(text);
            if (data.status === 'success') {
              loadPage(true);
              if (typeof window.loadNotifications === 'function') window.loadNotifications();
            }
          } catch (parseError) {
            console.error('Failed to parse JSON response:', text);
          }
        } catch (err) {
          console.error('Error marking all as read:', err);
        }
      }

      if (markAllPageReadBtn) {
        markAllPageReadBtn.addEventListener('click', function(e) {
          e.preventDefault();
          markAllAsRead();
        });
      }
      loadMoreButton.addEventListener('click', () => loadPage(false));

      loadPage(true);
    });
  </script>
</body>
</html>
