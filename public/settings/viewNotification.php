<?php
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/hr.php'; // page shell (hr_head, hr_shell_open)

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<?php hr_head('Settings | Notifications'); ?>
  <script>
    document.addEventListener("DOMContentLoaded", function () {
      lucide.createIcons();
    });
  </script>
</head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Settings | Notifications', 'settings'); ?>


        <div class="notif-page">
          <header class="notif-head">
            <div>
              <h2 class="notif-head-title">Notifications</h2>
              <p class="notif-head-sub"><span id="notifPageCount">0</span> unread</p>
            </div>
            <div class="notif-head-actions">
              <button id="notifUnreadToggle" type="button" class="notif-toggle" aria-pressed="false">
                <span class="notif-toggle-track" aria-hidden="true"></span>Unread only
              </button>
              <button id="markAllPageReadBtn" type="button" class="ui-button ui-button-secondary">
                <i data-lucide="check-check" aria-hidden="true"></i><span>Mark all as read</span>
              </button>
              <a class="ui-button ui-button-secondary notif-settings-link" href="<?= app_url() ?>/settings/notificationPreferences.php" aria-label="Notification preferences" title="Notification preferences">
                <i data-lucide="sliders-horizontal" aria-hidden="true"></i>
              </a>
            </div>
          </header>

          <!-- Filters: one pill per department that has notifications. -->
          <div id="notifFilters" class="notif-filters" role="toolbar" aria-label="Filter by department"></div>

          <div class="notif-list-card">
            <div id="notifPageList">
              <div class="notif-empty" id="emptyPageState">
                <div class="notif-empty-icon"><i data-lucide="bell-off" aria-hidden="true"></i></div>
                <p id="emptyPageText">No notifications yet</p>
              </div>
            </div>
          </div>
          <div class="notif-more">
            <button id="notifLoadMore" type="button" class="ui-button ui-button-secondary notif-more-button" hidden>Load more</button>
          </div>
        </div>
      <?php hr_shell_close(); ?>
  </div>

  <style>
    .notif-page { width: 100%; max-width: 1080px; margin-inline: auto; display: grid; gap: 14px; min-width: 0; }
    .notif-head { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 12px 16px; }
    .notif-head-title { margin: 0; font-size: 22px; font-weight: 700; color: var(--text); line-height: 1.2; }
    .notif-head-sub { margin: 2px 0 0; color: var(--muted); font-size: 13px; }
    .notif-head-sub span { font-weight: 700; color: var(--text); }
    .notif-head-actions { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; }
    .notif-head-actions .ui-button svg { width: 16px; height: 16px; }
    .notif-head-actions .ui-button:disabled { opacity: .5; cursor: default; }
    .notif-toggle { display: inline-flex; align-items: center; gap: 8px; min-height: 38px; padding: 0 12px; border-radius: 10px; border: 1px solid var(--border); background: var(--surface); color: var(--text); font-size: 13px; font-weight: 600; cursor: pointer; }
    .notif-toggle-track { position: relative; width: 30px; height: 18px; border-radius: 18px; background: var(--border); transition: background .2s; }
    .notif-toggle-track::after { content: ""; position: absolute; top: 3px; left: 3px; width: 12px; height: 12px; border-radius: 50%; background: var(--surface); transition: transform .2s; }
    .notif-toggle[aria-pressed="true"] .notif-toggle-track { background: var(--accent-strong); }
    .notif-toggle[aria-pressed="true"] .notif-toggle-track::after { transform: translateX(12px); }
    .notif-toggle:focus-visible, .notif-filter:focus-visible { outline: 2px solid var(--accent); outline-offset: 2px; }
    .notif-filters { display: flex; gap: 6px; overflow-x: auto; padding-bottom: 2px; scrollbar-width: thin; }
    .notif-filter { flex: none; display: inline-flex; align-items: center; gap: 6px; min-height: 32px; padding: 0 12px; border-radius: 999px; border: 1px solid var(--border); background: var(--surface); color: var(--muted); font-size: 12px; font-weight: 600; cursor: pointer; }
    .notif-filter:hover { color: var(--text); }
    .notif-filter[aria-pressed="true"] { background: var(--accent-soft); border-color: var(--accent); color: var(--accent); }
    .notif-filter-count { min-width: 18px; padding: 0 5px; border-radius: 999px; background: var(--danger-bg); color: var(--danger-text); font-size: 11px; line-height: 18px; text-align: center; }
    .notif-list-card { background: var(--surface); border: 1px solid var(--border); border-radius: 16px; overflow: hidden; box-shadow: var(--shadow-sm, none); }
    .notif-page-item { position: relative; display: grid; grid-template-columns: 40px minmax(0, 1fr) auto; gap: 14px; align-items: start; padding: 14px 18px; cursor: pointer; border-top: 1px solid var(--border); transition: background .15s; }
    .notif-page-day + .notif-page-item { border-top: 0; }
    .notif-page-item:hover { background: var(--surface-muted); }
    .notif-page-item:focus-visible { outline: 2px solid var(--accent); outline-offset: -2px; }
    .notif-page-item.is-unread { background: color-mix(in srgb, var(--accent-soft) 55%, var(--surface)); }
    .notif-page-item.is-unread:hover { background: var(--accent-soft); }
    .notif-page-item .notification-icon { width: 40px; height: 40px; border-radius: 12px; display: flex; align-items: center; justify-content: center; }
    .notif-page-item .notification-icon :is(i, svg) { width: 18px; height: 18px; }
    .notif-page-item .notification-module { margin: 0 0 2px; }
    .notif-page-title { font-size: 14px; font-weight: 600; color: var(--text); overflow-wrap: anywhere; }
    .notif-page-item:not(.is-unread) .notif-page-title { font-weight: 500; }
    .notif-page-message { margin: 2px 0 0; font-size: 13px; line-height: 1.5; color: var(--muted); overflow-wrap: anywhere; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }
    .notif-page-side { display: grid; justify-items: end; gap: 8px; padding-top: 2px; }
    .notif-page-time { font-size: 12px; color: var(--muted); white-space: nowrap; }
    .notif-page-dot { width: 9px; height: 9px; border-radius: 50%; background: var(--accent-strong); }
    .notif-page-day { padding: 8px 18px; background: var(--surface-muted); border-top: 1px solid var(--border); color: var(--muted); font-size: 11px; font-weight: 700; letter-spacing: .06em; text-transform: uppercase; }
    #notifPageList > .notif-page-day:first-child { border-top: 0; }
    .notif-empty { display: grid; justify-items: center; gap: 10px; padding: 48px 16px; color: var(--muted); font-size: 14px; text-align: center; }
    .notif-empty p { margin: 0; }
    .notif-empty-icon { width: 48px; height: 48px; border-radius: 50%; display: grid; place-items: center; background: var(--surface-muted); }
    .notif-empty-icon svg { width: 22px; height: 22px; }
    .notif-more { display: flex; justify-content: center; }
    .notif-more-button:disabled { opacity: .6; cursor: progress; }
    @media (max-width: 560px) {
      .notif-page-item { grid-template-columns: 34px minmax(0, 1fr); padding: 12px 14px; gap: 10px; }
      .notif-page-item .notification-icon { width: 34px; height: 34px; }
      .notif-page-side { grid-column: 2; grid-row: 2; display: flex; justify-content: space-between; align-items: center; }
    }
  </style>

  <script>
    document.addEventListener('DOMContentLoaded', function() {
      const notifPageList = document.getElementById('notifPageList');
      const emptyPageState = document.getElementById('emptyPageState');
      const emptyPageText = document.getElementById('emptyPageText');
      const notifPageCount = document.getElementById('notifPageCount');
      const notifFilters = document.getElementById('notifFilters');
      const markAllPageReadBtn = document.getElementById('markAllPageReadBtn');
      const unreadToggle = document.getElementById('notifUnreadToggle');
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

      function chip(label, count, pressed, onClick) {
        const button = node('button', 'notif-filter', label);
        button.type = 'button';
        button.setAttribute('aria-pressed', String(pressed));
        if (count) {
          const badge = node('span', 'notif-filter-count', count > 99 ? '99+' : count);
          badge.setAttribute('aria-label', `${count} unread`);
          button.appendChild(badge);
        }
        button.addEventListener('click', onClick);
        return button;
      }

      function renderFilters() {
        notifFilters.innerHTML = '';
        const codes = Object.keys(departments);
        if (department !== 'all' && !codes.includes(department)) department = 'all';
        notifFilters.appendChild(chip('All', 0, department === 'all', () => { department = 'all'; loadPage(true); }));
        codes.forEach(code => {
          const unread = Number(departments[code].unread) || 0;
          notifFilters.appendChild(chip(code, unread, department === code, () => { department = code; loadPage(true); }));
        });
        unreadToggle.setAttribute('aria-pressed', String(unreadOnly));
        markAllPageReadBtn.disabled = unreadTotal === 0;
      }

      function item(notif) {
        const unread = notif.is_read == 0;
        const row = node('div', `notif-page-item${unread ? ' is-unread' : ''}`);
        const icon = node('div', 'notification-icon');
        icon.setAttribute('data-notif-tone', tones.includes(notif.tone) ? notif.tone : 'neutral');
        const glyph = node('i');
        glyph.setAttribute('data-lucide', /^[a-z0-9-]+$/.test(String(notif.icon || '')) ? notif.icon : 'bell');
        icon.appendChild(glyph);

        const body = node('div', 'min-w-0');
        if (notif.module) body.appendChild(node('p', 'notification-module', notif.module));
        body.appendChild(node('div', 'notif-page-title', notif.title));
        if (notif.message) body.appendChild(node('p', 'notif-page-message', notif.message));
        const side = node('div', 'notif-page-side');
        side.appendChild(node('span', 'notif-page-time', timeAgo(notif.created_at)));
        if (unread) {
          const dot = node('span', 'notif-page-dot');
          dot.setAttribute('aria-label', 'Unread');
          dot.setAttribute('role', 'img');
          side.appendChild(dot);
        }

        row.tabIndex = 0;
        row.setAttribute('role', 'link');
        row.appendChild(icon);
        row.appendChild(body);
        row.appendChild(side);
        row.addEventListener('keydown', event => { if (event.key === 'Enter') row.click(); });
        row.addEventListener('click', () => {
          markAsRead(notif);
          // The server picks the page for this viewer (getNotifications.php: hr_notification_link()),
          // so a click never leads to a page their role cannot open.
          if (!notif.link) return;
          const redirectUrl = `<?= app_url() ?>${notif.link}`;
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
          const res = await fetch(`<?= app_url() ?>/include/getNotifications.php?${params}`);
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
          const res = await fetch('<?= app_url() ?>/include/markAsRead.php', {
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
          const res = await fetch('<?= app_url() ?>/include/markAllAsRead.php', {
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
      unreadToggle.addEventListener('click', () => { unreadOnly = !unreadOnly; loadPage(true); });

      loadPage(true);
    });
  </script>
</body>
</html>
