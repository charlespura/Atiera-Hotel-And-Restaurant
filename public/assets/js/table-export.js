/*
 * PDF / Excel buttons above report tables.
 * Shown only on pages listed in hr_export_reports() (app/Support/system/export.php); the page header
 * then contains #hr-export-config. The rows sent are the ones the person can see with the
 * current search and filters (for DataTables: every matching row, not just the visible page;
 * for server-side DataTables the rows are fetched again from the table's endpoint).
 * Protection, watermark and logging happen on the server (public/include/export-table.php).
 * Opt a table out with data-no-export; leave a column out with data-export-ignore on its header.
 */
(function (window, document) {
  'use strict';
  if (window.HRTableExport) { window.HRTableExport.scan(); return; }

  var MAX_ROWS = 10000;
  var BLOCKS = /^(DIV|P|LI|UL|OL|H[1-6]|TR|SECTION|ARTICLE|DD|DT|TABLE|HEADER|FOOTER)$/;
  var SKIP_HEADER = /^(actions?|options?|manage|tools?|select|#)?$/i;
  var FILTER_NAME = /search|filter|from|to|date|status|employee|department|month|year|period|type|role|module|keyword|q$/i;

  function config() { return document.getElementById('hr-export-config'); }

  function clean(text) {
    return text.split('\n').map(function (line) { return line.replace(/\s+/g, ' ').trim(); })
      .filter(Boolean).join('\n');
  }

  /** The readable text of a cell: line breaks kept, buttons and form controls left out. */
  function cellText(cell) {
    if (cell.hasAttribute('data-export')) return clean(cell.getAttribute('data-export'));
    var copy = cell.cloneNode(true);
    copy.querySelectorAll('select').forEach(function (select) {
      var original = cell.querySelector('select[name="' + (select.name || '') + '"]') || select;
      var option = original.options && original.options[original.selectedIndex];
      select.replaceWith(document.createTextNode(option && original.value ? option.text : ''));
    });
    copy.querySelectorAll('button, input, textarea, script, style, svg, i[data-lucide], .sr-only, [data-export-ignore], [hidden]')
      .forEach(function (node) { node.remove(); });
    copy.querySelectorAll('br').forEach(function (br) { br.replaceWith('\n'); });
    copy.querySelectorAll('*').forEach(function (node) { if (BLOCKS.test(node.tagName)) node.append('\n'); });
    return clean(copy.textContent || '');
  }

  function headerCells(table) {
    var rows = table.tHead ? table.tHead.rows : [];
    var row = rows.length ? rows[rows.length - 1] : (table.rows[0] && table.rows[0].querySelector('th') ? table.rows[0] : null);
    return row ? Array.from(row.cells) : [];
  }

  function dataTableOf(table) {
    var $ = window.jQuery;
    return $ && $.fn && $.fn.dataTable && $.fn.dataTable.isDataTable(table) ? $(table).DataTable() : null;
  }

  /** A server-side DataTable shows one page; ask its endpoint for every matching row (as table rows). */
  function serverRows(table) {
    var api = dataTableOf(table);
    if (!api || !api.page.info().serverSide) return Promise.resolve(null);
    var params = Object.assign({}, api.ajax.params() || {}, { draw: 0, start: 0, length: MAX_ROWS + 1 });
    var url = new URL(api.ajax.url(), window.location.href);
    url.search = window.jQuery.param(params);
    return window.fetch(url.href, { credentials: 'same-origin', headers: { Accept: 'application/json' } })
      .then(function (response) {
        if (!response.ok) throw new Error('HTTP ' + response.status);
        return response.json();
      })
      .then(function (json) {
        var body = document.createElement('tbody');
        (json.data || []).forEach(function (values) {
          var row = body.insertRow();
          (Array.isArray(values) ? values : Object.values(values)).forEach(function (html) {
            row.insertCell().innerHTML = html === null || html === undefined ? '' : String(html);
          });
        });
        return Array.from(body.rows);
      });
  }

  function bodyRows(table) {
    var $ = window.jQuery;
    if ($ && $.fn && $.fn.dataTable && $.fn.dataTable.isDataTable(table)) {
      return $(table).DataTable().rows({ search: 'applied', order: 'applied' }).nodes().toArray();
    }
    var rows = [];
    Array.from(table.tBodies).forEach(function (body) {
      Array.from(body.rows).forEach(function (row) {
        if (row.hidden || row.style.display === 'none' || row.classList.contains('hidden')) return;
        rows.push(row);
      });
    });
    return rows;
  }

  /** Like closest(), but never matches <body>/<html> (a body class such as "modal-open" says nothing about the table). */
  function inside(node, selector) {
    for (var el = node.parentElement; el && el !== document.body; el = el.parentElement) {
      if (el.matches(selector)) return true;
    }
    return false;
  }

  function hasFormControls(cell) {
    return !!cell.querySelector('input:not([type="checkbox"]):not([type="hidden"]):not([type="radio"]), select, textarea');
  }

  /** Report tables only: a header row, data rows, and not mostly form fields. */
  function exportable(table) {
    if (table.hasAttribute('data-no-export') || table.closest('[data-no-export], [data-ui-modal], dialog, [role="dialog"], .dataTables_scrollHead, .dataTables_scrollFoot, .dt-scroll-head, .dt-scroll-foot, .hr-export-bar')) return false;
    if (inside(table, '.fixed, aside, nav, [data-hr-sidebar], .chatbot-widget, [id*="chatbot" i], .modal, .ui-modal, .modal-content, .modal-body, .modal-dialog, [id*="modal" i]')) return false;
    var headers = headerCells(table);
    if (headers.length < 2) return false;
    var cells = 0, controls = 0;
    Array.from(table.tBodies).forEach(function (body) {
      Array.from(body.rows).slice(0, 20).forEach(function (row) {
        Array.from(row.cells).forEach(function (cell) { cells++; if (hasFormControls(cell)) controls++; });
      });
    });
    return !(cells && controls / cells > 0.5);
  }

  function titleFor(table) {
    var page = document.getElementById('main-content-title');
    var pageTitle = page ? clean(page.textContent).split('\n')[0] : document.title.split('|')[0].trim();
    var card = table.closest('.hr-card, section, .card, .bg-white, .rounded-2xl, .rounded-xl, .shadow, .shadow-md');
    var heading = card && card.querySelector('.hr-card-title, h1, h2, h3, h4');
    var section = '';
    if (heading && !table.contains(heading)) {
      var copy = heading.cloneNode(true);
      copy.querySelectorAll('small, button, a.ui-action, .hr-actions').forEach(function (node) { node.remove(); });
      section = clean(copy.textContent).split('\n')[0];
    }
    return section && section.toLowerCase() !== pageTitle.toLowerCase() ? pageTitle + ' — ' + section : pageTitle;
  }

  function filtersFor(table) {
    var filters = {};
    new URLSearchParams(window.location.search).forEach(function (value, name) {
      if (value && !/^(page|id|export|_token)$/i.test(name)) filters[name] = value;
    });
    var $ = window.jQuery;
    if ($ && $.fn && $.fn.dataTable && $.fn.dataTable.isDataTable(table)) {
      var search = $(table).DataTable().search();
      if (search) filters.Search = search;
    }
    var main = document;
    main.querySelectorAll('input, select').forEach(function (field) {
      if (table.contains(field) || !field.value || field.hasAttribute('aria-controls')
        || field.closest('form[method="post" i], [data-ui-modal], .fixed, .dataTables_length, .dataTables_filter, .dt-length, .dt-search, #headerContainer, aside, [id*="chatbot" i], .hr-export-bar')) return;
      if (/^(hidden|password|submit|button|checkbox|radio|file)$/i.test(field.type || '')) return;
      var name = field.name || field.id || '';
      if (!FILTER_NAME.test(name) || Object.keys(filters).length >= 12) return;
      var label = field.labels && field.labels[0] ? clean(field.labels[0].textContent).split('\n')[0] : (field.placeholder || name);
      filters[label.replace(/:$/, '') || name] = field.tagName === 'SELECT' && field.selectedIndex >= 0 ? field.options[field.selectedIndex].text : field.value;
    });
    return filters;
  }

  function collect(table, fetched) {
    var headers = headerCells(table);
    var rows = fetched || bodyRows(table);
    var keep = [];
    headers.forEach(function (th, index) {
      var label = cellText(th);
      if (th.hasAttribute('data-export-ignore') || SKIP_HEADER.test(label)) return;
      keep.push({ index: index, label: label });
    });
    var data = [];
    rows.forEach(function (row) {
      if (row.cells.length === 1 && row.cells[0].colSpan > 1) return; // "No records" row
      data.push(keep.map(function (column) { return row.cells[column.index] ? cellText(row.cells[column.index]) : ''; }));
    });
    // Leave out columns that are empty in every row (checkbox and button columns).
    var used = keep.map(function (column, i) { return data.some(function (row) { return row[i] !== ''; }); });
    return {
      columns: keep.filter(function (c, i) { return used[i]; }).map(function (c) { return c.label; }),
      rows: data.map(function (row) { return row.filter(function (v, i) { return used[i]; }); })
    };
  }

  // Uses the shared in-page dialog (components.js); falls back to alert() if it is not loaded.
  function notify(title, message) {
    if (window.HRUI && typeof window.HRUI.notice === 'function') window.HRUI.notice(title, message);
    else window.alert(message);
  }

  function exportTable(table, format) {
    if (!config()) return;
    serverRows(table).then(function (rows) { send(table, format, collect(table, rows)); }, function () {
      notify('Export failed', 'The rows could not be loaded for export. Check your connection and try again.');
    });
  }

  function send(table, format, data) {
    var settings = config();
    if (!settings) return;
    if (!data.rows.length) { notify('Nothing to export', 'There are no rows to export. Change the filters and try again.'); return; }
    if (data.rows.length > MAX_ROWS) { notify('Too many rows', 'This table has more than ' + MAX_ROWS + ' rows. Narrow the filters and export again.'); return; }
    var payload = JSON.stringify({
      format: format, page: window.location.pathname, title: titleFor(table),
      filters: filtersFor(table), columns: data.columns, rows: data.rows
    });
    var form = document.createElement('form');
    form.method = 'post';
    form.action = settings.getAttribute('data-endpoint');
    form.target = '_blank';
    form.hidden = true;
    [['_token', settings.getAttribute('data-token')], ['payload', payload]].forEach(function (pair) {
      var input = document.createElement('input');
      input.type = 'hidden';
      input.name = pair[0];
      input.value = pair[1];
      form.appendChild(input);
    });
    document.body.appendChild(form);
    form.submit();
    form.remove();
  }

  function button(label, format, table, locked) {
    var control = document.createElement('button');
    control.type = 'button';
    control.className = 'ui-action hr-export-button';
    control.textContent = label;
    control.title = 'Download this table as ' + label + (locked ? ' (protected with a one-time password)' : '');
    control.addEventListener('click', function () { exportTable(table, format); });
    return control;
  }

  function scan() {
    var settings = config();
    if (!settings) return;
    // The whole page: on some older pages the data table sits outside <main>.
    var root = document.body;
    var locked = settings.getAttribute('data-level') !== 'none';
    root.querySelectorAll('table').forEach(function (table) {
      if (table.hasAttribute('data-hr-export-ready') || !exportable(table)) return;
      table.setAttribute('data-hr-export-ready', '');
      var anchor = table.closest('.dataTables_wrapper, .dt-container') || table;
      var parent = anchor.parentElement;
      if (anchor === table && parent && parent.children.length === 1 && parent !== root && parent.tagName !== 'MAIN') anchor = parent; // scroll wrapper
      var bar = document.createElement('div');
      bar.className = 'hr-export-bar';
      var label = document.createElement('span');
      label.className = 'hr-export-label';
      label.textContent = locked ? '🔒 Export' : 'Export';
      label.title = locked ? 'Files are locked with a one-time password shown after export' : 'Download this table';
      bar.append(label, button('PDF', 'pdf', table, locked), button('Excel', 'xlsx', table, locked));
      anchor.parentElement.insertBefore(bar, anchor);
    });
  }

  var timer = null;
  function later() { window.clearTimeout(timer); timer = window.setTimeout(scan, 300); }
  function start() {
    scan();
    new MutationObserver(function (records) {
      if (records.some(function (r) { return r.addedNodes.length; })) later();
    }).observe(document.body, { childList: true, subtree: true });
  }
  document.addEventListener('hr:navigation:complete', later);
  window.HRTableExport = Object.freeze({ scan: scan });
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start, { once: true });
  else start();
})(window, document);
