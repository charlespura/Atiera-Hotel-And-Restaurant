<?php
// Reusable connection-status fragment; safe to include inside an existing page.
?>
<style>
  #connectionStatus {
    position: fixed;
    left: 16px;
    bottom: 16px;
    background: #333;
    color: #fff;
    padding: 12px 16px;
    border-radius: 8px;
    font: 14px system-ui, sans-serif;
    display: none;
    align-items: center;
    gap: 12px;
    box-shadow: 0 4px 12px rgba(0,0,0,0.25);
    z-index: 9999;
  }
  #connectionStatus[data-status="success"] { background: #2e7d32; }
  #connectionStatus[data-status="error"] { background: #c62828; }
  #connectionStatus .connection-refresh {
    background: rgba(255,255,255,0.1);
    border: 1px solid rgba(255,255,255,0.25);
    color: #fff;
    padding: 4px 10px;
    border-radius: 6px;
    cursor: pointer;
    font-size: 13px;
  }
  #connectionStatus .connection-refresh:hover { background: rgba(255,255,255,0.2); }
</style>
<div id="connectionStatus" role="status" aria-live="polite" aria-atomic="true"></div>
<script>
(() => {
  const statusBox = document.getElementById('connectionStatus');
  if (!statusBox || statusBox.dataset.initialized) return;
  statusBox.dataset.initialized = 'true';
  let hideTimeout;

  function showStatus(message, type, withRefresh = false) {
    clearTimeout(hideTimeout);
    statusBox.dataset.status = type;
    statusBox.replaceChildren();
    const messageElement = document.createElement('span');
    messageElement.textContent = message;
    statusBox.appendChild(messageElement);

    if (withRefresh) {
      const button = document.createElement('button');
      button.type = 'button';
      button.textContent = 'Refresh';
      button.className = 'connection-refresh';
      button.addEventListener('click', () => window.location.reload());
      statusBox.appendChild(button);
    }

    statusBox.style.display = 'flex';
    if (type === 'success') {
      hideTimeout = setTimeout(() => { statusBox.style.display = 'none'; }, 4000);
    }
  }

  window.addEventListener('online', () => showStatus('Your internet connection was restored.', 'success'));
  window.addEventListener('offline', () => showStatus('You are currently offline.', 'error', true));
  if (!navigator.onLine) showStatus('You are currently offline.', 'error', true);
})();
</script>
