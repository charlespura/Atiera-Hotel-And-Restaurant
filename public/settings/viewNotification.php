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
              <span id="notifPageCount" class="text-xs bg-gray-200 text-gray-700 px-2 py-0.5 rounded-full">0</span>
            </div>
            <button id="markAllPageReadBtn" class="text-sm text-gray-600 hover:text-gray-800 transition-colors flex items-center space-x-1">
              <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
              </svg>
              <span>Mark all as read</span>
            </button>
          </div>

          <div class="bg-white shadow-sm rounded-lg border border-gray-200">
            <div id="notifPageList" class="divide-y divide-gray-100">
              <div class="px-4 py-6 text-center" id="emptyPageState">
                <div class="mx-auto w-12 h-12 bg-gray-100 rounded-full flex items-center justify-center mb-3">
                  <svg xmlns="http://www.w3.org/2000/svg" class="w-6 h-6 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6 6 0 10-12 0v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/>
                  </svg>
                </div>
                <p class="text-gray-500 text-sm">No notifications yet</p>
              </div>
            </div>
          </div>
        </div>
      </main>
    </div>
  </div>

  <script>
    document.addEventListener('DOMContentLoaded', function() {
      const notifPageList = document.getElementById('notifPageList');
      const emptyPageState = document.getElementById('emptyPageState');
      const notifPageCount = document.getElementById('notifPageCount');
      const markAllPageReadBtn = document.getElementById('markAllPageReadBtn');

      function timeAgo(dateString) {
        const date = new Date(dateString);
        const now = new Date();
        const diffMs = now - date;
        const diffMins = Math.floor(diffMs / 60000);
        const diffHours = Math.floor(diffMs / 3600000);
        const diffDays = Math.floor(diffMs / 86400000);

        if (diffMins < 1) return 'Just now';
        if (diffMins < 60) return `${diffMins}m ago`;
        if (diffHours < 24) return `${diffHours}h ago`;
        return `${diffDays}d ago`;
      }

      async function loadNotifications() {
        try {
          const res = await fetch('<?= hr3_url() ?>/include/getNotifications.php');
          const data = await res.json();

          notifPageList.innerHTML = '';
          let unreadCount = 0;

          if (!data || data.length === 0) {
            emptyPageState.style.display = 'block';
            notifPageCount.textContent = '0';
            notifPageList.appendChild(emptyPageState);
            return;
          }

          emptyPageState.style.display = 'none';

          data.forEach((notif) => {
            if (notif.is_read == 0) unreadCount++;

            const item = document.createElement('div');
            item.className = `px-4 py-3 hover:bg-gray-50 cursor-pointer transition-colors duration-150 ${notif.is_read == 0 ? 'bg-blue-50 border-l-4 border-blue-500' : 'border-l-4 border-transparent'}`;
            item.innerHTML = `
              <div class="flex items-start space-x-3">
                <div class="flex-shrink-0">
                  <div class="w-9 h-9 rounded-full flex items-center justify-center ${notif.is_read == 0 ? 'bg-blue-100 text-blue-600' : 'bg-gray-100 text-gray-600'}">
                    ${notif.is_read == 0 ?
                      '<svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>' :
                      '<svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>'
                    }
                  </div>
                </div>
                <div class="flex-1 min-w-0">
                  <div class="text-sm font-medium ${notif.is_read == 0 ? 'text-gray-900' : 'text-gray-700'} truncate">${notif.title}</div>
                  <p class="text-xs text-gray-600 mt-1 line-clamp-2">${notif.message}</p>
                  <div class="flex items-center justify-between mt-2">
                    <span class="text-xs ${notif.is_read == 0 ? 'text-blue-600 font-medium' : 'text-gray-500'}">${timeAgo(notif.created_at)}</span>
                    ${notif.is_read == 0 ?
                      '<span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-blue-100 text-blue-800">New</span>' :
                      ''
                    }
                  </div>
                </div>
              </div>
            `;

            item.onclick = () => {
              markAsRead(notif.notification_id);

              let redirectUrl = '';
              const sourceTable = String(notif.source_table || '').toLowerCase();
              const recipientRole = String(notif.recipient_role || '').toLowerCase();

              switch (sourceTable) {
                case 'leave_requests':
                  redirectUrl = `<?= hr3_url() ?>/leave/assignLeave.php?id=${notif.source_id}`;
                  break;
                case 'employee_shift_requests':
                  redirectUrl = `<?= hr3_url() ?>/shift/reqShift.php?id=${notif.source_id}`;
                  break;
                case 'claims':
                  redirectUrl = `<?= hr3_url() ?>/claims/viewAssignClaim.php?id=${notif.source_id}`;
                  break;
                case 'timesheet':
                  redirectUrl = `<?= hr3_url() ?>/timesheet/timesheet.php?id=${notif.source_id}`;
                  break;
                case 'employee_schedules':
                  redirectUrl = `<?= hr3_url() ?>/shift/assignShift.php?id=${notif.source_id}`;
                  break;
                case 'attendance_anomalies':
                  redirectUrl = `<?= hr3_url() ?>/timeAndattendance/timeAnomaly.php?id=${notif.source_id}`;
                  break;
                case 'employee_leave_balance':
                  redirectUrl = recipientRole === 'employee'
                    ? `<?= hr3_url() ?>/leave/employeeLeaveBalance.php`
                    : `<?= hr3_url() ?>/leave/leaveBalance.php`;
                  break;
                default:
                  console.warn('No redirect defined for source_table:', notif.source_table);
                  return;
              }

              if (window.HRNavigation) window.HRNavigation.navigate(redirectUrl);
              else window.location.href = redirectUrl;
            };

            notifPageList.appendChild(item);
          });

          notifPageCount.textContent = unreadCount;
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
