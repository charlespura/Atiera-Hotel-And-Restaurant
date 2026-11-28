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
          <p class="text-xs text-gray-500 mt-3">Shows your latest 100 notifications.</p>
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
  </style>

  <script>
    document.addEventListener('DOMContentLoaded', function() {
      const notifPageList = document.getElementById('notifPageList');
      const emptyPageState = document.getElementById('emptyPageState');
      const emptyPageText = document.getElementById('emptyPageText');
      const notifPageCount = document.getElementById('notifPageCount');
      const notifFilters = document.getElementById('notifFilters');
      const markAllPageReadBtn = document.getElementById('markAllPageReadBtn');
      const tones = ['info', 'success', 'warning', 'danger', 'purple', 'accent', 'neutral'];
      let all = [];
      let department = 'all';
      let unreadOnly = false;

      // Titles and messages include text people typed, so they are set as plain text only (never HTML).
      function node(tag, className, text) {
        const element = document.createElement(tag);
        if (className) element.className = className;
        if (text !== undefined && text !== null) element.textContent = String(text);
        return element;
      }

      function timeAgo(dateString) {
        const date = new Date(String(dateString || '').replace(' ', 'T'));
        const diffMins = Math.floor((Date.now() - date) / 60000);
        if (Number.isNaN(diffMins)) return '';
        if (diffMins < 1) return 'Just now';
        if (diffMins < 60) return `${diffMins}m ago`;
        if (diffMins < 1440) return `${Math.floor(diffMins / 60)}h ago`;
        if (diffMins < 10080) return `${Math.floor(diffMins / 1440)}d ago`;
        return date.toLocaleDateString();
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
        const departments = [...new Set(all.map(notif => notif.department || 'ATIERA'))];
        if (department !== 'all' && !departments.includes(department)) department = 'all';
        notifFilters.appendChild(chip('All', department === 'all', () => { department = 'all'; render(); }));
        departments.forEach(name => {
          const count = all.filter(notif => (notif.department || 'ATIERA') === name && notif.is_read == 0).length;
          notifFilters.appendChild(chip(count ? `${name} (${count})` : name, department === name, () => { department = name; render(); }));
        });
        notifFilters.appendChild(chip('Unread only', unreadOnly, () => { unreadOnly = !unreadOnly; render(); }));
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
          markAsRead(notif.notification_id);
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
        notifPageCount.textContent = all.filter(notif => notif.is_read == 0).length;
        const shown = all.filter(notif => (department === 'all' || (notif.department || 'ATIERA') === department)
          && (!unreadOnly || notif.is_read == 0));
        if (!shown.length) {
          emptyPageText.textContent = all.length ? 'No notifications match this filter' : 'No notifications yet';
          emptyPageState.style.display = 'block';
          notifPageList.appendChild(emptyPageState);
          return;
        }
        emptyPageState.style.display = 'none';
        shown.forEach(notif => notifPageList.appendChild(item(notif)));
        if (window.lucide && lucide.createIcons) lucide.createIcons();
      }

      async function loadNotifications() {
        try {
          const res = await fetch('<?= hr3_url() ?>/include/getNotifications.php?limit=100');
          const data = await res.json();
          if (!Array.isArray(data)) return; // server error: keep the current list
          all = data;
          render();
        } catch (err) {
          console.error('Error loading notifications:', err);
        }
      }

      async function markAsRead(id) {
        try {
          const res = await fetch('<?= hr3_url() ?>/include/markAsRead.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: `id=${encodeURIComponent(id)}`
          });
          const data = await res.json();
          if (data.status === 'success') {
            loadNotifications();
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
              loadNotifications();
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

      loadNotifications();
    });
  </script>
</body>
</html>
