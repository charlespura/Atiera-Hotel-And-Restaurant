/* Presentation helpers. Page handlers retain ownership of data and submissions. */
(function (window, document) {
  'use strict';
  if (window.HRUI) { window.HRUI.refresh(); return; }

  var dialogs = new Map();
  var openDialogs = [];
  var inertElements = new Map();
  var lastTrigger = null;
  var scheduled = false;
  var observer;
  var symbols = {
    edit: '<path d="m16 3 5 5M4 20l4.5-1 12-12a2.1 2.1 0 0 0-5-5l-12 12L3 21Z"/>',
    delete: '<path d="M3 6h18M9 6V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2M5 6l1 14a1 1 0 0 0 1 1h10a1 1 0 0 0 1-1l1-14M10 10v7m4-7v7"/>',
    view: '<path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/>'
  };

  function elements(root, selector) {
    var found = Array.from(root.querySelectorAll(selector));
    if (root.matches && root.matches(selector)) found.unshift(root);
    return found;
  }

  function prepareActions(root) {
    elements(root, '[data-ui-action], .ui-action-edit, .ui-action-delete, button').forEach(function (action) {
      var label = action.textContent.trim();
      var kind = action.getAttribute('data-ui-action');
      // Buttons inside dialogs (e.g. the confirm "Remove"/"Delete" button) keep their words.
      if (!symbols[kind] && action.closest('dialog, .ui-modal, [data-ui-modal], [role="dialog"]')) return;
      if (!symbols[kind]) {
        if (action.classList.contains('ui-action-edit') && /^edit\b/i.test(label)) kind = 'edit';
        else if (action.classList.contains('ui-action-delete') && /^(delete|remove)\b/i.test(label)) kind = 'delete';
        else if (action.tagName === 'BUTTON' && /^remove\b/i.test(label)) kind = 'delete';
      }
      if (!symbols[kind]) return;
      action.classList.add('ui-action', 'ui-action-' + kind);
      if (!action.getAttribute('aria-label')) action.setAttribute('aria-label', action.getAttribute('title') || label || kind.charAt(0).toUpperCase() + kind.slice(1));
      if (!action.getAttribute('title')) action.setAttribute('title', action.getAttribute('aria-label'));
      var variant = action.getAttribute('data-ui-action-variant');
      // Icon only, unless the label carries extra parts such as a live count ("Delete Selected (2)").
      var richLabel = Array.from(action.children).some(function (child) {
        return !/^(svg|i)$/i.test(child.tagName) && !child.classList.contains('ui-action-label');
      });
      var compactIcon = variant === 'icon' || (variant !== 'label' && (!richLabel || !!action.closest('table')));
      if (compactIcon) {
        action.classList.add('ui-action-icon');
        action.setAttribute('data-ui-action-variant', 'icon');
      } else if (variant === 'label') {
        action.classList.remove('ui-action-icon');
      }
      if (!action.querySelector('[data-ui-action-symbol="' + kind + '"]')) {
        var previous = action.querySelector('svg, i');
        var svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
        svg.setAttribute('viewBox', '0 0 24 24');
        svg.setAttribute('fill', 'none');
        svg.setAttribute('stroke', 'currentColor');
        svg.setAttribute('stroke-width', '1.8');
        svg.setAttribute('stroke-linecap', 'round');
        svg.setAttribute('stroke-linejoin', 'round');
        svg.setAttribute('aria-hidden', 'true');
        svg.setAttribute('focusable', 'false');
        svg.setAttribute('data-ui-action-symbol', kind);
        if (previous && previous.id) svg.id = previous.id;
        svg.innerHTML = symbols[kind];
        if (previous) previous.replaceWith(svg);
        else action.prepend(svg);
      }
      // Hide record labels visually without discarding nodes, IDs or handlers.
      if (compactIcon) Array.from(action.children).forEach(function (child) {
        if (/^(svg|i)$/i.test(child.tagName) || child.querySelector('svg, i')) return;
        child.classList.add('ui-action-label');
      });
    });
  }

  function prepareTables(root) {
    elements(root, 'table.ui-table, table.dataTable, .app-page-content table').forEach(function (table) {
      if (table.closest('[data-ui-table-ignore], .shortcuts-modal, .shortcuts-modal-content')) return;
      table.classList.add('ui-table');
      if (table.id === 'scheduleTable') table.setAttribute('data-ui-table-grid', '');
      table.querySelectorAll('thead th').forEach(function (heading) { if (!heading.hasAttribute('scope')) heading.setAttribute('scope', 'col'); });
      table.querySelectorAll('thead th').forEach(function (heading) {
        if (!/^(actions?|options)\s*$/i.test(heading.textContent.trim()) || heading.hasAttribute('data-ui-sortable')) return;
        heading.classList.add('ui-table-actions-heading');
        heading.setAttribute('data-orderable', 'false');
        heading.setAttribute('data-dt-order', 'disable');
        heading.setAttribute('tabindex', '-1');
        heading.removeAttribute('aria-sort');
        heading.setAttribute('aria-label', heading.textContent.trim());
      });
      // Only plain tables need an outer scroller; DataTables owns its scroll DOM.
      if (!table.closest('.ui-table-scroll, .overflow-x-auto, .dataTables_wrapper, .dt-container, .dataTables_scrollBody, .dt-scroll-body')) {
        var scroller = document.createElement('div');
        scroller.className = 'ui-table-scroll';
        scroller.setAttribute('tabindex', '0');
        scroller.setAttribute('role', 'region');
        scroller.setAttribute('aria-label', 'Scrollable records');
        table.before(scroller);
        scroller.appendChild(table);
      }
    });
    elements(root, '.dataTables_filter, .dt-search').forEach(function (filter) {
      var label = filter.querySelector('label');
      var input = filter.querySelector('input');
      if (label) Array.from(label.childNodes).forEach(function (node) {
        if (node.nodeType === 3 && node.textContent.trim()) node.textContent = 'Search records';
      });
      if (input) {
        if (!input.getAttribute('placeholder')) input.setAttribute('placeholder', 'Search records…');
        if (!input.getAttribute('aria-label')) input.setAttribute('aria-label', 'Search table records');
      }
    });
  }

  function prepareButtons(root) {
    elements(root, 'form button, [data-ui-modal] button, [data-ui-modal] a').forEach(function (button) {
      if (button.classList.contains('ui-action') || button.classList.contains('ui-button')) return;
      var label = button.textContent.trim();
      var variant;
      if (/^(cancel|no,? cancel|close)$/i.test(label)) variant = 'secondary';
      else if (/^(yes,? )?(delete|remove)\b/i.test(label)) variant = 'danger';
      else if (/^(save|update|add|create|submit|search|apply filters?|change password)\b/i.test(label)) variant = 'primary';
      if (variant) button.classList.add('ui-button', 'ui-button-' + variant);
    });
  }

  function visible(element) {
    if (!element.isConnected || element.hidden || element.classList.contains('hidden')) return false;
    var style = window.getComputedStyle(element);
    return style.display !== 'none' && style.visibility !== 'hidden' && element.getClientRects().length > 0;
  }

  function externalDialog() {
    return Array.from(document.querySelectorAll('.swal2-container')).find(function (container) {
      return !container.querySelector('.swal2-toast') && visible(container);
    }) || null;
  }

  function focusable(dialog) {
    return Array.from(dialog.querySelectorAll('a[href], button, input, select, textarea, [tabindex], [contenteditable="true"]')).filter(function (element) {
      return !element.disabled && element.type !== 'hidden' && element.tabIndex >= 0 && element.getAttribute('aria-hidden') !== 'true' && !element.closest('[inert]') && visible(element);
    });
  }

  function focusInside(dialog) {
    var items = focusable(dialog);
    var preferred = dialog.querySelector('[data-ui-modal-initial-focus]');
    // Confirmation dialogs start on Cancel, keeping destructive actions deliberate.
    if (!preferred && /delete|remove/i.test(dialog.id)) preferred = dialog.querySelector('[data-ui-modal-close]');
    if (!preferred) preferred = items.find(function (element) { return /^(INPUT|SELECT|TEXTAREA)$/.test(element.tagName); });
    if (!items.includes(preferred)) preferred = items[0];
    if (!preferred) {
      preferred = dialog.querySelector('.ui-modal-panel') || dialog;
      preferred.setAttribute('tabindex', '-1');
    }
    preferred.focus({ preventScroll: true });
  }

  function restoreBackground() {
    inertElements.forEach(function (original, element) { element.inert = original; });
    inertElements.clear();
  }

  function isolate(dialog) {
    var branch = dialog;
    while (branch && branch !== document.body) {
      var parent = branch.parentElement;
      if (!parent) break;
      Array.from(parent.children).forEach(function (sibling) {
        if (sibling === branch || /^(SCRIPT|STYLE|LINK)$/.test(sibling.tagName)) return;
        inertElements.set(sibling, sibling.inert);
        sibling.inert = true;
      });
      branch = parent;
    }
  }

  function syncDialogs() {
    scheduled = false;
    var newlyOpened = [];
    var closed = [];
    dialogs.forEach(function (state, dialog) {
      var open = visible(dialog);
      if (open && !state.open) {
        var active = document.activeElement;
        state.trigger = active && active !== document.body && !dialog.contains(active) ? active : lastTrigger;
        newlyOpened.push(dialog);
        openDialogs.push(dialog);
      } else if (!open && state.open) {
        closed.push(state.trigger);
        openDialogs = openDialogs.filter(function (item) { return item !== dialog; });
      }
      state.open = open;
      if (dialog.getAttribute('aria-hidden') !== String(!open)) dialog.setAttribute('aria-hidden', String(!open));
      if (!dialog.isConnected) dialogs.delete(dialog);
    });
    restoreBackground();
    var top = openDialogs[openDialogs.length - 1];
    var external = externalDialog();
    document.documentElement.classList.toggle('ui-modal-open', !!(top || external));
    if (external || top) isolate(external || top);
    if (external) return; // SweetAlert owns focus until its own dialog closes.
    if (newlyOpened.length) focusInside(top);
    else if (closed.length) {
      var trigger = closed[closed.length - 1];
      if (trigger && trigger.isConnected && !trigger.closest('[inert]') && visible(trigger)) trigger.focus({ preventScroll: true });
      else if (top) focusInside(top);
    }
    else if (top && !top.contains(document.activeElement)) focusInside(top);
  }

  function scheduleDialogs() {
    if (scheduled) return;
    scheduled = true;
    window.requestAnimationFrame(syncDialogs);
  }

  function prepareDialogs(root) {
    elements(root, '[data-ui-modal]').forEach(function (dialog) {
      if (dialogs.has(dialog)) return;
      dialog.classList.add('ui-modal');
      dialog.setAttribute('role', 'dialog');
      dialog.setAttribute('aria-modal', 'true');
      if (!dialog.getAttribute('aria-labelledby') && !dialog.getAttribute('aria-label')) {
        var heading = dialog.querySelector('h2, h3, h4');
        if (heading) {
          if (!heading.id) heading.id = 'ui-dialog-title-' + (dialogs.size + 1);
          dialog.setAttribute('aria-labelledby', heading.id);
        }
      }
      dialog.querySelectorAll('[data-ui-modal-close]').forEach(function (button) {
        if (button.tagName === 'BUTTON' && !button.hasAttribute('type')) button.setAttribute('type', 'button');
        if (!button.textContent.trim() || /^[×✕✖x]$/i.test(button.textContent.trim())) {
          button.classList.add('ui-modal-close');
          if (!button.getAttribute('aria-label')) button.setAttribute('aria-label', 'Close dialog');
        }
      });
      var panel = dialog.querySelector('.ui-modal-panel');
      if (panel && (panel.querySelector('table') || /max-w-(?:[3-7]xl)/.test(panel.className))) panel.classList.add('ui-modal-panel-wide');
      dialogs.set(dialog, { open: false, trigger: null });
    });
  }

  function closeDialog(dialog) {
    if (!dialog || dialog.hasAttribute('data-ui-modal-static')) return;
    var cancel = dialog.querySelector('[data-ui-modal-close]');
    if (cancel) cancel.click();
    else if (dialog.classList.contains('active')) dialog.classList.remove('active');
    else dialog.classList.add('hidden');
  }

  function confirmAction(control) {
    var dialog = document.getElementById('ui-confirm-delete');
    if (!dialog) {
      dialog = document.createElement('div');
      dialog.id = 'ui-confirm-delete';
      dialog.className = 'ui-modal ui-modal-confirm hidden';
      dialog.setAttribute('data-ui-modal', '');
      dialog.setAttribute('aria-labelledby', 'ui-confirm-delete-title');
      dialog.innerHTML = '<div class="ui-modal-panel"><h2 id="ui-confirm-delete-title">Delete record?</h2><p data-ui-confirm-message>This action cannot be undone.</p><div class="ui-modal-footer"><button type="button" class="ui-button ui-button-secondary" data-ui-modal-close>Cancel</button><button type="button" class="ui-button ui-button-danger" data-ui-confirm-accept>Delete</button></div></div>';
      document.body.appendChild(dialog);
      dialog.querySelector('[data-ui-modal-close]').addEventListener('click', function () { dialog.classList.add('hidden'); });
    }
    var question = control.getAttribute('data-ui-confirm');
    dialog.querySelector('#ui-confirm-delete-title').textContent = question || 'Delete record?';
    // Optional: data-ui-confirm-message, data-ui-confirm-accept (button label) and
    // data-ui-confirm-tone="primary" or "success" for non-destructive confirmations.
    dialog.querySelector('[data-ui-confirm-message]').textContent = control.getAttribute('data-ui-confirm-message') || 'The selected record will be permanently deleted. You can cancel to keep it.';
    var accept = dialog.querySelector('[data-ui-confirm-accept]');
    accept.textContent = control.getAttribute('data-ui-confirm-accept') || 'Delete';
    var tone = control.getAttribute('data-ui-confirm-tone');
    var toneClass = tone === 'success' ? 'ui-button-success' : (tone === 'primary' ? 'ui-button-primary' : 'ui-button-danger');
    accept.className = 'ui-button ' + toneClass;
    accept.disabled = false;
    accept.onclick = function () {
      accept.disabled = true;
      dialog.classList.add('hidden');
      syncDialogs();
      // Replay the original control so its URL, submitter, and existing handler survive.
      control.removeAttribute('data-ui-confirm');
      control.click();
      control.setAttribute('data-ui-confirm', question);
    };
    dialog.classList.remove('hidden');
    refresh(dialog);
  }

  // In-page replacement for window.alert(): HRUI.notice('Title', 'Message').
  function notice(title, message) {
    var dialog = document.getElementById('ui-notice');
    if (!dialog) {
      dialog = document.createElement('div');
      dialog.id = 'ui-notice';
      dialog.className = 'ui-modal ui-modal-confirm hidden';
      dialog.setAttribute('data-ui-modal', '');
      dialog.setAttribute('aria-labelledby', 'ui-notice-title');
      dialog.innerHTML = '<div class="ui-modal-panel"><h2 id="ui-notice-title"></h2><p data-ui-notice-message></p><div class="ui-modal-footer"><button type="button" class="ui-button ui-button-primary" data-ui-modal-close>OK</button></div></div>';
      document.body.appendChild(dialog);
      dialog.querySelector('[data-ui-modal-close]').addEventListener('click', function () { dialog.classList.add('hidden'); });
    }
    dialog.querySelector('#ui-notice-title').textContent = title || 'Notice';
    dialog.querySelector('[data-ui-notice-message]').textContent = message || '';
    dialog.classList.remove('hidden');
    refresh(dialog);
  }

  function refresh(root) {
    root = root || document;
    prepareActions(root);
    prepareButtons(root);
    prepareTables(root);
    prepareDialogs(root);
    scheduleDialogs();
  }

  function initialize() {
    refresh();
    observer = new MutationObserver(function (records) {
      records.forEach(function (record) {
        if (record.type === 'childList') {
          record.addedNodes.forEach(function (node) { if (node.nodeType === 1) refresh(node); });
          if (record.removedNodes.length) scheduleDialogs();
        } else if (record.target.matches('[data-ui-modal]') || record.target.closest('[data-ui-modal]')) {
          scheduleDialogs();
        }
      });
    });
    observer.observe(document.body, { childList: true, subtree: true, attributes: true, attributeFilter: ['class', 'style', 'hidden'] });
  }

  document.addEventListener('click', function (event) {
    var target = event.target.closest && event.target.closest('a, button, [role="button"]');
    if (target && !target.closest('[data-ui-modal]')) lastTrigger = target;
    var confirmation = event.target.closest && event.target.closest('[data-ui-confirm]');
    if (confirmation && !event.defaultPrevented) {
      event.preventDefault();
      event.stopImmediatePropagation();
      confirmAction(confirmation);
    }
  }, true);
  document.addEventListener('click', function (event) {
    var top = openDialogs[openDialogs.length - 1];
    if (top && event.target === top) closeDialog(top);
  });
  document.addEventListener('keydown', function (event) {
    var top = openDialogs[openDialogs.length - 1];
    if (!top || externalDialog()) return;
    if (event.key === 'Escape' && !top.hasAttribute('data-ui-modal-static')) {
      event.preventDefault();
      closeDialog(top);
    } else if (event.key === 'Tab') {
      var items = focusable(top);
      var first = items[0];
      var last = items[items.length - 1];
      if (!first) { event.preventDefault(); focusInside(top); }
      else if (!top.contains(document.activeElement) || (event.shiftKey && document.activeElement === first) || (!event.shiftKey && document.activeElement === last)) {
        event.preventDefault();
        (event.shiftKey ? last : first).focus();
      }
    }
  });
  document.addEventListener('focusin', function (event) {
    var top = openDialogs[openDialogs.length - 1];
    if (top && !top.contains(event.target) && !externalDialog()) focusInside(top);
  });
  ['transitionend', 'transitioncancel', 'animationend'].forEach(function (type) {
    document.addEventListener(type, function (event) {
      if (event.target.closest && event.target.closest('[data-ui-modal]')) scheduleDialogs();
    });
  });
  // Edit modals (hr_edit_attrs() and hr_edit_modal_open() in app/Support/system/hr.php). A link or button
  // with data-edit-modal fills that modal's form from data-edit-values and opens it without loading
  // the page; a link's ?edit= address still works on its own (new tab, failed save). Values are keyed
  // by field name. Optional keys: __lock (fields that cannot change: inputs become read-only, selects
  // and checkboxes disabled, and a hidden input of the same name then carries a locked select's
  // value), __show (the [data-edit-show] notes to show), __labels (labels for values a select no
  // longer offers, such as an archived type this record keeps), __hideOptions ({field: [values]}
  // options not offered for this record).
  function openEditModal(trigger) {
    var dialog = document.getElementById(trigger.getAttribute('data-edit-modal'));
    var form = dialog && dialog.hasAttribute('data-edit-dialog') ? dialog.querySelector('form') : null;
    var values;
    if (!form) return false;
    try { values = JSON.parse(trigger.getAttribute('data-edit-values') || '{}'); } catch (error) { return false; }
    var locked = values.__lock || [];
    var shown = values.__show || [];
    var labels = values.__labels || {};
    var hiddenOptions = values.__hideOptions || {};
    var title = dialog.querySelector('.ui-modal-header');
    if (title && trigger.hasAttribute('data-edit-title')) title.textContent = trigger.getAttribute('data-edit-title');
    dialog.querySelectorAll('.ui-modal-panel [role="alert"]').forEach(function (alert) { alert.remove(); });
    var fields = Array.from(form.querySelectorAll('input[name], select[name], textarea[name]'));
    fields.forEach(function (field) {
      var has = Object.prototype.hasOwnProperty.call(values, field.name);
      var lock = locked.indexOf(field.name) !== -1;
      if (field.type === 'hidden') {
        if (!has) return; // the form token, action and tab stay as rendered
        field.value = values[field.name] === null ? '' : String(values[field.name]);
        // A hidden twin of a select submits the value while that select is locked (disabled).
        if (fields.some(function (other) { return other !== field && other.tagName === 'SELECT' && other.name === field.name; })) field.disabled = !lock;
        return;
      }
      var value = has && values[field.name] !== null ? String(values[field.name]) : '';
      if (field.type === 'checkbox' || field.type === 'radio') {
        field.checked = has && !!Number(values[field.name]);
      } else if (field.tagName === 'SELECT') {
        var hide = hiddenOptions[field.name] || [];
        Array.from(field.options).forEach(function (option) {
          if (option.getAttribute && option.getAttribute('data-edit-kept') !== null) { option.remove(); return; }
          option.hidden = option.disabled = hide.indexOf(option.value) !== -1;
        });
        if (value !== '' && !Array.from(field.options).some(function (option) { return option.value === value; })) {
          var kept = document.createElement('option');
          kept.value = value;
          kept.textContent = labels[field.name] || value;
          kept.setAttribute('data-edit-kept', '');
          field.add(kept);
        }
        field.value = value;
      } else {
        field.value = value;
      }
      if (field.tagName === 'SELECT' || field.type === 'checkbox' || field.type === 'radio') field.disabled = lock;
      else field.readOnly = lock;
    });
    dialog.querySelectorAll('[data-edit-show]').forEach(function (note) {
      note.hidden = shown.indexOf(note.getAttribute('data-edit-show')) === -1;
    });
    dialog.classList.remove('hidden');
    return true;
  }

  document.addEventListener('click', function (event) {
    if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey || !event.target.closest) return;
    var trigger = event.target.closest('[data-edit-modal]');
    if (trigger) {
      if (openEditModal(trigger)) event.preventDefault();
      return;
    }
    // Cancel, Escape and the backdrop (closeDialog clicks Cancel) close in place; an address
    // opened with ?edit= is put back to the list's address.
    var cancel = event.target.closest('[data-edit-dialog] [data-ui-modal-close]');
    if (cancel) {
      event.preventDefault();
      cancel.closest('[data-edit-dialog]').classList.add('hidden');
      if (cancel.href && /[?&]edit=/.test(window.location.search)) window.history.replaceState(window.history.state, '', cancel.href);
    }
  }, true);

  window.HRUI = Object.freeze({ refresh: refresh, notice: notice });
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initialize, { once: true });
  else initialize();
})(window, document);
